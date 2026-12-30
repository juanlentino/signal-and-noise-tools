<?php
/**
 * Standalone test: the post password form has its own public address.
 *
 * The form a protected post prints posts to the front page with
 * ?action=postpass, and core's own step answers there. Every other sign-in
 * URL keeps the custom address, and no other step can run at the public one.
 *
 * Run: php tests/login-postpass.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$child = 'serve' === ( $argv[1] ?? '' );
$dir   = $child ? $argv[2] : sys_get_temp_dir() . '/sn-postpass-' . getmypid();
define( 'ABSPATH', $dir . '/' );
define( 'WP_PLUGIN_DIR', $dir . '/plugins' );

$GLOBALS['__home'] = 'https://site.test';
function home_url( $p = '' ) { return $GLOBALS['__home'] . $p; }
function sn_setting( $k, $d = '' ) { return 'login.slug' === $k ? 'door-k7q' : $d; }
function get_option( $k, $d = false ) { return $d; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$a ) { parse_str( (string) $s, $a ); }
function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); }
function is_admin() { return false; }
function did_action() { return 0; } // before WordPress has loaded.
function is_plugin_active( $p ) { return false; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['__f'][ $h ][ $p ][] = array( $cb, $n ); }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { add_action( $h, $cb, $p, $n ); }
function remove_action( $h, $cb, $p = 10 ) { $GLOBALS['__f'][ $h ][ $p ] = array_filter( $GLOBALS['__f'][ $h ][ $p ] ?? array(), static fn( $f ) => $f[0] !== $cb ); return true; }
/** Core's set_url_scheme() for the one scheme asked here: https when sign-in runs over https. */
function set_url_scheme( $url, $scheme ) { return 'login_post' === $scheme && ! empty( $GLOBALS['__ssl_sign_in'] ) ? preg_replace( '#^http:#', 'https:', $url ) : $url; }
/** Core's site_url(): the address, then every registered filter in its order. */
function site_url( $path ) {
	$url = $GLOBALS['__home'] . '/' . ltrim( $path, '/' );
	ksort( $GLOBALS['__f']['site_url'] );
	foreach ( $GLOBALS['__f']['site_url'] as $at ) {
		foreach ( $at as $f ) { $url = $f[0]( ...array_slice( array( $url, $path ), 0, $f[1] ) ); }
	}
	return $url;
}
require dirname( __DIR__ ) . '/inc/login-hide.php';

if ( $child ) { // One request, in its own process: core's file is a stub that prints what it is given.
	list( $method, $uri, $get, $post ) = json_decode( $argv[3], true );
	$_SERVER = array( 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'HTTP_X_SN_AUTH_NONCE' => str_repeat( 'a', 64 ) );
	$_GET    = $get;
	$_POST   = $post;
	$_REQUEST = array_merge( $get, $post );
	add_action( 'login_init', 'sn_csp_mark_lax', 1 );
	sn_login_serve_postpass();
	echo 'not served';
	exit;
}

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

ok( 'https://site.test/?action=postpass' === site_url( 'wp-login.php?action=postpass' ), 'the form posts to the front page' );
$GLOBALS['__home'] = 'http://site.test'; $GLOBALS['__ssl_sign_in'] = true;
ok( 'https://site.test/?action=postpass' === site_url( 'wp-login.php?action=postpass' ), 'over https wherever sign-in runs over https' );
$GLOBALS['__home'] = 'https://site.test'; $GLOBALS['__ssl_sign_in'] = false;
foreach ( array( '', '?action=lostpassword', '?action=rp&key=k&login=l', '?action=confirmaction&request_id=1', '?action=enter_recovery_mode&rm_token=t', '?action=confirm_admin_email', '?action=postpass2', '?redirect_to=%2F%3Faction%3Dpostpass', '?action[]=postpass' ) as $q ) {
	ok( 'https://site.test/door-k7q' . $q === site_url( 'wp-login.php' . $q ), 'the custom address keeps: ' . ( $q ?: 'the sign-in form' ) );
}
ok( 'https://site.test/about/?action=postpass' === site_url( 'about/?action=postpass' ), 'any other page address stays as it is' );

if ( ! function_exists( 'sn_login_serve_postpass' ) ) {
	ok( false, 'the public address is served' );
	echo "\n$pass passed, $fail failed\n";
	exit( 1 );
}

$is = static function ( $method, $uri, $action ) {
	$_SERVER = array( 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri );
	$_GET    = null === $action ? array() : array( 'action' => $action );
	return sn_login_is_postpass_request();
};
ok( in_array( array( 'sn_login_serve_postpass', 1 ), $GLOBALS['__f']['wp_loaded'][11] ?? array(), true ), 'it answers once WordPress has loaded, after the sign-in address has' );
ok( $is( 'POST', '/?action=postpass', 'postpass' ), 'a POST to the form\'s address is the form' );
foreach ( array( 'GET', 'HEAD', 'PUT' ) as $m ) { ok( ! $is( $m, '/?action=postpass', 'postpass' ), "a $m there is a normal page view" ); }
ok( ! $is( 'POST', '/notes/a/?action=postpass', 'postpass' ), 'a POST to another page is not the form' );
foreach ( array( 'login', 'lostpassword', '', null, array( 'postpass' ) ) as $a ) { ok( ! $is( 'POST', '/?action=x', $a ), 'no other action is the form: ' . json_encode( $a ) ); }
$GLOBALS['__home'] = 'https://site.test/blog';
ok( 'https://site.test/blog/?action=postpass' === site_url( 'wp-login.php?action=postpass' ), 'a site in a folder: the form posts to the front page of that folder' );
ok( $is( 'POST', '/blog/?action=postpass', 'postpass' ) && ! $is( 'POST', '/?action=postpass', 'postpass' ), 'and that is the address that answers' );
$GLOBALS['__home'] = 'https://site.test';

if ( ! mkdir( $dir, 0700 ) ) { echo "FAIL: $dir is not this test's own folder\n0 passed, 1 failed\n"; exit( 1 ); }
file_put_contents( $dir . '/wp-login.php', '<?php echo json_encode( array( "get" => $_GET, "request" => $_REQUEST, "post" => $_POST, "nonce" => isset( $_SERVER["HTTP_X_SN_AUTH_NONCE"] ), "lax" => array() !== $GLOBALS["__f"]["login_init"][1] ) );' );
$serve = static function ( ...$request ) use ( $dir ) {
	return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' serve ' . escapeshellarg( $dir ) . ' ' . escapeshellarg( json_encode( $request ) ) );
};
$form = array( 'post_password' => 'a \\"b\\" c', 'redirect_to' => 'https://site.test/notes/a/' );
$want = array( 'get' => array( 'action' => 'postpass' ), 'request' => array( 'action' => 'postpass' ), 'post' => $form, 'nonce' => false, 'lax' => false );
$plain = json_decode( $serve( 'POST', '/?action=postpass', array( 'action' => 'postpass' ), $form ), true );
ok( $want === $plain, 'core gets this step and the form\'s two fields, as they were sent, and the answer keeps the page policy' );
$more = json_decode( $serve( 'POST', '/?action=postpass&key=k&checkemail=confirm&wp_lang=es_ES&interim-login=1', array( 'action' => 'postpass', 'key' => 'k', 'checkemail' => 'confirm', 'wp_lang' => 'es_ES', 'interim-login' => '1' ), $form + array( 'action' => 'login', 'log' => 'u', 'pwd' => 'p', 'user_login' => 'u' ) ), true );
ok( $want === $more, 'no other field reaches core, so no other step can run' );
$list = json_decode( $serve( 'POST', '/?action=postpass', array( 'action' => 'postpass' ), array( 'post_password' => array( 'x' ), 'redirect_to' => array( 'y' ) ) ), true );
ok( is_array( $list ) && array() === $list['post'], 'a field sent as a list is left out' );
ok( 'not served' === $serve( 'GET', '/?action=postpass', array( 'action' => 'postpass' ), array() ), 'a page view goes on to WordPress' );
unlink( $dir . '/wp-login.php' );
rmdir( $dir );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
