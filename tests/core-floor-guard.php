<?php
/**
 * On a WordPress older than the header's `Requires at least`, the plugin
 * loads nothing and says why. It boots the REAL main file.
 *
 * Why a header is not enough: the self-updater's offer carries the INSTALLED
 * copy's `requires` (inc/wp-update-integration-fetch-parts.php reads its own
 * header), so a site on 7.0 or 7.1 running the release before the floor moved
 * is still offered this one with `requires: 7.0`. Core's single-plugin update
 * (Plugin_Upgrader::upgrade(), read at 7.2.0) does not run check_package(),
 * so the new code can land on an old core and stay active. Its modules call
 * WP_Ability::prepare_input() and wp_prepare_json_value_for_client() with no
 * fallback: without this guard that is a fatal the first time a door is used.
 *
 * Pinned: below the floor the main file registers one admin notice and
 * returns before a single module, constant or other hook; at and above the
 * floor it goes on. The floor is read from the header, the one place
 * tests/manifest-floor.php pins.
 *
 * Run: php tests/core-floor-guard.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

final class SNT_Guard_Passed extends Exception {}

$GLOBALS['wp_version'] = '7.1.4';
foreach ( $argv as $arg ) { if ( 0 === strpos( $arg, '--core=' ) ) { $GLOBALS['wp_version'] = substr( $arg, 7 ); $GLOBALS['__child'] = true; } }
$GLOBALS['__hooks'] = array(); $GLOBALS['__notices'] = array(); $GLOBALS['__can'] = true;

// Core's own functions, as far as the first lines of the main file reach.
function get_file_data( $file, $headers ) {
	$head = (string) file_get_contents( $file, false, null, 0, 8192 );
	$out  = array();
	foreach ( $headers as $key => $label ) { $out[ $key ] = preg_match( '/^[ \t\/*#@]*' . preg_quote( $label, '/' ) . ':(.*)$/mi', $head, $m ) ? trim( $m[1] ) : ''; }
	return $out;
}
function is_wp_version_compatible( $required ) { list( $v ) = explode( '-', $GLOBALS['wp_version'] ); return empty( $required ) || version_compare( $v, $required, '>=' ); }
function get_bloginfo( $what ) { return 'version' === $what ? $GLOBALS['wp_version'] : ''; }
function add_action( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__hooks'][] = array( $hook, $cb ); }
function add_filter( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__hooks'][] = array( $hook, $cb ); }
function current_user_can( $cap ) { $GLOBALS['__asked'] = $cap; return $GLOBALS['__can']; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function wp_admin_notice( $message, $args = array() ) { $GLOBALS['__notices'][] = array( $message, $args ); }
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.test/wp-content/plugins/signal-and-noise-tools/'; }
// The first thing the main file does once it is past the guard. Reaching it is the "went on" signal.
function get_option( $k, $d = false ) { throw new SNT_Guard_Passed( $k ); }

$main = dirname( __DIR__ ) . '/signal-and-noise-tools.php';
$went_on = false;
try { require $main; } catch ( SNT_Guard_Passed $e ) { $went_on = true; }

if ( ! empty( $GLOBALS['__child'] ) ) { echo $went_on ? 'WENT_ON' : 'STOPPED'; exit( 0 ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

$floor = get_file_data( $main, array( 'r' => 'Requires at least' ) )['r'];
echo "WordPress 7.1.4 under a header that requires $floor\n";
ok( ! $went_on, 'the main file returned at the guard: it never reached its first option read' );
ok( array( 'admin_notices' ) === array_column( $GLOBALS['__hooks'], 0 ), 'one hook was registered, admin_notices, and no other action or filter' );
$mine = array_values( array_filter( get_included_files(), static fn( $f ) => 0 === strpos( $f, dirname( __DIR__ ) . '/' ) && __FILE__ !== $f ) );
ok( array( $main ) === $mine, 'no module was loaded: the main file is the only plugin file PHP included' );
ok( ! defined( 'SNT_PATH' ) && ! defined( 'SNT_VERSION' ), 'no plugin constant was defined, so nothing downstream can mistake the plugin for loaded' );
$fns = array_filter( get_defined_functions()['user'], static fn( $f ) => 1 === preg_match( '/^(sn_|snt_)/', $f ) );
ok( array() === $fns, 'no plugin function was declared' );

if ( isset( $GLOBALS['__hooks'][0][1] ) ) { $GLOBALS['__hooks'][0][1](); }
$n = $GLOBALS['__notices'][0] ?? array( '', array() );
$want = "Signal & Noise Tools is not running. It requires WordPress $floor or later and this site runs WordPress 7.1.4. Update WordPress first: the plugin starts again by itself once WordPress is $floor or later. Until then none of its features run and it cannot check for its own updates.";
ok( 1 === count( $GLOBALS['__notices'] ) && esc_html( $want ) === $n[0], 'the notice says what is required, what is running and what to do: ' . html_entity_decode( $n[0], ENT_QUOTES ) );
ok( $n[0] === strip_tags( $n[0] ), 'the notice is plain text' );
ok( 'error' === ( $n[1]['type'] ?? '' ) && 'alert' === ( $n[1]['attributes']['role'] ?? '' ), 'it is an error notice with role="alert": the words carry the meaning, the role announces it' );
$GLOBALS['__notices'] = array(); $GLOBALS['__can'] = false;
if ( isset( $GLOBALS['__hooks'][0][1] ) ) { $GLOBALS['__hooks'][0][1](); }
ok( array() === $GLOBALS['__notices'] && 'update_core' === ( $GLOBALS['__asked'] ?? '' ), 'it is shown only to a user who can update WordPress' );

echo "The floor itself\n";
ok( 1 === preg_match( '/^\d+\.\d+$/', $floor ), "the floor comes from the header's Requires at least ($floor), the value tests/manifest-floor.php pins" );
$run = static fn( $v ) => trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( "--core=$v" ) . ' 2>&1' ) );
foreach ( array( '7.0.9' => 'STOPPED', '7.1' => 'STOPPED', "$floor" => 'WENT_ON', "$floor.0" => 'WENT_ON', "$floor-RC1" => 'WENT_ON', '7.3.1' => 'WENT_ON', '8.0' => 'WENT_ON' ) as $v => $expect ) {
	$got = $run( $v );
	ok( $expect === $got, "WordPress $v: " . ( 'WENT_ON' === $expect ? 'the plugin loads' : 'the plugin stops at the guard' ) . ( $expect === $got ? '' : " [got $got]" ) );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
