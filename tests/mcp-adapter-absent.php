<?php
/**
 * Tests: the plugin builds NOTHING on the official MCP Adapter.
 *
 * The adapter parity suites (tests/mcp-adapter-*-on-adapter.php) build an
 * adapter server inside a test process. This suite is the other side of that
 * line: production code registers no server with the adapter, hooks nothing
 * on its init action, and adds no route for it. The MCP doors stay the three
 * this plugin already serves, and none of them is public.
 *
 * It runs with no adapter on disk, the way the live site runs today. Every
 * production file is read; the MCP layer is then loaded for real with hooks
 * and routes recorded.
 *
 * Run: php tests/mcp-adapter-absent.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

echo "No adapter server, hook or route in production code\n\n";

// ── 1. The source. Everything the plugin ships as PHP, tests and tools aside.
$root  = dirname( __DIR__ );
$files = array( $root . '/signal-and-noise-tools.php' );
foreach ( array( 'inc', 'apps' ) as $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$dir", FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		if ( 'php' === $f->getExtension() ) {
			$files[] = $f->getPathname();
		}
	}
}
// What building on the adapter would take. Each is absent from every production file.
$needles = array(
	'create_server'    => 'McpAdapter::create_server(), the call that registers a server',
	'mcp_adapter_init' => 'the action servers are registered on',
	'McpServer'        => 'the server class',
	'McpTool'          => 'the custom tool class',
);
$hits = array_fill_keys( array_keys( $needles ), array() );
$uses = array();
foreach ( $files as $file ) {
	$src = (string) file_get_contents( $file );
	foreach ( $needles as $needle => $what ) {
		if ( false !== strpos( $src, $needle ) ) {
			$hits[ $needle ][] = substr( $file, strlen( $root ) + 1 );
		}
	}
	// Every adapter class production code names at all, in code or in a comment.
	if ( preg_match_all( '#WP\\\\+MCP\\\\+([A-Za-z\\\\]+)#', $src, $m ) ) {
		foreach ( $m[1] as $class ) {
			$uses[ str_replace( '\\\\', '\\', $class ) ] = true;
		}
	}
}
ok( count( $files ) > 500, 'the scan read the plugin, not an empty folder: ' . count( $files ) . ' PHP files' );
foreach ( $needles as $needle => $what ) {
	ok( array() === $hits[ $needle ], "no production file names $needle ($what): " . implode( ',', $hits[ $needle ] ) );
}
ksort( $uses );
ok( array( 'Abilities\\McpAbilityExposure', 'Core\\McpAdapter' ) === array_keys( $uses ), 'the only adapter classes production code names are McpAdapter (is it there, which version) and McpAbilityExposure (the card\'s read-only count): ' . implode( ', ', array_keys( $uses ) ) );

// ── 2. The MCP layer, loaded for real with no adapter class, hooks and routes recorded.
$GLOBALS['__hooks']  = array();
$GLOBALS['__routes'] = array();
function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['__hooks'][ $tag ][] = $cb; return true; }
function add_filter( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['__hooks'][ $tag ][] = $cb; return true; }
function apply_filters( $tag, $v ) { return $v; }
function register_rest_route( $ns, $route, $args = array() ) { $GLOBALS['__routes'][] = $ns . $route . ' ' . ( $args['methods'] ?? '' ); return true; }
function __( $s, $d = null ) { return $s; }
function get_option( $k, $d = false ) { return $d; }
function current_user_can( $c ) { return false; }
foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800 ) as $k => $v ) {
	define( $k, $v );
}

foreach ( glob( $root . '/inc/mcp/*.php' ) as $file ) {
	require_once $file;
}
require_once $root . '/inc/admin-forms/mcp-adapter-offered.php';

ok( ! class_exists( 'WP\\MCP\\Core\\McpAdapter', false ) && ! class_exists( 'WP\\MCP\\Core\\McpServer', false ), 'sanity: no adapter class is loaded in this process' );
$adapter_hooks = array_values( array_filter( array_keys( $GLOBALS['__hooks'] ), static function ( $tag ) { return false !== strpos( $tag, 'mcp_adapter' ); } ) );
ok( ! isset( $GLOBALS['__hooks']['mcp_adapter_init'] ), 'nothing is hooked on mcp_adapter_init: no server would be registered were the adapter installed tomorrow' );
ok( array( 'mcp_adapter_default_transport_permission_user_capability' ) === $adapter_hooks && array( 'sn_mcp_adapter_transport_floor' ) === $GLOBALS['__hooks'][ $adapter_hooks[0] ?? '' ], 'the one adapter hook is the floor that raises its default transport to manage_options: it narrows, it never opens' );

foreach ( $GLOBALS['__hooks']['rest_api_init'] ?? array() as $cb ) {
	if ( is_callable( $cb ) ) {
		$cb();
	}
}
sort( $GLOBALS['__routes'] );
$expected = array(
	'signal-noise/v1/mcp GET, DELETE',
	'signal-noise/v1/mcp POST',
	'signal-noise/v1/mcp-rw GET, DELETE',
	'signal-noise/v1/mcp-rw POST',
);
$mcp_routes = array_values( array_filter( $GLOBALS['__routes'], static function ( $r ) { return 0 === strpos( $r, 'signal-noise/v1/mcp' ); } ) );
ok( $expected === $mcp_routes, 'the MCP routes are the read and write doors and their 405 twins, nothing else: ' . implode( ' | ', $mcp_routes ) );
ok( array() === array_filter( $GLOBALS['__routes'], static function ( $r ) { return false !== strpos( $r, 'adapter' ) || 0 === strpos( $r, 'mcp/' ) || 0 === strpos( $r, 'mcp-adapter' ); } ), 'no route sits in an adapter namespace' );
$offered = (string) file_get_contents( $root . '/inc/admin-forms/mcp-adapter-offered.php' );
ok( 0 === preg_match( '#\b(add_action|add_filter|register_rest_route|update_option|add_option)\s*\(#', $offered ), 'the card\'s counter hooks nothing, registers nothing and saves nothing: it only reads' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
