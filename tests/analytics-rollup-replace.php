<?php
/**
 * A re-roll REPLACES the days it read (2026-09-27: a recompute that newly
 * excluded an over-cap visitor left their paths stored, 139 human views against
 * ~62 in AE). A complete read deletes the window's stored days before it writes;
 * a failed read deletes nothing, and a truncated one nothing of the day it was cut
 * at or before; days outside the window and rows
 * outside a writer's scope (another dim, another role) are untouched.
 * Real modules, a row-keeping fake $wpdb; only WP and the AE transport are stubbed.
 * Run: php tests/analytics-rollup-replace.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/tmp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 ); define( 'ARRAY_A', 'ARRAY_A' );
define( 'SN_CF_ANALYTICS_TOKEN', 't' ); define( 'SN_CF_ACCOUNT_ID', 'a' );
$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; $c ? ++$pass : ++$fail; echo ( $c ? 'PASS' : 'FAIL' ) . ": $m" . ( $c || '' === $got ? '' : " (got: $got)" ) . "\n"; }

$GLOBALS['o'] = array(); $GLOBALS['t'] = array();
function add_action() {} function __( $s ) { return $s; } function esc_html__( $s ) { return $s; }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['t'][ $k ] ?? false; }
function set_transient( $k, $v ) { $GLOBALS['t'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['t'][ $k ] ); return true; }
function wp_schedule_single_event() { return true; } function wp_clear_scheduled_hook() {} function wp_next_scheduled() { return false; }
function home_url() { return 'https://example.test/'; } function wp_parse_url( $u, $c ) { return parse_url( $u, $c ); }
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } function is_wp_error() { return false; } function wp_timezone_string() { return 'America/New_York'; }
function wp_remote_retrieve_response_code( $r ) { return 200; } function wp_remote_retrieve_body( $r ) { return $r['body']; }

// AE: $GLOBALS['ae'] maps an SQL needle to [rows, truncated?] or null (failed read).
function wp_remote_post( $url, $args ) {
	$sql = $args['body'];
	if ( false !== strpos( $sql, sn_analytics_overcap_sql() ) ) {
		return ! empty( $GLOBALS['overcap_fails'] ) ? array( 'body' => '{}' ) : array( 'body' => json_encode( array( 'data' => array(), 'rows' => 0 ) ) );
	}
	foreach ( $GLOBALS['ae'] as $needle => $res ) {
		if ( false !== strpos( $sql, $needle ) ) {
			if ( null === $res ) { return array( 'body' => '{}' ); }
			return array( 'body' => json_encode( array( 'data' => $res[0], 'rows' => $res[1] ? 10000 : count( $res[0] ), 'rows_before_limit_at_least' => $res[1] ? 20000 : count( $res[0] ) ) ) );
		}
	}
	return array( 'body' => json_encode( array( 'data' => array(), 'rows' => 0 ) ) );
}

// A $wpdb that KEEPS rows: table => list of [day, key, scope-values...] as the INSERT bound them.
class Wpdb { public $prefix = 'wp_'; public $last_error = ''; public $rows = array(); public $log = array();
	function prepare( $q, ...$a ) { if ( 1 === count( $a ) && is_array( $a[0] ) ) { $a = $a[0]; } $i = 0;
		return preg_replace_callback( '/%[sdf]/', function ( $m ) use ( &$i, $a ) { $v = $a[ $i++ ] ?? ''; return '%d' === $m[0] ? (string) (int) $v : "'" . addslashes( (string) $v ) . "'"; }, $q ); }
	public $snap = null; public $fail_insert = 0; public $inserts = 0;
	function query( $q ) {
		$this->log[] = $q;
		$this->last_error = ''; // real wpdb flushes it at the start of every query
		if ( 'START TRANSACTION' === $q ) { $this->snap = $this->rows; return 1; }
		if ( 'ROLLBACK' === $q ) { $this->rows = $this->snap; return 1; }
		if ( 0 === strpos( $q, 'INSERT' ) && ++$this->inserts === $this->fail_insert ) { $this->last_error = 'Lock wait timeout exceeded'; return false; }
		if ( preg_match( '/^INSERT INTO (\w+) \(([^)]*)\) VALUES (.*?)( ON DUPLICATE|$)/s', $q, $m ) ) {
			$cols = array_map( 'trim', explode( ',', $m[2] ) );
			preg_match_all( "/\(((?:'[^']*'|[^()'])*)\)/", $m[3], $tuples ); // a stored name can hold parentheses.
			foreach ( $tuples[1] as $t ) {
				$vals = array_map( function ( $v ) { return trim( trim( $v ), "'" ); }, str_getcsv( $t, ',', "'", '\\' ) );
				$row  = array_combine( array_slice( $cols, 0, count( $vals ) ), $vals );
				$has  = array_filter( $this->rows[ $m[1] ] ?? array(), function ( $r ) use ( $row ) { return $this->same( $r, $row ); } );
				$this->rows[ $m[1] ][ $has ? key( $has ) : count( $this->rows[ $m[1] ] ?? array() ) ] = array_intersect_key( $has ? reset( $has ) : array(), array_flip( self::KEY ) ) + $row; // a stored row keeps its spelling and gets the new numbers.
			}
			return count( $tuples[1] );
		}
		if ( preg_match( "/^DELETE FROM (\w+) WHERE day (?:IN \(([^)]*)\)|= '([^']*)')(.*)$/", $q, $m ) ) {
			$days = '' !== $m[2] ? array_map( function ( $d ) { return trim( $d, " '" ); }, explode( ',', $m[2] ) ) : array( $m[3] );
			preg_match_all( "/AND (\w+) (?:IN \(([^)]*)\)|= ('[^']*'))/", $m[4], $sc, PREG_SET_ORDER );
			$sc = array_map( function ( $x ) { return array( 1 => $x[1], 2 => '' !== $x[2] ? $x[2] : $x[3] ); }, $sc );
			$before = count( $this->rows[ $m[1] ] ?? array() );
			$this->rows[ $m[1] ] = array_values( array_filter( $this->rows[ $m[1] ] ?? array(), function ( $r ) use ( $days, $sc ) {
				if ( ! in_array( $r['day'], $days, true ) ) { return true; }
				foreach ( $sc as $s ) { if ( ! in_array( "'" . ( $r[ $s[1] ] ?? '' ) . "'", array_map( 'trim', explode( ',', $s[2] ) ), true ) ) { return true; } }
				return false;
			} ) );
			return $before - count( $this->rows[ $m[1] ] );
		}
		return 1;
	}
	// Same unique key: every column but the measures, whatever its letter case and trailing spaces, as the tables compare text.
	const KEY = array( 'day', 'path', 'class', 'dim', 'value', 'metric', 'bucket', 'role', 'name', 'property', 'sig' );
	function same( $a, $b ) { foreach ( self::KEY as $k ) { if ( 0 !== strcasecmp( rtrim( $a[ $k ] ?? '', ' ' ), rtrim( $b[ $k ] ?? '', ' ' ) ) ) { return false; } } return true; }
	function has( $table, $day, $col, $val ) { foreach ( $this->rows[ 'wp_' . $table ] ?? array() as $r ) { if ( $r['day'] === $day && ( $r[ $col ] ?? null ) === $val ) { return true; } } return false; }
	// What a day has stored; every other read is empty.
	public $fail_read = false;
	function get_results( $q = '' ) {
		$this->last_error = $this->fail_read ? 'Lost connection' : '';
		if ( $this->fail_read || ! preg_match( "/^SELECT ([a-z, ]+) FROM (\w+) WHERE day = '([^']*)'$/", $q, $m ) ) { return array(); }
		$cols = array_flip( explode( ', ', $m[1] ) );
		return array_map( static fn( $r ) => array_replace( $cols, array_intersect_key( $r, $cols ) ), array_values( array_filter( $this->rows[ $m[2] ] ?? array(), static fn( $r ) => $m[3] === $r['day'] ) ) );
	}
	function get_var() { return 0; } function esc_like( $s ) { return $s; } function get_charset_collate() { return ''; } }
$GLOBALS['wpdb'] = new Wpdb();
$GLOBALS['pages'] = array(); // the site's own pages, for the names a day always keeps.
function snt_arows_real_paths() { return array_fill_keys( $GLOBALS['pages'], true ); }

function sn_analytics_fetch_session_events( $from, $to, $class ) { return array( 'summaries' => array_map( fn( $p ) => array( 'exit' => $p ), $GLOBALS['exits'] ?? array( '/fresh-exit/' ) ), 'visits' => array(), 'capped' => $GLOBALS['capped'], 'configured' => true ); }
function sn_session_metrics() { return array( 'visits' => 0, 'bounce_rate' => 0, 'pages_per_visit' => 0, 'median_duration' => 0 ); }
require_once dirname( __DIR__ ) . '/inc/cloudflare-credentials.php';
foreach ( array( 'session-rollup', 'api', 'human-rule', 'rollup', 'dims', 'utm', 'buckets', 'pageroles', 'events', 'events-rollup' ) as $f ) {
	require_once dirname( __DIR__ ) . "/inc/analytics-{$f}.php";
}
sn_analytics_v2_clean_from( '' ); // this suite reads the legacy dataset's statements.
$ny   = new DateTimeZone( 'America/New_York' );
$day  = function ( $ago, $zone = null ) use ( $ny ) { return ( new DateTimeImmutable( 'now', $zone ?? $ny ) )->modify( "-{$ago} days" )->format( 'Y-m-d' ); };
$D    = $day( 2 ); // inside the nightly 7-day window
$OLD  = $day( 9 ); // outside it
$pv   = function ( $d, $path ) { return array( 'day' => $d, 'path' => $path, 'class' => 'human', 'views' => 5, 'visits' => 2, 'scroll_avg' => 0, 'time_avg' => 0, 'scroll_sum' => 0, 'scroll_events' => 0, 'time_sum' => 0, 'time_events' => 0 ); };
$seed = function () use ( $pv, $D, $OLD ) {
	$GLOBALS['wpdb']->rows = array();
	sn_analytics_rollup_upsert( array( $pv( $D, '/kept/' ), $pv( $D, '/about/uses/' ), $pv( $OLD, '/old/' ) ) );
	$GLOBALS['wpdb']->log = array();
};
$main = "sumIf(_sample_interval, blob1 = 'pv') AS views";

// ── Window days: exactly the days the floored SQL window reads. ──
// The window reads its first day at now+300 s and its last at now-300 s (the
// edge skew in sn_analytics_rollup_window_days), so the expectation is built
// from the SAME second the code read, with the same skew, in the same zone.
// Within five minutes of a midnight a plain "now" straddles the boundary
// (failed at 23:56 UTC on 2026-10-04). The loop retries the rare call that
// crosses a second, so $now is exactly the code's time() ($t is the transient store).
$read = static function ( $tz ) { do { $t = time(); $w = sn_analytics_rollup_window_days( $tz ); } while ( $t !== time() ); return array( $t, $w ); };
$at   = static function ( $t, $ago, $zone ) { return ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $zone )->modify( "-{$ago} days" )->format( 'Y-m-d' ); };
$span = static function ( $a, $b ) { return (int) round( ( strtotime( $b . ' 12:00 UTC' ) - strtotime( $a . ' 12:00 UTC' ) ) / 86400 ) + 1; };
sn_analytics_rollup_window( false );
list( $now, $w ) = $read( 'America/New_York' );
$first = $at( $now + 300, 7, $ny ); $last = $at( $now - 300, 0, $ny );
ok( $first === $w[0] && $last === end( $w ) && $span( $first, $last ) === count( $w ) && count( $w ) >= 7, 'nightly window: 7 days ago (the floored lower bound) through today, ' . count( $w ) . ' days' );
sn_analytics_rollup_window( array( 'days' => 90, 'until' => 83 ) );
list( $now, $w ) = $read( '' );
$utc = new DateTimeZone( 'UTC' );
$first = $at( $now + 300, 90, $utc ); $last = $at( $now - 300, 84, $utc );
// Seven days, except while the skew straddles a UTC midnight (then six: the
// skewed first day has rolled and the skewed last has not).
$seven = $at( $now + 300, 0, $utc ) !== $at( $now - 300, 0, $utc ) || 7 === count( $w );
ok( $first === $w[0] && $last === end( $w ) && $span( $first, $last ) === count( $w ) && $seven, 'bounded batch: 90..84 days ago in UTC; day 83 (the exclusive upper bound) is not named, ' . count( $w ) . ' days' );
sn_analytics_rollup_window( false );
ok( array() === sn_analytics_rollup_window_days( 'Not/AZone' ), 'an invalid zone names no days (so nothing is deleted)' );

// ── A complete re-roll drops the key the fresh result no longer has. ──
$seed();
$GLOBALS['ae'] = array( $main => array( array( $pv( $D, '/kept/' ) ), false ) );
sn_analytics_run_rollup();
$db = $GLOBALS['wpdb'];
ok( ! $db->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ), 'complete read: the stale /about/uses/ row on the re-rolled day is gone' );
ok( $db->has( 'sn_analytics_daily', $D, 'path', '/kept/' ), 'complete read: the fresh /kept/ row is written' );
ok( $db->has( 'sn_analytics_daily', $OLD, 'path', '/old/' ), 'a day outside the window is untouched' );
$del = key( preg_grep( '/^DELETE FROM wp_sn_analytics_daily/', $db->log ) );
$ins = key( preg_grep( '/^INSERT INTO wp_sn_analytics_daily/', $db->log ) );
$com = key( array_filter( $db->log, function ( $q, $i ) use ( $del ) { return $i > $del && 'COMMIT' === $q; }, ARRAY_FILTER_USE_BOTH ) );
ok( null !== $del && 'START TRANSACTION' === $db->log[ $del - 1 ] && $del < $ins && $ins < $com, 'the delete and the write share one committed transaction' );

// ── A failed FIRST chunk of a 3-chunk write rolls the whole day back. ──
$seed();
$many = array();
for ( $i = 0; $i < 250; $i++ ) { $many[] = $pv( $D, "/p{$i}/" ); }
$GLOBALS['ae'] = array( $main => array( $many, false ), 'AS pageview_visits' => array( array_map( static fn( $r ) => array( 'pageview_visits' => 1, 'pv_weight' => 5 ) + $r, $many ), false ) );
$before = $GLOBALS['wpdb']->rows;
$GLOBALS["wpdb"]->inserts = 0; $GLOBALS["wpdb"]->fail_insert = 1;
sn_analytics_run_rollup();
$GLOBALS['wpdb']->fail_insert = 0;
$ins = preg_grep( '/^INSERT INTO wp_sn_analytics_daily/', $GLOBALS['wpdb']->log );
ok( 3 === count( $ins ) && in_array( 'ROLLBACK', $GLOBALS['wpdb']->log, true ) && $before['wp_sn_analytics_daily'] === $GLOBALS['wpdb']->rows['wp_sn_analytics_daily'], 'chunk 1 of 3 failed, chunk 3 succeeded: rolled back, stored rows unchanged (' . count( $ins ) . ' chunks)' );

// ── A failed read deletes nothing. ──
$seed();
$GLOBALS['ae'] = array( $main => null );
sn_analytics_run_rollup();
ok( $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && array() === preg_grep( '/^DELETE/', $GLOBALS['wpdb']->log ), 'failed read: no DELETE, every stored row stays' );

// ── A truncated read deletes nothing of the day it was cut at (it still upserts there). ──
$seed();
$GLOBALS['ae'] = array( $main => array( array( $pv( $D, '/kept/' ) ), true ) );
sn_analytics_run_rollup();
ok( $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && array() === preg_grep( "/^DELETE FROM wp_sn_analytics_daily.*'$D'/", $GLOBALS['wpdb']->log ), 'truncated read: no DELETE names the day it was cut at, so the stale row is not blanked by a partial set' );

// ── The answer comes newest day first, so the days after the cut are whole: they are replaced. ──
$E    = $day( 1 );
$busy = static fn( $d ) => array_map( static fn( $i ) => $pv( $d, sprintf( '/made-%04d', $i ) ), range( 1, 600 ) );
$at   = static fn( $table, $d ) => array_values( array_filter( $GLOBALS['wpdb']->rows[ 'wp_' . $table ] ?? array(), static fn( $r ) => $d === $r['day'] ) );
foreach ( array( 'first', 'second' ) as $nth ) {
	if ( 'first' === $nth ) { $seed(); sn_analytics_rollup_upsert( array( $pv( $E, '/gone/' ) ) ); }
	$GLOBALS['ae'] = array( $main => array( array_merge( $busy( $E ), $busy( $D ) ), true ) ); $GLOBALS['t'] = array();
	sn_analytics_run_rollup();
	$whole = $at( 'sn_analytics_daily', $E );
	$cut   = $at( 'sn_analytics_daily', $D );
	ok( 501 === count( $whole ) && 3000 === array_sum( array_column( $whole, 'views' ) ) && ! $GLOBALS['wpdb']->has( 'sn_analytics_daily', $E, 'path', '/gone/' ), "truncated read, $nth run: the day after the cut is replaced, 500 names and \"(other)\", and adds up" );
	ok( 500 === count( $cut ) && $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && ! $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '(other)' ), "truncated read, $nth run: the day of the cut keeps its stored rows and has 500 names in all, with no \"(other)\"", (string) count( $cut ) );
}
ok( 'the page-view answer reached its row limit' === ( $GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ]['failed']['why'] ?? '' ), 'truncated read: it is still not a full read of the window' );

// ── An empty result is breakage-shaped, never a reason to clear a window. ──
$seed();
$GLOBALS['ae'] = array();
sn_analytics_run_rollup();
ok( $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && array() === preg_grep( '/^DELETE/', $GLOBALS['wpdb']->log ), 'empty read: no DELETE in any rollup, every stored row stays' );

// ── A run with a read that reached its row limit logs one line and is not marked fresh. ──
$log  = tempnam( sys_get_temp_dir(), 'sn-cut' );
$was  = ini_set( 'error_log', $log );
$page = array( $pv( $D, '/new/' ) );
$utm  = array( 'AS packed' => array( array(), true ) );
foreach ( array( 'the main read' => array( $main => array( $page, true ) ), 'the UTM read' => array( $main => array( $page, false ) ) + $utm, 'two reads' => array( $main => array( $page, true ) ) + $utm, 'no read' => array( $main => array( $page, false ) ) ) as $cut => $ae ) {
	$seed(); $GLOBALS['t'] = array(); $GLOBALS['ae'] = $ae; file_put_contents( $log, '' );
	sn_analytics_run_rollup();
	$lines = count( preg_grep( '/a read reached its row limit/', file( $log ) ) );
	$fresh = false !== get_transient( SN_ANALYTICS_ROLLUP_FRESH_KEY );
	ok( ( 'no read' !== $cut ) === ( false !== get_transient( 'sn_analytics_rollup_cut' ) ), "row limit reached by $cut: " . ( 'no read' === $cut ? 'nothing holds the next run' : 'the next run is held for the usual time' ) );
	ok( $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/new/' ) && ( 'no read' === $cut ? array( 0, true ) : array( 1, false ) ) === array( $lines, $fresh ), "row limit reached by $cut: the rows are stored, log lines $lines, marked fresh " . ( $fresh ? 'yes' : 'no' ) );
}
ini_set( 'error_log', (string) $was );

// ── The run keeps a record of which days it read (inc/analytics-days-read.php). ──
$rec = static fn() => $GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ] ?? array();
$run = static function ( $ae ) use ( $seed ) { $seed(); $GLOBALS['t'] = array(); $GLOBALS['ae'] = $ae; sn_analytics_run_rollup(); };
$t0  = time();
unset( $GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ] );
$run( array( $main => null ) );
ok( 0 === ( $rec()['at'] ?? null ) && ( $rec()['failed']['at'] ?? 0 ) >= $t0 && 0 === strpos( (string) ( $rec()['failed']['why'] ?? '' ), 'the page-view totals were not read' ), 'failed read: the record keeps when and why, and no good read' );
$run( array( $main => array( array( $pv( $D, '/kept/' ) ), false ) ) );
$good = $rec()['at'] ?? 0;
ok( $good >= $t0 && null === $rec()['failed'], 'good read: its time is kept and the failure is over' );
$GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ]['at'] = $good - 5000;
$GLOBALS['wpdb']->inserts = 0; $GLOBALS['wpdb']->fail_insert = 2; $GLOBALS['__reported'] = array(); // 1 is the seed's own.
$run( array( $main => array( array( $pv( $D, '/kept/' ) ), false ) ) );
$GLOBALS['wpdb']->fail_insert = 0;
ok( $good - 5000 === $rec()['at'] && 'the page-view totals were read but not stored' === $rec()['failed']['why'], 'a write that was rolled back is not a good read' );
ok( in_array( 'the page-view totals were read but not stored', $GLOBALS['__reported'], true ), '   ...and the job is stored as failed' );
$GLOBALS['overcap_fails'] = true;
$run( array( $main => array( array( $pv( $D, '/kept/' ) ), false ) ) );
$GLOBALS['overcap_fails'] = false;
ok( $good - 5000 === $rec()['at'] && 0 === strpos( (string) $rec()['failed']['why'], 'the list of automated visitor-days was not read' ), 'the over-cap list did not read: the run stored nothing, and the record says so' );
// An answer with no rows, or one cut at the row limit, is not a full read of the window.
$cut_ae = array( $main => array( array( $pv( $D, '/kept/' ) ), true ), 'AS pageview_visits' => null ); // the second query fails too: its error is not the reason.
function snt_cron_report_failure( $reason ) { $GLOBALS['__reported'][] = (string) $reason; } // inc/cron-report-failure.php, pinned in tests/cron-history.php.
foreach ( array( 'the source answered with no page views' => array(), 'the page-view answer reached its row limit' => $cut_ae ) as $why => $ae ) {
	$GLOBALS['__reported'] = array();
	$was = array( 'at' => $t0 - 3 * DAY_IN_SECONDS, 'since' => $t0 - 20 * DAY_IN_SECONDS, 'not_read' => array( $OLD ), 'failed' => null );
	$GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ] = $was;
	$run( $ae );
	ok( $was['at'] === $rec()['at'] && array( $D ) === sn_analytics_days_not_read( $D, $D ) && array( $OLD ) === $rec()['not_read'], "$why: the last good read stays as it was and the days stay unread" );
	ok( $why === ( $rec()['failed']['why'] ?? '' ) && $rec()['failed']['at'] >= $t0, "$why: that is the reason kept, and nothing else" );
	ok( 1 === count( preg_grep( array() === $ae ? '/no page views/' : '/row limit/', $GLOBALS['__reported'] ) ), "$why: the job is stored as failed and says it once: " . implode( ' | ', $GLOBALS['__reported'] ) );
}
// Two answers about the same week that do not agree: one of them is not whole.
$pair = static function ( $views, $mass ) use ( $main, $pv, $D ) {
	$gated = array( 'day' => $D, 'path' => '/kept/', 'class' => 'human', 'pageview_visits' => min( 16, $mass ), 'pv_weight' => $mass );
	return array( $main => array( array( array( 'views' => $views ) + $pv( $D, '/kept/' ) ), false ), 'AS pageview_visits' => array( $mass > 0 ? array( $gated ) : array(), false ) );
};
foreach ( array( 'no page views in the first' => array( 0, 20 ), 'under half in the first' => array( 9, 20 ), 'none in the second' => array( 20, 0 ), 'under half in the second' => array( 20, 9 ) ) as $which => $n ) {
	$GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ] = array( 'at' => $t0 - 60, 'since' => $t0 - 20 * DAY_IN_SECONDS, 'not_read' => array(), 'failed' => null );
	$GLOBALS['__reported'] = array();
	$run( $pair( ...$n ) );
	ok( $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && array() === preg_grep( '/^(DELETE|INSERT)/', $GLOBALS['wpdb']->log ), "two answers, $which: nothing is written, the stored days stay" );
	ok( $t0 - 60 === $rec()['at'] && 'the two page-view answers do not agree' === ( $rec()['failed']['why'] ?? '' ) && array( 'the two page-view answers do not agree; the stored days are kept' ) === $GLOBALS['__reported'], "two answers, $which: not a good read, and the job says why once" );
	ok( false === get_transient( SN_ANALYTICS_ROLLUP_FRESH_KEY ), "two answers, $which: not marked fresh, so the next poke reads again" );
}
foreach ( array( 'the same' => array( 20, 20 ), 'half, as two samples can differ' => array( 10, 20 ), 'too few to tell' => array( 0, 9 ) ) as $which => $n ) {
	$run( $pair( ...$n ) );
	ok( ! $GLOBALS['wpdb']->has( 'sn_analytics_daily', $D, 'path', '/about/uses/' ) && null === $rec()['failed'], "two answers, $which: stored" );
}
$GLOBALS['ae'] = $pair( 0, 20 );
sn_analytics_rollup_window( array( 'days' => 14, 'until' => 7 ) ); sn_analytics_strict( 'on' );
ok( false === sn_analytics_pageviews_run_rollup() && 'the two page-view answers do not agree' === sn_analytics_strict()['tripped'], 'history batch: two answers that do not agree stop the recompute at that unit, with the reason' );
sn_analytics_rollup_window( false ); sn_analytics_strict( 'off' );
// A batch of the history recompute that got no rows read nothing for the days on the list.
foreach ( array( 'no rows' => array( array(), array( $OLD ) ), 'rows' => array( array( $main => array( array( $pv( $OLD, '/old/' ) ), false ) ), array() ) ) as $got => $case ) {
	$GLOBALS['o'][ SN_ANALYTICS_DAYS_READ_OPT ] = array( 'at' => $t0 - 60, 'since' => $t0 - 20 * DAY_IN_SECONDS, 'not_read' => array( $OLD ), 'failed' => null );
	$GLOBALS['ae'] = $case[0]; $GLOBALS['__reported'] = array();
	sn_analytics_rollup_window( array( 'days' => 14, 'until' => 7 ) ); sn_analytics_strict( 'on' );
	sn_analytics_pageviews_run_rollup();
	$tripped = sn_analytics_strict()['tripped'];
	sn_analytics_rollup_window( false ); sn_analytics_strict( 'off' );
	ok( '' === $tripped && $case[1] === $rec()['not_read'] && null === $rec()['failed'] && $t0 - 60 === $rec()['at'], "history batch, $got: " . ( $case[1] ? 'the day on the list stays on it' : 'the day leaves the list' ) );
	ok( array() === $GLOBALS['__reported'], "history batch, $got: it keeps its own status and fails no job" );
}
$GLOBALS['t'] = array();

// ── Each sibling writer replaces only its own scope. ──
$db = $GLOBALS['wpdb']; $db->rows = array(); $db->log = array();
sn_analytics_dims_upsert( array( array( 'day' => $D, 'dim' => 'referrer', 'value' => 'gone.example', 'class' => 'human', 'views' => 1, 'visits' => 1 ), array( 'day' => $D, 'dim' => 'country', 'value' => 'US', 'class' => 'human', 'views' => 1, 'visits' => 1 ) ) );
sn_analytics_pageroles_upsert( array( array( 'day' => $D, 'role' => 'entry', 'path' => '/gone/', 'views' => 1, 'visits' => 1 ), array( 'day' => $D, 'role' => 'exit', 'path' => '/exit/', 'views' => 1, 'visits' => 1 ) ) );
sn_analytics_events_upsert( array( array( 'day' => $D, 'name' => 'gone', 'visitors' => 1, 'events' => 1 ) ) );
$fresh = function ( $d ) { return array( array( 'day' => $d, 'value' => 'fresh', 'class' => 'human', 'views' => 1, 'visits' => 1, 'path' => '/fresh/', 'name' => 'fresh', 'events' => 1, 'visitors' => 1 ) ); };
$GLOBALS['ae'] = array( 'blob3) AS value' => null, 'AS value,' => array( $fresh( $D ), false ) );
sn_analytics_dims_run_rollup();
ok( $db->has( 'sn_analytics_dims', $D, 'value', 'gone.example' ), 'dims: the referrer read FAILED, so its stored row stays' );
ok( ! $db->has( 'sn_analytics_dims', $D, 'value', 'US' ), 'dims: the country read was complete, so its stale value is cleared' );
$GLOBALS['ae'] = array( 'blob3 NOT IN' => array( $fresh( $D ), false ), 'blob16 AS name' => array( $fresh( $D ), false ) );
sn_analytics_pageroles_run_rollup();
sn_analytics_events_run_rollup();
ok( ! $db->has( 'sn_analytics_page_roles', $D, 'path', '/gone/' ) && $db->has( 'sn_analytics_page_roles', $D, 'path', '/exit/' ), 'page roles: the entry re-roll clears stale entry rows and leaves the session rollup\'s exit rows' );
ok( ! $db->has( 'sn_analytics_events', $D, 'name', 'gone' ), 'events: a complete read clears the stale event name' );
$dims_deletes = preg_grep( '/^DELETE FROM wp_sn_analytics_dims/', $db->log );
ok( 1 === count( $dims_deletes ) && false !== strpos( reset( $dims_deletes ), "AND dim IN ('country'," ) && array() === preg_grep( "/'referrer'/", $dims_deletes ), 'dims: the DELETE is scoped to the complete dims and never names the failed one' );

// ── A cut answer for one dim, for the entry pages or for the campaigns: the days after the cut only. ──
$many = static fn( $d, $key ) => array_map( static fn( $i ) => array( 'day' => $d, $key => 'packed' === $key ? "s\x1fm\x1fc$i" : "/made-$i", 'class' => 'human', 'views' => 5, 'visits' => 1 ), range( 1, 600 ) );
$old  = array( 'class' => 'human', 'views' => 1, 'visits' => 1 );
$db->rows = array();
foreach ( array( $D, $E ) as $d ) {
	sn_analytics_dims_upsert( array( $old + array( 'day' => $d, 'dim' => 'referrer', 'value' => 'old.example' ), $old + array( 'day' => $d, 'dim' => 'country', 'value' => 'US' ) ) );
	sn_analytics_pageroles_upsert( array( $old + array( 'day' => $d, 'role' => 'entry', 'path' => '/old/' ), $old + array( 'day' => $d, 'role' => 'exit', 'path' => '/exit/' ) ) );
	sn_analytics_utm_upsert( array( $old + array( 'day' => $d, 'packed' => "old\x1fm\x1fc" ) ) );
}
$GLOBALS['ae'] = array( 'blob3) AS value' => array( array_merge( $many( $E, 'value' ), $many( $D, 'value' ) ), true ), 'AS value,' => array( $fresh( $D ), false ) );
sn_analytics_dims_run_rollup();
$GLOBALS['ae'] = array( 'blob3 NOT IN' => array( array_merge( $many( $E, 'path' ), $many( $D, 'path' ) ), true ) );
sn_analytics_pageroles_run_rollup();
$GLOBALS['ae'] = array( 'AS packed' => array( array_merge( $many( $E, 'packed' ), $many( $D, 'packed' ) ), true ) );
sn_analytics_utm_run_rollup();
foreach ( array( 'the sources' => array( 'sn_analytics_dims', 'value', 'old.example', 'value' ), 'the entry pages' => array( 'sn_analytics_page_roles', 'path', '/old/', 'path' ), 'the campaigns' => array( 'sn_analytics_utm', 'source', 'old', 'campaign' ) ) as $what => $w ) {
	ok( $db->has( $w[0], $D, $w[1], $w[2] ) && ! $db->has( $w[0], $D, $w[3], '(other)' ), "$what: the day of the cut keeps its stored row and gets no \"(other)\"" );
	ok( ! $db->has( $w[0], $E, $w[1], $w[2] ) && $db->has( $w[0], $E, $w[3], '(other)' ), "$what: the day after it is replaced and adds up" );
}
ok( ! $db->has( 'sn_analytics_dims', $D, 'value', 'US' ) && ! $db->has( 'sn_analytics_dims', $E, 'value', 'US' ), 'a dim whose own answer was whole is replaced on every day' );
ok( $db->has( 'sn_analytics_page_roles', $E, 'path', '/exit/' ), 'the exit pages are the session rollup\'s, and stay' );

// ── An answer cut inside a day that was stored whole: every name without a row there is in "(other)" already. ──
$views = static fn( $table ) => array_sum( array_column( $db->rows[ "wp_$table" ], 'views' ) );
$whole = array_merge( array_map( static fn( $i ) => array( 'path' => "/made-$i", 'views' => 2 ) + $pv( $D, '' ), range( 1, 5000 ) ), array_map( static fn( $i ) => array( 'path' => "/own-$i", 'views' => 1 ) + $pv( $D, '' ), range( 1, 40 ) ) );
foreach ( array( 470, 500, 520, 3000, 5010 ) as $n ) {
	$db->rows = array(); $GLOBALS['pages'] = array_map( static fn( $i ) => "/own-$i", range( 1, 40 ) );
	$GLOBALS['t'] = array(); $GLOBALS['ae'] = array( $main => array( $whole, false ), 'AS pageview_visits' => array( array( array( 'day' => $D, 'path' => '/made-1', 'class' => 'human', 'pageview_visits' => 1, 'pv_weight' => 10040 ) ), false ) );
	sn_analytics_run_rollup();
	$first = array( $views( 'sn_analytics_daily' ), count( $db->rows['wp_sn_analytics_daily'] ) );
	$GLOBALS['pages'][] = '/made-465'; // published after the day was stored.
	$GLOBALS['t'] = array(); $GLOBALS['ae'] = array( $main => array( array_slice( $whole, 0, $n ), true ) );
	sn_analytics_run_rollup();
	$then = array( $views( 'sn_analytics_daily' ), count( $db->rows['wp_sn_analytics_daily'] ) );
	ok( array( 10040, 501 ) === $first && $first === $then, "the paths, cut after row $n: the day keeps its 10,040 views, " . implode( ' then ', array( $first[0], $then[0] ) ) );
}
$writers = array(
	'the paths'       => array( 'sn_analytics_rollup_upsert', 'sn_analytics_daily', static fn( $i, $v ) => array( 'path' => "/made-$i", 'views' => $v ) + $pv( $D, '' ) ),
	'the sources'     => array( 'sn_analytics_dims_upsert', 'sn_analytics_dims', static fn( $i, $v ) => array( 'day' => $D, 'dim' => 'referrer', 'value' => "s$i.example", 'class' => 'human', 'views' => $v, 'visits' => 1 ) ),
	'the entry pages' => array( 'sn_analytics_pageroles_upsert', 'sn_analytics_page_roles', static fn( $i, $v ) => array( 'day' => $D, 'role' => 'entry', 'path' => "/made-$i", 'views' => $v, 'visits' => 1 ) ),
	'the campaigns'   => array( 'sn_analytics_utm_upsert', 'sn_analytics_utm', static fn( $i, $v ) => array( 'day' => $D, 'packed' => "s\x1fm\x1fc$i\x1ft$v", 'class' => 'human', 'views' => $v, 'visits' => 1 ) ),
);
foreach ( $writers as $what => list( $write, $table, $row ) ) {
	// One name has a second row under another spelling, or another term of the campaign, and both are one key to the table.
	$twin  = 'the campaigns' === $what ? $row( 7, 1 ) : array_map( static fn( $v ) => is_string( $v ) ? str_replace( array( '/made', 's7.' ), array( '/Made', 'S7.' ), $v ) : $v, $row( 7, 1 ) );
	$whole = array_merge( array_map( static fn( $i ) => $row( $i, 2 ), range( 1, 600 ) ), array( $twin ) );
	$db->rows = array();
	$write( $whole );
	$stored = $db->rows;
	$write( array( $row( 7, 2 ), $row( 520, 2 ), $row( 599, 2 ), $twin ), $D ); // two of them have no row of their own.
	ok( 1201 === $views( $table ) && 501 === count( $db->rows[ "wp_$table" ] ), "$what: a cut answer adds no name to a day whose rest is added up, and changes no total", $views( $table ) . ' views, ' . count( $db->rows[ "wp_$table" ] ) . ' rows' );
	$write( array( $row( 1, 9 ) ), $D );
	ok( 1208 === $views( $table ), "$what: a name with a row of its own there gets its new figure", (string) $views( $table ) );
	$db->rows = $stored; $db->fail_read = true;
	$write( array( $row( 1, 9 ), $row( 900, 1 ) ), $D );
	$db->fail_read = false;
	ok( $stored === $db->rows, "$what: when the stored names cannot be read the day stays as it is" );
	// "(other)" is the name of the rest of a day. A row that is sent with it, in any of these spellings, is one of the day's rows.
	$as    = static fn( $name, $v ) => array_replace( $row( 1, $v ), 'the campaigns' === $what ? array( 'packed' => "$name\x1f$name\x1f$name" ) : array( isset( $row( 1, 1 )['value'] ) ? 'value' : 'path' => $name ) );
	$names = array( '(other)', '(OTHER)', '(Other) ' );
	$got   = array();
	foreach ( $names as $name ) {
		foreach ( array( 0, 5 ) as $v ) { // the whole answer had no such row, or one of 5 views.
			$db->rows = array();
			$write( $v ? array_merge( $whole, array( $as( $name, $v ) ) ) : $whole );
			$write( array( $row( 1, 2 ), $as( $name, 5 ) ), $D );
			$got[] = $views( $table ) - $v . ' in ' . count( $db->rows[ "wp_$table" ] );
		}
	}
	ok( array( '1201 in 501' ) === array_values( array_unique( $got ) ), "$what: a row sent as \"(other)\" leaves the sum of the rest as it is", implode( ', ', $got ) );
	$got = array();
	foreach ( $names as $name ) {
		$db->rows = array();
		$write( array( $row( 1, 2 ), $as( $name, 1 ), $as( '(other)', 1 ) ) );
		$small = $views( $table ) . ' in ' . count( $db->rows[ "wp_$table" ] );
		$write( array( $row( 1, 2 ), $as( $name, 3 ), $row( 900, 40 ) ), $D );
		$got[] = "$small, then " . $views( $table ) . ' in ' . count( $db->rows[ "wp_$table" ] );
	}
	ok( array( '4 in 2, then 45 in 3' ) === array_values( array_unique( $got ) ), "$what: on a day with few names it is one name, and a cut answer still adds the new ones", implode( ' | ', $got ) );
	// Answers cut inside a day that was never stored whole, each with names of its own.
	$db->rows = array(); $got = array();
	foreach ( array( 1000, 2000, 3000 ) as $from ) {
		$write( array_map( static fn( $i ) => $row( $from + $i, 2 ), range( 1, 600 ) ), $D );
		$got[] = count( $db->rows[ "wp_$table" ] );
	}
	ok( array( 500, 500, 500 ) === $got, "$what: the day of the cut has 500 names, whatever the next answers name", implode( ', ', $got ) );
	$write( array( $row( 1001, 7 ) ), $D );
	ok( 1005 === $views( $table ), "$what: a name with a row of its own on a full day gets its new figure", (string) $views( $table ) );
	if ( 'the campaigns' !== $what ) {
		$write( array( $row( 4000, 90 ), array_replace( $row( 1, 1 ), 'the sources' === $what ? array( 'value' => '(direct)' ) : array( 'path' => '/own-1' ) ) ), $D );
		ok( 501 === count( $db->rows[ "wp_$table" ] ) && 1006 === $views( $table ), "$what: the site's own pages and direct visits are named on a full day too", count( $db->rows[ "wp_$table" ] ) . ' rows' );
	}
	$db->rows = array();
	$write( array_map( static fn( $i ) => $row( 1000 + $i, 2 ), range( 1, 300 ) ), $D );
	$write( array_merge( array_map( static fn( $i ) => $row( 2000 + $i, 1 ), range( 1, 300 ) ), array( $row( 4000, 90 ) ) ), $D );
	ok( 500 === count( $db->rows[ "wp_$table" ] ) && 600 + 90 + 199 === $views( $table ), "$what: the places that are left go to the new names with the most views", count( $db->rows[ "wp_$table" ] ) . ' rows, ' . $views( $table ) . ' views' );
}
$GLOBALS['pages'] = array(); $GLOBALS['t'] = array();

// ── The session rollup's exit bridge replaces its UTC day's exit rows. ──
$Y = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
foreach ( array( true, false ) as $capped ) {
	$db->rows = array();
	sn_analytics_pageroles_upsert( array( array( 'day' => $Y, 'role' => 'exit', 'path' => '/gone-exit/', 'views' => 1, 'visits' => 1 ), array( 'day' => $Y, 'role' => 'entry', 'path' => '/entry/', 'views' => 1, 'visits' => 1 ) ) );
	$GLOBALS['capped'] = $capped;
	sn_session_rollup_run( $Y );
	ok( $capped === $db->has( 'sn_analytics_page_roles', $Y, 'path', '/gone-exit/' ) && $db->has( 'sn_analytics_page_roles', $Y, 'path', '/entry/' ), $capped ? 'exit bridge: a row-capped read keeps the stored exit rows' : 'exit bridge: a complete read clears the stale exit row, entry rows untouched' );
}
foreach ( array( true, false ) as $capped ) {
	$db->rows = array(); $GLOBALS['capped'] = $capped; $GLOBALS['exits'] = array_map( fn( $i ) => "/e{$i}/", range( 1, 600 ) );
	sn_session_rollup_run( $Y );
	ok( ( $capped ? 500 : 501 ) === count( $db->rows['wp_sn_analytics_page_roles'] ) && ! $capped === $db->has( 'sn_analytics_page_roles', $Y, 'path', '(other)' ), 'exit bridge: 500 exit pages are named' . ( $capped ? ', and a row-capped read adds up no rest' : ' and the rest is "(other)"' ) );
}
$db->rows = array(); $GLOBALS['capped'] = true; $got = array();
foreach ( array( 'a', 'b', 'c' ) as $run ) {
	$GLOBALS['exits'] = array_map( fn( $i ) => "/$run{$i}/", range( 1, 600 ) );
	sn_session_rollup_run( $Y );
	$got[] = count( $db->rows['wp_sn_analytics_page_roles'] );
}
$GLOBALS['capped'] = false;
ok( array( 500, 500, 500 ) === $got, 'exit bridge: a day read with a row cap has 500 exit pages, whatever the next reads name', implode( ', ', $got ) );
// Two spellings of one page are one row to the table: counted together, and the replace commits.
$db->rows = array(); $db->log = array(); $GLOBALS['exits'] = array( '/About/', '/about/', '/about/' );
sn_session_rollup_run( $Y );
ok( array( '/about/' => '3' ) === array_column( $db->rows['wp_sn_analytics_page_roles'] ?? array(), 'views', 'path' ), 'exit bridge: two spellings of one exit page are stored as one row with both counts' );
ok( ! in_array( 'ROLLBACK', $db->log, true ), 'exit bridge: that write is complete, so the replace commits' );
$kept = $db->rows; $db->log = array(); $GLOBALS['exits'] = array_map( fn( $i ) => "/e{$i}/", range( 1, 150 ) ); $db->inserts = 0; $db->fail_insert = 1;
sn_session_rollup_run( $Y );
ok( in_array( 'ROLLBACK', $db->log, true ) && $kept === $db->rows, 'exit bridge: with the first of two statements refused the write is short, and the stored exits stay' );
$db->inserts = 0; sn_analytics_strict( 'on' );
sn_session_rollup_run( $Y );
ok( "the exit pages of $Y were not all stored" === sn_analytics_strict()['tripped'] && $kept === $db->rows, '   ...and in the history recompute that day is a unit that stopped, with the reason', sn_analytics_strict()['tripped'] );
$db->fail_insert = 0; sn_analytics_strict( 'off' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
