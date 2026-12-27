<?php
/**
 * Native window leaf: Monitoring → Analytics (apps/sn-dashboard/parts/leaves/monitoring-analytics.php).
 *
 * The oracle is the classic settings hub (inc/analytics-admin.php
 * `snt_analytics_render_settings_section()` + the small renderers in
 * inc/analytics-render-settings.php): the kit leaf must carry the same field
 * names and the same six sn_action values, across the locked/unlocked
 * credentials states and the empty/populated role list, and none of
 * wp-admin's markup.
 *
 * Run: php tests/os-leaf-monitoring-analytics.php
 */
// Null keeps nothing, so each paint below reads the fixture afresh; an array keeps what is cached.
$GLOBALS['__transients'] = null;
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { if ( is_array( $GLOBALS['__transients'] ) ) { $GLOBALS['__transients'][ $k ] = $v; } return true; }
require_once __DIR__ . '/lib/os-leaf-harness.php';

// ── Constants the classic files define, needed without requiring their full
// dependency chains (analytics-api.php / analytics-sessions.php).
if ( ! defined( 'SN_CF_ACCOUNT_ID_OPT' ) ) { define( 'SN_CF_ACCOUNT_ID_OPT', 'sn_cf_account_id' ); }
if ( ! defined( 'SN_CF_ANALYTICS_TOKEN_OPT' ) ) { define( 'SN_CF_ANALYTICS_TOKEN_OPT', 'sn_cf_analytics_token' ); }
if ( ! defined( 'SN_ANALYTICS_FUNNELS_MAX_STEPS' ) ) { define( 'SN_ANALYTICS_FUNNELS_MAX_STEPS', 8 ); }
if ( ! defined( 'SN_ANALYTICS_FUNNELS_MAX' ) ) { define( 'SN_ANALYTICS_FUNNELS_MAX', 10 ); }
// SN_WORKER_VERSION_LASTGOOD is declared by the real inc/worker-version.php
// (required below), which now paints both the classic and kit worker/salt
// cards — not stubbed here, so the classic side is no longer painting a leaf
// with those two cards silently missing (see finding: "the classic oracle
// paints only part of the leaf").

// ── Network-level stubs so the REAL inc/worker-version.php +
// inc/analytics-salt-window.php can run end to end: both read the one
// /_sn/version answer wp_remote_get() returns, so one canned HTTP response
// drives both cards at once.
if ( ! class_exists( 'WP_Error' ) ) { class WP_Error {} }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
if ( ! function_exists( 'wp_http_validate_url' ) ) { function wp_http_validate_url( $url ) { return is_string( $url ) && '' !== $url; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $autoload = null ) { $GLOBALS['__options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'wp_verify_nonce' ) ) { function wp_verify_nonce( $n, $a = -1 ) { return 'nonce-' . $a === $n; } }
$GLOBALS['__http_code'] = 200;
$GLOBALS['__http_body'] = wp_json_encode(
	array(
		'worker'         => 'sn-analytics',
		'version'        => '1.14.2',
		'cf_version_id'  => 'cfv-1',
		'cf_version_tag' => 'v1.14.2',
		'deployed_at'    => '2026-08-01T00:00:00Z',
		'config'         => array( 'px_token_set' => true, 'ae_bound' => true ),
		'salt'           => array(
			'rotate_tz'       => 'UTC',
			'today_day'       => '2026-09-06',
			'today_present'   => true,
			'prev_day'        => '2026-09-05',
			'prev_present'    => true,
			'prev_expires_at' => time() + 3600,
			'key_count'       => 2,
		),
	)
);
$GLOBALS['__http_asked'] = 0;
if ( ! function_exists( 'wp_remote_get' ) ) { function wp_remote_get( $url, $args = array() ) { ++$GLOBALS['__http_asked']; return array( 'response' => array( 'code' => $GLOBALS['__http_code'] ), 'body' => $GLOBALS['__http_body'] ); } }
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) { function wp_remote_retrieve_response_code( $r ) { return (int) ( $r['response']['code'] ?? 0 ); } }
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) { function wp_remote_retrieve_body( $r ) { return (string) ( $r['body'] ?? '' ); } }

// ── The leaf's own readers — controllable fixtures, function_exists-guarded
// like every classic reader this leaf calls.
$GLOBALS['__settings'] = array(
	'analytics.exclude_roles'        => array(),
	'analytics.signal_baseline_days' => 30,
	'analytics.anomaly_sensitivity'  => 'standard',
	'analytics.funnels'              => array(),
	'theme.ai_model'                 => 'claude-sonnet-5',
	'theme.ai_monthly_budget'        => 0,
);
function sn_setting( $key, $default = '' ) { return $GLOBALS['__settings'][ $key ] ?? $default; }
$GLOBALS['__configured'] = false;
function sn_analytics_config() { return $GLOBALS['__configured']; }
// 15.2.0: the override source the fold reads (inc/cloudflare-credentials.php is the HTTP-side module, not loaded here).
function sn_cf_analytics_override_source() { return ( defined( 'SN_CF_ANALYTICS_TOKEN' ) && '' !== (string) SN_CF_ANALYTICS_TOKEN ) ? 'constant' : ( '' !== (string) get_option( 'sn_cf_analytics_token', '' ) ? 'option' : '' ); }
function sn_mask_secret( $s ) { return '' === (string) $s ? '' : str_repeat( '•', 4 ); }
$GLOBALS['__roles'] = array( 'subscriber' => 'Subscriber', 'editor' => 'Editor' );
function sn_beacon_excludable_roles() { return $GLOBALS['__roles']; }
$GLOBALS['__excluded_now'] = false;
function sn_beacon_owner_current_user_excluded() { return $GLOBALS['__excluded_now']; }
function sn_analytics_funnels_to_text( $funnels ) { return implode( "\n", array_map( static function ( $f ) { return (string) ( $f['name'] ?? '' ) . ': ' . implode( ' > ', (array) ( $f['steps'] ?? array() ) ); }, $funnels ) ); }
$GLOBALS['__rss'] = array( 'collector_url' => 'https://example.test/_sn/px' );
function sn_rss_tracker_settings() { return $GLOBALS['__rss']; }
function sn_rss_tracker_token() { return 'beacon-token'; }
function sn_rss_tracker_server_token() { return 'srv-token'; }
function sn_analytics_refresh_secret() { return 'srv-token'; }
function sn_cf_get_zone() { return 'zone-abc123'; }
function sn_theme_ai_models() { return array( 'claude-sonnet-5' => 'Claude Sonnet 5' ); }
function snt_ai_spend_this_month() { return 4.2; }
function snt_insights_weekly_cron_enabled() { return true; }
function snt_analytics_page_url() { return 'https://example.test/wp-admin/admin.php?page=sn-analytics'; }

require SNT_PATH . 'inc/worker-version.php';
require SNT_PATH . 'inc/analytics-salt-window.php';
require SNT_PATH . 'inc/analytics-render-settings.php';
require SNT_PATH . 'inc/analytics-admin.php';
// 15.3.0: the Edge, 7 days section paints at the top of this leaf from the
// Cloudflare monitor's stored record, through the Connections leaf's parts.
if ( ! function_exists( 'size_format' ) ) { function size_format( $b ) { return $b . ' B'; } }
require SNT_PATH . 'inc/admin-glance.php';
require SNT_PATH . 'inc/cloudflare-monitor.php'; // not the purge module: this suite stubs sn_cf_get_zone() itself
require SNT_PATH . 'inc/cloudflare-firewall-events.php';
require SNT_PATH . 'inc/cloudflare-readings-admin.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/connections-cloudflare.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-analytics.php';
// 2026-11: the collector, the roles kept out, engine tuning and the funnels
// moved to Settings › Analytics. The pane paints the same four functions, so
// what this suite pinned about those forms it now pins on the pane.
require SNT_PATH . 'inc/admin-forms/settings-analytics.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/settings-analytics.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

// 2026-10-16: the settings are earned folds in the Setup card (and Your
// devices' How this works); nothing else on the leaf folds.
function an_fold_headings( $html ) {
	preg_match_all( '/<os-disclosure heading="([^"]+)"/', (string) $html, $m );
	return $m[1];
}
function an_only_setup_folds( $html ) {
	$earned = array( 'Credentials', 'Edge worker and salt', 'Configured elsewhere', 'How this works' ); // 2026-11: four setting folds left for Settings › Analytics
	$found  = an_fold_headings( $html );
	return array() !== $found && array() === array_diff( $found, $earned ) && false === stripos( (string) $html, '<details' ) && substr_count( (string) $html, '<os-disclosure' ) === count( $found );
}

/** The Cloudflare monitor's stored record the Edge, 7 days section paints from (15.3.0). */
function an_edge_record() {
	return array( 'fetched_at' => time(), 'configured' => true, 'token' => array( 'verified' => true, 'status' => 'active', 'expires_on' => '', 'error' => '', 'kind' => 'user' ), 'zone' => array( 'available' => true, 'needs_permission' => false, 'error' => '', 'days' => array(), 'totals' => array( 'requests' => 166684, 'cached' => 13500, 'bytes' => 2000000000, 'cached_bytes' => 1, 'threats' => 12804, 'status_4xx' => 0, 'status_5xx' => 4473, 'cache_share' => 8.1, 'status_5xx_codes' => array( 503 => 4314, 520 => 132 ) ) ), 'firewall' => array( 'available' => false, 'needs_permission' => true, 'error' => 'x', 'events' => 0, 'by_action' => array(), 'top_rules' => array() ) );
}

/**
 * The live-shaped previews: pipeline complete (credentials set, the worker
 * reachable with its bindings, exclusion on with 2 roles, tuned, 3 funnels,
 * the north star set, the edge record present), then the same site with no
 * read credentials, where the pipeline is incomplete and the setup steps
 * show. Runs only in the child (see the end of this file).
 */
function an_live_previews() {
	require_once SNT_PATH . 'inc/north-star.php';
	if ( ! function_exists( 'sn_cf_get_token' ) ) {
		function sn_cf_get_token() { return 'cf-api-token'; } // the one Cloudflare API token the live site reads with
	}
	$GLOBALS['__http_code'] = 200;
	$GLOBALS['__http_body'] = wp_json_encode( array( 'worker' => 'sn-analytics', 'version' => '1.14.2', 'cf_version_id' => 'cfv-1', 'cf_version_tag' => 'v1.14.2', 'deployed_at' => '2026-10-01T00:00:00Z', 'config' => array( 'px_token_set' => true, 'ae_bound' => true ), 'salt' => array( 'rotate_tz' => 'America/New_York', 'today_day' => '2026-10-11', 'today_present' => true, 'prev_day' => '2026-10-10', 'prev_present' => true, 'prev_expires_at' => time() + 3600, 'key_count' => 2 ) ) );
	$GLOBALS['__options'][ SN_CF_MONITOR_OPT ] = an_edge_record();
	$GLOBALS['__configured'] = true;
	$GLOBALS['__options']['sn_cf_account_id'] = '0f3a9c2e7b5d4e1a8c6b2d9f4e7a1c3b';
	$GLOBALS['__roles'] = array( 'administrator' => 'Administrator', 'editor' => 'Editor', 'author' => 'Author', 'subscriber' => 'Subscriber' );
	$GLOBALS['__excluded_now'] = true;
	$GLOBALS['__settings']['analytics.exclude_roles']        = array( 'administrator', 'editor' );
	$GLOBALS['__settings']['analytics.signal_baseline_days'] = 45;
	$GLOBALS['__settings']['analytics.anomaly_sensitivity']  = 'relaxed';
	$GLOBALS['__settings']['analytics.funnels']              = array( array( 'name' => 'Note to resume', 'steps' => array( '/notes/', '/resume' ) ), array( 'name' => 'Provenance read', 'steps' => array( '/provenance', '/provhub' ) ), array( 'name' => 'About to contact', 'steps' => array( '/about', '/contact' ) ) );
	$GLOBALS['__settings']['theme.ai_monthly_budget']        = 20.0;
	$GLOBALS['__settings']['north_star']                     = array( 'sections' => array( 'notes', 'provenance', 'resume', 'about' ), 'scroll' => 50, 'dwell_s' => 30 );
	ok( true === sn_analytics_pipeline_complete(), 'live-shaped: the fixture really is a complete pipeline (every pill ok)' );
	$kit = snt_leaf_paint( 'monitoring', 'analytics' );
	ok( an_only_setup_folds( $kit ) && false === strpos( $kit, 'heading="Cloudflare Worker setup"' ) && false === strpos( $kit, 'heading="Credentials" hint="Configured" open' ), 'live-shaped: only the Setup folds, closed on a complete pipeline, and no setup steps' );
	ok( false !== strpos( $kit, '<os-fact label="Reads with"><span class="snt-kv__v">the Cloudflare API token</span></os-fact>' ) && false === strpos( $kit, 'locked by' ) && false === strpos( $kit, 'override is in force' ) && false === strpos( $kit, 'No token anywhere' ), 'live-shaped: the reads read as the live site has them: the Cloudflare API token, no lock, no override' );
	// 2026-10-12 audit: the colon swaps had garbled the salt sentences.
	ok( false !== strpos( $kit, 'Today’s salt (2026-10-11) rotates at midnight (America/New_York). Yesterday’s salt (2026-10-10) expires ' ) && false === strpos( $kit, 'Today’s salt: ' ), 'live-shaped: the salt window reads as plain sentences' );
	ok( false === strpos( $kit, 'roles excluded' ) && false === strpos( $kit, '-day baseline' ) && false === strpos( $kit, '3 funnels' ) && false === strpos( $kit, 'heading="North star"' ), 'live-shaped: the exclusion, tuning and funnel summaries left with their folds, and North star with its box (2026-11)' );
	snt_leaf_preview( 'monitoring-analytics', $kit );
	$GLOBALS['__configured'] = false;
	$kit = snt_leaf_paint( 'monitoring', 'analytics' );
	ok( an_only_setup_folds( $kit ) && 1 === substr_count( $kit, 'heading="Cloudflare Worker setup"' ) && 4 === substr_count( $kit, '<os-step>' ) && 1 === preg_match( '/<os-disclosure heading="Credentials"[^>]*\sopen[\s>]/', $kit ), 'live-shaped setup: the Credentials fold opens itself and the four setup steps show, open, while the pipeline is incomplete' );
	snt_leaf_preview( 'monitoring-analytics-setup', $kit );
	// PR #2025 review: the classic page has no Pipeline box, so the step names the button alone, the same on both.
	ok( false !== strpos( $kit, 'Press Test connection once the token and Account ID are set, to confirm the read side works.' ) && false === strpos( $kit, 'in Pipeline' ), 'the last setup step reads as the classic one: "Press Test connection once …", no box the classic page lacks' );
}

if ( getenv( 'SNT_AN_PREVIEW_CHILD' ) ) {
	an_live_previews();
	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail > 0 ? 1 : 0 );
}

ok( isset( \SignalNoise\OpenStationHost\Dashboard\painters()['monitoring/analytics'] ), 'the painter is registered under monitoring/analytics' );

// ── Rich fixture: unlocked credentials, configured, two roles, populated
// funnels — the names/actions oracle against the classic renderer.
$GLOBALS['__settings']['analytics.funnels'] = array( array( 'name' => 'Home flow', 'steps' => array( '/entry', '/goal' ) ) );
$classic = snt_leaf_classic_html( '\snt_analytics_render_settings_section' );
$kit     = snt_leaf_paint( 'monitoring', 'analytics' );
$pane    = snt_leaf_paint( 'settings', 'analytics' );
$cpane   = snt_leaf_classic_html( 'sn_admin_render_settings_analytics_section' );
ok( '' !== $kit, 'the kit leaf paints' );
ok( '' !== $pane && '' !== $cpane, 'and so do both twins of Settings › Analytics, which took four of its settings' );
ok( false === strpos( $kit, snt_leaf_row( 2, 290, 24 ) . '<os-section heading="Collector endpoint"' ), 'the settings are no longer paired boxes (#1622; 2026-10-16: one row of cards, pinned with Your devices and North star below)' );
// 2026-10-12 audit ("long rather than designed"): one Pipeline box at full
// width, then rows of paired boxes; no two-column stacks.
ok( 0 === substr_count( $kit, '<os-stack gap="18">' ), 'the kit leaf has no two-column stacks' );
foreach ( array( 'Pipeline status', 'Edge worker', 'Identity salt window', 'Credentials' ) as $gone ) {
	ok( false === strpos( $kit, '<os-section heading="' . $gone . '"' ), "the $gone box is not a card of its own" );
}
ok( 1 === preg_match( '#<os-section heading="Pipeline" description="First-party analytics settings;[^"]*Beacon → worker → Analytics Engine → cron → edge[^"]*" stack><div class="snt-status-line"><os-cluster gap="8"><os-badge tone="[a-z]+" title="Beacon token set · #', $kit ), 'Pipeline leads with the five checks as one chip' );
ok( false !== strpos( $kit, '<os-fact label="Worker"><span class="snt-kv__v">sn-analytics v1.14.2</span></os-fact>' ) && false !== strpos( $kit, '<os-fact label="Identity salt">' ) && false !== strpos( $kit, '<os-fact label="Reads with">' ) && false !== strpos( $kit, '<os-fact label="Account ID">' ), 'the facts behind the chips: the Worker and the salt window, what the reads use' );
// Re-check now repaints this leaf with a live probe; it was a door to the
// classic page that opened wp-admin in another window.
ok( false !== strpos( $kit, '<os-button variant="secondary" os-action="go" os-arg-sub="analytics" os-arg-sn_worker_recheck="1">Re-check now</os-button>' ) && false === strpos( $kit, 'sn_worker_recheck=1' ), 'Re-check now is a go back to this leaf, not a door to the classic page' );
$an_state = static fn( array $v ) => new class( $v ) { private $v; public function __construct( array $v ) { $this->v = $v; } public function get( $k ) { return $this->v[ $k ] ?? null; } };
ok( \SignalNoise\OpenStationHost\Dashboard\Leaves\analytics_recheck_requested( array( 'state' => $an_state( array( 'params' => array( 'sn_worker_recheck' => '1' ) ) ) ) ) && ! \SignalNoise\OpenStationHost\Dashboard\Leaves\analytics_recheck_requested( array( 'state' => $an_state( array() ) ) ), 'the leaf reads the re-check from its own params' );
// PR #2025 review: the flag rode the leaf's state, so every later Refresh
// probed live. It is taken on the paint that reads it.
$an_live = new class( array( 'params' => array( 'sn_worker_recheck' => '1', 'other' => 'kept' ) ) ) {
	private $v;
	public function __construct( array $v ) { $this->v = $v; }
	public function get( $k ) { return $this->v[ $k ] ?? null; }
	public function set( $k, $x ) { $this->v[ $k ] = $x; return $this; }
};
$an_first  = \SignalNoise\OpenStationHost\Dashboard\Leaves\analytics_recheck_requested( array( 'state' => $an_live ) );
$an_second = \SignalNoise\OpenStationHost\Dashboard\Leaves\analytics_recheck_requested( array( 'state' => $an_live ) );
ok( $an_first && ! $an_second && array( 'other' => 'kept' ) === $an_live->get( 'params' ), 'the re-check runs on one paint; the next (a Refresh) reads the stored probe, and only the flag left the params' );
// The Worker's version and its salt window are one answer, so one request.
$GLOBALS['__transients'] = array();
$GLOBALS['__http_asked'] = 0;
snt_leaf_paint( 'monitoring', 'analytics', array( 'params' => array( 'sn_worker_recheck' => '1' ) ) );
ok( 1 === $GLOBALS['__http_asked'], 'Re-check now asks the Worker once: ' . $GLOBALS['__http_asked'] );
$GLOBALS['__transients'] = null;

// 17.4.4 (#1602): __configured is false here, so sn_analytics_pipeline_complete()
// reads false (the read-credentials pill is not ok, the same seam
// tests/analytics-settings-folds.php:76 drives) and the Worker setup
// paints. Its four steps are the kit's <os-steps>; the wrangler block sits
// inside the second step.
// 2026-10-11 (no folds): an open section under a short heading, not a fold.
$setup = strpos( $kit, '<os-section heading="Cloudflare Worker setup" description="Manual and one-time: shown until every pipeline stage reads ok." stack>' );
ok( false !== $setup, 'pipeline incomplete: the Cloudflare Worker setup section paints, open, under a short heading' );
$setup_html = false !== $setup ? substr( $kit, $setup, strpos( $kit, '</os-section>', $setup ) - $setup ) : '';
ok( 1 === substr_count( $setup_html, '<os-steps>' ) && 4 === substr_count( $setup_html, '<os-step>' ), 'the Worker setup is one <os-steps> of four <os-step> -- ' . substr_count( $setup_html, '<os-steps>' ) . '/' . substr_count( $setup_html, '<os-step>' ) );
$first  = strpos( $setup_html, '<os-step>' );
$second = false !== $first ? strpos( $setup_html, '<os-step>', $first + 1 ) : false;
$second_end = false !== $second ? strpos( $setup_html, '</os-step>', $second ) : false;
ok( false !== $second && false !== $second_end && false !== strpos( substr( $setup_html, $second, $second_end - $second ), 'wrangler deploy' ) && false !== strpos( substr( $setup_html, $second, $second_end - $second ), '<os-code block wrap>' ), 'the wrangler os-code block sits inside the second step' );
ok( false === strpos( $kit, '<ol' ), 'no browser ordered list survives on Analytics' );

// ── 2026-10-11, owner rule: no folds. Each settings form is an open section
// whose description is the one-line current state the fold's hint carried.
ok( an_only_setup_folds( $kit ), 'rich: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, 'Read credentials missing</b> The dashboard can’t read Analytics Engine: set the Cloudflare API token and Account ID under Settings › Accounts and connections.' ) && false === strpos( $kit, 'credentials below' ) && false === strpos( $classic, 'credentials below' ), 'the missing-credentials pill names the screen, not "below", on both surfaces' );
// 2026-11: the four settings left the leaf. Each is an open box on the pane
// (no fold, so no closed summary), and the leaf keeps one line saying so.
foreach ( array( 'Collector endpoint', 'Roles kept out', 'Engine tuning', 'Session funnels' ) as $moved ) {
	ok( false === strpos( $kit, 'heading="' . $moved . '"' ) && 1 === substr_count( $pane, '<os-section heading="' . $moved . '" stack>' ) && false === strpos( $pane, '<os-disclosure' ), "$moved left the leaf's Setup card and is an open box on Settings › Analytics" );
}
ok( 1 === substr_count( $kit, '<p class="snt-hint">Collector endpoint, Roles kept out, Engine tuning, Session funnels, Publish windows and North star moved to <os-button class="snt-go" variant="link" data-snt-tab="settings" data-snt-sub="analytics" data-snt-anchor="">Settings › Analytics</os-button>.</p>' ) && 1 === substr_count( $classic, 'Collector endpoint, Roles kept out, Engine tuning, Session funnels and Publish windows moved to <a href="https://example.test/wp-admin/admin.php?page=sn-theme-options&tab=settings&sub=analytics">Settings › Analytics</a>.</p>' ), 'the leaf keeps one line naming each box as the pane titles it, with a link to the pane (the native leaf also had North star, which has no classic form)' );
preg_match_all( '#<h2 class="sn-fieldset-h">([^<]+)</h2>#', $cpane, $an_h_c );
preg_match_all( '#<os-section heading="([^"]+)"#', $pane, $an_h_k );
ok( array( 'Collector endpoint', 'Roles kept out', 'Session funnels', 'Engine tuning' ) === $an_h_c[1] && $an_h_c[1] === $an_h_k[1], 'the four boxes carry the same titles on both twins, from the one list the line is built from (the classic box was "Exclude my own visits"), in the pane\'s row order' );
ok( false !== strpos( $pane, 'Logged-in visits never count as readers, whatever the role' ) && false !== strpos( $pane, 'their browser is marked as the owner’s' ) && false === strpos( $pane, 'selected roles out of the reader counts' ), 'native intro: every logged-in visit is kept out whatever the role; the role list only marks the browser (SN Traffic Lanes round 2)' );
ok( false === strpos( $pane, 'You are currently counted in analytics' ) && false === strpos( $pane, 'You are currently excluded from analytics' ) && ( false !== strpos( $pane, 'your logged-in visits are still kept out' ) || false !== strpos( $pane, 'your logged-in visits are kept out' ) ), 'native status line agrees with the intro: logged-in visits never count (final review)' );
ok( false !== strpos( $pane, 'enroll it under Your devices, on Measurement › Analytics.' ) && false !== strpos( $cpane, 'enroll it under Owner devices, on Measurement › Analytics.' ), 'the exclusion footnote says which screen holds the device list, now that it is another one' );
$order = array( strpos( $kit, 'heading="Pipeline"' ), strpos( $kit, 'heading="Setup"' ), strpos( $kit, 'heading="Credentials"' ), strpos( $kit, 'heading="Edge worker and salt"' ), strpos( $kit, 'heading="Configured elsewhere"' ), strpos( $kit, 'North star moved to <os-button' ), strpos( $kit, 'heading="Cloudflare Worker setup"' ) );
$sorted = $order;
sort( $sorted );
ok( ! in_array( false, $order, true ) && $order === $sorted, 'the order: Pipeline, then the Setup card (Credentials, Edge worker and salt, Configured elsewhere), the line saying where the settings went, then the setup steps: ' . implode( ' < ', array_map( 'strval', $order ) ) );
ok( 1 >= substr_count( $kit, '<os-grid min-item-width="290" gap="24"' ), 'at most one row of cards under Pipeline and Edge, never stacked pairs' );
// 2026-10-12 audit: garbled or positional sentences.
ok( false !== strpos( $pane, 'Saving here replaces the Sessions view’s built-in funnels;' ) && false !== strpos( $cpane, 'Saving here replaces the Sessions view’s built-in funnels;' ) && false === strpos( $pane, 'not shown above' ) && false === strpos( $cpane, 'not shown above' ) && false === strpos( $pane, 'Sessions view: one per line' ), 'Session funnels says one sentence, the same on both surfaces' );
ok( false === strpos( $kit, 'role list above' ) && false === strpos( $classic, 'role list above' ) && false === strpos( $kit, 'fields above' ) && false === strpos( $classic, 'fields above' ) && false === strpos( $kit, 'Test connection above' ) && false === strpos( $classic, 'Test connection</strong> above' ), 'no sentence points above at a box that moved, on either surface' );
ok( false !== strpos( $pane, 'Developer filter seams</a>' ) && strpos( $pane, 'Developer filter seams' ) > strpos( $pane, 'heading="Engine tuning"' ) && strpos( $pane, 'heading="Session funnels"' ) < strpos( $pane, 'heading="Engine tuning"' ) && false === strpos( substr( $pane, (int) strpos( $pane, 'heading="Engine tuning"' ) ), '<os-section heading="', 10 ), 'the filter reference link sits inside Engine tuning, the last box here' );
ok( 1 === preg_match( '#<h2 class="sn-fieldset-h">Engine tuning</h2>(?:(?!sn-fieldset-h).)*sn-an-tuning(?:(?!sn-fieldset-h).)*Developer filter seams →</a></p></div>#s', $cpane ) && false !== strpos( $classic, 'Developer filter seams →' ), 'classic: the link Engine tuning\'s intro points at came to the pane with it, and the leaf\'s reference column keeps its own' );
// columns="auto": os-form goes two-up once the FORM is 480px wide and stays one
// column below that (a forced "2" would squeeze two selects into a 290px column).
// Since 2026-10-12 auto is the kit's default for every form (cross-cutting #3).
ok( 0 === substr_count( $pane, 'columns="1"' ) && substr_count( $pane, 'columns="auto"' ) === substr_count( $pane, '<os-form ' ) && 3 === substr_count( $pane, '<p class="snt-hint" full-width>' ), 'the two short-field forms (exclusion, tuning) go two-up when wide enough; their notes span the row' );


// A shared `sn_exclude_roles[]` name per checkbox is silent-by-construction
// at runtime (OsForm.getValues() collapses N same-named controls to ONE key,
// and os-checkbox-label has no `value` prop to carry the slug — see the
// blocking finding), so the port gives each role its OWN indexed name instead.
// That is a deliberate, necessary divergence from the classic's literal name,
// so it is folded back to the classic's shared name before the general
// name-for-name comparison, and pinned on its own terms just below.
function normalize_exclude_names( array $names ) {
	$seen_exclude = false;
	$out          = array();
	foreach ( $names as $n ) {
		if ( preg_match( '/^sn_exclude_roles\[\d+\]$/', $n ) ) {
			$seen_exclude = true;
			continue;
		}
		$out[] = $n;
	}
	if ( $seen_exclude ) {
		$out[] = 'sn_exclude_roles[]';
	}
	sort( $out );
	return $out;
}

// 2026-11: the leaf has no field left; the names are the pane's.
ok( array() === snt_leaf_names( $kit ) && array() === snt_leaf_names( $classic ), 'the leaf carries no settings field on either surface: ' . implode( ',', snt_leaf_names( $kit ) ) . ' (classic: ' . implode( ',', snt_leaf_names( $classic ) ) . ')' );
$classic_names = snt_leaf_names( $cpane );
$kit_names     = snt_leaf_names( $pane );
$expected_names = array( 'sn_an_collector_url', 'sn_anomaly_sensitivity', 'sn_exclude_roles[0]', 'sn_exclude_roles[1]', 'sn_funnels', 'sn_signal_baseline_days' ); // the pane's Machine readers and Insights boxes need modules this suite does not load
sort( $expected_names );
ok( $expected_names === $kit_names, 'the pane\'s kit field names are exactly the classic writable set (role list indexed per role): ' . implode( ',', $kit_names ) . ' (classic: ' . implode( ',', $classic_names ) . ')' );
ok( normalize_exclude_names( $classic_names ) === normalize_exclude_names( $kit_names ), 'the kit form fields match the classic forms name-for-name once the role list’s per-role indexed names are folded back to the classic’s one shared name' );

$kit_exclude_names = array_values( array_filter( $kit_names, static function ( $n ) { return 0 === strpos( $n, 'sn_exclude_roles[' ) && 'sn_exclude_roles[]' !== $n; } ) );
sort( $kit_exclude_names );
ok( array( 'sn_exclude_roles[0]', 'sn_exclude_roles[1]' ) === $kit_exclude_names, 'the role list carries one DISTINCT field name per role, not a shared name that silently collapses to one key at runtime' );

$kit_actions = snt_leaf_actions( $kit );
ok( array( 'analytics_test' ) === $kit_actions, 'the leaf offers one action, the connection test (2026-11: the four saves are on the pane): ' . implode( ',', $kit_actions ) );
ok( snt_leaf_actions( $classic ) === $kit_actions, 'the kit actions match the classic actions set (analytics_test a standalone action button)' );
$pane_actions = array( 'analytics_collector_save', 'analytics_exclude_save', 'analytics_funnels_save', 'analytics_tuning_save' );
ok( $pane_actions === snt_leaf_actions( $pane ) && $pane_actions === snt_leaf_actions( $cpane ), 'the four saves are offered on the pane, on both twins, and the test did not come along: ' . implode( ',', snt_leaf_actions( $pane ) ) );

ok( array() === snt_leaf_classic_markers( $kit ), 'no wp-admin markup survives: ' . implode( ',', snt_leaf_classic_markers( $kit ) ) );

// ── Specific readouts for the rich fixture.
ok( false !== strpos( $kit, 'tone="success"' ) && false !== strpos( $kit, 'Beacon token set' ), 'the beacon pill reads ok when the token resolves' );
ok( false !== strpos( $kit, 'Zone ID set' ), 'the zone pill reads ok' );
ok( false === strpos( $kit, 'name="sn_cf_account_id"' ) && false !== strpos( $kit, 'label="Account ID"' ) && false !== strpos( $kit, 'Settings › Accounts and connections' ) && false !== strpos( $kit, 'label="Reads with"' ), '15.2.0: no account-ID field; the fold reads the source and points to the keyring' );
ok( false !== strpos( $kit, 'zone-abc123' ), 'the Zone ID mirror shows the live zone' );
ok( false !== strpos( $kit, 'sn-analytics' ) && false !== strpos( $kit, 'v1.14.2' ), 'the edge-worker card shows the live worker + version' );
ok( false !== strpos( $kit, '2 salt keys at the edge' ), 'the salt-window card shows the live key count' );
ok( false !== strpos( $kit, '2 salt keys at the edge. Checked 1 hour ago.</span>' ) && false !== strpos( $classic, 'Checked 1 hour ago.' ), 'PR #2025 review: the salt window keeps its own probe time on the Pipeline box, as the classic card prints it (the harness human_time_diff() reads "1 hour")' );
ok( false !== strpos( $kit, 'Claude Sonnet 5' ) && false !== strpos( $kit, 'no monthly budget cap' ), 'the AI-model mirror shows the model and the no-budget note' );
ok( false !== strpos( $pane, 'Home flow' ) && false === strpos( $kit, 'Home flow' ), 'the funnels textarea is prefilled from the current setting, on the pane' );
ok( false !== strpos( $pane, '<os-select name="sn_anomaly_sensitivity"' ), 'anomaly sensitivity is offered (mapped to a kit select, not a radio group)' );

// ── The excluded role's slug is carried as the field's VALUE, not a checked
// boolean — the actual wire shape sn_handle_analytics_exclude_save() reads.
$GLOBALS['__settings']['analytics.exclude_roles'] = array( 'editor' );
$pane = snt_leaf_paint( 'settings', 'analytics' );
ok( false === strpos( $pane, '<os-disclosure' ), 'excluded role: the pane has no fold' );
ok( false !== strpos( $pane, '<os-select name="sn_exclude_roles[1]" value="editor"' ), 'the excluded role’s slug is carried as the select’s value, not a checked flag' );
$GLOBALS['__settings']['analytics.exclude_roles'] = array();

// ── Escaping: a hostile role name never reaches the markup raw.
$GLOBALS['__roles'] = array( 'hostile' => '"><script>x</script>' );
$pane = snt_leaf_paint( 'settings', 'analytics' );
ok( false === strpos( $pane, '<os-disclosure' ), 'hostile role: the pane has no fold' );
ok( false === strpos( $pane, '<script>x</script>' ) && false !== strpos( $pane, '&lt;script&gt;' ), 'a hostile role name is escaped' );
$GLOBALS['__roles'] = array( 'subscriber' => 'Subscriber', 'editor' => 'Editor' );

// ── Empty-roles state: no checkboxes, no exclude action, an explanatory line.
$GLOBALS['__roles'] = array();
$pane = snt_leaf_paint( 'settings', 'analytics' );
ok( false === strpos( $pane, '<os-disclosure' ), 'empty roles: the pane has no fold' );
ok( array() === preg_grep( '/^sn_exclude_roles\[/', snt_leaf_names( $pane ) ), 'empty roles: no exclude checkboxes are offered' );
ok( ! in_array( 'analytics_exclude_save', snt_leaf_actions( $pane ), true ), 'empty roles: no exclude_save action is offered' );
ok( false !== strpos( $pane, 'No roles available on this site.' ), 'empty roles: the explanatory line prints' );
$GLOBALS['__roles'] = array( 'subscriber' => 'Subscriber', 'editor' => 'Editor' );

// ── Locked credentials: both constants set, no save/test offered.
define( 'SN_CF_ANALYTICS_TOKEN', 'locked-token' );
define( 'SN_CF_ACCOUNT_ID', 'locked-acct' );
$GLOBALS['__configured'] = true;
$classic = snt_leaf_classic_html( '\snt_analytics_render_settings_section' );
$kit     = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'locked: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( ! in_array( 'sn_cf_account_id', snt_leaf_names( $kit ), true ) && ! in_array( 'sn_cf_analytics_token', snt_leaf_names( $kit ), true ), 'locked: neither credential field is offered by name' );
ok( ! in_array( 'analytics_save', snt_leaf_actions( $kit ), true ) && in_array( 'analytics_test', snt_leaf_actions( $kit ), true ), 'locked: no save action anywhere; the connection test stays (15.2.0: the constants configure, the test still proves)' );
ok( snt_leaf_actions( $classic ) === snt_leaf_actions( $kit ), 'locked: kit actions still match the classic actions set' );
ok( false !== strpos( $kit, 'locked by SN_CF_ACCOUNT_ID' ) && false !== strpos( $kit, 'the analytics token override' ), 'locked: the account source names its constant and the override reads as in force' );
ok( normalize_exclude_names( snt_leaf_names( $classic ) ) === normalize_exclude_names( snt_leaf_names( $kit ) ), 'locked: kit field names still match the classic set (role list folded back to its shared name): ' . implode( ',', snt_leaf_names( $kit ) ) . ' (classic: ' . implode( ',', snt_leaf_names( $classic ) ) . ')' );

// ── 2026-10-12 audit: the classic box let an excluded user exclude this
// device even when logged out; S&N Home had no such control. 2026-11: the
// classic box is on Settings › Analytics, so the control left the Your devices
// card for the pane's Roles kept out box (tests/os-leaf-settings-analytics.php
// pins it there on both twins). The card keeps one line saying where it went,
// for the user who was offered it.
const AN_DEVICE_LINE = '<p class="snt-hint">Excluding this device when logged out, or counting it again, moved to <os-button class="snt-go" variant="link" data-snt-tab="settings" data-snt-sub="analytics" data-snt-anchor="">Settings › Analytics</os-button>.</p>';
$GLOBALS['__device_flagged'] = false;
if ( ! function_exists( 'sn_owner_device_flagged' ) ) { function sn_owner_device_flagged() { return $GLOBALS['__device_flagged']; } }
$GLOBALS['__excluded_now'] = true;
foreach ( array( false, true ) as $an_flagged ) {
	$GLOBALS['__device_flagged'] = $an_flagged;
	$dev      = snt_leaf_paint( 'monitoring', 'analytics' );
	$dev_card = (string) substr( $dev, (int) strpos( $dev, '<os-section heading="Your devices"' ), (int) strpos( $dev, '<os-section heading="Setup"' ) - (int) strpos( $dev, '<os-section heading="Your devices"' ) );
	ok( false === strpos( $dev, 'sn_owner_device"' ) && ! in_array( 'analytics_owner_device', snt_leaf_actions( $dev ), true ) && false === strpos( $dev, 'This device is' ) && false === strpos( $dev, 'submit-label="Exclude this device"' ) && false === strpos( $dev, 'submit-label="Count this device again"' ), 'excluded user, device ' . ( $an_flagged ? 'flagged' : 'counted' ) . ': the leaf has no This device line and no analytics_owner_device form; the control is on the pane' );
	ok( 1 === substr_count( $dev, AN_DEVICE_LINE ) && 1 === substr_count( $dev_card, AN_DEVICE_LINE ), 'and the Your devices card says where it went, once, with an in-window link to Settings › Analytics' );
}
$GLOBALS['__device_flagged'] = false;
$dev_pane = snt_leaf_paint( 'settings', 'analytics' );
ok( 1 === preg_match( '#<os-section heading="Roles kept out"(?:(?!<os-section).)*<os-form[^>]*submit-label="Exclude this device"[^>]*>(?:(?!</os-form>).)*name="sn_owner_device" value="mark"(?:(?!</os-form>).)*value="sn_analytics_owner_device"#s', $dev_pane ), 'excluded user: the pane\'s Roles kept out box holds the Exclude this device form posting analytics_owner_device=mark' );
$GLOBALS['__excluded_now'] = false;
$dev = snt_leaf_paint( 'monitoring', 'analytics' );
ok( false === strpos( $dev, 'sn_owner_device"' ) && false === strpos( $dev, 'Excluding this device' ) && false === strpos( snt_leaf_paint( 'settings', 'analytics' ), 'sn_owner_device' ), 'a counted user is offered no device control on the pane and no line about one on the leaf, as on the classic box' );

// ── Worker unreachable: the warning branch, no Test-connection field noise.
// Clear the last-good option first — otherwise the stale-fallback branch
// (which a prior successful probe above just wrote) would mask this state.
unset( $GLOBALS['__options'][ SN_WORKER_VERSION_LASTGOOD ] );
$GLOBALS['__http_code'] = 500;
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'worker unreachable: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, 'Worker version unknown.' ) && false !== strpos( $kit, 'tone="warning"' ), 'worker unreachable: the warning notice paints' );
ok( false !== strpos( $kit, 'v1.4.0' ) && false !== strpos( $kit, 'set the Collector endpoint in Settings › Analytics to the Worker’s *.workers.dev URL' ) && false === strpos( $kit, 'Content → RSS' ) && false !== strpos( $kit, '<os-fact label="Worker"><span class="snt-kv__v" data-tone="warning">not read</span>' ), 'worker unreachable: the remedy sentence names the pane that holds the endpoint, not "Content → RSS"; the Worker row says not read' );
$classic_down = snt_leaf_classic_html( '\snt_analytics_render_settings_section' );
ok( false !== strpos( $classic_down, 'set the Collector endpoint in Settings › Analytics to the Worker’s *.workers.dev URL' ) && false === strpos( $classic_down, 'Content &rarr; RSS' ), 'the classic page says the same sentence' );
$GLOBALS['__http_code'] = 200;

// ── AI budget > 0: the percent-used sentence AND the kit's own meter — the
// classic pairs the sentence with a <span class="sn-an-mirror-meter"> bar;
// dropping the meter was previously untested (the default fixture pins
// budget = 0, so the whole budget>0 branch never ran).
$GLOBALS['__settings']['theme.ai_monthly_budget'] = 20.0;
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'AI budget: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, '$4.20 of $20.00 budget this month (21%)' ) && false !== strpos( $kit, '<os-progress-bar' ), 'AI budget > 0: shows the percent sentence and the meter' );
$GLOBALS['__settings']['theme.ai_monthly_budget'] = 0;

// ── Worker STALE: a live probe fails but a prior last-good result exists —
// the fallback must name how stale the reading is, not just that it failed.
$GLOBALS['__http_code'] = 200;
snt_leaf_paint( 'monitoring', 'analytics' ); // prime SN_WORKER_VERSION_LASTGOOD
$GLOBALS['__http_code'] = 500;
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'worker stale: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, 'tone="warning"' ) && false !== strpos( $kit, 'last value reached <os-relative-time datetime="' ) && false !== strpos( $kit, '>1 hour ago</os-relative-time>.' ), 'worker stale: the fallback names how stale the last-good reading is' );
$GLOBALS['__http_code'] = 200;

// ── Salt window OLD-WORKER: the version-floor line, kept distinct from the
// generic unreachable copy on purpose (the classic never conflates the two).
$GLOBALS['__http_body'] = wp_json_encode(
	array(
		'worker'         => 'sn-analytics',
		'version'        => '1.14.2',
		'cf_version_id'  => 'cfv-1',
		'cf_version_tag' => 'v1.14.2',
		'deployed_at'    => '2026-08-01T00:00:00Z',
	)
);
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'salt old-worker: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, 'Not read: the Worker predates the salt window readout (it needs v1.14.0+).' ) && false === strpos( $kit, 'did not answer' ), 'salt old-worker: the version-floor line prints, distinct from the unreachable copy' );

// ── Salt window KV-FAILED: worker reachable, KV read failed at the edge —
// also kept distinct from both old-worker and unreachable.
$GLOBALS['__http_body'] = wp_json_encode(
	array(
		'worker'         => 'sn-analytics',
		'version'        => '1.14.2',
		'cf_version_id'  => 'cfv-1',
		'cf_version_tag' => 'v1.14.2',
		'deployed_at'    => '2026-08-01T00:00:00Z',
		'salt'           => null,
	)
);
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'salt kv-failed: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $kit, 'Not read: the Worker answered, but it could not list its salt keys (a KV read failed at the edge).' ) && false === strpos( $kit, 'did not answer' ) && false === strpos( $kit, 'predates the salt window' ), 'salt kv-failed: its own copy prints, a sentence starting with a capital, distinct from old-worker and unreachable' );

// ── 15.3.0: Edge, 7 days at the top, from the Cloudflare monitor's stored record; absent before it ran.
ok( false === strpos( $kit, 'heading="Edge, 7 days"' ) && false === strpos( $classic, 'Edge, 7 days' ), 'no Edge section before the monitor ran, on either leaf' );
$GLOBALS['__options'][ SN_CF_MONITOR_OPT ] = an_edge_record();
$classic = snt_leaf_classic_html( '\snt_analytics_render_settings_section' );
$kit     = snt_leaf_paint( 'monitoring', 'analytics' );
ok( an_only_setup_folds( $kit ), 'edge record: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
// 2026-10-12 audit: five tiles in a half column left one orphaned; the box
// takes a full row of its own under Pipeline, its lists capped.
ok( false !== strpos( $kit, 'heading="Edge, 7 days"' ) && strpos( $kit, 'heading="Edge, 7 days"' ) > strpos( $kit, 'heading="Pipeline"' ) && strpos( $kit, 'heading="Edge, 7 days"' ) < strpos( $kit, 'heading="Setup"' ) && false !== strpos( $kit, '166,684' ) && false !== strpos( $kit, '8.1%' ) && 1 === preg_match( '#>503</span><span class="snt-list__value"[^>]*>4,314<#', $kit ) && false !== strpos( $kit, '4,314' ) && false !== strpos( $kit, '<h4 class="snt-h">5xx by status code</h4>' ), 'Edge, 7 days takes a full row under Pipeline: the five figures and the 5xx split' );
ok( 1 === preg_match( '#heading="Edge, 7 days"[^>]*>(?:(?!</os-section>).)*?<os-grid min-item-width="160" gap="10" style="--snt-grid-items:5">#s', $kit ) && false === strpos( substr( $kit, (int) strpos( $kit, 'heading="Edge, 7 days"' ) - 200, 200 ), '<os-stack' ), 'the five figures share one grid in a full-width box, not a half column' );
ok( false !== strpos( $classic, 'Edge, 7 days' ) && false !== strpos( $classic, '166,684' ) && false !== strpos( $classic, '<th scope="row">503</th><td>4,314</td>' ) && strpos( $classic, 'Edge, 7 days' ) > strpos( $classic, '<div class="sn-2up">' ) && strpos( $classic, 'Edge, 7 days' ) < strpos( $classic, 'Credentials' ), 'the classic hub paints the same card at the head of its left column' );
ok( in_array( 'cf_monitor_refresh', snt_leaf_actions( $kit ), true ) && in_array( 'cf_monitor_refresh', snt_leaf_actions( $classic ), true ) && false === strpos( $kit, 'heading="Firewall, 24 hours"' ), 'the Edge section carries the monitor\'s Refresh on both leaves; no Firewall here' );
// The zone's count holds the status Cloudflare returned and nothing about who
// answered: a code alone says no more, on either leaf. 520 to 527 are codes
// only Cloudflare returns, so each of those keeps its meaning.
$an_codes = array( 500 => 11, 502 => 12, 503 => 13, 504 => 14, 520 => 20, 521 => 21, 522 => 22, 523 => 23, 524 => 24, 525 => 25, 526 => 26, 527 => 27 );
foreach ( array_chunk( $an_codes, 4, true ) as $an_some ) {
	$an_rec = an_edge_record();
	$an_rec['zone']['totals']['status_5xx_codes'] = $an_some;
	$GLOBALS['__options'][ SN_CF_MONITOR_OPT ]    = $an_rec;
	$an_kit = snt_leaf_paint( 'monitoring', 'analytics' );
	$an_cls = snt_leaf_classic_html( '\snt_analytics_render_settings_section' );
	foreach ( $an_some as $an_code => $an_n ) {
		$an_want = $an_code >= 520 ? $an_code . ' · [^<]+' : (string) $an_code;
		ok( 1 === preg_match( '#>' . $an_want . '</span><span class="snt-list__value"[^>]*>' . $an_n . '<#', $an_kit ) && false !== strpos( $an_cls, '<th scope="row">' . $an_code . '</th><td>' . $an_n . '</td>' ), "5xx by status code: $an_code " . ( $an_code >= 520 ? 'says what Cloudflare means by it' : 'stands alone' ) );
	}
	ok( false === strpos( $an_kit . $an_cls, 'answered by the origin' ), '5xx by status code: no row names who answered' );
}
$GLOBALS['__options'][ SN_CF_MONITOR_OPT ] = an_edge_record();
// 2026-10-12 audit: the 5xx lists come from the edge rollup (UTC days through
// today), not the zone total; they say their window, stop at five with
// "+N more", and a failed errors query says "not read" instead of vanishing.
$GLOBALS['__edge_errors'] = array( 'from' => '2026-10-05', 'to' => '2026-10-11', 'query' => array( 'at' => 1, 'day' => '2026-10-11', 'error' => '' ), 'total' => 40, 'sources' => array(), 'paths' => array() );
for ( $i = 1; $i <= 7; $i++ ) {
	$GLOBALS['__edge_errors']['sources'][] = array( 'label' => 'responder ' . $i, 'requests' => 10 - $i );
	$GLOBALS['__edge_errors']['paths'][]   = array( 'value' => '/p' . $i, 'requests' => 10 - $i );
}
if ( ! function_exists( 'sn_edge_errors_reading' ) ) { function sn_edge_errors_reading( $days = 7 ) { return $GLOBALS['__edge_errors']; } }
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( false !== strpos( $kit, 'Who answered with the error and Which paths failed cover the UTC days October 5, 2026 to October 11, 2026, from the daily edge rollup; the five figures and 5xx by status code are the zone’s own seven days to its last read.' ) && false === strpos( $kit, 'These lists cover' ) && false !== strpos( $kit, '<h4 class="snt-h">Who answered with the error</h4>' ) && false !== strpos( $kit, '<h4 class="snt-h">Which paths failed</h4>' ), 'PR #2025 review: the window sentence names the two rollup lists; the status codes come from the zone record, with the five figures' );
ok( false !== strpos( $kit, 'responder 5' ) && false === strpos( $kit, 'responder 6' ) && false !== strpos( $kit, '/p5' ) && false === strpos( $kit, '/p6' ) && 2 === substr_count( $kit, '+2 more; the list is capped, not complete.' ), 'each list stops at five with "+2 more"' );
ok( false !== strpos( $kit, snt_leaf_row( 3, 240, 18 ) . '<div class="snt-edge-list"><h4 class="snt-h">5xx by status code</h4>' ) && strpos( $kit, '<h4 class="snt-h">Which paths failed</h4>' ) < strpos( $kit, 'Which paths failed cover the UTC days' ), 'the status codes, who answered and which paths share one row, the window under them' );
snt_leaf_preview( 'monitoring-analytics-edge', $kit );
// Live check (2026-10-12): the counts in Who answered clipped at a 1,300px
// window ("3…"); the label ellipsizes, the count never does.
$an_css = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/sn-dashboard.css' );
ok( 1 === preg_match( '/\.snt-edge-list \.snt-list__value\s*\{[^}]*flex:\s*none;[^}]*max-width:\s*none;/', $an_css ), 'an Edge list count takes its own width (flex none, no 60% cap); only the label ellipsizes' );
ok( 1 === preg_match( '/\.snt-edge-list \.snt-list__label\s*\{[^}]*white-space:\s*normal;/', $an_css ), 'a responder label wraps instead of ellipsizing (241 against 237px at 640)' );
// Settings has a section named analytics too, so the wide text names its tab.
ok( 1 === preg_match_all( '/^(.*)\[data-snt-leaf="analytics"\] \.snt-prose \{/m', $an_css, $an_wide ) && str_contains( $an_wide[1][0], '[data-snt-tab="monitoring"]' ), 'the full-width text is Measurement\'s Analytics section only, not the Settings one' );
// Re-measure (2026-10-12): every Who answered label was cut ("(us…") and two
// pairs carried the same words. Rows that read the same are one row (their
// counts summed); the parentheticals are a one-line legend under the list.
if ( file_exists( SNT_PATH . 'inc/edge-error-labels.php' ) ) { require_once SNT_PATH . 'inc/edge-error-labels.php'; }
$an_sources_before = $GLOBALS['__edge_errors']['sources'];
$GLOBALS['__edge_errors']['sources'] = array(
	array( 'value' => 'src=edgeWorkerFetch edge=503 origin=503 cache=miss', 'label' => 'x', 'requests' => 38 ),
	array( 'value' => 'edge=503 origin=- cache=miss', 'label' => 'x', 'requests' => 25 ),
	array( 'value' => 'edge=503 origin=- cache=dynamic', 'label' => 'x', 'requests' => 16 ),
	array( 'value' => 'src=edgeWorkerFetch edge=503 origin=503 cache=dynamic', 'label' => 'x', 'requests' => 15 ),
	array( 'value' => 'src=eyeball edge=520 origin=- cache=dynamic', 'label' => 'x', 'requests' => 9 ),
);
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
preg_match( '#<h4 class="snt-h">Who answered with the error</h4>(.*?)</div>#s', $kit, $an_who );
$an_who = $an_who[1] ?? '';
ok( 3 === substr_count( $an_who, 'class="snt-list__row"' ) && false !== strpos( $an_who, '503 from the origin, through a Worker' ) && false !== strpos( $an_who, '503 from Cloudflare itself' ) && false !== strpos( $an_who, '520 from Cloudflare itself, asked by a visitor' ) && false === strpos( $an_who, '(' ), 'rows that read the same are one row; no label carries a parenthetical' );
ok( 1 === preg_match( '#503 from the origin, through a Worker</span><span class="snt-list__value"[^>]*>53<#', $an_who ) && 1 === preg_match( '#503 from Cloudflare itself</span><span class="snt-list__value"[^>]*>41<#', $an_who ) && strpos( $an_who, '>53<' ) < strpos( $an_who, '>41<' ), 'merged rows sum their counts (38 + 15, 25 + 16), largest first' );
ok( false !== strpos( $an_who, '<p class="snt-hint">From Cloudflare itself: the origin never answered. Through a Worker: usually a visitor’s request it forwarded.</p>' ), 'the parentheticals are one legend line under the list' );
snt_leaf_preview( 'monitoring-analytics-edge-merged', $kit );
$GLOBALS['__edge_errors']['sources'] = $an_sources_before;
$GLOBALS['__edge_errors']['query']['error'] = 'GraphQL: rate limited';
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( false !== strpos( $kit, 'Who answered and which paths for October 11, 2026 were not read: GraphQL: rate limited. The lists hold the days that were read.' ) && false !== strpos( $kit, 'responder 1' ) && false !== strpos( $kit, '/p1' ), 'PR #2025 review: a failed errors query names the day it missed and still paints the six days that were read' );
// Re-review nit: with no 5xx stored, no list paints, so the notice does not
// point at lists that are not there.
$GLOBALS['__edge_errors'] = array_merge( $GLOBALS['__edge_errors'], array( 'total' => 0, 'sources' => array(), 'paths' => array() ) );
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
ok( false !== strpos( $kit, 'Who answered and which paths for October 11, 2026 were not read: GraphQL: rate limited.' ) && false === strpos( $kit, 'The lists hold' ) && false === strpos( $kit, 'Which paths failed</h4>' ), 'a failed errors query over an empty rollup names the missed day and says nothing about lists that do not paint' );
unset( $GLOBALS['__options'][ SN_CF_MONITOR_OPT ] );

// ── The North star form (inc/north-star-settings.php) is a box on Settings ›
// Analytics since 2026-11. The classic leaf never had it; its classic twin is
// a box on the classic pane (tests/os-leaf-settings-analytics.php). Loaded
// here, after every classic oracle pin.
require_once SNT_PATH . 'inc/north-star.php';
$GLOBALS['__settings']['north_star'] = array( 'sections' => array( 'notes', 'provenance' ), 'scroll' => 60, 'dwell_s' => 45 );
$kit  = snt_leaf_paint( 'monitoring', 'analytics' );
$pane = snt_leaf_paint( 'settings', 'analytics' );
ok( an_only_setup_folds( $kit ), 'north star: the only folds are the earned Setup ones: ' . implode( ',', an_fold_headings( $kit ) ) );
ok( false !== strpos( $pane, '<os-section heading="North star" description="Counts Notes, Provenance; a read is 60% scroll or 45 s on the page." stack>' ) && false === strpos( $kit, 'heading="North star"' ), 'north star: an open box on the pane whose description is the current definition; gone from the leaf' );
ok( strpos( $pane, 'heading="North star"' ) > strpos( $pane, 'heading="Roles kept out"' ) && strpos( $pane, 'heading="North star"' ) < strpos( $pane, 'heading="Session funnels"' ) && 1 >= substr_count( $kit, '<os-grid min-item-width="290" gap="24"' ), 'north star: a box on the pane, first in the What counts as a read row; the leaf keeps at most its one row of cards' );
ok( false === strpos( $pane, 'groups below' ) && false !== strpos( $pane, 'in the groups this box lists' ), 'north star: no position word' );
ok( in_array( 'north_star_save', snt_leaf_actions( $pane ), true ) && ! in_array( 'north_star_save', snt_leaf_actions( $kit ), true ) && array() === array_diff( array( 'sn_nsm_sections[0]', 'sn_nsm_sections[3]', 'sn_nsm_scroll', 'sn_nsm_dwell_s' ), snt_leaf_names( $pane ) ) && 0 === substr_count( $pane, 'columns="1"' ), 'north star: the form keeps its action and fields on the pane, two-up when wide enough' );

// ── 2026-10-16 (owner, desktop PWA: "a mess. Design, design, design."; then
// "Wherever you can fit three that make sense, do it."): the leaf is ONE
// Pipeline status card (the five checks as "N of 5 set", the Worker version,
// the salt rotation, the devices, the door on the right), the Edge card with
// the 5xx split in its tile and a labeled list, then Your devices (open) |
// Setup (earned folds whose summaries answer) | North star three across.
$GLOBALS['__options'][ SN_CF_MONITOR_OPT ] = an_edge_record();
$GLOBALS['__excluded_now']                 = true;
$kit = snt_leaf_paint( 'monitoring', 'analytics' );
$an_pipe = (string) substr( $kit, (int) strpos( $kit, '<os-section heading="Pipeline"' ), (int) strpos( $kit, '</os-section>' ) - (int) strpos( $kit, '<os-section heading="Pipeline"' ) );
ok( 0 === strpos( $kit, '<os-section heading="Pipeline"' ) && 1 === substr_count( $kit, '<os-section heading="Pipeline"' ) && 1 === preg_match( '#<div class="snt-status-line"><os-cluster gap="8"><os-badge tone="[a-z]+" title="[^"]+">\d of 5 set</os-badge>.*</os-cluster><os-button variant="link" os-action="door"[^>]*>View dashboard →</os-button></div>#s', $an_pipe ) && false !== strpos( $an_pipe, 'sn-analytics v1.14.2</os-badge>' ) && false === strpos( $an_pipe, '<os-disclosure' ) && false === strpos( $kit, '<p class="snt-prose">First-party analytics' ), 'layout: one Pipeline card leads, its chips on one line with the door on the right, the intro folded into it' );
ok( 1 === preg_match( '#<os-stat value="4,473" label="5xx at the edge" caption="503 4,314 · 520 132"#', $kit ) && false !== strpos( $kit, '<h4 class="snt-h">5xx by status code</h4>' ) && false !== strpos( $kit, '<footer><os-cluster gap="8"><os-button variant="secondary" os-action="post"' ), 'layout: the 5xx split sits in the 5xx tile as one line, the list under it is labeled, and Refresh shares the card\'s footer row with the read time' );
$an_row = snt_leaf_row( 2, 290, 24 );
ok( false !== strpos( $kit, $an_row . '<os-section heading="Your devices"' ) && strpos( $kit, 'heading="Your devices"' ) < strpos( $kit, '<os-section heading="Setup"' ), 'layout: Your devices | Setup, in one kit grid that collapses on a narrow window (North star, the third, left for Settings › Analytics in 2026-11)' );
$an_dev = (string) substr( $kit, (int) strpos( $kit, '<os-section heading="Your devices"' ), (int) strpos( $kit, '<os-section heading="Setup"' ) - (int) strpos( $kit, '<os-section heading="Your devices"' ) );
ok( 1 === preg_match( '#<os-section heading="Your devices"[^>]*>(?:(?!<os-disclosure).)*Excluding this device when logged out, or counting it again, moved to #s', $an_dev ), 'layout: Your devices is an open card, the line about This device before any fold' );
ok( array( 'Credentials', 'Edge worker and salt', 'Configured elsewhere' ) === an_fold_headings( (string) substr( $kit, (int) strpos( $kit, '<os-section heading="Setup"' ) ) ) && 0 === preg_match( '/<os-disclosure heading="[^"]+" hint=""/', $kit ), 'layout: Setup holds the three folds that stayed, in order, each with a summary that answers when closed (four setting folds left for Settings › Analytics in 2026-11; Publish windows joins them where its module is loaded)' );
unset( $GLOBALS['__options'][ SN_CF_MONITOR_OPT ] );
$GLOBALS['__excluded_now'] = false;

// ── Live-shaped previews, in a child run of this file (SNT_AN_PREVIEW_CHILD):
// the locked-credentials pins above define SN_CF_ANALYTICS_TOKEN and
// SN_CF_ACCOUNT_ID, a constant cannot be undefined, and an in-process preview
// would show a lock and an override the live site does not have. The child
// paints before any of that; its pins are reported here.
putenv( 'SNT_AN_PREVIEW_CHILD=1' );
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $an_child_out, $an_child_code );
putenv( 'SNT_AN_PREVIEW_CHILD' );
$an_child_out = implode( "\n", $an_child_out );
$an_child_bad = preg_match_all( '/^(?:FAIL: .*|.*(?:Warning|Notice|Deprecated|Fatal error):.*)$/m', $an_child_out, $an_child_m ) ? implode( ' | ', $an_child_m[0] ) : '';
ok( 0 === $an_child_code && '' === $an_child_bad && 1 === preg_match( '/Result: [1-9]\d* passed, 0 failed\./', $an_child_out ), 'live-shaped previews (child run, no locked constants): ' . ( '' !== $an_child_bad ? $an_child_bad : 'every child pin passes, no PHP notice' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
