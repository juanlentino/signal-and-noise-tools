<?php
/**
 * inc/ai-stats-provider.php: Search Console queries as a stats provider for
 * the Core AI plugin's Content Gap Suggestions (AI 1.6.0,
 * `wpai_stats_providers`, Stats_Provider_Interface).
 *
 * Run: php tests/ai-stats-provider.php
 */

if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$pass = 0;
$fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['__filters'] = array();
function add_filter( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['__filters'][ $h ][] = $cb; }
define( 'DAY_IN_SECONDS', 86400 );
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
$GLOBALS['__gsc'] = null;
function snt_gsc_data() { return $GLOBALS['__gsc']; }

require __DIR__ . '/../inc/ai-stats-provider.php';

$now  = strtotime( '2026-12-16 12:00:00 UTC' );
$data = array(
	'window'    => array( 'start' => '2026-11-16', 'end' => '2026-12-13' ),
	'synced_at' => $now - 3600,
	'queries'   => array(
		array( 'key' => 'small one', 'clicks' => 0, 'impressions' => 3, 'position' => 9.1 ),
		array( 'key' => 'big one', 'clicks' => 2, 'impressions' => 40, 'position' => 4.0 ),
		array( 'key' => '', 'clicks' => 0, 'impressions' => 9 ),
		array( 'key' => 'never shown', 'clicks' => 0, 'impressions' => 0 ),
		array( 'key' => "<b>tag</b>\nline", 'clicks' => 0, 'impressions' => 5 ),
		'not a row',
	),
);

echo "\n-- the rows --\n";
$rows = snt_ai_stats_queries( $data, 50, 30, $now );
ok( array( 'term' => 'big one', 'count' => 40 ) === $rows[0], 'a row is exactly {term, count}; count is the impressions in the stored window; largest first' );
ok( 3 === count( $rows ), 'an empty term, a term never shown and a non-row are left out' );
ok( 'tag line' === $rows[1]['term'], 'a term is plain text on one line: no markup, no line break' );
ok( array( 'term', 'count' ) === array_keys( $rows[2] ), 'no clicks, position or page leave with a row' );
ok( 1 === count( snt_ai_stats_queries( $data, 1, 30, $now ) ), 'limit is honored' );

echo "\n-- real data only --\n";
ok( array() === snt_ai_stats_queries( null, 50, 30, $now ), 'a cold store: an empty list' );
ok( array() === snt_ai_stats_queries( array( 'synced_at' => $now ), 50, 30, $now ), 'a store with no queries: an empty list' );
ok( array() === snt_ai_stats_queries( $data, 50, 7, $now ), 'a 28-day stored window cannot answer for 7 days: an empty list, never a 28-day count under a 7-day label' );
ok( array() === snt_ai_stats_queries( $data, 50, 30, $now + 60 * 86400 ), 'a window that ended two months ago: an empty list' );
ok( array() === snt_ai_stats_queries( $data, 50, 30, $now + 5 * 86400 ), 'a sync that stopped (the window ended more than a week ago): an empty list, never old counts as the last 30 days' );
ok( 3 === count( snt_ai_stats_queries( $data, 50, 30, $now + 3 * 86400 ) ), 'a few missed daily syncs are tolerated (the window ended within a week)' );
foreach ( array(
	'no window at all'        => array(),
	'empty dates'             => array( 'window' => array( 'start' => '', 'end' => '' ) ),
	'no end date'             => array( 'window' => array( 'start' => '2026-11-16' ) ),
	'dates that do not parse' => array( 'window' => array( 'start' => 'soon', 'end' => 'later-ish' ) ),
	'a window that is not an array' => array( 'window' => 'x' ),
	'an end before its start' => array( 'window' => array( 'start' => '2026-12-20', 'end' => '2026-12-13' ) ),
) as $label => $bad ) {
	ok( array() === snt_ai_stats_queries( array_merge( array( 'queries' => $data['queries'], 'synced_at' => $now ), $bad ), 50, 30, $now ), "$label: an empty list (an empty date must not read as now)" );
}
foreach ( array(
	'an end date in the future'             => array( 'start' => '2026-11-25', 'end' => '2026-12-20' ),
	'an impossible date that rolls forward' => array( 'start' => '2026-11-31', 'end' => '2026-12-13' ),
	'a date with a trailing newline'        => array( 'start' => '2026-11-16', 'end' => "2026-12-13\n" ),
) as $label => $w ) {
	ok( array() === snt_ai_stats_queries( array_merge( $data, array( 'window' => $w ) ), 50, 30, $now ), "$label: an empty list" );
}
foreach ( array( 0, -5, 'lots', null ) as $bad_limit ) {
	ok( 3 === count( snt_ai_stats_queries( $data, $bad_limit, 30, $now ) ), 'limit ' . var_export( $bad_limit, true ) . ' falls to the documented default (50), not to one row' );
}
$many            = $data;
$many['queries'] = array();
for ( $i = 0; $i < 150; $i++ ) { $many['queries'][] = array( 'key' => "term $i", 'impressions' => 1000 - $i ); }
ok( 100 === SNT_AI_STATS_MAX_LIMIT && 150 === count( $many['queries'] ), 'the fixture (150 rows) is larger than the cap (100), so the cap is what is measured' );
ok( 100 === count( snt_ai_stats_queries( $many, 1000000, 30, $now ) ), 'limit 1000000: exactly 100 rows come back' );
ok( 100 === count( snt_ai_stats_queries( $many, '1e3', 30, $now ) ), 'limit "1e3": exactly 100 rows come back' );
ok( 50 === count( snt_ai_stats_queries( $many, 0, 30, $now ) ), 'the default really is 50' );
ok( 3 === count( snt_ai_stats_queries( $data, 50, 28, $now ) ), 'a window exactly as long as the period asked for is used' );

echo "\n-- the filter --\n";
ok( in_array( 'snt_ai_stats_register_provider', $GLOBALS['__filters']['wpai_stats_providers'] ?? array(), true ), 'hooked on wpai_stats_providers' );
ok( array( 'Jetpack' ) === snt_ai_stats_register_provider( array( 'Jetpack' ) ), 'the AI plugin absent (no interface): the list is returned untouched and no class is loaded' );
ok( ! class_exists( 'SNT_AI_Stats_Provider', false ), 'the provider class is not defined without the interface' );
ok( 'x' === snt_ai_stats_register_provider( 'x' ), 'a list another plugin broke is passed through, not repaired' );

eval( 'namespace WordPress\AI\Stats; interface Stats_Provider_Interface { public function get_id(): string; public function is_available(): bool; public function get_search_queries( array $args = array() ); }' );
$list = snt_ai_stats_register_provider( array( 'Jetpack' ) );
ok( array( 'Jetpack', 'SNT_AI_Stats_Provider' ) === $list, 'appended AFTER the AI plugin\'s own provider: the first available provider wins, so Jetpack Stats keeps its place' );
ok( array( 'Jetpack', 'SNT_AI_Stats_Provider' ) === snt_ai_stats_register_provider( $list ), 'never listed twice' );
ok( is_subclass_of( 'SNT_AI_Stats_Provider', 'WordPress\AI\Stats\Stats_Provider_Interface' ), 'the class implements the AI plugin\'s interface (the registry\'s own test)' );
$p = new SNT_AI_Stats_Provider();
ok( 'signal-noise-search-console' === $p->get_id(), 'id' );
ok( false === $p->is_available() && array() === $p->get_search_queries(), 'cold store: not available, and an empty list if asked anyway' );
$GLOBALS['__gsc'] = array_merge( $data, array( 'window' => array( 'start' => gmdate( 'Y-m-d', time() - 30 * 86400 ), 'end' => gmdate( 'Y-m-d', time() - 3 * 86400 ) ) ) );
ok( true === $p->is_available(), 'warm store: available' );
ok( 2 === count( $p->get_search_queries( array( 'limit' => 2 ) ) ), 'the class passes limit through' );
// days defaults to exactly 30: a 30 day window is served and a 31 day one is not.
$sn_win = static function ( $len ) { return array( 'start' => gmdate( 'Y-m-d', time() - ( $len + 2 ) * 86400 ), 'end' => gmdate( 'Y-m-d', time() - 3 * 86400 ) ); };
$GLOBALS['__gsc']['window'] = $sn_win( 30 );
ok( 3 === count( $p->get_search_queries() ), 'no days given: a 30 day window is served, so the default is not under 30' );
$GLOBALS['__gsc']['window'] = $sn_win( 31 );
ok( array() === $p->get_search_queries(), 'no days given: a 31 day window is refused, so the default is not over 30' );
$GLOBALS['__gsc']['window'] = $sn_win( 28 );
$GLOBALS['__gsc']['queries'] = $many['queries'];
ok( 50 === count( $p->get_search_queries() ) && 50 === count( $p->get_search_queries( array( 'days' => 30 ) ) ), 'the class with no limit returns the interface\'s default of 50' );
$GLOBALS['__gsc']['queries'] = $data['queries'];
ok( array() === $p->get_search_queries( array( 'days' => 7 ) ), 'the class passes days through' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
