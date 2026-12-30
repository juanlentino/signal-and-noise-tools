<?php
/**
 * Signal & Noise Tools: how many names one stored day keeps.
 *
 * The daily tables keep a row for each path, source and campaign of a day, for
 * good. A day names at most SN_ROLLUP_DAY_CAP of them in each class or role: the
 * ones with the most views. The rest are one row under SN_ROLLUP_OTHER, so the
 * day adds up as before. That row is no address: lists of pages leave it out.
 * The day an answer was cut at has no such row (inc/rollup-cut.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rollup-cut.php'; // which rows of an answer that was cut may be stored.

const SN_ROLLUP_DAY_CAP = 500; // the widest list any reader asks for.
const SN_ROLLUP_OTHER   = '(other)';

/**
 * The rows as they were sent, with SN_ROLLUP_OTHER kept for the sum of a day: a
 * row sent with that name is stored as "(invalid)", the word the reads have for a
 * name that is not well formed. The names are compared as the keys are, and by
 * their printable ASCII signs.
 *
 * @param array    $rows The rows.
 * @param string[] $name The columns that hold the name.
 * @return array
 */
function sn_rollup_sent_names( array $rows, array $name ) {
	$renamed = array_fill_keys( $name, '(invalid)' );
	foreach ( $rows as $i => $r ) {
		foreach ( $name as $col ) {
			if ( SN_ROLLUP_OTHER !== preg_replace( '/[^!-~]+/', '', sn_rollup_fold( $r[ $col ] ) ) ) {
				continue 2;
			}
		}
		$rows[ $i ] = array_replace( $r, $renamed );
	}
	return $rows;
}

/**
 * The rows of one write, one for each key, with the names past the cap added up
 * under SN_ROLLUP_OTHER, a row for each count, last. Of rows with as many views
 * the first ones keep their names, so two runs over one day name the same ones.
 *
 * @param array    $rows  Rows with a day, views and the columns named below.
 * @param string[] $group The columns that make one count: a day, and a class or a role.
 * @param string[] $name  The columns that hold the name.
 * @param string[] $key   The columns of the table's UNIQUE key.
 * @param string   $table The table, without the prefix.
 * @param string   $cut   From sn_rollup_cut_day(). The answer left out rows of that
 *                        day, so sn_rollup_cut_rows() says which of them are stored,
 *                        and what is past the cap there is left out as well.
 * @return array
 */
function sn_rollup_cap( array $rows, array $group, array $name, array $key, $table, $cut = '' ) {
	$rows = sn_rollup_sent_names( $rows, $name );
	if ( '' === $cut && count( $rows ) <= SN_ROLLUP_DAY_CAP ) {
		return $rows; // no count is past the cap.
	}
	$rows   = array_replace( array(), ...sn_rollup_chunks( $rows, $key ) ); // a name is stored as itself or in the "(other)" row, never in both.
	$rows   = '' === $cut ? $rows : sn_rollup_cut_rows( $rows, $group, $name, $key, $table, $cut );
	$counts = array();
	$others = array();
	foreach ( $rows as $i => $r ) {
		$counts[ sn_rollup_count( $r, $group ) ][] = $i;
	}
	foreach ( $counts as $places ) {
		if ( count( $places ) <= SN_ROLLUP_DAY_CAP || $cut === $rows[ $places[0] ]['day'] ) {
			continue;
		}
		$rank = array();
		foreach ( $places as $i ) {
			$rank[ $i ] = sn_rollup_rank( $rows[ $i ], $name );
		}
		usort( $places, static fn( $a, $b ) => $rank[ $b ] <=> $rank[ $a ] );
		foreach ( array_slice( $places, SN_ROLLUP_DAY_CAP ) as $i ) {
			if ( 2 === $rank[ $i ][0] ) {
				continue;
			}
			$others[] = array_replace( $rows[ $i ], array_fill_keys( $name, SN_ROLLUP_OTHER ) );
			unset( $rows[ $i ] );
		}
	}
	return array_merge( array_values( $rows ), array_values( array_replace( array(), ...sn_rollup_chunks( $others, array_merge( $group, $name ) ) ) ) );
}

/**
 * The count a row belongs to.
 *
 * @param array    $r     The row.
 * @param string[] $group The columns that make one count.
 * @return string
 */
function sn_rollup_count( array $r, array $group ) {
	return implode( "\n", array_map( static fn( $col ) => $r[ $col ], $group ) );
}

/**
 * What the names of a count are ordered by, highest first.
 *
 * @param array    $r    The row.
 * @param string[] $name The columns that hold the name.
 * @return array{0:int,1:int} sn_rollup_name_rank(), then the views.
 */
function sn_rollup_rank( array $r, array $name ) {
	return array( sn_rollup_name_rank( $name[0], $r[ $name[0] ] ), $r['views'] );
}

/**
 * 2 for a name that always stays: a page of the site as its address is written,
 * with or without the last slash, or a word the analytics worker writes for a
 * source. 1 for a coded link, which comes before any other address. Else 0.
 *
 * @param string $column The column that holds the name.
 * @param string $name   The name.
 * @return int
 */
function sn_rollup_name_rank( $column, $name ) {
	if ( 'value' === $column ) {
		return in_array( $name, array( '(direct)', '(internal)', '(unknown)' ), true ) ? 2 : 0;
	}
	if ( 'path' !== $column ) {
		return 0;
	}
	$own = function_exists( 'snt_arows_real_paths' ) ? snt_arows_real_paths() : array();
	if ( isset( $own[ $name ] ) || ( str_ends_with( $name, '/' ) && isset( $own[ substr( $name, 0, -1 ) ] ) ) ) {
		return 2;
	}
	return function_exists( 'sn_link_code_from_path' ) && '' !== sn_link_code_from_path( $name ) ? 1 : 0;
}
