<?php
/**
 * Signal & Noise Tools: a note, from English to Spanish, and a Page.
 *
 * sn_note_es_translate() makes or refreshes the Spanish note of an English one
 * (inc/note-es.php holds the type and the pairing), and the Spanish Page of an
 * English one of the map (inc/bilingual-pages.php). "Note" below means both,
 * but where a Page differs: note-es-translate-page.php. The WordPress AI plugin
 * translates; this module gives it the note in one piece, checks what comes
 * back, has it read twice, alone and beside the English, and stores it.
 *
 * Parts: segments and html (the texts of a note), voice (what the model is
 * told), call (the request), checks (what an answer has to hold), review (the
 * two readings), write (hashes and
 * storing), state, queue and work (one at a time, from wp-cron), follow (the
 * English note's own changes), hidden (what it stops showing), page, actions (what a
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
require_once __DIR__ . '/note-es-translate-active.php';
require_once __DIR__ . '/note-es-translate-voice.php';
require_once __DIR__ . '/note-es-translate-call.php';
require_once __DIR__ . '/note-es-translate-texts.php';
require_once __DIR__ . '/note-es-translate-review.php';
require_once __DIR__ . '/note-es-mend.php';
require_once __DIR__ . '/note-es-translate-write.php';
require_once __DIR__ . '/note-es-translate-hidden.php';
require_once __DIR__ . '/note-es-translate-before.php';
require_once __DIR__ . '/note-es-translate-place.php';
require_once __DIR__ . '/note-es-translate-inside.php';
require_once __DIR__ . '/note-es-translate-still.php';
require_once __DIR__ . '/note-es-translate-catch-up.php';
require_once __DIR__ . '/note-es-translate-page.php';
require_once __DIR__ . '/note-es-translate-queue.php';
require_once __DIR__ . '/text-es-store.php';
require_once __DIR__ . '/note-es-translate-work.php';
require_once __DIR__ . '/note-es-translate-follow.php';
require_once __DIR__ . '/note-es-translate-actions.php';
require_once __DIR__ . '/note-es-translate-facts.php';
require_once __DIR__ . '/note-es-page-line.php';
require_once __DIR__ . '/note-es-admin.php';
require_once __DIR__ . '/note-es-admin-card.php';
require_once __DIR__ . '/abilities-spanish-notes.php';
require_once __DIR__ . '/abilities-spanish-notes-status.php';

/**
 * Can this site show the notes in Spanish? The theme says so, and in another
 * word for the Pages.
 *
 * @param int $en_id An English Page, to ask for the Pages.
 */
function sn_note_es_ready( int $en_id = 0 ) {
	return function_exists( 'sn_note_es_any' ) && ( $en_id && 'page' === get_post_type( $en_id ) ? sn_lang_pages_ready() : current_theme_supports( 'sn-notes-in-spanish' ) );
}

/** A note with a Spanish side: published or scheduled, and open to everyone. Or a published Page that the engine translates. */
function sn_note_es_translatable( $post ) {
	if ( ! sn_note_es_leads( $post ) || '' !== (string) $post->post_password ) {
		return false;
	}
	return 'page' === $post->post_type ? 'publish' === $post->post_status && 'translated' === sn_lang_page_kind( $post->ID ) : in_array( $post->post_status, array( 'publish', 'future' ), true );
}

/**
 * The only text of a body that may leave the site: what its page shows now. A
 * Scheduled block that is open keeps its dates, so its Spanish text closes on
 * the same day.
 */
function sn_note_es_body( WP_Post $en ): string {
	return sn_scheduled_visible_content( $en->post_content, true );
}

/** The summaries written before the engine, by English slug. */
function sn_note_es_known_excerpt( $slug ) {
	static $known = null;
	$known = $known ?? (array) json_decode( (string) file_get_contents( SNT_PATH . 'data/notes-es.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a bundled file.
	return (string) ( $known[ $slug ] ?? '' );
}

/**
 * The fields of a note that are translated beside its text. Those of
 * sn_note_es_given() are not.
 *
 * @param WP_Post $post English note.
 * @return array<string,string> Field => plain text; empty ones are left out.
 */
function sn_note_es_fields( WP_Post $post ) {
	$all = array( 'title' => (string) $post->post_title ) + sn_note_es_search_fields( $post ) + array( 'excerpt' => (string) $post->post_excerpt );
	return array_filter( array_diff_key( $all, sn_note_es_given( $post ) ), 'sn_note_es_has_words' );
}

/** Those, and the summary of a note whose Spanish one was given: once a person edited the note, it is checked like the rest. */
function sn_note_es_all_fields( WP_Post $post ) {
	return sn_note_es_fields( $post ) + array_filter( 'post' === $post->post_type ? array( 'excerpt' => (string) $post->post_excerpt ) : array(), 'sn_note_es_has_words' );
}

/**
 * Make or refresh the Spanish note of an English one.
 *
 * @param int $en_post_id English note id.
 * @return int|WP_Error The Spanish note's id, or why nothing was written.
 */
function sn_note_es_translate( int $en_post_id ) {
	$en = get_post( $en_post_id );
	if ( ! sn_note_es_ready( $en_post_id ) ) {
		return new WP_Error( 'sn_note_es_theme', __( 'The installed theme cannot show it in Spanish yet.', 'signal-and-noise-tools' ) );
	}
	if ( ! sn_note_es_translatable( $en ) ) {
		return sn_note_es_no_source();
	}
	$had      = sn_note_es_any( $en->ID );
	$no_place = $had ? null : sn_note_es_no_place( $en );
	if ( $no_place ) {
		return $no_place;
	}
	$hidden           = sn_note_es_hidden( $en ) ?? array();
	$en               = clone $en;
	$en->post_content = sn_note_es_body( $en ); // Read once: a block that opens or closes from here on is the next try's.
	$hash             = sn_note_es_hash( $en->ID, $en->post_content );
	if ( sn_note_es_hand_edited( $had ) ) {
		return sn_note_es_catch_up( $en, $hash, $hidden, sn_note_es_all_fields( $en ), $had );
	}
	$fields           = sn_note_es_fields( $en );
	$body             = sn_note_es_values( $en->post_content );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	$values = array_map( static fn( $name, $text ) => array( 'text' => esc_html( $text ), 'kind' => 'plain', 'is' => $name ), array_keys( $fields ), $fields );
	$values = array_merge( $values, $body );
	$texts  = sn_note_es_texts( $values );
	$read   = is_wp_error( $texts ) ? $texts : sn_note_es_review( $values, $texts );
	return is_wp_error( $read ) ? $read : sn_note_es_store( $en, $hash, $hidden, array_keys( $fields ), $read, $had );
}

/** A draft, one with a password or none at all has no Spanish side. */
function sn_note_es_no_source() {
	return new WP_Error( 'sn_note_es_source', __( 'It is not published or scheduled, or it has a password.', 'signal-and-noise-tools' ) );
}

/** One edited by hand is never translated over. */
function sn_note_es_keeps_the_edit() {
	return new WP_Error( 'sn_note_es_hand', __( 'The Spanish version was edited by hand, so it stays as it is. To start again, move it to the Trash first.', 'signal-and-noise-tools' ) );
}
