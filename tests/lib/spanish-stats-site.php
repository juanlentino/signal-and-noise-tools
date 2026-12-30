<?php
/**
 * The figures /stats reads, for the tests that draw it in Spanish: a full
 * window of days, sources, countries, reading and machine reads. Needs
 * tests/lib/spanish-page.php first.
 */
defined( 'SNT_VERSION' ) || define( 'SNT_VERSION', 'test' );

$GLOBALS['transients'] = array();
$GLOBALS['shortcodes'] = $GLOBALS['shortcodes'] ?? array();
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) {
	$GLOBALS['transients'][ $k ] = $v;
	return ! function_exists( 'keeps' ) || keeps( "set_transient $k", $v );
}
function delete_transient( $k ) {
	unset( $GLOBALS['transients'][ $k ] );
	return true;
}
function rest_url( $p = '' ) { return 'https://example.com/wp-json/' . $p; }
function url_to_postid( $url ) { return array( 'https://example.com/notes/alpha/' => 77, 'https://example.com/privacidad/' => 88, 'https://example.com/notas/uno/' => 99 )[ $url ] ?? 0; }
function is_post_publicly_viewable( $id ) { return true; }
function get_post_status( $id ) { return 'publish'; }
function post_password_required( $id ) { return false; }
function get_post_type( $id ) { return 99 === (int) $id ? 'sn_note_es' : 'page'; }
$GLOBALS['unread'] = array();
function sn_note_es_is_unread( int $id ): bool { return in_array( $id, $GLOBALS['unread'], true ); }
function sn_note_es_is_read( $id ) { return true; }
function sn_lang_is_spanish_post( $id ) { return in_array( (int) $id, array( 88, 99 ), true ); } // inc/bilingual.php, pinned in tests/note-es.php.

$GLOBALS['own'] = array( '/' => true, '/notes/alpha' => true, '/privacidad' => true, '/notas/uno' => true );
function snt_arows_real_paths() { return $GLOBALS['own']; }

function stats_day( $back ) { return gmdate( 'Y-m-d', time() - $back * DAY_IN_SECONDS ); }
function sn_analytics_days_not_read( $from, $to, $now = null ) { return array( stats_day( 9 ) ); }
function sn_analytics_class_totals( $from, $to ) {
	return $from === $to ? array() : array(
		'human'   => array( 'views' => 12345, 'visits' => 9000 ),
		'suspect' => array( 'views' => 40, 'visits' => 40 ),
		'bot'     => array( 'views' => 1960, 'visits' => 60 ),
	);
}
function sn_analytics_daily_range( $from, $to, $class = 'human' ) {
	$rows = array();
	foreach ( array( '/' => 4000, '/notes/alpha/' => 5000, '/privacidad/' => 1300, '/notas/uno/' => 45 ) as $path => $views ) {
		$rows[] = array( 'day' => stats_day( 3 ), 'path' => $path, 'views' => $views );
	}
	$rows[] = array( 'day' => stats_day( 20 ), 'path' => '/', 'views' => 2000 );
	return $rows;
}
function sn_session_rollup_read( $from, $to, $class ) {
	$rows = array();
	for ( $back = 30; $back > 2; $back-- ) {
		$rows[] = array( 'day' => stats_day( $back ), 'visits' => 100, 'bounce_pct' => 60, 'ppv' => 1.4, 'median_dur' => 50, 'two_pages' => 25, 'deep_pages' => 15 );
	}
	return $rows;
}
function sn_analytics_range_totals( $from, $to, $class = 'human' ) { return array( 'views' => 12345, 'scroll_avg_per_view' => 47.6, 'time_avg_per_view' => 65000 ); }
function sn_analytics_distribution( $m, $from, $to, $class = 'human' ) { return array( array( 'views' => 300 ), array( 'views' => 200 ), array( 'views' => 3700 ), array( 'views' => 130 ) ); }
function sn_analytics_reads_figure( $from, $to, $class ) { return array( 'reads' => 2700, 'days' => 30, 'measured_days' => 30, 'partial' => false ); }
function sn_analytics_likely_automated( $from, $to, $class ) { return array( 'visitor_days' => 1200, 'scored_visitor_days' => 8000, 'measured_days' => 14, 'unmeasured_days' => 16 ); }
function sn_analytics_top_dimension( $dim, $from, $to, $class = 'human', $limit = 25 ) {
	return 'country' === $dim
		? array( array( 'value' => 'US', 'views' => 9000, 'visits' => 300 ), array( 'value' => 'DE', 'views' => 3300, 'visits' => 90 ), array( 'value' => 'IS', 'views' => 45, 'visits' => 1 ) )
		: array( array( 'value' => 'www.google.com', 'views' => 9000, 'visits' => 200 ), array( 'value' => '(direct)', 'views' => 3300, 'visits' => 180 ), array( 'value' => 'tiny.example', 'views' => 45, 'visits' => 2 ) );
}
function sn_analytics_is_excluded_path( $path ) { return false; }
function snt_desktop_db_failed() { return false; }
function snt_desktop_pct( $part, $whole ) { return $whole > 0 ? round( 100 * $part / $whole ) . '%' : ''; }

foreach ( array( 'desktop-mode-reading', 'analytics-derive', 'analytics-sources', 'link-codes', 'analytics-live', 'analytics-live-pages', 'public-stats' ) as $file ) {
	require_once SNT_PATH . "inc/$file.php";
}
list( $from, $to ) = sn_public_stats_window();
$GLOBALS['options'][ SN_PUBLIC_STATS_MACHINES_OPT ] = array(
	'from'     => $from,
	'to'       => $to,
	'machines' => array(
		'total'            => 42000,
		'split'            => array( 'verified' => 21000, 'unverified' => 16800, 'not_measured' => 4000, 'first_party' => 200, 'vendor_verified' => 1000, 'control_token' => 30 ),
		'train'            => array( 'claimed' => 8000, 'verified' => 5000, 'vendor_verified' => 700, 'unverified' => 2500, 'unverifiable' => 500 ),
		'tokens'           => array( array( 'token' => 'Google-Extended', 'hits' => 30 ) ),
		'impostors'        => 1500,
		'impostor_reasons' => array( 'cf_directory' => 900, 'vendor_ranges' => 300, 'off_home_network' => 200, 'rotator_network' => 100 ),
	),
);
/** The page, assembled again. */
function stats_page() {
	delete_transient( SN_PUBLIC_STATS_CACHE_KEY );
	return call_user_func( $GLOBALS['shortcodes']['sn_public_stats'] );
}
