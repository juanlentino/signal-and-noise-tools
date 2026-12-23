<?php
/**
 * Signal & Noise Tools: the feed log's daily ceiling.
 *
 * A UTC day keeps up to SN_RSS_TRACKER_DAILY_MAX feed requests. The feed
 * itself is answered as always, and the RSS screens name a day that was full.
 * The day's own rows are the count.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_RSS_TRACKER_DAILY_MAX = 10000;

/**
 * Has today (UTC) reached the ceiling? A count that could not be read says no.
 *
 * @return bool
 */
function sn_rss_tracker_day_is_full() {
	global $wpdb;
	$table = $wpdb->prefix . SN_RSS_TRACKER_TABLE;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is $wpdb->prefix + a plugin constant; the live count is the point.
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE ts >= %s", gmdate( 'Y-m-d 00:00:00' ) ) ) >= SN_RSS_TRACKER_DAILY_MAX;
}

/**
 * The line both RSS screens carry when a day of the last 30 was full, or ''.
 *
 * @return string
 */
function sn_rss_tracker_ceiling_note() {
	global $wpdb;
	$table = $wpdb->prefix . SN_RSS_TRACKER_TABLE;
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
	$days = $wpdb->get_col( $wpdb->prepare( "SELECT DATE(ts) FROM {$table} WHERE ts >= %s GROUP BY DATE(ts) HAVING COUNT(*) >= %d ORDER BY DATE(ts)", gmdate( 'Y-m-d 00:00:00', time() - 30 * DAY_IN_SECONDS ), SN_RSS_TRACKER_DAILY_MAX ) );
	if ( ! $days ) {
		return '';
	}
	/* translators: 1: number of requests, 2: one or more UTC dates, Y-m-d. */
	return sprintf( __( 'The feed log keeps up to %1$s requests a day (UTC) and was full on %2$s. Later requests on such a day are not counted, so the totals that include it are a floor.', 'signal-and-noise-tools' ), number_format_i18n( SN_RSS_TRACKER_DAILY_MAX ), implode( ', ', $days ) );
}
