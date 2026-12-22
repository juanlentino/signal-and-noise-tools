<?php
/**
 * .github/scripts/scan-finished.sh: the security job passes only on the
 * results of a finished scan.
 * Run: php tests/ci-scan-finished.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { echo "PASS: $m\n"; $pass++; } else { echo "FAIL: $m\n"; $fail++; } }

/** The script's exit code for a results file with this content (null: no file). */
function finished( $content ) {
	$file = tempnam( sys_get_temp_dir(), 'scan' );
	if ( null === $content ) { unlink( $file ); } else { file_put_contents( $file, $content ); }
	exec( 'bash ' . escapeshellarg( __DIR__ . '/../.github/scripts/scan-finished.sh' ) . ' ' . escapeshellarg( $file ) . ' 2>&1', $out, $code );
	if ( null !== $content ) { unlink( $file ); }
	return $code;
}

if ( '' === trim( (string) shell_exec( 'command -v jq' ) ) ) {
	echo "SKIP: jq not installed\n";
	exit( 0 );
}

$done = array( 'findings' => array(), 'analysis_summary' => array( 'files_reviewed' => 3, 'review_completed' => true ) );

ok( 0 === finished( json_encode( $done ) ), 'a finished scan with no findings passes' );
ok( 0 === finished( json_encode( array( 'findings' => array( array( 'severity' => 'HIGH' ) ) ) + $done ) ), 'a finished scan with findings passes: this step judges the scan, not the findings' );
ok( 0 === finished( json_encode( array( 'findings' => array(), 'analysis_summary' => new stdClass() ) ) ), 'a finished scan that leaves out its summary passes' );
ok( 1 === finished( json_encode( array( 'error' => 'Security audit failed: 401' ) ) ), 'an error result fails' );
ok( 1 === finished( json_encode( array( 'error' => 'x' ) + $done ) ), 'an error beside findings fails' );
ok( 1 === finished( json_encode( array( 'findings' => array(), 'analysis_summary' => array( 'review_completed' => false ) ) ) ), 'the empty result the action writes for an unreadable answer fails' );
ok( 1 === finished( '{}' ), 'a result with no findings list fails' );
ok( 1 === finished( '' ), 'an empty file fails' );
ok( 1 === finished( 'not json' ), 'a file that is not JSON fails' );
ok( 1 === finished( null ), 'a missing file fails: the scan was skipped' );

$yml = (string) file_get_contents( __DIR__ . '/../.github/workflows/security-review.yml' );
$scan = strpos( $yml, 'uses: anthropics/claude-code-security-review@' );
$step = strpos( $yml, 'run: bash .github/scripts/scan-finished.sh claudecode-results.json' );
ok( false !== $scan && false !== $step && $step > $scan, 'the security job runs the script after the scan' );
ok( 1 === preg_match( "/^\s+run-every-commit: 'true'$/m", $yml ), 'every push is scanned: a skipped scan leaves no results' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
