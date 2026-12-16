<?php
/**
 * The MCP doors follow core 7.2's order: prepare the input, then ask for
 * permission, then execute. On core's REAL WP_Ability, never a stub.
 *
 * Core 7.2 added WP_Ability::prepare_input() (normalize, validate, sanitize)
 * and check_permissions() stopped preparing its input: a caller that checks
 * permissions itself must hand it prepared input and stop on a WP_Error
 * (class-wp-ability.php at tag 7.2.0, the check_permissions() docblock). The
 * doors checked permissions on raw arguments first. So a permission callback
 * could be handed input the schema refuses, or a string where execute()'s own
 * check is handed an integer.
 *
 * Pinned here, for tools/call, the resource passthrough and sn-site-facts:
 * a permission callback and an execute callback never see input the schema
 * refuses; a refused call keeps the shape it had; nothing denied is let in.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/mcp-input-order-on-core.php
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

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-tools.php';
require __DIR__ . '/../inc/mcp/mcp-resources.php';
require __DIR__ . '/../inc/abilities-sn-site-facts.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

/** A real WP_Ability whose two callbacks record exactly what they are handed. */
function io_ability( $slug, array $schema, $allow = true ) {
	$r = new ReflectionClass( 'WP_Ability' );
	$a = $r->newInstanceWithoutConstructor();
	$set = array(
		'name'                => $slug,
		'input_schema'        => $schema,
		'output_schema'       => array( 'type' => 'object' ),
		'permission_callback' => static function ( $in = null ) use ( $allow ) { $GLOBALS['__perm'][] = $in; return $allow; },
		'execute_callback'    => static function ( $in = null ) { $GLOBALS['__exec'][] = $in; return array( 'ok' => true ); },
	);
	foreach ( $set as $k => $v ) { $r->getProperty( $k )->setValue( $a, $v ); }
	$GLOBALS['__perm'] = array(); $GLOBALS['__exec'] = array();
	return $GLOBALS['__io'][ $slug ] = $a;
}
ok( method_exists( 'WP_Ability', 'prepare_input' ), 'the loaded core is 7.2 or later: WP_Ability::prepare_input() exists' );

$slug   = sn_mcp_allowlist()[0];
$tool   = sn_mcp_tool_name_from_slug( $slug );
$schema = array(
	'type'                 => 'object',
	'default'              => array(),
	'properties'           => array( 'n' => array( 'type' => 'integer' ), 's' => array( 'type' => 'string', 'maxLength' => 3 ) ),
	'additionalProperties' => false,
);

echo "tools/call\n";
io_ability( $slug, $schema );
$r = sn_mcp_call_tool( $tool, array( 'smuggled' => 1 ) );
ok( array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'], 'an undeclared key: neither the permission callback nor the execute callback runs' );
ok( -32602 === ( $r['error']['code'] ?? null ) && 'Invalid arguments: smuggled is not a valid property of Object.' === $r['error']['message'], 'and the refusal is the one clients get today: -32602, "Invalid arguments: ..."' );

io_ability( $slug, $schema );
$r = sn_mcp_call_tool( $tool, array( 's' => 'toolong' ) );
ok( array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'] && -32602 === ( $r['error']['code'] ?? null ), 'a string over maxLength: refused the same way, before any callback' );

io_ability( $slug, $schema );
$r = sn_mcp_call_tool( $tool, array( 'n' => '7' ) );
ok( 2 === count( $GLOBALS['__perm'] ) && array( 'n' => 7 ) === $GLOBALS['__perm'][0] && $GLOBALS['__perm'][0] === $GLOBALS['__perm'][1], 'a numeric string for an integer: the door\'s permission check is handed the integer, the same input execute()\'s own check is handed' );
ok( array( array( 'n' => 7 ) ) === $GLOBALS['__exec'] && false === ( $r['result']['isError'] ?? null ), 'and the call runs once, with the prepared input' );

// What core refuses and the advertised projection cannot: a top-level anyOf,
// which sn_mcp_normalize_schema() strips for strict MCP hosts.
$any = $schema + array( 'anyOf' => array( array( 'required' => array( 'n' ) ), array( 'required' => array( 's' ) ) ) );
io_ability( $slug, $any );
$r = sn_mcp_call_tool( $tool, array() );
ok( array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'], 'input only core\'s own validation refuses (a top-level anyOf): no callback runs' );
ok( true === ( $r['result']['isError'] ?? null ) && false !== strpos( $r['result']['content'][0]['text'], 'has invalid input' ), 'and it is the tool error execute() always returned for it, with core\'s message' );

io_ability( $slug, $schema, false );
$r = sn_mcp_call_tool( $tool, array( 'n' => 1 ) );
ok( 1 === count( $GLOBALS['__perm'] ) && array() === $GLOBALS['__exec'] && "Permission denied for $slug" === ( $r['result']['content'][0]['text'] ?? '' ), 'a denied caller with valid input: "Permission denied", and execute never runs' );
$r = sn_mcp_call_tool( $tool, array( 'smuggled' => 1 ) );
ok( 1 === count( $GLOBALS['__perm'] ) && array() === $GLOBALS['__exec'] && isset( $r['error'] ), 'a denied caller with invalid input: still refused, now as invalid input (core\'s order), and no callback runs' );

echo "resources/read passthrough\n";
$need = array( 'type' => 'object', 'required' => array( 'facts' ), 'properties' => array( 'facts' => array( 'type' => 'array' ) ) );
io_ability( $slug, $need );
$c = sn_mcp_resource_ability_passthrough( $slug, 'sn://x', 'application/json' );
ok( array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'] && 0 === strpos( $c['text'], 'Unavailable: ' ) && false !== strpos( $c['text'], 'has invalid input' ), 'input the schema refuses: no callback runs, and the text is the "Unavailable: ..." execute() gave' );
io_ability( $slug, $schema, false );
$c = sn_mcp_resource_ability_passthrough( $slug, 'sn://x', 'application/json' );
ok( "Unavailable: permission denied for $slug." === $c['text'] && array() === $GLOBALS['__exec'], 'a denied caller: the same "permission denied" text, and execute never runs' );
io_ability( $slug, $schema );
$c = sn_mcp_resource_ability_passthrough( $slug, 'sn://x', 'application/json' );
ok( array( array() ) === $GLOBALS['__exec'] && false !== strpos( $c['text'], '"ok"' ), 'an allowed caller: the resource is served' );

echo "sn-site-facts dispatch\n";
io_ability( $slug, $schema );
ok( array( 'error' => 'unavailable' ) === snt_sn_site_facts_dispatch( $slug, array( 'smuggled' => 1 ) ) && array() === $GLOBALS['__perm'] && array() === $GLOBALS['__exec'], 'input the source ability refuses: {error:"unavailable"}, and no callback runs' );
ok( array( 'ok' => true ) === snt_sn_site_facts_dispatch( $slug, array( 'n' => '7' ) ) && array( 'n' => 7 ) === $GLOBALS['__perm'][0], 'valid input: the permission check is handed prepared input, and the fact is returned' );
io_ability( $slug, $schema, false );
ok( array( 'error' => 'unavailable' ) === snt_sn_site_facts_dispatch( $slug, array() ) && array() === $GLOBALS['__exec'], 'a denied source: {error:"unavailable"}, and execute never runs' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
