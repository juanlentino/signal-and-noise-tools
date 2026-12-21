<?php
/**
 * Tests: where the official MCP Adapter (0.7.4) and our read door DIFFER.
 *
 * The other half of tests/mcp-adapter-parity-on-adapter.php. Each difference
 * is one assertion that pins what BOTH doors answer today, and its message
 * says whether it blocks moving a live door onto the adapter. When the
 * adapter changes one of them upstream, that assertion goes red: that is the
 * signal to reopen the watch mcp_adapter_read_door, not a failure to patch.
 *
 * Every expectation was read off the two doors, then checked against the
 * adapter's source at the pinned tag. Nothing here registers a route or a
 * server on any site.
 *
 * Run: SNT_WP_HTML_API=<dir>/wp-includes/html-api SNT_MCP_ADAPTER=<dir>/mcp-adapter php tests/mcp-adapter-differences-on-adapter.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/mcp-adapter-boot.php';
require __DIR__ . '/lib/mcp-adapter-doors.php';

echo "MCP Adapter 0.7.4 against our read door: the named differences\n\n";

snt_test_register_read_door();
$server  = snt_test_adapter_server( snt_test_adapter_tools() );
$session = snt_test_adapter_session( $server );
$rpc     = static function ( $method, $params = null ) {
	return array( 'jsonrpc' => '2.0', 'id' => 7, 'method' => $method ) + ( null === $params ? array() : array( 'params' => $params ) );
};
$both    = static function ( $body, array $headers = array() ) use ( $server, $session ) {
	return array( snt_test_adapter( $server, 'POST', $body, $headers + $session ), snt_test_ours( $body, $headers ) );
};
$err     = static function ( array $answer ) { return $answer[1]['error'] ?? array( 'code' => null, 'message' => '' ); };
$tool    = static function ( $name, $arguments ) use ( $rpc ) { return $rpc( 'tools/call', array( 'name' => $name, 'arguments' => $arguments ) ); };
$meta    = array( 'io.modelcontextprotocol/protocolVersion' => '2026-07-28', 'io.modelcontextprotocol/clientCapabilities' => (object) array(), 'io.modelcontextprotocol/clientInfo' => array( 'name' => 't', 'version' => '0' ) );
$modern  = static function ( $method, array $params = array(), $name = null ) use ( $server, $rpc, $meta ) {
	$headers = array( 'mcp-protocol-version' => '2026-07-28', 'mcp-method' => $method ) + ( null === $name ? array() : array( 'mcp-name' => $name ) );
	$body    = $rpc( $method, $params + array( '_meta' => $meta ) );
	return array( snt_test_adapter( $server, 'POST', $body, $headers ), snt_test_ours( $body, $headers ) );
};

// 1. Sessions. HttpRequestHandler.php: a legacy request other than initialize needs Mcp-Session-Id.
$a = snt_test_adapter( $server, 'POST', $rpc( 'tools/list' ) );
$o = snt_test_ours( $rpc( 'tools/list' ) );
ok( 400 === $a[0] && -32600 === $err( $a )['code'] && false !== strpos( $err( $a )['message'], 'Missing Mcp-Session-Id header' ) && 200 === $o[0] && isset( $o[1]['result']['tools'] ), 'SESSIONS (blocks a live move): a legacy tools/list with no initialize is 400 -32600 on the adapter and a 200 tool list on ours, so every caller that does not hold a session breaks' );
ok( '' !== $session['mcp-session-id'] && ! isset( snt_test_ours( $rpc( 'initialize', array( 'protocolVersion' => '2025-11-25' ) ) )[2]['Mcp-Session-Id'] ), 'SESSIONS: initialize hands back an Mcp-Session-Id on the adapter (stored in user meta) and none on ours, which keeps no state' );

// 2. Invalid input. Our door answers a protocol error; a tool handler on the adapter cannot.
list( $a, $o ) = $both( $tool( 'signal-noise__uptime-status', array( 'force_refresh' => 'banana' ) ) );
ok( -32602 === $err( $o )['code'] && 0 === strpos( $err( $o )['message'], 'Invalid arguments: ' ) && ! isset( $o[1]['result'] ), 'INVALID INPUT: ours answers JSON-RPC -32602 "Invalid arguments: ..." and no result' );
ok( 200 === $a[0] && ! isset( $a[1]['error'] ) && true === ( $a[1]['result']['isError'] ?? null ) && $err( $o )['message'] === ( $a[1]['result']['content'][0]['text'] ?? '' ), 'NO PROTOCOL ERROR FROM A HANDLER (blocks a live move of the write door): the same refusal, returned by the handler as a WP_Error carrying code -32602, comes back as an isError RESULT (ToolsHandler.php:245), so a client that tells a bad request from a failed run by the error code no longer can' );
list( $a, $o ) = $both( $tool( 'signal-noise__uptime-status', 'not-an-object' ) );
ok( 200 === $a[0] && -32602 === $err( $a )['code'] && 0 === strpos( $err( $a )['message'], 'Invalid params' ) && -32602 === $err( $o )['code'] && 'Invalid arguments: arguments must be an object.' === $err( $o )['message'] && ! isset( $o[1]['result'] ), 'ARGUMENTS NOT AN OBJECT (does not block): both refuse with -32602 and no result. The adapter refuses the request itself with "Invalid params" before any handler runs; ours answers "Invalid arguments: arguments must be an object." For a string, only the wording differs' );
foreach ( array( 'null' => null, 'an empty list' => array() ) as $sn_label => $sn_value ) {
	list( $a, $o ) = $both( $tool( 'signal-noise__uptime-status', $sn_value ) );
	ok( -32602 === $err( $a )['code'] && 0 === strpos( $err( $a )['message'], 'Invalid params' ) && ! isset( $o[1]['error'] ) && isset( $o[1]['result'] ), 'ARGUMENTS ' . strtoupper( $sn_label ) . ' (does not block): the adapter refuses with -32602 "Invalid params"; ours reads it as no arguments and runs the call' );
}

// 3. Unknown tool.
list( $a, $o ) = $both( $tool( 'signal-noise__nope', (object) array() ) );
ok( 200 === $a[0] && 200 === $o[0] && -32602 === $err( $a )['code'] && -32602 === $err( $o )['code'] && 'Tool not found: signal-noise__nope' === $err( $a )['message'] && 'Unknown tool: signal-noise__nope' === $err( $o )['message'], 'UNKNOWN TOOL (does not block): both answer -32602 at HTTP 200 on the legacy path; only the sentence differs, "Tool not found" against "Unknown tool" (McpErrorFactory.php:188-191)' );
list( $a, $o ) = $modern( 'tools/call', array( 'name' => 'signal-noise__nope', 'arguments' => (object) array() ), 'signal-noise__nope' );
ok( 400 === $a[0] && 200 === $o[0] && -32602 === $err( $a )['code'] && -32602 === $err( $o )['code'], 'UNKNOWN TOOL ON 2026-07-28 (does not block): the same -32602, at HTTP 400 on the adapter and HTTP 200 on ours' );

// 4. Versions. McpVersionNegotiator leaves 2025-03-26 out on purpose (it carries batches).
$init          = $rpc( 'initialize', array( 'protocolVersion' => '2025-03-26', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 't', 'version' => '0' ) ) );
list( $a, $o ) = array( snt_test_adapter( $server, 'POST', $init ), snt_test_ours( $init ) );
ok( '2025-11-25' === ( $a[1]['result']['protocolVersion'] ?? '' ) && '2025-03-26' === ( $o[1]['result']['protocolVersion'] ?? '' ), '2025-03-26 (does not block unless a client insists on it): the adapter does not negotiate it and counter-proposes 2025-11-25; ours echoes 2025-03-26' );

// 5. Batches. JsonRpcRequestDecoder.php:46.
$batch         = (string) json_encode( array( $rpc( 'ping' ), $rpc( 'ping' ) ) );
list( $a, $o ) = $both( $batch );
ok( 400 === $a[0] && 200 === $o[0] && -32600 === $err( $a )['code'] && -32600 === $err( $o )['code'] && false !== strpos( $err( $a )['message'], 'batches are not supported' ), 'BATCH (does not block): neither door serves a batch and both say -32600; the adapter at HTTP 400 with a sentence, ours at HTTP 200' );

// 6. Notifications.
$note = array( 'jsonrpc' => '2.0', 'method' => 'notifications/initialized' );
$a    = snt_test_adapter( $server, 'POST', $note, $session );
$bare = snt_test_adapter( $server, 'POST', $note );
$o    = snt_test_ours( $note );
ok( 202 === $a[0] && null === $a[1] && 202 === $o[0] && null === $o[1] && 400 === $bare[0] && null === $bare[1], 'NOTIFICATION (a consequence of sessions): 202 with no body on both when the adapter has a session; without one the adapter answers 400 with no body where ours still answers 202' );

// 7. GET and DELETE.
$get    = snt_test_adapter( $server, 'GET' );
$mine   = sn_mcp_method_not_allowed();
$nosess = snt_test_adapter( $server, 'DELETE' );
ok( 405 === $get[0] && null === $get[1] && ! isset( $get[2]['Allow'] ) && 405 === $mine->get_status() && 'POST' === $mine->get_headers()['Allow'] && 'sn_mcp_method_not_allowed' === $mine->get_data()['code'], 'GET (does not block): 405 on both; the adapter with no body and no Allow header, ours with Allow: POST and a body that says why' );
$scratch = snt_test_adapter_session( $server );
$gone    = snt_test_adapter( $server, 'DELETE', null, $scratch );
$after   = snt_test_adapter( $server, 'POST', $rpc( 'tools/list' ), $scratch );
ok( 200 === $gone[0] && 404 === $after[0] && -32005 === $err( $after )['code'] && 400 === $nosess[0], 'DELETE (a consequence of sessions): the adapter ends the session (200, then 404 -32005 for that session) and answers 400 with no session; ours answers 405 to every DELETE' );

// 8. Cache hints on 2026-07-28. McpWireOrchestrator.php:554-555.
list( $a, $o ) = $modern( 'tools/list' );
ok( 0 === ( $a[1]['result']['ttlMs'] ?? null ) && 3600000 === ( $o[1]['result']['ttlMs'] ?? null ), 'ttlMs (does not block; costs a list per use): the adapter tells a 2026-07-28 client never to reuse the tool list (0), ours allows an hour (3600000)' );

// 9. The text block. Ours passes JSON_UNESCAPED_SLASHES, the adapter does not (ToolsHandler.php:371).
$GLOBALS['__out']['signal-noise/uptime-status'] = array( 'url' => 'https://x.test/a/b' );
list( $a, $o )                                  = $both( $tool( 'signal-noise__uptime-status', (object) array() ) );
$ta                                             = (string) ( $a[1]['result']['content'][0]['text'] ?? '' );
$to                                             = (string) ( $o[1]['result']['content'][0]['text'] ?? '' );
ok( false !== strpos( $ta, 'https:\/\/x.test\/a\/b' ) && false !== strpos( $to, 'https://x.test/a/b' ) && $ta !== $to && json_decode( $ta ) == json_decode( $to ), 'TEXT BLOCK ESCAPING (does not block): the adapter writes every slash as \/ in the text block and ours does not; both decode to the same value' );

// 10. An empty object. McpTool.php:309 wraps a non-array return; an empty array encodes as [].
$GLOBALS['__out']['signal-noise/uptime-status'] = array();
list( $a, $o )                                  = $both( $tool( 'signal-noise__uptime-status', (object) array() ) );
$ra                                             = json_decode( $a['raw'] )->result;
$ro                                             = json_decode( $o['raw'] )->result;
ok( '{}' === json_encode( $ro->structuredContent ) && ! property_exists( $ra, 'structuredContent' ) && '[]' === $ra->content[0]->text, 'EMPTY OBJECT (blocks a live move): a tool whose whole output is an empty object answers structuredContent {} on ours; a custom adapter tool answers no structuredContent at all, and "[]" as its text' );
list( $a, $o ) = $modern( 'tools/call', array( 'name' => 'signal-noise__uptime-status', 'arguments' => (object) array() ), 'signal-noise__uptime-status' );
ok( '[]' === json_encode( json_decode( $a['raw'] )->result->structuredContent ?? null ) && '{}' === json_encode( json_decode( $o['raw'] )->result->structuredContent ?? null ), 'EMPTY OBJECT ON 2026-07-28 (blocks): there the adapter answers structuredContent [], a JSON list where the protocol asks for an object; ours answers {}' );

// 11. The other way to build the server: McpTool::fromAbility(), what the default server does.
$backed        = WP\MCP\Domain\Tools\McpTool::fromAbility( wp_get_ability( 'signal-noise/uptime-status' ) );
$named         = is_wp_error( $backed ) ? '' : $backed->get_name();
$other         = snt_test_adapter_server( is_wp_error( $backed ) ? array() : array( $backed ) );
$a             = snt_test_adapter( $other, 'POST', $tool( $named, (object) array() ), snt_test_adapter_session( $other ) );
ok( 'signal-noise-uptime-status' === $named && 'signal-noise__uptime-status' === sn_mcp_tool_name_from_slug( 'signal-noise/uptime-status' ), 'ABILITY-BACKED TOOL NAMES (blocks a live move by that path): registered from the ability itself, the tool is named signal-noise-uptime-status, not our signal-noise__uptime-status, so every client configuration and allow rule would see new names' );
ok( 200 === $a[0] && ! property_exists( json_decode( $a['raw'] )->result, 'structuredContent' ) && '[]' === ( $a[1]['result']['content'][0]['text'] ?? '' ), 'EMPTY OBJECT, ABILITY-BACKED (blocks): the same loss on that path, so it is the adapter\'s behavior and not our handler\'s: no structuredContent, "[]" as text' );

// 12. HTTP status for a protocol error, and what the door says about caching.
list( $a, $o )   = $both( $rpc( 'nope/nope' ) );
list( $pa, $po ) = $both( '{nope' );
ok( 404 === $a[0] && 200 === $o[0] && -32601 === $err( $a )['code'] && -32601 === $err( $o )['code'] && 400 === $pa[0] && 200 === $po[0] && -32700 === $err( $pa )['code'] && -32700 === $err( $po )['code'], 'HTTP STATUS (does not block): the same JSON-RPC codes for an unknown method (-32601) and a parse error (-32700); the adapter maps them to 404 and 400, ours answers both at 200 on the legacy path' );
ok( 'no-store' === ( $o[2]['Cache-Control'] ?? '' ) && ! isset( $a[2]['Cache-Control'] ), 'CACHE-CONTROL (does not block: core sends its own no-cache headers on a signed-in REST answer): ours adds Cache-Control: no-store to every answer, the adapter request handler sets no cache header' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
