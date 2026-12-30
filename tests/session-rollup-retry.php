<?php
/**
 * A session day that was not read is read again: the nightly run queues each
 * missing day once for later the same day, and every night after, while the
 * source still holds it. Its reason is kept, and the owner's line, the watch
 * and the local read name the day. A stored day with no visits is not missing.
 *
 * Run: php tests/session-rollup-retry.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' ); define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 ); define( 'HOUR_IN_SECONDS', 3600 ); define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['hooks'] = array(); $GLOBALS['o'] = array(); $GLOBALS['queued'] = array(); $GLOBALS['table'] = array();
$GLOBALS['list_ok'] = true; $GLOBALS['fails'] = array(); $GLOBALS['strict'] = false; $GLOBALS['err'] = null; $GLOBALS['db_down'] = false;
function add_action( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['hooks'][ $h ][ $p ][] = $cb; } function add_filter() {}
function __( $s ) { return $s; } function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_date( $f, $t ) { return gmdate( $f, $t ); }
function get_option( $k, $d = false ) { return $GLOBALS['o'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['o'][ $k ] = $v; return true; }
function wp_schedule_single_event( $t, $h, $a = array() ) { $GLOBALS['queued'][] = array( $t, $h, $a ); return true; }
function sn_analytics_config() { return array( 'x' ); }
function sn_analytics_overcap_vdays() { return array( 'ok' => $GLOBALS['list_ok'], 'hashes' => array() ); }
function sn_analytics_strict() { return array( 'on' => $GLOBALS['strict'], 'tripped' => '' ); }
function sn_analytics_last_error( $since = 0 ) { return $GLOBALS['err']; }
function sn_analytics_rollup_window() { return array( 'days' => 7, 'until' => 0 ); }
function sn_analytics_site_tz_name() { return ''; }
function sn_analytics_fetch_session_events( $from, $to, $class ) { return array_intersect( array( $from, "$from $class" ), $GLOBALS['fails'] ) ? array( 'configured' => false ) : array( 'configured' => true, 'capped' => false, 'summaries' => array(), 'visits' => array() ); }
function snt_cron_report_failure( $reason ) { $GLOBALS['__reported'][] = (string) $reason; } // inc/cron-report-failure.php, pinned in tests/cron-history.php.
function sn_session_metrics() { return array( 'visits' => 0, 'bounce_rate' => 0, 'pages_per_visit' => 0, 'median_duration' => 0 ); }
class Wpdb { public $prefix = 'wp_'; public $last_error = '';
	function prepare( $q, ...$a ) { $a = 1 === count( $a ) && is_array( $a[0] ) ? $a[0] : $a; return preg_replace_callback( '/%[sd]/', static function () use ( &$a ) { return "'" . array_shift( $a ) . "'"; }, $q ); }
	function query( $q ) { if ( 0 === strpos( $q, 'INSERT' ) ) { if ( ! empty( $GLOBALS['write_fails'] ) ) { return false; } preg_match_all( "/\('(\d{4}-\d\d-\d\d)', 'human'/", $q, $m ); foreach ( $m[1] as $d ) { $GLOBALS['table'][ $d ] = 0; } } return 1; }
	function get_results( $q ) { $this->last_error = $GLOBALS['db_down'] ? 'gone' : ''; if ( $GLOBALS['db_down'] ) { return array(); }
		preg_match_all( "/'(\d{4}-\d\d-\d\d)'/", $q, $m ); ksort( $GLOBALS['table'] ); $out = array();
		foreach ( $GLOBALS['table'] as $d => $v ) { if ( $d >= $m[1][0] && $d <= $m[1][1] ) { $out[] = array( 'day' => $d, 'visits' => (string) $v, 'bounce_pct' => '0', 'ppv' => '0', 'median_dur' => '0' ); } }
		return $out; } }
$GLOBALS['wpdb'] = new Wpdb();
require dirname( __DIR__ ) . '/inc/analytics-session-rollup.php';
require_once dirname( __DIR__ ) . '/inc/analytics-days-read-words.php';
require_once dirname( __DIR__ ) . '/inc/desktop-mode-status-extra-reads-parts.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; $c ? ++$pass : ++$fail; echo ( $c ? 'PASS' : 'FAIL' ) . ": $m\n"; }
$day  = static fn( $ago ) => gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
$fire = static function ( ...$args ) { $GLOBALS['queued'] = array(); ksort( $GLOBALS['hooks'][ SN_SESSION_ROLLUP_HOOK ] ); foreach ( $GLOBALS['hooks'][ SN_SESSION_ROLLUP_HOOK ] as $cbs ) { foreach ( $cbs as $cb ) { $cb( ...$args ); } } return array_column( array_column( $GLOBALS['queued'], 2 ), 0 ); };
$fill = static function ( array $but = array(), $from = 20 ) use ( $day ) { $GLOBALS['table'] = array(); for ( $i = $from; $i >= 2; $i-- ) { if ( ! in_array( $i, $but, true ) ) { $GLOBALS['table'][ $day( $i ) ] = 5; } } };

echo "Group: the nightly run\n";
$fill();
ok( array() === $fire() && isset( $GLOBALS['table'][ $day( 1 ) ] ), 'a good night stores yesterday and queues nothing' );
$fill(); $GLOBALS['fails'] = array( $day( 1 ) ); $GLOBALS['err'] = array( 'code' => 503, 'message' => '', 'url' => 'https://api.example/SECRET', 'when' => time() );
ok( array( $day( 1 ) ) === $fire(), 'yesterday did not read: the same day is queued again' );
ok( SN_SESSION_ROLLUP_HOOK === $GLOBALS['queued'][0][1] && $GLOBALS['queued'][0][0] >= time() + HOUR_IN_SECONDS - 5, 'on the same job, an hour later' );
$kept = $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ][ $day( 1 ) ] ?? array();
ok( 'the sessions were not read: HTTP 503' === ( $kept['why'] ?? '' ) && ( $kept['at'] ?? 0 ) >= time() - 5, 'when and why are kept' );
$GLOBALS['list_ok'] = false; $GLOBALS['fails'] = array(); $fill();
ok( array( $day( 1 ) ) === $fire() && 0 === strpos( $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ][ $day( 1 ) ]['why'], 'the list of automated visitor-days was not read' ), 'the list did not read: the day is queued again too, with that reason' );
$GLOBALS['list_ok'] = true; $GLOBALS['write_fails'] = true; $fill(); $GLOBALS['__reported'] = array();
ok( array( $day( 1 ) ) === $fire() && 'the sessions were read but not stored' === $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ][ $day( 1 ) ]['why'], 'read but not stored: the day is queued again, with that reason and no read error beside it' );
ok( array( 'the sessions of ' . $day( 1 ) . ' were read but not stored' ) === $GLOBALS['__reported'], 'and the job is stored as failed' );
$GLOBALS['fails'] = array( $day( 1 ) . ' human' ); $fire();
ok( 0 === strpos( $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ][ $day( 1 ) ]['why'], 'the sessions were not read' ), 'people not read, and the other classes not stored: the read is the reason' );
$GLOBALS['fails'] = array(); $GLOBALS['write_fails'] = false; $GLOBALS['err'] = null;
$fill( array( 5, 9 ) );
ok( array( $day( 5 ), $day( 9 ) ) === $fire(), 'days missing from other nights are queued as well, the newest first' );
ok( $GLOBALS['queued'][1][0] > $GLOBALS['queued'][0][0], 'one after the other, not all at once' );

echo "\nGroup: a queued day\n";
ok( array() === $fire( $day( 5 ) ) && isset( $GLOBALS['table'][ $day( 5 ) ] ), 'a run that names a day stores it and queues nothing' );
ok( array( $day( 9 ) ) === $fire(), 'and it is not queued again' );
$fill(); $GLOBALS['fails'] = array( $day( 1 ) );
ok( array() === $fire( $day( 1 ) ), 'a named day that fails again waits for the next nightly run' );

echo "\nGroup: the job card on S&N Home\n";
$fill( array( 9 ) ); $GLOBALS['fails'] = array( $day( 1 ) ); $fire();
$sig  = static fn( array $args ) => md5( serialize( $args ) ); // as inc/cron-history.php stores it.
$at   = static fn( $t ) => gmdate( 'Y-m-d H:i:s', $t );
$bad  = time();
$row  = static fn( array $args, $failed, $ok ) => array( 'hook' => SN_SESSION_ROLLUP_HOOK, 'args_signature' => $sig( $args ), 'fires' => 1, 'failed' => $failed ? 1 : 0, 'last_failed' => $failed ? $at( $failed ) : null, 'last_ok_start' => $ok ? $at( $ok ) : null );
$card = static fn( ...$rows ) => snt_desktop_cron_24h_shape( $rows );
list( $again, $older ) = array( $GLOBALS['queued'][0], $GLOBALS['queued'][1] ); // yesterday, then the day from another night.
ok( array( SN_SESSION_ROLLUP_HOOK ) === $card( $row( array(), $bad, 0 ) )['failing'], 'a nightly run that failed is failing' );
$c = $card( $row( array(), $bad, 0 ), $row( $again[2], 0, $again[0] ) );
ok( array() === $c['failing'] && array( SN_SESSION_ROLLUP_HOOK ) === $c['recovered'] && 1 === $c['failed'], 'its day was read an hour later: recovered, and the failure still counts' );
ok( array( SN_SESSION_ROLLUP_HOOK ) === $card( $row( array(), $bad, 0 ), $row( $older[2], 0, $older[0] ) )['failing'], 'another day that was read does not stand in for it' );
ok( array( SN_SESSION_ROLLUP_HOOK ) === $card( $row( array(), $bad, 0 ), $row( $again[2], 0, $bad - 60 ) )['failing'], 'nor does a run of the same day from before the failure' );
ok( array( SN_SESSION_ROLLUP_HOOK ) === $card( $row( array(), $bad, 0 ), $row( $again[2], $again[0], 0 ) )['failing'], 'the day failed again: still failing' );
ok( array( SN_SESSION_ROLLUP_HOOK ) === $card( $row( $older[2], $bad, 0 ), $row( $again[2], 0, $again[0] ) )['failing'], 'a queued day that failed answers for itself only' );
$c = $card( array( 'hook' => 'sn_other' ) + $row( array(), $bad, 0 ), array( 'hook' => 'sn_other' ) + $row( $again[2], 0, $again[0] ) );
ok( array( 'sn_other' ) === $c['failing'], 'only this job is read this way' );

echo "\nGroup: limits\n";
$GLOBALS['fails'] = array();
$fill( range( 3, 19 ) );
ok( SN_SESSION_ROLLUP_RETRY_MAX === count( $fire() ), 'at most ' . SN_SESSION_ROLLUP_RETRY_MAX . ' days a night' );
$fill( array( 4 ) ); $GLOBALS['table'][ $day( 4 ) ] = 0;
ok( array() === $fire(), 'a stored day with no visits is a quiet day, not a missing one' );
$GLOBALS['table'] = array( $day( 200 ) => 5, $day( 2 ) => 5 ); $GLOBALS['o'] = array();
ok( array() === $fire(), 'days before the first one stored in the last ' . SN_SESSION_ROLLUP_RETRY_DAYS . ' are not holes' );
$fill( array( 5 ) ); $GLOBALS['db_down'] = true;
ok( array() === $fire(), 'the stored days could not be read: nothing is queued on a guess' );
ok( null === sn_analytics_not_read_figure()['sessions']['days'], 'and the local read says null, not an empty list' );
$GLOBALS['db_down'] = false;
$GLOBALS['table'] = array(); $GLOBALS['o'] = array(); $GLOBALS['fails'] = array( $day( 1 ) );
ok( array( $day( 1 ) ) === $fire(), 'an empty table and a first night that failed: that day is known to be missing' );
$GLOBALS['strict'] = true; $GLOBALS['o'] = array(); $fire( $day( 3 ) );
ok( ! isset( $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ] ), 'the history recompute keeps its own status' );
$GLOBALS['list_ok'] = false; $fire( $day( 3 ) );
ok( ! isset( $GLOBALS['o'][ SN_SESSION_ROLLUP_FAILED_OPT ] ), 'also when it is the list that did not read' );
$GLOBALS['strict'] = false; $GLOBALS['list_ok'] = true; $GLOBALS['fails'] = array();

echo "\nGroup: where the owner reads it\n";
$now = strtotime( gmdate( 'Y-m-d' ) . ' 12:00 UTC' ); // after the nightly run, whatever the time now.
$fill( array( 5 ) ); $GLOBALS['table'][ $day( 1 ) ] = 5;
$GLOBALS['o'] = array( SN_SESSION_ROLLUP_FAILED_OPT => array( $day( 5 ) => array( 'at' => $now, 'why' => 'the sessions were not read: HTTP 503' ), $day( 7 ) => array( 'at' => $now, 'why' => 'x' ) ) );
$f = sn_analytics_not_read_figure( $now )['sessions'];
ok( array( $day( 5 ) ) === $f['days'] && array( array( 'day' => $day( 5 ), 'at' => $now, 'why' => 'the sessions were not read: HTTP 503' ) ) === $f['failures'], 'the local read names the missing day, when and why; a day read since is gone from it' );
$line = sn_analytics_days_not_read_line( $now );
ok( false !== strpos( $line, $day( 5 ) ) && false !== strpos( $line, 'HTTP 503' ) && false === strpos( $line, 'Page views' ), 'so does the line in S&N Analytics: ' . $line );
$w = snt_watch_ripe_analytics_not_read( array(), $now );
ok( true === $w['ripe'] && false !== strpos( $w['note'], $day( 5 ) ) && false === strpos( $w['note'], '503' ), 'a day still missing after another night makes the watch due' );
$fill(); $GLOBALS['o'] = array( SN_SESSION_ROLLUP_FAILED_OPT => array( $day( 1 ) => array( 'at' => $now, 'why' => 'x' ) ) );
ok( false === snt_watch_ripe_analytics_not_read( array(), $now )['ripe'] && '' !== sn_analytics_days_not_read_line( $now ), 'last night alone does not: it is read again an hour later, and the line says so' );
ok( array() === sn_analytics_not_read_figure( $now - 9 * HOUR_IN_SECONDS )['sessions']['days'], 'before 06:15 UTC yesterday is not due yet, so it is not called missing' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
