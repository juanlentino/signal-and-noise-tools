<?php
/**
 * Signal & Noise: the days a Cloudflare reading was not read, with the reason.
 *
 * The daily rollup (inc/edge-rollup-run-parts.php) keeps here, per day, each
 * reading Cloudflare refused or did not answer. The views read it, so a day that
 * was not read is said and is never shown as "none" or 0. Only a kept reason
 * says so: a day before 2026-12-29 has none, and says nothing. The 5xx reading
 * has its own map (sn_edge_errors_mark_read()) and is read from there.
 *
 * Loaded by inc/edge-rollup.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_EDGE_NOT_READ_OPT  = 'sn_edge_not_read_days'; // day => array( reading => reason ).
const SN_EDGE_NOT_READ_KEEP = 90;                      // days kept, the newest.

/**
 * Keep how one run's readings went.
 *
 * @param string               $day     YYYY-MM-DD the run covers.
 * @param array<string,string> $reasons Reading => '' when it was read, else why not.
 * @return void
 */
function sn_edge_not_read_keep( $day, array $reasons ) {
	$map = array_filter( (array) get_option( SN_EDGE_NOT_READ_OPT, array() ), 'is_array' );
	if ( '' === ( $reasons['totals'] ?? null ) ) {
		// The daily totals are read again for the whole window on every run.
		$map = array_map( static fn( $day_reasons ) => array_diff_key( $day_reasons, array( 'totals' => 1 ) ), $map );
	}
	$clean                = static fn( $why ) => mb_substr( trim( wp_strip_all_tags( (string) $why ) ), 0, 200, 'UTF-8' );
	$map[ (string) $day ] = array_filter( array_map( $clean, $reasons ), 'strlen' );
	$map                  = array_filter( $map );
	ksort( $map );
	update_option( SN_EDGE_NOT_READ_OPT, array_slice( $map, -SN_EDGE_NOT_READ_KEEP, null, true ), false );
}

/**
 * The sentence for the days one reading was not read in [$from, $to].
 *
 * @param string $reading totals, threats, locations, doors or errors.
 * @param string $from    YYYY-MM-DD.
 * @param string $to      YYYY-MM-DD.
 * @return string Plain text; '' when no day in the range has a reason.
 */
function sn_edge_not_read( $reading, $from, $to ) {
	$days = 'errors' === $reading
		? (array) get_option( SN_EDGE_ERRORS_READ_OPT, array() )
		: array_map( static fn( $reasons ) => $reasons[ $reading ] ?? '', (array) get_option( SN_EDGE_NOT_READ_OPT, array() ) );
	$days = array_filter( $days, static fn( $why, $day ) => '' !== (string) $why && $day >= (string) $from && $day <= (string) $to, ARRAY_FILTER_USE_BOTH );
	if ( ! $days ) {
		return '';
	}
	ksort( $days );
	$last = (string) array_key_last( $days );
	$why  = rtrim( (string) $days[ $last ], '. ' );
	if ( 1 === count( $days ) ) {
		/* translators: 1: a day, 2009-12-31. 2: why it was not read. */
		return sprintf( __( 'Not read on %1$s: %2$s.', 'signal-and-noise-tools' ), $last, $why );
	}
	/* translators: 1: how many days. 2: the last of them, 2009-12-31. 3: why it was not read. */
	return sprintf( __( 'Not read on %1$d days in this range, last on %2$s: %3$s.', 'signal-and-noise-tools' ), count( $days ), $last, $why );
}
