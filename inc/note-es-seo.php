<?php
/**
 * Signal & Noise Tools: what search engines, feeds and core's REST search are
 * told about a Spanish note. Until the owner marks it as read it asks to stay
 * out of the index, and neither it nor its English note names the other in
 * hreflang. The Article, the title and Open Graph are built where every note's
 * are (inc/seo-*.php).
 *
 * Loaded by inc/note-es.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Has the owner marked this Spanish note as read?
 *
 * @param int $es_id Spanish note id.
 * @return bool
 */
function sn_note_es_is_read( int $es_id ): bool {
	return '1' === (string) get_post_meta( $es_id, SN_NOTE_ES_READ_META, true );
}

/**
 * Is this the page of a Spanish note not yet read? The meta tag and the header
 * below both ask here, so they always agree.
 *
 * @return bool
 */
function sn_note_es_is_unread_page(): bool {
	return is_singular( SN_NOTE_ES_TYPE ) && ! sn_note_es_is_read( get_queried_object_id() );
}

/**
 * sn_seo_robots_directives: noindex, follow on a Spanish note not yet read.
 *
 * @param string[] $directives The directives so far.
 * @return string[]
 */
function sn_note_es_robots( $directives ) {
	return sn_note_es_is_unread_page() ? array_merge( (array) $directives, array( 'noindex', 'follow' ) ) : $directives;
}
add_filter( 'sn_seo_robots_directives', 'sn_note_es_robots' );

/**
 * wp_headers: the same as a header, which the note's Markdown copy keeps (it
 * carries the page's headers, not its meta tag). Core applies this after the
 * query, so is_singular() is answered.
 *
 * @param array $headers Response headers.
 * @return array
 */
function sn_note_es_robots_header( $headers ) {
	if ( sn_note_es_is_unread_page() ) {
		$headers['X-Robots-Tag'] = 'noindex, follow';
	}
	return $headers;
}
add_filter( 'wp_headers', 'sn_note_es_robots_header' );

/**
 * sn_lang_hreflang_pair: no pair while its Spanish note is not read. The
 * switch asks sn_lang_pair_urls() and does not wait.
 *
 * @param array $pair Both addresses, or [].
 * @return array
 */
function sn_note_es_hreflang_pair( $pair ) {
	if ( ! $pair ) {
		return $pair;
	}
	$id = get_queried_object_id();
	$es = SN_NOTE_ES_TYPE === get_post_type( $id ) ? $id : sn_note_es_for( $id );
	return $es && ! sn_note_es_is_read( $es ) ? array() : $pair;
}
add_filter( 'sn_lang_hreflang_pair', 'sn_note_es_hreflang_pair' );

/**
 * pre_get_posts: a feed address that names the type gets an empty feed. The
 * site's feeds carry the English notes.
 *
 * @param WP_Query $query The query.
 */
function sn_note_es_no_feed( $query ) {
	if ( $query->is_feed() && in_array( SN_NOTE_ES_TYPE, (array) $query->get( 'post_type' ), true ) ) {
		$query->set( 'post__in', array( 0 ) );
	}
}
add_action( 'pre_get_posts', 'sn_note_es_no_feed' );

/**
 * rest_post_search_query: a search over every type leaves the Spanish notes
 * out, as the search of the site does. Core asks each type here, whatever its
 * exclude_from_search says. A search that names this type still gets it.
 *
 * @param array                 $args    The query so far, with the types it asks for.
 * @param WP_REST_Request|array $request The request.
 * @return array
 */
function sn_note_es_rest_search( $args, $request ) {
	if ( in_array( 'any', (array) $request['subtype'], true ) ) {
		$args['post_type'] = array_values( array_diff( (array) $args['post_type'], array( SN_NOTE_ES_TYPE ) ) );
	}
	return $args;
}
add_filter( 'rest_post_search_query', 'sn_note_es_rest_search', 10, 2 );
