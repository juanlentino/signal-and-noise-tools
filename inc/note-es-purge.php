<?php
/**
 * Signal & Noise Tools: the edge cache and the notes in Spanish.
 *
 * A Spanish note and its English note name each other (the switch, hreflang),
 * so a change to one clears both, and the lists. The read mark changes what
 * both pages tell search engines without a save, so it clears them as well,
 * and tells IndexNow. The sending is inc/cloudflare-purge*.php's.
 *
 * The date a page sends moves first, so whoever holds the page from before the
 * change, a browser or the edge, gets the new one when it asks again. That is
 * WordPress's own answer, so it does not wait for an edge to be set up.
 *
 * A Page in Spanish clears the edge as any Page does when it is saved; what is
 * here for it is the date, when it comes out or leaves, and the read mark.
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
			delete_post_meta( $post_id, '_sn_head_touched' ); // Core takes the rows one by one, and the read mark's going dates the note.
		}
	},
	31,
	2
);

/**
 * The read mark was set, changed or removed, by whatever wrote it.
 *
 * @param int|int[] $meta_id Unused.
 * @param int       $post_id Post id.
 * @param string    $key     Meta key.
 */
function sn_note_es_on_read_mark( $meta_id, $post_id, $key ) {
	if ( SN_NOTE_ES_READ_META !== $key ) {
		return;
	}
	$post = get_post( $post_id );
	$page = $post && 'page' === $post->post_type && sn_lang_page_is_made( (int) $post_id );
	if ( ! $post || ( ! $page && SN_NOTE_ES_TYPE !== $post->post_type ) || 'publish' !== $post->post_status ) {
		return;
	}
	sn_note_es_purge( $post, array(), $page ); // No list says which pages link to a Page.
	sn_indexnow_on_insert( $post_id, $post, true, null ); // It asks sn_post_is_indexable(), so only a read one is sent.
}
add_action(
	'added_post_meta',
	function ( $meta_id, $post_id, $key, $value ) {
		if ( SN_NOTE_ES_READ_META === $key && '1' === (string) $value ) { // A first row that says not read is what no row said.
			sn_note_es_on_read_mark( $meta_id, $post_id, $key );
		}
	},
	10,
	4
);
add_action( 'updated_post_meta', 'sn_note_es_on_read_mark', 10, 3 );
add_action( 'deleted_post_meta', 'sn_note_es_on_read_mark', 10, 3 );
