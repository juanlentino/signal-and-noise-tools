<?php
/**
 * Signal & Noise Tools, Machine Readers: the ledger folds.
 *
 * Pure folds over the sensor's normalized rows, so an agent can answer two
 * questions the summary collapses: which PURPOSE each family read for, and
 * which reader fetched the rights files, when, and how regularly. Nothing here
 * fetches; inc/abilities-machine-readers-ledger.php fetches and these fold.
 * Every function takes rows and returns a fresh array.
 *
 * @package SignalNoiseTools
 * @since 17.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A (family, path) pair is a poller from this many reads up. */
const SN_MR_POLLER_MIN_READS = 3;

/**
 * Coefficient of variation of the intervals at or under which the reads are
 * called regular. 0.5 means the intervals stay within about half their mean:
 * a daily fetch that sometimes slips a few hours still reads as a schedule,
 * a human-shaped cluster of three reads in an hour does not.
 */
const SN_MR_POLLER_MAX_CV = 0.5;

/** Networks listed per agent in snt_mr_agent_networks(). */
const SN_MR_AGENT_NETWORKS_TOP = 5;

/**
 * Family x purpose x agent cells over the aggregate rows, hits descending.
 *
 * `days` is the number of distinct days the cell was seen on, `surfaces` the
 * cell's hits per surface class. A cell with purpose `unknown` is an unmapped
 * reader, not a reader with no purpose. 2026.10.1: each cell also splits its
 * hits by verification (claimed, verified, verified_matched, unverified,
 * unverifiable; inc/machine-readers-basis.php), says whether it is this site's
 * own tooling (`first_party_hits`, the exact part, and `first_party`, true when
 * that part is above zero) or a robots.txt control token no crawler sends
 * (`impersonation`), how many of its hits are impostors (`impostor_hits`, by
 * any reason of snt_mr_credit_verdict, credited to no one), and names
 * its `basis`.
 *
 * @param array $rows snt_mr_fetch() aggregate rows.
 * @return array{cells:array<int,array>,total:int,families:int}
 */
function snt_mr_crosstab( $rows ) {
	$cells = array();
	$days  = array();
	$split = array();
	$fp    = array();
	$im    = array();
	$total = 0;
	$ctx   = function_exists( 'snt_mr_credit_context' ) ? snt_mr_credit_context( array_values( array_filter( (array) $rows, 'is_array' ) ) ) : null;
	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$hits    = max( 0, (int) ( $row['hits'] ?? 0 ) );
		$family  = (string) ( $row['family'] ?? '' );
		$purpose = (string) ( $row['purpose'] ?? 'unknown' );
		$agent   = (string) ( $row['agent'] ?? '' );
		$surface = (string) ( $row['surface'] ?? '' );
		$key     = $family . '|' . $purpose . '|' . $agent;
		$total  += $hits;
		if ( ! isset( $cells[ $key ] ) ) {
			$cells[ $key ] = array( 'family' => $family, 'purpose' => $purpose, 'agent' => $agent, 'hits' => 0, 'days' => 0, 'surfaces' => array() );
			$days[ $key ]  = array();
			$split[ $key ] = function_exists( 'snt_mr_verification_zero' ) ? snt_mr_verification_zero() : null;
			$fp[ $key ]    = 0;
			$im[ $key ]    = 0;
		}
		$cells[ $key ]['hits'] += $hits;
		$split[ $key ]          = null === $split[ $key ] ? null : snt_mr_verification_add( $split[ $key ], $row );
		$fp[ $key ]            += empty( $row['first_party'] ) ? 0 : $hits;
		$im[ $key ]            += null !== $ctx && snt_mr_is_impostor( $row, $ctx ) ? $hits : 0;
		if ( '' !== $surface ) {
			$cells[ $key ]['surfaces'][ $surface ] = ( $cells[ $key ]['surfaces'][ $surface ] ?? 0 ) + $hits;
		}
		$day = (string) ( $row['day'] ?? '' );
		if ( '' !== $day ) {
			$days[ $key ][ $day ] = true;
		}
	}
	foreach ( $cells as $key => &$cell ) {
		$cell['days'] = count( $days[ $key ] );
		arsort( $cell['surfaces'] );
		if ( null !== $split[ $key ] ) {
			$cell += $split[ $key ] + array(
				'first_party'      => $fp[ $key ] > 0,
				'first_party_hits' => $fp[ $key ],
				'impersonation'    => snt_mr_is_impersonation( $cell ),
				'impostor_hits'    => $im[ $key ],
				'basis'            => 'claimed',
			);
		}
	}
	unset( $cell );
	usort( $cells, static fn( $a, $b ) => $b['hits'] <=> $a['hits'] ?: strcmp( $a['family'] . $a['purpose'] . $a['agent'], $b['family'] . $b['purpose'] . $b['agent'] ) );
	return array( 'cells' => array_values( $cells ), 'total' => $total, 'families' => count( array_unique( array_column( $cells, 'family' ) ) ) );
}

/**
 * Per agent: hits Cloudflare verified, and the networks the hits came from.
 *
 * Answers "is this crawler real": a claimed agent whose hits are unverified
 * AND arrive from a network its vendor does not own is an impostor. Rows with
 * no agent are skipped (an unmapped reader claims nothing). `networks` is the
 * top SN_MR_AGENT_NETWORKS_TOP by hits; '' is a row written before the edge
 * recorded the network (rights signals 1.28.0), so it is `not_measured`.
 *
 * @param array $rows snt_mr_fetch() aggregate rows.
 * @return array<int,array> {agent, hits, verified_hits, networks[{network, hits}]}, hits descending.
 */
function snt_mr_agent_networks( $rows ) {
	$agents = array();
	foreach ( (array) $rows as $row ) {
		$agent = is_array( $row ) ? (string) ( $row['agent'] ?? '' ) : '';
		if ( '' === $agent ) {
			continue;
		}
		$hits = max( 0, (int) ( $row['hits'] ?? 0 ) );
		$net  = (string) ( $row['network'] ?? '' );
		$a    = $agents[ $agent ] ?? array( 'agent' => $agent, 'hits' => 0, 'verified_hits' => 0, 'not_measured' => 0, 'networks' => array() );
		$a['hits'] += $hits;
		// Verified by Cloudflare, or (taxonomy 1.6.0) by the vendor's own IP ranges.
		if ( '' !== (string) ( $row['verified_bot'] ?? '' ) || '1' === (string) ( $row['vendor_verified'] ?? '' ) ) {
			$a['verified_hits'] += $hits;
		}
		if ( '' === $net ) {
			$a['not_measured'] += $hits;
		} else {
			$a['networks'][ $net ] = ( $a['networks'][ $net ] ?? 0 ) + $hits;
		}
		$agents[ $agent ] = $a;
	}
	$out = array();
	foreach ( $agents as $a ) {
		arsort( $a['networks'] );
		$nets = array();
		foreach ( array_slice( $a['networks'], 0, SN_MR_AGENT_NETWORKS_TOP, true ) as $net => $h ) {
			$nets[] = array( 'network' => (string) $net, 'hits' => $h );
		}
		$out[] = array_merge( $a, array( 'networks' => $nets ) );
	}
	usort( $out, static fn( $x, $y ) => $y['hits'] <=> $x['hits'] ?: strcmp( $x['agent'], $y['agent'] ) );
	return $out;
}

/**
 * Cadence per (family, path) over the rights-detail rows.
 *
 * `reads` sums the rows' hits. Intervals are the gaps between consecutive
 * rows in time order. `regularity`
 * is the coefficient of variation of those gaps (0 is a metronome, null when
 * there are fewer than two gaps); `poller` is SN_MR_POLLER_MIN_READS reads or
 * more at SN_MR_POLLER_MAX_CV or under.
 *
 * @param array $reads snt_mr_fetch( $days, 'rights' ) rows.
 * @return array<int,array> Rows descending by reads.
 */
function snt_mr_rights_cadence( $reads ) {
	$groups = array();
	foreach ( (array) $reads as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$at = strtotime( (string) ( $row['observed_at'] ?? '' ) );
		if ( false === $at ) {
			continue;
		}
		$key = (string) ( $row['family'] ?? '' ) . '|' . (string) ( $row['path'] ?? '' );
		if ( ! isset( $groups[ $key ] ) ) {
			$groups[ $key ] = array( 'family' => (string) ( $row['family'] ?? '' ), 'path' => (string) ( $row['path'] ?? '' ), 'vendors' => array(), 'purposes' => array(), 'at' => array(), 'hits' => 0 );
		}
		$groups[ $key ]['at'][]                                           = $at;
		$groups[ $key ]['hits']                                          += max( 1, (int) ( $row['hits'] ?? 1 ) );
		$groups[ $key ]['vendors'][ (string) ( $row['vendor'] ?? '' ) ]   = true;
		$groups[ $key ]['purposes'][ (string) ( $row['purpose'] ?? '' ) ] = true;
	}
	$out = array();
	foreach ( $groups as $g ) {
		sort( $g['at'] );
		$gaps = array();
		for ( $i = 1, $n = count( $g['at'] ); $i < $n; $i++ ) {
			$gaps[] = $g['at'][ $i ] - $g['at'][ $i - 1 ];
		}
		$cv    = snt_mr_cv( $gaps );
		$n     = count( $g['at'] );
		$reads = $g['hits'];
		sort( $gaps );
		$out[] = array(
			'family'            => $g['family'],
			'path'              => $g['path'],
			'vendors'           => array_values( array_filter( array_keys( $g['vendors'] ), 'strlen' ) ),
			'purposes'          => array_values( array_filter( array_keys( $g['purposes'] ), 'strlen' ) ),
			'reads'             => $reads,
			'first'             => gmdate( 'c', $g['at'][0] ),
			'last'              => gmdate( 'c', $g['at'][ $n - 1 ] ),
			'median_interval_s' => $gaps ? (int) $gaps[ intdiv( count( $gaps ), 2 ) ] : null,
			'regularity'        => $cv,
			'poller'            => $reads >= SN_MR_POLLER_MIN_READS && null !== $cv && $cv <= SN_MR_POLLER_MAX_CV,
		);
	}
	usort( $out, static fn( $a, $b ) => $b['reads'] <=> $a['reads'] ?: strcmp( $a['family'] . $a['path'], $b['family'] . $b['path'] ) );
	return $out;
}

/**
 * Coefficient of variation (population stddev over mean), rounded to 3 places.
 *
 * @param array<int,int|float> $values
 * @return float|null null with fewer than two values or a zero mean.
 */
function snt_mr_cv( $values ) {
	$n = count( $values );
	if ( $n < 2 ) {
		return null;
	}
	$mean = array_sum( $values ) / $n;
	if ( $mean <= 0 ) {
		return null;
	}
	$var = 0.0;
	foreach ( $values as $v ) {
		$var += ( $v - $mean ) ** 2;
	}
	return round( sqrt( $var / $n ) / $mean, 3 );
}

/**
 * The same ai_rights count taken twice: once from the aggregate rows (the
 * summary's figure, surface class `rights`) and once from the rights-detail
 * rows (one row per read). The two datasets are written by different code
 * paths at the edge, so a gap between them is a sensor finding in itself.
 *
 * @param array $aggregate snt_mr_fetch( $days ) rows.
 * @param array $detail    snt_mr_fetch( $days, 'rights' ) rows.
 * @return array{aggregate:int,detail:int}
 */
function snt_mr_ai_rights_pair( $aggregate, $detail ) {
	$ai  = snt_mr_ai_training_families();
	$sum = static function ( $rows, $need_surface ) use ( $ai ) {
		$n = 0;
		foreach ( (array) $rows as $row ) {
			if ( is_array( $row ) && in_array( (string) ( $row['family'] ?? '' ), $ai, true )
				&& ( ! $need_surface || 'rights' === (string) ( $row['surface'] ?? '' ) ) ) {
				$n += max( 0, (int) ( $row['hits'] ?? 0 ) );
			}
		}
		return $n;
	};
	return array( 'aggregate' => $sum( $aggregate, true ), 'detail' => $sum( $detail, false ) );
}

/**
 * The unknown view folded per user-agent sample, cut to $top: {ua_sample,
 * hits, verified_hits, not_measured, networks (top 5 {network, hits}),
 * basis}. Rows are folded BEFORE the cut, because the detail=network read
 * splits one sample over many rows. A read without `detail: network` (a
 * worker before rights-signals 1.30.0, or the default view) cannot say who
 * was verified: verified_hits is null and basis unmeasured, never 0.
 *
 * Used by the get-machine-readers-crosstab ability (top 20, each sample as its
 * product names) and both Machine Readers leaves' review list (top 50).
 *
 * @param array         $read  snt_mr_fetch( $days, 'unknown-network' ) result.
 * @param int           $top   Samples kept.
 * @param callable|null $label Sanitized sample to shown name; null shows the sample.
 * @return array<int,array>|null null when every row sanitized away.
 */
function snt_mr_unnamed_fold( array $read, $top, $label = null ) {
	$measured = 'network' === (string) ( $read['detail'] ?? '' );
	$by       = array();
	foreach ( (array) ( $read['rows'] ?? array() ) as $row ) {
		$ua = is_array( $row ) ? snt_mr_normalize_ua_sample( $row['user_agent'] ?? ( $row['ua_sample'] ?? '' ) ) : '';
		if ( '' === $ua ) {
			continue;
		}
		$ua   = null === $label ? $ua : $label( $ua );
		$hits = max( 0, (int) ( $row['hits'] ?? 0 ) );
		$net  = $measured ? (string) ( $row['network'] ?? '' ) : '';
		$u    = $by[ $ua ] ?? array( 'ua_sample' => $ua, 'hits' => 0, 'verified_hits' => $measured ? 0 : null, 'not_measured' => 0, 'networks' => array(), 'basis' => $measured ? 'claimed' : 'unmeasured' );
		$u['hits'] += $hits;
		if ( $measured && '' !== (string) ( $row['verified_bot'] ?? '' ) ) {
			$u['verified_hits'] += $hits;
		}
		if ( '' === $net ) {
			$u['not_measured'] += $hits;
		} else {
			$u['networks'][ $net ] = ( $u['networks'][ $net ] ?? 0 ) + $hits;
		}
		$by[ $ua ] = $u;
	}
	// Rows that all sanitized away are not "every read matched".
	if ( array() === $by && array() !== (array) ( $read['rows'] ?? array() ) ) {
		return null;
	}
	$out = array();
	foreach ( $by as $u ) {
		arsort( $u['networks'] );
		$nets = array();
		foreach ( array_slice( $u['networks'], 0, SN_MR_AGENT_NETWORKS_TOP, true ) as $net => $h ) {
			$nets[] = array( 'network' => (string) $net, 'hits' => (int) $h );
		}
		$out[] = array_merge( $u, array( 'networks' => $nets ) );
	}
	usort( $out, static fn( $a, $b ) => $b['hits'] <=> $a['hits'] );
	return array_slice( $out, 0, max( 1, (int) $top ) );
}
