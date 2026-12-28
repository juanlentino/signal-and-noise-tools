<?php
/**
 * Signal & Noise Tools: the paths of the 5xx reading, as an agent reads them.
 *
 * The path of a request is written by whoever made it. The abilities that
 * answer an agent with the week's 5xx (edge-errors-summary, its remote twin and
 * cloudflare-status) pass the reading through here: a page, a coded link and a
 * file in WordPress's own folders keep their name, every other path is printed
 * by snt_unmatched_clean_path(), which leaves plain words, and rows that come to
 * one path are added together. The alerts watch prints the path of an alert the
 * same way. The admin screens and the alert mail read the stored rows.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/login-door-mask.php';
require_once __DIR__ . '/unmatched-paths-clean.php';

/**
 * A stored path, or a stored value that ends in one ("<edge> <cache> <path>").
 * The path is "*" when the request asked about the server and not about a page.
 *
 * As stored: the site's content, by the rule of the path rows, and a file that
 * exists in one of WordPress's own folders. The site's other routes (the REST
 * API, feeds, sitemaps, well-known files) are mostly plain words, which the
 * cleaner leaves but for their capitals; where only the final slash would go, it
 * stays. The mask of the sign-in address stays too.
 *
 * @param string $value Stored value.
 * @return string
 */
function snt_edge_agent_path( $value ) {
	$value = (string) $value;
	$head  = preg_match( '#^\d+ \S+ (?=/|\*\z)#', $value, $m ) ? $m[0] : '';
	$path  = substr( $value, strlen( $head ) );
	if ( sn_path_is_served( sn_analytics_canonical_path( $path ), snt_arows_real_paths() )
		|| ( preg_match( '#^/wp-(content|includes|admin)/#', $path ) && ! str_contains( $path, '..' ) && is_file( ABSPATH . $path ) ) ) {
		return $value;
	}
	$clean = implode( SN_DOOR_MASK, array_map( static fn( $part ) => rtrim( snt_unmatched_clean_path( $part ), '/' ), explode( SN_DOOR_MASK, $path ) ) ) ?: '/';
	return $head . ( "$clean/" === $path ? $path : $clean );
}

/**
 * Rows with each path as above. Rows that then differ only in their counts are
 * added together: most first, and rows that carry a time stay newest first.
 *
 * @param array $rows Rows with a `path`, or with a `value` that ends in one.
 * @return array
 */
function snt_edge_agent_rows( array $rows ) {
	$counts = array( 'requests' => 0, 'bytes' => 0 );
	$out    = array();
	foreach ( $rows as $r ) {
		$field       = isset( $r['path'] ) ? 'path' : 'value';
		$r[ $field ] = snt_edge_agent_path( $r[ $field ] );
		$key         = implode( "\n", array_diff_key( $r, $counts ) );
		foreach ( array_intersect_key( $out[ $key ] ?? array(), $counts ) as $k => $n ) {
			$r[ $k ] += $n;
		}
		$out[ $key ] = $r;
	}
	usort( $out, static fn( $a, $b ) => isset( $a['at'] ) ? 0 : $b['requests'] <=> $a['requests'] );
	return $out;
}

/**
 * The reading with the paths of all its lists as above. The reader has cut the
 * lists already (ten paths, five a day, a hundred times), so what is added
 * together here is what it kept. Every other field is as the reader gives it.
 *
 * @param array $r sn_edge_errors_reading().
 * @return array
 */
function snt_edge_errors_for_agents( array $r ) {
	foreach ( array( 'paths', 'paths_by_status' ) as $list ) {
		$r[ $list ] = snt_edge_agent_rows( $r[ $list ] );
	}
	foreach ( array( 'probes' => 'paths', 'when' => 'rows' ) as $field => $list ) {
		if ( isset( $r[ $field ][ $list ] ) ) {
			$r[ $field ][ $list ] = snt_edge_agent_rows( $r[ $field ][ $list ] );
		}
	}
	foreach ( $r['paths_by_day'] ?? array() as $i => $day ) {
		if ( isset( $day['paths'] ) ) { // null is a day stored without its askers.
			$r['paths_by_day'][ $i ]['paths'] = snt_edge_agent_rows( $day['paths'] );
		}
	}
	return $r;
}
