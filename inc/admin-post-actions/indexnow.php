<?php
/**
 * Signal & Noise — admin POST handlers: IndexNow key, regeneration and manual ping.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: indexnow_save, indexnow_regenerate, indexnow_ping_now
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * v5.1.0: save the IndexNow enable toggle. Enabling mints a key on first use
 * (so /<key>.txt resolves immediately). The key lives in its own non-autoloaded
 * option; the toggle in sn_settings.indexnow.enabled.
 */
function sn_handle_indexnow_save( $post ) {
	$enabled = ! empty( $post['indexnow_enabled'] );
	sn_setting_update( 'indexnow.enabled', $enabled );
	if ( $enabled ) {
		sn_indexnow_ensure_key();
	}
	return 'indexnow_saved';
}

/** v5.1.0: regenerate the IndexNow key (invalidates the old /<key>.txt). */
function sn_handle_indexnow_regenerate( $post ) {
	sn_indexnow_regenerate_key();
	return 'indexnow_key_regenerated';
}

/**
 * v5.1.0: one-shot backfill — submit the most-recent published posts so
 * IndexNow learns about content that predates enabling. Bounded to 100, and
 * to 100 more for the notes in Spanish, of which only the read ones go.
 */
function sn_handle_indexnow_ping_now( $post ) {
	if ( ! sn_indexnow_is_enabled() || '' === sn_indexnow_get_key() ) {
		return 'indexnow_disabled';
	}
	$recent = array(
		'post_status'    => 'publish',
		'posts_per_page' => 100,
		'no_found_rows'  => true,
	);
	$ids    = get_posts( array( 'post_type' => array( 'post', 'page' ), 'fields' => 'ids' ) + $recent );
	$es     = array_filter( get_posts( array( 'post_type' => 'sn_note_es' ) + $recent ), 'sn_post_is_indexable' );
	$urls   = array_map( 'get_permalink', array_merge( $ids, $es ) );
	$urls[] = home_url( '/notes/' );
	if ( $es ) {
		$urls[] = home_url( '/notas/' );
	}
	sn_indexnow_enqueue( $urls );
	return 'indexnow_pinged';
}
