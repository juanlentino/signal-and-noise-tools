/**
 * Signal & Noise — Notes provenance verifier (/verify), v9.73.0.
 *
 * Vanilla ES, zero dependencies, self-hosted. Every endpoint is read from the
 * page root's data attributes (assets/css/prov-verify.css's sibling PHP,
 * inc/provenance-verify.php) — nothing here is hardcoded, so the same file
 * works unmodified on any environment (production, staging, a fork).
 *
 * Trust model: verification runs entirely in the reader's own browser. Three
 * independent origins triangulate: this site (credential, did document, key
 * mirror), the git ledger repo's raw-content mirror (per-Note records + its
 * own keys/ copy), and a public mempool explorer (independent Bitcoin anchor
 * confirmation). The key mirror this site itself serves is same-origin, so
 * it only proves internal consistency; the ledger's copy is the independent
 * key check.
 *
 * Four checks, each: pending -> PASS / FAIL / UNREACHABLE (never conflated —
 * a network timeout is not a cryptographic failure, and is reported as such):
 *   1. Signature   — Ed25519 verify over the signed payload.
 *   2. Content hash — SHA-256 of that same payload.
 *   3. Live match   — informational only; a mismatch is never a FAIL, since
 *                      a newer chain version may legitimately exist.
 *   4. Anchor       — the Bitcoin confirmation, cross-attested by the ledger.
 *
 * Since v9.79.2 every side-effect-free decision (normalization, twin
 * comparison, ledger record interpretation, anchor derivation, verdict
 * assembly) lives in assets/js/prov-verify-core.js — the SNProvVerifyCore
 * global this file consumes, loaded first by inc/provenance-verify.php and
 * exercised under Node fixtures (tests/js/prov-verify-core.test.mjs). This
 * file keeps everything environmental: DOM, fetch, WebCrypto, orchestration.
 *
 * @since 9.73.0
 */
( function () {
	'use strict';

	if ( typeof window === 'undefined' || typeof document === 'undefined' ) {
		return;
	}

	var root = document.querySelector( '.sn-verify' );
	if ( ! root ) {
		return;
	}

	/** The pure decision core (assets/js/prov-verify-core.js), loaded before
	 *  this file by the page shell. Without it no verdict can be derived —
	 *  but a bare return here left four perpetual "pending" stamps and zero
	 *  feedback (a cached/blocked core script looked like a hung run). Paint
	 *  a VISIBLE could-not-load state instead, then stop. */
	var Core = window.SNProvVerifyCore;

	// The sentences of this page in its own language, printed on the Spanish
	// document only (inc/provenance-verify-words.php). Without them, or without
	// one of them, the sentence is said in English.
	var words = {};
	try {
		words = JSON.parse( document.getElementById( 'sn-verify-words-data' ).textContent );
	} catch ( e ) {
		words = {};
	}
	var t = function ( sentence ) { return words[ sentence ] || sentence; };

	if ( ! Core ) {
		var failLine = root.querySelector( '[data-role="status-line"]' );
		if ( failLine ) {
			failLine.textContent = t( 'Could not load the verifier. Reload the page.' );
		}
		var pendingChecks = root.querySelectorAll( '.sn-verify-check' );
		Array.prototype.forEach.call( pendingChecks, function ( li ) {
			li.setAttribute( 'data-state', 'UNREACHABLE' );
			var st = li.querySelector( '[data-role="state"]' );
			if ( st ) {
				st.textContent = '⚠ ' + t( 'UNREACHABLE' );
			}
			var dt = li.querySelector( '[data-role="detail"]' );
			if ( dt ) {
				dt.textContent = t( 'The verifier script did not load, so this check could not run.' );
			}
		} );
		return;
	}

	/** Per-fetch budget: a slow/blocked origin degrades to UNREACHABLE, never a silent hang. */
	var FETCH_TIMEOUT_MS = 8000;

	/** The four check states (see the core's STATE contract). */
	var STATE = Core.STATE;

	Core.setWords( words );
	t = Core.t;

	var ICON = {
		pending:     '…',
		PASS:        '✓',
		FAIL:        '✕',
		UNREACHABLE: '⚠',
		NOTE:        'ℹ'
	};

	var config = {
		credentialBase: root.getAttribute( 'data-credential-base' ) || '',
		didUrl:         root.getAttribute( 'data-did-url' ) || '',
		keysUrl:        root.getAttribute( 'data-keys-url' ) || '',
		ledgerBase:     root.getAttribute( 'data-ledger-base' ) || '',
		mempoolBase:    root.getAttribute( 'data-mempool-base' ) || '',
		note:           root.getAttribute( 'data-note' ) || '',
		version:        parseInt( root.getAttribute( 'data-version' ) || '0', 10 ) || 0,
		// v10.84.0: absent means 'note' — every link minted before then omits it.
		kind:           root.getAttribute( 'data-kind' ) || 'note'
	};

	var announceEl = root.querySelector( '[data-role="announce"]' );
	var statusLine = root.querySelector( '[data-role="status-line"]' );
	var factsEl    = root.querySelector( '[data-role="facts"]' );
	var retractionEl     = root.querySelector( '[data-role="retraction"]' );
	var retractionRowsEl = root.querySelector( '[data-role="retraction-rows"]' );
	var retractionSrcEl  = root.querySelector( '[data-role="retraction-source"]' );
	var form       = root.querySelector( '[data-role="paste-form"]' );
	var input      = document.getElementById( 'sn-verify-input' );
	var verdictEl  = root.querySelector( '[data-role="verdict"]' );
	var verdictWordEl = root.querySelector( '[data-role="verdict-word"]' );
	var verdictLineEl = root.querySelector( '[data-role="verdict-line"]' );
	var verdictMetaEl = root.querySelector( '[data-role="verdict-meta"]' );

	var CHECK_KEYS = [ 'signature', 'content-hash', 'live-match', 'anchor' ];

	/**
	 * v10.49.0: repaint the verdict band from the four current check states.
	 * The band is never a separate source of truth — it is DERIVED from the
	 * docket on every setCheck(), so the two can never disagree. The wording
	 * and the level come from the pure core (Core.deriveOverallVerdict); this
	 * function only writes DOM.
	 */
	// The retraction in force for the record being verified, or null. Module
	// scope because paintVerdict() repaints from DOM state on every setCheck()
	// and a retraction is NOT one of the four checks — it is a fact about the
	// record that outranks all of them.
	var activeRetraction = null;

	// #1219: a second submit while a paste-prefilled run is in flight let the
	// first run's verdicts, proof walk and retraction paint over the second
	// subject once its own network calls resolved later. Every runVerification()
	// call gets the next number; its async callbacks check it still holds the
	// most recent one before touching any shared UI state.
	var runSeq = 0;

	/** Write a sentence. `quoted` is the part of it in the record's own words,
	 *  which are English on every page. Text nodes only, never markup. */
	function write( el, text, quoted ) {
		var at = quoted ? text.indexOf( quoted ) : -1;
		el.textContent = at < 0 ? text : text.slice( 0, at );
		if ( at < 0 ) {
			return;
		}
		var span = document.createElement( 'span' );
		span.setAttribute( 'lang', 'en' );
		span.textContent = quoted;
		el.appendChild( span );
		el.appendChild( document.createTextNode( text.slice( at + quoted.length ) ) );
	}

	/** "Note <id> · version 2", under the verdict. */
	function noteLine( uid, version ) {
		return t( 'Note %1$s', uid ) + ( version ? ' · ' + t( 'version %1$s', version ) : '' );
	}

	function paintVerdict() {
		if ( ! verdictEl || 'function' !== typeof Core.deriveOverallVerdict ) {
			return;
		}
		var states = {};
		CHECK_KEYS.forEach( function ( key ) {
			var li = root.querySelector( '.sn-verify-check[data-check="' + key + '"]' );
			states[ key ] = ( li && li.getAttribute( 'data-state' ) ) || STATE.PENDING;
			var seg = verdictEl.querySelector( '.sn-verify-tally-seg[data-check="' + key + '"]' );
			if ( seg ) {
				seg.setAttribute( 'data-state', states[ key ] );
			}
		} );
		var verdict = Core.deriveOverallVerdict( states, activeRetraction );
		verdictEl.setAttribute( 'data-level', verdict.level );
		if ( verdictWordEl ) {
			verdictWordEl.textContent = verdict.word;
		}
		if ( verdictLineEl ) {
			write( verdictLineEl, verdict.line, verdict.quoted );
		}
	}

	/** Reveal the band and switch the page into its answered presentation. */
	function openVerdict( uid, version ) {
		root.setAttribute( 'data-mode', 'result' );
		if ( verdictEl ) {
			verdictEl.hidden = false;
		}
		if ( verdictMetaEl ) {
			verdictMetaEl.textContent = noteLine( uid, version );
		}
		paintVerdict();
	}

	/**
	 * Screen-reader + visible progress line, one polite region for the whole
	 * run. Announcements are COALESCED: four checks settle near-simultaneously,
	 * and each write to a live region cancels the previous read, so rapid
	 * successive calls collapse into one joined message after a quiet moment —
	 * the reader hears every verdict, not just the last write.
	 */
	var announceQueue = [];
	var announceTimer = null;
	function announce( text ) {
		if ( ! announceEl ) {
			return;
		}
		announceQueue.push( text );
		if ( announceTimer ) {
			window.clearTimeout( announceTimer );
		}
		announceTimer = window.setTimeout( function () {
			announceEl.textContent = announceQueue.join( ' ' );
			announceQueue = [];
			announceTimer = null;
		}, 400 );
	}

	function setStatusLine( text ) {
		if ( statusLine ) {
			statusLine.textContent = text;
		}
	}

	/**
	 * Paint one of the four checks. `state` is one of STATE.*; `detail` is the
	 * plain-language sentence shown under it (never color alone — the state
	 * word and an icon both change).
	 *
	 * `seq` (#1219) is the run-token the caller was given when it started; a
	 * value that no longer matches runSeq means a later run has since taken
	 * over the docket, and this write is a stale run's answer arriving late —
	 * dropped rather than painted under the new subject. Callers outside a
	 * run's own async chain (resetChecks, settlePendingChecks, the module's
	 * own synchronous setup) omit it and always write.
	 */
	function setCheck( key, state, detail, seq ) {
		if ( undefined !== seq && seq !== runSeq ) {
			return;
		}
		var li = root.querySelector( '.sn-verify-check[data-check="' + key + '"]' );
		if ( ! li ) {
			return;
		}
		li.setAttribute( 'data-state', state );
		var stateEl = li.querySelector( '[data-role="state"]' );
		if ( stateEl ) {
			stateEl.textContent = ( ICON[ state ] || '' ) + ' ' + t( state );
		}
		var detailEl = li.querySelector( '[data-role="detail"]' );
		if ( detailEl && undefined !== detail ) {
			detailEl.textContent = detail;
		}
		// Initial pending states are visual scaffolding, not verdicts — announcing
		// them just pads the coalesced screen-reader message with noise.
		if ( STATE.PENDING !== state ) {
			announce( detail || t( state ) );
		}
		// The band trails the docket by design: recomputed from ALL four rows
		// after each one settles, so a mid-run repaint can never show a
		// verdict the rows below it do not support.
		paintVerdict();
	}

	/** Paint a { state, detail } verdict the core derived onto a check row. */
	function setVerdict( key, verdict, seq ) {
		setCheck( key, verdict.state, verdict.detail, seq );
	}

	/**
	 * fetch() with an AbortController timeout so a stalled/blocked origin
	 * (e.g. an un-updated CSP not yet allowing the ledger + mempool hosts)
	 * degrades to an explicit UNREACHABLE outcome instead of hanging forever.
	 * Resolves { ok, status, json } — never rejects; the caller reads `ok`.
	 */
	function fetchJSON( url ) {
		if ( ! url ) {
			return Promise.resolve( { ok: false, status: 0, json: null, timedOut: false } );
		}
		var controller = ( typeof AbortController !== 'undefined' ) ? new AbortController() : null;
		var timer = controller ? setTimeout( function () { controller.abort(); }, FETCH_TIMEOUT_MS ) : null;
		return fetch( url, { signal: controller ? controller.signal : undefined, credentials: 'omit' } )
			.then( function ( res ) {
				if ( timer ) {
					clearTimeout( timer );
				}
				if ( ! res.ok ) {
					return { ok: false, status: res.status, json: null, timedOut: false };
				}
				return res.json().then(
					function ( json ) { return { ok: true, status: res.status, json: json, timedOut: false }; },
					function () { return { ok: false, status: res.status, json: null, timedOut: false }; }
				);
			} )
			.catch( function ( err ) {
				if ( timer ) {
					clearTimeout( timer );
				}
				var timedOut = !! ( controller && controller.signal && controller.signal.aborted ) || 'AbortError' === ( err && err.name );
				return { ok: false, status: 0, json: null, timedOut: timedOut };
			} );
	}

	/** Feature-detect Ed25519 in SubtleCrypto. Never throws; resolves a bool. */
	function ed25519Supported() {
		if ( ! window.crypto || ! window.crypto.subtle || ! window.crypto.subtle.importKey ) {
			return Promise.resolve( false );
		}
		var probeKey = { kty: 'OKP', crv: 'Ed25519', x: 'AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA' };
		return window.crypto.subtle
			.importKey( 'jwk', probeKey, { name: 'Ed25519' }, false, [ 'verify' ] )
			.then( function () { return true; }, function () { return false; } );
	}

	/**
	 * Resolve a pasted value to { uid, version }. A bare id is used as-is
	 * (already same-origin by construction — it only ever addresses this
	 * site's own credential endpoint). A pasted link is only followed when it
	 * resolves, relative to the current page, to THIS SAME origin — a foreign
	 * link is rejected outright rather than fetched, so paste mode can never
	 * be turned into a fetch-anything-you-paste probe of another host.
	 */
	function resolvePasted( value ) {
		var raw = String( value || '' ).trim();
		if ( ! raw ) {
			return Promise.resolve( null );
		}
		if ( Core.UUID_SHAPE.test( raw ) ) {
			return Promise.resolve( { uid: raw.toLowerCase(), version: 0 } );
		}
		var url;
		try {
			url = new URL( raw, location.href );
		} catch ( e ) {
			return Promise.resolve( null );
		}
		if ( url.origin !== location.origin ) {
			setStatusLine( t( 'Only links to this site are supported here. Paste the note id instead, or open the note and use its own Verify link.' ) );
			return Promise.resolve( { handled: true } );
		}
		var twinUrl = Core.pastedTwinUrl( url.href );
		return fetchJSON( twinUrl ).then( function ( res ) {
			if ( ! res.ok || ! res.json ) {
				setStatusLine( t( 'That page has no public credential twin. Open the note and use its own Verify link.' ) );
				return { handled: true };
			}
			var ref = Core.resolveTwinRef( res.json, location.href );
			if ( ! ref ) {
				setStatusLine( t( 'That page\'s public twin carries no note id. Open the note and use its own Verify link.' ) );
				return { handled: true };
			}
			return ref;
		} );
	}

	/** Signature check: cross-check the key across all three origins, then verify. */
	function checkSignature( cred, didDoc, siteKeys, ledgerKeys, seq ) {
		return ed25519Supported().then( function ( supported ) {
			if ( ! supported ) {
				setCheck( 'signature', STATE.NOTE, t( 'This browser does not support Ed25519 verification, so it shows the credential\'s facts and links below instead of a pass/fail verdict.' ), seq );
				return null; // caller renders the fallback facts panel.
			}
			// The key this credential NAMES — never whichever key is currently
			// active. Passing three arguments here would resolve today's key for
			// a Note signed years ago, which is how a rotation turns correctly
			// signed work into a failed docket.
			var namedKeyId = ( cred && cred.proof && cred.proof.pubkey_id ) || '';
			var agreement = Core.deriveKeyAgreement( didDoc, siteKeys, ledgerKeys, namedKeyId );
			if ( agreement.verdict ) {
				setVerdict( 'signature', agreement.verdict, seq );
				return false;
			}

			var decoded = Core.decodeProofBytes( cred );
			if ( decoded.malformed ) {
				setVerdict( 'signature', decoded.verdict, seq );
				return false;
			}

			return window.crypto.subtle
				.importKey( 'jwk', agreement.jwk, { name: 'Ed25519' }, false, [ 'verify' ] )
				.then( function ( key ) {
					return window.crypto.subtle.verify( 'Ed25519', key, decoded.sigBytes, decoded.payloadBytes );
				} )
				.then( function ( valid ) {
					setVerdict( 'signature', Core.deriveSignatureVerdict( valid ), seq );
					return valid;
				} )
				.catch( function () {
					setCheck( 'signature', STATE.FAIL, t( 'The signature could not be verified.' ), seq );
					return false;
				} );
		} );
	}

	/**
	 * Has the publisher WITHDRAWN this record?
	 *
	 * Fetched from the ledger like everything else, and — critically — VERIFIED
	 * before it is honoured. An unverified retraction would be a denial-of-
	 * service on our own corpus: anyone able to serve a file at the retraction
	 * path could silence any record. So the same three steps the credential
	 * gets: the signed bytes must hash to the claimed content_hash, and the
	 * signature must verify under the key the retraction NAMES (resolved by id,
	 * never by whichever key is active).
	 *
	 * A retraction that fails any of those is NOT honoured — anyone able to serve
	 * a file could otherwise silence any record — and is NOT waved through
	 * either: silently ignoring it would convert an attacker-supplied file into
	 * a clean bill of health. It becomes UNKNOWN, which qualifies the verdict
	 * without failing it. Only a confirmed 404 is clean.
	 */
	function checkRetraction( uid, version, didDoc, siteKeys, ledgerKeys ) {
		var UNKNOWN = { retraction: null, unknown: true };
		if ( 'function' !== typeof Core.retractionUrl || ! window.crypto || ! window.crypto.subtle ) {
			return Promise.resolve( UNKNOWN ); // could not look: say so.
		}
		return fetchJSON( Core.retractionUrl( config.ledgerBase, uid, version ) ).then( function ( res ) {
			var found = Core.deriveRetraction( res, uid, version );
			if ( ! found.retraction ) {
				return Core.retractionOutcome( found, null );
			}
			var rec = res.json || {};
			var bytes;
			try {
				bytes = Core.base64ToBytes( rec.signed_payload_b64 );
			} catch ( e ) {
				return Core.retractionOutcome( found, null ); // present, unverifiable.
			}
			var agreement = Core.deriveKeyAgreement( didDoc, siteKeys, ledgerKeys, String( rec.pubkey_id || '' ) );
			if ( agreement.verdict || ! agreement.jwk ) {
				return Core.retractionOutcome( found, null );
			}
			return window.crypto.subtle.digest( 'SHA-256', bytes ).then( function ( digest ) {
				if ( Core.bytesToHex( new Uint8Array( digest ) ) !== String( rec.content_hash || '' ).toLowerCase() ) {
					return Core.retractionOutcome( found, false );
				}
				return window.crypto.subtle
					.importKey( 'jwk', agreement.jwk, { name: 'Ed25519' }, false, [ 'verify' ] )
					.then( function ( key ) {
						return window.crypto.subtle.verify( 'Ed25519', key, Core.base64ToBytes( rec.signature ), bytes );
					} )
					.then( function ( valid ) {
						return Core.retractionOutcome( found, !! valid );
					} )
					.catch( function () { return Core.retractionOutcome( found, null ); } );
			} );
		} ).catch( function () {
			return UNKNOWN; // a failed lookup is never a clean bill of health.
		} );
	}

	/** Content-hash check: SHA-256 of the signed payload bytes vs the credential's claim. */
	function checkContentHash( cred, seq ) {
		if ( ! window.crypto || ! window.crypto.subtle || ! window.crypto.subtle.digest ) {
			setCheck( 'content-hash', STATE.UNREACHABLE, t( 'This browser has no SHA-256 support to run this check with.' ), seq );
			return Promise.resolve( false );
		}
		var decoded = Core.decodeSignedPayloadBytes( cred );
		if ( decoded.malformed ) {
			setVerdict( 'content-hash', decoded.verdict, seq );
			return Promise.resolve( false );
		}

		return window.crypto.subtle.digest( 'SHA-256', decoded.payloadBytes ).then( function ( digest ) {
			var actual = Core.bytesToHex( new Uint8Array( digest ) );
			var verdict = Core.deriveContentHashVerdict( actual, Core.claimedContentHash( cred ) );
			setVerdict( 'content-hash', verdict, seq );
			return STATE.PASS === verdict.state;
		} );
	}

	/**
	 * Live-match check: never a FAIL (the core's deriveLiveMatchVerdict holds
	 * the semantic). This wrapper only fetches the twin and paints.
	 */
	function checkLiveMatch( cred, seq ) {
		var twinUrl = Core.liveMatchTwinUrl( cred );
		if ( ! twinUrl ) {
			setCheck( 'live-match', STATE.UNREACHABLE, t( 'This credential does not carry a live URL to compare against.' ), seq );
			return Promise.resolve();
		}
		// Same origin pin resolvePasted() enforces: the credential's claimed
		// live URL is attacker-influenceable data, so a foreign origin is
		// never fetched — skipping the comparison, not probing another host.
		var twinOrigin = '';
		try {
			twinOrigin = new URL( twinUrl, location.href ).origin;
		} catch ( e ) {
			twinOrigin = '';
		}
		if ( twinOrigin !== location.origin ) {
			setCheck( 'live-match', STATE.NOTE, t( 'This credential\'s live URL is not on this site, so the live comparison is skipped rather than fetching a foreign origin.' ), seq );
			return Promise.resolve();
		}
		return fetchJSON( twinUrl ).then( function ( res ) {
			if ( ! res.ok ) {
				setCheck( 'live-match', STATE.UNREACHABLE, t( 'Could not reach the live version of this note to compare.' ), seq );
				return;
			}
			setVerdict( 'live-match', Core.deriveLiveMatchVerdict( cred, res.json ), seq );
		} );
	}


	/**
	 * Proof walk (v9.87.0): render Core.deriveProofWalk() steps into the
	 * docket. Values via textContent (ledger/chain data is untrusted);
	 * hrefs only from the fixed explorer base the core builds. Section
	 * stays hidden until steps exist.
	 */
	function renderProofWalk( cred, ledgerRes, txRes, seq ) {
		if ( undefined !== seq && seq !== runSeq ) {
			return; // #1219: a stale run's walk must not paint over the new subject.
		}
		var section = document.querySelector( '[data-role="walk"]' );
		var list    = document.querySelector( '[data-role="walk-steps"]' );
		if ( ! section || ! list ) {
			return;
		}
		var steps = Core.deriveProofWalk( cred, ledgerRes, txRes, config.mempoolBase );
		list.textContent = '';
		steps.forEach( function ( step, i ) {
			var li = document.createElement( 'li' );
			li.className = 'sn-verify-walk-step';
			var no = document.createElement( 'span' );
			no.className = 'sn-verify-walk-no';
			no.setAttribute( 'aria-hidden', 'true' );
			no.textContent = ( i < 9 ? '0' : '' ) + ( i + 1 );
			var label = document.createElement( 'span' );
			label.className = 'sn-verify-walk-label';
			label.textContent = t( step.label );
			var value = document.createElement( 'code' );
			value.className = 'sn-verify-walk-value';
			if ( step.href ) {
				var a = document.createElement( 'a' );
				a.href = step.href;
				a.rel = 'noopener';
				a.target = '_blank';
				a.textContent = String( step.value );
				value.appendChild( a );
			} else {
				value.textContent = t( String( step.value ) );
			}
			var source = document.createElement( 'span' );
			source.className = 'sn-verify-walk-source';
			source.textContent = t( step.source );
			// v10.49.0: mirror the witness string onto an attribute so the
			// stylesheet can single out a site-vs-ledger hash DISAGREEMENT —
			// the loudest thing this section can report — without the JS
			// needing a second, drift-prone classification channel.
			source.setAttribute( 'data-source', step.source );
			li.appendChild( no );
			li.appendChild( label );
			li.appendChild( value );
			li.appendChild( source );
			list.appendChild( li );
		} );
		section.hidden = false;
	}

	/** Anchor check: the Bitcoin confirmation, cross-attested against the independent ledger record. */
	function checkAnchor( cred, uid, version, kind, seq ) {
		var plan = Core.deriveAnchorPlan( cred );
		if ( plan.verdict ) {
			setVerdict( 'anchor', plan.verdict, seq );
			return Promise.resolve();
		}
		var anchor   = plan.anchor;
		var evidence = plan.evidence;

		if ( 'block-only' === plan.mode ) {
			var ledgerOnlyUrl = Core.ledgerRecordUrl( config.ledgerBase, uid, version, evidence, kind );
			return fetchJSON( ledgerOnlyUrl ).then( function ( ledgerRes ) {
				var outcome = Core.deriveBlockOnlyAnchor( anchor, evidence, ledgerRes );
				if ( outcome.verdict ) {
					setVerdict( 'anchor', outcome.verdict, seq );
					renderProofWalk( cred, ledgerRes.ok && ledgerRes.json, null, seq );
					return;
				}
				var ledgerTxUrl = Core.mempoolTxStatusUrl( config.mempoolBase, outcome.followTxid );
				return fetchJSON( ledgerTxUrl ).then( function ( txRes2 ) {
					setVerdict( 'anchor', Core.deriveLedgerTxAnchor( anchor, outcome.blockNote, txRes2 ), seq );
					renderProofWalk( cred, ledgerRes.ok && ledgerRes.json, txRes2.ok && txRes2.json, seq );
				} );
			} );
		}

		var txStatusUrl = Core.mempoolTxStatusUrl( config.mempoolBase, anchor.txid );
		var ledgerUrl   = Core.ledgerRecordUrl( config.ledgerBase, uid, version, evidence, kind );

		return Promise.all( [ fetchJSON( txStatusUrl ), fetchJSON( ledgerUrl ) ] ).then( function ( results ) {
			setVerdict( 'anchor', Core.deriveTxAnchor( anchor, evidence, results[ 0 ], results[ 1 ] ), seq );
			renderProofWalk( cred, results[ 1 ].ok && results[ 1 ].json, results[ 0 ].ok && results[ 0 ].json, seq );
		} );
	}

	/** Unsupported-crypto fallback: the credential's own facts + links, no fake verdicts. */
	/**
	 * The withdrawal's REASONS.
	 *
	 * The verdict band says a record was withdrawn; that is the alarm, not the
	 * explanation. A reader told "Retracted" and nothing else has been left in a
	 * worse position than before they asked — they now know something is wrong
	 * and not what. The reason is the part they are owed.
	 *
	 * Every value is written with textContent. The prose arrives from the public
	 * ledger, and this page never assigns fetched text into the DOM as markup.
	 */
	function renderRetraction( retraction, uid, version ) {
		if ( ! retractionEl || ! retractionRowsEl ) {
			return;
		}
		retractionRowsEl.textContent = '';
		if ( retractionSrcEl ) {
			retractionSrcEl.textContent = '';
		}
		if ( ! retraction ) {
			retractionEl.hidden = true;
			return;
		}
		Core.retractionRows( retraction ).forEach( function ( row ) {
			var dt = document.createElement( 'dt' );
			dt.textContent = row[ 0 ];
			var dd = document.createElement( 'dd' );
			write( dd, row[ 1 ], row[ 2 ] );
			retractionRowsEl.appendChild( dt );
			retractionRowsEl.appendChild( dd );
		} );
		// The retraction is itself a signed, anchored record. Linking it is not
		// decoration: a reader must be able to check this withdrawal the same
		// way they checked the record it withdraws, rather than taking this
		// panel's word for it.
		if ( retractionSrcEl && 'function' === typeof Core.ledgerLinkHref ) {
			// PARSED and origin-pinned, not prefix-matched: this URL is built
			// from config.ledgerBase, which the page reads out of its own DOM,
			// and a scheme regex says nothing about where the link would go.
			// '' means render no link rather than a link we cannot vouch for.
			var href = Core.ledgerLinkHref( Core.retractionUrl( config.ledgerBase, uid, version ), config.ledgerBase );
			if ( href ) {
				var a = document.createElement( 'a' );
				a.setAttribute( 'href', href );
				a.rel = 'nofollow noopener';
				a.target = '_blank';
				a.textContent = t( 'Read the signed retraction record yourself' );
				retractionSrcEl.appendChild( a );
			}
		}
		retractionEl.hidden = false;
	}

	function renderFallbackFacts( cred ) {
		if ( ! factsEl ) {
			return;
		}
		var evidence = ( cred.evidence && cred.evidence[ 0 ] ) || {};
		var anchor = evidence.anchor || {};
		factsEl.hidden = false;
		factsEl.textContent = '';

		var lines = [
			t( 'Issuer: %1$s', cred.issuer || t( 'unknown' ) ),
			t( 'Signed: %1$s', cred.validFrom || t( 'unknown date' ) ),
			t( 'Content hash: %1$s', evidence.contentHash || t( 'unknown' ) ),
			t( 'Anchor status: %1$s', { confirmed: t( 'confirmed' ), pending: t( 'pending' ) }[ anchor.status ] || anchor.status || t( 'unknown' ) )
		];
		lines.forEach( function ( line ) {
			var p = document.createElement( 'p' );
			p.textContent = line;
			factsEl.appendChild( p );
		} );
		// The scheme guard lives in the core (isSafeExplorerUrl): http(s) only.
		if ( anchor.explorer && Core.isSafeExplorerUrl( anchor.explorer ) ) {
			var a = document.createElement( 'a' );
			a.href = anchor.explorer;
			a.rel = 'nofollow noopener';
			a.target = '_blank';
			a.textContent = t( 'View the anchor on the public Bitcoin ledger' );
			factsEl.appendChild( a );
		}
	}

	function resetChecks() {
		[ 'signature', 'content-hash', 'live-match', 'anchor' ].forEach( function ( key ) {
			setCheck( key, STATE.PENDING, '' );
		} );
		if ( factsEl ) {
			factsEl.hidden = true;
			factsEl.textContent = '';
		}
	}

	/** A run that dies before (or while) the checks resolve must not leave any
	 *  check blinking "pending" forever — settle every still-pending check to
	 *  UNREACHABLE so the docket reads as finished, honestly. */
	function settlePendingChecks( detail ) {
		[ 'signature', 'content-hash', 'live-match', 'anchor' ].forEach( function ( key ) {
			var li = root.querySelector( '.sn-verify-check[data-check="' + key + '"]' );
			if ( li && STATE.PENDING === li.getAttribute( 'data-state' ) ) {
				setCheck( key, STATE.UNREACHABLE, detail );
			}
		} );
	}

	/** Orchestrate the whole run for a resolved { uid, version, kind }. */
	function runVerification( uid, version, kind ) {
		var seq = ++runSeq;
		var isCurrent = function () {
			return seq === runSeq;
		};
		kind = kind || config.kind;

		// The link to the other language carries the note being checked.
		var other = root.querySelector( '.sn-verify-foot .sn-lang-switch__seg' );
		if ( other ) {
			other.search = '?note=' + encodeURIComponent( uid ) + ( version ? '&v=' + encodeURIComponent( version ) : '' ) + ( 'page' === kind ? '&kind=page' : '' );
		}

		resetChecks();
		// A retraction from a previous lookup must never carry over onto the
		// next record; stale here would withdraw an innocent Note.
		activeRetraction = null;
		renderRetraction( null );
		openVerdict( uid, version );
		setStatusLine( t( 'Fetching the credential…' ) );

		var credUrl = config.credentialBase.replace( /\/?$/, '' ) + '/' + encodeURIComponent( uid ) + ( version ? '?v=' + encodeURIComponent( version ) : '' );

		fetchJSON( credUrl ).then( function ( credRes ) {
			if ( ! isCurrent() ) {
				return 'stale'; // a later paste already opened its own verdict.
			}
			if ( ! credRes.ok ) {
				setStatusLine( Core.credentialFailureStatus( credRes.status ) );
				settlePendingChecks( t( 'Could not run: no credential to check.' ) );
				return 'failed'; // keep the specific status line — no "Done." overwrite
			}
			var cred = credRes.json;
			setStatusLine( t( 'Checking…' ) );

			var ledgerKeysUrl = Core.ledgerKeysUrl( config.ledgerBase );
			return Promise.all( [ fetchJSON( config.didUrl ), fetchJSON( config.keysUrl ), fetchJSON( ledgerKeysUrl ) ] ).then( function ( results ) {
				if ( ! isCurrent() ) {
					return 'stale'; // a later paste already opened its own verdict.
				}
				var didRes = results[ 0 ];
				var siteKeysRes = results[ 1 ];
				var ledgerKeysRes = results[ 2 ];

				if ( ! didRes.ok ) {
					setCheck( 'signature', STATE.UNREACHABLE, t( 'Could not reach this site\'s did document.' ), seq );
				}
				if ( ! ledgerKeysRes.ok ) {
					announce( t( 'Could not reach the independent ledger key copy. Signature verification continues without that cross-check.' ) );
				}

				var signatureDone = didRes.ok
					? checkSignature( cred, didRes.json, siteKeysRes.json, ledgerKeysRes.json, seq ).then( function ( ok ) {
							// null = Ed25519 unsupported, false = crypto FAIL: both
							// promise the facts/links panel, so both must render it.
							if ( ! ok && isCurrent() ) {
								renderFallbackFacts( cred );
							}
					  } )
					: Promise.resolve();

				var effectiveVersion = version || ( ( cred.evidence && cred.evidence[ 0 ] && cred.evidence[ 0 ].version ) || 0 );

				// The author's change class, beside the version on the meta line:
				// a label, not a fifth check (the signature does not cover it).
				var classNote = Core.changeClassNote( cred );
				if ( classNote && verdictMetaEl && isCurrent() ) {
					verdictMetaEl.textContent = noteLine( uid, effectiveVersion ) + ' · ' + classNote;
				}

				// Runs alongside the four checks, but it is not one of them: its
				// result outranks the docket rather than joining it, so it lands
				// in activeRetraction and repaints the band.
				var retractionDone = checkRetraction( uid, effectiveVersion, didRes.json, siteKeysRes.json, ledgerKeysRes.json )
					.then( function ( state ) {
						if ( ! isCurrent() ) {
							return;
						}
						activeRetraction = state;
						renderRetraction( state && state.retraction, uid, effectiveVersion );
						paintVerdict();
					} );

				return Promise.all( [ signatureDone, checkContentHash( cred, seq ), checkLiveMatch( cred, seq ), checkAnchor( cred, uid, effectiveVersion, kind, seq ), retractionDone ] );
			} );
		} ).then( function ( outcome ) {
			if ( isCurrent() && Core.shouldWriteDone( outcome ) ) {
				setStatusLine( t( 'Done.' ) );
			}
		} ).catch( function () {
			if ( ! isCurrent() ) {
				return;
			}
			setStatusLine( t( 'Something went wrong while running these checks.' ) );
			settlePendingChecks( t( 'This check could not be completed.' ) );
		} );
	}

	if ( form ) {
		form.addEventListener( 'submit', function ( evt ) {
			evt.preventDefault();
			var value = input ? input.value : '';
			resolvePasted( value ).then( function ( resolved ) {
				if ( resolved && resolved.uid ) {
					runVerification( resolved.uid, resolved.version, resolved.kind );
				} else if ( ! resolved && value.trim() ) {
					// resolved === {handled:true} means a specific status line was
					// already set — don't clobber it with the generic one.
					setStatusLine( t( 'That does not look like a note id or a link on this site.' ) );
				}
			} );
		} );
	}

	if ( config.note ) {
		if ( input ) {
			input.value = config.note;
		}
		runVerification( config.note, config.version );
	}
} )();
