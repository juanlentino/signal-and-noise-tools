<?php
/**
 * Signal & Noise Tools: the notes in Spanish, storing one.
 *
 * Two hashes on a Spanish note say what may happen to it: of the English it
 * was made from, and of what the engine wrote. When the second no longer
 * matches, a person edited it, and it is never written over.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_SOURCE_HASH = '_sn_es_source_hash'; // The English it was made from.
const SN_NOTE_ES_TEXT_HASH   = '_sn_es_text_hash';   // What the engine wrote.
const SN_NOTE_ES_STALE       = '_sn_es_stale';       // '1': the English changed and this one was edited by hand.
const SN_NOTE_ES_CORRECTIONS = '_sn_es_corrections'; // How many texts the two readings corrected.
const SN_NOTE_ES_UNAPPLIED   = '_sn_es_unapplied';   // What a person should look at: { n, reason }.
const SN_NOTE_ES_FOLLOWS     = '_sn_es_follows';     // '1': a draft that waits for its English note.
const SN_NOTE_ES_TRASHED     = '_sn_es_trashed';     // '1': in the Trash because its English note is.

/**
 * A note as one hash: its fields and its whole markup, so a picture, a drawing
 * or a setting of a block counts as much as a word. The same markup saved in
 * another way (space, entities, the end of an empty tag) does not change it.
 *
 * @param int $id A note in either language.
 * @return string
 */
function sn_note_es_hash( int $id ): string {
	$post = get_post( $id );
	return sn_note_es_hash_of( array( $post->post_title, $post->post_excerpt, sn_post_settings_get_seo_title( $id ), sn_post_settings_get_description( $id ), $post->post_content ) );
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
	try {
		return isset( $row['ID'] ) ? wp_update_post( wp_slash( $row ), true ) : wp_insert_post( wp_slash( $row ), true );
	} finally {
		if ( $filtered ) {
			kses_init_filters();
		}
	}
}

/**
 * Store a translation that passed every check.
 *
 * @param WP_Post  $en    English note, as it was read.
 * @param string   $hash  Its hash at that moment.
 * @param string[] $names The fields that lead the texts.
 * @param array    $read  From sn_note_es_review().
 * @param int      $had   Its Spanish note at that moment, or 0.
 * @return int|WP_Error
 */
function sn_note_es_store( WP_Post $en, $hash, array $names, array $read, int $had ) {
	$fields  = array_map( static fn( $t ) => sanitize_text_field( sn_note_es_decode( $t ) ), array_combine( $names, array_slice( $read['texts'], 0, count( $names ) ) ) );
	$content = sn_note_es_put( $en->post_content, array_slice( $read['texts'], count( $names ) ) );
	if ( is_wp_error( $content ) ) {
		return $content;
	}
	$es = sn_note_es_look_again( $en->ID );
	$en = get_post( $en->ID );
	if ( ! sn_note_es_translatable( $en ) ) {
		return sn_note_es_no_source();
	}
	if ( ( $had && ! $es ) || sn_note_es_hand_edited( $es ) ) { // Thrown away or edited while the answer was on its way.
		return sn_note_es_keeps_the_edit();
	}
	$known = sn_note_es_known_excerpt( $en->post_name );
	$row   = array(
		'post_title'   => $fields['title'] ?? '',
		'post_content' => $content,
		'post_excerpt' => '' !== $known ? $known : ( $fields['excerpt'] ?? '' ),
		// 'writing' until the hash below: a request that stops in between leaves a note the queue makes again.
		'meta_input'   => array( SN_NOTE_ES_TEXT_HASH => 'writing', '_sn_seo_title' => $fields['seo_title'] ?? '', '_sn_meta_description' => $fields['description'] ?? '' ),
	);
	$row  += $es ? array( 'ID' => $es ) : array(
		'post_type'      => SN_NOTE_ES_TYPE,
		'post_status'    => 'draft',
		'post_name'      => sanitize_title( $row['post_title'] ),
		'post_author'    => (int) $en->post_author,
		'post_date'      => $en->post_date,
		'post_date_gmt'  => $en->post_date_gmt,
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	);
	if ( ! $es ) {
		$row['meta_input'] += array( SN_LANG_PAIR_META => $en->ID, SN_NOTE_ES_FOLLOWS => '1' );
	} elseif ( sn_note_es_is_read( $es ) && sn_note_es_hash( $es ) !== sn_note_es_hash_of( array( $row['post_title'], $row['post_excerpt'], $row['meta_input']['_sn_seo_title'], $row['meta_input']['_sn_meta_description'], $content ) ) ) {
		$row['meta_input']['_sn_es_read'] = ''; // In the same save: what hears of it tells search engines about a note that was read.
	}
	$id = sn_note_es_save( $row );
	if ( is_wp_error( $id ) || ! $id ) {
		return is_wp_error( $id ) ? $id : new WP_Error( 'sn_note_es_save', __( 'WordPress did not save the Spanish note.', 'signal-and-noise-tools' ) );
	}
	update_post_meta( $id, SN_NOTE_ES_SOURCE_HASH, $hash );
	update_post_meta( $id, SN_NOTE_ES_TEXT_HASH, sn_note_es_hash( $id ) ); // Read back: what was stored, not what was sent.
	update_post_meta( $id, SN_NOTE_ES_CORRECTIONS, (int) $read['applied'] );
	update_post_meta( $id, SN_NOTE_ES_UNAPPLIED, wp_slash( $read['unapplied'] ) );
	delete_post_meta( $id, SN_NOTE_ES_STALE );
	sn_note_es_release( $en->ID );
	return (int) $id;
}

/** Publish a Spanish note that waits for its English one, once that one is out. */
function sn_note_es_release( int $en_id ) {
	$en = get_post( $en_id );
	$es = sn_note_es_any( $en_id );
	if ( ! $es || ! sn_note_es_ready() || ! sn_note_es_translatable( $en ) || 'publish' !== $en->post_status || '1' !== (string) get_post_meta( $es, SN_NOTE_ES_FOLLOWS, true ) ) {
		return;
	}
	// The mark goes in the same save: one that is set while it runs belongs to a note withdrawn meanwhile.
	sn_note_es_save( array( 'ID' => $es, 'post_status' => 'publish', 'post_date' => $en->post_date, 'post_date_gmt' => $en->post_date_gmt, 'edit_date' => true, 'meta_input' => array( SN_NOTE_ES_FOLLOWS => '' ) ) );
}
