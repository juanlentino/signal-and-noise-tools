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
 * next to publish, then the Pages, in the order of the map, while the theme can
 * show them.
 *
 * @param string $state State.
 * @return int[]
 */
function sn_note_es_ids( string $state ): array {
	$posts = array_filter( get_posts( array( 'post_type' => sn_lang_pages_ready() ? array( 'post', 'page' ) : 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true, 'meta_key' => SN_NOTE_ES_STATE, 'meta_value' => $state ) ), 'sn_note_es_translatable' ); // phpcs:ignore WordPress.DB.SlowDBQuery -- admin and cron only, about a hundred notes.
	$pages = in_array( 'page', array_column( $posts, 'post_type' ), true ) ? array_flip( sn_note_es_pages() ) : array(); // Looked up one by one, so only for a Page to place.
	$place = static function ( $p ) use ( $pages ) {
		if ( isset( $pages[ $p->ID ] ) ) {
			return array( sn_note_es_state( $p->ID )['tries'], 2, $pages[ $p->ID ] );
		}
		$date = (int) strtotime( $p->post_date_gmt );
		return array( sn_note_es_state( $p->ID )['tries'], (int) ( 'future' === $p->post_status ), 'future' === $p->post_status ? $date : -$date );
	};
	usort( $posts, static fn( $a, $b ) => $place( $a ) <=> $place( $b ) );
	return array_map( static fn( $p ) => (int) $p->ID, $posts );
}

/** What a check left in a Spanish one for a person to look at, in words. @return string[] */
function sn_note_es_to_look_at( int $es_id ): array {
	return array_column( (array) ( get_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED, true ) ?: array() ), 'reason' );
}

/** Is the text of a Spanish one not for anybody yet: a draft of a person, a private one, or one with a password? One that waits for its English one is not meant. */
function sn_note_es_is_closed( WP_Post $es ): bool {
	return '' !== $es->post_password || ( ! in_array( $es->post_status, array( 'publish', 'future' ), true ) && '1' !== (string) get_post_meta( $es->ID, SN_NOTE_ES_FOLLOWS, true ) );
}

/** Does it wait for a person to put its Spanish one in order, or to publish it? Until that one is saved, or the English changes, a new try ends the same way: sn_note_es_try_again() takes it then. */
function sn_note_es_needs_person( int $en_id ): bool {
	$id = 'failed' === sn_note_es_state( $en_id )['state'] ? sn_note_es_any( $en_id ) : 0;
	$es = $id ? get_post( $id ) : null;
	return $es && ( 'not placed ' . sn_note_es_hash( $en_id ) === get_post_meta( $es->ID, SN_NOTE_ES_LOOKED, true ) || ( sn_note_es_hand_edited( $es->ID ) && sn_note_es_is_closed( $es ) ) );
}

/** Why a Page with no Spanish one waits for its parent, or null when it does not. */
function sn_note_es_no_parent( int $en_id ): ?WP_Error {
	$why = sn_note_es_any( $en_id ) ? null : sn_note_es_no_place( get_post( $en_id ) );
	return $why && 'sn_note_es_parent' === $why->get_error_code() ? $why : null;
}

/**
 * Why a Spanish one waits while a person has it open in the editor, or null:
 * what that person saves next would undo what is written now. Not
 * wp_check_post_lock(), which leaves out the user who asks.
 */
function sn_note_es_open( int $es_id ): ?WP_Error {
	$lock = $es_id ? (int) get_post_meta( $es_id, '_edit_lock', true ) : 0; // "time:user"; the editor renews it, and core lets it go after 150 seconds.
	return $lock > time() - 150 ? new WP_Error( 'sn_note_es_open', __( 'The Spanish one is open in the editor.', 'signal-and-noise-tools' ) ) : null;
}

/**
 * Is it in the queue below a parent that no pass is about to make: one that
 * failed, one in the Trash, or one the owner writes? It keeps its place, and is
 * work again once that parent is there or in the queue.
 */
function sn_note_es_is_held( int $en_id ): bool {
	if ( 'queued' !== sn_note_es_state( $en_id )['state'] || ! sn_note_es_no_parent( $en_id ) ) {
		return false;
	}
	$parent = (int) get_post( $en_id )->post_parent;
	return ! sn_note_es_translatable( get_post( $parent ) ) || ! in_array( sn_note_es_state( $parent )['state'], array( 'queued', 'working' ), true );
}

/**
 * Notes a Start would take: with no Spanish note, waiting, or failed. A
 * Spanish note that a person moved to the Trash is not made again. A Page that
 * is held goes with its parent, or not at all. One that waits for a person is
 * not taken either.
 *
 * @param string $type 'post', or 'page' for the Pages.
 * @return int[]
 */
function sn_note_es_pending( string $type = 'post' ): array {
	if ( 'page' === $type && ! sn_lang_pages_ready() ) {
		return array();
	}
	$trashed = array();
	foreach ( get_posts( array( 'post_type' => 'page' === $type ? 'page' : SN_NOTE_ES_TYPE, 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true ) ) as $id ) {
		$trashed[ (int) get_post_meta( $id, SN_LANG_PAIR_META, true ) ] = true;
	}
	$out = array();
	$posts = 'page' === $type ? array_map( 'get_post', sn_note_es_pages() ) : get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) );
	foreach ( $posts as $post ) {
		$waits = in_array( sn_note_es_state( $post->ID )['state'], array( 'queued', 'working', 'failed' ), true );
		if ( ( sn_note_es_is_held( $post->ID ) && ! in_array( (int) $post->post_parent, $out, true ) ) || sn_note_es_needs_person( $post->ID ) ) {
			continue;
		}
		if ( sn_note_es_translatable( $post ) && ( $waits || ( ! sn_note_es_any( $post->ID ) && ! isset( $trashed[ $post->ID ] ) ) ) ) {
			$out[] = (int) $post->ID;
		}
	}
	return $out;
}
