<?php
/**
 * Signal & Noise Tools: the days /stats covers. A day the rollup could not read
 * (inc/analytics-days-read.php) is left out of the totals and is a gap in the
 * series, and a figure that covers fewer days than the window says how many.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The days of a series that were read. PURE.
 *
 * @param array<string,int|null> $daily Date => views; null when not read.
 * @return array<string,int>
 */
function sn_public_stats_read_days( array $daily ) {
	return array_filter( $daily, static fn( $v ) => null !== $v );
}

/**
 * Per-class totals over the days that were read: the window's, less the part
 * that is stored for a day that was not read in full.
 *
 * @param string   $from     Window start.
 * @param string   $to       Window end.
 * @param string[] $not_read Days to leave out.
 * @return array<string,array{views:int,visits:int}>
 */
function sn_public_stats_class_totals( $from, $to, array $not_read ) {
	$totals = sn_analytics_class_totals( $from, $to );
	foreach ( $not_read as $day ) {
		foreach ( sn_analytics_class_totals( $day, $day ) as $class => $part ) {
			if ( isset( $totals[ $class ] ) ) {
				$totals[ $class ]['views'] = max( 0, (int) $totals[ $class ]['views'] - (int) $part['views'] );
			}
		}
	}
	return $totals;
}

/**
 * " (29 of 30 days)" when a figure covers fewer days than the window: the
 * newest session day has not rolled up yet, or a day of page views was not
 * read. '' when it covers every day. PURE.
 *
 * @param array  $data The assembled payload.
 * @param string $key  Which count: 'visits_days' or 'views_days'.
 * @return string
 */
function sn_public_stats_coverage_note( $data, $key = 'visits_days' ) {
	$got = $data[ $key ] ?? null;
	$all = (int) ( $data['days'] ?? 0 );
	if ( null === $got || (int) $got >= $all ) {
		return '';
	}
	/* translators: 1: days the figure covers, 2: days in the window. */
	return ' ' . sprintf( __( '(%1$d of %2$d days)', 'signal-and-noise-tools' ), (int) $got, $all );
}
