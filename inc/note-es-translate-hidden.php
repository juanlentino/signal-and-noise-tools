<?php
/**
 * Signal & Noise Tools: what the English side hides after it was translated: a
 * block hidden in the editor, one whose dates closed, a row of the Workflow
 * page. A Spanish version remembers, as marks, each English text it was made
 * from and what English hid then; a text that is hidden now takes the Spanish
 * version off the site until it is translated again (sn_note_es_withheld() in
 * note-es-translate-follow.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** On the Spanish side: a mark for each English text of the body, in reading order. */
const SN_NOTE_ES_SOURCE_TEXTS = '_sn_es_source_texts';

/** And one for each text that English held and did not show when it was read. */
const SN_NOTE_ES_HIDDEN_TEXTS = '_sn_es_hidden_texts';

/** One text as a mark: the words as a person reads them. */
function sn_note_es_mark( string $words ): string {
	return md5( trim( $words ) );
}

/**
 * The marks of a body, or null when it cannot be read: its texts in reading
 * order, then what goes to the Spanish side as it is, code and pictures.
 *
 * @param string $body Block markup, in either language.
 * @return string[]|null
 */
function sn_note_es_marks( string $body ): ?array {
	$values = sn_note_es_values( $body );
	if ( is_wp_error( $values ) ) {
		return null;
	}
	preg_match_all( '~<(' . implode( '|', SN_NOTE_ES_VERBATIM ) . ')\b[^>]*>(.*?)</\1>~is', $body, $code );
	preg_match_all( '~\ssrc\s*=\s*["\']([^"\']+)~i', $body, $pictures );
	return array_map( static fn( $html ) => sn_note_es_mark( sn_note_es_plain( $html ) ), array_merge( array_column( $values, 'text' ), $code[2], $pictures[1] ) );
}

const SN_NOTE_ES_SOURCE_MORE = '_sn_es_source_more'; // What the marks of the English texts do not hold: its title, summary and search texts as they were, the tags of each text that has some and where they stand in it, each block without its texts, and the Spanish of texts that left.

/** That, for the English side as it was sent. */
function sn_note_es_more( WP_Post $en, array $fields ): array {
	$texts = array_column( sn_note_es_values( $en->post_content ), 'text' );
	$texts = array_combine( array_map( static fn( $text ) => sn_note_es_mark( sn_note_es_plain( $text ) ), $texts ), $texts );
	$parts = sn_note_es_parts( $en->post_content );
	return array( 'fields' => $fields, 'tags' => array_filter( array_map( 'sn_note_es_tags_mark', $texts ) ), 'places' => array_filter( array_map( 'sn_note_es_places_mark', $texts ) ), 'frames' => is_wp_error( $parts ) ? array() : array_map( 'sn_note_es_frame', $parts ) );
}

/**
 * Marks of the Workflow rows that the public page leaves out. Only their marks:
 * the words go nowhere.
 *
 * @param WP_Post $en English Page.
 * @return string[]
 */
function sn_note_es_hidden_rows( WP_Post $en ): array {
	if ( ! function_exists( 'sn_workflow_public_data' ) || 'page' !== $en->post_type || SN_WORKFLOW_SLUG !== get_page_uri( $en ) ) {
		return array();
	}
	$marks = static function ( $doc ) {
		$out = array();
		foreach ( array_merge( (array) ( $doc['map'] ?? array() ), (array) ( $doc['proof'] ?? array() ) ) as $row ) {
			array_push( $out, sn_note_es_mark( sn_note_es_decode( $row['title'] ) ), sn_note_es_mark( sn_note_es_decode( $row['line'] ) ) ); // Its form keeps the signs as they were typed; the text of a page is decoded too.
		}
		return $out;
	};
	return array_diff( $marks( sn_workflow_page_get() ), $marks( sn_workflow_public_data() ), array( sn_note_es_mark( '' ) ) );
}

/**
 * Marks of all that the English side holds and does not show now, or null when
 * it cannot be read.
 *
 * @param WP_Post $en The English side, as stored.
 * @return string[]|null
 */
function sn_note_es_hidden( WP_Post $en ): ?array {
	$body  = sn_note_es_body( $en );
	$whole = $body === (string) $en->post_content ? array() : sn_note_es_marks( $en->post_content );
	return null === $whole ? null : array_values( array_diff( array_unique( array_merge( $whole, sn_note_es_hidden_rows( $en ) ) ), sn_note_es_marks( $body ) ?? array() ) );
}

/**
 * Does English hide one of these texts now? One that is no longer shown counts
 * as hidden when it is among what is hidden, and also when anything new is: it
 * may have been reworded before it was hidden, and a mark cannot tell. When
 * nothing new is hidden, it was only changed or deleted. When what is hidden
 * cannot be read, the answer is yes.
 *
 * @param WP_Post  $en      The English side, as stored.
 * @param string[] $made_of Marks.
 * @param string[] $before  Marks of what is not new among the hidden.
 * @return bool
 */
function sn_note_es_hides( WP_Post $en, array $made_of, array $before ): bool {
	$missing = array_diff( $made_of, sn_note_es_marks( sn_note_es_body( $en ) ) ?? array() );
	$hidden  = $missing ? sn_note_es_hidden( $en ) : array();
	return null === $hidden || array_intersect( $missing, $hidden ) || array_diff( $hidden, $before );
}

/**
 * Those of the marks whose Spanish text is on its page now. A block that closed
 * there by its own dates is off the page already.
 *
 * @param WP_Post  $es      The Spanish side.
 * @param string[] $made_of Marks, in reading order.
 * @return string[]
 */
function sn_note_es_still_out( WP_Post $es, array $made_of ): array {
	$all = sn_note_es_marks( $es->post_content ) ?? array();
	$now = sn_note_es_marks( sn_scheduled_visible_content( $es->post_content ) ) ?? array();
	return count( $all ) === count( $made_of ) ? array_filter( $made_of, static fn( $i ) => in_array( $all[ $i ], $now, true ), ARRAY_FILTER_USE_KEY ) : $made_of;
}

/**
 * Give the marks to a Spanish side that was made before they were kept. The
 * hash says that English still is what it was made from; else it gets them with
 * its next translation.
 *
 * @param int $en_id English note or Page.
 * @param int $es_id Its Spanish side.
 */
function sn_note_es_remember( int $en_id, int $es_id ): void {
	$en = get_post( $en_id );
	if ( ! $en || sn_note_es_hash( $en_id ) !== (string) get_post_meta( $es_id, SN_NOTE_ES_SOURCE_HASH, true ) ) {
		return;
	}
	$more = (array) ( get_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, true ) ?: array() );
	if ( ! isset( $more['fields'] ) ) {
		$shown               = clone $en;
		$shown->post_content = sn_note_es_body( $en );
		update_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, wp_slash( sn_note_es_more( $shown, sn_note_es_all_fields( $shown ) ) + $more ) );
	}
	if ( '' !== get_post_meta( $es_id, SN_NOTE_ES_SOURCE_TEXTS, true ) ) {
		return;
	}
	$made_of = sn_note_es_marks( sn_note_es_body( $en ) );
	$hidden  = sn_note_es_hidden( $en );
	if ( null !== $made_of && null !== $hidden ) {
		update_post_meta( $es_id, SN_NOTE_ES_SOURCE_TEXTS, $made_of );
		update_post_meta( $es_id, SN_NOTE_ES_HIDDEN_TEXTS, $hidden );
	}
}

/**
 * A person published a Spanish one that is held back for what English hides:
 * that is decided, and what it was made of is forgotten until the next
 * translation. Nothing here publishes one that is withheld.
 */
function sn_note_es_let_out( $new_status, $old_status, $post ): void {
	if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof WP_Post || ! in_array( $post->post_type, array( SN_NOTE_ES_TYPE, 'page' ), true ) ) {
		return;
	}
	if ( get_post_meta( $post->ID, SN_NOTE_ES_SOURCE_TEXTS, true ) && sn_note_es_withheld( sn_lang_en_counterpart( $post->ID ) ) ) {
		delete_post_meta( $post->ID, SN_NOTE_ES_SOURCE_TEXTS );
	}
}
add_action( 'transition_post_status', 'sn_note_es_let_out', 20, 3 );
