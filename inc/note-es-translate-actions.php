<?php
/**
 * Signal & Noise Tools: the notes in Spanish, what a person can ask for one
 * note: translate it again, mark it as read, mark it as unread. The list
 * table, its bulk menu and the ability signal-noise/spanish-notes all come
 * here, so there is one rule.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Do one thing to one note, or say what would happen.
 *
 * @param string $do    again | read | unread.
 * @param int    $en_id English note.
 * @param bool   $dry   Change nothing.
 * @return array{done:bool,code:string} done: it was changed, or would be. The words of a code: sn_note_es_act_words().
 */
function sn_note_es_act( string $do, int $en_id, bool $dry = false ): array {
	$es = sn_note_es_any( $en_id );
	if ( 'again' === $do ) {
		$code = sn_note_es_again_code( $en_id, $es );
		$done = in_array( $code, array( 'queued', 'queued_stopped' ), true );
		if ( $done && ! $dry ) {
			sn_note_es_queue_note( $en_id );
		}
		return array( 'done' => $done, 'code' => $code );
	}
	if ( ! $es ) {
		return array( 'done' => false, 'code' => 'none' );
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

/** Can this note be translated again, and if not, why? */
function sn_note_es_again_code( int $en_id, int $es_id ): string {
	$queue = sn_note_es_queue()['state'];
	if ( ! sn_note_es_translatable( get_post( $en_id ) ) ) {
		return 'not_open';
	}
	if ( ! sn_note_es_ready() ) {
		return 'theme';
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

/** What a code says; '' for one that is not known. */
function sn_note_es_act_words( string $code ): string {
	$words = array(
		'queued'         => __( 'In the queue for a new translation.', 'signal-and-noise-tools' ),
		'queued_stopped' => __( 'In the queue for a new translation. The queue is stopped, so it waits until you start it.', 'signal-and-noise-tools' ),
		'read'           => __( 'Marked as read.', 'signal-and-noise-tools' ),
		'unread'         => __( 'Marked as unread.', 'signal-and-noise-tools' ),
		'already_read'   => __( 'Already marked as read. Nothing changed.', 'signal-and-noise-tools' ),
		'already_unread' => __( 'Not marked as read before either. Nothing changed.', 'signal-and-noise-tools' ),
		'none'           => __( 'There is no Spanish note for it. Nothing changed.', 'signal-and-noise-tools' ),
		'not_open'       => __( 'The original is not a published or scheduled note. Nothing changed.', 'signal-and-noise-tools' ),
		'theme'          => __( 'The installed theme cannot show the notes in Spanish yet. Nothing changed.', 'signal-and-noise-tools' ),
		'not_started'    => __( 'The translation was never started. Start it first, in S&N Home, Content, Notes in Spanish.', 'signal-and-noise-tools' ),
		'hand'           => __( 'The Spanish note was edited by hand, so it stays as it is. To start again, move it to the Trash first.', 'signal-and-noise-tools' ),
		'waiting'        => __( 'Already in the queue. Nothing changed.', 'signal-and-noise-tools' ),
	);
	return $words[ $code ] ?? '';
}
