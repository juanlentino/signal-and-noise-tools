<?php
/**
 * Refresh the one public page whose record changed without a save: a signature
 * or a Bitcoin confirmation arrived, a DOI was issued, or an agent wrote its
 * search title or description. All of them are printed at render time from post
 * meta, which moves neither the post's modified date nor the edge's copy.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Move the page's Last-Modified (so a stored copy is fetched again, never
 * renewed), then purge its copies. The date alone brings every copy up to date
 * within the edge's two hours; the purge does it now. A note, in English or in
 * Spanish, goes by its own cache tag; a Page, which has none, by address. No post-save probe:
 * the post itself was not saved.
 *
 * @param int    $post_id Post ID.
 * @param string $trigger The purge ledger's word: 'provenance', 'zenodo' or 'surfaces' (its search title or description).
 * @param bool   $purge   False moves the date only (a step in the count of confirmations).
 * @return void
 */
function sn_cf_refresh_record( $post_id, $trigger, $purge = true ) {
	$post = get_post( (int) $post_id );
	if ( ! is_object( $post ) ) {
		return;
	}
	update_post_meta( (int) $post->ID, '_sn_head_touched', wp_slash( time() ) );
	if ( ! $purge || 'publish' !== $post->post_status || ! sn_cf_is_configured() ) {
		return;
	}
	// The theme owns the tag names; PHPStan reads a function_exists guard only in the function that holds it.
	if ( in_array( $post->post_type, array( 'post', 'sn_note_es' ), true ) && sn_cf_note_tags_supported() && function_exists( 'sn_edge_cache_note_tag' ) ) {
		sn_cf_api_send( 'purge_cache', array( 'tags' => array( (string) sn_edge_cache_note_tag( (int) $post->ID ) ) ) );
	} else {
		sn_cf_purge_urls( array( get_permalink( $post ) ) );
	}
	$answer = sn_cf_send_last();
	if ( 'failed' !== $answer ) {
		snt_purge_ledger_add( array( 'trigger' => (string) $trigger, 'scope' => 'note', 'redis' => false, 'pages' => false, 'edge' => 'ok' === $answer, 'cloudways' => 'not run' ) );
	}
	sn_cf_purge_urls( sn_cf_markdown_twin_urls( $post ) );
}
