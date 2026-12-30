<?php
/**
 * Signal & Noise Tools: sn-apply and the Pages a Content form writes. The
 * link that ai-link-apply puts in (inc/ai-link-suggest.php) asks here too.
 *
 * /now, /about/uses and /workflow are written again from their forms on every
 * save, so a change made on the Page itself lasts until the next one. A change
 * to a field the save writes is refused here, on the dry run too, and the
 * answer names the ability that changes the form. The other fields are free.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Content forms that write a Page: where it is, and the fields that every
 * save writes again (inc/page-sync-engine.php, inc/workflow-page-render.php).
 *
 * @return array<string,array{path:string,rewrites:string[]}> Keyed by form.
 */
function snt_content_form_pages(): array {
	return array(
		'now'      => array( 'path' => SN_NOW_SLUG, 'rewrites' => array( 'post_content' ) ),
		'uses'     => array( 'path' => SN_ABOUT_SLUG . '/' . SN_USES_SLUG, 'rewrites' => array( 'post_content' ) ),
		'workflow' => array( 'path' => SN_WORKFLOW_SLUG, 'rewrites' => array( 'post_content', 'post_title', 'post_excerpt', 'meta_description' ) ),
	);
}

/**
 * The fields of its post that a change writes, of those a form can write. A
 * kind of change that is not listed counts as one that writes the body.
 *
 * @param string $type    One of SNT_SN_APPLY_CHANGE_TYPES.
 * @param array  $payload The change's payload.
 * @return string[]
 */
function snt_sn_apply_fields_written( string $type, array $payload ): array {
	switch ( $type ) {
		case 'surfaces':
			return array_keys( array_filter( array( 'post_excerpt' => array_key_exists( 'excerpt', $payload ), 'meta_description' => array_key_exists( 'meta_description', $payload ) ) ) );
		case 'restore_revision':
			return snt_sn_apply_revision_fields( (int) ( $payload['revision_id'] ?? 0 ) );
		case 'alt_text':
		case 'og_card':
		case 'anchor_sweep':
		case 'create_draft':
		case 'delete_draft':
		case 'roadmap_board':
		case 'dismiss':
		case 'change_class_backfill':
			return array();
		default:
			return array( 'post_content' );
	}
}

/**
 * Why a change cannot be made on this post, or null when it can.
 *
 * @param string $type     One of SNT_SN_APPLY_CHANGE_TYPES.
 * @param array  $resolved Output of snt_sn_apply_resolve_target().
 * @param array  $payload  The change's payload.
 * @return WP_Error|null generated_page (409).
 */
function snt_sn_apply_generated_page_refusal( string $type, array $resolved, array $payload ): ?WP_Error {
	$post = empty( $resolved['post_id'] ) ? null : get_post( (int) $resolved['post_id'] );
	if ( ! $post || 'page' !== $post->post_type ) {
		return null;
	}
	$fields = snt_sn_apply_fields_written( $type, $payload );
	foreach ( $fields ? snt_content_form_pages() : array() as $form => $is ) {
		$page = array_intersect( $is['rewrites'], $fields ) ? get_page_by_path( $is['path'] ) : null;
		if ( $page && (int) $page->ID === (int) $post->ID ) {
			return new WP_Error(
				'generated_page',
				/* translators: 1: page address such as /now, 2: form name such as now. */
				sprintf( __( '/%1$s is written from its form in S&N > Content, and the next save would erase this change. Change the form instead: signal-noise/content-form-status reads it, and signal-noise/content-form-apply with form "%2$s" changes it.', 'signal-and-noise-tools' ), $is['path'], $form ),
				array( 'status' => 409 )
			);
		}
	}
	return null;
}
