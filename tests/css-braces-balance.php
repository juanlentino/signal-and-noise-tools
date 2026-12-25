<?php
/**
 * Every stylesheet closes each rule it opens. A missing brace nests every
 * rule after it, and nested they match nothing.
 *
 * Run: php tests/css-braces-balance.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
$root = dirname( __DIR__ );
foreach ( array( 'apps', 'assets', 'blocks' ) as $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$dir", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( 'css' !== $file->getExtension() ) { continue; }
		$css = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( (string) $file ) );
		if ( substr_count( $css, '{' ) === substr_count( $css, '}' ) ) { $pass++; continue; }
		$fail++;
		echo 'FAIL: ' . substr( (string) $file, strlen( $root ) + 1 ) . " opens and closes a different number of rules\n";
	}
}
if ( $pass < 20 ) { $fail++; echo "FAIL: only $pass stylesheets were read\n"; }
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
