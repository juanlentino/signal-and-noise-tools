<?php
/**
 * Signal & Noise: admin POST handlers for /resume drafts (inc/resume-draft.php).
 *
 * Save writes a draft and nothing goes live. Preview page and Preview PDF show
 * the draft without publishing it; Publish, Discard and Revert are the only
 * actions that change what visitors see. Every handler follows the dispatcher
 * contract (fn( array $post ): string returning a ?sn_flash=… code); the two
 * previews end in a redirect or a download and exit on success.
 *
 * Actions served: resume_draft_save, resume_preview_page, resume_preview_pdf,
 * resume_publish, resume_discard, resume_revert
 *
 * @package SignalNoiseTools
 * @since 19.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * resume_draft_save: the editor form. The posted resume[…] arrays are the
 * document shape, unslashed before normalize (update_option does not unslash);
 * the result goes to the draft slot, never the live option.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_resume_draft_save( $post ) {
	if ( ! function_exists( 'sn_resume_draft_save' ) ) {
		return 'resume_failed';
	}
	$resume = isset( $post['resume'] ) && is_array( $post['resume'] ) ? (array) wp_unslash( $post['resume'] ) : array();
	$resume = sn_resume_draft_carry_over( $resume );
	return sn_resume_draft_save( $resume ) ? 'resume_draft_saved' : sn_resume_draft_unsaved_code( $resume );
}

/**
 * Keep what the editor no longer shows. The Contact section posts only the
 * email and phone, and nothing posts variants.music; normalize blanks a key
 * the post lacks, so each one missing is taken from the document the editor
 * showed: the draft, else the live document. A key the post carries, even
 * empty, stands.
 *
 * @param array $resume The posted document.
 * @return array
 */
function sn_resume_draft_carry_over( array $resume ) {
	$base = function_exists( 'sn_resume_draft_get' ) ? sn_resume_draft_get() : null;
	$base = is_array( $base ) ? $base : ( function_exists( 'sn_resume_doc_get_raw' ) ? sn_resume_doc_get_raw() : null );
	if ( ! is_array( $base ) ) {
		return $resume;
	}
	$resume['pdf'] = (array) ( $resume['pdf'] ?? array() ) + (array) ( $base['pdf'] ?? array() );
	if ( ! isset( $resume['variants']['music'] ) && isset( $base['variants']['music'] ) ) {
		$resume['variants']          = (array) ( $resume['variants'] ?? array() );
		$resume['variants']['music'] = $base['variants']['music'];
	}
	return $resume;
}

/**
 * Why sn_resume_draft_save() stored nothing: normalize refused the document
 * (the owner's to fix), or the write did not happen.
 *
 * @param mixed $doc The document the save was handed.
 * @return string Flash code.
 */
function sn_resume_draft_unsaved_code( $doc ) {
	return null === sn_resume_doc_normalize( $doc ) ? 'resume_draft_refused' : 'resume_draft_failed';
}

/**
 * resume_preview_page: write the draft's Page body as an autosave of the
 * /resume Page and open WordPress's own preview of it (the preview_id +
 * preview_nonce pair post_preview() builds, without which a published Page
 * previews its live content). Nothing is published.
 *
 * @param array $post Raw $_POST (unused).
 * @return string Flash code on failure; redirects and exits on success.
 */
function sn_handle_resume_preview_page( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	$draft = function_exists( 'sn_resume_draft_get' ) ? sn_resume_draft_get() : null;
	if ( null === $draft ) {
		return 'resume_no_draft';
	}
	$body = function_exists( 'sn_resume_page_body' ) ? sn_resume_page_body( $draft ) : ''; // the page as it would be: one lane or two.
	$page = get_page_by_path( defined( 'SN_RESUME_SLUG' ) ? SN_RESUME_SLUG : 'resume' );
	if ( '' === $body || ! $page || ( function_exists( 'snt_generated_page_guard' ) && ! snt_generated_page_guard( 'resume', $body ) ) ) {
		return 'resume_preview_failed';
	}
	if ( ! function_exists( 'wp_create_post_autosave' ) ) {
		require_once ABSPATH . 'wp-admin/includes/post.php';
	}
	$saved = wp_create_post_autosave(
		wp_slash(
			array(
				'post_ID'      => (int) $page->ID,
				'post_type'    => 'page',
				'post_title'   => $page->post_title,
				'post_excerpt' => $page->post_excerpt,
				'post_content' => $body,
			)
		)
	);
	if ( is_wp_error( $saved ) ) {
		return 'resume_preview_failed';
	}
	$args = array(
		'preview_id'    => (int) $page->ID,
		'preview_nonce' => wp_create_nonce( 'post_preview_' . (int) $page->ID ),
	);
	wp_safe_redirect( (string) get_preview_post_link( $page, $args ) );
	exit;
}

/**
 * resume_preview_pdf: stream the draft's PDF, never stored.
 *
 * @param array $post Raw $_POST (unused).
 * @return string Flash code on failure; streams and exits on success.
 */
function sn_handle_resume_preview_pdf( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	if ( ! function_exists( 'sn_resume_draft_get' ) || null === sn_resume_draft_get() ) {
		return 'resume_no_draft';
	}
	if ( function_exists( 'sn_resume_pdf_draft_stream' ) ) {
		sn_resume_pdf_draft_stream();
	}
	return 'resume_pdf_stream_failed';
}

/**
 * resume_publish: make the draft live (inc/resume-draft.php does the work).
 *
 * @param array $post Raw $_POST (unused).
 * @return string Flash code.
 */
function sn_handle_resume_publish( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	if ( ! function_exists( 'sn_resume_draft_publish' ) ) {
		return 'resume_failed';
	}
	if ( sn_page_schedule_overdue( SN_RESUME_SLUG ) ) {
		return 'page_schedule_overdue';
	}
	$codes = array(
		'none'                 => 'resume_no_draft',
		'identical'            => 'resume_nothing_to_publish',
		'failed'               => 'resume_publish_failed',
		'published'            => 'resume_published',
		'published_pdf_failed' => 'resume_published_pdf_failed',
	);
	return $codes[ sn_resume_draft_publish() ] ?? 'resume_failed';
}

/**
 * resume_discard: drop the draft and its Page autosave. The live page stands.
 *
 * @param array $post Raw $_POST (unused).
 * @return string Flash code.
 */
function sn_handle_resume_discard( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	if ( ! function_exists( 'sn_resume_draft_delete' ) ) {
		return 'resume_failed';
	}
	sn_resume_draft_delete();
	return 'resume_draft_discarded';
}

/**
 * resume_revert: swap the live document with the one the last Publish replaced.
 *
 * @param array $post Raw $_POST (unused).
 * @return string Flash code.
 */
function sn_handle_resume_revert( $post ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- dispatcher signature.
	if ( ! function_exists( 'sn_resume_revert' ) ) {
		return 'resume_failed';
	}
	if ( sn_page_schedule_overdue( SN_RESUME_SLUG ) ) {
		return 'page_schedule_overdue';
	}
	$codes = array(
		'none'                => 'resume_no_prev',
		'reverted'            => 'resume_reverted',
		'reverted_pdf_failed' => 'resume_reverted_pdf_failed',
	);
	return $codes[ sn_resume_revert() ] ?? 'resume_failed';
}
