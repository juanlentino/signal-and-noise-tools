<?php
/**
 * inc/resume-engine-rev.php: /resume is rendered again once per engine revision.
 *
 * Run: php tests/resume-engine-rev.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

// ── WP stubs ──
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__options'][ $k ] = $v; return true; }
$GLOBALS['__resyncs'] = 0;
function sn_resume_sync_page() { ++$GLOBALS['__resyncs']; return true; }
function add_action( $hook, $cb ) {}
function current_user_can( $cap ) { return $GLOBALS['__can'] ?? true; }

define( 'SN_RESUME_SLUG', 'resume' );
function sn_page_schedule_overdue( $path ) { return false; } // tests/scheduled-post-direct-writes.php has the other answer.
require_once __DIR__ . '/../inc/resume-engine-rev.php';

// ── version-keyed resume regen ──
echo "\nTest: sn_resume_engine_regen\n";
unset( $GLOBALS['__options']['sn_resume_engine_rev'] );
$n = $GLOBALS['__resyncs'];
$GLOBALS['__can'] = false;
sn_resume_engine_regen();
ok( $GLOBALS['__resyncs'] === $n && ! isset( $GLOBALS['__options']['sn_resume_engine_rev'] ), 'it waits for somebody who can publish pages, as the Spanish page does' );
$GLOBALS['__can'] = true;
sn_resume_engine_regen();
sn_resume_engine_regen();
ok( $GLOBALS['__resyncs'] === $n + 1, 'regen fires once per engine rev' );
ok( SN_RESUME_ENGINE_REV === (int) $GLOBALS['__options']['sn_resume_engine_rev'], 'rev recorded' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
