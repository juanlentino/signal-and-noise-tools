<?php
/**
 * Signal & Noise Tools: the rows of one rollup write, split into statements
 * and stored.
 *
 * Eight rollup writers store their rows with sn_rollup_write(). Their tables have
 * WordPress's default collation, which ignores letter case, accents and trailing
 * spaces, so seven of them first add up the rows that are one key, with
 * sn_rollup_chunks(). The eighth, the buckets, sends its rows as they come.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/rollup-cap.php'; // how many names one stored day keeps.

/**
 * A text as the key of a row compares it: without accents, letter case and
 * trailing spaces.
 *
 * @param string $text The text.
 * @return string
 */
function sn_rollup_fold( $text ) {
	// The collation keeps these letters and signs apart from what remove_accents() writes for them: they stay, and the text around them is folded.
	$around = '/[^£€ßÞþıĸŉŊŋŦŧƏǝɑ]+/u';
	$plain  = static fn( $m ) => preg_match( '/[^\x00-\x7F]/', $m[0] ) ? remove_accents( $m[0], 'en_US' ) : $m[0]; // ASCII has no accents.
	return rtrim( strtolower( preg_replace_callback( $around, $plain, $text ) ?? $text ), ' ' );
}

/**
 * Split the rows of one write into statements of 100 places, and add up the
 * rows that are one key.
 *
 * Rows are one key when sn_rollup_fold() reads their key columns as the same
 * text. The first row of a key keeps its place and its text; in the path column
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
	$sum = array();
	$out = array();
	foreach ( $rows as $i => $r ) {
		$k = serialize( array_map( 'sn_rollup_fold', array_intersect_key( $r, $key ) ) );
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

/**
 * Store the rows of one write, a statement at a time: INSERT, and where the table
 * has the key already, each number of the row replaces the stored one.
 *
 * A float is bound as text with a dot, two decimals for an average and four for a
 * sum. A null is a literal NULL: never measured is not a zero. A statement that
 * fails is logged and marked for a day replace to roll back, and the ones after it
 * are still sent.
 *
 * @param string  $table  The table, without the prefix.
 * @param array[] $chunks The rows of each statement: column => value, in one order. Texts are strings, the rest are numbers or null.
 * @return int The rows of the statements that were stored.
 */
function sn_rollup_write( $table, array $chunks ) {
	global $wpdb;
	$table   = $wpdb->prefix . $table;
	$written = 0;

	foreach ( $chunks as $chunk ) {
		$tuples = array();
		$values = array();
		foreach ( $chunk as $r ) {
			$slots = array();
			foreach ( $r as $col => $v ) {
				$slots[] = null === $v ? 'NULL' : ( is_int( $v ) ? '%d' : '%s' );
				if ( null !== $v ) {
					$values[] = is_float( $v ) ? number_format( $v, str_ends_with( $col, '_avg' ) ? 2 : 4, '.', '' ) : $v;
				}
			}
			$tuples[] = '(' . implode( ', ', $slots ) . ')';
		}
		$first   = reset( $chunk );
		$numbers = array_keys( array_filter( $first, static fn( $v ) => ! is_string( $v ) ) );
		$sql     = "INSERT INTO {$table} (" . implode( ', ', array_keys( $first ) ) . ') VALUES ' . implode( ', ', $tuples )
			. ' ON DUPLICATE KEY UPDATE ' . implode( ', ', array_map( static fn( $col ) => "{$col}=VALUES({$col})", $numbers ) );

		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL -- $sql is an INSERT ... VALUES template with a generated %s/%d placeholder group per row; $table is $wpdb->prefix + a plugin constant, the columns are the writers' own array keys, and every value is bound via prepare().
		if ( false !== $wpdb->query( $wpdb->prepare( $sql, $values ) ) ) {
			$written += count( $chunk );
			continue;
		}
		if ( function_exists( 'sn_analytics_rollup_chunk_failed' ) ) {
			sn_analytics_rollup_chunk_failed( true ); // any failed chunk rolls back a day replace.
		}
		// A rejected chunk is a lost day of data; say so where the operator can see it (#1207).
		error_log( sprintf( '[signal-and-noise-tools] %s upsert: a %d-row chunk failed: %s', $table, count( $chunk ), (string) $wpdb->last_error ) );
	}

	return $written;
}
