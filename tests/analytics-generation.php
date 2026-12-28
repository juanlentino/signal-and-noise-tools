<?php
/**
 * Standalone test: which Analytics Engine dataset a read uses
 * (inc/analytics-generation.php), and the second-generation statement of the
 * reads whose columns moved.
 *
 * Run: php tests/analytics-generation.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
const SN_ANALYTICS_DATASET = 'sn_pageviews';
const SN_ANALYTICS_CLASSES = array( 'human', 'suspect', 'bot' );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function add_action() {}
function add_filter() {}
$GLOBALS['opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
require __DIR__ . '/../inc/analytics-generation.php';
require __DIR__ . '/../inc/analytics-events-rollup.php';
require __DIR__ . '/../inc/analytics-utm.php';
require __DIR__ . '/../inc/analytics-sessions.php';
require __DIR__ . '/../inc/analytics-percentiles.php';
require __DIR__ . '/../inc/analytics-dims.php';

$oct20 = gmmktime( 12, 0, 0, 10, 20, 2026 );
$oct08 = gmmktime( 12, 0, 0, 10, 8, 2026 );

echo "\nThe stored verdict\n";
$good = array( 'ok' => true, 'day' => '2026-11-09', 'clean_from' => '2026-10-17', 'events_ok' => true, 'at' => 1, 'why' => 'x', 'frozen' => 1 );
$GLOBALS['opt'][ SN_ANALYTICS_V2_VERIFIED_OPT ] = $good; // read from the option: no test seam has run yet.
ok( 'sn_pageviews_v2' === sn_analytics_source( '2026-10-17' ) && 'sn_events_v2' === sn_analytics_source( '2026-10-17', 'events' ), 'a good stored verdict sends both kinds of read to the second generation' );
ok( 'sn_pageviews' === sn_analytics_source( '2026-10-16' ) && '2026-10-17 04:00:00' === sn_analytics_stitch( '2026-10-16' )['at'], 'a window from before its clean day is split at that day' );
$ripe = static fn( $v ) => snt_watch_ripe_analytics_v2_freeze( array(), 0, $v );
ok( array( 'ripe' => false, 'note' => '' ) === snt_watch_ripe_analytics_v2_freeze( array(), 0 ) && false === $ripe( array_diff_key( $good, array( 'frozen' => 1 ) ) )['ripe'], 'the watch is quiet while the reads use the second generation' );
unset( $GLOBALS['opt'][ SN_ANALYTICS_V2_VERIFIED_OPT ] );
$lost = snt_watch_ripe_analytics_v2_freeze( array(), 0 );
ok( true === $lost['ripe'] && false !== strpos( $lost['note'], 'the stored verdict is missing' ) && false !== strpos( $lost['note'], 'the second generation from 2026-10-17' ) && false === strpos( $lost['note'], 'legacy' ), 'the verdict is lost: the watch ripens and says what the reads follow' );
ok( array( 'ok' => true, 'clean_from' => '2026-10-17', 'events_ok' => true, 'frozen' => true ) === sn_analytics_v2_verdict(), 'the option is missing: the final verdict, in code' );
foreach ( array( 'not ok' => array( 'ok' => false ) + $good, 'an empty list' => array(), 'not a list' => 'x', 'an empty string' => '' ) as $what => $bad ) {
	$GLOBALS['opt'][ SN_ANALYTICS_V2_VERIFIED_OPT ] = $bad;
	$w = snt_watch_ripe_analytics_v2_freeze( array(), 0 );
	ok( empty( sn_analytics_v2_verdict()['ok'] ) && true === $w['ripe'] && false !== strpos( $w['note'], 'is not ok: every read uses the legacy dataset' ), "a stored verdict that is bad ({$what}) still wins, and the watch says the reads fall back" );
}
unset( $GLOBALS['opt'][ SN_ANALYTICS_V2_VERIFIED_OPT ] );
ok( true === $ripe( array( 'ok' => false ) + $good )['ripe'], 'a verdict that is not ok ripens it' );
$ev = $ripe( array( 'events_ok' => false ) + $good );
ok( true === $ev['ripe'] && false !== strpos( $ev['note'], 'custom-event reads use the legacy dataset' ), 'events not proven: only the custom-event reads fall back, and the note says so' );

echo "\nThe choice\n";
sn_analytics_v2_verified( false );
ok( 'sn_pageviews' === sn_analytics_source( '2026-10-10' ) && 'sn_pageviews' === sn_analytics_source( '2026-10-10', 'events' ), 'unverified: the legacy dataset, whatever the window' );
sn_analytics_v2_verified( true ); sn_analytics_v2_events_proven( true );
ok( 'sn_pageviews_v2' === sn_analytics_source( '2026-10-05' ) && 'sn_events_v2' === sn_analytics_source( '2026-10-05', 'events' ), 'verified and a window starting on the first full day: the second generation' );
ok( 'sn_pageviews' === sn_analytics_source( '2026-10-04' ) && 'sn_pageviews' === sn_analytics_source( '2026-10-04', 'events' ), 'a window reaching before the first full day stays on the legacy dataset, which holds all of it' );
ok( 'sn_pageviews' === sn_analytics_source( 'not-a-day' ) && 'sn_pageviews' === sn_analytics_source( '' ), 'a day that is not a day is the legacy dataset' );
ok( '2026-10-12' === sn_analytics_trailing_from( 7, $oct20 ) && '2026-10-19' === sn_analytics_trailing_from( 0, $oct20 ), 'a trailing window starts one day earlier than its days: the rollups floor to a local day' );

echo "\nThe clean day\n";
sn_analytics_v2_clean_from( '2026-10-09' );
ok( 'sn_pageviews' === sn_analytics_source( '2026-10-08' ) && 'sn_pageviews_v2' === sn_analytics_source( '2026-10-09' ), 'after a mismatch on Oct 8, a window that still holds that day stays on the legacy dataset; one that starts after it does not' );
sn_analytics_v2_verified( true );

echo "\nThe events dataset needs its own evidence\n";
sn_analytics_v2_clean_from( '2026-10-05' ); sn_analytics_v2_events_proven( false );
ok( 'sn_pageviews_v2' === sn_analytics_source( '2026-10-06' ) && 'sn_pageviews' === sn_analytics_source( '2026-10-06', 'events' ), 'pageviews verified, no custom event compared yet: event reads stay on the legacy dataset' );
sn_analytics_v2_events_proven( true );
ok( 'sn_events_v2' === sn_analytics_source( '2026-10-06', 'events' ), 'once a custom event matched exactly, event reads move too' );

echo "\nThe columns that moved\n";
ok( 'blob16' === sn_analytics_col( 'blob19', 'sn_pageviews_v2' ) && 'blob17' === sn_analytics_col( 'blob16', 'sn_pageviews_v2' ) && 'blob4' === sn_analytics_col( 'blob4', 'sn_pageviews_v2' ), 'pageviews: timezone 19 to 16, the custom event name 16 to 17, the rest where they were' );
ok( array( 'blob17', 'blob18', 'blob19', 'blob16' ) === array_map( static fn( $c ) => sn_analytics_col( $c, 'sn_events_v2' ), array( 'blob16', 'blob17', 'blob18', 'blob19' ) ), 'events: name, property, value one column later; timezone 16' );
ok( 'blob16' === sn_analytics_col( 'blob16', 'sn_pageviews' ) && 'blob19' === sn_analytics_col( 'blob19', 'sn_pageviews' ), 'the legacy dataset keeps every column' );

echo "\nThe statements, second generation\n";
sn_analytics_v2_verified( true ); sn_analytics_v2_events_proven( true ); sn_analytics_clock( $oct20 );
$e = sn_analytics_events_rollup_sql( 7 );
ok( false !== strpos( $e, 'blob17 AS name,' ) && false !== strpos( $e, 'FROM sn_events_v2' ) && false !== strpos( $e, "blob1 = 'ce'" ), 'custom events: the events dataset, name in blob17' );
$p = sn_analytics_event_props_rollup_sql( 7 );
ok( false !== strpos( $p, 'blob18 AS property, blob19 AS value,' ) && false !== strpos( $p, 'FROM sn_events_v2' ), 'event properties: the events dataset, property and value in blob18 and blob19' );
$u = sn_analytics_utm_rollup_sql( 7 );
ok( false !== strpos( $u, 'blob17 AS us, blob18 AS um, blob19 AS uc, blob20 AS utc,' ) && false !== strpos( $u, 'FROM sn_pageviews_v2' ) && false !== strpos( $u, "blob1 = 'pv' AND (blob17 != '' OR blob18 != '' OR blob19 != '' OR blob20 != '')" ) && false !== strpos( $u, 'GROUP BY day, us, um, uc, utc, class' ), 'UTM: grouped on the fields themselves, pageviews only (a custom event name in blob17 can never read as a source)' );
$s = sn_analytics_session_sql( '2026-10-06', '2026-10-19', 'human', 100 );
ok( false !== strpos( $s, 'blob17 AS ce,' ) && false !== strpos( $s, 'FROM sn_pageviews_v2' ), 'sessions: one read, the custom event name from blob17' );
ok( false !== strpos( sn_analytics_percentiles_sql( 'sc', 'double1', '2026-10-06', '2026-10-19', 'human' ), 'FROM sn_pageviews_v2' ), 'percentiles follow their own window' );
ok( false !== strpos( sn_analytics_dims_rollup_sql( 'timezone', 7 ), 'blob16 AS value,' ) && false !== strpos( sn_analytics_dims_rollup_sql( 'country', 7 ), 'blob4 AS value,' ), 'the timezone dimension reads blob16; the others did not move' );

echo "\nThe same statements, before the window clears the first full day\n";
sn_analytics_clock( $oct08 ); // a 7-day window from Oct 8 reaches Sep 30.
ok( false !== strpos( sn_analytics_events_rollup_sql( 7 ), 'blob16 AS name,' ) && false !== strpos( sn_analytics_events_rollup_sql( 7 ), 'FROM sn_pageviews ' ), 'verified, but the window reaches back: the legacy statement, column for column' );
ok( false !== strpos( sn_analytics_utm_rollup_sql( 7 ), 'blob20 AS packed,' ) && false !== strpos( sn_analytics_dims_rollup_sql( 'timezone', 7 ), 'blob19 AS value,' ), 'UTM packed and timezone blob19, as before' );
ok( false !== strpos( sn_analytics_session_sql( '2026-10-01', '2026-10-07', 'human', 100 ), 'blob16 AS ce,' ) && false !== strpos( sn_analytics_session_sql( '2026-10-01', '2026-10-07', 'human', 100 ), 'FROM sn_pageviews ' ), 'sessions over an older window too' );
sn_analytics_clock( 0 );

echo "\nUTM rows, repacked\n";
$sep = "\x1f";
$rows = sn_analytics_utm_pack_rows( array( array( 'us' => 'google', 'um' => 'cpc', 'uc' => 'Sale', 'utc' => 'kw' . $sep . 'ad1', 'views' => 3 ), array( 'us' => 'x', 'um' => '', 'uc' => '', 'utc' => '', 'views' => 1 ), array( 'packed' => 'legacy', 'views' => 2 ) ) );
ok( 'google' . $sep . 'cpc' . $sep . 'Sale' . $sep . 'kw' . $sep . 'ad1' === $rows[0]['packed'], 'five fields, in the legacy order' );
ok( 'x' . $sep . $sep . $sep . $sep === $rows[1]['packed'] && 5 === count( explode( $sep, $rows[1]['packed'] ) ), 'no term and no content still makes five fields' );
ok( array( 'google', 'cpc', 'Sale', 'kw', 'ad1' ) === array_values( sn_analytics_utm_split( $rows[0]['packed'] ) ), 'the existing splitter reads it back' );
ok( 'legacy' === $rows[2]['packed'], 'a legacy row passes through untouched' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
