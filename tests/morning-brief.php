<?php
/** Standalone fixture tests for the R6a Operations morning brief. */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SNT_DEPLOY_REPOS', array( 'theme' => 'owner/theme', 'plugin' => 'owner/plugin' ) );
// WordPress core constants + i18n helper the composer relies on. WP always
// defines these; the harness did not, and the R6b search section was the first
// code path here to reach for them — it fataled the moment a fixture exercised it.
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $dec = 0 ) { return number_format( (float) $n, (int) $dec ); }
}

// Recording hooks: the send adds a phpmailer_init filter for the plain-text
// part and must remove it, or it would leak into the next plugin's email.
$GLOBALS['__hooks'] = array();
function add_action( $hook = '', $cb = null ) { $GLOBALS['__hooks'][ $hook ][] = $cb; }
function remove_action( $hook, $cb ) { $GLOBALS['__hooks'][ $hook ] = array_values( array_filter( $GLOBALS['__hooks'][ $hook ] ?? array(), static fn( $c ) => $c !== $cb ) ); return true; }
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function checked() {}
function wp_nonce_field() {}
function get_bloginfo( $key = '' ) { return 'Test Site'; }
function wp_specialchars_decode( $value, $flags = 0 ) { return $value; }
function is_email( $email ) { return false !== strpos( $email, '@' ); }
function human_time_diff( $from, $to = 0 ) { return '2 hours'; }
function current_datetime() { return new DateTimeImmutable( '2026-08-17 06:30:00', new DateTimeZone( 'America/New_York' ) ); }
function wp_timezone() { return new DateTimeZone( 'America/New_York' ); }

$GLOBALS['__settings'] = array();
function sn_setting( $key, $default = null ) { return $GLOBALS['__settings'][ $key ] ?? $default; }
$GLOBALS['__options'] = array( 'admin_email' => 'owner@example.com' );
function get_option( $key, $default = false ) { return $GLOBALS['__options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['__options'][ $key ] = $value; return true; }

$GLOBALS['__cron'] = array();
function wp_next_scheduled( $hook ) { return $GLOBALS['__cron'][ $hook ]['timestamp'] ?? false; }
function wp_schedule_event( $timestamp, $recurrence, $hook ) { $GLOBALS['__cron'][ $hook ] = compact( 'timestamp', 'recurrence' ); return true; }
function wp_unschedule_event( $timestamp, $hook ) { unset( $GLOBALS['__cron'][ $hook ] ); return true; }

$GLOBALS['__mail'] = array();
// Mirrors core: wp_mail fires phpmailer_init with the mailer, so a test can see
// the AltBody the send set while it was in flight.
function wp_mail( $to, $subject, $body, $headers = '' ) {
	$mailer = new stdClass();
	$mailer->AltBody = '';
	foreach ( $GLOBALS['__hooks']['phpmailer_init'] ?? array() as $cb ) { $cb( $mailer ); }
	$alt = $mailer->AltBody;
	$GLOBALS['__mail'][] = compact( 'to', 'subject', 'body', 'headers', 'alt' );
	return true;
}
// Ripe watches and the indexing report, driven by fixtures below.
$GLOBALS['__ripe'] = array();
function snt_watches_ripe() { return $GLOBALS['__ripe']; }
$GLOBALS['__report'] = null;
function sn_indexing_report() { if ( 'throw' === $GLOBALS['__report'] ) { throw new RuntimeException( 'report failed' ); } return $GLOBALS['__report']; }
function sn_bing_url_info_data() { return array( '/notes/a-note/' => array( 'state' => 'crawled', 'crawled' => '2026-10-01' ) ); }
function sn_bing_url_info_label( $a ) { return is_array( $a ) ? 'Bing crawled ' . $a['crawled'] : null; }

$GLOBALS['__scanned_at'] = time() - 7200; // the scan and the brief run on the same morning.
function sn_health_last_scan() { return array( 'scanned_at' => $GLOBALS['__scanned_at'], 'checks' => array( 'links' => array(), 'seo' => array() ) ); }
$GLOBALS['__skipped'] = array();
function sn_health_skipped_checks( $scan ) { return $GLOBALS['__skipped']; }
function sn_health_finding_total( $scan ) { return 2; }
function sn_health_advisory_total( $scan ) { return 4; }
function snt_cron_get_events_impl() {
	return array(
		array( 'hook' => 'sn_one', 'is_sn_owned' => true, 'has_handler' => true ),
		array( 'hook' => 'orphan', 'is_sn_owned' => false, 'has_handler' => false ),
	);
}
$GLOBALS['__firings'] = array( array( 'success' => false, 'fired_at_ts' => 900, 'elapsed_ms' => 10 ), array( 'success' => true, 'fired_at_ts' => 100, 'elapsed_ms' => 10 ) );
function snt_cron_history_for_hook( $hook, $limit = 10 ) { return $GLOBALS['__firings']; }
if ( is_file( __DIR__ . '/../inc/cron-report-failure.php' ) ) { require_once __DIR__ . '/../inc/cron-report-failure.php'; }
function sn_uptime_status_configured() { return true; }
function sn_uptime_status_fetch( $force = false ) { return array( 'rows' => array( array( 'status' => 'up' ), array( 'status' => 'down' ) ) ); }
function is_wp_error( $value ) { return false; }
function snt_deploy_status_for( $package ) { return array( 'state' => 'theme' === $package ? 'ok' : 'available' ); }
function snt_deploy_history_merged( $repos, $limit ) { return array( array( 'created_at' => '2026-08-17T05:00:00Z' ) ); }
function snt_deploy_runs_age_label( $runs ) { return '2 hours ago'; }
$GLOBALS['__drift'] = array( 'has_drift' => false, 'count' => 0, 'changed' => array(), 'added' => array(), 'removed' => array() );
function snt_config_drift_status() { return $GLOBALS['__drift']; }

require_once __DIR__ . '/lib/admin-post-url-stub.php';
if ( ! function_exists( 'sanitize_textarea_field' ) ) { function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); } }
require __DIR__ . '/../inc/watch-remedies.php';
require __DIR__ . '/../inc/morning-brief.php';

$pass = 0; $fail = 0;
function ok( $condition, $message ) { global $pass, $fail; if ( $condition ) { $pass++; echo "  PASS: $message\n"; } else { $fail++; echo "  FAIL: $message\n"; } }

echo "\nTest: default and collector\n";
ok( false === snt_morning_brief_enabled(), 'new mail surface defaults off' );
$data = snt_morning_brief_collect();
ok( 2 === $data['health']['findings'] && 4 === $data['health']['advisories'],
	'#1190: the collector carries the count of sn_health_advisory_total()' );
ok( 2 === $data['cron']['total'] && 1 === $data['cron']['failed'] && 1 === $data['cron']['history'] && array( 'sn_one' ) === ( $data['cron']['failing'] ?? null ), 'collector reads cron events and each owned job\'s last run' );
$GLOBALS['__firings'] = array_reverse( array( array( 'success' => false, 'fired_at_ts' => 100, 'elapsed_ms' => 10 ), array( 'success' => true, 'fired_at_ts' => 900, 'elapsed_ms' => 10 ) ) );
$over = snt_morning_brief_collect();
ok( 0 === $over['cron']['failed'] && false === strpos( snt_morning_brief_compose( $over ), 'sn_one' ), 'a failed run followed by a clean one is over: it does not stay in the brief' );
ok( 1 === $data['uptime']['up'] && 1 === $data['uptime']['attention'], 'collector summarizes uptime rows' );
ok( 'available' === $data['deploy']['plugin']['state'], 'collector reads deploy status helper' );

echo "\nTest: prose composer\n";
$body = snt_morning_brief_compose( $data );
ok( false !== strpos( $body, '2 fault-tier issues across 2 checks' ), 'compose narrates health facts as prose' );
ok( false !== strpos( $body, '2 scheduled events' ) && false !== strpos( $body, 'the last run failed for 1 of the 1 owned jobs with a recorded run: sn_one.' ), 'compose narrates cron facts, naming the job' );
ok( false !== strpos( $body, '1 of 2 monitors and heartbeats up' ), 'compose narrates uptime facts' );
ok( false !== strpos( $body, '1 update available' ), 'compose narrates deploy facts' );
ok( false === strpos( $body, 'Configuration drift' ), 'compose is silent when drift does not exist' );
$data['drift'] = array( 'has_drift' => true, 'count' => 3, 'changed' => array( 'a' ), 'added' => array( 'b' ), 'removed' => array( 'c' ) );
$body = snt_morning_brief_compose( $data );
ok( 1 === substr_count( $body, 'Configuration drift' ), 'compose adds exactly one drift sentence' );
ok( false !== strpos( $body, '1 changed, 1 added, and 1 removed' ), 'drift sentence states the diff shape' );

echo "\nTest: R6b search section\n";
// SILENT without data, on purpose: an operations brief that says "no search
// data" every morning for a site that never connected GSC is noise, and the
// setup nag belongs on the settings screen.
ok( false === strpos( $body, 'Google showed the site' ), 'compose is SILENT when nothing has synced' );
$data['search'] = array(
	'impressions' => 4200, 'clicks' => 61, 'zero_click' => 3,
	'top_query' => 'music provenance', 'synced_at' => time(),
	'window' => array( 'start' => '2026-07-01', 'end' => '2026-07-28' ),
);
$body = snt_morning_brief_compose( $data );
ok( false !== strpos( $body, 'Google showed the site 4,200 times' ), 'search sentence reports impressions' );
ok( false !== strpos( $body, '61 clicks' ), 'and clicks' );
ok( false !== strpos( $body, '2026-07-01 to 2026-07-28' ), "and names GOOGLE's window, not the brief's day" );
ok( false !== strpos( $body, '3 pages drew meaningful impressions without a single click' ), 'the zero-click count is called out — it is the actionable one' );
ok( false !== strpos( $body, '"music provenance"' ), 'and the most-seen query is quoted' );
ok( false === strpos( $body, 'has not been re-synced' ), 'a FRESH window raises no staleness sentence' );

// A window nobody refreshed must read as stale, not as current.
$data['search']['synced_at'] = time() - ( 9 * DAY_IN_SECONDS );
$body = snt_morning_brief_compose( $data );
ok( false !== strpos( $body, 'search window is 9 days old' ), 'a STALE window says so — otherwise old numbers read as this morning\'s' );

$data['search']['zero_click'] = 0;
$body = snt_morning_brief_compose( $data );
ok( false === strpos( $body, 'without a single click' ), 'no zero-click sentence when there are none' );
ok( 1 === substr_count( $body, 'Google showed the site' ), 'exactly one search sentence' );

echo "\nTest: subject, send, and cron\n";
ok( false !== strpos( snt_morning_brief_subject( $data ), '[Test Site] Morning operations brief' ), 'subject names the site and brief' );
$GLOBALS['__mail'] = array();
ok( true === snt_morning_brief_send( true ) && 1 === count( $GLOBALS['__mail'] ), 'test sender dispatches one email' );
ok( 0 === strpos( $GLOBALS['__mail'][0]['subject'], '[TEST] ' ), 'test sender prefixes the subject' );
ok( '2026-08-17 07:00' === ( new DateTimeImmutable( '@' . snt_morning_brief_next_run() ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d H:i' ), 'next run is 7:00 a.m. site time' );
$GLOBALS['__settings']['operations.morning_brief_enabled'] = true;
snt_morning_brief_maybe_schedule_cron();
ok( 'daily' === $GLOBALS['__cron'][ SNT_MORNING_BRIEF_CRON_HOOK ]['recurrence'], 'cron schedules daily when enabled' );
snt_morning_brief_maybe_schedule_cron();
ok( 1 === count( $GLOBALS['__cron'] ), 'cron scheduling is idempotent' );
// DST drift: wp_schedule_event repeats at fixed +86400s, so after a
// transition the pending firing lands off 7:00 site time. The init hook
// must re-anchor it rather than no-op on "already scheduled".
$drifted = ( new DateTimeImmutable( '2026-11-02 06:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp();
$GLOBALS['__cron'][ SNT_MORNING_BRIEF_CRON_HOOK ] = array( 'timestamp' => $drifted, 'recurrence' => 'daily' );
snt_morning_brief_maybe_schedule_cron();
$re_anchored = ( new DateTimeImmutable( '@' . $GLOBALS['__cron'][ SNT_MORNING_BRIEF_CRON_HOOK ]['timestamp'] ) )->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'H:i' );
ok( '07:00' === $re_anchored, 'a DST-drifted firing (6:00 site time) is re-anchored to 7:00' );

// #1190: if the mis-anchored occurrence already fired TODAY (LAST_SENT is
// today, site time), re-anchoring must land on TOMORROW at 7:00 -- landing
// back on today would send a second brief on the transition day.
$GLOBALS['__options'][ SNT_MORNING_BRIEF_LAST_SENT ] =
	( new DateTimeImmutable( '2026-08-17 06:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp();
$GLOBALS['__cron'][ SNT_MORNING_BRIEF_CRON_HOOK ] = array(
	'timestamp'  => ( new DateTimeImmutable( '2026-08-17 06:00:00', new DateTimeZone( 'America/New_York' ) ) )->getTimestamp(),
	'recurrence' => 'daily',
);
snt_morning_brief_maybe_schedule_cron();
$re_anchored2 = ( new DateTimeImmutable( '@' . $GLOBALS['__cron'][ SNT_MORNING_BRIEF_CRON_HOOK ]['timestamp'] ) )
	->setTimezone( new DateTimeZone( 'America/New_York' ) )->format( 'Y-m-d H:i' );
ok( '2026-08-18 07:00' === $re_anchored2,
	'#1190: already sent today -> re-anchor lands TOMORROW at 7:00, not a second send today' );
unset( $GLOBALS['__options'][ SNT_MORNING_BRIEF_LAST_SENT ] );

$GLOBALS['__settings']['operations.morning_brief_enabled'] = false;
snt_morning_brief_maybe_schedule_cron();
ok( false === wp_next_scheduled( SNT_MORNING_BRIEF_CRON_HOOK ), 'cron unschedules when disabled' );

echo "\nTest: settings shape\n";
$GLOBALS['__drift'] = array( 'has_drift' => true, 'count' => 2, 'changed' => array( 'a' ), 'added' => array( 'b' ), 'removed' => array() );
ob_start();
snt_morning_brief_render_settings();
$rendered = ob_get_clean();
ok( false !== strpos( $rendered, 'class="sn-fieldset"' ), 'settings render uses the digest fieldset shape' );
ok( false !== strpos( $rendered, 'name="snt_morning_brief_enabled"' ), 'settings render includes the opt-in toggle' );
ok( false !== strpos( $rendered, 'name="snt_morning_brief_test"' ), 'settings render includes a test-send action' );
ok( false !== strpos( $rendered, 'name="snt_alerts_enabled"' ) || ! function_exists( 'snt_alerts_enabled' ), 'the alerts toggle rides the same form whenever the alerts module is loaded' );
// The drift notice and its Acknowledge button are a warning about operations:
// they stayed on Connections > Cron (inc/config-drift.php) when this form
// moved to Settings > Notifications and reports. Drift is ON in this fixture.
ok( false === strpos( $rendered, 'snt_config_drift_acknowledge' ) && false === strpos( $rendered, 'Configuration drift' ), 'the brief form carries no drift notice and no Acknowledge button, drift or not' );
ok( 1 === substr_count( $rendered, '<form' ) && 1 === substr_count( $rendered, 'value="sn_morning_brief_save"' ), 'one form, one action' );


// ─── v13.90.0: watches that have come due ─────────────────────────────────
// Every other section speaks on every send, including to say "unavailable",
// because its subject always exists. A watch that is not due has nothing to
// report, and a daily line saying so would train the reader to skip the
// paragraph it sits in.
$base = array( 'health' => null, 'cron' => null, 'uptime' => null, 'deploy' => null, 'drift' => null, 'search' => null, 'watches' => array() );

$quiet = snt_morning_brief_compose( $base );
// Asserting the MARKER alone was too narrow: a mutation adding "No watches are
// due." passed, because that string does not contain "Watch due". The property
// is that the brief says nothing about watches at all.
ok( false === stripos( $quiet, 'watch' ) && false === stripos( snt_morning_brief_compose_html( $base ), 'watch' ),
	'NO ripe watches emits NOTHING about watches — silence is the signal, not a daily "nothing yet"' );

$loud = snt_morning_brief_compose( array_merge( $base, array( 'watches' => array(
	array( 'id' => 'x', 'label' => 'login-guard IPv6 ranges', 'note' => 'unchanged across 26 readings over 7.4 days', 'read' => 'sn-status{ipv6_criterion}' ),
) ) ) );
ok( false !== strpos( $loud, 'Watch due: login-guard IPv6 ranges' ), 'a ripe watch is named' );
ok( false !== strpos( $loud, '26 readings' ), 'with the evidence that ripened it, not a restatement of the label' );
ok( false !== strpos( $loud, "\nFor agents: sn-status{ipv6_criterion}" ) && false === strpos( $loud, 'Where to read it: sn-status' ), 'the tool slug rides on a "For agents" line, never in the human "Where to read it" line' );

// A finding an agent stored for the watch's current state rides under it.
$found = array_merge( $base, array( 'watches' => array(
	array( 'id' => 'x', 'label' => 'login-guard IPv6 ranges', 'note' => 'unchanged across 26 readings', 'read' => 'sn-status{ipv6_criterion}', 'finding' => array( 'text' => 'The share held for <b>26</b> readings.', 'recommend' => 'Build the ranges', 'at' => gmmktime( 12, 0, 0, 12, 2, 2026 ) ) ),
) ) );
$ft = snt_morning_brief_compose( $found );
ok( false !== strpos( $ft, "\nAI finding, Dec 2: The share held for <b>26</b> readings.\nRecommended: Build the ranges\n" ), 'TEXT: a stored finding sits under its watch, said to be AI-written and dated, then the recommendation' );
ok( strpos( $ft, '26 readings' ) < strpos( $ft, 'AI finding' ) && strpos( $ft, 'AI finding' ) < strpos( $ft, 'For agents:' ), 'TEXT: after the evidence, before the pointers' );
$fh = snt_morning_brief_compose_html( $found );
ok( false !== strpos( $fh, '<p>AI finding, Dec 2: The share held for &lt;b&gt;26&lt;/b&gt; readings.</p><p>Recommended: Build the ranges</p>' ), 'HTML: the same two lines, escaped' );
ok( false === strpos( $loud, 'AI finding' ) && false === strpos( $loud, 'Recommended:' ), 'a watch with no finding says nothing about one' );

// One sentence per watch, so two ripe watches cannot collapse into one line.
$two = snt_morning_brief_compose( array_merge( $base, array( 'watches' => array(
	array( 'id' => 'a', 'label' => 'first', 'note' => 'n1', 'read' => 'r1' ),
	array( 'id' => 'b', 'label' => 'second', 'note' => 'n2', 'read' => 'r2' ),
) ) ) );
ok( 2 === substr_count( $two, 'Watch due:' ), 'each ripe watch gets its own sentence' );

// The subject line must reflect them, or a due watch arrives under a heading
// that says nothing needs attention.
$s_quiet = snt_morning_brief_subject( $base );
$s_loud  = snt_morning_brief_subject( array_merge( $base, array( 'watches' => array( array( 'id' => 'a', 'label' => 'l', 'note' => 'n', 'read' => 'r' ) ) ) ) );
ok( $s_quiet !== $s_loud, 'a ripe watch changes the SUBJECT — it must not arrive under "nothing needs attention"' );


// ─── 2026-10-22: the index_gap watch reads as one line per page ───────────
// Before: the watch note pasted verbatim, one paragraph of raw Search Console
// URLs, ending "click Request indexing.. Read it with ...".
$inspect = static fn( $p ) => 'https://search.google.com/search-console/inspect?resource_id=sc-domain%3Aexample.test&id=https%3A%2F%2Fexample.test' . rawurlencode( $p );
$GLOBALS['__report'] = array(
	'request_total' => 3,
	'request_list'  => array(
		array( 'path' => '/notes/a-note/', 'coverage_state' => 'Crawled - currently not indexed', 'days' => 21, 'inspect_url' => $inspect( '/notes/a-note/' ) ),
		array( 'path' => '/about/', 'coverage_state' => 'Discovered - currently not indexed', 'days' => 16, 'inspect_url' => $inspect( '/about/' ) ),
		array( 'path' => '/notes/<b>/', 'coverage_state' => 'URL is unknown to Google', 'days' => 9, 'inspect_url' => $inspect( '/notes/<b>/' ) ),
	),
);
$gap_note = '2 published notes or pages not indexed after 14 days: /notes/a-note/ (Crawled - currently not indexed, 21 days since publish; Bing crawled 2026-10-01): ' . $inspect( '/notes/a-note/' ) . ' | /about/ (Discovered - currently not indexed, 16 days since publish; Bing not read yet): ' . $inspect( '/about/' ) . '. The API cannot request indexing: open each link and click Request indexing.';
$GLOBALS['__ripe'] = array( array( 'id' => 'index_gap', 'label' => 'a published note or page is not indexed after 14 days', 'note' => $gap_note, 'read' => 'signal-noise/indexing-requests{request_list}' ) );
$gdata = snt_morning_brief_collect();
ok( 3 === count( $gdata['watches'][0]['rows'] ?? array() ) && 3 === ( $gdata['watches'][0]['rows_total'] ?? 0 ), 'collect attaches the ranked request list to a ripe index_gap watch' );
ok( 'Bing crawled 2026-10-01' === ( $gdata['watches'][0]['rows'][0]['bing'] ?? '' ), 'and keeps the Bing state the old note carried' );
ok( ! isset( $gdata['watches'][0]['finding'] ), 'collect attaches no finding when none is stored' );
snt_watch_finding_set( 'index_gap', snt_watch_state_key( $GLOBALS['__ripe'][0] ), 'All three are in the sitemap.', 'Click Request indexing' );
$fdata = snt_morning_brief_collect();
ok( 'All three are in the sitemap.' === ( $fdata['watches'][0]['finding']['text'] ?? '' ), 'collect attaches the stored finding for the watch\'s current state' );
$ftext = snt_morning_brief_compose( $fdata );
ok( false !== strpos( $ftext, "\nAI finding, " ) && false !== strpos( $ftext, "\nRecommended: Click Request indexing\n" ) && false !== strpos( snt_morning_brief_compose_html( $fdata ), '<p>Recommended: Click Request indexing</p>' ), 'and the index_gap block, which renders rows instead of its note, shows it too' );
unset( $GLOBALS['__options'][ SNT_WATCH_FINDINGS_OPT ] );
// 2026-10-31: a page the owner marked requested, with no crawl since, waits quietly: not in the brief.
require_once __DIR__ . '/../inc/search-console-requested.php';
$GLOBALS['__cov'] = array( 'entries' => array( '/about/' => array( 'coverage_state' => 'Discovered - currently not indexed', 'indexed' => false, 'last_crawl_time' => '' ) ) );
if ( ! function_exists( 'snt_gsc_coverage_data' ) ) { function snt_gsc_coverage_data() { return $GLOBALS['__cov']; } }
$GLOBALS['__options'][ SNT_GSC_REQUESTED_OPTION ] = array( '/about/' => time() - 86400 );
$qdata = snt_morning_brief_collect();
ok( array( '/notes/a-note/', '/notes/<b>/' ) === array_column( $qdata['watches'][0]['rows'] ?? array(), 'path' ) && 2 === ( $qdata['watches'][0]['rows_total'] ?? 0 ), 'a row marked requested and waiting on Google leaves the brief, and the total says so' );
unset( $GLOBALS['__options'][ SNT_GSC_REQUESTED_OPTION ] );

$saved = $GLOBALS['__report'];
$GLOBALS['__report'] = 'throw';
$tdata = snt_morning_brief_collect();
ok( ! isset( $tdata['watches'][0]['rows'] ) && false !== strpos( snt_morning_brief_compose( $tdata ), 'a published note or page is not indexed after 14 days' ), 'a failing indexing report never stops the brief: the watch keeps its own note' );
$GLOBALS['__report'] = $saved;

$text  = snt_morning_brief_compose( $gdata );
$lines = explode( "\n", $text );
$page_lines = array_values( array_filter( $lines, static fn( $l ) => 0 === strpos( $l, '- /' ) ) );
ok( 3 === count( $page_lines ), 'TEXT: one line per page' );
ok( false !== strpos( $page_lines[0], '/notes/a-note/: Crawled - currently not indexed, 21 days open to search engines, Bing crawled 2026-10-01' ), 'TEXT: each line reads path, Google state, days, Bing' );
$url_lines = array_values( array_filter( $lines, static fn( $l ) => false !== strpos( $l, 'https://' ) ) );
ok( 3 === count( array_filter( $url_lines, static fn( $l ) => false !== strpos( $l, 'search.google.com' ) ) ) && array() === array_filter( $url_lines, static fn( $l ) => ! preg_match( '/^(  Inspect|Integrity › Trust checks|Integrity › Reports): https:\/\/\S+$/u', $l ) ), 'TEXT: every URL sits on its own short labeled line ("Inspect:", a screen name), never mid-sentence' );
ok( in_array( 'Integrity › Reports: https://example.test/wp-admin/admin.php?page=sn-theme-options&tab=tools&sub=reports', $lines, true ), 'TEXT: "where to read it" is the Integrity › Reports screen as "Integrity › Reports: <absolute URL>"' );
ok( false === strpos( $text, 'Where to read it: signal-noise/' ) && in_array( 'For agents: signal-noise/indexing-requests{request_list}', $lines, true ), 'TEXT: the tool slug is out of the human line, kept on a "For agents" line' );
ok( false === strpos( $text, '..' ), 'TEXT: no double period anywhere' );
ok( false !== strpos( $text, 'Integrity › Reports' ), 'TEXT: points at the request list in Integrity › Reports' );
ok( false === strpos( $text, ' | ' ), 'TEXT: the pasted note (pipe-joined) is gone' );

$html = snt_morning_brief_compose_html( $gdata );
ok( 3 === substr_count( $html, '<li>' ), 'HTML: one list item per page' );
ok( 3 === substr_count( $html, '>Inspect</a>' ), 'HTML: each page has a short labeled Inspect link' );
ok( false === strpos( strip_tags( $html ), 'https://' ), 'HTML: no raw URL shows as text' );
ok( false !== strpos( $html, 'href="https://search.google.com/search-console/inspect?resource_id=sc-domain%3Aexample.test&amp;id=' ), 'HTML: the href is escaped' );
ok( false !== strpos( $html, '/notes/&lt;b&gt;/' ) && false === strpos( $html, '/notes/<b>/' ), 'HTML: paths are escaped' );
ok( false === strpos( $html, '..' ), 'HTML: no double period' );
ok( false !== strpos( $html, '<html lang="en">' ), 'HTML: the document declares its language' );
ok( false !== strpos( $html, '<p><a href="https://example.test/wp-admin/admin.php?page=sn-theme-options&amp;tab=tools&amp;sub=reports">Integrity › Reports</a></p>' ), 'HTML: "where to read it" is a link to Integrity › Reports' );
ok( false !== strpos( $html, 'For agents: <code>signal-noise/indexing-requests{request_list}</code>' ) && false === strpos( $html, 'Where to read it' ), 'HTML: the slug sits on the small agents line, not in a human line' );

// Any other watch whose note carries a URL: the link moves off the sentence.
$other = array_merge( $base, array( 'watches' => array(
	array( 'id' => 'x', 'label' => 'a ticket moved', 'note' => 'see https://core.trac.wordpress.org/ticket/65551.', 'read' => 'https://core.trac.wordpress.org/ticket/65551' ),
) ) );
$ot = snt_morning_brief_compose( $other );
ok( false === strpos( $ot, '..' ) && 0 === count( array_filter( explode( "\n", $ot ), static fn( $l ) => false !== strpos( $l, 'https://' ) && ! preg_match( '/^\s+\[\d+\] https:/', $l ) ) ), 'TEXT: a URL in any watch note or read moves to its own footnote line' );
$oh = snt_morning_brief_compose_html( $other );
ok( false !== strpos( $oh, '>core.trac.wordpress.org</a>' ) && false === strpos( strip_tags( $oh ), 'https://' ), 'HTML: and becomes a link labeled by its host' );

// The send: HTML body, plain-text part via core's phpmailer_init, hook removed after.
$GLOBALS['__mail'] = array();
snt_morning_brief_send();
$m = $GLOBALS['__mail'][0];
ok( false !== stripos( implode( "\n", (array) $m['headers'] ), 'Content-Type: text/html' ), 'SEND: the body goes out as HTML' );
ok( 0 === strpos( ltrim( $m['body'] ), '<!DOCTYPE html>' ) && false !== strpos( $m['alt'], '- /notes/a-note/:' ), 'SEND: the plain-text part rides along as the alternative' );
ok( array() === ( $GLOBALS['__hooks']['phpmailer_init'] ?? array() ), 'SEND: the plain-text hook is removed, so it cannot leak into another email' );
$GLOBALS['__ripe'] = array();

// ─── 2026-10-22: the summary reads as short labeled lines ─────────────────
// Owner: the opening paragraph packed everything into one block. Same facts,
// same numbers, one line each; nothing is dropped.
$sdata                        = $data;
$sdata['search']['top_query'] = 'a <b> query';
$stext   = snt_morning_brief_compose( $sdata );
$slines  = explode( "\n", $stext );
$labels  = array( 'Health', 'Trust checks', 'Cron', 'Uptime', 'Versions', 'Search (last 4 weeks)', 'Last deploy', 'Drift' );
$missing = array_filter( $labels, static fn( $l ) => array() === array_filter( $slines, static fn( $x ) => 0 === strpos( $x, $l . ': ' ) ) );
ok( array() === $missing, 'TEXT: one labeled line each: ' . implode( ', ', $labels ) . ( $missing ? ' (missing: ' . implode( ', ', $missing ) . ')' : '' ) );
$every = array_merge( ...array_values( snt_morning_brief_sentences( $sdata ) ) );
ok( count( $every ) >= 9 && array() === array_filter( $every, static fn( $x ) => false === strpos( $stext, $x ) ), 'TEXT: every sentence the paragraph carried is still there, word for word (nothing removed)' );
ok( false !== strpos( $stext, 'Search (last 4 weeks): Google showed the site 4,200 times and sent 61 clicks over 2026-07-01 to 2026-07-28.' ), 'TEXT: the search label comes from the stored dates (28 days), the dates still named' );
ok( strpos( $stext, 'Search (' ) < strpos( $stext, 'Last deploy: ' ), 'TEXT: state first, then the last deploy' );
$shtml = snt_morning_brief_compose_html( $sdata );
ok( count( $labels ) === substr_count( $shtml, '<th scope="row"' ) && false !== strpos( $shtml, '>Health</th>' ) && false !== strpos( $shtml, '>Trust checks</th>' ), 'HTML: a table, the label as each row\'s header' );
ok( false !== strpos( $shtml, '&quot;a &lt;b&gt; query&quot;' ) && false === strpos( $shtml, '<b> query' ), 'HTML: summary values are escaped' );

// ─── the trust checks line ────────────────────────────────────────────────
// No reader loaded here (the real readings are in tests/morning-brief-trust.php):
// unknown is "not read", never "clear".
ok( null === $data['trust'] && in_array( 'Trust checks: not read.', $slines, true ), 'TRUST: helpers absent reads "not read", never "all clear"' );
ok( in_array( 'Integrity › Trust checks: https://example.test/wp-admin/admin.php?page=sn-theme-options&tab=tools&sub=trust', $slines, true ), 'TRUST: the text line carries the Trust checks screen on its own line' );
ok( false !== strpos( $shtml, '<a href="https://example.test/wp-admin/admin.php?page=sn-theme-options&amp;tab=tools&amp;sub=trust">Integrity › Trust checks</a>' ), 'TRUST: and the HTML row links to it' );
if ( ! function_exists( 'snt_trust_check_keys' ) ) {
	function snt_trust_check_keys() { return array( 'provenance_integrity' => array( 'label' => 'Provenance integrity' ), 'ledger_ci' => array( 'label' => 'Ledger CI' ), 'rights_signals' => array( 'label' => 'Rights signals' ), 'rights_anchored' => array( 'label' => 'Rights anchoring' ) ); }
	function snt_trust_reading( $c ) { $n = (int) ( $c['count'] ?? 0 ); return null === $c ? array( 'state' => 'not_run', 'count' => 0, 'text' => 'not run' ) : array( 'state' => $n ? 'findings' : 'clear', 'count' => $n, 'text' => $n ? $n . ' finding' : 'clear' ); }
}
$tscan = array( 'checks' => array( 'provenance_integrity' => array( 'count' => 0 ), 'ledger_ci' => array( 'count' => 1 ), 'rights_signals' => array( 'count' => 0 ), 'rights_anchored' => array( 'count' => 0 ) ) );
$tdata = array_merge( $base, array( 'trust' => snt_morning_brief_trust( $tscan ) ) );
ok( false !== strpos( snt_morning_brief_compose( $tdata ), "Trust checks: Ledger CI: 1 finding; the other 3 clear.\n" ), 'TRUST: a finding is named with its check' );
ok( false !== strpos( snt_morning_brief_subject( $tdata ), ': 1 needs attention' ) && false === strpos( snt_morning_brief_subject( $base ), 'attention' ), 'TRUST: a trust finding counts in the subject, so it never arrives under "all clear"' );
$tscan['checks']['ledger_ci']['count'] = 0;
ok( false !== strpos( snt_morning_brief_compose( array_merge( $base, array( 'trust' => snt_morning_brief_trust( $tscan ) ) ) ), "Trust checks: all clear (4 of 4).\n" ), 'TRUST: four clear readings read "all clear"' );

// ─── checks that could not run, and an old scan ───────────────────────────
echo "\nTest: a check that could not run is not a clear one\n";
$clean = array_merge( $base, array(
	'health' => array( 'scanned_at' => time() - 7200, 'findings' => 0, 'advisories' => 0, 'checks' => 20 ),
	'cron'   => array( 'total' => 2, 'owned' => 1, 'orphans' => 0, 'failed' => 0, 'history' => 1 ),
	'uptime' => array( 'configured' => true, 'total' => 2, 'up' => 2, 'attention' => 0, 'error' => false ),
	'deploy' => array( 'theme' => array( 'state' => 'ok' ), 'plugin' => array( 'state' => 'ok' ) ),
	'drift'  => null,
	'trust'  => array( array( 'label' => 'Rights signals', 'state' => 'clear', 'count' => 0, 'text' => 'clear' ) ),
) );
ok( false !== strpos( snt_morning_brief_subject( $clean ), ': all clear' ), 'control: every check ran on a fresh scan, the subject is "all clear"' );
$GLOBALS['__skipped'] = array( 'seo' => array( 'label' => 'Analytics ingest', 'count' => 0, 'skipped' => 'The query failed.' ) );
$one = snt_morning_brief_collect();
ok( 1 === $one['health']['checks'] && array( 'Analytics ingest' ) === ( $one['health']['skipped'] ?? null ), 'GAPS: the collector takes a check that could not run out of the count and keeps its name' );
ok( false !== strpos( snt_morning_brief_compose( $one ), '1 check could not run: Analytics ingest.' ), 'GAPS: the Health line names it' );
$gap      = $clean;
$gap['health']['skipped'] = array( 'Analytics ingest', 'Roadmap' );
ok( false !== strpos( snt_morning_brief_compose( $gap ), '2 checks could not run: Analytics ingest, Roadmap.' ), 'GAPS: and each of several' );
ok( false !== strpos( snt_morning_brief_subject( $gap ), ': status incomplete' ), 'GAPS: the subject says the status is incomplete, never "all clear" and never a problem that needs attention' );
$old = $clean;
$old['health']['scanned_at'] = time() - 9 * DAY_IN_SECONDS;
ok( false !== strpos( snt_morning_brief_compose( $old ), 'That scan ran 2 hours ago, not today.' ) && false !== strpos( snt_morning_brief_subject( $old ), ': status incomplete' ), 'GAPS: a scan more than a day old gives its age, and the subject is incomplete' );
ok( false === strpos( snt_morning_brief_compose( $clean ), 'That scan ran' ) && false === strpos( snt_morning_brief_compose( $clean ), 'could not run' ), 'GAPS: a fresh full scan says neither' );
$blind = array_merge( $clean, array( 'trust' => array( array( 'label' => 'Rights signals', 'state' => 'skipped', 'count' => 0, 'text' => 'not measured' ) ) ) );
ok( false !== strpos( snt_morning_brief_subject( $blind ), ': status incomplete' ), 'GAPS: a trust check that was not measured is not "all clear" either' );
$GLOBALS['__skipped'] = array();

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
