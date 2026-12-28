<?php
/**
 * Signal & Noise Tools: AI-assisted drift-phrase replacement.
 *
 * The Suggest and Apply impls behind the signal-noise/ai-drift-suggest and
 * signal-noise/ai-drift-apply abilities (inc/abilities-ai-health.php). The
 * drift_time_phrases Health check (inc/health-check-drift-time-phrases.php)
 * uses AI to flag stale phrases; this module proposes a replacement phrase
 * and writes it to post_content on user confirmation.
 *
 * Concurrency safety: post_content can be edited between scan
 * and apply. Suggest returns a `fingerprint` (md5 of phrase +
 * 80-char context window). Apply rejects if the current
 * post_content's fingerprint at the phrase's position doesn't match.
 * Failure mode: snt_ai_apply_conflict → JS prompts "re-run scan".
 *
 * @package SignalNoiseTools
 * @since 4.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-text.php'; // sn_post_has_password().
require_once __DIR__ . '/sn-apply/active-content.php'; // snt_sn_apply_splice_active_error(), used by the apply below.

// Paired with SNT_AI_DRIFT_SYSTEM, the detection prompt in inc/health-checks.php:
// that one flags phrases, this one proposes the replacement.
const SNT_AI_DRIFT_SUGGEST_SYSTEM = 'Replace a time-relative phrase with a temporally-explicit equivalent. ' .
	'Given the original phrase, the surrounding context, the post\'s last-modified date, and today\'s date, ' .
	'output ONLY the replacement phrase. Rules: ' .
	'(1) keep grammatical form (verb tense, plurality); ' .
	'(2) prefer absolute references (years, dates, named events) over time-relative phrases; ' .
	'(3) preserve the original meaning — replace the phrase, not the surrounding sentence; ' .
	'(4) if no good replacement exists (the phrase is intentionally vague or the context does not support a specific date), output the literal marker PHRASE_NO_REPLACEMENT. ' .
	'No preamble, no quotes, no markdown — output only the replacement string or the marker.';

const SNT_AI_DRIFT_SUGGEST_MAX_TOKENS     = 60;
const SNT_AI_DRIFT_FINGERPRINT_WINDOW     = 80;
const SNT_AI_DRIFT_REPLACEMENT_MAX_LENGTH = 200;
const SNT_AI_DRIFT_SNIPPET_MAX            = 400; // Bytes of a snippet that are compared, around the phrase. A window of the post is 200.
const SNT_AI_DRIFT_OCCURRENCES_MAX        = 500; // A phrase in more places than this in one post is not placed by its surroundings.

/**
 * Compute the fingerprint for a phrase at a position in post_content.
 *
 * Window: SNT_AI_DRIFT_FINGERPRINT_WINDOW chars centered on $position.
 * Phrase is prepended (separated by '|') so a phrase change inside the
 * window invalidates the fingerprint even if surrounding chars didn't move.
 *
 * @param string $post_content
 * @param string $phrase
 * @param int    $position
 * @return string md5 hash (32 chars)
 *
 * @since 4.0.0
 */
function snt_ai_drift_fingerprint( $post_content, $phrase, $position ) {
	$half   = (int) ( SNT_AI_DRIFT_FINGERPRINT_WINDOW / 2 );
	$start  = max( 0, (int) $position - $half );
	$window = substr( (string) $post_content, $start, SNT_AI_DRIFT_FINGERPRINT_WINDOW );
	return md5( (string) $phrase . '|' . $window );
}

/**
 * Locate $phrase in $raw_content at the position whose surroundings best
 * match $context_snippet.
 *
 * The extractor (`sn_health_extract_time_phrase_candidates`) operates on
 * STRIPPED content (`strip_shortcodes()` + `wp_strip_all_tags()`). Its byte
 * offsets do NOT line up with raw `post_content` offsets for any post with
 * block markup or shortcodes, so the raw offset is resolved here and the
 * stored `position` is advisory only.
 *
 * Algorithm:
 * - If $phrase occurs once in raw content → return that offset (fast path).
 * - If it occurs multiple times → for each occurrence, strip a 200-char
 *   window around it the same way the extractor does, then score similarity
 *   against the part of $context_snippet around the phrase. The
 *   highest-similarity occurrence wins.
 * - If it doesn't occur, or occurs more than SNT_AI_DRIFT_OCCURRENCES_MAX
 *   times → return -1 (caller surfaces a 409 drift error).
 *
 * @param string $raw_content     Raw post_content (may contain block markup, shortcodes, HTML).
 * @param string $phrase          The phrase as captured by the extractor.
 * @param string $context_snippet ~200 chars from stripped content around the phrase (from scan).
 * @return int                    Byte offset in $raw_content, or -1 if not found or not placed.
 *
 * @since 4.1.1
 */
function snt_ai_drift_locate_in_raw( $raw_content, $phrase, $context_snippet ) {
	$raw_content = (string) $raw_content;
	$phrase      = (string) $phrase;
	if ( '' === $phrase ) {
		return -1;
	}

	$first = strpos( $raw_content, $phrase );
	if ( false === $first ) {
		return -1;
	}
	$second = strpos( $raw_content, $phrase, $first + strlen( $phrase ) );
	if ( false === $second ) {
		// Unambiguous — only one occurrence.
		return $first;
	}

	// Multiple occurrences. Disambiguate by similarity of stripped surroundings
	// to $context_snippet.
	$snippet_norm = snt_ai_drift_normalize_for_compare( (string) $context_snippet );
	if ( '' === $snippet_norm ) {
		// No context to disambiguate with — return first occurrence (least surprising fallback).
		return $first;
	}
	if ( substr_count( $raw_content, $phrase ) > SNT_AI_DRIFT_OCCURRENCES_MAX ) {
		return -1;
	}
	if ( strlen( $snippet_norm ) > SNT_AI_DRIFT_SNIPPET_MAX ) {
		$at           = (int) strpos( $snippet_norm, snt_ai_drift_normalize_for_compare( $phrase ) );
		$snippet_norm = substr( $snippet_norm, max( 0, $at - intdiv( SNT_AI_DRIFT_SNIPPET_MAX, 2 ) ), SNT_AI_DRIFT_SNIPPET_MAX );
	}

	$best_pos   = $first;
	$best_score = -1;
	$pos        = 0;
	$plen       = strlen( $phrase );

	while ( false !== ( $pos = strpos( $raw_content, $phrase, $pos ) ) ) {
		$start  = max( 0, $pos - 80 );
		$window = substr( $raw_content, $start, 200 );

		if ( function_exists( 'strip_shortcodes' ) ) {
			$window = strip_shortcodes( $window );
		}
		$window      = function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $window ) : strip_tags( $window );
		$window_norm = snt_ai_drift_normalize_for_compare( $window );

		// similar_text returns common-char count; higher = better match.
		$score = 0;
		if ( '' !== $window_norm ) {
			similar_text( $snippet_norm, $window_norm, $pct );
			$score = (int) ( $pct * 100 );
		}
		if ( $score > $best_score ) {
			$best_score = $score;
			$best_pos   = $pos;
		}
		$pos += $plen;
	}

	return $best_pos;
}

/**
 * Normalize a string for similarity comparison: collapse whitespace, trim.
 * Keeps unicode characters intact (no `sanitize_text_field` — that strips
 * em-dashes and curly quotes). A piece cut by bytes may begin or end inside a
 * character; it is then collapsed byte by byte instead.
 *
 * @param string $str
 * @return string
 *
 * @since 4.1.1
 */
function snt_ai_drift_normalize_for_compare( $str ) {
	$str = (string) $str;
	return trim( preg_replace( '/\s+/u', ' ', $str ) ?? preg_replace( '/\s+/', ' ', $str ) );
}

/**
 * Pure impl: generate a replacement phrase for a drifted time-phrase.
 *
 * Pre-flight: resolves the phrase's RAW-content position via
 * `snt_ai_drift_locate_in_raw()` (the extractor's `$position` is in
 * STRIPPED-content coordinates and cannot be used directly). The returned
 * `position` is the RAW-content offset.
 *
 * @param int    $post_id
 * @param string $phrase          Original phrase (e.g., "recently")
 * @param int    $position        Byte offset in STRIPPED content from extractor (advisory).
 * @param string $context_snippet ~200 chars around phrase (from scan) — used to disambiguate.
 * @return array{ok:bool,suggestion:string,fingerprint:string,post_id:int,position:int}|WP_Error
 *
 * WP_Error codes:
 *   snt_ai_unavailable
 *   snt_ai_post_not_found  (404): no such post, or it has a password
 *   snt_ai_phrase_drifted  (409) — phrase no longer present in post_content
 *   snt_ai_no_replacement  (422) — AI returned PHRASE_NO_REPLACEMENT marker
 *   snt_ai_runtime_error
 *   snt_ai_empty_response
 *
 * @since 4.0.0
 */
function snt_ai_drift_suggest_impl( $post_id, $phrase, $position, $context_snippet ) {
	$gate = snt_ai_require_text_generation();
	if ( $gate ) { return $gate; }

	$post_id  = (int) $post_id;
	$position = (int) $position; // Advisory — from extractor in stripped coords; not used directly.
	$phrase   = (string) $phrase;

	$post = get_post( $post_id );
	if ( ! $post || sn_post_has_password( $post ) ) {
		return new WP_Error( 'snt_ai_post_not_found', __( 'Post not found, or it has a password: that text is not sent to the AI.', 'signal-and-noise-tools' ), array( 'status' => 404 ) );
	}

	// Pre-flight: phrase must still exist somewhere in raw post_content.
	// Resolve the RAW offset (extractor's stored $position is in stripped coords).
	$current_content = (string) $post->post_content;
	$raw_position    = snt_ai_drift_locate_in_raw( $current_content, $phrase, (string) $context_snippet );
	if ( -1 === $raw_position ) {
		return new WP_Error(
			'snt_ai_phrase_drifted',
			__( 'Phrase no longer present in post content: post was edited since the scan. Re-run the scan to refresh.', 'signal-and-noise-tools' ),
			array( 'status' => 409 )
		);
	}

	// Build the AI prompt: JSON with phrase + context + dates.
	$payload = array(
		'phrase'        => $phrase,
		'context'       => (string) $context_snippet,
		'last_modified' => substr( (string) $post->post_modified_gmt, 0, 10 ),
		'now'           => gmdate( 'Y-m-d' ),
	);
	$prompt  = wp_json_encode( $payload );
	if ( false === $prompt ) {
		return new WP_Error( 'snt_ai_runtime_error', __( 'Failed to encode AI payload.', 'signal-and-noise-tools' ), array( 'status' => 500 ) );
	}

	$result = snt_ai_generate_with_constraints( $prompt, SNT_AI_DRIFT_SUGGEST_SYSTEM, SNT_AI_DRIFT_SUGGEST_MAX_TOKENS, 'drift_phrase' );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	$suggestion = (string) $result;  // snt_ai_generate_with_constraints() already stripped the quotes.

	if ( 'PHRASE_NO_REPLACEMENT' === $suggestion ) {
		return new WP_Error( 'snt_ai_no_replacement', __( 'AI could not generate a useful replacement for this phrase.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}

	return array(
		'ok'          => true,
		'suggestion'  => $suggestion,
		'fingerprint' => snt_ai_drift_fingerprint( $current_content, $phrase, $raw_position ),
		'post_id'     => $post_id,
		'position'    => $raw_position, // RAW offset, not the extractor's stripped-coords offset.
	);
}

/**
 * Normalize a replacement for the requested whitespace posture.
 *
 * Shared by the single-splice impl below and the batch planner in
 * inc/sn-apply/batch-edits.php, so both follow ONE rule.
 *
 * @param string $replacement
 * @param bool   $preserve_whitespace
 * @return string
 */
function snt_ai_drift_normalize_replacement( $replacement, $preserve_whitespace = false ) {
	return $preserve_whitespace ? (string) $replacement : trim( (string) $replacement );
}

/**
 * Validate an already-normalized replacement: non-empty, within the length
 * ceiling, plain text.
 *
 * Shared with the batch planner like the normalizer above: the batch path
 * must enforce EXACTLY these rules.
 *
 * @param string $replacement         Already passed through snt_ai_drift_normalize_replacement().
 * @param bool   $preserve_whitespace
 * @return true|WP_Error
 */
function snt_ai_drift_replacement_error( $replacement, $preserve_whitespace = false ) {
	if ( '' === ( $preserve_whitespace ? trim( $replacement ) : $replacement ) ) {
		return new WP_Error( 'snt_ai_replacement_invalid', __( 'Replacement is empty.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	if ( strlen( $replacement ) > SNT_AI_DRIFT_REPLACEMENT_MAX_LENGTH ) {
		/* translators: %d is the maximum allowed number of characters */
		return new WP_Error( 'snt_ai_replacement_invalid', sprintf( __( 'Replacement exceeds %d characters.', 'signal-and-noise-tools' ), SNT_AI_DRIFT_REPLACEMENT_MAX_LENGTH ), array( 'status' => 422 ) );
	}
	// Reject any HTML angle brackets — replacements should be plain text.
	//
	// wp_strip_all_tags() also trims. With $preserve_whitespace a replacement such
	// as ': ' would then differ by its SPACE and not by a tag, so the probe is
	// trimmed too and the comparison stays about TAGS in both modes.
	$probe = $preserve_whitespace ? trim( (string) $replacement ) : $replacement;
	if ( $probe !== wp_strip_all_tags( $replacement ) ) {
		return new WP_Error( 'snt_ai_replacement_invalid', __( 'Replacement contains HTML: only plain text allowed.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	return true;
}

/**
 * Apply a drift-replacement to post_content. Validates the fingerprint
 * at the resolved position before splicing; returns a WP_Error if the
 * post has been modified since the suggestion was generated.
 *
 * Loads the current post_content and resolves the phrase's RAW-content
 * position via `snt_ai_drift_locate_in_raw()`. The client-passed `$position`
 * comes from Suggest, which is raw too; it is resolved again because the post
 * may have been edited in between.
 *
 * Tradeoff: each applied phrase is one wp_update_post(), so it runs every save
 * hook (indexing, cache busts, a revision, save_post listeners). That is a
 * handful per post per scan cycle.
 *
 * @since 4.0.0
 *
 * @param int    $post_id          Target post ID.
 * @param string $phrase           Original time-relative phrase from the detect pass.
 * @param int    $position         Byte offset returned by Suggest (raw coords; advisory, resolved again here).
 * @param string $replacement      Proposed replacement phrase from the suggest pass (possibly user-edited; max length enforced).
 * @param string $fingerprint      md5 from snt_ai_drift_fingerprint(), required to match.
 * @param string        $context_snippet  ~200 chars around phrase from scan, used to disambiguate phrase occurrences. Without it the first occurrence is taken.
 * @param callable|null $write_callback   Optional write-step override: when set, called as
 *                                        $write_callback( $post_id, $new_content )
 *                                        INSTEAD of wp_update_post(), so sn_apply's
 *                                        mode:"revision" can route this write through
 *                                        snt_sn_apply_stage_revision() without
 *                                        touching the live post. Must return the
 *                                        post ID (or any non-WP_Error truthy
 *                                        value) on success, WP_Error on failure.
 *                                        Default null writes with
 *                                        wp_update_post(), except to a scheduled
 *                                        post that is due (see the codes below).
 * @param bool          $preserve_whitespace Keep the replacement's edge whitespace.
 * @return array{ok:bool,post_id:int,replaced:string,with:string,old_content:string,new_content:string}|WP_Error Apply result on success; WP_Error on fingerprint mismatch or write failure.
 *
 * WP_Error codes:
 *   snt_ai_post_not_found      (404)
 *   snt_ai_apply_conflict      (409): fingerprint mismatch (post changed) OR phrase gone
 *   snt_sn_apply_schedule_overdue (409): a scheduled post that is due, which a write would publish
 *   snt_ai_replacement_invalid (422): empty / too-long / contains HTML
 *   snt_ai_capability          (403)
 *   snt_ai_write_failed        (500)
 */
function snt_ai_drift_apply_impl( $post_id, $phrase, $position, $replacement, $fingerprint, $context_snippet = '', $write_callback = null, $preserve_whitespace = false ) {
	$post_id         = (int) $post_id;
	$position        = (int) $position; // Advisory — re-resolved below.
	$phrase          = (string) $phrase;
	// $preserve_whitespace: emdash_replace's replacements carry MEANINGFUL edge
	// whitespace (': ', '. ', ', ', ' (', ') '), and trimming it would join two words
	// (`reach for:the studio`). Drift's own callers pass false and keep trimming,
	// which is right for a whole-phrase swap.
	$replacement     = snt_ai_drift_normalize_replacement( $replacement, $preserve_whitespace );
	$fingerprint     = (string) $fingerprint;
	$context_snippet = (string) $context_snippet;

	$replacement_error = snt_ai_drift_replacement_error( $replacement, $preserve_whitespace );
	if ( is_wp_error( $replacement_error ) ) {
		return $replacement_error;
	}
	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return new WP_Error( 'snt_ai_capability', __( 'You cannot edit this post.', 'signal-and-noise-tools' ), array( 'status' => 403 ) );
	}

	$post = get_post( $post_id );
	if ( ! $post ) {
		return new WP_Error( 'snt_ai_post_not_found', __( 'Post not found.', 'signal-and-noise-tools' ), array( 'status' => 404 ) );
	}

	$current_content = (string) $post->post_content;

	// Resolve the raw-content position again: the post may have been edited
	// between suggest and apply.
	$raw_position = snt_ai_drift_locate_in_raw( $current_content, $phrase, $context_snippet );
	if ( -1 === $raw_position ) {
		return new WP_Error( 'snt_ai_apply_conflict', __( 'Phrase no longer present in post content. Re-run scan.', 'signal-and-noise-tools' ), array( 'status' => 409 ) );
	}

	// Fingerprint must still match at the resolved position.
	$current_fp = snt_ai_drift_fingerprint( $current_content, $phrase, $raw_position );
	if ( $current_fp !== $fingerprint ) {
		return new WP_Error( 'snt_ai_apply_conflict', __( 'Post changed since scan. Re-run scan to refresh.', 'signal-and-noise-tools' ), array( 'status' => 409 ) );
	}

	// Splice at the resolved raw-content position.
	$new_content = substr_replace( $current_content, $replacement, $raw_position, strlen( $phrase ) );
	// A plain-text replacement spliced inside an attribute value can still close
	// the value and add a handler; refuse what the splice adds (sn-apply/active-content.php).
	$spliced = snt_sn_apply_splice_active_error( $current_content, $new_content, 'payload.replacement' );
	if ( is_wp_error( $spliced ) ) {
		return $spliced;
	}

	if ( is_callable( $write_callback ) ) {
		$result = call_user_func( $write_callback, $post_id, $new_content );
	} else {
		$overdue = snt_sn_apply_schedule_overdue_error( $post );
		if ( $overdue ) {
			return $overdue;
		}
		$result = wp_update_post( wp_slash( array(
			'ID'           => $post_id,
			'post_content' => $new_content,
		) ), true );
	}

	if ( is_wp_error( $result ) ) {
		/* translators: %s is the error message from wp_update_post() */
		return new WP_Error( 'snt_ai_write_failed', sprintf( __( 'wp_update_post failed: %s', 'signal-and-noise-tools' ), $result->get_error_message() ), array( 'status' => 500 ) );
	}

	return array(
		'ok'          => true,
		'post_id'     => $post_id,
		'replaced'    => $phrase,
		'with'        => $replacement,
		'old_content' => $current_content,
		'new_content' => $new_content,
	);
}
