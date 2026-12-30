<?php
/**
 * The Application Passwords selected for the MCP read door: the stored list
 * (one stored string counts as a list of one), the door's own answer to a
 * password that is not on it, the setter, the form handler fed what each twin
 * posts, and the state both screens paint.
 *
 * Run: php tests/mcp-read-binding.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_MCP_TEST', true );
function __( $s, $d = null ) { return $s; }
function human_time_diff( $from, $to = 0 ) { return ( $to - $from ) . ' s'; }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
$GLOBALS['__opts'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__opts'] ) ? $GLOBALS['__opts'][ $k ] : $d; }
// Core's contract: false when the value is unchanged (wp-includes/option.php).
function update_option( $k, $v, $a = null ) { if ( array_key_exists( $k, $GLOBALS['__opts'] ) && $GLOBALS['__opts'][ $k ] === $v ) { return false; } $GLOBALS['__opts'][ $k ] = $v; $GLOBALS['__writes'][] = $k; return true; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
function add_action( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $t ][] = $c; return true; }
$GLOBALS['__can'] = true;
function current_user_can( $cap, $id = 0 ) { return 'manage_options' === $cap ? $GLOBALS['__can'] : true; }
function get_current_user_id() { return 7; }
$GLOBALS['__app_passwords'] = array();
class WP_Application_Passwords { public static function get_user_application_passwords( $u ) { return $GLOBALS['__app_passwords']; } }
function rest_get_authenticated_app_password() { return $GLOBALS['__signed_in'] ?? null; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function sn_mcp_permission() { return current_user_can( 'manage_options' ); }

require __DIR__ . '/../inc/mcp/mcp-rw-guard.php';
require __DIR__ . '/../inc/mcp/mcp-read-guard.php';
require __DIR__ . '/../inc/admin-post-actions.php';
require __DIR__ . '/../inc/admin-forms/mcp-connect-read-binding.php';
require __DIR__ . '/../inc/openstation-host-pipelines.php'; // snt_os_host_expand(): what the window posts, as PHP would parse it.

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function reset_state() { $GLOBALS['__opts'] = array(); $GLOBALS['__app_passwords'] = array(); $GLOBALS['__can'] = true; $GLOBALS['__signed_in'] = null; $GLOBALS['__writes'] = array(); }

$READ   = '11111111-1111-4111-8111-111111111111';
$SECOND = '44444444-4444-4444-8444-444444444444';
$WRITE  = '22222222-2222-4222-8222-222222222222';
$NOT    = '33333333-3333-4333-8333-333333333333';
$OPTION = 'sn_mcp_read_app_password_uuid';
$mine   = array(
	array( 'uuid' => $READ, 'name' => 'Claude read door', 'created' => 1700000000, 'last_used' => time() - 60 ),
	array( 'uuid' => $SECOND, 'name' => 'Laptop', 'created' => 1700000000, 'last_used' => null ),
	array( 'uuid' => $WRITE, 'name' => 'Claude write door', 'created' => 1700000000, 'last_used' => null ),
);
/** What the door answers to this password (null: a browser session). */
function door( $uuid ) { $GLOBALS['__signed_in'] = $uuid; $r = sn_mcp_read_permission(); return is_wp_error( $r ) ? array( $r->data['status'], $r->get_error_code() ) : $r; }

echo "The stored selection\n";
reset_state();
ok( array() === sn_mcp_door_passwords( 'read' ), 'nothing stored: nothing selected' );
$GLOBALS['__opts'][ $OPTION ] = $READ;
ok( array( $READ ) === sn_mcp_door_passwords( 'read' ) && true === door( $READ ), 'one stored string is a list of one, and works without a step for the owner' );
ok( true === sn_mcp_set_read_bound_uuids( array( strtoupper( $READ ), $SECOND ) ) && array( $READ, $SECOND ) === sn_mcp_door_passwords( 'read' ), 'several are stored, lowercased' );
ok( false === sn_mcp_set_read_bound_uuids( array( $READ, 'garbage' ) ) && array( $READ, $SECOND ) === sn_mcp_door_passwords( 'read' ), 'a malformed one refuses the whole save' );
sn_mcp_set_rw_bound_uuid( $WRITE );
ok( false === sn_mcp_set_read_bound_uuids( array( $READ, $WRITE ) ) && array( $READ, $SECOND ) === sn_mcp_door_passwords( 'read' ), 'so does the write door\'s password' );
ok( false === sn_mcp_set_rw_bound_uuid( $SECOND ) && $WRITE === sn_mcp_rw_bound_uuid(), 'the write setter refuses any password of the read door' );

echo "\nThe door\n";
reset_state();
ok( array( 403, 'sn_mcp_read_credential_not_selected' ) === door( $READ ), 'nothing selected: an Application Password gets 403' );
ok( false !== strpos( sn_mcp_read_permission()->message, 'Settings › AI' ), 'and is told where one is selected' );
ok( true === door( null ), 'a signed-in browser session is let in' );
sn_mcp_set_read_bound_uuids( array( $READ, $SECOND ) );
ok( true === door( $READ ) && true === door( $SECOND ) && array( 403, 'sn_mcp_read_credential_not_selected' ) === door( $NOT ), 'each selected one is let in, another one gets 403' );
$GLOBALS['__can'] = false;
ok( false === door( $READ ), 'below manage_options the answer is the plain denial, selected or not' );
$GLOBALS['__can'] = true;
$GLOBALS['__opts']['sn_mcp_read_enabled'] = '0';
ok( array( 403, 'sn_mcp_read_disabled' ) === door( $READ ) && array( 403, 'sn_mcp_read_disabled' ) === door( $NOT ), 'a door that is off says so first' );

echo "\nUsed without being selected\n";
reset_state();
ok( array() === sn_mcp_read_unselected_uses(), 'nothing noted at first' );
door( $NOT );
$uses = sn_mcp_read_unselected_uses();
ok( array( $NOT ) === array_keys( $uses ) && abs( time() - $uses[ $NOT ] ) < 5, 'the refusal is noted with its time' );
foreach ( array( 1800 => 0, 3700 => 1 ) as $age => $writes ) {
	$GLOBALS['__opts']['sn_mcp_read_unselected_uses'] = array( $NOT => time() - $age );
	$GLOBALS['__writes']                              = array();
	for ( $i = 0; $i < 50; $i++ ) { door( $NOT ); }
	ok( $writes === count( $GLOBALS['__writes'] ), "fifty more, $age seconds after the last note: $writes written" );
}
sn_mcp_set_read_bound_uuids( array( $NOT ) );
ok( array() === sn_mcp_read_unselected_uses(), 'once it is selected, there is nothing to report' );

echo "\nDeleted in WordPress\n";
reset_state();
sn_mcp_set_read_bound_uuids( array( $READ, $SECOND ) );
door( $NOT );
foreach ( array( $READ, $NOT ) as $gone ) { foreach ( $GLOBALS['__actions']['wp_delete_application_password'] as $cb ) { $cb( 7, array( 'uuid' => $gone ) ); } }
ok( array( $SECOND ) === sn_mcp_door_passwords( 'read' ) && array() === sn_mcp_retired_passwords() && array() === sn_mcp_read_unselected_uses(), 'a deleted password leaves the selection and the notes, and is not listed as retired' );

echo "\nThe form\n";
$post   = static fn( array $uuids, array $more = array() ) => sn_handle_bind_mcp_read_credential( array( 'sn_mcp_read_uuids' => array_fill_keys( $uuids, '1' ) ) + $more );
$unbind = array( 'sn_mcp_read_unbind' => '1' );
reset_state();
$GLOBALS['__app_passwords'] = $mine;
$GLOBALS['__can'] = false;
ok( 'mcp_read_bind_invalid' === $post( array( $READ ) ) && array() === sn_mcp_door_passwords( 'read' ), 'without manage_options nothing is selected' );
$GLOBALS['__can'] = true;
ok( 'mcp_read_bind_invalid' === $post( array( $READ, $NOT ) ) && array() === sn_mcp_door_passwords( 'read' ), 'one this account does not hold refuses the save' );
ok( 'mcp_read_unbound' === $post( array() ), 'nothing ticked with nothing selected: still nothing selected' );
ok( 'mcp_read_bound' === $post( array( $READ, $SECOND ) ) && array( $READ, $SECOND ) === sn_mcp_door_passwords( 'read' ), 'two owned passwords are selected' );
ok( 'mcp_read_bound' === $post( array( $READ, $SECOND ) ), 'the same save again answers the same' );
ok( 'mcp_read_bind_choose' === $post( array() ) && 'mcp_read_bind_choose' === sn_handle_bind_mcp_read_credential( array() ) && 'mcp_read_bind_choose' === sn_handle_bind_mcp_read_credential( array( 'sn_mcp_read_uuids' => 'x' ) ) && 2 === count( sn_mcp_door_passwords( 'read' ) ), 'nothing ticked, no field or a field that is not a list: refused, and nothing leaves the door' );
ok( 'mcp_read_replaced' === $post( array( $SECOND ) ) && array( $SECOND ) === sn_mcp_door_passwords( 'read' ) && array( $READ => 'read' ) === sn_mcp_retired_passwords(), 'one unticked leaves the door and is retired, the other stays' );
ok( 'mcp_read_removed' === $post( array(), $unbind ) && array() === sn_mcp_door_passwords( 'read' ) && 2 === count( sn_mcp_retired_passwords() ), 'Unselect all, its own button, clears the door' );
ok( 'mcp_read_unbound' === $post( array(), $unbind ), 'and again, it says nothing was selected' );
$window = snt_os_host_expand( array( 'action' => 'sn_bind_mcp_read_credential', "sn_mcp_read_uuids[$READ]" => true, "sn_mcp_read_uuids[$SECOND]" => false ) );
ok( 'mcp_read_bound' === sn_handle_bind_mcp_read_credential( $window ) && array( $READ ) === sn_mcp_door_passwords( 'read' ), 'the window sends each box as true or false: the ticked one is selected, the other is not' );
$GLOBALS['__opts'][ $OPTION ] = array( $READ, $NOT );
ok( 'mcp_read_bound' === $post( array( $READ, $NOT ) ) && array( $READ, $NOT ) === sn_mcp_door_passwords( 'read' ), 'one already selected that this account cannot see stays while it is ticked' );
ok( 'mcp_read_replaced' === $post( array( $READ ) ) && array( $READ ) === sn_mcp_door_passwords( 'read' ), 'and leaves when it is unticked' );
sn_mcp_set_rw_bound_uuid( $WRITE );
ok( 'mcp_read_bind_same_as_write' === $post( array( $READ, $WRITE ) ) && array( $READ ) === sn_mcp_door_passwords( 'read' ), 'the write door\'s password is refused by name' );
ok( 'mcp_rw_bind_same_as_read' === sn_handle_bind_mcp_rw_credential( array( 'sn_mcp_rw_uuid' => $READ ) ) && $WRITE === sn_mcp_rw_bound_uuid(), 'and the write handler refuses the read door\'s by name' );

echo "\nWhat the screens paint\n";
reset_state();
$GLOBALS['__app_passwords'] = $mine;
sn_mcp_set_rw_bound_uuid( $WRITE );
$s = sn_admin_mcp_read_binding_state();
ok( array( $READ, $SECOND ) === array_column( $s['rows'], 'uuid' ) && 0 === $s['selected'], 'the write door\'s password is left out, and nothing is ticked' );
ok( false !== strpos( sn_admin_mcp_read_binding_status( $s ), 'the read door refuses every Application Password' ), 'nothing selected: the line says what the door does' );
door( $SECOND );
$s = sn_admin_mcp_read_binding_state();
ok( false !== strpos( $s['rows'][1]['label'], 'Laptop' ) && false !== strpos( $s['rows'][1]['label'], 'never used' ) && false !== strpos( $s['rows'][1]['label'], 'refused on this door' ) && false !== strpos( $s['rows'][0]['label'], 'last used' ) && false === strpos( $s['rows'][0]['label'], 'refused' ), 'each row has the name, the last use, and whether the door refused it' );
sn_mcp_set_read_bound_uuids( array( $READ, $SECOND, $NOT ) );
$s    = sn_admin_mcp_read_binding_state();
$line = sn_admin_mcp_read_binding_status( $s );
ok( false !== strpos( $line, 'Selected: Claude read door, Laptop, ' ) && false !== strpos( $line, 'can’t find' ) && false === strpos( $line, '33333333' ), 'the line names what is selected, and never prints an identifier' );
ok( 3 === $s['selected'] && 3 === count( $s['rows'] ) && $NOT === $s['rows'][2]['uuid'] && true === $s['rows'][2]['selected'], 'one this account cannot name still has a row to untick' );

$flash = (string) file_get_contents( __DIR__ . '/../inc/admin-flash-messages.php' );
$codes = array( 'mcp_read_bound', 'mcp_read_unbound', 'mcp_read_replaced', 'mcp_read_removed', 'mcp_read_bind_invalid', 'mcp_read_bind_choose', 'mcp_read_bind_same_as_write', 'mcp_rw_bind_same_as_read', 'mcp_bind_failed' );
ok( array() === array_filter( $codes, static fn( $c ) => false === strpos( $flash, "'$c'" ) ), 'every flash code the handlers return has a message' );
$disp = (string) file_get_contents( __DIR__ . '/../inc/admin-post-handler.php' );
ok( 1 === preg_match( "/'bind_mcp_read_credential'\\s*=>\\s*'sn_handle_bind_mcp_read_credential'/", $disp ), 'the form\'s action reaches the handler' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
