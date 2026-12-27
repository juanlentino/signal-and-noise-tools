<?php
/**
 * What the reader has on screen in an S&N window outlives a repaint: the open
 * entry of each strip; and what belongs to a screen ends with it: the answer
 * to a write, and the scroll position. Runs assets/os-host.js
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
ok( $is( 'linkedSectionAfterSave', 'social' ) && $is( 'linkedSectionAfterRefresh', 'social' ), '   ...and it stays open after a save and after a refresh' );
ok( $is( 'sectionAfterVisit', 'identity' ), 'coming back from another sub-tab opens the first section' );

echo "\nThe answer to a write\n";
ok( $is( 'answerShown', true ) && $is( 'answerLeft', true ), 'it shows where the write was made, and opening another tab ends it' );
ok( $is( 'answerStays', true ), 'choosing the tab that is already open does not' );
ok( $is( 'answerStaysGone', true ), 'a later repaint of that tab does not bring it back' );
ok( $is( 'nextAnswerShown', true ), 'the next write in the same words shows its own' );
ok( $is( 'leafNoticeStays', true ), 'a notice the leaf itself paints is not touched' );

echo "\nWhere a screen starts\n";
ok( $is( 'newTab', 0 ) && $is( 'newSubTab', 0 ), 'a newly opened tab or sub-tab starts at the top' );
ok( $is( 'repaint', 900 ) && $is( 'saveInPlace', 900 ) && $is( 'sameTab', 900 ), 'a repaint, a save, or the tab that is already open does not move the page' );
ok( $is( 'linkLands', '0 sn-sec-social' ), 'a link to a place on another sub-tab goes to that place' );
ok( $is( 'outside', 40 ), 'nothing outside the window is scrolled' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
