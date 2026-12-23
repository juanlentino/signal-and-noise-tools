<?php
/**
 * Signal & Noise: the citation inbox's counters.
 *
 * Fixed-window counts, one bucket per sender address and one per source host.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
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
	if ( ! function_exists( 'wp_using_ext_object_cache' ) || ! wp_using_ext_object_cache() ) {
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
 * Count one hit against a fixed-window bucket; false once the bucket is full. A
 * refused hit is given back at once: only an accepted one stays counted.
 * Without a persistent object cache the count is a transient, and its window
 * starts at the bucket's first hit. Later hits do not extend a window, so a
 * sender that waits it out is let back in.
 *
 * @param string $bucket Bucket name (already hashed or short).
 * @param int    $max    Hits allowed per window.
 * @param int    $window Window in seconds.
 * @return bool True when this hit is within the limit.
 */
function sn_cit_rate_hit( $bucket, $max, $window ) {
	$key  = 'sn_cit_rl_' . md5( $bucket );
	$mine = sn_cit_rate_cached( $key, $window, 1 );
	if ( false !== $mine ) {
		if ( (int) $mine > $max ) {
			sn_cit_rate_cached( $key, $window, -1 );
			return false;
		}
		return true;
	}
	$now  = time();
	$hits = get_transient( $key );
	if ( ! is_array( $hits ) || (int) ( $hits['until'] ?? 0 ) <= $now ) {
		$hits = array( 'n' => 0, 'until' => $now + $window );
	}
	if ( (int) $hits['n'] >= $max ) {
		return false;
	}
	++$hits['n'];
	set_transient( $key, $hits, max( 1, (int) $hits['until'] - $now ) );
	return true;
}

/**
 * Give back one hit that sn_cit_rate_hit() accepted: its claim took no place.
 *
 * @param string $bucket Bucket name, as it was hit.
 * @param int    $window Window in seconds.
 * @return void
 */
function sn_cit_rate_give_back( $bucket, $window ) {
	$key = 'sn_cit_rl_' . md5( $bucket );
	if ( false !== sn_cit_rate_cached( $key, $window, -1 ) ) {
		return;
	}
	$hits = get_transient( $key );
	if ( is_array( $hits ) && (int) ( $hits['n'] ?? 0 ) > 0 ) {
		--$hits['n'];
		set_transient( $key, $hits, max( 1, (int) ( $hits['until'] ?? 0 ) - time() ) );
	}
}
