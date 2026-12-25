<?php
/**
 * One-time removal of what the retired Plausible Stats integration stored
 * (inc/migrate-orphan-options.php).
 *
 * Mirrors the sn_webhooks_migrate_autoload pattern (sentinel-gated admin_init
 * migration): runs once, deletes the DB orphan, sets a sentinel, idempotent
 * on re-run. Self-contained option-store stubs (no WP load).
 *
 * @since 5.0.0
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );
$GLOBALS['__test_options'] = array();
$GLOBALS['__gone'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__test_options'] ) ? $GLOBALS['__test_options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__test_options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__test_options'][ $k ] ); return true; }
function delete_transient( $k ) { $GLOBALS['__gone'][] = $k; return true; }
function wp_clear_scheduled_hook( $h ) { $GLOBALS['__gone'][] = $h; return 0; }
function add_action() {}

$pass = 0; $fail = 0;
function oo_eq( $expected, $actual, $msg ) {
	global $pass, $fail;
	if ( $expected === $actual ) { $pass++; echo "PASS: $msg\n"; }
	else { $fail++; echo "FAIL: $msg (exp " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n"; }
}

require dirname( __DIR__ ) . '/inc/migrate-orphan-options.php';

// Seed what the integration stored, then run the cleanup.
$GLOBALS['__test_options']['sn_plausible_stats_token'] = 'x';
sn_migrate_remove_plausible_orphans();
oo_eq( false, array_key_exists( 'sn_plausible_stats_token', $GLOBALS['__test_options'] ), 'stored option deleted' );
oo_eq( array( 'sn_plausible_dashboard_v4', 'sn_plausible_realtime_v3', 'sn_plausible_last_error', 'sn_plausible_refresh_dashboard', 'sn_plausible_refresh_realtime' ), $GLOBALS['__gone'], 'three transients and two cron hooks cleared' );
oo_eq( 1, $GLOBALS['__test_options']['sn_plausible_orphans_removed_v6'] ?? null, 'sentinel set after the cleanup' );

// With the sentinel present a second run returns early and deletes nothing.
$GLOBALS['__test_options']['sn_plausible_stats_token'] = 'x';
sn_migrate_remove_plausible_orphans();
oo_eq( true, array_key_exists( 'sn_plausible_stats_token', $GLOBALS['__test_options'] ), 'idempotent: sentinel gates re-run (no second delete)' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
