<?php
/**
 * A tool that takes no arguments, sent one: the door answers, it does not
 * throw. On core's REAL rest_validate_value_from_schema(), never a stub.
 *
 * sn_mcp_normalize_schema() makes an empty `properties` an object, because the
 * wire wants `{}` where PHP's array() would encode to `[]`. The input check
 * then handed that wire-ready schema to core's validator, which indexes
 * `properties` as an array (wp-includes/rest-api.php, the per-property loop).
 * Any argument on such a tool, say {"x":1} on signal-noise/get-health-scan,
 * raised an uncaught Error ("Cannot use object of type stdClass as array")
 * where a verdict was owed. Found 2026-12-16 by the adapter parity work.
 *
 * Pinned here: both schema checks hand core arrays, whatever the projection
 * holds, and the verdicts are core's.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/mcp-no-arg-tool-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'class-wp-filter-sentinel.php', 'formatting.php', 'rest-api.php', 'json-schema.php' ) );

function __( $s, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_is_numeric_array( $d ) { return is_array( $d ) && 0 === count( array_filter( array_keys( $d ), 'is_string' ) ); }
function _doing_it_wrong( $fn, $msg, $ver ) {}
function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-tools.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

/** Run a check and report a thrown Error as a value, so the suite can assert on it. */
function verdict( callable $fn ) {
	try {
		return $fn();
	} catch ( Throwable $e ) {
		return 'THROWN: ' . $e->getMessage();
	}
}

echo "1. the projection really carries an object where core wants an array\n";
$open   = sn_mcp_normalize_schema( array( 'type' => 'object', 'properties' => array() ) );
$closed = sn_mcp_normalize_schema( array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false ) );
ok( is_object( $open['properties'] ), 'an empty properties is an object in the wire projection (the precondition of the bug)' );
ok( '{"type":"object","properties":{}}' === json_encode( $open ), 'and it still encodes to {} for the client' );

echo "2. a no-argument tool sent an argument: a verdict, never a throw\n";
$v = verdict( static fn() => sn_mcp_input_schema_violation( array( 'x' => 1 ), $open ) );
ok( null === $v, 'extra argument, schema allows extras: valid (got ' . var_export( $v, true ) . ')' );
$v = verdict( static fn() => sn_mcp_input_schema_violation( array( 'x' => 1 ), $closed ) );
ok( is_string( $v ) && 0 !== strpos( $v, 'THROWN' ) && false !== strpos( $v, 'x' ), 'extra argument, additionalProperties false: core\'s refusal naming x (got ' . var_export( $v, true ) . ')' );
$v = verdict( static fn() => sn_mcp_input_schema_violation( array(), $open ) );
ok( null === $v, 'no arguments: valid, as before' );
$v = verdict( static fn() => sn_mcp_input_schema_violation( (object) array(), $closed ) );
ok( null === $v, 'an empty object for arguments: valid, as before' );

echo "3. an object nested deeper in a schema is flattened too\n";
$nested = array(
	'type'       => 'object',
	'properties' => array( 'opts' => array( 'type' => 'object', 'properties' => (object) array(), 'additionalProperties' => false ) ),
);
$v = verdict( static fn() => sn_mcp_input_schema_violation( array( 'opts' => array( 'y' => 2 ) ), $nested ) );
ok( is_string( $v ) && 0 !== strpos( $v, 'THROWN' ), 'a nested empty-object properties: a refusal, not a throw (got ' . var_export( $v, true ) . ')' );

echo "4. the output check gets the same treatment\n";
$out_schema = array( 'type' => 'object', 'properties' => (object) array(), 'additionalProperties' => false );
$v = verdict( static fn() => sn_mcp_output_schema_violation( array( 'z' => 3 ), $out_schema ) );
ok( is_string( $v ) && 0 !== strpos( $v, 'THROWN' ), 'an output with a key the advertised schema refuses: a violation, not a throw (got ' . var_export( $v, true ) . ')' );
$v = verdict( static fn() => sn_mcp_output_schema_violation( array(), $out_schema ) );
ok( null === $v, 'an empty output against it: valid' );

echo "5. a schema that says something is still enforced after flattening\n";
$typed = sn_mcp_normalize_schema( array( 'type' => 'object', 'properties' => array( 'n' => array( 'type' => 'integer' ) ), 'required' => array( 'n' ) ) );
ok( null === sn_mcp_input_schema_violation( array( 'n' => 7 ), $typed ), 'a valid typed call passes' );
ok( is_string( sn_mcp_input_schema_violation( array( 'n' => 'seven' ), $typed ) ), 'a wrong type is refused' );
ok( is_string( sn_mcp_input_schema_violation( array(), $typed ) ), 'a missing required argument is refused' );

echo "6. a word that a tool no longer takes: the refusal names those it does\n";
function wp_register_ability( $n, $a ) { $GLOBALS['abilities'][ $n ] = $a; }
add_filter( 'wp_sprintf', 'wp_sprintf_l', 10, 2 ); // As core does.
require __DIR__ . '/../inc/abilities-spanish-notes.php';
do_action( 'wp_abilities_api_init' );
$notes = sn_mcp_normalize_schema( $GLOBALS['abilities']['signal-noise/spanish-notes']['input_schema'] );
$v     = verdict( static fn() => sn_mcp_input_schema_violation( array( 'do' => 'read', 'ids' => array( 7 ), 'dry_run' => false ), $notes ) );
ok( 'arguments[do] is not one of start, stop, and again.' === $v, 'spanish-notes sent do: read (got ' . var_export( $v, true ) . ')' );
ok( null === sn_mcp_input_schema_violation( array( 'do' => 'again', 'ids' => array( 7 ) ), $notes ), 'do: again passes' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
