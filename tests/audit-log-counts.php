<?php
/**
 * The audit log's day counts (inc/audit-log-counts.php): requests that overlap
 * each add one, counts kept by an earlier version are added in, and the prune
 * takes the days past the retention window.
 * Run: php tests/audit-log-counts.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

$GLOBALS['__options'] = array(); $GLOBALS['__transients'] = array(); $GLOBALS['__hooks'] = array(); $GLOBALS['__writes'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) {
	if ( isset( $GLOBALS['__overlap'] ) ) { $other = $GLOBALS['__overlap']; unset( $GLOBALS['__overlap'] ); $other(); } // another request, landing first
	$GLOBALS['__options'][ $k ] = $v; $GLOBALS['__writes'][ $k ] = $a;
	return true;
}
function delete_option( $k ) { unset( $GLOBALS['__options'][ $k ] ); return true; }
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function wp_salt( $s = '' ) { return 'fixture-salt'; }
function wp_date( $f, $ts = null ) { return gmdate( $f, $ts ?? time() ); }
function sn_setting( $k, $d = null ) { return $d; }
function add_action( $hook, $cb, $prio = 10, $args = 1 ) { $GLOBALS['__hooks'][ $hook ] = $cb; }
function wp_next_scheduled() { return true; }
class WP_Error { public function get_error_code() { return 'incorrect_password'; } }
require __DIR__ . '/lib/audit-counts-db.php';
$GLOBALS['wpdb'] = new Audit_Counts_DB();
require dirname( __DIR__ ) . '/inc/audit-log.php';
$today = static fn() => snt_audit_get_counters_impl( 1 )[0];
$fire  = static fn( $hook, ...$args ) => $GLOBALS['__hooks'][ $hook ]( ...$args );

echo "\nGroup: two requests at once\n";
snt_audit_increment_counter_impl( 'wp_admin_unauth_404', '192.0.2.1' );
foreach ( array( 'login_failed' => '192.0.2.2', 'password_reset' => null ) as $type => $ip ) {
	$GLOBALS['__overlap'] = static fn() => snt_audit_increment_counter_impl( $type, $ip, 'login_failed' === $type ? 'mfa_failed' : '' );
	snt_audit_increment_counter_impl( 'wp_admin_unauth_404', '192.0.2.1' );
	ok( 1 === $today()[ $type ], "$type counted while a page request is being counted stays counted" );
}
ok( 3 === $today()['wp_admin_unauth_404'] && 1 === $today()['mfa_failed'] && 2 === $today()['unique_ips_count'], 'and so do that request, the kind of failure and both addresses: ' . json_encode( $today() ) );
$GLOBALS['__overlap'] = static fn() => snt_audit_app_pw_bump( 'failed', 'incorrect_password' );
$fire( 'application_password_did_authenticate' );
$fire( 'application_password_failed_authentication', new WP_Error() );
ok( 1 === $today()['app_password_ok'] && 2 === $today()['app_password_failed'], 'app-password sign-ins are counted the same way: ' . json_encode( $today() ) );

echo "\nGroup: where a count is kept\n";
ok( ! isset( $GLOBALS['__writes']['sn_audit_log_v1'] ) && ! isset( $GLOBALS['__writes']['sn_audit_app_passwords_v1'] ), 'counting a request rewrites no option that holds other counts' );
snt_audit_increment_counter_impl( 'something_else' );
ok( 7 === $today()['login_failed'] + $today()['wp_admin_unauth_404'] + $today()['password_reset'] + $today()['unique_ips_count'], 'a type the log does not know adds nothing' );

echo "\nGroup: counts kept by an earlier version\n";
$d    = static fn( $ago ) => gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
$rows = array( $d( 0 ) => array( 'login_failed' => 4, 'unique_ips_count' => 3 ), $d( 1 ) => array( 'login_failed' => 9, 'lockout_triggered' => 2, 'unique_ips_floor' => true ), $d( 200 ) => array( 'login_failed' => 1 ) );
$GLOBALS['__options']['sn_audit_log_v1']           = array( 'schema_version' => 1, 'created_at' => 1, 'counters' => $rows, 'login_success' => array(), 'changes' => array() );
$GLOBALS['__options']['sn_audit_app_passwords_v1'] = array( $d( 0 ) => array( 'ok' => 5, 'failed' => 0, 'codes' => array() ), $d( 1 ) => array( 'ok' => 6, 'failed' => 7, 'codes' => array() ) );
list( $now, $before ) = snt_audit_get_counters_impl( 2 );
ok( 5 === $now['login_failed'] && 5 === $now['unique_ips_count'] && 6 === $now['app_password_ok'] && false === $now['unique_ips_floor'], 'the day of the update is both together' );
ok( 9 === $before['login_failed'] && 2 === $before['lockout_triggered'] && true === $before['unique_ips_floor'] && 7 === $before['app_password_failed'], 'an earlier day reads as it was' );

echo "\nGroup: the prune\n";
foreach ( array( 'login_failed', 'unique_ips_floor' ) as $type ) { foreach ( array( 90, 91, 200, 300 ) as $ago ) { $GLOBALS['__options'][ 'sn_audit_n_' . $d( $ago ) . '_' . $type ] = '1'; } }
$GLOBALS['__options']['sn_audit_note'] = 'not a count';
$kept = $today();
ok( 3 === snt_audit_prune_impl()['counter_buckets_dropped'], 'it reports days, each once, wherever they were kept (91, 200 and 300 days ago)' );
$names = array_keys( $GLOBALS['__options'] );
ok( in_array( 'sn_audit_n_' . $d( 90 ) . '_login_failed', $names, true ) && array() === preg_grep( '/' . $d( 91 ) . '|' . $d( 200 ) . '|' . $d( 300 ) . '/', $names ) && in_array( 'sn_audit_note', $names, true ), 'the last day of the window stays, older days go, and no other option is touched' );
ok( $kept === $today() && 0 === snt_audit_prune_impl()['counter_buckets_dropped'], 'today is as it was, and a second prune finds nothing' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
