<?php
/**
 * Signal & Noise Tools: the notes in Spanish, storing one.
 *
 * Two hashes on a Spanish note say what may happen to it: of the English it
 * was made from, and of what the engine wrote. When the second no longer
 * matches, a person edited it: it is never translated over, and only a text
 * whose English changed can be written (note-es-translate-catch-up.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_SOURCE_HASH = '_sn_es_source_hash'; // The English it was made from.
const SN_NOTE_ES_TEXT_HASH   = '_sn_es_text_hash';   // What the engine wrote.
const SN_NOTE_ES_STALE       = '_sn_es_stale';       // '1': the English changed, this one was edited by hand, and the queue has not brought it in line yet.
const SN_NOTE_ES_LOOKED      = '_sn_es_looked';      // The hash of the English whose passages could not be placed: a person has put the Spanish in its order since.
const SN_NOTE_ES_CORRECTIONS = '_sn_es_corrections'; // How many texts the two readings corrected.
const SN_NOTE_ES_UNAPPLIED   = '_sn_es_unapplied';   // What a person should look at: { n, reason, es? }: es is the mark of its Spanish text, when the next pass would not find it by itself.
const SN_NOTE_ES_FOLLOWS     = '_sn_es_follows';     // '1': a draft that waits for its English note.
const SN_NOTE_ES_TRASHED     = '_sn_es_trashed';     // '1': in the Trash because its English note is.

/**
 * A note as one hash: its fields and its whole markup, so a picture, a drawing
 * or a setting of a block counts as much as a word. The same markup saved in
 * another way (space, entities, the end of an empty tag) does not change it.
 *
 * Of an English one, only what its page shows now counts. On the Spanish side
 * everything does: a block hidden there by hand is an edit.
 *
 * @param int         $id   A note in either language.
 * @param string|null $body Its body, when it was read before.
 * @return string
 */
function sn_note_es_hash( int $id, ?string $body = null ): string {
	$post    = get_post( $id );
	$spanish = SN_NOTE_ES_TYPE === $post->post_type || sn_lang_page_is_made( $id );
	$search  = $spanish ? array( 'seo_title' => sn_post_settings_get_seo_title( $id ), 'description' => sn_post_settings_get_description( $id ) ) : sn_note_es_search_fields( $post );
	return sn_note_es_hash_of( array( $post->post_title, $post->post_excerpt, $search['seo_title'], $search['description'], $body ?? ( $spanish ? $post->post_content : sn_note_es_body( $post ) ) ) );
}

/** The same from the five values, before they are saved: title, summary, search title, description, markup. */
function sn_note_es_hash_of( array $parts ): string {
	$parts[4] = serialize_blocks( parse_blocks( $parts[4] ) );
	// A written "&lt;" stays apart from the "<" of a tag.
	$plain = static fn( $t ) => trim( (string) preg_replace( array( '~\s*/>~', '~\s+~' ), array( '>', ' ' ), sn_note_es_decode( str_replace( array( '&lt;', '&gt;' ), array( '&amp;lt;', '&amp;gt;' ), $t ) ) ) );
	return hash( 'sha256', implode( "\n", array_map( $plain, $parts ) ) );
}

/** Is this Spanish note no longer what the engine wrote? */
function sn_note_es_hand_edited( int $es_id ): bool {
	$wrote = $es_id > 0 ? (string) get_post_meta( $es_id, SN_NOTE_ES_TEXT_HASH, true ) : 'writing';
	return 'writing' !== $wrote && sn_note_es_hash( $es_id ) !== $wrote;
}

/**
 * Save a Spanish note as it is. The text is the owner's own markup with values
 * that already went through wp_kses(); core's save filter for a signed-out
 * request (a scheduled note publishes in one) would take a drawing out of it.
 *
 * @param array $row Fields for wp_insert_post(), unslashed; with ID, an update.
 * @return int|WP_Error
 */
function sn_note_es_save( array $row ) {
	$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
	if ( $filtered ) {
		kses_remove_filters();
	}
	remove_action( 'post_updated', 'sn_note_es_try_again' ); // It is about what a person saved.
	try {
		return isset( $row['ID'] ) ? wp_update_post( wp_slash( $row ), true ) : wp_insert_post( wp_slash( $row ), true );
	} finally {
		add_action( 'post_updated', 'sn_note_es_try_again', 10, 3 );
		if ( $filtered ) {
			kses_init_filters();
		}
	}
}

/**
 * Store a translation that passed every check.
 *
 * @param WP_Post  $en     English note, as it was read: its body holds only what its page showed.
 * @param string   $hash   Its hash at that moment.
 * @param string[] $hidden Marks of what it hid at that moment.
 * @param string[] $names  The fields that lead the texts.
 * @param array    $read   From sn_note_es_review().
 * @param int      $had    Its Spanish note at that moment, or 0.
 * @return int|WP_Error
 */
function sn_note_es_store( WP_Post $en, $hash, array $hidden, array $names, array $read, int $had ) {
	$fields  = array_map( static fn( $t ) => sanitize_text_field( sn_note_es_decode( $t ) ), array_combine( $names, array_slice( $read['texts'], 0, count( $names ) ) ) );
	$fields  = sn_note_es_given( $en ) + $fields;
	$content = sn_note_es_put( $en->post_content, array_slice( $read['texts'], count( $names ) ) );
	if ( is_wp_error( $content ) ) {
		return $content;
	}
	$made_of = sn_note_es_marks( $en->post_content ) ?? array();
	$es  = sn_note_es_look_again( $en->ID );
	$no  = sn_note_es_may_store( $en, $hidden, $made_of, $had, $es );
	$was = $en;
	$en  = get_post( $en->ID );
	if ( $no ) {
		return $no;
	}
	if ( sn_note_es_hand_edited( $es ) ) { // Edited while the answer was on its way.
		return sn_note_es_keeps_the_edit();
	}
	$no_place = $es ? null : sn_note_es_no_place( $en );
	if ( $no_place ) {
		return $no_place;
	}
	$row   = array(
		'post_title'   => $fields['title'] ?? '',
		'post_content' => $content,
		'post_excerpt' => $fields['excerpt'] ?? '',
		// 'writing' until the hash below: a request that stops in between leaves a note the queue makes again.
		'meta_input'   => array( SN_NOTE_ES_TEXT_HASH => 'writing', '_sn_seo_title' => $fields['seo_title'] ?? '', '_sn_meta_description' => $fields['description'] ?? '' ),
	);
	$row  += $es ? array( 'ID' => $es ) : sn_note_es_new_row( $en, $row['post_title'] );
	if ( ! $es ) {
		$row['meta_input'] += array( SN_LANG_PAIR_META => $en->ID, SN_NOTE_ES_FOLLOWS => '1' );
		foreach ( 'page' === $en->post_type ? array( '_wp_page_template', '_sn_noindex' ) : array() as $key ) {
			$row['meta_input'] += array_filter( array( $key => (string) get_post_meta( $en->ID, $key, true ) ) );
		}
	}
	$no = sn_note_es_brings( array( $content, ...array_values( $fields ) ), array( $was->post_content, ...array_values( sn_note_es_all_fields( $was ) ), ...array_values( sn_note_es_given( $was ) ) ) );
	if ( $no ) {
		return $no;
	}
	$id = sn_note_es_save( $row );
	if ( is_wp_error( $id ) || ! $id ) {
		return is_wp_error( $id ) ? $id : new WP_Error( 'sn_note_es_save', __( 'WordPress did not save the Spanish version.', 'signal-and-noise-tools' ) );
	}
	update_post_meta( $id, SN_NOTE_ES_TEXT_HASH, sn_note_es_hash( $id ) ); // Read back: what was stored, not what was sent.
	update_post_meta( $id, SN_NOTE_ES_CORRECTIONS, (int) $read['applied'] );
	update_post_meta( $id, SN_NOTE_ES_UNAPPLIED, wp_slash( $read['unapplied'] ) );
	sn_note_es_says( (int) $id, $was, $hash, $hidden, sn_note_es_all_fields( $was ) );
	return (int) $id;
}

/** Why an answer may not be stored now that it is here, or null. $was: the English side as it was sent; $had: its Spanish one then; $es: now. */
function sn_note_es_may_store( WP_Post $was, array $hidden, array $made_of, int $had, int $es ): ?WP_Error {
	$en = get_post( $was->ID );
	if ( ! sn_note_es_translatable( $en ) ) {
		return sn_note_es_no_source();
	}
	if ( $had && ! $es ) { // Thrown away meanwhile.
		return sn_note_es_keeps_the_edit();
	}
	return sn_note_es_hides( $en, $made_of, $hidden ) ? new WP_Error( 'sn_note_es_turned', __( 'Part of the original was hidden meanwhile, so it is translated again.', 'signal-and-noise-tools' ) ) : sn_note_es_open( $es );
}

/** Write down which English a Spanish side says now: the one that was sent. $stay: the frames, by block, and the tags, by mark, that the English had where the Spanish one did not follow; $left: the Spanish of texts that left the English, by their mark and that of their tags. */
function sn_note_es_says( int $es_id, WP_Post $was, string $hash, array $hidden, array $fields, array $stay = array(), array $left = array() ): void {
	$more         = array_replace_recursive( sn_note_es_more( $was, $fields ), $stay );
	$more['left'] = array_slice( $left, 0, 50, true ); // ponytail: the last 50 of them, so the row stays small.
	update_post_meta( $es_id, SN_NOTE_ES_SOURCE_TEXTS, sn_note_es_marks( $was->post_content ) ?? array() );
	update_post_meta( $es_id, SN_NOTE_ES_HIDDEN_TEXTS, $hidden );
	update_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, wp_slash( $more ) );
	update_post_meta( $es_id, SN_NOTE_ES_SOURCE_HASH, $hash );
	delete_post_meta( $es_id, SN_NOTE_ES_STALE );
	sn_note_es_release( $was->ID );
}

/** Publish a Spanish note that waits for its English one, once that one is out and hides nothing of it. */
function sn_note_es_release( int $en_id ) {
	$en = get_post( $en_id );
	$es = sn_note_es_any( $en_id );
	if ( ! $es || ! sn_note_es_ready( $en_id ) || ! sn_note_es_leads( $en ) || ! sn_post_text_is_public( $en ) || '1' !== (string) get_post_meta( $es, SN_NOTE_ES_FOLLOWS, true ) || sn_note_es_withheld( $en_id ) ) {
		return;
	}
	// The mark goes in the same save: one that is set while it runs belongs to a note withdrawn meanwhile.
	sn_note_es_save( array( 'ID' => $es, 'post_status' => 'publish', 'post_date' => $en->post_date, 'post_date_gmt' => $en->post_date_gmt, 'edit_date' => true, 'meta_input' => array( SN_NOTE_ES_FOLLOWS => '', SN_NOTE_ES_OUT_AT => time() ) ) );
}
