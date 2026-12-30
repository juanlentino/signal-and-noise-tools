<?php
/**
 * Tests: the analytics answers a door gives show a visitor's text only as a
 * label the site knows (inc/analytics-visitor-text.php): a path is the site's
 * own content or (unmatched), a source is a known label or a hostname, an
 * event name is an identifier or one of the site's own names. Rows of one
 * label are added together.
 *
 * Run: php tests/analytics-visitor-text.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'SN_ANALYTICS_CLASSES', array( 'human', 'suspect', 'bot' ) );
const SN_ANALYTICS_DAILY_TABLE = 'sn_analytics_daily';
const SN_ANALYTICS_DIMS_TABLE  = 'sn_analytics_dims';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
class WP_Error { public $code; public $data; public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->data = $d; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_action() {}
function add_filter() {}
function __( $s, $d = '' ) { return $s; }
$GLOBALS['opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }

// The window helpers' contract (inc/analytics-admin.php).
function snt_analytics_range_is_valid( $r ) { return in_array( (int) $r, array( 7, 30 ), true ); }
function snt_analytics_resolve_class( $c ) { return in_array( (string) $c, SN_ANALYTICS_CLASSES, true ) ? (string) $c : 'human'; }
function snt_analytics_resolve_range( $r ) { return (int) $r; }
function snt_analytics_range_dates( $r ) { return array( '2026-01-03', '2026-01-04' ); }
function snt_analytics_resolve_window( $r ) { return array( (int) $r, '2026-01-03', '2026-01-04' ); }
function sn_analytics_prior_window( $f, $t ) { return array( '2026-01-01', '2026-01-02' ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function apply_filters( $h, $v ) { return $v; }

// The readers: what is stored, largest first, cut at the limit asked for.
$GLOBALS['stored'] = array();
$cut = static fn( $k, $limit ) => is_array( $GLOBALS['stored'][ $k ] ?? null ) ? array_slice( $GLOBALS['stored'][ $k ], 0, $limit ) : ( $GLOBALS['stored'][ $k ] ?? null );
function sn_analytics_top_events( $f, $t, $l = 25 ) { return $GLOBALS['cut']( 'events', $l ); }
function sn_analytics_top_paths( $f, $t, $c = 'human', $l = 25 ) { return $GLOBALS['cut']( 'paths', $l ); }
function sn_analytics_range_totals( $f, $t, $c = 'human' ) { return array( 'viewless_visits' => $GLOBALS['viewless'][ $c ] ?? null ); }
function sn_analytics_top_dimension( $d, $f, $t, $c = 'human', $l = 25 ) { return $GLOBALS['cut']( $d, $l ); }
function sn_analytics_top_entry_pages( $f, $t, $l = 25 ) { return $GLOBALS['cut']( 'entry', $l ); }
function sn_analytics_top_exit_pages( $f, $t, $l = 25 ) { return $GLOBALS['cut']( 'exit', $l ); }
function snt_arows_real_paths() { return array( '/' => true, '/notes/a' => true, '/notes/b' => true ); }
function snt_gsc_data() { return array( 'window' => 'w' ); }
function snt_gsc_metrics_for_path( $p ) { return array( '/notes/a' => array( 'impressions' => 90, 'position' => 3.14 ) )[ $p ] ?? null; }

$root = dirname( __DIR__ );
require $root . '/inc/analytics-visitor-text.php';
ok( '(unmatched)' === sn_analytics_label_path( '/notes/a' ), 'before the rows rules are loaded (inc/analytics-rows.php) every path reads (unmatched), a page too' );
require $root . '/inc/analytics-derive.php';
require $root . '/inc/analytics-sources.php';
require $root . '/inc/link-codes.php';
require $root . '/inc/analytics-rows.php';
require $root . '/inc/analytics-lanes-beacon.php';
require $root . '/inc/abilities-analytics-events.php';
require $root . '/inc/sn-metrics-analytics-sections.php';
require $root . '/inc/sn-metrics-analytics-fetch.php';
require $root . '/inc/sn-metrics-analytics-vocab.php';
require $root . '/inc/sn-metrics-analytics-query.php';
$sum = static fn( $rows, $k ) => array_sum( array_column( $rows, $k ) );

echo "Event names\n";
$ev = static fn( $n, $e, $v ) => array( 'name' => $n, 'events' => $e, 'visitors' => $v );
$GLOBALS['stored']['events'] = array( $ev( 'RSS Feed Request', 90, 40 ), $ev( 'share_copy', 30, 20 ), $ev( 'a name with spaces', 25, 5 ), $ev( "verify\n", 10, 4 ), $ev( 'contact-hello', 8, 8 ), $ev( str_repeat( 'x', 65 ), 6, 2 ), $ev( 'verify', 5, 5 ) );
$r = sn_ability_get_analytics_events( array( 'range' => 7 ) );
ok( array( 'RSS Feed Request', '(invalid)', 'share_copy', 'contact-hello', 'verify' ) === array_column( $r, 'name' ), 'an identifier and the site\'s own feed event keep their names; every other name reads (invalid), in one row' );
ok( array( 'name' => '(invalid)', 'events' => 41, 'visitors' => 11 ) === ( $r[1] ?? null ) && 174 === $sum( $r, 'events' ) && 84 === $sum( $r, 'visitors' ), 'that row carries the sum of its names, so the totals are the stored ones' );
$GLOBALS['opt'] = array( 'sn_rss_tracker_settings' => array( 'event_name' => 'Feed read' ) );
$GLOBALS['stored']['events'] = array( $ev( 'Feed read', 9, 3 ), $ev( 'rss feed request', 4, 2 ), $ev( 'another one here', 1, 1 ) );
ok( array( 'Feed read', 'RSS Feed Request', '(invalid)' ) === array_column( sn_ability_get_analytics_events( array( 'range' => 7 ) ), 'name' ), 'a feed event the owner renamed keeps its name, and so does the earlier one, in any letter case' );
$GLOBALS['opt'] = array();
$GLOBALS['stored']['events'] = array();
for ( $i = 0; $i < 120; $i++ ) { $GLOBALS['stored']['events'][] = $ev( "a name $i", 500 - $i, 1 ); }
$GLOBALS['stored']['events'][] = $ev( 'verify', 5, 5 );
$r = sn_ability_get_analytics_events( array( 'range' => 7 ) );
ok( array( '(invalid)', 'verify' ) === array_column( $r, 'name' ) && 120 === $r[0]['visitors'], 'the names are folded before the list is cut at 100, so 120 of them hide none of the site\'s own' );
for ( $i = 0; $i < 150; $i++ ) { $GLOBALS['stored']['events'][] = $ev( "goal_$i", 4, 1 ); }
ok( 100 === count( sn_ability_get_analytics_events( array( 'range' => 7 ) ) ), 'at most 100 rows' );
$GLOBALS['stored']['events'] = array();
ok( array() === sn_ability_get_analytics_events( array( 'range' => 7 ) ), 'an empty window stays an empty list' );

echo "\nTop content\n";
$pg = static fn( $p, $v, $n, $s = 0.0, $t = 0.0 ) => array( 'path' => $p, 'views' => $v, 'visits' => $n, 'scroll_avg' => $s, 'time_avg' => $t );
$GLOBALS['stored']['paths'] = array( $pg( '/some words here', 60, 6, 10.0, 100.0 ), $pg( '/notes/a', 50, 40, 71.234, 5000.0 ), $pg( '/not-a-page', 20, 2, 40.0, 400.0 ), $pg( '/', 10, 9, 5.0, 50.0 ), $pg( '/r/ab12', 4, 3, 1.0, 1.0 ) );
$r = snt_ability_get_analytics_top_content( array( 'days' => 7, 'limit' => 5 ) );
ok( array( '(unmatched)', '/notes/a', '/', '/r/ab12' ) === array_column( $r['pages'], 'path' ), 'a page and a coded resume link keep their address; every other path reads (unmatched), in one row' );
ok( array( 'path' => '(unmatched)', 'views' => 80, 'visits' => 8, 'scroll_avg' => 17.5, 'time_avg' => 175.0, 'impressions' => null, 'position' => null ) === $r['pages'][0], 'that row adds the counts, averages scroll and time over the views, and has no search figures' );
ok( array( 'path' => '/notes/a', 'views' => 50, 'visits' => 40, 'scroll_avg' => 71.23, 'time_avg' => 5000.0, 'impressions' => 90, 'position' => 3.1 ) === $r['pages'][1], 'a page\'s own row is what it was, search figures included' );
$GLOBALS['viewless'] = array( 'human' => 22, 'bot' => 0 );
ok( array( 22, 0, null ) === array_map( static fn( $c ) => snt_ability_get_analytics_top_content( array( 'days' => 7, 'class' => $c ) )['viewless_visits'] ?? null, array( 'human', 'bot', 'suspect' ) ), 'the visits without a page view are said once, apart from the pages: the summary\'s own figure for the class asked for, null when it is not known' );
$r = snt_ability_get_analytics_top_content( array( 'days' => 7, 'limit' => 2 ) );
ok( array( '(unmatched)', '/notes/a' ) === array_column( $r['pages'], 'path' ) && 80 === $r['pages'][0]['views'], 'the limit counts folded rows' );
$GLOBALS['stored']['paths'] = array( $pg( '/Notes/A', 50, 40 ), $pg( '/notes/b', 3, 2 ), $pg( '/NOTES/B', 1, 1 ) );
ok( array( array( '/notes/a', 50 ), array( '/notes/b', 4 ) ) === array_map( static fn( $p ) => array( $p['path'], $p['views'] ), snt_ability_get_analytics_top_content( array( 'days' => 7 ) )['pages'] ), 'a page asked for in another letter case is that page' );

echo "\nSources\n";
$dm = static fn( $v, $n, $m ) => array( 'value' => $v, 'views' => $n, 'visits' => $m );
$GLOBALS['stored']['referrer'] = array( $dm( 'news.ycombinator.com', 40, 30 ), $dm( 'www.google.com', 12, 6 ), $dm( 'words that are no host', 9, 3 ), $dm( '', 8, 8 ), $dm( 'x.com', 7, 5 ), $dm( 'blog.example.org', 5, 4 ), $dm( 'words-only', 2, 1 ), $dm( '(internal)', 99, 50 ) );
$r = snt_ability_get_analytics_sources( array( 'range' => 7 ) );
$by = array_column( $r['rows'], null, 'value' );
ok( array( 'Hacker News', 'Google', '(invalid)', '(direct)', 'X', 'blog.example.org' ) === array_column( $r['rows'], 'value' ), 'a known source keeps its label, a host its name, direct is direct; anything else reads (invalid), in one row' );
ok( array( 'value' => '(invalid)', 'category' => 'other', 'views' => 11, 'visits' => 4 ) === ( $by['(invalid)'] ?? null ) && 83 === $sum( $r['rows'], 'views' ), 'that row is the sum, in the category an unknown host has, and the total is the stored one' );
$GLOBALS['stored']['referrer'] = array( $dm( '(other)', 9, 9 ), $dm( 'www.google.com', 3, 2 ) );
ok( array( '(other)', 'Google' ) === array_column( snt_ability_get_analytics_sources( array( 'range' => 7 ) )['rows'], 'value' ), 'the rest of a stored day keeps its name, "(other)"' );
$GLOBALS['stored']['referrer'] = null;
ok( is_wp_error( snt_ability_get_analytics_sources( array( 'range' => 7 ) ) ), 'a failed read stays an error' );

echo "\nEntry and exit pages\n";
$pr = static fn( $p, $v, $n ) => array( 'path' => $p, 'views' => $v, 'visits' => $n );
$GLOBALS['stored']['entry'] = array( $pr( '/notes/a', 9, 8 ), $pr( '/some words here', 5, 4 ), $pr( '/not-a-page', 5, 5 ) );
$GLOBALS['stored']['exit']  = array( $pr( '/also words', 3, 3 ), $pr( '/notes/b', 2, 2 ) );
$r = snt_ability_get_analytics_journeys( array( 'range' => 7 ) );
ok( array( $pr( '(unmatched)', 10, 9 ), $pr( '/notes/a', 9, 8 ) ) === $r['entry']['rows'] && array( $pr( '(unmatched)', 3, 3 ), $pr( '/notes/b', 2, 2 ) ) === $r['exit']['rows'], 'both lists show pages by address and everything else as one (unmatched) row' );
$GLOBALS['stored']['exit'] = null;
ok( is_wp_error( snt_ability_get_analytics_journeys( array( 'range' => 7 ) ) ), 'a failed read of either stays an error' );

echo "\nThe query\n";
// [table, dim, day, value, views, visits, scroll_w, time_w].
$GLOBALS['fx'] = array(
	array( 'daily', '', '2026-01-03', '/notes/a', 40, 10, 800.0, 4000.0 ),
	array( 'daily', '', '2026-01-04', '/some words here', 20, 5, 200.0, 2000.0 ),
	array( 'daily', '', '2026-01-04', '/not-a-page', 4, 2, 40.0, 400.0 ),
	array( 'daily', '', '2026-01-01', '/earlier words', 6, 3, 60.0, 600.0 ),
	array( 'dims', 'referrer', '2026-01-03', 'www.google.com', 12, 6, 0, 0 ),
	array( 'dims', 'referrer', '2026-01-03', 'words that are no host', 5, 2, 0, 0 ),
	array( 'dims', 'referrer', '2026-01-04', 'other words', 3, 1, 0, 0 ),
	array( 'dims', 'referrer', '2026-01-04', 'blog.example.org', 2, 1, 0, 0 ),
	array( 'dims', 'country', '2026-01-04', 'US', 7, 5, 0, 0 ),
);
$GLOBALS['wpdb'] = new class() {
	public $prefix = 'wp_'; public $last_error = '';
	public function prepare( $sql, ...$a ) { return array( $sql, $a ); }
	public function get_results( $q ) {
		list( $sql, $a ) = $q; $dims = false !== strpos( $sql, 'sn_analytics_dims' ); $path = false !== strpos( $sql, 'GROUP BY day, CASE' ); $out = array();
		foreach ( $GLOBALS['fx'] as $r ) {
			if ( $r[0] !== ( $dims ? 'dims' : 'daily' ) || $r[2] < $a[0] || $r[2] > $a[1] || ( $dims && $r[1] !== $a[2] ) ) { continue; }
			$k = $r[2] . '|' . ( $dims || $path ? $r[3] : '' );
			$o = $out[ $k ] ?? array( 'day' => $r[2], 'value' => $dims || $path ? $r[3] : '', 'views' => 0, 'visits' => 0, 'scroll_w' => 0, 'time_w' => 0 );
			foreach ( array( 'views' => 4, 'visits' => 5, 'scroll_w' => 6, 'time_w' => 7 ) as $m => $i ) { $o[ $m ] += $r[ $i ]; }
			$out[ $k ] = $o;
		}
		return array_values( $out );
	}
};
$ask = static fn( $q ) => snt_ability_analytics_query( $q + array( 'range' => 7 ) );
$two = static fn( $q, $k ) => array_map( static fn( $r ) => array( $r[ $k ], $r['views'] ), $ask( $q )['rows'] );
$r   = $ask( array( 'dimensions' => array( 'path' ), 'metrics' => array( 'views', 'scroll_avg' ), 'compare' => 'previous' ) );
ok( array( array( '/notes/a', 40, 20.0 ), array( '(unmatched)', 24, 10.0 ) ) === array_map( static fn( $x ) => array( $x['path'], $x['views'], $x['scroll_avg'] ), $r['rows'] ) && 2 === $r['rows_total'], 'path: a page by address, the rest one (unmatched) row with its own average' );
ok( 6 === $r['rows'][1]['previous']['views'] && 18 === $r['rows'][1]['delta']['views'] && 0.375 === $r['rows'][1]['share'], 'and that row compares with the (unmatched) row of the window before' );
ok( array( array( 'Google', 12 ), array( '(invalid)', 8 ), array( 'blog.example.org', 2 ) ) === $two( array( 'dimensions' => array( 'source' ) ), 'source' ), 'source: a label, a hostname, or one (invalid) row' );
$fx  = $GLOBALS['fx'];
$GLOBALS['fx'][] = array( 'dims', 'referrer', '2026-01-04', '(other)', 30, 30, 0, 0 );
ok( array( '(other)', 30 ) === ( $two( array( 'dimensions' => array( 'source' ) ), 'source' )[0] ?? null ), 'source: the rest of a stored day is "(other)"' );
$GLOBALS['fx'] = $fx;
$inc = static fn( $dim, $list, $how = 'include' ) => array( 'dimensions' => array( $dim ), 'filters' => array( $dim => array( $how => $list ) ) );
ok( array( array( '/not-a-page', 4 ) ) === $two( $inc( 'path', array( '/not-a-page' ) ), 'path' ), 'a caller who names a path gets that path\'s own figures, under the name given' );
ok( array( array( '(unmatched)', 20 ), array( '/not-a-page', 4 ) ) === $two( $inc( 'path', array( '/not-a-page', '(unmatched)' ) ), 'path' ), 'named beside (unmatched), each keeps its own row' );
ok( array( array( '/notes/a', 40 ), array( '(unmatched)', 20 ) ) === $two( $inc( 'path', array( '/not-a-page' ), 'exclude' ), 'path' ) && array( array( '/notes/a', 40 ) ) === $two( $inc( 'path', array( '(unmatched)' ), 'exclude' ), 'path' ), 'a path or the (unmatched) row can be left out' );
ok( array( array( '(invalid)', 8 ) ) === $two( $inc( 'source', array( '(invalid)' ) ), 'source' ) && array( array( 'Google', 12 ) ) === $two( $inc( 'source', array( 'Google' ) ), 'source' ), 'a source filter reads the shown labels' );
$r = $ask( array( 'dimensions' => array( 'day', 'path' ), 'filters' => array( 'day' => array( 'include' => array( '2026-01-04' ) ) ) ) );
ok( array( array( 'day' => '2026-01-04', 'path' => '(unmatched)', 'views' => 24, 'visits' => 7 ) ) === $r['rows'], 'day and path: one (unmatched) row a day, and a day filter still reads days' );
$r = $ask( array( 'dimensions' => array( 'day' ), 'filters' => array( 'day' => array( 'include' => array( '2026-01-03' ) ) ) ) );
ok( array( array( 'day' => '2026-01-03', 'views' => 40, 'visits' => 10 ) ) === $r['rows'] && array( array( 'US', 7 ) ) === $two( array( 'dimensions' => array( 'country' ) ), 'country' ), 'days and countries are as they were' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
