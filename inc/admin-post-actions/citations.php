<?php
/**
 * Signal & Noise: citation_forget, the owner removing one claim that is shown
 * to nobody, and citation_approval, the owner showing a citation on its note
 * or hiding it (Integrity > Citations). Nonce and capability are the
 * dispatcher's (inc/admin-post-handler.php). Forgetting a citation the site
 * displays is refused.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * citation_forget: delete one non-public claim.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_citation_forget( $post ) {
	$id = isset( ( (array) $post )['claim'] ) ? (int) ( (array) $post )['claim'] : 0;
	if ( $id < 1 || ! function_exists( 'sn_cit_forget' ) ) {
		return 'citation_forget_none';
	}
	return sn_cit_forget( $id ) ? 'citation_forgotten' : 'citation_forget_none';
}

/**
 * citation_approval: show one citation on its note, or hide it. The store
 * refuses to show a row whose tier is not public.
 *
 * @param array $post Raw $_POST: claim (row id), approved ('1' show, '0' hide).
 * @return string Flash code.
 */
function sn_handle_citation_approval( $post ) {
	$post   = (array) $post;
	$id     = isset( $post['claim'] ) ? (int) $post['claim'] : 0;
	$choice = isset( $post['approved'] ) ? (string) $post['approved'] : '';
	if ( $id < 1 || ! in_array( $choice, array( '0', '1' ), true ) || ! function_exists( 'sn_cit_set_approved' ) ) {
		return 'citation_approval_none';
	}
	if ( ! sn_cit_set_approved( $id, '1' === $choice ) ) {
		return 'citation_approval_none';
	}
	return '1' === $choice ? 'citation_shown' : 'citation_hidden';
}
