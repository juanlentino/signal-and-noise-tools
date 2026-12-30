<?php
/**
 * inc/analytics-days-read.php: which site days the page-view totals were read
 * in full. A day is read once a good trailing run comes after its end; a day
 * that ended after the last good run is not read, and one that fell out of the
 * seven-day window before the source answered again stays not read until the
 * history recompute reads it. The stored totals of such a day are never called 0.
 *
 * Run: php tests/analytics-days-read.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/tmp/' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? ++$pass : ++$fail; echo ( $c ? 'PASS' : 'FAIL' ) . ": $m\n"; }

$GLOBALS['o'] = array(); $GLOBALS['err'] = null;
// The record reads the real clock: a zone where midnight is hours away.
$GLOBALS['tz'] = in_array( ( new DateTimeImmutable( 'now', new DateTimeZone( 'America/New_York' ) ) )->format( 'G' ), array( '23', '0' ), true ) ? 'Asia/Tokyo' : 'America/New_York';
function add_action() {} function add_filter() {}
function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; return true; }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_date( $f, $t ) { return ( new DateTimeImmutable( '@' . $t ) )->setTimezone( new DateTimeZone( $GLOBALS['tz'] ) )->format( $f ); }
function sn_analytics_site_tz_name() { return $GLOBALS['tz']; }
function sn_analytics_last_error( $since = 0 ) { $e = $GLOBALS['err']; return is_array( $e ) && $e['when'] >= $since ? $e : null; }
// The session days have their own suite: tests/session-rollup-retry.php.
function sn_session_rollup_not_read( $now ) { return array( 'days' => array(), 'failures' => array() ); } function sn_session_rollup_next_run( $now ) { return $now + 3600; }
require dirname( __DIR__ ) . '/inc/analytics-human-rule.php';
require dirname( __DIR__ ) . '/inc/analytics-days-read.php';
require dirname( __DIR__ ) . '/inc/analytics-days-read-words.php';

$ny    = new DateTimeZone( $GLOBALS['tz'] );
$noon  = ( new DateTimeImmutable( 'today 12:00', $ny ) )->getTimestamp(); // far from every midnight.
$day   = static fn( $ago ) => ( new DateTimeImmutable( '@' . $noon ) )->setTimezone( $ny )->modify( "-{$ago} days" )->format( 'Y-m-d' );
$at    = static fn( $ago ) => ( new DateTimeImmutable( '@' . $noon ) )->setTimezone( $ny )->modify( "-{$ago} days" )->getTimestamp();
$left  = static fn( $now = null ) => sn_analytics_days_not_read( $day( 30 ), $day( 0 ), $now ?? $noon );
$store = static function ( array $s ) { $GLOBALS['o'] = array( SN_ANALYTICS_DAYS_READ_OPT => $s + array( 'at' => 0, 'since' => 0, 'not_read' => array(), 'failed' => null ) ); };

echo "Group: before the first run on record\n";
ok( array() === $left() && null === sn_analytics_days_read_state(), 'no record yet: every stored day counts as read, as before' );

echo "\nGroup: the source stops answering\n";
$store( array( 'at' => $at( 3 ), 'since' => $at( 20 ) ) );
ok( array( $day( 3 ), $day( 2 ), $day( 1 ) ) === $left(), 'last good run at noon three days ago: that day is only half read, and the two after it were not read; today is still open' );
$midnight = ( new DateTimeImmutable( $day( 0 ) . ' 00:00', $ny ) )->getTimestamp();
$store( array( 'at' => $midnight - 600, 'since' => $at( 20 ) ) );
ok( array() === $left( $midnight + 1800 ), 'half an hour past midnight: the next run has not been missed, so yesterday still counts' );
ok( array( $day( 1 ) ) === $left( $midnight + 3601 ), 'an hour past midnight with no good run since: yesterday was not read in full' );
$store( array( 'at' => $midnight + 60, 'since' => $at( 20 ) ) );
ok( array() === $left(), 'one good run after midnight: yesterday is read' );

echo "\nGroup: a run that fails\n";
$GLOBALS['o'] = array(); $GLOBALS['err'] = array( 'code' => 503, 'message' => '<b>upstream</b> error', 'url' => 'https://api.example/accounts/SECRET', 'when' => time() );
$t0 = time();
sn_analytics_days_read_failed( 'the page-view totals were not read', $t0 );
$s = sn_analytics_days_read_state();
ok( 0 === $s['at'] && $s['since'] >= $t0, 'the first run on record failed: the record starts now and claims no good read' );
ok( $s['failed']['at'] >= $t0 && 'the page-view totals were not read: HTTP 503, upstream error' === $s['failed']['why'], 'its time and its reason are kept, tags stripped' );
ok( false === strpos( serialize( $GLOBALS['o'] ), 'SECRET' ), 'the request address is not stored' );
ok( array() === $left(), 'days that ended before the record began are not called unread' );
ok( array( $day( 0 ) ) === sn_analytics_days_not_read( $day( 30 ), $day( 0 ), $noon + 2 * DAY_IN_SECONDS ), 'the day it began in, once over, was not read' );
$GLOBALS['err']['when'] = $t0 - 60;
sn_analytics_days_read_failed( 'the page-view totals were not read', $t0 );
ok( 'the page-view totals were not read' === sn_analytics_days_read_state()['failed']['why'], 'an error recorded before the run began is not quoted as its reason' );
$store( array( 'at' => $at( 2 ), 'since' => $at( 20 ) ) );
sn_analytics_rollup_window( array( 'days' => 14, 'until' => 7 ) );
sn_analytics_days_read_failed( 'x', time() );
ok( null === sn_analytics_days_read_state()['failed'], 'a batch of the history recompute reports for itself: it is not the trailing run' );
sn_analytics_rollup_window( false );

echo "\nGroup: the source answers again\n";
$store( array( 'at' => $at( 3 ), 'since' => $at( 20 ), 'failed' => array( 'at' => $at( 1 ), 'why' => 'x' ) ) );
sn_analytics_days_read_ok( $GLOBALS['tz'] );
ok( array() === $left() && null === sn_analytics_days_read_state()['failed'] && sn_analytics_days_read_state()['at'] >= $t0, 'a short outage: the seven-day window reads the missed days, nothing stays unread and the failure is over' );
$store( array( 'at' => $at( 12 ), 'since' => $at( 20 ) ) );
sn_analytics_days_read_ok( $GLOBALS['tz'] );
$w = sn_analytics_rollup_window_days( $GLOBALS['tz'] );
ok( array( $day( 12 ), $day( 11 ), $day( 10 ), $day( 9 ), $day( 8 ) ) === $left() && $day( 7 ) === $w[0], 'a twelve-day outage: the days before the window it now reads stay unread' );
sn_analytics_days_read_ok( $GLOBALS['tz'] );
ok( 5 === count( $left() ), 'and later good runs keep them' );
sn_analytics_rollup_window( array( 'days' => 14, 'until' => 7 ) );
$before = sn_analytics_days_read_state()['at'];
sn_analytics_days_read_ok( $GLOBALS['tz'] );
sn_analytics_rollup_window( false );
ok( array() === $left(), 'the history recompute reads them, and they count again' );
ok( $before === sn_analytics_days_read_state()['at'], 'a recompute batch does not stand in for the trailing run' );

echo "\nGroup: what is kept, and the words\n";
$store( array( 'at' => $at( 900 ), 'since' => $at( 901 ) ) );
sn_analytics_days_read_ok( $GLOBALS['tz'] );
ok( SN_ANALYTICS_DAYS_READ_KEEP === count( sn_analytics_days_read_state()['not_read'] ), 'the newest ' . SN_ANALYTICS_DAYS_READ_KEEP . ' unread days are kept' );
$store( array( 'at' => $at( 3 ), 'since' => $at( 20 ), 'failed' => array( 'at' => $at( 0 ), 'why' => 'the page-view totals were not read: HTTP 503' ) ) );
$line = sn_analytics_days_not_read_line( $noon );
ok( false !== strpos( $line, $day( 3 ) . ' to ' . $day( 1 ) ) && false !== strpos( $line, 'HTTP 503' ) && false !== strpos( $line, wp_date( 'Y-m-d H:i', $at( 3 ) ) ), 'the owner\'s line names the days, the last good read and the reason: ' . $line );
ok( false === strpos( $line, '—' ), 'no em dash' );
$store( array( 'at' => $at( 0 ), 'since' => $at( 20 ), 'not_read' => array( $day( 12 ), $day( 11 ), $day( 9 ) ) ) );
ok( false !== strpos( sn_analytics_days_not_read_line( $noon ), $day( 12 ) . ' to ' . $day( 11 ) . ', ' . $day( 9 ) ), 'days in a row are one range' );
$store( array( 'at' => $at( 0 ), 'since' => $at( 20 ) ) );
ok( '' === sn_analytics_days_not_read_line( $noon ), 'every day read: no line' );

echo "\nGroup: the watch and the local read\n";
$ripe = static fn( $now = null ) => snt_watch_ripe_analytics_not_read( array(), $now ?? $noon );
$store( array( 'at' => $at( 0 ) - 3600, 'since' => $at( 20 ) ) );
ok( false === $ripe()['ripe'], 'read an hour ago: quiet' );
$store( array( 'at' => $midnight - 600, 'since' => $at( 20 ), 'failed' => array( 'at' => $at( 0 ), 'why' => 'x: HTTP 503, body of the answer' ) ) );
ok( false === $ripe()['ripe'], 'twelve hours without a good run: not a day yet' );
$store( array( 'at' => $at( 3 ), 'since' => $at( 20 ), 'failed' => array( 'at' => $at( 0 ), 'why' => 'x: HTTP 503, body of the answer' ) ) );
$r = $ripe();
ok( true === $r['ripe'] && false !== strpos( $r['note'], $day( 3 ) . ' to ' . $day( 1 ) ), 'more than a day without a good run: due, and the note names the days' );
ok( false === strpos( $r['note'], 'body of the answer' ), 'the provider\'s words stay in the local read' );
ok( $r['key'] === $ripe( $noon + 3600 )['key'], 'the same outage an hour later is the same state' );
$store( array( 'at' => $at( 0 ), 'since' => $at( 20 ), 'not_read' => array( $day( 12 ) ) ) );
ok( true === $ripe()['ripe'] && false !== strpos( $ripe()['note'], $day( 12 ) ), 'reads are back and a day is still missing: due until the recompute reads it' );
$store( array( 'at' => $at( 0 ), 'since' => $at( 120 ), 'not_read' => array( $day( 100 ) ) ) );
ok( false === $ripe()['ripe'], 'a day the source no longer holds is not something to act on' );
$GLOBALS['o'] = array();
ok( false === $ripe()['ripe'], 'no record yet: quiet' );
$store( array( 'at' => $at( 3 ), 'since' => $at( 20 ), 'failed' => array( 'at' => $at( 0 ), 'why' => 'x: HTTP 503' ) ) );
$f = sn_analytics_not_read_figure( $noon );
ok( array( $day( 3 ), $day( 2 ), $day( 1 ) ) === $f['page_views']['days'] && $at( 3 ) === $f['page_views']['last_read'] && array( 'at' => $at( 0 ), 'why' => 'x: HTTP 503' ) === $f['page_views']['last_failure'], 'the local read holds the days, the last good read and the last failure' );
$GLOBALS['o'] = array();
ok( array( 'days' => array(), 'last_read' => null, 'last_failure' => null ) === sn_analytics_not_read_figure( $noon )['page_views'], 'no record yet: no days and null, never a made-up time' );

$GLOBALS['o'] = array( SN_ANALYTICS_DAYS_READ_OPT => 'junk' );
ok( null === sn_analytics_days_read_state() && array() === $left(), 'an unusable record reads as none' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
