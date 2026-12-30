<?php
/**
 * Standalone tests for sn_apply change.type "restore_revision" (MCP
 * consolidation session 7, the acceptance path):
 * signal-noise/sn-apply. See inc/sn-apply/restore-revision.php's docblock
 * for the full design: publish-only via the existing mode-support
 * mechanism, a structural pre-check BEFORE the four gates, a REAL
 * fingerprint scheme bound to the live post's content_hash, gate 2 run
 * against the REVISION's own fields, a self-guaranteed rollback snapshot,
 * and the staged-meta queue's first application path.
 *
 * Same bootstrap/stub conventions as the sibling sn_apply test files (see
 * tests/abilities-sn-apply.php's docblock for the full rationale: standalone
 * fixture per file, each prints its own "N passed, M failed." for the
 * tests/*.php CI glob).
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) )       { define( 'ABSPATH', '/' ); }

// v13.109.6: the write door now hands core SLASHED data, per WP's own contract.
// These fakes must therefore behave like core: wp_slash() on the way in,
// wp_unslash() inside the writer. Stubbing wp_slash as identity would make this
// suite blind to the exact bug the contract exists to prevent.
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'ARRAY_A' ) )       { define( 'ARRAY_A', 'ARRAY_A' ); }
if ( ! defined( 'OBJECT' ) )        { define( 'OBJECT', 'OBJECT' ); }
foreach ( array( 'NOW' => 'now', 'ABOUT' => 'about', 'USES' => 'uses', 'WORKFLOW' => 'workflow' ) as $page => $slug ) { define( "SN_{$page}_SLUG", $slug ); }
function get_page_by_path( $path ) { return null; } // No Page here is written from a Content form (tests/generated-page-refusal.php has those).

error_reporting( E_ALL );
$GLOBALS['__php_errors'] = array();
set_error_handler( function ( $no, $str, $file, $line ) {
	$GLOBALS['__php_errors'][] = "$str @ $file:$line";
	return true;
} );

$pass = 0; $fail = 0;
function ok( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "PASS: $msg\n"; }
	else { $fail++; echo "FAIL: $msg\n"; }
}
function eq( $expected, $actual, $msg ) {
	ok( $expected === $actual, $msg . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/* ════════════════════════════════════════════════════════════════════════
 * WP + rails stubs (BEFORE the SUT loads) — same shapes as the sibling
 * sn_apply test files.
 * ════════════════════════════════════════════════════════════════════════ */

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
		public function get_error_code() { return $this->code; }
		public function get_error_data( $key = '' ) { return $this->data; }
		public function get_error_message() { return $this->message; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $x ) { return $x instanceof WP_Error; } }
if ( ! function_exists( '__' ) )  { function __( $s, $d = null ) { return $s; } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d, $opts = 0 ) { return json_encode( $d, $opts ); } }
if ( ! function_exists( 'add_action' ) ) { function add_action( $t, $c, $p = 10, $a = 1 ) { return true; } }
if ( ! function_exists( 'apply_filters' ) ) {
	$GLOBALS['__filters'] = array();
	function apply_filters( $h, $v ) { foreach ( $GLOBALS['__filters'][ $h ] ?? array() as $cb ) { $v = $cb( $v ); } return $v; }
}

$GLOBALS['__next_id']            = 1000;
$GLOBALS['__posts']              = array(); // id => ARRAY_A row
$GLOBALS['__post_meta']          = array();
$GLOBALS['__options']            = array();
$GLOBALS['__transients']         = array();
$GLOBALS['__write_calls']        = array( 'wp_update_post' => 0, 'update_post_meta' => 0, '_wp_put_post_revision' => 0, 'update_option' => 0, 'delete_option' => 0, 'set_transient' => 0 );
$GLOBALS['__audit_calls']        = array();
$GLOBALS['__bound_uuid']         = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
$GLOBALS['__auth_uuid']          = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa'; // = bound => owner, by default
$GLOBALS['__revisions_to_keep']  = -1; // unlimited

function tf_post( $id, $overrides = array() ) {
	$defaults = array(
		'ID' => $id, 'post_title' => "Post $id", 'post_name' => "post-$id",
		'post_status' => 'publish', 'post_type' => 'post', 'post_parent' => 0,
		'post_date' => '2026-06-01 10:00:00', 'post_modified' => '2026-07-01 10:00:00',
		'post_modified_gmt' => '2026-07-01 10:00:00', 'post_content' => '', 'post_excerpt' => '',
	);
	// MEDIUM 1 fix (REJECT #10): a real revision's post_name carries core's
	// own "{parent}-revision-v1" / "{parent}-autosave-v1" idiom (real 6.9
	// source, wp-includes/revision.php's _wp_post_revision_data()) -- never
	// the generic "post-$id" default -- so a fixture representing a
	// pre-existing revision defaults to the REVISION shape unless the caller
	// overrides post_name explicitly (e.g. to model an autosave row).
	if ( 'revision' === ( $overrides['post_type'] ?? '' ) && ! isset( $overrides['post_name'] ) ) {
		$defaults['post_name'] = ( (int) ( $overrides['post_parent'] ?? 0 ) ) . '-revision-v1';
	}
	$GLOBALS['__posts'][ $id ] = array_merge( $defaults, $overrides );
}

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id, $output = 'OBJECT' ) {
		$row = $GLOBALS['__posts'][ (int) $id ] ?? null;
		if ( null === $row ) { return null; }
		return 'ARRAY_A' === $output ? $row : (object) $row;
	}
}
if ( ! function_exists( 'current_user_can' ) ) { function current_user_can( $cap, $id = null ) { return true; } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
if ( ! function_exists( 'post_type_exists' ) ) { function post_type_exists( $t ) { return in_array( $t, array( 'post', 'page', 'attachment' ), true ); } }
if ( ! function_exists( 'get_post_type_object' ) ) { function get_post_type_object( $t ) { $o = new stdClass(); $o->public = 'attachment' !== $t; return $o; } }
if ( ! function_exists( 'parse_blocks' ) ) { function parse_blocks( $content ) { return array(); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'get_option' ) )    { function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = null ) { $GLOBALS['__write_calls']['update_option']++; $GLOBALS['__options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { $GLOBALS['__write_calls']['delete_option']++; unset( $GLOBALS['__options'][ $k ] ); return true; } }
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key, $single = false ) {
		if ( ! array_key_exists( $key, $GLOBALS['__post_meta'][ (int) $id ] ?? array() ) ) { return $single ? '' : array(); }
		$v = $GLOBALS['__post_meta'][ (int) $id ][ $key ];
		return $single ? $v : array( $v );
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		$value = wp_unslash( $value ); $GLOBALS['__write_calls']['update_post_meta']++; $GLOBALS['__post_meta'][ (int) $id ][ $key ] = $value; return true; }
}
if ( ! function_exists( 'delete_post_meta' ) ) { function delete_post_meta( $id, $key ) { unset( $GLOBALS['__post_meta'][ (int) $id ][ $key ] ); return true; } }

if ( ! function_exists( 'wp_update_post' ) ) {
	function wp_update_post( $args, $wp_error = false ) {
		$args = wp_unslash( $args );
		$GLOBALS['__write_calls']['wp_update_post']++;
		$id = (int) ( $args['ID'] ?? 0 );
		if ( ! isset( $GLOBALS['__posts'][ $id ] ) ) { return $wp_error ? new WP_Error( 'invalid_post', 'no such post' ) : 0; }
		foreach ( $args as $k => $v ) { if ( 'ID' !== $k ) { $GLOBALS['__posts'][ $id ][ $k ] = $v; } }
		return $id;
	}
}
if ( ! function_exists( 'post_type_supports' ) ) { function post_type_supports( $t, $f ) { return true; } }
if ( ! function_exists( 'wp_revisions_to_keep' ) ) { function wp_revisions_to_keep( $post ) { return $GLOBALS['__revisions_to_keep']; } }
if ( ! function_exists( 'current_time' ) ) { function current_time( $type, $gmt = 0 ) { return gmdate( 'Y-m-d H:i:s' ); } }
if ( ! function_exists( '_wp_put_post_revision' ) ) {
	function _wp_put_post_revision( $post ) {
		$GLOBALS['__write_calls']['_wp_put_post_revision']++;
		$rid = $GLOBALS['__next_id']++;
		tf_post( $rid, array(
			'post_type' => 'revision', 'post_parent' => (int) ( $post['ID'] ?? 0 ),
			'post_content' => (string) ( $post['post_content'] ?? '' ),
			'post_title'   => (string) ( $post['post_title'] ?? '' ),
			'post_excerpt' => (string) ( $post['post_excerpt'] ?? '' ),
		) );
		// Core keeps the revisioned meta with the revision, and a restore puts it back.
		$GLOBALS['__post_meta'][ $rid ] = array_intersect_key( $GLOBALS['__post_meta'][ (int) ( $post['ID'] ?? 0 ) ] ?? array(), array( 'footnotes' => 1 ) );
		return $rid;
	}
}
require_once __DIR__ . '/lib/revision-meta.php';
function wp_delete_post_revision( $id ) { $row = $GLOBALS['__posts'][ (int) $id ] ?? null; unset( $GLOBALS['__posts'][ (int) $id ], $GLOBALS['__post_meta'][ (int) $id ] ); return $row ? (object) $row : null; }
if ( ! function_exists( 'wp_restore_post_revision' ) ) {
	function wp_restore_post_revision( $revision_id ) {
		$rev = $GLOBALS['__posts'][ (int) $revision_id ] ?? null;
		if ( ! $rev || 'revision' !== ( $rev['post_type'] ?? '' ) ) { return false; }
		$parent_id = (int) $rev['post_parent'];
		if ( ! isset( $GLOBALS['__posts'][ $parent_id ] ) ) { return false; }
		foreach ( array( 'post_content', 'post_title', 'post_excerpt' ) as $f ) {
			$GLOBALS['__posts'][ $parent_id ][ $f ] = $rev[ $f ];
		}
		unset( $GLOBALS['__post_meta'][ $parent_id ]['footnotes'] );
		$GLOBALS['__post_meta'][ $parent_id ] = ( $GLOBALS['__post_meta'][ $parent_id ] ?? array() ) + array_intersect_key( $GLOBALS['__post_meta'][ (int) $revision_id ] ?? array(), array( 'footnotes' => 1 ) );
		return $parent_id;
	}
}
// Real 6.9 contract (verified against the real source, wp-includes/
// revision.php): wp_get_post_revision() returns null for BOTH "no such
// post" and "found, but not a revision" — collapsing the two. This stub
// models that faithfully rather than distinguishing them, so the SUT's own
// snt_sn_apply_restore_revision_precheck() is what proves it still turns
// both into the same honest 404.
if ( ! function_exists( 'wp_get_post_revision' ) ) {
	function wp_get_post_revision( &$id ) {
		$row = $GLOBALS['__posts'][ (int) $id ] ?? null;
		if ( ! $row || 'revision' !== ( $row['post_type'] ?? '' ) ) { return null; }
		return (object) $row;
	}
}
if ( ! function_exists( 'wp_get_post_revisions' ) ) {
	function wp_get_post_revisions( $post_id, $args = null ) {
		$post_id = (int) $post_id;
		$out     = array();
		foreach ( $GLOBALS['__posts'] as $row ) {
			if ( 'revision' === ( $row['post_type'] ?? '' ) && (int) ( $row['post_parent'] ?? 0 ) === $post_id ) {
				$out[] = (object) $row;
			}
		}
		usort( $out, function ( $a, $b ) { return $b->ID <=> $a->ID; } ); // real core: 'date ID' DESC.
		return $out;
	}
}

if ( ! function_exists( 'sn_mcp_rw_bound_uuid' ) )                      { function sn_mcp_rw_bound_uuid() { return $GLOBALS['__bound_uuid']; } }
if ( ! function_exists( 'sn_mcp_rw_authenticated_app_password_uuid' ) ) { function sn_mcp_rw_authenticated_app_password_uuid() { return $GLOBALS['__auth_uuid']; } }
if ( ! function_exists( 'sn_mcp_rw_audit_record' ) ) {
	function sn_mcp_rw_audit_record( $slug, $args, $outcome, $error_source = null ) {
		$row = array( 'slug' => $slug, 'args' => $args, 'outcome' => $outcome, 'error' => is_wp_error( $error_source ) ? $error_source->get_error_code() : $error_source );
		$GLOBALS['__audit_calls'][] = $row;
		return $row;
	}
}

/* ════════════════════════════════════════════════════════════════════════
 * Load the SUT
 * ════════════════════════════════════════════════════════════════════════ */
require_once __DIR__ . '/lib/wp-core-kses.php'; // The active-content compare reads markup with core's HTML API and kses.
require_once __DIR__ . '/../inc/sn-apply/active-content.php';
require __DIR__ . '/../inc/corpus-inspect.php';
require __DIR__ . '/../inc/health-check-drift-time-phrases.php';
require __DIR__ . '/../inc/sn-validate-checks.php';
require __DIR__ . '/../inc/sn-validate-checks-media.php';
require __DIR__ . '/../inc/sn-apply/revision.php';
require __DIR__ . '/../inc/sn-apply/gates.php';
require __DIR__ . '/../inc/sn-apply/validation.php';
require __DIR__ . '/../inc/sn-apply/delete-draft.php'; // v10.58.0 (audit item 6): gate 2 + write + preview for change.type delete_draft
require __DIR__ . '/../inc/sn-apply/link-reshape.php'; // v10.58.0 (audit item 5): pair validator + locator + identity-asserting splice for change.type link_reshape
// The card generator (inc/og-card-generator.php has its own suites): what was stored when it drew.
$GLOBALS['__cards_drawn'] = array(); $GLOBALS['__spanish_cards'] = array(); $GLOBALS['__card_ok'] = true;
function sn_generate_og_card( $id ) { $m = $GLOBALS['__post_meta'][ $id ] ?? array(); $GLOBALS['__cards_drawn'][] = array( $id, $m['_sn_og_card_title'] ?? '', $m['_sn_meta_description'] ?? '' ); return $GLOBALS['__card_ok']; }
function sn_og_sync_spanish_card( $id ) { $GLOBALS['__spanish_cards'][] = $id; }
function sn_og_card_failure_message( $post ) { return 'why no card'; }
require __DIR__ . '/../inc/sn-apply/restore-revision.php';
require __DIR__ . '/../inc/sn-apply/waiting-changes.php';
require __DIR__ . '/../inc/sn-apply/executors.php';
require __DIR__ . '/../inc/abilities-sn-apply.php';

function tf_reset_writes() {
	$GLOBALS['__write_calls'] = array( 'wp_update_post' => 0, 'update_post_meta' => 0, '_wp_put_post_revision' => 0, 'update_option' => 0, 'delete_option' => 0, 'set_transient' => 0 );
}
function tf_total_writes() { return array_sum( $GLOBALS['__write_calls'] ); }

/* ════════════════════════════════════════════════════════════════════════
 * Fixtures
 * ════════════════════════════════════════════════════════════════════════ */

// Post 900 + revision 901 (differs from live) — the main restore target.
tf_post( 900, array( 'post_content' => 'Live current content.', 'post_excerpt' => 'Live excerpt.' ) );
tf_post( 901, array( 'post_type' => 'revision', 'post_parent' => 900, 'post_content' => 'Staged proposal content.', 'post_title' => 'Post 900', 'post_excerpt' => 'Live excerpt.' ) );
$fp900 = snt_corpus_content_hash( $GLOBALS['__posts'][900]['post_content'] );

// Post 910 — a DIFFERENT post, used to construct a foreign-parent revision.
tf_post( 910, array( 'post_content' => 'Post 910 own content.' ) );
tf_post( 902, array( 'post_type' => 'revision', 'post_parent' => 910, 'post_content' => 'Belongs to 910, not 900.', 'post_title' => 'Post 910', 'post_excerpt' => '' ) );

/* ════════════════════════════════════════════════════════════════════════
 * Test A: mode:"revision" refuses structurally (honest reason) — the exact
 * mechanism og_card/anchor_sweep use.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest A: mode:revision refuses structurally, honest reason\n";
$rA = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 901 ) ),
	'mode'   => 'revision', 'dry_run' => true,
) );
ok( is_wp_error( $rA ), 'A.1: refuses' );
eq( 403, (int) ( $rA->get_error_data()['status'] ?? 0 ), 'A.2: status 403' );
$decodedA = json_decode( $rA->get_error_message(), true );
eq( false, $decodedA['gates']['capability']['passed'] ?? null, 'A.3: gate 3 (capability) failed' );
ok( false !== strpos( (string) ( $decodedA['gates']['capability']['reason'] ?? '' ), 'revision of a revision' ), 'A.4: the reason is honest — names the "revision of a revision" mechanism, not a generic denial' );

/* ════════════════════════════════════════════════════════════════════════
 * Test B: a routine (non-owner) credential requesting mode:publish refuses
 * at gate 3 by IDENTITY, not by the type's own structural support (publish
 * IS supported for this type — only the calling identity lacks it).
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest B: routine credential (granted revision-only) requesting mode:publish -> gate 3 identity refusal\n";
$GLOBALS['__auth_uuid'] = 'ffffffff-ffff-ffff-ffff-ffffffffffff'; // mismatched -> not the owner
$rB = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 901 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
$GLOBALS['__auth_uuid'] = $GLOBALS['__bound_uuid']; // restore owner identity for later tests
ok( is_wp_error( $rB ), 'B.1: refuses' );
eq( 403, (int) ( $rB->get_error_data()['status'] ?? 0 ), 'B.2: status 403' );
$decodedB = json_decode( $rB->get_error_message(), true );
eq( true, $decodedB['gates']['capability']['mode_supported'] ?? null, 'B.3: mode_supported:true — publish IS a supported mode for this type' );
eq( array( 'revision' ), $decodedB['gates']['capability']['granted_modes'] ?? null, 'B.4: granted_modes = ["revision"] for the non-owner identity — the IDENTITY is what refused, not the type' );

/* ════════════════════════════════════════════════════════════════════════
 * Test C: missing revision -> 404, caught by the structural pre-check
 * BEFORE any gate runs (never a 409/422 from gates 1-3).
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest C: missing revision -> 404 (structural pre-check, before any gate)\n";
$rC = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 999999 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rC ), 'C.1: refuses' );
eq( 'snt_sn_apply_revision_not_found', $rC->get_error_code(), 'C.2: error code' );
eq( 404, (int) ( $rC->get_error_data()['status'] ?? 0 ), 'C.3: status 404' );

/* ════════════════════════════════════════════════════════════════════════
 * Test D: foreign-parent revision -> 409, naming BOTH ids (the cross-target
 * lesson, generalized).
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest D: foreign-parent revision -> 409 naming both ids\n";
$rD = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 902 ) ), // 902 belongs to 910
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rD ), 'D.1: refuses' );
eq( 'snt_sn_apply_revision_wrong_parent', $rD->get_error_code(), 'D.2: error code' );
eq( 409, (int) ( $rD->get_error_data()['status'] ?? 0 ), 'D.3: status 409' );
ok( false !== strpos( $rD->get_error_message(), '910' ) && false !== strpos( $rD->get_error_message(), '900' ), 'D.4: the refusal names BOTH the actual parent (910) and the requested target (900)' );

/* ════════════════════════════════════════════════════════════════════════
 * Test E: missing fingerprint -> 422 (distinct from a stale/mismatched one,
 * which is 409 — Test F below).
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest E: missing fingerprint -> 422 (distinct from mismatched -> 409)\n";
$rE = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'payload' => array( 'revision_id' => 901 ) ), // no 'fingerprint' key at all
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rE ), 'E.1: refuses' );
eq( 'snt_sn_apply_missing_fingerprint', $rE->get_error_code(), 'E.2: error code' );
eq( 422, (int) ( $rE->get_error_data()['status'] ?? 0 ), 'E.3: status 422 (not the generic 409 every other gate1 failure gets)' );

echo "\nTest F: mismatched fingerprint -> 409 (the stale-branch merge conflict)\n";
$rF = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => 'deadbeefdeadbeefdeadbeefdeadbeef', 'payload' => array( 'revision_id' => 901 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rF ), 'F.1: refuses' );
eq( 'snt_sn_apply_fingerprint_stale', $rF->get_error_code(), 'F.2: error code (the generic default — restore_revision only overrides for the MISSING case)' );
eq( 409, (int) ( $rF->get_error_data()['status'] ?? 0 ), 'F.3: status 409' );
$decodedF = json_decode( $rF->get_error_message(), true );
eq( $fp900, $decodedF['gates']['fingerprint']['observed'] ?? null, 'F.4: observed = the CURRENT live content_hash (re-derivable without a second lookup)' );

/* ════════════════════════════════════════════════════════════════════════
 * Test F2 (HIGH fix, REJECT #10): a blanked live post's content_hash is ''
 * (snt_corpus_content_hash()'s own documented shape for empty/whitespace
 * content, inc/corpus-inspect.php) — the exact value the disaster-recovery
 * restore needs a caller to be able to pass and have it PASS. Distinguishes
 * "fingerprint key ABSENT" (422, Test E) from "fingerprint explicitly ''"
 * (must reach the comparison and PASS against an equally-blank observed
 * hash) via array_key_exists(), never isset()/empty-string collapse.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest F2 (HIGH fix): blanked live post + fingerprint explicitly '' -> gates pass, recovery diff shows the real content\n";
tf_post( 905, array( 'post_content' => '', 'post_excerpt' => '' ) ); // blanked live post
tf_post( 906, array( 'post_type' => 'revision', 'post_parent' => 905, 'post_content' => 'Recovered real content.', 'post_title' => 'Post 905', 'post_excerpt' => '' ) );
eq( '', snt_corpus_content_hash( $GLOBALS['__posts'][905]['post_content'] ), 'F2.0: sanity -- a blanked post_content hashes to the empty string, not md5(\'\')' );

$rF2 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 905 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => '', 'payload' => array( 'revision_id' => 906 ) ), // fingerprint key PRESENT, explicitly ''
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( ! is_wp_error( $rF2 ), 'F2.1: does not refuse -- an explicit empty fingerprint against an equally-blank live post PASSES gate 1' );
eq( true, $rF2['gates']['fingerprint']['passed'] ?? null, 'F2.2: gate 1 (fingerprint) passed' );
eq( 'Recovered real content.', $rF2['diff']['after']['post_content'] ?? null, 'F2.3: the dry_run diff shows the recovery -- after = the revision\'s real content' );
eq( '', $rF2['diff']['before']['post_content'] ?? null, 'F2.4: diff.before = the blanked live content' );

// Whitespace-only content hashes the same way -- also recoverable.
tf_post( 907, array( 'post_content' => "   \n\t  ", 'post_excerpt' => '' ) );
tf_post( 908, array( 'post_type' => 'revision', 'post_parent' => 907, 'post_content' => 'Recovered from whitespace-only.', 'post_title' => 'Post 907', 'post_excerpt' => '' ) );
$rF2b = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 907 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => '', 'payload' => array( 'revision_id' => 908 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( ! is_wp_error( $rF2b ), 'F2.5: whitespace-only live content also recovers -- fingerprint \'\' passes' );

echo "\nTest F3 (HIGH fix pin): fingerprint key ABSENT against a blanked post STILL 422s -- 'missing' and 'blank-content-observed' stay distinct\n";
$rF3 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 905 ),
	'change' => array( 'type' => 'restore_revision', 'payload' => array( 'revision_id' => 906 ) ), // no 'fingerprint' key at all
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rF3 ), 'F3.1: refuses' );
eq( 'snt_sn_apply_missing_fingerprint', $rF3->get_error_code(), 'F3.2: error code' );
eq( 422, (int) ( $rF3->get_error_data()['status'] ?? 0 ), 'F3.3: status 422 -- an absent key is STILL a caller error, even against a blanked post' );

echo "\nTest F4 (HIGH fix pin): fingerprint md5('') is NOT the observed hash for a blanked post -- 409, never a false pass\n";
$rF4 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 905 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => md5( '' ), 'payload' => array( 'revision_id' => 906 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( is_wp_error( $rF4 ), 'F4.1: refuses -- md5(\'\') ("d41d8cd9...") is a DIFFERENT string than the observed \'\', not the blanked-post hash scheme' );
eq( 'snt_sn_apply_fingerprint_stale', $rF4->get_error_code(), 'F4.2: error code (mismatched, generic default)' );
eq( 409, (int) ( $rF4->get_error_data()['status'] ?? 0 ), 'F4.3: status 409' );

/* ════════════════════════════════════════════════════════════════════════
 * Test G: gate-2 findings are computed from the REVISION's fields, not the
 * live post's — proven by a drift-lexicon phrase present ONLY in the
 * revision's content.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest G: gate 2 findings reflect the REVISION's content, not the live post's\n";
tf_post( 903, array( 'post_content' => 'Live content has no drift phrases at all.' ) );
tf_post( 904, array( 'post_type' => 'revision', 'post_parent' => 903, 'post_content' => 'This mentions last week explicitly, a drift phrase.', 'post_title' => 'Post 903', 'post_excerpt' => '' ) );
$fp903 = snt_corpus_content_hash( $GLOBALS['__posts'][903]['post_content'] );
$rG = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 903 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp903, 'payload' => array( 'revision_id' => 904 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( ! is_wp_error( $rG ), 'G.1: does not refuse (drift_lexicon is a warning, not an error)' );
$drift_found = false;
foreach ( $rG['gates']['validation']['findings'] as $f ) {
	if ( 'drift_lexicon' === ( $f['check'] ?? '' ) && false !== strpos( (string) ( $f['observed'] ?? '' ), 'last week' ) ) { $drift_found = true; }
}
ok( $drift_found, 'G.2: a drift_lexicon finding for "last week" IS present — proves gate 2 read the REVISION\'s content (live 903 has no such phrase at all)' );

/* ════════════════════════════════════════════════════════════════════════
 * Test H: dry_run zero-writes with a {before,after,fields_changed} diff
 * shape.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest H: dry_run (defaulted) -> zero writes, diff shape is {before,after,fields_changed}\n";
tf_reset_writes();
$posts_before = $GLOBALS['__posts'];
$opts_before  = $GLOBALS['__options'];
$rH = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 901 ) ),
	'mode'   => 'publish', // dry_run omitted -- must default true
) );
ok( ! is_wp_error( $rH ), 'H.1: does not refuse' );
eq( false, $rH['applied'] ?? null, 'H.2: applied:false' );
eq( 0, tf_total_writes(), 'H.3: ZERO writes across every write primitive' );
eq( $posts_before, $GLOBALS['__posts'], 'H.4: post store byte-identical' );
eq( $opts_before, $GLOBALS['__options'], 'H.5: options store byte-identical (no idempotency/staged-meta row from a dry run without a key)' );
ok( is_array( $rH['diff'] ) && array_key_exists( 'before', $rH['diff'] ) && array_key_exists( 'after', $rH['diff'] ) && array_key_exists( 'fields_changed', $rH['diff'] ), 'H.6: diff shape is {before,after,fields_changed}' );
eq( 'Live current content.', $rH['diff']['before']['post_content'] ?? null, 'H.7: diff.before = the LIVE content' );
eq( 'Staged proposal content.', $rH['diff']['after']['post_content'] ?? null, 'H.8: diff.after = the REVISION content' );

/* ════════════════════════════════════════════════════════════════════════
 * Test I: rollback snapshot STAGED (newest revision != live) — the common
 * case, since the revision being restored almost always differs from live.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest I: rollback snapshot is STAGED fresh when the newest revision != live, and restore applies via the real wrapper\n";
tf_reset_writes();
$posts_count_before = count( $GLOBALS['__posts'] );
$rI = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp900, 'payload' => array( 'revision_id' => 901, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false,
) );
ok( ! is_wp_error( $rI ), 'I.1: apply does not refuse' );
eq( true, $rI['applied'] ?? null, 'I.2: applied:true' );
eq( 1, $GLOBALS['__write_calls']['_wp_put_post_revision'], 'I.3: _wp_put_post_revision() called exactly once — a NEW rollback snapshot was staged (901 was the only pre-existing revision and it differs from live)' );
eq( 900, $rI['post_id'] ?? null, 'I.4: post_id' );
eq( 901, $rI['restored_revision_id'] ?? null, 'I.5: restored_revision_id = the revision that was actually restored' );
$rollback_id = $rI['rollback_revision_id'] ?? null;
ok( is_int( $rollback_id ) && $rollback_id > 0, 'I.6: rollback_revision_id is a real int' );
ok( $rollback_id !== 901, 'I.7: rollback_revision_id is NOT the restored revision (901) — restoring it would re-apply the restore, not undo it' );
eq( $posts_count_before + 1, count( $GLOBALS['__posts'] ), 'I.8: exactly one new post row exists (the fresh rollback snapshot)' );
$snapshot_row = $GLOBALS['__posts'][ $rollback_id ];
eq( 'revision', $snapshot_row['post_type'], 'I.9: the snapshot row is post_type=revision' );
eq( 900, $snapshot_row['post_parent'], 'I.10: the snapshot post_parent = 900' );
eq( 'Live current content.', $snapshot_row['post_content'], 'I.11: the snapshot carries the PRE-RESTORE live content (never the revision\'s content)' );
eq( 'Staged proposal content.', $GLOBALS['__posts'][900]['post_content'], 'I.12: the live post NOW holds the restored (revision\'s) content — restore applied via the real wrapper path' );
ok( isset( $rI['rollback'] ) && 'restore_revision' === ( $rI['rollback']['method'] ?? '' ), 'I.13: rollback.method = restore_revision' );
eq( $rollback_id, $rI['rollback']['revision_id'] ?? null, 'I.14: rollback.revision_id = the SNAPSHOT (never the just-restored revision 901) — response rollback always points at the pre-restore state' );
// The live text held a frame, and the restored one does not: only the owner can bring it back.
$held = $GLOBALS['__posts'];
$GLOBALS['__posts'][900]['post_content'] = '<p>x</p><iframe src="https://player.example/1"></iframe>';
$rI2 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 900 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => snt_corpus_content_hash( $GLOBALS['__posts'][900]['post_content'] ), 'payload' => array( 'revision_id' => 901, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false,
) );
$offer = $rI2['rollback'] ?? array();
eq( array( true, 'manual_restore', $rI2['rollback_revision_id'] ?? 0 ), array( $rI2['applied'] ?? null, $offer['method'] ?? '', $offer['revision_id'] ?? null ), 'I.15: an offer the tool itself would refuse is not made: the snapshot is named for the owner to restore' );
ok( str_contains( $offer['note'] ?? '', 'Revisions screen' ), 'I.15b: and a note says where' );
ok( 'snt_sn_apply_active_content' === ( is_wp_error( $back = snt_sn_apply_restore_revision_precheck( 900, array( 'revision_id' => (int) ( $offer['revision_id'] ?? 0 ) ) ) ) ? $back->get_error_code() : '' ), 'I.16: control: the tool does refuse it' );
$kept = $GLOBALS['__posts'][900];
unset( $GLOBALS['__posts'][900] );
$gone = snt_sn_apply_restore_revision_precheck( 900, array( 'revision_id' => (int) ( $offer['revision_id'] ?? 0 ) ) );
ok( is_wp_error( $gone ) && 'snt_sn_apply_post_not_found' === $gone->get_error_code(), 'a revision whose post is gone is answered as not found' );
$GLOBALS['__posts'][900] = $kept;
$GLOBALS['__posts'] = $held;

/* ════════════════════════════════════════════════════════════════════════
 * Test J: rollback snapshot REUSED (not duplicated) when the newest
 * existing revision already matches live's current state.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest J: rollback snapshot is REUSED, never duplicated, when the newest revision already matches live\n";
tf_post( 920, array( 'post_content' => 'Post 920 live content.', 'post_title' => 'Post 920', 'post_excerpt' => 'Post 920 excerpt.' ) );
// 921: the revision to RESTORE (differs from live).
tf_post( 921, array( 'post_type' => 'revision', 'post_parent' => 920, 'post_content' => 'Post 920 proposed content.', 'post_title' => 'Post 920', 'post_excerpt' => 'Post 920 excerpt.' ) );
// 922: created AFTER 921 (higher ID => sorts newest) and matches live's
// CURRENT state exactly — the reusable snapshot.
tf_post( 922, array( 'post_type' => 'revision', 'post_parent' => 920, 'post_content' => 'Post 920 live content.', 'post_title' => 'Post 920', 'post_excerpt' => 'Post 920 excerpt.' ) );
$fp920 = snt_corpus_content_hash( $GLOBALS['__posts'][920]['post_content'] );

tf_reset_writes();
$posts_count_before_j = count( $GLOBALS['__posts'] );
$rJ = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 920 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp920, 'payload' => array( 'revision_id' => 921, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false,
) );
ok( ! is_wp_error( $rJ ), 'J.1: apply does not refuse' );
eq( true, $rJ['applied'] ?? null, 'J.2: applied:true' );
eq( 0, $GLOBALS['__write_calls']['_wp_put_post_revision'], 'J.3: _wp_put_post_revision() NEVER called — no new snapshot was created, the existing 922 was reused' );
eq( $posts_count_before_j, count( $GLOBALS['__posts'] ), 'J.4: post count UNCHANGED — no duplicate snapshot row was created' );
eq( 922, $rJ['rollback_revision_id'] ?? null, 'J.5: rollback_revision_id = 922, the pre-existing matching revision, REUSED' );
eq( 'Post 920 proposed content.', $GLOBALS['__posts'][920]['post_content'], 'J.6: the live post now holds the restored content' );

/* ════════════════════════════════════════════════════════════════════════
 * Test K: idempotent replay verbatim + cross-target freshness.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest K: idempotent replay verbatim, and a DIFFERENT target under the same key is a fresh execution\n";
tf_post( 930, array( 'post_content' => 'Post 930 live content.' ) );
tf_post( 931, array( 'post_type' => 'revision', 'post_parent' => 930, 'post_content' => 'Post 930 proposed content.', 'post_title' => 'Post 930', 'post_excerpt' => '' ) );
$fp930 = snt_corpus_content_hash( $GLOBALS['__posts'][930]['post_content'] );

tf_post( 940, array( 'post_content' => 'Post 940 live content.' ) );
tf_post( 941, array( 'post_type' => 'revision', 'post_parent' => 940, 'post_content' => 'Post 940 proposed content.', 'post_title' => 'Post 940', 'post_excerpt' => '' ) );
$fp940 = snt_corpus_content_hash( $GLOBALS['__posts'][940]['post_content'] );

$rK1 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 930 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp930, 'payload' => array( 'revision_id' => 931, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false, 'idempotency_key' => 'rr-idem-1',
) );
ok( ! is_wp_error( $rK1 ) && true === ( $rK1['applied'] ?? null ), 'K.1: first call applies' );
eq( false, $rK1['replayed'], 'K.2: first call replayed:false' );

$rK2 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 930 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp930, 'payload' => array( 'revision_id' => 931, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false, 'idempotency_key' => 'rr-idem-1',
) );
ok( ! is_wp_error( $rK2 ), 'K.3: second call (same key, same target) does not refuse' );
eq( true, $rK2['replayed'], 'K.4: second call replayed:true' );
eq( $rK1['rollback_revision_id'], $rK2['rollback_revision_id'], 'K.5: second call returns the FIRST result verbatim (same rollback_revision_id)' );

$rK3 = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 940 ), // DIFFERENT target, SAME key
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp940, 'payload' => array( 'revision_id' => 941, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false, 'idempotency_key' => 'rr-idem-1',
) );
ok( ! is_wp_error( $rK3 ), 'K.6: third call (same key, DIFFERENT target) does not refuse' );
eq( false, $rK3['replayed'] ?? null, 'K.7: DIFFERENT target with the same key is a FRESH execution, not a replay' );
eq( 940, $rK3['post_id'] ?? null, 'K.8: the response is about THIS call\'s target (940), never the first call\'s (930)' );
eq( 'Post 940 proposed content.', $GLOBALS['__posts'][940]['post_content'], 'K.9: post 940 actually received its own restore — the executor genuinely ran' );

/* ════════════════════════════════════════════════════════════════════════
 * Test L: staged-meta rows applied + option rows deleted + meta_applied
 * reported.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest L: staged-meta rows are applied via update_post_meta, their option rows deleted, and meta_applied reported\n";
tf_post( 950, array( 'post_content' => 'Post 950 live content.' ) );
tf_post( 951, array( 'post_type' => 'revision', 'post_parent' => 950, 'post_content' => 'Post 950 proposed content.', 'post_title' => 'Post 950', 'post_excerpt' => '' ) );
$fp950 = snt_corpus_content_hash( $GLOBALS['__posts'][950]['post_content'] );

$staged1 = snt_sn_apply_stage_meta( 950, '_sn_meta_description', 'New meta description', 'fp-md' );
$staged2 = snt_sn_apply_stage_meta( 950, '_sn_og_card_title', 'New OG Title', 'fp-og' );
ok( ! is_wp_error( $staged1 ) && ! is_wp_error( $staged2 ), 'L.1: both meta rows staged successfully' );
ok( null !== snt_sn_apply_get_staged_meta( 950, '_sn_meta_description' ), 'L.2: sanity — staged row retrievable BEFORE restore' );

// v10.64.0 (threat model R1): the dry-run diff must SHOW the queue the
// acceptance would co-publish — read-only, nothing cleared, nothing applied.
$rL_dry = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 950 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp950, 'payload' => array( 'revision_id' => 951 ) ),
	'mode'   => 'publish', 'dry_run' => true,
) );
ok( ! is_wp_error( $rL_dry ), 'L.2a: dry run does not refuse' );
$pending = $rL_dry['diff']['staged_meta_pending'] ?? null;
eq( array( '_sn_meta_description' => 'New meta description', '_sn_og_card_title' => 'New OG Title' ), $pending, 'L.2b: diff.staged_meta_pending carries BOTH queued rows with their proposed values — the review sees the whole PR' );
ok( null !== snt_sn_apply_get_staged_meta( 950, '_sn_meta_description' ) && null !== snt_sn_apply_get_staged_meta( 950, '_sn_og_card_title' ), 'L.2c: enumeration is READ-ONLY — both staged rows still queued after the dry run' );
ok( ! isset( $GLOBALS['__post_meta'][950]['_sn_meta_description'] ), 'L.2d: dry run applied nothing' );

$rL = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 950 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp950, 'payload' => array( 'revision_id' => 951 ) ), // apply_staged_meta omitted -> default true
	'mode'   => 'publish', 'dry_run' => false,
) );
ok( ! is_wp_error( $rL ), 'L.3: apply does not refuse' );
eq( 'New meta description', $GLOBALS['__post_meta'][950]['_sn_meta_description'] ?? null, 'L.4: _sn_meta_description applied via update_post_meta' );
eq( 'New OG Title', $GLOBALS['__post_meta'][950]['_sn_og_card_title'] ?? null, 'L.5: _sn_og_card_title applied via update_post_meta' );
ok( null === snt_sn_apply_get_staged_meta( 950, '_sn_meta_description' ), 'L.6: the _sn_meta_description staged option row was deleted after applying' );
ok( null === snt_sn_apply_get_staged_meta( 950, '_sn_og_card_title' ), 'L.7: the _sn_og_card_title staged option row was deleted after applying' );
$meta_applied = $rL['meta_applied'] ?? array();
sort( $meta_applied );
eq( array( '_sn_meta_description', '_sn_og_card_title' ), $meta_applied, 'L.8: meta_applied reports both keys' );
eq( array( array( 950, 'New OG Title', 'New meta description' ) ), $GLOBALS['__cards_drawn'], 'L.9: the share card is drawn once more, after both settings are stored' );
eq( array( 950 ), $GLOBALS['__spanish_cards'], 'L.10: and so is the card of its Spanish page, which may quote it' );
ok( ! isset( $rL['message'] ), 'L.11: a card that was drawn needs no message' );

// Which settings the card prints: the card title always, the meta description on a page only.
$restore_with = static function ( $id, $type, $key, $draws ) {
	tf_post( $id, array( 'post_type' => $type, 'post_content' => "Post $id live content." ) );
	tf_post( $id + 1, array( 'post_type' => 'revision', 'post_parent' => $id, 'post_content' => "Post $id proposed content.", 'post_title' => "Post $id", 'post_excerpt' => '' ) );
	snt_sn_apply_stage_meta( $id, $key, 'New value', 'fp' );
	$GLOBALS['__cards_drawn'] = array();
	$GLOBALS['__card_ok']     = $draws;
	$r = snt_ability_sn_apply( array(
		'target' => array( 'post_id' => $id ),
		'change' => array( 'type' => 'restore_revision', 'fingerprint' => snt_corpus_content_hash( $GLOBALS['__posts'][ $id ]['post_content'] ), 'payload' => array( 'revision_id' => $id + 1 ) ),
		'mode'   => 'publish', 'dry_run' => false,
	) );
	return array( count( $GLOBALS['__cards_drawn'] ), is_wp_error( $r ) ? $r : ( $r['message'] ?? null ), is_wp_error( $r ) ? null : $r['applied'] );
};
eq( array( 1, null, true ), $restore_with( 952, 'page', '_sn_meta_description', true ), 'L.12: a page\'s card prints its meta description: drawn again' );
eq( array( 0, null, true ), $restore_with( 954, 'post', '_sn_meta_description', true ), 'L.13: a note\'s card does not: left alone' );
eq( array( 0, null, true ), $restore_with( 956, 'post', '_sn_seo_title', true ), 'L.14: nor does any card print the search title' );
eq( array( 1, 'why no card', true ), $restore_with( 958, 'post', '_sn_og_card_title', false ), 'L.15: the title is stored and no card could be drawn: the answer says why' );

/* ════════════════════════════════════════════════════════════════════════
 * Test M: attachment-staged meta (a DIFFERENT target's own queue) is
 * untouched by a post restore.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest M: attachment-staged meta is untouched by an unrelated post's restore\n";
tf_post( 960, array( 'post_type' => 'attachment', 'post_status' => 'inherit' ) );
$staged_attachment = snt_sn_apply_stage_meta( 960, '_wp_attachment_image_alt', 'Alt text proposal', 'fp-alt' );
ok( ! is_wp_error( $staged_attachment ), 'M.1: attachment meta staged successfully' );

tf_post( 970, array( 'post_content' => 'Post 970 live content.' ) );
tf_post( 971, array( 'post_type' => 'revision', 'post_parent' => 970, 'post_content' => 'Post 970 proposed content.', 'post_title' => 'Post 970', 'post_excerpt' => '' ) );
$fp970 = snt_corpus_content_hash( $GLOBALS['__posts'][970]['post_content'] );

$rM = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 970 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp970, 'payload' => array( 'revision_id' => 971 ) ), // default true
	'mode'   => 'publish', 'dry_run' => false,
) );
ok( ! is_wp_error( $rM ), 'M.2: apply does not refuse' );
$attachment_staged_still = snt_sn_apply_get_staged_meta( 960, '_wp_attachment_image_alt' );
ok( null !== $attachment_staged_still, 'M.3: attachment 960\'s staged meta is STILL PRESENT — a different target\'s (post 970) restore never touches it' );
eq( 'Alt text proposal', $attachment_staged_still['proposed_value'], 'M.4: attachment 960\'s staged value is unchanged' );
ok( ! in_array( '_wp_attachment_image_alt', $rM['meta_applied'] ?? array(), true ), 'M.5: meta_applied does not include the attachment\'s meta_key — it was never in post 970\'s own queue' );

/* ════════════════════════════════════════════════════════════════════════
 * Test N (MEDIUM 1 fix, REJECT #10): the rollback snapshot pick must skip
 * autosave revisions, exactly as real core does when grabbing "the latest
 * revision" (wp_save_post_revision(), wp-includes/revision.php:165 —
 * `str_contains( $revision->post_name, "{$revision->post_parent}-revision" )`).
 * Autosave rows are UPDATED IN PLACE by the next editor autosave
 * (wp-admin/includes/post.php's wp_create_post_autosave() re-uses the SAME
 * post ID), so a rollback pointer anchored to one would be silently
 * rewritten out from under it. Fixture: the NEWEST revision by ID is an
 * autosave whose fields match live exactly — the naive `$revisions[0]` pick
 * would treat it as a valid, reusable snapshot and never stage a fresh one.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nTest N (MEDIUM 1 fix): rollback snapshot skips an autosave, even when its fields match live, and stages a fresh snapshot instead\n";
tf_post( 980, array( 'post_content' => 'Post 980 live content.', 'post_title' => 'Post 980', 'post_excerpt' => 'Post 980 excerpt.' ) );
// 981: the revision to RESTORE (differs from live) -- a real revision, gets
// tf_post()'s default "980-revision-v1" post_name.
tf_post( 981, array( 'post_type' => 'revision', 'post_parent' => 980, 'post_content' => 'Post 980 proposed content.', 'post_title' => 'Post 980', 'post_excerpt' => 'Post 980 excerpt.' ) );
// 982: an AUTOSAVE, created AFTER 981 (higher ID => sorts newest by the
// stub's ID-DESC proxy for core's "date ID" DESC), whose fields exactly
// match live's CURRENT state -- the exact bait for the pre-fix bug.
tf_post( 982, array(
	'post_type' => 'revision', 'post_parent' => 980, 'post_name' => '980-autosave-v1',
	'post_content' => 'Post 980 live content.', 'post_title' => 'Post 980', 'post_excerpt' => 'Post 980 excerpt.',
) );
$fp980 = snt_corpus_content_hash( $GLOBALS['__posts'][980]['post_content'] );

tf_reset_writes();
$posts_count_before_n = count( $GLOBALS['__posts'] );
$rN = snt_ability_sn_apply( array(
	'target' => array( 'post_id' => 980 ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp980, 'payload' => array( 'revision_id' => 981, 'apply_staged_meta' => false ) ),
	'mode'   => 'publish', 'dry_run' => false,
) );
ok( ! is_wp_error( $rN ), 'N.1: apply does not refuse' );
eq( true, $rN['applied'] ?? null, 'N.2: applied:true' );
eq( 1, $GLOBALS['__write_calls']['_wp_put_post_revision'], 'N.3: a FRESH snapshot was staged -- the autosave (982) was never reused as-is, even though its fields match live' );
$rollback_id_n = $rN['rollback_revision_id'] ?? null;
ok( $rollback_id_n !== 982, 'N.4: rollback_revision_id is NEVER the autosave (982) -- an autosave row is rewritten in place by the next editor autosave, so anchoring a rollback pointer to one would silently go stale' );
ok( $rollback_id_n !== 981, 'N.5: rollback_revision_id is not the restored revision (981) either' );
eq( $posts_count_before_n + 1, count( $GLOBALS['__posts'] ), 'N.6: exactly one new post row (the fresh snapshot) was created' );
eq( 'Post 980 live content.', $GLOBALS['__posts'][ $rollback_id_n ]['post_content'] ?? null, 'N.7: the fresh snapshot still carries the PRE-RESTORE live content' );

echo "\nTest AC: what a restore adds is held to the same rule as an edit\n";
$script = '<!-- wp:html --><script>one()</script><!-- /wp:html -->';
tf_post( 930, array( 'post_content' => 'Plain live content.' . $script ) );
$fp930 = snt_corpus_content_hash( $GLOBALS['__posts'][930]['post_content'] );
foreach ( array( 'post_content' => 'Plain.<img src=x onerror=y>' . $script, 'post_title' => 'T <img src=x onerror=y>', 'post_excerpt' => 'E <img src=x onerror=y>' ) as $field => $value ) {
	tf_post( 931, array_merge( $GLOBALS['__posts'][930], array( 'ID' => 931, 'post_type' => 'revision', 'post_parent' => 930, $field => $value ) ) );
	foreach ( array( true, false ) as $dry ) {
		$r = snt_ability_sn_apply( array( 'target' => array( 'post_id' => 930 ), 'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp930, 'payload' => array( 'revision_id' => 931 ) ), 'mode' => 'publish', 'dry_run' => $dry ) );
		ok( is_wp_error( $r ) && 'snt_sn_apply_active_content' === $r->get_error_code() && 'Plain live content.' . $script === $GLOBALS['__posts'][930]['post_content'], "AC: a revision whose $field adds a handler is refused by name, " . ( $dry ? 'dry run' : 'write' ) );
	}
}
tf_post( 931, array_merge( $GLOBALS['__posts'][930], array( 'ID' => 931, 'post_type' => 'revision', 'post_parent' => 930, 'post_content' => 'Older plain content.' . $script ) ) );
$r = snt_ability_sn_apply( array( 'target' => array( 'post_id' => 930 ), 'change' => array( 'type' => 'restore_revision', 'fingerprint' => $fp930, 'payload' => array( 'revision_id' => 931 ) ), 'mode' => 'publish', 'dry_run' => true ) );
ok( ! is_wp_error( $r ), 'AC: control: a script both versions carry, word for word, does not block a restore' );

/* ════════════════════════════════════════════════════════════════════════
 * Test S: accepting a staged change writes what was staged, over the text it
 * was staged on, and nothing else.
 * ════════════════════════════════════════════════════════════════════════ */
$words  = static fn( $id ) => array_map( static fn( $f ) => $GLOBALS['__posts'][ $id ][ $f ], array( 'post_title', 'post_content', 'post_excerpt' ) );
$accept = static fn( $id, $revision_id, $dry = false ) => snt_ability_sn_apply( array(
	'target' => array( 'post_id' => $id ),
	'change' => array( 'type' => 'restore_revision', 'fingerprint' => snt_corpus_content_hash( $GLOBALS['__posts'][ $id ]['post_content'] ), 'payload' => array( 'revision_id' => $revision_id ) ),
	'mode'   => 'publish', 'dry_run' => $dry, 'idempotency_key' => $dry ? '' : uniqid( 'accept', true ),
) );
$refusal = static fn( $r ) => is_wp_error( $r ) ? array( $r->get_error_code(), (int) ( $r->get_error_data()['status'] ?? 0 ) ) : $r;
$old     = array( 'snt_sn_apply_staged_change_outdated', 409 );

echo "\nTest S1: an excerpt staged, then the title, the body and a footnote edited, then the excerpt accepted\n";
tf_post( 1100, array( 'post_title' => 'Title', 'post_content' => 'As we said last week.', 'post_excerpt' => 'Old excerpt.' ) );
$GLOBALS['__post_meta'][1100]['footnotes'] = 'note one';
$s1 = snt_sn_apply_stage_revision( 1100, array( 'post_excerpt' => 'New excerpt.' ) )['revision_id'];
$GLOBALS['__posts'][1100] = array_merge( $GLOBALS['__posts'][1100], array( 'post_title' => 'A better title', 'post_content' => 'The body as it is now.' ) );
$GLOBALS['__post_meta'][1100]['footnotes'] = 'note one, corrected';
$dry = $accept( 1100, $s1, true );
eq( array( 'post_excerpt' ), $dry['diff']['fields_changed'] ?? null, 'S1.1: the dry run shows the excerpt as the one change' );
eq( 'The body as it is now.', $dry['diff']['after']['post_content'] ?? null, 'S1.2: and the body that will still be there after it' );
ok( ! str_contains( (string) json_encode( $dry['gates']['validation']['findings'] ?? 'last week' ), 'last week' ), 'S1.3: the checks read the note as it will be, not the body of staging day' );
$r = $accept( 1100, $s1 );
eq( true, $r['applied'] ?? null, 'S1.4: the excerpt is accepted' );
eq( array( 'A better title', 'The body as it is now.', 'New excerpt.' ), $words( 1100 ), 'S1.5: the excerpt changed, and the later edits stand' );
eq( 'note one, corrected', $GLOBALS['__post_meta'][1100]['footnotes'], 'S1.6: the later footnote too' );
$back = $accept( 1100, (int) ( $r['rollback']['revision_id'] ?? 0 ) );
eq( array( 'A better title', 'The body as it is now.', 'Old excerpt.' ), $words( 1100 ), 'S1.7: the rollback it offers puts back what was there before it' );
$accept( 1100, $s1 );
eq( 'New excerpt.', $words( 1100 )[2], 'S1.8: and after the rollback the same change can be accepted again' );
ok( array() === array_filter( array_keys( $GLOBALS['__post_meta'][1100] ), static fn( $k ) => str_contains( $k, 'staged' ) ), 'S1.9: what a revision proposes is kept with the revision, not with the note' );

echo "\nTest S2: two edits of one body staged, both accepted\n";
tf_post( 1110, array( 'post_content' => 'One. Two.' ) );
$a = snt_sn_apply_stage_revision( 1110, array( 'post_content' => 'ONE. Two.' ) )['revision_id'];
$b = snt_sn_apply_stage_revision( 1110, array( 'post_content' => 'One. TWO.' ) )['revision_id'];
$accept( 1110, $a );
$rows = count( $GLOBALS['__posts'] );
foreach ( array( true, false ) as $dry_run ) {
	$r = $accept( 1110, $b, $dry_run );
	eq( $old, $refusal( $r ), 'S2.1: the second is refused, ' . ( $dry_run ? 'dry run' : 'write' ) );
	ok( is_wp_error( $r ) && str_contains( $r->get_error_message(), 'post_content' ) && str_contains( $r->get_error_message(), 'Stage the change again' ), 'S2.2: it names the field and says to stage the change again' );
}
eq( array( 'ONE. Two.', $rows ), array( $words( 1110 )[1], count( $GLOBALS['__posts'] ) ), 'S2.3: the first edit stands, and nothing was stored' );
$GLOBALS['__posts'][1110]['post_content'] = 'One. TWO.';
ok( ! is_wp_error( $accept( 1110, $b, true ) ), 'S2.4: a note that already says what was staged is not refused' );

echo "\nTest S3: a revision that does not say what it proposes\n";
$note = array( 'post_title' => 'T', 'post_content' => 'Body one.', 'post_excerpt' => 'E one.' );
tf_post( 1120, $note );
tf_post( 1121, array( 'post_type' => 'revision', 'post_parent' => 1120 ) + $note );
tf_post( 1122, array( 'post_type' => 'revision', 'post_parent' => 1120, 'post_name' => '1120-autosave-v1', 'post_content' => 'Half a sen' ) + $note );
tf_post( 1123, array( 'post_type' => 'revision', 'post_parent' => 1120, 'post_excerpt' => 'E two.' ) + $note );
ok( ! is_wp_error( $accept( 1120, 1123, true ) ), 'S3.1: it differs from the note only where it changed something: accepted' );
$GLOBALS['__posts'][1120]['post_content'] = 'Body two.';
$r = $accept( 1120, 1123, true );
eq( $old, $refusal( $r ), 'S3.2: it would also replace a body it did not change: refused' );
ok( is_wp_error( $r ) && str_contains( $r->get_error_message(), 'post_content' ) && ! str_contains( $r->get_error_message(), 'post_excerpt' ), 'S3.3: and the answer names that field alone' );
$GLOBALS['__posts'][1120]['post_content'] = " \n";
ok( ! is_wp_error( $accept( 1120, 1123, true ) ), 'S3.4: an emptied body has no text to lose: the revision brings it back' );
tf_post( 1124, array_merge( $GLOBALS['__posts'][1123], array( 'ID' => 1124 ) ) );
$GLOBALS['__posts'][1120]['post_content'] = 'Body two.';
$r = $accept( 1120, 1124, true );
ok( $old === $refusal( $r ) && str_contains( $r->get_error_message(), 'post_content' ), 'S3.5: the same change stored twice is held to the same rule' );

// A change staged without a word about what it proposes: the body, or the excerpt.
$unmarked = static function ( $id, array $proposed ) {
	$revision_id = snt_sn_apply_stage_revision( $id, $proposed )['revision_id'];
	unset( $GLOBALS['__post_meta'][ $revision_id ][ SNT_SN_APPLY_STAGED_NOTE ] );
	return $revision_id;
};
$save  = static function ( $id, array $fields = array() ) { // What core does on a save: the note, then a revision of it.
	$GLOBALS['__posts'][ $id ] = array_merge( $GLOBALS['__posts'][ $id ], $fields );
	tf_post( $GLOBALS['__next_id']++, array_merge( array_intersect_key( $GLOBALS['__posts'][ $id ], array( 'post_title' => 1, 'post_content' => 1, 'post_excerpt' => 1 ) ), array( 'post_type' => 'revision', 'post_parent' => $id ) ) );
};
$named = static fn( $r ) => is_wp_error( $r ) ? array_values( array_filter( array( 'post_title', 'post_content', 'post_excerpt' ), static fn( $f ) => str_contains( $r->get_error_message(), $f ) ) ) : 'accepted';

echo "\nTest S3b: two of them wait on one note\n";
foreach ( array( 'accepting the first' => null, 'an edit by hand' => 'Body by hand.' ) as $what => $by_hand ) {
	$id = 1160 + (int) ( null !== $by_hand );
	tf_post( $id, $note );
	$save( $id );
	$first  = $unmarked( $id, array( 'post_content' => 'Body two.' ) );
	$second = $unmarked( $id, array( 'post_excerpt' => 'E two.' ) );
	if ( null === $by_hand ) { $accept( $id, $first ); } else { $save( $id, array( 'post_content' => $by_hand ) ); }
	$r = $accept( $id, $second );
	eq( array( $old, array( 'post_content' ), $by_hand ?? 'Body two.' ), array( $refusal( $r ), $named( $r ), $words( $id )[1] ), "S3b.1: after $what, the second is refused, names the body, and the body stands" );
}
tf_post( 1162, $note );
$save( 1162 );
$unmarked( 1162, array( 'post_excerpt' => 'E two.' ) );
$save( 1162, array( 'post_content' => 'Body two.' ) );
$again = $unmarked( 1162, array( 'post_excerpt' => 'E two.' ) );
ok( ! is_wp_error( $accept( 1162, $again, true ) ), 'S3b.2: the same excerpt staged again on a newer body can be accepted' );
$save( 1162, array( 'post_content' => 'Body three.' ) );
$r = $accept( 1162, $again );
eq( array( $old, array( 'post_content' ), 'Body three.' ), array( $refusal( $r ), $named( $r ), $words( 1162 )[1] ), 'S3b.3: and is refused once that body was edited too' );
tf_post( 1163, $note );
$save( 1163 );
$first = $unmarked( 1163, array( 'post_content' => 'Body two.' ) );
$r     = $accept( 1163, $first );
$back  = (int) $r['rollback_revision_id'];
unset( $GLOBALS['__post_meta'][ $back ][ SNT_SN_APPLY_STAGED_NOTE ] );
$accept( 1163, $back );
eq( 'Body one.', $words( 1163 )[1], 'S3b.4: a way back that does not say it is one still undoes the accept' );
eq( true, $accept( 1163, $first )['applied'] ?? null, 'S3b.5: and the change can be accepted again' );

echo "\nTest S3c: on a note that was never saved before the first of them\n";
tf_post( 1170, $note );
$first  = $unmarked( 1170, array( 'post_content' => 'Body two.' ) );
$second = $unmarked( 1170, array( 'post_excerpt' => 'E two.' ) );
eq( true, $accept( 1170, $first )['applied'] ?? null, 'S3c.1: it replaces one field: accepted' );
$r = $accept( 1170, $second );
eq( array( $old, array( 'post_content', 'post_excerpt' ), 'Body two.' ), array( $refusal( $r ), $named( $r ), $words( 1170 )[1] ), 'S3c.2: the second would replace two, and no earlier save shows which is its own: refused, both named, nothing written' );
tf_post( 1171, $note );
$first = $unmarked( 1171, array( 'post_content' => 'Body two.' ) );
$GLOBALS['__posts'][1171]['post_title'] = 'A better title';
eq( array( 'post_title', 'post_content' ), $named( $accept( 1171, $first, true ) ), 'S3c.3: one change alone, after the title was edited: the same' );
tf_post( 1172, $note );
$first  = $unmarked( 1172, array( 'post_content' => 'Body two.' ) );
$second = $unmarked( 1172, array( 'post_excerpt' => 'E two.' ) );
$accept( 1172, $second );
$r = $accept( 1172, $first );
eq( array( array( 'post_content', 'post_excerpt' ), 'E two.' ), array( $named( $r ), $words( 1172 )[2] ), 'S3c.4: the other way round: the accepted excerpt stands' );

echo "\nTest S4: a staged change is not used as the way back\n";
tf_post( 1130, array( 'post_content' => 'Body one.', 'post_excerpt' => 'E one.' ) );
$other = snt_sn_apply_stage_revision( 1130, array( 'post_content' => 'Body two.' ) )['revision_id'];
$last  = snt_sn_apply_stage_revision( 1130, array( 'post_excerpt' => 'E two.' ) )['revision_id'];
$accept( 1130, $last );
$r = $accept( 1130, $other );
ok( ! is_wp_error( $r ) && $last !== $r['rollback_revision_id'], 'S4.1: the newest revision matches the note, but it is a staged change: a new one is stored' );
$GLOBALS['__posts'][1130]['post_title'] = 'Renamed';
$GLOBALS['__posts'][1130]['post_excerpt'] = 'E one.';
$accept( 1130, $last );
eq( array( 'Renamed', 'Body two.', 'E two.' ), $words( 1130 ), 'S4.2: so it still writes its own field alone' );

$GLOBALS['__post_meta'][1130]['footnotes'] = 'before';
$all = snt_sn_apply_stage_revision( 1130, array( 'post_title' => 'All', 'post_content' => 'of', 'post_excerpt' => 'it' ) )['revision_id'];
$GLOBALS['__post_meta'][1130]['footnotes'] = 'after';
$accept( 1130, $all );
eq( array( 'All', 'of', 'it', 'after' ), array_merge( $words( 1130 ), array( $GLOBALS['__post_meta'][1130]['footnotes'] ) ), 'S4.3: a change that stages all three fields leaves the footnotes too' );

echo "\nTest S5: what a revision proposes could not be stored\n";
tf_post( 1140, array( 'post_content' => 'Body one.' ) );
$kept = snt_sn_apply_stage_revision( 1140, array( 'post_content' => 'Body two.' ) )['revision_id'];
$rows = $GLOBALS['__posts'];
$GLOBALS['__meta_refused'] = true;
eq( array( 'snt_sn_apply_write_failed', 500 ), $refusal( snt_sn_apply_stage_revision( 1140, array( 'post_excerpt' => 'E.' ) ) ), 'S5.1: the change is not staged, and the answer says so' );
eq( array( 'snt_sn_apply_write_failed', 500 ), $refusal( $accept( 1140, $kept ) ), 'S5.2: without a way back nothing is accepted' );
eq( $rows, $GLOBALS['__posts'], 'S5.3: neither leaves anything behind' );
$GLOBALS['__meta_refused'] = 'whole';
eq( array( 'snt_sn_apply_write_failed', 500 ), $refusal( $accept( 1140, $kept ) ), 'S5.4: the mark of a way back could not be stored: nothing is accepted' );
eq( $rows, $GLOBALS['__posts'], 'S5.5: and the way back is not left as if it were a staged change' );
unset( $GLOBALS['__meta_refused'] );

echo "\nTest S6: the staged changes of a note that wait, as sn-posts lists them\n";
tf_post( 1150, array( 'post_title' => 'T', 'post_content' => 'Body one.', 'post_excerpt' => 'E one.' ) );
eq( array(), snt_sn_apply_waiting_changes( 1150 ), 'S6.1: none staged: an empty list' );
$body = snt_sn_apply_stage_revision( 1150, array( 'post_content' => 'Body two.' ) )['revision_id'];
$text = snt_sn_apply_stage_revision( 1150, array( 'post_excerpt' => 'E two.' ) )['revision_id'];
$GLOBALS['__posts'][1150]['post_content'] = 'Body by hand.';
$list = snt_sn_apply_waiting_changes( 1150 );
eq( array( $text, $body ), array_column( $list, 'revision_id' ), 'S6.2: both, newest first' );
eq( array( array( 'post_excerpt' ), array( 'post_content' ) ), array_column( $list, 'fields' ), 'S6.3: each with the fields it proposes' );
eq( array( true, false ), array_column( $list, 'can_accept' ), 'S6.4: and whether it can still be accepted' );
eq( array( null, json_decode( $accept( 1150, $body, true )->get_error_message(), true )['error']['message'] ), array_column( $list, 'reason' ), 'S6.5: the reason is the one the accept itself gives' );
$r = $accept( 1150, $text );
eq( array( $body ), array_column( snt_sn_apply_waiting_changes( 1150 ), 'revision_id' ), 'S6.6: an accepted change no longer waits, and the way back it left is not a change' );
$accept( 1150, (int) ( $r['rollback']['revision_id'] ?? 0 ) );
eq( array( $body ), array_column( snt_sn_apply_waiting_changes( 1150 ), 'revision_id' ), 'S6.7: nor after its rollback' );
$text = snt_sn_apply_stage_revision( 1150, array( 'post_excerpt' => 'E three.' ) )['revision_id'];
wp_restore_post_revision( $text ); // The Revisions screen in wp-admin.
eq( array( $body ), array_column( snt_sn_apply_waiting_changes( 1150 ), 'revision_id' ), 'S6.8: nor does a change the note already carries, whichever way it got there' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
