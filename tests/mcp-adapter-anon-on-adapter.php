<?php
/**
 * Tests: who the official MCP Adapter (0.7.4) lets in, beside our read door.
 *
 * An adapter server built in this process with OUR permission callback
 * (sn_mcp_read_permission) is asked the questions a live move would have to
 * answer the same way: what does a request with no user get, what does the
 * kill switch answer, and does every way in ask the callback at all. The
 * refusal itself is core's: WP_REST_Server::respond_to_request() is run for
 * real, with the route handler each door would register.
 *
 * Nothing here registers a route or a server on any site.
 *
 * Run: SNT_WP_HTML_API=<dir>/wp-includes/html-api SNT_MCP_ADAPTER=<dir>/mcp-adapter php tests/mcp-adapter-anon-on-adapter.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/mcp-adapter-boot.php';
require __DIR__ . '/lib/mcp-adapter-doors.php';

use WP\MCP\Transport\HttpTransport;

echo "MCP Adapter 0.7.4: who gets in, beside our read door\n\n";

function wp_cache_supports( $feature ) { return false; }

snt_test_register_read_door();
$tools     = snt_test_adapter_tools();
$server    = snt_test_adapter_server( $tools );
$transport = new HttpTransport( $server->create_transport_context() ); // hooks rest_api_init in THIS process; it never fires here.
$core      = new SNT_Test_Rest_Server();
$as        = static function ( $user, array $caps, $door_on ) {
	$GLOBALS['__user']    = $user;
	$GLOBALS['__caps']    = $caps;
	$GLOBALS['__options'] = array( SN_MCP_READ_ENABLED_OPTION => $door_on );
};
// What core puts on the wire for a route whose permission callback is $permission: [ status, code, message ], or 'ran'.
$answer    = static function ( $permission ) use ( $core ) {
	$r = $core->answer( snt_test_request( 'POST', '{}' ), $permission, static function () { return 'ran'; } );
	$d = $r->get_data();
	return is_array( $d ) ? array( $r->get_status(), $d['code'] ?? '', $d['message'] ?? '' ) : $d;
};
$theirs    = array( $transport, 'check_permission' );
$admin     = array( 'manage_options' => true, 'read' => true );

// 1. No user. Core turns a false from either callback into the same refusal.
$as( 0, array(), true );
ok( false === $transport->check_permission( snt_test_request( 'POST', '{}' ) ) && false === sn_mcp_read_permission(), 'no user: both permission callbacks answer false' );
ok( array( 401, 'rest_forbidden', 'Sorry, you are not allowed to do that.' ) === $answer( $theirs ) && $answer( $theirs ) === $answer( 'sn_mcp_read_permission' ), 'NO USER (equal): core answers 401 rest_forbidden for the adapter route and for ours, and neither handler runs' );
$init = snt_test_adapter( $server, 'POST', array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-11-25', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 't', 'version' => '0' ) ) ) );
ok( 401 === $init[0] && -32010 === ( $init[1]['error']['code'] ?? 0 ) && ! isset( $init[2]['Mcp-Session-Id'] ), 'NO USER, BEHIND THE GATE: were the permission check ever skipped, the request handler still refuses to open a session for user 0 (401, -32010)' );

// 2. A signed-in user who is not an administrator.
$as( 5, array( 'read' => true ), true );
ok( array( 403, 'rest_forbidden', 'Sorry, you are not allowed to do that.' ) === $answer( $theirs ) && $answer( $theirs ) === $answer( 'sn_mcp_read_permission' ), 'SIGNED IN, NOT AN ADMINISTRATOR (equal): 403 rest_forbidden on both' );
$as( 1, $admin, true );
ok( 'ran' === $answer( $theirs ) && 'ran' === $answer( 'sn_mcp_read_permission' ), 'AN ADMINISTRATOR (equal): both let the request through to its handler' );

// 3. The kill switch. Ours names itself; the adapter flattens the WP_Error to false (HttpTransport.php:91-102).
$as( 1, $admin, false );
$mine = $answer( 'sn_mcp_read_permission' );
ok( array( 403, 'sn_mcp_read_disabled', 'The MCP read door is currently disabled.' ) === $mine, 'KILL SWITCH, ours: an administrator is told 403 sn_mcp_read_disabled, the door naming why it is closed' );
ok( array( 403, 'rest_forbidden', 'Sorry, you are not allowed to do that.' ) === $answer( $theirs ), 'KILL SWITCH FLATTENED (blocks a live move of the write door, whose guard codes are its contract): the adapter turns our WP_Error into a bare false, so the same administrator is told 403 rest_forbidden, the answer anyone refused gets; the code and the sentence are gone' );
$anon = array( 401, 'rest_forbidden', 'Sorry, you are not allowed to do that.' );
$as( 0, array(), true );
$anon_open = $answer( 'sn_mcp_read_permission' );
$as( 0, array(), false );
ok( $anon === $anon_open && $anon_open === $answer( 'sn_mcp_read_permission' ) && $anon === $answer( $theirs ), 'KILL SWITCH, NO USER (equal): ours answers 401 rest_forbidden with the switch on, the same status, code and message as with it off, and the same as the adapter' );
$as( 5, array( 'read' => true ), true );
$sub_open = $answer( 'sn_mcp_read_permission' );
$as( 5, array( 'read' => true ), false );
ok( array( 403, 'rest_forbidden', 'Sorry, you are not allowed to do that.' ) === $sub_open && $sub_open === $answer( 'sn_mcp_read_permission' ), 'KILL SWITCH, SIGNED IN BELOW THE FLOOR (equal): 403 rest_forbidden with the switch on or off' );
require_once __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
$rw = static function ( $user, array $caps, $door_on ) use ( $answer ) {
	$GLOBALS['__user']    = $user;
	$GLOBALS['__caps']    = $caps;
	$GLOBALS['__options'] = array( 'sn_mcp_rw_enabled' => $door_on );
	return $answer( 'sn_mcp_rw_permission' );
};
ok( $anon === $rw( 0, array(), true ) && $anon === $rw( 0, array(), false ), 'WRITE DOOR, NO USER (equal): 401 rest_forbidden with the write switch on or off' );
ok( $sub_open === $rw( 5, array( 'read' => true ), true ) && $sub_open === $rw( 5, array( 'read' => true ), false ), 'WRITE DOOR, SIGNED IN BELOW THE FLOOR (equal): 403 rest_forbidden with the write switch on or off' );
ok( array( 403, 'sn_mcp_rw_rw_disabled', 'The MCP write door is currently disabled.' ) === $rw( 1, $admin, false ), 'WRITE DOOR, an administrator, switch on: 403 sn_mcp_rw_rw_disabled, the door naming why it is closed' );
$as( 0, array(), false );
ok( 'ran' !== $answer( $theirs ), 'the flattening still fails CLOSED: a closed door is never opened by it' );

// 4. The adapter's own default, with no callback: the capability filter this plugin already hooks.
$plain = new HttpTransport( ( new WP\MCP\Core\McpServer( 'sn-plain', 'sn-plain/v1', 'mcp', 'S&N plain', 'Test process only.', '0', array(), null, null, $tools ) )->create_transport_context() );
$as( 5, array( 'read' => true ), true );
$sub = $plain->check_permission( snt_test_request( 'POST', '{}' ) );
$as( 1, $admin, true );
ok( false === $sub && true === $plain->check_permission( snt_test_request( 'POST', '{}' ) ), 'DEFAULT SERVER FLOOR: with no callback the adapter asks for the "read" capability; our filter on mcp_adapter_default_transport_permission_user_capability raises it to manage_options, so a subscriber is refused and an administrator is not' );

// 5. STDIO (wp mcp-adapter serve). StdioServerBridge.php:159 hands the message straight to the orchestrator.
$as( 0, array(), false ); // no user, and the read door switched OFF.
$bridge = new WP\MCP\Cli\StdioServerBridge( $server );
$say    = new ReflectionMethod( $bridge, 'handle_request' );
$stdio  = static function ( array $message ) use ( $bridge, $say ) { return json_decode( (string) $say->invoke( $bridge, (string) json_encode( $message ) ), true ); };
$stdio( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-11-25', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 't', 'version' => '0' ) ) ) );
$listed = $stdio( array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/list' ) );
ok( count( $tools ) === count( $listed['result']['tools'] ?? array() ), 'STDIO ASKS NO TRANSPORT PERMISSION (a named finding; it needs a shell on the server, so it is not a public way in): with no user and the read door switched off, the WP-CLI bridge lists all ' . count( $tools ) . ' tools. Neither our callback nor the kill switch is consulted' );
$called = $stdio( array( 'jsonrpc' => '2.0', 'id' => 3, 'method' => 'tools/call', 'params' => array( 'name' => 'signal-noise__uptime-status', 'arguments' => (object) array() ) ) );
ok( true === ( $called['result']['isError'] ?? null ) && 'Permission denied' === ( $called['result']['content'][0]['text'] ?? '' ), 'STDIO, the one gate left: each tool\'s own permission still runs, so user 0 lists the tools and can call none' );
$source = snt_test_mcp_adapter_source( 'includes/Cli/StdioServerBridge.php' ) . snt_test_mcp_adapter_source( 'includes/Cli/McpCommand.php' );
ok( false === strpos( $source, 'check_permission' ) && false === strpos( $source, 'transport_permission_callback' ) && false !== strpos( $source, "'mcp_adapter_enable_stdio_transport'" ), 'and the source agrees: includes/Cli/ never names the transport permission callback; its only switch is the mcp_adapter_enable_stdio_transport filter' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
