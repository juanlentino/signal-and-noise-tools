<?php
/**
 * Standalone tests for the MCP rw-door audit log + owner notification
 * (v9.51.0, lane SEC-B): redaction (default-drop allowlist), the pure row
 * builder, the live recorder (cap + retention prune), and the notification
 * coalesce/send/failure paths. Exercises pure functions directly (no WP
 * bootstrap) and live wrappers via in-memory get_option()/update_option()/
 * wp_mail() stubs — the same "injectable" contract lane SEC-A established.
 *
 * @since plugin v9.51.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_MCP_TEST', true );
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
		public function get_error_code()    { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data()    { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $v ) { return $v; } }

// In-memory options store. $GLOBALS['__force_update_option_throw'] simulates
// a third-party filter/plugin blowing up inside update_option() — used only
// to pin sn_mcp_rw_audit_record()'s own try/catch belt (never touched by
// production code; this is a test-harness-only fault injection).
$GLOBALS['__opts'] = array();
$GLOBALS['__force_update_option_throw'] = false;
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__opts'] ) ? $GLOBALS['__opts'][ $k ] : $d; } }
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $a = null ) {
		if ( $GLOBALS['__force_update_option_throw'] ) {
			throw new \RuntimeException( 'a third-party filter blew up' );
		}
		$GLOBALS['__opts'][ $k ] = $v;
		return true;
	}
}

// current user + app-password auth stubs.
$GLOBALS['__current_user_id'] = 0;
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return $GLOBALS['__current_user_id']; } }
$GLOBALS['__can_manage'] = true;
$GLOBALS['__counted']    = array();
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['__can_manage']; }
function sn_door_refusals_record( $door, $rule ) { $GLOBALS['__counted'][] = "$door|$rule"; return true; }
function sn_door_refusals_in_mcp_request() { return ! empty( $GLOBALS['__in_door'] ); }
$GLOBALS['__app_pw_uuid'] = null; // null = "function doesn't exist"/no app-pw auth; '' or a uuid = its return value.
if ( ! function_exists( 'rest_get_authenticated_app_password' ) ) { function rest_get_authenticated_app_password() { return $GLOBALS['__app_pw_uuid']; } }
if ( ! function_exists( 'is_email' ) ) { function is_email( $e ) { return false !== strpos( (string) $e, '@' ); } }
if ( ! function_exists( 'get_bloginfo' ) ) { function get_bloginfo( $k ) { return 'Test Site'; } }

// wp_mail stub: records every call; a global toggle can force it to fail or throw.
$GLOBALS['__mails_sent'] = array();
$GLOBALS['__wp_mail_behavior'] = 'succeed'; // 'succeed' | 'fail' | 'throw'
require __DIR__ . '/lib/mail-capture-stub.php'; // recording add_action/remove_action + the phpmailer_init AltBody.
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $body, $headers = '' ) {
		if ( 'throw' === $GLOBALS['__wp_mail_behavior'] ) {
			throw new \RuntimeException( 'mailer exploded' );
		}
		if ( 'fail' === $GLOBALS['__wp_mail_behavior'] ) {
			return false;
		}
		$GLOBALS['__mails_sent'][] = array( 'to' => $to, 'subject' => $subject, 'body' => $body, 'headers' => $headers, 'alt' => snt_test_mail_alt() );
		return true;
	}
}

$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

require __DIR__ . '/../inc/mcp/mcp-rw-audit.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "MCP rw-audit — plugin v9.51.0 (lane SEC-B)\n\n";

// ============================================================
// R4 — redaction: default-drop allowlist
// ============================================================
echo "-- sn_mcp_rw_audit_safe_args: default-drop allowlist --\n";

$safe_keys = sn_mcp_rw_audit_safe_arg_keys();
ok( in_array( 'post_id', $safe_keys, true ), 'post_id is on the safe-key allowlist' );
ok( in_array( 'view', $safe_keys, true ), 'view is on the safe-key allowlist' );

$redacted = sn_mcp_rw_audit_safe_args( 'signal-noise/ai-alt-apply', array( 'attachment_id' => 42, 'alt_text' => 'a cat sitting on a fence, this is real AI-authored content' ) );
ok( ( $redacted['attachment_id'] ?? null ) === 42, 'safe scalar key (attachment_id) survives redaction' );
ok( ! array_key_exists( 'alt_text', $redacted ), 'PROBE PIN: a real content-bearing arg (alt_text) is DROPPED, never logged' );

$redacted2 = sn_mcp_rw_audit_safe_args( 'signal-noise/draft-release-notes', array( 'changelog_delta' => 'v9.51.0: secret internal notes, API keys, everything' ) );
ok( array() === $redacted2, 'draft-release-notes\' raw changelog_delta arg is entirely dropped (no safe keys in that call)' );

$redacted3 = sn_mcp_rw_audit_safe_args( 'signal-noise/unschedule-cron-event', array( 'hook' => 'orphaned_hook', 'args' => array( 'secret' => 'token-abc' ) ) );
ok( ( $redacted3['hook'] ?? null ) === 'orphaned_hook', 'safe scalar key (hook) survives' );
ok( ! array_key_exists( 'args', $redacted3 ), 'a safe-LOOKING key holding a non-scalar (array) value is still dropped — shape gate, not just name gate' );

$redacted4 = sn_mcp_rw_audit_safe_args( 'anything', array( 'post_id' => 7, 'api_key' => 'sk-live-should-never-appear', 'password' => 'hunter2' ) );
ok( array( 'post_id' => 7 ) === $redacted4, 'an unknown/secret-shaped key (api_key, password) never survives even alongside a safe key' );

ok( array() === sn_mcp_rw_audit_safe_args( 'x', 'not-an-array' ), 'non-array args redacts to an empty array (never crashes)' );

$redacted5 = sn_mcp_rw_audit_safe_args( 'signal-noise/get-audit-log', array( 'view' => 'logins', 'days' => 7 ) );
ok( $redacted5 === array( 'view' => 'logins', 'days' => 7 ), 'a fully-safe args array passes through byte-identical' );

// ============================================================
// IP hashing
// ============================================================
echo "\n-- sn_mcp_rw_audit_hash_ip --\n";
$h1 = sn_mcp_rw_audit_hash_ip( '203.0.113.9' );
$h2 = sn_mcp_rw_audit_hash_ip( '203.0.113.9' );
ok( $h1 === $h2 && 16 === strlen( $h1 ), 'IP hash is stable and 16 chars (fallback path, snt_audit_hash_ip not loaded)' );
ok( sn_mcp_rw_audit_hash_ip( '198.51.100.1' ) !== $h1, 'different IPs hash differently' );
ok( sn_mcp_rw_audit_current_ip() === '203.0.113.9', 'current IP reads from $_SERVER[REMOTE_ADDR]' );

// ============================================================
// error_code resolution
// ============================================================
echo "\n-- sn_mcp_rw_audit_error_code_from --\n";
ok( null === sn_mcp_rw_audit_error_code_from( null ), 'ok outcome (null error source) -> no error_code' );
ok( 'permission_denied' === sn_mcp_rw_audit_error_code_from( false ), 'denied outcome (false perm, no WP_Error) -> permission_denied' );
ok( 'custom_denial' === sn_mcp_rw_audit_error_code_from( new WP_Error( 'custom_denial', 'nope' ) ), 'denied outcome (WP_Error perm) -> its own code' );
ok( 'boom' === sn_mcp_rw_audit_error_code_from( new WP_Error( 'boom', 'feed unavailable' ) ), 'error outcome (execute WP_Error) -> its own code' );

// ============================================================
// PURE row builder
// ============================================================
echo "\n-- sn_mcp_rw_audit_build_row (pure) --\n";
$row = sn_mcp_rw_audit_build_row( 'signal-noise/prune-unused-tags', array(), 'ok', null, 5, 'uuid-a', 'iphash1', 1000 );
ok( $row['ts'] === 1000 && $row['slug'] === 'signal-noise/prune-unused-tags' && $row['outcome'] === 'ok', 'pure row: ts/slug/outcome set from params' );
ok( $row['user_id'] === 5 && $row['app_pw_uuid'] === 'uuid-a' && $row['ip_hash'] === 'iphash1', 'pure row: user_id/app_pw_uuid/ip_hash set from params' );
ok( ! array_key_exists( 'error_code', $row ), 'pure row: ok outcome has no error_code key at all' );

$denied_row = sn_mcp_rw_audit_build_row( 'signal-noise/run-audit-prune', array( 'x' => 1 ), 'denied', false, 5, 'uuid-a', 'iphash1', 1000 );
ok( ( $denied_row['error_code'] ?? null ) === 'permission_denied', 'pure row: denied outcome carries error_code' );

$error_row = sn_mcp_rw_audit_build_row( 'signal-noise/run-narration', array(), 'error', new WP_Error( 'ai_failed', 'AI client unreachable' ), 5, 'uuid-a', 'iphash1', 1000 );
ok( ( $error_row['error_code'] ?? null ) === 'ai_failed', 'pure row: error outcome carries the WP_Error\'s own code' );

$content_row = sn_mcp_rw_audit_build_row( 'signal-noise/ai-alt-apply', array( 'attachment_id' => 9, 'alt_text' => 'secret ai text' ), 'ok', null, 5, 'uuid-a', 'iphash1', 1000 );
ok( ( $content_row['args_redacted']['attachment_id'] ?? null ) === 9 && ! array_key_exists( 'alt_text', $content_row['args_redacted'] ), 'pure row: args_redacted applies the same default-drop rule' );

// ============================================================
// LIVE recorder: append, prune-by-age, cap-by-count
// ============================================================
echo "\n-- sn_mcp_rw_audit_record (live) + prune/cap --\n";
$GLOBALS['__opts'] = array();
$GLOBALS['__current_user_id'] = 7;
$GLOBALS['__app_pw_uuid'] = 'uuid-live';

$blob0 = sn_mcp_rw_audit_get_blob();
ok( 1 === $blob0['schema_version'] && array() === $blob0['rows'], 'fresh blob lazy-inits to schema_version 1, empty rows' );

sn_mcp_rw_audit_record( 'signal-noise/prune-unused-tags', array(), 'ok' );
$blob1 = get_option( SN_MCP_RW_AUDIT_OPTION );
ok( 1 === count( $blob1['rows'] ), 'recording one call appends exactly one row' );
ok( $blob1['rows'][0]['user_id'] === 7 && $blob1['rows'][0]['app_pw_uuid'] === 'uuid-live', 'the live wrapper gathers real current-user + app-pw state' );

// Age-based prune: seed a row far in the past directly, then record a new one — the stale row must be dropped.
$blob = get_option( SN_MCP_RW_AUDIT_OPTION );
$blob['rows'] = array( array( 'ts' => time() - ( SN_MCP_RW_AUDIT_RETENTION_DAYS + 5 ) * DAY_IN_SECONDS, 'slug' => 'stale', 'outcome' => 'ok', 'args_redacted' => array(), 'user_id' => 1, 'app_pw_uuid' => '', 'ip_hash' => '' ) );
update_option( SN_MCP_RW_AUDIT_OPTION, $blob, false );
sn_mcp_rw_audit_record( 'signal-noise/run-audit-prune', array(), 'ok' );
$after_age_prune = get_option( SN_MCP_RW_AUDIT_OPTION );
ok( 1 === count( $after_age_prune['rows'] ) && 'stale' !== ( $after_age_prune['rows'][0]['slug'] ?? '' ), 'a row older than the retention window is pruned on the next record' );

// Count-based cap: seed CAP rows, record one more — total stays at CAP, oldest dropped.
$seed = array();
for ( $i = 0; $i < SN_MCP_RW_AUDIT_CAP; $i++ ) {
	$seed[] = array( 'ts' => time(), 'slug' => 'seed-' . $i, 'outcome' => 'ok', 'args_redacted' => array(), 'user_id' => 1, 'app_pw_uuid' => '', 'ip_hash' => '' );
}
update_option( SN_MCP_RW_AUDIT_OPTION, array( 'schema_version' => 1, 'created_at' => time(), 'rows' => $seed ), false );
sn_mcp_rw_audit_record( 'signal-noise/purge-all-caches', array(), 'ok' );
$capped = get_option( SN_MCP_RW_AUDIT_OPTION );
ok( SN_MCP_RW_AUDIT_CAP === count( $capped['rows'] ), 'row count never exceeds the cap after it is reached' );
ok( 'seed-0' !== ( $capped['rows'][0]['slug'] ?? '' ), 'the OLDEST row was dropped to make room (rolling cap, not a hard stop)' );
ok( 'signal-noise/purge-all-caches' === ( $capped['rows'][ count( $capped['rows'] ) - 1 ]['slug'] ?? '' ), 'the newest call is still the last row' );

echo "\n-- what a row keeps of a caller's text --\n";
$long = sn_mcp_rw_audit_build_row( 'route:/' . str_repeat( 'r', 5000 ), array( 'hook' => str_repeat( 'h', 2000000 ), 'block_fingerprint' => str_repeat( "\u{20AC}", 400 ), 'post_id' => 12, 'force' => true ), 'denied', 'x', 1, 'u', 'ip', 1 );
ok( str_repeat( 'h', SN_MCP_RW_AUDIT_TEXT_MAX ) === $long['args_redacted']['hook'], 'a long argument is cut to ' . SN_MCP_RW_AUDIT_TEXT_MAX . ' bytes' );
ok( 1 === preg_match( '/^\x{20AC}+$/u', $long['args_redacted']['block_fingerprint'] ) && strlen( $long['args_redacted']['block_fingerprint'] ) <= SN_MCP_RW_AUDIT_TEXT_MAX, 'the cut never splits a character' );
ok( SN_MCP_RW_AUDIT_TEXT_MAX === strlen( $long['slug'] ), 'the name is cut the same way' );
ok( 12 === $long['args_redacted']['post_id'] && true === $long['args_redacted']['force'], 'numbers and flags keep their type' );
$bytes = sn_mcp_rw_audit_build_row( "route:/x\xFF", array( 'hook' => "sn_daily\xFF" ), 'ok', null, 1, 'u', 'ip', 1 );
ok( mb_check_encoding( $bytes['slug'] . $bytes['args_redacted']['hook'], 'UTF-8' ) && 0 === strpos( $bytes['args_redacted']['hook'], 'sn_daily' ), 'a row is always valid UTF-8, so the database always stores it' );
$plain = array( 'hook' => 'sn_daily_digest', 'block_fingerprint' => md5( 'x' ), 'change_type' => 'excerpt', 'candidate_id' => 'c-1', 'limit' => 5, 'force' => null );
$kept = sn_mcp_rw_audit_safe_args( 'x', $plain );
ksort( $plain ); ksort( $kept );
ok( $plain === $kept, 'ordinary arguments are stored as they came' );

echo "\n-- which rows stay when the log is full --\n";
$GLOBALS['__counted'] = array();
$mix = array();
for ( $i = 0; $i < SN_MCP_RW_AUDIT_CAP; $i++ ) { $mix[] = array( 'ts' => time(), 'slug' => "r$i", 'outcome' => array( 'ok', 'error', 'denied' )[ $i % 3 ] ); }
$ran = static function ( $rows ) { return array_values( array_filter( array_column( $rows, 'outcome', 'slug' ), static function ( $o ) { return 'denied' !== $o; } ) ); };
update_option( SN_MCP_RW_AUDIT_OPTION, array( 'schema_version' => 1, 'created_at' => 1, 'rows' => $mix ), false );
for ( $i = 0; $i < 400; $i++ ) { sn_mcp_rw_audit_record( "refused-$i", array(), 'denied', 'sn_mcp_rw_credential_out_of_scope' ); }
$rows = get_option( SN_MCP_RW_AUDIT_OPTION )['rows'];
ok( SN_MCP_RW_AUDIT_CAP === count( $rows ) && $ran( $mix ) === $ran( $rows ), '400 refusals into a full log: every call that ran keeps its row' );
ok( 'refused-399' === end( $rows )['slug'] && ! in_array( 'r2', array_column( $rows, 'slug' ), true ), 'the oldest refusals made the room, and the newest is kept' );
ok( array_keys( $rows ) === range( 0, SN_MCP_RW_AUDIT_CAP - 1 ), 'the rows stay a plain list' );
$all_ran = array();
for ( $i = 0; $i < SN_MCP_RW_AUDIT_CAP; $i++ ) { $all_ran[] = array( 'ts' => time(), 'slug' => "r$i", 'outcome' => 'ok' ); }
update_option( SN_MCP_RW_AUDIT_OPTION, array( 'schema_version' => 1, 'created_at' => 1, 'rows' => $all_ran ), false );
foreach ( array( 'first', 'second', 'third' ) as $which ) {
	sn_mcp_rw_audit_record( "refused-$which", array(), 'denied', 'sn_mcp_rw_credential_out_of_scope' );
	$slugs = array_column( get_option( SN_MCP_RW_AUDIT_OPTION )['rows'], 'slug' );
	ok( "refused-$which" === end( $slugs ) && SN_MCP_RW_AUDIT_CAP === count( $slugs ) && 'r1' === $slugs[0], "a log full of calls that ran: the $which refusal is kept, and one call in all made the room" );
}

echo "\n-- who gets a row --\n";
$GLOBALS['__opts'] = array();
$GLOBALS['__counted'] = array();
$GLOBALS['__can_manage'] = false;
ok( null === sn_mcp_rw_audit_record( 'signal-noise/sn-apply', array( 'hook' => 'x' ), 'denied', new WP_Error( 'sn_mcp_rw_credential_not_authorized', 'no' ) ) && array() === sn_mcp_rw_audit_get_blob()['rows'], 'a refusal to an account that is not an administrator answers null' );
ok( array( 'direct|sn_mcp_rw_credential_not_authorized' ) === $GLOBALS['__counted'], 'and is counted, under its rule' );
$GLOBALS['__opts'] = array();
sn_mcp_rw_audit_record( 'signal-noise/dismiss-candidate', array( 'post_id' => 3 ), 'ok' );
sn_mcp_rw_audit_record( 'signal-noise/dismiss-candidate', array( 'post_id' => 3 ), 'error', new WP_Error( 'e', 'e' ) );
ok( array( 'ok', 'error' ) === array_column( sn_mcp_rw_audit_get_blob()['rows'], 'outcome' ), 'a call that ran keeps its row, whoever made it' );
$GLOBALS['__can_manage'] = true;
sn_mcp_rw_audit_record( 'signal-noise/sn-apply', array(), 'denied', 'sn_mcp_rw_rate_limited' );
ok( array( 'ok', 'error', 'denied' ) === array_column( sn_mcp_rw_audit_get_blob()['rows'], 'outcome' ), 'an administrator\'s refusal keeps its row' );
$GLOBALS['__counted'] = array();
$GLOBALS['__opts']    = array( SN_MCP_RW_AUDIT_OPTION => array( 'schema_version' => 1, 'created_at' => time(), 'rows' => $all_ran ) );
sn_mcp_rw_audit_record( 'route:/wp/v2/settings', array(), 'denied', new WP_Error( 'sn_mcp_rw_credential_out_of_scope', 'no' ) );
sn_mcp_rw_audit_record( 'signal-noise/dismiss-candidate', array( 'post_id' => 3 ), 'ok' );
ok( ! in_array( 'denied', array_column( sn_mcp_rw_audit_get_blob()['rows'], 'outcome' ), true ) && array( 'direct|sn_mcp_rw_credential_out_of_scope' ) === $GLOBALS['__counted'], 'in a full log its row makes room for the next call that ran, and its count stays' );
foreach ( array( true, false ) as $admin ) {
	$GLOBALS['__opts'] = array(); $GLOBALS['__counted'] = array(); $GLOBALS['__can_manage'] = $admin; $GLOBALS['__in_door'] = true;
	$row = sn_mcp_rw_audit_record( 'signal-noise/sn-apply', array(), 'denied', 'sn_mcp_rw_rate_limited' );
	ok( array() === $GLOBALS['__counted'] && $admin === is_array( $row ), 'a refusal inside a door is in the call log, so it is not counted again: ' . ( $admin ? 'an administrator' : 'another account' ) );
}
$GLOBALS['__can_manage'] = true; $GLOBALS['__in_door'] = false;
$GLOBALS['__opts'] = array();

// ============================================================
// R5 — notification: disabled by default
// ============================================================
echo "\n-- sn_mcp_rw_notify_enabled default + gating --\n";
$GLOBALS['__opts'] = array();
ok( false === sn_mcp_rw_notify_enabled(), 'notify option absent -> default false (opt-in)' );

$GLOBALS['__mails_sent'] = array();
sn_mcp_rw_notify_maybe_send( array( 'slug' => 'x', 'outcome' => 'ok' ) );
ok( array() === $GLOBALS['__mails_sent'], 'notify disabled -> wp_mail is never called' );

// ============================================================
// R5 — coalesce predicate (pure)
// ============================================================
echo "\n-- sn_mcp_rw_notify_coalesce_decision (pure) --\n";
ok( true === sn_mcp_rw_notify_coalesce_decision( 1000, 1010 ), 'within the coalesce window -> coalesce (true)' );
ok( false === sn_mcp_rw_notify_coalesce_decision( 1000, 1000 + SN_MCP_RW_NOTIFY_COALESCE_WINDOW_SECONDS ), 'exactly at the window boundary -> NOT coalesced (send)' );
ok( false === sn_mcp_rw_notify_coalesce_decision( 0, 1000000 ), 'never sent before (last_sent=0) and far past the window -> not coalesced' );

// ============================================================
// R5 — send / coalesce / overflow, live
// ============================================================
echo "\n-- sn_mcp_rw_notify_maybe_send: send, coalesce, overflow --\n";
$GLOBALS['__opts'] = array( 'sn_mcp_rw_notify' => true, 'admin_email' => 'owner@example.com' );
$GLOBALS['__mails_sent'] = array();
$GLOBALS['__wp_mail_behavior'] = 'succeed';

$row_a = array( 'slug' => 'signal-noise/purge-all-caches', 'outcome' => 'ok', 'user_id' => 1, 'app_pw_uuid' => 'u', 'args_redacted' => array() );
$sent1 = sn_mcp_rw_notify_maybe_send( $row_a );
ok( true === $sent1 && 1 === count( $GLOBALS['__mails_sent'] ), 'first call, enabled + valid admin_email -> sends immediately' );
ok( false !== strpos( $GLOBALS['__mails_sent'][0]['subject'], 'purge-all-caches' ), 'subject names the tool' );
ok( false !== strpos( $GLOBALS['__mails_sent'][0]['subject'], 'ok' ), 'subject names the outcome' );
ok( false !== stripos( $GLOBALS['__mails_sent'][0]['alt'], 'Write-door alerts are on' ) && false !== stripos( $GLOBALS['__mails_sent'][0]['body'], 'Write-door alerts are on' ), 'body includes the "why you got this" line, in both parts' );
ok( false !== strpos( $GLOBALS['__mails_sent'][0]['alt'], 'Settings > Notifications and reports' ) && false === strpos( $GLOBALS['__mails_sent'][0]['alt'], 'wp option update' ), 'and it names the switch on Settings > Notifications and reports, not a WP-CLI command' );
// 2026-10-22: HTML with the same text as its plain-text alternative.
$rw = $GLOBALS['__mails_sent'][0];
ok( in_array( 'Content-Type: text/html; charset=UTF-8', (array) $rw['headers'], true ) && 0 === strpos( $rw['body'], '<!DOCTYPE html><html lang="en">' ), 'the body is an HTML document in English' );
ok( sn_mcp_rw_notify_body( $row_a, 0 ) === $rw['alt'], 'the plain-text part is the notification text, unchanged' );
ok( false !== strpos( $rw['body'], '>Tool</th><td style="vertical-align:top;padding:2px 0;">signal-noise/purge-all-caches</td>' ) && false !== strpos( $rw['body'], 'You&#039;re getting this' ), 'the HTML reads "Tool: x" as a labeled row and escapes the text' );
ok( array() === snt_test_mail_hooks(), 'the plain-text hook is removed, so it cannot leak into another email' );

$row_b = array( 'slug' => 'signal-noise/run-audit-prune', 'outcome' => 'ok', 'user_id' => 1, 'app_pw_uuid' => 'u', 'args_redacted' => array() );
$sent2 = sn_mcp_rw_notify_maybe_send( $row_b );
ok( false === $sent2 && 1 === count( $GLOBALS['__mails_sent'] ), 'a second call inside the coalesce window does NOT send (mailbomb guard)' );
ok( 1 === (int) get_option( SN_MCP_RW_NOTIFY_OVERFLOW_OPTION ), 'the coalesced call is stashed as an overflow count of 1' );

// Fast-forward past the coalesce window by backdating last_sent directly (deterministic, no real sleep).
update_option( SN_MCP_RW_NOTIFY_LAST_SENT_OPTION, time() - SN_MCP_RW_NOTIFY_COALESCE_WINDOW_SECONDS - 1, false );
$row_c = array( 'slug' => 'signal-noise/prune-unused-tags', 'outcome' => 'ok', 'user_id' => 1, 'app_pw_uuid' => 'u', 'args_redacted' => array() );
$sent3 = sn_mcp_rw_notify_maybe_send( $row_c );
ok( true === $sent3 && 2 === count( $GLOBALS['__mails_sent'] ), 'once the window has passed, the next call sends' );
ok( false !== strpos( $GLOBALS['__mails_sent'][1]['body'], '1 more write-door call' ), 'the overflow count from the coalesced call rides along in the next mail\'s body' );
ok( 0 === (int) get_option( SN_MCP_RW_NOTIFY_OVERFLOW_OPTION ), 'overflow count resets to 0 after a successful send folds it in' );

// ============================================================
// R5 — never blocks/errors the tool call: admin_email missing, wp_mail() false, wp_mail() throws
// ============================================================
echo "\n-- sn_mcp_rw_notify_maybe_send: failure paths never throw --\n";
update_option( SN_MCP_RW_NOTIFY_LAST_SENT_OPTION, 0, false );
$GLOBALS['__opts']['admin_email'] = '';
$GLOBALS['__mails_sent'] = array();
$r = sn_mcp_rw_notify_maybe_send( array( 'slug' => 'x', 'outcome' => 'ok', 'args_redacted' => array() ) );
ok( false === $r && array() === $GLOBALS['__mails_sent'], 'missing admin_email -> no send, no crash' );
$last_err = get_option( SN_MCP_RW_NOTIFY_LAST_ERROR_OPTION );
ok( is_array( $last_err ) && false !== strpos( $last_err['message'], 'admin_email' ), 'missing admin_email is recorded to the durable last-error option' );
ok( (int) get_option( SN_MCP_RW_NOTIFY_LAST_SENT_OPTION ) > 0, 'and the attempt advances the last-sent stamp, so an invalid address is not retried on every rw call (#1214)' );

update_option( SN_MCP_RW_NOTIFY_LAST_SENT_OPTION, 0, false );
$GLOBALS['__opts']['admin_email'] = 'owner@example.com';
$GLOBALS['__wp_mail_behavior'] = 'fail';
$r2 = sn_mcp_rw_notify_maybe_send( array( 'slug' => 'x', 'outcome' => 'ok', 'args_redacted' => array() ) );
ok( false === $r2, 'wp_mail() returning false -> maybe_send returns false, no exception propagates' );
$last_err2 = get_option( SN_MCP_RW_NOTIFY_LAST_ERROR_OPTION );
ok( is_array( $last_err2 ) && false !== strpos( $last_err2['message'], 'wp_mail' ), 'wp_mail()=false is recorded to the durable last-error option' );

update_option( SN_MCP_RW_NOTIFY_LAST_SENT_OPTION, 0, false );
$GLOBALS['__wp_mail_behavior'] = 'throw';
$threw = false;
try {
	$r3 = sn_mcp_rw_notify_maybe_send( array( 'slug' => 'x', 'outcome' => 'ok', 'args_redacted' => array() ) );
} catch ( \Throwable $e ) {
	$threw = true;
	$r3 = null;
}
ok( false === $threw, 'PROBE PIN: a wp_mail() that throws never propagates out of maybe_send (caught internally)' );
ok( array() === snt_test_mail_hooks(), 'a throwing mailer still leaves no plain-text hook behind' );
ok( false === $r3, 'a thrown mailer exception still resolves to a clean false return' );
$GLOBALS['__wp_mail_behavior'] = 'succeed';

// ============================================================
// Defense in depth: sn_mcp_rw_audit_record() must never throw, even if a
// third-party filter blows up inside update_option(). This is an
// observability side-channel, not the security gate (SEC-A's
// permission_callback is the gate, and it runs before this is ever reached).
// ============================================================
echo "\n-- sn_mcp_rw_audit_record: never throws even if update_option() explodes --\n";
$GLOBALS['__force_update_option_throw'] = true;
$threw_record = false;
$record_result = 'unset';
try {
	$record_result = sn_mcp_rw_audit_record( 'signal-noise/purge-all-caches', array(), 'ok' );
} catch ( \Throwable $e ) {
	$threw_record = true;
}
ok( false === $threw_record, 'PROBE PIN: a third-party update_option() failure never propagates out of sn_mcp_rw_audit_record()' );
ok( null === $record_result, 'a swallowed failure returns null (never a fatal, never a fabricated row)' );
$GLOBALS['__force_update_option_throw'] = false;

// 2026-10-17: the sn-apply call log carries the change class, so the label
// on a minted version can be traced to the call that gave it.
$cc_safe = sn_mcp_rw_audit_safe_args( 'signal-noise/sn-apply', array( 'change_class' => 'reading_aid', 'payload' => array( 'x' ) ) );
ok( 'reading_aid' === ( $cc_safe['change_class'] ?? null ) && ! isset( $cc_safe['payload'] ), 'change_class survives redaction (scalar, allowlisted); the payload still does not' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
