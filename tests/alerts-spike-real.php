<?php
/**
 * Guard: a path spike is about a REAL page, and its mail says how much of the
 * path's traffic the beacon bot-signal score marks likely automated (inferred,
 * shown only, never subtracted).
 * The watch's note names what fired: one of the site's own addresses in it is
 * printed as stored, any other path cleaned.
 *
 * 2026-10-18: alerts_fired went ripe on a spike for /zz-sweep-missing-7f3a/,
 * a 404 the owner's own automated sweep had walked. Breaks already had to be
 * real pages; spikes passed only the junk-path rule.
 *
 * Run: php tests/alerts-spike-real.php
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['ids'] = array( '/notes/a/' => 11 );
function apply_filters( $h, $v ) { return $v; }
function add_filter() {}
function home_url( $p = '' ) { return 'https://example.test' . $p; }
function url_to_postid( $u ) { return $GLOBALS['ids'][ substr( $u, 20 ) ] ?? 0; }
function get_post_status( $id ) { return 'publish'; }
// The site's own addresses: one published note, no tags.
function get_posts() { return array( '/notes/0a1b2c3d4e5f6a7b/' ); }
function get_permalink( $p ) { return home_url( is_int( $p ) ? (string) array_search( $p, $GLOBALS['ids'], true ) : $p ); }
function get_terms() { return array(); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
// Analytics Engine, stubbed: the SQL each read sent, and the rows it answers.
$GLOBALS['sql'] = array(); $GLOBALS['ae'] = array(); $GLOBALS['ae_fail'] = false;
function add_action() {}
function get_option( $k, $d = false ) { return $d; }
function sn_analytics_query( $sql ) { $GLOBALS['sql'][] = $sql; return $GLOBALS['ae_fail'] ? null : $GLOBALS['ae']; }
require __DIR__ . '/../inc/analytics-bot-signals.php';
require __DIR__ . '/../inc/alerts.php';
require __DIR__ . '/../inc/alerts-cron.php';
require __DIR__ . '/../inc/alerts-automated.php';
require __DIR__ . '/../inc/analytics-derive.php';
require __DIR__ . '/../inc/link-codes.php'; // the watch's note asks what the site serves.
require __DIR__ . '/../inc/alerts-watch.php';

$T    = snt_alerts_thresholds();
$eval = static fn( $in ) => snt_alerts_evaluate( $in + array( 'today' => '2026-10-18', 'excluded' => 'sn_analytics_is_excluded_path', 'real' => 'snt_alerts_is_real_page' ), $T );
$keys = static fn( $a ) => array_column( $a, 'key' );

echo "A spike is a real page\n";
$sweep = array( 'views' => array( '/zz-sweep-missing-7f3a/' => 99 ), 'history' => array() );
ok( array( 'spike_site||2026-10-18' ) === $keys( $eval( $sweep ) ), 'a 404 at 99 views sends no path spike; its views still count toward the site total, which is unchanged' );
ok( array( 'spike|/notes/a/|2026-10-18' ) === $keys( $eval( array( 'views' => array( '/notes/a/' => 16 ), 'history' => array() ) ) ), 'a published note past the floor still fires' );
ok( array() === $keys( snt_alerts_evaluate( array( 'today' => '2026-10-18', 'views' => array( '/notes/a/' => 16 ), 'real' => null ), $T ) ), 'with no resolver no path spikes: the gate fails quiet, like breaks' );

echo "\nHow much looks automated\n";
$now = strtotime( '2026-10-18 15:00:00 UTC' );
$row = static fn( $vid, $bits, $human = 1, $views = 1 ) => array( 'day' => '2026-10-18', 'vid' => $vid, 'webdriver' => $bits & 1, 'no_input' => $bits & 2, 'ua_mismatch' => $bits & 4, 'headless' => $bits & 8, 'tz_mismatch' => $bits & 16, 'views' => $views, 'human' => $human );
$GLOBALS['ae'] = array( $row( 'a', 1 ), $row( 'b', 2 | 4 ), $row( 'c', 0 ), $row( 'd', 8 ), $row( 'e', 1, 0 ), $row( 'f', 1, 1, 99 ) );
$spike = array( 'key' => 'spike|/notes/a/|2026-10-18', 'kind' => 'spike', 'path' => "/notes/a/'x", 'day' => '2026-10-18', 'value' => 40, 'baseline' => 0, 'line' => 15 );
$site  = array( 'kind' => 'spike_site', 'path' => '' ) + $spike;
$out   = snt_alerts_automated_attach( array( $spike, $site ), $now );
ok( array( 'day' => '2026-10-18', 'visitor_days' => 4, 'likely' => 2 ) === $out[0]['automated'], 'four presumed-human visitor-days scored, two at the threshold; a non-human row and one over the page-view cap are left out' );
ok( ! array_key_exists( 'automated', $out[1] ), 'the site-wide spike is unchanged: no per-path read' );
ok( 1 === count( $GLOBALS['sql'] ) && false !== strpos( $GLOBALS['sql'][0], "blob2 IN ('/notes/a/\\'x', '/notes/a/\\'x/')" ) || false !== strpos( $GLOBALS['sql'][0], "blob2 IN ('/notes/a/\\'x/', '/notes/a/\\'x')" ), 'one read, for that path in both spellings, the path escaped as request text' );
$GLOBALS['ae_fail'] = true;
ok( null === snt_alerts_automated_attach( array( $spike ), $now )[0]['automated'], 'a failed read is null, never zero' );
$GLOBALS['ae_fail'] = false; $GLOBALS['ae'] = array();
ok( array( 'day' => '2026-10-18', 'visitor_days' => 0, 'likely' => 0 ) === snt_alerts_automated_attach( array( $spike ), $now )[0]['automated'], 'no signal-bearing row is zero visitor-days scored, which the mail calls not measured' );

// The five spikes with the most views are read; the rest say that they were not.
$GLOBALS['sql'] = array(); $GLOBALS['ae'] = array( $row( 'a', 1 ) );
$many = array( $site );
foreach ( array( 20, 90, 30, 80, 40, 70, 50 ) as $v ) { $many[] = array( 'path' => "/notes/$v/", 'value' => $v ) + $spike; }
$read = snt_alerts_automated_attach( $many, $now );
$got  = array();
foreach ( $read as $a ) { $got[] = $a['path'] . ( array_key_exists( 'automated', $a ) ? ( is_array( $a['automated'] ) ? ' read' : ' ' . var_export( $a['automated'], true ) ) : '' ); }
ok( array( '', '/notes/20/ false', '/notes/90/ read', '/notes/30/ false', '/notes/80/ read', '/notes/40/ read', '/notes/70/ read', '/notes/50/ read' ) === $got && 5 === count( $GLOBALS['sql'] ), 'seven spikes: five reads, for the five busiest, and the order of the mail stays: ' . implode( ', ', $got ) );
$GLOBALS['sql'] = array(); $t = 100.0;
$slow = snt_alerts_automated_attach( array_slice( $many, 1, 4 ), $now, static function () use ( &$t ) { return $t += 4.0; } );
ok( array( false, true, false, true ) === array_map( static fn( $a ) => is_array( $a['automated'] ), $slow ) && 2 === count( $GLOBALS['sql'] ), 'slow answers: no new read starts once ten seconds are used' );

echo "\nThe mail line\n";
$mail = static fn( $auto ) => snt_alerts_compose( array( array( 'automated' => $auto ) + $spike ), array(), 'S', 'u' )[1];
$m    = $mail( array( 'day' => '2026-10-18', 'visitor_days' => 4, 'likely' => 2 ) );
ok( false !== strpos( $m, 'Likely automated (inferred from beacon signals, shown only, never subtracted): 2 of 4 presumed-human visitor-days on this path (50%), UTC day 2026-10-18.' ), 'the share, its basis and its day' );
ok( false !== strpos( $mail( array( 'day' => '2026-10-18', 'visitor_days' => 0, 'likely' => 0 ) ), 'Likely automated: not measured; no presumed-human visitor-day on this path carried beacon signals (UTC day 2026-10-18).' ), 'nothing scored says not measured, never 0%' );
ok( false !== strpos( $mail( null ), 'Likely automated: could not be read just now, which is not the same as none.' ), 'a failed read says so' );
ok( false !== strpos( $mail( false ), 'Likely automated: not read. An hourly run reads the 5 spikes with the most views, and fewer when the answers are slow.' ), 'a spike past the limit says it was not read, never none and never a failure' );
ok( false === strpos( snt_alerts_compose( array( $site ), array(), 'S', 'u' )[1], 'Likely automated' ), 'the site-wide spike carries no such line' );
ok( 1 === substr_count( $m, "\n" . 'SPIKE: ' ) && 2 === count( explode( "\n", trim( explode( "\n\n", $m )[1] ) ) ), 'one line added under the spike line, nothing else moves' );
ok( false === strpos( $m, "\u{2014}" ), 'no em dashes' );

echo "\nThe watch's note\n";
$sent = static fn( $k ) => snt_watch_ripe_alerts( array(), $now, array( 'sent' => array( $k => $now - 60 ), 'last' => array( 'at' => $now, 'state' => 'evaluated' ) ) );
$held = static fn( $k ) => snt_watch_ripe_alerts( array(), $now, array( 'sent' => array(), 'last' => array( 'at' => $now, 'state' => 'evaluated', 'fired' => array( $k ), 'error' => 'wp_mail returned false' ) ) );
foreach ( array( 'cache|everything|2026-10-18 10:00:00', 'cache|12 urls|2026-10-18 10:00:00', 'break|/|2026-10-18', 'hn_new||hn42' ) as $k ) {
	ok( str_starts_with( $sent( $k )['note'], "mailed in the last 24 hours: $k; " ), "$k prints as it is" );
}
// A mailed spike is quiet, so a spike is only named here when its mail did not leave.
foreach ( array( 'spike_site||2026-10-18', 'spike|/notes/a/|2026-10-18', 'spike|/notes/0a1b2c3d4e5f6a7b/|2026-10-18' ) as $k ) {
	ok( ! $sent( $k )['ripe'] && $held( $k )['ripe'] && str_starts_with( $held( $k )['note'], "fired but NOT mailed (wp_mail returned false): $k; " ), "$k is named only when its mail did not leave" );
}
foreach ( array( 'break|/notes/0a1b2c3d4e5f6a7b|2026-10-18', 'hn_new|/r/abcd1234|hn42' ) as $k ) {
	ok( str_starts_with( $sent( $k )['note'], "mailed in the last 24 hours: $k; " ), "$k is the site's own address, so its name stays" );
}
ok( str_starts_with( $sent( 'break|/notes/9f8e7d6c5b4a3f2e/|2026-10-18' )['note'], 'mailed in the last 24 hours: break|/notes/{hash}/|2026-10-18; ' ), 'a name of the same shape that is no page is cleaned' );
$k = 'hn_new|/two words, and a comma/reader@example.test/5551234567/|hn42';
ok( str_starts_with( $sent( $k )['note'], 'mailed in the last 24 hours: hn_new|/{text}/{email}/{number}/|hn42; ' ), "a story's address prints cleaned, its kind and its story as they are" );
ok( str_starts_with( $held( $k )['note'], 'fired but NOT mailed (wp_mail returned false): hn_new|/{text}/{email}/{number}/|hn42; ' ), 'and the same when the mail did not leave' );
ok( str_starts_with( $sent( 'hn_front|/a|b, c|hn42' )['note'], 'mailed in the last 24 hours: hn_front|/{text}|hn42; ' ), 'the path runs to the last bar, whatever it holds' );
ok( "mailed:$k" === $sent( $k )['key'] && "unmailed:$k" === $held( $k )['key'], 'the key of the state is the alert as stored' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
