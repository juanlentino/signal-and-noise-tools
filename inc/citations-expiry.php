<?php
/**
 * Signal & Noise: the verified citation graph, old claims that never verified.
 *
 * A claim leaves the inbox by itself when it came in more than SN_CIT_OLD_DAYS
 * days ago, at least SN_CIT_OLD_CHECKS checks of it have started and none
 * verified it, and its page was not read at the last one. Its source can send
 * it again; it is then a new claim. While the inbox is full, a new claim takes
 * the place of another one (sn_cit_make_place()).
 *
 * `failed_checks` counts those checks, each from its start. NULL means the claim
 * verified once, or was stored before the count existed: such a claim stays,
 * whatever its later checks say.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_CIT_OLD_DAYS   = 30; // days since a claim came in.
const SN_CIT_OLD_CHECKS = 3;  // checks of it, none of which verified it.

/**
 * Count one check of a claim that has not verified. Called when the check starts,
 * so it counts however it ends; a verdict that verifies the claim takes the count
 * away. A row that has a public tier now is marked to stay. NULL stays NULL.
 *
 * @param int $id Row id.
 * @return void
 */
function sn_cit_count_check( $id ) {
	global $wpdb;
	$table = sn_cit_table();
	$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET failed_checks = CASE WHEN tier IN ('verified', 'unattributed') THEN NULL ELSE failed_checks + 1 END WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Remove the old claims that never verified. Every condition is in the DELETE
 * itself. Only a claim last checked between one day and SN_CIT_RECHECK_DAYS days
 * ago is taken: a later check may still be reading its page, and an earlier one
 * is due, so a run may have the claim in hand.
 *
 * @return int Claims removed.
 */
function sn_cit_remove_old() {
	global $wpdb;
	$table = sn_cit_table();
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is sn_cit_table(); the values are placeholders.
	return (int) $wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$table}
			  WHERE tier = 'unverified'
			    AND approved = 0
			    AND failed_checks >= %d
			    AND first_seen_gmt < ( UTC_TIMESTAMP() - INTERVAL %d DAY )
			    AND last_checked_gmt < ( UTC_TIMESTAMP() - INTERVAL %d DAY )
			    AND last_checked_gmt >= ( UTC_TIMESTAMP() - INTERVAL %d DAY )",
			SN_CIT_OLD_CHECKS,
			SN_CIT_OLD_DAYS,
			1,
			SN_CIT_RECHECK_DAYS
		)
	);
	// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}

/**
 * Free one place in a full inbox: the claim checked longest ago goes, of those
 * whose page was not read at the last check. When there is none, the claim that has
 * waited longest for its first check goes. A claim keeps its place for an hour after
 * it came in, so a run can reach it, and for an hour after a check of it began: its
 * page may be open now. For sn_cit_insert_claim(), under its lock.
 *
 * @return bool Whether a place came free.
 */
function sn_cit_make_place() {
	global $wpdb;
	$table = sn_cit_table();
	return 1 === (int) $wpdb->query( "DELETE FROM {$table} WHERE tier = 'unverified' AND approved = 0 AND failed_checks IS NOT NULL AND COALESCE( last_checked_gmt, first_seen_gmt ) < ( UTC_TIMESTAMP() - INTERVAL 1 HOUR ) ORDER BY last_checked_gmt IS NULL, COALESCE( last_checked_gmt, first_seen_gmt ), id LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is sn_cit_table().
}
