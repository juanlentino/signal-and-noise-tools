<?php
/**
 * Signal & Noise Tools: the notes in Spanish.
 *
 * A Spanish note is a post of the type `sn_note_es`, at /notas/<slug>/. The
 * row that pairs the Spanish pages (`_sn_en_counterpart`, inc/bilingual.php)
 * names the English note it translates, and there is one per note. The English
 * note stays the original and the signed text.
 *
 * Two states, kept apart. PUBLISHED: it opens, links on Spanish pages lead to
 * it and the EN | ES switch works both ways. READ (`_sn_es_read`, the owner's
 * mark): search engines are told about it, too. Until then it says noindex and
 * stays out of hreflang, the sitemap and IndexNow.
 *
 * Every other module names the types it works on, so a Spanish note is in one
 * only where that module lists `sn_note_es`. tests/note-es-scope.php holds the
 * list of those files; tests/note-es-guards.php runs the ones that must not.
 *
 * Parts: note-es-tags.php (the tags' Spanish names), note-es-seo.php (is it
 * read, robots, hreflang, feeds), note-es-purge.php (the edge cache).
 * Loaded by inc/bilingual.php. Model: docs/BILINGUAL.md.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_TYPE      = 'sn_note_es';
const SN_NOTE_ES_SLUG      = 'notas';
const SN_NOTE_ES_READ_META = '_sn_es_read';

/**
 * The post type and the owner's read mark. Core's list table sits under Posts.
 * custom-fields is what lets the block editor read and write a post's rows.
 */
function sn_note_es_register() {
	register_post_type(
		SN_NOTE_ES_TYPE,
		array(
			'labels'              => array(
				'name'               => __( 'Notes in Spanish', 'signal-and-noise-tools' ),
				'singular_name'      => __( 'Note in Spanish', 'signal-and-noise-tools' ),
				'edit_item'          => __( 'Edit Note in Spanish', 'signal-and-noise-tools' ),
				'view_item'          => __( 'View Note in Spanish', 'signal-and-noise-tools' ),
				'search_items'       => __( 'Search Notes in Spanish', 'signal-and-noise-tools' ),
				'not_found'          => __( 'No notes in Spanish yet.', 'signal-and-noise-tools' ),
				'not_found_in_trash' => __( 'No notes in Spanish in the Trash.', 'signal-and-noise-tools' ),
			),
			'public'              => true,
			'exclude_from_search' => true,
			'show_in_rest'        => true,
			'show_in_menu'        => 'edit.php',
			'has_archive'         => false,
			'rewrite'             => array( 'slug' => SN_NOTE_ES_SLUG, 'with_front' => false, 'feeds' => false ),
			'capability_type'     => 'post',
			'capabilities'        => array( 'create_posts' => 'do_not_allow' ), // Each one is made by the translation, beside its English note.
			'map_meta_cap'        => true,
			'supports'            => array( 'title', 'editor', 'excerpt', 'revisions', 'custom-fields' ),
		)
	);
	foreach ( array( SN_NOTE_ES_TYPE, 'page' ) as $type ) { // A Page that was translated waits for the same mark.
		register_post_meta(
			$type,
			SN_NOTE_ES_READ_META,
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'show_in_rest'      => array( 'schema' => array( 'context' => array( 'edit' ) ) ),
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => function ( $allowed, $meta_key, $object_id ) {
					return current_user_can( 'edit_post', $object_id );
				},
			)
		);
	}
}
add_action( 'init', 'sn_note_es_register' );

/**
 * WordPress keeps its address rules stored, so the first admin page after the
 * type arrives makes them again. The rules themselves say whether it is needed.
 */
function sn_note_es_flush_rules() {
	$rules = get_option( 'rewrite_rules' );
	if ( is_array( $rules ) && $rules && ! preg_grep( '~[?&]' . SN_NOTE_ES_TYPE . '=~', $rules ) ) {
		flush_rewrite_rules( false );
	}
}
add_action( 'admin_init', 'sn_note_es_flush_rules' );

/**
 * English note id => Spanish note id, for the notes in some statuses, and the
 * same for the Pages. One query per request; core's own "something changed"
 * stamp renews it, so one made or published in this request is in the next
 * answer.
 *
 * @param string[] $statuses Post statuses.
 * @param string   $type     SN_NOTE_ES_TYPE or 'page'.
 * @return array<int,int>
 */
function sn_note_es_map( array $statuses, string $type = SN_NOTE_ES_TYPE ) {
	static $memo = array(), $stamp = '';
	$now = (string) wp_cache_get_last_changed( 'posts' );
	if ( $now !== $stamp ) {
		$memo  = array();
		$stamp = $now;
	}
	$key = $type . ':' . implode( ',', $statuses );
	if ( ! isset( $memo[ $key ] ) ) {
		$ask = array( 'post_type' => $type, 'post_status' => $statuses, 'posts_per_page' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'DESC', 'no_found_rows' => true );
		$ids = get_posts( 'page' === $type ? $ask + array( 'meta_key' => SN_LANG_PAIR_META ) : $ask ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the paired Pages, some tens, once per request.
		update_postmeta_cache( $ids );
		// Of two notes for one original the last here stays: the one that waits to come out with it, else the first made.
		usort( $ids, static fn( $a, $b ) => (int) get_post_meta( $a, '_sn_es_follows', true ) <=> (int) get_post_meta( $b, '_sn_es_follows', true ) );
		$memo[ $key ] = array();
		foreach ( $ids as $id ) {
			$memo[ $key ][ (int) get_post_meta( $id, SN_LANG_PAIR_META, true ) ] = (int) $id;
		}
		unset( $memo[ $key ][0] );
	}
	return $memo[ $key ];
}

/**
 * The PUBLISHED Spanish note of an English note, without a password, or 0.
 *
 * @param int $en_post_id English note id.
 * @return int
 */
function sn_note_es_for( int $en_post_id ): int {
	$es = 'post' === get_post_type( $en_post_id ) ? ( sn_note_es_map( array( 'publish' ) )[ $en_post_id ] ?? 0 ) : 0;
	return $es && '' === (string) get_post_field( 'post_password', $es ) ? $es : 0;
}

/**
 * The Spanish note of an English note, or the Spanish Page of an English Page,
 * in any status but the trash, or 0. The published one goes first: an older one
 * can come back from the Trash beside it.
 *
 * @param int $en_post_id English note or Page id.
 * @return int
 */
function sn_note_es_any( int $en_post_id ): int {
	$type = array( 'post' => SN_NOTE_ES_TYPE, 'page' => 'page' )[ (string) get_post_type( $en_post_id ) ] ?? '';
	if ( '' === $type ) {
		return 0;
	}
	return sn_note_es_map( array( 'publish' ), $type )[ $en_post_id ] ?? sn_note_es_map( array( 'future', 'draft', 'pending', 'private' ), $type )[ $en_post_id ] ?? 0;
}

/**
 * The English note a Spanish note translates, or 0.
 *
 * @param int $es_id Spanish note id.
 * @return int
 */
function sn_note_es_original( int $es_id ): int {
	return SN_NOTE_ES_TYPE === get_post_type( $es_id ) ? sn_lang_en_counterpart( $es_id ) : 0;
}

require_once __DIR__ . '/note-es-tags.php';
require_once __DIR__ . '/note-es-seo.php';
require_once __DIR__ . '/note-es-purge.php';
