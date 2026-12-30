/**
 * Signal & Noise Tools: keeps every live figure current.
 *
 * Finds [data-sn-live="now|today"] on each tick (rescanned, so a repainted
 * view or a widget's freshly built DOM is found) and fills it from the live
 * route (inc/analytics-live.php). Public pages pass a JSON config block and
 * read the cached public route; admin pages carry no config and read the
 * gated route through wp.apiFetch, which supplies the REST nonce.
 *
 * A figure the route cannot answer says "not read" (an em dash until
 * 2026-10-12), never 0; a real 0 stays 0; a figure for a class
 * the answer does not carry (a public answer, a suspect view) is left as the
 * server painted it. Ticks pause while the tab is hidden. No animation.
 */
( function () {
	'use strict';

	// /stats prints its config as a JSON data block (a strict CSP blocks the
	// executing script wp_localize_script would print); window.snLiveNow stays
	// as a fallback, read last: an element's id is a name on the window too. Admin pages carry neither and read the gated route.
	var cfg     = readConfig() || window.snLiveNow;
	var admin   = ! cfg;
	var seconds = admin ? 30 : Math.max( 30, Number( cfg.interval ) || 60 );
	// The page's language: its word for a figure that was not read and the form of a
	// number and an hour. Without them, English words in the visitor's own form.
	var unread  = ( cfg && cfg.notRead ) || 'not read';
	var locale  = ( cfg && cfg.locale ) || undefined;
	var BUCKET  = 30000; // the edge keeps /wp-json/ long: the query changes every 30 s

	function readConfig() {
		var el = document.querySelector( 'script#sn-live-now-config' ); // the script alone: text in the page may carry the same id.
		try {
			return el ? JSON.parse( el.textContent ) : null;
		} catch ( e ) {
			return null;
		}
	}

	function format( n ) {
		return typeof n === 'number' ? n.toLocaleString( locale ) : unread;
	}

	function valueFor( data, key, cls ) {
		if ( key === 'today' ) {
			return data.today;
		}
		// 2026-11-14: visitors with a page view and nothing else yet (admin answer only).
		if ( key === 'arrived' ) {
			return data.arrived_classes && Object.prototype.hasOwnProperty.call( data.arrived_classes, cls ) ? data.arrived_classes[ cls ] : ( cls === 'human' ? data.arrived : undefined );
		}
		if ( data.classes && Object.prototype.hasOwnProperty.call( data.classes, cls ) ) {
			return data.classes[ cls ];
		}
		return cls === 'human' ? data.now : undefined;
	}

	function write( el, text ) {
		if ( el.removeAttribute ) {
			el.removeAttribute( 'data-sn-live-pending' );
		}
		if ( el.tagName === 'OS-STAT' ) {
			el.setAttribute( 'value', text );
		} else {
			el.textContent = text;
		}
	}

	// A part marked data-sn-live-hide-empty (the Traffic widget's hour bars
	// and Top now row) shows only when the answer has something for it.
	function showIf( el, has ) {
		var box = el.closest ? el.closest( '[data-sn-live-hide-empty]' ) : null;
		if ( box ) {
			box.hidden = ! has;
		}
	}

	function meta( text ) {
		document.querySelectorAll( '[data-sn-live-meta]:not([data-updated])' ).forEach( function ( m ) {
			m.textContent = text;
		} );
	}

	function apply( data ) {
		document.querySelectorAll( '[data-sn-live]' ).forEach( function ( el ) {
			var v = valueFor( data, el.getAttribute( 'data-sn-live' ), el.getAttribute( 'data-sn-live-class' ) || 'human' );
			if ( v !== undefined ) {
				write( el, format( v ) );
			}
		} );
		document.querySelectorAll( '[data-sn-live-hour]' ).forEach( function ( svg ) {
			hour( svg, data );
		} );
		document.querySelectorAll( '[data-sn-live-pages]' ).forEach( function ( list ) {
			pages( list, data );
		} );
		document.querySelectorAll( '[data-sn-live-readers]' ).forEach( function ( list ) {
			readers( list, data.readers );
		} );
		// 2026-11-17: how many are returning to an open tab, counted apart from Reading now (admin only).
		document.querySelectorAll( '[data-sn-live-open]' ).forEach( function ( el ) {
			if ( typeof data.open_tab === 'number' ) {
				el.textContent = data.open_tab ? String( el.getAttribute( data.open_tab === 1 ? 'data-open-one' : 'data-open' ) || '%s' ).replace( '%s', data.open_tab.toLocaleString( locale ) ) : '';
			}
		} );
		document.querySelectorAll( '[data-sn-live-sources]' ).forEach( function ( list ) {
			rows( list, data.sources, false );
		} );
		document.querySelectorAll( '[data-sn-live-top]' ).forEach( function ( el ) {
			if ( Array.isArray( data.pages ) ) {
				el.textContent = data.pages.length ? String( data.pages[ 0 ].label ) + ' · ' + Number( data.pages[ 0 ].readers ).toLocaleString( locale ) : 'none';
				showIf( el, data.pages.length > 0 );
			}
		} );
		// The live-surge verdict (admin): its words ride on the element.
		document.querySelectorAll( '[data-sn-live-surge]' ).forEach( function ( el ) {
			var s = data.surge;
			// Only the admin panel's line wears the panel's classes; the Traffic
			// widget's line is styled inline and must not pick up their rules.
			var own = /(^|\s)sn-live-admin__surge(\s|$)/.test( el.className || '' );
			if ( ! s || typeof s !== 'object' ) {
				// Nothing read at all: a loud line must not outlive its reading.
				// The Traffic card's line hides whenever there is no verdict: it is
				// a surge alert, not a panel that keeps its last reading.
				if ( typeof data.fetched !== 'number' || ! own ) {
					el.textContent = '';
					if ( own ) { el.className = 'sn-live-admin__surge'; }
					showIf( el, false );
				}
				return;
			}
			var text = '';
			if ( s.state === 'learning' ) {
				text = el.getAttribute( 'data-learning' ).replace( '%1$s', String( s.days ) ).replace( '%2$s', String( s.need || 4 ) );
			} else if ( s.state === 'surge' ) {
				text = typeof s.ratio === 'number'
					? el.getAttribute( 'data-surge' ).replace( '%1$s', String( s.ratio ) ).replace( '%2$s', String( s.readers ) ).replace( '%3$s', String( s.usual ) )
					: el.getAttribute( 'data-surge-zero' ).replace( '%s', String( s.readers ) );
			} else {
				text = el.getAttribute( 'data-usual' );
			}
			el.textContent = text;
			if ( own ) { el.className = 'sn-live-admin__surge' + ( s.state === 'surge' ? ' is-surge' : '' ); }
			// The Traffic widget's surge line shows only during a surge (admin: no box, no-op).
			showIf( el, s.state === 'surge' && text !== '' );
		} );
		// Admin meta carries its own strings; the public one reads the config.
		document.querySelectorAll( '[data-sn-live-meta][data-updated]' ).forEach( function ( m ) {
			m.textContent = typeof data.fetched === 'number'
				? m.getAttribute( 'data-updated' ).replace( '%s', new Date( data.fetched * 1000 ).toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } ) )
				: m.getAttribute( 'data-unknown' );
		} );
		if ( cfg ) {
			// "Not measured" only when nothing was: views today can come from the
			// same-day last-good while the 5-minute reading has lapsed, and the
			// line must not deny a figure it sits under (review on #1961).
			if ( typeof data.fetched === 'number' ) {
				meta( String( cfg.updated ).replace( '%s', new Date( data.fetched * 1000 ).toLocaleTimeString( locale, { hour: '2-digit', minute: '2-digit' } ) ) );
			} else {
				meta( typeof data.now === 'number' || typeof data.today === 'number' ? '' : String( cfg.unknown ) );
			}
		}
	}

	// The last hour: twelve bars in the text color, the current slot in red,
	// scaled to the hour's own peak; the note says the peak in words. Null
	// leaves the chart as it was.
	var SVGNS = 'http://www.w3.org/2000/svg';
	function hour( svg, data ) {
		if ( ! Array.isArray( data.hour ) || ! data.hour.length ) {
			return;
		}
		while ( svg.firstChild ) {
			svg.removeChild( svg.firstChild );
		}
		var slots = data.hour, n = slots.length, w = 240 / n, peak = 0, at = 0;
		var vb = svg.viewBox && svg.viewBox.baseVal && svg.viewBox.baseVal.height ? svg.viewBox.baseVal.height : 34;
		// The last bar is red only while it still is the current slot: an answer
		// read from a cache a few seconds old can end on the slot before
		// (review on #1966); then no bar claims to be now.
		var current = Date.now() / 1000 - Number( slots[ n - 1 ].t ) < 300;
		slots.forEach( function ( s, i ) {
			if ( Number( s.readers ) >= peak ) { peak = Number( s.readers ); at = i; }
		} );
		showIf( svg, peak > 0 );
		slots.forEach( function ( s, i ) {
			var h = peak > 0 ? Math.max( Number( s.readers ) > 0 ? 2 : 0, Math.round( ( vb - 2 ) * Number( s.readers ) / peak ) ) : 0;
			var r = document.createElementNS( SVGNS, 'rect' );
			r.setAttribute( 'x', String( i * w + 1 ) );
			r.setAttribute( 'y', String( vb - h ) );
			r.setAttribute( 'width', String( w - 3 ) );
			r.setAttribute( 'height', String( h ) );
			// Presentation fills, so a surface with no stylesheet for the bars (the
			// widget) still draws them; a stylesheet's rules win over these.
			r.setAttribute( 'fill', 'currentColor' );
			if ( i === n - 1 && current ) { r.setAttribute( 'class', 'is-now' ); r.setAttribute( 'fill', '#e5484d' ); }
			svg.appendChild( r );
		} );
		if ( ! cfg ) {
			// Admin: the label carries the peak in words, as the public note does.
			var base = svg.getAttribute( 'data-label' ) || svg.getAttribute( 'aria-label' ) || '';
			svg.setAttribute( 'data-label', base );
			var caption = '';
			if ( peak > 0 ) {
				var ago = Math.round( ( Number( slots[ n - 1 ].t ) - Number( slots[ at ].t ) ) / 60 );
				svg.setAttribute( 'aria-label', base + ': peak ' + peak + ( ago > 0 ? ', ' + ago + ' minutes ago' : ', in the current 5 minutes' ) );
				caption = 'Last hour, per 5 minutes: peak ' + peak.toLocaleString( 'en-US' ) + ', ' + ( ago > 0 ? ago + ' minutes ago' : current ? 'now' : 'in the last 5 minutes' );
			} else {
				svg.setAttribute( 'aria-label', base + ': no readers' );
			}
			// The card's caption (SN Traffic): a lone bar with no words read as a
			// stray square. The admin page has no caption element; nothing to write.
			document.querySelectorAll( '[data-sn-live-hour-note]' ).forEach( function ( el ) { el.textContent = caption; } );
			return;
		}
		var note = String( cfg.hourNone );
		if ( peak > 0 ) {
			var mins = Math.round( ( Number( slots[ n - 1 ].t ) - Number( slots[ at ].t ) ) / 60 );
			note = String( cfg.hourPeak ).replace( '%1$s', peak.toLocaleString( locale ) ).replace( '%2$s', mins > 0 ? String( cfg.agoMin ).replace( '%s', String( mins ) ) : String( cfg.agoNow ) );
		}
		document.querySelectorAll( '[data-sn-live-hour-note]' ).forEach( function ( el ) { el.textContent = note; } );
	}

	// Being read now: a link per page with its reader count. Null (not read)
	// leaves the list as it was; an empty answer says nobody is on a page.
	// A ranked list (pages, or admin sources). Strings ride on the list's own
	// attributes (admin) or the public config; the public list says "reader(s)",
	// the admin one prints the bare count.
	function rows( list, items, linked ) {
		if ( ! Array.isArray( items ) ) {
			return;
		}
		var empty = list.getAttribute( 'data-empty' ) || ( cfg ? String( cfg.nobody ) : 'none' );
		// Fixed per surface, never copied from whatever row is first: after a
		// list with rows went empty, the copied class was '' (review on #1967).
		var emptyClass = cfg ? 'sn-public-stats__live-empty' : 'sn-live-admin__empty';
		while ( list.firstChild ) {
			list.removeChild( list.firstChild );
		}
		if ( ! items.length ) {
			var none = document.createElement( 'li' );
			none.className = emptyClass;
			none.textContent = empty;
			list.appendChild( none );
			return;
		}
		items.forEach( function ( p ) {
			var li = document.createElement( 'li' ), name = document.createElement( linked && p.url ? 'a' : 'span' ), n = document.createElement( 'span' );
			if ( linked && p.url ) { name.href = String( p.url ); }
			// A title in the other language says so, as in Most read. The row names Spanish; one that names none is in English. Home is a word of this page, not a title.
			if ( ! ( cfg && cfg.locale ) ) {
				if ( p.lang ) { name.setAttribute( 'lang', String( p.lang ) ); }
			} else if ( linked && p.url && ! p.lang ) {
				name.setAttribute( 'hreflang', 'en' );
				if ( p.label !== 'Home' ) { name.setAttribute( 'lang', 'en' ); }
			}
			name.textContent = String( cfg && cfg.home && p.label === 'Home' ? cfg.home : p.label );
			n.className = cfg ? 'sn-public-stats__views' : 'sn-live-admin__n';
			n.textContent = Number( p.readers ).toLocaleString( locale ) + ( cfg ? ' ' + String( Number( p.readers ) === 1 ? cfg.reader : cfg.readers ) : '' );
			li.appendChild( name );
			li.appendChild( n );
			var d = linked && ! cfg ? depth( list, p.scroll ) : '';
			if ( d ) {
				var line = document.createElement( 'span' );
				line.className = 'sn-live-admin__depth';
				line.textContent = d;
				li.appendChild( line );
			}
			list.appendChild( li );
		} );
	}
	// How far a page's readers have scrolled, in words (admin only; the strings
	// ride on the list). Each reader is said once, at their deepest milestone:
	// "1 past a quarter, 2 past halfway, 1 at the end". Not read (null, or a
	// cache from before the field) says nothing; read with nobody past a
	// quarter says "not scrolled yet".
	function depth( list, s ) {
		if ( ! s || typeof s !== 'object' || ! list.getAttribute( 'data-scroll-none' ) ) {
			return '';
		}
		var end = Number( s.reached_100 ) || 0, half = ( Number( s.reached_50 ) || 0 ) - end, quarter = ( Number( s.reached_25 ) || 0 ) - end - half;
		var parts = [ [ quarter, 'data-scroll-quarter' ], [ half, 'data-scroll-half' ], [ end, 'data-scroll-end' ] ].filter( function ( x ) { return x[ 0 ] > 0; } );
		return parts.length ? parts.map( function ( x ) { return list.getAttribute( x[ 1 ] ).replace( '%s', x[ 0 ].toLocaleString() ); } ).join( ', ' ) : list.getAttribute( 'data-scroll-none' );
	}
	function pages( list, data ) { rows( list, data.pages, true ); }
	// Readers now (admin only): the page each reader is on, then one line of
	// place, device, entry source and how far into the visit. Strings ride on
	// the list. Null (not read) leaves the list as it was.
	function readers( list, items ) {
		if ( ! Array.isArray( items ) ) {
			return;
		}
		while ( list.firstChild ) {
			list.removeChild( list.firstChild );
		}
		if ( ! items.length ) {
			var none = document.createElement( 'li' );
			none.className = 'sn-live-admin__empty';
			none.textContent = list.getAttribute( 'data-empty' ) || 'none';
			list.appendChild( none );
			return;
		}
		items.forEach( function ( r ) {
			var li = document.createElement( 'li' ), name = document.createElement( r.url ? 'a' : 'span' ), line = document.createElement( 'span' );
			if ( r.url ) { name.href = String( r.url ); }
			name.textContent = String( r.page );
			var parts = [ [ r.city, r.region, r.country ].filter( Boolean ).join( ', ' ), String( r.device || '' ) ];
			if ( r.source ) { parts.push( String( list.getAttribute( 'data-from' ) || '%s' ).replace( '%s', String( r.source ) ) ); }
			// 2026-11-17: in words, never color alone. A tab opened before the visitor code rotated; a (direct) visit near an automated hit.
			if ( r.open_tab ) { parts.unshift( String( list.getAttribute( 'data-open-tab' ) || '' ) ); }
			if ( r.paired === true ) { parts.push( String( list.getAttribute( 'data-paired' ) || '' ) ); }
			// No page view in view (only beacons): how far into the visit is not known, so nothing is said.
			if ( Number( r.pages ) === 1 ) {
				parts.push( String( list.getAttribute( 'data-visit-one' ) || '%s' ).replace( '%s', Number( r.minutes ).toLocaleString() ) );
			} else if ( Number( r.pages ) > 1 ) {
				parts.push( String( list.getAttribute( 'data-visit' ) || '%1$s, %2$s' ).replace( '%1$s', Number( r.minutes ).toLocaleString() ).replace( '%2$s', Number( r.pages ).toLocaleString() ) );
			}
			line.className = 'sn-live-admin__depth';
			line.textContent = parts.filter( Boolean ).join( ' · ' );
			li.appendChild( name );
			li.appendChild( line );
			list.appendChild( li );
		} );
	}

	function load() {
		var b = Math.floor( Date.now() / BUCKET );
		if ( admin ) {
			if ( ! window.wp || ! window.wp.apiFetch ) {
				return Promise.reject( new Error( 'no apiFetch' ) );
			}
			// Unique per request, never the shared bucket: an edge that caches
			// /wp-json/ past its headers can then neither serve an admin answer
			// to anyone else nor freeze the admin on a cached 401 (review on #1961).
			return window.wp.apiFetch( { path: '/signal-noise/v1/live/admin?n=' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2 ) } );
		}
		var url = String( cfg.url );
		return fetch( url + ( url.indexOf( '?' ) === -1 ? '?' : '&' ) + 'b=' + b, { credentials: 'omit' } )
			.then( function ( r ) {
				if ( ! r.ok ) {
					throw new Error( 'HTTP ' + r.status );
				}
				return r.json();
			} );
	}

	function tick() {
		if ( document.hidden || ! document.querySelector( '[data-sn-live],[data-sn-live-hour],[data-sn-live-pages],[data-sn-live-sources],[data-sn-live-readers],[data-sn-live-top],[data-sn-live-surge]' ) ) {
			return;
		}
		// apply() throwing on an answer it cannot use settles like a failed read.
		load().then( function ( data ) { apply( data ); } ).then( settle, function () {
			// The figures keep what they showed; the strip says it could not read.
			if ( cfg ) {
				meta( String( cfg.unknown ) );
			}
			settle();
		} );
	}

	// /stats paints its parts empty until the first answer (no "not read" in
	// display type on every load): whatever is still unread then says so in
	// words, and the strip stops being busy.
	function settle() {
		document.querySelectorAll( '[data-sn-live-pending]' ).forEach( function ( el ) {
			write( el, unread );
		} );
		document.querySelectorAll( '[data-sn-live-busy]' ).forEach( function ( el ) {
			el.removeAttribute( 'aria-busy' );
		} );
	}

	function start() {
		document.querySelectorAll( '[data-sn-live-busy]' ).forEach( function ( el ) {
			el.setAttribute( 'aria-busy', 'true' );
		} );
		tick();
		window.setInterval( tick, seconds * 1000 );
		// A surface that paints its figures after load (the Traffic widget) asks
		// for a read now instead of waiting up to a whole interval.
		document.addEventListener( 'sn-live-refresh', tick );
		document.addEventListener( 'visibilitychange', function () {
			if ( ! document.hidden ) {
				tick();
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}() );
