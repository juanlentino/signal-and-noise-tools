<?php
/**
 * Signal & Noise Tools: what a rollup write may store of an answer that was cut.
 *
 * An answer that reached its row limit left out rows of its oldest day. These two
 * say which day that is, and which of its rows sn_rollup_cap() may store.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The rows a cut answer may store. On the day of the cut a name with a row of its
 * own gets its new figures. A new name gets a row while its count has fewer than
 * SN_ROLLUP_DAY_CAP of them, in the order of sn_rollup_rank(); one that always
 * stays gets a row on a full day too. A count with its SN_ROLLUP_OTHER row takes
 * no new name: every name without a row there is added up in it. When the stored
 * names cannot be read, nothing of that day is written.
 *
 * @param array    $rows  As sn_rollup_chunks() keys them.
 * @param string[] $group As in sn_rollup_cap(), and so are the ones below.
 * @param string[] $name  The columns that hold the name.
 * @param string[] $key   The columns of the table's UNIQUE key.
 * @param string   $table The table, without the prefix.
 * @param string   $cut   The day.
 * @return array
 */
function sn_rollup_cut_rows( array $rows, array $group, array $name, array $key, $table, $cut ) {
	global $wpdb;
	$of_day = array_filter( $rows, static fn( $r ) => $cut === $r['day'] );
	if ( ! $of_day ) {
		return $rows;
	}
	$columns = array_keys( array_intersect_key( reset( $of_day ), array_flip( array_merge( $group, $name, $key ) ) ) ); // in the rows' order, as their keys are.
	// phpcs:ignore WordPress.DB.PreparedSQL -- the table is prefix + a plugin constant, the columns are the writers' own array keys, and the day is bound.
	$stored = $wpdb->get_results( $wpdb->prepare( 'SELECT ' . implode( ', ', $columns ) . " FROM {$wpdb->prefix}{$table} WHERE day = %s", $cut ), ARRAY_A );
	if ( ! is_array( $stored ) || '' !== (string) $wpdb->last_error ) {
		return array_diff_key( $rows, $of_day );
	}
	$named = array_replace( array(), ...sn_rollup_chunks( $stored, $key ) );
	$taken = array(); // the stored names of each count; INF where the rest is added up.
	foreach ( $named as $r ) {
		$rest            = array( SN_ROLLUP_OTHER ) === array_values( array_unique( array_intersect_key( $r, array_flip( $name ) ) ) );
		$count           = sn_rollup_count( $r, $group );
		$taken[ $count ] = ( $taken[ $count ] ?? 0 ) + ( $rest ? INF : 1 );
	}
	$rank = array_map( static fn( $r ) => sn_rollup_rank( $r, $name ), array_diff_key( $of_day, $named ) );
	arsort( $rank ); // names of one rank stay in the answer's order.
	foreach ( $rank as $k => $of ) {
		$count = sn_rollup_count( $rows[ $k ], $group );
		$has   = $taken[ $count ] ?? 0;
		if ( INF === $has || ( $has >= SN_ROLLUP_DAY_CAP && 2 !== $of[0] ) ) {
			unset( $rows[ $k ] );
			continue;
		}
		$taken[ $count ] = $has + 1;
	}
	return $rows;
}

/**
 * The day the last answer was cut at, or '' for a whole answer. The answers come
 * newest day first, so only their oldest day can lack rows; the days after it are
 * whole. Ask right after the read: the next one gives a new verdict.
 *
 * @param array $rows The answer.
 * @return string Y-m-d; past every day when a cut answer names none.
 */
function sn_rollup_cut_day( array $rows ) {
	if ( ! function_exists( 'sn_analytics_last_result_truncated' ) || ! sn_analytics_last_result_truncated() ) {
		return '';
	}
	$days = array_column( $rows, 'day' );
	return $days ? (string) min( $days ) : '9999-12-31';
}
