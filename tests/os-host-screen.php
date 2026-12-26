<?php
/**
 * What the reader has on screen in an S&N window outlives a repaint: the open
 * entry of each strip. Runs assets/os-host.js
 * under node (tests/js/os-host-screen.js). CLI-only.
 *
 * Run: php tests/os-host-screen.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$raw = (string) shell_exec( 'node ' . escapeshellarg( __DIR__ . '/js/os-host-screen.js' ) . ' 2>&1' );
$got = json_decode( $raw, true );
ok( is_array( $got ), 'assets/os-host.js runs under node' . ( is_array( $got ) ? '' : ': ' . trim( $raw ) ) );
$is = static fn( $key, $want ) => $want === ( $got[ $key ] ?? null );

echo "\nThe open entry of a strip\n";
ok( $is( 'bar', 'general' ) && $is( 'barRoles', true ), 'a repaint on the same sub-tab leaves that sub-tab marked open and reachable by keyboard' );
ok( $is( 'earlyUntouched', true ), 'a strip whose component is not loaded yet is left alone: a value written to it would hide the component\'s own' );
ok( $is( 'sectionAfterSave', 'social' ), 'after a save the section the reader had open is open' );
ok( $is( 'sectionAfterRefusal', 'social' ), 'after a refused save too' );
ok( $is( 'sectionAfterLink', 'identity' ), 'a link that names a section opens that section' );
ok( $is( 'sectionAfterVisit', 'identity' ), 'coming back from another sub-tab opens the first section' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
