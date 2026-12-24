<?php
/**
 * Tests: the dark palette a reader chooses applies on screen only.
 *
 * The site's dark switch is an attribute on the root element, and a print keeps
 * it. Every public style sheet of the plugin therefore declares that palette
 * inside a plain `@media screen { }`, as the theme does, so a page prints in
 * light colors.
 *
 * Run: php tests/front-dark-on-screen-only.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

/** Whether the text names the chosen dark palette, with any quotes or none, with or without spaces. */
function sn_names_dark( $css ) {
	return 1 === preg_match( '/\[\s*data-theme\s*=\s*["\']?dark["\']?\s*\]/i', $css );
}

/** The sheet without its comments and without what stands inside `@media screen`. */
function sn_outside_screen( $css ) {
	$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	return (string) preg_replace( '/@media\s+screen\s*(\{(?:[^{}]++|(?1))*\})/', '', $css );
}

$root  = realpath( __DIR__ . '/..' );
$seen  = array();
$files = new AppendIterator();
foreach ( array( 'assets', 'apps', 'blocks' ) as $dir ) {
	$files->append( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $dir, FilesystemIterator::SKIP_DOTS ) ) );
}
foreach ( $files as $file ) {
	if ( 'css' !== $file->getExtension() ) { continue; }
	$css = (string) file_get_contents( $file->getPathname() );
	if ( ! sn_names_dark( (string) preg_replace( '#/\*.*?\*/#s', '', $css ) ) ) { continue; }
	$short  = substr( $file->getPathname(), strlen( $root ) + 1 );
	$seen[] = $short;
	ok( ! sn_names_dark( sn_outside_screen( $css ) ), "$short: the chosen dark palette stands inside @media screen" );
}
ok( count( $seen ) >= 3, count( $seen ) . ' style sheets with a chosen dark palette were read (floor 3)' );

// The reader of the sheet sees what it should: a palette outside fails, one inside does not.
foreach ( array( '[data-theme="dark"]', "[data-theme='dark']", '[data-theme=dark]', '[ data-theme = "dark" ]' ) as $sel ) {
	ok( sn_names_dark( sn_outside_screen( "@media print{a{b:c}}:root{$sel}{--x:1}" ) ), "a palette outside @media screen is found, written $sel" );
}
ok( ! sn_names_dark( sn_outside_screen( '@media screen{:root[data-theme="dark"]{--x:1}a{b:c}}' ) ), 'a palette inside it is not' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
