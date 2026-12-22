<?php
/**
 * Standalone test: no redirect hands a stranger the login door (2026-10-18).
 *
 * Live after the slug change: /wp-admin/customize.php (core's auth_redirect)
 * and the OpenStation launch URLs answered 302 to the new door, because every
 * redirect to wp-login.php is rewritten to the masked slug. One guard on
 * wp_redirect now refuses, with the theme's 404, any redirect to the door for
 * a visitor who is not logged in, unless the request is already at the door
 * (logout, lost password and the rest of wp-login.php's own flows).
 *
 * Run: php tests/login-redirect-guard.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

$src = (string) file_get_contents( dirname( __DIR__ ) . '/inc/login-hide.php' );
ok( false !== strpos( $src, 'function sn_login_redirect_reveals_door(' ), 'one predicate decides whether a redirect would reveal the door' );
if ( false !== strpos( $src, 'function sn_login_redirect_reveals_door(' ) ) {
	if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
	if ( ! function_exists( 'untrailingslashit' ) ) { function untrailingslashit( $s ) { return rtrim( (string) $s, '/\\' ); } }
	foreach ( array( 'sn_login_request_path', 'sn_login_redirect_reveals_door' ) as $fn ) {
		preg_match( '/function ' . $fn . '\(.*?\n}\n/s', $src, $m );
		eval( $m[0] ); // phpcs:ignore -- test-only: lift the pure helpers out of the module.
	}
	$door = 'https://site.test/door-k7?redirect_to=https%3A%2F%2Fsite.test%2Fwp-admin%2Fcustomize.php&reauth=1';
	ok( sn_login_redirect_reveals_door( $door, '/wp-admin/customize.php', 'door-k7', false ), "a stranger at customize.php is not sent to the door (core's auth_redirect)" );
	ok( sn_login_redirect_reveals_door( 'https://site.test/door-k7?redirect_to=x', '/wp-admin/admin.php?page=openstation', 'door-k7', false ), 'nor from the OpenStation launch URL' );
	ok( sn_login_redirect_reveals_door( 'https://site.test/door-k7/', '/openstation', 'door-k7', false ), 'nor from /openstation, trailing slash or not' );
	ok( sn_login_redirect_reveals_door( '/door-k7', '/anything', 'door-k7', false ), 'a relative redirect to the door is caught too' );
	ok( ! sn_login_redirect_reveals_door( $door, '/wp-admin/customize.php', 'door-k7', true ), 'a logged-in user is never stopped' );
	ok( ! sn_login_redirect_reveals_door( 'https://site.test/door-k7?loggedout=true', '/door-k7?action=logout', 'door-k7', false ), "the door's own flows keep working (logout lands back on the door)" );
	ok( ! sn_login_redirect_reveals_door( 'https://site.test/door-k7?checkemail=confirm', '/door-k7/?action=lostpassword', 'door-k7', false ), 'lost password from the door keeps working' );
	ok( ! sn_login_redirect_reveals_door( 'https://site.test/notes/', '/wp-admin/customize.php', 'door-k7', false ), 'redirects anywhere else are untouched' );
	ok( ! sn_login_redirect_reveals_door( 'https://site.test/door-k7-notes/', '/x', 'door-k7', false ), 'a path that merely starts like the door is not the door' );
}
ok( 1 === preg_match( "/add_filter\\( 'wp_redirect', 'sn_login_guard_redirect', (\\d+)/", $src, $p ) && (int) $p[1] > 10, 'it runs after the slug rewrite (which turns wp-login.php into the door at priority 10)' );
ok( 1 === preg_match( '/function sn_login_guard_redirect\(.*?sn_login_send_404\(\)/s', $src ), 'a refused redirect answers with a 404 and stops, like /wp-login.php' );
// Live 2026-10-18: inside the admin bootstrap (customize.php's auth_redirect)
// get_query_template('404') is '' and `include ''` threw a ValueError: a 500
// where a 404 belonged. The 404 sender falls back to a bare page.
ok( 1 === preg_match( '/function sn_login_send_404\(\).*?get_query_template\( .404. \).*?if \( .. !== \$tpl/s', $src ), 'the 404 includes the theme template only when there is one' );
ok( 0 === preg_match( '/include get_query_template\( .404. \)/', $src ), 'no bare include of get_query_template() is left anywhere in the file' );

// The guard itself, signed in: /login stays a 404, /admin keeps core's shortcut.
if ( function_exists( 'sn_login_redirect_reveals_door' ) ) {
	if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $v ) { return $v; } }
	if ( ! function_exists( 'sn_login_get_slug' ) ) { function sn_login_get_slug() { return 'door-k7'; } }
	if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return $GLOBALS['__in'] ?? true; } }
	if ( ! function_exists( 'sn_login_send_404' ) ) { function sn_login_send_404() { throw new RuntimeException( '404' ); } }
	preg_match( '/function sn_login_guard_redirect\(.*?\n}\n/s', $src, $g );
	eval( $g[0] ); // phpcs:ignore -- test-only.
	$guard = static function ( $uri, $loc ) { $_SERVER['REQUEST_URI'] = $uri; try { return sn_login_guard_redirect( $loc ); } catch ( RuntimeException $e ) { return '404'; } };
	ok( '404' === $guard( '/login', 'https://site.test/door-k7' ) && '404' === $guard( '/login/', 'https://site.test/door-k7/' ), 'signed in, /login still answers 404: a 302 to the door on a public path could be cached and served to a stranger' );
	ok( 'https://site.test/wp-admin/' === $guard( '/admin', 'https://site.test/wp-admin/' ), "signed in, /admin keeps core's shortcut to /wp-admin/" );
	ok( 'https://site.test/door-k7?redirect_to=x' === $guard( '/wp-admin/customize.php', 'https://site.test/door-k7?redirect_to=x' ), 'signed in, any other redirect to the door is left alone' );

	// The address filter: core's sign-in address moves to the slug, and nothing else does.
	if ( ! function_exists( 'site_url' ) ) { function site_url() { return 'https://site.test'; } }
	foreach ( array( 'sn_login_filter_url', 'sn_login_filter_redirect' ) as $fn ) {
		preg_match( '/function ' . $fn . '\(.*?\n}\n/s', $src, $f );
		eval( $f[0] ); // phpcs:ignore -- test-only.
	}
	foreach ( array(
		'https://site.test/wp-login.php'                                => 'https://site.test/door-k7',
		'https://site.test/wp-login.php?action=rp&key=k&login=me'       => 'https://site.test/door-k7?action=rp&key=k&login=me',
		'https://site.test/wp-login.php?redirect_to=https%3A%2F%2Fsite.test%2Fwp-admin%2F&reauth=1' => 'https://site.test/door-k7?redirect_to=https%3A%2F%2Fsite.test%2Fwp-admin%2F&reauth=1',
		'/wp-login.php?checkemail=confirm'                              => '/door-k7?checkemail=confirm',
		'https://site.test/wp-login.php#top'                            => 'https://site.test/door-k7#top',
		'https://site.test/wp-login.php?redirect_to=/wp-login.php'      => 'https://site.test/door-k7?redirect_to=/wp-login.php',
	) as $in => $out ) {
		ok( $out === sn_login_filter_url( $in ) && $out === sn_login_filter_redirect( $in ), "core's sign-in address moves to the slug and keeps the rest: $in" );
	}
	ok( 'https://SITE.test/door-k7' === sn_login_filter_redirect( 'https://SITE.test/wp-login.php' ), 'the host is compared without its case' );
	foreach ( array( 'https://other.test/wp-login.php', '//other.test/wp-login.php?x=1', 'https://site.test@other.test/wp-login.php', 'https://site.test.other.test/wp-login.php' ) as $in ) {
		ok( $in === sn_login_filter_redirect( $in ), "a redirect to another site goes out as it came: $in" );
	}
	$GLOBALS['__in'] = false;
	foreach ( array(
		'https://site.test/notes/?x=/wp-login.php',
		'https://site.test/notes/?/wp-login.php',
		'https://site.test/notes/#/wp-login.php',
		'https://site.test/x/wp-login.php',
		'https://site.test/x/../wp-login.php',
		'https://site.test/wp-login.php/x.php',
	) as $in ) {
		ok( $in === $guard( '/notes', sn_login_filter_redirect( $in ) ), "signed out, a redirect to any other address goes out as it came: $in" );
	}
	ok( '404' === $guard( '/wp-login.php)', sn_login_filter_redirect( 'https://site.test/wp-login.php' ) ), "signed out, a redirect to core's sign-in address answers 404" );
	unset( $GLOBALS['__in'] );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
