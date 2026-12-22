<?php
/**
 * Standalone fixture tests for inc/security-headers.php: the rule that answers
 * a front-end request naming an author, and what this module does not register.
 *
 *   - signed out: any author or author_name value becomes core's not-found query
 *   - signed in, REST, sn_security_block_author_enum false, no author var: the
 *     query vars pass through unchanged
 *   - REMOVAL GUARDS (v8.1.5): the v8.1.4 ActivityPub exemption
 *     (sn_security_is_activitypub_request + the sn_security_author_enum_exempt
 *     filter) was removed when the owner declined the ActivityPub adoption
 *     entirely (2026-07-02, never re-propose). These guards keep it removed.
 *
 * tests/author-query-on-core.php runs the same rule inside core's own parser.
 *
 * Run: php tests/security-headers.php
 *
 * @since plugin v8.1.4 (suite), v8.1.5 (exemption removed)
 */

// SECURITY: Prevent web access. CLI / WP-CLI only.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );

// Recording stubs: the module registers its hooks at require time, so the
// registrations land in these globals for the asserts below.
$GLOBALS['__test_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook = '', $callback = null, $priority = 10 ) {
		$GLOBALS['__test_actions'][] = array( $hook, $callback, $priority );
	}
}
$GLOBALS['__test_added_filters'] = array();
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook = '', $callback = null, $priority = 10 ) {
		$GLOBALS['__test_added_filters'][] = array( $hook, $callback, $priority );
	}
}
$GLOBALS['__test_filters'] = array();
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		if ( array_key_exists( $hook, $GLOBALS['__test_filters'] ) ) {
			return $GLOBALS['__test_filters'][ $hook ];
		}
		return $value;
	}
}
$GLOBALS['__test_logged_in'] = false;
if ( ! function_exists( 'is_user_logged_in' ) ) {
	function is_user_logged_in() { return $GLOBALS['__test_logged_in']; }
}
require_once __DIR__ . '/../inc/security-headers.php';

$pass = 0;
$fail = 0;
function sh_eq( $e, $a, $msg ) {
	global $pass, $fail;
	if ( $e === $a ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $e, true ) . "\n    Actual:   " . var_export( $a, true ) . "\n"; }
}

/** The query vars after every callback this module registers on core's `request` filter. */
function sh_request( array $vars ) {
	foreach ( $GLOBALS['__test_added_filters'] as $reg ) {
		if ( 'request' === $reg[0] ) { $vars = call_user_func( $reg[1], $vars ); }
	}
	return $vars;
}
$not_found = array( 'error' => '404' ); // What core sets when no rewrite rule matches.

echo "\nTest 1: signed out, a request that names an author is core's not-found query\n";
foreach ( array( 'author', 'author_name' ) as $var ) {
	foreach ( array( '1', '999', 'someone', 'no-one', '0', '', array( 'someone' ) ) as $value ) {
		sh_eq( $not_found, sh_request( array( 'name' => 'a-note', $var => $value ) ), "$var " . json_encode( $value ) );
	}
}
sh_eq( $not_found, sh_request( array( 'author_name' => 'someone', 'feed' => 'feed', 'paged' => '2' ) ), 'with a feed and a page number' );
sh_eq( $not_found, sh_request( array( 'author' => '1', 'rest_route' => '' ) ), 'an empty rest_route is not a REST request' );

echo "\nTest 2: the query vars pass through unchanged\n";
$by_name = array( 'name' => 'a-note', 'author_name' => 'someone' );
$GLOBALS['__test_logged_in'] = true;
sh_eq( $by_name, sh_request( $by_name ), 'signed in' );
$GLOBALS['__test_logged_in'] = false;
$GLOBALS['__test_filters']   = array( 'sn_security_block_author_enum' => false );
sh_eq( $by_name, sh_request( $by_name ), 'sn_security_block_author_enum false' );
$GLOBALS['__test_filters'] = array();
$rest = array( 'rest_route' => '/wp/v2/posts', 'author' => '1' );
sh_eq( $rest, sh_request( $rest ), 'a REST request, known by its route' );
sh_eq( array( 'name' => 'a-note' ), sh_request( array( 'name' => 'a-note' ) ), 'no author var' );

echo "\nTest 3: one rule, on the request filter\n";
sh_eq( 1, count( array_filter( $GLOBALS['__test_added_filters'], static function ( $reg ) { return 'request' === $reg[0]; } ) ), 'one callback on request' );
sh_eq( 0, count( array_filter( $GLOBALS['__test_actions'], static function ( $reg ) { return 'template_redirect' === $reg[0]; } ) ), 'none on template_redirect' );

// ─── Test 5: removal guards — the ActivityPub exemption stays gone ───
echo "\nTest 5: v8.1.4 ActivityPub exemption removed (v8.1.5) and stays removed\n";
sh_eq( false, function_exists( 'sn_security_is_activitypub_request' ), 'sn_security_is_activitypub_request() does not exist' );
$module_src = file_get_contents( __DIR__ . '/../inc/security-headers.php' );
sh_eq( false, strpos( $module_src, 'sn_security_author_enum_exempt' ) !== false, 'sn_security_author_enum_exempt filter absent from the module' );
sh_eq( false, stripos( $module_src, 'activitypub' ) !== false, 'no ActivityPub references remain in the module' );

echo "\nTest: one lock on the users route, core's own 404 (2026-10-24)\n";
// The anonymous /wp/v2/users lock lives in inc/rest-hardening.php alone: it
// drops the routes from rest_endpoints, so core answers rest_no_route (404) on
// both URL spellings, any letter case, and for _embed. This module used to add
// a second, weaker copy on rest_authentication_errors (a REQUEST_URI substring,
// 401) that answered first and hid the real control.
$auth_errors = array_filter( $GLOBALS['__test_added_filters'], static function ( $reg ) { return 'rest_authentication_errors' === $reg[0]; } );
sh_eq( 0, count( $auth_errors ), 'security-headers.php registers nothing on rest_authentication_errors' );
sh_eq( false, strpos( $module_src, 'rest_user_enum_blocked' ) !== false, 'the 401 rest_user_enum_blocked answer is gone from the module' );
sh_eq( false, strpos( $module_src, 'sn_security_lock_rest_users' ) !== false, 'its off switch is gone with it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
