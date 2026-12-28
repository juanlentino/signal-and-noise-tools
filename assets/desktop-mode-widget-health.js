/**
 * Signal & Noise Tools — desktop-mode "SN Systems" widget (id sn-health, kept
 * so the card keeps its place on a saved desktop).
 *
 * SN Health, SN Uptime and SN Cron in one card, and Quick Actions' "Clear DB
 * overrides" button. One line when everything is fine ("All systems normal"),
 * and the detail rows only for what is not: a monitor that is down, a check
 * with findings or one that could not run, an orphaned cron event.
 *
 * MOUNT CONTRACT: assigned to window.desktopModeWidgets[ id ] — see
 * desktop-mode-widget-views.js for the full note on why this is the right
 * path for a PHP-declared widget.
 *
 * DATA. Health and cron are localized (window.snDesktopData.healthSummary and
 * .cronSummary, each one cheap read; healthSummary is NULL when no scan has
 * ever run, never a 0/0 pass). Uptime is the signal-noise/uptime-status
 * ability, detail tier (statuses from a 90s server cache, availability and
 * response times from their own caches), fetched on mount and
 * every two minutes while the card is visible: it is the one reading here that
 * changes while a desktop sits open.
 *
 * @since plugin v9.52.0
 */
( function() {
	'use strict';

	// 2026-10-12 audit: a failure says what happened in words, never a
	// function name. snt-ability-run.js is the script that reads the site.
	var NO_RUNNER = 'the S&N status reader did not load; reload the desktop';

	if ( typeof window === 'undefined' ) {
		return;
	}

	// v10.43.0 — OpenStation rename compat (REJECT #11 MEDIUM fix): a
	// SELF-SUFFICIENT alias, not order-dependent on the external
	// assets/desktop-mode-os-compat.js prelude. openstation_resolve_script_payload()
	// (upstream payload.php:1371-1449) resolves only the handle's own src,
	// never walks deps, and server-sync/command-sync inject one bare
	// <script src="..."> tag per URL — so under a post-#475 mid-session
	// shell activation this file can run BEFORE the external prelude ever
	// does. Merge, don't clobber: if both globals already exist and differ
	// (a genuine race), copy the loser's keys into the survivor first.
	// Survivor = window.openStationWidgets, the name upstream itself reads
	// post-#475 (src/widgets/server-sync.ts) — see docs/openstation-compat.md.
	var __osWidgets = window.openStationWidgets || window.desktopModeWidgets || {};
	if ( window.desktopModeWidgets && window.desktopModeWidgets !== __osWidgets ) {
		for ( var __osKey in window.desktopModeWidgets ) {
			if ( ! ( __osKey in __osWidgets ) ) { __osWidgets[ __osKey ] = window.desktopModeWidgets[ __osKey ]; }
		}
	}
	window.desktopModeWidgets = window.openStationWidgets = __osWidgets;

	var data      = window.snDesktopData || {};
	// 2026-10-05: edge, cron-day and cache rows (inc/desktop-mode-status-extra.php), owner only.
	var extra     = ( data.statusExtra && data.statusExtra.systems ) || {};
	var healthUrl = ( data.pages && ( data.pages.health || data.pages.dashboard ) ) || ''; // 15.8.2: Monitoring › Health, the leaf the reading lives on
	// Monitors don't flap by the second; the statuses ride a 90s server cache
	// anyway, so a 2-minute poll never outruns the data underneath it.
	var REFRESH_MS = 2 * 60 * 1000;
	var LIST_CAP   = 2; // rows a growing list shows before "+N more"
	var TOAST_MS   = 3500;
	// WP-Cron runs on a page load, so a job is routinely "due" for seconds; it
	// is late only past this.
	var LATE_S     = 600;
	// A purge's deferred verify lands about 75 s after it; past this, a purge
	// still "verifying" is not in progress any more, it is unverified.
	var VERIFY_S   = 15 * 60;
	var SKEW_S     = 5 * 60;
	// The AI provider's refusal for an empty credit balance: the check is
	// paused, not broken, and nothing on this site can fix it (2026-10-05).
	var AI_CREDIT  = /credit balance is too low/i;
	/*
	 * WHERE EACH SECTION IS FIXED. A section that puts anything in the headline
	 * links to the screen where it is dealt with, so a yellow line is never a
	 * dead end (owner, 2026-10-05). Keys of window.snDesktopData.pages, or a
	 * URL for a fix that lives off the site.
	 */
	var FIX = {
		Uptime: { href: 'https://uptime.betterstack.com/', text: 'Open Better Stack' },
		Health: { page: 'health', text: 'Open Health' },
		Cron:   { page: 'cron', text: 'Open Cron' },
		Edge:   { page: 'cloudflare', text: 'Open Cloudflare' },
		Cache:  { page: 'cloudflare', text: 'Open Cloudflare' },
		// 2026-10-10: the analytics 2.0 verdict, read on S&N Analytics.
		Analytics: { page: 'analytics', text: 'Open Analytics' },
	};
	var BILLING = { href: 'https://console.anthropic.com/settings/billing', text: 'Open Anthropic billing' };

	/*
	 * PALETTE. The widget card is FIXED DARK GLASS, not a themeable surface
	 * (rgba(20,20,22,.55) + blur, color #fff; still a literal at OpenStation
	 * 1.x), so everything here is light-on-dark and text inherits the card's
	 * white. OpenStation 1.1.5 declared the card's own token contract (#1603,
	 * --os-ui-color-*: surface, text, text-subtle, border, accent): HAIRLINE and
	 * the link read it, each with today's literal as the fallback. The green,
	 * amber and red status colors have no widget token and stay literal; the
	 * shell's --wpd-* body palette is themed to read on a surface that CAN go
	 * light, so it would put dark green on dark glass under a light theme.
	 * Danger text is #ff9d94, lightened from the #c9503f chart red: the same
	 * hue is legible as a 1px line but muddy as text on dark glass.
	 */
	var SURFACE       = 'rgba(255,255,255,0.06)';
	var SURFACE_HOVER = 'rgba(255,255,255,0.13)';
	var HAIRLINE      = 'var(--os-ui-color-border, rgba(255,255,255,0.14))';
	var SUBTLE        = 'color:var(--os-ui-color-text-subtle, rgba(255,255,255,.7));';
	var OK_FG         = '#3fb950';
	var WARN_FG       = '#d29922';
	var DANGER_FG     = '#ff9d94';
	var DANGER_BG     = 'rgba(201,80,63,0.16)';
	var DANGER_LINE   = 'rgba(201,80,63,0.45)';
	var OK_BG         = 'rgba(63,185,80,0.14)';
	var OK_LINE       = 'rgba(63,185,80,0.32)';
	var LEVEL_TEXT    = { ok: 'Up', warn: 'Attention', alert: 'Down' };

	function el( tag, opts ) {
		var node = document.createElement( tag );
		opts = opts || {};
		if ( opts.style ) { node.setAttribute( 'style', opts.style ); }
		if ( opts.text != null ) { node.textContent = opts.text; }
		if ( opts.href != null ) { node.href = opts.href; }
		if ( opts.title != null ) { node.title = opts.title; }
		return node;
	}

	function briefWait( err, tries ) {
		return window.sntPollCadence && window.sntPollCadence.briefWait ? window.sntPollCadence.briefWait( err, tries ) : 0;
	}
	function isBrief( err ) {
		return !! ( window.sntPollCadence && window.sntPollCadence.brief && window.sntPollCadence.brief( err ) );
	}

	function clearChildren( node ) {
		while ( node.firstChild ) { node.removeChild( node.firstChild ); }
	}

	function num( v ) {
		var n = Number( v );
		return isNaN( n ) ? 0 : n;
	}

	/**
	 * "3d ago" from scanned_at. sn_health_run_scan() stores it as time() — a
	 * UNIX timestamp in SECONDS, not a MySQL datetime string. Never throws.
	 */
	function ago( scannedAt ) {
		var secs = Number( scannedAt );
		if ( ! secs || isNaN( secs ) || secs <= 0 ) { return ''; }
		var mins = Math.max( 0, Math.floor( ( Date.now() - secs * 1000 ) / 60000 ) );
		if ( mins < 60 ) { return mins + 'm ago'; }
		var hrs = Math.floor( mins / 60 );
		if ( hrs < 24 ) { return hrs + 'h ago'; }
		return Math.floor( hrs / 24 ) + 'd ago';
	}

	/**
	 * What each source says, as rows and a tally for the headline. A row is
	 * { label, value, tone }; `empty` stands in for rows a source could not give.
	 * tally: down, look (to look at), orphaned, skipped (could not run), unknown
	 * (not measured); and two that are not faults and never turn the dot
	 * amber: checking (a purge verifying right now), paused (an AI check
	 * waiting on the provider's credit).
	 */
	function readUptime( up, tally, stale ) {
		if ( 'pending' === up ) { return { rows: [ { label: 'Monitors', value: 'checking…' } ] }; }
		if ( ! up || up.error ) {
			tally.unknown++;
			return { empty: 'Uptime could not be read' + ( up && up.error ? ': ' + up.error : '.' ) };
		}
		// A failed poll after a good one keeps the good reading, says so, and
		// paints none of it green: it is the last answer, not the current one.
		if ( stale ) {
			var kept = readUptime( up, newTally() );
			tally.unknown++;
			return kept.empty ? kept : { rows: kept.rows.map( function( r ) { return { label: r.label, value: r.value, tone: OK_FG === r.tone ? '' : r.tone }; } ).concat( [ { label: 'Last check failed: ' + stale, value: '', tone: WARN_FG } ] ) };
		}
		if ( ! up.configured ) { tally.unknown++; return { empty: 'Better Stack is not configured.' }; }
		var mons = up.rows || [];
		if ( ! mons.length ) { tally.unknown++; return { empty: 'No monitors configured.' }; }
		var upN  = mons.filter( function( m ) { return 'ok' === m.level; } ).length;
		// Red only when a monitor is down; a shortfall of paused, maintenance,
		// pending or validating monitors is amber.
		var anyDown = mons.some( function( m ) { return 'alert' === m.level; } );
		var rows = [ { label: 'Monitors', value: upN + ' of ' + mons.length + ' up', tone: upN === mons.length ? '' : ( anyDown ? DANGER_FG : WARN_FG ) } ].concat( uptimeFigureRows( mons ), uptimeExtraRows( mons ) );
		// One line when all are up; each monitor only when one is not.
		if ( upN !== mons.length ) {
			var shown = 0;
			// Down monitors first, so the cap never hides an outage behind warnings.
			mons.slice().sort( function( a, b ) { return ( 'alert' === b.level ) - ( 'alert' === a.level ); } ).forEach( function( m ) {
				var level = String( m.level || 'unknown' );
				if ( 'ok' === level ) { return; } // the count above already says how many are up
				if ( 'alert' === level ) { tally.down++; } else { lookAt( tally, String( m.name || 'monitor' ) ); }
				if ( ++shown > LIST_CAP ) { return; } // counted in the verdict, named in the "+N more" row
				rows.push( { label: String( m.name || 'monitor' ), value: LEVEL_TEXT[ level ] || 'Unknown', tone: 'ok' === level ? OK_FG : ( 'alert' === level ? DANGER_FG : WARN_FG ) } );
			} );
			if ( shown > LIST_CAP ) { rows.push( { label: '+' + ( shown - LIST_CAP ) + ' more not up', value: '' } ); }
		}
		return { rows: rows };
	}

	/** A figure the read carries, as a number; null when it was not read (never a 0). */
	function figure( v ) {
		return null === v || undefined === v || '' === v || isNaN( Number( v ) ) ? null : Number( v );
	}

	/** "21 ms", "4.2 s", "28 s": seconds once a check passes one. */
	function msText( ms ) {
		if ( ms < 1000 ) { return Math.round( ms ) + ' ms'; }
		return ( ms < 10000 ? Math.round( ms / 100 ) / 10 : Math.round( ms / 1000 ) ) + ' s';
	}

	/**
	 * SN Uptime's per-monitor figures, one row each (2026-10-14, owner: the
	 * chained Monitors line was too long): the mean 30-day availability and
	 * the 24-hour MEDIAN response time (2026-10-13: the mean let a few checks
	 * near the timeout turn 21 ms into 282 ms). Several monitors show their
	 * medians as a range; a mean of medians is not a median. A figure no
	 * monitor reports says "not read", never 0.
	 */
	function uptimeFigureRows( mons ) {
		var av = mons.map( function( m ) { return figure( m.availability ); } ).filter( function( x ) { return null !== x; } );
		var md = mons.map( function( m ) { return figure( m.median_ms ); } ).filter( function( x ) { return null !== x; } );
		var lo = md.length ? msText( Math.min.apply( null, md ) ) : '';
		var hi = md.length ? msText( Math.max.apply( null, md ) ) : '';
		return [
			{ label: 'Availability · 30 days', value: av.length ? ( Math.round( av.reduce( function( a, b ) { return a + b; }, 0 ) / av.length * 100 ) / 100 ) + '%' : 'not read' },
			// Equal medians (or one monitor) print one value, never "120 ms to 120 ms".
			{ label: 'Response · 24 h', value: ! md.length ? 'not read' : ( lo === hi ? 'median ' + lo : 'medians ' + lo + ' to ' + hi ) }
		];
	}

	/**
	 * Two figures the uptime read already carries (2026-10-05): incidents over
	 * 30 days across the monitors that report them, and the slowest single
	 * check over 24 hours (2026-10-13): how long, where it ran and when, each
	 * piece left out when the read did not carry it. Left out when no monitor reports.
	 */
	function uptimeExtraRows( mons ) {
		var rows = [];
		var inc  = mons.filter( function( m ) { return m.incidents_30d !== null && m.incidents_30d !== undefined && ! isNaN( Number( m.incidents_30d ) ); } );
		if ( inc.length ) {
			// A total only when every monitor reported; otherwise say how many did.
			var sum = inc.reduce( function( a, m ) { return a + Number( m.incidents_30d ); }, 0 );
			rows.push( { label: 'Incidents · 30 days', value: String( sum ) + ( inc.length < mons.length ? ' · ' + inc.length + ' of ' + mons.length + ' monitors read' : '' ) } );
		}
		var timed = mons.filter( function( m ) { return null !== figure( m.max_ms ); } );
		// Heartbeats never carry a response time: they are not in the denominator.
		var timeable = mons.filter( function( m ) { return ! m.kind || 'monitor' === m.kind; } ).length;
		if ( timed.length ) {
			var slow  = timed.reduce( function( a, b ) { return figure( b.max_ms ) > figure( a.max_ms ) ? b : a; } );
			var at    = slow.max_at ? Date.parse( slow.max_at ) : NaN;
			var parts = timeable > 1 ? [ String( slow.name || 'monitor' ) ] : [];
			parts.push( msText( figure( slow.max_ms ) ) + ( slow.max_region ? ' from ' + String( slow.max_region ) : '' ) );
			if ( ! isNaN( at ) && ago( at / 1000 ) ) { parts.push( ago( at / 1000 ) ); }
			if ( timed.length < timeable ) { parts.push( timed.length + ' of ' + timeable + ' monitors timed' ); }
			rows.push( { label: 'Slowest', value: parts.join( ' · ' ) } );
		}
		return rows;
	}

	/** Edge 5xx for the last complete UTC day, against the day before. */
	function readEdge( e, tally ) {
		if ( ! e ) { tally.unknown++; return { empty: 'No complete day in the edge rollup yet.' }; } // not measured is never an all-clear.
		if ( e.failed ) { tally.unknown++; return { empty: 'The 5xx read for ' + String( e.day || 'the newest day' ) + ' failed.' }; }
		var total = num( e.total );
		// Every 5xx reaches the headline: most "through a Worker" rows are a
		// visitor's request the rights Worker forwarded (inc/edge-rollup.php),
		// so "who asked" cannot separate visitors from the Worker's own calls.
		// 2026-10-14: a day whose every 5xx the installs that day explain (a 503
		// on a dashboard or REST path while WordPress was in maintenance, within
		// three per install; inc/desktop-mode-status-extra.php) is said in words,
		// in the text color, and is not something to look at.
		var explained = total > 0 && true === e.explained && num( e.installs ) > 0;
		if ( total > 0 && ! explained ) { lookAt( tally, '5xx · ' + String( e.day || 'yesterday' ) ); }
		// 2026-10-10: how many a visitor asked for directly, of all. A floor, not
		// the whole answer: a visitor's request the Worker forwarded counts on
		// the Worker's side. A day stored before who-asked has no visitor
		// count, and none is painted (never a 0).
		// Short rows, so Edge fits beside Cache on one line (2026-10-10): the
		// count, the visitors among them when there were any, and the day before.
		var installs = num( e.installs );
		var rows = [ explained
			? { label: '5xx · ' + String( e.day || 'yesterday' ), value: total + ' · ' + installs + ( 1 === installs ? ' install' : ' installs' ) + ' that day', tone: '' }
			: { label: '5xx · ' + String( e.day || 'yesterday' ), value: String( total ), tone: total > 0 ? WARN_FG : '' } ];
		if ( total > 0 && typeof e.visitor === 'number' ) {
			rows.push( { label: 'Visitors, direct', value: String( Math.min( total, num( e.visitor ) ) ) } );
		}
		if ( null !== e.prior && undefined !== e.prior ) {
			rows.push( { label: 'Day before', value: String( num( e.prior ) ) } );
		}
		// Whose (2026-10-05): most of these are this dashboard's own polls, not
		// a reader's page. Said beside the count, never subtracted from it.
		if ( total > 0 && typeof e.dashboard === 'number' ) {
			var dash = Math.min( total, num( e.dashboard ) );
			rows.push( { label: 'Your dashboard', value: String( dash ) } );
		}
		return { rows: rows };
	}

	/** Cron runs over the last 24 hours, and the hooks that failed. */
	function cronDayRows( d, tally ) {
		if ( ! d ) {
			// The owner payload came but the history read did not: not measured.
			if ( data.statusExtra && data.statusExtra.systems ) { tally.unknown++; return [ { label: 'Last 24 hours', value: 'could not be read', tone: WARN_FG } ]; }
			return [];
		}
		var failed = num( d.failed );
		var hooks  = d.failing || [];
		// 2026-10-25: a job that failed and has run fine since is said in the
		// text color and is not something to look at; one still failing is.
		var healed = d.recovered || [];
		var stuck  = failed > 0 && ( hooks.length > 0 || ! healed.length );
		// Runs RECORDED: a scheduled run that dies fatally leaves no row, so "0
		// failed" would claim more than the history knows. Failures only when
		// some were recorded.
		var rows   = [ { label: 'Last 24 hours', value: num( d.fires ).toLocaleString( 'en-US' ) + ' runs recorded' + ( failed > 0 ? ' · ' + failed + ' failed' : '' ), tone: stuck ? WARN_FG : '' } ];
		if ( stuck ) {
			lookAt( tally, hooks.length ? String( hooks[0] ).replace( /^snt?_/, '' ) : 'Last 24 hours' );
			hooks.slice( 0, LIST_CAP ).forEach( function( h ) { rows.push( { label: String( h ).replace( /^snt?_/, '' ), value: 'failed', tone: WARN_FG } ); } );
			if ( hooks.length > LIST_CAP ) { rows.push( { label: '+' + ( hooks.length - LIST_CAP ) + ' more failed', value: '' } ); }
		}
		if ( failed > 0 ) {
			healed.slice( 0, LIST_CAP ).forEach( function( h ) { rows.push( { label: String( h ).replace( /^snt?_/, '' ), value: 'failed, ran fine since', tone: '' } ); } );
			if ( healed.length > LIST_CAP ) { rows.push( { label: '+' + ( healed.length - LIST_CAP ) + ' more ran fine since', value: '' } ); }
		}
		return rows;
	}

	/** The last full edge purge and how fresh the edge was after the last check. */
	function readCache( c, tally ) {
		if ( ! c ) { tally.unknown++; return { empty: 'No purge recorded yet.' }; } // no evidence is not a clean edge.
		var rows = [];
		var when = ago( c.last_purge );
		if ( when ) { rows.push( { label: 'Purged', value: when } ); }
		// Only a verified fresh edge stays out of the headline: stale is to look
		// at; pending (a purge still verifying) and unknown are not measured yet.
		var fresh = String( c.fresh || 'unknown' );
		// A purge verifying inside its window is in progress, not unmeasured;
		// one still "verifying" past it never got its check.
		// Aged from the report's own time: the ledger's last purge also moves on
		// a manual purge, which never touches a pending report (Codex on #1925).
		var since    = num( c.fresh_time ) > 0 ? Date.now() / 1000 - num( c.fresh_time ) : Infinity;
		// A report from the future is broken timing, not a check in progress
		// (Codex on #1925); SKEW_S allows the ordinary browser/server drift.
		var checking = 'pending' === fresh && since >= -SKEW_S && since < VERIFY_S;
		if ( 'stale' === fresh ) { lookAt( tally, 'Freshness' ); } else if ( checking ) { tally.checking++; } else if ( 'fresh' !== fresh ) { tally.unknown++; }
		rows.push( { label: 'Freshness', value: String( c.headline || ( 'unknown' === fresh ? 'not verified yet' : fresh ) ), tone: 'fresh' === fresh || checking ? '' : WARN_FG } );
		return rows.length ? { rows: rows } : { empty: 'No purge recorded yet.' };
	}

	/**
	 * The analytics 2.0 verdict the reads follow: the stored one, or the one in
	 * the plugin's code when none is stored (the watch asks for it back).
	 * A reset waiting for an exact day is said, never amber: nothing on the
	 * site fixes it. Only the legacy write stopping on a bad verdict is.
	 */
	function readAnalytics2( a, tally ) {
		if ( ! a || a.bad ) {
			lookAt( tally, 'Cutover check' );
			return { rows: [ { label: 'Cutover check', value: 'legacy write stopped on a bad verdict', tone: WARN_FG } ] };
		}
		// "clean since Oct 7 · last exact day Oct 8" (2026-10-10): a count of
		// days read as if every day since were checked, but a sampled day is
		// neither counted nor a reset, so the card says the two dates instead.
		var value = a.ok ? 'clean since ' + String( a.since ) + ( a.last ? ' · last exact day ' + String( a.last ) : '' ) + ( a.frozen ? ' · frozen' : '' ) + ( a.builtin ? ' · from the plugin, none stored' : '' )
			: a.reset ? 'reset ' + String( a.reset ) + ' · no exact day since'
			: 'not verified yet · no exact day so far';
		return { rows: [ { label: 'Cutover check', value: value } ] };
	}

	/** The watches due now (sn-status{watches}): a to-do, not a fault. */
	function readWatches( list, tally ) {
		tally.due += list.length;
		var rows = list.slice( 0, LIST_CAP ).map( function( w ) { return { label: 'Watch due: ' + String( w.label ), value: w.finding ? String( w.finding ) : '' }; } );
		if ( list.length > LIST_CAP ) { rows.push( { label: '+' + ( list.length - LIST_CAP ) + ' more due', value: '' } ); }
		return { rows: rows };
	}

	/** A credential failing, and the Cloudflare token when it is not active or expires soon. */
	function readCredentials( c, tally ) {
		var rows = [];
		var fix  = [];
		var keys = c.keyring || [];
		keys.forEach( function( k ) { lookAt( tally, 'Credential ' + String( k.id ) ); rows.push( { label: 'Credential ' + String( k.id ), value: String( k.verdict ), tone: WARN_FG } ); } );
		if ( keys.length ) { fix.push( pageFix( 'credentials', 'Open Credentials' ) ); }
		if ( c.cloudflare ) {
			lookAt( tally, 'Cloudflare API token' );
			rows.push( { label: 'Cloudflare API token', value: 'active' === c.cloudflare.status && c.cloudflare.expires ? 'expires ' + String( c.cloudflare.expires ) : String( c.cloudflare.status ), tone: WARN_FG } );
			fix.push( pageFix( 'cloudflare', 'Open Cloudflare' ) );
		}
		return { rows: rows, fix: fix.filter( Boolean ) };
	}

	function readHealth( h, tally ) {
		if ( ! h ) { tally.unknown++; return { empty: 'No health scan yet.' }; }
		var all     = h.skipped || [];
		var paused  = all.filter( function( s ) { return AI_CREDIT.test( String( s.reason || '' ) ); } );
		var skipped = all.filter( function( s ) { return paused.indexOf( s ) < 0; } );
		var lookN   = Math.max( 0, num( h.total ) - num( h.passed ) - all.length );
		var age     = ago( h.scanned_at );
		// Named by the flagged rows below, in the order they paint.
		var flaggedNames = ( h.flagged || [] ).map( function( f ) { return String( f.label ); } );
		for ( var i = 0; i < lookN; i++ ) { lookAt( tally, flaggedNames[ i ] || 'Checks' ); }
		tally.skipped += skipped.length;
		tally.paused  += paused.length;
		var rows = [ {
			label: 'Checks' + ( age ? ' · scanned ' + age : '' ),
			value: lookN || all.length ? num( h.passed ) + ' of ' + num( h.total ) + ' passed' : 'All ' + num( h.total ) + ' passed',
		} ];
		// WHICH checks, ranked count-desc by the server and capped at 4; a
		// check that could not run is named apart, its reason left to the tab.
		// Two of each at most, the rest counted, so a bad scan never pushes the
		// buttons out of the card; every check is on the Health tab.
		var flagged = h.flagged || [];
		flagged.slice( 0, LIST_CAP ).forEach( function( f ) { rows.push( { label: String( f.label ), value: String( f.count ), tone: WARN_FG } ); } );
		var moreFlagged = Math.max( 0, flagged.length - LIST_CAP ) + num( h.flagged_more );
		if ( moreFlagged > 0 ) { rows.push( { label: '+' + moreFlagged + ' more to look at', value: '' } ); }
		skipped.slice( 0, LIST_CAP ).forEach( function( s ) { rows.push( { label: String( s.label ), value: 'could not run', tone: WARN_FG } ); } );
		if ( skipped.length > LIST_CAP ) { rows.push( { label: '+' + ( skipped.length - LIST_CAP ) + ' more could not run', value: '' } ); }
		// Paused, in the card's plain text: still said, never amber.
		paused.forEach( function( s ) { rows.push( { label: String( s.label ), value: 'paused: AI credit out', tone: 'var(--os-ui-color-text-subtle, rgba(255,255,255,.7))' } ); } );
		// Billing beside the Health tab when both apply (Codex on #1925).
		return { rows: rows, fix: paused.length ? [ BILLING ] : [] };
	}

	function readCron( c, tally ) {
		// ABSENT IS NOT ZERO: no `total` key is "we never looked".
		if ( ! c || ! Object.prototype.hasOwnProperty.call( c, 'total' ) ) { tally.unknown++; return { empty: 'Cron is not measured on this install.' }; }
		var total   = num( c.total );
		var orphans = num( c.orphans );
		var next    = c.next && typeof c.next === 'object' && c.next.hook ? c.next : null;
		var lateS   = next ? Math.max( 0, -num( next.in_s ) ) : 0;
		var late    = lateS > LATE_S;
		// 2026-10-10: the S&N jobs of every WP-cron event, when the count came.
		var sn      = typeof c.sn_count === 'number' ? 'S&N jobs · ' + c.sn_count + ' of ' : '';
		var row     = { label: sn + total + ' scheduled', value: next ? 'next: ' + String( next.hook ).replace( /^snt?_/, '' ) + ( late ? ' · ' + Math.round( lateS / 60 ) + ' min late' : '' ) : '' };
		if ( late ) { row.tone = WARN_FG; lookAt( tally, row.value ); }
		var rows = [ row ].concat( cronDayRows( extra.cron, tally ) );
		if ( orphans > 0 ) { tally.orphaned += orphans; rows.push( { label: 'Orphaned', value: String( orphans ), tone: WARN_FG } ); }
		// The cron-health verdict, only when it is not ok: the counts cannot say
		// "a recurring job is expected and not scheduled"; this can.
		var health = c.health && typeof c.health === 'object' ? c.health : null;
		if ( health && Object.prototype.hasOwnProperty.call( health, 'ok' ) && ! health.ok && health.summary ) {
			lookAt( tally, String( health.summary ) );
			rows.push( { label: String( health.summary ), value: '', tone: WARN_FG } );
		}
		return { rows: rows };
	}

	/**
	 * One thing to look at, counted and named by its amber row's own label
	 * (2026-10-16, owner: "1 to look at" did not say what). The row's " · "
	 * becomes a space here, where " · " already separates the headline's parts.
	 */
	function lookAt( tally, name ) {
		tally.look++;
		tally.lookNames.push( String( name ).replace( / · /g, ' ' ) );
	}

	/** "1 to look at: 5xx Oct 15 · 1 could not run", or '' when there is nothing to say. */
	function headlineText( t ) {
		var parts = [];
		var named = t.lookNames && t.lookNames.length ? ': ' + t.lookNames[0] + ( t.look > 1 ? ' +' + ( t.look - 1 ) + ' more' : '' ) : '';
		if ( t.down )     { parts.push( t.down + ' down' ); }
		if ( t.look )     { parts.push( t.look + ' to look at' + named ); }
		if ( t.orphaned ) { parts.push( t.orphaned + ' orphaned' ); }
		if ( t.skipped )  { parts.push( t.skipped + ' could not run' ); }
		if ( t.unknown )  { parts.push( t.unknown + ' not measured' ); }
		if ( t.checking ) { parts.push( t.checking + ' verifying' ); }
		if ( t.paused )   { parts.push( t.paused + ' paused' ); }
		if ( t.due )      { parts.push( t.due + ( 1 === t.due ? ' watch due' : ' watches due' ) ); }
		return parts.join( ' · ' );
	}

	function newTally() {
		return { down: 0, look: 0, lookNames: [], orphaned: 0, skipped: 0, unknown: 0, checking: 0, paused: 0, due: 0 };
	}

	/** The counts that make the dot amber (or red): everything but checking, paused and due. */
	function faults( t ) {
		return t.down + t.look + t.orphaned + t.skipped + t.unknown;
	}

	/** The section's fix link, as { href, text }, or null when the page is not known. */
	function fixFor( title ) {
		var f = FIX[ title ];
		if ( ! f ) { return null; }
		return f.href ? { href: f.href, text: f.text } : pageFix( f.page, f.text );
	}

	/** A link to one of window.snDesktopData.pages, or null when that page is not known. */
	function pageFix( page, text ) {
		var href = ( data.pages && data.pages[ page ] ) || '';
		return href ? { href: href, text: text } : null;
	}

	// bare: a column of the card kit's pair, which draws the one hairline.
	function section( title, read, first, bare ) {
		var box  = el( 'div', { style: bare ? '' : 'margin-top:' + ( first ? '8px' : '6px' ) + ';padding-top:' + ( first ? '8px' : '6px' ) + ';border-top:1px solid ' + HAIRLINE + ';' } );
		var head = el( 'div', { text: title, style: 'font-size:11px;margin-bottom:2px;' + SUBTLE } );
		head.setAttribute( 'role', 'heading' );
		head.setAttribute( 'aria-level', '3' );
		box.appendChild( head );
		if ( read.empty ) {
			box.appendChild( el( 'div', { text: read.empty, style: 'font-size:11px;padding:2px 0;' + SUBTLE } ) );
			return fixLink( box, read.fix );
		}
		var list = el( 'div' );
		list.setAttribute( 'role', 'list' );
		read.rows.forEach( function( r ) {
			var row = el( 'div', { style: 'display:flex;flex-wrap:wrap;align-items:baseline;justify-content:space-between;column-gap:8px;padding:2px 0;font-size:11px;' } );
			row.setAttribute( 'role', 'listitem' );
			row.appendChild( el( 'span', { text: r.label, style: 'min-width:0;white-space:normal;overflow-wrap:break-word;' + SUBTLE } ) );
			if ( r.value ) {
				row.appendChild( el( 'span', { text: r.value, style: 'flex:0 1 auto;max-width:100%;margin-left:auto;text-align:right;overflow-wrap:anywhere;font-variant-numeric:tabular-nums;font-weight:600;' + ( r.tone ? 'color:' + r.tone + ';' : '' ) } ) );
			}
			list.appendChild( row );
		} );
		box.appendChild( list );
		return fixLink( box, read.fix );
	}

	/** Append the section's fix links, styled as the card's "Open Health →". */
	function fixLink( box, fixes ) {
		( fixes || [] ).forEach( function( fix ) { fixOne( box, fix ); } );
		return box;
	}

	function fixOne( box, fix ) {
		var origin   = ( window.location && window.location.origin ) || '';
		var external = /^https?:/.test( fix.href ) && ( ! origin || fix.href.indexOf( origin ) !== 0 );
		var a = el( 'a', { href: fix.href, text: fix.text, style: 'display:inline-flex;align-items:center;gap:4px;margin-right:12px;min-height:24px;font-size:11px;color:var(--snt-link, var(--os-ui-accent-strong, var(--os-ui-color-accent, #4a9eff)));text-decoration:none;' } );
		if ( external ) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
		var arr = el( 'span', { text: external ? '↗' : '→' } );
		arr.setAttribute( 'aria-hidden', 'true' ); // the arrow is decoration; the words name the place
		a.appendChild( arr );
		if ( external ) {
			// Said to a screen reader, not shown: the visible name stays the words (WCAG 2.5.3).
			a.appendChild( el( 'span', { text: ' (opens in a new tab)', style: 'position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;' } ) );
		}
		box.appendChild( a );
		return box;
	}

	/** Hover feedback for an inline-styled button (no stylesheet here). */
	function hoverable( btn ) {
		btn.addEventListener( 'mouseenter', function() {
			if ( btn.getAttribute( 'aria-busy' ) !== 'true' ) { btn.style.background = SURFACE_HOVER; }
		} );
		btn.addEventListener( 'mouseleave', function() { btn.style.background = SURFACE; } );
	}

	// The shell's own toast (wp.os.showToast, Stable) paints at the top of the
	// shell and never grows the card. The in-card line is the fallback for a
	// shell without it.
	function shellToast( message ) {
		var os = ( window.wp && ( window.wp.os || window.wp.desktop ) ) || null;
		if ( ! os || typeof os.showToast !== 'function' ) { return false; }
		try {
			os.showToast( { message: String( message ), duration: TOAST_MS, source: 'sn-systems' } );
			return true;
		} catch ( e ) {
			return false;
		}
	}

	// The shell's own confirm dialog when there is one (wp.os.confirm, the one
	// snt-confirm.js opens on the station), else the browser's. Resolves a boolean.
	function confirmAction( message ) {
		var os = window.wp && window.wp.os;
		if ( os && typeof os.confirm === 'function' ) {
			// The card sits outside every S&N window: mark the dialog for the
			// readable danger ink (assets/desktop-mode.js, review on #2023),
			// and disarm however the confirm ends.
			var disarm = typeof window.sntMarkNextDialog === 'function' ? window.sntMarkNextDialog() : null;
			var asked;
			try {
				asked = Promise.resolve( os.confirm( { title: 'Clear DB overrides?', message: message, confirmLabel: 'Clear overrides', danger: true } ) );
			} catch ( e ) {
				asked = Promise.reject( e );
			}
			if ( typeof disarm === 'function' ) {
				asked.then( disarm, disarm );
			}
			return asked;
		}
		if ( typeof window.sntConfirm === 'function' ) {
			return Promise.resolve( window.sntConfirm( { title: 'Clear DB overrides?', message: message, confirmLabel: 'Clear overrides', danger: true } ) );
		}
		return Promise.resolve( typeof window.confirm === 'function' ? window.confirm( message ) : false );
	}

	window.desktopModeWidgets['sn-health'] = function( container, ctx ) { // eslint-disable-line no-unused-vars
		var torn      = false;
		var timer     = null;
		var pending   = false;
		var controller = null; // the in-flight uptime read, aborted at teardown
		var lastAt    = 0;
		var nextAt    = 0;
		var lastDelay = REFRESH_MS;
		var failures  = 0;
		var uptime    = 'pending';
		var stale     = ''; // why the last poll failed, while a good reading is kept
		var brief     = 0;     // brief misses (a 503, no answer) since the last good read
		var quiet     = false; // one is being retried: "Updating, retrying." under Uptime
		// 2026-10-12 audit: the Health, Cron, Edge and Cache lines' re-read
		// failed silently, so a kept reading passed for current. When they
		// were read (the page-load localize, then each good re-read), and
		// whether the latest re-read failed (false, or its rejection).
		var linesAt    = ( Number( data.statusExtra && data.statusExtra.at ) * 1000 ) || Date.now();
		var linesStale = false;
		var toastTimer = 0;

		var wrap = el( 'div', { style: 'padding:10px 12px;color:inherit;' } );
		// The verdict line is the live region: it is rewritten only when its
		// words change, so a background poll that finds the same answer says nothing.
		var head = el( 'div', { style: 'display:flex;align-items:center;gap:8px;' } );
		var dot  = el( 'span', { style: 'width:9px;height:9px;border-radius:50%;flex:0 0 auto;background:' + WARN_FG + ';' } );
		dot.setAttribute( 'aria-hidden', 'true' );
		var verdict = el( 'span', { text: 'Checking…', style: 'font-size:14px;font-weight:600;font-variant-numeric:tabular-nums;' } );
		verdict.setAttribute( 'role', 'status' );
		head.appendChild( dot );
		head.appendChild( verdict );
		wrap.appendChild( head );
		var detail = el( 'div' );
		wrap.appendChild( detail );

		// Moved from SN Quick Actions: the same ability call, now behind a confirm
		// (it deletes this theme's wp_template / wp_template_part rows; menus are kept).
		var btn = el( 'button', {
			text:  'Clear DB overrides',
			// The cards' one button style (SN Provenance's Sweep now), on the link's line.
			style: 'font:inherit;font-size:11px;padding:2px 10px;border-radius:5px;border:1px solid rgba(128,128,128,.45);background:transparent;color:inherit;cursor:pointer;min-height:24px;',
		} );
		btn.type = 'button';
		hoverable( btn );
		btn.addEventListener( 'click', function() {
			if ( btn.getAttribute( 'aria-busy' ) === 'true' ) { return; }
			if ( typeof window.sntAbilityRun !== 'function' ) { toast( 'Could not clear: ' + NO_RUNNER + '.', false ); return; }
			// Busy before the dialog: a second click while it is open must not open another.
			btn.setAttribute( 'aria-busy', 'true' );
			confirmAction( 'Remove this theme\'s saved template overrides from the database, so the theme files are what renders? Menus are kept.' ).then( function( yes ) {
				if ( ! yes || torn ) { btn.removeAttribute( 'aria-busy' ); return; }
				btn.textContent   = 'Clearing…';
				btn.style.opacity = '0.55';
				return window.sntAbilityRun( 'clear-template-overrides' ).then( function( res ) {
					toast( ( res && res.message ) ? res.message : 'Overrides cleared.', !! ( res && res.ok ) );
				}, function( err ) {
					toast( ( err && err.message ) ? err.message : 'Action failed.', false );
				} ).then( function() {
					btn.textContent   = 'Clear DB overrides';
					btn.style.opacity = '1';
					btn.removeAttribute( 'aria-busy' );
				} );
			} ).catch( function() {
				// The confirm never opened (it threw or rejected): nothing ran,
				// so the button is free again (review on #2023).
				btn.removeAttribute( 'aria-busy' );
			} );
		} );
		var actions = el( 'div', { style: 'margin-top:10px;display:flex;flex-wrap:wrap;gap:4px 12px;align-items:center;' } );
		actions.appendChild( btn );
		wrap.appendChild( actions );

		// "Open Health" closes the Health section now (paint()), not this row.
		container.appendChild( wrap );

		function toast( message, success ) {
			if ( shellToast( message ) ) { return; }
			var old = wrap.querySelector ? wrap.querySelector( '.sn-dm-toast' ) : null;
			if ( old && old.parentNode ) { old.parentNode.removeChild( old ); }
			var t = el( 'div', { style: 'margin-top:10px;padding:8px 10px;border-radius:8px;font-size:11px;line-height:1.35;background:' + ( success ? OK_BG : DANGER_BG ) + ';color:' + ( success ? OK_FG : DANGER_FG ) + ';border:1px solid ' + ( success ? OK_LINE : DANGER_LINE ) + ';' } );
			t.className = 'sn-dm-toast';
			// A status region announces a change, so it is attached empty and filled after.
			t.setAttribute( 'role', 'status' );
			wrap.appendChild( t );
			t.textContent = message;
			toastTimer = window.setTimeout( function() {
				toastTimer = 0;
				if ( t.parentNode ) { t.parentNode.removeChild( t ); }
			}, TOAST_MS );
		}

		function paint() {
			if ( torn ) { return; }
			var tally = newTally();
			// Each read with the fix link for whatever it added to the headline.
			var read  = function( title, fn ) {
				var before = faults( tally ), r = fn();
				// Health always links to its tab (it was the bottom row's link,
				// 2026-10-05); every other section only when it added a fault.
				var f = 'Health' === title && healthUrl ? { href: healthUrl, text: 'Open Health' } : ( faults( tally ) > before ? fixFor( title ) : null );
				r.fix = ( r.fix || [] ).concat( f ? [ f ] : [] );
				return [ title, r ];
			};
			var reads = [
				read( 'Uptime', function() { return readUptime( uptime, tally, stale ); } ),
				read( 'Health', function() { return readHealth( data.healthSummary, tally ); } ),
				read( 'Cron', function() { return readCron( data.cronSummary, tally ); } ),
			];
			// A brief miss (assets/snt-poll-cadence.js) leaves the reading as it
			// was, adds no fault, and says it is retrying, in the plain row tone.
			if ( quiet && reads[0][1].rows ) {
				reads[0][1].rows = reads[0][1].rows.concat( [ { label: window.sntPollCadence.BRIEF_TEXT, value: '', tone: '' } ] );
			}
			// Edge and Cache only when the owner payload came: without it (another
			// role, an older build) there is no source to call unmeasured.
			if ( data.statusExtra && data.statusExtra.systems ) {
				// Edge beside Cache (2026-10-10): `pair` joins a read to the next.
				var edge = read( 'Edge', function() { return readEdge( extra.edge, tally ); } );
				edge.pair = true;
				reads.push( edge, read( 'Cache', function() { return readCache( extra.cache, tally ); } ) );
				// An older cached payload without the key paints no line.
				if ( Object.prototype.hasOwnProperty.call( extra, 'analytics2' ) ) {
					reads.push( read( 'Analytics', function() { return readAnalytics2( extra.analytics2, tally ); } ) );
				}
				// Only when something is due, or wrong.
				if ( extra.watches && extra.watches.length ) {
					reads.push( read( 'Watches', function() { return readWatches( extra.watches, tally ); } ) );
				}
				var cred = extra.credentials;
				if ( cred && ( ( cred.keyring && cred.keyring.length ) || cred.cloudflare ) ) {
					reads.push( read( 'Credentials', function() { return readCredentials( cred, tally ); } ) );
				}
			}
			// A failed re-read keeps the lines and says so under Health, the way
			// a failed uptime check does under Uptime: the last answer, not a
			// current one.
			// A brief miss rides the uptime poll's retry: quiet while that one is.
			if ( linesStale && ! ( quiet && isBrief( linesStale ) ) ) {
				tally.unknown++;
				// Every line the re-read feeds that this paint shows (review on
				// #2023: Analytics, Watches and Credentials come from it too).
				var fed    = reads.map( function( r ) { return r[0]; } ).filter( function( t ) { return 'Uptime' !== t; } );
				var named  = fed.length > 1 ? fed.slice( 0, -1 ).join( ', ' ) + ' and ' + fed[ fed.length - 1 ] : fed.join( '' );
				var health = reads[1][1];
				var note   = named + ' not re-read; showing the ' + new Date( linesAt ).toLocaleTimeString( [], { hour: '2-digit', minute: '2-digit' } ) + ' reading';
				if ( health.empty ) {
					health.empty += ' ' + note + '.';
				} else {
					health.rows = health.rows.concat( [ { label: note, value: '', tone: WARN_FG } ] );
				}
			}
			var words = 'pending' === uptime ? 'Checking…' : ( headlineText( tally ) || 'All systems normal' );
			if ( verdict.textContent !== words ) { verdict.textContent = words; }
			// Gray, not green, when the only words are verifying or paused: not a
			// fault, and not everything ran either.
			dot.style.background = 'pending' === uptime ? SURFACE_HOVER : tally.down ? DANGER_FG : faults( tally ) ? WARN_FG : ( 'All systems normal' === words ? OK_FG : SURFACE_HOVER );
			// A repaint rebuilds the section links: a keyboard user on one keeps
			// it (Codex on #1927), found again by its address and words.
			var focused = document.activeElement && detail.contains && detail.contains( document.activeElement ) && 'A' === document.activeElement.tagName ? document.activeElement : null;
			var key     = focused ? focused.href + '|' + focused.textContent : '';
			clearChildren( detail );
			var kit = window.sntCardKit;
			for ( var i = 0; i < reads.length; i++ ) {
				var r = reads[ i ];
				// Without the kit (an older shell), the pair stacks.
				if ( r.pair && kit && reads[ i + 1 ] ) {
					var next = reads[ ++i ];
					detail.appendChild( kit.pair( section( r[0], r[1], false, true ), section( next[0], next[1], false, true ) ) );
				} else {
					detail.appendChild( section( r[0], r[1], 0 === i ) );
				}
			}
			if ( key ) {
				var back = Array.prototype.filter.call( detail.querySelectorAll( 'a' ), function( a ) { return a.href + '|' + a.textContent === key; } )[0];
				if ( back ) { back.focus(); }
			}
		}

		// Recipe 2 (OpenStation docs/examples/register-widget.md, #1603), as SN
		// Uptime polled: no poll while the tab is hidden, and reveal re-arms for
		// what is left of the wait (zero when the reading went stale). Focus-aware
		// (assets/snt-poll-cadence.js): the full rate while the window is focused,
		// IDLE_MS while it is only visible.
		function cadence( ms ) {
			return window.sntPollCadence ? window.sntPollCadence.wait( ms ) : ms;
		}
		function arm() {
			window.clearTimeout( timer );
			if ( torn || pending || document.hidden ) { return; }
			// A brief miss's retry (under the period) is kept as it is.
			nextAt = lastAt + ( lastDelay < REFRESH_MS ? lastDelay : Math.max( lastDelay, cadence( REFRESH_MS ) ) );
			var C = window.sntPollCadence, due = Math.max( 0, nextAt - Date.now() );
			timer = window.setTimeout( refresh, C && C.jitter ? C.jitter( due ) : due );
		}
		function refresh() {
			if ( torn || pending ) { return; }
			pending = true;
			controller = window.AbortController ? new window.AbortController() : null;
			var delay = REFRESH_MS;
			// SN Uptime's resilience contract: the promise boundary catches a
			// missing runner or a synchronous throw; a malformed answer is a
			// failure; a failure backs off (doubling, capped at 15 min, never
			// sooner than the server's retry_after) and keeps the last good reading.
			Promise.resolve().then( function() {
				if ( torn ) { return; }
				if ( typeof window.sntAbilityRun !== 'function' ) { throw new Error( NO_RUNNER ); }
				// detail: the 30-day availability and response times the first row condenses.
				// 2026-10-10: the health, cron, edge and cache lines were read once,
				// from the page-load localize. Re-read them beside the monitors
				// (owner only: the localize carries statusExtra only for the
				// owner); a failure keeps the lines already shown.
				if ( data.statusExtra && window.wp && window.wp.apiFetch ) {
					window.wp.apiFetch( { path: '/signal-noise/v1/desktop/systems', signal: controller ? controller.signal : undefined } ).then( function( lines ) {
						if ( torn || ! lines || 'object' !== typeof lines ) { return; }
						data  = Object.assign( {}, data, { healthSummary: lines.healthSummary, cronSummary: lines.cronSummary, statusExtra: lines.statusExtra || data.statusExtra } );
						extra = ( data.statusExtra && data.statusExtra.systems ) || extra;
						linesAt    = ( Number( lines.statusExtra && lines.statusExtra.at ) * 1000 ) || Date.now();
						linesStale = false;
						paint();
					} ).catch( function( err ) {
						if ( torn ) { return; }
						linesStale = err || true;
						// Painted once the uptime read settles (its .then paints): a
						// brief miss landing first must not flash "not re-read" and
						// then take it back in the live verdict (review on #2060).
						if ( ! pending ) { paint(); }
					} );
				}
				return window.sntAbilityRun( 'uptime-status', { detail: true }, { signal: controller ? controller.signal : undefined, silent: true } );
			} ).then( function( res ) {
				if ( torn ) { return; }
				if ( ! res || typeof res.configured !== 'boolean' || ( res.configured && ( ! Array.isArray( res.rows ) || ! res.rows.every( function( row ) { return row && typeof row === 'object' && ! Array.isArray( row ); } ) ) ) ) { throw new Error( 'The site sent an incomplete uptime reading' ); }
				if ( res.error ) { throw new Error( res.error ); }
				uptime   = res;
				stale    = '';
				failures = 0;
				brief    = 0;
				quiet    = false;
			} ).catch( function( err ) {
				if ( torn ) { return; }
				var soon = failures ? 0 : briefWait( err, brief );
				if ( soon ) {
					brief++;
					delay = soon;
					quiet = true;
					return;
				}
				quiet = false;
				failures++;
				delay = Math.min( 15 * 60 * 1000, REFRESH_MS * Math.pow( 2, Math.min( failures - 1, 4 ) ) );
				// wp.apiFetch rejects with parsed WP_Error JSON, NOT a Response.
				var retry = Number( err && err.data && err.data.retry_after );
				// Reject malformed hints beyond the browser's signed 32-bit timer range.
				// A brief miss's hint is never honored (maintenance says 600 s for seconds).
				if ( ! isBrief( err ) && isFinite( retry ) && retry > 0 && retry <= 2147483 ) { delay = Math.max( delay, retry * 1000 ); }
				var message = ( err && err.message ) || 'unknown error';
				if ( uptime && 'pending' !== uptime && ! uptime.error ) {
					stale = message;
				} else {
					uptime = { configured: true, rows: [], error: message };
				}
			} ).then( function() {
				pending    = false;
				controller = null;
				lastAt    = Date.now();
				lastDelay = delay;
				paint();
				arm();
			} );
		}
		function onVisibilityChange() {
			if ( document.hidden ) { window.clearTimeout( timer ); return; }
			arm();
		}
		document.addEventListener( 'visibilitychange', onVisibilityChange );
		var unwatchFocus = window.sntPollCadence ? window.sntPollCadence.onFocusChange( onVisibilityChange ) : function() {};

		paint();
		refresh();

		return function teardown() {
			torn = true;
			window.clearTimeout( timer );
			if ( toastTimer ) { window.clearTimeout( toastTimer ); }
			document.removeEventListener( 'visibilitychange', onVisibilityChange );
			unwatchFocus();
			if ( controller ) { controller.abort(); }
			if ( wrap.parentNode ) { wrap.parentNode.removeChild( wrap ); }
		};
	};

} )();
