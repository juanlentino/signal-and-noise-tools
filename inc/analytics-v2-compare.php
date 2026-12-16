<?php
/**
 * Signal & Noise Tools: the dual-write check for the second-generation
 * analytics datasets (analytics worker 1.24.0 and later).
 *
 * The worker writes every accepted beacon twice: the legacy `sn_pageviews`
 * row, a row in `sn_pageviews_v2` for everything except a property row, and
 * a row in `sn_events_v2` for a custom event and each of its properties. Before any read moves to the new datasets, their counts have to
 * equal the legacy ones day by day. This reads all three and compares them.
 * It is the acceptance test for the cutover, and nothing else reads the new
 * datasets yet.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-vid.php'; // SN_AE_VID: the visitor-day hash, the first 16 characters of index1.

const SN_ANALYTICS_DATASET_PV_V2     = 'sn_pageviews_v2';
const SN_ANALYTICS_DATASET_EVENTS_V2 = 'sn_events_v2';
const SN_ANALYTICS_V2_SAMPLED_MAX    = 200; // visitor-days listed per dataset in the sampling diagnostic.
const SN_ANALYTICS_V2_SAMPLED_ROWS_MAX = 1000; // sampled day/event/visitor groups the check fingerprints per dataset.

/**
 * Rows per UTC day and event in one dataset. PURE. UTC days on purpose: the
 * question is whether two datasets hold the same rows, not whose day it is.
 *
 * @param string $dataset One of the three dataset names.
 * @param int    $days    Days back, today included (1..14).
 * @param bool   $pid     Also count the rows that carry a pageview ID (double11, v2 only).
 * `v` is the distinct visitor-day hashes (index1): the rollups count and group
 * by it, so equal row counts over different hashes are not the same data.
 * `n` is the weighted count; `r` is the rows actually stored. They differ only
 * when Analytics Engine sampled, and then `n` is an estimate.
 *
 * @return string AE SQL.
 */
function sn_analytics_v2_count_sql( $dataset, $days, $pid = false ) {
	$dataset = in_array( $dataset, array( SN_ANALYTICS_DATASET, SN_ANALYTICS_DATASET_PV_V2, SN_ANALYTICS_DATASET_EVENTS_V2 ), true ) ? $dataset : SN_ANALYTICS_DATASET;
	$days    = max( 1, min( 14, (int) $days ) );
	return 'SELECT ' . "formatDateTime(toStartOfDay(timestamp), '%Y-%m-%d') AS day, blob1 AS ev, sum(_sample_interval) AS n, count() AS r, count(DISTINCT " . SN_AE_VID . ") AS v"
		. ( $pid ? ', sum(if(double11 > 0, _sample_interval, 0)) AS with_pid' : '' )
		. ' FROM ' . $dataset
		. " WHERE timestamp >= toStartOfDay(now() - INTERVAL '" . ( $days - 1 ) . "' DAY)"
		. ' GROUP BY day, ev';
}

/**
 * Compare the three readings. PURE.
 *
 * A day before `$first_full_day` is `partial`: the worker started writing the
 * new datasets partway through it, so a shortfall there is expected and is
 * not a finding. From that day on, each side must hold exactly the legacy
 * count: every legacy row except `cp` against sn_pageviews_v2 (which keeps
 * one `ce` row per custom event since worker 1.25.0), and `ce` plus `cp`
 * against sn_events_v2. A day Analytics Engine sampled reads `sampled` when its
 * estimates differ: inconclusive, not a mismatch. The comparison is event by
 * event (pv, sc, tm, the vitals, ce, cp), and a `match` needs every one of
 * them counted exactly on both sides.
 *
 * @param array|null $legacy         Rows {day, ev, n} from the legacy dataset; null when the read failed.
 * @param array|null $pageviews      Rows {day, ev, n, with_pid} from sn_pageviews_v2.
 * @param array|null $events         Rows {day, ev, n, with_pid} from sn_events_v2.
 * @param string     $first_full_day YYYY-MM-DD, from the worker's /_sn/version.
 * @param array|null $detail         Sampled rows per side {legacy, pageviews}: sn_analytics_v2_sampled_rows_sql() rows; null when not read (no identical-sample match is then possible).
 * @param array|null $over_cap       sn_analytics_overcap_vdays() {hashes, ok, truncated}; null, failed or cut short: no sample is set aside.
 * @param array|null $figures        Human figures per side {legacy, pageviews}: sn_analytics_v2_figures_sql() rows; null when not read.
 * @return array{ok:bool,read:bool,days:array<int,array<string,mixed>>,mismatched:int}
 */
function sn_analytics_v2_compare( $legacy, $pageviews, $events, $first_full_day, $detail = null, $over_cap = null, $figures = null ) {
	if ( ! is_array( $legacy ) || ! is_array( $pageviews ) || ! is_array( $events ) ) {
		return array( 'ok' => false, 'read' => false, 'days' => array(), 'mismatched' => 0 );
	}
	// counts[ day ][ side ][ event ] = { n: weighted count, exact: every stored row stands for itself }.
	$counts = array();
	$pid    = array();
	foreach ( array( 'legacy' => $legacy, 'pageviews' => $pageviews, 'events' => $events ) as $side => $rows ) {
		foreach ( $rows as $r ) {
			$day = (string) ( $r['day'] ?? '' );
			$ev  = (string) ( $r['ev'] ?? '' );
			$n   = (int) round( (float) ( $r['n'] ?? 0 ) );
			$had = $counts[ $day ][ $side ][ $ev ] ?? array( 'n' => 0, 'exact' => true, 'v' => 0, 'r' => 0 );
			// Analytics Engine samples each dataset on its own; once a stored row
			// stands for several, the weighted sum is an estimate.
			$stored = isset( $r['r'] ) ? (int) round( (float) $r['r'] ) : $n;
			$counts[ $day ][ $side ][ $ev ] = array( 'n' => $had['n'] + $n, 'exact' => $had['exact'] && $stored === $n, 'v' => $had['v'] + (int) round( (float) ( $r['v'] ?? 0 ) ), 'r' => $had['r'] + $stored );
			$pid[ $day ] = ( $pid[ $day ] ?? 0 ) + (int) round( (float) ( $r['with_pid'] ?? 0 ) );
		}
	}
	// Codex on 44f6348: equal totals are not the same sample. For each side,
	// day and event, the sampled visitor-days with their stored rows and
	// weights; two sides hold the same sample only when these are identical.
	// $fp[ side ][ day|ev ][ vid ] = { r, n, human }.
	$fp = array();
	foreach ( array( 'legacy', 'pageviews' ) as $side ) {
		$rows = is_array( $detail ) && is_array( $detail[ $side ] ?? null ) ? $detail[ $side ] : null;
		if ( null === $rows || count( $rows ) > SN_ANALYTICS_V2_SAMPLED_ROWS_MAX ) {
			continue; // not read, or cut short: no fingerprint, so no identical match.
		}
		foreach ( $rows as $row ) {
			$k   = (string) ( $row['day'] ?? '' ) . '|' . (string) ( $row['ev'] ?? '' );
			$vid = strtolower( (string) ( $row['vid'] ?? '' ) );
			// A row without the human column counts as human: nothing is set aside on a guess.
			$fp[ $side ][ $k ][ $vid ] = array( 'r' => (int) round( (float) ( $row['r'] ?? 0 ) ), 'n' => (int) round( (float) ( $row['n'] ?? 0 ) ), 'human' => ! isset( $row['human'] ) || (int) $row['human'] > 0 );
		}
	}
	foreach ( $fp as $side => $by ) {
		foreach ( $by as $k => $list ) {
			ksort( $list );
			$fp[ $side ][ $k ] = $list;
		}
	}
	// Owner rule 2026-10-07: a sampled visitor-day no human figure counts (no
	// human row for that event, or over the page-view cap) may be sampled
	// differently on the two sides. Only with a complete over-cap list.
	$cap_ok = is_array( $over_cap ) && ! empty( $over_cap['ok'] ) && empty( $over_cap['truncated'] );
	$cap    = $cap_ok ? array_flip( array_map( 'strtolower', (array) ( $over_cap['hashes'] ?? array() ) ) ) : array();
	$strip  = static fn( $list ) => array_map( static fn( $x ) => $x['r'] . ':' . $x['n'], $list );
	ksort( $counts );
	$days = array();
	$bad  = 0;
	foreach ( $counts as $day => $c ) {
		$l   = $c['legacy'] ?? array();
		$p   = $c['pageviews'] ?? array();
		$e   = $c['events'] ?? array();
		$sum = static fn( $side, $skip ) => array_sum( array_map( static fn( $ev ) => in_array( $ev, $skip, true ) ? 0 : $side[ $ev ]['n'], array_keys( $side ) ) );
		// Event by event, so two errors that cancel in a total cannot pass: the
		// pageviews dataset holds every legacy event except `cp`; the events
		// dataset holds `ce` and `cp` (a `ce` row is in both, worker 1.25.0).
		$differs = array();
		$sampled = array();
		$exact   = 0;
		$same    = array();
		$pairs   = array();
		// Owner rule 2026-10-05: Analytics Engine samples a visitor-day at write
		// time, and the two pageview datasets were measured to hold the SAME
		// sample (same stored rows, same weights). Equal stored rows, equal
		// weighted count and equal distinct visitors on both sides is exact
		// equality of what is stored, sampled or not: no tolerance.
		$identical = static function ( $a, $b, $ev ) use ( $fp, $day, $strip ) {
			$k = $day . '|' . $ev;
			return $a['n'] === $b['n'] && $a['r'] === $b['r'] && $a['v'] === $b['v']
				&& isset( $fp['legacy'][ $k ], $fp['pageviews'][ $k ] ) && $strip( $fp['legacy'][ $k ] ) === $strip( $fp['pageviews'][ $k ] );
		};
		// The same comparison with the uncounted visitor-days taken out of both
		// sides: what is left must be identical, visitor by visitor and in the
		// totals. Returns { vids } when it holds, else { why }: the first reason
		// it failed, in words, so a day that stays `sampled` says what blocked it.
		$counted_same = static function ( $a, $b, $ev ) use ( $fp, $day, $cap_ok, $cap, $strip ) {
			$k = $day . '|' . $ev;
			if ( ! $cap_ok ) {
				return array( 'why' => 'no complete over-cap list' );
			}
			if ( ! isset( $fp['legacy'][ $k ], $fp['pageviews'][ $k ] ) ) {
				$none = isset( $fp['legacy'][ $k ] ) ? 'v2' : ( isset( $fp['pageviews'][ $k ] ) ? 'legacy' : 'either side' );
				return array( 'why' => 'no sampled visitor-day read on ' . $none . ' (sampled on one side only, or the per-visitor read was cut or failed)' );
			}
			$l = $fp['legacy'][ $k ];
			$p = $fp['pageviews'][ $k ];
			$x = array();
			foreach ( array_keys( $l + $p ) as $vid ) {
				$human = ( $l[ $vid ]['human'] ?? false ) || ( $p[ $vid ]['human'] ?? false );
				if ( ! $human || isset( $cap[ $vid ] ) ) {
					$x[ $vid ] = true;
				}
			}
			if ( array() === $x ) {
				return array( 'why' => 'every sampled visitor-day is counted (human, under the cap): nothing to set aside' );
			}
			$less = static fn( $t, $list ) => array(
				'n' => $t['n'] - array_sum( array_column( array_intersect_key( $list, $x ), 'n' ) ),
				'r' => $t['r'] - array_sum( array_column( array_intersect_key( $list, $x ), 'r' ) ),
				'v' => $t['v'] - count( array_intersect_key( $list, $x ) ),
			);
			$keep = static fn( $list ) => $strip( array_diff_key( $list, $x ) );
			$kl   = $keep( $l );
			$kp   = $keep( $p );
			if ( $kl !== $kp ) {
				$diff = array();
				foreach ( array_keys( $kl + $kp ) as $vid ) {
					if ( ( $kl[ $vid ] ?? '-' ) !== ( $kp[ $vid ] ?? '-' ) ) {
						$diff[] = $vid . ' ' . ( $kl[ $vid ] ?? '-' ) . ' vs ' . ( $kp[ $vid ] ?? '-' );
					}
				}
				return array( 'why' => 'counted visitor-days differ (rows:weighted, legacy vs v2): ' . implode( '; ', array_slice( $diff, 0, 5 ) ) . ( count( $diff ) > 5 ? '; +' . ( count( $diff ) - 5 ) . ' more' : '' ) );
			}
			$tl = $less( $a, $l );
			$tp = $less( $b, $p );
			if ( $tl !== $tp ) {
				$fmt = static fn( $t ) => 'n ' . $t['n'] . ', r ' . $t['r'] . ', v ' . $t['v'];
				return array( 'why' => 'what is left after setting aside differs in total (legacy ' . $fmt( $tl ) . ' vs v2 ' . $fmt( $tp ) . ')' );
			}
			return array( 'vids' => array_keys( $x ) );
		};
		$why     = array();
		$allowed = array();
		$set_aside = array();
		$human_ev  = array();
		foreach ( array_unique( array_merge( array_keys( $l ), array_keys( $p ) ) ) as $ev ) {
			if ( 'cp' !== $ev ) {
				$pairs[] = array( $ev, $l[ $ev ] ?? null, $p[ $ev ] ?? null, 'pageviews' );
			}
		}
		foreach ( array_unique( array_merge( array_intersect( array_keys( $l ), array( 'ce', 'cp' ) ), array_keys( $e ) ) ) as $ev ) {
			$pairs[] = array( $ev, $l[ $ev ] ?? null, $e[ $ev ] ?? null, 'events' );
		}
		if ( ( $p['cp']['n'] ?? 0 ) > 0 ) {
			// The contract: property rows live in the events dataset only. The
			// rollups read the pageviews dataset without an event filter.
			$differs[] = 'cp (pageviews: must hold none, has ' . $p['cp']['n'] . ')';
		}
		foreach ( $pairs as list( $ev, $a, $b, $side ) ) {
			$a = $a ?? array( 'n' => 0, 'exact' => true, 'v' => 0, 'r' => 0 );
			$b = $b ?? array( 'n' => 0, 'exact' => true, 'v' => 0, 'r' => 0 );
			if ( sn_analytics_v2_allowed( $ev, $a, $b ) ) {
				// Owner rule 2026-10-07: Analytics Engine drops the odd row on
				// either side; up to two on an exact non-pageview event is named, not a finding.
				++$exact;
				$allowed[] = $ev . ' (' . $side . ': ' . $a['n'] . ' vs ' . $b['n'] . ( $a['v'] !== $b['v'] ? ', visitors ' . $a['v'] . ' vs ' . $b['v'] : '' ) . ')';
			} elseif ( ( 0 === $a['n'] ) !== ( 0 === $b['n'] ) ) {
				// Rows on one side and none on the other is a finding whatever the
				// sampling: an estimate can be off, it cannot be of nothing.
				$differs[] = $ev . ' (' . $side . ': ' . $a['n'] . ' vs ' . $b['n'] . ')';
			} elseif ( ( ! $a['exact'] || ! $b['exact'] ) && 'pageviews' === $side && $identical( $a, $b, $ev ) ) {
				++$exact; // the same sample on both sides.
				$same[] = $ev;
			} elseif ( ( ! $a['exact'] || ! $b['exact'] ) && 'pageviews' === $side && isset( ( $cs = $counted_same( $a, $b, $ev ) )['vids'] ) ) {
				++$exact; // the same sample wherever a human figure reads it.
				$human_ev[] = $ev;
				$set_aside  = array_merge( $set_aside, $cs['vids'] );
			} elseif ( ! $a['exact'] || ! $b['exact'] ) {
				$sampled[] = $ev; // different samples: estimates prove nothing either way.
				if ( 'pageviews' === $side ) {
					$why[] = $ev . ': ' . (string) ( $cs['why'] ?? '' );
				}
			} elseif ( $a['n'] !== $b['n'] ) {
				$differs[] = $ev . ' (' . $side . ': ' . $a['n'] . ' vs ' . $b['n'] . ')';
			} elseif ( $a['v'] !== $b['v'] ) {
				// Same rows, different visitor hashes: visits and sessions would differ.
				$differs[] = $ev . ' (' . $side . ' visitors: ' . $a['v'] . ' vs ' . $b['v'] . ')';
			} else {
				++$exact;
			}
		}
		// A match needs exact evidence where it matters: the pageviews
		// themselves counted exactly and equal. A day with nothing exact to
		// compare is `sampled`, never `match`.
		$pv_exact = isset( $l['pv'], $p['pv'] ) && ( ( $l['pv']['exact'] && $p['pv']['exact'] ) || $identical( $l['pv'], $p['pv'], 'pv' ) || in_array( 'pv', $human_ev, true ) );
		// The events dataset is proven only by a custom event counted exactly in
		// both: a day with no custom events says nothing about it.
		$ev_exact = isset( $l['ce'], $e['ce'] ) && $l['ce']['exact'] && $e['ce']['exact'] && $l['ce']['n'] === $e['ce']['n'] && $l['ce']['n'] > 0; // a match already means cp, where present, was exact and equal too.
		$fig = sn_analytics_v2_day_figures( $figures, $day );
		if ( $day < (string) $first_full_day ) {
			$state = 'partial';
		} elseif ( $differs ) {
			$state = 'mismatch';
		} elseif ( $pv_exact && $exact > 0 && array() === $sampled ) {
			// Every event type read from these datasets was counted exactly and
			// agrees. One sampled type is enough to withhold the match: its
			// counts are estimates, and the rollups read that type too.
			$state = 'match';
		} elseif ( array() !== $sampled && null !== $fig && $fig['agree'] ) {
			// Owner rule 2026-10-07: sampled differently, but the human figures
			// a reader sees agree within the margin. That is what 2.0 must keep.
			// The figures read the pageview datasets only: they never vouch for
			// sn_events_v2, which stays proven by an exact `ce` (events_proven).
			$state = 'match';
		} else {
			$state = 'sampled';
		}
		$bad   += 'mismatch' === $state ? 1 : 0;
		// Sampling read straight off each side, whatever the comparison found.
		// Since worker 2.0.0 the legacy side is empty, every event takes the
		// "rows on one side only" branch above and never reached the sampling
		// test: `sampled` read false on days Analytics Engine did sample
		// (2026-11-11: pv 20 stored standing for 31).
		$own = array();
		foreach ( array( 'legacy' => $l, 'pageviews' => $p, 'events' => $e ) as $side => $set ) {
			foreach ( $set as $ev => $x ) {
				if ( ! $x['exact'] ) {
					$own[ $ev ][] = $side . ' ' . $x['r'] . ' stored for ' . $x['n'];
				}
			}
		}
		ksort( $own );
		$unresolved = array_diff( array_keys( $own ), $same, $human_ev );
		$days[] = array(
			'day'                  => $day,
			'legacy_pageview_side' => $sum( $l, array( 'cp' ) ),
			'v2_pageviews'         => $sum( $p, array() ),
			'legacy_events'        => ( $l['ce']['n'] ?? 0 ) + ( $l['cp']['n'] ?? 0 ),
			'v2_events'            => $sum( $e, array() ),
			'with_pid'             => (int) ( $pid[ $day ] ?? 0 ),
			// Sampled is a fact about the day (Analytics Engine sampled some of it),
			// whether or not the samples proved identical: `sampled_events` holds
			// the unresolved ones, `identical_sample` the proven ones.
			'sampled'              => array() !== $sampled || array() !== $same || array() !== $human_ev || array() !== $own,
			'sampled_events'       => array_values( array_unique( array_merge( $sampled, $unresolved ) ) ),
			// Per sampled event, each side's stored rows and the weight they carry.
			'sampled_rows'         => array_map( static fn( $ev, $sides ) => $ev . ': ' . implode( ', ', $sides ), array_keys( $own ), array_values( $own ) ),
			'identical_sample'     => array_values( array_unique( $same ) ),
			// Matched only once the uncounted visitor-days were set aside: those
			// events' bot and suspect figures are estimates that may differ.
			'human_sample'         => array_values( array_unique( $human_ev ) ),
			'set_aside'            => array_values( array_unique( $set_aside ) ),
			// Per event still `sampled`: why the set-aside rule did not match it.
			'sampled_why'          => array_values( array_unique( $why ) ),
			// Exact non-pageview gaps within the allowance, named.
			'allowed'              => $allowed,
			// Human views and visits per dataset, read on a sampled day; null when not read.
			'figures'              => $fig,
			'differs'              => $differs,
			'events_proven'        => 'match' === $state && $ev_exact,
			'state'                => $state,
		);
	}
	return array( 'ok' => 0 === $bad, 'read' => true, 'days' => $days, 'mismatched' => $bad );
}

/**
 * Why a failed read failed, in words: the HTTP code and the start of the
 * body (never the URL: it carries the account id), or that no error was
 * recorded during the read.
 *
 * @param array|null $err sn_analytics_last_error( $started ).
 * @return string
 */
function sn_analytics_v2_failure_reason( $err ) {
	return is_array( $err ) ? 'HTTP ' . (int) ( $err['code'] ?? 0 ) . ' ' . substr( (string) ( $err['message'] ?? '' ), 0, 200 ) : 'no error was recorded during this read';
}

/**
 * Read the three datasets and compare. Three Analytics Engine requests; call
 * it on demand, never on a page load.
 *
 * @param int    $days           Days back, today included.
 * @param string $first_full_day YYYY-MM-DD.
 * @return array<string,mixed>
 */
function sn_analytics_v2_check( $days = 4, $first_full_day = '2026-10-05' ) {
	$sets = array( SN_ANALYTICS_DATASET, SN_ANALYTICS_DATASET_PV_V2, SN_ANALYTICS_DATASET_EVENTS_V2 );
	$read    = array();
	$fail    = array();
	$started = time();
	foreach ( $sets as $i => $ds ) {
		$rows = function_exists( 'sn_analytics_query' ) ? sn_analytics_query( sn_analytics_v2_count_sql( $ds, $days, $i > 0 ) ) : null;
		if ( ! is_array( $rows ) ) {
			// Stop at the first failure and keep its reason: the next successful
			// request would clear the stored error and leave "not read" unexplained.
			$err  = function_exists( 'sn_analytics_last_error' ) ? sn_analytics_last_error( $started ) : null;
			$fail = array( 'failed' => $ds, 'error' => sn_analytics_v2_failure_reason( $err ) );
			break;
		}
		$read[] = $rows;
	}
	// A sampled count somewhere: read who was sampled in the two pageview
	// datasets, so an identical sample can be proven visitor by visitor.
	$detail  = null;
	$cap     = null;
	$sampled = static fn( $rows ) => array() !== array_filter( (array) $rows, static fn( $x ) => isset( $x['r'] ) && (int) round( (float) $x['r'] ) !== (int) round( (float) ( $x['n'] ?? 0 ) ) );
	if ( array() === $fail && ( $sampled( $read[0] ?? array() ) || $sampled( $read[1] ?? array() ) ) && function_exists( 'sn_analytics_query' ) ) {
		$detail = array(
			'legacy'    => sn_analytics_query( sn_analytics_v2_sampled_rows_sql( SN_ANALYTICS_DATASET, $days ) ),
			'pageviews' => sn_analytics_query( sn_analytics_v2_sampled_rows_sql( SN_ANALYTICS_DATASET_PV_V2, $days ) ),
		);
		$cap = function_exists( 'sn_analytics_overcap_vdays' ) ? (array) sn_analytics_overcap_vdays() : null; // cached an hour.
		// The human figures from each side, only under a complete over-cap list:
		// without it the human rule cannot be applied as every figure applies it.
		if ( is_array( $cap ) && ! empty( $cap['ok'] ) && empty( $cap['truncated'] ) ) {
			$hashes  = (array) ( $cap['hashes'] ?? array() );
			$figures = array(
				'legacy'    => sn_analytics_query( sn_analytics_v2_figures_sql( SN_ANALYTICS_DATASET, $days, $hashes ) ),
				'pageviews' => sn_analytics_query( sn_analytics_v2_figures_sql( SN_ANALYTICS_DATASET_PV_V2, $days, $hashes ) ),
			);
		}
	}
	return sn_analytics_v2_compare( $read[0] ?? null, $read[1] ?? null, $read[2] ?? null, $first_full_day, $detail, $cap, $figures ?? null )
		+ $fail + array( 'first_full_day' => (string) $first_full_day, 'datasets' => $sets );
}

/**
 * AE SQL: the sampled rows of one dataset per UTC day, event and visitor-day:
 * stored rows and what they stand for. PURE. One row past the cap says the
 * list was cut, and a cut list proves no identical sample.
 *
 * @param string $dataset sn_pageviews or sn_pageviews_v2.
 * @param int    $days    Days back, today included (1..14).
 * @return string
 */
function sn_analytics_v2_sampled_rows_sql( $dataset, $days ) {
	$dataset = in_array( $dataset, array( SN_ANALYTICS_DATASET, SN_ANALYTICS_DATASET_PV_V2 ), true ) ? $dataset : SN_ANALYTICS_DATASET;
	$days    = max( 1, min( 14, (int) $days ) );
	// `human`: whether this visitor-day's rows of this event are ones the human
	// reads count (the read-time rule, before the over-cap list).
	$net = function_exists( 'sn_analytics_network_human_sql' ) ? sn_analytics_network_human_sql() : '1';
	return 'SELECT ' . "formatDateTime(toStartOfDay(timestamp), '%Y-%m-%d') AS day, blob1 AS ev, " . SN_AE_VID . " AS vid, sum(_sample_interval) AS n, count() AS r, max(if(blob7 != 'bot' AND ({$net}), 1, 0)) AS human"
		. ' FROM ' . $dataset
		. " WHERE timestamp >= toStartOfDay(now() - INTERVAL '" . ( $days - 1 ) . "' DAY) AND _sample_interval > 1"
		. ' GROUP BY day, ev, vid LIMIT ' . ( SN_ANALYTICS_V2_SAMPLED_ROWS_MAX + 1 );
}

/**
 * AE SQL: the visitor-days whose rows Analytics Engine sampled, per UTC day,
 * in one dataset. PURE. Analytics Engine samples per index value (index1, the
 * visitor-day hash) and only at high volume, so a sampled day should trace to
 * a few heavy visitor-days. `stored_bot` says whether the worker classed any
 * of the visitor's rows as a bot.
 *
 * @param string $dataset One of the three dataset names.
 * @param int    $days    Days back, today included (1..14).
 * @return string
 */
function sn_analytics_v2_sampled_sql( $dataset, $days ) {
	$dataset = in_array( $dataset, array( SN_ANALYTICS_DATASET, SN_ANALYTICS_DATASET_PV_V2, SN_ANALYTICS_DATASET_EVENTS_V2 ), true ) ? $dataset : SN_ANALYTICS_DATASET;
	$days    = max( 1, min( 14, (int) $days ) );
	// `human` uses the read-time rule every human figure uses (not a stored bot,
	// and the network rule); the over-cap list is applied in PHP. One row past
	// the cap says the list was cut short.
	$net = function_exists( 'sn_analytics_network_human_sql' ) ? sn_analytics_network_human_sql() : '1';
	return 'SELECT ' . "formatDateTime(toStartOfDay(timestamp), '%Y-%m-%d') AS day, " . SN_AE_VID . " AS vid, sum(_sample_interval) AS n, count() AS r, max(if(blob7 = 'bot', 1, 0)) AS stored_bot, max(if(blob7 != 'bot' AND ({$net}), 1, 0)) AS human"
		. ' FROM ' . $dataset
		. " WHERE timestamp >= toStartOfDay(now() - INTERVAL '" . ( $days - 1 ) . "' DAY) AND _sample_interval > 1"
		. ' GROUP BY day, vid LIMIT ' . ( SN_ANALYTICS_V2_SAMPLED_MAX + 1 );
}

/**
 * Who was sampled: one row per dataset, day and visitor-day, with whether the
 * visitor-day holds rows the human reads count (the read-time rule) and
 * whether it is over the page-view cap. PURE given its inputs.
 *
 * `conclusive` is false when a read failed, a list was cut at its cap, or the
 * over-cap list could not be read: `counted_human` is then null (a cut list
 * could miss humans, a missing cap list could count over-cap visitors as
 * human, so it is neither a floor nor a ceiling). Even when conclusive, this is a separate query: Analytics Engine
 * picks a read resolution per query, so it shows the rows as THIS read saw
 * them, which is the stored (write-time) sampling when it reads at full
 * resolution.
 *
 * @param array<string,array|null> $by_dataset Rows of sn_analytics_v2_sampled_sql() keyed by dataset; null when that read failed.
 * @param array                    $over_cap   sn_analytics_overcap_vdays() result {hashes, ok, truncated}.
 * @return array{read:bool,conclusive:bool,rows:array<int,array<string,mixed>>,counted_human:int|null,truncated:bool,over_cap_ok:bool}
 */
function sn_analytics_v2_sampled_visitors( array $by_dataset, array $over_cap ) {
	$cap   = array_flip( array_map( 'strtolower', (array) ( $over_cap['hashes'] ?? array() ) ) );
	$cap_ok = ! empty( $over_cap['ok'] ) && empty( $over_cap['truncated'] );
	$out   = array();
	$read  = true;
	$trunc = false;
	foreach ( $by_dataset as $ds => $rows ) {
		if ( ! is_array( $rows ) ) {
			$read = false;
			continue;
		}
		$trunc = $trunc || count( $rows ) > SN_ANALYTICS_V2_SAMPLED_MAX;
		foreach ( array_slice( $rows, 0, SN_ANALYTICS_V2_SAMPLED_MAX ) as $r ) {
			$vid   = strtolower( (string) ( $r['vid'] ?? '' ) );
			$out[] = array(
				'dataset'    => (string) $ds,
				'day'        => (string) ( $r['day'] ?? '' ),
				'vid'        => $vid,
				'rows'       => (int) round( (float) ( $r['r'] ?? 0 ) ),
				'stands_for' => (int) round( (float) ( $r['n'] ?? 0 ) ),
				'stored_bot' => (int) ( $r['stored_bot'] ?? 0 ) > 0,
				'human'      => (int) ( $r['human'] ?? 0 ) > 0,
				'over_cap'   => isset( $cap[ $vid ] ),
			);
		}
	}
	// The question the check needs answered: did traffic the human reads COUNT get sampled?
	$human = count( array_filter( $out, static fn( $x ) => $x['human'] && ! $x['over_cap'] ) );
	$conclusive = $read && ! $trunc && $cap_ok;
	return array(
		'read'          => $read,
		'conclusive'    => $conclusive,
		'truncated'     => $trunc,
		'over_cap_ok'   => $cap_ok,
		'rows'          => $out,
		// A cut list can miss humans (too low); a missing cap list can count
		// over-cap visitors as human (too high). Neither is a bound: unknown.
		'counted_human' => $conclusive ? $human : null,
	);
}

function snt_ability_analytics_dual_write( $input = array() ) {
	$days = isset( $input['days'] ) ? (int) $input['days'] : 4;
	$stored = function_exists( 'get_option' ) && defined( 'SN_ANALYTICS_V2_VERIFIED_OPT' ) ? get_option( SN_ANALYTICS_V2_VERIFIED_OPT, null ) : null;
	// `verdict` is what the reads follow: the daily check's stored answer, not this live one.
	$days   = max( 1, min( 14, $days ) );
	$out    = sn_analytics_v2_check( $days ) + array( 'verdict' => is_array( $stored ) ? $stored : (object) array() );
	// Diagnostic (2026-10-05): every day so far reads `sampled`, at a volume
	// Analytics Engine documents as never sampled. Name the sampled
	// visitor-days, three more reads, on demand only (never the daily check).
	if ( array() !== array_filter( (array) ( $out['days'] ?? array() ), static fn( $d ) => ! empty( $d['sampled'] ) ) ) {
		// The over-cap list first (it may query too), then the three reads, stopping
		// at the first failure so its dataset and reason survive, as the check does.
		$list = function_exists( 'sn_analytics_overcap_vdays' ) ? (array) sn_analytics_overcap_vdays() : array();
		$by      = array();
		$fail    = array();
		$started = time();
		foreach ( array( SN_ANALYTICS_DATASET, SN_ANALYTICS_DATASET_PV_V2, SN_ANALYTICS_DATASET_EVENTS_V2 ) as $ds ) {
			$rows = function_exists( 'sn_analytics_query' ) ? sn_analytics_query( sn_analytics_v2_sampled_sql( $ds, $days ) ) : null;
			$by[ $ds ] = $rows;
			if ( ! is_array( $rows ) ) {
				$err  = function_exists( 'sn_analytics_last_error' ) ? sn_analytics_last_error( $started ) : null;
				$fail = array( 'failed' => $ds, 'error' => sn_analytics_v2_failure_reason( $err ) );
				break;
			}
		}
		$out['sampled_visitors'] = sn_analytics_v2_sampled_visitors( $by, $list ) + $fail;
	}
	// The stored sampled-day record (no live read): per site day and event, stored rows vs what they stand for.
	if ( function_exists( 'sn_analytics_sampled_report' ) ) {
		$out['sampled_days'] = sn_analytics_sampled_report( (array) get_option( SN_ANALYTICS_SAMPLED_OPT, array() ), (array) get_option( SN_ANALYTICS_SAMPLED_RUN_OPT, array() ) );
	}
	return $out;
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/analytics-dual-write', array(
		'label'               => 'Analytics: do the new datasets hold what the old one holds?',
		'description'         => 'From 1.24.0 through 1.28.0 the analytics worker wrote every beacon to the legacy dataset and to two second-generation datasets; 2.0.0 stopped the legacy write. After that stop the stored `verdict` is frozen and final, and every later day reads here as a mismatch that moves nothing. This counts rows per UTC day in all three (three live Analytics Engine requests) and compares them: every legacy row except property rows (`cp`) against sn_pageviews_v2, and custom events with their property rows against sn_events_v2 (the base row of a custom event is in both, by design, since worker 1.25.0). `state` per day: `partial` before `first_full_day` (the dual write began mid-day; a shortfall there is expected), then `match` or `mismatch`. `with_pid` is how many new rows carry a pageview ID (theme 15.3.0 and later). `read: false` means a request failed and nothing was compared (`failed` names the dataset, `error` the reason); it is NOT a mismatch. The comparison is event by event; `differs` names the events whose exact counts disagree. `sampled` means Analytics Engine sampled some events that day (`sampled_events`), read off each dataset directly, so an empty legacy side no longer hides it; `sampled_rows` lists per sampled event the stored rows of each dataset and what they stand for (e.g. `pv: pageviews 20 stored for 31`): those are estimates, and an event type both pageview datasets sampled identically (the same sampled visitor-days with the same stored rows and weights, read visitor by visitor) counts as exact and is listed in `identical_sample`; a day with any event sampled DIFFERENTLY is `sampled`, never `match`, unless the difference lies only in visitor-days no human figure counts (no human row for that event, or over the page-view cap, with a complete over-cap list): then the event is listed in `human_sample`, those visitor-days in `set_aside`; an event that stays sampled says why in `sampled_why` (no over-cap list, sampled on one side only, nothing to set aside, the counted visitor-days that differ, or the totals left after setting aside), and what is left must be identical visitor by visitor and in its totals (owner rule 2026-10-07; the bot and suspect figures for that event are then estimates that may differ); since owner rule 2026-10-07 two things are accepted besides: an event other than pageviews whose sides differ by at most 2 rows (and 2 visitors), counted or estimated, is listed in `allowed`, not `differs`; and a sampled day whose human views and visits, read from each pageview dataset under the human rule, agree within 1% or 2 (whichever is larger) is a `match`, with both readings in `figures` (null when not read; they are read only with a complete over-cap list); on such a day `sampled_visitors` names the sampled visitor-days per dataset (rows stored vs rows they stand for), whether each holds rows the human reads count (the read-time rule) and whether it is over the page-view cap, and `counted_human`. `conclusive: false` (a failed or cut-short read, or no over-cap list) makes `counted_human` null: unknown, neither a floor nor a ceiling. It is a separate query: Analytics Engine picks a read resolution per query, so it shows the rows as this read saw them. `verdict` is the stored answer of the daily check ({ok, day, at, why}; empty until it has run): while `ok` is true, every read whose window starts on or after `first_full_day` uses the new datasets, and a mismatch sends them all back to the old one. `sampled_days` is the stored per-site-day record of what Analytics Engine sampled (see its schema). Read-only.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_analytics_dual_write',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array( 'days' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 14, 'default' => 4, 'description' => 'UTC days back, today included.' ) ), 'additionalProperties' => false ),
		'output_schema'       => array( 'type' => 'object', 'properties' => array( 'ok' => array( 'type' => 'boolean' ), 'read' => array( 'type' => 'boolean' ), 'days' => array( 'type' => 'array' ), 'mismatched' => array( 'type' => 'integer' ), 'first_full_day' => array( 'type' => 'string' ), 'datasets' => array( 'type' => 'array' ), 'failed' => array( 'type' => 'string' ), 'error' => array( 'type' => 'string' ), 'verdict' => array( 'type' => 'object' ), 'sampled_visitors' => array( 'type' => 'object' ), 'sampled_days' => array( 'type' => 'object', 'description' => 'The stored sampled-day record, kept by the nightly rollup for the last 90 site days and never pruned: {onset, days:[{day, estimated, events:{ev:{sampled, stored, stands_for, human:{sampled, stored, stands_for}}}}]}. `stored` is the rows Analytics Engine kept, `stands_for` the events they stand for; `estimated` means a counted-human row that day was sampled, and `onset` is the earliest such day, as a 90-day read saw it. `last_run` is {at, outcome} of the nightly run (wrote, wrote_unfolded, overcap_failed, read_failed, truncated, never_ran): an empty record is evidence of nothing unless a run wrote. Reports label those days estimated (sampled); no number is changed.' ) ) ),
		'meta'                => array( 'show_in_rest' => true, 'mcp' => array( 'public' => true, 'type' => 'tool' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => true ) ),
	) );
} );
