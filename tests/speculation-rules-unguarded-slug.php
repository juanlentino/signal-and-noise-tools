<?php
/**
 * Regression test (#1229): sn_speculation_href_exclude_paths() runs without
 * sn_login_get_slug() and never lists the login slug.
 *
 * The callback runs on every public page. This suite loads
 * inc/speculation-rules.php without inc/login-hide.php, so a call to
 * sn_login_get_slug() from the callback is a fatal here.
 *
 * Separate file from tests/speculation-rules.php: that suite defines
 * sn_login_get_slug(), and a PHP function, once declared, cannot be
 * un-declared. This file deliberately does NOT define it.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }
$GLOBALS['__setting'] = 'sn-login';
if ( ! function_exists( 'sn_setting' ) ) { function sn_setting( $path, $default = null ) { return 'login.slug' === $path ? $GLOBALS['__setting'] : $default; } }

ok( ! function_exists( 'sn_login_get_slug' ), 'fixture: sn_login_get_slug() is genuinely undeclared here (so this pin cannot be vacuous)' );

require __DIR__ . '/../inc/speculation-rules.php';

$result = sn_speculation_href_exclude_paths( array(), 'prerender' );
ok( is_array( $result ), 'no fatal: the callback returns an array even with sn_login_get_slug() undeclared (#1229)' );
ok( ! in_array( '/sn-login', $result, true ) && ! in_array( '/sn-login/*', $result, true ), 'the login slug is never published in the rules (2026-10-18), with or without sn_login_get_slug()' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
