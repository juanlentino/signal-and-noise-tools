<?php
/**
 * The official MCP Adapter, loaded into a TEST PROCESS and nowhere else.
 *
 * NOT a suite (tests/run.sh sweeps tests/*.php only). The on-adapter suites
 * require this file. It loads core's real REST request, response and server
 * classes, core's real WP_Ability, and the adapter's own classes at the
 * version tools/fetch-mcp-adapter-test.sh pins. A stub of the adapter would
 * prove nothing, so there is none: when it is not on disk the suite FAILS
 * with a summary line tests/run.sh counts. It never skips.
 *
 * The adapter is found at SNT_MCP_ADAPTER=<dir>/mcp-adapter. Its plugin file,
 * Plugin.php and Autoloader.php are never required: they hook WordPress and
 * start the default server. Classes load through the two PSR-4 prefixes
 * below, so nothing the adapter ships runs until a suite calls it.
 */

require_once __DIR__ . '/wp-html-api.php';

/** The pinned adapter's directory, or a counted failure. */
function snt_test_mcp_adapter_dir() {
	$dir = rtrim( (string) getenv( 'SNT_MCP_ADAPTER' ), '/' );
	if ( '' === $dir || ! is_file( $dir . '/includes/Core/McpServer.php' ) || ! is_dir( $dir . '/vendor/wordpress/php-mcp-schema/src' ) ) {
		echo "FAIL: the MCP Adapter is missing. Fetch it with: bash tools/fetch-mcp-adapter-test.sh <dir>, then SNT_MCP_ADAPTER=<dir>/mcp-adapter\n\nResult: 0 passed, 1 failed.\n";
		exit( 1 );
	}
	return $dir;
}

/** One file of the pinned adapter, as text, for the pins that read its source. */
function snt_test_mcp_adapter_source( $rel ) {
	return (string) file_get_contents( snt_test_mcp_adapter_dir() . '/' . $rel );
}

$GLOBALS['__user']    = 1;       // 0 is an anonymous request.
$GLOBALS['__caps']    = array( 'manage_options' => true );
$GLOBALS['__options'] = array();
$GLOBALS['__umeta']   = array();

function __( $s, $d = null ) { return $s; }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function esc_html__( $s, $d = null ) { return $s; }
function esc_html( $s ) { return (string) $s; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_is_numeric_array( $d ) { return is_array( $d ) && 0 === count( array_filter( array_keys( $d ), 'is_string' ) ); }
function _doing_it_wrong( $fn, $msg, $ver ) { $GLOBALS['__wrong'][] = "$fn: $msg"; }
function wp_json_encode( $d, $f = 0, $depth = 512 ) { return json_encode( $d, $f, $depth ); }
function absint( $n ) { return abs( (int) $n ); }
function sanitize_text_field( $v ) { return trim( (string) $v ); }
function get_current_user_id() { return (int) $GLOBALS['__user']; }
function is_user_logged_in() { return $GLOBALS['__user'] > 0; }
function current_user_can( $cap ) { return $GLOBALS['__user'] > 0 && ! empty( $GLOBALS['__caps'][ $cap ] ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $k ] : $d; }
function get_current_blog_id() { return 1; }
function is_multisite() { return false; }
function wp_generate_uuid4() { return sprintf( '%08x-0000-4000-8000-%012x', ++$GLOBALS['__uuid'], 1 ); }
function get_user_meta( $u, $k, $single = false ) { return $GLOBALS['__umeta'][ $u ][ $k ] ?? ''; }
function update_user_meta( $u, $k, $v, $prev = '' ) { $GLOBALS['__umeta'][ $u ][ $k ] = $v; return true; }
function delete_user_meta( $u, $k ) { unset( $GLOBALS['__umeta'][ $u ][ $k ] ); return true; }
function maybe_serialize( $d ) { return is_array( $d ) || is_object( $d ) ? serialize( $d ) : $d; }
function get_user_by( $f, $v ) { return (object) array( 'ID' => (int) $v ); }
function delete_metadata( $t, $u, $k ) { unset( $GLOBALS['__umeta'][ $u ][ $k ] ); return true; }
function wp_cache_delete( $k, $g = '' ) { return true; }
function wp_cache_set_users_last_changed() {}
$GLOBALS['__uuid'] = 0;
foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400 ) as $snt_k => $snt_v ) {
	defined( $snt_k ) || define( $snt_k, $snt_v );
}

snt_test_mcp_adapter_dir(); // fail here, by name, before anything else can
$snt_core = dirname( snt_test_html_api_dir() );
snt_test_require_core( $snt_core, array( 'class-wp-error.php', 'plugin.php', 'class-wp-filter-sentinel.php', 'rest-api.php', 'json-schema.php', 'abilities-api/class-wp-ability.php', 'class-wp-http-response.php', 'rest-api/class-wp-rest-response.php', 'rest-api/class-wp-rest-request.php', 'rest-api/class-wp-rest-server.php' ) );

spl_autoload_register(
	static function ( $class ) {
		$base = snt_test_mcp_adapter_dir();
		foreach ( array( 'WP\\MCP\\' => '/includes/', 'WP\\McpSchema\\' => '/vendor/wordpress/php-mcp-schema/src/' ) as $prefix => $path ) {
			if ( 0 === strpos( $class, $prefix ) ) {
				$file = $base . $path . str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) ) . '.php';
				if ( is_file( $file ) ) {
					require_once $file;
				}
			}
		}
	}
);

/** Core's REAL refusal for a route handler, without a full dispatch. */
class SNT_Test_Rest_Server extends WP_REST_Server {
	public function __construct() {}
	public function answer( WP_REST_Request $request, $permission_callback, $callback ) {
		return $this->respond_to_request( $request, '/x', array( 'permission_callback' => $permission_callback, 'callback' => $callback ), null );
	}
}

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

/** Canonical JSON: keys sorted at every depth, objects kept objects, so {} never equals []. */
function snt_test_canon( $v ) {
	$v    = json_decode( (string) json_encode( $v ) );
	$sort = static function ( $n ) use ( &$sort ) {
		if ( is_object( $n ) ) {
			$a = get_object_vars( $n );
			ksort( $a );
			return (object) array_map( $sort, $a );
		}
		return is_array( $n ) ? array_map( $sort, $n ) : $n;
	};
	return json_encode( $sort( $v ), JSON_UNESCAPED_SLASHES );
}
