<?php
/**
 * Surface coverage for the sn_apply family.
 *
 * Written BEFORE the files moved under inc/sn-apply/, so the same guard runs on
 * both layouts and the move has to prove it changed nothing. Copies the shape
 * used for admin-post-actions (v12.21.2), content-migrations (v12.21.3) and
 * ai-bootstrap (v12.21.4).
 *
 * What it protects:
 *
 *   1. Every family file is required EXACTLY ONCE, by the loader once the
 *      package exists, or by the bootstrap before that. Twice is a redeclare
 *      fatal; zero is a silently missing surface. A parts file (house line
 *      cap, 2026-10-14) is required by its shell, a family file, so the
 *      packaged count walks from the loader through every file it reaches.
 *      Only real `require(_once) __DIR__ . '/...'` lines count, and only in
 *      reachable files: two orphans requiring each other, or a commented-out
 *      require, still read as MISSING.
 *   2. snt_ability_sn_apply() is declared exactly once in the whole tree.
 *   3. The 88-function public surface is unchanged (86 at the package move,
 *      plus the two active-content functions of the 2026-10-16 audit). Function names survive a
 *      move; that is the whole reason a move is safe, so it is asserted rather
 *      than assumed.
 *
 * The layout is DETECTED, not declared - a guard hardcoded to one arrangement
 * would go green for the wrong reason the moment the arrangement changed.
 *
 * Run: php tests/sn-apply-surface-coverage.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function eq( $e, $a, $m ) { ok( $e === $a, $m . ( $e === $a ? '' : ' (expected ' . var_export( $e, true ) . ', got ' . var_export( $a, true ) . ')' ) ); }

$root = dirname( __DIR__ );

/** The functions this family declares: 86 at the package move, plus five since. */
$expected_surface = array(
	'snt_ability_sn_apply',
	'snt_content_form_pages',              // 2026-12-30: the Pages a Content form writes, and the fields each save writes.
	'snt_sn_apply_fields_written',
	'snt_sn_apply_generated_page_refusal',
	'snt_sn_apply_active_constructs',      // 2026-10-16 audit: the active-content refusal.
	'snt_sn_apply_active_content_gate',    // 2026-12-22: the same refusal as one gate-2 finding for every body edit.
	'snt_sn_apply_active_found',
	'snt_sn_apply_active_kept',            // 2026-12-22: each text is read as written and as core's filter leaves it.
	'snt_sn_apply_active_read',
	'snt_sn_apply_active_block',           // 2026-12-22: what WordPress prints in place of a name.
	'snt_sn_apply_active_in_body',
	'snt_sn_apply_active_text',
	'snt_sn_apply_active_style',
	'snt_sn_apply_active_attributes',      // 2026-12-22: an element's attributes are a list too.
	'snt_sn_apply_active_id',
	'snt_sn_apply_attribute_is_plain',
	'snt_sn_apply_active_in_tag',
	'snt_sn_apply_create_draft_active_errors',
	'snt_sn_apply_active_content_error',
	'snt_sn_apply_text_script_url',        // 2026-10-16: the refusal rebuilt on core keeps one text probe.
	'snt_sn_apply_splice_active_error',    // 2026-10-16: a prose splice cannot break out of an attribute.
	'snt_sn_apply_holds_timed_block',      // 2026-12-23: whether a body holds a block shown at some times or never.
	'snt_sn_apply_blocks_paired',          // 2026-12-23: whether every block marker of a body has its pair.
	'snt_sn_apply_active_refusal',
	'snt_sn_apply_apply_one',
	'snt_sn_apply_apply_staged_meta_for_post',
	'snt_sn_apply_audit_enrichment',
	'snt_sn_apply_backfill_fingerprint',       // 2026-10-17: change_class_backfill.
	'snt_sn_apply_backfill_payload_problems',
	'snt_sn_apply_backfill_plan',
	'snt_sn_apply_backfill_totals',
	'snt_sn_apply_backfill_write_days',
	'snt_sn_apply_change_class_backfill_diff',
	'snt_sn_apply_change_class_gate', // 2026-10-17: the change-class rule as a gate-2 finding.
	'snt_sn_apply_autokey_excluded_types',
	'snt_sn_apply_batch_changes_impl',
	'snt_sn_apply_batch_edit_has_per_edit_fingerprint',
	'snt_sn_apply_batch_edit_types',
	'snt_sn_apply_batch_edits_impl',
	'snt_sn_apply_batch_overlap_error',
	'snt_sn_apply_block_delimiter_findings',
	'snt_sn_apply_block_delimiters',          // 2026-11-10: the one delimiter reader, on core's WP_Block_Processor.
	'snt_sn_apply_block_span_tree',           // 2026-11-10: nested block spans from those delimiters.
	'snt_sn_apply_fp_path',                   // 2026-11-10: index path of a fingerprint-matched block.
	'snt_sn_apply_fp_splice',                 // 2026-11-10: the fingerprint apply splices that block's bytes only.
	'snt_sn_apply_block_edit_anchor_min_error',
	'snt_sn_apply_block_edit_compute',
	'snt_sn_apply_block_edit_compute_move',
	'snt_sn_apply_block_edit_impl',
	'snt_sn_apply_block_edit_locate',
	'snt_sn_apply_block_edit_payload_error',
	'snt_sn_apply_block_edit_prose_delta',
	'snt_sn_apply_block_edit_removal_range',
	'snt_sn_apply_block_edit_resolve_span',
	'snt_sn_apply_block_edit_parser_agrees',   // 2026-11-10: the span must be the block parse_blocks() sees.
	'snt_sn_apply_block_edit_scan_spans',
	'snt_sn_apply_block_edit_span_for_path',
	'snt_sn_apply_block_edit_unknown_block',
	'snt_sn_apply_canonical_target',
	'snt_sn_apply_change_is_insertion',
	'snt_sn_apply_change_types',
	'snt_sn_apply_changes_conflict',
	'snt_sn_apply_changes_conflict_error',
	'snt_sn_apply_changes_error',
	'snt_sn_apply_create_draft_count_blocks',
	'snt_sn_apply_create_draft_preview',
	'snt_sn_apply_delete_draft_diff',
	'snt_sn_apply_dry_run_diff',
	'snt_sn_apply_effective_idempotency_key',
	'snt_sn_apply_ensure_rollback_snapshot',
	'snt_sn_apply_execute_write',
	'snt_sn_apply_gate1_fingerprint',
	'snt_sn_apply_gate1_previewed',           // The write itself says what a dry run shows.
	'snt_sn_apply_gate1_change_class_backfill',
	'snt_sn_apply_gate1_roadmap_board',
	'snt_sn_apply_gate2_add_refusal',
	'snt_sn_apply_gate2_change_class_backfill',
	'snt_sn_apply_gate2_create_draft',
	'snt_sn_apply_gate2_delete_draft',
	'snt_sn_apply_gate2_dismiss',
	'snt_sn_apply_gate2_restore_revision',
	'snt_sn_apply_gate2_roadmap_board',
	'snt_sn_apply_roadmap_board_problems',
	'snt_sn_apply_gate2_validation',
	'snt_sn_apply_gate_capability',
	'snt_sn_apply_gate_idempotency',
	'snt_sn_apply_granted_modes',
	'snt_sn_apply_idempotency_get_blob',
	'snt_sn_apply_idempotency_prune_rows',
	'snt_sn_apply_idempotency_record',
	'snt_sn_apply_idempotency_row_is_over',   // How long an answer covers a repeat of its call.
	'snt_sn_apply_idempotency_store_key',
	'snt_sn_apply_is_batch_target',
	'snt_sn_apply_target_props',     // 2026-10-26: one target property list for the schema and the batch check
	'snt_sn_apply_batch_scope_error', // 2026-10-26: a list item is held to the single target's scope enum
	'snt_sn_apply_is_owner_credential',
	'snt_sn_apply_link_prose_normalize',
	'snt_sn_apply_link_reshape_compute',
	'snt_sn_apply_link_reshape_impl',
	'snt_sn_apply_link_reshape_locate',
	'snt_sn_apply_link_reshape_pair_error',
	'snt_sn_apply_mode_support',
	'snt_sn_apply_pending_staged_meta_for_post',
	'snt_sn_apply_plan_batch_edits',
	'snt_sn_apply_plan_block_claim',
	'snt_sn_apply_plan_changes',
	'snt_sn_apply_plan_one_change',
	'snt_sn_apply_plan_prose_claim',
	'snt_sn_apply_redraw_card',               // The share card, once staged settings it prints are stored.
	'snt_sn_apply_resolve_tag_ids',
	'snt_sn_apply_resolve_target',
	'snt_sn_apply_restore_revision_precheck',
	'snt_sn_apply_live_write_callback',
	'snt_sn_apply_revision_write_callback',
	'snt_sn_apply_roadmap_board_diff',
	'snt_sn_apply_schedule_overdue_error',
	'snt_sn_apply_sentence_pair_error',
	'snt_sn_apply_sentence_replace_impl',
	'snt_sn_apply_target_error_response',
	'snt_sn_apply_unlink_anchor_error',
	'snt_sn_apply_unlink_compute',
	'snt_sn_apply_unlink_impl',
	'snt_sn_apply_write_change_class_backfill',
	'snt_sn_apply_write_create_draft',
	'snt_sn_apply_write_delete_draft',
	'snt_sn_apply_write_preserving_schedule',
	'snt_sn_apply_write_restore_revision',
	'snt_sn_apply_write_roadmap_board',
	'snt_sn_apply_write_surfaces',
	'snt_sn_apply_surfaces_diff',
	'snt_sn_apply_field_label_findings',
	'snt_sn_apply_stored_words',              // What the gates read, for the write to find again.
	'snt_sn_apply_write_alone',               // The write, alone on its post.
	// What a staged change proposes, kept with its revision.
	'snt_sn_apply_carried_fields',
	'snt_sn_apply_is_saved_revision',
	'snt_sn_apply_keep_staged_note',
	'snt_sn_apply_revision_fields',
	'snt_sn_apply_revisions_newest_first',
	'snt_sn_apply_staged_change_error',
	'snt_sn_apply_staged_note',
	'snt_sn_apply_staged_note_for',
	'snt_sn_apply_waiting_changes',
	'snt_sn_apply_mark_accepted',
);

/* ── layout detection ──────────────────────────────────────────────────── */
$packaged = is_dir( $root . '/inc/sn-apply' );
$family   = $packaged
	? glob( $root . '/inc/sn-apply/*.php' )
	: glob( $root . '/inc/sn-apply-*.php' );
$loader   = $root . '/inc/abilities-sn-apply.php';

ok( is_array( $family ) && count( $family ) >= 13, 'the family is found: ' . count( (array) $family ) . ' files, layout=' . ( $packaged ? 'packaged' : 'flat' ) );
ok( file_exists( $loader ), 'the public path inc/abilities-sn-apply.php still exists (it is what tests and the bootstrap require)' );

/* ── who requires the family? the loader once packaged, else the bootstrap ── */
$requirer_path = $packaged ? $loader : ( $root . '/signal-and-noise-tools.php' );
$requirer      = (string) file_get_contents( $requirer_path );
$requirer_name = str_replace( $root . '/', '', $requirer_path );

// Packaged: path => source for the loader and every family file. A shell
// requires its parts, so the walk below follows the loader into them.
$texts = array();
foreach ( array_merge( array( $loader ), (array) $family ) as $f ) {
	$texts[ $f ] = (string) file_get_contents( $f );
}

/**
 * Packaged layout: how many real require(_once) lines reach each file, counted
 * only in files reachable from the loader. A real line is the house form,
 * `require_once __DIR__ . '/x.php';` at the start of a line (the loader writes
 * '/sn-apply/x.php'), so a `// require_once ...` comment is not one, and an
 * orphan's require of another orphan is never read because no walk reaches it.
 * ponytail: a require_once opening a line inside a block comment still counts;
 * nothing in the family does that, so it is left as the known ceiling.
 *
 * @param string $start Absolute path of the loader.
 * @param array  $texts Absolute path => source text.
 * @return array Absolute path => count.
 */
function sasc_reachable_require_counts( $start, array $texts ) {
	$counts = array();
	$seen   = array( $start => true );
	$queue  = array( $start );
	while ( $queue ) {
		$from = array_shift( $queue );
		preg_match_all( "/^\\s*require(?:_once)?\\s+__DIR__\\s*\\.\\s*'\\/([a-z0-9\\/._-]+\\.php)'\\s*;/m", $texts[ $from ] ?? '', $m );
		foreach ( $m[1] as $rel ) {
			$to            = dirname( $from ) . '/' . $rel;
			$counts[ $to ] = ( $counts[ $to ] ?? 0 ) + 1;
			if ( ! isset( $seen[ $to ] ) && isset( $texts[ $to ] ) ) {
				$seen[ $to ] = true;
				$queue[]     = $to;
			}
		}
	}
	return $counts;
}
$reach = $packaged ? sasc_reachable_require_counts( $loader, $texts ) : array();

/**
 * Count how many times a family file is required by the given source text.
 * Matches the basename so it is indifferent to SNT_PATH vs __DIR__ spelling.
 */
function sasc_require_count( $source, $basename ) {
	// The basename must be preceded by a path separator or a quote. Without
	// that boundary 'revision.php' also matches inside 'restore-revision.php'
	// and the guard reports a phantom duplicate - which it did, on the first
	// run against the packaged layout.
	return preg_match_all(
		'/require(_once)?[^;\n]*[\'"\/]' . preg_quote( $basename, '/' ) . '/',
		$source
	);
}

$missing = array();
$dupes   = array();
foreach ( $family as $f ) {
	$b = basename( $f );
	$n = $packaged ? ( $reach[ $f ] ?? 0 ) : sasc_require_count( $requirer, $b );
	if ( 0 === $n ) { $missing[] = $b; }
	if ( $n > 1 )   { $dupes[]   = $b . " (x$n)"; }
}
ok( array() === $missing, 'every family file is required by ' . $requirer_name . ( $packaged ? ' or by a shell it reaches, on a real require_once line' : '' ) . ( $missing ? ' - MISSING: ' . implode( ', ', $missing ) : '' ) );
ok( array() === $dupes,   'and none is required twice (a second require_once is dead weight; a second require is a fatal)' . ( $dupes ? ' - ' . implode( ', ', $dupes ) : '' ) );

/* ── NEGATIVE CONTROL: dropping one require must be detected ──────────────
   Simulated against the source text rather than by editing the repo, so the
   control runs on every sweep instead of once during development. */
$victim  = basename( $family[0] );
$drop    = '/^.*' . preg_quote( $victim, '/' ) . '.*$/m';
if ( $packaged ) {
	$broken = sasc_reachable_require_counts( $loader, array_map( function ( $t ) use ( $drop ) { return preg_replace( $drop, '', $t ); }, $texts ) );
	ok( 0 === ( $broken[ $family[0] ] ?? 0 ), 'NEGATIVE CONTROL: with its require line removed, ' . $victim . ' reads as MISSING - the guard can fail' );

	// The two blind spots of a whole-text count: two orphans that require each
	// other, and a require that is only a comment in a reachable file.
	$dir   = dirname( $family[0] );
	$plant = $texts;
	$plant[ $dir . '/zz-a.php' ] = "<?php\nrequire_once __DIR__ . '/zz-b.php';\n";
	$plant[ $dir . '/zz-b.php' ] = "<?php\nrequire_once __DIR__ . '/zz-a.php';\n";
	$plant[ $dir . '/zz-c.php' ] = "<?php\n";
	$plant[ $family[0] ]        .= "\n// require_once __DIR__ . '/zz-c.php';\n";
	$planted = sasc_reachable_require_counts( $loader, $plant );
	ok( ! isset( $planted[ $dir . '/zz-a.php' ] ) && ! isset( $planted[ $dir . '/zz-b.php' ] ) && ! isset( $planted[ $dir . '/zz-c.php' ] ), 'NEGATIVE CONTROL: two orphans requiring each other, and a commented-out require, all read as MISSING' );
} else {
	$broken = preg_replace( $drop, '', $requirer );
	ok( 0 === sasc_require_count( $broken, $victim ), 'NEGATIVE CONTROL: with its require line removed, ' . $victim . ' reads as MISSING - the guard can fail' );
}

/* ── one declaration of the public entry point ─────────────────────────── */
$decls = 0;
foreach ( array_merge( $family, array( $loader ) ) as $f ) {
	$decls += preg_match_all( '/^function\s+snt_ability_sn_apply\s*\(/m', (string) file_get_contents( $f ) );
}
eq( 1, $decls, 'snt_ability_sn_apply() is declared exactly once across the family' );

/* ── the function surface survived ─────────────────────────────────────── */
$found = array();
foreach ( array_merge( $family, array( $loader ) ) as $f ) {
	if ( preg_match_all( '/^function\s+([a-z0-9_]+)\s*\(/m', (string) file_get_contents( $f ), $m ) ) {
		$found = array_merge( $found, $m[1] );
	}
}
sort( $found );
$expected = $expected_surface;
sort( $expected );

$lost  = array_values( array_diff( $expected, $found ) );
$added = array_values( array_diff( $found, $expected ) );
ok( array() === $lost, 'no function was LOST' . ( $lost ? ': ' . implode( ', ', $lost ) : ' (' . count( $expected ) . ' pinned)' ) );
ok( array() === $added, 'no function appeared unannounced' . ( $added ? ': ' . implode( ', ', $added ) . ' - if deliberate, add it to $expected_surface' : '' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
