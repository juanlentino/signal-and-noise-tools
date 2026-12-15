<?php
/**
 * Standalone tests for the sn_metrics consolidated ability (v13.1.0):
 * signal-noise/sn-metrics. Sectioned batch over the three readership reads,
 * registered new-alongside-old.
 *
 * Stub-fidelity notes: same harness as tests/abilities-sn-status.php — the
 * REAL dispatch sequence and input gates run against source stand-ins. The
 * load-bearing pin here is arg SCOPING: forwarding `class` to
 * analytics_events would trip its additionalProperties:false at the source
 * and kill a healthy section — the R1 bug's mirror image.
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code = $code; $this->message = $message; $this->data = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data( $code = '' ) { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $x ) { return $x instanceof WP_Error; } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }

$GLOBALS['__test_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['__test_actions'][ $tag ][] = $cb; return true; }
}

class SN_Test_Fact_Ability {
	private $perm; private $result; private $calls_with = array();
	public function __construct( $perm, $result ) { $this->perm = $perm; $this->result = $result; }
	public function prepare_input( $args = null ) { return $args; } // core 7.2: the doors prepare before they ask for permission.
	public function check_permissions( $args = null ) { return $this->perm; }
	public function execute( $args = null ) { $this->calls_with[] = $args; return $this->result; }
	public function last_call_args() { return end( $this->calls_with ); }
}

$GLOBALS['__abilities'] = array();
if ( ! function_exists( 'wp_get_ability' ) ) { function wp_get_ability( $name ) { return $GLOBALS['__abilities'][ $name ] ?? null; } }

$GLOBALS['__registered'] = array();
if ( ! function_exists( 'wp_register_ability' ) ) {
	function wp_register_ability( $slug, $args ) { $GLOBALS['__registered'][ $slug ] = $args; return true; }
}

require __DIR__ . '/../inc/abilities-sn-site-facts.php'; // owns snt_sn_site_facts_dispatch()
require __DIR__ . '/../inc/abilities-sn-metrics.php';
require __DIR__ . '/../inc/sn-metrics-analytics-vocab.php'; // snt_mq_validate(), pure

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "sn_metrics (consolidated) — plugin v13.1.0\n\n";

// ─── Section map ───
$map = snt_sn_metrics_map();
$expected_map = array(
	'analytics_summary' => 'signal-noise/get-analytics-summary',
	'analytics_events'  => 'signal-noise/get-analytics-events',
	'rss_stats'         => 'signal-noise/get-rss-stats',
	// v13.44.0 — ADDITIVE. Nothing renamed, nothing moved; the three original
	// sources keep their positions and this pin still asserts the WHOLE map,
	// so a silent reshuffle is as loud as a silent addition.
	'machine_readers'   => 'signal-noise/get-machine-readers-summary',
	'analytics_top_content' => 'signal-noise/get-analytics-top-content',
	'404_log'           => 'signal-noise/get-404-log',
	// 20.4.0, appended: the dashboard's other readings and a query.
	'analytics_sources'   => 'signal-noise/get-analytics-sources',
	'analytics_series'    => 'signal-noise/get-analytics-series',
	'analytics_geography' => 'signal-noise/get-analytics-geography',
	'analytics_devices'   => 'signal-noise/get-analytics-devices',
	'analytics_journeys'  => 'signal-noise/get-analytics-journeys',
	'analytics_query'     => 'signal-noise/analytics-query',
	'analytics_rows'      => 'signal-noise/analytics-rows',
	'analytics_vitals'    => 'signal-noise/get-analytics-vitals',
	'analytics_fields'    => 'signal-noise/analytics-fields',
	'analytics_sessions'  => 'signal-noise/analytics-sessions',
	'bot_signals_flagged' => 'signal-noise/bot-signals-flagged', // 2026-11-11, appended: the flagged human visitor-days.
	'relay_networks'      => 'signal-noise/relay-networks', // 2026-11-22, appended: the ASNs behind the relay rule's network names.
);
ok( $expected_map === $map, 'the map matches its sources exactly, in a pinned order' );

// ─── Registration ───
foreach ( $GLOBALS['__test_actions']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }
$reg = $GLOBALS['__registered']['signal-noise/sn-metrics'] ?? null;
ok( is_array( $reg ), 'sn-metrics registers on wp_abilities_api_init' );
ok( ( $reg['input_schema']['properties']['sections']['items']['enum'] ?? null ) === array_keys( $map ), 'the input enum IS the map keys' );
ok( 30 === ( $reg['input_schema']['properties']['range']['default'] ?? null ) && 'human' === ( $reg['input_schema']['properties']['class']['default'] ?? null ), 'range/class defaults mirror the sources (30, human)' );
$range_type = $reg['input_schema']['properties']['range']['type'] ?? null;
ok( is_array( $range_type ) && in_array( 'string', $range_type, true ) && in_array( 'integer', $range_type, true ), 'range accepts string|integer, matching the source union' );
ok( ! isset( $reg['input_schema']['properties']['range']['enum'] ), 'range carries NO enum — the sources own their accepted value sets' );
ok( true === ( $reg['meta']['annotations']['readonly'] ?? null ), 'annotated readonly' );

// ─── Input gates ───
$r = snt_ability_sn_metrics( array( 'sections' => array() ) );
ok( is_wp_error( $r ) && 'snt_metrics_empty' === $r->get_error_code(), 'empty sections → snt_metrics_empty' );
$r = snt_ability_sn_metrics( array( 'sections' => array( 'rss_stats', 'nope' ) ) );
ok( is_wp_error( $r ) && 'snt_metrics_unknown' === $r->get_error_code() && false !== strpos( $r->get_error_message(), 'nope' ), 'unknown section → named refusal' );

// ─── THE ARG-SCOPING PIN (R1's mirror image) ───
foreach ( $expected_map as $section => $slug ) {
	$GLOBALS['__abilities'][ $slug ] = new SN_Test_Fact_Ability( true, array( 'section' => $section ) );
}
$r = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_summary', 'analytics_events', 'rss_stats' ), 'range' => 90, 'class' => 'bot' ) );
ok( ! is_wp_error( $r ) && true === $r['ok'], 'a full request succeeds' );
ok( array( 'range' => 90, 'class' => 'bot' ) === $GLOBALS['__abilities'][ $expected_map['analytics_summary'] ]->last_call_args(), 'analytics_summary receives range AND class' );
ok( array( 'range' => 90 ) === $GLOBALS['__abilities'][ $expected_map['analytics_events'] ]->last_call_args(), 'analytics_events receives range ONLY — class must never reach its additionalProperties:false schema' );
ok( array() === $GLOBALS['__abilities'][ $expected_map['rss_stats'] ]->last_call_args(), 'rss_stats receives no args at all' );

// ─── Defaults flow when args are omitted ───
$r = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_summary' ) ) );
ok( array( 'range' => 30, 'class' => 'human' ) === $GLOBALS['__abilities'][ $expected_map['analytics_summary'] ]->last_call_args(), 'omitted args dispatch as the documented defaults (30, human)' );

// ─── Parity + degradation ───
$summary_payload = array( 'views' => 1234, 'pageview_visits' => 456, 'time_avg_per_view' => 38690 );
$GLOBALS['__abilities'][ $expected_map['analytics_summary'] ] = new SN_Test_Fact_Ability( true, $summary_payload );
$GLOBALS['__abilities'][ $expected_map['analytics_events'] ]  = new SN_Test_Fact_Ability( false, array( 'x' => 1 ) );
unset( $GLOBALS['__abilities'][ $expected_map['rss_stats'] ] );
$r = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_summary', 'analytics_events', 'rss_stats' ) ) );
ok( $summary_payload === $r['sections']['analytics_summary'], 'parity: the summary payload rides through unreshaped (ms stay ms — presentation is the caller\'s job)' );
ok( array( 'error' => 'unavailable' ) === $r['sections']['analytics_events'], 'refused source degrades to {error:unavailable}' );
ok( array( 'error' => 'unavailable' ) === $r['sections']['rss_stats'], 'unregistered source degrades the same way' );

echo "\nGroup: v13.44.0 sections\n";
$map = snt_sn_metrics_map();
// The gap that forced a wp eval dead-end on 2026-08-30: NO MCP tool exposed
// machine reads at all, the identity fold (v13.43.0) included.
ok( 'signal-noise/get-machine-readers-summary' === ( $map['machine_readers'] ?? null ),
	'machine_readers routes to the machine-readers summary ability' );
ok( 'signal-noise/get-analytics-top-content' === ( $map['analytics_top_content'] ?? null ),
	'analytics_top_content routes to the top-content ability — its two siblings were already sections' );
ok( 'signal-noise/get-404-log' === ( $map['404_log'] ?? null ),
	'404_log routes to the 404 log ability' );

// The sensor clamps 1..90 and holds ~32 days, while range accepts
// 7|14|30|90|365|all — so 365 and all are UNREACHABLE for machine_readers. A
// caller must learn that from the schema, never from a surprising number.
$sn_rd = (string) ( $reg['input_schema']['properties']['range']['description'] ?? '' );
ok( false !== strpos( $sn_rd, 'machine_readers' ), 'the range description names machine_readers and its clamp' );
ok( false !== strpos( $sn_rd, '1-90' ), 'and states the range the sensor actually enforces' );

// #1193: machine_readers, analytics_top_content, and 404_log were added to
// the MAP (:100-105) but never given a row in $args_by_section, so
// dispatching them warned "Undefined array key" and ran at whatever default
// snt_sn_site_facts_dispatch()'s $ability->execute(null-ish) happened to use
// instead of the caller's `range`. Their sources take `days`, not `range`.
$GLOBALS['__abilities'][ $expected_map['machine_readers'] ]       = new SN_Test_Fact_Ability( true, array() );
$GLOBALS['__abilities'][ $expected_map['analytics_top_content'] ] = new SN_Test_Fact_Ability( true, array() );
$GLOBALS['__abilities'][ $expected_map['404_log'] ]               = new SN_Test_Fact_Ability( true, array() );
$r = snt_ability_sn_metrics( array(
	'sections' => array( 'machine_readers', 'analytics_top_content', '404_log' ),
	'range'    => 7,
) );
ok( ! is_wp_error( $r ), 'dispatching the v13.44.0 sections does not error' );
ok( array( 'days' => 7 ) === $GLOBALS['__abilities'][ $expected_map['machine_readers'] ]->last_call_args(), 'machine_readers receives range AS days (its own schema key)' );
ok( array( 'limit' => 5, 'range' => 7, 'class' => 'human' ) === $GLOBALS['__abilities'][ $expected_map['analytics_top_content'] ]->last_call_args(), '(changed 20.4.0) analytics_top_content receives range, class and its own default limit of 5' );
ok( array() === $GLOBALS['__abilities'][ $expected_map['404_log'] ]->last_call_args(), '404_log receives no args — its schema declares none' );
$GLOBALS['__abilities'][ $expected_map['bot_signals_flagged'] ] = new SN_Test_Fact_Ability( true, array() );
snt_ability_sn_metrics( array( 'sections' => array( 'bot_signals_flagged' ), 'range' => 90, 'class' => 'bot' ) );
ok( array( 'days' => 90 ) === $GLOBALS['__abilities'][ $expected_map['bot_signals_flagged'] ]->last_call_args(), 'bot_signals_flagged receives range AS days and no class (it reads presumed humans only)' );
$GLOBALS['__abilities'][ $expected_map['relay_networks'] ] = new SN_Test_Fact_Ability( true, array() );
snt_ability_sn_metrics( array( 'sections' => array( 'relay_networks' ), 'range' => 90, 'class' => 'bot' ) );
ok( array( 'days' => 90 ) === $GLOBALS['__abilities'][ $expected_map['relay_networks'] ]->last_call_args(), 'relay_networks receives range AS days and no class (it lists every stored class)' );

// 20.4.0: a bad query fails the WHOLE call (422) before dispatch, because the
// dispatch would fold the refusal into {error:"unavailable"} and read a typo as an outage.
$GLOBALS['__abilities']['signal-noise/analytics-query'] = new SN_Test_Fact_Ability( true, array( 'rows' => array() ) );
$bad = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_query' ), 'query' => array( 'dimensions' => array( 'country', 'path' ) ) ) );
ok( is_wp_error( $bad ) && false === $GLOBALS['__abilities']['signal-noise/analytics-query']->last_call_args(), 'a bad query refuses the call and never reaches the source' );
$good = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_query' ), 'range' => 7, 'class' => 'bot', 'query' => array( 'dimensions' => array( 'day', 'country' ) ) ) );
ok( ! is_wp_error( $good ) && array( 'dimensions' => array( 'day', 'country' ), 'range' => 7, 'class' => 'bot' ) === $GLOBALS['__abilities']['signal-noise/analytics-query']->last_call_args(), 'a good query reaches the source with the top-level range and class' );

// The machine-readers series reaches the local door too (2026-10-10), as the remote twin takes it.
snt_ability_sn_metrics( array( 'sections' => array( 'machine_readers' ), 'range' => 7, 'series' => 'day' ) );
ok( array( 'days' => 7, 'series' => 'day' ) === $GLOBALS['__abilities'][ $expected_map['machine_readers'] ]->last_call_args(), 'series "day" reaches machine_readers beside days' );
snt_ability_sn_metrics( array( 'sections' => array( 'machine_readers' ), 'range' => 7 ) );
ok( array( 'days' => 7 ) === $GLOBALS['__abilities'][ $expected_map['machine_readers'] ]->last_call_args(), 'without series, machine_readers receives exactly what it did before' );
$bad_series = snt_ability_sn_metrics( array( 'sections' => array( 'machine_readers' ), 'series' => 'week' ) );
ok( is_wp_error( $bad_series ) && 'ability_invalid_input' === $bad_series->get_error_code(), 'a series other than "day" fails the call rather than reading as an outage' );
ok( array( 'day' ) === ( $reg['input_schema']['properties']['series']['enum'] ?? null ), 'the input schema declares series as enum ["day"]' );

// 2026-11-01: the sessions read takes its window and paging through `sessions`, class from the top level.
$GLOBALS['__abilities'][ $expected_map['analytics_sessions'] ] = new SN_Test_Fact_Ability( true, array() );
snt_ability_sn_metrics( array( 'sections' => array( 'analytics_sessions' ), 'class' => 'bot', 'sessions' => array( 'hours' => 3, 'page' => 2 ) ) );
ok( array( 'hours' => 3, 'page' => 2, 'class' => 'bot' ) === $GLOBALS['__abilities'][ $expected_map['analytics_sessions'] ]->last_call_args(), 'sessions {hours, page} reaches the sessions read, with the top-level class' );
// 2026-11-01: a window the sessions or rows read would refuse fails the call before dispatch,
// as a bad query does, instead of reading as {error:"unavailable"}.
if ( ! function_exists( 'snt_analytics_sessions_check' ) ) {
	function snt_analytics_sessions_check( array $in ) { return '2099-01-01' === ( $in['from'] ?? '' ) ? new WP_Error( 'ability_invalid_input', 'from is after today', array( 'status' => 400 ) ) : array(); }
	function snt_arows_validate( $q, $local = false ) { return $q; }
	function snt_arows_resolve( array $q ) { return '2099-01-01' === ( $q['from'] ?? '' ) ? new WP_Error( 'ability_invalid_input', 'from is after today', array( 'status' => 400 ) ) : array(); }
}
$GLOBALS['__abilities'][ $expected_map['analytics_sessions'] ] = new SN_Test_Fact_Ability( true, array() );
$late = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_sessions' ), 'sessions' => array( 'from' => '2099-01-01' ) ) );
ok( is_wp_error( $late ) && 400 === $late->get_error_data()['status'] && false === $GLOBALS['__abilities'][ $expected_map['analytics_sessions'] ]->last_call_args(), 'a sessions window the read refuses fails the call and never reaches the source' );
$GLOBALS['__abilities'][ $expected_map['analytics_rows'] ] = new SN_Test_Fact_Ability( true, array() );
$late = snt_ability_sn_metrics( array( 'sections' => array( 'analytics_rows' ), 'rows' => array( 'dimensions' => array( 'city' ), 'from' => '2099-01-01', 'to' => '2099-01-02' ) ) );
ok( is_wp_error( $late ) && false === $GLOBALS['__abilities'][ $expected_map['analytics_rows'] ]->last_call_args(), 'a rows window the planner refuses fails the call and never reaches the source' );
snt_ability_sn_metrics( array( 'sections' => array( 'analytics_sessions' ), 'sessions' => array( 'hours' => 2 ) ) );
ok( array( 'hours' => 2, 'class' => 'human' ) === $GLOBALS['__abilities'][ $expected_map['analytics_sessions'] ]->last_call_args(), 'a window the read accepts still reaches it unchanged' );
// Every key the dispatch reads from the caller's input is one its schema declares
// (additionalProperties is false, so an undeclared key is refused before dispatch).
preg_match_all( '/\$input\[\'([a-z_]+)\'\]/', (string) file_get_contents( dirname( __DIR__ ) . '/inc/abilities-sn-metrics.php' ), $read_keys );
$undeclared = array_values( array_diff( array_unique( $read_keys[1] ), array_keys( $reg['input_schema']['properties'] ?? array() ) ) );
ok( array() !== $read_keys[1] && array() === $undeclared, 'every input key the dispatch reads is declared in the schema' . ( $undeclared ? ': missing ' . implode( ', ', $undeclared ) : '' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
