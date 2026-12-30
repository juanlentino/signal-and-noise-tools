<?php
/**
 * A refused REST sign-in reads the same whatever the reason was. On core's REAL
 * filters, in the two orders a request can have. Core tries a sign-in when it is
 * first asked who the user is. Asked before the checks run, its Application
 * Password check at 90 hands the error on, and ours answers. Asked by its cookie
 * check at 100, it goes on with the request as signed out.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/rest-sign-in-answer-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'rest-api.php', 'class-wp-http-response.php', 'rest-api/class-wp-rest-response.php' ) );

class WP_User {}
function __( $s, $d = null ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function absint( $n ) { return abs( (int) $n ); }
/** As core: the first question about the user is what tries the sign-in. */
function is_user_logged_in() {
	$outcome              = $GLOBALS['__untried'] ?? null;
	$GLOBALS['__untried'] = null;
	announce( $outcome );
	return $GLOBALS['__in'];
}
function wp_set_current_user( $id ) { $GLOBALS['__in'] = $id > 0; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

// As core's default-filters.php binds them.
add_action( 'application_password_failed_authentication', 'rest_application_password_collect_status' );
add_action( 'application_password_did_authenticate', 'rest_application_password_collect_status', 10, 2 );
add_filter( 'rest_authentication_errors', 'rest_application_password_check_errors', 90 );
add_filter( 'rest_authentication_errors', 'rest_cookie_check_errors', 100 );
// Stands for the audit log, which listens where core announces the refusal.
add_action( 'application_password_failed_authentication', static function ( $e ) { $GLOBALS['__logged'][] = $e->get_error_code(); } );

require __DIR__ . '/../inc/rest-sign-in-answer.php';

/** Core tries the sign-in and says how it went (null: the request carries none). */
function announce( $outcome ) {
	if ( $outcome instanceof WP_Error ) { do_action( 'application_password_failed_authentication', $outcome ); }
	if ( $outcome instanceof WP_User ) { $GLOBALS['__in'] = true; do_action( 'application_password_did_authenticate', $outcome, array( 'uuid' => 'u' ) ); }
}
/** What WP_REST_Server::check_authentication() gets, with the user asked for before the checks run or not. */
function answer( $outcome, $asked_before = true ) {
	$GLOBALS['wp_rest_application_password_status'] = null;
	$GLOBALS['__in']                                = false;
	$GLOBALS['__untried']                           = $outcome;
	if ( $asked_before ) { is_user_logged_in(); }
	return apply_filters( 'rest_authentication_errors', null );
}
/** The converted response: status and body, as the client gets them. */
function wire( $outcome ) {
	$r = rest_convert_error_to_response( answer( $outcome ) );
	return array( $r->get_status(), $r->get_data() );
}

echo "One answer\n";
$GLOBALS['__logged'] = array();
$reasons = array(
	'invalid_username'                        => new WP_Error( 'invalid_username', '<strong>Error:</strong> Unknown username.' ),
	'invalid_email'                           => new WP_Error( 'invalid_email', '<strong>Error:</strong> Unknown email address.' ),
	'incorrect_password'                      => new WP_Error( 'incorrect_password', 'The provided password is an invalid application password.' ),
	'application_passwords_disabled'          => new WP_Error( 'application_passwords_disabled', 'Application passwords are not available.' ),
	'application_passwords_disabled_for_user' => new WP_Error( 'application_passwords_disabled_for_user', 'Not available for your account.' ),
	'a_rule_of_another_plugin'                => new WP_Error( 'a_rule_of_another_plugin', 'See <a href="https://example.test/door">here</a>.', array( 'status' => 403 ) ),
);
$bodies = array_map( 'wire', $reasons );
$one    = reset( $bodies );
ok( 401 === $one[0] && 'rest_sign_in_refused' === $one[1]['code'], 'a refused sign-in answers 401 under one code' );
foreach ( $bodies as $reason => $body ) {
	ok( $one === $body, "the same status, code, message and data for $reason" );
}
ok( false === strpos( (string) $one[1]['message'], '<' ) && false === strpos( (string) $one[1]['message'], '//' ), 'the message is plain text without an address' );
ok( array_keys( $reasons ) === $GLOBALS['__logged'], 'the log heard each reason as core gave it' );
ok( 'incorrect_password' === $reasons['incorrect_password']->get_error_code(), 'core\'s own error object is left as it was' );

echo "\nThe sign-in is tried by the check at 100\n";
$GLOBALS['__logged'] = array();
$none                = array( answer( null, false ), is_user_logged_in() );
ok( array( true, false ) === $none, 'a request without a sign-in goes on as signed out' );
foreach ( $reasons as $reason => $error ) {
	ok( $none === array( answer( $error, false ), is_user_logged_in() ), "$reason: the same as a request without a sign-in" );
}
ok( array_keys( $reasons ) === $GLOBALS['__logged'], 'the log heard each reason as core gave it' );
ok( ! is_wp_error( answer( new WP_User(), false ) ) && is_user_logged_in(), 'a sign-in that worked is signed in' );

echo "\nEverything else is left alone\n";
ok( true === answer( null ), 'no sign-in tried: core\'s own answer for a signed-out request' );
ok( true === answer( new WP_User() ), 'a sign-in that worked stays a sign-in that worked' );
$own = new WP_Error( 'rest_cookie_invalid_nonce', 'Cookie check failed', array( 'status' => 403 ) );
$GLOBALS['wp_rest_application_password_status'] = null;
ok( $own === snt_rest_sign_in_answer( $own ), 'an error that is not a refused sign-in keeps its own words' );

$boot = (string) file_get_contents( __DIR__ . '/../signal-and-noise-tools.php' );
ok( false !== strpos( $boot, "inc/rest-sign-in-answer.php'" ), 'the plugin loads it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
