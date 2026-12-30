<?php
/**
 * Signal & Noise Tools: the audit log's day counts and where they are kept.
 *
 * One option row per day and type (`sn_audit_n_2026-12-30_login_failed`), not
 * loaded with every request. The database adds one to it in a single statement,
 * so requests that overlap are each counted, and one type never writes another.
 *
 * Earlier versions kept every day in one option (`sn_audit_log_v1`; for
 * app-password sign-ins `sn_audit_app_passwords_v1`). Those counts stay where
 * they are, are added in by the reader, and leave with the prune.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_AUDIT_COUNT_PREFIX = 'sn_audit_n_';

/**
 * The option name of today's count of a type.
 *
 * @param string $type Counter type.
 * @return string
 */
function snt_audit_count_name( $type ) {
	return SN_AUDIT_COUNT_PREFIX . snt_audit_today_key() . '_' . $type;
}

/**
 * Add one to today's count of a type.
 *
 * @param string $type Counter type.
 * @return bool True when it is the day's first.
 */
function snt_audit_count_add( $type ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- core has no option call that adds to the stored value; the reader asks the table.
	return 1 === $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = CAST( option_value AS UNSIGNED ) + 1", snt_audit_count_name( $type ) ) );
}

/**
 * The stored counts, by option name.
 *
 * @return array<string,int>
 */
function snt_audit_count_rows() {
	global $wpdb;
	if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
		return array();
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the counts are raised in the table, never through the cache.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( SN_AUDIT_COUNT_PREFIX ) . '%' ) );
	return array_map( 'intval', array_column( $rows, 'option_value', 'option_name' ) );
}

/**
 * Every day's counts by type, those of earlier versions added in.
 *
 * @return array<string,array<string,int>>
 */
function snt_audit_count_days() {
	$days = array_map( static fn( $bucket ) => array_map( 'intval', (array) $bucket ), (array) snt_audit_get_blob()['counters'] );
	$add  = static function ( $day, $type, $n ) use ( &$days ) {
		$days[ $day ][ $type ] = ( $days[ $day ][ $type ] ?? 0 ) + (int) $n;
	};
	foreach ( snt_audit_app_pw_days() as $day => $row ) {
		$add( $day, 'app_password_ok', $row['ok'] ?? 0 );
		$add( $day, 'app_password_failed', $row['failed'] ?? 0 );
	}
	foreach ( snt_audit_count_rows() as $name => $n ) {
		$add( substr( $name, strlen( SN_AUDIT_COUNT_PREFIX ), 10 ), substr( $name, strlen( SN_AUDIT_COUNT_PREFIX ) + 11 ), $n );
	}
	return $days;
}

/**
 * Drop the counts of the days before the cutoff.
 *
 * @param string $cutoff_date Y-m-d; older days go.
 * @return string[] The days dropped, each once.
 */
function snt_audit_count_prune( $cutoff_date ) {
	$dropped = array();
	foreach ( array_keys( snt_audit_count_rows() ) as $name ) {
		$day = substr( $name, strlen( SN_AUDIT_COUNT_PREFIX ), 10 );
		if ( $day < $cutoff_date && delete_option( $name ) ) {
			$dropped[ $day ] = $day;
		}
	}
	return array_values( $dropped );
}
