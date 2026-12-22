<?php
/**
 * The site's own daily address check is not counted as a visitor's request.
 *
 * The real fetcher builds the request. The real handler answers it in a child
 * process, because it ends the request, and the child prints what it counted.
 *
 * Run: php tests/login-self-check.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SN_DOOR_LEAK_TEST', true );
define( 'WP_PLUGIN_DIR', '/' );

function add_action() {}
function add_filter() {}
function is_admin() { return false; }
function is_plugin_active() { return false; }
function get_option( $k, $d = false ) { return $d; }
function wp_unslash( $v ) { return $v; }
function sanitize_text_field( $v ) { return $v; }
function untrailingslashit( $v ) { return rtrim( $v, '/' ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_hash( $data ) { return hash_hmac( 'md5', $data, 'a salt only the site has' ); }
function status_header() {}
function nocache_headers() {}
function is_wp_error() { return false; }
function wp_remote_get( $url, $args ) { $GLOBALS['__sent'] = $args; return array(); }
function wp_remote_retrieve_headers() { return array(); }
function wp_remote_retrieve_response_code() { return 404; }
function wp_remote_retrieve_body() { return ''; }
function snt_audit_increment_counter_impl( $name ) { $GLOBALS['__counted'][] = $name; }

require __DIR__ . '/../inc/settings.php';
require __DIR__ . '/../inc/login-hide.php';
require __DIR__ . '/../inc/login-door-leak-check.php';

// The child: one request to core's sign-in script, with the headers it was given.
if ( isset( $argv[1] ) ) {
	$_SERVER['REQUEST_URI'] = '/wp-login.php';
	$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	foreach ( json_decode( $argv[1], true ) as $name => $value ) {
		$_SERVER[ 'HTTP_' . strtoupper( strtr( $name, '-', '_' ) ) ] = $value;
	}
	register_shutdown_function( static function () { echo "\nCOUNTED:" . implode( ',', $GLOBALS['__counted'] ?? array() ); } );
	sn_login_intercept_request();
	sn_login_handle_request();
	exit;
}

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
/** What the handler counted for one request with these headers. */
function counted( array $headers ) {
	$out = (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( json_encode( (object) $headers ) ) );
	return false !== strpos( $out, '<h1>Not Found</h1>' ) && preg_match( '/COUNTED:(.*)$/', $out, $m ) ? $m[1] : 'no 404: ' . $out;
}

sn_door_leak_fetch( 'https://site.test/x', array( 'Sec-GPC' => '1' ) );
$sent = $GLOBALS['__sent'];
ok( '1' === ( $sent['headers']['Sec-GPC'] ?? '' ), 'the fetcher keeps the headers its caller adds' );
ok( 0 === $sent['redirection'], 'it reads a redirect instead of following it' );
ok( sn_login_self_check_value() === wp_hash( 'sn-login-self-check|' . gmdate( 'Ymd' ) ), 'the value is made for the day' );
ok( '' === counted( $sent['headers'] ), "the check's own request gets the 404 page and is not counted" );
ok( 'wp_login_404' === counted( array() ), 'any other request is counted' );
ok( 'wp_login_404' === counted( array( 'User-Agent' => $sent['user-agent'] ) ), "so is one that only borrows the check's user agent" );
foreach ( array( '', 'x', str_repeat( 'a', 32 ), md5( 'sn-login-self-check|' . gmdate( 'Ymd' ) ) ) as $value ) {
	ok( 'wp_login_404' === counted( array_fill_keys( array_keys( $sent['headers'] ), $value ) ), "and one with a value the site did not make: '$value'" );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
