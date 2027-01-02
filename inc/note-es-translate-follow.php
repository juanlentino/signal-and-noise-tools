<?php
/**
 * Signal & Noise Tools: the notes in Spanish, following the English ones.
 *
 * Scheduling or publishing a note queues it; its Spanish note publishes with
 * it, or as soon as it is ready. A change in the English queues it again. One
 * edited by hand is marked out of date until the queue brings it in line.
 * They share the date. When the English note leaves the site its Spanish one,
 * published or scheduled, goes back to draft, or to the Trash, and returns with
 * it. Once it has been out, one that a person withdrew, put off or threw away
 * does not come out by itself. Nothing here deletes.
 *
 * The Pages follow the same way, but for the date. A coded Page has no queue:
 * it only leaves the site and comes back. One that the owner wrote follows
 * nothing (sn_note_es_leads()).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The English note was saved, or one of its search fields: bring its Spanish
 * side in line. Asking twice does nothing twice.
 *
 * @param int $en_id A post.
 * @return void
 */
function sn_note_es_follow( int $en_id ): void {
	$en = get_post( $en_id );
	if ( ! function_exists( 'sn_note_es_any' ) || ! sn_note_es_leads( $en ) ) {
		return;
	}
	$es   = sn_note_es_any( $en_id );
	$open = sn_note_es_translatable( $en );
	if ( ! sn_post_text_is_public( $en ) || sn_note_es_withheld( $en_id ) ) {
		array_map( 'sn_note_es_hold_back', sn_note_es_out( $en_id ) );
	}
	// Its date is the English one's. A scheduled one keeps the date a person gave it.
	if ( $es && $open && 'post' === $en->post_type && 'future' !== get_post_status( $es ) && $en->post_date_gmt !== get_post( $es )->post_date_gmt ) {
		sn_note_es_save( array( 'ID' => $es, 'post_date' => $en->post_date, 'post_date_gmt' => $en->post_date_gmt, 'edit_date' => true ) );
	}
	if ( 'coded' === sn_lang_page_kind( $en_id ) ) {
		sn_note_es_release( $en_id );
	}
	if ( ! $open || '' === sn_note_es_queue()['state'] || ! sn_note_es_ready( $en_id ) ) {
		return;
	}
	$s = sn_note_es_state( $en_id );
	if ( in_array( $s['state'], array( 'queued', 'working' ), true ) ) {
		sn_note_es_arm(); // Back on the site with its place kept: it is work again.
	}
	if ( ! $es ) {
		if ( ! in_array( $s['state'], array( 'queued', 'working' ), true ) && in_array( $en_id, sn_note_es_pending( $en->post_type ), true ) && ( 'failed' !== $s['state'] || sn_note_es_hash( $en_id ) !== $s['hash'] ) ) {
			sn_note_es_queue_note( $en_id );
		}
		return;
	}
	if ( sn_note_es_hash( $en_id ) === (string) get_post_meta( $es, SN_NOTE_ES_SOURCE_HASH, true ) ) {
		delete_post_meta( $es, SN_NOTE_ES_STALE );
		sn_note_es_release( $en_id );
		return;
	}
	if ( sn_note_es_hand_edited( $es ) ) {
		update_post_meta( $es, SN_NOTE_ES_STALE, '1' ); // Until the queue brings it in line.
		sn_note_es_release( $en_id );
	}
	if ( 'working' !== $s['state'] && ( 'failed' !== $s['state'] || sn_note_es_hash( $en_id ) !== $s['hash'] ) ) {
		sn_note_es_queue_note( $en_id );
	}
}

/**
 * Is something of the Spanish side hidden in English now? One stored before its
 * texts were remembered answers no. A text it was made from is not new among
 * the hidden: one whose dates closed is off the Spanish page too.
 *
 * @param int $en_id English note or Page.
 * @return bool
 */
function sn_note_es_withheld( int $en_id ): bool {
	$en      = get_post( $en_id );
	$es      = $en ? get_post( sn_note_es_any( $en_id ) ) : null;
	$made_of = $es ? get_post_meta( $es->ID, SN_NOTE_ES_SOURCE_TEXTS, true ) : '';
	return is_array( $made_of ) && $made_of && sn_note_es_hides( $en, sn_note_es_still_out( $es, $made_of ), array_merge( $made_of, (array) get_post_meta( $es->ID, SN_NOTE_ES_HIDDEN_TEXTS, true ) ) );
}

/** The post type of an English one's Spanish side. */
function sn_note_es_side_type( int $en_id ): string {
	return 'page' === get_post_type( $en_id ) ? 'page' : SN_NOTE_ES_TYPE;
}

/** Every Spanish note of an English one that is on the site, or will be when its date comes. */
function sn_note_es_out( int $en_id ): array {
	return get_posts( array( 'post_type' => sn_note_es_side_type( $en_id ), 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => SN_LANG_PAIR_META, 'meta_value' => $en_id ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- when an English note is saved off the site.
}

/** A Spanish note that was out comes back with its English one. A scheduled one keeps the mark it had. */
function sn_note_es_will_follow( int $es_id ): void {
	if ( 'publish' === get_post_status( $es_id ) ) {
		update_post_meta( $es_id, SN_NOTE_ES_FOLLOWS, '1' );
	}
}

/** Take a Spanish note off the site until its English one is back. */
function sn_note_es_hold_back( int $es_id ): void {
	sn_note_es_will_follow( $es_id );
	sn_note_es_save( array( 'ID' => $es_id, 'post_status' => 'draft' ) );
}

/**
 * A person saved a Spanish one. What there was to look at in it is decided. One
 * that could not follow is compared again, and if its passages could not be
 * placed, its order is right now. The way to the Trash and back is no such save,
 * and this engine's own saves do not come here (sn_note_es_save()).
 *
 * @param int          $es_id Any post.
 * @param WP_Post|null $after  As it is now.
 * @param WP_Post|null $before As it was.
 */
function sn_note_es_try_again( $es_id, $after = null, $before = null ): void {
	if ( in_array( 'trash', array( $after->post_status ?? '', $before->post_status ?? '' ), true ) ) {
		return;
	}
	if ( sn_note_es_to_look_at( (int) $es_id ) ) {
		$en = sn_lang_en_counterpart( (int) $es_id );
		delete_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED );
		if ( $en && sn_note_es_hash( $en ) === (string) get_post_meta( $es_id, SN_NOTE_ES_SOURCE_HASH, true ) ) {
			update_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, wp_slash( array( 'left' => get_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, true )['left'] ?? array() ) ) ); // Written again with all of its fields: the person has seen those left out.
			sn_note_es_remember( $en, (int) $es_id );
		}
	}
	$en = '1' === (string) get_post_meta( $es_id, SN_NOTE_ES_STALE, true ) ? sn_lang_en_counterpart( (int) $es_id ) : 0;
	if ( ! $en || 'failed' !== sn_note_es_state( $en )['state'] ) {
		return;
	}
	$hash = sn_note_es_hash( $en );
	if ( 'not placed ' . $hash === get_post_meta( $es_id, SN_NOTE_ES_LOOKED, true ) ) {
		update_post_meta( $es_id, SN_NOTE_ES_LOOKED, $hash );
	}
	sn_note_es_queue_note( $en );
}
add_action( 'post_updated', 'sn_note_es_try_again', 10, 3 );

/** A search text of a Spanish one was rewritten by itself: what there was to look at in the one before leaves the list. */
function sn_note_es_look_less( int $es_id ): void {
	$list = (array) ( get_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED, true ) ?: array() );
	$es   = $list ? get_post( $es_id ) : null;
	$has  = $es ? sn_note_es_marks( $es->post_content ) : null;
	if ( null === $has ) {
		return;
	}
	foreach ( array( $es->post_title, $es->post_excerpt, sn_post_settings_get_seo_title( $es_id ), sn_post_settings_get_description( $es_id ) ) as $text ) {
		$has[] = sn_note_es_mark( sn_note_es_plain( esc_html( $text ) ) );
	}
	$left = array_values( array_filter( $list, static fn( $one ) => ! isset( $one['es'] ) || in_array( $one['es'], $has, true ) ) );
	if ( count( $left ) < count( $list ) ) {
		update_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED, wp_slash( $left ) );
	}
}

add_action( 'save_post_post', 'sn_note_es_follow', 20, 1 );
add_action( 'save_post_page', 'sn_note_es_follow', 20, 1 );

/** A Page made unlisted, or listed again, takes its Spanish one with it. Search engines may list a Spanish note or Page only while they may list its English one, so both are cleared from the cache. */
function sn_note_es_follow_noindex( int $en_id ): void {
	if ( ! function_exists( 'sn_note_es_any' ) ) {
		return;
	}
	$es = 'page' === get_post_type( $en_id ) && sn_note_es_leads( get_post( $en_id ) ) ? sn_note_es_any( $en_id ) : 0;
	$is = (string) get_post_meta( $en_id, '_sn_noindex', true );
	if ( $es && '' === $is ) {
		delete_post_meta( $es, '_sn_noindex' );
	} elseif ( $es ) {
		update_post_meta( $es, '_sn_noindex', $is );
	}
	$out = sn_lang_es_counterpart( $en_id );
	if ( $out ) {
		sn_note_es_purge( get_post( $out ), array(), 'page' === get_post_type( $out ) );
		if ( sn_post_is_indexable( $out ) ) {
			sn_indexnow_enqueue( array( get_permalink( $out ) ) ); // Open again: its own save does not come to tell it.
		}
	}
}

// The search title and description are saved on their own, after the post.
foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $sn_note_es_hook ) {
	add_action(
		$sn_note_es_hook,
		static function ( $meta_id, $post_id, $key ) {
			if ( in_array( $key, array( '_sn_seo_title', '_sn_meta_description' ), true ) ) {
				sn_note_es_follow( (int) $post_id );
				sn_note_es_look_less( (int) $post_id );
			} elseif ( '_sn_noindex' === $key ) {
				sn_note_es_follow_noindex( (int) $post_id );
			}
		},
		10,
		3
	);
}
unset( $sn_note_es_hook );

/** Trash follows trash, and back: only a note this put there comes out again. */
function sn_note_es_follow_trash( $new_status, $old_status, $post ): void {
	if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) || $new_status === $old_status || ! function_exists( 'sn_note_es_any' ) ) {
		return;
	}
	if ( 'trash' === $new_status && sn_note_es_leads( $post ) ) {
		foreach ( array_unique( array_filter( array( sn_note_es_any( $post->ID ), ...sn_note_es_out( $post->ID ) ) ) ) as $es ) {
			sn_note_es_will_follow( $es );
			update_post_meta( $es, SN_NOTE_ES_TRASHED, '1' );
			wp_trash_post( $es );
		}
	} elseif ( 'trash' === $old_status ) {
		foreach ( get_posts( array( 'post_type' => sn_note_es_side_type( $post->ID ), 'post_status' => 'trash', 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => SN_LANG_PAIR_META, 'meta_value' => $post->ID ) ) as $es ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- one note taken out of the Trash by hand.
			if ( '1' === (string) get_post_meta( $es, SN_NOTE_ES_TRASHED, true ) ) {
				delete_post_meta( $es, SN_NOTE_ES_TRASHED );
				wp_untrash_post( $es );
			}
		}
	}
}
add_action( 'transition_post_status', 'sn_note_es_follow_trash', 20, 3 );

// Deleted without the Trash (REST, WP-CLI): the Spanish one may not stay on the site alone.
add_action(
	'before_delete_post',
	static function ( $id ) {
		if ( function_exists( 'sn_note_es_any' ) && sn_note_es_leads( get_post( $id ) ) ) {
			array_map( 'sn_note_es_hold_back', sn_note_es_out( (int) $id ) );
		}
	}
);
