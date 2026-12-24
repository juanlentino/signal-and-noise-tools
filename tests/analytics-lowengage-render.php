<?php
/**
 * Tests for snt_analytics_render_lowengage(), the "Pages losing readers" panel, and for the
 * cells of its two siblings on the shared table: Top pages and Custom events.
 * Run: php tests/analytics-lowengage-render.php
 * @since plugin v6.1.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );

function esc_html( $s ) { return $s; }
function esc_attr( $s ) { return $s; }
function esc_html__( $s, $d = '' ) { return $s; }
function esc_attr__( $s, $d = '' ) { return $s; }
function __( $s, $d = '' ) { return $s; }
function number_format_i18n( $n ) { return (string) (int) $n; }
// snt_analytics_fmt_time is defined in analytics-admin-render.php itself — no stub needed.

require_once __DIR__ . '/../inc/analytics-panels.php'; // v8.5.0: renderers emit chrome via the panel primitive
require __DIR__ . '/../inc/analytics-admin-render.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "\nGroup: render_lowengage\n";

ob_start();
snt_analytics_render_lowengage( array( array( 'path' => '/bouncy', 'views' => 60, 'scroll_avg' => 8.0, 'time_avg' => 1500.0 ) ) );
$h = ob_get_clean();
ok( strpos( $h, 'Pages losing readers' ) !== false, 'panel heading present' );
ok( strpos( $h, '/bouncy' ) !== false, 'lists the path' );

unset( $GLOBALS['sn_an_empty_panels'] );
ob_start();
snt_analytics_render_lowengage( array() );
$e = ob_get_clean();
ok( '' === $e, 'empty rows: panel folds instead of rendering inline (D4 §4)' );
$noted = (array) ( $GLOBALS['sn_an_empty_panels'] ?? array() );
ok( 1 === count( $noted ) && 'Pages losing readers' === $noted[0]['title'], 'empty state notes the panel title' );
ok( false !== strpos( $noted[0]['why'], 'readers are sticking around' ), 'empty state carries its copy as the fold why' );
ob_start(); snt_an_flush_empty_fold(); $folded = ob_get_clean();
ok( strpos( $folded, 'sn-an-empty' ) !== false, 'flushed fold still renders the sn-an-empty treatment' );

echo "\nGroup: each figure under its heading, and the rows shown before View all\n";

/** The text of a printed table: rows of cells, the headings first. */
function cells( $html ) {
	preg_match_all( '~<tr>(.*?)</tr>~s', $html, $rows );
	return array_map( static fn( $r ) => array_map( 'strip_tags', preg_split( '~</t[hd]>~', $r, -1, PREG_SPLIT_NO_EMPTY ) ), $rows[1] );
}
function printed( $f, $rows ) { ob_start(); $f( $rows ); return ob_get_clean(); }

$page = array( 'path' => '/a/', 'views' => 60, 'visits' => 41, 'scroll_avg' => 8.4, 'time_avg' => 15000.0 );
ok( array( array( 'Path', 'Views', 'Visits', 'Scroll', 'Time' ), array( '/a/', '60', '41', '8%', '15s' ) ) === cells( printed( 'snt_analytics_render_paths_table', array( $page ) ) ), 'Top pages: five columns, no Google ones without a stored window' );
ok( array( array( 'Page', 'Views', 'Scroll', 'Time' ), array( '/a/', '60', '8%', '15s' ) ) === cells( printed( 'snt_analytics_render_lowengage', array( $page ) ) ), 'Pages losing readers: four columns' );
ok( array( array( 'Event', 'Events', 'Visitors' ), array( 'click', '9', '4' ) ) === cells( printed( 'snt_analytics_render_events_table', array( array( 'name' => 'click', 'events' => 9, 'visitors' => 4 ) ) ) ), 'Custom events: three columns' );
foreach ( array( 'snt_analytics_render_paths_table' => 10, 'snt_analytics_render_lowengage' => 5 ) as $f => $limit ) {
	ok( false === strpos( printed( $f, array_fill( 0, $limit, $page ) ), 'View all' ), "$f: $limit rows need no View all" );
	ok( false !== strpos( printed( $f, array_fill( 0, $limit + 1, $page ) ), 'View all ' . ( $limit + 1 ) ), "$f: one row more does" );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
