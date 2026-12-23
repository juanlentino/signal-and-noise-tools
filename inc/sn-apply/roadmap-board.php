<?php
/**
 * Signal & Noise Tools — sn_apply change.type "roadmap_board": the
 * board-as-data write path for the hub-wide maturity roadmap
 * (inc/maturity-roadmap-shortcode.php). Split into its own file per the
 * per-type convention sessions 6c/7 established (sn-apply-create-draft.php,
 * sn-apply-restore-revision.php).
 *
 * WHY THIS EXISTS: the owner's standing rule is that roadmap COPY is
 * content, not code — it should ship without a version bump or a deploy.
 * Before this type, every sentence edit to the board was a PHP edit + a
 * tag + a deploy (v10.56.3 and v10.56.4 were both roadmap-copy releases).
 * This type stores an owner-approved override in an option the shortcode
 * reads (option-canonical when valid; the static PHP array remains the
 * versioned default and disaster-recovery floor).
 *
 * Contract, mirroring the door's existing postures:
 * - PUBLISH-ONLY: an option has no WordPress revision to stage — the same
 *   structural refusal og_card/anchor_sweep use. Combined with gate 3's
 *   identity grant, only the rw door's bound owner credential can execute.
 * - Fingerprint REQUIRED (422 when absent, via array_key_exists — the
 *   codebase's present-vs-empty idiom; 409 when stale): binds to the
 *   CURRENT effective board's hash (sn_maturity_roadmap_board_fingerprint()).
 *   The observe step is a dry_run call itself: gates.fingerprint.observed
 *   always carries the current hash and diff.before the current board, so
 *   a caller needs no separate read tool — deliberate, per the MCP
 *   consolidation program's no-new-tools posture.
 * - Gate 2 delegates to snt_sn_apply_roadmap_board_problems(): structure
 *   bounds, plain-prose-only, and the banned-token sweep that mirrors the
 *   public page's leak-sweep test — a board that would fail the page's
 *   security contract is refused at the door, never rendered. The text of
 *   the board is held to what an agent's text may hold, as every field is.
 * - payload.reset === true deletes the override (back to code-canonical);
 *   otherwise payload.board is the FULL replacement board (wholesale, like
 *   the option it writes — there is no per-cell patch shape).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gate 1 (fingerprint) for roadmap_board — the sentence_replace /
 * restore_revision binding, pointed at the effective board instead of a
 * post's content_hash. Same return shape as every other gate-1 branch.
 *
 * @param array $change The raw change{} input.
 * @return array
 */
function snt_sn_apply_gate1_roadmap_board( array $change ) {
	$observed = sn_maturity_roadmap_board_fingerprint( sn_maturity_roadmap_effective_board() );
	if ( ! array_key_exists( 'fingerprint', $change ) ) {
		return array(
			'passed'       => false,
			'expected'     => null,
			'observed'     => $observed,
			'skipped'      => null,
			'detail'       => 'change.fingerprint is required for roadmap_board: this response\'s gates.fingerprint.observed IS the current fingerprint, and diff.before the current board — re-issue the call with it.',
			'new_content'  => null,
			'error_code'   => 'snt_sn_apply_missing_fingerprint',
			'error_status' => 422,
		);
	}
	$fingerprint = (string) $change['fingerprint'];
	$passed      = hash_equals( $observed, $fingerprint );
	return array(
		'passed'      => $passed,
		'expected'    => $fingerprint,
		'observed'    => $observed,
		'skipped'     => null,
		'detail'      => $passed ? null : 'The roadmap board has changed since this fingerprint was observed (re-run a dry_run to observe the current board and fingerprint, then retry: the stale-branch merge conflict).',
		'new_content' => null,
	);
}

/**
 * Every problem of a board an agent sends: the shared validator's, and what an
 * agent's text may not hold (active-by-name.php), in a label or in an item. The
 * page prints both as plain words.
 *
 * @param mixed $board payload.board as sent.
 * @return string[] Empty when the board may be written.
 */
function snt_sn_apply_roadmap_board_problems( $board ) {
	$items = (array) $board;
	$words = array_keys( $items );
	array_walk_recursive(
		$items,
		static function ( $item ) use ( &$words ) {
			$words[] = (string) $item;
		}
	);
	$active = snt_sn_apply_active_refusal( array_column( snt_sn_apply_active_text( implode( "\n", $words ) ), 0 ), 'change.payload.board' );
	return array_merge( sn_maturity_roadmap_board_problems( $board ), is_wp_error( $active ) ? array( $active->get_error_message() ) : array() );
}

/**
 * Gate 2 (server-side validation) for roadmap_board — every problem the
 * check above reports becomes an error-severity finding, which the
 * orchestrator already treats as a blocking gate failure (422). reset:true
 * skips board validation entirely: there is nothing to validate about a
 * deletion, and requiring a valid board alongside reset would make the
 * recovery path depend on the thing being recovered from.
 *
 * @param array $change The raw change{} input.
 * @return array{checks:string[],findings:array}
 */
function snt_sn_apply_gate2_roadmap_board( array $change ) {
	$payload = (array) ( $change['payload'] ?? array() );
	if ( true === ( $payload['reset'] ?? false ) ) {
		return array( 'checks' => array( 'roadmap_board' ), 'findings' => array() );
	}
	$findings = array();
	foreach ( snt_sn_apply_roadmap_board_problems( $payload['board'] ?? null ) as $problem ) {
		$findings[] = array(
			'check'    => 'roadmap_board',
			'severity' => 'error',
			'message'  => $problem,
		);
	}
	return array( 'checks' => array( 'roadmap_board' ), 'findings' => $findings );
}

/**
 * The dry_run / gate-failure diff for roadmap_board: before is ALWAYS the
 * current effective board (this is the type's read surface — see the file
 * docblock), after is the proposed board (null on reset, mirroring the
 * deletion it previews).
 *
 * merge carries the drift a writer needs to see BEFORE overwriting: which
 * cells code and the override have both moved since the override's base
 * (see inc/maturity-roadmap-merge.php). Before this, a conflict was only
 * discoverable by reading the rendered page and noticing an edit didn't
 * appear — now it's in the same call a caller already makes to observe the
 * fingerprint. `before` and `merge` come from ONE sn_maturity_roadmap_
 * effective_report() call here, so THOSE TWO can never disagree with EACH
 * OTHER. That is narrower than "computed once per request": gate 1
 * (snt_sn_apply_gate1_roadmap_board()) always runs before this function and
 * independently calls sn_maturity_roadmap_effective_board(), which computes
 * the same report a second time — a pre-existing duplicate call this change
 * didn't introduce and doesn't remove. Harmless: the merge is deterministic
 * and nothing mutates the option mid-request, so a second computation reads
 * the same inputs and produces the same output; not worth threading a
 * computed report through the gate pipeline just to save an in-memory array
 * rebuild.
 *
 * @param array $change The raw change{} input.
 * @return array{before:mixed,after:mixed,blocks_touched:int,merge:array{conflicts:array,code_landed:array,override_held:array}}
 */
function snt_sn_apply_roadmap_board_diff( array $change ) {
	$payload = (array) ( $change['payload'] ?? array() );
	$after   = true === ( $payload['reset'] ?? false ) ? null : ( $payload['board'] ?? null );
	$report  = sn_maturity_roadmap_effective_report();
	return array(
		'before'         => $report['merged'],
		'after'          => $after,
		'blocks_touched' => 0,
		// The drift a writer needs to see BEFORE writing: cells where code and
		// the override have both moved. Empty is the normal case.
		'merge'          => array(
			'conflicts'     => $report['conflicts'],
			'code_landed'   => $report['code_landed'],
			'override_held' => $report['override_held'],
			// `invalid`: the CURRENT merge (the one this write is about to
			// replace) failed validation, so `before` above is the static
			// board rather than the real merge, and `conflicts` reads empty
			// by construction — a dry run against a broken merge must not
			// look like a dry run against a clean one. Default false, not
			// absent: an absent key and a false one read identically to a
			// careless caller, the same argument RB8 makes for the three
			// list fields (see inc/health-check-roadmap-drift.php, the
			// Health check that reads this same signal).
			'invalid'       => (bool) ( $report['invalid'] ?? false ),
		),
	);
}

/**
 * The write: option update (or delete, on reset). Gates 1-3 have already
 * passed when this runs; the payload's board re-validates once more as a
 * belt (a TOCTOU-shaped defense — gate 2 ran on the same request, but this
 * write refuses rather than trusts). autoload 'no': the option is read
 * only when the roadmap page renders.
 *
 * @param array $payload The change.payload input.
 * @return array{ok:bool,diff:array,revision_id:null,write_result:array}|WP_Error
 */
function snt_sn_apply_write_roadmap_board( array $payload ) {
	$before = sn_maturity_roadmap_effective_board();

	if ( true === ( $payload['reset'] ?? false ) ) {
		delete_option( SN_MATURITY_ROADMAP_OPTION );
		return array(
			'ok'           => true,
			'diff'         => array( 'before' => $before, 'after' => sn_maturity_roadmap_static_board(), 'blocks_touched' => 0 ),
			'revision_id'  => null,
			'write_result' => array( 'ok' => true, 'reset' => true ),
		);
	}

	$board = $payload['board'] ?? null;
	if ( array() !== snt_sn_apply_roadmap_board_problems( $board ) ) {
		return new WP_Error( 'snt_sn_apply_roadmap_board_invalid', __( 'payload.board failed validation at the write step.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	// Record the static board this override was derived from. That base is what
	// lets the read path tell an override edit from a code edit, so both can
	// land — see inc/maturity-roadmap-merge.php. Writing a BARE board here (as
	// this did until v12.6.0) reads back as v1 "unknown provenance", which
	// collapses the merge into the wholesale shadowing it exists to replace.
	//
	// The bool return is deliberately ignored: update_option() (which this
	// wraps) returns false both when the write fails AND when the new value
	// is identical to what's already stored — an ordinary idempotent rewrite,
	// not a failure. The option holds exactly what was asked for either way,
	// so there is nothing here for a caller to react to. Do not add an
	// `if ( ! snt_roadmap_store_envelope( … ) )` error path on this — it
	// would fail a write that succeeded in every sense that matters.
	snt_roadmap_store_envelope( $board, sn_maturity_roadmap_static_board() );
	return array(
		'ok'           => true,
		'diff'         => array( 'before' => $before, 'after' => $board, 'blocks_touched' => 0 ),
		'revision_id'  => null,
		'write_result' => array( 'ok' => true, 'reset' => false, 'families' => count( (array) $board ) ),
	);
}
