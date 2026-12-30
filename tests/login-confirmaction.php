<?php
/**
 * Standalone test: a personal-data request is confirmed at a public address,
 * and a page drawn for a signed-out visitor prints core's own sign-in address.
 *
 * The mail's link opens the front page with ?action=confirmaction, and core's
 * own step answers there, and only that step.
 *
 * Run: php tests/login-confirmaction.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$child = 'serve' === ( $argv[1] ?? '' );
$dir   = $child ? $argv[2] : sys_get_temp_dir() . '/sn-confirmaction-' . getmypid();
define( 'ABSPATH', $dir . '/' );
define( 'WP_PLUGIN_DIR', $dir . '/plugins' );

// The request: before wp_loaded, signed out, not wp-cron, unless a row says otherwise.
$GLOBALS['at'] = array( 'loaded' => 0, 'user' => false, 'cron' => false );
$GLOBALS['__home'] = 'https://site.test';
function did_action( $h ) { return 'wp_loaded' === $h ? $GLOBALS['at']['loaded'] : 0; }
function is_user_logged_in() { return $GLOBALS['at']['user']; }
function wp_doing_cron() { return $GLOBALS['at']['cron']; }
function home_url( $p = '' ) { return $GLOBALS['__home'] . $p; }
function sn_setting( $k, $d = '' ) { return 'login.slug' === $k ? 'door-k7q' : $d; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_parse_str( $s, &$a ) { parse_str( (string) $s, $a ); }
function sanitize_url( $u ) { return $u; }
function is_admin() { return false; }
function is_plugin_active() { return false; }
function status_header() {}
function nocache_headers() {}
function get_query_template() { return $GLOBALS['tpl']; }
function set_url_scheme( $url, $scheme ) { return 'login_post' === $scheme && ! empty( $GLOBALS['__ssl_sign_in'] ) ? preg_replace( '#^http:#', 'https:', $url ) : $url; }
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['__f'][ $h ][ $p ][] = array( $cb, $n ); }
function add_filter( $h, $cb, $p = 10, $n = 1 ) { add_action( $h, $cb, $p, $n ); }
function remove_action( $h, $cb, $p = 10 ) { $GLOBALS['__f'][ $h ][ $p ] = array_filter( $GLOBALS['__f'][ $h ][ $p ] ?? array(), static fn( $f ) => $f[0] !== $cb ); return true; }
function apply_filters( $h, ...$args ) {
	ksort( $GLOBALS['__f'][ $h ] );
	foreach ( $GLOBALS['__f'][ $h ] ?? array() as $at ) {
		foreach ( $at as $f ) { $args[0] = $f[0]( ...array_slice( $args, 0, $f[1] ) ); }
	}
	return $args[0];
}
function site_url( $path = '' ) { return apply_filters( 'site_url', $GLOBALS['__home'] . '/' . ltrim( $path, '/' ), $path ); }
function network_site_url( $path ) { return apply_filters( 'network_site_url', $GLOBALS['__home'] . '/' . ltrim( $path, '/' ), $path ); }
$GLOBALS['__f'] = array( 'user_request_action_email_content' => array(), 'recovery_mode_begin_url' => array() );
require dirname( __DIR__ ) . '/inc/login-hide.php';

if ( $child ) { // One request, in its own process: core's file is a stub that prints what it is given.
	list( $method, $uri, $get, $post ) = json_decode( $argv[3], true );
	$_SERVER  = array( 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri, 'HTTP_X_SN_AUTH_NONCE' => str_repeat( 'a', 64 ) );
	$_GET     = $get;
	$_POST    = $post;
	$_REQUEST = array_merge( $get, $post );
	$GLOBALS['at']['loaded'] = 1;
	add_action( 'login_init', 'sn_csp_mark_lax', 1 );
	if ( 'not-found' === ( $argv[4] ?? '' ) ) {
		$GLOBALS['tpl'] = $dir . '/404.php';
		sn_login_send_404();
	}
	foreach ( $GLOBALS['__f']['wp_loaded'][11] as $f ) { $f[0](); }
	echo 'not served';
	exit;
}

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "The mail\n";
$mail = static function ( $url ) { // As core does it: filter the text, then put its own link in the place that is left.
	$text = apply_filters( 'user_request_action_email_content', "Please open:\n###CONFIRM_URL###\nThanks", array( 'confirm_url' => $url ) );
	return str_replace( '###CONFIRM_URL###', $url, $text );
};
$q = '?action=confirmaction&request_id=41&confirm_key=AbC123';
ok( "Please open:\nhttps://site.test/$q\nThanks" === $mail( site_url( 'wp-login.php' . $q ) ), 'its link is the front page, with the request and its key' );
$GLOBALS['__home'] = 'http://site.test'; $GLOBALS['__ssl_sign_in'] = true;
ok( str_contains( $mail( site_url( 'wp-login.php' . $q ) ), "https://site.test/$q" ), 'over https wherever sign-in runs over https' );
$GLOBALS['__home'] = 'https://site.test/blog'; $GLOBALS['__ssl_sign_in'] = false;
ok( str_contains( $mail( site_url( 'wp-login.php' . $q ) ), "https://site.test/blog/$q" ), 'a site in a folder: the front page of that folder' );
$GLOBALS['__home'] = 'https://site.test';

echo "\nThe address in what a request prints\n";
$both = static fn( $q = '' ) => array( site_url( 'wp-login.php' . $q ), network_site_url( 'wp-login.php' . $q ) );
$core = array( 'https://site.test/wp-login.php?redirect_to=x', 'https://site.test/wp-login.php?redirect_to=x' );
$ours = array( 'https://site.test/door-k7q?redirect_to=x', 'https://site.test/door-k7q?redirect_to=x' );
$row  = static function ( $want, $what, $at, $door = false ) use ( $both, $core, $ours ) {
	$GLOBALS['at'] = array_merge( array( 'loaded' => 1, 'user' => false, 'cron' => false ), $at );
	$GLOBALS['sn_login_serve_form'] = $door;
	ok( ( $want ? $ours : $core ) === $both( '?redirect_to=x' ), $what );
};
$row( false, 'a page for a signed-out visitor: core\'s address', array() );
$row( true, 'a signed-in user: the custom one', array( 'user' => true ) );
$row( true, 'the sign-in screens themselves: the custom one', array(), true );
$row( true, 'a mail sent by wp-cron: the custom one', array( 'cron' => true ) );
$row( true, 'before WordPress has loaded: the custom one', array( 'loaded' => 0 ) );
$row( false, 'and again for the visitor', array() );
ok( 'https://site.test/door-k7q?action=enter_recovery_mode&rm_token=t' === apply_filters( 'recovery_mode_begin_url', site_url( 'wp-login.php?action=enter_recovery_mode&rm_token=t' ) ), 'the recovery mail carries the custom one, whoever made the request' );
ok( 'https://site.test/door-k7q?a=1' === sn_login_filter_redirect( 'https://site.test/wp-login.php?a=1' ), 'a redirect is judged as before' );
$GLOBALS['at']['loaded'] = 0;

echo "\nThe address the link opens\n";
if ( ! mkdir( $dir, 0700 ) ) { echo "FAIL: $dir is not this test's own folder\n0 passed, 1 failed\n"; exit( 1 ); }
file_put_contents( $dir . '/wp-login.php', '<?php $action = $_REQUEST["action"]; ( function () { global $action; echo json_encode( array( "get" => $_GET, "request" => $_REQUEST, "post" => $_POST, "nonce" => isset( $_SERVER["HTTP_X_SN_AUTH_NONCE"] ), "lax" => array() !== $GLOBALS["__f"]["login_init"][1], "action" => $action, "prints" => site_url( "wp-login.php" ) ) ); } )();' );
file_put_contents( $dir . '/404.php', '<?php echo site_url( "wp-login.php" ), " ", network_site_url( "wp-login.php" );' );
$serve = static function ( $request, $what = '' ) use ( $dir ) {
	return (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' serve ' . escapeshellarg( $dir ) . ' ' . escapeshellarg( json_encode( $request ) ) . ' ' . escapeshellarg( $what ) );
};
$get  = array( 'action' => 'confirmaction', 'request_id' => '41', 'confirm_key' => 'AbC123' );
$want = array( 'get' => $get, 'request' => $get, 'post' => array(), 'nonce' => false, 'lax' => true, 'action' => 'confirmaction', 'prints' => 'https://site.test/wp-login.php' );
ok( $want === json_decode( $serve( array( 'GET', "/$q", $get, array() ) ), true ), 'core\'s step gets the request and its key, and prints no custom address' );
ok( $want === json_decode( $serve( array( 'GET', "/$q&key=k&checkemail=confirm&wp_lang=es_ES&interim-login=1", $get + array( 'key' => 'k', 'checkemail' => 'confirm', 'wp_lang' => 'es_ES', 'interim-login' => '1' ), array( 'log' => 'u' ) ) ), true ), 'no other field reaches core, so no other step can run' );
ok( array( 'action' => 'confirmaction', 'request_id' => '41' ) === ( json_decode( $serve( array( 'GET', "/$q", array( 'confirm_key' => array( 'x' ) ) + $get, array() ) ), true )['get'] ?? null ), 'a field sent as a list is left out' );
foreach ( array( 'POST', 'HEAD', 'PUT' ) as $m ) { ok( 'not served' === $serve( array( $m, "/$q", $get, array() ) ), "a $m there goes on to WordPress" ); }
ok( 'not served' === $serve( array( 'GET', "/notes/a/$q", $get, array() ) ), 'so does another page with the same query' );
foreach ( array( 'login', 'lostpassword', '', array( 'confirmaction' ) ) as $a ) { ok( 'not served' === $serve( array( 'GET', '/?action=x', array( 'action' => $a ) + $get, array() ) ), 'and any other action: ' . json_encode( $a ) ); }
ok( 'https://site.test/wp-login.php https://site.test/wp-login.php' === $serve( array( 'GET', '/wp-login.php', array(), array() ), 'not-found' ), 'the 404 page prints core\'s address too' );
unlink( $dir . '/wp-login.php' );
unlink( $dir . '/404.php' );
rmdir( $dir );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
