<?php
/**
 * Tests: what the official MCP Adapter and our read door answer THE SAME.
 *
 * In this process only, an adapter server is built from our real read
 * allowlist (tests/lib/mcp-adapter-doors.php) and the same JSON-RPC calls go
 * through our door's callback and through the adapter's real request handler.
 * This file pins where the two agree: the tool list, every tool's schemas and
 * annotations, and the structured result of a call. Where they differ is
 * tests/mcp-adapter-differences-on-adapter.php, one named assertion each.
 *
 * Nothing here registers a route or a server on any site. The adapter is the
 * pinned release tools/fetch-mcp-adapter-test.sh fetches; without it this
 * suite FAILS, it never skips.
 *
 * Run: SNT_WP_HTML_API=<dir>/wp-includes/html-api SNT_MCP_ADAPTER=<dir>/mcp-adapter php tests/mcp-adapter-parity-on-adapter.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/mcp-adapter-boot.php';
require __DIR__ . '/lib/mcp-adapter-doors.php';

echo "MCP Adapter parity: what both doors answer the same\n\n";

ok( '0.7.4' === WP\MCP\Core\McpAdapter::VERSION, 'the adapter under test is the pinned 0.7.4 (it reads ' . WP\MCP\Core\McpAdapter::VERSION . ')' );

snt_test_register_read_door();
$allow = sn_mcp_allowlist();
$tools = snt_test_adapter_tools();
ok( count( $allow ) > 0 && count( $allow ) === count( $GLOBALS['__abilities'] ), 'every read-allowlist ability registered with its real arguments (' . count( $GLOBALS['__abilities'] ) . ' of ' . count( $allow ) . ')' );
ok( count( $tools ) === count( $allow ) && array() === array_filter( $tools, 'is_wp_error' ), 'McpTool::fromArray accepts our projection of every one of them: no tool is refused' );

$server = snt_test_adapter_server( $tools );
// The adapter logs and drops a tool it cannot register (McpComponentRegistry.php:248-251
// for an ability, the same shape for a custom tool), so the count is the only witness.
ok( count( $allow ) === $server->count_tools(), 'the adapter server holds exactly the allowlist: ' . $server->count_tools() . ' tools, none silently dropped' );

$session = snt_test_adapter_session( $server );
$rpc     = static function ( $method, $params = null ) {
	return array( 'jsonrpc' => '2.0', 'id' => 7, 'method' => $method ) + ( null === $params ? array() : array( 'params' => $params ) );
};
// Read off the raw body with objects kept objects: decoded to arrays, {} and [] are the same thing.
$by_name = static function ( array $answer ) {
	return array_column( json_decode( $answer['raw'] )->result->tools ?? array(), null, 'name' );
};

$theirs = snt_test_adapter( $server, 'POST', $rpc( 'tools/list' ), $session );
$ours   = snt_test_ours( $rpc( 'tools/list' ) );
$a      = $by_name( $theirs );
$o      = $by_name( $ours );
ok( 200 === $theirs[0] && 200 === $ours[0], 'tools/list answers 200 on both' );
ok( count( $o ) === count( $allow ) && count( $a ) === count( $o ), 'tools/list carries the same count on both: ' . count( $a ) . ' and ' . count( $o ) );
ok( array_keys( $a ) === array_keys( $o ), 'the same tool names in the same order, every one signal-noise__x' );
ok( array() === array_filter( array_keys( $a ), static function ( $n ) { return 0 !== strpos( $n, 'signal-noise__' ); } ), 'no tool was renamed by the adapter' );

$bad = array( 'inputSchema' => array(), 'outputSchema' => array(), 'annotations' => array(), 'description' => array() );
foreach ( $o as $name => $tool ) {
	foreach ( array_keys( $bad ) as $part ) {
		if ( snt_test_canon( $tool->$part ?? null ) !== snt_test_canon( $a[ $name ]->$part ?? null ) ) {
			$bad[ $part ][] = $name;
		}
	}
}
ok( array() === $bad['inputSchema'], 'every input schema is equal, objects kept objects: ' . implode( ',', $bad['inputSchema'] ) );
ok( false !== strpos( snt_test_canon( $o['signal-noise__get-health-scan']->inputSchema ?? null ), '"properties":{}' ), 'and the comparison can tell {} from []: a tool with no arguments says "properties":{} on the wire' );
ok( array() === $bad['outputSchema'], 'every output schema is equal: ' . implode( ',', $bad['outputSchema'] ) );
ok( array() === $bad['annotations'], 'every annotation set is equal (readOnlyHint on the read door): ' . implode( ',', $bad['annotations'] ) );
ok( array() === $bad['description'], 'every description is equal: ' . implode( ',', $bad['description'] ) );
ok( snt_test_canon( array_values( $a ) ) === snt_test_canon( array_values( $o ) ), 'the whole tool list is equal as JSON: the adapter adds and removes no key' );

$meta   = array( 'io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) array(), 'io.modelcontextprotocol/clientInfo' => array( 'name' => 't', 'version' => '0' ) );
$modern = array( 'mcp-protocol-version' => '2026-07-28', 'mcp-method' => 'tools/list' );
$ma     = snt_test_adapter( $server, 'POST', $rpc( 'tools/list', array( '_meta' => $meta ) ), $modern );
$mo     = snt_test_ours( $rpc( 'tools/list', array( '_meta' => $meta ) ), $modern );
ok( 200 === $ma[0] && 200 === $mo[0] && snt_test_canon( json_decode( $ma['raw'] )->result->tools ?? 1 ) === snt_test_canon( json_decode( $mo['raw'] )->result->tools ?? 2 ), 'on 2026-07-28, with no session, the tool list is equal too' );
ok( 'complete' === ( $ma[1]['result']['resultType'] ?? '' ) && 'complete' === ( $mo[1]['result']['resultType'] ?? '' ) && 'private' === ( $ma[1]['result']['cacheScope'] ?? '' ) && 'private' === ( $mo[1]['result']['cacheScope'] ?? '' ), 'both mark it resultType complete and cacheScope private' );

// One call, both doors, the same recorded ability output.
$call = static function ( $slug, $output ) use ( $server, $session, $rpc ) {
	$GLOBALS['__out'][ $slug ] = $output;
	$body                      = $rpc( 'tools/call', array( 'name' => sn_mcp_tool_name_from_slug( $slug ), 'arguments' => (object) array() ) );
	return array( snt_test_adapter( $server, 'POST', $body, $session ), snt_test_ours( $body ) );
};
$structured = static function ( array $answer ) {
	$raw = json_decode( $answer['raw'] );
	return isset( $raw->result->structuredContent ) ? json_encode( $raw->result->structuredContent ) : 'absent';
};

list( $ca, $co ) = $call( 'signal-noise/uptime-status', array( 'monitors' => array( array( 'name' => 'home', 'up' => true ) ), 'empty' => (object) array(), 'none' => array(), 'n' => 3, 'url' => 'https://x.test/a' ) );
ok( 200 === $ca[0] && 200 === $co[0] && false === $ca[1]['result']['isError'] && false === $co[1]['result']['isError'], 'a call answers 200 and isError false on both' );
ok( 'absent' !== $structured( $co ) && $structured( $ca ) === $structured( $co ), 'structuredContent is byte-equal for an object output, a nested empty object and a nested empty list included: ' . $structured( $ca ) );
ok( false !== strpos( $structured( $co ), '"empty":{}' ) && false !== strpos( $structured( $co ), '"none":[]' ), 'and the nested empty object stays {} beside the empty list []' );
ok( snt_test_canon( json_decode( $ca[1]['result']['content'][0]['text'] ) ) === snt_test_canon( json_decode( $co[1]['result']['content'][0]['text'] ) ), 'the text block decodes to the same value on both' );

// An output schema that is not a plain object is wrapped as {"result": ...} by our door.
list( $wa, $wo ) = $call( 'signal-noise/get-health-scan', array() );
ok( '{"result":{}}' === $structured( $wo ) && $structured( $wa ) === $structured( $wo ), 'a wrapped output whose value is an empty object is {"result":{}} on both' );
list( $na, $no ) = $call( 'signal-noise/get-health-scan', array( 'total' => 2 ) );
ok( '{"result":{"total":2}}' === $structured( $no ) && $structured( $na ) === $structured( $no ), 'and a wrapped output with a value is equal' );

foreach ( array( '2025-11-25', '2025-06-18', '2024-11-05' ) as $version ) {
	$init = $rpc( 'initialize', array( 'protocolVersion' => $version, 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 't', 'version' => '0' ) ) );
	$ia   = snt_test_adapter( $server, 'POST', $init );
	$io   = snt_test_ours( $init );
	ok( $version === ( $ia[1]['result']['protocolVersion'] ?? '' ) && $version === ( $io[1]['result']['protocolVersion'] ?? '' ), "initialize negotiates $version on both" );
}
ok( array() === ( $GLOBALS['__wrong'] ?? array() ), 'nothing was called incorrectly along the way: ' . implode( ' | ', $GLOBALS['__wrong'] ?? array() ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
