/**
 * Signal & Noise Tools — desktop-mode command bindings.
 *
 * Registered as the 'sn-desktop-mode' WP script handle in
 * inc/desktop-mode-integration.php and loaded by desktop-mode when any
 * SN command is invoked.
 *
 * Pattern: each PHP-registered command has a matching wp.desktop.
 * registerCommand({ slug, run }) call here that attaches the JS callback.
 * Maintenance commands hit REST via wp.apiFetch (auto _wpnonce);
 * Navigation commands open a window (the plugin's native remap first, then
 * the palette's own ctx.openInWindow); Info commands read from
 * window.snDesktopData (localized in PHP) and dispatch a toast. Every run()
 * returns the message it toasted, so the palette paints the answer too.
 *
 * Gracefully no-ops if neither wp.desktop nor wp.os is available (defensive
 * — script shouldn't be loaded in that case, but better safe).
 *
 * @since plugin v1.15.0
 */
( function boot() {
	'use strict';

	// 2026-10-12 audit: a failure says what happened in words, never a
	// function name. snt-ability-run.js is the script that reads the site.
	var NO_RUNNER = 'the S&N status reader did not load; reload the desktop';

	// Review on #2023: S&N's own danger confirms opened from outside an S&N
	// window (SN Systems' Clear DB overrides, SN: Full reset) arm this right
	// before wp.os.confirm, and the next <os-confirm-dialog> the shell appends
	// to <body> is marked `data-snt-dialog`, once, so assets/snt-confirm-ink.css
	// gives its label readable ink (it was white on #ff5a5a, 3.0:1). Defined
	// before the boot gates, so a card can call it while the shell is loading.
	// It returns its disarm: a caller disarms when the confirm throws, rejects
	// or settles (the dialog is appended before it settles), so a confirm that
	// never opened cannot leave the mark on a later, unrelated dialog.
	if ( typeof window !== 'undefined' ) {
		window.sntMarkNextDialog = function () {
			if ( typeof MutationObserver !== 'function' || ! document.body ) {
				return function () {};
			}
			var watch = new MutationObserver( function ( records ) {
				for ( var i = 0; i < records.length; i++ ) {
					var added = records[ i ].addedNodes || [];
					for ( var j = 0; j < added.length; j++ ) {
						if ( 'OS-CONFIRM-DIALOG' === added[ j ].nodeName ) {
							added[ j ].setAttribute( 'data-snt-dialog', '' );
							watch.disconnect();
							return;
						}
					}
				}
			} );
			watch.observe( document.body, { childList: true } );
			return function () { watch.disconnect(); };
		};
	}

	// v10.43.0 — OpenStation rename compat (REJECT #11 MEDIUM fix):
	// SELF-SUFFICIENT, not order-dependent on the external
	// assets/desktop-mode-os-compat.js prelude having run first.
	// desktop-mode's own lazy command-sync loader injects this script's
	// <script src="..."> tag directly by URL (same gap as the widget
	// files' lazy loading — see docs/openstation-compat.md), so under a
	// post-#475 mid-session shell activation this file can run BEFORE the
	// external prelude ever does, leaving only window.wp.os set. Accept
	// EITHER name, then alias window.wp.desktop from window.wp.os locally
	// so every one of the 65 window.wp.desktop.* call sites below keeps
	// working unchanged regardless of which naming family (or ordering)
	// is live.
	//
	// v11.7.1 — ACCEPTING EITHER NAME WAS NOT ENOUGH: neither name exists yet.
	// Measured live on OpenStation v1.1.0 — the shell bundle that installs
	// window.wp.os (`desktop.min.js`) is loaded with `defer`; this file is not.
	// Deferred scripts execute after EVERY non-deferred script, so the shell
	// that appears earlier in the document (DOM index 56) runs LAST, after ours
	// (89). Both gates below then failed, this file returned, and all 22
	// commands were silently dead — no error, no symptom, until someone opened
	// Cmd+K and looked. wp_register_script dependency edges order the printed
	// MARKUP, not the EXECUTION: once a dependency defers and its dependent
	// does not, the edge is inverted at runtime and no amount of dependency
	// declaration fixes it.
	//
	// So a failed gate now SCHEDULES A RETRY instead of giving up. This IIFE is
	// named and simply re-invokes itself once the shell can exist; the body
	// below is untouched and unreachable until a gate actually passes, so a
	// retry cannot double-register.
	function retryLater() {
		if ( boot._scheduled || typeof window === 'undefined' ) {
			return;
		}
		boot._scheduled = true;
		// OpenStation installs an early `wp.os` shim carrying whenReady BEFORE
		// its full API merges onto that same object. If the shim is already
		// here, its own readiness signal beats guessing at document events.
		if ( window.wp && window.wp.os && typeof window.wp.os.whenReady === 'function' ) {
			window.wp.os.whenReady( boot );
			return;
		}
		if ( typeof document === 'undefined' || ! document.addEventListener ) {
			return;
		}
		if ( 'loading' === document.readyState ) {
			// Deferred scripts are all guaranteed to have executed by the time
			// DOMContentLoaded fires, which makes this the earliest moment a
			// deferred shell bundle is certain to have installed wp.os. This is
			// the load-strategy-independent hook: it holds whether upstream
			// ships the bundle deferred, async, or classic.
			document.addEventListener( 'DOMContentLoaded', boot );
		} else {
			// Already past parsing — the lazy mid-session injection path, where
			// the shell that injected us necessarily exists. One macrotask is
			// enough to clear an in-flight assignment.
			window.setTimeout( boot, 0 );
		}
	}

	if ( typeof window === 'undefined' || ! window.wp || ( ! window.wp.desktop && ! window.wp.os ) ) {
		retryLater();
		return;
	}
	window.wp.desktop = window.wp.desktop || window.wp.os;
	if ( typeof window.wp.desktop.registerCommand !== 'function' ) {
		retryLater();
		return;
	}

	var data = window.snDesktopData || {};
	var pages = data.pages || {};
	// v6.55.0: the /cmd/<action> maintenance route is retired in favour of the
	// per-command ability run-paths. Map each legacy action to its ability slug.
	// v7.7.2: transport via window.sntAbilityRun (annotation-derived verbs;
	// the old always-POST callRest 405'd every readonly/destructive+idempotent
	// ability once the run controller enforced verbs).
	var CMD_ABILITY = {
		// v7.7.0: force-check + full-reset migrated to their consolidated
		// replacements (the force-check-updates / full-reset abilities were
		// removed in v8.0.0) — the behavior difference rides in CMD_INPUT.
		// The left-hand keys are LOCAL command names, not ability slugs.
		'force-check':     'get-deploy-status',
		'purge-caches':    'purge-all-caches',
		'clear-overrides': 'clear-template-overrides',
		'full-reset':      'purge-all-caches',
	};
	// Per-command input for the consolidated abilities. POST body input is
	// JSON-decoded by the run controller (unlike GET ?input=), and callRest
	// always POSTs, so this is safe for every command here.
	var CMD_INPUT = {
		'force-check': { force_refresh: true },
		'full-reset':  { include_template_overrides: true },
	};

	/**
	 * Toast helper. 17.4.4 (#1606): wp.os.showToast (Stable in OpenStation's
	 * JavaScript reference) paints at the top of the shell. The old target,
	 * wp.os.notify, is the PWA browser-notification entry, and its first guard
	 * drops any intent with no `title`, so every one of these toasts was a
	 * no-op. Returns the message so a command's run() can hand it back to the
	 * palette as its answer. `type` only reaches the wp.data fallback.
	 */
	function toast( message, type ) {
		type = type || 'success';
		var os = window.wp.os || window.wp.desktop;
		if ( os && typeof os.showToast === 'function' ) {
			os.showToast( { message: String( message ) } );
			return message;
		}
		// Fallback: dispatch a WP notice via the standard data store.
		if ( window.wp.data && window.wp.data.dispatch && window.wp.data.dispatch( 'core/notices' ) ) {
			window.wp.data.dispatch( 'core/notices' ).createNotice( type, message, { isDismissible: true } );
			return message;
		}
		// Last resort: console (never alert).
		// eslint-disable-next-line no-console
		console.log( '[SN]', message );
		return message;
	}

	/**
	 * REST helper using wp.apiFetch (auto _wpnonce header from
	 * wp-api-fetch dependency).
	 */
	function callRest( action ) {
		if ( ! window.sntAbilityRun ) {
			toast( 'The command did not run: ' + NO_RUNNER + '.', 'error' );
			return Promise.reject( new Error( 'no sntAbilityRun' ) );
		}
		return window.sntAbilityRun( CMD_ABILITY[ action ] || action, CMD_INPUT[ action ] );
	}

	/**
	 * Navigation helper. 17.4.4 (#1606): a window, never a page load. On the
	 * shell document `location.href` was a top-frame load: admin_init
	 * redirected back into the shell with the URL as its target, the desktop
	 * rebooted and restored its session to open one window. The plugin's own
	 * tryNativeRemap (assets/os-settings-tab.js, enqueued on every shell
	 * request) opens the native S&N window through wp.os.openWindow when the
	 * page has a twin and the preference allows it; otherwise the palette's
	 * ctx.openInWindow (CommandContext, Stable) opens the page as an iframe
	 * window and closes the palette itself.
	 *
	 * @param {string} url   A server-localized admin_url() value.
	 * @param {Object} ctx   The CommandContext the palette hands run().
	 * @param {string} title Window title for the iframe fallback.
	 */
	function navigate( url, ctx, title ) {
		if ( ! url ) {
			return;
		}
		// Defense-in-depth: every caller passes a server-localized admin_url()
		// value, but resolve + same-origin-check the target anyway, so a future
		// caller can't turn this into an open-redirect or a javascript: sink.
		var dest;
		try {
			dest = new URL( url, window.location.origin );
		} catch ( e ) {
			return;
		}
		if ( dest.origin !== window.location.origin ) {
			return;
		}
		var prefs = window.sntOpenStationPreferences;
		if ( prefs && typeof prefs.tryNativeRemap === 'function' && prefs.tryNativeRemap( dest.href ) ) {
			if ( ctx && typeof ctx.close === 'function' ) {
				ctx.close();
			}
			return;
		}
		if ( ctx && typeof ctx.openInWindow === 'function' ) {
			ctx.openInWindow( dest.href, title || 'Signal & Noise' );
		}
	}

	/**
	 * Version-info toast helper. Reads from localized snDesktopData.
	 */
	function versionToast( pkg ) {
		var label = pkg === 'theme' ? 'Theme' : 'Plugin';
		var info = data[ pkg ] || {};
		var state = info.state || 'unknown';
		var msg = label + ': ' + ( info.current ? 'v' + info.current : 'version not read' );
		if ( state === 'ok' ) {
			msg += ' (up to date)';
		} else if ( state === 'available' ) {
			msg += ' (v' + ( info.latest || '?' ) + ' available)';
		} else {
			msg += ' (state unknown)';
		}
		return toast( msg, state === 'available' ? 'info' : 'success' );
	}

	/* ── COMMAND BINDINGS ──────────────────────────────────────────────── */

	// v2.5.5: aiCallable opt-in per command. Per desktop-mode docs/javascript-
	// reference.md, this flag harvests the command into wp.desktop.ai.ask()'s
	// tool registry. The built-in ⌘K AI Copilot overlay can then invoke it
	// by name when the user types a matching natural-language query.
	//
	// Conservative selection: opt in non-destructive commands (navigation,
	// info, idempotent transient clears). Skip the 3 destructive maintenance
	// commands (purge-caches, clear-overrides, full-reset) — typing them
	// explicitly via the palette IS the safety check. Quote from the
	// desktop-mode docs: "AI tool-calling is a paraphrasing channel, and
	// handing the model every registered command (including destructive
	// ones) would turn a typo into a catastrophe."

	// Maintenance.
	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-force-check',
		label: 'SN: Force-check updates',
		aiCallable: true, // v2.5.5: idempotent, clears transients only — safe.
		run: function() {
			return callRest( 'force-check' )
				// v7.7.0: get-deploy-status returns { theme, plugin, last_deploy }
				// (no message field; + last_gha_run since v9.63.3) — build the
				// toast from the fresh states.
				.then( function( res ) {
					var detail = ( res && res.theme && res.plugin )
						? ' Theme ' + res.theme.current + ' (' + res.theme.state + '), plugin ' + res.plugin.current + ' (' + res.plugin.state + ').'
						: '';
					return toast( 'Update check refreshed.' + detail );
				} )
				.catch( function( err ) { return toast( 'Force-check failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-purge-caches',
		label: 'SN: Purge all caches',
		// v2.5.5: aiCallable INTENTIONALLY OMITTED — destructive. Manual ⌘K only.
		run: function() {
			return callRest( 'purge-caches' )
				.then( function( res ) { return toast( res.message || 'Purge completed.', res.ok === false ? 'error' : undefined ); } )
				.catch( function( err ) { return toast( 'Purge failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-clear-overrides',
		label: 'SN: Clear template overrides',
		// v2.5.5: aiCallable INTENTIONALLY OMITTED — deletes DB rows. Manual only.
		run: function() {
			return callRest( 'clear-overrides' )
				.then( function( res ) { return toast( res.message || 'Overrides cleared.' ); } )
				.catch( function( err ) { return toast( 'Clear overrides failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-full-reset',
		label: 'SN: Full reset',
		// v2.5.5: aiCallable INTENTIONALLY OMITTED — combines the two destructive
		// commands above; even bigger blast radius. Manual ⌘K only.
		run: function() {
			// 17.4.4 (#1606): wp.os.confirm (Stable) is the station's own
			// os-confirm-dialog with the same option shape. snt-confirm.js is
			// not enqueued on the shell document, so the old chain landed on
			// window.confirm, the call the shell's own lint forbids. sntConfirm
			// stays as the fallback for a shell without confirm; with neither
			// the reset is not run.
			var opts = {
				title:        'Run Full Reset?',
				message:      'This clears every template override AND purges every cache. There is no undo.',
				confirmLabel: 'Full Reset',
				danger:       true,
			};
			var os = window.wp.os || window.wp.desktop;
			var prompt;
			if ( os && typeof os.confirm === 'function' ) {
				// Readable danger ink, outside any S&N window; disarmed however
				// the confirm ends, so it never marks a later dialog.
				var disarm = window.sntMarkNextDialog();
				try {
					prompt = os.confirm( opts );
				} catch ( e ) {
					prompt = Promise.reject( e );
				}
				Promise.resolve( prompt ).then( disarm, disarm );
			} else {
				prompt = typeof window.sntConfirm === 'function' ? window.sntConfirm( opts ) : Promise.resolve( false );
			}
			return prompt.then( function ( confirmed ) {
				if ( ! confirmed ) { return 'Full reset cancelled.'; }
				return callRest( 'full-reset' )
					.then( function( res ) { return toast( res.message || 'Full reset complete.' ); } )
					.catch( function( err ) { return toast( 'Full reset failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
			} );
		},
	} );

	// Navigation. All aiCallable — pure navigation, no state change.
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-dashboard', label: 'SN: Open S&N Home',    aiCallable: true, run: function( args, ctx ) { navigate( pages.dashboard, ctx, 'Dashboard' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-identity', label: 'SN: Open Identity',     aiCallable: true, run: function( args, ctx ) { navigate( pages.identity, ctx, 'Identity' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-login', label: 'SN: Open Login',        aiCallable: true, run: function( args, ctx ) { navigate( pages.login, ctx, 'Login' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-cloudflare', label: 'SN: Open Cloudflare',   aiCallable: true, run: function( args, ctx ) { navigate( pages.cloudflare, ctx, 'Cloudflare' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-rss', label: 'SN: Open RSS',          aiCallable: true, run: function( args, ctx ) { navigate( pages.rss, ctx, 'RSS' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-nav-reading-time', label: 'SN: Open Reading Time', aiCallable: true, run: function( args, ctx ) { navigate( pages.reading_time, ctx, 'Reading Time' ); } } );

	// Info. Both aiCallable — read-only toast.
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-version-theme', label: 'SN: Theme version',  aiCallable: true, run: function() { return versionToast( 'theme' ); } } );
	window.wp.desktop.registerCommand( { slug: 'sn-cmd-version-plugin', label: 'SN: Plugin version', aiCallable: true, run: function() { return versionToast( 'plugin' ); } } );

	// Cron Dashboard (v3.0.0) — both aiCallable, read-only.
	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-cron-health',
		label: 'SN: Cron health overview',
		aiCallable: true,
		run: function( args, ctx ) {
			var summary = data.cronSummary || {};
			if ( summary.total !== undefined ) {
				toast(
					'Cron: ' + summary.total + ' events, ' +
					( summary.sn_count || 0 ) + ' SN-owned, ' +
					( summary.orphans || 0 ) + ' orphan' + ( summary.orphans === 1 ? '' : 's' ),
					'info'
				);
			}
			navigate( pages.cron, ctx, 'Cron' );
		}
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-cron-list',
		label: 'SN: Open Cron tab',
		aiCallable: true,
		run: function( args, ctx ) {
			navigate( pages.cron, ctx, 'Cron' );
		}
	} );

	// Insights (v3.6.0) — aiCallable, read-only summary toast + navigate.
	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-insights',
		label: 'SN: Open Insights tab',
		aiCallable: true,
		run: function( args, ctx ) {
			var summary = data.insightsSummary || {};
			if ( summary.active_count !== undefined ) {
				toast(
					summary.active_count + ' active recommendation' +
					( summary.active_count === 1 ? '' : 's' ) +
					' from your last Insights scan.',
					'info'
				);
			}
			navigate( pages.insights, ctx, 'Insights' );
		}
	} );

	// Audit log (v3.8.3) — both aiCallable, read-only fetch + toast.
	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-audit-summary',
		label: 'SN: Audit log summary',
		aiCallable: true,
		run: function() {
			if ( ! window.sntAbilityRun ) {
				return toast( 'Nothing ran: ' + NO_RUNNER + '.', 'error' );
			}
			// v7.7.0/v8.0.0: get-audit-summary was removed — same payload rides
			// under get-audit-log's `summary` key. v7.7.2: GET via the runner.
			return window.sntAbilityRun( 'get-audit-log', { view: 'summary' } )
				.then( function( res ) {
					var s = ( res && res.summary ) || { last_24h: {}, last_7d_vs_prior: {}, guard: {} };
					// v8.0.4: pct through a numeric fallback like every sibling
					// field — bare pct_delta rendered "undefined%" on a
					// degenerate payload (the v7.7.1 audit's noted fragility).
					var pct = Number( s.last_7d_vs_prior.pct_delta ) || 0;
					var msg = 'Last 24h: ' + ( s.last_24h.all_total || 0 ) + ' events (' +
						( s.last_24h.failed_total || 0 ) + ' failed, ' +
						( s.last_24h.recon_total || 0 ) + ' recon). ' +
						'7d trend: ' + ( pct >= 0 ? '+' : '' ) + pct + '%. ' +
						'Unique IPs (24h): ' + ( s.unique_attackers_24h || 0 ) + ( s.unique_ips_floor ? '+' : '' ) + '. ' +
						// 2026-10-18: the login guard's lockouts; a failed read says so, never 0.
						'Guard lockouts (7d): ' + ( s.guard && 'ok' === s.guard.state ? ( s.guard.locked_out || 0 ) : ( s.guard && 'unavailable' === s.guard.state ? 'unavailable' : 'not configured' ) ) + '.';
					return toast( msg, 'info' );
				} )
				.catch( function( err ) {
					return toast( 'Audit summary failed: ' + ( err.message || 'unknown error' ), 'error' );
				} );
		}
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-audit-recent-logins',
		label: 'SN: Recent successful logins',
		aiCallable: true,
		run: function() {
			if ( ! window.sntAbilityRun ) {
				return toast( 'Nothing ran: ' + NO_RUNNER + '.', 'error' );
			}
			// v7.7.0/v8.0.0: get-audit-login-successes was removed — the rows ride
			// under get-audit-log's `logins` key. v7.7.2: GET via the runner.
			return window.sntAbilityRun( 'get-audit-log', { view: 'logins', days: 30 } )
				.then( function( res ) {
					var rows = ( res && res.logins ) || [];
					if ( ! rows || ! rows.length ) {
						return toast( 'No successful logins in last 30 days.', 'info' );
					}
					var last10 = rows.slice( 0, 10 );
					var msg = 'Last ' + last10.length + ' logins: ' +
						last10.map( function( r ) { return r.formatted + ' (' + r.user + ')'; } ).join( '; ' );
					return toast( msg, 'info' );
				} )
				.catch( function( err ) {
					return toast( 'Recent logins failed: ' + ( err.message || 'unknown error' ), 'error' );
				} );
		}
	} );

	// v9.78.0: the mirror-map gap — every one-shot ability gets a ⌘K entry.
	// All five ride callRest (CMD_ABILITY falls through to the slug itself)
	// and toast the ability's own summary; deliberate manual actions, so
	// aiCallable is omitted throughout (the Copilot already has the abilities).

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-health-scan',
		label: 'SN: Run health scan',
		run: function() {
			return callRest( 'run-health-scan' )
				.then( function( res ) {
					return toast( res && res.ok
						? 'Health scan done: ' + res.flagged + ' flagged of ' + res.total + ' checks.'
						: 'Health scan could not run.', res && res.ok && 0 === res.flagged ? 'info' : undefined );
				} )
				.catch( function( err ) { return toast( 'Health scan failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-insights-scan',
		label: 'SN: Run insights scan',
		run: function() {
			return callRest( 'run-insights-scan' )
				.then( function() { return toast( 'Insights scan complete.' ); } )
				.catch( function( err ) { return toast( 'Insights scan failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-narration',
		label: 'SN: Run narration',
		run: function() {
			return callRest( 'run-narration' )
				.then( function() { return toast( 'Narration regenerated.' ); } )
				.catch( function( err ) { return toast( 'Narration failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-prune-tags',
		label: 'SN: Prune unused tags',
		run: function() {
			return callRest( 'prune-unused-tags' )
				.then( function( res ) {
					// Output contract: { ok, deleted: string[], count: int }.
					var n = res && 'number' === typeof res.count ? res.count : null;
					return toast( null === n ? 'Unused tags pruned.' : n + ' unused tag' + ( 1 === n ? '' : 's' ) + ' pruned.' );
				} )
				.catch( function( err ) { return toast( 'Tag prune failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	window.wp.desktop.registerCommand( {
		slug: 'sn-cmd-anchor-sweep',
		label: 'SN: Sweep anchors',
		run: function() {
			return callRest( 'anchor-sweep' )
				.then( function( res ) {
					return toast( res && res.ok
						? 'Anchor sweep: ' + res.upgraded + ' upgraded, ' + res.still_pending + ' still pending.'
						: 'Anchor sweep could not run (' + ( ( res && res.error ) || 'unknown' ) + ').' );
				} )
				.catch( function( err ) { return toast( 'Anchor sweep failed: ' + ( err.message || 'unknown error' ), 'error' ); } );
		},
	} );

	/**
	 * Attention badge.
	 *
	 * desktop-mode exposes the SAME setBadge( id, count ) on three rails — dock
	 * (bottom), sideDock (Classic left rail) and icons (wallpaper tiles) — one id
	 * space, idempotent, 0 clears, >99 renders 99+. Stable since 0.6.0.
	 *
	 * Optional-chained on every rail because which rails exist depends on the
	 * user's layout — that is the docs' own example shape
	 * (docs/examples/dock-badge.md), not defensive noise.
	 *
	 * The count is already on the page via wp_localize_script — no fetch, no
	 * poll. It is accurate as of shell load, which is as fresh as the sources
	 * get: they are cached for an hour or a day anyway.
	 *
	 * total ARRIVES AS A STRING. wp_localize_script() string-casts every
	 * top-level scalar (wp-includes/class-wp-scripts.php::localize — verified
	 * verbatim @ WP 6.8.1), so PHP's int 2 lands here as "2":
	 *     var snDesktopAttention = {"total":"2","iconId":"sn-icon-dashboard"};
	 * An earlier draft guarded `typeof att.total !== 'number'`, which rejects "2"
	 * on EVERY load — setBadge would never have been called and the badge would
	 * never have rendered, with every PHP test green. Coerce with Number() and
	 * validate with Number.isFinite(): correct whether the transport hands us a
	 * string or a number, so it cannot rot if core ever stops casting.
	 */
	( function setAttentionBadge() {
		var att = window.snDesktopAttention;
		if ( ! att || ! att.iconId ) {
			return;
		}
		var total = Number( att.total );
		if ( ! Number.isFinite( total ) ) {
			return;
		}
		if ( ! window.wp || ! window.wp.desktop ) {
			return;
		}
		// 0 clears the badge — that is the API's contract, and a measured zero
		// SHOULD clear it.
		wp.desktop.dock?.setBadge?.( att.iconId, total );
		wp.desktop.sideDock?.setBadge?.( att.iconId, total );
		wp.desktop.icons?.setBadge?.( att.iconId, total );
	}() );

} )();
