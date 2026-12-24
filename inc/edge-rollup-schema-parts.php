<?php
/**
 * Signal & Noise: edge-analytics rollup, the tables and the schedule (the two schema SQLs, the installer and its init hook, the daily rollup hooks, SN_EDGE_ROLLUP_AT, the next-run time and the scheduler).
 *
 * Split from inc/edge-rollup.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** dbDelta CREATE for the exact daily totals (one row per day). */
function sn_edge_daily_schema_sql() {
	global $wpdb;
	$table   = $wpdb->prefix . SN_EDGE_DAILY_TABLE;
	$charset = $wpdb->get_charset_collate();
	return "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		requests BIGINT UNSIGNED NOT NULL DEFAULT 0,
		cached_requests BIGINT UNSIGNED NOT NULL DEFAULT 0,
		bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		cached_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		threats BIGINT UNSIGNED NOT NULL DEFAULT 0,
		page_views BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status_2xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status_3xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status_4xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
		status_5xx BIGINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY day (day)
	) {$charset};";
}

/** dbDelta CREATE for the breakdown rows (country / colo / threat). */
function sn_edge_dims_schema_sql() {
	global $wpdb;
	$table   = $wpdb->prefix . SN_EDGE_DIMS_TABLE;
	$charset = $wpdb->get_charset_collate();
	return "CREATE TABLE {$table} (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		day DATE NOT NULL,
		dim VARCHAR(16) NOT NULL,
		value VARCHAR(160) NOT NULL,
		requests BIGINT UNSIGNED NOT NULL DEFAULT 0,
		bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY  (id),
		UNIQUE KEY day_dim_value (day, dim, value)
	) {$charset};";
}

function sn_edge_install() {
	if ( ! function_exists( 'dbDelta' ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	}
	dbDelta( sn_edge_daily_schema_sql() );
	dbDelta( sn_edge_dims_schema_sql() );
	update_option( SN_EDGE_DB_VERSION_OPT, SN_EDGE_DB_VERSION );
}

function sn_edge_maybe_install() {
	if ( get_option( SN_EDGE_DB_VERSION_OPT ) !== SN_EDGE_DB_VERSION ) {
		sn_edge_install();
	}
}
add_action( 'init', 'sn_edge_maybe_install' );

/** Daily cron: re-pull + upsert. WP passes no args → today defaults to now (UTC). */
add_action( SN_EDGE_ROLLUP_HOOK, 'sn_edge_run_rollup' );
add_action( 'init', 'sn_edge_maybe_schedule' );

const SN_EDGE_ROLLUP_AT = '01:15'; // UTC: the day just closed is stored about an hour after, so a break mails within ~2h, not ~21h.

/**
 * The next SN_EDGE_ROLLUP_AT (UTC) strictly after $now. PURE.
 *
 * @param int $now Unix time.
 * @return int
 */
function sn_edge_rollup_next_run( $now ) {
	$at = strtotime( gmdate( 'Y-m-d', (int) $now ) . ' ' . SN_EDGE_ROLLUP_AT . ':00 UTC' );
	return $at > (int) $now ? $at : $at + DAY_IN_SECONDS;
}

/**
 * Keep the daily rollup at SN_EDGE_ROLLUP_AT. It used to be scheduled at
 * whatever moment it was first seen unscheduled (20:43 UTC on this site), so
 * the hourly alert read a day's 5xx about 21 hours after the day closed. A run
 * at another time is moved once; when the move would leave yesterday unread
 * until tomorrow's run, one run now stores it.
 */
function sn_edge_maybe_schedule() {
	if ( ! function_exists( 'wp_get_scheduled_event' ) ) {
		return;
	}
	$event = wp_get_scheduled_event( SN_EDGE_ROLLUP_HOOK );
	$next  = $event ? (int) $event->timestamp : 0;
	// The soonest event is a one-off catch-up queued by the move below: leave it
	// and the daily alone, or every request in its minute would move again and
	// push the catch-up back (review on #1980).
	if ( $event && empty( $event->schedule ) ) {
		return;
	}
	if ( $next && SN_EDGE_ROLLUP_AT === gmdate( 'H:i', $next ) ) {
		return;
	}
	if ( $next ) {
		wp_clear_scheduled_hook( SN_EDGE_ROLLUP_HOOK );
		$read = function_exists( 'get_option' ) ? (array) get_option( SN_EDGE_ERRORS_READ_OPT, array() ) : array();
		if ( ! array_key_exists( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), $read ) ) {
			wp_schedule_single_event( time() + 60, SN_EDGE_ROLLUP_HOOK );
		}
	}
	wp_schedule_event( sn_edge_rollup_next_run( time() ), 'daily', SN_EDGE_ROLLUP_HOOK );
}

