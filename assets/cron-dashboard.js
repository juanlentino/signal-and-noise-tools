/**
 * Signal & Noise Tools — Cron Dashboard admin script.
 *
 * Loaded only on the wp-admin Cron tab. Wires:
 *   - Live filter input → hides rows whose hook doesn't match.
 *   - Run-now buttons: ask first, run the event through the ability client,
 *     then write the new time and the result into the row.
 *   - Unschedule buttons and the per-row history panels.
 *
 * Inline DOM updates use textContent + createElement (NOT innerHTML)
 * to keep the XSS surface zero even though the data is server-derived.
 *
 * @since plugin v3.0.0
 */
( function() {
	'use strict';

	if ( typeof document === 'undefined' ) {
		return;
	}

	// #1611: strings come through wp.i18n, fed by wp_set_script_translations()
	// on the handle in inc/cron-dashboard-admin.php; wp-i18n is a declared
	// dependency, so it is on the page before this file runs. The domain is
	// the plugin's text domain exactly: wp.i18n keys its registry by domain,
	// and a misspelt one falls back to the source string in silence.
	function __( text ) {
		return window.wp.i18n.__( text, 'signal-and-noise-tools' );
	}
	function sprintf() {
		return window.wp.i18n.sprintf.apply( null, arguments );
	}

	// How long the row of an unscheduled event stays, so its result can be read.
	var RESULT_READ_MS = 5000;

	// The result stands in the row, where the owner pressed, and is spoken.
	function report( tr, text, kind ) {
		var line = tr.querySelector( '.sn-cron-result' );
		if ( ! line ) {
			line = document.createElement( 'div' );
			line.className = 'sn-cron-result';
			tr.lastElementChild.appendChild( line );
		}
		window.sntSetStatus( line, text, kind );
		window.wp.a11y.speak( text, 'err' === kind ? 'assertive' : 'polite' );
	}

	// The cell also holds the history button and its panel: only the time and
	// the small line under it change. `formatted` is the server's wp_date()
	// output, so it matches the rest of the table's timezone.
	function updateLastFiredCell( tr, formatted ) {
		var cell = tr.querySelector( '.sn-cron-last-fired' );
		if ( ! cell || ! formatted ) {
			return;
		}
		var sm = cell.querySelector( ':scope > small' );
		if ( ! sm ) {
			sm = document.createElement( 'small' );
			cell.firstChild.after( document.createElement( 'br' ), sm, ' ' );
		}
		cell.firstChild.nodeValue = formatted;
		sm.textContent = __( 'just now' );
	}

	function wireFilter() {
		var input = document.querySelector( '#sn-cron-filter' );
		if ( ! input ) {
			return;
		}
		input.addEventListener( 'input', function() {
			var needle = input.value.toLowerCase();
			document.querySelectorAll( '#sn-cron-table tr.sn-cron-row' ).forEach( function( tr ) {
				var hook = ( tr.getAttribute( 'data-hook' ) || '' ).toLowerCase();
				tr.style.display = hook.indexOf( needle ) === -1 ? 'none' : '';
			} );
		} );
	}

	function wireRunNow() {
		var buttons = document.querySelectorAll( '.sn-cron-run-now' );
		buttons.forEach( function( btn ) {
			btn.addEventListener( 'click', function( e ) {
				e.preventDefault();
				var tr = btn.closest( 'tr.sn-cron-row' );
				if ( ! tr ) {
					return;
				}
				var hook = tr.getAttribute( 'data-hook' );
				/* translators: %s is the cron hook name (e.g., wp_version_check) */
				var confirmRun = sprintf( __( "Run cron event '%s' now?" ), hook );
				window.sntConfirm( {
					title:             __( 'Run cron event now?' ),
					message:           confirmRun,
					confirmLabel:      __( 'Run now' ),
					originatingButton: btn,
				} ).then( function ( confirmed ) {
					if ( ! confirmed ) { return; }
					btn.disabled = true;
					btn.textContent = __( 'Running…' );
					// v6.55.0: dispatch via the run-cron-event ability run-path.
					// The ability now additively returns ok/last_fired_formatted/
					// elapsed_ms/error, which the cell and the result line read.
					window.sntAbilityRun( 'run-cron-event', { hook: hook } ).then( function( res ) {
						if ( res && res.ok ) {
							// v3.0.1: use server-formatted timestamp (site
							// timezone, matches the rest of the table) instead
							// of client-side UTC toISOString.
							updateLastFiredCell( tr, res.last_fired_formatted );
							/* translators: 1: hook name, 2: elapsed time in milliseconds */
							report( tr, sprintf( __( '%1$s fired in %2$dms' ), hook, Math.round( res.elapsed_ms ) ), 'ok' );
						} else {
							/* translators: %s is the error message returned by the ability */
							report( tr, sprintf( __( 'Run failed: %s' ), ( res && res.error ) || __( 'unknown error' ) ), 'err' );
						}
					} ).catch( function( err ) {
						report( tr, sprintf( __( 'Run failed: %s' ), err.message || err ), 'err' );
					} ).finally( function() {
						// Off for good when the event was unscheduled meanwhile.
						btn.disabled = null !== tr.getAttribute( 'data-unscheduled' );
						btn.textContent = __( 'Run now' );
					} );
				} );
			} );
		} );
	}

	function wireHistory() {
		var toggles = document.querySelectorAll( '.sn-cron-history-toggle' );
		toggles.forEach( function( btn ) {
			btn.addEventListener( 'click', function( e ) {
				e.preventDefault();
				var tr = btn.closest( 'tr.sn-cron-row' );
				if ( ! tr ) { return; }
				var panel = btn.nextElementSibling;
				if ( ! panel || ! panel.classList.contains( 'sn-cron-history-panel' ) ) { return; }

				var expanded = btn.getAttribute( 'aria-expanded' ) === 'true';
				if ( expanded ) {
					panel.hidden = true;
					btn.setAttribute( 'aria-expanded', 'false' );
					btn.textContent = __( 'history' );
					return;
				}

				// Expanding: show + fetch.
				btn.setAttribute( 'aria-expanded', 'true' );
				btn.textContent = __( 'hide' );
				panel.hidden = false;

				// Loading state.
				while ( panel.firstChild ) { panel.removeChild( panel.firstChild ); }
				var loading = document.createElement( 'small' );
				loading.textContent = __( 'Loading history…' );
				panel.appendChild( loading );

				var hook = tr.getAttribute( 'data-hook' );
				// v6.55.0: read history via the get-cron-history ability run-path.
				// GET query params → POST { input: { hook, limit } }. The ability's
				// output_schema is a top-level array (get-cron-history returns the
				// rows bare, no { history } wrapper), so pass res straight through.
				// v7.7.2: readonly ability → GET via the runner (the old POST
				// 405'd; input rides as ?input[hook]=…&input[limit]=10).
				window.sntAbilityRun( 'get-cron-history', { hook: hook, limit: 10 } ).then( function( res ) {
					renderHistoryPanel( panel, Array.isArray( res ) ? res : [] );
				} ).catch( function( fetchErr ) {
					while ( panel.firstChild ) { panel.removeChild( panel.firstChild ); }
					var msg = document.createElement( 'small' );
					/* translators: %s is the error message returned by the ability */
					msg.textContent = sprintf( __( 'Could not load history: %s' ), fetchErr.message || fetchErr );
					panel.appendChild( msg );
				} );
			} );
		} );
	}

	function renderHistoryPanel( panel, rows ) {
		while ( panel.firstChild ) { panel.removeChild( panel.firstChild ); }

		if ( ! rows.length ) {
			var em = document.createElement( 'small' );
			em.textContent = __( 'No firings recorded yet (history tracking landed in plugin v3.2.0).' );
			panel.appendChild( em );
			return;
		}

		var table = document.createElement( 'table' );
		table.className = 'sn-cron-history-table';
		// Compact inline styles — no separate CSS file for this v3.2.0
		// surface. If usage grows, promote to assets/cron-dashboard.css.
		table.style.marginTop = '0.5rem';
		table.style.fontSize  = '0.85em';
		table.style.width     = '100%';
		table.style.borderCollapse = 'collapse';

		var thead = document.createElement( 'thead' );
		var thr   = document.createElement( 'tr' );
		[ __( 'Fired at' ), __( 'Elapsed' ), __( 'Status' ) ].forEach( function( label ) {
			var th = document.createElement( 'th' );
			th.scope = 'col';
			th.textContent = label;
			th.style.textAlign = 'left';
			th.style.padding   = '2px 6px';
			th.style.borderBottom = '1px solid #ccc';
			thr.appendChild( th );
		} );
		thead.appendChild( thr );
		table.appendChild( thead );

		var tbody = document.createElement( 'tbody' );
		rows.forEach( function( r ) {
			var trEl = document.createElement( 'tr' );

			var tdTime = document.createElement( 'td' );
			// fired_at is server-side UTC; convert client-side for display.
			// fired_at_ts is also server-provided as unix seconds.
			var dt = r.fired_at_ts ? new Date( r.fired_at_ts * 1000 ) : null;
			tdTime.textContent = dt ? dt.toLocaleString() : ( r.fired_at || __( 'not recorded' ) );
			tdTime.style.padding = '2px 6px';
			trEl.appendChild( tdTime );

			var tdMs = document.createElement( 'td' );
			tdMs.textContent = ( r.elapsed_ms === null || typeof r.elapsed_ms === 'undefined' )
				? __( 'not recorded' )
				/* translators: %d is the elapsed time in milliseconds */
				: sprintf( __( '%dms' ), r.elapsed_ms );
			tdMs.style.padding = '2px 6px';
			trEl.appendChild( tdMs );

			var tdStatus = document.createElement( 'td' );
			tdStatus.textContent = r.success ? __( 'ok' ) : __( 'fail' );
			tdStatus.style.padding = '2px 6px';
			if ( ! r.success ) {
				tdStatus.style.color = '#dc3232';
				tdStatus.title = r.error_message || '';
			}
			trEl.appendChild( tdStatus );

			tbody.appendChild( trEl );
		} );
		table.appendChild( tbody );
		panel.appendChild( table );
	}

	function wireUnschedule() {
		var buttons = document.querySelectorAll( '.sn-cron-unschedule' );
		buttons.forEach( function( btn ) {
			btn.addEventListener( 'click', function( e ) {
				e.preventDefault();
				var tr = btn.closest( 'tr.sn-cron-row' );
				if ( ! tr ) {
					return;
				}
				var hook = tr.getAttribute( 'data-hook' );
				/* translators: %s is the cron hook name; confirmation prompt before a destructive unschedule */
				var confirmUnschedule = sprintf( __( "Permanently unschedule '%s'?\n\nThis removes both the next firing AND the recurring schedule if any. Cannot be undone: the event will re-appear only if a plugin re-registers it." ), hook );
				window.sntConfirm( {
					title:             __( 'Unschedule this cron event?' ),
					message:           confirmUnschedule,
					confirmLabel:      __( 'Unschedule' ),
					danger:            true,
					originatingButton: btn,
				} ).then( function ( confirmed ) {
					if ( ! confirmed ) { return; }
					// Parse args off the data attribute so we send the exact
					// signature the server scheduled. Falls back to [] on any
					// parse error (matches the unschedule impl's default).
					var args = [];
					try {
						var raw = btn.getAttribute( 'data-args' );
						if ( raw ) {
							args = JSON.parse( raw );
							if ( ! Array.isArray( args ) ) {
								args = [];
							}
						}
					} catch ( err ) {
						args = [];
					}
					btn.disabled = true;
					btn.textContent = __( 'Unscheduling…' );
					// Also disable the Run-now button on the same row during
					// dispatch so users can't double-act on a half-removed event.
					var runBtn = tr.querySelector( '.sn-cron-run-now' );
					if ( runBtn ) { runBtn.disabled = true; }

					// v6.55.0: unschedule via the unschedule-cron-event ability
					// run-path. Output shape { success, hook, args, cleared } is
					// unchanged from the legacy route (same shared impl).
					// v7.7.2: destructive+idempotent → DELETE via the runner (the
					// old POST 405'd). Bracket transport carries args values as
					// strings; non-string cron args therefore no-match (cleared:0)
					// rather than mis-target — acceptable for the orphan-cleanup
					// use case this button serves.
					window.sntAbilityRun( 'unschedule-cron-event', { hook: hook, args: args } ).then( function( res ) {
					if ( res && res.success ) {
						if ( res.cleared > 0 ) {
							/* translators: 1: hook name, 2: number of events cleared */
							report( tr, sprintf( __( '%1$s unscheduled (%2$d event(s) cleared)' ), hook, res.cleared ), 'ok' );
						} else {
							report( tr, __( 'No matching scheduled event found: likely already gone.' ), 'info' );
						}
						// The row stays long enough to read the result, with both
						// buttons off, then fades and leaves the table.
						tr.setAttribute( 'data-unscheduled', '' );
						if ( runBtn ) { runBtn.disabled = true; }
						btn.textContent = __( 'Unschedule' );
						setTimeout( function() {
							tr.style.transition = 'opacity 0.25s ease';
							tr.style.opacity = '0';
							setTimeout( function() {
								if ( tr.parentNode ) {
									tr.parentNode.removeChild( tr );
								}
							}, 260 );
						}, RESULT_READ_MS );
					} else {
						/* translators: %s is the error message returned by the ability */
						report( tr, sprintf( __( 'Unschedule failed: %s' ), ( res && res.error ) || __( 'unknown error' ) ), 'err' );
						btn.disabled = false;
						btn.textContent = __( 'Unschedule' );
						if ( runBtn ) { runBtn.disabled = false; }
					}
				} ).catch( function( err ) {
					report( tr, sprintf( __( 'Unschedule failed: %s' ), err.message || err ), 'err' );
					btn.disabled = false;
					btn.textContent = __( 'Unschedule' );
					if ( runBtn ) { runBtn.disabled = false; }
				} );
				} ); // close prompt.then
			} );
		} );
	}

	// In the footer, so the table is already in the document.
	wireFilter();
	wireRunNow();
	wireUnschedule();
	wireHistory();
} )();
