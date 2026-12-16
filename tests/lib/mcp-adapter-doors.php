<?php
/**
 * Both doors over the same real tools, for the on-adapter suites.
 *
 * NOT a suite. Requires tests/lib/mcp-adapter-boot.php first. It registers
 * every ability the plugin registers (the real arguments, real schemas), keeps
 * the read-door allowlist as core WP_Ability objects with a recorded test
 * callback in place of each execute callback, and builds, IN THIS PROCESS
 * ONLY, an adapter server from that allowlist: McpTool::fromArray fed by
 * sn_mcp_project_tool(), under our names, with a handler that calls our own
 * sn_mcp_call_tool(). No route is registered and no adapter singleton is
 * touched: the server is constructed with no transports.
 */

use WP\MCP\Core\McpServer;
use WP\MCP\Domain\Tools\McpTool;
use WP\MCP\Transport\Infrastructure\HttpRequestContext;
use WP\MCP\Transport\Infrastructure\HttpRequestHandler;

$GLOBALS['__ab']  = array();
$GLOBALS['__out'] = array(); // slug => what its execute callback returns.
function wp_register_ability( $slug, $args ) { $GLOBALS['__ab'][ $slug ] = $args; return true; }
function wp_has_ability_category() { return true; }
function wp_register_ability_category() { return true; }
function wp_get_ability( $slug ) { return $GLOBALS['__abilities'][ $slug ] ?? null; }

require_once __DIR__ . '/inc-population.php';
require_once __DIR__ . '/../../inc/mcp/mcp-capabilities.php';
require_once __DIR__ . '/../../inc/mcp/mcp-tools.php';
require_once __DIR__ . '/../../inc/mcp/mcp-resources.php';
require_once __DIR__ . '/../../inc/mcp/mcp-prompts.php';
require_once __DIR__ . '/../../inc/mcp/mcp-server.php';
require_once __DIR__ . '/../../inc/mcp/mcp-modern.php';
require_once __DIR__ . '/../../inc/mcp/mcp-endpoint.php';
require_once __DIR__ . '/../../inc/mcp/mcp-read-guard.php';

/** A core WP_Ability from one registration's real arguments; its execute callback answers the recorded output. */
function snt_test_ability( $slug, array $args ) {
	$r   = new ReflectionClass( 'WP_Ability' );
	$a   = $r->newInstanceWithoutConstructor();
	$set = array(
		'name'                => $slug,
		'label'               => (string) ( $args['label'] ?? '' ),
		'description'         => (string) ( $args['description'] ?? '' ),
		'input_schema'        => (array) ( $args['input_schema'] ?? array() ),
		'output_schema'       => (array) ( $args['output_schema'] ?? array() ),
		'meta'                => (array) ( $args['meta'] ?? array() ),
		'permission_callback' => static function () { return true; },
		'execute_callback'    => static function () use ( $slug ) { return $GLOBALS['__out'][ $slug ] ?? array( 'ok' => true ); },
	);
	foreach ( $set as $k => $v ) {
		$r->getProperty( $k )->setValue( $a, $v );
	}
	return $a;
}

/** Run every real registration (into $GLOBALS['__ab']); keep the read door's as core WP_Ability objects. */
function snt_test_register_read_door() {
	foreach ( snt_test_inc_files() as $file ) {
		if ( false !== strpos( (string) file_get_contents( $file ), 'wp_register_ability(' ) ) {
			require_once $file;
		}
	}
	foreach ( $GLOBALS['wp_filter']['wp_abilities_api_init']->callbacks ?? array() as $at_priority ) {
		foreach ( $at_priority as $hooked ) {
			try {
				call_user_func( $hooked['function'] );
			} catch ( Throwable $e ) {
				$GLOBALS['__skipped'][] = $e->getMessage(); // needs more of the plugin; the count pins catch a read-door one.
			}
		}
	}
	foreach ( sn_mcp_allowlist() as $slug ) {
		if ( is_array( $GLOBALS['__ab'][ $slug ] ?? null ) ) {
			$GLOBALS['__abilities'][ $slug ] = snt_test_ability( $slug, $GLOBALS['__ab'][ $slug ] );
		}
	}
}

/** One adapter tool per allowlisted ability: our projection, our name, our call path. */
function snt_test_adapter_tools() {
	$tools = array();
	foreach ( sn_mcp_allowlist() as $slug ) {
		$ability = sn_mcp_get_ability( $slug );
		if ( ! $ability ) {
			continue;
		}
		$name    = sn_mcp_tool_name_from_slug( $slug );
		$tools[] = McpTool::fromArray(
			sn_mcp_project_tool( $ability ) + array(
				'permission' => 'sn_mcp_permission',
				'handler'    => static function ( $args ) use ( $name ) {
					$call = sn_mcp_call_tool( $name, $args );
					if ( isset( $call['error'] ) ) {
						return new WP_Error( 'sn_mcp_protocol_error', $call['error']['message'], array( 'code' => $call['error']['code'] ) );
					}
					// (array): the adapter wraps any non-array return as {"result": ...}.
					return empty( $call['result']['isError'] ) ? (array) $call['result']['structuredContent'] : new WP_Error( 'sn_mcp_tool_error', $call['result']['content'][0]['text'] );
				},
			)
		);
	}
	return $tools;
}

/** The adapter server, built here and registered nowhere. */
function snt_test_adapter_server( array $tools ) {
	return new McpServer( 'sn-parity', 'sn-parity/v1', 'mcp', 'S&N parity', 'Test process only.', '0', array(), null, null, $tools, array(), array(), 'sn_mcp_read_permission' );
}

/** A real WP_REST_Request for either door. */
function snt_test_request( $method, $body = null, array $headers = array() ) {
	$request = new WP_REST_Request( $method, '/x' );
	$request->set_headers( $headers + array( 'content-type' => 'application/json' ) );
	if ( null !== $body ) {
		$request->set_body( is_string( $body ) ? $body : (string) json_encode( $body ) );
	}
	return $request;
}

/** Through the adapter's real request handler: [ HTTP status, body as decoded JSON, headers ]. */
function snt_test_adapter( McpServer $server, $method, $body = null, array $headers = array() ) {
	$handler  = new HttpRequestHandler( $server->create_transport_context() );
	$response = $handler->handle_request( new HttpRequestContext( snt_test_request( $method, $body, $headers ) ) );
	return array( $response->get_status(), json_decode( (string) json_encode( $response->get_data() ), true ), $response->get_headers(), 'raw' => (string) json_encode( $response->get_data() ) );
}

/** Through our read door's real callback: the same triple. */
function snt_test_ours( $body, array $headers = array() ) {
	$response = sn_mcp_rest_callback( snt_test_request( 'POST', $body, $headers ) );
	return array( $response->get_status(), json_decode( (string) json_encode( $response->get_data() ), true ), $response->get_headers(), 'raw' => (string) json_encode( $response->get_data() ) );
}

/** initialize on the adapter and return the session headers a legacy call needs. */
function snt_test_adapter_session( McpServer $server, $version = '2025-11-25' ) {
	$init = snt_test_adapter( $server, 'POST', array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => $version, 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 't', 'version' => '0' ) ) ) );
	return array( 'mcp-session-id' => (string) ( $init[2]['Mcp-Session-Id'] ?? '' ), 'mcp-protocol-version' => (string) ( $init[1]['result']['protocolVersion'] ?? '' ) );
}
