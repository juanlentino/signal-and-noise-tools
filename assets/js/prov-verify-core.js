/**
 * Signal & Noise — Notes provenance verifier, PURE decision core.
 *
 * Extracted VERBATIM from assets/js/prov-verify.js (v9.79.2) so the five
 * same-day hotfixes' decision paths (9.73.1 → 9.75.1) are executable under
 * Node fixtures (tests/js/prov-verify-core.test.mjs) instead of only
 * string-grepped. Everything here is side-effect-free: text normalization,
 * payload-vs-twin comparison, ledger record interpretation, anchor-state
 * derivation, and verdict assembly. No DOM, no fetch, no WebCrypto — the
 * page file (assets/js/prov-verify.js) keeps all orchestration and rendering
 * and consumes this file's single global.
 *
 * Classic script, NOT an ES module: an IIFE assigning window.SNProvVerifyCore
 * (guarded so environments without window don't throw) plus a CommonJS export
 * guard so Node can require() the same file unmodified.
 *
 * A "verdict" is { state, detail }: `state` is one of STATE.*, `detail` the
 * plain-language sentence the page renders under the check. Functions that
 * may either settle or ask the caller to fetch more return { verdict } or a
 * follow-up instruction — the caller branches on which key is present.
 *
 * @since 9.79.2
 */
( function ( factory ) {
	'use strict';
	var api = factory();
	if ( typeof window !== 'undefined' ) {
		window.SNProvVerifyCore = api;
	}
	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = api;
	}
} )( function () {
	'use strict';

	/** The four check states. PASS/FAIL/UNREACHABLE are rendered as both text
	 *  and an icon (never color-only); NOTE is the informational, non-failing
	 *  outcome used by the live-match check and a still-pending anchor. */
	var STATE = {
		PENDING:     'pending',
		PASS:        'PASS',
		FAIL:        'FAIL',
		UNREACHABLE: 'UNREACHABLE',
		NOTE:        'NOTE'
	};

	/** The page's own sentences, English => the language it is drawn in. Empty
	 *  on the English page, where every sentence is said as it is written here.
	 *  assets/js/prov-verify.js hands them over before anything runs. */
	var words = {};
	function setWords( map ) {
		words = map || {};
	}

	/** A sentence in the page's language; %1$s, %2$s are what goes into it. */
	function t( sentence ) {
		var parts = arguments;
		var said  = Object.prototype.hasOwnProperty.call( words, sentence ) ? String( words[ sentence ] ) : sentence;
		return said.replace( /%(\d)\$s/g, function ( all, n ) { return String( parts[ n ] ); } );
	}

	/** Marks a sentence that stays in English here and goes through t() where it
	 *  is shown: the stylesheet reads it, or it is written before setWords(). */
	function later( sentence ) {
		return sentence;
	}

	/** The uid shape both the paste form and the ?note= prefill accept. */
	var UUID_SHAPE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

	/** Standard base64 (NOT base64url) -> bytes. proof.signedPayloadB64 and
	 *  proof.proofValue are both standard base64 (see inc/provenance-credential.php:
	 *  base64_encode($canonical) for the payload; the signature travels the
	 *  same base64 convention end to end — the worker's X-SN-Ed25519 header and
	 *  the stored commit['signature'] are both base64, never base64url or hex). */
	function base64ToBytes( b64 ) {
		var bin = atob( String( b64 || '' ) );
		var bytes = new Uint8Array( bin.length );
		for ( var i = 0; i < bin.length; i++ ) {
			bytes[ i ] = bin.charCodeAt( i );
		}
		return bytes;
	}

	/** Standard base64 -> TEXT, UTF-8 aware.
	 *
	 *  atob() alone returns a BINARY string — one character per byte — so a
	 *  UTF-8 multibyte character arrives as its separate bytes and renders as
	 *  mojibake ('—' becomes 'â€"'). Not cosmetic: the decoded payload feeds
	 *  deriveLiveMatchVerdict(), so on 2026-08-08 the live docket told readers
	 *  the Note "Start here" (whose text carries № U+2116) had been "edited
	 *  since signing" when it had not — a false provenance claim on the page
	 *  whose whole purpose is trustworthiness.
	 *
	 *  DELIBERATELY SEPARATE from base64ToBytes(): that one must keep returning
	 *  BYTES, because Ed25519 verification and SHA-256 hashing operate on the
	 *  signed bytes. Decoding text there would break checks 01 and 02. Text
	 *  paths call this; byte paths call that. */
	function base64ToUtf8( b64 ) {
		var bytes = base64ToBytes( b64 );
		if ( 'function' === typeof TextDecoder ) {
			return new TextDecoder( 'utf-8' ).decode( bytes );
		}
		// Fallback for engines without TextDecoder: percent-decode the bytes.
		var pct = '';
		for ( var i = 0; i < bytes.length; i++ ) {
			pct += '%' + ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 );
		}
		return decodeURIComponent( pct );
	}

	/** base64url (JWK 'x') -> bytes: restore the standard alphabet + padding. */
	function base64urlToBytes( b64url ) {
		var s = String( b64url || '' ).replace( /-/g, '+' ).replace( /_/g, '/' );
		while ( s.length % 4 ) {
			s += '=';
		}
		return base64ToBytes( s );
	}

	function bytesToHex( bytes ) {
		var out = '';
		for ( var i = 0; i < bytes.length; i++ ) {
			out += ( '0' + bytes[ i ].toString( 16 ) ).slice( -2 );
		}
		return out;
	}

	function bytesEqual( a, b ) {
		if ( ! a || ! b || a.length !== b.length ) {
			return false;
		}
		for ( var i = 0; i < a.length; i++ ) {
			if ( a[ i ] !== b[ i ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Strip a Note's live text down to the same comparison surface the signed
	 * payload's `content` field carries: markup removed, entities decoded,
	 * whitespace collapsed. This is a best-effort, browser-side approximation
	 * of the plugin's sn-normalize-v1 algorithm (inc/provenance-core.php) —
	 * good enough to say "unchanged" vs "edited"; it is NOT re-derived as the
	 * cryptographic input (the signature check verifies the signed bytes
	 * exactly as fetched, never this approximation). Regex-only — the raw
	 * text is never assigned into the DOM, so nothing here is ever parsed or
	 * executed as markup.
	 */
	function roughNormalize( raw ) {
		var s = String( raw || '' );
		// v13.4.0 note (sn-normalize-v2): no expansion pre-pass here, on
		// purpose. Both of this function's inputs are delimiter-free by
		// construction — signedContent is already-normalized payload prose,
		// and liveRaw is the twin's content_text, built from RENDERED
		// the_content (so a sidenote's words are already present as text).
		// Any future comparison over RAW post_content must use the ledger
		// repo's reference impl (normalize/sn-normalize-v2.mjs), never grow
		// a third copy here.
		s = s.replace( /<!--\s*\/?wp:[\s\S]*?-->/g, '' );
		s = s.replace( /<[^>]*>/g, '' );
		s = s
			.replace( /&#(\d+);/g, function ( m, dec ) { return String.fromCodePoint( parseInt( dec, 10 ) ); } )
			.replace( /&#x([0-9a-f]+);/gi, function ( m, hex ) { return String.fromCodePoint( parseInt( hex, 16 ) ); } )
			.replace( /&nbsp;/g, ' ' )
			.replace( /&quot;/g, '"' )
			.replace( /&#39;|&apos;/g, "'" )
			.replace( /&lt;/g, '<' )
			.replace( /&gt;/g, '>' )
			.replace( /&amp;/g, '&' ); // decode &amp; last so it never re-triggers the entities above.
		if ( 'function' === typeof s.normalize ) {
			s = s.normalize( 'NFC' );
		}
		s = s.replace( /\r\n?/g, '\n' );
		s = s
			.split( '\n' )
			.map( function ( line ) { return line.replace( /[ \t ]+/g, ' ' ).trim(); } )
			.join( '\n' );
		// Final collapse: ALL whitespace including newlines. The canonical
		// payload keeps its paragraph structure (35 lines) while the twin's
		// content_text is the document flattened to ONE line — line-preserving
		// comparison can never match them. "Same words in the same order" is
		// the honest match semantic; paragraph breaks carry no provenance.
		s = s.replace( /\s+/g, ' ' ).trim();
		return s;
	}

	/** The status line for a failed credential fetch. Specific copy — the
	 *  only context a dead run leaves besides the four UNREACHABLE stamps. */
	function credentialFailureStatus( status ) {
		return 404 === status ? t( 'No public credential exists for this Note.' ) : t( 'Could not reach this site\'s credential endpoint.' );
	}

	/** v9.75.1: only a run that actually ran may write the closing "Done." —
	 *  the 'failed' sentinel keeps the specific error status line on screen. */
	function shouldWriteDone( outcome ) {
		return 'failed' !== outcome;
	}

	/** Reader-facing names for the four checks, for the verdict's caveat clause. */
	var CHECK_NAMES = {
		'signature':    later( 'the signature' ),
		'content-hash': later( 'the content hash' ),
		'live-match':   later( 'the live-content match' ),
		'anchor':       later( 'the Bitcoin anchor' )
	};

	/** The order the caveat clause names checks in — the docket's own order. */
	var CHECK_ORDER = [ 'signature', 'content-hash', 'live-match', 'anchor' ];

	/** Join names as an English list: "a", "a and b", "a, b, and c". */
	function joinList( names ) {
		if ( names.length <= 1 ) {
			return names[ 0 ] || '';
		}
		if ( 2 === names.length ) {
			return t( '%1$s and %2$s', names[ 0 ], names[ 1 ] );
		}
		return t( '%1$s, and %2$s', names.slice( 0, -1 ).join( ', ' ), names[ names.length - 1 ] );
	}

	/**
	 * The whole page's answer, derived from the four check states — the one
	 * thing a verification page owes its reader, and the one thing the docket
	 * alone never said (a reader had to synthesize four stamps themselves).
	 *
	 * The two checks that can DISPROVE a credential are the signature and the
	 * content hash: together they say "signed by the published key, and the
	 * bytes are the ones that were signed". Live-match and anchor can only
	 * ADD confidence — a newer published version (live-match) or a missing
	 * aggregation txid (anchor) is a gap in corroboration, never a forgery.
	 * So the levels are deliberately three, not two:
	 *
	 *   fail      — a core check contradicted the credential.
	 *   pass      — all four agree.
	 *   qualified — the core checks passed; corroboration is incomplete.
	 *   unproven  — a core check could not be RUN (no verdict either way).
	 *   running   — at least one check has not settled.
	 *
	 * Pure: takes a { checkKey: STATE } map, returns
	 * { level, word, line, caveats } and never touches the DOM.
	 *
	 * @since 10.49.0
	 * @param {Object} states Map of check key to STATE.*.
	 * @return {Object} { level, word, line, caveats }.
	 */
	function deriveOverallVerdict( states, retractionState ) {
		var s = states || {};
		var get = function ( k ) { return s[ k ] || STATE.PENDING; };

		// Takes deriveRetraction()'s own shape: { retraction, unknown }. A
		// VERIFIED retraction is the only thing that withdraws a record; not
		// being able to find out is a separate, weaker fact that must still be
		// said out loud.
		var rs        = retractionState || {};
		var retraction = rs.retraction || null;
		// Saying nothing when the withdrawal status is unknown is the one
		// option that is not available: anyone who can block a single fetch
		// would then hide a retraction behind a clean "Authentic". Fail toward
		// uncertainty, never toward confidence.
		var withdrawalNote = rs.unknown
			? ' ' + t( 'Whether it has since been withdrawn could not be confirmed — the retraction record could not be read, so this is a missing answer rather than a clean bill.' )
			: '';

		// A retraction DOMINATES, before any check is consulted. It says the
		// publisher withdrew this record: it asserted something false. Every
		// cryptographic check can still pass — the bytes are intact and the
		// signature genuine; what is wrong is what they SAY. Averaging it in
		// with the four checks would let a withdrawn record read "Authentic",
		// which is the one sentence this page must never produce about a record
		// its own publisher has disavowed.
		if ( retraction ) {
			var when   = String( retraction.retracted_at || '' );
			var reason = String( retraction.what_was_wrong || '' );
			reason     = reason ? reason.charAt( 0 ).toUpperCase() + reason.slice( 1 ) + '.' : '';
			return {
				level:   'retracted',
				word:    t( 'Retracted' ),
				line:    ( when ? t( 'The publisher has withdrawn this record (%1$s).', when ) : t( 'The publisher has withdrawn this record.' ) ) + ' '
					+ ( reason ? reason + ' ' : '' )
					+ t( 'The signature and bytes may well be intact — what is withdrawn is the claim they carry, so do not rely on it.' ),
				quoted:  reason,
				caveats: []
			};
		}

		var caveats = CHECK_ORDER.filter( function ( k ) {
			var v = get( k );
			return STATE.PASS !== v && STATE.PENDING !== v;
		} );
		var caveatNames = joinList( caveats.map( function ( k ) { return t( CHECK_NAMES[ k ] ); } ) );

		if ( CHECK_ORDER.some( function ( k ) { return STATE.PENDING === get( k ); } ) ) {
			return { level: 'running', word: t( 'Checking' ), line: t( 'Running four independent checks in this browser.' ), caveats: caveats };
		}

		var core = [ 'signature', 'content-hash' ];
		if ( core.some( function ( k ) { return STATE.FAIL === get( k ); } ) ) {
			return {
				level:   'fail',
				word:    t( 'Not authentic' ),
				line:    t( 'A check contradicted this credential: %1$s did not hold. Treat this copy as unverified.', caveatNames ) + withdrawalNote,
				caveats: caveats
			};
		}
		if ( core.some( function ( k ) { return STATE.PASS !== get( k ); } ) ) {
			return {
				level:   'unproven',
				word:    t( 'Not proven' ),
				line:    t( 'The checks that would settle this could not be run: %1$s came back unavailable. This is a missing answer, not a failed one.', caveatNames ) + withdrawalNote,
				caveats: caveats
			};
		}
		if ( ! caveats.length ) {
			var cleanLine = t( 'Signed by the published key, byte-for-byte intact, matching what is published now, and anchored in the Bitcoin chain.' );
			// An unconfirmable withdrawal status cannot reach 'pass'. It is a
			// gap, so it qualifies rather than fails — the same rule the four
			// checks already follow for an unreachable leg.
			return {
				level:   rs.unknown ? 'qualified' : 'pass',
				word:    t( 'Authentic' ),
				line:    cleanLine + withdrawalNote,
				caveats: caveats
			};
		}
		return {
			level:   'qualified',
			word:    t( 'Authentic' ),
			line:    t( 'Signed by the published key and byte-for-byte intact. Corroboration is incomplete: %1$s could not be fully confirmed.', caveatNames ) + withdrawalNote,
			caveats: caveats
		};
	}

	/**
	 * Signature key cross-check across all three origins: the did document's
	 * JWK against this site's own key mirror AND the independent ledger copy.
	 * Returns { jwk } when every published copy agrees (the caller verifies
	 * with it), or { verdict } with the FAIL naming which pair disagrees.
	 */
	function deriveKeyAgreement( didDoc, siteKeys, ledgerKeys, keyId ) {
		// A credential is signed by exactly ONE key and names it (proof.pubkey_id
		// — the identity the Worker already writes onto every ledger record). When
		// the record names its key, THAT key is the one to verify against: resolve
		// it by id, out of the published set. Selecting "the active key" instead
		// checks every historical Note against today's key, so the first rotation
		// reports correctly-signed Notes as unverifiable. Selection is by ID, never
		// by position and never by status — and never "any key that agrees", which
		// would turn the published history into an allowlist that always finds
		// something.
		if ( keyId ) {
			return resolveNamedKey( siteKeys, ledgerKeys, keyId );
		}
		var vm = didDoc && didDoc.verificationMethod && didDoc.verificationMethod[ 0 ];
		var jwk = vm && vm.publicKeyJwk;
		if ( ! jwk || ! jwk.x ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'No public key is published at the did document, so there is nothing to verify against.' ) } };
		}
		// Every decode below is wrapped: a corrupted published key must be a
		// DISTINCT key-corrupt verdict, never an uncaught atob throw that the
		// caller can only render as generic UNREACHABLE noise.
		var didKeyBytes;
		try {
			didKeyBytes = base64urlToBytes( jwk.x );
		} catch ( e ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'Key corrupt: the did document\'s published key cannot be decoded.' ) } };
		}

		var siteKeyB64   = activeKeyB64( siteKeys );
		var ledgerKeyB64 = activeKeyB64( ledgerKeys );
		if ( siteKeyB64 ) {
			var siteKeyBytes;
			try {
				siteKeyBytes = base64ToBytes( siteKeyB64 );
			} catch ( e2 ) {
				return { verdict: { state: STATE.FAIL, detail: t( 'Key corrupt: this site\'s own key mirror copy cannot be decoded.' ) } };
			}
			if ( ! bytesEqual( didKeyBytes, siteKeyBytes ) ) {
				return { verdict: { state: STATE.FAIL, detail: t( 'Key mismatch: the did document and this site\'s own key mirror disagree.' ) } };
			}
		}
		if ( ledgerKeyB64 ) {
			var ledgerKeyBytes;
			try {
				ledgerKeyBytes = base64ToBytes( ledgerKeyB64 );
			} catch ( e3 ) {
				return { verdict: { state: STATE.FAIL, detail: t( 'Key corrupt: the independent ledger copy of the key cannot be decoded.' ) } };
			}
			if ( ! bytesEqual( didKeyBytes, ledgerKeyBytes ) ) {
				return { verdict: { state: STATE.FAIL, detail: t( 'Key mismatch: the did document and the independent ledger copy of the key disagree.' ) } };
			}
		}
		return { jwk: jwk };
	}

	/**
	 * Decode the proof's payload + signature bytes for the signature check.
	 * Malformed base64 must be a verdict, not an uncaught throw that strands
	 * the docket mid-run — this page's whole job is judging possibly-bad data.
	 */
	function decodeProofBytes( cred ) {
		var proof = ( cred && cred.proof ) || {};
		try {
			return {
				payloadBytes: base64ToBytes( proof.signedPayloadB64 ),
				sigBytes:     base64ToBytes( proof.proofValue )
			};
		} catch ( e ) {
			return { malformed: true, verdict: { state: STATE.FAIL, detail: t( 'This credential is malformed and cannot be decoded.' ) } };
		}
	}

	/**
	 * Decode ONLY the signed payload bytes for the content-hash check. A
	 * synchronous throw here would abort the whole Promise.all argument
	 * list in runVerification (checks 03 and 04 never even start) — decode
	 * failure is a FAIL verdict for THIS check, nothing more. Kept separate
	 * from decodeProofBytes: a corrupt proofValue must not fail the
	 * content-hash check, whose input is the payload alone.
	 */
	function decodeSignedPayloadBytes( cred ) {
		var proof = ( cred && cred.proof ) || {};
		try {
			return { payloadBytes: base64ToBytes( proof.signedPayloadB64 ) };
		} catch ( e ) {
			return { malformed: true, verdict: { state: STATE.FAIL, detail: t( 'This credential is malformed and cannot be decoded.' ) } };
		}
	}

	function deriveSignatureVerdict( valid ) {
		return {
			state:  valid ? STATE.PASS : STATE.FAIL,
			detail: valid
				? t( 'The Ed25519 signature matches the published key.' )
				: t( 'The signature does not match the published key. This credential cannot be trusted as-is.' )
		};
	}

	/** The credential's claimed content hash, 'sha256:' prefix stripped, lowercased. */
	function claimedContentHash( cred ) {
		var evidence = ( cred && cred.evidence && cred.evidence[ 0 ] ) || {};
		return String( evidence.contentHash || '' ).replace( /^sha256:/, '' ).toLowerCase();
	}

	function deriveContentHashVerdict( actualHex, claimed ) {
		var match = !! claimed && actualHex === claimed;
		return {
			state:  match ? STATE.PASS : STATE.FAIL,
			detail: match
				? t( 'The signed content hashes to exactly the value this credential claims.' )
				: t( 'The signed payload does not hash to the value this credential claims.' )
		};
	}

	/** The live twin URL for the credential's subject, or '' when the
	 *  credential carries no live URL to compare against. */
	function liveMatchTwinUrl( cred ) {
		var subject = ( cred && cred.credentialSubject ) || {};
		var url = String( subject.url || '' );
		if ( ! url ) {
			return '';
		}
		return url.replace( /\/?$/, '' ) + '.json';
	}

	/**
	 * Live-match verdict: never a FAIL. A mismatch just means the Note has
	 * moved on since this version was signed — a newer, also-signed version
	 * may already exist, so this is informational, not a failure of the
	 * credential in hand.
	 */
	function deriveLiveMatchVerdict( cred, twinJson ) {
		var evidence = ( cred.evidence && cred.evidence[ 0 ] ) || {};
		var signedContent = '';
		var decodeFailed = false;
		try {
			var payload = JSON.parse( base64ToUtf8( String( ( cred.proof && cred.proof.signedPayloadB64 ) || '' ) ) );
			signedContent = String( payload.content || '' );
		} catch ( e ) {
			decodeFailed = true;
		}
		if ( decodeFailed || ! signedContent ) {
			// An undecodable payload is NOT evidence of an edit — asserting
			// "edited since signing" here would claim something never established.
			return { state: STATE.NOTE, detail: t( 'The signed payload could not be decoded for comparison, so there is no edit claim either way.' ) };
		}
		// The theme's .json twin schema carries content_text / content_html —
		// there is NO bare `content` field (reading one made this check report
		// "edited since signing" on every Note, always; caught live 2026-07-21).
		// v14.7.1: content_signed first — the prose as signing sees it, which
		// the plugin adds to the twin. content_text is RENDERED, so a signed
		// Page's shortcode ("5 min read") reads as an edit against the literal
		// "[sn_reading_time]" the payload holds. Same fallback order as the
		// PHP integrity sweep.
		var liveRaw = ( twinJson && ( twinJson.content_signed || twinJson.content_text || twinJson.content || '' ) ) || '';
		var liveNormalized = roughNormalize( liveRaw );
		var matches = liveNormalized === roughNormalize( signedContent );
		// A full match is the good outcome this check exists to report — stamp
		// it PASS. Only the mismatch stays NOTE (honest post-edit dating, still
		// never a FAIL: a newer signed version may already exist).
		return {
			state:  matches ? STATE.PASS : STATE.NOTE,
			detail: matches
				? t( 'This matches the currently published content.' )
				: t( 'Content edited since signing. This credential proves version %1$s as of %2$s. A newer signed version may already exist.', evidence.version || '?', cred.validFrom || t( 'its signing date' ) )
		};
	}

	/**
	 * Anchor plan: settle the fetch-free verdicts (pending, unconfirmed), or
	 * tell the caller which fetch path to walk. 'block-only' is the NORMAL
	 * shape for most Notes: OTS block-anchored, with no aggregation
	 * transaction id extracted.
	 */
	function deriveAnchorPlan( cred ) {
		var evidence = ( cred && cred.evidence && cred.evidence[ 0 ] ) || {};
		var anchor = evidence.anchor || {};
		if ( 'pending' === anchor.status ) {
			return { verdict: { state: STATE.NOTE, detail: t( 'Awaiting Bitcoin confirmation. Not a failure, just not yet on-chain.' ) } };
		}
		if ( 'confirmed' !== anchor.status || ( ! anchor.txid && ! anchor.block ) ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'This credential does not carry a confirmed Bitcoin anchor.' ) } };
		}
		return { anchor: anchor, evidence: evidence, mode: anchor.txid ? 'txid' : 'block-only' };
	}

	/**
	 * Ledger directory per subject kind (v10.84.0). Mirrors SUBJECT_KINDS in the
	 * provenance Worker, which builds the same path server-side.
	 *
	 * A map to a FIXED LITERAL, never `kind + '/'`: the kind arrives from a page
	 * attribute, and interpolating it would let a crafted value walk out of the
	 * ledger root. Unknown or absent falls back to notes/, which is what every
	 * link minted before v10.84.0 means.
	 */
	var SUBJECT_ROOTS = { note: 'notes', page: 'pages' };

	/** Real ledger record path: <root>/<uid>/v<n>.json (never a flat file). */
	function ledgerRecordUrl( ledgerBase, uid, version, evidence, kind ) {
		var root = SUBJECT_ROOTS[ kind ] || SUBJECT_ROOTS.note;
		return String( ledgerBase || '' ).replace( /\/?$/, '' ) + '/' + root + '/' + encodeURIComponent( uid ) + '/v' + encodeURIComponent( version || ( evidence && evidence.version ) || 0 ) + '.json';
	}

	/** The staleness caveat a stated correct value must always carry. */
	var CORRECT_VALUE_CAVEAT = later( 'Do not treat this as current: it was correct on the retraction date and will change. Read the record and check it against a live verification yourself.' );

	/**
	 * The retraction, as reader-facing [label, value] rows.
	 *
	 * Ordered by what a reader actually wants: what was wrong FIRST. A panel
	 * that opens with dates and identifiers answers a question nobody asked and
	 * buries the one they did.
	 *
	 * Absent fields produce NO row rather than an empty one — a blank "Root
	 * cause:" reads as though we looked and found nothing, when the truth is
	 * that nothing was said.
	 *
	 * A stated correct value never renders without a staleness caveat. Published
	 * bare, a correct-at-the-time value becomes the next wrong number someone
	 * compares against months later, which is the failure this whole surface
	 * exists to stop repeating. The producer already attaches one; this is the
	 * last place that can catch a record minted before that rule, so it attaches
	 * one too rather than trusting upstream.
	 *
	 * @param {object|null} retraction
	 * @returns {Array<[string, string]>}
	 */
	function retractionRows( retraction ) {
		var r = retraction || {};
		var rows = [];
		// The third member is the part in the record's own words, which are English.
		var push = function ( label, value, quoted ) {
			var v = String( value == null ? '' : value ).trim();
			if ( v ) {
				rows.push( [ label, v, undefined === quoted ? v : quoted ] );
			}
		};

		push( t( 'What was wrong' ), r.what_was_wrong );
		push( t( 'What the record claimed' ), r.claimed );
		push( t( 'Root cause' ), r.root_cause );
		push( t( 'What changed since' ), r.what_changed );

		var correct = r.correct_value_at_retraction;
		if ( correct && 'object' === typeof correct ) {
			var parts = [];
			Object.keys( correct ).forEach( function ( k ) {
				if ( 'caveat' !== k ) {
					parts.push( k + ': ' + String( correct[ k ] ) );
				}
			} );
			if ( parts.length ) {
				var caveat = String( correct.caveat || '' ).trim();
				var value  = parts.join( '; ' );
				var full   = t( '%1$s — %2$s', value, caveat || t( CORRECT_VALUE_CAVEAT ) );
				push( t( 'Correct value at the time of retraction' ), full, caveat ? full : value );
			}
		}

		push( t( 'Retracted on' ), r.retracted_at, '' );
		return rows;
	}

	/**
	 * Turn a lookup (deriveRetraction) plus a verification result into the state
	 * the verdict consumes: { retraction, unknown }.
	 *
	 * Three inputs collapse to "unknown", and it is worth naming why each one is
	 * not simply ignored:
	 *
	 *   verified === false  a retraction is PRESENT and does not verify. It must
	 *                       not be honoured (anyone able to serve a file could
	 *                       otherwise silence any record) and must not be waved
	 *                       through either, because that converts a file an
	 *                       attacker supplied into a clean bill of health.
	 *   verified === null   verification could not be attempted at all.
	 *   unknown/mismatched  the lookup itself could not answer for THIS record.
	 *
	 * Only a confirmed 404 is clean. Everything else fails toward uncertainty.
	 *
	 * @param {{retraction: object|null, unknown?: boolean, mismatched?: boolean}} found
	 * @param {boolean|null} verified
	 * @returns {{retraction: object|null, unknown: boolean}}
	 */
	function retractionOutcome( found, verified ) {
		var f = found || {};
		if ( f.retraction ) {
			return true === verified
				? { retraction: f.retraction, unknown: false }
				: { retraction: null, unknown: true };
		}
		return { retraction: null, unknown: !! ( f.unknown || f.mismatched ) };
	}

	/**
	 * Where a retraction for this record would live.
	 *
	 * Kind-INDEPENDENT on purpose: notes/ and pages/ split records by subject
	 * kind, but a retraction names the record it withdraws inside its own
	 * payload, so it needs no directory to carry that meaning. One deterministic
	 * URL per record keeps the reader's lookup a single fetch, and keeps the
	 * lookup from depending on a kind resolution that has been wrong before
	 * (the v12.6.6 misfiling).
	 */
	function retractionUrl( ledgerBase, uid, version ) {
		return String( ledgerBase || '' ).replace( /\/?$/, '' )
			+ '/retractions/' + encodeURIComponent( String( uid || '' ) )
			+ '/v' + Number( version ) + '.json';
	}

	/**
	 * What the retraction path means for THIS record.
	 *
	 * The classification is the whole point, and it follows the rule the rest of
	 * this file already keeps: a PRESENT answer may contradict, an ABSENT one is
	 * a gap. Here the normal case is absence, so the two must not collapse —
	 *
	 *   404          nothing has been retracted. A REAL answer, and the common
	 *                one; the docket proceeds untouched.
	 *   unreachable  we could not find out. NEVER "not retracted": reading a
	 *                failed fetch as absence is exactly how a withdrawn record
	 *                would render as authentic to any reader whose network
	 *                blipped — or to anyone able to cause that blip.
	 *   mismatched   a retraction served here that names a DIFFERENT record
	 *                suppresses nothing. One stray file must not silence an
	 *                unrelated Note.
	 *
	 * Returns the payload for the CALLER to verify cryptographically. This
	 * function decides relevance, never authenticity: an unsigned retraction
	 * that withdrew a record would be a denial-of-service on our own corpus.
	 * It reads signed_payload_b64, the bytes whose hash and signature the
	 * caller checks, so what is shown is what is signed.
	 *
	 * @param {object} res     Fetch result { ok, status, json }.
	 * @param {string} uid     The subject uid being verified.
	 * @param {number} version The record version being verified.
	 * @returns {{retraction: object|null, unknown: boolean, mismatched: boolean}}
	 */
	function deriveRetraction( res, uid, version ) {
		var out  = { retraction: null, unknown: false, mismatched: false };
		var code = ( res && 'number' === typeof res.status ) ? res.status : 0;
		if ( 404 === code ) {
			return out; // a real answer: this record has not been retracted.
		}
		var rec = res && res.json;
		if ( ! rec || 'object' !== typeof rec ) {
			out.unknown = true;
			return out;
		}
		var payload;
		try {
			payload = JSON.parse( base64ToUtf8( rec.signed_payload_b64 ) ) || {};
		} catch ( e ) {
			payload = {}; // no readable signed text: malformed, as below.
		}
		if ( 'retraction' !== String( payload.kind || '' ) ) {
			out.unknown = true; // present but not a retraction: malformed, never "clean".
			return out;
		}
		if ( String( payload.note_uid || '' ) !== String( uid || '' )
			|| Number( payload.version ) !== Number( version ) ) {
			out.mismatched = true;
			return out;
		}
		out.retraction = payload;
		return out;
	}

	/**
	 * The entry a provenance-keys document publishes under exactly this key id,
	 * or null. Set membership by id — the successor to activeKeyB64() for any
	 * record that names its signing key.
	 */
	function keyEntryById( doc, keyId ) {
		var keys = doc && doc.keys;
		if ( ! keys || ! keys.length ) {
			return null;
		}
		for ( var i = 0; i < keys.length; i++ ) {
			if ( keys[ i ] && keys[ i ].id === keyId && keys[ i ].public_key_base64 ) {
				return keys[ i ];
			}
		}
		return null;
	}

	/**
	 * Standard base64 (both key mirrors) to the base64url a JWK x carries. The
	 * did document publishes the same live bytes in the other encoding, so this
	 * is a re-encoding, never a second source of truth.
	 */
	function b64ToB64url( b64 ) {
		return String( b64 ).replace( /\+/g, '-' ).replace( /\//g, '_' ).replace( /=+$/, '' );
	}

	/**
	 * Resolve the key a record NAMES out of this site's own key document, and
	 * return { jwk } for the caller to verify with, or { verdict } when the site
	 * does not list the key, when it is corrupt, or when the ledger copy, which
	 * is only compared, publishes other bytes for it. A key the record names and
	 * the site does not list is a FAIL, never a quiet fall back to whichever key
	 * is active; a site document that could not be read is UNREACHABLE.
	 */
	function resolveNamedKey( siteKeys, ledgerKeys, keyId ) {
		var siteEntry   = keyEntryById( siteKeys, keyId );
		var ledgerEntry = keyEntryById( ledgerKeys, keyId );
		if ( ! siteKeys ) {
			return { verdict: { state: STATE.UNREACHABLE, detail: t( 'Could not reach this site\'s own key document, so there is no key to verify this record with.' ) } };
		}
		if ( ! siteEntry ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'This record is signed by key "%1$s", which this site\'s own key document does not list. There is nothing to verify it against.', keyId ) } };
		}
		// The author's key countersigns ledger records and signs no note,
		// credential or retraction, so naming it here is a failure, not a pass.
		if ( 'author' === siteEntry.role ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'This record names key "%1$s", the author\'s countersigning key, which signs no notes.', keyId ) } };
		}
		if ( ledgerEntry && siteEntry.public_key_base64 !== ledgerEntry.public_key_base64 ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'Key mismatch: this site\'s own key mirror and the independent ledger copy publish different bytes for key "%1$s".', keyId ) } };
		}
		try {
			base64ToBytes( siteEntry.public_key_base64 );
		} catch ( e ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'Key corrupt: the published bytes for key "%1$s" cannot be decoded.', keyId ) } };
		}
		return { jwk: { kty: 'OKP', crv: 'Ed25519', x: b64ToB64url( siteEntry.public_key_base64 ) } };
	}

	/**
	 * The ACTIVE key out of a provenance-keys document.
	 *
	 * This used to read keys[ 0 ] directly. That was safe only while the array
	 * held exactly one key. Since the v10.77.0 schema (sn-provenance-keys-v2)
	 * the array also carries RETIRED keys with validity windows, so position
	 * stopped being a reliable way to say "the key in use" — a document that
	 * listed history first would have compared the did document against a
	 * retired key and reported a key mismatch on a perfectly healthy site.
	 *
	 * Selects by status, falling back to index 0 so a v1 document (no status
	 * field, one key) keeps verifying exactly as before.
	 */
	function activeKeyB64( doc ) {
		var keys = doc && doc.keys;
		if ( ! keys || ! keys.length ) {
			return undefined;
		}
		for ( var i = 0; i < keys.length; i++ ) {
			// The author's countersigning key is active too, and signs no note.
			if ( keys[ i ] && keys[ i ].status === 'active' && 'author' !== keys[ i ].role && keys[ i ].public_key_base64 ) {
				return keys[ i ].public_key_base64;
			}
		}
		// No row claims to be active: a v1 document, or one we do not understand.
		// Index 0 is the historical contract, not a guess at semantics.
		return keys[ 0 ] && keys[ 0 ].public_key_base64;
	}

	/** The ledger's key copy lives at keys/provenance-keys.json — NOT
	 *  keys/keys.json (the v9.73.1 live catch). */
	function ledgerKeysUrl( ledgerBase ) {
		return String( ledgerBase || '' ).replace( /\/?$/, '' ) + '/keys/provenance-keys.json';
	}

	/** The transaction a ledger record names for its block. A copy from before
	 *  the confirmation names the one it waited in, which can be another
	 *  calendar's, in another block: that one is not read. */
	function ledgerTxid( rec ) {
		var ots = ( rec && rec.ots ) || {};
		return 'pending' === ots.status ? '' : String( ots.bitcoin_txid || '' ).toLowerCase();
	}

	/**
	 * Proof walk (v9.87.0): the chain of custody from content hash to Bitcoin
	 * block, each step carrying its VALUE and its SOURCE label (site
	 * credential / independent ledger / Bitcoin chain) so the reader sees the
	 * independence, not just a verdict. Pure. Honest about gaps: a block-only
	 * proof says "not extracted", a missing leaf says "not recorded", and a
	 * site-vs-ledger hash disagreement is flagged, never averaged away.
	 *
	 * @param {object} cred        The Note credential (evidence[0].anchor + content_hash).
	 * @param {object} ledgerRec   The independent ledger record (may be null).
	 * @param {object} txRes       Mempool tx status (may be null).
	 * @param {string} mempoolBase Fixed explorer base for links.
	 * @returns {Array<{key:string,label:string,value:*,source:string,href:string|null}>}
	 */
	function deriveProofWalk( cred, ledgerRec, txRes, mempoolBase ) {
		var evidence = ( cred && cred.evidence && cred.evidence[ 0 ] ) || {};
		var anchor   = evidence.anchor || {};
		var rec      = ledgerRec || {};
		var ots      = rec.ots || {};

		var norm     = function ( h ) { return String( h || '' ).replace( /^sha256:/, '' ).toLowerCase(); };
		// The CREDENTIAL emits camelCase contentHash (inc/provenance-credential.php);
		// snake_case content_hash is the LEDGER record's shape. Read both, credential first.
		var siteHash = norm( evidence.contentHash || evidence.content_hash );
		var ledgerHash = norm( rec.content_hash );
		var hash     = ledgerHash || siteHash;
		var hashSource;
		if ( siteHash && ledgerHash ) {
			hashSource = siteHash === ledgerHash
				? later( 'site credential + independent ledger agree' )
				: later( 'DISAGREEMENT: site credential and ledger record carry different hashes (mismatch)' );
		} else {
			hashSource = ledgerHash ? later( 'independent ledger' ) : later( 'site credential' );
		}

		var leaf = String( rec.leaf_hash || '' );
		var txid = String( anchor.txid || ledgerTxid( rec ) ).toLowerCase();
		var base = String( mempoolBase || '' ).replace( /\/?$/, '' );

		var height = ( txRes && txRes.confirmed && txRes.block_height ) || anchor.block || ots.bitcoin_block || null;
		var blockSource = ( txRes && txRes.confirmed )
			? later( 'Bitcoin chain (mempool-confirmed)' )
			: ( ots.bitcoin_block ? later( 'independent ledger' ) : later( 'site credential' ) );

		return [
			{ key: 'content', label: later( 'Content hash' ), value: hash, source: hashSource, href: null },
			{ key: 'leaf', label: later( 'Ledger leaf hash' ), value: leaf || later( 'not recorded' ), source: leaf ? later( 'independent ledger' ) : later( 'independent ledger (absent)' ), href: null },
			{
				key: 'tx',
				label: later( 'Bitcoin transaction' ),
				value: txid || later( 'not extracted (block-only OpenTimestamps proof)' ),
				source: txid ? ( anchor.txid ? later( 'site credential' ) : later( 'independent ledger' ) ) : later( 'no aggregation txid in this proof' ),
				href: txid ? base + '/tx/' + encodeURIComponent( txid ) : null
			},
			{
				key: 'block',
				label: later( 'Bitcoin block' ),
				value: height || later( 'not recorded' ),
				source: blockSource,
				href: height ? base + '/block/' + encodeURIComponent( String( height ) ) : null
			}
		];
	}

	function mempoolTxStatusUrl( mempoolBase, txid ) {
		return String( mempoolBase || '' ).replace( /\/?$/, '' ) + '/tx/' + encodeURIComponent( txid ) + '/status';
	}

	/**
	 * Block-only (no-txid) anchor: interpret the ledger record. There is no
	 * tx to look up on the mempool explorer — a missing cross-check, never a
	 * contradiction (the same principle as the ledger schema guard in
	 * deriveTxAnchor). The ledger record can still cross-attest the content
	 * hash, so do that instead. Returns { verdict }, or { followTxid,
	 * blockNote } when the ledger supplies the aggregation transaction id the
	 * credential's own chain data predates AND its hash attests this content
	 * — the caller then completes the triangle via deriveLedgerTxAnchor.
	 */
	function deriveBlockOnlyAnchor( anchor, evidence, ledgerRes ) {
		var blockNote = t( 'Block-anchored via OpenTimestamps at block %1$s; no aggregation transaction id was extracted, so an independent mempool cross-check is not possible for this proof.', anchor.block );
		var rec2      = ( ledgerRes.ok && ledgerRes.json ) || {};
		var recHash2  = String( rec2.content_hash || '' ).replace( /^sha256:/, '' ).toLowerCase();
		var credHash2 = String( evidence.contentHash || '' ).replace( /^sha256:/, '' ).toLowerCase();
		if ( ! ledgerRes.ok ) {
			return { verdict: { state: STATE.NOTE, detail: blockNote + ' ' + t( 'The independent ledger record could not be reached to cross-attest the content hash.' ) } };
		}
		if ( recHash2 && credHash2 && recHash2 !== credHash2 ) {
			return { verdict: { state: STATE.FAIL, detail: t( 'The independent ledger record contradicts this credential\'s content hash.' ) } };
		}
		// The ledger may carry the aggregation txid the credential's own
		// chain data predates. When it does AND its hash attests this
		// content, complete the triangle: mempool must confirm the
		// ledger-supplied tx at the very block this credential claims.
		var recTxid2 = ledgerTxid( rec2 );
		if ( recTxid2 && recHash2 && recHash2 === credHash2 ) {
			return { followTxid: recTxid2, blockNote: blockNote };
		}
		return { verdict: { state: STATE.NOTE, detail: blockNote + ( recHash2 && recHash2 === credHash2 ? ' ' + t( 'The independent ledger record attests the same content hash.' ) : '' ) } };
	}

	/** Triangle completion: the ledger-supplied tx must confirm at the very
	 *  block this credential claims before the anchor may PASS. */
	function deriveLedgerTxAnchor( anchor, blockNote, txRes2 ) {
		if ( ! txRes2.ok ) {
			return { state: STATE.NOTE, detail: blockNote + ' ' + t( 'The independent ledger record attests the same content hash (its transaction could not be cross-checked on the mempool explorer).' ) };
		}
		var confirmed2 = !! ( txRes2.json && txRes2.json.confirmed );
		var blockOk2 = confirmed2 && txRes2.json.block_height === anchor.block;
		if ( blockOk2 ) {
			return { state: STATE.PASS, detail: t( 'The ledger record supplies the aggregation transaction; Bitcoin confirms it at block %1$s, and the ledger attests the same content hash (an attestation, not a cryptographic inclusion proof).', anchor.block ) };
		}
		return { state: STATE.FAIL, detail: t( 'The ledger-supplied transaction does not confirm at the block this credential claims.' ) };
	}

	/** Txid-carrying anchor: mempool confirmation + ledger cross-attestation. */
	function deriveTxAnchor( anchor, evidence, txRes, ledgerRes ) {
		if ( ! txRes.ok ) {
			return { state: STATE.UNREACHABLE, detail: t( 'Could not reach the mempool explorer to confirm this anchor.' ) };
		}
		var confirmed = !! ( txRes.json && txRes.json.confirmed );
		var blockOk = ! anchor.block || ( txRes.json && txRes.json.block_height === anchor.block );
		if ( ! confirmed || ! blockOk ) {
			return { state: STATE.FAIL, detail: t( 'The Bitcoin transaction does not confirm the block this credential claims.' ) };
		}
		if ( ! ledgerRes.ok ) {
			return { state: STATE.UNREACHABLE, detail: t( 'Bitcoin confirms the anchor, but the independent ledger record could not be reached to cross-attest it.' ) };
		}
		// Real ledger record shape (notes/<uid>/v<n>.json): content_hash at the
		// top level, the txid nested under ots. Keep the legacy top-level txid
		// as a fallback so a future flattening doesn't break the check.
		var rec        = ledgerRes.json || {};
		var anchorTxid = String( anchor.txid || '' ).toLowerCase();
		var recTxid    = String( ( rec.ots && rec.ots.bitcoin_txid ) || rec.bitcoin_txid || '' ).toLowerCase();
		var recHash    = String( rec.content_hash || '' ).replace( /^sha256:/, '' ).toLowerCase();
		var credHash   = String( evidence.contentHash || '' ).replace( /^sha256:/, '' ).toLowerCase();
		if ( ! recTxid && ! recHash ) {
			// A record that carries no comparable fields is a schema mismatch,
			// not a contradiction — never render it as FAIL.
			return { state: STATE.UNREACHABLE, detail: t( 'Bitcoin confirms the anchor, but the ledger record carries no comparable fields to cross-attest it (schema mismatch).' ) };
		}
		// A PRESENT field that disagrees is a contradiction; an ABSENT field
		// is a gap. Only contradictions may FAIL.
		if ( ( recTxid && recTxid !== anchorTxid ) || ( recHash && credHash && recHash !== credHash ) ) {
			return { state: STATE.FAIL, detail: t( 'Bitcoin confirms a transaction, but the independent ledger record does not tie it to this same content.' ) };
		}
		var ledgerTiesIt = recTxid === anchorTxid && '' !== recHash && recHash === credHash;
		return {
			state:  ledgerTiesIt ? STATE.PASS : STATE.NOTE,
			detail: ledgerTiesIt
				? t( 'Confirmed on Bitcoin and attested by the independent ledger record (this is an attestation, not a cryptographic inclusion proof).' )
				: t( 'Confirmed on Bitcoin; the ledger record partially attests it (one field is absent from the record) with no contradiction found.' )
		};
	}

	/** A pasted same-origin page URL's twin address: fragment/query stripped,
	 *  trailing slash normalized, '.json' appended. */
	function pastedTwinUrl( href ) {
		return String( href || '' ).replace( /[#?].*$/, '' ).replace( /\/?$/, '' ) + '.json';
	}

	/**
	 * Resolve a fetched twin to { uid, version }, or null when the twin
	 * carries no note id. The exact key the theme's content twin uses for its
	 * provenance ref isn't pinned across repos, so probe the plausible shapes.
	 */
	function resolveTwinRef( twinJson, baseHref ) {
		var j = twinJson || {};
		var uid =
			( j.provenance && j.provenance.note_uid ) ||
			j.note_uid ||
			( j.provenance && j.provenance.uid ) ||
			'';
		var version = 0;
		// v10.84.0 gave verify_url a &kind= for anything that is not a note
		// ('note' is the pre-v10.84.0 default, carried by every older link and
		// every twin whose verify_url omits the param). Read it whenever the
		// URL is available — a twin that already emits note_uid directly may
		// still be a page, so this is not folded into the uid-less branch below.
		var kind = 'note';
		var vu   = null;
		if ( j.provenance && j.provenance.verify_url ) {
			try {
				vu   = new URL( j.provenance.verify_url, baseHref );
				kind = vu.searchParams.get( 'kind' ) || 'note';
			} catch ( e ) {
				vu = null; // malformed URL: keep the 'note' default, fall through below.
			}
		}
		if ( ! uid && vu ) {
			// The one provenance field every deployed twin DOES carry is its own
			// verify_url ("/verify?note=<uid>&v=<n>") — read the uid back out of
			// it, so pasting a Note URL works against twins that predate the
			// theme emitting note_uid directly.
			uid     = vu.searchParams.get( 'note' ) || '';
			version = parseInt( vu.searchParams.get( 'v' ) || '0', 10 ) || 0;
		}
		if ( ! uid ) {
			return null;
		}
		return { uid: String( uid ).toLowerCase(), version: version, kind: kind };
	}

	/** Above this many words per side the LCS table is not worth building —
	 *  the caller renders a "too large to diff" note instead. */
	var DIFF_MAX_WORDS = 4000;

	/**
	 * Word-level diff of two content_text payloads (the /verify version-compare
	 * docket). PURE: split both sides on whitespace, LCS over the word arrays,
	 * emit runs of { op: 'same'|'del'|'add', text } with consecutive same-op
	 * words joined by single spaces. Returns null when either side exceeds
	 * DIFF_MAX_WORDS (quadratic table — refuse honestly rather than hang the
	 * page). The output is DATA ONLY — the UI asset builds DOM via
	 * createElement/textContent, never markup from these strings.
	 */
	function diffWords( aText, bText ) {
		var a = String( aText || '' ).split( /\s+/ ).filter( function ( w ) { return '' !== w; } );
		var b = String( bText || '' ).split( /\s+/ ).filter( function ( w ) { return '' !== w; } );
		if ( a.length > DIFF_MAX_WORDS || b.length > DIFF_MAX_WORDS ) {
			return null;
		}
		// LCS length table (single allocation, (a+1)x(b+1)).
		var w = b.length + 1;
		var table = new Array( ( a.length + 1 ) * w );
		var i, j;
		for ( j = 0; j <= b.length; j++ ) {
			table[ j ] = 0;
		}
		for ( i = 1; i <= a.length; i++ ) {
			table[ i * w ] = 0;
			for ( j = 1; j <= b.length; j++ ) {
				table[ i * w + j ] = a[ i - 1 ] === b[ j - 1 ]
					? table[ ( i - 1 ) * w + ( j - 1 ) ] + 1
					: Math.max( table[ ( i - 1 ) * w + j ], table[ i * w + ( j - 1 ) ] );
			}
		}
		// Backtrack into reversed op list.
		var ops = [];
		i = a.length;
		j = b.length;
		while ( i > 0 && j > 0 ) {
			if ( a[ i - 1 ] === b[ j - 1 ] ) {
				ops.push( { op: 'same', text: a[ i - 1 ] } );
				i--; j--;
			} else if ( table[ ( i - 1 ) * w + j ] > table[ i * w + ( j - 1 ) ] ) {
				// Strict >: on a tie take the add branch first, so a plain
				// substitution reads del-then-add after the final reverse.
				ops.push( { op: 'del', text: a[ i - 1 ] } );
				i--;
			} else {
				ops.push( { op: 'add', text: b[ j - 1 ] } );
				j--;
			}
		}
		while ( i > 0 ) { ops.push( { op: 'del', text: a[ i - 1 ] } ); i--; }
		while ( j > 0 ) { ops.push( { op: 'add', text: b[ j - 1 ] } ); j--; }
		ops.reverse();
		// Merge consecutive same-op words into runs.
		var runs = [];
		ops.forEach( function ( o ) {
			var last = runs[ runs.length - 1 ];
			if ( last && last.op === o.op ) {
				last.text += ' ' + o.text;
			} else {
				runs.push( { op: o.op, text: o.text } );
			}
		} );
		return runs;
	}

	/** The one raw URL sink in an otherwise textContent-only renderer:
	 *  http(s) only, so a poisoned credential can't plant a javascript: link. */
	/**
	 * The href for a link this page offers into the ledger — or '' for anything
	 * it will not vouch for.
	 *
	 * isSafeExplorerUrl() tests a PREFIX with a regex. That is enough for the
	 * anchor-explorer link, whose URL arrives inside fetched JSON, but not here:
	 * this URL is built from `ledgerBase`, which the page reads out of its own
	 * DOM (a data attribute). A scheme check says nothing about WHERE the link
	 * goes, and a regex is not something a static analyser — or a reader — can
	 * verify at a glance.
	 *
	 * So this PARSES, requires https, and pins the ORIGIN to the configured
	 * ledger. A link the page hands a reader now cannot leave the ledger it
	 * claims to be quoting, whatever the attribute said. Fails closed on
	 * anything unparseable, including the base.
	 *
	 * @param {string} url
	 * @param {string} ledgerBase
	 * @returns {string} the href, or '' to render no link at all.
	 */
	function ledgerLinkHref( url, ledgerBase ) {
		var target;
		var base;
		try {
			target = new URL( String( url ) );
			base   = new URL( String( ledgerBase ) );
		} catch ( e ) {
			return '';
		}
		if ( 'https:' !== target.protocol || 'https:' !== base.protocol ) {
			return '';
		}
		if ( target.origin !== base.origin ) {
			return '';
		}
		return target.href;
	}

	function isSafeExplorerUrl( url ) {
		return /^https?:\/\//i.test( String( url ) );
	}

	/**
	 * The author's change class for this version, as a sentence for the verdict
	 * line, or '' when unclassified or unknown. The class rides in evidence
	 * outside signedPayloadB64, so it is presented as the author's label and
	 * never as part of what the checks verify (2026-10-17).
	 */
	var CHANGE_CLASS_PHRASES = {
		reading_aid: later( 'a reading aid' ),
		correction:  later( 'a correction' ),
		copy:        later( 'a copy edit' ),
		claim:       later( 'a change to a claim' )
	};
	function changeClassNote( cred ) {
		var ev     = cred && cred.evidence && cred.evidence[ 0 ];
		var phrase = ev && Object.prototype.hasOwnProperty.call( CHANGE_CLASS_PHRASES, ev.changeClass ) ? CHANGE_CLASS_PHRASES[ ev.changeClass ] : '';
		return phrase ? t( 'the author labels this version %1$s; the label is not part of what is verified', t( phrase ) ) : '';
	}

	return {
		STATE:                    STATE,
		setWords:                 setWords,
		t:                        t,
		UUID_SHAPE:               UUID_SHAPE,
		base64ToBytes:            base64ToBytes,
		base64ToUtf8:             base64ToUtf8,
		base64urlToBytes:         base64urlToBytes,
		bytesToHex:               bytesToHex,
		bytesEqual:               bytesEqual,
		roughNormalize:           roughNormalize,
		credentialFailureStatus:  credentialFailureStatus,
		shouldWriteDone:          shouldWriteDone,
		deriveOverallVerdict:     deriveOverallVerdict,
		deriveRetraction:         deriveRetraction,
		retractionUrl:            retractionUrl,
		retractionOutcome:        retractionOutcome,
		retractionRows:           retractionRows,
		deriveKeyAgreement:       deriveKeyAgreement,
		decodeProofBytes:         decodeProofBytes,
		decodeSignedPayloadBytes: decodeSignedPayloadBytes,
		deriveSignatureVerdict:   deriveSignatureVerdict,
		claimedContentHash:       claimedContentHash,
		deriveContentHashVerdict: deriveContentHashVerdict,
		liveMatchTwinUrl:         liveMatchTwinUrl,
		deriveLiveMatchVerdict:   deriveLiveMatchVerdict,
		deriveAnchorPlan:         deriveAnchorPlan,
		ledgerRecordUrl:          ledgerRecordUrl,
		SUBJECT_ROOTS:            SUBJECT_ROOTS,
		ledgerKeysUrl:            ledgerKeysUrl,
		activeKeyB64:             activeKeyB64,
		resolveNamedKey:          resolveNamedKey,
		mempoolTxStatusUrl:       mempoolTxStatusUrl,
		deriveBlockOnlyAnchor:    deriveBlockOnlyAnchor,
		deriveLedgerTxAnchor:     deriveLedgerTxAnchor,
		deriveTxAnchor:           deriveTxAnchor,
		deriveProofWalk:          deriveProofWalk,
		DIFF_MAX_WORDS:           DIFF_MAX_WORDS,
		diffWords:                diffWords,
		pastedTwinUrl:            pastedTwinUrl,
		resolveTwinRef:           resolveTwinRef,
		ledgerLinkHref:           ledgerLinkHref,
		isSafeExplorerUrl:        isSafeExplorerUrl,
		changeClassNote:          changeClassNote
	};
} );
