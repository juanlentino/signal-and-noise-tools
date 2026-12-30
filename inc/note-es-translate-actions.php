<?php
/**
 * Signal & Noise Tools: the notes in Spanish, what a person can ask for one
 * note or Page: translate it again, mark it as read, mark it as unread. The
 * list tables, the bulk menu and the ability signal-noise/spanish-notes all
 * come here, so there is one rule.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Do one thing to one note or Page, or say what would happen.
 *
 * @param string $do    again | read | unread.
 * @param int    $en_id English note or Page.
 * @param bool   $dry   Change nothing.
 * @return array{done:bool,code:string} done: it was changed, or would be. The words of a code: sn_note_es_act_words().
 */
function sn_note_es_act( string $do, int $en_id, bool $dry = false ): array {
	$es = sn_note_es_any( $en_id );
	if ( 'again' === $do ) {
		$code = sn_note_es_again_code( $en_id, $es );
		$done = in_array( $code, array( 'queued', 'queued_stopped', 'made' ), true );
		if ( 'made' === $code && ! $dry && ! sn_note_es_seed_again( $en_id ) ) {
			return array( 'done' => false, 'code' => 'address' );
		}
		if ( 'made' !== $code && $done && ! $dry ) {
			sn_note_es_queue_note( $en_id );
		}
		return array( 'done' => $done, 'code' => $code );
	}
	if ( ! $es ) {
		return array( 'done' => false, 'code' => 'none' );
	}
	if ( 'page' === get_post_type( $es ) && ! sn_lang_page_is_made( $es ) ) {
		return array( 'done' => false, 'code' => 'no_mark' );
	}
	$read = 'read' === $do;
	if ( sn_note_es_is_read( $es ) === $read ) {
		return array( 'done' => false, 'code' => $read ? 'already_read' : 'already_unread' );
	}
	if ( ! $dry ) {
		sn_note_es_set_read( $es, $read );
	}
	return array( 'done' => true, 'code' => $read ? 'read' : 'unread' );
}

/** The owner's mark, on or off. */
function sn_note_es_set_read( int $es_id, bool $read ): void {
	if ( $read ) {
		update_post_meta( $es_id, '_sn_es_read', '1' );
	} else {
		delete_post_meta( $es_id, '_sn_es_read' );
	}
}

/** Can this be translated again, or a Page that code prints be made, and if not, why? */
function sn_note_es_again_code( int $en_id, int $es_id ): string {
	$queue = sn_note_es_queue()['state'];
	$kind  = sn_lang_en_counterpart( $en_id ) ? '' : sn_lang_page_kind( $en_id );
	if ( 'written' === $kind || ( 'coded' === $kind && $es_id ) ) {
		return $kind;
	}
	if ( 'coded' === $kind ? ! sn_post_text_is_public( get_post( $en_id ) ) : ! sn_note_es_translatable( get_post( $en_id ) ) ) {
		return 'not_open';
	}
	if ( ! sn_note_es_ready( $en_id ) ) {
		return 'theme';
	}
	if ( 'coded' === $kind ) {
		return '' === sn_lang_address_refusal( sn_lang_page_row( $en_id )['path'], $en_id ) ? 'made' : 'address';
	}
	if ( '' === $queue ) {
		return 'not_started';
	}
	if ( sn_note_es_hand_edited( $es_id ) ) {
		return 'hand';
	}
	if ( in_array( sn_note_es_state( $en_id )['state'], array( 'queued', 'working' ), true ) ) {
		return 'waiting';
	}
	return 'on' === $queue ? 'queued' : 'queued_stopped';
}

/**
 * Let the seed try one coded Page once more: it keeps what it did, and what it
 * could not do, and never comes back to either.
 *
 * @param int $en_id English Page of the map.
 * @return bool It is there now.
 */
function sn_note_es_seed_again( int $en_id ): bool {
	$path = sn_lang_page_row( $en_id )['path'];
	$kept = (array) get_option( SN_LANG_SEED_OPT, array() );
	unset( $kept['created'][ $path ], $kept['skipped'][ $path ] );
	update_option( SN_LANG_SEED_OPT, $kept, false );
	sn_lang_seed_pages();
	return sn_note_es_any( $en_id ) > 0;
}

/** What a code says; '' for one that is not known. */
function sn_note_es_act_words( string $code ): string {
	$words = array(
		'queued'         => __( 'In the queue for a new translation.', 'signal-and-noise-tools' ),
		'queued_stopped' => __( 'In the queue for a new translation. The queue is stopped, so it waits until you start it.', 'signal-and-noise-tools' ),
		'read'           => __( 'Marked as read.', 'signal-and-noise-tools' ),
		'unread'         => __( 'Marked as unread.', 'signal-and-noise-tools' ),
		'already_read'   => __( 'Already marked as read. Nothing changed.', 'signal-and-noise-tools' ),
		'already_unread' => __( 'Not marked as read before either. Nothing changed.', 'signal-and-noise-tools' ),
		'none'           => __( 'There is no Spanish version of it. Nothing changed.', 'signal-and-noise-tools' ),
		'not_open'       => __( 'The original is not a published or scheduled note, nor a published page that has a Spanish version. Nothing changed.', 'signal-and-noise-tools' ),
		'theme'          => __( 'The installed theme cannot show it in Spanish yet. Nothing changed.', 'signal-and-noise-tools' ),
		'not_started'    => __( 'The translation was never started. Start it first, in S&N Home, Content, Notes in Spanish.', 'signal-and-noise-tools' ),
		'hand'           => __( 'The Spanish version was edited by hand, so it stays as it is. To start again, move it to the Trash first.', 'signal-and-noise-tools' ),
		'waiting'        => __( 'Already in the queue. Nothing changed.', 'signal-and-noise-tools' ),
		'no_mark'        => __( 'Only a page that the engine translated waits to be read. Nothing changed.', 'signal-and-noise-tools' ),
		'written'        => __( 'You wrote the Spanish page, so it is never translated over. Nothing changed.', 'signal-and-noise-tools' ),
		'coded'          => __( 'The Spanish page is there, and code prints its words: there is nothing to translate. Nothing changed.', 'signal-and-noise-tools' ),
		'made'           => __( 'The Spanish page is published.', 'signal-and-noise-tools' ),
		'address'        => __( 'The Spanish page cannot be made at its address: another page, a media file or a redirect is there, or its parent page is missing. Nothing changed.', 'signal-and-noise-tools' ),
	);
	return $words[ $code ] ?? '';
}
