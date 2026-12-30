<?php
/**
 * A stored day names at most 500 paths, sources or campaigns; the rest are one row.
 *
 * The four writers run for real over a $wpdb that keeps what it is sent. The names
 * with the most views stay, the site's own pages always do, a coded link comes
 * before any other address, and the views and visits of the day add up as before.
 *
 * Run: php tests/rollup-cap.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'DAY_IN_SECONDS', 86400 );
function add_action() {} function add_filter() {}
function get_option( $k, $d = false ) { return $d; }
function update_option() { return true; }
function sn_analytics_config() { return true; }
/** The site: the home page, /notes, and as many pages as a case asks for. */
function snt_arows_real_paths() { ++$GLOBALS['lists']; return array( '/' => true, '/notes' => true, '/notes/quiet' => true ) + array_fill_keys( $GLOBALS['pages'], true ); }
$GLOBALS['pages'] = array(); $GLOBALS['lists'] = 0;

$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_'; public $last_error = ''; public $rows = array(); public $asked = array(); private $row = array();
	public function prepare( $q, ...$a ) {
		if ( 0 !== strpos( $q, 'INSERT' ) ) { $this->asked[] = $q; return $q; }
		preg_match( '/\(([^)]*)\) VALUES (.*) ON DUPLICATE/s', $q, $m );
		$this->row = array(); $i = 0;
		foreach ( explode( '), (', trim( $m[2], '()' ) ) as $slots ) {
			$vals = array_map( static function ( $s ) use ( &$i, $a ) { return 'NULL' === $s ? null : $a[0][ $i++ ]; }, explode( ', ', $slots ) );
			$this->row[] = array_combine( explode( ', ', $m[1] ), $vals );
		}
		return $q;
	}
	public function query( $q ) { $this->rows = array_merge( $this->rows, $this->row ); return count( $this->row ); }
	public function get_results( $q ) { return array(); }
};
foreach ( array( 'analytics-derive', 'link-codes', 'analytics-rollup', 'analytics-dims', 'analytics-pageroles', 'analytics-utm', 'analytics-read' ) as $f ) {
	require_once dirname( __DIR__ ) . "/inc/$f.php";
}

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m" . ( '' === $got ? '' : " (got: $got)" ) . "\n"; } }
/** The rows a writer stores for these. */
function stored( $writer, array $rows, ...$more ) { $GLOBALS['wpdb']->rows = array(); $GLOBALS['sent'] = $writer( $rows, ...$more ); return $GLOBALS['wpdb']->rows; }
$only = static fn( array $rows, array $where ) => array_values( array_filter( $rows, static fn( $r ) => $where === array_intersect_key( $r, $where ) ) );
$sum  = static fn( array $rows ) => array( array_sum( array_column( $rows, 'views' ) ), array_sum( array_column( $rows, 'visits' ) ) );

$d    = '2026-12-01';
$pv   = static fn( $path, $views, $class = 'human', array $more = array() ) => $more + array( 'day' => '2026-12-01', 'path' => $path, 'class' => $class, 'views' => $views, 'visits' => 1, 'scroll_events' => 1, 'scroll_sum' => 25, 'time_sum' => 1000, 'time_events' => 1, 'pageview_visits' => 1 );
$made = static fn( $n, $views = 2 ) => array_map( static fn( $i ) => $pv( sprintf( '/made-%04d', $i ), $views ), range( 1, $n ) );

echo "Group: paths\n";
$rows = stored( 'sn_analytics_rollup_upsert', $made( 500 ) );
ok( 500 === count( $rows ) && array() === $only( $rows, array( 'path' => '(other)' ) ) && 0 === $GLOBALS['lists'], 'a day of 500 paths is stored as it is, and the site\'s pages are not listed for it' );
$given = array_merge( $made( 501 ), array( $pv( '/notes/', 1 ), $pv( '/', 1 ), $pv( '/r/hera', 1 ), $pv( '/read-a-lot', 90 ), $pv( '/made-0001', 4, 'bot' ), $pv( '/made-0002', 4, 'human', array( 'day' => '2026-11-30' ) ) ) );
$rows  = stored( 'sn_analytics_rollup_upsert', $given );
$day   = $only( $rows, array( 'day' => $d, 'class' => 'human' ) );
$other = $only( $day, array( 'path' => '(other)' ) );
ok( 501 === count( $day ) && 1 === count( $other ), 'a day of 505 paths is stored as 500 and one "(other)" row', count( $day ) . ' rows' );
ok( array( 10, 5 ) === $sum( $other ) && $sum( $rows ) === $sum( $given ), '   ...which holds the other five, so the day adds up', implode( '/', $sum( $other ) ) );
ok( array( '/read-a-lot', '/notes/', '/', '/r/hera' ) === array_values( array_intersect( array( '/read-a-lot', '/notes/', '/', '/r/hera' ), array_column( $day, 'path' ) ) ), 'the path with the most views, the site\'s own pages and the coded link keep their names' );
$names = array_column( $day, 'path' );
ok( in_array( '/made-0496', $names, true ) && ! in_array( '/made-0497', $names, true ), 'of the paths with as many views the first in the answer stay, so two runs name the same ones' );
ok( 1 === count( $only( $rows, array( 'class' => 'bot' ) ) ) && 1 === count( $only( $rows, array( 'day' => '2026-11-30' ) ) ), 'another class and another day have a count of their own' );
ok( array( 5, '5000.0000', 5, '1000.00' ) === array( $other[0]['scroll_events'] ?? null, $other[0]['time_sum'] ?? null, $other[0]['pageview_visits'] ?? null, $other[0]['time_avg'] ?? null ), 'its reading figures are the sums and the averages of its paths' );
$rows = stored( 'sn_analytics_rollup_upsert', array_merge( $made( 600 ), array( $pv( '/notes//', 1 ), $pv( '/notes?a', 1 ) ) ) );
ok( array() === array_intersect( array( '/notes//', '/notes?a' ), array_column( $rows, 'path' ) ), 'a path is the site\'s own only as written, with or without its last slash' );
$GLOBALS['pages'] = array_map( static fn( $i ) => "/page-$i", range( 1, 510 ) );
$rows = stored( 'sn_analytics_rollup_upsert', array_merge( $made( 5 ), array_map( static fn( $p ) => $pv( $p, 1 ), $GLOBALS['pages'] ) ) );
ok( 511 === count( $rows ) && array() === array_diff( $GLOBALS['pages'], array_column( $rows, 'path' ) ), 'more than 500 pages of the site\'s own all keep their names', (string) count( $rows ) );
$GLOBALS['pages'] = array();

echo "\nGroup: sources, page roles, campaigns\n";
$dim   = static fn( $dim, $value, $views ) => array( 'day' => '2026-12-01', 'dim' => $dim, 'value' => $value, 'class' => 'human', 'views' => $views, 'visits' => 1 );
$given = array_merge( array_map( static fn( $i ) => $dim( 'referrer', "s$i.example", 2 ), range( 1, 600 ) ), array( $dim( 'referrer', '', 1 ), $dim( 'referrer', '(internal)', 1 ), $dim( 'country', 'AR', 1 ) ) );
$rows  = stored( 'sn_analytics_dims_upsert', $given );
$ref   = $only( $rows, array( 'dim' => 'referrer' ) );
ok( 501 === count( $ref ) && 2 === count( array_intersect( array( '(direct)', '(internal)' ), array_column( $ref, 'value' ) ) ), 'sources: 500 names and "(other)"; direct visits and the site\'s own links keep theirs', (string) count( $ref ) );
ok( $sum( $rows ) === $sum( $given ) && array( 'AR' ) === array_column( $only( $rows, array( 'dim' => 'country' ) ), 'value' ), 'sources: the day adds up, and countries are counted apart' );
$role = static fn( $role, $path ) => array( 'day' => '2026-12-01', 'role' => $role, 'path' => $path, 'views' => 2, 'visits' => 1 );
$given = array_merge( array_map( static fn( $i ) => $role( 'entry', "/made-$i" ), range( 1, 600 ) ), array( $role( 'entry', '/notes/quiet/' ), $role( 'exit', '/made-1' ) ) );
$rows  = stored( 'sn_analytics_pageroles_upsert', $given );
ok( 501 === count( $only( $rows, array( 'role' => 'entry' ) ) ) && 1 === count( $only( $rows, array( 'role' => 'exit' ) ) ) && in_array( '/notes/quiet/', array_column( $rows, 'path' ), true ), 'page roles: 500 entry pages and "(other)", the exit pages apart, the site\'s own page named' );
ok( 602 === $GLOBALS['sent'] && $sum( $rows ) === $sum( $given ), 'page roles: every row given is counted as stored', (string) $GLOBALS['sent'] );
$utm   = static fn( $source, $campaign ) => array( 'day' => '2026-12-01', 'packed' => implode( "\x1f", array( $source, 'mail', $campaign ) ), 'class' => 'human', 'views' => 2, 'visits' => 1 );
$given = array_map( static fn( $i ) => $utm( '(direct)', "c$i" ), range( 1, 600 ) );
$rows  = stored( 'sn_analytics_utm_upsert', $given );
$other = $only( $rows, array( 'source' => '(other)', 'medium' => '(other)', 'campaign' => '(other)' ) );
ok( 501 === count( $rows ) && $sum( $rows ) === $sum( $given ) && 1 === count( $other ), 'campaigns: 500 and one "(other)", whatever their source says', (string) count( $rows ) );
ok( sha1( "$d|(other)|(other)|(other)|human" ) === ( $other[0]['sig'] ?? '' ) && sha1( "$d|(direct)|mail|c1|human" ) === $rows[0]['sig'], 'campaigns: each row keeps the key of the names it is stored under' );

echo "\nGroup: the day an answer was cut at\n";
$given = array_merge( $made( 600 ), array_map( static fn( $r ) => array( 'day' => '2026-12-02' ) + $r, $made( 600 ) ) );
$rows  = stored( 'sn_analytics_rollup_upsert', $given, $d );
ok( 500 === count( $only( $rows, array( 'day' => $d ) ) ) && array() === $only( $rows, array( 'day' => $d, 'path' => '(other)' ) ), 'it keeps 500 names and no "(other)": what the answer left out is not known' );
ok( 501 === count( $only( $rows, array( 'day' => '2026-12-02' ) ) ), 'the days after it are whole, and add up' );

echo "\nGroup: lists of pages\n";
$db = $GLOBALS['wpdb']; $db->asked = array();
sn_analytics_top_paths( $d, $d ); sn_analytics_low_engagement_paths( $d, $d ); sn_analytics_pageroles_top( 'entry', $d, $d );
ok( 3 === count( preg_grep( "/AND path <> '\\(other\\)'/", $db->asked ) ), 'top pages, pages that lose readers and entry pages list pages only', implode( ' | ', $db->asked ) );
$db->asked = array();
sn_analytics_range_totals( $d, $d ); sn_analytics_daily_series( $d, $d );
ok( 2 === count( $db->asked ) && array() === preg_grep( '/other/', $db->asked ), 'the totals and the days count every row' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
