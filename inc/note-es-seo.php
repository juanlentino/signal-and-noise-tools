<?php
/**
 * Signal & Noise Tools: what search engines, feeds and core's REST search are
 * told about a Spanish note, and about a Spanish Page that the engine
 * translated. Until the owner marks it as read it asks to stay out of the
 * index, and neither it nor its English original names the other in hreflang.
 * A pillar (`_sn_pillar` on the English Page), /provenance/ and the pages below
 * it are open from the day they are published.
 * The Article, the title and Open Graph are built where every note's are
 * (inc/seo-*.php).
 *
 * Loaded by inc/note-es.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/indexable.php'; // The one rule of what search engines may list.

/**
 * Has the owner marked this Spanish note as read?
 *
 * @param int $es_id Spanish note id.
 * @return bool
 */
function sn_note_es_is_read( int $es_id ): bool {
	return '1' === (string) get_post_meta( $es_id, SN_NOTE_ES_READ_META, true );
}

/** Is it a Spanish note, or a Page that the engine wrote? */
function sn_note_es_is_ours( int $es_id ): bool {
	return SN_NOTE_ES_TYPE === get_post_type( $es_id ) || ( 'page' === get_post_type( $es_id ) && sn_lang_page_is_made( $es_id ) );
}

/**
 * Does this wait for the owner to read it? A Spanish note, or a Spanish Page
 * that the engine translated, without the mark. A Page the owner wrote, one
 * whose words are in the code, a pillar and a page of the research never wait.
 * Every public list asks here, with any theme.
 *
 * @param int $id Post id.
 * @return bool
 */
function sn_note_es_is_unread( int $id ): bool {
	if ( ! sn_note_es_is_ours( $id ) || sn_note_es_is_read( $id ) ) {
		return false;
	}
	$en = 'page' === get_post_type( $id ) ? sn_lang_en_counterpart( $id ) : 0;
	return ! $en || ( '1' !== (string) get_post_meta( $en, '_sn_pillar', true ) && 0 !== strpos( get_page_uri( $en ) . '/', 'provenance/' ) );
}

/**
 * Is this the page of one of those? The meta tag and the header below both ask
 * here, so they always agree.
 *
 * @return bool
 */
function sn_note_es_is_unread_page(): bool {
	return is_singular( array( SN_NOTE_ES_TYPE, 'page' ) ) && sn_note_es_is_unread( get_queried_object_id() );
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
 * sn_lang_hreflang_pair: no pair while its Spanish side is not read or either
 * side stays out of search, nor for a tag with few notes read in Spanish. The
 * switch asks sn_lang_pair_urls() and does not wait.
 *
 * @param array $pair Both addresses, or [].
 * @return array
 */
function sn_note_es_hreflang_pair( $pair ) {
	if ( $pair && is_tag() ) {
		return ! is_paged() && sn_lang_tag_is_ready( get_queried_object() ) ? $pair : array();
	}
	if ( ! $pair || ! ( is_singular() || is_home() ) ) {
		return $pair;
	}
	$id    = get_queried_object_id();
	$en    = sn_lang_en_counterpart( $id );
	$other = $en ? $en : sn_note_es_any( $id );
	return sn_post_is_indexable( $id ) && sn_post_is_indexable( $other ) ? $pair : array();
}
add_filter( 'sn_lang_hreflang_pair', 'sn_note_es_hreflang_pair' );

/**
 * pre_get_posts: a feed address that names the type gets an empty feed, but for
 * /notas/feed/ (bilingual-feed.php). The site's feeds carry the English notes.
 *
 * @param WP_Query $query The query.
 */
function sn_note_es_no_feed( $query ) {
	if ( $query->is_feed() && ! sn_lang_is_feed() && in_array( SN_NOTE_ES_TYPE, (array) $query->get( 'post_type' ), true ) ) {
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
