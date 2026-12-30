<?php
/**
 * Signal & Noise Tools: the notes in Spanish, where each one stands.
 *
 * The state sits on the English note, in two rows: `_sn_es_state` (queued,
 * working, done, failed) to look notes up by, and `_sn_es_state_info` (the
 * reason, the time, how often it was tried). Notes that were never queued have
 * neither.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_STATE = '_sn_es_state';
const SN_NOTE_ES_INFO  = '_sn_es_state_info';

/**
 * @param int $en_id English note.
 * @return array{state:string,reason:string,at:int,tries:int,seen:int,hash:string}
 */
function sn_note_es_state( int $en_id ): array {
	$info = get_post_meta( $en_id, SN_NOTE_ES_INFO, true );
	return array( 'state' => (string) get_post_meta( $en_id, SN_NOTE_ES_STATE, true ) ) + ( is_array( $info ) ? $info : array() ) + array( 'reason' => '', 'at' => 0, 'tries' => 0, 'seen' => 0, 'hash' => '' );
}

/** Write a state with what goes with it; the time is now. */
function sn_note_es_set_state( int $en_id, string $state, array $info = array() ): void {
	update_post_meta( $en_id, SN_NOTE_ES_INFO, wp_slash( array( 'at' => time() ) + $info ) );
	update_post_meta( $en_id, SN_NOTE_ES_STATE, $state );
}

/**
 * Both notes and the queue as they are stored now. A pass waits for minutes and
 * WordPress answers from what the request read before, so whoever decides or
 * writes after the wait calls this first.
 *
 * @param int $en_id English note.
 * @return int Its Spanish note, or 0.
 */
function sn_note_es_look_again( int $en_id ): int {
	clean_post_cache( $en_id );
	$es = sn_note_es_any( $en_id );
	if ( $es ) {
		clean_post_cache( $es );
	}
	wp_cache_delete( SN_NOTE_ES_QUEUE, 'options' );
	wp_cache_delete( 'alloptions', 'options' ); // The booked events, which are stored as one list.
	return $es;
}

/**
 * Notes in one state, in the order they are taken: those tried least first,
 * then the published ones from the newest, then the scheduled ones from the
 * next to publish.
 *
 * @param string $state State.
 * @return int[]
 */
function sn_note_es_ids( string $state ): array {
	$posts = array_filter( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true, 'meta_key' => SN_NOTE_ES_STATE, 'meta_value' => $state ) ), 'sn_note_es_translatable' ); // phpcs:ignore WordPress.DB.SlowDBQuery -- admin and cron only, about a hundred notes.
	$place = static function ( $p ) {
		$date = (int) strtotime( $p->post_date_gmt );
		return array( sn_note_es_state( $p->ID )['tries'], (int) ( 'future' === $p->post_status ), 'future' === $p->post_status ? $date : -$date );
	};
	usort( $posts, static fn( $a, $b ) => $place( $a ) <=> $place( $b ) );
	return array_map( static fn( $p ) => (int) $p->ID, $posts );
}

/**
 * Notes a Start would take: with no Spanish note, waiting, or failed. A
 * Spanish note that a person moved to the Trash is not made again.
 *
 * @return int[]
 */
function sn_note_es_pending(): array {
	$trashed = array();
	foreach ( get_posts( array( 'post_type' => SN_NOTE_ES_TYPE, 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ) as $id ) {
		$trashed[ (int) get_post_meta( $id, SN_LANG_PAIR_META, true ) ] = true;
	}
	$out = array();
	foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) ) as $post ) {
		$waits = in_array( sn_note_es_state( $post->ID )['state'], array( 'queued', 'working', 'failed' ), true );
		if ( sn_note_es_translatable( $post ) && ( $waits || ( ! sn_note_es_any( $post->ID ) && ! isset( $trashed[ $post->ID ] ) ) ) ) {
			$out[] = (int) $post->ID;
		}
	}
	return $out;
}
