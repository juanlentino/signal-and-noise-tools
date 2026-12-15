<?php
/**
 * The MCP doors' empty-object cast is core's wp_prepare_json_value_for_client()
 * (7.2), and the bytes on the wire did not move. On core's REAL helper.
 *
 * An empty PHP array encodes as [] and MCP's structuredContent must be an
 * object, so two places cast it by hand: sn_mcp_success_result() and the
 * {result: ...} wrap in sn_mcp_call_tool(). Core 7.2 ships the cast. It is
 * adopted for exactly what the hand cast did (the top level, told only that
 * the value is an object), because that is the only use whose bytes are
 * identical. This suite proves the identity value by value.
 *
 * It also records what was NOT adopted and why: handed the ability's real
 * output schema, the helper walks into nested values and turns an empty
 * object-typed property from [] into {}. That is the better answer (it is
 * what core's own REST run route sends) and it changes bytes, so it waits for
 * a yes. The last group pins that difference so the day it is adopted, this
 * suite says which outputs move.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/mcp-json-client-prep-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'class-wp-filter-sentinel.php', 'rest-api.php', 'json-schema.php', 'abilities-api/class-wp-ability.php' ) );

function __( $s, $d = null ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_is_numeric_array( $d ) { return is_array( $d ) && 0 === count( array_filter( array_keys( $d ), 'is_string' ) ); }
function _doing_it_wrong( $fn, $msg, $ver ) {}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }
function wp_get_ability( $name ) { return $GLOBALS['__jp'][ $name ] ?? null; }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-tools.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }
ok( function_exists( 'wp_prepare_json_value_for_client' ), 'the loaded core is 7.2 or later: wp_prepare_json_value_for_client() exists' );

// The hand casts as they stood before the change (inc/mcp at tag v2026.12.6).
$old_success = static function ( $data ) { return ( is_array( $data ) && empty( $data ) ) ? (object) array() : $data; };
$old_wrap    = static function ( $out, $schema ) { return array( 'result' => ( is_array( $out ) && array() === $out && ! sn_mcp_schema_root_is_list( $schema ) ) ? (object) array() : $out ); };

$values = array(
	'an empty array'                        => array(),
	'an empty list inside an object'        => array( 'rows' => array() ),
	'an empty object-typed property'        => array( 'by_tool' => array(), 'n' => 0 ),
	'a list'                                => array( 1, 2 ),
	'a list of empty arrays'                => array( array(), array() ),
	'a deep object'                         => array( 'a' => array( 'b' => array(), 'c' => array( 'd' => null ) ) ),
	'null'                                  => null,
	'a string'                              => 'x',
	'zero'                                  => 0,
	'false'                                 => false,
	'an stdClass'                           => (object) array( 'k' => array() ),
);

echo "sn_mcp_success_result(): structuredContent and the text block\n";
foreach ( $values as $label => $v ) {
	$got = sn_mcp_success_result( $v );
	ok( json_encode( $old_success( $v ) ) === json_encode( $got['structuredContent'] ) && json_encode( $v, JSON_UNESCAPED_SLASHES ) === $got['content'][0]['text'], "$label: " . json_encode( $got['structuredContent'] ) . ' (unchanged)' );
}
ok( '{}' === json_encode( sn_mcp_success_result( array() )['structuredContent'] ), 'an empty result is the object {}, never []' );

/** A real WP_Ability returning $result under $output_schema, open to all. */
function jp_ability( $slug, $output_schema, $result ) {
	$r = new ReflectionClass( 'WP_Ability' );
	$a = $r->newInstanceWithoutConstructor();
	foreach ( array( 'name' => $slug, 'input_schema' => array( 'type' => 'object', 'default' => array() ), 'output_schema' => $output_schema, 'permission_callback' => '__return_true_jp', 'execute_callback' => static function () use ( $result ) { return $result; } ) as $k => $val ) {
		$r->getProperty( $k )->setValue( $a, $val );
	}
	return $GLOBALS['__jp'][ $slug ] = $a;
}
function __return_true_jp() { return true; }

echo "tools/call: the {result: ...} wrap\n";
$slug = sn_mcp_allowlist()[0];
$tool = sn_mcp_tool_name_from_slug( $slug );
$roots = array(
	'a list root'            => array( 'type' => 'array' ),
	'an object|null root'    => array( 'type' => array( 'object', 'null' ) ),
	'an object|array root'   => array( 'type' => array( 'object', 'array' ) ),
);
foreach ( $roots as $rl => $schema ) {
	foreach ( array( 'an empty array' => array(), 'a list' => array( 1, 2 ), 'an object with an empty member' => array( 'by_tool' => array() ) ) as $vl => $v ) {
		jp_ability( $slug, $schema, $v );
		$r = sn_mcp_call_tool( $tool, array() );
		$want = json_encode( $old_wrap( $v, $schema ) );
		$got  = isset( $r['result']['structuredContent'] ) ? json_encode( $r['result']['structuredContent'] ) : json_encode( $r );
		// The one pair its own schema refuses (an object under a list root) is an output error before and after.
		$refused = 'a list root' === $rl && 'an object with an empty member' === $vl;
		ok( $refused ? ! empty( $r['result']['isError'] ) : $want === $got, "$rl, $vl: " . ( $refused ? 'refused by its own output schema, as before' : "$got (unchanged)" ) );
	}
}
// With a schema that DESCRIBES the nested property: this is the case that moves
// the day the helper is handed the real schema, at either site.
$described = array( 'type' => array( 'object', 'null' ), 'properties' => array( 'by_tool' => array( 'type' => 'object' ), 'rows' => array( 'type' => 'array' ) ) );
jp_ability( $slug, $described, array( 'by_tool' => array(), 'rows' => array() ) );
ok( '{"result":{"by_tool":[],"rows":[]}}' === json_encode( sn_mcp_call_tool( $tool, array() )['result']['structuredContent'] ?? null ), 'a wrapped root whose schema describes an empty object-typed property: {"result":{"by_tool":[],"rows":[]}} (unchanged)' );
$described['type'] = 'object';
jp_ability( $slug, $described, array( 'by_tool' => array(), 'rows' => array() ) );
ok( '{"by_tool":[],"rows":[]}' === json_encode( sn_mcp_call_tool( $tool, array() )['result']['structuredContent'] ?? null ), 'the same under an unwrapped object root: {"by_tool":[],"rows":[]} (unchanged)' );
jp_ability( $slug, array( 'type' => 'array' ), array() );
ok( '{"result":[]}' === json_encode( sn_mcp_call_tool( $tool, array() )['result']['structuredContent'] ), 'an empty LIST stays {"result":[]}: the list rule is ours, kept on top of core\'s cast' );
jp_ability( $slug, array( 'type' => array( 'object', 'null' ) ), array() );
ok( '{"result":{}}' === json_encode( sn_mcp_call_tool( $tool, array() )['result']['structuredContent'] ), 'an empty OBJECT under a nullable root is {"result":{}}' );

echo "the cast is core's\n";
foreach ( array( 'mcp-tools-project-parts.php', 'mcp-tools-call-parts.php' ) as $f ) {
	$src = (string) file_get_contents( __DIR__ . '/../inc/mcp/' . $f );
	ok( false !== strpos( $src, 'wp_prepare_json_value_for_client(' ) && false === strpos( $src, '(object) array()' ), "$f calls core's helper and carries no hand cast" );
}

echo "not adopted: the helper with the ability's real schema\n";
$real = array( 'type' => 'object', 'properties' => array( 'by_tool' => array( 'type' => 'object' ), 'rows' => array( 'type' => 'array' ) ) );
$v    = array( 'by_tool' => array(), 'rows' => array() );
ok( '{"by_tool":[],"rows":[]}' === json_encode( sn_mcp_success_result( $v )['structuredContent'] ), 'today an empty object-typed PROPERTY leaves the door as []' );
ok( '{"by_tool":{},"rows":[]}' === json_encode( wp_prepare_json_value_for_client( $v, $real ) ), 'core\'s helper with the real schema would send {} there: different bytes, so it is a separate decision' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
