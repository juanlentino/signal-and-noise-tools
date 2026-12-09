<?php
/**
 * Signal & Noise Tools: Machine Readers, the daily series (series: "day").
 *
 * The same rows the summary folds into window figures, folded per UTC day
 * instead, so every daily field sums to its window figure by construction.
 * The sensor's window is rolling (NOW() minus N days), so it touches N+1 UTC
 * dates and the first and last are partial; both say so. Days with no rows
 * are zeros, not gaps, unless the read was truncated: the sensor returns rows
 * oldest first under a cap, so after the day the rows stop the breakdown was
 * not read. There first_party and purposes are null, and ai_training and
 * ai_surfaces are left out (their remote schema types are a pinned contract,
 * and absent is as far from zero as null). The cut day keeps what was read,
 * a floor, so the fields still sum to the window figures. Counts only: no
 * user agents, no paths, no networks.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The per-day series. PURE.
 *
 * @param array      $rows    Aggregate rows (family, surface, purpose, first_party, day, hits).
 * @param array|null $totals  Totals-view rows {day, hits} when the window total is exact; null to sum the aggregate.
 * @param int        $days    The window, 1-90.
 * @param int        $now     Unix time the window ends at.
 * @param bool       $has_tax Whether the window carries the purpose taxonomy (purposes / first_party are null otherwise).
 * @param bool       $truncated Whether the aggregate read hit the sensor's row cap.
 * @return array<int,array> Oldest first.
 */
function snt_mr_summary_daily( array $rows, $totals, $days, $now, $has_tax = true, $truncated = false ) {
	$ai_set = snt_mr_ai_training_families();
	// One credit context for the whole window, never per day: a rotator is a
	// window's pattern, and a day's rows alone would see less of it.
	$ctx    = function_exists( 'snt_mr_credit_context' ) ? snt_mr_credit_context( $rows ) : null;
	$by_day = array();
	for ( $t = $now - (int) $days * DAY_IN_SECONDS; gmdate( 'Y-m-d', $t ) <= gmdate( 'Y-m-d', $now ); $t += DAY_IN_SECONDS ) {
		$by_day[ gmdate( 'Y-m-d', $t ) ] = array( 'rows' => array(), 'total' => 0 );
	}
	// A row dated outside the computed range (a cached read across midnight)
	// still lands on its own date, so the sums hold. A row whose day the
	// normalizer blanked joins the first date rather than becoming a date.
	$first = (string) array_key_first( $by_day );
	// Days after the last row's day were never read. No rows at all: every day.
	$read_through = $truncated ? (string) max( array_merge( array( '' ), array_map( 'strval', array_column( $rows, 'day' ) ) ) ) : null;
	foreach ( $rows as $r ) {
		$k                        = (string) ( $r['day'] ?? '' ) ?: $first;
		$by_day[ $k ]           ??= array( 'rows' => array(), 'total' => 0 );
		$by_day[ $k ]['rows'][]   = $r;
		$by_day[ $k ]['total']   += null === $totals ? (int) ( $r['hits'] ?? 0 ) : 0;
	}
	foreach ( null === $totals ? array() : $totals as $r ) {
		$k                       = (string) ( $r['day'] ?? '' ) ?: $first;
		$by_day[ $k ]          ??= array( 'rows' => array(), 'total' => 0 );
		$by_day[ $k ]['total'] += (int) ( $r['hits'] ?? 0 );
	}
	ksort( $by_day );
	$list = static function ( $sums, $key ) {
		$out = array();
		foreach ( $sums as $k => $hits ) {
			$out[] = array( $key => (string) $k, 'hits' => (int) $hits );
		}
		return $out;
	};
	$out  = array();
	$last = count( $by_day ) - 1;
	foreach ( array_keys( $by_day ) as $i => $day ) {
		$ai = 0;
		$fp = 0;
		$pu = array();
		$ai_rows = array();
		foreach ( $by_day[ $day ]['rows'] as $r ) {
			$hits = (int) ( $r['hits'] ?? 0 );
			// A control-token or impostor hit counts in the day's total only, as
			// in the window figures (snt_mr_summary_payload credits it to nothing).
			if ( null !== $ctx && ! snt_mr_is_credited( $r, $ctx ) ) {
				continue;
			}
			if ( in_array( (string) ( $r['family'] ?? '' ), $ai_set, true ) ) {
				$ai       += $hits;
				$ai_rows[] = $r;
			}
			if ( ! empty( $r['first_party'] ) ) {
				$fp += $hits;
				continue;
			}
			$p        = (string) ( $r['purpose'] ?? 'unknown' );
			$pu[ $p ] = ( $pu[ $p ] ?? 0 ) + $hits;
		}
		arsort( $pu );
		$entry = array(
			'day'         => (string) $day,
			'total'       => (int) $by_day[ $day ]['total'],
			'first_party' => $has_tax ? $fp : null,
			'ai_training' => $ai,
			'purposes'    => $has_tax ? $list( $pu, 'purpose' ) : null,
			'ai_surfaces' => $list( snt_mr_sum_hits_by( $ai_rows, 'surface' ), 'surface' ),
		);
		if ( null !== $read_through && (string) $day > $read_through ) {
			$entry = array( 'day' => $entry['day'], 'total' => $entry['total'], 'first_party' => null, 'purposes' => null );
		}
		if ( 0 === $i || $last === $i ) {
			$entry['partial'] = true;
		}
		$out[] = $entry;
	}
	return $out;
}
