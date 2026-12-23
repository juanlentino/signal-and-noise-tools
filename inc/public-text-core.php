<?php
/**
 * Signal & Noise Tools: two places where core itself reads a post's stored text.
 *
 * Search matches a word in the stored body, and the Footnotes block prints a
 * list kept beside it. Here both follow inc/public-text.php: a reader's search
 * finds what the pages hold, and a footnote is printed when its mark is.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-text.php';

/**
 * A reader's search does not match the body of a post with a password, nor of
 * one that holds a Scheduled block or core's visibility setting: SQL cannot tell
 * which of its blocks are on the page. The latter is found by its title, its
 * excerpt and the notes index, which is built from the text on the page
 * (inc/ml-artifacts.php). The setting for screen sizes does not count: core
 * stores it as an object, and a block that has it is on the page. Only the
 * column is rewritten: what stands between quotes is what the reader typed.
 *
 * @param string $sql Core's WHERE or ORDER BY for a search.
 * @return string
 */
function sn_search_visible_body( $sql ) {
	if ( current_user_can( 'edit_others_posts' ) ) {
		return $sql;
	}
	$posts = $GLOBALS['wpdb']->posts;
	$body  = $posts . '.post_content';
	return (string) preg_replace(
		'/\'(?:[^\'\\\\]++|\\\\.)*+\'(*SKIP)(*FAIL)|' . preg_quote( $body, '/' ) . '/s',
		"(CASE WHEN {$posts}.post_password <> '' OR {$body} LIKE '%signal-noise/scheduled%' OR REPLACE( {$body}, '\"blockVisibility\":{', '' ) LIKE '%blockVisibility%' THEN '' ELSE {$body} END)",
		(string) $sql
	);
}
add_filter( 'posts_search', 'sn_search_visible_body' );
add_filter( 'posts_search_orderby', 'sn_search_visible_body' );

/**
 * While core prints the Footnotes block, its list holds the footnotes whose
 * mark is on the page, and core numbers those. Read anywhere else, the list is
 * as stored.
 *
 * @param mixed  $value   Null, or what another filter answered.
 * @param int    $post_id
 * @param string $key     Meta key.
 * @return mixed
 */
function sn_footnotes_on_the_page( $value, $post_id, $key ) {
	if ( 'footnotes' !== $key || 'core/footnotes' !== ( WP_Block_Supports::$block_to_render['blockName'] ?? '' ) ) {
		return $value;
	}
	$body = (string) get_post_field( 'post_content', $post_id, 'raw' );
	$seen = sn_scheduled_visible_content( $body );
	$list = $seen === $body ? null : json_decode( (string) ( get_post_meta( $post_id )['footnotes'][0] ?? '' ), true );
	if ( ! is_array( $list ) ) {
		return $value;
	}
	return array( wp_json_encode( array_values( array_filter( $list, static fn( $note ) => str_contains( $seen, (string) ( $note['id'] ?? '' ) ) ) ) ) );
}
add_filter( 'get_post_metadata', 'sn_footnotes_on_the_page', 10, 3 );
