<?php
/**
 * Standalone test: the feed log's daily ceiling.
 *
 * A UTC day keeps up to SN_RSS_TRACKER_DAILY_MAX feed requests. The feed itself
 * is answered as always, and the RSS screens name a day that was full. The next
 * UTC day starts at zero.
 *
 * Run: php tests/rss-feed-daily-ceiling.php
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'SN_BEACON_TOKEN', 'fixture' );
date_default_timezone_set( 'UTC' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__options'][ $k ] = $v; return true; }
function add_option( $k, $v = '', $dep = '', $a = null ) { $GLOBALS['__options'][ $k ] = $GLOBALS['__options'][ $k ] ?? $v; return true; }
function add_action() {}
function add_filter() {}
function apply_filters( $tag, $value ) { return $value; }
function wp_parse_args( $a, $d = array() ) { return array_merge( (array) $d, (array) $a ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_http_validate_url( $u ) { return $u; }
function sn_ssrf_host_blocked( $host ) { return false; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_remote_post( $url, $args = array() ) { $GLOBALS['__sent']++; return array(); }
function wp_salt( $s = 'auth' ) { return 'fixture-salt'; }
function wp_unslash( $v ) { return $v; }
function home_url( $p = '' ) { return 'https://example.com' . $p; }
function current_time( $t, $gmt = 0 ) { return gmdate( 'Y-m-d H:i:s' ); }
function is_feed() { return $GLOBALS['__is_feed']; }
function number_format_i18n( $n ) { return number_format( $n ); }
function __( $s, $d = null ) { return $s; }
function snt_feed_subs_capture( $ua, $hash, $path ) { $GLOBALS['__subs']++; }

/** The feed table as day => rows, answering the two statements the code sends. */
$GLOBALS['wpdb'] = new class() {
	public $prefix     = 'wp_';
	public $last_error = '';
	public $days       = array();
	public $sql        = array();
	public $broken     = false;
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), $args ); }
	public function insert( $table, $row, $format = null ) { $day = substr( $row['ts'], 0, 10 ); $this->days[ $day ] = ( $this->days[ $day ] ?? 0 ) + 1; return 1; }
	public function get_var( $sql ) {
		$this->sql[] = $sql;
		if ( $this->broken || ! preg_match( "/^SELECT COUNT\(\*\) FROM wp_rss_feed_log WHERE ts >= '(\d{4}-\d{2}-\d{2}) 00:00:00'$/", $sql, $m ) ) { return null; }
		return (string) array_sum( array_filter( $this->days, static function ( $day ) use ( $m ) { return $day >= $m[1]; }, ARRAY_FILTER_USE_KEY ) );
	}
	public function get_col( $sql ) {
		$this->sql[] = $sql;
		if ( ! preg_match( "/^SELECT DATE\(ts\) FROM wp_rss_feed_log WHERE ts >= '(\d{4}-\d{2}-\d{2}) 00:00:00' GROUP BY DATE\(ts\) HAVING COUNT\(\*\) >= (\d+) ORDER BY DATE\(ts\)$/", $sql, $m ) ) { return array(); }
		$days = array_keys( array_filter( $this->days, static function ( $n, $day ) use ( $m ) { return $day >= $m[1] && $n >= (int) $m[2]; }, ARRAY_FILTER_USE_BOTH ) );
		sort( $days );
		return $days;
	}
};

require dirname( __DIR__ ) . '/inc/rss-feed-tracker.php';

function fetch( array $days, $feed = true, $ua = 'Reeder/5' ) {
	$db                         = $GLOBALS['wpdb'];
	$db->days                   = $days;
	$db->sql                    = array();
	$GLOBALS['__sent']          = 0;
	$GLOBALS['__subs']          = 0;
	$GLOBALS['__is_feed']       = $feed;
	$GLOBALS['__options']       = array();
	$_SERVER['REQUEST_URI']     = '/feed/?x=1';
	$_SERVER['HTTP_USER_AGENT'] = $ua;
	$headers                    = sn_rss_tracker_capture_headers( array( 'ETag' => '"a"' ) );
	return array( 'rows' => array_sum( $db->days ) - array_sum( $days ), 'sent' => $GLOBALS['__sent'], 'subs' => $GLOBALS['__subs'], 'options' => $GLOBALS['__options'], 'headers' => $headers );
}
$today = gmdate( 'Y-m-d' );
$prior = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
$max   = SN_RSS_TRACKER_DAILY_MAX;

echo "Group: up to the ceiling\n";
$r = fetch( array( $today => 2, $prior => 3 ) );
ok( 1 === $r['rows'] && 1 === $r['sent'] && 1 === $r['subs'], 'a request is one row, one event and one subscriber entry' );
$r = fetch( array( $today => $max - 1 ) );
ok( 1 === $r['rows'] && 1 === $r['sent'], 'the request that fills the day is kept' );
$r = fetch( array( $prior => $max ) );
ok( 1 === $r['rows'] && 1 === $r['sent'], 'a full day before does not hold today back' );

echo "\nGroup: on a full day\n";
$r = fetch( array( $today => $max ) );
ok( array( 0, 0, 0, array() ) === array( $r['rows'], $r['sent'], $r['subs'], $r['options'] ), 'the log stays as it is' );
ok( array( 'ETag' => '"a"' ) === $r['headers'], 'the feed is answered with its headers untouched' );

echo "\nGroup: the count itself\n";
ok( array( "SELECT COUNT(*) FROM wp_rss_feed_log WHERE ts >= '$today 00:00:00'" ) === $GLOBALS['wpdb']->sql, 'one count over the day, on the indexed column' );
$GLOBALS['wpdb']->broken = true;
$r = fetch( array( $today => $max ) );
$GLOBALS['wpdb']->broken = false;
ok( 1 === $r['rows'] && 1 === $r['sent'], 'a count that could not be read keeps the request' );
fetch( array( $today => 5 ), false );
$not_feed = $GLOBALS['wpdb']->sql;
fetch( array( $today => 5 ), true, 'Googlebot/2.1' );
ok( array() === $not_feed && array() === $GLOBALS['wpdb']->sql, 'a page view or a bot asks for no count' );

echo "\nGroup: the RSS screens name a full day\n";
$note = static function ( array $days ) { $GLOBALS['wpdb']->days = $days; return function_exists( 'sn_rss_tracker_ceiling_note' ) ? sn_rss_tracker_ceiling_note() : null; };
ok( '' === $note( array( $today => $max - 1, $prior => 3 ) ), 'no line while every day is under the ceiling' );
ok( 'The feed log keeps up to ' . number_format( $max ) . " requests a day (UTC) and was full on $today. Later requests on such a day are not counted, so the totals that include it are a floor." === $note( array( $today => $max, $prior => 3 ) ), 'a full day is named, with what that means for the totals' );
ok( false !== strpos( (string) $note( array( $today => $max, $prior => $max ) ), "$prior, $today" ), 'two full days are both named, oldest first' );
ok( '' === $note( array( gmdate( 'Y-m-d', time() - 40 * DAY_IN_SECONDS ) => $max ) ), 'a day outside the 30 the screens show is not' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
