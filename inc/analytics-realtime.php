<?php
/**
 * Signal & Noise — first-party analytics "visitors now" realtime tier (P2).
 *
 * The ephemeral counterpart to inc/analytics-rollup.php's durable daily table:
 * per-class "current visitors" counts (human / suspect / bot) — distinct
 * visitor-day hashes seen in the last few minutes — read from a short-lived
 * transient that an admin_init SWR warmer refreshes via non-blocking
 * background single-events. 30 s is the age at which the warmer queues an
 * event, not the freshness delivered: this site sets DISABLE_WP_CRON
 * (inc/wp-cron-offload.php), so a queued event waits for the system cron,
 * which runs every 5 minutes. Mirrors the retired Plausible client's
 * realtime-single-events pattern.
 *
 * No table and no recurring cron: a "now" number is only meaningful while
 * someone is looking at the dashboard, so the warmer schedules single events
 * on-demand. Single-event-only also sidesteps the warmer-vs-recurring hook
 * collision that the rollup layer has to split two hooks to avoid.
 *
 * Dormant until AE creds are configured (sn_analytics_query() → null). The
 * accessor never makes a network call; the render path reads only the transient.
 *
 * @package SignalNoiseTools
 * @since 5.0.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-vid.php'; // SN_AE_VID: the visitor-day hash, the first 16 characters of index1.

require_once __DIR__ . '/analytics-generation.php'; // which dataset a read uses (legacy, or the second generation once verified).

require_once __DIR__ . '/analytics-human-rule.php'; // the ONE counted-human rule
require_once __DIR__ . '/analytics-today-estimate.php'; // whether today's figure is a sampled estimate (reads this file's cache).
require_once __DIR__ . '/analytics-live-engaged.php'; // 2026-11-14: readers apart from arrivals.

const SN_ANALYTICS_REALTIME_KEY        = 'sn_analytics_realtime';
const SN_ANALYTICS_REALTIME_TTL        = 30;                     // age (seconds) past which a refresh is queued, not delivered freshness
const SN_ANALYTICS_REALTIME_RETENTION  = 5 * MINUTE_IN_SECONDS;  // stale value survives an API blip
const SN_ANALYTICS_REALTIME_WINDOW_MIN = 5;                      // "now" = a visitor active in the last N minutes
const SN_ANALYTICS_REALTIME_HOOK       = 'sn_analytics_realtime_refresh';
const SN_ANALYTICS_REALTIME_PUBLIC_AT  = 'sn_analytics_realtime_public_at'; // when the last refresh a public read asked for was due.
// Seconds between two refreshes that public reads ask for. Under the 5-minute
// cron tick, so /stats still gets one on every tick.
const SN_ANALYTICS_REALTIME_PUBLIC_GAP = 4 * MINUTE_IN_SECONDS;

// Durable "views today so far" last-good, keyed to the SITE-local day. The realtime
// transient above lives only ~5 min, so between dashboard visits it lapses and the
// widget used to fall back to the UTC-day rollup bucket — a DIFFERENT day boundary
// than the site-timezone live query, which made "views today" visibly regress (e.g.
// 55→40) whenever the transient was cold. This option preserves the last successful
// site-timezone figure across that gap, resetting at local midnight (the stored day
// no longer matches), so the cold path keeps the SAME definition instead of the UTC
// bucket. Shape: { day: 'YYYY-MM-DD' (site tz), views: int, stored: int|null, at: int }. Non-autoloaded.
const SN_ANALYTICS_VIEWS_TODAY_LASTGOOD = 'sn_analytics_views_today_lastgood';

/**
 * Build the AE SQL for the current-visitors count per traffic class: distinct
 * visitor-day hashes with any event in the trailing window, grouped by the
 * read-time class (human / suspect / bot, sn_analytics_class_select). The window is an internal integer
 * constant (cast + floored as defense in depth); no user input is interpolated.
 *
 * @return string AE SQL.
 */
function sn_analytics_realtime_sql( $engaged = false ) {
	$mins = max( 1, (int) SN_ANALYTICS_REALTIME_WINDOW_MIN );
	// 2026-11-14: with $engaged, only the visitors that sent an engagement signal in the window (inc/analytics-live-engaged.php).
	$only = $engaged && defined( 'SN_ANALYTICS_LIVE_ENGAGED_SQL' ) ? ' AND ' . SN_ANALYTICS_LIVE_ENGAGED_SQL : '';

	return implode( ' ', array(
		'SELECT ' . sn_analytics_class_select() . ' AS class, count(DISTINCT ' . SN_AE_VID . ') AS visitors',
		'FROM ' . sn_analytics_source( sn_analytics_trailing_from( 0 ) ),
		"WHERE timestamp >= now() - INTERVAL '{$mins}' MINUTE" . $only . sn_analytics_overcap_where(),
		'GROUP BY class',
	) );
}

/**
 * Seconds elapsed since the start of today in the SITE's timezone (wp_timezone),
 * clamped to [0, 86400). "Views today" measures the window against AE's now()
 * (UTC) via this many seconds — so "today" follows the site's calendar day, not
 * the UTC day. (The UTC day rolls at 8pm ET, which reset the counter mid-evening
 * — the reported bug.) $now is injectable (Unix seconds) for deterministic tests.
 *
 * @param int|null $now Unix timestamp; defaults to time().
 * @return int Seconds since local midnight (0..86399).
 */
function sn_analytics_seconds_since_wp_midnight( $now = null ) {
	$now      = ( null === $now ) ? time() : (int) $now;
	$tz       = wp_timezone();
	$local    = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz );
	$midnight = $local->setTime( 0, 0, 0 )->getTimestamp();
	return max( 0, $now - $midnight );
}

/**
 * The current calendar day in the SITE's timezone as 'YYYY-MM-DD' — the reset key
 * for the durable "views today" last-good, so it lapses at LOCAL midnight (matching
 * the site-timezone window the figure is measured over) rather than UTC midnight.
 * $now is injectable (Unix seconds) for deterministic tests.
 *
 * @param int|null $now Unix timestamp; defaults to time().
 * @return string Site-local date, 'YYYY-MM-DD'.
 */
function sn_analytics_local_day( $now = null ) {
	$now = ( null === $now ) ? time() : (int) $now;
	$tz  = wp_timezone();
	return ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $tz )->format( 'Y-m-d' );
}

/**
 * AE SQL for "views so far today" in the site's timezone: sampled pageviews
 * (blob1='pv') from human visitors (the counted-human rule) since local midnight.
 *
 * When a named IANA zone is supplied (v9.26.4), the lower bound is AE's EXACT
 * local-day start — `toStartOfInterval(now(), INTERVAL '1' DAY, '<tz>')` (the
 * timezone arg AE added 2025-11-12) — so it shares ONE boundary with the durable
 * rollup and carries no now()/time() skew. Without a zone (a manual UTC offset, or
 * an AE that predates the tz functions → HTTP 422 caught by the caller's fallback),
 * it uses the compatible relative window `now() - INTERVAL 'N' SECOND`, where N is
 * seconds-since-local-midnight computed in PHP. $tz is charset-guarded before
 * interpolation (defense in depth; the caller validates via sn_analytics_site_tz_name());
 * $elapsed is an internal integer. No user input is interpolated.
 *
 * @param int    $elapsed Seconds since local midnight (from sn_analytics_seconds_since_wp_midnight()).
 * @param string $tz      Named IANA zone for the exact local-day start, or '' for the elapsed window.
 * @return string AE SQL.
 */
function sn_analytics_views_today_sql( $elapsed, $tz = '' ) {
	$tz    = ( '' !== $tz && preg_match( '#^[A-Za-z0-9_/+-]+$#', $tz ) ) ? $tz : '';
	$lower = '' !== $tz
		? "toStartOfInterval(now(), INTERVAL '1' DAY, '{$tz}')"
		: "now() - INTERVAL '" . max( 0, (int) $elapsed ) . "' SECOND";
	return implode( ' ', array(
		// `stored` beside the weighted sum: below it, Analytics Engine sampled today's
		// rows and `views` is its estimate (inc/analytics-today-estimate.php).
		'SELECT sum(_sample_interval) AS views, count() AS stored',
		'FROM ' . sn_analytics_source( sn_analytics_trailing_from( 0 ) ),
		"WHERE blob1 = 'pv' AND " . sn_analytics_class_where( 'human' ) . sn_analytics_excluded_path_sql() . " AND timestamp >= {$lower}",
	) );
}

/**
 * Read-only accessor: the last cached "visitors now" count for a given traffic
 * class. Defaults to 'human'. Returns null only when the transient has never
 * been written (unwarmed / unconfigured) — a warmed class with zero hits
 * returns 0 (int), and a class absent from the per-class map also returns 0.
 * Never makes a network call.
 *
 * Cache shape: { counts: { class => int }, fetched: int }
 *
 * @param string $class Traffic class to read ('human', 'bot', 'suspect', …).
 * @return int|null
 */
function sn_analytics_realtime( $class = 'human' ) {
	$cached = get_transient( SN_ANALYTICS_REALTIME_KEY );
	if ( ! is_array( $cached ) || ! isset( $cached['counts'] ) || ! is_array( $cached['counts'] ) ) {
		return null;
	}
	$counts = $cached['counts'];
	if ( isset( $counts[ $class ] ) && is_int( $counts[ $class ] ) ) {
		return $counts[ $class ];
	}
	// Warmed, but this class had no hits in the window → a real 0.
	return 0;
}

/**
 * The owner's "now": visitors with an engagement signal in the window, not
 * every arrival (inc/analytics-live-engaged.php). Null when the cache is cold
 * or predates the split: not read, never the arrivals' total. No network call.
 *
 * @param string $class Traffic class.
 * @return int|null
 */
function sn_analytics_realtime_readers( $class = 'human' ) {
	$cached = get_transient( SN_ANALYTICS_REALTIME_KEY );
	$split  = sn_analytics_live_split( is_array( $cached ) ? ( $cached['counts'] ?? null ) : null, is_array( $cached ) ? ( $cached['engaged'] ?? null ) : null );
	if ( null === $split['readers'] ) {
		return null;
	}
	// 2026-11-17: returning to an open tab is counted apart, as in the admin payload (inc/analytics-live-open-tab.php).
	$open = 'human' === $class && is_int( $cached['open_tab'] ?? null ) ? $cached['open_tab'] : 0;
	return max( 0, ( $split['readers'][ $class ] ?? 0 ) - $open );
}

/**
 * Read-only accessor: "views so far today" in the site timezone. Prefers the fresh
 * realtime transient; when that has lapsed (its ~5-min retention is shorter than the
 * gap between dashboard visits) or its last today-query failed, falls back to the
 * durable last-good FOR THE SAME site-local day — the same definition, so the number
 * never flips to the UTC-day rollup bucket (the reported 55→40 regression). Returns
 * null only when neither source has a value for today (never warmed today), leaving
 * the widget's UTC-bucket fallback as the final resort. A warmed zero is a real 0.
 * Never makes a network call.
 *
 * @return int|null
 */
function sn_analytics_views_today() {
	$cached = get_transient( SN_ANALYTICS_REALTIME_KEY );
	if ( is_array( $cached ) && array_key_exists( 'views_today', $cached ) && is_int( $cached['views_today'] ) ) {
		return $cached['views_today'];
	}
	// Cold transient / failed today read → the durable same-day last-good (site tz).
	$lastgood = get_option( SN_ANALYTICS_VIEWS_TODAY_LASTGOOD, array() );
	if ( is_array( $lastgood )
		&& isset( $lastgood['views'], $lastgood['day'] )
		&& is_int( $lastgood['views'] )
		&& $lastgood['day'] === sn_analytics_local_day()
	) {
		return $lastgood['views'];
	}
	return null;
}

/**
 * Cron callback: query AE for per-class visitor counts and cache them. Only
 * writes on a successful, well-shaped result — a null / transport failure
 * leaves any prior counts to age out via retention rather than poisoning the
 * transient. Rows missing both 'class' and 'visitors' keys are silently
 * skipped; if no well-shaped rows exist the transient is not written.
 *
 * Cache shape written: { counts: { class => int }, fetched: int }
 */
function sn_analytics_realtime_refresh() {
	if ( ! sn_analytics_config() ) {
		return;
	}

	$rows = sn_analytics_query( sn_analytics_realtime_sql() );
	if ( ! is_array( $rows ) ) {
		return; // transport / non-200 / parse failure — keep prior counts
	}

	$counts = array();
	foreach ( $rows as $row ) {
		if ( is_array( $row ) && isset( $row['class'], $row['visitors'] ) ) {
			$counts[ (string) $row['class'] ] = max( 0, (int) $row['visitors'] );
		}
	}
	// An EMPTY result set is an ANSWER, not a failure: AE said nobody was here in
	// the window. Transport failure was already caught above by `! is_array()`,
	// so reaching this line means the query SUCCEEDED. Only a NON-EMPTY $rows
	// that yielded no well-shaped entries is suspect.
	//
	// v9.56.2: this guard used to bail on `empty( $counts )` alone, so a quiet
	// site — zero visitors in 5 minutes — never wrote the transient at all. It
	// expired after RETENTION and sn_analytics_realtime() returned null, i.e.
	// "never measured", for a real zero. The docblock's promise that "a warmed
	// class with zero hits returns 0" was unreachable whenever the query returned
	// no rows. It surfaced as "—" in the desktop HUD and the same hole sat in the
	// wp-admin dashboard widget.
	//
	// It also cost queries: with no transient, age stayed PHP_INT_MAX, so every
	// admin_init re-scheduled a refresh. The live cron history showed doubled
	// firings minutes apart, each a wasted AE query — all success:true, because
	// nothing ever threw.
	if ( empty( $counts ) && ! empty( $rows ) ) {
		return; // rows came back but none well-shaped — don't poison the transient
	}

	// Second, independent read: views so far today in the SITE timezone. Best
	// -effort — a transport failure omits the number (null) and the widget falls
	// back to the durable last-good / rollup rather than showing nothing. A
	// successful query with no rows is a real zero (no human pageviews since local
	// midnight). Prefer the zone-exact query (v9.26.4); if it fails (an AE that
	// predates the timezone functions → HTTP 422 → null), retry the elapsed-window
	// form within the same refresh so the number never drops out on account of the
	// zone syntax alone. A successful-but-empty result is [] (is_array), so the retry
	// only fires on a real failure.
	$tz          = function_exists( 'sn_analytics_site_tz_name' ) ? sn_analytics_site_tz_name() : '';
	$elapsed     = sn_analytics_seconds_since_wp_midnight();
	$today_rows  = sn_analytics_query( sn_analytics_views_today_sql( $elapsed, $tz ) );
	if ( '' !== $tz && ! is_array( $today_rows ) ) {
		$today_rows = sn_analytics_query( sn_analytics_views_today_sql( $elapsed, '' ) );
	}
	$views_today = null;
	$stored      = null; // rows Analytics Engine kept; null when the read did not say.
	if ( is_array( $today_rows ) ) {
		$views_today = isset( $today_rows[0]['views'] ) ? max( 0, (int) $today_rows[0]['views'] ) : 0;
		$stored      = isset( $today_rows[0]['stored'] ) ? max( 0, (int) $today_rows[0]['stored'] ) : ( isset( $today_rows[0]['views'] ) ? null : 0 );
	}

	// Persist the durable same-day last-good ONLY on a successful today read (int) —
	// a failed query ($views_today null) must never clobber a good value with garbage.
	// Keyed to the site-local day so it self-expires at local midnight (see the
	// SN_ANALYTICS_VIEWS_TODAY_LASTGOOD docblock). This is what keeps "views today"
	// stable when the short transient lapses between dashboard visits.
	if ( is_int( $views_today ) ) {
		update_option( SN_ANALYTICS_VIEWS_TODAY_LASTGOOD, array(
			'day'    => sn_analytics_local_day(),
			'views'  => $views_today,
			'stored' => $stored,
			'at'     => time(), // 2026-11-22: when it was read, so no later count is compared with it (inc/analytics-today-estimate.php).
		), false );
	}

	// 2026-11-14: the same count over engagement rows only, the owner's readers
	// (inc/analytics-live-engaged.php). Null on failure: not read, never the total.
	$engaged = null;
	$erows   = sn_analytics_query( sn_analytics_realtime_sql( true ) );
	if ( is_array( $erows ) ) {
		$engaged = array();
		foreach ( $erows as $er ) {
			if ( is_array( $er ) && isset( $er['class'], $er['visitors'] ) ) {
				$engaged[ (string) $er['class'] ] = max( 0, (int) $er['visitors'] );
			}
		}
	}
	// The owner's Top now: pages with a reader on them, not an arrival (admin only, with its scroll).
	$links_engaged = null;
	$pages_engaged = function_exists( 'sn_analytics_live_pages_read' ) && null !== $engaged ? sn_analytics_live_pages_read( $links_engaged, true ) : null;

	// Third read: the pages behind the live count (inc/analytics-live-pages.php).
	// Null on failure, so the list is absent rather than falsely empty.
	$links = null; // Admin only: the coded résumé and CV links read now (inc/link-codes.php), from the same query.
	$pages = function_exists( 'sn_analytics_live_pages_read' ) ? sn_analytics_live_pages_read( $links ) : null;
	// How far each listed page's readers have scrolled, admin only (inc/analytics-live-scroll.php). One more query.
	if ( function_exists( 'sn_analytics_live_scroll_read' ) ) {
		$pages_engaged = sn_analytics_live_scroll_read( $pages_engaged ); // scroll is admin only, and the admin list is the readers'.
	}
	// Fourth: readers per 5-minute slot over the last hour (inc/analytics-live-hour.php).
	$hour = function_exists( 'sn_analytics_live_hour_read' ) ? sn_analytics_live_hour_read() : null;
	// Fifth, admin only: where current readers arrived from (inc/analytics-live-sources.php).
	$sources = function_exists( 'sn_analytics_live_sources_read' ) ? sn_analytics_live_sources_read() : null;
	// Sixth, admin only: each current reader's place, device and entry source (inc/analytics-live-readers.php). Kept here only, never in the slots.
	// 2026-11-17: visitor-days engaged now with no page view today, returning to an open tab (inc/analytics-live-open-tab.php).
	$open    = function_exists( 'sn_analytics_live_open_tab_read' ) ? sn_analytics_live_open_tab_read() : null;
	$readers = function_exists( 'sn_analytics_live_readers_read' ) ? sn_analytics_live_readers_read( $open ) : null;
	// The live-surge signal (inc/analytics-live-surge.php): log the hour's completed slots, judge the last one.
	$surge = function_exists( 'sn_analytics_live_surge_step' ) ? sn_analytics_live_surge_step( $hour ) : null;
	// Rolling snapshots (inc/analytics-live-slots.php): the hour's completed slots, kept a day. Reads AE only when a slot is new.
	if ( function_exists( 'sn_analytics_live_slots_step' ) ) {
		sn_analytics_live_slots_step( $hour );
	}

	set_transient( SN_ANALYTICS_REALTIME_KEY, array(
		'counts'             => $counts,
		'views_today'        => $views_today,
		'views_today_stored' => $stored,
		'pages'              => $pages,
		'links'              => $links,
		'engaged'            => $engaged,
		'pages_engaged'      => $pages_engaged,
		'links_engaged'      => $links_engaged,
		'hour'               => $hour,
		'sources'            => $sources,
		'readers'            => $readers,
		'open_tab'           => null === $open ? null : count( $open ),
		'surge'              => $surge,
		'fetched'            => time(),
	), SN_ANALYTICS_REALTIME_RETENTION );
}
add_action( SN_ANALYTICS_REALTIME_HOOK, 'sn_analytics_realtime_refresh' );

/**
 * Admin warmer: schedule a non-blocking background refresh when the cached
 * count is older than the 30s threshold. The event runs on the next cron
 * tick (system cron, every 5 minutes here). Capability-gated, configured-
 * gated, and single-event-only (no recurring backstop — nobody needs a fresh
 * "now" number when no admin is watching). wp_next_scheduled() prevents
 * stacking; single events clear after firing, so the warmer can re-fire.
 */
function sn_analytics_realtime_warm() {
	if ( ! current_user_can( 'view_stats' ) && ! current_user_can( 'manage_options' ) ) {
		return;
	}
	sn_analytics_realtime_schedule_if_stale();
}

/**
 * Seconds since the realtime cache was written; PHP_INT_MAX when it is cold.
 *
 * @return int
 */
function sn_analytics_realtime_age() {
	$cached = get_transient( SN_ANALYTICS_REALTIME_KEY );
	return ( is_array( $cached ) && isset( $cached['fetched'] ) ) ? ( time() - (int) $cached['fetched'] ) : PHP_INT_MAX;
}

/**
 * The throttle itself, with no capability check: one background refresh when
 * the cached pair is older than the 30 s threshold and none is queued to run
 * as soon. The admin warmer gates it on a capability; the public live route
 * passes a gap, so the refresh it asks for is due that long after the last one
 * a public read asked for, whether that one succeeded or not.
 * Queued is not run: with DISABLE_WP_CRON set the event waits for the next
 * system cron tick, so the pair can be about 5 minutes old.
 * However many callers arrive, at most one refresh is queued at a time; an
 * admin read brings a public one forward.
 *
 * @param int $gap Seconds between two refreshes of a public read; 0 asks for one now.
 * @return bool True when this call scheduled a refresh.
 */
function sn_analytics_realtime_schedule_if_stale( $gap = 0 ) {
	if ( ! sn_analytics_config() || sn_analytics_realtime_age() <= SN_ANALYTICS_REALTIME_TTL ) {
		return false;
	}
	$at   = $gap > 0 ? max( time(), (int) get_transient( SN_ANALYTICS_REALTIME_PUBLIC_AT ) + $gap ) : time();
	$next = wp_next_scheduled( SN_ANALYTICS_REALTIME_HOOK );
	if ( false !== $next && (int) $next <= $at ) {
		return false;
	}
	if ( false !== $next ) {
		wp_unschedule_event( (int) $next, SN_ANALYTICS_REALTIME_HOOK );
	}
	if ( $gap > 0 ) {
		set_transient( SN_ANALYTICS_REALTIME_PUBLIC_AT, $at, $at - time() + $gap );
	}
	return (bool) wp_schedule_single_event( $at, SN_ANALYTICS_REALTIME_HOOK );
}
add_action( 'admin_init', 'sn_analytics_realtime_warm', 5 );
