<?php
/**
 * Signal & Noise Tools: one Spanish note or Page gets a new address and new
 * texts, as a row of sn_note_es_renames() says.
 *
 * The old address of a published one leads to the new: core remembers it for a
 * note, inc/page-rename-redirects.php for a Page and for each one below it. A
 * link to the English address needs nothing: it is turned into the Spanish one
 * when a page is shown (inc/bilingual-links.php).
 *
 * Each row can be done again: what is done already is left as it is, so a run
 * that ends halfway is finished by the next one.
 *
 * Loaded by inc/note-es-mend.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The fields a row can name => where each is stored. */
const SN_NOTE_ES_RENAME_FIELDS = array(
	'title'        => 'post_title',
	'summary'      => 'post_excerpt',
	'search_title' => '_sn_seo_title',
	'card_title'   => '_sn_og_card_title',
);

/** The Spanish note or Page at an address, or null: any other post there is not one. */
function sn_note_es_at( string $path ): ?WP_Post {
	$note = 0 === strpos( $path, SN_NOTE_ES_SLUG . '/' ) ? sn_lang_note_at( substr( $path, strlen( SN_NOTE_ES_SLUG ) + 1 ) ) : null;
	$post = $note ?? get_page_by_path( $path, OBJECT, array( 'page' ) );
	return $post instanceof WP_Post && sn_lang_en_counterpart( $post->ID ) ? $post : null;
}

/**
 * Why a note or Page cannot have another last part in its address, or ''.
 *
 * @param WP_Post $es   Spanish note or Page.
 * @param string  $slug The new last part.
 * @return string '', 'slug taken' or 'redirect exists'.
 */
function sn_note_es_slug_refusal( WP_Post $es, string $slug ): string {
	if ( 'page' === $es->post_type ) {
		return sn_lang_address_taken( ( $es->post_parent ? get_page_uri( $es->post_parent ) . '/' : '' ) . $slug );
	}
	if ( in_array( $slug, sn_lang_reserved_note_slugs(), true ) ) {
		return 'slug taken';
	}
	// Core sends the readers of an address that another note had to that note.
	$had = get_posts( array( 'post_type' => SN_NOTE_ES_TYPE, 'post_status' => 'publish', 'posts_per_page' => 2, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => '_wp_old_slug', 'meta_value' => $slug ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- once for each renamed note.
	return array_diff( $had, array( $es->ID ) ) ? 'redirect exists' : sn_lang_address_taken( SN_NOTE_ES_SLUG . '/' . $slug );
}

/**
 * Do one row. The address and each text are looked at on their own, so one that
 * a person changed stays and the others change.
 *
 * @param string $old The address the row is for.
 * @param array  $row A row of sn_note_es_renames().
 * @return string Why the address stays, or what the save answered; '' when all is done.
 */
function sn_note_es_rename( string $old, array $row ): string {
	$slug = basename( $row['address'] );
	$es   = sn_note_es_at( $old );
	if ( ! $es ) {
		sn_note_es_old_address( $old, $slug );
		return '';
	}
	$why = $slug === $es->post_name ? '' : sn_note_es_slug_refusal( $es, $slug );
	$set = '' === $why && $slug !== $es->post_name ? array( 'post_name' => $slug ) : array();
	foreach ( array_intersect_key( SN_NOTE_ES_RENAME_FIELDS, $row ) as $field => $key ) {
		list( $was, $is ) = $row[ $field ];
		$meta             = '_' === $key[0];
		if ( $was === $is || $was !== ( $meta ? (string) get_post_meta( $es->ID, $key, true ) : $es->$key ) ) {
			continue;
		}
		$set = array_replace_recursive( $set, $meta ? array( 'meta_input' => array( $key => $is ) ) : array( $key => $is ) );
	}
	$failed = $set ? sn_note_es_resave( $es, $set ) : '';
	return '' === $failed ? $why : $failed;
}

/**
 * Save new values on a note or Page. A text that is still the engine's stays the
 * engine's: its new mark goes in the same save.
 *
 * @param WP_Post $es  Spanish note or Page.
 * @param array   $set Fields for wp_update_post(), unslashed.
 * @return string '' or what WordPress answered.
 */
function sn_note_es_resave( WP_Post $es, array $set ): string {
	$wrote  = (string) get_post_meta( $es->ID, SN_NOTE_ES_TEXT_HASH, true );
	$engine = ! in_array( $wrote, array( '', 'writing' ), true ) && ! sn_note_es_hand_edited( $es->ID );
	if ( $engine ) {
		$set['meta_input'][ SN_NOTE_ES_TEXT_HASH ] = sn_note_es_hash_of( array( $set['post_title'] ?? $es->post_title, $set['post_excerpt'] ?? $es->post_excerpt, $set['meta_input']['_sn_seo_title'] ?? sn_post_settings_get_seo_title( $es->ID ), sn_post_settings_get_description( $es->ID ), $es->post_content ) );
	}
	$id = sn_note_es_save( array( 'ID' => $es->ID ) + $set );
	if ( is_wp_error( $id ) ) {
		return $id->get_error_message();
	}
	if ( $engine ) {
		update_post_meta( $es->ID, SN_NOTE_ES_TEXT_HASH, sn_note_es_hash( $es->ID ) ); // Read back: what was stored, not what was sent.
	}
	return '';
}

/**
 * Nothing is at the old address. When its note or Page is at the new one, a run
 * can have ended between the save and what remembers the old address: tell both
 * again. Each looks at its own type and changes nothing that is there.
 */
function sn_note_es_old_address( string $old, string $slug ): void {
	$es = basename( $old ) === $slug ? null : sn_note_es_at( ( str_contains( $old, '/' ) ? dirname( $old ) . '/' : '' ) . $slug );
	if ( $es ) {
		$before            = clone $es;
		$before->post_name = basename( $old );
		wp_check_for_changed_slugs( $es->ID, $es, $before );
		sn_page_rename_record( $es->ID, $es, $before );
	}
}
