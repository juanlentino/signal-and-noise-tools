<?php
/**
 * Signal & Noise Tools: Analytics Rollup, the table and the main query (the schema SQL, the installer and its init hook, the rollup SQL).
 *
 * Split from inc/analytics-rollup.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-vid.php'; // SN_AE_VID: the visitor-day hash, the first 16 characters of index1.

/**
 * dbDelta CREATE TABLE for the daily aggregate.
 *
 * Pure builder (no DB / no upgrade.php require) so it's unit-testable. `day` is
 * DATE; `path` is VARCHAR(180) and `class` VARCHAR(10), so the composite
 * UNIQUE(day, path, class) key is 763 bytes — inside InnoDB's 767-byte prefix.
 * Paths longer than 180 chars are truncated at write time (rare on this site).
 *
 * The five v5 columns (scroll_sum/scroll_events/time_sum/time_events plus the
 * gated pageview_visits denominator, stored per daily row so the read layer
 * can range-sum it — spec §4/§8) are NULL DEFAULT NULL on purpose: a legacy
 * row that predates them must read NULL ("never measured"), never a fabricated
 * 0 — downstream derivation treats null and zero as different answers.
 *
 * @return string CREATE TABLE statement.
 */
function sn_analytics_daily_schema_sql() {
	global $wpdb;
	$table   = $wpdb->prefix . SN_ANALYTICS_DAILY_TABLE;
	$charset = $wpdb->get_charset_collate();

	return "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		path VARCHAR(180) NOT NULL,
		class VARCHAR(10) NOT NULL DEFAULT 'human',
		views INT UNSIGNED NOT NULL DEFAULT 0,
		visits INT UNSIGNED NOT NULL DEFAULT 0,
		scroll_avg FLOAT NOT NULL DEFAULT 0,
		time_avg FLOAT NOT NULL DEFAULT 0,
		scroll_sum FLOAT NULL DEFAULT NULL,
		scroll_events INT UNSIGNED NULL DEFAULT NULL,
		time_sum FLOAT NULL DEFAULT NULL,
		time_events INT UNSIGNED NULL DEFAULT NULL,
		pageview_visits INT UNSIGNED NULL DEFAULT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY day_path_class (day, path, class)
	) {$charset};";
}

/**
 * Create the table, or add the columns and indexes it lacks. The
 * function_exists('dbDelta') guard keeps install unit-testable (a stubbed
 * dbDelta skips the upgrade.php require) and is correct production behaviour:
 * don't re-require a file core may already have loaded. The table holds the
 * site's history, so nothing here drops it or changes a row.
 */
function sn_analytics_daily_install() {
	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( sn_analytics_daily_schema_sql() );
	update_option( SN_ANALYTICS_DAILY_DB_VERSION_OPT, SN_ANALYTICS_DAILY_DB_VERSION );
}

/**
 * One autoloaded-option compare per request; install only runs on the delta.
 * Matches the cron-history / rss-feed-tracker install-once pattern.
 */
function sn_analytics_daily_maybe_install() {
	if ( get_option( SN_ANALYTICS_DAILY_DB_VERSION_OPT ) !== SN_ANALYTICS_DAILY_DB_VERSION ) {
		sn_analytics_daily_install();
	}
}
add_action( 'init', 'sn_analytics_daily_maybe_install' );

/**
 * Build the AE SQL that aggregates the trailing $days into per-day-per-path
 * rows. $days is integer-cast and floored at 1 — it interpolates into the
 * query, so it must never carry attacker/string input (it doesn't; callers
 * pass a constant, but the cast is defence in depth).
 *
 * @param int    $days Trailing window in days (floored to >= 1).
 * @param string $tz   Optional IANA zone ('' = UTC days).
 * @return string AE SQL.
 */
function sn_analytics_rollup_sql( $days, $tz = '' ) {
	$class = sn_analytics_rollup_class_select();
	list( $day_col, $lower ) = sn_analytics_rollup_window_exprs( $days, $tz );

	// The four weighted engagement columns beside the kept avgIf pair are the
	// EXACT shape live AE parsed on 2026-07-17. Event counts are the WEIGHTED sumIf(_sample_interval, cond)
	// — never a raw countIf: under sampling a count is sum(_sample_interval).
	// pageview_visits deliberately does NOT live here: the gated single-query
	// form count(DISTINCT if(...)) 422s on live AE (P0.1) — it comes from the
	// second query below (sn_analytics_rollup_gated_sql), merged in PHP.
	// The scroll_sum alias transports the RAW milestone-point sum and since
	// v9.66.0 feeds ONLY the weighted legacy scroll_avg — the STORED scroll_sum
	// is re-based to 25 × scroll_events in the upsert (PHP-side on purpose: no
	// new SQL arithmetic forms enter this live-AE-verified query).
	return implode( ' ', array(
		"SELECT {$day_col} AS day,",
		'blob2 AS path,',
		$class . ' AS class,',
		"sumIf(_sample_interval, blob1 = 'pv') AS views,",
		'count(DISTINCT ' . SN_AE_VID . ') AS visits,',
		"avgIf(double1, blob1 = 'sc') AS scroll_avg,",
		"avgIf(double2, blob1 = 'tm') AS time_avg,",
		"sumIf(double1 * _sample_interval, blob1 = 'sc') AS scroll_sum,",
		"sumIf(_sample_interval, blob1 = 'sc') AS scroll_events,",
		"sumIf(double2 * _sample_interval, blob1 = 'tm') AS time_sum,",
		"sumIf(_sample_interval, blob1 = 'tm') AS time_events",
		'FROM ' . sn_analytics_source( sn_analytics_trailing_from( $days ) ),
		"WHERE timestamp >= {$lower}" . sn_analytics_window_upper( $tz ),
		'GROUP BY day, path, class',
		'ORDER BY day DESC, views DESC',
	) );
}


