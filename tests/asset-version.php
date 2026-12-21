<?php
/**
 * Tests: front-end asset URLs carry a file timestamp.
 *
 * snt_asset_ver() answers a file's modification time, and every enqueue,
 * register or hand-built `?ver=` under inc/ that passes SNT_VERSION sits in a
 * file named on the admin and editor list below. A new call site fails here
 * until it is given the timestamp or named on that list.
 *
 * Run: php tests/asset-version.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SNT_VERSION', '2026.1.1-test' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }
function add_action() {}
function add_filter() {}
function plugins_url( $rel, $file ) { return 'https://example.test/wp-content/plugins/snt/' . $rel; }

require_once __DIR__ . '/lib/inc-population.php';
require_once __DIR__ . '/../inc/asset-ver.php';
$root = dirname( __DIR__ ) . '/';
define( 'SNT_PATH', $root );

echo "Group: the helper answers the file's own timestamp\n";
$real = $root . 'assets/colophon-front.css';
ok( is_file( $real ) && (string) filemtime( $real ) === snt_asset_ver( $real ), 'an existing file answers its modification time, as a string' );
ok( 'sn' === snt_asset_ver( $root . 'assets/not-a-file.css' ) && 'sn' === snt_asset_ver( '' ) && 'sn' === snt_asset_ver( null ), 'a missing file or an empty path answers the fixed fallback' );
ok( 1 === preg_match( '/^[0-9]+$/', snt_asset_ver( $real ) ) && SNT_VERSION !== snt_asset_ver( $real ), 'the answer is digits only' );

echo "\nGroup: the verify page builds its asset URLs the same way\n";
require_once __DIR__ . '/../inc/provenance-verify.php';
$rel = 'assets/js/prov-verify.js';
ok( is_file( $root . $rel ) && 'https://example.test/wp-content/plugins/snt/' . $rel . '?ver=' . filemtime( $root . $rel ) === sn_prov_verify_asset_url( $rel ), 'sn_prov_verify_asset_url() appends the file timestamp' );

echo "\nGroup: every call site under inc/ is classified\n";
// Files whose assets load in wp-admin, the block editor or an OpenStation
// window only. They keep SNT_VERSION.
$admin = array(
	'ability-run-client.php', 'admin-heartbeat.php', 'admin-menu.php', 'audit-log-admin.php', 'command-palette.php',
	'cron-dashboard-admin.php', 'dash-widget.php', 'dash-widgets-render.php', 'desktop-mode-assets.php',
	'desktop-mode-dock.php', 'desktop-mode-dropzone.php', 'editor-assets.php',
	'editor-change-label.php', 'machine-readers-admin.php', 'ml-candidates-ui.php', 'openstation-host-assets.php', 'openstation-preferences.php',
	'post-settings.php', 'pre-publish-gate.php', 'provenance-admin-fieldsets-parts.php', 'uptime-status-widget.php',
);
$hits = array();
foreach ( snt_test_inc_files( '*.php' ) as $file ) {
	$src = (string) file_get_contents( $file );
	preg_match_all( '/wp_(?:enqueue|register)_(?:style|script)\s*\((.*?)\)\s*;/s', $src, $calls );
	$versioned = array_filter( $calls[1], static function ( $args ) { return false !== strpos( $args, 'SNT_VERSION' ); } );
	if ( array() !== $versioned || 1 === preg_match( '/ver=[\'"]\s*\.\s*(?:rawurlencode\(\s*)?(?:\(string\)\s*)?SNT_VERSION/', $src ) ) {
		$hits[] = basename( $file );
	}
}
sort( $hits );
ok( count( $hits ) >= 15, 'the sweep is not vacuous (' . count( $hits ) . ' files pass SNT_VERSION to an asset)' );
$public = array_values( array_diff( $hits, $admin ) );
ok( array() === $public, 'no file outside the admin and editor list passes SNT_VERSION to an asset' . ( $public ? ': ' . implode( ', ', $public ) : '' ) );
$stale = array_values( array_diff( $admin, $hits ) );
ok( array() === $stale, 'every file on the list still does' . ( $stale ? ' (stale: ' . implode( ', ', $stale ) . ')' : '' ) );

echo "\nGroup: the two handles of live-now.js\n";
$live = (string) file_get_contents( $root . 'inc/analytics-live.php' );
ok( false !== strpos( $live, "\$ver = snt_asset_ver( SNT_PATH . 'assets/live-now.js' );" ) && false !== strpos( $live, "'sn-live-now', \$src, array(), \$ver," ), 'the public handle carries the file timestamp' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
