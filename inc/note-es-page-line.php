<?php
/**
 * Signal & Noise Tools: where the Spanish Page of an English one stands, in one
 * line, for the forms of S&N > Content that write the English one.
 *
 * Loaded by inc/note-es-translate.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The state, its words, and the Spanish address when it is published. The
 * words are plain text: whoever paints them escapes them and makes the link.
 *
 * @param int $en_page_id English Page id.
 * @return array{state:string,text:string,url:string} state: off | failed | edited | working | done | none.
 */
function sn_note_es_page_line( int $en_page_id ): array {
	$es    = sn_note_es_any( $en_page_id );
	$is    = sn_note_es_state( $en_page_id );
	$live  = $es && 'publish' === get_post_status( $es );
	$state = 'none';
	if ( ! sn_lang_pages_ready() ) {
		$state = 'off';
	} elseif ( 'failed' === $is['state'] ) {
		$state = 'failed';
	} elseif ( in_array( $is['state'], array( 'queued', 'working' ), true ) ) {
		$state = 'working';
	} elseif ( $es && '1' === (string) get_post_meta( $es, SN_NOTE_ES_STALE, true ) ) { // Only ever set on one edited by hand.
		$state = 'edited';
	} elseif ( $live ) {
		$state = 'done';
	}
	$look  = sn_note_es_to_look_at( $es );
	$words = array(
		'off'     => __( 'The installed theme cannot show this page in Spanish yet.', 'signal-and-noise-tools' ),
		/* translators: %s: the reason. */
		'failed'  => sprintf( __( 'The Spanish page was not updated: %s', 'signal-and-noise-tools' ), $is['reason'] ),
		'edited'  => __( 'The Spanish page was edited by hand and is out of date.', 'signal-and-noise-tools' ),
		'working' => rtrim( ( sn_note_es_hand_edited( $es ) ? __( 'The Spanish page was edited by hand, and the texts that changed are being checked.', 'signal-and-noise-tools' ) : __( 'The Spanish page is being translated.', 'signal-and-noise-tools' ) ) . ' ' . sn_note_es_waits_for( $is['reason'] ) ),
		'done'    => $look && sn_note_es_hand_edited( $es )
			/* translators: %s: what to look at. */
			? sprintf( __( 'The Spanish page has something for you to look at. %s', 'signal-and-noise-tools' ), implode( ' ', $look ) )
			: __( 'The Spanish page is up to date.', 'signal-and-noise-tools' ),
		'none'    => __( 'This page has no Spanish version yet.', 'signal-and-noise-tools' ),
	);
	return array( 'state' => $state, 'text' => $words[ $state ], 'url' => $live ? (string) get_permalink( $es ) : '' );
}

/**
 * What one in the queue waits for, or '' when it is only its turn.
 *
 * @param string $reason Its own reason, kept with its state.
 */
function sn_note_es_waits_for( string $reason ): string {
	$queue = sn_note_es_queue();
	if ( '' === $queue['state'] ) {
		return __( 'It waits until you press Start in Notes in Spanish.', 'signal-and-noise-tools' );
	}
	if ( 'stopped' === $queue['state'] ) {
		return __( 'The queue is stopped, so it waits until you start it.', 'signal-and-noise-tools' );
	}
	if ( '' !== $queue['reason'] ) {
		/* translators: %s: the reason. */
		return sprintf( __( 'On hold: %s', 'signal-and-noise-tools' ), $queue['reason'] );
	}
	/* translators: %s: the reason. */
	return '' === $reason ? '' : sprintf( __( 'It waits: %s', 'signal-and-noise-tools' ), $reason );
}
