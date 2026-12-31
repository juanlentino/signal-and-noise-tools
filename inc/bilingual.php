<?php
/**
 * Signal & Noise Tools: the bilingual storefront (English / Spanish pairs).
 *
 * A Spanish page is an ordinary Page with its own Spanish slug (/musica/,
 * /servicios/, /sobre-mi/, /inicio/) and ONE meta row, `_sn_en_counterpart`,
 * naming the English Page it translates. That row is the whole model: it marks
 * the page Spanish and pairs it. Everything else (hreflang, <html lang>,
 * og:locale, the EN/ES toggle, the template, the English fallback) is read off
 * it by the helpers here. No cookies, no plugin.
 *
 * The notes in Spanish are a post type of their own at /notas/<slug>/, paired
 * by the same row (note-es.php).
 *
 * The parts files: bilingual-pages.php (the Pages that have a Spanish version,
 * and what kind each is), bilingual-address.php (where one can be), bilingual-
 * routes.php and bilingual-feed.php (the tags, the feed, /verificar/),
 * bilingual-head.php (hreflang, lang, locale), bilingual-render.php (template +
 * English fallback), bilingual-links.php (links stay in Spanish), bilingual-
 * form.php (the contact form in Spanish), bilingual-seed.php (the pages, once).
 * docs/BILINGUAL.md is the owner-facing write-up.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_LANG_PAIR_META = '_sn_en_counterpart';

add_action( 'init', 'sn_lang_register_meta' );

/**
 * The pairing row, on Pages (editable in the block editor sidebar) and on the
 * notes in Spanish, where only the translation sets it.
 */
function sn_lang_register_meta() {
	foreach ( array( 'page', SN_NOTE_ES_TYPE ) as $type ) {
		register_post_meta(
			$type,
			SN_LANG_PAIR_META,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => function ( $allowed, $meta_key, $object_id ) use ( $type ) {
					return SN_NOTE_ES_TYPE !== $type && current_user_can( 'edit_post', $object_id );
				},
			)
		);
	}
}

/**
 * The English Page a Spanish Page translates, or the English note a Spanish
 * note does. 0 when $page_id is neither (no row, or the row names something of
 * another type: a page pairs with a page, a note with a note).
 *
 * @param int $page_id A Page or Spanish note id.
 * @return int English Page or note id, or 0.
 */
function sn_lang_en_counterpart( $page_id ) {
	$page_id = (int) $page_id;
	if ( $page_id < 1 ) {
		return 0;
	}
	$en   = (int) get_post_meta( $page_id, SN_LANG_PAIR_META, true );
	$type = SN_NOTE_ES_TYPE === get_post_type( $page_id ) ? 'post' : 'page';
	if ( $en < 1 || $en === $page_id || $type !== get_post_type( $en ) ) {
		return 0;
	}
	return $en;
}

/**
 * The PUBLISHED Spanish Page or note that translates an English one, or 0. A
 * draft translation is not a counterpart, nor is one with a password: the toggle
 * and hreflang must never point a reader at a page they cannot open, and a list
 * must not show its title or summary.
 *
 * @param int $en_id English Page or note id.
 * @return int Spanish Page or note id, or 0.
 */
function sn_lang_es_counterpart( $en_id ) {
	static $memo = array();
	$en_id = (int) $en_id;
	if ( $en_id < 1 ) {
		return 0;
	}
	if ( 'post' === get_post_type( $en_id ) ) {
		return sn_note_es_for( $en_id );
	}
	if ( ! array_key_exists( $en_id, $memo ) ) {
		$ids            = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => 'publish',
				'has_password'     => false,
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_key'         => SN_LANG_PAIR_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- four rows site-wide, once per request
				'meta_value'       => $en_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		$memo[ $en_id ] = $ids ? (int) $ids[0] : 0;
	}
	return $memo[ $en_id ];
}

/**
 * Is this post written in Spanish? A paired Page, or any note in Spanish.
 *
 * @param int $post_id Any post id.
 * @return bool
 */
function sn_lang_is_spanish_post( $post_id ) {
	return SN_NOTE_ES_TYPE === get_post_type( $post_id ) || sn_lang_en_counterpart( $post_id ) > 0;
}

/**
 * The language of the page being viewed: 'es' on a Spanish page, on a Spanish
 * note, on an address of bilingual-routes.php and on a "not found" under one,
 * else 'en'.
 *
 * @return string
 */
function sn_lang_current() {
	if ( '' !== sn_lang_route() ) {
		return 'es';
	}
	if ( is_404() ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only its first part is read, and only compared.
		return sn_lang_path_is_spanish( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '' ) ? 'es' : 'en';
	}
	if ( ! is_singular( array( 'page', SN_NOTE_ES_TYPE ) ) ) {
		return 'en';
	}
	return sn_lang_is_spanish_post( get_queried_object_id() ) ? 'es' : 'en';
}

/**
 * Does an address without a page sit in the Spanish part of the site? Its
 * first part decides: "es", or a published Spanish page (/servicios/nada/).
 * The copy of a page for machines (/colofon.json) counts as the page. The
 * address alone, never the browser, so every reader gets the same answer.
 *
 * @param string $uri The request's address.
 * @return bool
 */
function sn_lang_path_is_spanish( $uri ) {
	$first = (string) preg_replace( '~\.(?:json|md)$~', '', explode( '/', ltrim( (string) wp_parse_url( (string) $uri, PHP_URL_PATH ), '/' ) )[0] );
	if ( 'es' === $first ) {
		return true;
	}
	$page = '' === $first ? null : get_page_by_path( sanitize_title( $first ) );
	return $page && 'publish' === get_post_status( $page->ID ) && sn_lang_en_counterpart( $page->ID ) > 0;
}

/**
 * The public URL of a Page, with the front page as the bare home URL.
 *
 * @param int $page_id Page id.
 * @return string
 */
function sn_lang_page_url( $page_id ) {
	return (int) get_option( 'page_on_front' ) === (int) $page_id
		? home_url( '/' )
		: (string) get_permalink( $page_id );
}

/**
 * Both URLs of the pair the viewed page belongs to, or [] when it belongs to
 * none (unpaired, or the translation is still a draft). Both sides are
 * published by the time this returns a pair.
 *
 * @return array{en?:string,es?:string}
 */
function sn_lang_pair_urls() {
	$route = sn_lang_route_pair();
	if ( $route ) {
		return $route;
	}
	// The page of the posts (/notes/) is a list to WordPress, not a singular page.
	if ( ! is_singular( array( 'page', 'post', SN_NOTE_ES_TYPE ) ) && ! ( is_home() && ! is_front_page() ) ) {
		return array();
	}
	$id = (int) get_queried_object_id();
	$en = sn_lang_en_counterpart( $id );
	if ( $en ) {
		$es = $id;
		if ( 'publish' !== get_post_status( $en ) || 'publish' !== get_post_status( $es ) ) {
			return array();
		}
	} else {
		$en = $id;
		$es = sn_lang_es_counterpart( $id );
		if ( ! $es ) {
			return array();
		}
	}
	return array(
		'en' => sn_lang_page_url( $en ),
		'es' => sn_lang_page_url( $es ),
	);
}

require_once __DIR__ . '/note-es.php';
require_once __DIR__ . '/bilingual-pages.php';
require_once __DIR__ . '/bilingual-address.php';
require_once __DIR__ . '/bilingual-routes.php';
require_once __DIR__ . '/bilingual-routes-head.php';
require_once __DIR__ . '/bilingual-feed.php';
require_once __DIR__ . '/bilingual-head.php';
require_once __DIR__ . '/bilingual-render.php';
require_once __DIR__ . '/bilingual-links.php';
require_once __DIR__ . '/bilingual-form.php';
require_once __DIR__ . '/bilingual-seed.php';
