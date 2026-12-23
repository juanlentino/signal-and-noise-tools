<?php
/**
 * Signal & Noise Tools: the rows of one rollup write, split into statements.
 *
 * The rollup tables have WordPress's default collation, which ignores letter
 * case, accents and trailing spaces. The seven rollup writers add up the rows
 * that are one key here, before the INSERT.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Split the rows of one write into statements of 100 places, and add up the
 * rows that are one key.
 *
 * Rows are one key when their key columns are the same text without accents,
 * letter case and trailing spaces, as remove_accents() and strtolower() fold
 * them. The first row of a key keeps its place and its text; in the path column
 * a spelling in lower-case ASCII, the way WordPress writes an address, names the
 * row. Counts add, an average is weighted by views, and a null part keeps the
 * sum null: never measured is not a zero. Every row stays in the statement its
 * place puts it in; a key with rows in several statements has its sum in each,
 * so any one of them stores it.
 *
 * @param array    $rows A list of rows: texts are strings, the rest are numbers or null.
 * @param string[] $key  The columns of the table's UNIQUE key.
 * @return array[] The rows of each statement.
 */
function sn_rollup_chunks( array $rows, array $key ) {
	$key = array_flip( $key );
	// The collation keeps these letters and signs apart from what remove_accents() writes for them: they stay, and the text around them is folded.
	$around = '/[^£€ßÞþıĸŉŊŋŦŧƏǝɑ]+/u';
	$plain  = static fn( $m ) => preg_match( '/[^\x00-\x7F]/', $m[0] ) ? remove_accents( $m[0], 'en_US' ) : $m[0]; // ASCII has no accents.
	$fold   = static fn( $text ) => rtrim( strtolower( preg_replace_callback( $around, $plain, $text ) ?? $text ), ' ' );
	$sum    = array();
	$out    = array();
	foreach ( $rows as $i => $r ) {
		$k = serialize( array_map( $fold, array_intersect_key( $r, $key ) ) );
		$o = $sum[ $k ] ?? null;

		$out[ intdiv( $i, 100 ) ][ $k ] = &$sum[ $k ]; // by reference: the rows after this one still add to it.
		if ( null === $o ) {
			$sum[ $k ] = $r;
			continue;
		}
		foreach ( $r as $col => $v ) {
			if ( 'path' === $col && 1 === preg_match( '/^[!-@\[-~]+$/D', $v ) ) {
				$sum[ $k ][ $col ] = $v;
			} elseif ( str_ends_with( $col, '_avg' ) ) {
				$views             = $o['views'] + $r['views'];
				$sum[ $k ][ $col ] = $views ? ( $o[ $col ] * $o['views'] + $v * $r['views'] ) / $views : $o[ $col ];
			} elseif ( ! is_string( $v ) ) {
				$sum[ $k ][ $col ] = isset( $o[ $col ], $v ) ? $o[ $col ] + $v : null;
			}
		}
	}
	return $out;
}
