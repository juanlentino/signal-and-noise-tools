<?php
/**
 * inc/plugin-footprint.php: the size of the plugin folder per top-level entry,
 * and the Site Health panel that shows it.
 *
 * Run: php tests/plugin-footprint.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );
function __( $s, $d = '' ) { return $s; }
function add_filter( $hook, $cb ) { $GLOBALS['__hooks'][ $hook ] = $cb; }
function size_format( $bytes, $decimals = 0 ) { $GLOBALS['__decimals'][] = $decimals; return $bytes . ' B'; }
// Core's walk. It uses the stored transient only when no cache array is given,
// and answers null when it runs out of time; the folder "slow" plays that part.
function recurse_dirsize( $dir, $exclude = null, $max = null, &$cache = null ) {
	$GLOBALS['__cache_given'][] = is_array( $cache );
	if ( 'slow' === basename( $dir ) ) { return null; }
	$n = 0;
	foreach ( array_diff( scandir( $dir ), array( '.', '..' ) ) as $f ) { $n += is_dir( "$dir/$f" ) ? recurse_dirsize( "$dir/$f", null, null, $cache ) : filesize( "$dir/$f" ); }
	return $n;
}
require __DIR__ . '/../inc/plugin-footprint.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$b = sys_get_temp_dir() . '/snt-footprint-' . getmypid();
mkdir( "$b/.git/objects", 0777, true );
mkdir( "$b/empty" );
file_put_contents( "$b/.git/objects/x", str_repeat( 'x', 2048 ) );
file_put_contents( "$b/main.php", str_repeat( 'y', 100 ) );
$panel = static fn( $dir ) => $GLOBALS['__hooks']['debug_information']( array( 'core' => 1 ), $dir );

ok( array( '.git' => 2048, 'empty' => 0, 'main.php' => 100 ) === sn_footprint_sizes( $b ), 'every entry with its whole size, dotfiles included; an empty folder is 0' );
ok( ! in_array( false, $GLOBALS['__cache_given'], true ), 'core is always given a cache array, so its stored sizes are neither read nor written' );
$info   = $panel( "$b/" );
$fields = $info['snt_footprint']['fields'];
ok( 1 === $info['core'] && '2148 B' === $fields['total_size']['value'], 'the panel joins the others and carries the total' );
ok( array( 1 ) === array_values( array_unique( $GLOBALS['__decimals'] ) ), 'sizes are written with one decimal' );
ok( '.git' === $fields['entry__git']['label'] && '2048 B' === $fields['entry__git']['value'] && true === $fields['entry__git']['private'], 'an entry is named, sized and private' );
ok( empty( $fields['total_size']['private'] ), 'the total is not private' );
ok( is_file( "$b/.git/objects/x" ) && is_file( "$b/main.php" ), 'measuring leaves every file in place' );

mkdir( "$b/slow" );
$fields = $panel( $b )['snt_footprint']['fields'];
ok( 'Not available' === $fields['entry_slow']['value'] && 'Not available' === $fields['total_size']['value'], 'no figure for one folder: that row and the total say so, never 0' );
ok( '100 B' === $fields['entry_main_php']['value'], 'the entries that were measured keep their size' );
ok( array() === sn_footprint_sizes( "$b/none" ) && 'Not available' === sn_footprint_text( array() ), 'a folder that is not there has no entries and no total' );

unlink( "$b/.git/objects/x" ); unlink( "$b/main.php" );
foreach ( array( '.git/objects', '.git', 'empty', 'slow', '' ) as $d ) { rmdir( rtrim( "$b/$d", '/' ) ); }

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
