<?php
/**
 * Signal & Noise Tools: rights evidence, one aggregate read for a whole month.
 *
 * The sensor answers a window of days oldest first and cuts it at its row
 * limit. A window cut inside the month is asked again from its last day on, in
 * a shorter window, until a piece reaches past the month's end or is not cut.
 * Each day is taken whole from one piece: the last day of a cut piece may be
 * short, so it comes from the next one.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The most windows one read asks for. */
const SN_RIGHTS_EVIDENCE_PIECES = 8;

/**
 * How many days a read from one day to now asks the sensor for.
 *
 * @param string $start YYYY-MM-DD.
 * @param int    $now   Unix time.
 * @return int
 */
function sn_rights_evidence_read_days( $start, $now ) {
	return min( 90, (int) ceil( ( $now - strtotime( $start . 'T00:00:00Z' ) ) / DAY_IN_SECONDS ) + 1 );
}

/**
 * The aggregate rows from a month's first day on, in snt_mr_fetch()'s shape.
 * `truncated` is the last piece's: with rows past $end the month is whole
 * either way. A failed piece is the answer, so nothing is composed from the
 * ones before it. A month stays truncated when one day, or a few neighboring
 * ones, fill a whole answer (a window begins up to two days before the day it
 * is for), or when it needs more than SN_RIGHTS_EVIDENCE_PIECES windows.
 *
 * @param string $start First day, YYYY-MM-DD.
 * @param string $end   Last day, YYYY-MM-DD.
 * @param int    $now   Unix time.
 * @return array
 */
function sn_rights_evidence_read( $start, $end, $now ) {
	$out  = array( 'rows' => array() );
	$from = '';
	for ( $piece = 1; $piece <= SN_RIGHTS_EVIDENCE_PIECES; $piece++ ) {
		$got = snt_mr_fetch( sn_rights_evidence_read_days( '' === $from ? $start : $from, $now ) );
		if ( empty( $got['ok'] ) ) {
			return $got;
		}
		$day  = static fn( $row ) => (string) ( $row['day'] ?? '' );
		$kept = array_filter( $out['rows'], static fn( $row ) => $day( $row ) < $from );
		$new  = array_filter( (array) ( $got['rows'] ?? array() ), static fn( $row ) => '' === $from || $day( $row ) >= $from );
		$out  = array( 'rows' => array_merge( $kept, $new ), 'truncated' => ! empty( $got['truncated'] ) ) + $out + $got;
		$last = max( array_merge( array( '' ), array_map( $day, $new ) ) );
		if ( ! $out['truncated'] || $last > $end || $last <= $from ) {
			break;
		}
		$from = $last;
	}
	return $out;
}
