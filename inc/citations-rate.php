<?php
/**
 * Signal & Noise: the citation inbox's counters.
 *
 * Fixed-window counts, one bucket per sender and one for each source host it names.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sender a count belongs to. An IPv4 address is counted as it is. An IPv6
 * address is counted by its /64 network, which is what one connection is given;
 * the audit log groups addresses the same way.
 *
 * @param string $ip The address a request came from.
 * @return string
 */
function sn_cit_rate_sender( $ip ) {
	if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
		return $ip;
	}
	$ip = inet_ntop( inet_pton( $ip ) ); // one spelling: an IPv4 address written as an IPv6 one gets dots.
	return false === strpos( $ip, '.' ) ? wp_privacy_anonymize_ip( $ip ) : $ip; // core keeps the /64 network of an IPv6 address.
}

/**
 * A bucket's number in a persistent object cache, moved by one: the cache counts,
 * so requests that overlap each get their own. The key carries the index of the
 * window and is kept for the rest of it, as in sn_mcp_rw_rate_limit_check().
 *
 * @param string $key    Bucket key.
 * @param int    $window Window in seconds.
 * @param int    $step   1 to count a hit, -1 to give one back.
 * @return int|false The number after the step; false without such a cache.
 */
function sn_cit_rate_cached( $key, $window, $step ) {
	if ( ! wp_using_ext_object_cache() ) {
		return false;
	}
	$now  = time();
	$key .= '_' . intdiv( $now, $window );
	if ( $step < 0 ) {
		return wp_cache_decr( $key, 1, 'sn_cit' );
	}
	return wp_cache_add( $key, 1, 'sn_cit', $window - $now % $window ) ? 1 : wp_cache_incr( $key, 1, 'sn_cit' );
}

/**
 * The same number in the options table, for a site without such a cache. One
 * statement moves the count and hands back the number, so requests that overlap
 * each get their own here too. The row is named as a transient with its time limit
 * beside it: core's cleanup of old transients takes both.
 *
 * @param string $key    Bucket key.
 * @param int    $window Window in seconds.
 * @param int    $step   1 to count a hit, -1 to give one back.
 * @return int|false The number after a hit; false when the database did not answer.
 */
function sn_cit_rate_stored( $key, $window, $step ) {
	global $wpdb;
	$now  = time();
	$key .= '_' . intdiv( $now, $window );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- the count is one statement, and no request may be answered from a cache.
	if ( $step < 0 ) {
		return $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = option_value - 1 WHERE option_name = %s AND option_value > 0", "_transient_$key" ) );
	}
	$wrote = $wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, '1', 'off' ) ON DUPLICATE KEY UPDATE option_value = LAST_INSERT_ID( option_value + 1 )", "_transient_$key" ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	if ( 1 !== $wrote ) { // 1: the row is new. 2: it was there, and its new number is the insert id.
		return $wrote ? (int) $wpdb->insert_id : false;
	}
	add_option( "_transient_timeout_$key", $now - $now % $window + $window, '', false );
	return 1;
}

/**
 * Count one hit against a fixed-window bucket. Every hit is counted, the refused
 * ones too: they do not extend a window, so a sender that waits it out is let back
 * in. A bucket that counts only what took a place gives the others back.
 *
 * @param string $bucket Bucket name (already hashed or short).
 * @param int    $max    Hits allowed per window.
 * @param int    $window Window in seconds.
 * @return bool|null Whether this hit is within the limit; null when nothing could count it.
 */
function sn_cit_rate_hit( $bucket, $max, $window ) {
	$key  = 'sn_cit_rl_' . md5( $bucket );
	$mine = sn_cit_rate_cached( $key, $window, 1 );
	if ( false === $mine ) {
		$mine = sn_cit_rate_stored( $key, $window, 1 );
	}
	return false === $mine ? null : (int) $mine <= $max;
}

/**
 * Give back one hit of sn_cit_rate_hit(): its claim took no place.
 *
 * @param string $bucket Bucket name, as it was hit.
 * @param int    $window Window in seconds.
 * @return void
 */
function sn_cit_rate_give_back( $bucket, $window ) {
	$key = 'sn_cit_rl_' . md5( $bucket );
	if ( false === sn_cit_rate_cached( $key, $window, -1 ) ) {
		sn_cit_rate_stored( $key, $window, -1 );
	}
}
