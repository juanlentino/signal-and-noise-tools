<?php
/**
 * A server-painted table is cards on a phone: the kit puts OpenStation's
 * `stack-on-phone` attribute on it (1.1.16, WordPress/openstation #981).
 *
 * Run: php tests/kit-table-stack-on-phone.php
 */

require_once __DIR__ . '/lib/os-leaf-harness.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$cols = array( array( 'key' => 'name', 'label' => 'Name' ) );
$on   = snt_kit_table( $cols, array( array( 'name' => 'a' ) ), array( 'stack_on_phone' => true ) );
ok( 1 === preg_match( '/<os-table\b[^>]*\sstack-on-phone(?:[\s=>])/', $on ), 'stack_on_phone emits the native attribute' );
$bare = snt_kit_table( $cols, array( array( 'name' => 'a' ) ) );
ok( 1 === preg_match( '/<os-table\b[^>]*\sstack-on-phone(?:[\s=>])/', $bare ), 'a table that does not say is cards on a phone too (the default, 2026-10-25)' );
$off = snt_kit_table( $cols, array( array( 'name' => 'a' ) ), array( 'stack_on_phone' => false ) );
ok( false === strpos( $off, 'stack-on-phone' ), "'stack_on_phone' => false keeps the grid" );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
