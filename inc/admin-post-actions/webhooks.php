<?php
/**
 * Signal & Noise — admin POST handlers: outbound webhook rows.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: webhook_add, webhook_update, webhook_delete
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function sn_handle_webhook_add( $post ) {
	$result = sn_webhook_create( wp_unslash( $post ) );
	if ( is_wp_error( $result ) ) {
		return 'wh_invalid';
	}
	// Encode new id in the flash so the renderer can show the secret once.
	return 'wh_added_' . $result['id'];
}

function sn_handle_webhook_update( $post ) {
	$id     = isset( $post['webhook_id'] ) ? sanitize_text_field( wp_unslash( $post['webhook_id'] ) ) : '';
	$rotate = ! empty( $post['rotate_secret'] );
	// An unticked box posts nothing, and both edit forms carry them all: a box
	// that is absent was unticked.
	$result = sn_webhook_update( $id, wp_unslash( $post ) + array( 'enabled' => '', 'events' => array() ) );
	if ( is_wp_error( $result ) ) {
		return 'sn_webhook_not_found' === $result->get_error_code() ? 'wh_not_found' : 'wh_update_refused';
	}
	return $rotate ? ( 'wh_rotated_' . $id ) : 'wh_updated';
}

function sn_handle_webhook_delete( $post ) {
	$id = isset( $post['webhook_id'] ) ? sanitize_text_field( wp_unslash( $post['webhook_id'] ) ) : '';
	return is_wp_error( sn_webhook_delete( $id ) ) ? 'wh_not_found' : 'wh_deleted';
}
