<?php
/**
 * Signal & Noise Tools: signal-noise/content-form-apply. The change is worked
 * out and checked first (inc/abilities-content-forms-plan.php), the same for a
 * dry run and for a write. The write goes through the form's own save, and
 * what the form and its Page hold afterwards is read back for the answer.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/sn-apply/active-content.php'; // What an agent write may not add, and the blocks that wait or hide.

/** A refusal of these abilities. */
function snt_content_form_error( string $code, string $why, int $status = 422 ): WP_Error {
	return new WP_Error( 'snt_content_form_' . $code, $why, array( 'status' => $status ) );
}

/**
 * Execute.
 *
 * @param array|null $input {form: string, fingerprint: string, changes: object, dry_run?: bool}.
 * @return array|WP_Error
 */
function snt_content_form_apply( $input = null ) {
	$input   = is_array( $input ) ? $input : array();
	$form    = $input['form'] ?? '';
	$print   = $input['fingerprint'] ?? '';
	$changes = $input['changes'] ?? null;
	$forms   = array_keys( snt_content_form_pages() );
	if ( ! in_array( $form, $forms, true ) || ! is_string( $print ) || '' === $print || ! is_array( $changes ) || ! $changes ) {
		return snt_content_form_error( 'input', 'form is one of ' . implode( ', ', $forms ) . '; fingerprint is the one signal-noise/content-form-status gives for it; changes names at least one of its parts' );
	}
	if ( ! hash_equals( snt_content_form_fingerprint( $form ), $print ) ) {
		return snt_content_form_error( 'stale', 'The form was saved since this fingerprint was read. Nothing was changed. Read it again with signal-noise/content-form-status, and send the change with the new fingerprint.', 409 );
	}
	try {
		$plan = snt_content_form_plan( $form, $changes );
	} catch ( InvalidArgumentException $e ) {
		return snt_content_form_error( 'refused', 'Nothing was changed: ' . $e->getMessage() . '.' );
	}
	$page = get_page_by_path( snt_content_form_pages()[ $form ]['path'] );
	if ( $page && snt_sn_apply_holds_timed_block( (string) $page->post_content ) ) {
		return snt_content_form_error( 'refused', 'Nothing was changed: the page holds a scheduled or hidden block, and a save of the form writes the whole page again. Take the block out in the editor first.' );
	}
	$overdue = $page ? snt_sn_apply_schedule_overdue_error( $page ) : null;
	if ( $overdue ) {
		return $overdue;
	}
	$active = snt_sn_apply_splice_active_error( snt_content_form_body( $form ), $plan['body'], 'changes' );
	if ( is_wp_error( $active ) ) {
		return $active;
	}
	$changed = snt_content_form_changed( snt_content_form_parts( $form ), $plan['parts'] );
	$dry     = false !== ( $input['dry_run'] ?? true );
	if ( $dry || ! $changed ) {
		return snt_content_form_answer( $form, $dry, $changed, $changed ? array() : array( 'message' => 'The form already holds this: there is nothing to change.' ) );
	}
	return snt_content_form_save( $form, $plan, $changed );
}

/** Save through the form's own handler, then say what the form and the Page hold. */
function snt_content_form_save( string $form, array $plan, array $changed ) {
	$post = wp_slash( $plan['post'] );
	match ( $form ) {
		'now'      => sn_handle_now_save( $post ),
		'uses'     => sn_handle_uses_save( $post ),
		'workflow' => sn_handle_workflow_save( $post ),
	};
	if ( $plan['kept'] !== ( 'workflow' === $form ? snt_content_form_workflow_doc() : snt_content_form_parts( $form ) ) ) {
		return snt_content_form_error( 'not_saved', 'The form does not hold the change after the save. Read it with signal-noise/content-form-status before another try.', 500 );
	}
	$answer = snt_content_form_answer( $form, false, $changed, array() );
	return $answer + ( $answer['page']['matches_form'] ? array() : array( 'message' => 'The form was saved, but its page does not hold exactly what the form writes. Look at the page, and save the form in S&N > Content if the change is not there.' ) );
}

/** The names of the parts that differ, a field of the sample as sample.title. */
function snt_content_form_changed( array $before, array $after ): array {
	$flat = static function ( array $parts ): array {
		foreach ( $parts['sample'] ?? array() as $field => $value ) {
			$parts[ "sample.$field" ] = $value;
		}
		return array_diff_key( $parts, array( 'sample' => 1 ) );
	};
	$was  = $flat( $before );
	return array_keys( array_filter( $flat( $after ), static fn( $value, $part ) => $value !== $was[ $part ], ARRAY_FILTER_USE_BOTH ) );
}

/** The answer of the write and of its dry run. */
function snt_content_form_answer( string $form, bool $dry, array $changed, array $more ): array {
	return array(
		'form'        => $form,
		'dry_run'     => $dry,
		'changed'     => $changed,
		'fingerprint' => snt_content_form_fingerprint( $form ),
		'page'        => snt_content_form_page( $form ),
		'spanish'     => snt_content_form_spanish( $form ),
	) + $more;
}
