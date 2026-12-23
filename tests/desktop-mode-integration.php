<?php
/**
 * Standalone fixture tests for inc/desktop-mode-integration.php — the
 * WordPress/desktop-mode integration surface (since v1.15.0, FIRST coverage
 * added v9.52.0).
 *
 * The file shipped 647 lines and six widgets' worth of surface with ZERO
 * tests. v9.52.0 adds three analytics widgets + the living-tree filter and
 * retroactively locks the whole surface — including the widget-mount
 * contract that the pre-v9.52.0 widgets got WRONG (see below).
 *
 * THE MOUNT CONTRACT (verified against the desktop-mode source, not folklore):
 * desktop-mode has two widget paths. Ours is the PHP-declared one:
 * `desktop_mode_register_widget( $id, $args )` publishes label/description/
 * icon server-side, then desktop-mode's server-sync dynamically loads our
 * script and looks for the mount callback at `window.desktopModeWidgets[ id ]`
 * (src/widgets/server-sync.ts). A def is only registered once that global
 * exists; a missing callback logs `widget-missing-mount` and the widget never
 * appears. The OTHER path — `wp.desktop.registerWidget( def )` from JS — is
 * for pure client-side widgets and validates the def hard: WIDGET_CHECKS
 * (src/widgets/registry.ts) requires id + label + description + icon + mount
 * (a FUNCTION), and register() THROWS otherwise.
 *
 * The three pre-v9.52.0 widgets called `wp.desktop.registerWidget({id, render})`
 * — no label/description/icon, and `render` where the contract wants `mount` —
 * so they failed validation on one path AND never set the global on the other.
 * They were silently dead. v9.52.0 moves all six to the correct global.
 *
 * Run: php tests/desktop-mode-integration.php
 *
 * @since plugin v9.52.0
 */

// SECURITY: Prevent web access. CLI / WP-CLI only.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {


	http_response_code( 404 );
	exit;
}

require_once __DIR__ . '/lib/inc-population.php'; // #987: inc/ is walked, not top-level-globbed.
define( 'ABSPATH', '/' );
define( 'SNT_PATH', __DIR__ . '/../' );
define( 'SNT_URL', 'https://example.test/wp-content/plugins/signal-and-noise-tools/' );
define( 'SNT_VERSION', '9.52.0-test' );
define( 'MINUTE_IN_SECONDS', 60 ); // WP core constant, absent from a standalone CLI run.

// ── WP stubs ─────────────────────────────────────────────────────────
$GLOBALS['__actions'] = array();
function add_action( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $hook ][] = $cb; }

// The stub HONOURS priority. It used to drop $p on the floor and replay
// callbacks in registration order, which made any ordering assertion vacuous —
// the harness could not express "runs last", so a test claiming it would have
// passed against code that ran first. Real WP sorts by priority ascending and
// keeps registration order within a priority; so does this.
$GLOBALS['__filters'] = array();
// __filter_args records the accepted_args a hook was LAST registered with —
// every hook in this file is registered exactly once, so "last" === "only".
// Lets tests assert accepted_args without threading a 3rd stub param through
// the by-priority apply_filters() loop below, which only ever needs $value.
$GLOBALS['__filter_args'] = array();
function add_filter( $hook, $cb, $p = 10, $a = 1 ) { $GLOBALS['__filters'][ $hook ][ $p ][] = $cb; $GLOBALS['__filter_args'][ $hook ] = $a; }
function apply_filters( $hook, $value ) {
	$by_priority = $GLOBALS['__filters'][ $hook ] ?? array();
	ksort( $by_priority, SORT_NUMERIC );
	foreach ( $by_priority as $cbs ) {
		foreach ( $cbs as $cb ) {
			$value = $cb( $value );
		}
	}
	return $value;
}

$GLOBALS['__scripts'] = array();
function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
	$GLOBALS['__scripts'][ $handle ] = array( 'src' => $src, 'deps' => $deps, 'ver' => $ver );
}

$GLOBALS['__localized'] = array();
function wp_localize_script( $handle, $name, $data ) { $GLOBALS['__localized'][ $name ] = $data; }
// v11.29.1: the carrier is now enqueued explicitly, so record enqueues too.
$GLOBALS['__enqueued'] = array();
function wp_enqueue_script( $handle, ...$rest ) { $GLOBALS['__enqueued'][] = $handle; }
$GLOBALS['__enqueued_styles'] = array();
function wp_enqueue_style( $handle, ...$rest ) { $GLOBALS['__enqueued_styles'][] = $handle; }

$GLOBALS['__dm_widgets']  = array();
$GLOBALS['__dm_commands'] = array();
$GLOBALS['__dm_icons']    = array();
function desktop_mode_register_widget( $id, $args = array() ) { $GLOBALS['__dm_widgets'][ $id ] = $args; }
function desktop_mode_register_command( $args = array() ) { $GLOBALS['__dm_commands'][ $args['slug'] ] = $args; }
function desktop_mode_register_icon( $id, $args = array() ) { $GLOBALS['__dm_icons'][ $id ] = $args; }

$GLOBALS['__routes'] = array();
function register_rest_route( $ns, $route, $args = array() ) { $GLOBALS['__routes'][ $ns . $route ] = $args; }
// The loader requires inc/post-rest-fields.php, which registers two REST
// fields on rest_api_init; their contracts are pinned in
// tests/post-rest-fields.php. Here it only needs to not fatal.
$GLOBALS['__rest_fields'] = array();
function register_rest_field( $type, $name, $args = array() ) { $GLOBALS['__rest_fields'][ $type . ':' . $name ] = $args; }

function plugins_url( $path = '', $plugin = '' ) { return 'https://example.test/wp-content/plugins/signal-and-noise-tools/' . ltrim( $path, '/' ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . ltrim( $path, '/' ); }
function esc_url_raw( $u ) { return $u; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function current_user_can( $cap ) { return $GLOBALS['__cap'] ?? true; }
function __( $t, $d = null ) { return $t; }
function esc_html__( $t, $d = null ) { return $t; }

$GLOBALS['__transients'] = array();
function get_transient( $k ) { return array_key_exists( $k, $GLOBALS['__transients'] ) ? $GLOBALS['__transients'][ $k ] : false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__transients'][ $k ] ); return true; }
// 2026-10-10: the status-extra payload reads the stored analytics 2.0 verdict.
function get_option( $k, $d = false ) { return $d; }

function current_time( $type = 'mysql' ) { return '2026-07-16 12:00:00'; }

class WP_REST_Response {
	public $data; public $status; public $set_data_calls = 0;
	public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
	// v10.43.1: real WP_REST_Response::set_data() exists — rest_prepare_plugin
	// (inc/desktop-mode-integration.php) calls it only when it actually changed
	// something. $set_data_calls lets a test prove the dirty-flag skip a
	// no-op write, not just that the final data looks right by coincidence.
	public function set_data( $data ) { $this->data = $data; $this->set_data_calls++; }
}

class WP_Error {
	public $code; public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
}

// ── Analytics / health / uptime seams the widgets read ────────────────
// Real fns live in inc/analytics-read.php (DURABLE wp_sn_analytics_daily
// table reads — NOT Analytics Engine), inc/health-checks.php, and
// inc/uptime-status.php. Stubbed here so the suite stays standalone.
$GLOBALS['__series'] = array();
$GLOBALS['__totals'] = array();
// Shapes copied from the REAL @return docblocks (inc/analytics-read.php), not
// imagined — the v9.52.0 review caught two HIGH bugs born of invented stubs.
//   class_series → array{day:string, total:int, bot:int, bot_pct:int}
//   top_paths    → array{path:string, views:int, visits:int, scroll_avg:float, time_avg:float}
//   top_sources  → array{value:string, views:int, visits:int, hosts:array}, views DESC
//                  (inc/analytics-sources.php). `value`, NOT `source` — v9.56.0
//                  invented `source`, the stub invented it too, and every row
//                  rendered `undefined`. The stub is where that lie starts.
$GLOBALS['__classes'] = array();
$GLOBALS['__top']     = array();
$GLOBALS['__sources'] = array();
function sn_analytics_class_series( $from, $to, $granularity = 'day' ) { return $GLOBALS['__classes']; }
function sn_analytics_top_paths( $from, $to, $class = 'human', $limit = 25 ) { return array_slice( $GLOBALS['__top'], 0, $limit ); }
function sn_analytics_top_sources( $from, $to, $class = 'human', $limit = 10 ) { return array_slice( $GLOBALS['__sources'], 0, $limit ); }
// SN Traffic's groups (inc/desktop-mode-audience.php) format through WordPress's own helper.
if ( ! function_exists( 'number_format_i18n' ) ) { function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); } }
function sn_analytics_daily_series( $from, $to, $class = 'human', $granularity = 'day', $refresh = false ) {
	$GLOBALS['__series_calls'] = (int) ( $GLOBALS['__series_calls'] ?? 0 ) + 1;
	return $GLOBALS['__series'];
}
// Real shapes from inc/analytics-derived.php — do not invent keys.
//   engaged_rate       → int 0–100 | null (no timed pageviews)
//   engaged_rate_delta → array{current:?int, previous:?int, pct:?int, dir:string}
//                        dir ∈ up|down|flat; 3-arg call (null $cwin) = adjacent prior
//   sn_analytics_movers (inc/analytics-movers.php) → list<array{path, views, delta}>
//                        sorted by |delta| desc; [] when none; own 15-min cache
$GLOBALS['__engaged']       = null;
$GLOBALS['__engaged_delta'] = array( 'current' => null, 'previous' => null, 'pct' => null, 'dir' => 'flat' );
$GLOBALS['__engaged_calls'] = array();
$GLOBALS['__movers']        = array();
$GLOBALS['__movers_calls']  = array();
$GLOBALS['__series_calls']  = 0;
function sn_analytics_engaged_rate( $from, $to, $class = 'human' ) {
	$GLOBALS['__engaged_calls'][] = array( $from, $to, $class );
	return $GLOBALS['__engaged'];
}
function sn_analytics_engaged_rate_delta( $from, $to, $class = 'human', $cwin = null ) {
	$GLOBALS['__engaged_delta_cwin'] = $cwin;
	return $GLOBALS['__engaged_delta'];
}
function sn_analytics_movers( $from, $to, $class = 'human', $limit = 3, $cwin = null ) {
	$GLOBALS['__movers_calls'][] = array( $from, $to, $class, $limit );
	return $GLOBALS['__movers'];
}
function sn_analytics_range_totals( $from, $to, $class = 'human', $refresh = false ) {
	$key = $from . '|' . $to;
	$t   = $GLOBALS['__totals'][ $key ] ?? ( $GLOBALS['__totals']['*'] ?? array( 'views' => 0, 'visits' => 0, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
	// The real reader's contract: a read that answered carries its honest fields,
	// unique_visitor_days an integer (null only when the read failed).
	return $t + array( 'unique_visitor_days' => (int) ( $t['visits'] ?? 0 ) );
}
// health: load the REAL summary helpers rather than stubbing them.
// inc/health-summary.php is pure array logic (zero WP calls), so it loads
// standalone — and a contract you actually CALL cannot drift from the one you
// imagined. (v9.52.0 review caught exactly that: an invented `passed` key on
// each check, a shape sn_health_run_scan() has never produced.)
// v12.10.0 seam: the Analytics screen moved to its own top-level menu and its
// URL is now an accessor owned by inc/analytics-dashboard-page.php. Placed
// immediately before the requires — an earlier version of this stub landed
// inside the non-CLI guard block above, which never executes under `php
// tests/...`, so the function stayed undefined and the suite fataled.
if ( ! function_exists( 'snt_analytics_page_url' ) ) {
	function snt_analytics_page_url( $args = array() ) {
		$url = 'https://example.test/wp-admin/admin.php?page=sn-analytics';
		if ( is_array( $args ) && array() !== $args ) {
			foreach ( $args as $k => $v ) { $url .= '&' . $k . '=' . $v; }
		}
		return $url;
	}
}

require_once __DIR__ . '/../inc/health-summary.php';
require_once __DIR__ . '/../inc/health-check-surfaces.php'; // v11.13.2: the widget counts the HEALTH surface, like the tab

// Same rule for the forecast engine: inc/analytics-signals.php is pure array
// maths (its only WP touchpoints are apply_filters + wp_parse_url, both stubbed
// above), so load the REAL sn_analytics_forecast_of() rather than inventing a
// forecast shape. This is what caught the fit-window bug: MIN_POINTS is 21, so
// fitting on the 14-day display window returns null EVERY time — a stub would
// have happily returned a Signal and the widget would have shipped a forecast
// that never once rendered.
require_once __DIR__ . '/../inc/analytics-signals.php';

/**
 * A REAL sn_health_last_scan() payload. Shape per sn_health_run_scan()
 * (inc/health-checks.php): scanned_at is an INT timestamp, and `checks` is a
 * MAP of key => { count, findings, label, fix_hint } — there is no 'passed'
 * key anywhere in the model. "Passed" is DERIVED: a check with count 0.
 * external_links + link_opportunities are advisory-tier and never count as
 * flagged (sn_health_advisory_checks()).
 */
function fixture_scan( array $counts, $scanned_at = 1752660000 ) {
	$checks = array();
	foreach ( $counts as $key => $count ) {
		$checks[ $key ] = array(
			'count'    => $count,
			'findings' => array_fill( 0, $count, array( 'ID' => 1 ) ),
			'label'    => ucfirst( str_replace( '_', ' ', $key ) ),
			'fix_hint' => 'Fix it.',
		);
	}
	return array( 'scanned_at' => $scanned_at, 'elapsed_ms' => 12, 'checks' => $checks );
}

$GLOBALS['__health_scan'] = null;
function sn_health_last_scan() { return $GLOBALS['__health_scan']; }

// uptime: sn_uptime_status_fetch() returns a SNAPSHOT — array{fetched_at:int,
// rows:array} — or a WP_Error when unconfigured / the API fails. NOT a flat row
// list. (The known-good consumer sn_uptime_status_detail() does $snap['rows'].)
$GLOBALS['__uptime_configured'] = false;
$GLOBALS['__uptime_snapshot']   = null;
function sn_uptime_status_configured() { return (bool) $GLOBALS['__uptime_configured']; }
function sn_uptime_status_fetch( $force = false ) {
	if ( ! $GLOBALS['__uptime_configured'] ) {
		return new WP_Error( 'not_configured', 'No Better Stack API token configured.' );
	}
	return $GLOBALS['__uptime_snapshot'];
}
function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
function uptime_snapshot( array $rows ) { return array( 'fetched_at' => 1752660000, 'rows' => $rows ); }

// ── Test harness ─────────────────────────────────────────────────────
$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  — $label\n"; }
	else { $fail++; echo "  FAIL— $label\n"; }
}

// v9.55.0: REQUIRE these, don't stub them. Both are pure array logic with no
// requires and no top-level side effects, and they own the only truth about
// which admin page slugs actually exist. A stubbed tab list is precisely how
// the dead-link bug below survived — see [[test-stub-drift-invents-shapes]].
require_once __DIR__ . '/../inc/admin-tabs-data.php';
require_once __DIR__ . '/../inc/admin-legacy-redirect.php';

// v10.43.0: the OpenStation rename compat seam desktop-mode-integration.php
// now calls into (snt_os_active(), snt_os_compat_add_filter(), etc.) — see
// inc/openstation-compat.php.
require_once __DIR__ . '/../inc/openstation-compat.php';
require_once __DIR__ . '/../inc/desktop-mode-integration.php';

/**
 * The integration's PHP source, as one blob.
 *
 * v10.87.2: desktop-mode-integration.php was split into a loader plus seven
 * modules, so a source-text assertion can no longer name one file and expect
 * to find the code. Every such assertion below means "this exists in the DM
 * integration", never "this exists in that specific file" — so the blob is the
 * right unit, and it keeps the pins working across any future re-split.
 *
 * The list is EXPLICIT rather than a glob over inc/desktop-mode-*.php: the
 * attention and dropzone modules are separate features with their own suites,
 * and folding them in here would let their source satisfy a pin meant for this
 * one — a false pass, which is the failure mode these greps exist to catch.
 */
function dm_integration_src() {
	static $blob = null;
	if ( null !== $blob ) {
		return $blob;
	}
	$blob = '';
	foreach ( array( 'integration', 'payloads', 'assets', 'commands', 'widgets', 'dock', 'plugins-window', 'ai' ) as $mod ) {
		$blob .= (string) file_get_contents( __DIR__ . '/../inc/desktop-mode-' . $mod . '.php' );
	}
	return $blob;
}

/** Fire every callback registered on a hook. */
function fire( $hook ) {
	foreach ( $GLOBALS['__actions'][ $hook ] ?? array() as $cb ) { $cb(); }
}

echo "\n── REGISTRATION TIMING (the v9.52.1 root cause) ──\n";
// desktop-mode builds its serverWidgets / serverCommands / desktopIcons
// payload inside desktop_mode_enqueue_assets(), hooked on
// admin_enqueue_scripts at DEFAULT priority 10 (includes/render/assets.php).
// It reads the registries EAGERLY at that moment
// ($payload[$k] = $builder(); includes/core/payload.php).
//
// WordPress runs equal-priority callbacks in INSERTION order, and
// active_plugins is sorted alphabetically — 'desktop-mode' < 'signal-and-
// noise-tools' — so desktop-mode's priority-10 callback is ALWAYS added, and
// therefore runs, BEFORE any priority-10 callback of ours. Registering from
// our own admin_enqueue_scripts:10 closure is unwinnable: the payload is
// already built. Everything must be registered by the end of `init`, which is
// exactly what desktop-mode's own docs/examples/register-widget.md prescribes
// (scripts on init:5, widget on init:6) — and what this file already did
// correctly for desktop ICONS, while widgets + commands were left too late.
// The chromeless/live-refresh path rebuilds the same payload outside
// admin_enqueue_scripts entirely, and server-sync UNREGISTERS ids missing from
// a refresh — so a late registry can also actively remove live widgets.
fire( 'init' );
$widgets = $GLOBALS['__dm_widgets'];
ok( count( $widgets ) === 6, 'all six widgets are registered by the end of init (NOT admin_enqueue_scripts), got ' . count( $widgets ) );
ok( count( $GLOBALS['__dm_commands'] ) === 22, 'all 22 Cmd+K commands are registered by the end of init, got ' . count( $GLOBALS['__dm_commands'] ) );
ok( count( $GLOBALS['__dm_icons'] ) === 2, 'both desktop icons are registered on init (this part was always correct)' );
foreach ( array( 'sn-desktop-mode', 'sn-desktop-mode-widget', 'sn-desktop-mode-widget-views', 'sn-desktop-mode-widget-health' ) as $h ) {
	ok( isset( $GLOBALS['__scripts'][ $h ] ), "script handle $h is registered by the end of init (desktop-mode enqueues widget scripts at admin_enqueue_scripts:20)" );
}

echo "\n── v10.43.0: the OpenStation compat prelude is registered first, everywhere ──\n";
// window.desktopModeWidgets ↔ window.openStationWidgets and window.wp.desktop
// ↔ window.wp.os must be aliased BEFORE any widget script or desktop-mode.js
// runs, on either OpenStation line — so every sn-desktop-mode* handle must
// depend on it directly (not just transitively).
ok( isset( $GLOBALS['__scripts']['sn-desktop-mode-os-compat'] ), 'sn-desktop-mode-os-compat is registered' );
ok( array() === ( $GLOBALS['__scripts']['sn-desktop-mode-os-compat']['deps'] ?? null ),
	'the compat prelude itself has zero dependencies — nothing can beat it to the punch' );
foreach ( array(
	'sn-desktop-mode', 'sn-desktop-mode-widget', 'sn-desktop-mode-widget-groups',
	'sn-desktop-mode-widget-anchors', 'sn-desktop-mode-widget-views',
	'sn-desktop-mode-widget-health', 'sn-desktop-mode-widget-queue',
) as $h ) {
	$deps = $GLOBALS['__scripts'][ $h ]['deps'] ?? array();
	ok( in_array( 'sn-desktop-mode-os-compat', $deps, true ), "$h depends directly on sn-desktop-mode-os-compat" );
}

// desktop_mode_register_widget() has NO 'sort' arg — absent from its $defaults
// and from the stored $entry in both v0.8.9 and v0.9.5. Order is registration
// order (`seed.push( def )`). Passing 'sort' looked like it controlled layout
// and controlled nothing; express order by registering in it instead.
foreach ( $widgets as $id => $args ) {
	ok( ! array_key_exists( 'sort', $args ), "$id passes no dead 'sort' key (desktop-mode ignores it)" );
}
// v9.53.0: SN Pulse is RETIRED. It duplicated Site Views (views + delta) and
// Health (the ratio) on a site where both already have dedicated cards, so the
// same numbers rendered twice. One widget per domain now, each enriched; the
// one row Pulse alone carried — uptime — becomes its own SN Uptime widget.
// Registration order IS picker order: traffic, then site condition, then ops.
// v9.78.0 appends SN Anchors (provenance) at the end of the ops group.
// 15.8.0 slotted SN Queue second; the analytics family (Site Views, Audience,
// Reading, RSS Subscribers) now sits together ahead of it, owner's grouping.
// 2026-10-04: twelve folded to six, owner-approved. The three merged cards
// keep their ids so each keeps its slot on a saved desktop.
ok( array_keys( $widgets ) === array( 'sn-site-views', 'sn-reading', 'sn-queue', 'sn-health', 'sn-deploy-status', 'sn-anchors' ),
	'six widgets register in display order: Traffic, Reading, Queue, Systems, Deploy Status, Provenance' );
ok( 'SN Traffic' === ( $widgets['sn-site-views']['label'] ?? '' ) && 'SN Systems' === ( $widgets['sn-health']['label'] ?? '' ) && 'SN Provenance' === ( $widgets['sn-anchors']['label'] ?? '' ),
	'the merged cards keep their ids and take their new names: sn-site-views is SN Traffic, sn-health SN Systems, sn-anchors SN Provenance' );
foreach ( array( 'sn-audience', 'sn-rss-subscribers', 'sn-uptime', 'sn-cron', 'sn-quick-actions', 'sn-machine-readers' ) as $retired ) {
	ok( ! isset( $widgets[ $retired ] ), "$retired is retired (folded into Traffic, Systems, Deploy Status or Provenance)" );
}
foreach ( array( 'actions', 'rss', 'uptime', 'cron', 'machine-readers' ) as $gone ) {
	ok( ! isset( $GLOBALS['__scripts'][ 'sn-desktop-mode-widget-' . $gone ] ) && ! file_exists( __DIR__ . '/../assets/desktop-mode-widget-' . $gone . '.js' ), "the retired card's script sn-desktop-mode-widget-$gone is neither registered nor shipped" );
}
ok( ! isset( $widgets['sn-pulse'] ), 'SN Pulse is retired — it duplicated Site Views + Health' );
ok( ! isset( $widgets['sn-cache'] ), 'SN Cache is retired: purging is automated, and a cache problem surfaces in the attention queue only when the automation failed' );

echo "\n── v9.52.3: no dead commands (every palette entry must DO something) ──\n";
// The class of bug this pins: a command registered in PHP with no matching
// JS run() renders a real, clickable palette entry that does nothing. Twelve
// of those shipped for years — invisible only because the registration hook
// was ALSO wrong (v9.52.1), so no command reached the palette at all. The
// moment the hook was fixed, 29 entries appeared and 12 were inert.
//
// They were launchers for theme abilities, held display-only pending
// desktop_mode_register_ai_tool() — an API desktop-mode REMOVED in 0.9.4 and
// replaced with Abilities. The replacement is already live and strictly
// better: every read-only ability (meta.annotations.readonly) is offered to
// the AI Copilot automatically, with structured arguments, which is exactly
// what those launchers could never do. The abilities are untouched; only the
// inert UI is gone.
$dm_js   = strip_js_comments( file_get_contents( __DIR__ . '/../assets/desktop-mode.js' ) );
preg_match_all( "/registerCommand\(\s*\{\s*slug:\s*'([a-z0-9-]+)'/", $dm_js, $m );
$wired      = array_values( array_unique( $m[1] ) );
$registered = array_keys( $GLOBALS['__dm_commands'] );
$dead       = array_values( array_diff( $registered, $wired ) );
ok( empty( $dead ),
	'every registered command has a JS run() — no dead palette entries' . ( $dead ? ' [DEAD: ' . implode( ', ', $dead ) . ']' : '' ) );
ok( count( $registered ) === 22,
	'22 commands registered (17 + the v9.78.0 one-shot mirror five), got ' . count( $registered ) );
// The converse: a JS run() with no PHP registration is equally dead (it can
// never be invoked, because nothing puts it in the palette).
$orphan = array_values( array_diff( $wired, $registered ) );
ok( empty( $orphan ),
	'no JS command handler is orphaned without a PHP registration' . ( $orphan ? ' [ORPHAN: ' . implode( ', ', $orphan ) . ']' : '' ) );

echo "\n── 17.4.4 (#1606): the palette's verdict, door and question are the station's ──\n";
// The station never sees a page load or the browser dialog from a command.
// `$dm_js` is the comment-stripped source from the block above: the fix notes
// name both offenders in prose, and a raw read would flag the explanation.
ok( strpos( $dm_js, 'location.href' ) === false,
	'desktop-mode.js never assigns location.href (an open command is a window: the native remap, then ctx.openInWindow)' );
ok( strpos( $dm_js, 'window.confirm(' ) === false,
	'desktop-mode.js never calls window.confirm( (Full reset asks wp.os.confirm)' );
ok( strpos( $dm_js, 'showToast' ) !== false && strpos( $dm_js, '.notify(' ) === false,
	'desktop-mode.js toasts through wp.os.showToast, not wp.os.notify (the PWA notification entry, which drops a payload with no title)' );
ok( preg_match( '/tryNativeRemap\(.*?openInWindow\(/s', $dm_js ) === 1,
	'navigate() tries the plugin\'s own native remap before the palette\'s ctx.openInWindow' );
// One guard at the top of sntConfirm() reaches every caller, imperative and
// declarative: the shell's dialog when wp.os.confirm exists, the modal below
// it otherwise (an iframe window carries a wp.os with no confirm).
// The pinned token is `return window.wp.os.confirm(`, not the bare call: a
// guard that calls without returning opens the station's dialog AND falls
// through to the modal, the two-dialogs state this arc removes, and the
// caller's promise resolves from the modal (#1630 review).
$sc_js      = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/snt-confirm.js' ) );
$sc_guard   = strpos( $sc_js, "typeof window.wp.os.confirm === 'function'" );
$sc_call    = strpos( $sc_js, 'return window.wp.os.confirm(' );
$sc_backdrop = strpos( $sc_js, "'snt-confirm-backdrop'" );
ok( false !== $sc_guard && false !== $sc_call && false !== $sc_backdrop && $sc_guard < $sc_call && $sc_call < $sc_backdrop,
	'snt-confirm.js RETURNS wp.os.confirm() when the shell has it, before it builds the snt-confirm-backdrop modal' );
// `danger: !! opts.danger`, not any `danger:` (a `danger: false` literal would
// have passed the looser shape and painted every destructive button blue).
ok( preg_match( '/window\.wp\.os\.confirm\(\s*\{[^}]*danger:\s*!!\s*opts\.danger/s', $sc_js ) === 1,
	'the guard forwards the caller\'s danger flag (the red button) to the station\'s dialog' );

echo "\n── v9.52.2: drag-and-drop + sizing ──\n";
// movable:true lets the user drag a card out of the right-side column and
// place it anywhere; desktop-mode then renders a chrome header (grip + label +
// remove) and drag initiates only from that chrome. resizable:true adds the 8
// grip handles. Both default FALSE, so without these the cards are locked to
// the column. Sizes matter once a card floats: the column drives geometry
// while docked, but a floating card falls back to defaults, and min_* stops a
// drag collapsing a card into an unreadable sliver.
foreach ( $widgets as $id => $args ) {
	ok( ( $args['movable'] ?? false ) === true,   "$id is movable (drag out of the column)" );
	// OpenStation 1.1.15 (#988/#989): the card grows to its content up to the
	// work-area bottom (SN sets no max_height), never below the saved height,
	// and the body scrolls only past that cap.
	ok( ( $args['fit_content'] ?? false ) === true, "$id carries fit_content, so a floating card grows to its content instead of scrolling below a stale height" );
	ok( ( $args['resizable'] ?? false ) === true, "$id is resizable" );
	ok( ( $args['min_width'] ?? 0 ) > 0 && ( $args['min_height'] ?? 0 ) > 0,
		"$id declares a min size (a drag can't collapse it to a sliver)" );
	ok( ( $args['default_width'] ?? 0 ) > 0 && ( $args['default_height'] ?? 0 ) > 0,
		"$id declares a default floating size" );
	ok( ( $args['default_width'] ?? 0 ) >= ( $args['min_width'] ?? 0 ),
		"$id default width is not below its own minimum" );
	ok( ( $args['default_height'] ?? 0 ) >= ( $args['min_height'] ?? 0 ),
		"$id default height is not below its own minimum" );
}

echo "\n── v10.68.0: the sizes are MEASURED, and pinned value-level ──\n";
// The four assertions above pass on ANY positive number — they passed on
// every one of the pre-v10.68.0 values, which were guessed before a card had
// ever floated and left Site Views and Machine Readers clipping to roughly
// half their content while Health and Anchors floated with dead space.
//
// So the measured contract is pinned by VALUE. Each default_height below is
// the card's natural height, measured against OpenStation 1.0.0's own
// assets/css/desktop.css with the DOM src/widgets/frame.ts builds, at the
// docked column width, driving each widget's real mount callback with live
// site payloads — then rounded up to the next 10 with ~10px of slack.
//
// Changing a card's content SHOULD fail this test. Re-measure, don't re-guess.
// 2026-10-04: the three merged cards are BUDGETED, not measured. A saved
// layout keeps its old height as the floor; since OpenStation 1.1.15
// (fit_content, pinned above) the card grows to its content from there.
$expected_height = array(
	'sn-site-views'       => 1010, // SN Traffic, BUDGETED (+60 busiest state, 21.9.1): 760 + This week (~96) + the reach row (~30); +60 (2026-10-10): forecast line, Read at foot, surge line
	'sn-reading'          => 575, // BUDGETED: 555 + the opening figure and age line, less the two rows it replaced
	'sn-queue'            => 650, // 2026-10-14 (runway): +19 MEASURED in review on #2058 (one line plus the pair's row gap; the runway sentence cannot share its row with the counts below ~360 wide), 627 + 19 = 646 fits; #2040: + one cadence line at its longest, measured live 627 at 265 and 585 at 312; 2026-10-12, fit to content: MEASURED live with the real queue, 573 at 265 wide and 549 at 312 (chrome included), + ~10 slack rounded up; the busiest state (overdue, gap, three drafts, three Later rows, ~180 more) grows the card (fit_content). Before: 780, budgeted for that busiest state, which left ~200px empty on an ordinary day
	'sn-health'           => 600, // SN Systems, +20 (2026-10-14: the Monitors line's chained figures became Availability and Response rows, three rows where one wrapped to two), +140 (2026-10-05: Edge and Cache sections, cron-day row, incidents and slowest); BUDGETED (+60 busiest state, 21.9.1): the verdict line, three one-row sections (~52 each), the uptime row's second line (~20), the button (~44), the link
	'sn-deploy-status'    => 470, // v11.11.2 budgeted 310 + the Check for updates button (~40); 23.3.1 + groups and the workers' deploy line (~110, measured ~450)
	'sn-anchors'          => 620, // SN Provenance, +100 (2026-10-05: signatures, rights evidence, last posted, DOIs); BUDGETED (+60 busiest state, 21.9.1): 250 + the machine readers (~136) + the rights-files and top-family rows (~40) + the wrapped action row (~28)
);
ok( array_keys( $expected_height ) === array_keys( $widgets ),
	'the measured-height table covers exactly the registered widgets, in registration order' );
foreach ( $expected_height as $id => $height ) {
	ok( ( $widgets[ $id ]['default_height'] ?? 0 ) === $height,
		"$id default_height is the measured $height (got " . ( $widgets[ $id ]['default_height'] ?? 'none' ) . ')' );
}

// default_width is the DOCKED width, identically for every card: the column
// is 320 (.os-widgets) minus 2×4 of .os-widgets__list padding. Anything else
// makes a card reflow the instant the user drags it off the column — which is
// what put three different card widths on the owner's 1.0.0 desktop.
foreach ( $widgets as $id => $args ) {
	ok( ( $args['default_width'] ?? 0 ) === 312,
		"$id floats at the docked column width, so liberating it doesn't reflow (got " . ( $args['default_width'] ?? 'none' ) . ')' );
	ok( ( $args['min_width'] ?? 0 ) === 240 && ( $args['min_height'] ?? 0 ) === 120,
		"$id uses the shared 240×120 legibility floor" );
}

echo "\n── v9.52.4: the chrome owns the title (no doubled headings) ──\n";
// movable:true (v9.52.2) makes desktop-mode render its own chrome header —
// grip + LABEL + remove — above every card body. The three pre-v9.52.0 widgets
// each painted their OWN title inside the body, which was right when no chrome
// existed and became a duplicate the moment dragging was enabled: the card
// then read "SN Quick Actions" (chrome) directly above "QUICK ACTIONS" (body).
// The label registered in PHP is the single source of truth for a card's name.
// 15.8.2: DERIVED from the directory, not hand-kept. The hand-kept list had
// eight of eleven files; cache, cron and queue were outside it, and the queue
// shipped uppercase headings through a green suite (the drift trap, again).
$sn_widget_js = array(
	'desktop-mode-widget.js'         => 'Signal & Noise',
);
foreach ( glob( __DIR__ . '/../assets/desktop-mode-widget*.js' ) as $sn_widget_path ) {
	$sn_widget_js += array( basename( $sn_widget_path ) => null );
}
ok( count( $sn_widget_js ) >= 6, 'the widget-file scan found every widget script (' . count( $sn_widget_js ) . ', floor 6: twelve cards folded to six)' );
foreach ( $sn_widget_js as $file => $old_heading ) {
	$code = strip_js_comments( file_get_contents( __DIR__ . '/../assets/' . $file ) );
	ok( strpos( $code, 'text-transform:uppercase' ) === false,
		"$file paints no uppercase title row — the chrome header already shows the label" );
	if ( null !== $old_heading ) {
		ok( strpos( $code, "'" . $old_heading . "'" ) === false,
			"$file no longer duplicates its own title (\"$old_heading\")" );
	}
}

echo "\n── v9.52.4: EVERY widget reads on the dark glass card ──\n";
// v9.52.2 fixed only Quick Actions, because that was the reported symptom —
// three opaque white slabs. The same light-theme palette was still sitting in
// the deploy-status and RSS widgets, hidden because grey-on-dark reads as DIM
// rather than obviously broken. Same bug, quieter.
$light_palette = array(
	'#1d2327' => 'near-black body text',
	'#646970' => 'mid-grey label',
	'#8c8f94' => 'light-grey note',
	'#c3c4c7' => 'light border',
	'#2271b1' => 'wp-admin blue link',
	'#dff4dc' => 'pastel success fill',
	'#fbe2e2' => 'pastel error fill',
);
foreach ( array_keys( $sn_widget_js ) as $file ) {
	$code = strip_js_comments( file_get_contents( __DIR__ . '/../assets/' . $file ) );
	$found = array();
	foreach ( $light_palette as $hex => $what ) {
		if ( stripos( $code, $hex ) !== false ) { $found[] = "$hex ($what)"; }
	}
	ok( empty( $found ), "$file carries no light-theme colours" . ( $found ? ' [' . implode( ', ', $found ) . ']' : '' ) );
}

echo "\n── v10.28.0: widgets inherit the desktop theme's typeface ──\n";
// desktop-mode 0.9.7 added DESKTOP THEMES: a theme sets --desktop-mode-font and
// the shell root applies `font-family: var(--desktop-mode-font, inherit)`
// (assets/css/desktop.css, verified at v0.9.8). Its own comment names the
// consumers: "dock labels, desktop icon labels, WIDGETS, the overview" — and
// the delivery mechanism is INHERITANCE. So any local font-family in a widget
// body silently overrides the user's chosen theme face. All eight SN widgets
// carried a hardcoded -apple-system stack, which blocked it across our entire
// widget surface.
//
// The `font:` SHORTHAND is the same bug wearing a different name: it RESETS
// font-family to the shorthand's own value, so `font:13px/1.2 -apple-system,…`
// blocks the theme exactly as `font-family:` does. `font:inherit` is the one
// safe form — it explicitly re-adopts the inherited face.
//
// This pins the PROPERTY (we declare no typeface), not a wording: font-size,
// line-height, font-weight and font-variant-numeric are all still fine, and
// none of them touch the family.
foreach ( array_keys( $sn_widget_js ) as $file ) {
	$code = strip_js_comments( file_get_contents( __DIR__ . '/../assets/' . $file ) );

	ok( stripos( $code, 'font-family' ) === false,
		"$file declares no font-family — the desktop theme's face inherits through" );

	// `font:` shorthand, excluding the longhands that merely start with "font-".
	preg_match_all( '/(?<![a-z-])font\s*:\s*([^;\'"]+)/i', $code, $m );
	$bad = array_values( array_filter( array_map( 'trim', $m[1] ), function ( $v ) {
		return 'inherit' !== strtolower( $v );
	} ) );
	ok( empty( $bad ),
		"$file uses no font: shorthand that resets the family" . ( $bad ? ' [' . implode( ', ', $bad ) . ']' : '' ) );
}

echo "\n── v9.52.2: Quick Actions' button reads on the dark glass card (now in SN Systems) ──\n";
// .desktop-mode-widgets__card is NOT theme-switchable: it is fixed dark glass
// — background rgba(20,20,22,.55) + backdrop-filter blur, color:#fff
// (assets/css/desktop.css). The card sets white text and every SN widget
// inherits it. desktop-mode's own --wpd-color-* tokens are a RED HERRING here:
// they are consumed by first-party widget CSS but DEFINED NOWHERE in v0.9.5
// (no :root rule, no setProperty), so var(--wpd-color-text, …) always resolves
// to its fallback — which is why widget-starter.css falls back to near-black
// while widget-jazz-quote.css falls back to near-white. Style against the card
// that actually exists: light-on-dark.
//
// v10.28.0: re-verified at v0.9.8, AFTER desktop themes shipped. The card
// background is still the literal rgba(20,20,22,0.55) — the one surface a
// theme cannot retint — so light-on-dark stays correct and these literals stay
// literals. See the PALETTE note in assets/desktop-mode-widget-health.js
// (Quick Actions folded into SN Systems, 2026-10-04) for why adopting the
// --wpd-* body palette here would REGRESS contrast under a light theme.
//
// #1603: OpenStation 1.1.5 declared the widget card's own on-dark token
// contract (--os-ui-color-surface/text/text-subtle/border/accent, its
// assets/css/variables.css), which answers the objection above for those five
// names; the widgets read them with today's literals as fallbacks, so the
// translucent-white pin below still holds (it sits inside the var() fallback).
// The green, amber and red status colours have no widget token and stay
// literal. tests/widget-card-tokens.php pins the port.
$aj = file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ); // SN Systems carries Clear DB overrides.
$aj_code = strip_js_comments( $aj );
ok( strpos( $aj_code, 'background:#fff' ) === false,
	'SN Systems\' button is not an opaque white block on the dark glass card' );
ok( strpos( $aj_code, 'color:#1d2327' ) === false,
	'SN Systems uses no near-black text (invisible on a dark card)' );
ok( strpos( $aj_code, '#dff4dc' ) === false && strpos( $aj_code, '#fbe2e2' ) === false,
	'SN Systems\' fallback toast is not a light pastel fill on dark glass' );
ok( preg_match( '/rgba\(\s*255\s*,\s*255\s*,\s*255/', $aj_code ) === 1,
	'SN Systems styles its button light-on-dark (translucent white), matching the card idiom' );
// 15.8.1: an action's result goes to the SHELL toast (wp.os.showToast, Stable),
// never into the card. The in-card strip grew the card by a row for 3.5s and
// shrank it back on every click; it remains only as the no-showToast fallback,
// and the shell call must be tried FIRST.
$aj_shell = strpos( $aj_code, "typeof os.showToast !== 'function'" );
$aj_strip = strpos( $aj_code, "querySelector( '.sn-dm-toast' )" );
ok( false !== $aj_shell && false !== $aj_strip && $aj_shell < $aj_strip,
	'SN Systems tries the shell toast before painting anything inside the card' );
ok( strpos( $aj_code, 'if ( shellToast( message ) ) { return; }' ) !== false,
	'a shell toast that painted ends the toast path; the card is untouched' );
// 15.8.2: every "Open … →" lands on the LEAF where its reading lives, not on
// the Dashboard tab. Uptime and Deploy keep the dashboard, which is their leaf.
$sn_pages_src = (string) file_get_contents( __DIR__ . '/../inc/desktop-mode-assets.php' );
foreach ( array( "'health'          => snt_desktop_admin_url( 'sn-monitoring', 'health' )", "'provenance'      => snt_desktop_admin_url( 'sn-tools', 'provenance' )", "'scheduled'       => snt_desktop_admin_url( 'sn-connections', 'scheduled-content' )" ) as $sn_page_line ) {
	ok( false !== strpos( $sn_pages_src, $sn_page_line ), 'the localized pages carry the leaf: ' . trim( explode( '=>', $sn_page_line )[0] ) );
}
foreach ( array(
	'desktop-mode-widget-health.js'  => 'data.pages.health',
	'desktop-mode-widget-anchors.js' => 'data.pages.provenance',
	'desktop-mode-widget-queue.js'   => 'pages.scheduled',
) as $sn_w => $sn_key ) {
	ok( false !== strpos( (string) file_get_contents( __DIR__ . '/../assets/' . $sn_w ), $sn_key ), "$sn_w links to its own leaf ($sn_key)" );
}
$sn_views_code = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-views.js' ) );
ok( false !== strpos( $sn_views_code, "text: lead + deltaText( pct, '%' ) + ' vs. prior 14 days'," ) && false === strpos( $sn_views_code, 'top_mover' ), 'SN Traffic\'s trend rides the one arrow-only formatter, and the top mover is not painted (render pins: tests/desktop-mode-widget-views-delta.php)' );
$sn_an_raw = (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' );
ok( false !== strpos( $sn_an_raw, "data.pages.machine_readers" ) && false !== strpos( $sn_an_raw, "[ 'Machine readers in S&N Analytics', readersUrl, rbox ]" ), 'SN Provenance links to the Machine readers view in S&N Analytics, inside the readers section (render pin in tests/desktop-status-resilience.cjs)' );
// Same rule for SN Anchors' Sweep now: the result is a shell toast, the card
// only refreshes; the in-card note is the fallback.
$an_code = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' ) );
$an_shell = strpos( $an_code, "typeof os.showToast === 'function'" );
$an_note  = strpos( $an_code, 'load( msg );' );
ok( false !== $an_shell && false !== $an_note && $an_shell < $an_note,
	'SN Anchors reports the sweep through the shell toast before falling back to the in-card note' );
ok( strpos( $aj_code, 'mouseenter' ) !== false || strpos( $aj_code, 'mouseover' ) !== false,
	'SN Systems\' button has a real hover state (the transition existed but nothing changed on hover)' );

echo "\n── Widget registration gate ──\n";
fire( 'admin_enqueue_scripts' );
$widgets = $GLOBALS['__dm_widgets'];

ok( isset( $widgets['sn-site-views'] ), 'W1: registers the sn-site-views widget' );
ok( isset( $widgets['sn-anchors'] ),    'W2: registers the sn-anchors widget' );
ok( isset( $widgets['sn-health'] ),     'W3: registers the sn-health widget' );
ok( count( $widgets ) === 6, 'all six widgets register (twelve folded to six, 2026-10-04: Traffic, Reading, Queue, Systems, Deploy Status, Provenance), got ' . count( $widgets ) );

ok( ( $widgets['sn-site-views']['label'] ?? '' ) === 'SN Traffic', 'W1 carries its label' );
ok( ( $widgets['sn-anchors']['label'] ?? '' ) === 'SN Provenance', 'W2 carries its label' );
ok( ( $widgets['sn-health']['label'] ?? '' ) === 'SN Systems',     'W3 carries its label' );

// desktop-mode's picker shows description + icon; a missing icon fails
// WIDGET_CHECKS on the client-side path and renders a generic tile here.
foreach ( array( 'sn-site-views', 'sn-anchors', 'sn-health' ) as $id ) {
	ok( ! empty( $widgets[ $id ]['description'] ?? '' ), "$id declares a picker description" );
	ok( ! empty( $widgets[ $id ]['icon'] ?? '' ),        "$id declares a dashicon" );
}

ok( ( $widgets['sn-site-views']['script'] ?? '' ) === 'sn-desktop-mode-widget-views', 'W1 names its script handle' );
ok( isset( $GLOBALS['__scripts']['sn-desktop-mode-widget-views'] ), 'W1 script handle is registered' );
ok( isset( $GLOBALS['__scripts']['sn-desktop-mode-widget-anchors'] ), 'W2 script handle is registered' );
ok( isset( $GLOBALS['__scripts']['sn-desktop-mode-widget-health'] ), 'W3 script handle is registered' );

$anc_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' ) );
ok( false !== strpos( $anc_js, "if ( sweeping ) { sweepBtn.setAttribute( 'aria-disabled', 'true' ); }" ) && false !== strpos( $anc_js, '|| sweeping ||' ), 'a repaint mid-sweep keeps Sweep busy, so a second click cannot start another sweep' );
ok( false !== strpos( $anc_js, "signal: readCtl ? readCtl.signal : undefined" ) && 1 === preg_match( '/return function teardown\(\) \{\s*torn = true;(.*?)\n\t\t\};/s', $anc_js, $anc_td ) && false !== strpos( $anc_td[1], 'if ( readCtl ) { readCtl.abort(); }' ), 'the reader request is aborted when superseded or when SN Provenance unmounts' );

$hl_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ) );
ok( false !== strpos( $hl_js, "mons.slice().sort( function( a, b ) { return ( 'alert' === b.level ) - ( 'alert' === a.level ); } )" ), 'down monitors are named before warnings, so the cap never hides an outage' );
$gr_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-groups.js' ) );
ok( false !== strpos( $gr_js, 'flex:none;max-width:100%;margin-left:auto;text-align:right;overflow-wrap:anywhere;' ), 'a group value wider than its row takes its own line and stays on the card' );
ok( false !== strpos( $hl_js, 'flagged.slice( 0, LIST_CAP )' ) && false !== strpos( $hl_js, 'skipped.slice( 0, LIST_CAP )' ) && false !== strpos( $hl_js, "more not up" ), 'SN Systems shows at most two of each growing list (checks, could-not-run, monitors not up) and counts the rest' );
ok( false !== strpos( $anc_js, 'recording.slice( 0, LIST_CAP )' ) && false !== strpos( $anc_js, 'pending.slice( 0, LIST_CAP )' ) && false !== strpos( $anc_js, "' more ' + what + ' in Provenance'" ), 'SN Provenance shows at most two notes minting and two pending, and counts the rest' );

echo "\n── 2026-10-04: Quick Actions' two buttons moved, one to each card that owns its subject ──\n";
$sys_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ) );
$dep_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget.js' ) );
ok( false !== strpos( $sys_js, "text:  'Clear DB overrides'," ) && false !== strpos( $sys_js, "window.sntAbilityRun( 'clear-template-overrides' )" ),
	'SN Systems carries Clear DB overrides, on the same ability Quick Actions called' );
ok( preg_match( "/btn\\.setAttribute\\( 'aria-busy', 'true' \\);\\s*confirmAction\\(.*?\\)\\.then\\( function\\( yes \\) \\{\\s*if \\( ! yes \\|\\| torn \\) \\{ btn\\.removeAttribute\\( 'aria-busy' \\); return; \\}/s", $sys_js ) === 1,
	'clearing overrides asks first and only a yes runs it; the button is aria-busy from before the dialog (a second click cannot open another) and a no releases it' );
ok( false !== strpos( $sys_js, "btn.removeAttribute( 'aria-busy' );" ), 'the busy state is cleared when the call settles, either way' );
ok( false !== strpos( $dep_js, "text:  'Check for updates'," ) && false !== strpos( $dep_js, "window.sntAbilityRun( 'get-deploy-status', { force_refresh: true } )" )
	&& false !== strpos( $dep_js, "btn.setAttribute( 'aria-busy', 'true' );" ) && false !== strpos( $dep_js, "btn.removeAttribute( 'aria-busy' );" ),
	'SN Deploy Status carries Check for updates (get-deploy-status with force_refresh, Quick Actions\' own call), aria-busy while it runs' );
ok( false !== strpos( $dep_js, 'if ( shellToast( message ) ) {' ) || false !== strpos( $dep_js, 'if ( ! shellToast( message ) )' ),
	'its result goes to the shell toast first, the in-card status line only as the fallback' );
ok( false !== strpos( $sys_js, "'All systems normal'" ) && false !== strpos( $sys_js, "headlineText( tally ) || 'All systems normal'" ),
	'SN Systems says "All systems normal" only when no source has anything to say (render pins: tests/desktop-status-resilience.cjs)' );

echo "\n── 2026-10-04: the owner's six restored figures, and nothing past them ──\n";
$six_an = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' ) );
ok( false !== strpos( $six_an, "listRow( 'Fetched the rights files directly', grouped( mr.ai_rights ) )" ) && strpos( $six_an, "'Declared AI-training reads'" ) < strpos( $six_an, "'Fetched the rights files directly'" ),
	'SN Provenance shows the AI-training reads that fetched the rights files directly, under the AI-training reads' );
ok( false === strpos( $six_an, 'mr.families' ) && false === strpos( $six_an, 'mr.purposes' ) && false === strpos( $six_an, 'ai_surfaces' ),
	'not restored: top families, purposes and the other AI-training surfaces stay on the Machine Readers leaf' );
$six_sys = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ) );
ok( false === strpos( $six_sys, "'Signal & Noise'" ) && false !== strpos( $six_sys, 'if ( orphans > 0 )' ) && false !== strpos( $six_sys, "if ( 'ok' === level ) { return; }" ),
	'not restored in SN Systems: per-monitor uptime rows, the Signal & Noise cron count and an always-shown Orphaned row' );
$six_au = (string) file_get_contents( __DIR__ . '/../inc/desktop-mode-audience.php' );
ok( false !== strpos( $six_au, "'value', 3 ), 'No views in this window.' )" ) && false !== strpos( $six_au, "'value', 4 ), 'No views in this window.' )" ) && false !== strpos( $six_au, "snt_desktop_audience_hn_rows( (array) ( \$hn['items'] ?? array() ), 1 )" ),
	'not restored in SN Traffic: countries stay 3, sources 4, one Hacker News story' );

echo "\n── 2026-10-04: three derived summary rows ──\n";
$tf_payload = array( 'families' => array( array( 'family' => 'unclassified-machine', 'hits' => 88 ) ), 'total' => 200 );
ok( array( 'family' => 'unclassified-machine', 'share' => 44, 'prior_share' => 41 ) === snt_desktop_machine_readers_top_family( $tf_payload, array( array( 'day' => '2026-09-01', 'family' => 'unclassified-machine', 'hits' => 41 ), array( 'day' => '2026-09-02', 'family' => 'GPTBot', 'hits' => 59 ), 'junk' ), 2 ),
	'the top crawler family\'s share of the window, and its share of the prior window' );
ok( null === snt_desktop_machine_readers_top_family( $tf_payload, null )['prior_share'] && null === snt_desktop_machine_readers_top_family( $tf_payload, array() )['prior_share'],
	'a prior window not read, or with no reads, gives no prior share (no change shown), never 0%' );
ok( null === snt_desktop_machine_readers_top_family( array( 'families' => array(), 'total' => 0 ), array() ) && null === snt_desktop_machine_readers_top_family( array( 'families' => array( array( 'family' => 'x', 'hits' => 0 ) ), 'total' => 0 ), null ),
	'no families or no reads: no row' );
$dv_views = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-views.js' ) );
$dv_an    = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' ) );
foreach ( array( 'views.js' => $dv_views, 'anchors.js' => $dv_an ) as $dv_name => $dv_js ) {
	ok( false !== strpos( $dv_js, "arrow.setAttribute( 'aria-hidden', 'true' );" ) && false !== strpos( $dv_js, "words.className = 'screen-reader-text';" ), "$dv_name says a change twice: the arrow hidden from assistive tech, the direction in words" );
}

ok( false !== strpos( $dv_views, "style: 'color:var(--os-ui-color-text-subtle, rgba(255,255,255,.55));min-width:0;overflow-wrap:break-word;'" ) && false !== strpos( $dv_views, "style: 'font-variant-numeric:tabular-nums;font-weight:600;flex:0 0 auto;max-width:100%;margin-left:auto;text-align:right;' + ( valueStyle || '' )" ) && false !== strpos( $dv_views, 'display:flex;flex-wrap:wrap;' ),
	'SN Traffic\'s rows: a label breaks only an over-long word (never "Searc / h"), and a value too wide for the row takes its own line, right-aligned' );

echo "\n── The gate: no desktop-mode, no registration ──\n";
// Re-running the hook with the registry fn absent must be a no-op. We can't
// un-define a function, so assert the guard is present in the source instead.
//
// v10.43.0: the raw function_exists('desktop_mode_register_widget') check
// was replaced by snt_os_register_widget_available() (inc/openstation-compat.php),
// which checks BOTH the pre-rename and post-#475 function names — a
// structurally-forced pin update, not a behavior change (the OLD-name path
// is still the exact same function_exists() check, just inside the helper).
$src = dm_integration_src();
ok( strpos( $src, 'snt_os_register_widget_available()' ) !== false, 'widget block is gated on widget-registration availability (either naming family)' );

echo "\n── Localized \$shared ──\n";
$shared = $GLOBALS['__localized']['snDesktopData'] ?? array();
ok( ! empty( $shared['pages']['analytics'] ?? '' ), 'pages map gains an analytics deep-link' );
ok( array_key_exists( 'healthSummary', $shared ), 'shared carries healthSummary' );
// v9.53.0: uptimeSummary is REMOVED. Pulse was its only consumer; SN Uptime
// fetches live via the ability. Keeping it would have run a Better Stack API
// call on every wp-admin page load for a payload nothing reads.
ok( ! array_key_exists( 'uptimeSummary', $shared ), 'uptimeSummary is gone — no consumer since Pulse retired' );
// Cheap-data-only rule: the views SERIES must never be localized (it would
// run two aggregate SQL queries on EVERY admin page load, for a widget that
// may not even be mounted). It goes over REST, fetch-on-render.
ok( ! isset( $shared['siteViews'] ) && ! isset( $shared['views'] ), 'views series is NOT localized (REST fetch-on-render only)' );

echo "\n── The localize gate: operational data is owner-only ──\n";
// admin_enqueue_scripts fires on EVERY admin screen, for any role. All but the
// links and the REST namespace is owner data: another role gets the key with
// null in it.
$GLOBALS['__owner_reads'] = array();
if ( ! function_exists( 'snt_deploy_status_for' ) ) { function snt_deploy_status_for( $package ) { $GLOBALS['__owner_reads'][] = $package; return array( 'current' => '1.0.0', 'state' => 'ok' ); } }
if ( ! function_exists( 'snt_cron_summary_for_localize' ) ) { function snt_cron_summary_for_localize() { $GLOBALS['__owner_reads'][] = 'cron'; return array( 'total' => 9 ); } }
if ( ! function_exists( 'snt_insights_summary_for_localize' ) ) { function snt_insights_summary_for_localize() { $GLOBALS['__owner_reads'][] = 'insights'; return array( 'active_count' => 2 ); } }
$GLOBALS['__uptime_configured'] = true;
$GLOBALS['__uptime_snapshot']   = uptime_snapshot( array( array( 'name' => 'api', 'status' => 'down', 'level' => 'alert' ) ) );
$GLOBALS['__health_scan']       = fixture_scan( array( 'broken_links' => 3 ) );

$GLOBALS['__cap'] = false; // a non-admin admin-screen visitor
$GLOBALS['__localized'] = array();
fire( 'admin_enqueue_scripts' );
$non_admin = $GLOBALS['__localized']['snDesktopData'] ?? array();
foreach ( array( 'theme', 'plugin', 'cronSummary', 'insightsSummary', 'healthSummary', 'statusExtra', 'alertNotice' ) as $key ) {
	ok( array_key_exists( $key, $non_admin ) && null === $non_admin[ $key ], "$key is null for a user without manage_options" );
}
ok( array() === $GLOBALS['__owner_reads'], 'and none of them is read for that user' );
ok( ! empty( $non_admin['pages']['dashboard'] ) && 'signal-noise/v1' === ( $non_admin['restNamespace'] ?? '' ), 'the links and the namespace are there for every role' );

$GLOBALS['__cap'] = true; // the owner
$GLOBALS['__localized'] = array();
fire( 'admin_enqueue_scripts' );
$owner = $GLOBALS['__localized']['snDesktopData'] ?? array();
foreach ( array( 'theme', 'plugin', 'cronSummary', 'insightsSummary', 'healthSummary' ) as $key ) {
	ok( is_array( $owner[ $key ] ?? null ), "the owner DOES receive $key" );
}
$palette = (string) file_get_contents( __DIR__ . '/../assets/desktop-mode.js' );
ok( 1 === preg_match( '/if \( summary\.total !== undefined \) \{\s+toast\(\s+\'Cron: /', $palette ), 'the cron command states its counts only when they were read' );

// Reset to the absent-source baseline for the degradation checks below.
$GLOBALS['__uptime_configured'] = false;
$GLOBALS['__uptime_snapshot']   = null;
$GLOBALS['__health_scan']       = null;
$GLOBALS['__localized'] = array();
fire( 'admin_enqueue_scripts' );
$shared = $GLOBALS['__localized']['snDesktopData'] ?? array();

echo "\n── Graceful degradation of the summaries ──\n";
// array_key_exists FIRST, deliberately: a bare `$shared['uptimeSummary'] === null`
// also passes when the key was never set at all (undefined index → null + a
// warning), i.e. it would go green against an unimplemented feature. Assert the
// key is PRESENT and null — "explicitly nothing", not "absent".
ok( array_key_exists( 'healthSummary', $shared ) && $shared['healthSummary'] === null,
	'healthSummary is present-and-null when no scan has run' );

echo "\n── Summary helper shapes ──\n";
ok( function_exists( 'snt_health_summary_for_localize' ), 'snt_health_summary_for_localize() exists' );
ok( ! function_exists( 'snt_uptime_summary_for_localize' ), 'snt_uptime_summary_for_localize() is gone with its only consumer' );

// A scan with one real fault (broken_links=3) among four checks.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'  => 0,
	'broken_links' => 3,
	'stale_posts'  => 0,
	'color_drift'  => 0,
), 1752660000 );
$h = snt_health_summary_for_localize();
ok( is_array( $h ), 'health summary returns an array once a scan exists' );
ok( ( $h['total'] ?? 0 ) === 4,  'health summary counts total checks' );
ok( ( $h['passed'] ?? 0 ) === 3, 'health summary counts passed = checks with zero findings' );
ok( ( $h['all_passed'] ?? true ) === false, 'health summary flags the failing check' );
ok( ( $h['scanned_at'] ?? null ) === 1752660000, 'health summary carries scanned_at as the INT timestamp it really is' );

// ── v11.13.2: the widget counts the HEALTH surface, exactly like the tab ──
//
// It read the whole envelope, so after v11.13.0 moved measurements to Integrity
// and worklists to the scan door it still reported "17/19 · 18 advisories" and
// listed Public ledger CI as a fault — a widget disagreeing with the tab it
// links to, which is worse than either number alone because the reader cannot
// tell which is stale.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'        => 0,   // health  — passes
	'broken_links'       => 3,   // health  — a real defect
	'ledger_ci'          => 1,   // INTEGRITY — a trust check, not a content defect
	'link_opportunities' => 18,  // WORKLIST  — an opportunity, never a fault
	'ml_cousins'         => 4,   // WORKLIST
), 1752660000 );
$hs = snt_health_summary_for_localize();
ok( ( $hs['total'] ?? 0 ) === 2, 'widget total counts ONLY the health surface (2), not all five checks' );
ok( ( $hs['passed'] ?? 0 ) === 1, 'widget passed counts only health-surface passes' );
$flagged_keys = array_map( static function ( $f ) { return $f['key'] ?? ''; }, (array) ( $hs['flagged'] ?? array() ) );
ok( in_array( 'broken_links', $flagged_keys, true ), 'a real defect still shows in the widget' );
ok( ! in_array( 'ledger_ci', $flagged_keys, true ), 'ledger_ci does NOT show as a fault — it is an Integrity trust check now' );
ok( ! in_array( 'link_opportunities', $flagged_keys, true ), 'a worklist never shows as a fault' );

// Same scan, same numbers, both surfaces: the widget and the tab must agree.
$tab_passed = count( sn_health_passing_checks( array( 'checks' => sn_health_checks_for_surface( $GLOBALS['__health_scan'], 'health' ) ) ) );
ok( ( $hs['passed'] ?? -1 ) === $tab_passed, 'widget and tab derive the SAME passed count from the same scan' );

// Restore the four-check fixture the assertions below were written against —
// this block borrowed the global and must hand it back unchanged.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'  => 0,
	'broken_links' => 3,
	'stale_posts'  => 0,
	'color_drift'  => 0,
), 1752660000 );

// ═══ v10.83.0: report-only checks are neither passes nor denominator ═══
// `total - flagged` counted a report-only check as a pass. This card is a
// one-line glance with no room to name the gap, so report-only leaves BOTH
// numerator and denominator — a green dot beside "3/4" would read as a silent
// failure. The Health tab keeps the full denominator and names the gap in its
// meta line instead; both agree on the number that matters, and neither counts
// a report as a pass.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'     => 0,
	'broken_links'    => 3,
	'contrast_tokens' => 0,
), 1752660000 );
$GLOBALS['__health_scan']['checks']['contrast_tokens']['report'] = array(
	'coverage' => 'Arithmetic tier only.',
	'pairs'    => array( array( 'pair' => 'a / b', 'ratio' => 2.1 ) ),
);
$rep = snt_health_summary_for_localize();
ok( ( $rep['passed'] ?? -1 ) === 1, 'report-only: passed counts ONLY the real pass (1), not the report' );
ok( ( $rep['total'] ?? -1 ) === 2, 'report-only: the report leaves the denominator too (2, not 3)' );
// v11.13.2: contrast_tokens is a MEASUREMENT and lives on Integrity, so it is
// not on the health surface this widget counts — report_only is 0 here. The KEY
// must still be present and zero, never absent: never-measured and measured-zero
// are different answers, and a card that cannot tell them apart is the bug this
// payload field exists to prevent.
ok( array_key_exists( 'report_only', (array) $rep ), 'report-only: the payload still CARRIES the key (present-and-zero, not absent)' );
ok( ( $rep['report_only'] ?? -1 ) === 0, 'report-only: zero on the health surface — measurements moved to Integrity' );
ok( ( $rep['all_passed'] ?? true ) === false, 'report-only: a real fault still fails the summary' );

// And on a clean site the ratio must be FULL — the green dot and the numbers
// have to agree, which is the whole reason the denominator moved.
$GLOBALS['__health_scan'] = fixture_scan( array( 'missing_alt' => 0, 'contrast_tokens' => 0 ), 1752660000 );
$GLOBALS['__health_scan']['checks']['contrast_tokens']['report'] = array( 'coverage' => 'Arithmetic tier only.' );
$rep_clean = snt_health_summary_for_localize();
ok( ( $rep_clean['passed'] ?? -1 ) === 1 && ( $rep_clean['total'] ?? -1 ) === 1, 'report-only: a clean site reads 1/1, never 1/2 beside a green dot' );
ok( ( $rep_clean['all_passed'] ?? false ) === true, 'report-only: a report alone never blocks all_passed' );

// THE REGRESSION THAT MATTERS: a 100%-clean site must read as all-passed.
// The pre-review code derived `passed` from a non-existent $check['passed']
// key, so a spotless scan rendered a permanent amber "0/11 passed".
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'  => 0,
	'broken_links' => 0,
	'stale_posts'  => 0,
) );
$clean = snt_health_summary_for_localize();
ok( ( $clean['passed'] ?? -1 ) === 3, 'a spotless scan reports every check passed (not 0)' );
ok( ( $clean['all_passed'] ?? false ) === true, 'a spotless scan is all_passed' );

// Advisory-tier checks carry findings by nature and must NOT read as failures —
// mirrors sn_health_flagged_checks(). v11.13.2: external_links is no longer one
// of them (link rot is a defect), so the fixture uses the two that remain, both
// of which now live off the health surface entirely.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'           => 0,
	'link_opportunities'    => 7,
	'stale_posts_evergreen' => 4,
) );
$adv = snt_health_summary_for_localize();
ok( ( $adv['all_passed'] ?? false ) === true, 'advisory findings alone do not fail the health summary' );

// Link rot alone still leaves the site all-clear: advisory, never alarming.
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'        => 0,
	'external_links'     => 42,
	'link_opportunities' => 7,
) );
$rot = snt_health_summary_for_localize();
ok( ( $rot['all_passed'] ?? false ) === true, 'link rot alone does NOT fail the summary — it can never reach zero, so it is a queue' );

$GLOBALS['__health_scan'] = null;
ok( snt_health_summary_for_localize() === null, 'health summary is null with no scan (never a fake pass)' );

// v9.53.0: the snt_uptime_summary_for_localize() block is gone with the function.
// It existed to feed SN Pulse's uptime row; Pulse is retired and SN Uptime reads
// the signal-noise/uptime-status ability live instead (inc/uptime-status.php owns
// that contract and tests/uptime-status.php covers it). The v9.52.0 regression it
// guarded — iterating the {fetched_at, rows} snapshot instead of ['rows'], so every
// monitor defaulted to 'ok' and the tile showed GREEN THROUGH A REAL OUTAGE — is
// now structurally impossible here: nothing in this file reads uptime rows.

echo "\n── site-views REST endpoint ──\n";
fire( 'rest_api_init' );
$route = $GLOBALS['__routes']['signal-noise/v1/desktop/site-views'] ?? null;
ok( is_array( $route ), 'GET signal-noise/v1/desktop/site-views is registered' );
ok( ( $route['methods'] ?? '' ) === 'GET', 'site-views route is GET' );
ok( is_callable( $route['permission_callback'] ?? null ), 'site-views route has a permission callback' );

$GLOBALS['__cap'] = false;
ok( call_user_func( $route['permission_callback'] ) === false, 'permission callback denies without manage_options' );
$GLOBALS['__cap'] = true;
ok( call_user_func( $route['permission_callback'] ) === true, 'permission callback allows manage_options' );

echo "\n── site-views payload shape ──\n";
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$GLOBALS['__series'] = array(
	array( 'day' => '2026-07-15', 'views' => 10, 'visits' => 8 ),
	array( 'day' => '2026-07-16', 'views' => 30, 'visits' => 20 ),
);
$GLOBALS['__totals'] = array( '*' => array( 'views' => 40, 'visits' => 28, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$res  = call_user_func( $route['callback'] );
$body = $res instanceof WP_REST_Response ? $res->get_data() : $res;
ok( is_array( $body['days'] ?? null ), 'payload carries a days array' );
ok( count( $body['days'] ) === 2, 'payload days mirror the series' );
ok( ( $body['days'][0]['date'] ?? '' ) === '2026-07-15', 'each day carries a date key' );
ok( ( $body['days'][0]['views'] ?? null ) === 10, 'each day carries an int views key' );
ok( ( $body['total'] ?? null ) === 40, 'payload total comes from range totals' );
ok( array_key_exists( 'delta_pct', $body ), 'payload carries delta_pct' );

echo "\n── v9.53.0: Site Views enrichment ──\n";
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
// 60 days of NOISY history. Two reasons this shape matters:
//   1. The stub ignores $from/$to and returns this global for any range, so a
//      14-day seed capped the 60-day FIT at 14 — below MIN_POINTS (21) — and
//      the forecast success path below never executed. Review caught that: the
//      is_array() assertions were dead code passing vacuously.
//   2. Perfectly linear data yields sigma=0 and a DEGENERATE interval
//      (low==high), which would let a broken interval look fine. Noise gives a
//      real band.
$GLOBALS['__series'] = array();
$noise = array( 12,19,9,22,15,31,8,17,25,11,28,14,20,9,33,16,21,13,27,10,24,18,30,12,26,15,22,19,29,17,
                14,23,11,26,18,9,31,20,13,28,16,22,10,25,19,30,12,27,15,21,17,24,13,29,11,26,20,14,23,18 );
foreach ( $noise as $i => $v ) {
	$GLOBALS['__series'][] = array( 'day' => gmdate( 'Y-m-d', strtotime( '2026-07-16 -' . ( 59 - $i ) . ' days' ) ), 'views' => $v, 'visits' => (int) round( $v * 0.6 ) );
}
$GLOBALS['__totals']  = array( '*' => array( 'views' => 189, 'visits' => 98, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$GLOBALS['__classes'] = array(
	array( 'day' => '2026-07-13', 'total' => 100, 'bot' => 25, 'bot_pct' => 25 ),
	array( 'day' => '2026-07-14', 'total' => 100, 'bot' => 35, 'bot_pct' => 35 ),
);
// Four rows so the top_paths cap-at-3 assertion has something to cut.
// Shape is the REAL sn_analytics_top_paths() row (inc/analytics-read.php):
// path / views / visits / scroll_avg / time_avg — the payload only surfaces
// path + views, same as the existing top_path compat key.
$GLOBALS['__top']     = array(
	array( 'path' => '/notes/provenance', 'views' => 42, 'visits' => 30, 'scroll_avg' => 0.7, 'time_avg' => 90.0 ),
	array( 'path' => '/notes/signal',     'views' => 18, 'visits' => 14, 'scroll_avg' => 0.6, 'time_avg' => 70.0 ),
	array( 'path' => '/',                 'views' => 11, 'visits' => 9,  'scroll_avg' => 0.5, 'time_avg' => 40.0 ),
	array( 'path' => '/about',            'views' => 3,  'visits' => 2,  'scroll_avg' => 0.4, 'time_avg' => 20.0 ),
);
// Four rows, views DESC — so the cap-at-3 assertion has something to cut, and
// '(direct)' carries an empty hosts[] because it aggregates and is never drillable.
$GLOBALS['__sources'] = array(
	array( 'value' => '(direct)',    'views' => 50, 'visits' => 40, 'hosts' => array() ),
	array( 'value' => 'Google',      'views' => 18, 'visits' => 13, 'hosts' => array( 'google.com' ) ),
	array( 'value' => 'Hacker News', 'views' => 9,  'visits' => 7,  'hosts' => array( 'news.ycombinator.com' ) ),
	array( 'value' => 'Bing',        'views' => 2,  'visits' => 1,  'hosts' => array( 'bing.com' ) ),
);
$res  = call_user_func( $route['callback'] );
$body = $res instanceof WP_REST_Response ? $res->get_data() : $res;

ok( ( $body['visits'] ?? null ) === 98, 'payload carries visits alongside views' );
// 2026-10-10: the card never painted these (owner's pick, 2026-10-04), so the payload stops computing them.
foreach ( array( 'bot_pct', 'top_mover', 'top_sources' ) as $gone ) {
	ok( ! array_key_exists( $gone, $body ), "payload no longer carries $gone (never painted, nothing else read it)" );
}
ok( is_int( $body['generated_at'] ?? null ) && $body['generated_at'] > 0, 'payload carries generated_at, the read time the card\'s "Read at" foot says' );
ok( ( $body['top_path']['path'] ?? '' ) === '/notes/provenance', 'payload carries the top path' );
ok( ( $body['top_path']['views'] ?? null ) === 42, 'the top path carries its view count' );

echo "\n── top_paths is additive (top_path stays the first row, for cached-payload compat) ──\n";
$top_paths = is_array( $body['top_paths'] ?? null ) ? $body['top_paths'] : array();
ok( is_array( $body['top_paths'] ?? null ), 'payload carries top_paths beside the existing top_path' );
ok( count( $top_paths ) === 3, 'top_paths is capped at 3 — a tile is a glance' );
ok( ( $top_paths[0]['path'] ?? '' ) === '/notes/provenance' && ( $top_paths[0]['views'] ?? null ) === 42,
	'top_paths[0] is the same row top_path already carried — the compat key is unchanged, not recomputed' );
ok( ( $top_paths[1]['path'] ?? '' ) === '/notes/signal' && ( $top_paths[1]['views'] ?? null ) === 18,
	'top_paths[1] is the second path by views' );
ok( ( $top_paths[2]['path'] ?? '' ) === '/' && ( $top_paths[2]['views'] ?? null ) === 11,
	'top_paths[2] is the third path by views — /about (4th) is cut' );
ok( isset( $top_paths[0] ) && array( 'path', 'views' ) === array_keys( $top_paths[0] ),
	'top_paths rows are { path, views } — visits/scroll/time stay on the accessor, not this glance' );
ok( ( $body['top_path']['path'] ?? '' ) === ( $top_paths[0]['path'] ?? null )
	&& ( $body['top_path']['views'] ?? null ) === ( $top_paths[0]['views'] ?? null ),
	'top_path remains byte-identical to the first top_paths row' );

echo "\n── v9.53.0: the forecast, and its honesty gates ──\n";
// sn_analytics_forecast_of() already encodes the discipline: below
// SN_ANALYTICS_FORECAST_MIN_POINTS → null, zero median level → null, and
// `confidence` comes from the backtest's MEASURED coverage — not a vibe. The
// widget's job is to not undo that: ship the interval WITH the number, or ship
// nothing. A bare point forecast is the dishonest version.
ok( array_key_exists( 'forecast', $body ), 'payload carries a forecast key' );
if ( is_array( $body['forecast'] ) ) {
	ok( isset( $body['forecast']['value'] ), 'forecast carries a point value' );
	ok( isset( $body['forecast']['interval']['low'], $body['forecast']['interval']['high'] ),
		'forecast ALWAYS carries its interval — a bare point forecast is the dishonest version' );
	ok( in_array( $body['forecast']['confidence'] ?? '', array( 'high', 'medium', 'low' ), true ),
		'forecast carries measured-backtest confidence' );
	ok( ( $body['forecast']['interval']['low'] ?? 1 ) <= ( $body['forecast']['value'] ?? 0 )
		&& ( $body['forecast']['value'] ?? 0 ) <= ( $body['forecast']['interval']['high'] ?? -1 ),
		'the point sits inside its own interval' );
} else {
	ok( $body['forecast'] === null, 'forecast is null when it cannot be produced honestly' );
}

// Too little history → the engine returns null → the payload says null, and the
// widget must render NOTHING rather than invent a number.
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$GLOBALS['__series'] = array( array( 'day' => '2026-07-15', 'views' => 10, 'visits' => 5 ) );
$res2  = call_user_func( $route['callback'] );
$body2 = $res2 instanceof WP_REST_Response ? $res2->get_data() : $res2;
ok( array_key_exists( 'forecast', $body2 ) && $body2['forecast'] === null,
	'one day of history yields NO forecast (present-and-null) — never a fabricated number' );

echo "\n── v11.11.4: glance rows — today / engaged (additive) ──\n";
// Restore the 60-day noisy series + the enrichment fixtures so the old keys
// stay byte-identical to the block above while the new optional keys appear.
$GLOBALS['__series'] = array();
foreach ( $noise as $i => $v ) {
	$GLOBALS['__series'][] = array( 'day' => gmdate( 'Y-m-d', strtotime( '2026-07-16 -' . ( 59 - $i ) . ' days' ) ), 'views' => $v, 'visits' => (int) round( $v * 0.6 ) );
}
$GLOBALS['__totals']  = array( '*' => array( 'views' => 189, 'visits' => 98, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$GLOBALS['__classes'] = array(
	array( 'day' => '2026-07-13', 'total' => 100, 'bot' => 25, 'bot_pct' => 25 ),
	array( 'day' => '2026-07-14', 'total' => 100, 'bot' => 35, 'bot_pct' => 35 ),
);
$GLOBALS['__top']     = array(
	array( 'path' => '/notes/provenance', 'views' => 42, 'visits' => 30, 'scroll_avg' => 0.7, 'time_avg' => 90.0 ),
	array( 'path' => '/notes/signal',     'views' => 18, 'visits' => 14, 'scroll_avg' => 0.6, 'time_avg' => 70.0 ),
	array( 'path' => '/',                 'views' => 11, 'visits' => 9,  'scroll_avg' => 0.5, 'time_avg' => 40.0 ),
	array( 'path' => '/about',            'views' => 3,  'visits' => 2,  'scroll_avg' => 0.4, 'time_avg' => 20.0 ),
);
$GLOBALS['__sources'] = array(
	array( 'value' => '(direct)',    'views' => 50, 'visits' => 40, 'hosts' => array() ),
	array( 'value' => 'Google',      'views' => 18, 'visits' => 13, 'hosts' => array( 'google.com' ) ),
	array( 'value' => 'Hacker News', 'views' => 9,  'visits' => 7,  'hosts' => array( 'news.ycombinator.com' ) ),
	array( 'value' => 'Bing',        'views' => 2,  'visits' => 1,  'hosts' => array( 'bing.com' ) ),
);
$GLOBALS['__engaged']       = 48;
$GLOBALS['__engaged_delta'] = array( 'current' => 48, 'previous' => 44, 'pct' => 9, 'dir' => 'up' );
$GLOBALS['__engaged_calls'] = array();
// Real sn_analytics_movers shape: sorted by |delta| desc, limit applied by
// the producer — the payload asks for limit 1 and trusts row 0.
$GLOBALS['__movers']        = array(
	array( 'path' => '/notes/two-kinds-of-provenance', 'views' => 31, 'delta' => 12 ),
);
$GLOBALS['__movers_calls'] = array();
$GLOBALS['__series_calls'] = 0;
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$res  = call_user_func( $route['callback'] );
$body = $res instanceof WP_REST_Response ? $res->get_data() : $res;

// Additive compat: every pre-v11.11.4 key keeps its value. New keys sit beside.
ok( ( $body['visits'] ?? null ) === 98, 'compat: visits is byte-unchanged' );
ok( ( $body['top_path']['path'] ?? '' ) === '/notes/provenance' && ( $body['top_path']['views'] ?? null ) === 42,
	'compat: top_path is byte-unchanged' );
ok( is_array( $body['top_paths'] ?? null ) && count( $body['top_paths'] ) === 3
	&& ( $body['top_paths'][0]['path'] ?? '' ) === '/notes/provenance',
	'compat: top_paths is byte-unchanged' );
ok( array_key_exists( 'forecast', $body ), 'compat: forecast key still present' );
ok( ( $body['total'] ?? null ) === 189, 'compat: total is byte-unchanged' );

// today — extracted from the already-fetched 60-day series (last row is 2026-07-16).
$today_row = null;
foreach ( $GLOBALS['__series'] as $row ) {
	if ( ( $row['day'] ?? '' ) === '2026-07-16' ) {
		$today_row = $row;
		break;
	}
}
ok( is_array( $today_row ) && array_key_exists( 'views', $today_row ), 'fixture: the 60-day series includes today' );
ok( array_key_exists( 'today', $body ) && $body['today'] === (int) $today_row['views'],
	'today is the views from the already-fetched series row for today (got ' . ( $body['today'] ?? 'absent' ) . ')' );
ok( $GLOBALS['__series_calls'] === 1,
	'today is extracted from the fit series — daily_series called once, not re-queried (got ' . (int) $GLOBALS['__series_calls'] . ')' );

// engaged — real delta shape reduced to a glance { rate, pts, dir }.
ok( is_array( $body['engaged'] ?? null ), 'payload carries engaged when the rate is a measured int' );
ok( ( $body['engaged']['rate'] ?? null ) === 48, 'engaged.rate is the engaged_rate() int (0–100)' );
ok( ( $body['engaged']['pts'] ?? null ) === 4, 'engaged.pts is current−previous (48−44), percentage POINTS not relative pct' );
ok( ( $body['engaged']['dir'] ?? '' ) === 'up', 'engaged.dir is the delta dir' );
ok( isset( $GLOBALS['__engaged_calls'][0] ) && array( '2026-07-03', '2026-07-16', 'human' ) === $GLOBALS['__engaged_calls'][0],
	'engaged uses the display window + 3-arg convention (null cwin = adjacent prior)' );
ok( array_key_exists( '__engaged_delta_cwin', $GLOBALS ) && null === $GLOBALS['__engaged_delta_cwin'],
	'engaged_rate_delta is called with null $cwin — the glance/widget convention, not an explicit compare window' );

// 2026-10-10: the top mover is no longer asked for (never painted).
ok( ! array_key_exists( 'top_mover', $body ) && array() === $GLOBALS['__movers_calls'], 'the payload no longer reads the path movers: no top_mover, no call' );

echo "\n── v11.11.4: null/empty producers omit the key — never a fabricated 0 ──\n";
$GLOBALS['__engaged']       = null;
$GLOBALS['__engaged_delta'] = array( 'current' => null, 'previous' => null, 'pct' => null, 'dir' => 'flat' );
$GLOBALS['__movers']        = array();
$GLOBALS['__series']        = array( array( 'day' => '2026-07-15', 'views' => 10, 'visits' => 5 ) );
$GLOBALS['__series_calls']  = 0;
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$res3  = call_user_func( $route['callback'] );
$body3 = $res3 instanceof WP_REST_Response ? $res3->get_data() : $res3;
ok( ! array_key_exists( 'today', $body3 ),
	'no today row in the series → today key omitted, never a fabricated 0' );
ok( ! array_key_exists( 'engaged', $body3 ),
	'null engaged_rate → engaged key omitted (0 and null are different answers)' );

// A measured 0 is an answer and must survive.
$GLOBALS['__series']        = array( array( 'day' => '2026-07-16', 'views' => 0, 'visits' => 0 ) );
$GLOBALS['__engaged']       = 0;
$GLOBALS['__engaged_delta'] = array( 'current' => 0, 'previous' => 5, 'pct' => -100, 'dir' => 'down' );
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$res4  = call_user_func( $route['callback'] );
$body4 = $res4 instanceof WP_REST_Response ? $res4->get_data() : $res4;
ok( array_key_exists( 'today', $body4 ) && 0 === $body4['today'],
	'measured 0 views today is present — 0 and null are different answers' );
ok( array_key_exists( 'engaged', $body4 ) && 0 === ( $body4['engaged']['rate'] ?? null ),
	'measured 0% engaged is present — not omitted as if unmeasured' );
ok( ( $body4['engaged']['pts'] ?? null ) === -5 && ( $body4['engaged']['dir'] ?? '' ) === 'down',
	'engaged pts/dir still compute when the rate is a measured 0' );

echo "\n── v9.53.0: Health enrichment — which checks actually failed ──\n";
$GLOBALS['__health_scan'] = fixture_scan( array(
	'missing_alt'        => 0,
	'broken_links'       => 3,
	'stale_posts'        => 7,
	'color_drift'        => 0,
	'external_links'     => 42, // advisory — must NOT read as a failure
	'link_opportunities' => 5,  // advisory
) );
$h = snt_health_summary_for_localize();
ok( is_array( $h['flagged'] ?? null ), 'health summary carries the flagged checks' );
ok( count( $h['flagged'] ) === 2, 'only the two real faults are flagged (advisories excluded), got ' . count( (array) ( $h['flagged'] ?? array() ) ) );
ok( ( $h['flagged'][0]['count'] ?? 0 ) === 7, 'flagged checks are ranked by count, worst first' );
ok( ( $h['flagged'][0]['label'] ?? '' ) !== '', 'each flagged check carries a human label — "what is wrong", not just a key' );
ok( ( $h['findings_total'] ?? null ) === 10, 'findings_total sums the fault-tier findings (3 + 7)' );
// external_links keeps its ADVISORY TIER — link rot can never reach zero, so it
// is a queue, not a defect. What moved is only its render SURFACE: it and
// link_opportunities are both worklists now, so this widget (which counts the
// health surface, like the tab it links to) sees neither. advisory_total is 0
// here not because the tier vanished but because none of it is on this surface.
ok( ( $h['advisory_total'] ?? null ) === 0, 'the widget reports 0 advisories — the health surface carries none (the tier still exists elsewhere)' );
ok( in_array( 'external_links', sn_health_advisory_checks(), true ), 'and external_links is still advisory globally — the tier is unchanged, only the surface moved' );
ok( ( $h['all_passed'] ?? true ) === false, 'a scan with faults is not all_passed' );

echo "\n── site-views fail-soft (the REAL failure mode: empty rollup, not AE) ──\n";
// inc/analytics-read.php reads the durable wp_sn_analytics_daily table via
// $wpdb — there is no Analytics Engine call on this path and thus no AE
// exception to catch. The real degenerate case is an empty/missing rollup:
// a fresh install, a table not yet created, or a window with no traffic.
delete_transient( 'sn_desktop_site_views_' . substr( current_time( 'mysql' ), 0, 10 ) . '_' . SNT_VERSION );
$GLOBALS['__series'] = array();
$GLOBALS['__totals'] = array( '*' => array( 'views' => 0, 'visits' => 0, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$res  = call_user_func( $route['callback'] );
$body = $res instanceof WP_REST_Response ? $res->get_data() : $res;
ok( ( $body['days'] ?? null ) === array(), 'empty rollup yields an empty days array, not a warning' );
ok( ( $body['total'] ?? null ) === 0, 'empty rollup totals 0' );
// NOT `$body['delta_pct'] ?? 'x'` — `??` treats an existing null as absent, so
// that form can never observe the null it means to assert. Key-exists + identity.
ok( array_key_exists( 'delta_pct', $body ) && $body['delta_pct'] === null,
	'delta_pct is present-and-null when there is no prior window to compare' );

echo "\n── delta_pct maths ──\n";
ok( function_exists( 'snt_desktop_delta_pct' ), 'snt_desktop_delta_pct() exists' );
ok( snt_desktop_delta_pct( 150, 100 ) === 50.0,  '+50% when this window is 1.5x prior' );
ok( snt_desktop_delta_pct( 50, 100 ) === -50.0,  '-50% when this window is half prior' );
ok( snt_desktop_delta_pct( 100, 100 ) === 0.0,   '0% when flat' );
ok( snt_desktop_delta_pct( 10, 0 ) === null,     'null (not INF) when prior window is zero — no divide-by-zero' );
ok( snt_desktop_delta_pct( 0, 0 ) === null,      'null when both windows are zero' );

echo "\n── v9.52.5: the AI Copilot tool-schema normalizer ──\n";
// THE BUG (owner-reported, live): clicking Ask AI returned
//   Bad Request (400) - tools.12.custom.input_schema.type: Input should be 'object'
// …and the Copilot was dead — not degraded, DEAD, because one malformed tool
// fails the whole request.
//
// Cause: desktop-mode 0.9.4 made the Copilot's tools WordPress Abilities and
// offers EVERY read-only ability on the site automatically, with no opt-in. Its
// converter (includes/ai-copilot/search.php) passes the ability's input_schema
// through RAW as the tool's `parameters`. Our abilities then declared a
// ['object','null'] union — that's their GET/null run-path — and Anthropic
// requires input_schema.type to be the literal string "object". desktop-mode's
// own abilities all use plain 'object', so their Copilot never trips on this;
// only a third-party union-typed ability breaks it, and it takes the whole
// request down.
//
// The schemas are NOT wrong and are not changed: MCP and REST rely on that null
// run-path. The missing piece was the BOUNDARY. We already own the fix —
// sn_mcp_normalize_schema() (inc/mcp/mcp-tools.php), whose own comment predicted
// this error verbatim ("strict MCP hosts (e.g. the Anthropic tool-schema
// validator that a client forwards to) reject"). It was simply never wired into
// a path nobody knew existed. desktop_mode_ai_tools exists to "transform the
// full tool list just before it goes to the provider" — that's the seam.
require_once __DIR__ . '/../inc/mcp/mcp-tools.php';
// #1594: the prune list appends sn_mcp_remote_slugs(), which the loader
// requires before this module (signal-and-noise-tools.php); the suite loads it
// the same way, before the first apply.
require_once __DIR__ . '/../inc/mcp/mcp-remote-guard.php';

ok( isset( $GLOBALS['__filters']['desktop_mode_ai_tools'] ), 'the desktop_mode_ai_tools filter is registered' );

// The real broken shape, straight from inc/abilities-analytics.php.
$tools_in = array(
	array( 'type' => 'function', 'name' => 'search_posts', 'parameters' => array( 'type' => 'object', 'properties' => array( 'query' => array( 'type' => 'string' ) ) ) ),
	array( 'type' => 'function', 'name' => 'get_analytics_summary', 'parameters' => array(
		'type'                 => array( 'object', 'null' ),
		'properties'           => array( 'range' => array( 'type' => array( 'string', 'integer' ), 'default' => 30 ) ),
		'additionalProperties' => false,
	) ),
	// A command tool: no `parameters` at all. Must not fatal.
	array( 'type' => 'function', 'name' => 'sn_cmd_nav_dashboard' ),
);
$tools_out = apply_filters( 'desktop_mode_ai_tools', $tools_in );

ok( is_array( $tools_out ) && count( $tools_out ) === 3, 'the filter returns every tool it was given' );
ok( ( $tools_out[1]['parameters']['type'] ?? null ) === 'object',
	'a union ["object","null"] input schema is normalized to the literal "object" (the 400 that killed Ask AI)' );
ok( isset( $tools_out[1]['parameters']['properties']['range'] ),
	'normalizing preserves the properties — the tool keeps its arguments' );
ok( ( $tools_out[1]['parameters']['additionalProperties'] ?? null ) === false,
	'normalizing preserves the rest of the schema' );
ok( ( $tools_out[0]['parameters']['type'] ?? null ) === 'object',
	'an already-valid tool passes through unharmed' );
ok( ( $tools_out[0]['parameters']['properties']['query']['type'] ?? null ) === 'string',
	'an already-valid tool keeps its properties untouched' );
ok( ! isset( $tools_out[2]['parameters'] ),
	'a tool with no parameters (a command tool) is left alone, not given a fabricated schema' );

// Nested property unions are FINE — Anthropic only constrains the TOP level.
// Rewriting them would silently narrow the ability's real contract.
ok( ( $tools_out[1]['parameters']['properties']['range']['type'] ?? null ) === array( 'string', 'integer' ),
	'nested property unions are left intact (only the top-level type is constrained)' );

// v9.53.0 — THE SECOND VIOLATION. v9.52.5 fixed the type union and the live
// error MOVED rather than vanished:
//   tools.12.custom.input_schema.type: Input should be 'object'      (fixed)
//   tools.29.custom.input_schema: does not support oneOf, allOf, or anyOf
//                                 at the top level                   (this)
// The theme's signal-and-noise/get-active-template-structure declares a
// top-level anyOf — "supply post_id OR slug" — which is perfectly good JSON
// Schema that Anthropic simply rejects at the top level of input_schema.
//
// Two of my own mistakes compounded: the normalizer only forced `type`, and the
// filter SKIPPED any tool whose type was already 'object' — which this schema's
// was, so it was never even inspected.
//
// Stripping the combinator does NOT weaken anything: the ability's own
// execute-time validation still enforces post_id-or-slug server-side, and its
// description already states the requirement, so the model is still told — in
// prose instead of schema.
$anyof_tools = apply_filters( 'desktop_mode_ai_tools', array(
	array( 'type' => 'function', 'name' => 'get_active_template_structure', 'parameters' => array(
		'type'       => 'object', // ALREADY valid — the old skip condition bailed here
		'properties' => array(
			'post_id' => array( 'type' => 'integer', 'minimum' => 1 ),
			'slug'    => array( 'type' => 'string' ),
		),
		'anyOf'                => array( array( 'required' => array( 'post_id' ) ), array( 'required' => array( 'slug' ) ) ),
		'additionalProperties' => false,
	) ),
	array( 'type' => 'function', 'name' => 'combo_all', 'parameters' => array(
		'type'  => 'object',
		'oneOf' => array( array( 'required' => array( 'a' ) ) ),
		'allOf' => array( array( 'required' => array( 'b' ) ) ),
	) ),
) );
ok( ! isset( $anyof_tools[0]['parameters']['anyOf'] ),
	'a top-level anyOf is stripped even when type is ALREADY "object" (the skip condition that let it through)' );
ok( ! isset( $anyof_tools[1]['parameters']['oneOf'] ) && ! isset( $anyof_tools[1]['parameters']['allOf'] ),
	'top-level oneOf and allOf are stripped too' );
ok( isset( $anyof_tools[0]['parameters']['properties']['post_id'], $anyof_tools[0]['parameters']['properties']['slug'] ),
	'stripping the combinator keeps every property — the tool still takes its arguments' );
ok( ( $anyof_tools[0]['parameters']['additionalProperties'] ?? null ) === false,
	'stripping the combinator preserves the rest of the schema' );

echo "\n── v9.55.0: every desktop-mode admin link must reach a REGISTERED page ──\n";
// THE BUG (owner-found by clicking, 2026-07-16): opening most SN windows in
// Desktop Mode showed WP core's "Sorry, you are not allowed to access this
// page." EIGHT of our NINE admin links pointed at slugs that do not exist.
//
// v3.8.1 cut the wp-admin submenu from the 12 legacy slugs to 6 top tabs
// (add_submenu_page over sn_admin_top_tabs()). The desktop-mode icons and the
// Cmd+K nav map kept hardcoding the RETIRED slugs — sn-identity, sn-login,
// sn-cron, sn-rss… admin.php looks each up in $_registered_pages, doesn't find
// it, and wp_die()s. The message is WP CORE's, not desktop-mode's and not
// ours, which is exactly why no surface here ever noticed.
//
// And the legacy redirect cannot rescue them: sn_admin_maybe_redirect_legacy()
// runs on the load-{$hook} of a REGISTERED S&N page, and these pages no longer
// exist. The rescue lives in the room that burned down. A
// legacy URL only redirects if its slug is still registered; these aren't.
//
// So: never hardcode a page slug here. Route every link through the canonical
// resolver the redirect itself uses, which always lands on the registered
// parent (page=sn-theme-options&tab=…). This test pins the PROPERTY — every
// emitted link resolves to a registered page — rather than a list of slugs
// that would rot the same way the last one did.
$sn_registered = array_merge(
	array( 'sn-theme-options' ),
	array_column( sn_admin_top_tabs(), 'slug' )
);
$sn_targets = array();
foreach ( ( $GLOBALS['__localized']['snDesktopData']['pages'] ?? array() ) as $k => $u ) {
	$sn_targets[ "pages.$k" ] = $u;
}
foreach ( $GLOBALS['__dm_icons'] as $id => $args ) {
	// v13.105.1: an icon may open a NATIVE window by id instead of a page --
	// the shell's own icon target (the framework registers an app's
	// desktop_icon with `window`). The S&N Dashboard icon opens the host app.
	if ( isset( $args['window'] ) ) {
		ok( in_array( (string) $args['window'], array( 'sn-dashboard', 'sn-analytics' ), true ), "icon.$id -> a host window of this plugin (got '" . (string) $args['window'] . "')" );
		continue;
	}
	$sn_targets[ "icon.$id" ] = $args['url'] ?? '';
}
ok( count( $sn_targets ) >= 10, 'sanity: the nav map + icons were captured (' . count( $sn_targets ) . ' links)' );
foreach ( $sn_targets as $sn_label => $sn_url ) {
	$sn_slug = preg_match( '/[?&]page=([a-z0-9-]+)/', (string) $sn_url, $m ) ? $m[1] : '';
	// sn-analytics is legitimately registered — via add_menu_page() as its OWN
	// top-level menu since v12.10.0 (it was a Dashboard submenu from v5.4.0), so
	// it is not in the SN submenu registry this list is built from.
	$sn_ok = in_array( $sn_slug, $sn_registered, true )
		|| ( 'sn-analytics' === $sn_slug && false !== strpos( (string) $sn_url, 'admin.php?page=' ) );
	ok( $sn_ok, "$sn_label → a REGISTERED page (got '" . ( $sn_slug ?: 'NONE' ) . "')" );
}

// "It loads" is NOT the property. Every link above now says page=sn-theme-options,
// so the assertions would pass identically if all nine dumped the user on the
// Dashboard — a link that resolves and goes to the wrong place. I wrote exactly
// that test first and it went green. Assert the DESTINATION.
$sn_expect = array(
	'pages.dashboard'    => 'admin.php?page=sn-theme-options&tab=dashboard',
	'pages.identity'     => 'admin.php?page=sn-theme-options&tab=settings&sub=general#sn-sec-identity', // 2026-11: Site > Identity & SEO moved whole to Settings > General
	'pages.login'        => 'admin.php?page=sn-theme-options&tab=settings&sub=security', // the Login URL leaf moved whole to Settings > Security
	'pages.cloudflare'   => 'admin.php?page=sn-theme-options&tab=connections&sub=cloudflare',
	'pages.cron'         => 'admin.php?page=sn-theme-options&tab=connections&sub=cron',
	'pages.insights'     => 'admin.php?page=sn-theme-options&tab=monitoring&sub=insights',
	'pages.rss'          => 'admin.php?page=sn-theme-options&tab=monitoring&sub=rss',  // v10.46.0: RSS moved to Measurement
	'pages.reading_time' => 'admin.php?page=sn-theme-options&tab=content', // v10.24.0: the cleanup tool retired in v10.0.0 — Content default, no ghost sub.
	// NOT an SN tab: it is its own top-level menu (v12.10.0). The resolver alone
	// sends it to tab=dashboard — loads fine, wrong page.
	'pages.analytics'    => 'admin.php?page=sn-analytics',
	'icon.sn-icon-identity' => 'admin.php?page=sn-theme-options&tab=settings&sub=general#sn-sec-identity', // 2026-11: Site > Identity & SEO moved whole to Settings > General
);
foreach ( $sn_expect as $sn_label => $sn_want ) {
	$sn_got = (string) ( $sn_targets[ $sn_label ] ?? '' );
	ok( false !== strpos( $sn_got, $sn_want ),
		"$sn_label lands on its REAL destination (" . $sn_want . ')' );
}

echo "\n── 2026-10-12: every pages link names the native tab and leaf it opens ──\n";
// Measured live: every widget link reached the native window (the shell's link
// interceptor and the plugin's remap), but a link that named no leaf, or a view
// the window does not have, opened wherever the window already was. The
// native windows read the classic URL's own vocabulary, so the pin is the
// registry: S&N Home's tabs and leaves are sn_admin_top_tabs(), S&N Analytics'
// views are SN_ANALYTICS_VIEWS (read from its source; the file is not loadable
// in this harness).
$sn_tabs = array();
foreach ( sn_admin_top_tabs() as $sn_top ) {
	$sn_tabs[ $sn_top['tab'] ] = array_keys( (array) ( $sn_top['sub_tabs'] ?? array() ) );
}
$sn_views_src = snt_test_analytics_admin_src(); // the module and its three parts files (split 2026-10-16)
preg_match( '/const SN_ANALYTICS_VIEWS = array\((.*?)\n\);/s', $sn_views_src, $sn_vm );
preg_match_all( "/^\s*'([a-z-]+)'\s*=>/m", (string) ( $sn_vm[1] ?? '' ), $sn_vk );
$sn_views = $sn_vk[1] ?? array();
ok( count( $sn_tabs ) >= 8 && in_array( 'overview', $sn_views, true ) && in_array( 'machine-readers', $sn_views, true ),
	'fixture: the tab registry and the analytics views were read (' . count( $sn_tabs ) . ' tabs, ' . count( $sn_views ) . ' views)' );
// A tab with leaves must name one. The one exception is deliberate: the
// Reading Time tool retired in v10.0.0, and its old link lands on Content.
$sn_unnamed_ok = array( 'reading_time' );
$sn_pages      = $GLOBALS['__localized']['snDesktopData']['pages'] ?? array();
ok( count( $sn_pages ) >= 15, 'fixture: the localized pages map was captured (' . count( $sn_pages ) . ' keys)' );
foreach ( $sn_pages as $sn_key => $sn_url ) {
	$sn_q = array();
	parse_str( (string) parse_url( (string) $sn_url, PHP_URL_QUERY ), $sn_q );
	$sn_frag = (string) parse_url( (string) $sn_url, PHP_URL_FRAGMENT );
	$sn_page = (string) ( $sn_q['page'] ?? '' );
	if ( 'sn-analytics' === $sn_page ) {
		$sn_view = (string) ( $sn_q['sn_view'] ?? '' );
		ok( in_array( $sn_view, $sn_views, true ), "pages.$sn_key opens S&N Analytics on a view it has (sn_view='$sn_view')" );
		continue;
	}
	$sn_tab  = (string) ( $sn_q['tab'] ?? '' );
	$sn_sub  = (string) ( $sn_q['sub'] ?? '' );
	$sn_ok   = 'sn-theme-options' === $sn_page && isset( $sn_tabs[ $sn_tab ] )
		&& ( '' === $sn_sub ? ( array() === $sn_tabs[ $sn_tab ] || in_array( $sn_key, $sn_unnamed_ok, true ) ) : in_array( $sn_sub, $sn_tabs[ $sn_tab ], true ) )
		&& ( '' === $sn_frag || 0 === strpos( $sn_frag, 'sn-sec-' ) );
	ok( $sn_ok, "pages.$sn_key opens S&N Home on a tab and leaf it has (tab='$sn_tab', sub='$sn_sub')" );
}

echo "\n── v9.53.2: the normalizer must run LAST, or it doesn't run at all ──\n";
// Same lesson as the skip, one level up. v9.53.1 made the normalizer
// unconditional over the tools it SEES — but it was registered at the default
// priority 10, so it only ever saw the tools that existed at priority 10.
// desktop_mode_ai_tools is a public, documented, "Stable" filter whose whole
// stated purpose is "injecting synthetic command tools". Anything hooking it
// later than us lands its tools downstream of the normalizer, and ONE
// non-conformant tool 400s the entire assistant — not just its own tool.
//
// We cannot know who else hooks this filter or at what priority. So don't
// guess: run last. PHP_INT_MAX is the only priority that cannot be outrun.
//
// This is deliberately defensive beyond our own abilities. A third-party
// plugin's bad schema kills Ask AI for the whole SITE, and normalizing it costs
// a few array ops and weakens nothing (execute-time validation is untouched).
// It is the same fix we proposed upstream in WordPress/desktop-mode#362.
$GLOBALS['__filters']['desktop_mode_ai_tools'][ 999 ][] = static function ( $tools ) {
	// A late-registering plugin injecting a synthetic tool — exactly what the
	// filter's own docblock invites. All three killer shapes at once.
	$tools[] = array(
		'type'       => 'function',
		'name'       => 'late_injected_tool',
		'parameters' => array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(),
			'anyOf'      => array( array( 'required' => array( 'x' ) ) ),
		),
	);
	return $tools;
};
$late = apply_filters( 'desktop_mode_ai_tools', array() );
$injected = null;
foreach ( $late as $t ) {
	if ( 'late_injected_tool' === ( $t['name'] ?? '' ) ) { $injected = $t; }
}
ok( null !== $injected, 'the late-injected tool reaches the tool list (harness sanity — the filter honours priority)' );
ok( 'object' === ( $injected['parameters']['type'] ?? null ),
	'a tool injected by a LATER filter still has its union type normalized (we run after it)' );
ok( ! isset( $injected['parameters']['anyOf'] ),
	'a tool injected by a LATER filter still has its top-level anyOf stripped' );
ok( ( $injected['parameters']['properties'] ?? null ) instanceof stdClass,
	'a tool injected by a LATER filter still has empty properties cast to {} not []' );
unset( $GLOBALS['__filters']['desktop_mode_ai_tools'][ 999 ] );

// Nested combinators are FINE — the provider only rejects them at the TOP
// level, and a property's oneOf is a real constraint worth keeping.
$nested = apply_filters( 'desktop_mode_ai_tools', array(
	array( 'name' => 'x', 'parameters' => array(
		'type'       => array( 'object', 'null' ),
		'properties' => array( 'mode' => array( 'oneOf' => array( array( 'type' => 'string' ), array( 'type' => 'integer' ) ) ) ),
	) ),
) );
ok( isset( $nested[0]['parameters']['properties']['mode']['oneOf'] ),
	'a NESTED oneOf inside a property is left intact (only the top level is constrained)' );

// v9.53.1 — THE THIRD VIOLATION, and the end of the skip.
//   tools.12 …type: Input should be 'object'                        (v9.52.5)
//   tools.29 …: does not support oneOf/allOf/anyOf at the top level (v9.53.0)
//   tools.30 …properties: Input should be an object                 (this)
// An ability that takes no arguments naturally writes 'properties' => array().
// PHP has no empty-map literal, so that encodes to JSON `[]`, and the provider
// requires `{}`. 13 abilities across the plugin + theme declare exactly that.
//
// The normalizer already handled it. The SKIP was the bug — twice now. It asked
// "is this one of the wrong shapes I know about?" and skipped anything that
// wasn't, so each newly-discovered shape sailed through untouched and the 400
// simply moved to the next tool. Enumerating what's broken cannot work; the
// list is the provider's, not ours, and we learn it one 400 at a time.
// v9.53.1 deletes the skip: ALWAYS normalize. The function is idempotent and
// costs a few array ops on a payload we already build per request.
$props_tools = apply_filters( 'desktop_mode_ai_tools', array(
	// The exact shape the old skip called "conformant" and shipped broken.
	array( 'type' => 'function', 'name' => 'get_theme_version', 'parameters' => array(
		'type'                 => 'object',
		'properties'           => array(),
		'additionalProperties' => false,
	) ),
) );
ok( is_object( $props_tools[0]['parameters']['properties'] ),
	'an EMPTY properties array is cast to an object — PHP array() encodes as [], the provider needs {}' );
ok( json_encode( $props_tools[0]['parameters']['properties'] ) === '{}',
	'…and it actually serialises to {} (the thing the provider checks)' );
ok( ( $props_tools[0]['parameters']['additionalProperties'] ?? null ) === false,
	'casting empty properties preserves the rest of the schema' );

// A NON-empty properties map must survive untouched — it already encodes as an
// object, and rewriting it would be gratuitous.
$keep = apply_filters( 'desktop_mode_ai_tools', array(
	array( 'name' => 'x', 'parameters' => array( 'type' => 'object', 'properties' => array( 'a' => array( 'type' => 'string' ) ) ) ),
) );
ok( ( $keep[0]['parameters']['properties']['a']['type'] ?? '' ) === 'string',
	'a non-empty properties map passes through unchanged' );

// v9.53.1 — CONFORMANCE, checked against every shape our repos ACTUALLY declare.
// Three releases each fixed one rule and claimed victory; each time the 400 just
// moved to the next tool. So stop asserting individual fixes and assert the
// PROPERTY: every real shape, after normalization, satisfies all three rules at
// once. Each rule below cost a live 400 to learn.
function sn_anthropic_conformance( $schema ) {
	$s = (array) $schema;
	if ( ( $s['type'] ?? null ) !== 'object' ) { return 'type is not the literal "object"'; }
	foreach ( array( 'oneOf', 'allOf', 'anyOf' ) as $k ) {
		if ( isset( $s[ $k ] ) ) { return "top-level $k"; }
	}
	// The check that matters most, and the subtlest: an empty PHP array
	// serialises to [] and the provider demands {}.
	if ( isset( $s['properties'] ) && is_array( $s['properties'] ) && array() === $s['properties'] ) {
		return 'properties encodes as [] not {}';
	}
	// The same trap for the top-level default the abilities declare since
	// 2026-11-10: [] is not an object, so it would contradict type "object".
	if ( isset( $s['default'] ) && is_array( $s['default'] ) && array() === $s['default'] ) {
		return 'default encodes as [] not {}';
	}
	return true;
}

$real_shapes = array(
	'union type + props'       => array( 'type' => array( 'object', 'null' ), 'properties' => array( 'range' => array( 'type' => array( 'string', 'integer' ) ) ), 'additionalProperties' => false ),
	'union type + EMPTY props' => array( 'type' => array( 'object', 'null' ), 'properties' => array(), 'additionalProperties' => false ),
	'object + EMPTY props'     => array( 'type' => 'object', 'properties' => array(), 'additionalProperties' => false ),
	'object + default + EMPTY props' => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
	'object + default + props' => array( 'type' => 'object', 'default' => array(), 'properties' => array( 'days' => array( 'type' => 'integer', 'default' => 30 ) ), 'additionalProperties' => false ),
	'object + props + anyOf'   => array( 'type' => 'object', 'properties' => array( 'post_id' => array( 'type' => 'integer' ), 'slug' => array( 'type' => 'string' ) ), 'anyOf' => array( array( 'required' => array( 'post_id' ) ), array( 'required' => array( 'slug' ) ) ), 'additionalProperties' => false ),
	'object + props (already ok)' => array( 'type' => 'object', 'properties' => array( 'q' => array( 'type' => 'string' ) ) ),
	'empty schema'             => array(),
);
foreach ( $real_shapes as $label => $shape ) {
	$verdict = sn_anthropic_conformance( sn_mcp_normalize_schema( $shape ) );
	ok( true === $verdict, "normalized shape is provider-conformant: $label" . ( true === $verdict ? '' : " [$verdict]" ) );
}

// Idempotence is what makes "always normalize, never skip" safe: a conformant
// schema in must be an identical schema out.
$already = array( 'type' => 'object', 'properties' => array( 'q' => array( 'type' => 'string' ) ) );
ok( sn_mcp_normalize_schema( sn_mcp_normalize_schema( $already ) ) === sn_mcp_normalize_schema( $already ),
	'sn_mcp_normalize_schema() is idempotent — normalizing twice equals normalizing once' );

// THE GUARD. v9.52.5 shipped claiming "Ask AI works" after testing the fix
// against a FIXTURE. The real tool list had a SECOND violation class the
// fixture didn't contain, so the 400 merely moved (tools.12 → tools.29) and the
// claim was false. This scans what the plugin's abilities ACTUALLY declare at
// the top level of their input_schema and fails if any of it is a class the
// normalizer doesn't handle — so the next ability to use an exotic top-level
// keyword ($ref, not, if/then/else, const…) trips the build here instead of
// silently killing the Copilot for every user.
$handled = array( 'oneOf', 'allOf', 'anyOf' ); // + a union `type`, handled separately
$risky   = array( '$ref', 'not', 'if', 'then', 'else' );
$unhandled = array();
foreach ( snt_test_inc_files() as $abil_file ) {
	$src = (string) file_get_contents( $abil_file );
	if ( strpos( $src, "'input_schema'" ) === false ) { continue; }
	foreach ( $risky as $kw ) {
		// Only flag a top-level-looking occurrence inside an input_schema block.
		if ( preg_match( "/'input_schema'\s*=>\s*array\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*'" . preg_quote( $kw, '/' ) . "'\s*=>/s", $src ) ) {
			$unhandled[] = basename( $abil_file ) . ':' . $kw;
		}
	}
}
ok( empty( $unhandled ),
	'no ability declares a top-level input_schema keyword the normalizer cannot handle'
		. ( $unhandled ? ' [' . implode( ', ', array_unique( $unhandled ) ) . ']' : '' ) );

// Degenerate inputs must never fatal a whole Copilot request.
$weird = apply_filters( 'desktop_mode_ai_tools', array( 'not-an-array', array( 'name' => 'x', 'parameters' => 'not-an-array' ) ) );
ok( is_array( $weird ) && count( $weird ) === 2, 'malformed tool entries pass through without fataling' );

// The abilities no longer carry the union. Since 2026-11-10 they take the
// GET/null path the way core's own abilities do, 'type' => 'object' with a
// top-level 'default' => array() that WP_Ability::normalize_input() runs a
// null input with. The boundary repair above stays for anyone else's union.
// Group E in tests/abilities-categories.php holds every readonly ability to
// the idiom; this pins the file the Copilot 400 first came from (its three
// input schemas; a nested output property may still be nullable).
$analytics_src = file_get_contents( __DIR__ . '/../inc/abilities-analytics.php' );
ok( 3 === preg_match_all( "/'type'\s*=>\s*'object',\s*'default'\s*=>\s*array\(\),/", $analytics_src )
	&& 0 === preg_match( "/'input_schema'\s*=>\s*array\(\s*'type'\s*=>\s*array\(/", $analytics_src ),
	'the analytics abilities declare core\'s bodyless idiom (object + top-level default) on all three input schemas, not the union' );

echo "\n── v9.59.0: the Copilot tool list is PRUNED — ours only, matched by stripped name ──\n";
/**
 * VERBATIM copy of desktop-mode's ability→tool-name transform
 * (includes/ai-copilot/abilities.php:99, v0.9.5). desktop-mode strips the
 * namespace and normalizes the slug BEFORE our filter sees the tool, so
 * `signal-noise/export-audit-log` arrives as `export_audit_log`. The prune must
 * match that stripped name or it silently matches nothing — this is the shape the
 * real callee produces, not one we imagined. Production calls desktop-mode's OWN
 * function (so it can't drift); this copy lets the standalone suite exercise it.
 */
function desktop_mode_ai_ability_tool_name( $ability_name ) {
	$slug = (string) $ability_name;
	$pos  = strpos( $slug, '/' );
	if ( false !== $pos ) {
		$slug = substr( $slug, $pos + 1 );
	}
	$slug = strtolower( str_replace( '-', '_', $slug ) );
	$slug = preg_replace( '/[^a-z0-9_]+/', '_', $slug );
	return trim( (string) $slug, '_' );
}

ok( desktop_mode_ai_ability_tool_name( 'signal-noise/export-audit-log' ) === 'export_audit_log',
	'sanity: the tool-name transform strips the namespace and underscores the slug (the real shape the prune must match)' );

// The registry the allow list reads (2026-11-11). Read at filter time, so an
// empty registry everywhere above this point changes nothing there.
class SN_Test_Ability { private $n; public function __construct( $n ) { $this->n = $n; } public function get_name() { return $this->n; } }
function wp_get_abilities() { return $GLOBALS['__abilities'] ?? array(); }
$GLOBALS['__abilities'] = array_map( static function ( $n ) { return new SN_Test_Ability( $n ); }, array(
	'signal-noise/pattern-adoption-suggest', 'signal-noise/export-audit-log', 'signal-noise/block-migrations-suggest',
	'signal-noise/get-analytics-summary', 'signal-noise/sn-posts', 'signal-noise/sn-scan',
	'signal-noise/a-brand-new-read', // registered tomorrow, never listed anywhere
	'desktop-mode/search-posts', 'signal-and-noise/get-active-template-structure', 'core/get-site-info',
) );

// Feed the STRIPPED names the filter actually receives (as the existing normalizer
// test above does with search_posts / get_analytics_summary).
$sn_tool     = static function ( $name ) { return array( 'type' => 'function', 'name' => $name, 'parameters' => array( 'type' => 'object', 'properties' => array() ) ); };
$prune_in    = array_map( $sn_tool, array(
	'pattern_adoption_suggest',      // ours, not kept: drop
	'export_audit_log',              // ours, not kept: drop
	'block_migrations_suggest',      // ours, not kept: drop
	'remote_get_analytics_summary',  // ours, a remote-door twin: drop (#1594)
	'sn_scan',                       // ours, agent-only (7k chars of description): drop
	'a_brand_new_read',              // ours, never listed: drop by default
	'get_analytics_summary',         // ours, KEPT
	'sn_posts',                      // ours, KEPT
	'search_posts',                  // desktop-mode's own, keep
	'get_active_template_structure', // the THEME's, keep
	'get_site_info',                 // core's, keep
) );
$prune_out   = apply_filters( 'desktop_mode_ai_tools', $prune_in );
$prune_names = array_map( static function ( $t ) { return is_array( $t ) ? ( $t['name'] ?? '' ) : ''; }, $prune_out );

ok( ! in_array( 'pattern_adoption_suggest', $prune_names, true ) && ! in_array( 'export_audit_log', $prune_names, true ) && ! in_array( 'block_migrations_suggest', $prune_names, true ),
	'the three v9.59.0 prunes still drop: they are ours and not on the keep list' );
ok( ! in_array( 'sn_scan', $prune_names, true ),
	'an agent-only tool (sn_scan) leaves Ask AI; it stays an ability for agents and MCP' );
ok( ! in_array( 'a_brand_new_read', $prune_names, true ),
	'a NEW plugin ability is off Ask AI by default: it costs every turn nothing until it is added to the keep list' );
ok( in_array( 'get_analytics_summary', $prune_names, true ) && in_array( 'sn_posts', $prune_names, true ),
	'the kept conversational reads survive' );
ok( in_array( 'search_posts', $prune_names, true ),
	"desktop-mode's OWN tool is never pruned — we prune only ours" );
ok( in_array( 'get_active_template_structure', $prune_names, true ),
	"the THEME's tool is never pruned either — not ours to cut" );
ok( in_array( 'get_site_info', $prune_names, true ),
	"core's tool is never pruned" );
ok( ! in_array( 'remote_get_analytics_summary', $prune_names, true ),
	'remote_get_analytics_summary is pruned: its permission callback passes only the bridge principal, so the in-process Copilot loop can never run it (#1594)' );
ok( count( $prune_out ) === 5,
	'exactly the six tools of ours not kept were removed; the five others survive' );
ok( count( array_intersect( sn_mcp_remote_slugs(), snt_dm_ai_pruned_abilities() ) ) === count( sn_mcp_remote_slugs() ),
	'every slug the remote guard owns is on the prune list, so a twin added there drops from the Copilot without a second edit (#1594)' );
ok( array() === array_intersect( snt_dm_ai_copilot_kept_abilities(), snt_dm_ai_pruned_abilities() ),
	'nothing on the keep list is ever pruned' );
ok( array() === array_filter( snt_dm_ai_copilot_kept_abilities(), static function ( $n ) { return 0 !== strpos( $n, 'signal-noise/' ); } ),
	'the keep list names only this plugin\'s abilities: it cannot reach into the theme, OpenStation or core' );
$GLOBALS['__abilities'] = array();

echo "\n── #1594: the agents Tools picker drops the remote-door twins ──\n";
// openstation_agent_abilities_catalogue is applied by
// openstation_agents_abilities_catalogue(), which OpenStation requires on
// plugins_loaded:5 only while agents are on. The guard reads at priority 10.
// First fire: the function is absent and the guard must FAIL (no filter).
fire( 'plugins_loaded' );
ok( empty( $GLOBALS['__filters']['openstation_agent_abilities_catalogue'] ),
	'without the picker function the catalogue seam is not hooked: the guard can fail' );
// The stub is declared conditionally so it is not hoisted above the first fire.
if ( ! function_exists( 'openstation_agents_abilities_catalogue' ) ) {
	function openstation_agents_abilities_catalogue() { return array(); }
}
fire( 'plugins_loaded' );
ok( ! empty( $GLOBALS['__filters']['openstation_agent_abilities_catalogue'] ),
	'with the picker function present the catalogue seam is hooked after plugins_loaded (#1594)' );
$catalogue_in  = array(
	array( 'slug' => 'signal-noise/remote-search-drift',  'label' => 'Remote search drift', 'description' => '', 'category' => 'signal-noise', 'readonly' => true ),
	array( 'slug' => 'signal-noise/get-analytics-summary', 'label' => 'Analytics summary',   'description' => '', 'category' => 'signal-noise', 'readonly' => true ),
	array( 'slug' => 'openstation/search-posts',           'label' => 'Search posts',        'description' => '', 'category' => 'openstation',  'readonly' => true ),
);
$catalogue_out = apply_filters( 'openstation_agent_abilities_catalogue', $catalogue_in );
$catalogue_slugs = array_map( static function ( $r ) { return is_array( $r ) ? ( $r['slug'] ?? '' ) : ''; }, $catalogue_out );
ok( ! in_array( 'signal-noise/remote-search-drift', $catalogue_slugs, true ),
	'a remote-door twin is gone from the picker: the runner executes in-process and the twin refuses everyone but the bridge (#1594)' );
ok( in_array( 'signal-noise/get-analytics-summary', $catalogue_slugs, true ),
	'a local SN ability keeps its row' );
ok( in_array( 'openstation/search-posts', $catalogue_slugs, true ),
	"OpenStation's own row is untouched" );
ok( array( 0, 1 ) === array_keys( $catalogue_out ),
	'the surviving rows are re-indexed (a list, not a sparse map)' );
ok( 'nope' === apply_filters( 'openstation_agent_abilities_catalogue', 'nope' ),
	'a non-array catalogue passes through untouched' );

echo "\n── v9.59.0: the analytics-vocabulary appendix (every word is rent) ──\n";
ok( isset( $GLOBALS['__filters']['desktop_mode_ai_system_prompt_appendix'] ),
	'the system-prompt appendix filter is registered' );
$appendix = apply_filters( 'desktop_mode_ai_system_prompt_appendix', '' );
ok( is_string( $appendix ) && '' !== $appendix,
	'we contribute a system-prompt appendix' );
// EVERY WORD IS RENT — this ships on every turn, forever. The cap is enforced,
// not intended; a future edit that needs more room must argue for it here.
ok( strlen( $appendix ) <= 600,
	'the appendix is <= 600 chars (~150 tokens/turn, forever) — every word is rent [' . strlen( $appendix ) . ']' );
ok( strpos( $appendix, 'suspect' ) !== false,
	'it names the traffic classes the tools return but never define (human/suspect/bot)' );
ok( strpos( $appendix, 'null' ) !== false,
	'it states that null means never-measured, not zero — the distinction the payloads preserve' );
// It STACKS onto whatever came before — desktop-mode concatenates appendices
// across plugins, so we must append, never replace.
$stacked = apply_filters( 'desktop_mode_ai_system_prompt_appendix', 'PRIOR-PLUGIN-TEXT' );
ok( strpos( $stacked, 'PRIOR-PLUGIN-TEXT' ) === 0,
	'the appendix STACKS onto a prior plugin\'s text (appends, never replaces)' );

echo "\n── v9.59.0 safety lock: destructive commands must NEVER be aiCallable ──\n";
// The v2.5.5 policy exposes safe commands to Ask AI (aiCallable: true) and
// WITHHOLDS the destructive ones on purpose. Nothing tested that until now, so a
// future edit could silently hand cache-purging / row-deletion to the AI. Lock it.
//
// Comments are stripped first: each destructive block carries an "aiCallable
// INTENTIONALLY OMITTED" COMMENT right where the flag would go, and a naive
// substring match would read that prose as the flag (the green-CI/dead-code shape
// this repo keeps hitting). strip_js_comments() is the same guard the mount
// contract uses below.
$aic_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode.js' ) );

/**
 * null  → the slug does not exist (guards against a typo'd, vacuous assertion)
 * true  → the command is aiCallable
 * false → the command is NOT aiCallable
 *
 * aiCallable, when present, always sits between `slug:` and `run:`, so the search
 * is scoped to that window — a neighbouring command's flag can't leak in.
 */
$aic_state = static function ( $slug ) use ( $aic_js ) {
	if ( ! preg_match( '/slug:\s*\'' . preg_quote( $slug, '/' ) . '\'(.*?)\brun:/s', $aic_js, $m ) ) {
		return null;
	}
	return strpos( $m[1], 'aiCallable' ) !== false;
};

// Destructive / irreversible: purge every cache, delete template-override rows,
// or both at once. An AI must never reach these from a chat turn.
foreach ( array( 'sn-cmd-purge-caches', 'sn-cmd-clear-overrides', 'sn-cmd-full-reset' ) as $danger ) {
	$state = $aic_state( $danger );
	ok( null !== $state,
		"the destructive command `$danger` still exists in the source (not a typo — the exclusion below is real, not vacuous)" );
	ok( false === $state,
		"`$danger` is NOT aiCallable — a destructive, irreversible action must never be invocable by Ask AI" );
}

// Positive control: the safe commands ARE aiCallable, so the exclusions above
// redden because a command is withheld — not because the matcher never matches.
foreach ( array( 'sn-cmd-force-check', 'sn-cmd-nav-dashboard' ) as $safe ) {
	ok( true === $aic_state( $safe ),
		"the safe command `$safe` IS aiCallable (positive control — proves the matcher can see the flag)" );
}

echo "\n── living-tree filter ──\n";
ok( isset( $GLOBALS['__filters']['desktop_mode_living_tree_traffic'] ), 'living-tree filter is registered' );
$GLOBALS['__totals'] = array( '*' => array( 'views' => 1234, 'visits' => 900, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$traffic = apply_filters( 'desktop_mode_living_tree_traffic', 0 );
ok( $traffic === 1234, 'living-tree filter returns the 14-day human view total' );
ok( is_int( $traffic ), 'living-tree filter returns an int (desktop-mode types it int)' );

echo "\n── v10.43.0: OpenStation dual registration — all 6 filter hooks ──\n";
// Post-#475 OpenStation renames every one of these (source-verified — see
// docs/openstation-compat.md). No shim exists upstream, so every one must be
// registered under BOTH names to work on either release line.
$os_filter_pairs = array(
	'desktop_mode_dock_placement'             => 'openstation_dock_placement',
	// `dock_items` LEFT this list in #1074: the S&N Dashboard tile is now
	// registered by apps/sn-dashboard/sn-dashboard.os.php under the same id,
	// so this plugin adds no dock item at all. Pinned as an absence below.
	'desktop_mode_ai_tools'                   => 'openstation_ai_tools',
	'desktop_mode_ai_system_prompt_appendix'  => 'openstation_ai_system_prompt_appendix',
	'desktop_mode_plugins_window_icon_url'    => 'openstation_plugins_window_icon_url',
	'desktop_mode_living_tree_traffic'        => 'openstation_living_tree_traffic',
);
foreach ( $os_filter_pairs as $old => $new ) {
	ok( isset( $GLOBALS['__filters'][ $old ] ), "$old is registered (pre-rename name)" );
	ok( isset( $GLOBALS['__filters'][ $new ] ), "$new is ALSO registered (post-#475 name — dual registration)" );
}

echo "\n── v10.43.0: the post-#475 hook names actually fire the same behavior ──\n";
/**
 * The test harness's apply_filters() stub only ever threads a SINGLE value
 * arg through (see its definition near the top of this file) — it cannot
 * drive a 2-arg filter like dock_placement / plugins_window_icon_url. Pull
 * the registered callback directly and call it with its real signature
 * instead, mirroring how $GLOBALS['__filters'][hook][priority][] stores it.
 */
function first_filter_cb( $hook ) {
	$by_priority = $GLOBALS['__filters'][ $hook ] ?? array();
	ksort( $by_priority, SORT_NUMERIC );
	foreach ( $by_priority as $cbs ) {
		foreach ( $cbs as $cb ) {
			return $cb;
		}
	}
	return null;
}

$dock_placement_cb = first_filter_cb( 'openstation_dock_placement' );
ok( is_callable( $dock_placement_cb ), 'openstation_dock_placement carries a callable' );
ok( 'hidden' === call_user_func( $dock_placement_cb, 'dock', 'sn-theme-options' ),
	'openstation_dock_placement hides the SN auto-imported menu item, same as the old name' );

// #1074: the dock ITEM moved to the App Framework. From v1.15.0 to v13.103.0
// this plugin filtered a "sn-dashboard" URL tile onto the dock; the app now
// registers the window under that same id, with the same title and shield, so
// a filtered item would be a SECOND registration under one id -- the trap
// v13.100.0 fixed by re-keying it. The tile itself is pinned in
// tests/openstation-host-dashboard.php, where the app is driven.
ok( array() === apply_filters( 'openstation_dock_items', array() ) && array() === apply_filters( 'desktop_mode_dock_items', array() ),
	'neither dock_items name carries an item any more -- the S&N Dashboard tile is the app\'s, under the same id' );
ok( function_exists( 'snt_desktop_dock_badge' ),
	'   ...while snt_desktop_dock_badge() stays: the app reads the badge from the same function the item did' );

$icon_url_cb = first_filter_cb( 'openstation_plugins_window_icon_url' );
ok( is_callable( $icon_url_cb ), 'openstation_plugins_window_icon_url carries a callable' );
ok( 'https://ps.w.org/fallback/assets/icon.svg' === call_user_func( $icon_url_cb, 'https://ps.w.org/fallback/assets/icon.svg', 'not-us' ),
	'openstation_plugins_window_icon_url passes through unchanged for a foreign slug, same as the old name' );

$GLOBALS['__totals'] = array( '*' => array( 'views' => 42, 'visits' => 10, 'scroll_avg' => 0.0, 'time_avg' => 0.0 ) );
$traffic_via_new = apply_filters( 'openstation_living_tree_traffic', 0 );
ok( 42 === $traffic_via_new, 'openstation_living_tree_traffic returns the same live total as the old name' );

echo "\n── v10.43.0: the appendix guard avoids compounding under a hypothetical double-fire ──\n";
// The real callsite fires this filter TWICE per ordinary request (primary
// run + composed-reply leg), each starting from a FRESH $appendix — so a
// naive once-per-request flag would wrongly suppress the second legitimate
// call. The content-marker guard instead only trips when OUR OWN text is
// already present in the SAME $appendix value being threaded through.
$fresh_call_1 = apply_filters( 'desktop_mode_ai_system_prompt_appendix', '' );
$fresh_call_2 = apply_filters( 'openstation_ai_system_prompt_appendix', '' ); // a second, independent, FRESH call
ok( $fresh_call_1 === $fresh_call_2,
	'two independent fresh calls (as real per-request usage does) each get the full vocabulary appendix — the guard does not remember across separate $appendix values' );

// A hypothetical double-fire for the SAME event threads the SAME $appendix
// value through both hook names in sequence — that must not double the text.
$double_fired = apply_filters( 'desktop_mode_ai_system_prompt_appendix', '' );
$double_fired = apply_filters( 'openstation_ai_system_prompt_appendix', $double_fired );
ok( substr_count( $double_fired, 'Signal & Noise analytics vocabulary.' ) === 1,
	'threading the SAME appendix value through both hook names appends the vocabulary marker exactly ONCE, not twice' );

echo "\n── REJECT #11 LOW: the appendix filter is future-proofed with accepted_args=2 ──\n";
// search.php:1594 — apply_filters( 'openstation_ai_system_prompt_appendix', '', $ctx_for_filter )
// — a 2nd arg this callback doesn't use TODAY but cheaply future-proofs
// against needing it later without a signature-registration change.
ok( 2 === ( $GLOBALS['__filter_args']['desktop_mode_ai_system_prompt_appendix'] ?? null ),
	'the pre-rename appendix hook is registered with accepted_args=2' );
ok( 2 === ( $GLOBALS['__filter_args']['openstation_ai_system_prompt_appendix'] ?? null ),
	'the post-#475 appendix hook is ALSO registered with accepted_args=2' );

echo "\n── THE MOUNT CONTRACT (all six widgets) ──\n";
// desktop-mode's server-sync looks for window.desktopModeWidgets[id]; a def
// is only registered once that global exists. The pre-v9.52.0 widgets used
// wp.desktop.registerWidget({id, render}) — wrong path AND wrong shape — so
// they never mounted. Lock all six to the correct contract.
$js_map = array(
	'sn-deploy-status'   => 'desktop-mode-widget.js',
	'sn-site-views'      => 'desktop-mode-widget-views.js',
	'sn-reading'         => 'desktop-mode-widget-groups.js',
	'sn-health'          => 'desktop-mode-widget-health.js',
);
/**
 * Strip comments so the contract assertions read CODE, not prose. These files
 * legitimately DISCUSS wp.desktop.registerWidget in their fix notes; a naive
 * substring check would flag the explanation as the offence.
 */
function strip_js_comments( $js ) {
	$js = preg_replace( '#/\*.*?\*/#s', '', $js );          // block comments
	$js = preg_replace( '#^\s*//.*$#m', '', $js );          // whole-line // comments
	return $js;
}

foreach ( $js_map as $id => $file ) {
	$path = __DIR__ . '/../assets/' . $file;
	if ( ! file_exists( $path ) ) { ok( false, "$file exists" ); continue; }
	$code = strip_js_comments( file_get_contents( $path ) );
	ok( strpos( $code, "desktopModeWidgets['" . $id . "']" ) !== false,
		"$file assigns window.desktopModeWidgets['$id'] (the real mount contract)" );
	ok( strpos( $code, 'wp.desktop.registerWidget' ) === false,
		"$file does not CALL the client-side registerWidget path (it needs label/description/icon/mount and throws without them)" );
	ok( preg_match( '/\brender:\s/', $code ) !== 1,
		"$file does not pass a bare `render:` key (the contract wants mount)" );
	// Assert the real 2-arg signature, not merely "some function is assigned":
	// mount( container, ctx ) is the contract desktop-mode calls.
	ok( preg_match( '/(?:function\s+mount|desktopModeWidgets\[[^\]]+\]\s*=\s*function)\s*\(\s*container\s*,\s*ctx\s*\)/', $code ) === 1,
		"$file's mount callback takes (container, ctx)" );
}

// ── v10.1.0: the Machine Readers glance (owner rule: new surfaces get a DM
// surface where earned). Since 2026-10-04 it rides under SN Provenance.
$mr_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-anchors.js' ) );
ok( false !== strpos( $mr_js, "window.desktopModeWidgets[ 'sn-anchors' ]" ), 'SN Provenance assigns the PHP-declared mount global (not wp.desktop.registerWidget)' );
ok( false !== strpos( $mr_js, 'return function teardown' ) && false !== strpos( $mr_js, 'torn = true;' ), 'SN Provenance returns a teardown, and the torn flag gates every async render (the machine-readers read included)' );

// ── v11.29.0: the SN Cron tile. The desktop could report traffic, health,
// uptime, versions and anchors but never whether the site's scheduled work was
// still running — the one "is it awake?" question with no surface.
// ── The SN Cache tile is RETIRED. It answered "did the last purge work?" on
// every paint; purging is automated now, so the desktop says nothing about the
// cache until the automation fails (the attention queue's edge rows).
ok( ! file_exists( __DIR__ . '/../assets/desktop-mode-widget-cache.js' ), 'the cache tile script is gone' );
$cache_php = (string) file_get_contents( __DIR__ . '/../inc/desktop-mode-assets.php' );
ok( false === strpos( $cache_php, 'sn-desktop-mode-widget-cache' ) && false === strpos( $cache_php, 'cacheFreshness' ),
	'and neither its script handle nor its localized cacheFreshness key is still shipped' );
ok( false === strpos( strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode.js' ) . (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ) ), 'snt-cache-purged' ),
	'nor the snt-cache-purged event only that tile listened for' );
// The purge BUTTONS left with it, on every surface; the COMMAND stays.
$purge_free = array(
	'apps/sn-dashboard/parts/leaves/dashboard.php'                    => "'purge_caches'",
	'apps/sn-dashboard/parts/leaves/connections-cloudflare-parts.php' => 'cf_purge_now',
	'inc/dash-console.php'                                            => "sn_admin_post_button( 'purge_caches' )",
	'inc/admin-tab-dashboard.php'                                     => "sn_admin_post_button( 'purge_caches' )",
	'inc/admin-bar.php'                                               => 'sn-quick-purge-caches',
	'inc/dash-widgets.php'                                            => 'signal-noise/purge-all-caches',
	'assets/desktop-mode-widget-health.js'                            => 'Purge all caches', // Quick Actions' buttons live here now
);
// Three modules are a shell plus three parts files (split 2026-10-16): each is
// read whole through its by-name helper, and every read is floored so a missed
// file cannot pass an absence pin.
$purge_read = static function ( $file ) {
	$split = array(
		'inc/admin-tab-dashboard.php' => 'snt_test_admin_tab_dashboard_src',
		'inc/admin-bar.php'           => 'snt_test_admin_bar_src',
		'inc/abilities-system.php'    => 'snt_test_abilities_system_src',
	);
	return isset( $split[ $file ] ) ? $split[ $file ]() : (string) file_get_contents( __DIR__ . '/../' . $file );
};
foreach ( $purge_free as $purge_file => $purge_needle ) {
	$purge_src = $purge_read( $purge_file );
	ok( '' !== $purge_src && false === strpos( $purge_src, $purge_needle ), "$purge_file paints no purge button ($purge_needle)" );
}
// The Cloudflare tab is read with its parts files (split 2026-10-15), floored so
// a missed read cannot pass this absence pin.
$cf_purge_src = snt_test_cloudflare_purge_src();
ok( '' !== $cf_purge_src && false === strpos( $cf_purge_src, 'value="sn_cf_purge_now"' ), 'inc/cloudflare-purge.php paints no purge button (value="sn_cf_purge_now")' );
$purge_kept = array(
	'assets/command-palette.js'      => "'SN: Purge all caches'",
	'assets/desktop-mode.js'         => "slug: 'sn-cmd-purge-caches'",
	'inc/desktop-mode-commands.php'  => "'slug' => 'sn-cmd-purge-caches'",
	'inc/abilities-system.php'       => "wp_register_ability( 'signal-noise/purge-all-caches'",
	'inc/admin-post-handler.php'     => "'purge_caches'               => 'sn_handle_purge_caches'",
);
foreach ( $purge_kept as $purge_file => $purge_needle ) {
	ok( false !== strpos( $purge_read( $purge_file ), $purge_needle ), "$purge_file still carries the purge command ($purge_needle)" );
}
// The series is not lost, it is elsewhere. If these stop being true the
// removal above has destroyed evidence rather than relocated it.
ok( file_exists( __DIR__ . '/../inc/abilities-purge-verification-log.php' ) && file_exists( __DIR__ . '/../inc/abilities-cache-freshness.php' ),
	'the full series and the summary are still readable by machine, via signal-noise/purge-verification-log and signal-noise/cache-freshness' );
ok( false !== strpos( $cf_purge_src, 'Post-purge probes' ),
	'and still rendered for a human on the Cloudflare tab' );

// SN Cron folded into SN Systems (2026-10-04): the cron reading is its Cron section.
$cron_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-health.js' ) );
ok( false !== strpos( $cron_js, "window.desktopModeWidgets['sn-health']" ), 'SN Systems assigns the PHP-declared mount global' );
ok( false !== strpos( $cron_js, 'return function teardown' ), 'SN Systems returns a teardown' );
ok( false !== strpos( $cron_js, 'readCron( data.cronSummary, tally )' ) && 1 === substr_count( $cron_js, 'apiFetch(' ) && false !== strpos( $cron_js, "apiFetch( { path: '/signal-noise/v1/desktop/systems'" ),
	'the cron section reads the localized global first, then the owner-only /desktop/systems re-read beside the uptime ability (2026-10-10); no other route' );

// ABSENT IS NOT ZERO. hasOwnProperty distinguishes "the cron module is not on
// this install" from "there are genuinely 0 scheduled events". A falsy check on
// summary.total would collapse the two and render a synthetic all-clear.
ok( false !== strpos( $cron_js, "Object.prototype.hasOwnProperty.call( c, 'total' )" ),
	'CRON SECTION DISTINGUISHES ABSENT FROM ZERO via hasOwnProperty, not a falsy check' );

// The verdict tracks ORPHANS and the cron-health VERDICT, never the event count:
// a count is not a verdict. 15.8.2 added the verdict after sn_gsc_inspect_one
// sat "expected but not scheduled" for months behind a green dot.
ok( false !== strpos( $cron_js, "if ( orphans > 0 ) { tally.orphaned += orphans; rows.push( { label: 'Orphaned'" ),
	'an Orphaned row and a headline part appear only when an event is orphaned (the count alone is no verdict)' );
ok( false !== strpos( $cron_js, '! health.ok && health.summary' ),
	'the cron-health summary row paints only when the verdict is not ok' );
ok( false !== strpos( $cron_js, "total + ' scheduled'" ) && false !== strpos( $cron_js, "'next: ' + String( next.hook ).replace( /^snt?_/, '' )" ) && false !== strpos( $cron_js, "Math.round( lateS / 60 ) + ' min late'" ) && false !== strpos( $cron_js, 'var LATE_S     = 600;' ),
	'cron is one line, "85 scheduled · next: <hook>", and only past ten minutes is the next job late and amber' );
$act_js = (string) file_get_contents( SNT_PATH . 'assets/desktop-mode-widget-health.js' );
ok( false === strpos( $act_js, "'full-reset'" ) && false === strpos( $act_js, "'Full reset'" ), 'Quick Actions\' buttons moved without Full reset: a purge of every cache is not one click from the desktop' );
$mr_js = (string) file_get_contents( SNT_PATH . 'assets/desktop-mode-widget-anchors.js' );
ok( false !== strpos( $mr_js, 'mr.edge_verified' ) && strpos( $mr_js, "[ 'verified', id.verified ]" ) < strpos( $mr_js, "[ 'unverified', id.unverified ]" ) && strpos( $mr_js, "[ 'unverified', id.unverified ]" ) < strpos( $mr_js, 'words.ai_training.label' ), 'SN Provenance\'s machine readers say who the readers are, then the AI-training reads (words: tests/machine-readers-evidence-rows.php, render: tests/desktop-status-resilience.cjs)' );
ok( array( 'verified' => 7, 'unverified' => 5, 'not_measured' => 3, 'first_party' => 0, 'vendor_verified' => null, 'control_token' => 0 ) === snt_desktop_machine_readers_identity( array( array( 'hits' => 7, 'verified_bot' => 'search', 'network' => 'GOOGLE' ), array( 'hits' => 5, 'verified_bot' => '', 'network' => 'GOOGLE' ), array( 'hits' => 3, 'verified_bot' => '', 'network' => '' ), 'junk' ) ), 'identity: verified by the edge, named and not verified, and reads from before the network was recorded' );
ok( array( 'verified' => 1, 'unverified' => 0, 'not_measured' => 0, 'first_party' => 9, 'vendor_verified' => null, 'control_token' => 0 ) === snt_desktop_machine_readers_identity( array( array( 'day' => '2026-10-01', 'hits' => 6, 'verified_bot' => '', 'network' => 'Microsoft Corporation', 'first_party' => true ), array( 'day' => '2026-10-01', 'hits' => 3, 'verified_bot' => 'Monitoring & Analytics', 'network' => 'Hetzner', 'first_party' => true ), array( 'day' => '2026-10-01', 'hits' => 1, 'verified_bot' => 'search', 'network' => 'GOOGLE' ) ) ), 'identity: this site\'s own tools are a part of their own, whatever Cloudflare says of them' );
ok( false !== strpos( $mr_js, "[ 'first_party', Number( id.first_party ) || 0 ]" ), 'SN Provenance paints the first-party part beside the other three' );
if ( ! function_exists( 'sn_rights_evidence_identity_class' ) ) {
	function sn_rights_evidence_identity_class( $day, $bot ) { return $day < '2026-09-28' ? 'unverifiable' : ( '' !== (string) $bot ? 'verified' : 'unverified' ); }
}
ok( array( 'verified' => 7, 'unverified' => 5, 'not_measured' => 3, 'first_party' => 0, 'vendor_verified' => null, 'control_token' => 0 ) === snt_desktop_machine_readers_identity( array( array( 'day' => '2026-10-01', 'hits' => 7, 'verified_bot' => 'search', 'network' => '' ), array( 'day' => '2026-09-29', 'hits' => 5, 'verified_bot' => '', 'network' => '' ), array( 'day' => '2026-09-20', 'hits' => 3, 'verified_bot' => '', 'network' => 'GOOGLE' ) ) ), 'identity is classed by the row\'s day: an unverified read after verification began is not "not measured" for lacking a network, and a day before it is, whatever it carries' );
$keep_scan = $GLOBALS['__health_scan'];
$GLOBALS['__health_scan'] = fixture_scan( array( 'missing_alt' => 0, 'broken_links' => 0 ) );
$GLOBALS['__health_scan']['checks']['broken_links']['skipped'] = 'The AI provider refused the call.';
$sk = snt_health_summary_for_localize();
ok( array( array( 'label' => 'Broken links', 'reason' => 'The AI provider refused the call.' ) ) === ( $sk['skipped'] ?? null ) && 1 === $sk['passed'] && 2 === $sk['total'], 'the health payload names a check that could not run, with its reason, and does not count it as a pass' );
$GLOBALS['__health_scan'] = $keep_scan;
$health_js = (string) file_get_contents( SNT_PATH . 'assets/desktop-mode-widget-health.js' );
ok( false !== strpos( $health_js, 'tally.skipped += skipped.length;' ) && false !== strpos( $health_js, "value: 'could not run'" ) && false !== strpos( $health_js, "t.skipped + ' could not run'" ), 'a check that could not run is named and said in the verdict, so it is never "All systems normal"' );

// The PHP seam the JS guard depends on: when the accessor is missing, or the user
// is not the owner, the payload must be null (no `total` key), not a zeroed struct.
$cron_assets_src = (string) file_get_contents( __DIR__ . '/../inc/desktop-mode-assets.php' );
ok( false !== strpos( $cron_assets_src, "\$sn_is_owner && function_exists( 'snt_cron_summary_for_localize' ) ? snt_cron_summary_for_localize() : null" ),
	'and the PHP sends null when the cron module is absent, so that guard has something to see' );
ok( false === strpos( $mr_js, 'innerHTML' ), 'tile never uses innerHTML — worker-derived strings reach the DOM as text only' );
ok( false !== strpos( $mr_js, '/signal-noise/v1/desktop/machine-readers' ), 'SN Provenance reads the machine readers\' own desktop route, not the localize' );
ok( false !== strpos( $mr_js, 'readers = null;' ) && false !== strpos( $mr_js, "readers = { ok: false, error: 'unreachable' };" ), 'a refresh clears the last machine-readers reading, and a failed read says the sensor is unreachable rather than painting zeros' );
$dm_src = dm_integration_src();
ok( false !== strpos( $dm_src, "'/desktop/machine-readers'" ), 'the desktop route is registered' );
ok( false !== strpos( $dm_src, "'machine_readers' => function_exists( 'snt_mr_analytics_view_url' ) ? snt_mr_analytics_view_url( 'machine-readers' )" ), 'the pages map carries the Machine readers view link for the tile footer (the readings moved to S&N Analytics)' );

echo "\n── Machine readers in SN Provenance: crawler drift stays loud ──\n";
// The families, purposes and per-surface rows stay on the Machine Readers leaf
// (one link away); the crawler-list verdict must NOT go blind: one amber line
// only when the verdict is not the healthy 'in sync' (the three verdicts
// the builder emits are 'in sync' | 'drift' | 'check failed', or null).
ok( false === strpos( $mr_js, "'Version'" ), 'no sensor Version row (version lives on Deploy Status)' );
ok( false !== strpos( $mr_js, "mr.crawler_list && 'in sync' !== mr.crawler_list" ), 'the crawler-list verdict still paints when it is not in sync: drift must not go blind' );
ok( false !== strpos( $mr_js, 'color:#d29922' ), 'the crawler-list warning reuses the existing amber warning idiom' );

echo "\n── Site Views tile: one forecast line, Top pages list of 3 ──\n";
$views_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget-views.js' ) );
ok( false === strpos( $views_js, 'function forecastBlock' ), 'forecastBlock stays gone (its interval cried wolf on this site\'s volumes); one line replaces it' );
ok( false !== strpos( $views_js, 'forecastLine( payload.forecast )' ) && false !== strpos( $views_js, "' a day (estimate'" ) && false !== strpos( $views_js, "f.confidence === 'high'" ), '2026-10-10: one forecast line, said as an estimate, its spread only at measured high confidence (render pins: tests/desktop-mode-widget-views-delta.php)' );
ok( false === strpos( $views_js, "'Top pages'" ) && false === strpos( $views_js, 'payload.top_paths' ), '2026-11-14 (owner): Top pages moved to SN Reading; the tile no longer paints it' );
ok( false === strpos( $views_js, 'forecastBlock( payload.forecast )' ),
	'the widget no longer calls forecastBlock on payload.forecast' );

echo "\n── v11.11.4: Site Views tile glance rows (today / engaged) ──\n";
ok( false !== strpos( $views_js, "'Today so far'" ), 'tile renders a Today so far row' );
ok( false !== strpos( $views_js, 'payload.today' ), 'tile reads the additive today key' );
ok( 1 === preg_match( '/typeof payload\.today === \'number\'/', $views_js ),
	'today render is guarded on a number — an older cached payload without the key paints nothing' );
ok( false === strpos( $views_js, "'Engaged'" ) && false === strpos( $views_js, "'Visits'" ) && false === strpos( $views_js, "'Top sources'" ), '21.2.1: Engaged and Visits moved to SN Reading and Top sources to SN Audience; the tile paints none of them (the payload keeps the keys)' );
ok( false === strpos( $views_js, 'payload.top_mover' ) && false === strpos( $views_js, 'payload.bot_pct' ) && false === strpos( $views_js, "weekRows( payload.north_star )" ) && false === strpos( $views_js, 'ns.deep' ) && false === strpos( $views_js, 'ns.actions' ), 'SN Traffic paints no top mover, bot share, read 2+ pages or downloads outbound, and since 2026-11-14 its three north star rows (This week) are SN Reading\'s' );
ok( false === strpos( $views_js, 'innerHTML' ),
	'views tile never uses innerHTML — glance strings reach the DOM as textContent only' );

echo "\n── v10.43.0: the OpenStation compat prelude aliases both surfaces ──\n";
$compat_path = __DIR__ . '/../assets/desktop-mode-os-compat.js';
ok( file_exists( $compat_path ), 'assets/desktop-mode-os-compat.js exists' );
$compat_js = strip_js_comments( (string) file_get_contents( $compat_path ) );
ok( false !== strpos( $compat_js, 'window.desktopModeWidgets = widgets' ) && false !== strpos( $compat_js, 'window.openStationWidgets = widgets' ),
	'the widget-mount registry is aliased onto the SAME object under both names' );
ok( false !== strpos( $compat_js, 'window.wp.desktop = window.wp.os' ) && false !== strpos( $compat_js, 'window.wp.os = window.wp.desktop' ),
	'the public API namespace is aliased both directions (whichever the shell installed wins)' );

echo "\n── v10.43.0: the file-drop JS filter is dual-registered ──\n";
$dropzone_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-dropzone.js' ) );
ok( false !== strpos( $dropzone_js, "addFilter( 'desktop-mode.drop.files-detected'" ),
	'desktop-dropzone.js registers the pre-rename JS filter name' );
ok( false !== strpos( $dropzone_js, "addFilter( 'os.drop.files-detected'" ),
	'desktop-dropzone.js ALSO registers the post-#475 JS filter name (os.drop.files-detected — src/os-file-drop/hooks.ts:19)' );
ok( false !== strpos( $dropzone_js, 'WeakSet' ),
	'desktop-dropzone.js guards against a hypothetical double-fire delivering the same files array to both names' );

echo "\n── REJECT #11 MEDIUM: every widget file is self-sufficient — no reliance on the external prelude having run first ──\n";
// openstation_resolve_script_payload() (upstream payload.php:1371-1449)
// resolves only the handle's own src, never walks deps; server-sync/
// command-sync inject one bare <script src="..."> tag per URL. A mid-session
// shell activation under a post-rename shell can therefore load a widget
// file BEFORE assets/desktop-mode-os-compat.js ever runs, leaving
// window.openStationWidgets (the global upstream actually reads) empty even
// though the widget wrote to window.desktopModeWidgets. Each widget file
// must alias both globals onto the SAME object ITSELF, not depend on the
// external prelude.
foreach ( array_keys( $sn_widget_js ) as $file ) {
	$code = strip_js_comments( file_get_contents( __DIR__ . '/../assets/' . $file ) );
	ok( strpos( $code, 'window.desktopModeWidgets = window.desktopModeWidgets || {};' ) === false,
		"$file no longer uses the order-dependent single-name prologue" );
	ok( strpos( $code, 'window.openStationWidgets' ) !== false,
		"$file's own prologue aliases window.openStationWidgets — self-sufficient, does not rely on the external prelude" );
	ok( strpos( $code, 'window.desktopModeWidgets' ) !== false,
		"$file still writes window.desktopModeWidgets too (pre-rename line stays working)" );
}

echo "\n── REJECT #11 MEDIUM: desktop-mode.js's gate is self-sufficient under EITHER naming family ──\n";
// assets/desktop-mode.js:23's gate previously required window.wp.desktop
// specifically. Under a post-rename shell where the external compat prelude
// hasn't run yet (same lazy-injection gap as the widgets above), only
// window.wp.os exists and the whole file no-ops — every Cmd+K command dead
// until reload. The gate must accept EITHER name and self-alias so the
// unchanged window.wp.desktop.* call sites below it keep working.
$dm_gate_js = strip_js_comments( (string) file_get_contents( __DIR__ . '/../assets/desktop-mode.js' ) );
ok( strpos( $dm_gate_js, 'window.wp.os' ) !== false,
	'desktop-mode.js references window.wp.os — the gate no longer requires wp.desktop exclusively' );
ok( strpos( $dm_gate_js, 'window.wp.desktop = window.wp.desktop || window.wp.os' ) !== false
	|| 1 === preg_match( '/window\.wp\.desktop\s*=\s*window\.wp\.desktop\s*\|\|\s*window\.wp\.os/', $dm_gate_js ),
	'desktop-mode.js self-aliases window.wp.desktop from window.wp.os when only the post-#475 name exists — self-sufficient, not order-dependent on the external prelude' );

echo "\n── REJECT #11 LOW: the REST icon-URL belt dual-writes BOTH field keys ──\n";
// Desktop Mode's REST field KEY is 'desktop_mode_icon_url'; post-#475
// OpenStation renames the field itself to 'openstation_icon_url' — distinct
// from the 'desktop_mode_plugins_window_icon_url' FILTER dual-registered
// above, which feeds the field's own get_callback (its VALUE) but cannot
// rename the JSON KEY the REST response actually carries. The belt below
// only ever wrote the pre-rename key, so on a post-#475 install its
// "ALWAYS override" promise silently did nothing to the field the response
// actually returns.
if ( ! defined( 'SN_GH_PLUGIN_BASENAME' ) ) {
	define( 'SN_GH_PLUGIN_BASENAME', 'signal-and-noise-tools/signal-and-noise-tools.php' );
}
$icon_belt_cb = first_filter_cb( 'rest_prepare_plugin' );
ok( is_callable( $icon_belt_cb ), 'the rest_prepare_plugin icon-URL belt carries a callable' );

$item_ours = array( '_file' => SN_GH_PLUGIN_BASENAME );

$resp_dm = new WP_REST_Response( array( 'desktop_mode_icon_url' => 'https://ps.w.org/wrong/assets/icon.svg' ) );
call_user_func( $icon_belt_cb, $resp_dm, $item_ours, null );
$data_dm = $resp_dm->get_data();
ok( isset( $data_dm['desktop_mode_icon_url'] ) && false === strpos( $data_dm['desktop_mode_icon_url'], 'ps.w.org' ),
	'the pre-rename REST field key (desktop_mode_icon_url) is overridden to our canonical URL' );

$resp_os = new WP_REST_Response( array( 'openstation_icon_url' => 'https://ps.w.org/wrong/assets/icon.svg' ) );
call_user_func( $icon_belt_cb, $resp_os, $item_ours, null );
$data_os = $resp_os->get_data();
ok( isset( $data_os['openstation_icon_url'] ) && false === strpos( $data_os['openstation_icon_url'], 'ps.w.org' ),
	'REJECT #11 LOW: the post-#475 REST field key (openstation_icon_url) is ALSO overridden — the belt dual-writes both keys' );

echo "\n── v10.43.1 (REJECT #12): the inline DOM patch is REMOVED, not re-selectored ──\n";
// f2faa4b "fixed" the wp.org button hider's selector (a[href*=…] →
// wpd-button/os-button). Adversarial review proved that was ALSO dead: the
// Installed-view detail panel — button AND Name cells — renders inside an
// OPEN shadow root (WordPress/openstation src/ui/core/component.ts:88,
// wpd-table.ts:1404-1433), which a document.body-scoped querySelectorAll()
// cannot traverse and whose internal mutations a document.body-scoped
// MutationObserver never sees. The honest fix is removal, not a third
// selector. Fire the hook and prove nothing prints.
ob_start();
fire( 'admin_print_footer_scripts' );
$footer_html = ob_get_clean();
ok( false === strpos( $footer_html, 'id="sn-desktop-mode-installed-view-patch"' ),
	'the inline patch script no longer prints — admin_print_footer_scripts was removed wholesale' );
ok( '' === trim( $footer_html ), 'admin_print_footer_scripts now prints NOTHING for this surface' );

// Absence pins against the SOURCE FILE, not just the (now-empty) hook
// output — a re-add anywhere else in the file must still fail these.
ok( false === strpos( $dm_src, "querySelectorAll('wpd-button, os-button')" ),
	'the wpd-button/os-button custom-element loop stays gone — it was shadow-DOM unreachable, never a working fix' );
// NOT a bare `strpos($dm_src, 'a[href*="wordpress.org')` pin here: the
// replacement docblock above intentionally NAMES that original dead selector
// in prose, as history — a substring pin would collide with its own
// documentation. "no <script> tag prints" (above) already proves no code
// executes it; `.wpd-button` below stays a real pin because nothing in the
// new docblock's prose needs that exact class-selector spelling.
ok( false === strpos( $dm_src, '.wpd-button' ),
	'the old ".wpd-button" CLASS selector stays gone — wpd-button was always a TAG name, never a class' );
ok( false === strpos( $dm_src, "indexOf('WordPress.org')" ),
	'the visible-label match is gone — it shared the same document.body-scoped, shadow-blind query' );
ok( false === strpos( $dm_src, 'dataset.snHidden' ),
	'the hidden-button idempotency marker is gone with the loop it guarded' );
ok( false === strpos( $dm_src, 'new MutationObserver' ),
	'the document.body-scoped MutationObserver is gone — it could never see mutations inside the shadow root either' );

// The DOM Name-decode half chased the SAME shadow-rooted table (Name cells
// render alongside the button, same shadow root) — equally unreachable, and
// never the working fix. Removed too, rather than left running against text
// nodes it can never see.
ok( false === strpos( $dm_src, "LITERAL = 'Signal &amp; Noise Tools'" ),
	'the DOM Name-decode LITERAL constant is gone — it targeted the same unreachable shadow-rooted table' );
ok( false === strpos( $dm_src, "DECODED = 'Signal & Noise Tools'" ),
	'the DOM Name-decode DECODED constant is gone too' );
ok( false === strpos( $dm_src, 'n.textContent===LITERAL' ),
	'the DOM Name-decode leaf-node match-and-replace is gone' );
ok( false === strpos( $dm_src, "SLUG = 'signal-and-noise-tools'" ),
	'the unused SLUG var stays removed' );

echo "\n── v10.43.1: rest_prepare_plugin is the ONLY surviving Name/icon fix — pinned directly for the first time ──\n";
// This filter (inc/desktop-mode-integration.php, since v2.1.6/v2.1.7) was
// ALWAYS the working fix — it edits the REST payload on the wire, before
// Desktop Mode ever renders into its shadow-rooted table, so there is
// nothing for a DOM patch to reach or defend. It had zero coverage anywhere
// in this repo until now; with the dead DOM patch gone, it is the entire
// fix for this surface and earns real pins.
ok( isset( $GLOBALS['__filters']['rest_prepare_plugin'][10][0] ),
	'rest_prepare_plugin is registered at priority 10' );
$rpp_cb = $GLOBALS['__filters']['rest_prepare_plugin'][10][0];
ok( is_callable( $rpp_cb ), 'the rest_prepare_plugin callback is callable' );

// SN_GH_PLUGIN_BASENAME is already defined by the REST icon-URL belt block
// above (guarded define) — this section reuses the same constant.

// Wrong basename — scoping test. Must pass through completely untouched.
$other_res = new WP_REST_Response( array( 'name' => 'Foo &amp; Bar' ) );
$other_out = $rpp_cb( $other_res, array( '_file' => 'some-other-plugin/some-other-plugin.php' ), null );
ok( $other_out->get_data()['name'] === 'Foo &amp; Bar',
	'a DIFFERENT plugin\'s Name is left encoded/untouched — the filter is strictly basename-scoped' );
ok( $other_out->set_data_calls === 0, 'an out-of-scope response is never even written back' );

// Our plugin, dirty on every field: encoded Name, encoded Author, and an
// icon_url upstream already populated with ITS OWN (wrong-for-us) guess.
$item     = array( '_file' => SN_GH_PLUGIN_BASENAME );
$dirty_res = new WP_REST_Response( array(
	'name'                  => 'Signal &amp; Noise Tools',
	'author'                => 'Juan &amp; Team',
	'desktop_mode_icon_url' => 'https://ps.w.org/some-stale/icon.svg',
) );
$fixed = $rpp_cb( $dirty_res, $item, null );
$data  = $fixed->get_data();
ok( $data['name'] === 'Signal & Noise Tools',
	'our plugin\'s Name is decoded — the WORKING fix, never the removed DOM patch' );
ok( $data['author'] === 'Juan & Team', 'our plugin\'s Author is decoded too — same wp_kses-encoding path' );
ok( $data['desktop_mode_icon_url'] === plugins_url( 'assets/icon.svg', SNT_PATH . 'signal-and-noise-tools.php' ),
	'desktop_mode_icon_url is unconditionally overridden with our own canonical icon (v2.1.7 always-override fix), even though upstream had already populated it' );
ok( $fixed->set_data_calls === 1, 'a dirty response is written back exactly once' );

// Already-clean response (nothing encoded, icon already canonical) — the
// dirty flag must skip the write entirely, not just happen to look right.
// v10.43.0 dual-writes BOTH the pre-rename and post-#475 icon-URL keys
// (see the REJECT #11 LOW belt test above) — a truly clean fixture must
// carry both already-canonical, or the openstation_icon_url half alone
// trips the dirty flag and this pin goes false-negative.
$canonical_icon = plugins_url( 'assets/icon.svg', SNT_PATH . 'signal-and-noise-tools.php' );
$clean_res = new WP_REST_Response( array(
	'name'                  => 'Signal & Noise Tools',
	'desktop_mode_icon_url' => $canonical_icon,
	'openstation_icon_url'  => $canonical_icon,
) );
$clean_out = $rpp_cb( $clean_res, $item, null );
ok( $clean_out->get_data()['name'] === 'Signal & Noise Tools', 'an already-clean Name round-trips unchanged' );
ok( $clean_out->set_data_calls === 0, 'an already-clean response is never re-written — the dirty flag prevents a wasted set_data() call' );


// ── v11.29.1: the localize carrier must be ENQUEUED, not just registered ────
// wp_localize_script attaches data to a HANDLE; WordPress prints it only when
// that handle is enqueued. Nothing enqueued 'sn-desktop-mode' — it was left to
// be pulled in as a dependency, and upstream's resolver never walks deps. The
// result, seen live after an OpenStation reinstall: every ability-fed widget
// kept working while every localize-fed one went blank at once.
ok( in_array( 'sn-desktop-mode', $GLOBALS['__enqueued'], true ),
	'THE LOCALIZE CARRIER IS ENQUEUED — window.snDesktopData cannot print otherwise' );
// Review on #2023: the shell confirm dialog's readable ink rides with it, so a
// danger confirm opened with no S&N window (SN: Full reset) still reads.
ok( in_array( 'snt-confirm-ink', $GLOBALS['__enqueued_styles'], true ), 'the confirm dialog ink sheet is enqueued on the shell with the commands' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
