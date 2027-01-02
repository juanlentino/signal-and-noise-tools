<?php
/**
 * Signal & Noise Tools: the addresses in Spanish that are not one Page of the
 * pair: the list of tags (/notas/etiquetas/), a tag (/notas/etiqueta/x/), the
 * feed (/notas/feed/) and the page that verifies a note (/verificar/). The
 * theme draws the first two, the plugin's own documents are the other two.
 *
 * The notes in Spanish own /notas/<slug>/, and their rule goes before a Page's,
 * so one filter on the request settles every address under /notas/. No rule is
 * stored and there is nothing to flush.
 *
 * All of it waits for the theme: sn_lang_pages_ready() (bilingual-pages.php).
 * But /verificar/, once published, is the plugin's document with any theme.
 *
 * Loaded by inc/bilingual.php. See that file's header for the model.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The path asked for, without the outer slashes, or ''. */
function sn_lang_request_path(): string {
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared, and looked up by core as an address.
	return isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) wp_parse_url( (string) wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ), '/' ) : '';
}

/**
 * The addresses a note in Spanish cannot take: a Page or a route has them.
 *
 * @return string[]
 */
function sn_lang_reserved_note_slugs(): array {
	return array( 'empeza-aca', 'etiquetas', 'etiqueta', 'feed' );
}

/** The note in Spanish at /notas/<slug>/, or null. It always keeps its address. As a list, the type finds no media file of that name. */
function sn_lang_note_at( string $slug ): ?object {
	return get_page_by_path( $slug, OBJECT, array( SN_NOTE_ES_TYPE ) );
}

/**
 * Which of these addresses is being viewed: 'verify', 'tags', 'tag' or 'feed';
 * '' for any other, and for all of them while the theme cannot show them, but
 * a published /verificar/: the plugin draws that one.
 *
 * @return string
 */
function sn_lang_route(): string {
	$path  = sn_lang_request_path();
	$notas = SN_NOTE_ES_SLUG . '/';
	$route = array( 'verificar' => 'verify', $notas . 'etiquetas' => 'tags', $notas . 'feed' => 'feed' )[ $path ] ?? '';
	if ( '' === $route && preg_match( '~^' . $notas . 'etiqueta/[^/]+$~', $path ) ) {
		$route = 'tag';
	}
	if ( '' === $route || ( 'tags' === $route && sn_lang_note_at( 'etiquetas' ) ) ) {
		return '';
	}
	$page = 'verify' === $route ? get_page_by_path( $path ) : null;
	if ( $page && 'verify' !== sn_lang_effective_slug( $page ) ) {
		return ''; // A Page of the owner's own keeps its address.
	}
	return sn_lang_pages_ready() || ( $page && 'publish' === $page->post_status ) ? $route : '';
}

/**
 * request: what an address under /notas/ asks WordPress for.
 *
 * @param array $vars Query variables from the stored rules.
 * @return array
 */
function sn_lang_request( $vars ) {
	$path = sn_lang_request_path();
	if ( 0 !== strpos( $path, SN_NOTE_ES_SLUG . '/' ) || ! sn_lang_pages_ready() ) {
		return $vars;
	}
	$rest = substr( $path, strlen( SN_NOTE_ES_SLUG ) + 1 );
	if ( 'feed' === $rest ) {
		return array( 'post_type' => SN_NOTE_ES_TYPE, 'feed' => 'feed' );
	}
	if ( sn_lang_note_at( $rest ) ) {
		return $vars;
	}
	if ( preg_match( '~^etiqueta/([^/]+)$~', $rest, $tag ) ) {
		return array( 'tag' => $tag[1], 'post_type' => SN_NOTE_ES_TYPE ); // The type has no tags: the theme lists by the English notes' tags. A tag that is not there is a 404.
	}
	return get_page_by_path( $path ) ? array( 'pagename' => $path ) + array_intersect_key( $vars, array( 'preview' => 1 ) ) : $vars;
}
add_filter( 'request', 'sn_lang_request' );

/**
 * url_to_postid: core reads the stored rules here, not the filter above. A Page
 * under /notas/ is named by its number, the form core looks at first.
 *
 * @param string $url An address.
 * @return string
 */
function sn_lang_url_to_postid( $url ) {
	$path = trim( (string) wp_parse_url( (string) $url, PHP_URL_PATH ), '/' );
	$host = strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
	if ( 0 !== strpos( $path, SN_NOTE_ES_SLUG . '/' ) || ( '' !== $host && strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) ) !== $host ) || ! sn_lang_pages_ready() ) {
		return $url;
	}
	$page = sn_lang_note_at( substr( $path, strlen( SN_NOTE_ES_SLUG ) + 1 ) ) ? null : get_page_by_path( $path );
	return $page ? home_url( '/?page_id=' . $page->ID ) : $url;
}
add_filter( 'url_to_postid', 'sn_lang_url_to_postid' );

add_filter(
	'wp_unique_post_slug_is_bad_flat_slug',
	static fn( $bad, $slug, $type ) => $bad || ( SN_NOTE_ES_TYPE === $type && in_array( $slug, sn_lang_reserved_note_slugs(), true ) ),
	10,
	3
);

/** A tag's page in Spanish. */
function sn_lang_tag_url( WP_Term $tag ): string {
	return home_url( '/' . SN_NOTE_ES_SLUG . '/etiqueta/' . $tag->slug . '/' );
}

/**
 * Has a tag enough notes in Spanish that search engines may list? The same line
 * as the English tags' (SN_SITEMAP_TAG_MIN_NOTES): below it its page stays out
 * of the sitemap and of search.
 */
function sn_lang_tag_is_ready( WP_Term $tag ): bool {
	$notes = array_intersect_key( sn_note_es_map( array( 'publish' ) ), array_flip( array_map( 'intval', (array) get_objects_in_term( $tag->term_id, 'post_tag' ) ) ) );
	return count( array_filter( $notes, 'sn_post_is_indexable' ) ) >= SN_SITEMAP_TAG_MIN_NOTES;
}

/**
 * Both addresses of the list of tags or of a tag, from either side; [] anywhere
 * else.
 *
 * @return array{en?:string,es?:string}
 */
function sn_lang_route_pair(): array {
	$path = sn_lang_request_path();
	if ( '' === $path || ! sn_lang_pages_ready() ) {
		return array();
	}
	if ( 'notes/tags' === $path || 'tags' === sn_lang_route() ) {
		return array( 'en' => home_url( '/notes/tags/' ), 'es' => home_url( '/' . SN_NOTE_ES_SLUG . '/etiquetas/' ) );
	}
	$tag = is_tag() ? get_queried_object() : null;
	return $tag instanceof WP_Term ? array( 'en' => (string) get_term_link( $tag ), 'es' => sn_lang_tag_url( $tag ) ) : array();
}

/**
 * The Spanish address of a link to the list of tags or to a tag, or ''.
 *
 * @param string $path The link's path, with its first slash.
 * @return string
 */
function sn_lang_route_link( string $path ): string {
	if ( ! preg_match( '~^(?:/notes)?/tag/([^/]+)/?$|^/notes/tags/?$~', $path, $m ) || ! sn_lang_pages_ready() ) {
		return '';
	}
	if ( ! isset( $m[1] ) ) {
		return home_url( '/' . SN_NOTE_ES_SLUG . '/etiquetas/' );
	}
	$tag = get_term_by( 'slug', $m[1], 'post_tag' );
	return $tag instanceof WP_Term ? sn_lang_tag_url( $tag ) : '';
}
