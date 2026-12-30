<?php
/**
 * Signal & Noise Tools: a note, from English to Spanish.
 *
 * sn_note_es_translate() makes or refreshes the Spanish note of an English one
 * (inc/note-es.php holds the type and the pairing). The WordPress AI plugin
 * translates; this module gives it the note in one piece, checks what comes
 * back, has it read twice, alone and beside the English, and stores it.
 *
 * Parts: segments and html (the texts of a note), voice (what the model is
 * told), call (the request), checks (what an answer has to hold), review (the
 * two readings), write (hashes and
 * storing), state, queue and work (one at a time, from wp-cron), follow (the
 * English note's own changes), actions (what a
 * person can ask for), facts (the figures of the card).
 *
 * The English note is only read. Its text, date and address are never written.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/note-es-translate-segments.php';
require_once __DIR__ . '/note-es-translate-checks.php';
require_once __DIR__ . '/note-es-translate-voice.php';
require_once __DIR__ . '/note-es-translate-call.php';
require_once __DIR__ . '/note-es-translate-texts.php';
require_once __DIR__ . '/note-es-translate-review.php';
require_once __DIR__ . '/note-es-translate-write.php';
require_once __DIR__ . '/note-es-translate-queue.php';
require_once __DIR__ . '/note-es-translate-work.php';
require_once __DIR__ . '/note-es-translate-follow.php';
require_once __DIR__ . '/note-es-translate-actions.php';
require_once __DIR__ . '/note-es-translate-facts.php';
require_once __DIR__ . '/note-es-admin.php';
require_once __DIR__ . '/note-es-admin-card.php';
require_once __DIR__ . '/abilities-spanish-notes.php';
require_once __DIR__ . '/abilities-spanish-notes-status.php';

/** Can this site show the notes in Spanish? The theme says so. */
function sn_note_es_ready() {
	return function_exists( 'sn_note_es_any' ) && current_theme_supports( 'sn-notes-in-spanish' );
}

/** A note with a Spanish side: published or scheduled, and open to everyone. */
function sn_note_es_translatable( $post ) {
	return $post instanceof WP_Post && 'post' === $post->post_type && in_array( $post->post_status, array( 'publish', 'future' ), true ) && '' === (string) $post->post_password;
}

/** The summaries written before the engine, by English slug. */
function sn_note_es_known_excerpt( $slug ) {
	static $known = null;
	$known = $known ?? (array) json_decode( (string) file_get_contents( SNT_PATH . 'data/notes-es.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a bundled file.
	return (string) ( $known[ $slug ] ?? '' );
}

/**
 * The fields of a note that are translated beside its text.
 *
 * @param WP_Post $post English note.
 * @return array<string,string> Field => plain text; empty ones are left out.
 */
function sn_note_es_fields( WP_Post $post ) {
	return array_filter(
		array(
			'title'       => (string) $post->post_title,
			'seo_title'   => sn_post_settings_get_seo_title( $post->ID ),
			'description' => sn_post_settings_get_description( $post->ID ),
			'excerpt'     => '' === sn_note_es_known_excerpt( $post->post_name ) ? (string) $post->post_excerpt : '',
		),
		'sn_note_es_has_words'
	);
}

/**
 * Make or refresh the Spanish note of an English one.
 *
 * @param int $en_post_id English note id.
 * @return int|WP_Error The Spanish note's id, or why nothing was written.
 */
function sn_note_es_translate( int $en_post_id ) {
	$en = get_post( $en_post_id );
	if ( ! sn_note_es_ready() ) {
		return new WP_Error( 'sn_note_es_theme', __( 'The installed theme cannot show the notes in Spanish yet.', 'signal-and-noise-tools' ) );
	}
	if ( ! sn_note_es_translatable( $en ) ) {
		return sn_note_es_no_source();
	}
	$had = sn_note_es_any( $en->ID );
	if ( sn_note_es_hand_edited( $had ) ) {
		return sn_note_es_keeps_the_edit();
	}
	$hash   = sn_note_es_hash( $en->ID );
	$fields = sn_note_es_fields( $en );
	$body   = sn_note_es_values( $en->post_content );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$values = array_values( array_map( static fn( $text ) => array( 'text' => esc_html( $text ), 'kind' => 'plain' ), $fields ) );
	$values = array_merge( $values, $body );
	$texts  = sn_note_es_texts( $values );
	$read   = is_wp_error( $texts ) ? $texts : sn_note_es_review( $values, $texts );
	return is_wp_error( $read ) ? $read : sn_note_es_store( $en, $hash, array_keys( $fields ), $read, $had );
}

/** A draft, a note with a password or no note has no Spanish side. */
function sn_note_es_no_source() {
	return new WP_Error( 'sn_note_es_source', __( 'This is not a published or scheduled note.', 'signal-and-noise-tools' ) );
}

/** A Spanish note edited by hand is never written over. */
function sn_note_es_keeps_the_edit() {
	return new WP_Error( 'sn_note_es_hand', __( 'The Spanish note was edited by hand, so it stays as it is. To start again, move it to the Trash first.', 'signal-and-noise-tools' ) );
}
