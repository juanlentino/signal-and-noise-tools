<?php
/**
 * An Application Password that left an MCP door is refused on every REST route
 * until it is selected for a door again, and leaves the list when WordPress
 * deletes it. The real setters, handlers and scope filter, on an option store
 * with core's contract (false for an unchanged value) that can refuse a write.
 *
 * Run: php tests/mcp-retired-passwords.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_MCP_TEST', true );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return $s; }
function esc_url( $u ) { return $u; }
function get_edit_profile_url() { return 'https://example.test/wp-admin/profile.php'; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function apply_filters( $t, $v ) { return $v; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
function add_action( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $t ][] = $c; return true; }
$GLOBALS['__options'] = array();
$GLOBALS['__refuse']  = '';
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) {
	if ( $k === $GLOBALS['__refuse'] || ( $GLOBALS['__options'][ $k ] ?? false ) === $v ) { return false; }
	$GLOBALS['__options'][ $k ] = $v;
	return true;
}
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function current_user_can( $cap ) { return true; }
function get_current_user_id() { return 7; }
class WP_Application_Passwords { public static function get_user_application_passwords( $u ) { return $GLOBALS['__passwords']; } }
function rest_get_authenticated_app_password() { return $GLOBALS['__signed_in'] ?? null; }
function sn_mcp_rw_audit_record( $slug, $args, $outcome, $err = null ) { $GLOBALS['__audit'][] = $slug; return array(); }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
require __DIR__ . '/../inc/mcp/mcp-read-binding.php';
require __DIR__ . '/../inc/mcp/mcp-rw-credential-scope.php';
require __DIR__ . '/../inc/admin-post-actions/mcp.php';
require __DIR__ . '/../inc/admin-flash-messages.php';

$A      = 'aaaaaaaa-1111-4111-8111-111111111111';
$B      = 'bbbbbbbb-2222-4222-8222-222222222222';
$NODOOR = 'dddddddd-3333-4333-8333-333333333333';
$GLOBALS['__passwords'] = array( array( 'uuid' => $A, 'name' => 'First' ), array( 'uuid' => $B, 'name' => 'Second' ), array( 'uuid' => $NODOOR, 'name' => 'Another app' ) );

class RP_Req { private $r; public function __construct( $r ) { $this->r = $r; } public function get_route() { return $this->r; } }
/** The code the scope filter refuses this password with on a route, or '' when it passes. */
function refusal( $uuid, $route ) {
	$GLOBALS['__signed_in'] = $uuid;
	$r = sn_mcp_rw_credential_scope( null, null, new RP_Req( $route ) );
	return is_wp_error( $r ) && 403 === $r->data['status'] ? $r->get_error_code() : '';
}
function run_route( $slug ) { return '/wp-abilities/v1/abilities/' . $slug . '/run'; }
$READ_TOOL  = run_route( sn_mcp_allowlist()[0] );
$WRITE_TOOL = run_route( sn_mcp_rw_allowlist()[0] );
$ROUTES     = array( '/', '/wp/v2/posts', '/wp/v2/settings', '/batch/v1', '/signal-noise/v1/mcp', '/signal-noise/v1/mcp-rw', $READ_TOOL, $WRITE_TOOL );
/** How many of the routes refuse this password as retired. */
$refused = static fn( $uuid ) => count( array_filter( $ROUTES, static fn( $r ) => 'sn_mcp_retired_credential' === refusal( $uuid, $r ) ) );
$reset   = static function () { $GLOBALS['__options'] = array(); $GLOBALS['__refuse'] = ''; $GLOBALS['__transients'] = array(); $GLOBALS['__audit'] = array(); };

echo "The write door\n";
$reset();
sn_mcp_set_rw_bound_uuid( $A );
ok( 0 === $refused( $A ), 'a selected password is not a retired one' );
ok( sn_mcp_set_rw_bound_uuid( $B ) && count( $ROUTES ) === $refused( $A ), 'replaced: the first is refused on every REST route' );
ok( '' === refusal( $B, '/signal-noise/v1/mcp-rw' ) && '' === refusal( $B, $WRITE_TOOL ) && 'sn_mcp_rw_credential_out_of_scope' === refusal( $B, '/wp/v2/posts' ), 'the new one works on the door and its tools only' );
ok( sn_mcp_set_rw_bound_uuid( '' ) && count( $ROUTES ) === $refused( $A ) && count( $ROUTES ) === $refused( $B ), 'cleared: both are refused on every REST route' );
ok( sn_mcp_set_rw_bound_uuid( $A ) && '' === refusal( $A, '/signal-noise/v1/mcp-rw' ) && 'sn_mcp_rw_credential_out_of_scope' === refusal( $A, '/wp/v2/posts' ), 'selected again, the first works on the door again, and on the door only' );
ok( count( $ROUTES ) === $refused( $B ), 'and the other stays refused' );
ok( array( $B => 'rw' ) === sn_mcp_retired_passwords(), 'the list the screens read names the other one, and the door it left' );

echo "\nThe read door\n";
$reset();
sn_mcp_set_read_bound_uuids( array( $A ) );
ok( 0 === $refused( $A ) && '' === refusal( $A, '/signal-noise/v1/mcp' ) && '' === refusal( $A, $READ_TOOL ), 'a selected password works on the door and its tools' );
ok( sn_mcp_set_read_bound_uuids( array() ) && count( $ROUTES ) === $refused( $A ), 'cleared: it is refused on every REST route' );
ok( array( $A ) === array_keys( sn_mcp_read_unselected_uses() ), 'and the read door notes that it was still used there' );
ok( sn_mcp_set_rw_bound_uuid( $A ) && '' === refusal( $A, '/signal-noise/v1/mcp-rw' ) && 'sn_mcp_rw_credential_out_of_scope' === refusal( $A, '/signal-noise/v1/mcp' ), 'the other door can select it' );
$reset();
sn_mcp_set_read_bound_uuids( array( $A, $B ) );
foreach ( array( $A, strtoupper( $B ) ) as $i => $uuid ) {
	ok( '' === refusal( $uuid, '/signal-noise/v1/mcp' ) && '' === refusal( $uuid, $READ_TOOL ) && count( $ROUTES ) - 2 === count( array_filter( $ROUTES, static fn( $r ) => 'sn_mcp_read_credential_out_of_scope' === refusal( $uuid, $r ) ) ), 'several selected, number ' . ( $i + 1 ) . ': the door and its tools, no other route' );
}

$reset();
foreach ( array( array( strtoupper( $A ), $A ), array( $A, strtoupper( $A ) ) ) as list( $stored, $sent ) ) {
	$GLOBALS['__options']['sn_mcp_rw_app_password_uuid'] = $stored;
	ok( '' === refusal( $sent, '/signal-noise/v1/mcp-rw' ) && sn_mcp_rw_credential_authorize()['allow'] && 'sn_mcp_rw_credential_out_of_scope' === refusal( $sent, '/wp/v2/settings' ), 'the write door reads letters of either case alike, on the door and off it' );
}

echo "\nPasswords of no door\n";
$free = static fn( $uuid ) => array() === array_filter( $ROUTES, static fn( $r ) => '' !== refusal( $uuid, $r ) );
$reset();
ok( $free( $NODOOR ), 'with nothing selected and nothing retired, a password that was never on a door works as WordPress has it' );
sn_mcp_set_rw_bound_uuid( $A ); sn_mcp_set_rw_bound_uuid( $B ); sn_mcp_set_rw_bound_uuid( '' );
ok( $free( $NODOOR ), 'and after others were replaced and cleared' );
sn_mcp_set_read_bound_uuids( array( $A ) ); sn_mcp_set_rw_bound_uuid( $B );
ok( $free( $NODOOR ), 'and with one selected on each door' );
sn_mcp_set_read_bound_uuids( array() ); sn_mcp_set_rw_bound_uuid( '' );
ok( $free( null ), 'a browser session passes on every route' );

echo "\nDeleted in WordPress\n";
$deleted = static function ( $uuid ) { foreach ( $GLOBALS['__actions']['wp_delete_application_password'] ?? array() as $cb ) { $cb( 7, array( 'uuid' => $uuid, 'name' => 'x' ) ); } };
$deleted( $A );
ok( array( $B ) === array_keys( sn_mcp_retired_passwords() ), 'the deleted one leaves the list, the other stays' );
$deleted( $NODOOR );
ok( array( $B ) === array_keys( sn_mcp_retired_passwords() ), 'deleting a password that is not on the list changes nothing' );
$reset();
sn_mcp_set_rw_bound_uuid( $A );
$deleted( $A );
ok( '' === sn_mcp_rw_bound_uuid() && array( 'selected' => 0, 'retired' => 0 ) === sn_mcp_door_passwords_counts()['write'], 'deleted while the write door had it: the door has none, and nothing is retired' );
ok( 'mcp_rw_bound' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $B ) ) && array( 'selected' => 1, 'retired' => 0 ) === sn_mcp_door_passwords_counts()['write'], 'the next one is bound, with no word about a password that is gone' );
$deleted( $NODOOR );
ok( $B === sn_mcp_rw_bound_uuid(), 'deleting another password leaves the door as it is' );

$reset();
$GLOBALS['__options']['sn_mcp_retired_app_passwords'] = array( strtoupper( $A ) => 'read' );
ok( 'sn_mcp_retired_credential' === refusal( $A, '/wp/v2/posts' ), 'the list reads letters of either case alike' );
sn_mcp_set_rw_bound_uuid( $A );
ok( array() === sn_mcp_retired_passwords() && '' === refusal( $A, '/signal-noise/v1/mcp-rw' ), 'and so does selecting it again' );
$deleted( $A );
ok( array() === $GLOBALS['__options']['sn_mcp_retired_app_passwords'], 'and deleting it in WordPress' );

echo "\nA write the database refuses\n";
$reset();
sn_mcp_set_rw_bound_uuid( $A );
$GLOBALS['__refuse'] = 'sn_mcp_retired_app_passwords';
ok( 'mcp_bind_failed' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $B ) ) && $A === sn_mcp_rw_bound_uuid(), 'the list cannot be stored: the door keeps its password, and the answer says so' );
ok( 'mcp_bind_failed' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => '', 'sn_mcp_rw_unbind' => '1' ) ) && $A === sn_mcp_rw_bound_uuid(), 'the same for Unbind' );
$GLOBALS['__refuse'] = 'sn_mcp_rw_app_password_uuid';
ok( 'mcp_bind_failed' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $B ) ) && $A === sn_mcp_rw_bound_uuid() && '' === refusal( $A, '/signal-noise/v1/mcp-rw' ), 'the selection cannot be stored: the door keeps its password and still takes it' );

echo "\nWhat the buttons answer\n";
$reset();
ok( 'mcp_rw_bound' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $A ) ), 'the first password: bound' );
ok( 'mcp_rw_bound' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $A ) ), 'the same password again: bound, nothing was replaced' );
ok( 'mcp_rw_replaced' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $B ) ), 'another password: replaced' );
ok( 'mcp_rw_removed' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => '', 'sn_mcp_rw_unbind' => '1' ) ), 'Unbind: removed' );
ok( 'mcp_rw_unbound' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => '', 'sn_mcp_rw_unbind' => '1' ) ), 'Unbind with nothing bound: unbound, and no word about a password that left' );
foreach ( array( 'mcp_rw_replaced', 'mcp_rw_removed', 'mcp_read_replaced', 'mcp_read_removed' ) as $code ) {
	$notice = (string) ( sn_admin_flash_to_notice( $code )[1] ?? '' );
	ok( 1 === preg_match( '/no longer works? on the REST API/', $notice ) && false !== strpos( $notice, 'profile.php#application-passwords-section' ), "$code says it no longer works and links to the profile" );
}
ok( false === strpos( (string) ( sn_admin_flash_to_notice( 'mcp_rw_unbound' )[1] ?? '' ), 'no longer works' ) && 'error' === ( sn_admin_flash_to_notice( 'mcp_bind_failed' )[0] ?? '' ), 'unbound claims nothing about a password, and a failed write is an error' );
ok( false === strpos( (string) sn_admin_flash_to_notice( 'mcp_bind_failed' )[1], 'database' ) && false !== strpos( (string) sn_admin_flash_to_notice( 'mcp_bind_failed' )[1], 'could not be stored' ), 'the error says what happened to the change, and guesses no cause' );

echo "\nThe audit log\n";
$GLOBALS['__transients'] = array(); $GLOBALS['__audit'] = array();
for ( $i = 0; $i < 60; $i++ ) { refusal( $A, '/wp/v2/posts' ); }
ok( SN_MCP_READ_SCOPE_AUDIT_PER_DAY === count( $GLOBALS['__audit'] ) && 'retired-route:/wp/v2/posts' === $GLOBALS['__audit'][0], 'refusals are logged under their own tag, a bounded number a day' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
