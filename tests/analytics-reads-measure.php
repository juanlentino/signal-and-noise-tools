<?php
/**
 * The nightly reads store against the dataset that answers it: with no stored
 * verdict the second generation is read, an answer with no rows at all stores
 * nothing when stored days of its window hold reads, and a quiet new day
 * beside a day with rows, or with no reads stored, is measured with none.
 * Run: php tests/analytics-reads-measure.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );
const SN_ANALYTICS_DATASET = 'sn_pageviews';
function add_action() {}
function add_filter() {}
function __( $s ) { return $s; }
$GLOBALS['__opt'] = array(); // sn_analytics_v2_verified is never stored in this suite.
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['__opt'][ $k ] = $v; return true; }
function sn_analytics_site_tz_name() { return 'America/New_York'; }
function sn_analytics_rollup_class_select() { return "'human'"; }
$GLOBALS['__q'] = array(); $GLOBALS['__rows'] = array();
function sn_analytics_query( $sql ) {
	$GLOBALS['__q'][] = $sql;
	return false !== strpos( $sql, 'FROM sn_pageviews_v2 ' ) ? $GLOBALS['__rows'] : array(); // the legacy dataset answers no rows.
}
require __DIR__ . '/../inc/analytics-generation.php';
require __DIR__ . '/../inc/analytics-reads.php';

$log = tempnam( sys_get_temp_dir(), 'snlog' );
ini_set( 'log_errors', '1' );
ini_set( 'error_log', $log );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
$row  = static fn( $day, $path ) => array( 'day' => $day, 'vid' => 'a', 'path' => $path, 'class' => 'human', 'time_ms' => 20000, 'scrolled' => 0, 'custom' => 0, 'views' => 1 );
$held = array( '2026-12-20' => array( '/notes/a/' => array( 'human' => 3 ) ), '2026-12-21' => array( '/notes/b/' => array( 'human' => 1 ) ) );
$run  = static function ( array $stored, array $rows ) {
	$GLOBALS['__q']    = array();
	$GLOBALS['__rows'] = $rows;
	$GLOBALS['__opt'][ SN_ANALYTICS_READS_OPTION ] = $stored;
	$done = sn_analytics_reads_measure( '2026-12-20', '2026-12-23' );
	return array( $done, $GLOBALS['__opt'][ SN_ANALYTICS_READS_OPTION ] );
};

echo "Group: no stored verdict\n";
list( $done, $store ) = $run( $held, array( $row( '2026-12-20', '/notes/a/' ), $row( '2026-12-22', '/notes/c/' ) ) );
ok( 1 === count( $GLOBALS['__q'] ) && false !== strpos( $GLOBALS['__q'][0], 'FROM sn_pageviews_v2 ' ), 'the window is read from the second generation' );
ok( true === $done && 1 === ( $store['2026-12-20']['/notes/a/']['human'] ?? null ) && 1 === ( $store['2026-12-22']['/notes/c/']['human'] ?? null ), 'its reads are stored, not "measured with none"' );
ok( array() === $store['2026-12-21'], 'a covered day with no row beside days that have some is measured with none, as before' );
list( $done, $store ) = $run( array( '2026-12-20' => $held['2026-12-20'] ), array( $row( '2026-12-20', '/notes/a/' ) ) );
ok( true === $done && array() === ( $store['2026-12-21'] ?? null ) && array() === ( $store['2026-12-22'] ?? null ), 'a quiet new day beside a day with rows is measured with none' );

echo "\nGroup: an answer with no rows at all\n";
list( $done, $store ) = $run( $held, array() );
ok( $held['2026-12-20'] === $store['2026-12-20'] && $held['2026-12-21'] === $store['2026-12-21'], 'the stored days that hold reads stay as they were' );
ok( false === $done && $held === $store, 'and a day not stored yet stays not measured' );
$said = (string) file_get_contents( $log );
ok( false !== strpos( $said, '2026-12-20, 2026-12-21' ) && false === strpos( $said, '2026-12-22' ), 'and the log names the days it kept' );
file_put_contents( $log, '' );
list( $done, $store ) = $run( array( '2026-12-20' => array(), '2026-12-21' => array() ), array() );
ok( true === $done && array_fill_keys( array( '2026-12-20', '2026-12-21', '2026-12-22' ), array() ) === $store, 'a quiet window with no reads stored: every day measured with none' );
ok( '' === (string) file_get_contents( $log ), 'and nothing to log' );
unlink( $log );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
