<?php
/**
 * Signal & Noise Tools: sn_apply gates 1 and 2, gate 1, the fingerprint.
 *
 * Split from inc/sn-apply/validation.php (house line cap, 2026-10-14).
 * The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gate 1's answer once the fingerprint matches, asked of the write itself: it
 * runs up to the moment it would store, and hands its new body here. So a dry
 * run shows the text that is written, and gives each refusal the write gives,
 * as a problem of the text (plan_error) and not of the fingerprint.
 *
 * @param string $type        A block fingerprint or a phrase type.
 * @param array  $resolved
 * @param array  $change
 * @param string $fingerprint The one that matched.
 * @return array Gate 1's shape.
 */
function snt_sn_apply_gate1_previewed( $type, array $resolved, array $change, $fingerprint ) {
	$body = null;
	$told = snt_sn_apply_execute_write(
		$type,
		$resolved,
		$change,
		'publish',
		static function ( $post_id, $new_content ) use ( &$body ) {
			$body = (string) $new_content;
			return new WP_Error( 'snt_sn_apply_previewed', 'Not stored: this is the preview.' );
		}
	);
	$gate = array( 'passed' => null !== $body, 'expected' => $fingerprint, 'observed' => $fingerprint, 'skipped' => null, 'detail' => null, 'new_content' => $body );
	if ( null === $body && is_wp_error( $told ) ) {
		$gate['detail']         = $told->get_error_message();
		$gate['plan_error']     = $gate['detail'];
		$gate['fingerprint_ok'] = true;
		$gate['error_code']     = $told->get_error_code();
		$gate['error_status']   = (int) ( $told->get_error_data()['status'] ?? 422 );
	}
	return $gate;
}

/**
 * Gate 1: fingerprint. Reuses each absorbed impl's OWN fingerprint scheme —
 * never a parallel one. Types with no fingerprint scheme in the absorbed
 * impl (alt_text: "attachment alt is not versioned, last-write-wins" per
 * inc/ai-alt-text-suggest.php's own docblock; surfaces: update-post-surfaces
 * has no candidate fingerprint at all, only a per-post throttle; og_card /
 * anchor_sweep: no candidate concept exists for either) report a `skipped`
 * reason rather than fabricating a check that would always trivially pass.
 *
 * @param string $type
 * @param array  $resolved Output of snt_sn_apply_resolve_target().
 * @param array  $change   The raw change{} input (payload/fingerprint).
 * @return array{passed:bool,expected:?string,observed:?string,skipped:?string,detail:?string,new_content:?string}
 */
function snt_sn_apply_gate1_fingerprint( $type, array $resolved, array $change ) {
	$fingerprint = isset( $change['fingerprint'] ) ? (string) $change['fingerprint'] : '';
	$payload     = (array) ( $change['payload'] ?? array() );

	// The gate's answer.
	$answer = static fn( $passed, $observed, $detail, $new_content = null ) => array(
		'passed'      => $passed,
		'expected'    => $fingerprint,
		'observed'    => $observed,
		'skipped'     => null,
		'detail'      => $detail,
		'new_content' => $new_content,
	);
	// What another function refused: its sentence, its code and its status.
	$refused = static fn( WP_Error $error, $observed, $status = 422 ) => $answer( false, $observed, $error->get_error_message() ) + array(
		'error_code'   => $error->get_error_code(),
		'error_status' => (int) ( ( (array) $error->get_error_data() )['status'] ?? $status ),
	);
	// No fingerprint was sent, so none is expected.
	$missing = static fn( $observed, $detail ) => array_merge(
		$answer( false, $observed, $detail ),
		array(
			'expected'     => null,
			'error_code'   => 'snt_sn_apply_missing_fingerprint',
			'error_status' => 422,
		)
	);
	$hash  = static fn( $post ) => function_exists( 'snt_corpus_content_hash' ) ? snt_corpus_content_hash( (string) $post->post_content ) : md5( trim( (string) $post->post_content ) );
	$stale = 'Live post content has changed since this fingerprint was observed (re-fetch sn_posts\' content_hash and retry: the stale-branch merge conflict).';

	switch ( $type ) {
		case 'block_migration':
		case 'pattern_adoption':
			$post = get_post( $resolved['post_id'] );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$blocks = parse_blocks( (string) $post->post_content );
			$found  = function_exists( 'snt_block_fp_find' ) ? snt_block_fp_find( $blocks, $fingerprint, (int) $resolved['post_id'] ) : null;
			if ( null === $found ) {
				// Nothing observed: the fingerprint is one BLOCK's, so a whole post has no current one. Only a new scan gives it again.
				return $answer( false, null, 'Block changed or removed since scan. Re-run sn_scan for a fresh block_fingerprint.' );
			}
			$gate = snt_sn_apply_gate1_previewed( $type, $resolved, $change, $fingerprint );
			if ( $gate['passed'] ) {
				// The write puts this markup through core's filter. The post with the markup as it was sent is read too, so what the filter takes out is refused by name.
				$sent            = array( 'blockName' => null, 'attrs' => array(), 'innerBlocks' => array(), 'innerContent' => array( (string) ( $payload['replacement_markup'] ?? '' ) ) );
				$gate['as_sent'] = snt_sn_apply_fp_splice( (string) $post->post_content, $fingerprint, $sent, (int) $resolved['post_id'] );
			}
			return $gate;

		case 'emdash_replace':
		case 'drift_replace':
		case 'link_insert':
			$post = get_post( $resolved['post_id'] );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$content = (string) $post->post_content;
			// v10.66.0, multi-edit form: the preview must be the WHOLE batch, so
			// the diff shows the state that will actually be written and gate 2
			// validates that same body. It runs the identical planner the write
			// path uses — a preview that models the write instead of sharing it is
			// how `reach for:the studio` reached a live page.
			if ( isset( $payload['edits'] ) ) {
				$plan = snt_sn_apply_plan_batch_edits( $content, $type, $payload['edits'] );
				if ( is_wp_error( $plan ) ) {
					// 2026-10-26: the planner's own code and status, as sentence_replace
					// has since v13.95.1. Its 409s (a moved phrase, a stale per-edit
					// fingerprint) stay the fingerprint's failure; anything else is a
					// payload conflict, reported as a validation finding with its 422.
					// An overlap is refused only after every per-edit fingerprint matched,
					// so the fingerprint gate passed. Every other refusal may come before a
					// fingerprint is checked (active content is refused both per edit,
					// before its fingerprint, and after the splice), so it is not reached.
					$refusal = $refused( $plan, null );
					if ( 409 !== $refusal['error_status'] ) {
						$refusal['plan_error'] = $refusal['detail'];
						if ( 'snt_sn_apply_batch_overlap' === $refusal['error_code'] ) {
							$refusal['fingerprint_ok'] = true;
						} else {
							$refusal['skipped'] = 'plan_refused';
						}
					}
					return $refusal;
				}
				// Per-edit fingerprints were each verified inside the planner, so
				// there is no single expected/observed pair to report here.
				return array( 'passed' => true, 'expected' => null, 'observed' => null, 'skipped' => null, 'detail' => sprintf( '%d edits verified against the live content.', (int) $plan['count'] ), 'new_content' => $plan['new_content'] );
			}
			// emdash_replace shares drift_replace's payload shape (phrase/position/
			// replacement/context_snippet), so it shares this branch verbatim.
			$phrase  = 'link_insert' === $type ? (string) ( $payload['anchor'] ?? '' ) : (string) ( $payload['phrase'] ?? '' );
			$context = (string) ( $payload['context_snippet'] ?? '' );
			$raw_pos = function_exists( 'snt_ai_drift_locate_in_raw' ) ? snt_ai_drift_locate_in_raw( $content, $phrase, $context ) : -1;
			if ( -1 === $raw_pos ) {
				return $answer( false, null, 'Phrase/anchor no longer present in post content. Re-run scan.' );
			}
			$observed = function_exists( 'snt_ai_drift_fingerprint' ) ? snt_ai_drift_fingerprint( $content, $phrase, $raw_pos ) : '';
			if ( '' === $fingerprint || $fingerprint !== $observed ) {
				return $answer( false, $observed, 'Post changed since suggest/scan. Re-run scan to refresh.' );
			}
			return snt_sn_apply_gate1_previewed( $type, $resolved, $change, $fingerprint );

		case 'batch':
			// v13.94.0 — the heterogeneous batch. ONE whole-post content_hash
			// covers every change in the list by construction: each claim is
			// located against exactly the content that hash names. The planner
			// that runs here is the SAME one the write path runs — a preview that
			// models the write instead of sharing it is how `reach for:the studio`
			// reached a live page.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, 'change.fingerprint is required for batch: pass the content_hash observed via sn_posts for this post before proposing the changes.' );
			}
			if ( ! hash_equals( $observed, $fingerprint ) ) {
				return $answer( false, $observed, $stale );
			}
			$plan = snt_sn_apply_plan_changes( (string) $post->post_content, $payload['changes'] ?? array() );
			if ( is_wp_error( $plan ) ) {
				// v13.95.1 — THE FINGERPRINT MATCHED. Only the plan failed.
				// Without this the response reported fingerprint.passed:false
				// with expected and observed IDENTICAL — a self-contradictory
				// readout that sends the caller to re-fetch a hash that was
				// never stale. The conflict is a VALIDATION failure and is
				// surfaced as one; see snt_sn_apply_apply_one().
				return $refused( $plan, $observed ) + array( 'fingerprint_ok' => true, 'plan_error' => $plan->get_error_message() );
			}
			return $answer( true, $observed, sprintf( '%d changes verified against the live content.', (int) $plan['count'] ), $plan['new_content'] );

		case 'sentence_replace':
			// The agent-composed body edit: fingerprint is the LIVE row's
			// content_hash — restore_revision's binding exactly (see that
			// case below for the array_key_exists() rationale) — because no
			// scan/suggest pipeline mints a positional fingerprint for an
			// edit the caller composed itself. REQUIRED: missing is a 422
			// caller error, mismatched is the 409 stale-branch conflict.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			// The multi-edit form carries no top-level phrase/replacement — each
			// edit is pair-checked inside the planner instead, below, once the
			// whole-post fingerprint has been proven.
			$pair = ( function_exists( 'snt_sn_apply_sentence_pair_error' ) && ! isset( $payload['edits'] ) )
				? snt_sn_apply_sentence_pair_error( (string) ( $payload['phrase'] ?? '' ), (string) ( $payload['replacement'] ?? '' ) )
				: true;
			if ( is_wp_error( $pair ) ) {
				return $refused( $pair, null );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, 'change.fingerprint is required for sentence_replace: pass the content_hash observed via sn_posts for this post before proposing the edit.' );
			}
			if ( ! hash_equals( $observed, $fingerprint ) ) {
				return $answer( false, $observed, $stale );
			}
			$content = (string) $post->post_content;
			// v10.66.0, multi-edit form: one content_hash (already proven above)
			// covers the batch; the planner pair-checks and locates every edit
			// against this same original content.
			if ( isset( $payload['edits'] ) ) {
				$plan = snt_sn_apply_plan_batch_edits( $content, $type, $payload['edits'] );
				if ( is_wp_error( $plan ) ) {
					// v13.95.1 — same correction as the batch branch above: the
					// whole-post hash was PROVEN above, so a planner refusal must
					// not report the fingerprint as the thing that failed.
					return $refused( $plan, $observed ) + array( 'fingerprint_ok' => true, 'plan_error' => $plan->get_error_message() );
				}
				return $answer( true, $observed, sprintf( '%d edits verified against the live content.', (int) $plan['count'] ), $plan['new_content'] );
			}
			$raw_pos = function_exists( 'snt_ai_drift_locate_in_raw' ) ? snt_ai_drift_locate_in_raw( $content, (string) ( $payload['phrase'] ?? '' ), (string) ( $payload['context_snippet'] ?? '' ) ) : -1;
			if ( -1 === $raw_pos ) {
				return $answer( false, $observed, 'Phrase not found in post content — the match is byte-exact, punctuation and quotes included. Copy the span verbatim from sn_posts\' content field.' );
			}
			$phrase      = (string) ( $payload['phrase'] ?? '' );
			$new_content = substr_replace( $content, trim( (string) ( $payload['replacement'] ?? '' ) ), $raw_pos, strlen( $phrase ) );
			return $answer( true, $observed, null, $new_content );

		case 'link_reshape':
			// Audit item 5 (owner-confirmed after item 4): sentence_replace's
			// binding exactly — the LIVE content_hash, REQUIRED (missing 422,
			// stale 409) — plus this type's own pair/locate refusals, each
			// surfaced with its own error_code/error_status override so a 422
			// caller error never masquerades as a 409 conflict.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$pair = function_exists( 'snt_sn_apply_link_reshape_pair_error' )
				? snt_sn_apply_link_reshape_pair_error( (string) ( $payload['current_anchor'] ?? '' ), (string) ( $payload['new_anchor'] ?? '' ) )
				: true;
			if ( is_wp_error( $pair ) ) {
				return $refused( $pair, null );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, 'change.fingerprint is required for link_reshape: pass the content_hash observed via sn_posts for this post before proposing the reshape.' );
			}
			if ( ! hash_equals( $observed, $fingerprint ) ) {
				return $answer( false, $observed, $stale );
			}
			$content = (string) $post->post_content;
			$match   = snt_sn_apply_link_reshape_locate( $content, (string) ( $payload['current_anchor'] ?? '' ), (string) ( $payload['context_snippet'] ?? '' ) );
			if ( is_wp_error( $match ) ) {
				return $refused( $match, $observed, 409 );
			}
			$new_content = snt_sn_apply_link_reshape_compute( $content, $match, (string) ( $payload['current_anchor'] ?? '' ), (string) ( $payload['new_anchor'] ?? '' ) );
			if ( is_wp_error( $new_content ) ) {
				return $refused( $new_content, $observed, 500 );
			}
			return $answer( true, $observed, null, $new_content );

		case 'unlink':
			// v10.59.0 — link_reshape's promised sibling, same gate shape:
			// anchor validator (422 overrides), REQUIRED live content_hash,
			// shared locator, identity-asserting compute.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$anchor_ok = function_exists( 'snt_sn_apply_unlink_anchor_error' )
				? snt_sn_apply_unlink_anchor_error( (string) ( $payload['anchor_text'] ?? '' ) )
				: true;
			if ( is_wp_error( $anchor_ok ) ) {
				return $refused( $anchor_ok, null );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, 'change.fingerprint is required for unlink: pass the content_hash observed via sn_posts for this post before proposing the unlink.' );
			}
			if ( ! hash_equals( $observed, $fingerprint ) ) {
				return $answer( false, $observed, $stale );
			}
			$content = (string) $post->post_content;
			$match   = snt_sn_apply_link_reshape_locate( $content, (string) ( $payload['anchor_text'] ?? '' ), (string) ( $payload['context_snippet'] ?? '' ) );
			if ( is_wp_error( $match ) ) {
				return $refused( $match, $observed, 409 );
			}
			$new_content = snt_sn_apply_unlink_compute( $content, $match, (string) ( $payload['anchor_text'] ?? '' ) );
			if ( is_wp_error( $new_content ) ) {
				return $refused( $new_content, $observed, 500 );
			}
			return $answer( true, $observed, null, $new_content );

		case 'block_insert':
		case 'block_replace':
		case 'block_delete':
		case 'block_move':
			// v13.2.0 (+ delete/move v13.5.0) — the caller-composed BLOCK edit family: link_reshape's
			// gate shape exactly. Payload/markup refusals are 422 caller
			// errors surfaced BEFORE the fingerprint check (each with its own
			// error_code/error_status override); the fingerprint is the LIVE
			// content_hash, REQUIRED (missing 422, stale 409); locate/compute
			// refusals carry their own codes (anchor_not_found 409,
			// ambiguous/boundary/in_delimiter 422). Success hands gate 2 the
			// exact content the write would produce.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$payload_ok = function_exists( 'snt_sn_apply_block_edit_payload_error' )
				? snt_sn_apply_block_edit_payload_error( $type, $payload )
				: true;
			if ( is_wp_error( $payload_ok ) ) {
				return $refused( $payload_ok, null );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, sprintf( 'change.fingerprint is required for %s: pass the content_hash observed via sn_posts for this post before proposing the edit.', $type ) );
			}
			if ( ! hash_equals( $observed, $fingerprint ) ) {
				return $answer( false, $observed, $stale );
			}
			$computed = snt_sn_apply_block_edit_compute( (string) $post->post_content, $type, $payload );
			if ( is_wp_error( $computed ) ) {
				return $refused( $computed, $observed );
			}
			return $answer( true, $observed, null, $computed['new_content'] );

		case 'restore_revision':
			// Session 7 — a REAL fingerprint scheme (not skipped): binds to
			// the LIVE row's current content_hash, the SAME scheme
			// signal-noise/sn-posts exposes to callers (snt_corpus_content_hash(),
			// inc/corpus-inspect.php — REUSED, never a parallel hash). A
			// restore proposed against a since-edited post is the
			// stale-branch merge conflict this gate exists to catch. Unlike
			// every other type here, the fingerprint is REQUIRED — a missing
			// one is a 422 caller error (`error_code`/`error_status`, read
			// directly by inc/abilities-sn-apply.php's snt_sn_apply_apply_one()
			// to override the generic 409-on-any-gate1-failure default),
			// never treated the same as a stale/mismatched one (409).
			//
			// Review HIGH (REJECT #10): "missing" MUST be detected via
			// array_key_exists(), never via the shared $fingerprint local
			// above (built with isset(), which collapses "key absent" and
			// "key present but ''" into the same ''). snt_corpus_content_hash()
			// (inc/corpus-inspect.php) returns '' — not md5('') — for an
			// empty/whitespace post_content, which is EXACTLY the value
			// sn_posts exposes as content_hash for a blanked live post. Under
			// the isset()-based collapse, a caller who correctly observed and
			// passed fingerprint:'' for a blanked post could never reach the
			// comparison at all — every explicit '' was silently reinterpreted
			// as "missing" (422), making the disaster-recovery restore (this
			// gate's own advertised use)
			// structurally impossible. array_key_exists() is this codebase's
			// documented present-vs-null idiom; using it here lets an
			// explicitly-passed '' reach hash_equals() like any other value,
			// while a genuinely absent key still 422s.
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$observed             = $hash( $post );
			$fingerprint_provided = array_key_exists( 'fingerprint', $change );
			if ( ! $fingerprint_provided ) {
				return $missing( $observed, 'change.fingerprint is required for restore_revision: pass the content_hash observed via sn_posts for this post before proposing a restore.' );
			}
			$passed = hash_equals( $observed, $fingerprint );
			return $answer( $passed, $observed, $passed ? null : $stale );

		case 'change_class_backfill':
			// The plan fingerprint (inc/sn-apply/change-class-backfill-parts.php).
			return snt_sn_apply_gate1_change_class_backfill( $change );

		case 'roadmap_board':
			// The board-as-data type (inc/sn-apply/roadmap-board.php): a REAL
			// fingerprint scheme binding to the CURRENT effective board's
			// hash — required (422 when absent via array_key_exists, the
			// restore_revision idiom), stale is the 409 merge conflict.
			return snt_sn_apply_gate1_roadmap_board( $change );

		case 'delete_draft':
			// restore_revision's exact binding + idiom: REQUIRED fingerprint =
			// the draft's CURRENT content_hash (sn_posts' scheme). Trashing a
			// draft someone edited since it was created is the stale-branch
			// conflict; a missing fingerprint is a 422 caller error, and
			// `observed` is always reported so a dry_run:true call doubles as
			// the fingerprint read (the roadmap_board observe idiom —
			// create_draft's rollback object also carries it directly).
			$post = get_post( $resolved['post_id'] ?? 0 );
			if ( ! $post ) {
				return $answer( false, null, 'post_not_found' );
			}
			$observed = $hash( $post );
			if ( ! array_key_exists( 'fingerprint', $change ) ) {
				return $missing( $observed, 'change.fingerprint is required for delete_draft: pass the content_hash from create_draft\'s rollback object, from sn_posts, or from this response\'s gates.fingerprint.observed (a dry_run:true call is the read step).' );
			}
			$passed = hash_equals( $observed, $fingerprint );
			return $answer( $passed, $observed, $passed ? null : 'The draft\'s content has changed since this fingerprint was observed (re-fetch its content_hash and retry: the stale-branch merge conflict).' );

		default:
			// alt_text, surfaces, og_card, anchor_sweep — no fingerprint
			// scheme exists in the absorbed impl (see docblock above).
			return array( 'passed' => true, 'expected' => null, 'observed' => null, 'skipped' => 'no_fingerprint_scheme', 'detail' => null, 'new_content' => null );
	}
}

