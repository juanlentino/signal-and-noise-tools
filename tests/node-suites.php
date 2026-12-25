<?php
/**
 * Run every tests/*.cjs file in Node: each drives a real script from assets/
 * under a fake document. A file passes when Node exits 0 and the last line it
 * printed is its verdict, "PASS: ..." or "Result: N passed, 0 failed.", so a
 * crash or an early exit is red. A new tests/*.cjs file needs no wrapper.
 *
 * Run: php tests/node-suites.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$files = glob( __DIR__ . '/*.cjs' );
ok( count( $files ) >= 10, 'at least the ten Node suites are here (' . count( $files ) . ')' );
foreach ( $files as $file ) {
	$lines = array(); $code = 1;
	exec( 'node ' . escapeshellarg( $file ) . ' 2>&1', $lines, $code );
	$out = implode( "\n", $lines );
	$ok  = 0 === $code && 1 === preg_match( '/^(PASS: .+|Result: [1-9]\d* passed, 0 failed\.)\s*\z/m', $out );
	ok( $ok, basename( $file ) );
	if ( ! $ok ) { echo $out, "\n"; }
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
