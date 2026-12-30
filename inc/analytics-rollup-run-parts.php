<?php
/**
 * Signal & Noise Tools: Analytics Rollup, the runs and the reads (the rollup runs and their cron hooks, the range and class reads, the admin warmer and the daily schedule).
 *
 * Loaded by inc/analytics-rollup.php. The file header there describes the
 * module.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cron callback: pull the trailing window from AE and UPSERT it.
 *
 * No-ops (no fresh stamp) when AE isn't configured or the query fails, so the
 * warmer keeps retrying rather than treating a failure as "done". A successful
 * query — even an empty result on an idle day — stamps freshness so the 15-min
 * warmer doesn't re-fire on every admin pageview. A run with a result that
 * sn_analytics_query() found truncated at the row cap logs one line and gets no
 * fresh stamp; the warmer still waits the TTL before the next one.
 */
function sn_analytics_run_rollup() {
	if ( ! sn_analytics_config() ) {
		return;
	}
	if ( function_exists( 'sn_analytics_any_result_truncated' ) ) {
		sn_analytics_any_result_truncated( false ); // this run answers for its own reads.
	}
	$started = time();
	// Every table this pass replaces is read under the human rule, and the rule
	// needs the over-cap list. A list that did not read would store the week with
	// automated visitor-days counted as readers (2026-10-11: Oct 6 stored 762
	// human views, not 10, until the next run). Keep the stored days; no fresh
	// stamp, so the next poke retries.
	if ( empty( sn_analytics_overcap_vdays()['ok'] ) ) {
		sn_analytics_days_read_failed( 'the list of automated visitor-days was not read', $started );
		error_log( '[sn-analytics] rollup skipped: the over-cap visitor-day list did not read; the stored days are kept' );
		if ( function_exists( 'snt_cron_report_failure' ) ) {
			snt_cron_report_failure( 'the list of automated visitor-days was not read; the stored days are kept' );
		}
		return;
	}

	if ( ! sn_analytics_pageviews_run_rollup() ) {
		return; // no whole read of the page views: no breakdowns, no fresh stamp.
	}

	// P3: roll the referrer/country/device breakdowns in the same pass (their
	// own AE queries).
	sn_analytics_dims_run_rollup();

	// v9.28.0: roll the packed UTM (blob20) into the Source/Medium + Campaign
	// table in the same pass — its own AE query, behind a function_exists guard.
	if ( function_exists( 'sn_analytics_utm_run_rollup' ) ) {
		sn_analytics_utm_run_rollup();
	}

	// v5.4.0: roll the derived views (hour-of-day heatmap + scroll/time
	// distributions) in the same pass — their own AE queries, same guard.
	if ( function_exists( 'sn_analytics_buckets_run_rollup' ) ) {
		sn_analytics_buckets_run_rollup();
	}

	// v6.10.0: roll entry (landing) pages in the same pass — its own AE query
	// (referrer external/direct), same function_exists guard. No new cron.
	if ( function_exists( 'sn_analytics_pageroles_run_rollup' ) ) {
		sn_analytics_pageroles_run_rollup();
	}

	// v6.10.0: roll live custom events (ce → events, cp → event_props) in the
	// same pass — their own AE queries, same function_exists guard. No new cron.
	if ( function_exists( 'sn_analytics_events_run_rollup' ) ) {
		sn_analytics_events_run_rollup();
	}

	if ( function_exists( 'sn_analytics_any_result_truncated' ) && sn_analytics_any_result_truncated() ) {
		error_log( '[sn-analytics] rollup: a read reached its row limit; this run is not marked fresh' );
		set_transient( SN_ANALYTICS_ROLLUP_CUT_KEY, 1, SN_ANALYTICS_ROLLUP_TTL ); // the same read again would be cut again: the warmer waits.
		if ( function_exists( 'snt_cron_report_failure' ) ) {
			snt_cron_report_failure( 'an analytics read reached its row limit, so its figures can be too low' );
		}
		return;
	}

	// A bounded history batch (the recompute) is not the nightly window: it
	// must not tell the warmer the trailing week is fresh.
	if ( 0 === (int) sn_analytics_rollup_window()['until'] ) {
		set_transient( SN_ANALYTICS_ROLLUP_FRESH_KEY, time(), SN_ANALYTICS_ROLLUP_RETENTION );
	}
}
/**
 * The page-view family alone (main + pageview-gated query, one day-replacing
 * write). Split out so the history recompute can run it as its own unit.
 *
 * @return bool False when the main read failed or the two reads do not agree
 *              (nothing written).
 */
function sn_analytics_pageviews_run_rollup() {
	if ( ! sn_analytics_config() ) {
		return false;
	}
	// Roll by the SITE-LOCAL day when a named zone is available (v9.26.4). If the
	// zoned query fails (an AE that predates the timezone functions → HTTP 422 →
	// null), fall back to the UTC rollup WITHIN THE SAME RUN so the durable table
	// never goes stale on account of the zone syntax alone — it degrades to the
	// pre-v9.26.4 behavior, no worse. A successful-but-empty zoned result is []
	// (is_array), so the fallback only fires on a real failure.
	$tz      = sn_analytics_site_tz_name();
	$days    = sn_analytics_rollup_window()['days'];
	$started = time();
	foreach ( array_unique( array( $tz, '' ) ) as $used_tz ) {
		$rows = sn_analytics_query( sn_analytics_rollup_sql( $days, $used_tz ) );
		if ( is_array( $rows ) ) {
			break;
		}
	}
	if ( ! is_array( $rows ) ) {
		sn_analytics_days_read_failed( 'the page-view totals were not read', $started );
		return false; // transport / non-200 / parse failure — already captured by the read-client.
	}
	// Judged NOW: the gated query below resets the truncation verdict. An
	// empty window is breakage-shaped here, never a reason to clear history.
	$cut      = sn_rollup_cut_day( $rows );
	$complete = ! empty( $rows ) && '' === $cut;
	$stored   = true;

	if ( ! empty( $rows ) ) {
		// Second query (P0.1 Fallback A): pageview-gated distinct visitor-days,
		// merged per (day, path, class) in PHP. It runs with the SAME zone the
		// main query actually succeeded with — if the zoned main query fell back
		// to UTC, a zoned gated query would bucket different "day" keys and the
		// merge would silently miss. A gated failure — transport OR a row-cap-
		// truncated result (the wrapper refuses those) — leaves pageview_visits
		// absent (SQL NULL — "never measured"), never a fabricated 0; the main
		// rows still write, so a flaky second query degrades, not corrupts.
		$gated = sn_analytics_rollup_gated_query( sn_analytics_rollup_gated_sql( $days, $used_tz ) );
		if ( $complete && ! sn_analytics_rollup_answers_agree( $rows, $gated ) ) {
			// One of the two is not whole. Keep the stored days and leave no fresh
			// stamp: the next poke reads both again. The history recompute stops here.
			$why = 'the two page-view answers do not agree';
			sn_analytics_strict( $why );
			sn_analytics_days_read_failed( $why );
			error_log( '[sn-analytics] rollup skipped: ' . $why . '; the stored days are kept' );
			if ( 0 === (int) sn_analytics_rollup_window()['until'] && function_exists( 'snt_cron_report_failure' ) ) {
				snt_cron_report_failure( $why . '; the stored days are kept' );
			}
			return false;
		}
		$write = static function () use ( $rows, $gated, $cut ) {
			sn_analytics_rollup_upsert( sn_analytics_rollup_merge_gated( $rows, $gated ), $cut );
		};
		$stored = sn_analytics_rollup_replace( true, SN_ANALYTICS_DAILY_TABLE, $used_tz, $write, array(), $cut );
	}
	// Which days are read in full is kept beside the rows (inc/analytics-days-read.php):
	// a day this never reached is unread, not a day without readers. Only a
	// complete answer that was stored counts.
	$why = '';
	if ( $complete && $stored ) {
		sn_analytics_days_read_ok( $used_tz );
	} else {
		$why = $complete ? 'the page-view totals were read but not stored' : ( empty( $rows ) ? 'the source answered with no page views' : 'the page-view answer reached its row limit' );
		sn_analytics_days_read_failed( $why );
	}
	// The run reports the row limit itself, once for all its reads. A bounded
	// history batch (the recompute) keeps its own status.
	if ( '' !== $why && ( $complete || empty( $rows ) ) && 0 === (int) sn_analytics_rollup_window()['until'] && function_exists( 'snt_cron_report_failure' ) ) {
		snt_cron_report_failure( $why );
	}
	return true;
}

add_action( SN_ANALYTICS_ROLLUP_HOOK, 'sn_analytics_run_rollup' );
add_action( SN_ANALYTICS_ROLLUP_DAILY_HOOK, 'sn_analytics_run_rollup' );

/**
 * General-purpose read accessor: rolled-up rows for an inclusive [$from, $to]
 * day range filtered to a single traffic class (default 'human'), newest day
 * first, type-normalized for the JSON layer.
 *
 * Reserved for future/downstream use. The shipped dashboard surfaces (stat cards,
 * trend strip, top pages) use the purpose-built accessors in inc/analytics-read.php
 * (sn_analytics_range_totals / sn_analytics_daily_series / sn_analytics_top_paths)
 * rather than this function, because those accessors apply views-weighted aggregation
 * and per-field type normalization suited to their specific render contracts.
 * The class-separation line is fed by sn_analytics_class_totals().
 *
 * @param string $from  Inclusive start day, YYYY-MM-DD.
 * @param string $to    Inclusive end day, YYYY-MM-DD.
 * @param string $class Traffic class to return: 'human' | 'suspect' | 'bot'. Defaults to 'human'.
 * @return array<int, array{day:string,path:string,class:string,views:int,visits:int,scroll_avg:float,time_avg:float}>
 */
function sn_analytics_daily_range( $from, $to, $class = 'human' ) {
	global $wpdb;
	$table = $wpdb->prefix . SN_ANALYTICS_DAILY_TABLE;
	if ( ! in_array( $class, SN_ANALYTICS_CLASSES, true ) ) {
		$class = 'human';
	}

	$results = $wpdb->get_results( $wpdb->prepare(
		"SELECT day, path, class, views, visits, scroll_avg, time_avg
		 FROM {$table}
		 WHERE day >= %s AND day <= %s AND class = %s
		 ORDER BY day DESC, views DESC",
		(string) $from,
		(string) $to,
		$class
	), ARRAY_A );

	if ( ! is_array( $results ) ) {
		return array();
	}

	$out = array();
	foreach ( $results as $r ) {
		$out[] = array(
			'day'        => (string) $r['day'],
			'path'       => (string) $r['path'],
			'class'      => (string) $r['class'],
			'views'      => (int) $r['views'],
			'visits'     => (int) $r['visits'],
			'scroll_avg' => (float) $r['scroll_avg'],
			'time_avg'   => (float) $r['time_avg'],
		);
	}
	return $out;
}

/**
 * Per-class view/visit totals across a day range — feeds the "N automated
 * filtered" separation line. Returns a map keyed by class.
 *
 * @param string $from Inclusive start day, YYYY-MM-DD.
 * @param string $to   Inclusive end day, YYYY-MM-DD.
 * @return array<string, array{views:int, visits:int}>
 */
function sn_analytics_class_totals( $from, $to ) {
	global $wpdb;
	$table = $wpdb->prefix . SN_ANALYTICS_DAILY_TABLE;

	$results = $wpdb->get_results( $wpdb->prepare(
		"SELECT class, SUM(views) AS views, SUM(visits) AS visits
		 FROM {$table}
		 WHERE day >= %s AND day <= %s
		 GROUP BY class",
		(string) $from,
		(string) $to
	), ARRAY_A );

	$out = array();
	if ( is_array( $results ) ) {
		foreach ( $results as $r ) {
			$out[ (string) $r['class'] ] = array(
				'views'  => (int) $r['views'],
				'visits' => (int) $r['visits'],
			);
		}
	}
	return $out;
}

/**
 * Admin warmer: schedule a non-blocking background rollup when the freshness
 * stamp is older than the TTL. Capability-gated so we don't warm for users who
 * can never see the stats; wp_next_scheduled() prevents event stacking. A run
 * that reached the row limit is not fresh, and is repeated after the TTL too.
 * The event is queued, not run in this request: with DISABLE_WP_CRON set
 * (inc/wp-cron-offload.php) it waits for the system cron, every 5 minutes, so
 * the rollup an admin sees can be the 15-minute TTL plus up to 5 minutes old.
 */
function sn_analytics_rollup_warm() {
	if ( ! current_user_can( 'view_stats' ) && ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// (int), not is_int(): without a persistent object cache the stamp
	// round-trips the options table as a STRING, and is_int() read every
	// fresh stamp as absent — a rollup scheduled on every admin_init (#1209).
	$fresh = (int) get_transient( SN_ANALYTICS_ROLLUP_FRESH_KEY );
	$age   = $fresh > 0 ? ( time() - $fresh ) : PHP_INT_MAX;

	if ( $age > SN_ANALYTICS_ROLLUP_TTL && ! get_transient( SN_ANALYTICS_ROLLUP_CUT_KEY ) && ! wp_next_scheduled( SN_ANALYTICS_ROLLUP_HOOK ) ) {
		wp_schedule_single_event( time(), SN_ANALYTICS_ROLLUP_HOOK );
	}
}
add_action( 'admin_init', 'sn_analytics_rollup_warm', 5 );

/**
 * Daily recurring backstop so the rollup runs even on days nobody opens
 * wp-admin. Idempotent via wp_next_scheduled(); hooked on init (not admin_init)
 * so it registers on front-end / WP-CLI requests too.
 */
function sn_analytics_rollup_schedule() {
	if ( ! wp_next_scheduled( SN_ANALYTICS_ROLLUP_DAILY_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', SN_ANALYTICS_ROLLUP_DAILY_HOOK );
	}
}
add_action( 'init', 'sn_analytics_rollup_schedule' );
