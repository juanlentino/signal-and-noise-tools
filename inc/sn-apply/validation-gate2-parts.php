<?php
/**
 * Signal & Noise Tools: sn_apply gates 1 and 2, gate 2's validation dispatcher.
 *
 * Split from inc/sn-apply/validation.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../surface-fields.php';

/**
 * A drafting label pasted in with a value is refused (2026-10-29): one error
 * finding per named field that carries one (snt_surface_leaked_label()).
 * Shared by the surfaces and create_draft gates, the two that write these
 * fields.
 *
 * @param int      $post_id 0 for a draft that does not exist yet.
 * @param array    $payload
 * @param string[] $fields  The fields this change type writes.
 * @return array{checked:bool,findings:array} checked: a named field was present.
 */
function snt_sn_apply_field_label_findings( $post_id, array $payload, array $fields ) {
	$fields   = array_intersect( $fields, array_keys( $payload ) );
	$findings = array();
	if ( empty( $fields ) || ! function_exists( 'snt_sn_validate_finding' ) ) {
		return array( 'checked' => false, 'findings' => $findings );
	}
	foreach ( $fields as $field ) {
		$label = snt_surface_leaked_label( (string) $payload[ $field ] );
		if ( '' !== $label ) {
			$findings[] = snt_sn_validate_finding(
				$field, 'field_label', 'error',
				/* translators: %s: the label found in the value, e.g. "FOCUS KEYWORD". */
				sprintf( __( 'The value carries a field label ("%s:"). Remove the label and keep only the text.', 'signal-and-noise-tools' ), $label ),
				$label, '', array(), $post_id . '|' . (string) $payload[ $field ]
			);
		}
	}
	return array( 'checked' => true, 'findings' => $findings );
}

/**
 * Add the write's own refusal to a gate 2 answer: its sentence as a finding,
 * and its code and status for the whole answer.
 *
 * @param array  $gate2   { findings, ... }
 * @param string $type
 * @param mixed  $refused What the write's own rule says. Anything but a WP_Error adds nothing.
 * @return array
 */
function snt_sn_apply_gate2_add_refusal( array $gate2, $type, $refused ) {
	if ( is_wp_error( $refused ) ) {
		$code                  = (string) $refused->get_error_code();
		$gate2['passed']       = false;
		$gate2['checks'][]     = 'write';
		$gate2['findings'][]   = snt_sn_validate_finding( $type, $code, 'error', $refused->get_error_message(), null, null, array(), "$type|$code" );
		$gate2['error_code']   = $code;
		$gate2['error_status'] = (int) ( $refused->get_error_data()['status'] ?? 422 );
	}
	return $gate2;
}

/**
 * Gate 2 input: which sn_validate check family (if any) applies to this
 * change type, and what `proposed` shape to hand its INTERNAL check
 * functions directly — never the full signal-noise/sn-validate ABILITY
 * wrapper, because that wrapper requires a corpus post_id (alt_text's
 * target is an attachment, which the corpus gate would reject outright).
 * Calling the check functions directly is still "sn_validate's internal
 * implementation" — the ability wrapper is itself a thin per-surface
 * dispatch loop over exactly these functions (inc/abilities-sn-validate.php).
 *
 * @param string $type
 * @param array  $resolved
 * @param array  $change
 * @param string $new_content Pre-computed new post_content for body-family
 *                             types (drift_replace/block_migration/
 *                             pattern_adoption) — null when gate 1 hasn't
 *                             produced one yet (fingerprint failed) or
 *                             doesn't apply.
 * @param string $mode         'publish' asks the write's own limits too. A
 *                             value set aside for a review is stored without them.
 * @return array{checks:string[],findings:array,error_code?:string,error_status?:int}
 */
function snt_sn_apply_gate2_validation( $type, array $resolved, array $change, $new_content = null, $mode = 'publish' ) {
	$payload = (array) ( $change['payload'] ?? array() );

	switch ( $type ) {
		case 'alt_text':
			$text     = (string) ( $payload['text'] ?? $payload['alt_text'] ?? '' );
			$items    = array( array( 'attachment_id' => $resolved['attachment_id'], 'text' => $text ) );
			$findings = function_exists( 'snt_sn_validate_check_alt_text' ) ? snt_sn_validate_check_alt_text( $items, $resolved['attachment_id'] ) : array();
			$refused  = 'publish' === $mode && function_exists( 'snt_ai_alt_refusal' ) ? snt_ai_alt_refusal( $text ) : null;
			return snt_sn_apply_gate2_add_refusal( array( 'checks' => array( 'alt_text' ), 'findings' => $findings ), $type, $refused );

		case 'link_insert':
			$post_id = $resolved['post_id'];
			$post    = get_post( $post_id );
			$body    = $post ? (string) $post->post_content : '';
			$items   = array( array( 'anchor_text' => (string) ( $payload['anchor'] ?? '' ), 'target_post_id' => (int) ( $payload['target_post_id'] ?? 0 ) ) );
			$findings = function_exists( 'snt_sn_validate_check_links' ) ? snt_sn_validate_check_links( $items, $post_id, $body ) : array();
			return array( 'checks' => array( 'links' ), 'findings' => $findings );

		case 'surfaces':
			$post_id  = $resolved['post_id'];
			$post     = get_post( $post_id );
			$checks   = array();
			$findings = array();
			if ( array_key_exists( 'excerpt', $payload ) && function_exists( 'snt_sn_validate_check_excerpt' ) ) {
				$checks[]  = 'excerpt';
				$findings  = array_merge( $findings, snt_sn_validate_check_excerpt( (string) $payload['excerpt'], $post_id ) );
			}
			if ( array_key_exists( 'meta_description', $payload ) && function_exists( 'snt_sn_validate_check_meta_description' ) ) {
				$checks[]  = 'meta_description';
				$findings  = array_merge( $findings, snt_sn_validate_check_meta_description( (string) $payload['meta_description'], $post_id ) );
			}
			if ( array_key_exists( 'og_card_title', $payload ) && function_exists( 'snt_sn_validate_check_og_card_title' ) ) {
				$checks[]  = 'og_card_title';
				$title     = $post ? (string) $post->post_title : '';
				$findings  = array_merge( $findings, snt_sn_validate_check_og_card_title( (string) $payload['og_card_title'], $post_id, $title ) );
			}
			// Every field this type writes, seo_title and focus_keyword too.
			$labels = snt_sn_apply_field_label_findings( $post_id, $payload, array_merge( array( 'excerpt' ), array_keys( snt_surface_meta_keys() ) ) );
			if ( $labels['checked'] ) {
				$checks[] = 'field_label';
				$findings = array_merge( $findings, $labels['findings'] );
			}
			$values = 'publish' === $mode && function_exists( 'snt_surfaces_checked_values' ) ? snt_surfaces_checked_values( $post_id, $payload ) : null;
			return snt_sn_apply_gate2_add_refusal( array( 'checks' => $checks, 'findings' => $findings ), $type, $values );

		case 'drift_replace':
		case 'sentence_replace':
		case 'link_reshape':
		case 'unlink':
		case 'block_migration':
		case 'pattern_adoption':
			if ( null === $new_content || ! function_exists( 'snt_sn_validate_check_body' ) ) {
				return array( 'checks' => array(), 'findings' => array() );
			}
			return array( 'checks' => array( 'body' ), 'findings' => snt_sn_validate_check_body( $new_content, $resolved['post_id'] ?? 0 ) );

		case 'batch':
			// The batch validates the RESULT, not each change: gate 1 already
			// produced the exact body the write will land, and that body is what
			// a reader will see. Validating changes individually would pass a
			// batch whose combined result is invalid.
			if ( null === $new_content || ! function_exists( 'snt_sn_validate_check_body' ) ) {
				return array( 'checks' => array(), 'findings' => array() );
			}
			return array( 'checks' => array( 'body' ), 'findings' => snt_sn_validate_check_body( $new_content, $resolved['post_id'] ?? 0 ) );

		case 'block_insert':
		case 'block_replace':
		case 'block_delete':
		case 'block_move':
			// v13.2.0 (+ delete/move v13.5.0) — the body family's check, PLUS the brand-voice evidence
			// pass over the PAYLOAD's own prose (spec: "reuse the brand_voice
			// em-dash check against the payload's text"). brand_voice findings
			// are severity 'info' by contract (evidence, never a verdict —
			// inc/sn-validate-checks-media.php), so they surface in findings
			// without ever failing the gate; only a severity-'error' body
			// finding refuses.
			if ( null === $new_content || ! function_exists( 'snt_sn_validate_check_body' ) ) {
				return array( 'checks' => array(), 'findings' => array() );
			}
			$checks   = array( 'body' );
			$findings = snt_sn_validate_check_body( $new_content, $resolved['post_id'] ?? 0 );
			// delete/move carry no payload.blocks — nothing composed to run the
			// voice evidence over; the body check above covers the result.
			if ( isset( $payload['blocks'] ) && function_exists( 'snt_sn_validate_brand_voice_findings' ) && function_exists( 'snt_sn_apply_link_prose_normalize' ) ) {
				$checks[]   = 'brand_voice';
				$blocks_txt = snt_sn_apply_link_prose_normalize( (string) ( $payload['blocks'] ?? '' ) );
				$findings   = array_merge( $findings, snt_sn_validate_brand_voice_findings( 'body', $blocks_txt, (int) ( $resolved['post_id'] ?? 0 ) ) );
			}
			return array( 'checks' => $checks, 'findings' => $findings );

		case 'create_draft':
			// Its own gate-2 assembly (excerpt/body/block-pattern/tags plus
			// two structural checks unique to a create) — see
			// inc/sn-apply/create-draft.php's docblock.
			return snt_sn_apply_gate2_create_draft( $payload );

		case 'restore_revision':
			// Its own gate-2 assembly, run against the REVISION's fields
			// (the would-be live state), never the live post's current
			// fields — see inc/sn-apply/restore-revision.php's docblock.
			return snt_sn_apply_gate2_restore_revision( $resolved, $change );

		case 'roadmap_board':
			// Its own gate-2 assembly (inc/sn-apply/roadmap-board.php):
			// structure bounds + plain-prose + the banned-token sweep that
			// mirrors the public page's leak-sweep test.
			return snt_sn_apply_gate2_roadmap_board( $change );

		case 'dismiss':
			return snt_sn_apply_gate2_dismiss( $change );

		case 'change_class_backfill':
			return snt_sn_apply_gate2_change_class_backfill( $change );

		case 'merge_tags':
			return snt_sn_apply_gate2_merge_tags( $change );

		case 'schedule_cron_event':
			return snt_sn_apply_gate2_schedule_cron_event( $change );

		case 'clear_template_overrides':
			// The ability's input_schema has an EMPTY properties map, so the
			// payload holds nothing to validate; inventing a required key would
			// invent a contract. Who may clear them is the ability's own answer,
			// asked here so the dry run gives it too.
			$refused = snt_template_overrides_refusal();
			return array(
				'checks'   => array( 'wp_admin_only' ),
				'findings' => null === $refused ? array() : array( snt_sn_validate_finding( 'clear_template_overrides', 'wp_admin_only', 'error', $refused->get_error_message(), null, null, array(), 'clear_template_overrides' ) ),
			);

		case 'delete_draft':
			// Draft-status + post_type fence (inc/sn-apply/delete-draft.php);
			// the write primitive re-checks both immediately before trashing.
			return snt_sn_apply_gate2_delete_draft( $resolved );

		case 'og_card':
			// The rule the write asks, so a dry run and a write give one answer.
			$post     = get_post( (int) ( $resolved['post_id'] ?? 0 ) );
			$findings = array();
			if ( $post && ! sn_og_card_allowed_for_post( $post ) ) {
				$findings[] = snt_sn_validate_finding(
					'og_card', 'post_status', 'error', sn_og_card_failure_message( $post ),
					$post->post_status . ( empty( $post->post_password ) ? '' : ', password' ), 'publish, no password',
					array(), 'og_card|status|' . $post->ID
				);
			}
			return array( 'checks' => array( 'post_status' ), 'findings' => $findings );

		default:
			// anchor_sweep: no applicable check family.
			return array( 'checks' => array(), 'findings' => array() );
	}
}
