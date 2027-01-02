<?php
/**
 * Signal & Noise Tools: the edge cache and the notes in Spanish.
 *
 * A Spanish note and its English note name each other (the switch, hreflang),
 * so a change to one clears both, and the lists. The sending is
 * inc/cloudflare-purge*.php's.
 *
 * The date a page sends moves first, so whoever holds the page from before the
 * change, a browser or the edge, gets the new one when it asks again. That is
 * WordPress's own answer, so it does not wait for an edge to be set up.
 *
 * A Page in Spanish clears the edge as any Page does when it is saved; what is
 * here for it is the date, when it comes out or leaves.
 *
 * Loaded by inc/note-es.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Clear a Spanish note, the lists and its English note; or a Spanish Page. A change to what other
 * pages show of it clears every page, as an English note's does: /notas/ and
 * /inicio/ show it, and the search list of each Spanish page links to it.
 *
 * @param WP_Post   $post  The note as the edge knows it: published.
 * @param WP_Post[] $more  The same note under another address it had.
 * @param bool      $shown Other pages show the change.
 */
function sn_note_es_purge( $post, array $more = array(), $shown = false ) {
	if ( $shown ) {
		sn_seo_record_render_change();
	} else {
		update_post_meta( $post->ID, '_sn_head_touched', time() ); // sn_seo_singular_last_modified_gmt() reads it for both notes.
	}
	if ( ! sn_cf_is_configured() ) {
		return;
	}
	$original = sn_lang_en_counterpart( (int) $post->ID );
	if ( ! $shown && 'page' !== $post->post_type && sn_cf_note_tags_supported() ) {
		sn_cf_purge_note( $post->ID, $post, array_filter( array( $original ) ) ); // Both notes' tags and the lists', its sitemap, and the check after.
	} else {
		sn_cf_purge_post_copies( $post->ID, $post );
	}
	$urls = array_map( 'get_permalink', array_merge( array( $post ), $more ) );
	if ( $original ) {
		$urls[] = get_permalink( $original );
	}
	sn_cf_purge_urls( array_values( array_unique( $urls ) ) );
}

/**
 * wp_after_insert_post: a Spanish note that is or was published; or an English
 * note, whose own save handler clears the rest.
 *
 * @param int          $post_id Post id.
 * @param WP_Post      $post    The post as saved.
 * @param bool         $update  Unused.
 * @param WP_Post|null $before  The post before the save.
 */
function sn_note_es_purge_on_save( $post_id, $post, $update, $before ) {
	if ( 'post' === $post->post_type ) {
		$es = sn_cf_is_configured() ? sn_note_es_for( (int) $post_id ) : 0;
		if ( $es ) {
			sn_cf_purge_urls( array( get_permalink( $es ) ) );
		}
		return;
	}
	if ( SN_NOTE_ES_TYPE !== $post->post_type ) {
		return;
	}
	$was = $before instanceof WP_Post && 'publish' === $before->post_status;
	if ( 'publish' === $post->post_status ) {
		sn_note_es_purge( $post, $was ? array( $before ) : array(), ! $was || sn_cf_listed_fields( $before, array() ) !== sn_cf_listed_fields( $post, array() ) );
	} elseif ( $was ) {
		sn_note_es_purge( $before, array(), true ); // The address it had while it was published.
	}
}
add_action( 'wp_after_insert_post', 'sn_note_es_purge_on_save', 31, 4 );

add_action(
	'wp_after_insert_post',
	static function ( $post_id, $post, $update, $before ) {
		$was = $before instanceof WP_Post && 'publish' === $before->post_status;
		if ( 'page' === $post->post_type && $was !== ( 'publish' === $post->post_status ) && sn_lang_en_counterpart( (int) $post_id ) ) {
			sn_seo_record_render_change(); // The switch of its English Page, and every link to it, says something else now.
		}
	},
	29, // Before the edge is cleared (30).
	4
);

add_action(
	'after_delete_post',
	function ( $post_id, $post ) {
		if ( SN_NOTE_ES_TYPE === $post->post_type && 'publish' === $post->post_status ) {
			sn_note_es_purge( $post, array(), true );
		}
	},
	31,
	2
);

/**
 * Once, after the update that opened them: the notes and Pages that waited for
 * the owner's mark are in search now. Every page is dated and cleared, since the
 * English ones name them in hreflang, and IndexNow gets one list, of those that
 * were closed before and are open now.
 */
function sn_note_es_open_once(): void {
	$done = (array) get_option( SN_LANG_SEED_OPT, array() );
	if ( isset( $done['opened'] ) || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( SN_LANG_SEED_OPT, array( 'opened' => time() ) + $done, false );
	$public = array( 'publish' );
	$new    = array_filter( sn_note_es_map( $public ) + sn_note_es_map( $public, 'page' ), static fn( $es, $en ) => sn_note_es_waited( $es, $en ) && sn_post_is_indexable( $es ), ARRAY_FILTER_USE_BOTH );
	if ( $new ) {
		sn_seo_record_render_change();
		sn_cf_purge_tag( 'spanish' );
		sn_indexnow_enqueue( array_map( 'get_permalink', array_values( $new ) ) );
	}
}
add_action( 'admin_init', 'sn_note_es_open_once', 22 ); // After the queue took its own.

/** Did it wait for the owner's mark before that update? The old marks (`_sn_es_read`) are only read here, and stay. A pillar and the research pages never waited. */
function sn_note_es_waited( int $es, int $en ): bool {
	return sn_note_es_is_ours( $es ) && '1' !== (string) get_post_meta( $es, '_sn_es_read', true )
		&& ( 'page' !== get_post_type( $en ) || ( '1' !== (string) get_post_meta( $en, '_sn_pillar', true ) && 0 !== strpos( get_page_uri( $en ) . '/', 'provenance/' ) ) );
}

const SN_NOTE_ES_OUT_AT = '_sn_es_out_at'; // When a Spanish one went out, as unix time: its date is the English one's.

/** When a Spanish one opened to search engines, as unix time: when it went out, or with that update when it waited for it. 0 for one with no such time, whose date says it. */
function sn_note_es_open_since( int $id ): int {
	$en = sn_lang_en_counterpart( $id );
	if ( ! $en ) {
		return 0;
	}
	$done = sn_note_es_waited( $id, $en ) ? (array) get_option( SN_LANG_SEED_OPT, array() ) : array();
	return max( (int) get_post_meta( $id, SN_NOTE_ES_OUT_AT, true ), (int) ( $done['opened'] ?? 0 ) );
}
