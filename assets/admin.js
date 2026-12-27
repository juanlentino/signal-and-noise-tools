/**
 * Signal & Noise Tools — admin JS.
 *
 * Loaded only on SN admin pages (same hook guard as assets/admin.css).
 * Pure vanilla JS, no jQuery, no build step. Keeps the zero-build-
 * pipeline architecture of the rest of the plugin.
 *
 * Responsibilities:
 *
 *   1. section tabs (composite leaves like Identity & SEO)
 *      — turns the `.sn-section-tabs` in-form anchor nav into a one-panel-at-
 *        a-time switcher (WAI-ARIA tabs pattern). Progressive enhancement:
 *        without JS the anchors degrade to in-page jump links with every
 *        section visible. Independent of the form below.
 *
 *   2. dirty-tracking on the sticky save bar (scoped to `.sn-identity-form`)
 *      — snapshots all input values on load; on any change, compares
 *        current vs initial; updates the save bar hint to show
 *        "N unsaved change(s)" or "No unsaved changes"
 *
 *   3. "+ Add another profile URL" button (scoped to `.sn-identity-form`)
 *      — clones the existing input template into a new row above the
 *        button. Submission still works as social_same_as[] array.
 *
 * Added in v1.9.6 (2026-05-16); section tabs replaced the TOC scroll-spy in
 * v6.19.4.
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		initSectionTabs();
		var form = document.querySelector( '.sn-identity-form' );
		if ( form ) {
			initDirtyTracking( form );
			initAddRowButton( form );
		}
	} );

	/**
	 * Section tabs: turn the in-form `.sn-section-tabs` anchor nav into a
	 * one-panel-at-a-time switcher (WAI-ARIA tabs pattern). Vanilla, no build.
	 *
	 * The server renders the nav as plain in-page anchors (`<a href="#sn-sec-X">`)
	 * over the `.sn-fieldset` panels, so without JS they degrade to jump links
	 * with every section visible (the pre-v6.19.4 behaviour). With JS we hide all
	 * but the active panel, upgrade nav + panels to role="tablist"/"tabpanel",
	 * and wire click + Left/Right/Home/End keyboard navigation (roving tabindex).
	 *
	 * No-op when there's no `.sn-section-tabs` nav or fewer than 2 resolvable
	 * tab→panel pairs (nothing to switch between).
	 */
	function initSectionTabs() {
		var nav = document.querySelector( '.sn-section-tabs' );
		if ( ! nav ) {
			return;
		}
		// Pair each tab with its panel; skip any tab whose panel is missing.
		var panels = [];
		var tabs = Array.prototype.filter.call( nav.querySelectorAll( 'a[href^="#sn-sec-"]' ), function ( tab ) {
			var panel = document.getElementById( tab.getAttribute( 'href' ).slice( 1 ) );
			if ( panel ) {
				panels.push( panel );
			}
			return panel;
		} );
		if ( tabs.length < 2 ) {
			return; // nothing to switch between
		}

		// The form posts the open section, so its save comes back to it.
		var form = panels[ 0 ].closest( 'form' );
		var openField = form && form.querySelector( 'input[name="sn_section"]' );
		if ( form && ! openField ) {
			openField = document.createElement( 'input' );
			openField.type = 'hidden';
			openField.name = 'sn_section';
			form.appendChild( openField );
		}

		function activate( index, focusTab ) {
			if ( openField ) {
				openField.value = panels[ index ].id.replace( /^sn-sec-/, '' );
			}
			tabs.forEach( function ( tab, i ) {
				var isActive = ( i === index );
				tab.classList.toggle( 'is-active', isActive );
				tab.setAttribute( 'aria-selected', isActive ? 'true' : 'false' );
				tab.setAttribute( 'tabindex', isActive ? '0' : '-1' );
				panels[ i ].hidden = ! isActive;
			} );
			if ( focusTab ) {
				tabs[ index ].focus();
			}
		}

		nav.setAttribute( 'role', 'tablist' );
		tabs.forEach( function ( tab, i ) {
			var panel = panels[ i ];
			var tabId = 'sn-tab-' + panel.id.replace( /^sn-sec-/, '' );
			tab.setAttribute( 'role', 'tab' );
			tab.setAttribute( 'id', tabId );
			tab.setAttribute( 'aria-controls', panel.id );
			panel.setAttribute( 'role', 'tabpanel' );
			panel.setAttribute( 'aria-labelledby', tabId );
			panel.setAttribute( 'tabindex', '0' );
			tab.addEventListener( 'click', function ( e ) {
				e.preventDefault();
				activate( i, false );
			} );
			tab.addEventListener( 'keydown', function ( e ) {
				var last = tabs.length - 1;
				var next = {
					ArrowRight: i === last ? 0 : i + 1,
					ArrowLeft: i === 0 ? last : i - 1,
					Home: 0,
					End: last,
				}[ e.key ];
				if ( next === undefined ) {
					return;
				}
				e.preventDefault();
				activate( next, true );
			} );
		} );

		// Open the panel named by location.hash when it matches a tab, else the
		// one the server marked, else the first.
		var named = tabs.findIndex( function ( tab ) {
			return tab.getAttribute( 'href' ) === window.location.hash;
		} );
		activate( Math.max( 0, -1 !== named ? named : tabs.findIndex( function ( tab ) {
			return tab.classList.contains( 'is-active' );
		} ) ), false );
	}

	/**
	 * Dirty-tracking: snapshot initial values, listen for input changes,
	 * update the save bar hint with the count of changed fields.
	 */
	function initDirtyTracking( form ) {
		var hint = form.querySelector( '.sn-savebar-hint' );
		if ( ! hint ) {
			return;
		}

		var baseline = snapshotForm( form );
		var cleanCopy = hint.textContent;
		var update = function () {
			var changed = countChanges( baseline, snapshotForm( form ) );
			if ( changed === 0 ) {
				form.removeAttribute( 'data-dirty' );
				hint.textContent = cleanCopy;
			} else {
				form.setAttribute( 'data-dirty', 'true' );
				hint.textContent = changed === 1
					? '1 unsaved change'
					: changed + ' unsaved changes';
			}
		};

		form.addEventListener( 'input', update );
		// Dynamic rows added via the "+ Add" button also fire 'input'
		// when typed in, so update naturally catches them. We also need
		// to refresh the initial snapshot if a new row is added empty —
		// otherwise adding a row appears "dirty" before any typing.
		form.addEventListener( 'sn:row-added', function () {
			baseline = snapshotForm( form );
			update();
		} );
	}

	/**
	 * Snapshot all form input/textarea/select values into a plain
	 * key+index map. Repeated input names (e.g. social_same_as[]) get
	 * stable per-index keys so adding/removing rows shows accurately.
	 */
	function snapshotForm( form ) {
		var snap = {};
		var counters = {};
		var inputs = form.querySelectorAll( 'input, textarea, select' );
		for ( var i = 0; i < inputs.length; i++ ) {
			var el = inputs[ i ];
			if ( el.type === 'hidden' || el.type === 'submit' || el.disabled ) {
				continue;
			}
			var name = el.name || '';
			if ( ! name ) {
				continue;
			}
			counters[ name ] = ( counters[ name ] || 0 ) + 1;
			var key = name + '#' + counters[ name ];
			snap[ key ] = el.type === 'checkbox' ? el.checked : el.value;
		}
		return snap;
	}

	/**
	 * Count keys that differ between two snapshots. Keys present in only
	 * one snapshot count as changed (covers row add/remove cases).
	 */
	function countChanges( a, b ) {
		var changed = 0;
		var keys = {};
		Object.keys( a ).forEach( function ( k ) { keys[ k ] = true; } );
		Object.keys( b ).forEach( function ( k ) { keys[ k ] = true; } );
		Object.keys( keys ).forEach( function ( k ) {
			if ( a[ k ] !== b[ k ] ) {
				changed++;
			}
		} );
		return changed;
	}

	/**
	 * "+ Add another profile URL" button handler. Clones the sameAs
	 * input template into a new row above the button. New input is
	 * empty and immediately focused.
	 */
	function initAddRowButton( form ) {
		var btn = form.querySelector( '.sn-add-row-btn' );
		if ( ! btn ) {
			return;
		}
		var container = form.querySelector( '.sn-sameas' );
		if ( ! container ) {
			return;
		}
		btn.addEventListener( 'click', function ( e ) {
			e.preventDefault();
			var input = document.createElement( 'input' );
			input.type = 'url';
			input.name = 'social_same_as[]';
			input.value = '';
			input.placeholder = 'https://...';
			input.className = 'sn-row-fresh';
			// WCAG 4.1.2 — screen readers need an accessible name.
			// Placeholder is not a label. The visible .sn-field-label above
			// applies to the group; each row also needs its own name.
			input.setAttribute( 'aria-label', 'Profile URL' );
			container.insertBefore( input, btn );
			input.focus();

			// Custom event so the dirty-tracker can refresh its snapshot
			// (otherwise an empty new row reads as "dirty" before typing).
			form.dispatchEvent( new CustomEvent( 'sn:row-added' ) );
		} );
	}
} )();

/* v8.5.0: Analytics row clamp. The clamp is display-only (rows are already
 * in the DOM, so zero extra queries). */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( e ) {
		var viewall = e.target.closest( '.sn-an-viewall' );
		var clamp   = viewall ? viewall.closest( '.sn-an-clamp' ) : null;
		if ( clamp ) {
			var open = clamp.classList.toggle( 'sn-an-clamp--open' );
			viewall.textContent = open
				? 'Show fewer'
				: 'View all ' + ( clamp.getAttribute( 'data-sn-an-total' ) || '' );
		}
	} );
} )();

/**
 * Sortable tables (v14.6.0): the Posts tab's table carries data-sortable; each
 * th carries data-sort (num|text|date) and each td data-v, the value to sort
 * on. A gap has an empty data-v and sorts LAST whichever way the column goes,
 * so a missing signal never masquerades as a zero at the top or the bottom.
 */
( function () {
	'use strict';
	function keyOf( td, kind ) {
		var v = td ? td.getAttribute( 'data-v' ) : '';
		if ( null === v || '' === v ) { return null; }
		if ( 'num' === kind ) { var n = parseFloat( v ); return isNaN( n ) ? null : n; }
		if ( 'date' === kind ) { var t = Date.parse( v ); return isNaN( t ) ? null : t; }
		return v.toLowerCase();
	}
	document.addEventListener( 'click', function ( e ) {
		var btn = e.target.closest( '.sn-posts-sort' );
		if ( ! btn ) { return; }
		var th = btn.closest( 'th' );
		var table = th.closest( 'table[data-sortable]' );
		if ( ! table ) { return; }
		var idx = Array.prototype.indexOf.call( th.parentNode.children, th );
		var kind = th.getAttribute( 'data-sort' ) || 'text';
		var dir = 'ascending' === th.getAttribute( 'aria-sort' ) ? 'descending' : 'ascending';
		Array.prototype.forEach.call( th.parentNode.children, function ( h ) { h.removeAttribute( 'aria-sort' ); } );
		th.setAttribute( 'aria-sort', dir );
		var tbody = table.tBodies[ 0 ];
		var rows = Array.prototype.slice.call( tbody.rows );
		rows.sort( function ( a, b ) {
			var ka = keyOf( a.cells[ idx ], kind ), kb = keyOf( b.cells[ idx ], kind );
			if ( null === ka && null === kb ) { return 0; }
			if ( null === ka ) { return 1; }
			if ( null === kb ) { return -1; }
			var c = ka < kb ? -1 : ( ka > kb ? 1 : 0 );
			return 'ascending' === dir ? c : -c;
		} );
		rows.forEach( function ( r ) { tbody.appendChild( r ); } );
	} );
} )();
