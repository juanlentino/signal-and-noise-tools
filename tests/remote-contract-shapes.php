<?php
/**
 * Tests: the remote MCP payload-shape contract (versioned-contract phase 2).
 *
 * Phase 1 (worker repo v0.5.0) pinned the door's ENVELOPE. This suite pins
 * the other half at its source: the remote twins' output_schemas ARE the
 * payload contract. Most twins read the local ability's own schema function,
 * so a field renamed or re-typed there reaches the remote door: this suite
 * must fail CI unless SN_REMOTE_CONTRACT_VERSION moves with it,
 * and a version bump without a shape change must fail too. Both directions
 * ride one equality against the (version → hash) map plus a distinctness pin.
 *
 * Run: php tests/remote-contract-shapes.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

// ── Minimal WP surface (the ai-abilities-contract pattern) ──────────────────
function __( $s, $d = null ) { return (string) $s; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
function apply_filters( $h, $v ) { return $v; }
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $k ] : $d; }
function current_user_can( $c ) { return false; }
class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
$GLOBALS['__abilities'] = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; return true; }
$GLOBALS['__actions'] = array();
function add_action( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $hook ][] = $cb; return true; }

// The guard DOUBLE — DERIVED, not remembered (v13.52.0). The real
// inc/mcp/mcp-remote-guard.php fatals on redeclare in this harness, so a
// double is unavoidable; the old hand-copied list meant a widened guard left
// this suite hashing the STALE map and its contract pin passing vacuously —
// exactly the under-reporting class the 2026-08-31 cron audit closed. The
// slugs are now parsed out of the guard's own source, with the vacuity guard
// asserted before anything trusts the list.
$GLOBALS['__parsed_remote_slugs'] = array();
$sn_guard_src = (string) file_get_contents( __DIR__ . '/../inc/mcp/mcp-remote-guard.php' );
if ( preg_match( '/function sn_mcp_remote_slugs\(\) \{.*?return array\((.*?)\);/s', $sn_guard_src, $sn_m )
	&& preg_match_all( "/'(signal-noise\/[a-z0-9-]+)'/", $sn_m[1], $sn_sl ) ) {
	$GLOBALS['__parsed_remote_slugs'] = $sn_sl[1];
}
if ( count( $GLOBALS['__parsed_remote_slugs'] ) < 8 ) {
	echo "FATAL: parsed fewer than 8 remote slugs from the guard source — the parser rotted; refusing to run against a partial list.\n";
	exit( 1 );
}
function sn_mcp_remote_slugs() {
	return $GLOBALS['__parsed_remote_slugs'];
}
function sn_remote_analytics_allows( $slug ) { return true; }

// Execute callbacks the registrations name; bodies irrelevant here (this
// suite reads schemas, it never executes) — declared so nothing fatals if a
// registration is ever eagerly resolved.
require_once __DIR__ . '/../inc/mcp/mcp-remote-contract.php';
require_once __DIR__ . '/../inc/mcp/mcp-tools-schema-parts.php'; // contract 24: the wire projection.
require_once __DIR__ . '/../inc/abilities-remote-analytics.php';
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = null ) { return $d; } }
require_once __DIR__ . '/../inc/search-console-store.php';
require_once __DIR__ . '/../inc/search-console-derive.php';
require_once __DIR__ . '/../inc/abilities-search-console.php'; // v13.61.0: the two Search Console twins read their schema from this table.
require_once __DIR__ . '/../inc/abilities-edge-errors.php'; // 18.0.0: the 5xx twin reads its schema from here.
require_once __DIR__ . '/../inc/analytics-bot-signals.php'; // contract 14: the bot-signals twin reads its schema from here.
require_once __DIR__ . '/../inc/abilities-bot-signals.php';
require_once __DIR__ . '/../inc/abilities-analytics-rows.php'; // contract 15: the analytics-rows twin and its schema.
require_once __DIR__ . '/../inc/analytics-fields.php'; // contract 26: the fields read's twin and its schema.
require_once __DIR__ . '/../inc/analytics-sessions-list.php'; // contract 28: the per-page constants.
require_once __DIR__ . '/../inc/abilities-analytics-sessions.php'; // contract 28: the sessions read's twin and its schema.
// The uptime, health, deploy, provenance, machine-readers and cron twins read their schemas from the local abilities' files.
foreach ( array( 'uptime-status', 'abilities-health', 'abilities-system', 'provenance-integrity', 'abilities-machine-readers', 'abilities-cron' ) as $sn_f ) { require_once __DIR__ . "/../inc/$sn_f.php"; }
require_once __DIR__ . '/../inc/abilities-remote-set.php';
foreach ( $GLOBALS['__actions']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }

echo "remote MCP payload-shape contract (phase 2)\n\n";

echo "Group: every twin on the (derived) allowlist registers with an output_schema\n";
$slugs   = sn_mcp_remote_slugs();
$schemas = array();
foreach ( $slugs as $slug ) {
	$args = $GLOBALS['__abilities'][ $slug ] ?? null;
	ok( is_array( $args ), "$slug is registered" );
	$schema = is_array( $args ) ? ( $args['output_schema'] ?? null ) : null;
	ok( is_array( $schema ) && array() !== $schema, "$slug declares a non-empty output_schema" );
	if ( is_array( $schema ) ) {
		$schemas[ $slug ] = $schema;
	}
}

echo "\nGroup: null-capability declarations (the August incident class)\n";
// These three answer null by design (no scan/digest yet). The worker omits
// structuredContent for exactly this; the DECLARED type must keep saying so.
foreach ( array(
	'signal-noise/remote-get-health-scan',
	'signal-noise/remote-provenance-integrity-status', // null before the first sweep; missing here until 2026-10-26
) as $slug ) {
	$type = $schemas[ $slug ]['type'] ?? null;
	ok( is_array( $type ) && in_array( 'null', $type, true ), "$slug output type still includes 'null'" );
}

echo "\nGroup: the (version, hash) pair moves together\n";
// Contract 24 on: the hash covers the wire schemas (what a client validates).
$wire     = sn_remote_contract_wire_schemas( $schemas );
$computed = sn_remote_contract_shape_hash( $wire );
$declared = SN_REMOTE_CONTRACT_VERSION_HASHES[ SN_REMOTE_CONTRACT_VERSION ] ?? '(version missing from map)';
ok( array_key_exists( SN_REMOTE_CONTRACT_VERSION, SN_REMOTE_CONTRACT_VERSION_HASHES ),
	'SN_REMOTE_CONTRACT_VERSION has an entry in the hash map' );
ok( $computed === $declared,
	"shape hash matches the declared pin for version '" . SN_REMOTE_CONTRACT_VERSION . "'"
	. ( $computed === $declared ? '' : " — computed $computed, declared $declared" ) );
ok( count( SN_REMOTE_CONTRACT_VERSION_HASHES ) === count( array_unique( SN_REMOTE_CONTRACT_VERSION_HASHES ) ),
	'every contract version maps to a DISTINCT hash (a bump without a shape change is refused)' );
ok( 1 === preg_match( '/^[0-9a-f]{64}$/', $computed ), 'computed hash is 64-char lowercase hex' );

echo "\nGroup: the Worker's schema file is this projection, byte for byte (F2)\n";
function sn_test_sorted( array $a ) { sort( $a ); return $a; }
// tests/fixtures/remote-output-schemas.json is copied into sn-remote-mcp-worker,
// which re-checks shape_hash over it. One source: regenerate it here with
//   php tests/remote-contract-shapes.php --write
// and copy it to the Worker; never hand-edit either copy.
$wraps = array();
foreach ( $schemas as $slug => $schema ) {
	$wraps[ $slug ] = sn_mcp_schema_needs_wrap( $schema );
	ok( 'object' === ( $wire[ $slug ]['type'] ?? null ), "$slug: the wire schema's root is an object (MCP requires it)" );
	// Core checks an answer against the declared schema. The projection leaves out the anyOf,
	// oneOf or allOf of a plain object root, so a twin that declares one there fails here.
	ok( array() === array_diff_key( $schema, $wraps[ $slug ] ? $wire[ $slug ]['properties']['result'] : $wire[ $slug ] ), "$slug: the wire schema keeps every root keyword of the declared one" );
}
ok( array( 'signal-noise/remote-get-analytics-events', 'signal-noise/remote-get-health-scan', 'signal-noise/remote-provenance-integrity-status' ) === sn_test_sorted( array_keys( array_filter( $wraps ) ) ),
	'exactly the three list-or-null twins wrap as {result: …}' );
$tools = array();
foreach ( $wire as $slug => $schema ) {
	$tools[ $slug ] = array( 'wrap' => $wraps[ $slug ], 'outputSchema' => $schema );
}
ksort( $tools );
$fixture_doc  = array( 'contract_version' => SN_REMOTE_CONTRACT_VERSION, 'shape_hash' => $computed, 'tools' => $tools );
$fixture_path = __DIR__ . '/fixtures/remote-output-schemas.json';
$fixture_json = json_encode( $fixture_doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
if ( in_array( '--write', $argv ?? array(), true ) ) {
	file_put_contents( $fixture_path, $fixture_json );
	echo "  wrote $fixture_path\n";
}
ok( is_readable( $fixture_path ) && file_get_contents( $fixture_path ) === $fixture_json,
	'tests/fixtures/remote-output-schemas.json matches the live projection (regenerate with --write, then copy it to the Worker)' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
