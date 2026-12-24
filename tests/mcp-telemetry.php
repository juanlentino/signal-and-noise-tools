<?php
/**
 * Standalone tests for the MCP Layer B telemetry module (inc/mcp/mcp-telemetry.php)
 * AND its wiring into inc/mcp/mcp-tools.php's sn_mcp_call_tool(). Sub-project B.
 *
 * Run: php tests/mcp-telemetry.php
 *
 * @since plugin v10.25.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_MCP_TEST', true );
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'ARRAY_A' ) ) { define( 'ARRAY_A', 'ARRAY_A' ); }

if ( ! class_exists( 'WP_Error' ) ) {
	// Mirrors real WP_Error's multi-code storage + get_error_data() default
	// (no $code arg -> the FIRST registered code's data) closely enough for
	// this file's fixtures, which (like every real ability) only ever
	// construct with a single code.
	class WP_Error {
		public $errors     = array();
		public $error_data = array();
		public function __construct( $code = '', $message = '', $data = '' ) {
			if ( '' === $code || null === $code ) { return; }
			$this->errors[ $code ][] = $message;
			if ( '' !== $data ) { $this->error_data[ $code ] = $data; }
		}
		public function get_error_message() {
			$codes = array_keys( $this->errors );
			return $codes ? $this->errors[ $codes[0] ][0] : '';
		}
		public function get_error_code() {
			$codes = array_keys( $this->errors );
			return $codes ? $codes[0] : '';
		}
		public function get_error_data( $code = '' ) {
			if ( '' === $code ) { $code = $this->get_error_code(); }
			return $this->error_data[ $code ] ?? null;
		}
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
if ( ! function_exists( 'apply_filters' ) ) {
	$GLOBALS['__filters'] = array();
	function apply_filters( $hook, $value ) { return array_key_exists( $hook, $GLOBALS['__filters'] ) ? call_user_func( $GLOBALS['__filters'][ $hook ], $value ) : $value; }
}
if ( ! function_exists( 'add_filter' ) ) { function add_filter( $hook, $cb ) { $GLOBALS['__filters'][ $hook ] = $cb; return true; } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); } }
if ( ! function_exists( 'add_action' ) ) { function add_action() { return true; } }

// --- option store (dbDelta version guard) ---
$GLOBALS['__opts'] = array();
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__opts'] ) ? $GLOBALS['__opts'][ $k ] : $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = null ) { $GLOBALS['__opts'][ $k ] = $v; return true; } }

// --- dbDelta stub (mirrors tests/analytics-buckets.php) ---
$GLOBALS['__dbdelta_calls'] = array();
if ( ! function_exists( 'dbDelta' ) ) { function dbDelta( $sql ) { $GLOBALS['__dbdelta_calls'][] = $sql; return array(); } }

// --- rw-door stubs mcp-tools.php / mcp-rw-guard.php / mcp-rw-audit.php need ---
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return 1; } }
$GLOBALS['__app_pw_uuid'] = null;
if ( ! function_exists( 'rest_get_authenticated_app_password' ) ) { function rest_get_authenticated_app_password() { return $GLOBALS['__app_pw_uuid']; } }
if ( ! function_exists( 'is_email' ) ) { function is_email( $e ) { return false !== strpos( (string) $e, '@' ); } }
if ( ! function_exists( 'get_bloginfo' ) ) { function get_bloginfo( $k ) { return 'Test Site'; } }
if ( ! function_exists( 'wp_mail' ) ) { function wp_mail( $to, $subject, $body ) { return true; } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $v ) { return $v; } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $v ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', (string) $v ) ); } }
if ( ! function_exists( 'wp_using_ext_object_cache' ) ) { function wp_using_ext_object_cache() { return false; } }
$GLOBALS['__transients'] = array();
if ( ! function_exists( 'get_transient' ) ) { function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['__transients'] ) ? $GLOBALS['__transients'][ $k ] : false; } }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; } }
if ( ! function_exists( 'wp_salt' ) ) { function wp_salt( $s = 'auth' ) { return 'test-salt'; } }
if ( ! function_exists( 'wp_rand' ) ) { function wp_rand( $min, $max ) { return mt_rand( $min, $max ); } }
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';

// --- ability stand-in (same shape as tests/mcp-tools.php's SN_Test_Ability) ---
// Core 7.2's client prep, for the one case the doors hand it (an object, no property schemas).
// The real function is measured in tests/mcp-json-client-prep-on-core.php.
function wp_prepare_json_value_for_client( $v, array $s ) { return ( array() === $v && 'object' === ( $s['type'] ?? null ) ) ? (object) array() : $v; }

class SN_Test_Ability {
	private $n, $label, $desc, $in, $out, $perm, $result, $meta;
	public function __construct( $n, $args ) {
		$this->n = $n; $this->label = $args['label'] ?? ''; $this->desc = $args['description'] ?? '';
		$this->in = $args['input_schema'] ?? array(); $this->out = $args['output_schema'] ?? array();
		$this->perm = $args['perm'] ?? true; $this->result = $args['result'] ?? null;
		$this->meta = $args['meta'] ?? array();
	}
	public function get_name() { return $this->n; }
	public function get_label() { return $this->label; }
	public function get_description() { return $this->desc; }
	public function get_input_schema() { return $this->in; }
	public function get_output_schema() { return $this->out; }
	public function get_meta() { return $this->meta; }
	public function prepare_input( $i = null ) { return $i; } // core 7.2: the doors prepare before they ask for permission.
	public function check_permissions( $i = null ) { return $this->perm; }
	public function execute( $i = null ) { return $this->result; }
}
$GLOBALS['__abilities'] = array();
if ( ! function_exists( 'wp_get_ability' ) ) { function wp_get_ability( $name ) { return $GLOBALS['__abilities'][ $name ] ?? null; } }

// --- a $wpdb stand-in that models BOTH the success shape and the FAILURE
//     shape (insert()/query() returning false, per project memory: a failed
//     wpdb call returns false/[], never null, and a stub must model that). ---
class SN_Test_Wpdb {
	public $prefix       = 'wp_';
	public $insert_calls = array();
	public $queries      = array();
	public $fail_insert  = false;
	public $last_error   = '';
	public function get_charset_collate() { return 'utf8mb4'; }
	public function insert( $table, $data, $format = null ) {
		if ( $this->fail_insert ) { $this->last_error = 'forced failure: no such table'; return false; }
		$this->insert_calls[] = array( 'table' => $table, 'data' => $data );
		return 1;
	}
	public function prepare( $sql, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) { $args = $args[0]; }
		$i = 0;
		return preg_replace_callback( '/%s|%d/', function( $m ) use ( &$i, $args ) {
			$v = $args[ $i ] ?? ''; $i++;
			return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'";
		}, $sql );
	}
	public function query( $sql ) { $this->queries[] = $sql; return 0; }
}
$GLOBALS['wpdb'] = new SN_Test_Wpdb();
$wpdb            = $GLOBALS['wpdb'];

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
require __DIR__ . '/../inc/mcp/mcp-telemetry.php';
require __DIR__ . '/../inc/mcp/mcp-tools.php';
require __DIR__ . '/../inc/mcp/mcp-rw-audit.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

function sn_test_reset_telemetry() {
	global $wpdb;
	$wpdb->insert_calls = array();
	$wpdb->queries      = array();
	$wpdb->fail_insert  = false;
	$GLOBALS['__opts']  = array();
	$GLOBALS['__filters'] = array();
	$GLOBALS['__app_pw_uuid'] = null;
}

echo "MCP telemetry — plugin v10.25.0\n\n";

/* ════════════════════════════════════════════════════════════════════════
 * Pure helpers
 * ════════════════════════════════════════════════════════════════════════ */

ok( '' === sn_mcp_telemetry_args_shape( array() ), 'args_shape: empty args → empty string' );
ok( 'a,b' === sn_mcp_telemetry_args_shape( array( 'b' => 1, 'a' => 2 ) ), 'args_shape: sorted, comma-joined keys' );
ok( strlen( sn_mcp_telemetry_args_shape( array_fill_keys( range( 1, 100 ), 1 ) ) ) <= 255, 'args_shape: truncated to 255 chars' );

$hash_a = sn_mcp_telemetry_args_hash( array( 'post_id' => 42 ) );
$hash_b = sn_mcp_telemetry_args_hash( array( 'post_id' => 43 ) );
ok( 64 === strlen( $hash_a ), 'args_hash: sha256 hex is 64 chars' );
ok( $hash_a !== $hash_b, 'args_hash: different arg values hash differently' );
ok( $hash_a === sn_mcp_telemetry_args_hash( array( 'post_id' => 42 ) ), 'args_hash: deterministic for identical args' );
ok( false === strpos( $hash_a, '42' ), 'args_hash: the raw argument VALUE never appears in the hash string itself' );

ok( 3 === sn_mcp_telemetry_result_count( array( 'a', 'b', 'c' ) ), 'result_count: list-shaped array counts' );
ok( null === sn_mcp_telemetry_result_count( array( 'k' => 'v' ) ), 'result_count: assoc array → null (never introspected)' );
ok( null === sn_mcp_telemetry_result_count( 'scalar' ), 'result_count: scalar → null' );
ok( null === sn_mcp_telemetry_result_count( null ), 'result_count: null → null' );

// Every fixture below reproduces the REAL error's exact (code, status) shape
// as constructed at its real call site (read directly, not assumed — see
// inc/mcp/mcp-telemetry.php's sn_mcp_telemetry_classify_wp_error() docblock
// for the file:line citations), per the repo's #1 stub-drift trap.

// --- status-first: the 4xx band (schema_error), grounded on real constructions ---
$c1 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_invalid_hook', 'Missing or empty hook name.', array( 'status' => 422 ) ) );
ok( 'schema_error' === $c1['outcome'], 'classify: snt_invalid_hook (status 422, inc/abilities-cron.php) → schema_error' );
$c2 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_block_migration_invalid_input', 'bad input', array( 'status' => 422 ) ) );
ok( 'schema_error' === $c2['outcome'], 'classify: snt_block_migration_invalid_input (status 422) → schema_error' );
$c3 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_dismiss_unknown_surface', 'Unknown dismiss surface.', array( 'status' => 422 ) ) );
ok( 'schema_error' === $c3['outcome'], 'classify: snt_dismiss_unknown_surface (status 422) → schema_error' );
$c4 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_post_not_found', 'Post 99 not found.', array( 'status' => 404 ) ) );
ok( 'schema_error' === $c4['outcome'], 'classify: snt_post_not_found (status 404, a bad post_id argument, not an unknown TOOL) → schema_error' );
$c_400 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_tag_suggest_unavailable', 'Tag suggestion is unavailable.', array( 'status' => 400 ) ) );
ok( 'schema_error' === $c_400['outcome'], 'classify: a real status-400 error (snt_tag_suggest_unavailable, inc/abilities-content.php) → schema_error' );

// --- status-first: the 5xx band (server_error) ---
$c5 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_helper_unavailable', 'dependency missing', array( 'status' => 500 ) ) );
ok( 'server_error' === $c5['outcome'], 'classify: snt_helper_unavailable (status 500) → server_error' );
$c6 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_og_failed', 'render failed', array( 'status' => 500 ) ) );
ok( 'server_error' === $c6['outcome'], 'classify: snt_og_failed (status 500) → server_error' );
// snt_impl_missing (inc/abilities-cron.php:337: new WP_Error('snt_impl_missing','Cron runner not available.', array('status'=>500))):
// the OLD regex classifier caught 'missing' as a substring and wrongly scored
// this schema_error, contradicting its own docstring (a genuine 500 dependency
// failure) — the exact HIGH finding this fix closes.
$c_impl_missing = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_impl_missing', 'Cron runner not available.', array( 'status' => 500 ) ) );
ok( 'server_error' === $c_impl_missing['outcome'], 'classify: snt_impl_missing (real status 500 shape) → server_error, NOT schema_error (the regression this fix closes)' );

// --- status-first: 429 (refused), including the write-throttle special case ---
// snt_surfaces_throttled (inc/abilities-update-post-surfaces.php:162) is the
// ONLY status-429 construction the sweep found — it must map to its own
// refusal_gate, not be lumped in with the rw door's rate-limit gate.
$c_throttle = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_surfaces_throttled', 'This post has reached its surface-write limit.', array( 'status' => 429 ) ) );
ok( 'refused' === $c_throttle['outcome'] && 'write_throttle' === $c_throttle['refusal_gate'], 'classify: snt_surfaces_throttled (status 429) → refused/write_throttle' );
// A hypothetical/synthetic status-429 code NOT in the throttle list, proving the
// fallback path (any other 429 → refusal_gate 'rate_limit') independently of
// snt_surfaces_throttled's special case.
$c_429_generic = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_some_future_cap', 'capped', array( 'status' => 429 ) ) );
ok( 'refused' === $c_429_generic['outcome'] && 'rate_limit' === $c_429_generic['refusal_gate'], 'classify: any OTHER status-429 code → refused/rate_limit (the default, not write_throttle)' );

// --- status-less fallback: the one real reachable code, and the honest default ---
// sn_tag_not_unused (inc/tag-consolidation.php:376) carries NO status data at
// all, yet IS reachable raw via signal-noise/prune-unused-tags's execute()
// callback — the one status-less code the sweep proved reachable.
$c_tag = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'sn_tag_not_unused', 'A selected tag is not an empty tag.' ) );
ok( 'schema_error' === $c_tag['outcome'], 'classify: sn_tag_not_unused (status-less, but reachable + caller-argument-shaped) → schema_error' );
// A status-less, unrecognized code — the honest default for an unexplained
// failure never proven to be the caller's fault.
$c_unknown = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'some_totally_unmapped_code', 'no idea what happened' ) );
ok( 'server_error' === $c_unknown['outcome'], 'classify: status-less + unrecognized code → server_error (honest default, not guessed)' );

$row = sn_mcp_telemetry_build_row( '2026-07-31 12:00:00.123', 'rw', 'human', 'signal-noise__get-insights', 'post_id', 'deadbeef', 'ok', null, 12, 3 );
ok( 'server' === $row['layer'], 'build_row: layer is always "server" this session' );
ok( null === $row['candidate_id'], 'build_row: candidate_id is always null this session' );
ok( 3 === $row['result_count'] && 12 === $row['latency_ms'], 'build_row: numeric fields pass through as ints' );
ok( array_key_exists( 'refusal_gate', $row ) && null === $row['refusal_gate'], 'build_row: refusal_gate null when not supplied' );

/* ════════════════════════════════════════════════════════════════════════
 * Kill switch
 * ════════════════════════════════════════════════════════════════════════ */

ok( true === sn_mcp_telemetry_enabled(), 'kill switch: default is enabled' );
add_filter( 'sn_mcp_telemetry_enabled', function() { return false; } );
ok( false === sn_mcp_telemetry_enabled(), 'kill switch: the filter can disable telemetry with no code change' );
$GLOBALS['__filters'] = array();

/* ════════════════════════════════════════════════════════════════════════
 * Schema + lazy install (mirrors tests/analytics-buckets.php)
 * ════════════════════════════════════════════════════════════════════════ */

sn_test_reset_telemetry();
$schema = sn_mcp_telemetry_schema_sql();
ok( strpos( $schema, 'wp_sn_tool_call' ) !== false, 'schema: table name is prefixed' );
ok( strpos( $schema, 'PRIMARY KEY  (id)' ) !== false, 'schema: dbDelta two-space PRIMARY KEY form' );
ok( strpos( $schema, 'ts DATETIME(3)' ) !== false, 'schema: ts is DATETIME(3)' );

$GLOBALS['__dbdelta_calls'] = array();
sn_mcp_telemetry_maybe_install();
ok( 1 === count( $GLOBALS['__dbdelta_calls'] ), 'maybe_install: missing version runs dbDelta' );
$GLOBALS['__dbdelta_calls'] = array();
sn_mcp_telemetry_maybe_install();
ok( 0 === count( $GLOBALS['__dbdelta_calls'] ), 'maybe_install: current version → no dbDelta (not on the hot path every request)' );

/* ════════════════════════════════════════════════════════════════════════
 * sn_mcp_telemetry_record() — the live wrapper
 * ════════════════════════════════════════════════════════════════════════ */

sn_test_reset_telemetry();
sn_mcp_telemetry_record( 'signal-noise__get-insights', array( 'post_id' => 7 ), 'read', 'ok', null, 4, 2 );
ok( 1 === count( $wpdb->insert_calls ), 'record(): exactly one row inserted for one call' );
$inserted = $wpdb->insert_calls[0]['data'];
ok( 'wp_sn_tool_call' === $wpdb->insert_calls[0]['table'], 'record(): inserts into the prefixed table' );
ok( 'ok' === $inserted['outcome'] && 'read' === $inserted['door'], 'record(): outcome + door pinned in the inserted row' );
ok( 'post_id' === $inserted['args_shape'], 'record(): args_shape carries only the KEY, never the value' );
ok( ! in_array( 7, $inserted, true ), 'record(): the raw arg VALUE (7) is not stored verbatim in any column' );

function sn_test_return_false() { return false; }
sn_test_reset_telemetry();
add_filter( 'sn_mcp_telemetry_enabled', 'sn_test_return_false' );
sn_mcp_telemetry_record( 'signal-noise__get-insights', array(), 'read', 'ok', null, 1 );
ok( 0 === count( $wpdb->insert_calls ), 'record(): disabled kill switch → no insert at all' );
$GLOBALS['__filters'] = array();

// --- fail-open: a wpdb insert failure must not throw / must not be surfaced ---
sn_test_reset_telemetry();
$wpdb->fail_insert = true;
$threw = false;
try {
	sn_mcp_telemetry_record( 'signal-noise__get-insights', array( 'post_id' => 1 ), 'read', 'ok', null, 1 );
} catch ( \Throwable $e ) {
	$threw = true;
}
ok( false === $threw, 'record(): a failing wpdb->insert() never throws (fail-open)' );
ok( 0 === count( $wpdb->insert_calls ), 'record(): the forced failure really did fail (sanity: the stub models the FAILURE shape, not a silent success)' );
$wpdb->fail_insert = false;

// --- pruning: the ~1-in-50 gate uses real wp_rand(), so drive it by calling
//     repeatedly (bounded) until it fires at least once, then assert the
//     exact DELETE shape the fired call produced. ---
sn_test_reset_telemetry();
$fired = false;
for ( $i = 0; $i < 2000 && ! $fired; $i++ ) {
	sn_mcp_telemetry_maybe_prune();
	if ( count( $wpdb->queries ) > 0 ) { $fired = true; }
}
ok( $fired, 'maybe_prune(): the ~1-in-50 gate fires within a bounded number of attempts' );
if ( $fired ) {
	$sql = end( $wpdb->queries );
	ok( strpos( $sql, 'DELETE FROM wp_sn_tool_call' ) !== false, 'maybe_prune(): the fired query deletes from the prefixed table' );
	ok( strpos( $sql, 'WHERE ts <' ) !== false, 'maybe_prune(): the fired query filters on ts <' );
	ok( strpos( $sql, 'LIMIT 500' ) !== false, 'maybe_prune(): the fired query caps at 500 rows' );
}

/* ════════════════════════════════════════════════════════════════════════
 * actor resolution
 * ════════════════════════════════════════════════════════════════════════ */

sn_test_reset_telemetry();
ok( 'human' === sn_mcp_telemetry_actor(), 'actor: no authenticated app password → human' );
$GLOBALS['__app_pw_uuid'] = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
ok( 'app-pw:aaaaaaaa' === sn_mcp_telemetry_actor(), 'actor: authenticated app password → app-pw:<first 8 chars>' );
$GLOBALS['__app_pw_uuid'] = null;

/* ════════════════════════════════════════════════════════════════════════
 * WIRING: sn_mcp_call_tool() records telemetry at every outcome, both doors,
 * without changing the tool response it already returns byte-for-byte.
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nWiring into sn_mcp_call_tool()\n\n";

// --- success, read door ---
sn_test_reset_telemetry();
$GLOBALS['__abilities']['signal-noise/get-health-scan'] = new SN_Test_Ability( 'signal-noise/get-health-scan', array(
	'output_schema' => array( 'type' => 'object' ),
	'result'        => array( 'status' => 'green' ),
) );
$before = sn_mcp_call_tool( 'signal-noise__get-health-scan', array() );
sn_test_reset_telemetry();
$after = sn_mcp_call_tool( 'signal-noise__get-health-scan', array() );
ok( $before == $after, 'wiring: the tool response is BYTE-IDENTICAL with telemetry recording on' ); // phpcs:ignore -- deep value compare intentional
ok( 1 === count( $wpdb->insert_calls ), 'wiring: success records exactly one telemetry row' );
ok( 'ok' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: success outcome is "ok"' );
ok( array_key_exists( 'error_code', $wpdb->insert_calls[0]['data'] ) && null === $wpdb->insert_calls[0]['data']['error_code'], 'wiring: success writes the error_code key and records it NULL (key presence pinned — a missing key would read null too)' );
ok( 'read' === $wpdb->insert_calls[0]['data']['door'], 'wiring: read-door call records door=read' );
ok( $wpdb->insert_calls[0]['data']['latency_ms'] >= 0, 'wiring: latency_ms is a non-negative measured value' );

// --- unknown tool → not_found ---
sn_test_reset_telemetry();
sn_mcp_call_tool( 'signal-noise__totally-unknown-tool', array() );
ok( 1 === count( $wpdb->insert_calls ), 'wiring: unknown tool still records a row (refusals are logged, not just success)' );
ok( 'not_found' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: unknown/blocked tool → not_found' );

// --- un-allowlisted (blocked) tool named directly → not_found ---
sn_test_reset_telemetry();
$GLOBALS['__abilities']['signal-noise/purge-all-caches'] = new SN_Test_Ability( 'signal-noise/purge-all-caches', array( 'result' => 'purged' ) );
sn_mcp_call_tool( 'signal-noise__purge-all-caches', array() ); // read door — not on the read allowlist
ok( 'not_found' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: un-allowlisted-for-this-door tool → not_found' );

// --- invalid (non-string) tool name → schema_error ---
sn_test_reset_telemetry();
sn_mcp_call_tool( array( 'not', 'a', 'string' ), array() );
ok( 'schema_error' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: non-string tool name → schema_error' );

// --- permission denied → refused ---
sn_test_reset_telemetry();
// v13.0.0: was get-insights, which wave 2 retired from the door — the call
// gate now refuses it before the permission callback ever runs, which is a
// different refusal_gate than this test pins. Any DOORED read slug works.
$GLOBALS['__abilities']['signal-noise/get-health-scan'] = new SN_Test_Ability( 'signal-noise/get-health-scan', array( 'perm' => false, 'result' => array( 'x' => 1 ) ) );
sn_mcp_call_tool( 'signal-noise__get-health-scan', array() );
ok( 'refused' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: permission denial → refused' );
ok( 'permission' === $wpdb->insert_calls[0]['data']['refusal_gate'], 'wiring: permission denial names refusal_gate=permission' );

// --- execute() WP_Error, status-422 → schema_error (real shape: inc/abilities-cron.php) ---
sn_test_reset_telemetry();
$GLOBALS['__abilities']['signal-noise/get-cron-history'] = new SN_Test_Ability( 'signal-noise/get-cron-history', array(
	'result' => new WP_Error( 'snt_invalid_hook', 'no such hook', array( 'status' => 422 ) ),
) );
sn_mcp_call_tool( 'signal-noise__get-cron-history', array( 'hook' => 'bogus' ) );
ok( 'schema_error' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: execute() WP_Error with a status-422 code → schema_error' );
ok( 'snt_invalid_hook' === $wpdb->insert_calls[0]['data']['error_code'], 'wiring: execute() WP_Error records its real code before the result is flattened to message-only' );
ok( false === strpos( wp_json_encode( $wpdb->insert_calls[0]['data'] ), 'bogus' ), 'wiring: the argument VALUE ("bogus") never reaches the inserted row' );

// --- execute() WP_Error, status-500 → server_error (real shape: inc/abilities-content.php) ---
sn_test_reset_telemetry();
$GLOBALS['__abilities']['signal-noise/shape-stability'] = new SN_Test_Ability( 'signal-noise/shape-stability', array(
	'result' => new WP_Error( 'snt_helper_unavailable', 'feed unavailable', array( 'status' => 500 ) ),
) );
sn_mcp_call_tool( 'signal-noise__shape-stability', array() );
ok( 'server_error' === $wpdb->insert_calls[0]['data']['outcome'], 'wiring: execute() WP_Error with a status-500 code → server_error' );

// --- execute() WP_Error, status-429 write-throttle → refused/write_throttle ---
// The error SHAPE is inc/abilities-update-post-surfaces.php's
// snt_surfaces_throttled; v13.0.0 retired that slug from the rw door, so the
// shape is replayed on a slug the door still admits (the classification under
// test keys on the WP_Error status/code, never the slug).
sn_test_reset_telemetry();
$GLOBALS['__abilities']['signal-noise/unschedule-cron-event'] = new SN_Test_Ability( 'signal-noise/unschedule-cron-event', array(
	'result' => new WP_Error( 'snt_surfaces_throttled', 'write cap reached', array( 'status' => 429 ) ),
) );
sn_mcp_call_tool( 'signal-noise__unschedule-cron-event', array( 'hook' => 'x' ), SN_MCP_DOOR_RW );
ok( 'refused' === $wpdb->insert_calls[0]['data']['outcome'] && 'write_throttle' === $wpdb->insert_calls[0]['data']['refusal_gate'], 'wiring: execute() WP_Error snt_surfaces_throttled → refused/write_throttle end-to-end' );

// --- rate-limit refusal on the rw door → refused + refusal_gate=rate_limit ---
sn_test_reset_telemetry();
$GLOBALS['__opts']['sn_mcp_rw_enabled']             = true;
$GLOBALS['__opts']['sn_mcp_rw_app_password_uuid']   = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
$GLOBALS['__app_pw_uuid']                            = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';
$GLOBALS['__abilities']['signal-noise/prune-unused-tags'] = new SN_Test_Ability( 'signal-noise/prune-unused-tags', array( 'result' => array( 'pruned' => 0 ) ) );
for ( $i = 0; $i < SN_MCP_RW_RATE_LIMIT_PER_MINUTE; $i++ ) {
	sn_mcp_call_tool( 'signal-noise__prune-unused-tags', array(), SN_MCP_DOOR_RW );
}
sn_test_reset_telemetry_rate_only(); // keep rate-limit + option state, only reset the wpdb capture
function sn_test_reset_telemetry_rate_only() {
	global $wpdb;
	$wpdb->insert_calls = array();
}
$over = sn_mcp_call_tool( 'signal-noise__prune-unused-tags', array(), SN_MCP_DOOR_RW );
ok( isset( $over['error'] ) && -32000 === $over['error']['code'], 'sanity: the rate limit really did trip after the cap' );
ok( 1 === count( $wpdb->insert_calls ), 'wiring: a rate-limited call still records exactly one telemetry row' );
ok( 'refused' === $wpdb->insert_calls[0]['data']['outcome'] && 'rate_limit' === $wpdb->insert_calls[0]['data']['refusal_gate'], 'wiring: rate-limit denial → refused + refusal_gate=rate_limit' );
ok( 'rw' === $wpdb->insert_calls[0]['data']['door'], 'wiring: the rate-limited row is attributed to the rw door' );

// --- actor attribution on a real rw call ---
sn_test_reset_telemetry();
// sn_test_reset_telemetry() clears __app_pw_uuid; use a DIFFERENT uuid than the
// rate-limit block above so this call gets a fresh rate-limit bucket too.
$GLOBALS['__app_pw_uuid'] = 'ffffffff-1234-5678-9abc-ffffffffffff';
$call = sn_mcp_call_tool( 'signal-noise__prune-unused-tags', array(), SN_MCP_DOOR_RW );
ok( isset( $call['result'] ) && false === $call['result']['isError'], 'sanity: the rw call itself still succeeds' );
ok( 'app-pw:ffffffff' === $wpdb->insert_calls[0]['data']['actor'], 'wiring: actor resolves to app-pw:<uuid prefix> on an authenticated rw call' );

/* ════════════════════════════════════════════════════════════════════════
 * v11.8.0 — the `conflict` outcome and the `change_type` dimension.
 * ════════════════════════════════════════════════════════════════════════ */

// The change-type allowlist fixture is EXTRACTED from the real registration
// (inc/sn-apply/executors.php's SNT_SN_APPLY_CHANGE_TYPES) rather than copied,
// so it cannot drift from it — this repo's #1 recurring trap. A hand-copied
// list would still pass every assertion below on the day a type is added.
$sn_exec_src = file_get_contents( __DIR__ . '/../inc/sn-apply/executors.php' );
$sn_types    = array();
if ( is_string( $sn_exec_src ) && preg_match( '/const\s+SNT_SN_APPLY_CHANGE_TYPES\s*=\s*array\s*\((.*?)\);/s', $sn_exec_src, $sn_m ) ) {
	preg_match_all( '/\'([a-z_]+)\'/', $sn_m[1], $sn_hits );
	$sn_types = $sn_hits[1];
}
// Negative-control the extractor itself before trusting anything built on it:
// a silently-empty match would make every allowlist assertion below vacuous.
ok( count( $sn_types ) >= 16, 'fixture: extracted the REAL change-type list from inc/sn-apply/executors.php (' . count( $sn_types ) . ' types)' );
ok( in_array( 'link_reshape', $sn_types, true ) && in_array( 'unlink', $sn_types, true ), 'fixture: extraction found known members (link_reshape, unlink) — the regex really parsed the const' );
if ( ! defined( 'SNT_SN_APPLY_CHANGE_TYPES' ) ) {
	define( 'SNT_SN_APPLY_CHANGE_TYPES', $sn_types );
}

// --- status 409 → conflict, grounded on REAL constructions ---
// All four cited below were found by a paren-balanced (perl -0777) sweep of
// every `new WP_Error(` under inc/ carrying array('status'=>409) — 24 sites.
// A single-line grep would have missed the multi-line ones.
$cf1 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_sn_apply_anchor_not_found', 'No <a> element with exactly this inner text exists.', array( 'status' => 409 ) ) );
ok( 'conflict' === $cf1['outcome'], 'classify: snt_sn_apply_anchor_not_found (409, inc/sn-apply/link-reshape.php:117) → conflict' );
$cf2 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_orphan_no_longer', 'Attachment is now referenced and was not deleted.', array( 'status' => 409 ) ) );
ok( 'conflict' === $cf2['outcome'], 'classify: snt_orphan_no_longer (409, inc/ai-orphan-suggest.php:191, a TOCTOU re-check) → conflict' );
$cf3 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_sn_apply_idempotency_target_mismatch', 'key was previously used against another target.', array( 'status' => 409 ) ) );
ok( 'conflict' === $cf3['outcome'], 'classify: snt_sn_apply_idempotency_target_mismatch (409, inc/abilities-sn-apply.php:251) → conflict' );
$cf4 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_sn_apply_batch_phrase_not_found', 'edit 2: phrase not present in post content.', array( 'status' => 409 ) ) );
ok( 'conflict' === $cf4['outcome'], 'classify: snt_sn_apply_batch_phrase_not_found (409, inc/sn-apply/batch-edits.php:200) → conflict' );
// v11.11.6 straggler: snt_block_migration_candidate_not_found restated 404→409
// (optimistic-concurrency: re-run scan). Pin the classifier bucket explicitly.
$cf5 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_block_migration_candidate_not_found', 'Candidate block not found in current post content. Re-run scan.', array( 'status' => 409 ) ) );
ok( 'conflict' === $cf5['outcome'], 'classify: snt_block_migration_candidate_not_found (409, inc/block-migrations-suggest.php) → conflict' );
ok( 'snt_block_migration_candidate_not_found' === $cf5['error_code'], 'classify: candidate_not_found preserves its error_code under the conflict outcome' );
ok( null === $cf5['refusal_gate'], 'classify: candidate_not_found conflict carries no refusal_gate' );
// The regression this closes: 409 used to fall in the 400-428 band.
ok( 'schema_error' !== $cf1['outcome'], 'classify: a 409 is NO LONGER schema_error — fingerprint contention is distinguishable from malformed input' );
ok( null === $cf1['refusal_gate'], 'classify: conflict carries no refusal_gate (it is not a gate refusal)' );

// --- the 4xx band around 409 must be UNCHANGED (boundary integrity) ---
$cb1 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_sn_apply_bad_change_type', 'change.type must be one of: ...', array( 'status' => 422 ) ) );
ok( 'schema_error' === $cb1['outcome'], 'classify: 422 still → schema_error (inc/abilities-sn-apply.php:190, a REAL construction)' );
$cb2 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'x', '', array( 'status' => 408 ) ) );
ok( 'schema_error' === $cb2['outcome'], 'classify: 408 (just below 409) still → schema_error' );
$cb3 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'x', '', array( 'status' => 410 ) ) );
ok( 'schema_error' === $cb3['outcome'], 'classify: 410 (just above 409) still → schema_error' );
$cb4 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'x', '', array( 'status' => 429 ) ) );
ok( 'refused' === $cb4['outcome'], 'classify: 429 still → refused, not swallowed by the new branch' );
$cb5 = sn_mcp_telemetry_classify_wp_error( new WP_Error( 'x', '', array( 'status' => 500 ) ) );
ok( 'server_error' === $cb5['outcome'], 'classify: 500 still → server_error' );

// --- error_code extraction: ALLOWLIST, never passthrough ---
$code_error = new WP_Error( 'snt_helper_unavailable', 'dependency missing', array( 'status' => 500 ) );
ok( 'snt_helper_unavailable' === sn_mcp_telemetry_error_code( $code_error ), 'error_code: a real plugin-authored identifier is allowlisted' );
ok( 'snt_helper_unavailable' === sn_mcp_telemetry_classify_wp_error( $code_error )['error_code'], 'classify: captures the code from the same WP_Error object whose status it classifies' );
ok( null === sn_mcp_telemetry_error_code( new WP_Error( 'sk-secret-token', 'not an identifier', array( 'status' => 500 ) ) ), 'error_code PRIVACY: punctuation/content syntax is rejected, never passed through' );
ok( null === sn_mcp_telemetry_error_code( 'snt_helper_unavailable' ), 'error_code: a later bare string cannot be recorded in place of the real WP_Error object' );

// --- change_type extraction: ALLOWLIST, never passthrough ---
ok( 'link_reshape' === sn_mcp_telemetry_change_type( array( 'change' => array( 'type' => 'link_reshape' ) ) ), 'change_type: a real allowlisted type is recorded' );
ok( 'unlink' === sn_mcp_telemetry_change_type( array( 'target' => array( 'post_id' => 1 ), 'change' => array( 'type' => 'unlink' ), 'mode' => 'publish' ) ), 'change_type: extracted from a full sn-apply argument shape' );
ok( null === sn_mcp_telemetry_change_type( array( 'change' => array( 'type' => 'tag_merge' ) ) ), 'change_type: an UNREGISTERED type (tag_merge, ADR-0002, not yet in the enum) → null, not echoed' );
ok( null === sn_mcp_telemetry_change_type( array() ), 'change_type: absent change → null' );
ok( null === sn_mcp_telemetry_change_type( array( 'change' => 'link_reshape' ) ), 'change_type: non-array change → null' );
ok( null === sn_mcp_telemetry_change_type( array( 'change' => array( 'payload' => array() ) ) ), 'change_type: change without a type → null' );
ok( null === sn_mcp_telemetry_change_type( 'not-an-array' ), 'change_type: non-array args → null' );
ok( null === sn_mcp_telemetry_change_type( array( 'change' => array( 'type' => array( 'link_reshape' ) ) ) ), 'change_type: a non-string type → null (never stringified)' );
// PRIVACY: the carve-out is "a closed enum", so anything off-enum must not be
// stored. This is the assertion that keeps it from degrading into "log a value".
$leak = 'sk-secret-token-value-that-must-never-be-stored';
ok( null === sn_mcp_telemetry_change_type( array( 'change' => array( 'type' => $leak ) ) ), 'change_type PRIVACY: an arbitrary caller string is NEVER recorded — allowlist, not passthrough' );

/* ════════════════════════════════════════════════════════════════════════
 * v13.3.0 — the batch READ tools' single-section dimension (the v11.8.0
 * mechanism, second verse: sn-status / sn-metrics / sn-site-facts).
 * The allowlists are the tools' REAL registration maps — required here, not
 * stubbed copies — so a section/fact added there is covered automatically.
 * ════════════════════════════════════════════════════════════════════════ */
require __DIR__ . '/../inc/abilities-sn-status.php';     // snt_sn_status_map(); registration rides the stubbed add_action, inert here
require __DIR__ . '/../inc/abilities-sn-metrics.php';    // snt_sn_metrics_map()
require __DIR__ . '/../inc/abilities-sn-site-facts.php'; // snt_sn_site_facts_map()

$dim_maps = array(
	'signal-noise__sn-status'     => array_keys( snt_sn_status_map() ),
	'signal-noise__sn-metrics'    => array_keys( snt_sn_metrics_map() ),
	'signal-noise__sn-site-facts' => array_keys( snt_sn_site_facts_map() ),
);
// Column-bound sanity over the REAL maps: every recordable value must fit
// the change_type VARCHAR(32); a longer name added later fails here first.
$dim_too_long = array();
foreach ( $dim_maps as $dim_tool => $dim_keys ) {
	foreach ( $dim_keys as $dim_key ) {
		if ( strlen( $dim_key ) > 32 ) { $dim_too_long[] = $dim_key; }
	}
}
ok( array() === $dim_too_long, 'dimension: every section/fact name in the three REAL maps fits the VARCHAR(32) column' );

ok( 'uptime' === sn_mcp_telemetry_change_type( array( 'sections' => array( 'uptime' ) ), 'signal-noise__sn-status' ), 'dimension: a single sn-status section is recorded' );
ok( 'pattern_content' === sn_mcp_telemetry_change_type( array( 'facts' => array( 'pattern_content' ), 'pattern' => 'signal-noise/references' ), 'signal-noise__sn-site-facts' ), 'dimension: the NEW pattern_content fact is recorded — its keep/retire evidence exists from day one' );
$dim_metrics_first = $dim_maps['signal-noise__sn-metrics'][0];
ok( $dim_metrics_first === sn_mcp_telemetry_change_type( array( 'sections' => array( $dim_metrics_first ) ), 'signal-noise__sn-metrics' ), 'dimension: a single sn-metrics section is recorded (first real map key: ' . $dim_metrics_first . ')' );
ok( null === sn_mcp_telemetry_change_type( array( 'sections' => array( 'uptime', 'deploy' ) ), 'signal-noise__sn-status' ), 'dimension: a MULTI-section call records NULL — the aggregate row is honest; a fabricated "first of two" is not' );
ok( 'uptime' === sn_mcp_telemetry_change_type( array( 'sections' => array( 'uptime', 'uptime' ) ), 'signal-noise__sn-status' ), 'dimension: duplicate entries of ONE section still count as a single-section call' );
ok( null === sn_mcp_telemetry_change_type( array( 'sections' => array( $leak ) ), 'signal-noise__sn-status' ), 'dimension PRIVACY: an off-map string in sections is NEVER recorded — allowlist, not passthrough' );
ok( null === sn_mcp_telemetry_change_type( array( 'sections' => array( 'uptime' ) ), 'signal-noise__sn-posts' ), 'dimension: an unmapped tool records nothing, whatever its args look like' );
ok( null === sn_mcp_telemetry_change_type( array( 'facts' => array( 'uptime' ) ), 'signal-noise__sn-site-facts' ), 'dimension: allowlists are PER TOOL — an sn-status section is not a site-facts fact' );
ok( null === sn_mcp_telemetry_change_type( array( 'sections' => 'uptime' ), 'signal-noise__sn-status' ), 'dimension: a non-array sections value → null, never stringified' );
ok( 'link_reshape' === sn_mcp_telemetry_change_type( array( 'change' => array( 'type' => 'link_reshape' ) ), 'signal-noise__sn-apply' ), 'dimension: sn-apply extraction is UNCHANGED with tool_name passed' );
ok( 'uptime' === sn_mcp_telemetry_change_type( array( 'sections' => array( 'uptime' ) ), 'signal-noise/sn-status' ), 'dimension (review MEDIUM): the DIRECT door\'s raw ability-slug format is captured too — a REST-surface single-section read is not dropped from the dimension' );
ok( null === sn_mcp_telemetry_change_type( array( 'sections' => array( array( 'nested' ) ) ), 'signal-noise__sn-status' ), 'dimension (review LOW): a non-string sections entry is filtered, never strval\'d (no warning, no coercion)' );
$row_long = sn_mcp_telemetry_build_row( '2026-08-15 01:00:00.000', 'read', 'human', 'signal-noise__sn-status', 'sections', str_repeat( 'a', 64 ), 'ok', null, 3, null, str_repeat( 'x', 33 ) );
ok( null === $row_long['change_type'], 'build_row (review LOW): a dimension value over VARCHAR(32) resolves to NULL at the persist choke point — never silent SQL truncation' );

// The live wrapper threads tool_name through to the capture.
sn_test_reset_telemetry();
sn_mcp_telemetry_record( 'signal-noise__sn-status', array( 'sections' => array( 'ipv6_criterion' ) ), 'read', 'ok', null, 3, null );
ok( 'ipv6_criterion' === ( $wpdb->insert_calls[0]['data']['change_type'] ?? null ), 'record(): a single-section sn-status call persists its section in the dimension column' );
sn_test_reset_telemetry();

// --- the row and the insert carry the new column ---
$row_ct = sn_mcp_telemetry_build_row( '2026-08-15 01:00:00.000', 'rw', 'human', 'signal-noise__sn-apply', 'change,mode,target', str_repeat( 'a', 64 ), 'conflict', null, 12, null, 'link_reshape' );
ok( array_key_exists( 'change_type', $row_ct ), 'build_row: emits a change_type key' );
ok( 'link_reshape' === $row_ct['change_type'], 'build_row: carries the resolved change_type' );
ok( 'conflict' === $row_ct['outcome'], 'build_row: accepts the new conflict outcome' );
$row_null = sn_mcp_telemetry_build_row( '2026-08-15 01:00:00.000', 'read', 'human', 'signal-noise__sn-posts', 'scope', str_repeat( 'b', 64 ), 'ok', null, 3, 5, null );
ok( null === $row_null['change_type'], 'build_row: change_type is NULL for a tool that has no change.type' );
$row_error = sn_mcp_telemetry_build_row( '2026-08-15 01:00:00.000', 'read', 'human', 'signal-noise__shape-stability', '', str_repeat( 'c', 64 ), 'server_error', null, 8, null, null, 'snt_helper_unavailable' );
ok( 'snt_helper_unavailable' === $row_error['error_code'], 'build_row: carries the classifier-captured error_code on an error outcome' );
$row_success_code = sn_mcp_telemetry_build_row( '2026-08-15 01:00:00.000', 'read', 'human', 'signal-noise__sn-posts', '', str_repeat( 'd', 64 ), 'ok', null, 3, null, null, 'snt_must_not_survive' );
ok( null === $row_success_code['error_code'], 'build_row: success forces error_code NULL even if an internal caller supplies one' );

// The insert uses an EXPLICIT format array; a column added without its %s
// silently misbinds every column after it.
// The module and its three parts files (split 2026-10-14, house line cap).
require_once __DIR__ . '/lib/inc-population.php';
$sn_tel_src = snt_test_mcp_telemetry_src();
// Scope to the FUNCTION BODY first. An earlier cut of this assertion anchored
// on /\$wpdb->insert\(/ against the whole file and matched the docblock mention
// at line 27, so the span ran down to the real call and swallowed build_row's
// keys — it reported 41 columns vs 13 formats and RED-ed on correct code. The
// instrument was wrong, not the subject; scoping it is the fix.
$ins_body = preg_match( '/function sn_mcp_telemetry_insert_row\s*\(.*?\n\}/s', (string) $sn_tel_src, $fn_m ) ? $fn_m[0] : '';
ok( '' !== $ins_body && false !== strpos( $ins_body, '$wpdb->insert(' ), 'fixture: isolated the insert_row() function body (not the docblock mention 440 lines above it)' );
$n_cols    = substr_count( $ins_body, '=>' );
$n_formats = preg_match_all( "/'%[sd]'/", $ins_body );
ok( $n_cols > 0 && $n_cols === $n_formats, "insert_row: column count ($n_cols) matches format count ($n_formats) — a new column without its %s would misbind every column after it" );
ok( false !== strpos( $ins_body, 'change_type' ), 'insert_row: change_type is actually inserted' );
ok( false !== strpos( $ins_body, 'error_code' ), 'insert_row: error_code is actually inserted' );
ok( false !== strpos( (string) $sn_tel_src, 'change_type VARCHAR' ), 'schema: change_type column is in the CREATE TABLE' );
ok( false !== strpos( (string) $sn_tel_src, 'error_code VARCHAR(64) NULL' ), 'schema: nullable VARCHAR error_code column is in the CREATE TABLE' );
ok( '5' === SN_MCP_TELEMETRY_DB_VERSION, 'schema: DB version is exactly 5, so dbDelta runs for the 4-to-5 column addition (error_detail, error_status)' );
ok( false !== strpos( (string) $sn_tel_src, 'dimensions VARCHAR(512) NULL' ), 'schema: the dimensions column is in the CREATE TABLE' );
// THE COLUMN MUST REACH THE INSERT, not merely the row array. insert_row
// enumerates its columns explicitly, so a field present in build_row's return
// and absent here is written nowhere and reads as a permanent null.
ok( false !== strpos( $ins_body, 'dimensions' ), 'insert_row: dimensions is actually inserted' );

/* ════════════════════════════════════════════════════════════════════════
 * v13.48.0 — error_detail / error_status: DIAGNOSTIC ONLY.
 *
 * The contract these pins defend is a SEPARATION, not just a pair of columns:
 * error_code stays the bounded aggregation dimension, and these two are
 * per-row detail that must never reach a GROUP BY, a WHERE, or the rollup.
 * A test that only proved "the value is stored" would pass just as happily on
 * an implementation that also grouped by it.
 * ════════════════════════════════════════════════════════════════════════ */

ok( false !== strpos( (string) $sn_tel_src, 'error_detail VARCHAR(255) NULL' ), 'schema: nullable VARCHAR(255) error_detail column is in the CREATE TABLE' );
ok( false !== strpos( (string) $sn_tel_src, 'error_status SMALLINT UNSIGNED NULL' ), 'schema: nullable SMALLINT UNSIGNED error_status column is in the CREATE TABLE' );
ok( false !== strpos( $ins_body, 'error_detail' ), 'insert_row: error_detail is actually inserted' );
ok( false !== strpos( $ins_body, 'error_status' ), 'insert_row: error_status is actually inserted' );

// Extraction from a REAL WP_Error shape, exactly as WP 7.1 core's
// WP_AI_Client_Prompt_Builder::exception_to_wp_error() constructs it.
$ai_err = new WP_Error( 'prompt_client_error', 'Invalid value for parameter max_output_tokens.', array( 'status' => 400, 'exception_class' => 'ClientException' ) );
ok( 'Invalid value for parameter max_output_tokens.' === sn_mcp_telemetry_error_detail( $ai_err ), 'error_detail: the provider message survives, where before only the code did' );
$ai_class = sn_mcp_telemetry_classify_wp_error( $ai_err );
ok( 'schema_error' === $ai_class['outcome'] && 'prompt_client_error' === $ai_class['error_code'], 'classify: the diagnostic pair does not disturb the existing verdict' );
ok( 'Invalid value for parameter max_output_tokens.' === $ai_class['error_detail'] && 400 === $ai_class['error_status'], 'classify: the precise status survives the lossy outcome grammar, and carries the diagnostic pair from the one place still holding the real WP_Error' );

// Absence is null, never a coerced empty string or zero — a 0 status would
// read as a measurement.
$bare = new WP_Error( 'snt_no_status', '' );
ok( null === sn_mcp_telemetry_error_detail( $bare ), 'error_detail: an empty message is NULL, not an empty string' );
ok( null === sn_mcp_telemetry_classify_wp_error( $bare )['error_status'], 'error_status: a missing status is NULL, not 0' );
ok( null === sn_mcp_telemetry_classify_wp_error( new WP_Error( 'snt_odd', 'x', array( 'status' => 0 ) ) )['error_status'], 'error_status: an out-of-band status is NULL rather than stored' );
ok( null === sn_mcp_telemetry_error_detail( 'a bare string' ), 'error_detail: a non-object cannot supply a detail' );

// Truncation, and specifically NOT a broken multibyte tail.
$long_ascii = str_repeat( 'e', 400 );
ok( 255 === strlen( (string) sn_mcp_telemetry_error_detail( new WP_Error( 'snt_long', $long_ascii, array( 'status' => 500 ) ) ) ), 'error_detail: over-long prose is truncated to the 255-byte column bound' );
$long_mb = str_repeat( 'é', 300 ); // 600 bytes.
$cut_mb  = (string) sn_mcp_telemetry_error_detail( new WP_Error( 'snt_long_mb', $long_mb, array( 'status' => 500 ) ) );
ok( strlen( $cut_mb ) <= 255, 'error_detail: a multibyte message respects the BYTE bound, not the character count' );
ok( ! function_exists( 'mb_substr' ) || $cut_mb === mb_convert_encoding( $cut_mb, 'UTF-8', 'UTF-8' ), 'error_detail: the truncated multibyte tail is still valid UTF-8 (no cut mid-sequence)' );
// wpdb refuses a value it would have to strip, so a message is stored as valid UTF-8 whatever its bytes were.
foreach ( array( 'short' => "abc\xff", 'long' => "abc\xff " . $long_mb ) as $size => $bad_utf8 ) {
	$kept = (string) sn_mcp_telemetry_error_detail( new WP_Error( 'snt_bad_bytes', $bad_utf8 ) );
	ok( str_starts_with( $kept, 'abc' ) && strlen( $kept ) <= 255 && mb_check_encoding( $kept, 'UTF-8' ), "error_detail: a $size message with a malformed byte is kept as valid UTF-8, within the bound" );
}

// build_row: the persist choke point re-applies both bounds, and success
// forces both to NULL the same way it does error_code.
$row_diag = sn_mcp_telemetry_build_row( '2026-08-30 20:41:28.000', 'direct', 'human', 'signal-noise__ai-generate-og-card-title', 'post_id', 'abc', 'schema_error', null, 120, null, null, 'prompt_client_error', null, 'Invalid value for parameter max_output_tokens.', 400 );
ok( 'Invalid value for parameter max_output_tokens.' === $row_diag['error_detail'], 'build_row: carries error_detail on an error outcome' );
ok( 400 === $row_diag['error_status'], 'build_row: carries error_status on an error outcome' );
$row_diag_ok = sn_mcp_telemetry_build_row( '2026-08-30 20:41:28.000', 'read', 'human', 'signal-noise__sn-posts', '', 'abc', 'ok', null, 5, 2, null, null, null, 'must not survive', 400 );
ok( null === $row_diag_ok['error_detail'] && null === $row_diag_ok['error_status'], 'build_row: success forces the diagnostic pair NULL even if an internal caller supplies it' );
$row_diag_long = sn_mcp_telemetry_build_row( '2026-08-30 20:41:28.000', 'direct', 'human', 'x', '', 'abc', 'server_error', null, 5, null, null, null, null, str_repeat( 'z', 900 ), 700 );
ok( 255 === strlen( (string) $row_diag_long['error_detail'] ), 'build_row: re-applies the 255 bound at the persist choke point, not only in the extractor' );
ok( null === $row_diag_long['error_status'], 'build_row: re-applies the status bound at the persist choke point' );

// THE SEPARATION ITSELF. The rollup is the aggregation surface; neither
// diagnostic column may appear in any of its SQL.
$sn_summary_body = preg_match( '/function sn_mcp_telemetry_summary\s*\(.*?\n\}/s', (string) $sn_tel_src, $sum_m ) ? $sum_m[0] : '';
ok( '' !== $sn_summary_body, 'fixture: isolated the summary() body' );
ok( false === strpos( $sn_summary_body, 'error_detail' ), 'SEPARATION: error_detail never appears in the rollup — diagnostic only, never an aggregation dimension' );
ok( false === strpos( $sn_summary_body, 'error_status' ), 'SEPARATION: error_status never appears in the rollup — diagnostic only, never an aggregation dimension' );

/* ── The sn-apply envelope: the reason must survive, not the scaffolding ──
 * sn-apply returns wp_json_encode( $response ) AS the WP_Error message
 * (inc/abilities-sn-apply.php:312), with the human reason at error.message —
 * last in the shape, after four nested gates sub-arrays. A flat 255-byte cut
 * keeps the envelope head and discards the reason, on the exact surface the
 * consolidation programme measures. Fixture mirrors the real key order.
 * ──────────────────────────────────────────────────────────────────────── */
$sn_apply_envelope = wp_json_encode( array(
	'applied'      => false,
	'mode'         => 'publish',
	'target'       => array( 'post_id' => 2584 ),
	'change_type'  => 'dismiss',
	'candidate_id' => null,
	'gates'        => array(
		'fingerprint' => array( 'passed' => false, 'expected' => null, 'observed' => null, 'skipped' => null, 'detail' => null ),
		'validation'  => array( 'passed' => false, 'findings' => array(), 'checks' => array(), 'skipped' => null ),
		'capability'  => array( 'passed' => false, 'granted_modes' => array(), 'mode_supported' => false, 'reason' => null ),
		'idempotency' => array( 'passed' => true, 'first_seen' => null ),
	),
	'diff'         => null,
	'revision_id'  => null,
	'rollback'     => null,
	'error'        => array(
		'code'    => 'snt_sn_apply_gate2_refused',
		'status'  => 422,
		'message' => 'No dismissal store exists for surface "draft-echoes". Dismissible surfaces are: block-migrations, pattern-adoption, corpus-integrity.',
	),
) );
// The measurement that makes this test meaningful: prove the fixture actually
// buries the reason past the bound. Without this, a shrinking envelope could
// make the assertion below pass for the wrong reason.
ok( strpos( $sn_apply_envelope, 'No dismissal store' ) > SN_MCP_TELEMETRY_ERROR_DETAIL_MAX, 'fixture: the reason really does sit beyond the 255-byte bound (the trap is real, not assumed)' );
$sn_apply_err    = new WP_Error( 'snt_sn_apply_gate2_refused', $sn_apply_envelope, array( 'status' => 422 ) );
$sn_apply_detail = sn_mcp_telemetry_error_detail( $sn_apply_err );
ok( 0 === strpos( (string) $sn_apply_detail, 'No dismissal store exists for surface "draft-echoes"' ), 'error_detail: an sn-apply refusal records the REASON, not the JSON scaffolding' );
ok( false === strpos( (string) $sn_apply_detail, '"gates"' ), 'error_detail: the envelope structure does not reach the column' );
ok( 422 === sn_mcp_telemetry_classify_wp_error( $sn_apply_err )['error_status'], 'classify: the envelope refusal still carries its precise status' );

// The unwrap is BOUNDED — ordinary prose and non-envelope JSON pass through.
ok( 'Invalid value for parameter max_output_tokens.' === sn_mcp_telemetry_unwrap_envelope_message( 'Invalid value for parameter max_output_tokens.' ), 'unwrap: provider prose is returned untouched' );
ok( '{"ok":true}' === sn_mcp_telemetry_unwrap_envelope_message( '{"ok":true}' ), 'unwrap: JSON without an error.message is returned untouched, never emptied' );
ok( '{"error":{"code":"x"}}' === sn_mcp_telemetry_unwrap_envelope_message( '{"error":{"code":"x"}}' ), 'unwrap: an envelope with no inner message falls back to the raw message' );
ok( '{"error":{"message":""}}' === sn_mcp_telemetry_unwrap_envelope_message( '{"error":{"message":""}}' ), 'unwrap: an EMPTY inner message falls back rather than nulling the row' );
ok( '{ not json' === sn_mcp_telemetry_unwrap_envelope_message( '{ not json' ), 'unwrap: malformed JSON is returned untouched, never an exception' );
$huge = '{"error":{"message":"buried"}}' . str_repeat( ' ', SN_MCP_TELEMETRY_ENVELOPE_DECODE_MAX );
ok( $huge === sn_mcp_telemetry_unwrap_envelope_message( $huge ), 'unwrap: a pathologically long message skips the decode and stays bounded' );



/* ════════════════════════════════════════════════════════════════════════
 * v11.9.0 — sn_mcp_telemetry_summary(), the read path for the table.
 * ════════════════════════════════════════════════════════════════════════ */

// The stub models wpdb's REAL failure shape: a failed query returns an EMPTY
// ARRAY with last_error SET — it does not return false and does not throw.
// A stub that returned false would let an is_array() check pass this suite
// while reporting a missing table as an honest zero on the live site.
class SN_Test_Summary_Wpdb {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $rows1      = array();
	public $rows2      = array();
	public $rows3      = array();
	public $rows4      = array();
	public $fail_on    = 0; // 1 = first select fails, 2 = second, 3 = third.
	public $asked      = array();
	private $n         = 0;
	public function prepare( $sql, ...$a ) {
		foreach ( $a as $v ) {
			$sql = preg_replace( '/%s|%d/', (string) $v, $sql, 1 );
		}
		return $sql;
	}
	public function get_results( $sql, $mode = null ) {
		++$this->n;
		$this->asked[] = $sql;
		if ( $this->fail_on === $this->n ) {
			$this->last_error = 'Table \'wp_sn_tool_call\' doesn\'t exist';
			return array();
		}
		if ( 1 === $this->n ) {
			return $this->rows1;
		}
		if ( 2 === $this->n ) { return $this->rows2; }
		return 3 === $this->n ? $this->rows3 : $this->rows4;
	}
	public function reset() {
		$this->n          = 0;
		$this->last_error = '';
	}
}

$sw               = new SN_Test_Summary_Wpdb();
$GLOBALS['wpdb']  = $sw;
$sw->rows1        = array(
	array( 'tool_name' => 'signal-noise__sn-apply', 'door' => 'rw', 'outcome' => 'ok', 'calls' => '9', 'avg_latency_ms' => '120.4', 'last_call' => '2026-08-15 01:00:00.000' ),
	array( 'tool_name' => 'signal-noise__sn-apply', 'door' => 'rw', 'outcome' => 'conflict', 'calls' => '2', 'avg_latency_ms' => '40.0', 'last_call' => '2026-08-15 01:05:00.000' ),
);
$sw->rows2        = array(
	array( 'tool_name' => 'signal-noise__sn-apply', 'change_type' => 'link_reshape', 'outcome' => 'ok', 'calls' => '7', 'avg_latency_ms' => '110.0', 'last_call' => '2026-08-15 01:00:00.000' ),
	array( 'tool_name' => 'signal-noise__sn-apply', 'change_type' => 'link_reshape', 'outcome' => 'conflict', 'calls' => '2', 'avg_latency_ms' => '40.0', 'last_call' => '2026-08-15 01:05:00.000' ),
);
$sw->rows3        = array(
	array( 'tool_name' => 'signal-noise__sn-apply', 'error_code' => 'snt_sn_apply_fingerprint_stale', 'outcome' => 'conflict', 'calls' => '2', 'avg_latency_ms' => '40.0', 'last_call' => '2026-08-15 01:05:00.000' ),
);
$sum = sn_mcp_telemetry_summary();
ok( true === $sum['table_present'], 'summary: table_present true on a clean query' );
ok( 11 === $sum['total_calls'], 'summary: total_calls sums the grouped rows (9+2)' );
ok( 'conflict' === $sum['by_tool'][1]['outcome'], 'summary: the new conflict outcome surfaces as its own row' );
ok( 120 === $sum['by_tool'][0]['avg_latency_ms'], 'summary: avg latency rounded to an int' );
// The whole reason the column was added: an individual change type, visible.
ok( 2 === count( $sum['by_change_type'] ), 'summary: by_change_type is populated — an INDIVIDUAL change type is finally measurable' );
ok( 'link_reshape' === $sum['by_change_type'][0]['change_type'], 'summary: change_type carried through' );
ok( 'signal-noise__sn-apply' === $sum['by_change_type'][0]['tool_name'], 'summary (v13.3.0): by_change_type rows NAME their tool — the column now carries a per-tool dimension, so an unattributed row would be ambiguous' );
ok( 2 === $sum['by_change_type'][1]['calls'] && 'conflict' === $sum['by_change_type'][1]['outcome'], 'summary: per-change-type CONFLICT rate is readable — the signal for whether a fingerprint granularity is right' );
ok( 'snt_sn_apply_fingerprint_stale' === $sum['by_error_code'][0]['error_code'], 'summary: error_code reaches the grouped read path' );
ok( 'signal-noise__sn-apply' === $sum['by_error_code'][0]['tool_name'] && 'conflict' === $sum['by_error_code'][0]['outcome'], 'summary: error_code remains attributable per tool and outcome' );

foreach ( array(
	0 => ' GROUP BY tool_name, door, outcome ORDER BY calls DESC, tool_name ASC',
	1 => ' AND change_type IS NOT NULL GROUP BY tool_name, change_type, outcome ORDER BY calls DESC, change_type ASC, tool_name ASC',
	2 => ' AND error_code IS NOT NULL GROUP BY tool_name, error_code, outcome ORDER BY calls DESC, tool_name ASC, error_code ASC',
) as $i => $end ) {
	ok( str_ends_with( $sw->asked[ $i ], $end ), 'summary: read ' . ( $i + 1 ) . " filters, groups and sorts by$end" );
}

// Honest zero.
$sw->reset(); $sw->rows1 = array(); $sw->rows2 = array(); $sw->rows3 = array(); $sw->rows4 = array();
$sum = sn_mcp_telemetry_summary();
ok( true === $sum['table_present'] && 0 === $sum['total_calls'], 'summary: empty window with a clean query is table_present:true — a measurement, not an unknown' );

// Missing table: EMPTY ARRAY + last_error. This is the case an is_array()
// check would silently pass as an honest zero.
$sw->reset(); $sw->fail_on = 1;
$sum = sn_mcp_telemetry_summary();
ok( false === $sum['table_present'] && 0 === $sum['total_calls'], 'summary: a failed query is table_present:false even though wpdb returned [] not false' );
ok( array() === $sum['by_tool'], 'summary: no rows are invented on a failed query' );

// Second select failing degrades only its own section.
$sw->reset(); $sw->fail_on = 2;
$sw->rows1 = array( array( 'tool_name' => 'x', 'door' => 'read', 'outcome' => 'ok', 'calls' => '3', 'avg_latency_ms' => null, 'last_call' => '2026-08-15 01:00:00.000' ) );
$sum = sn_mcp_telemetry_summary();
ok( true === $sum['table_present'] && 3 === $sum['total_calls'], 'summary: a by_change_type failure does not discard the good by_tool rollup' );
ok( array() === $sum['by_change_type'], 'summary: by_change_type stays EMPTY rather than partly filled' );
ok( null === $sum['by_tool'][0]['avg_latency_ms'], 'summary: a NULL avg stays null, never coerced to 0' );

// Window is bounded and sane.
$sw->reset(); $sw->fail_on = 0; $sw->rows1 = array(); $sw->rows2 = array(); $sw->rows3 = array();
ok( 30 === sn_mcp_telemetry_summary()['window_days'], 'summary: default window is 30 days' );
ok( 1 === sn_mcp_telemetry_summary( 0 )['window_days'], 'summary: a zero/negative window clamps to 1, never a division or an unbounded scan' );

echo "\nGroup: dimensions — multi-entry calls stop being invisible (v13.46.0)\n";
//
// WHY. sn_mcp_telemetry_change_type() returns null unless EXACTLY ONE entry was
// requested — deliberate and honest ("a fabricated first-of-three is not"), but
// it means the more the consolidated tools are used AS DESIGNED (batched), the
// blinder per-section telemetry gets. v13.44.0 then added six sections, so the
// blindness scales with the feature. Two questions, two columns, neither
// fabricated: change_type = "was the SOLE dimension of N calls", dimensions =
// "APPEARED IN N calls".

ok( 'rss_stats' === sn_mcp_telemetry_dimensions( array( 'sections' => array( 'rss_stats' ) ), 'signal-noise/sn-metrics' ),
	'a single-entry call records that one entry' );
ok( 'analytics_events,rss_stats' === sn_mcp_telemetry_dimensions( array( 'sections' => array( 'rss_stats', 'analytics_events' ) ), 'signal-noise/sn-metrics' ),
	'a multi-entry call records EVERY entry, sorted' );

// SORT STABILITY IS LOAD-BEARING. Unsorted, the same pair arrives under two
// spellings and a by_dimension rollup silently disagrees with itself.
ok( sn_mcp_telemetry_dimensions( array( 'sections' => array( 'rss_stats', 'analytics_events' ) ), 'signal-noise/sn-metrics' )
	=== sn_mcp_telemetry_dimensions( array( 'sections' => array( 'analytics_events', 'rss_stats' ) ), 'signal-noise/sn-metrics' ),
	'the same pair in either order produces ONE stable value' );

// Same allowlist discipline as change_type: an invented name is never echoed.
ok( 'rss_stats' === sn_mcp_telemetry_dimensions( array( 'sections' => array( 'rss_stats', 'not_a_section' ) ), 'signal-noise/sn-metrics' ),
	'an unregistered entry is dropped, never echoed into the column' );
ok( null === sn_mcp_telemetry_dimensions( array( 'sections' => array( 'not_a_section' ) ), 'signal-noise/sn-metrics' ),
	'and a call with NO recognised entry records null, not an empty string' );
ok( null === sn_mcp_telemetry_dimensions( array(), 'signal-noise/sn-apply' ),
	'a tool with no dimension concept records null' );

// OVERFLOW IS NULL, NEVER A TRUNCATED LIST — change_type already refuses a
// value wider than its column rather than cutting it, and a half-list is a lie
// about what was requested.
//
// THE FIRST VERSION OF THIS TEST WAS VACUOUS and the mutation caught it: it fed
// 40 invented 40-char names, which the ALLOWLIST drops before the width guard
// is ever consulted, so it returned null down the empty-set path and passed
// while the guard was removed. An invented name can never reach the guard by
// construction, so the guard cannot be exercised from outside.
//
// What IS worth pinning is the property that makes the guard dead code today:
// the widest possible REAL request must fit, with room to grow. This fails the
// day sections are added faster than the column allows — which is the only way
// the guard could ever start firing.
$sn_widest = 0;
foreach ( array( 'snt_sn_status_map', 'snt_sn_metrics_map', 'snt_sn_site_facts_map' ) as $sn_m ) {
	if ( function_exists( $sn_m ) ) {
		$sn_widest = max( $sn_widest, strlen( implode( ',', array_keys( call_user_func( $sn_m ) ) ) ) );
	}
}
ok( $sn_widest > 0, 'the widest-request measurement actually ran (guards the loop, not the bound)' );
ok( $sn_widest < SN_MCP_TELEMETRY_DIMENSIONS_MAX,
	"every section of the widest tool fits the column ($sn_widest < " . SN_MCP_TELEMETRY_DIMENSIONS_MAX . ')' );

echo "\nGroup: dimensions rides the row\n";
$sn_dim_row = sn_mcp_telemetry_build_row( '2026-08-30 12:00:00.000', 'read', 'human', 'signal-noise__sn-metrics', 'sections', 'abc', 'ok', null, 5, 1, null, null, 'analytics_events,rss_stats' );
ok( 'analytics_events,rss_stats' === ( $sn_dim_row['dimensions'] ?? null ), 'build_row carries dimensions' );
ok( array_key_exists( 'change_type', $sn_dim_row ) && null === $sn_dim_row['change_type'],
	'and change_type is untouched by it — the two columns answer different questions' );

echo "\nGroup: by_dimension — the column reaches a read path (v13.46.0)\n";
// The by_change_type half exists because v11.8.0 shipped a dimension into a
// table with NO read path: "collected and unreachable from the place the
// decisions get made". Shipping `dimensions` without this rollup would repeat
// that exactly.
$sw->reset();
$sw->rows1 = array(); $sw->rows2 = array(); $sw->rows3 = array();
$sw->rows4 = array(
	array( 'tool_name' => 'signal-noise__sn-metrics', 'dimensions' => 'analytics_events,rss_stats', 'calls' => 3 ),
	array( 'tool_name' => 'signal-noise__sn-metrics', 'dimensions' => 'rss_stats',                  'calls' => 5 ),
	array( 'tool_name' => 'signal-noise__sn-status',  'dimensions' => 'uptime',                     'calls' => 2 ),
);
$sn_bd = sn_mcp_telemetry_summary( 30 );
$sn_by = array();
foreach ( $sn_bd['by_dimension'] as $r ) { $sn_by[ $r['tool_name'] . '|' . $r['dimension'] ] = $r['calls']; }

// THE WHOLE POINT: a section's count spans every combination it appeared in.
// rss_stats was in a 3-call pair AND 5 solo calls, so it appeared in 8.
ok( 8 === ( $sn_by['signal-noise__sn-metrics|rss_stats'] ?? null ),
	'a section is counted across EVERY combination it appeared in (3 + 5 = 8)' );
ok( 3 === ( $sn_by['signal-noise__sn-metrics|analytics_events'] ?? null ),
	'and its batch partner is counted for the calls it was actually in' );
ok( 2 === ( $sn_by['signal-noise__sn-status|uptime'] ?? null ),
	'rows stay attributed per TOOL — two tools can share a section name' );
ok( 3 === count( $sn_bd['by_dimension'] ), 'one row per (tool, dimension) pair, never per combination' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
