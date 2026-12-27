<?php
/**
 * Signal & Noise: admin POST handler for Content > Workflow (/workflow).
 *
 * Both editors (the classic form, inc/admin-forms/workflow-page.php, and the
 * native leaf, apps/sn-dashboard/parts/leaves/content-workflow.php) post the
 * same `workflow[...]` fields with action sn_workflow_save.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * workflow_save: normalize the posted document, store it, regenerate the
 * Page from its PUBLIC view, purge /workflow when the live page changed.
 *
 * @param array $post Raw $_POST (slashed).
 * @return string Flash key.
 */
function sn_handle_workflow_save( $post ) {
	if ( ! function_exists( 'sn_workflow_page_save' ) || ! function_exists( 'sn_workflow_sync_page' ) ) {
		return 'workflow_failed';
	}
	$doc = sn_workflow_normalize( $post['workflow'] ?? array() );
	// With nothing public left the page goes to draft, which cannot publish it.
	if ( sn_page_schedule_overdue( SN_WORKFLOW_SLUG ) && '' !== sn_workflow_page_html( sn_workflow_public_data( $doc ) ) ) {
		return 'page_schedule_overdue';
	}
	$changed = sn_workflow_page_save( $doc );
	if ( null === $changed ) {
		// The document did not store: syncing now would republish the old one.
		return 'workflow_failed';
	}
	$result  = sn_workflow_sync_page();
	if ( 'published' === $result || 'withdrawn' === $result ) {
		sn_content_route_purge( '/' . SN_WORKFLOW_SLUG );
	}
	if ( 'published' === $result ) {
		return $changed ? 'workflow_saved' : 'workflow_resynced';
	}
	if ( 'withdrawn' === $result ) {
		return 'workflow_withdrawn';
	}
	if ( 'offline' === $result ) {
		return 'workflow_offline';
	}
	return 'failed' === $result ? 'workflow_failed' : 'workflow_nothing';
}
