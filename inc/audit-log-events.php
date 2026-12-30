<?php
/**
 * Signal & Noise Tools: the audit log's rows and where they are kept.
 *
 * Successful sign-ins and account, app-password and site changes are rows in
 * `sn_audit_events_v1`: { login_success: [...], changes: [...] }. WordPress
 * does not load it with every request; it is read when a row is added, shown,
 * exported, erased or pruned. The day counts are rows of their own
 * (inc/audit-log-counts.php).
 *
 * Earlier versions kept the rows beside the counters (`sn_audit_log_v1`). Rows found there that are
 * newer than the last one here are read too, and the next write moves them: the
 * rows are stored and confirmed here before the old lists are emptied. So no row
 * is shown twice: on the first run after an update, when a move is cut short or
 * runs again, and when this version runs again after an earlier one.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_AUDIT_EVENTS_OPTION = 'sn_audit_events_v1';

/**
 * The two lists of a stored value, each always an array. PURE.
 *
 * @param mixed $stored Either option's value, or null.
 * @return array{login_success:array,changes:array}
 */
function snt_audit_event_lists( $stored ) {
	$lists = array();
	foreach ( array( 'login_success', 'changes' ) as $key ) {
		$lists[ $key ] = is_array( $stored[ $key ] ?? null ) ? $stored[ $key ] : array();
	}
	return $lists;
}

/**
 * The rows as stored, or null when the database did not answer.
 *
 * Core reports an option it could not read as a missing one, so a missing
 * option is confirmed against its row before the list is taken as empty.
 *
 * @return array{login_success:array,changes:array}|null
 */
function snt_audit_read_events() {
	global $wpdb;
	$stored = get_option( SN_AUDIT_EVENTS_OPTION, null );
	if ( null === $stored && is_object( $wpdb ) && method_exists( $wpdb, 'query' ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the uncached row is the point
		if ( false === $wpdb->query( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", SN_AUDIT_EVENTS_OPTION ) ) ) {
			return null; // A query that failed answers false, with or without an error text.
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- no query here: it reads the result above
		$row = $wpdb->get_var();
		if ( null !== $row ) {
			wp_cache_delete( 'notoptions', 'options' ); // From here on core finds it too.
			$stored = maybe_unserialize( $row );
		}
	}
	$events = snt_audit_event_lists( $stored );
	foreach ( snt_audit_event_lists( get_option( SN_AUDIT_OPTION, null ) ) as $key => $beside ) {
		$newest         = max( array( 0, ...array_map( 'intval', array_column( $events[ $key ], 'ts' ) ) ) );
		$not_moved      = static function ( $row ) use ( $newest ) {
			return (int) ( $row['ts'] ?? 0 ) > $newest;
		};
		$events[ $key ] = array_merge( $events[ $key ], array_values( array_filter( $beside, $not_moved ) ) );
	}
	return $events;
}

/**
 * The rows for a reader: empty lists when the database did not answer.
 *
 * @return array{login_success:array,changes:array}
 */
function snt_audit_get_events() {
	return snt_audit_read_events() ?? snt_audit_event_lists( null );
}

/**
 * Change the rows and store them. With no change it only moves the rows an
 * earlier version stored beside the counters.
 *
 * @param callable|null $change Takes the two lists, returns them changed.
 * @return bool True when the result is stored and no older copy is left.
 */
function snt_audit_update_events( ?callable $change = null ) {
	$events = snt_audit_read_events();
	if ( null === $events ) {
		return false;
	}
	$events = $change ? $change( $events ) : $events;
	update_option( SN_AUDIT_EVENTS_OPTION, $events, false );
	if ( get_option( SN_AUDIT_EVENTS_OPTION, null ) !== $events ) {
		return false;
	}
	$blob = get_option( SN_AUDIT_OPTION, null );
	return ! snt_audit_has_rows( $blob ) || update_option( SN_AUDIT_OPTION, array_merge( $blob, snt_audit_event_lists( null ) ), true );
}

/**
 * Does the counters option still hold rows? PURE.
 *
 * @param mixed $blob The counters option.
 * @return bool
 */
function snt_audit_has_rows( $blob ) {
	return snt_audit_event_lists( $blob ) !== snt_audit_event_lists( null );
}
