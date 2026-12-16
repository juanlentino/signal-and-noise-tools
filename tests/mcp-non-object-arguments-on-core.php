<?php
/**
 * tools/call refuses `arguments` that is not a JSON object. On core's REAL
 * WP_Ability, never a stub, through the real request decode on both doors.
 *
 * The MCP specification defines `arguments` as an object. The doors took a
 * string, a number or a boolean and ran the tool with no arguments, so a
 * caller who sent a malformed call was told it had succeeded. A non-empty
 * list was handed to the tool as integer-keyed input: refused with an
 * unrelated message by a schema that forbids extras, run by an open one.
 *
 * Pinned here: each of those is refused with -32602 before the permission
 * callback and before execute, recorded the way the existing input refusal
 * is. Absent, null and {} still mean "no arguments". So does an EMPTY list:
 * the body is decoded to associative arrays (inc/mcp/mcp-endpoint.php), where
 * {} and [] are the same value.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/mcp-non-object-arguments-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'class-wp-filter-sentinel.php', 'rest-api.php', 'json-schema.php', 'abilities-api/class-wp-ability.php' ) );

function __( $s, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_is_numeric_array( $d ) { return is_array( $d ) && 0 === count( array_filter( array_keys( $d ), 'is_string' ) ); }
function _doing_it_wrong( $fn, $msg, $ver ) {}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function wp_get_ability( $name ) { return $GLOBALS['__io'][ $name ] ?? null; }
// Recorders for the two ledgers a refusal writes to: what each is handed.
function sn_mcp_telemetry_elapsed_ms( $t0 ) { return 0; }
function sn_mcp_telemetry_record( $tool, $arguments, $door, $outcome, $gate = null ) { $GLOBALS['__tel'][] = array( $door, $outcome, $gate ); }
function sn_mcp_rw_audit_record( $slug, $args, $outcome, $source = null ) { $GLOBALS['__aud'][] = array( $slug, $outcome, $source ); }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-tools.php';
require __DIR__ . '/../inc/mcp/mcp-resources.php';
require __DIR__ . '/../inc/mcp/mcp-prompts.php';
require __DIR__ . '/../inc/mcp/mcp-server.php';
require __DIR__ . '/../inc/mcp/mcp-endpoint.php';
require __DIR__ . '/../inc/mcp/mcp-modern.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

/** A real WP_Ability whose two callbacks record exactly what they are handed. */
function io_ability( $slug, array $schema ) {
	$r = new ReflectionClass( 'WP_Ability' );
	$a = $r->newInstanceWithoutConstructor();
	$set = array(
		'name'                => $slug,
		'input_schema'        => $schema,
		'output_schema'       => array( 'type' => 'object' ),
		'permission_callback' => static function ( $in = null ) { $GLOBALS['__perm'][] = $in; return true; },
		'execute_callback'    => static function ( $in = null ) { $GLOBALS['__exec'][] = $in; return array( 'ok' => true ); },
	);
	foreach ( $set as $k => $v ) { $r->getProperty( $k )->setValue( $a, $v ); }
	foreach ( array( '__perm', '__exec', '__tel', '__aud' ) as $g ) { $GLOBALS[ $g ] = array(); }
	return $GLOBALS['__io'][ $slug ] = $a;
}
/** One tools/call as a RAW body, decoded by the door itself. $literal null: no `arguments` member at all. */
function call_raw( $tool, $literal, $door, $modern = false ) {
	$meta = $modern ? ',"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{},"io.modelcontextprotocol/clientInfo":{"name":"t","version":"0"}}' : '';
	$body = '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"' . $tool . '"' . ( null === $literal ? '' : ',"arguments":' . $literal ) . $meta . '}}';
	$head = $modern ? array( 'mcp-protocol-version' => '2026-07-28', 'mcp-method' => 'tools/call', 'mcp-name' => $tool ) : array();
	return sn_mcp_dispatch_body( $body, $door, $head )['payload'];
}
ok( method_exists( 'WP_Ability', 'prepare_input' ), 'the loaded core is 7.2 or later: WP_Ability::prepare_input() exists' );
ok( json_decode( '{}', true ) === json_decode( '[]', true ), 'the decode the doors use cannot tell {} from []: both are an empty array, so an empty list keeps meaning "no arguments"' );

const SN_T_REFUSAL = 'Invalid arguments: arguments must be an object.';
$props   = array( 'type' => 'object', 'default' => array(), 'properties' => array( 'n' => array( 'type' => 'integer' ) ) );
$schemas = array( 'a schema that forbids extras' => $props + array( 'additionalProperties' => false ), 'a schema that allows extras' => $props );
$doors   = array( SN_MCP_DOOR_READ => sn_mcp_allowlist()[0], SN_MCP_DOOR_RW => array_values( array_diff( sn_mcp_rw_allowlist(), array( 'signal-noise/purge-all-caches' ) ) )[0] );
$refused = array( 'a string' => '"str"', 'an integer' => '5', 'a float' => '1.5', 'true' => 'true', 'false' => 'false', 'a non-empty list' => '[1,2]' );
$runs    = array( 'an empty list' => '[]', '{}' => '{}', 'null' => 'null', 'absent' => null, 'a valid object' => '{"n":1}' );

foreach ( $doors as $door => $slug ) {
	$tool = sn_mcp_tool_name_from_slug( $slug );
	$rw   = SN_MCP_DOOR_RW === $door;
	foreach ( $schemas as $label => $schema ) {
		echo "$door door, $label\n";
		// The refusal this one mirrors: an argument the advertised schema refuses.
		io_ability( $slug, $props + array( 'additionalProperties' => false ) );
		call_raw( $tool, '{"smuggled":1}', $door );
		$model = array( $GLOBALS['__tel'], $GLOBALS['__aud'] );
		ok( array( array( $door, 'invalid_input', null ) ) === $model[0] && ( $rw ? array( array( $slug, 'denied', 'invalid_input' ) ) : array() ) === $model[1], 'the existing input refusal: telemetry says invalid_input' . ( $rw ? ', and the write door\'s audit log says denied, invalid_input' : ', and the read door writes no audit row' ) );

		foreach ( $refused as $what => $literal ) {
			io_ability( $slug, $schema );
			$r = call_raw( $tool, $literal, $door );
			ok(
				-32602 === ( $r['error']['code'] ?? null ) && SN_T_REFUSAL === ( $r['error']['message'] ?? '' ) && ! isset( $r['result'] )
				&& array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'] && $model === array( $GLOBALS['__tel'], $GLOBALS['__aud'] ),
				"arguments is $what ($literal): -32602 \"" . SN_T_REFUSAL . '", neither callback runs, recorded as the existing refusal is'
			);
		}
		foreach ( $runs as $what => $literal ) {
			io_ability( $slug, $schema );
			$r    = call_raw( $tool, $literal, $door );
			$want = 'a valid object' === $what ? array( 'n' => 1 ) : array();
			ok(
				false === ( $r['result']['isError'] ?? null ) && ! isset( $r['error'] ) && array( $want ) === $GLOBALS['__exec']
				&& array( array( $door, 'ok', null ) ) === $GLOBALS['__tel'],
				"arguments is $what: the call runs once, with " . ( array() === $want ? 'no arguments' : 'the arguments sent' ) . ' (unchanged)'
			);
		}
	}
}

echo "the 2026-07-28 generation, same shared path\n";
$tool = sn_mcp_tool_name_from_slug( $doors[ SN_MCP_DOOR_READ ] );
io_ability( $doors[ SN_MCP_DOOR_READ ], $props );
$r = call_raw( $tool, '"str"', SN_MCP_DOOR_READ, true );
ok( -32602 === ( $r['error']['code'] ?? null ) && SN_T_REFUSAL === ( $r['error']['message'] ?? '' ) && array() === $GLOBALS['__exec'], 'a string: the same -32602, and execute never runs' );
io_ability( $doors[ SN_MCP_DOOR_READ ], $props );
$r = call_raw( $tool, null, SN_MCP_DOOR_READ, true );
ok( false === ( $r['result']['isError'] ?? null ) && array( array() ) === $GLOBALS['__exec'], 'absent: the call runs with no arguments (unchanged)' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
