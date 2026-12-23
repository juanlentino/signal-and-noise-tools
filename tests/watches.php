<?php
/**
 * Watches: the things that come due later, and stay quiet until they do.
 *
 * A routine fires on a clock whether or not it has anything to say, and a daily
 * message that usually says "nothing yet" trains its reader to stop opening it.
 * So a watch is SILENT until ripe, and ripens on a STATE wherever one exists —
 * a date only where nothing can be measured.
 *
 * @since 13.90.0
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$GLOBALS['__shape'] = null;
$GLOBALS['__drift'] = null;
function sn_shape_stability( $subject, $now ) { return $GLOBALS['__shape']; }
function snt_gsc_position_drift() { return $GLOBALS['__drift']; }
$GLOBALS['__ipv6'] = null;
function snt_ipv6_criterion_stored() { return $GLOBALS['__ipv6']; }
if ( ! defined( 'SN_PROV_INTEGRITY_OPT' ) ) { define( 'SN_PROV_INTEGRITY_OPT', 'sn_prov_integrity' ); }
$GLOBALS['__integrity'] = null;
function get_option( $k, $d = false ) { return null === $GLOBALS['__integrity'] ? $d : $GLOBALS['__integrity']; }

// 16.8.0: the guard watch reads the registry state; the harness says "not initialised" so the list read never ripens by accident.
if ( ! function_exists( 'did_action' ) ) { function did_action( $h ) { return 0; } }
require __DIR__ . '/../inc/watches.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; }
}
/** Is a given watch id in the ripe list? */
function has_id( $rows, $id ) {
	foreach ( $rows as $r ) { if ( $id === $r['id'] ) { return $r; } }
	return null;
}

echo "watches (v13.90.0)\n\n";

$BEFORE = strtotime( '2026-09-05 12:00:00 UTC' );
$AFTER  = strtotime( '2026-09-30 12:00:00 UTC' );

// --- SILENCE is the default -----------------------------------------------
$GLOBALS['__shape'] = array( 'state' => 'settling', 'reason' => '3.1 of 7 days, 20 of 24 readings' );
$GLOBALS['__drift'] = array();
ok( array() === snt_watches_ripe( $BEFORE ),
	'nothing ripe means an EMPTY list — a watch with nothing to say says nothing' );

// --- a STATE ripens it, not a date ----------------------------------------
// The shape watch carries no due date at all: it ripens when the ledger says
// settled, whenever that is. A date here would be a reminder someone has to
// honour rather than a fact the site notices.
$GLOBALS['__shape'] = array( 'state' => 'settled', 'reason' => 'unchanged across 26 readings over 7.4 days' );
$rows = snt_watches_ripe( $BEFORE );
$w = has_id( $rows, 'reader_anomalies_twin' );
ok( null !== $w, 'the twin watch ripens on STATE, before any date has passed' );
ok( false !== strpos( (string) $w['note'], '26 readings' ), 'and carries the ledger\'s own reason, not a restatement' );
ok( '' === (string) $w['due'] && empty( $w['date_only'] ), 'it declares no due date — there is nothing to wait for but the state' );

// --- an unreadable watch is NEVER ripe ------------------------------------
$GLOBALS['__shape'] = null;
ok( null === has_id( snt_watches_ripe( $BEFORE ), 'reader_anomalies_twin' ),
	'a ledger that cannot answer leaves the watch quiet — absence of evidence is not a finding' );

// --- notes_drift_reread retired 2026-10-11 ---------------------------------
ok( ! in_array( 'notes_drift_reread', array_column( snt_watches(), 'id' ), true ) && ! function_exists( 'snt_watch_ripe_notes_drift' ), 'notes_drift_reread is retired: /notes measured with no drift a month past its date, so it was sample noise' );

// --- date-only watches ripen on their date and STAY ripe ------------------
$GLOBALS['__drift'] = array();
// (search_coverage_reread retired 2026-09-14, answered; wave4_telemetry, due
// 2026-12-26 since its third read on 2026-11-25, carries the date-only pins.)
$WAVE4_AFTER = strtotime( '2026-12-27 12:00:00 UTC' );
ok( null === has_id( snt_watches_ripe( $AFTER ), 'wave4_telemetry' ), 'a date-only watch is quiet before its date' );
ok( null === has_id( snt_watches_ripe( strtotime( '2026-10-26 12:00:00 UTC' ) ), 'wave4_telemetry' ), 'the old date no longer ripens it (moved to 2026-11-25 after the second read)' );
ok( null === has_id( snt_watches_ripe( strtotime( '2026-11-26 12:00:00 UTC' ) ), 'wave4_telemetry' ), 'nor does 2026-11-25 (moved to 2026-12-26 after the third read)' );
// Hunt 2026-10-25: the site's midnight, not UTC's (UTC midnight is 7 PM the
// evening before in New York).
function wp_timezone() { return new DateTimeZone( 'America/New_York' ); }
ok( null === has_id( snt_watches_ripe( strtotime( '2026-12-26 03:00:00 UTC' ) ), 'wave4_telemetry' ), 'quiet at 10 PM New York time on the 25th, though UTC already reads the 26th' );
ok( null !== has_id( snt_watches_ripe( strtotime( '2026-12-26 05:30:00 UTC' ) ), 'wave4_telemetry' ), 'ripe after midnight New York time on the 26th' );
ok( PHP_INT_MAX === snt_watch_due_ts( 'not-a-date' ), 'an unreadable due date never ripens' );
$w = has_id( snt_watches_ripe( $WAVE4_AFTER ), 'wave4_telemetry' );
ok( null !== $w && ! empty( $w['date_only'] ), 'and ripens after it, FLAGGED as date-only so a reader knows nothing was measured' );
ok( null === has_id( snt_watches_ripe( $AFTER ), 'search_coverage_reread' ), 'search_coverage_reread is retired: its question was answered, a clock is not a finding' );

// --- the IPv6 criterion: only ONE decision means act ----------------------
// The gauge names its own decision, which is why this is a state watch and not
// a date. Every withhold_* is a live, correct answer and must never surface.
$GLOBALS['__ipv6'] = null;
ok( null === has_id( snt_watches_ripe( $AFTER ), 'ipv6_build_ranges' ),
	'nothing stored leaves it quiet — not measured is not "the criterion says no"' );

$GLOBALS['__ipv6'] = array( 'decision' => 'withhold_unfinished_window', 'reason' => 'this window holds 10 and 196' );
ok( null === has_id( snt_watches_ripe( $AFTER ), 'ipv6_build_ranges' ),
	'a withhold decision is a live, correct answer — it does NOT surface as due' );

$GLOBALS['__ipv6'] = array( 'decision' => 'build_ranges', 'reason' => '45.4% over 30 days, 22 days covered' );
$w = has_id( snt_watches_ripe( $AFTER ), 'ipv6_build_ranges' );
ok( null !== $w, 'build_ranges — the one decision that means act — ripens it' );
ok( false !== strpos( (string) $w['note'], '22 days covered' ),
	'and it carries the gauge\'s OWN reason, which is what the build needs' );
$GLOBALS['__ipv6'] = null;

// --- a watch nobody can TEST is never ripe --------------------------------
// Unreachable against the real registry (every row is well-formed), which is
// exactly why it is injected: an unreachable guard is an untested one.
$bad = array(
	array( 'id' => 'no_callback', 'label' => 'x', 'why' => 'w', 'read' => 'r', 'date_only' => false, 'due' => '', 'ripe' => '' ),
	array( 'id' => 'missing_fn', 'label' => 'y', 'why' => 'w', 'read' => 'r', 'date_only' => false, 'due' => '', 'ripe' => 'snt_watch_that_does_not_exist' ),
	array( 'id' => 'dateless_date_only', 'label' => 'z', 'why' => 'w', 'read' => 'r', 'date_only' => true, 'due' => '' ),
);
ok( array() === snt_watches_ripe( $AFTER, $bad ),
	'a watch with no test, a missing callback, or date-only with no date is NEVER ripe' );

// And a well-formed injected row still ripens, so the assertion above is not
// passing because injection is broken.
$good = array( array( 'id' => 'ok', 'label' => 'l', 'why' => 'w', 'read' => 'r', 'date_only' => true, 'due' => '2026-01-01' ) );
ok( 1 === count( snt_watches_ripe( $AFTER, $good ) ),
	'VACUITY GUARD: injection works — a valid row through the same path IS ripe' );

// --- every row is answerable ----------------------------------------------
// A watch nobody can act on is a note, not a watch.
foreach ( snt_watches() as $watch ) {
	ok( '' !== (string) ( $watch['read'] ?? '' ) && '' !== (string) ( $watch['why'] ?? '' ),
		'watch "' . $watch['id'] . '" says WHERE to look and WHY it matters' );
	ok( ! empty( $watch['date_only'] ) xor '' !== (string) ( $watch['ripe'] ?? '' ),
		'watch "' . $watch['id'] . '" is either date-only or state-tested, never both and never neither' );
}


echo "\nGroup: the two 7.2-roadmap watches (16.6.1)\n";
// 2026-11-17: ripens on Core's code, not the version (7.2 RC1 still wipes).
$rc1 = 'if ( true !== _wp_connectors_is_ai_api_key_valid( $value, $connector_id ) ) {' . "\n\t\t\t\t" . 'update_option( $setting_name, \'\' );';
$w = snt_watch_ripe_65551( array(), 0, $rc1 );
ok( false === $w['ripe'] && false !== strpos( $w['note'], '65551' ), 'with 7.2 RC1\'s wiping line the connector watch stays quiet and says why' );
$w = snt_watch_ripe_65551( array(), 0, str_replace( 'true !==', 'false ===', $rc1 ) );
ok( true === $w['ripe'] && false !== strpos( $w['note'], 'retire' ), 'once only a definite false blanks the key, it ripens' );
ok( false === snt_watch_ripe_65551( array(), 0, '' )['ripe'], 'an unreadable Core never ripens it' );
ok( '' === snt_watch_core_function_source( 'sn_no_such_function_65551' ), 'a missing Core function reads as empty source' );
$rc1_file = getenv( 'SNT_WP_HTML_API' ) ? dirname( getenv( 'SNT_WP_HTML_API' ) ) . '/connectors.php' : '';
if ( '' !== $rc1_file && is_readable( $rc1_file ) && false !== strpos( (string) file_get_contents( $rc1_file ), '_wp_connectors_rest_settings_dispatch' ) ) {
	ok( false === snt_watch_ripe_65551( array(), 0, (string) file_get_contents( $rc1_file ) )['ripe'], 'the core connectors.php on this machine still wipes (quiet)' );
}
$ad = static function ( $v ) { return snt_watch_ripe_mcp_adapter( array(), 0, $v ); };
ok( false === $ad( '' )['ripe'] && false !== strpos( $ad( '' )['note'], 'no adapter' ) && false !== strpos( $ad( '' )['note'], 'WordPress.org' ), 'no adapter on the site: quiet, and the note says what the port waits on' );
// 2026-12-23: due on a version the suites have not run against. The one they ran against has its answer.
preg_match( '/^version="([^"]+)"$/m', (string) file_get_contents( dirname( __DIR__ ) . '/tools/fetch-mcp-adapter-test.sh' ), $pin );
$pin = $pin[1] ?? 'no pin';
ok( defined( 'SNT_MCP_ADAPTER_TESTED' ) && $pin === constant( 'SNT_MCP_ADAPTER_TESTED' ), 'the watch compares with the adapter version the CI suites run against: SNT_MCP_ADAPTER_TESTED and the pin move together' );
ok( false === $ad( $pin )['ripe'] && false === $ad( '0.6.1' )['ripe'] && false !== strpos( $ad( $pin )['note'], $pin ), 'the tested version and any earlier one are quiet, and the note names the tested version' );
ok( true === $ad( $pin . '.1' )['ripe'] && true === $ad( '1.0.0' )['ripe'] && false !== strpos( $ad( '1.0.0' )['note'], '1.0.0' ) && false !== strpos( $ad( '1.0.0' )['note'], $pin ), 'a later version ripens it (a core copy included), and the note names both' );
$ids = array_column( snt_watches(), 'id' );
ok( in_array( 'connector_key_wipe_65551', $ids, true ) && in_array( 'mcp_adapter_read_door', $ids, true ), 'both watches are registered' );
// The watch records, as dated facts, why the live move waits.
$mcp_why = (string) array_column( snt_watches(), 'why', 'id' )['mcp_adapter_read_door'];
ok( false !== strpos( $mcp_why, 'As of 2026-12-21, against adapter ' . $pin . ':' ) && false !== strpos( $mcp_why, 'parity is tested in CI against the pinned adapter' ), 'the adapter watch dates its facts and names the pinned version CI tests parity against' );
ok( false !== strpos( $mcp_why, '(a) flattens a WP_Error from the transport permission callback' ) && false !== strpos( $mcp_why, '(b) requires a session for every legacy call' ) && false !== strpos( $mcp_why, '(c) cannot return an invalid-arguments protocol error (-32602) from a tool handler' ) && false !== strpos( $mcp_why, 'the write door shares the transport' ), 'it names the three things the live move waits on, and that the write door is why they matter' );
ok( false !== strpos( $mcp_why, 'Worth revisiting when any of these changes upstream' ) && is_file( __DIR__ . '/mcp-adapter-parity-on-adapter.php' ) && is_file( __DIR__ . '/mcp-adapter-differences-on-adapter.php' ) && false !== strpos( $mcp_why, 'tests/mcp-adapter-differences-on-adapter.php' ), 'it says when to look again, and the two suites it names exist' );
ok( false !== strpos( $mcp_why, 'Ripe when the adapter active on this site is later than the version the CI suites run against' ) && 'snt_watch_ripe_mcp_adapter' === array_column( snt_watches(), 'ripe', 'id' )['mcp_adapter_read_door'], 'and its sentence says what the ripeness rule does' );
// #1625: the Secrets API watch ripens on the function AND a 7.2 release
// candidate (2026-10-25: wait for RC), never the clock. On 2026-10-31 the
// function existed on a 7.1.4 site, from something other than core.
ok( in_array( 'secrets_api_keyring_storage', $ids, true ), 'the Secrets API keyring watch is registered (#1625)' );
// 2026-12-08: the version stopped being proof. 7.2.0 shipped without the
// Secrets API (pulled at RC1), the feature plugin kept wp_set_secret defined,
// and the live 7.2.0 site read ripe. Only a definition in core's wp-includes
// counts now. ABSPATH is '/' in this suite, so core's file is /wp-includes/....
$core_file   = '/wp-includes/secrets.php';
$plugin_file = '/wp-content/plugins/secrets-api/includes/functions.php';
$sec = static fn( $exists, $v, $f = '/wp-includes/secrets.php' ) => snt_watch_ripe_secrets_api( array(), 0, $exists, $v, $f )['ripe'];
ok( false === $sec( false, '7.2' ) && true === $sec( true, '7.2' ), 'it is pending without wp_set_secret and ripe with core\'s on 7.2' );
ok( false === $sec( true, '7.1.4' ) && false === $sec( true, '7.2-beta1' ) && false === $sec( true, '7.2-alpha-61234' ), 'wp_set_secret before a 7.2 release candidate (7.1.4, a beta, trunk) is not ripe' );
ok( true === $sec( true, '7.2-RC1' ) && true === $sec( true, '7.2.1' ), 'a 7.2 release candidate or later with core\'s wp_set_secret is ripe' );
ok( false === $sec( true, '' ), 'an unreadable WordPress version is not ripe' );
ok( false !== strpos( snt_watch_ripe_secrets_api( array(), 0, true, '7.1.4' )['note'], 'release candidate' ), 'the early case says why it waits' );
ok( false === snt_watch_ripe_secrets_api( array(), 0 )['ripe'], 'on this machine (no wp_set_secret) it reads pending' );
$v = snt_watch_ripe_secrets_api( array(), 0, true, '7.2', $plugin_file );
ok( false === $v['ripe'], 'the live 7.2.0 case: wp_set_secret from a plugin is NOT ripe, whatever the version' );
ok( false !== strpos( $v['note'], 'wp-content/plugins/secrets-api' ) && false !== strpos( $v['note'], 'not core' ) && false === strpos( $v['note'], 'includes/functions.php' ), 'the note names the plugin directory, says it is not core, and stops there: ' . $v['note'] );
ok( false === $sec( true, '7.2', '' ) && false !== strpos( snt_watch_ripe_secrets_api( array(), 0, true, '7.2', '' )['note'], 'could not be read' ), 'an unreadable definition site is not ripe, and says so' );
ok( false === $sec( true, '7.2', '/wp-content/mu-plugins/wp-includes/secrets.php' ), 'a plugin path that merely contains wp-includes is not core' );
ok( false === $sec( true, '7.2', '/srv/elsewhere/wp-includes/secrets.php' ) && 'outside the WordPress install' === snt_watch_file_label( '/srv/elsewhere/x.php', '/var/www/' ), 'a file outside the install is not core, and is labelled as outside' );
echo "\nGroup: is_core_file (pure)\n";
ok( true === snt_watch_is_core_file( '/var/www/html/wp-includes/secrets.php', '/var/www/html/' ), 'a file under ABSPATH . WPINC is core' );
ok( true === snt_watch_is_core_file( 'C:\\www\\wp-includes\\secrets.php', 'C:\\www\\' ), 'Windows separators compare the same' );
ok( false === snt_watch_is_core_file( '/var/www/html/wp-includes-old/secrets.php', '/var/www/html/' ), 'a sibling directory whose name starts with wp-includes is not core' );
ok( false === snt_watch_is_core_file( '/var/www/html/wp-includes/secrets.php', '' ), 'an empty ABSPATH never matches' );
ok( 'wp-content/plugins/secrets-api' === snt_watch_file_label( '/var/www/html/wp-content/plugins/secrets-api/a/b.php', '/var/www/html/' ), 'the label is three segments below the install root' );
unset( $core_file, $plugin_file, $v );

echo "\nGroup: rights evidence review window (Unreleased)\n";
$t0 = strtotime( '2026-10-01T06:00:00Z' );
$re = static fn( $pending, $reasons = array() ) => snt_watch_ripe_rights_evidence( array(), $t0, array( 'pending' => $pending, 'reasons' => $reasons ) );
ok( false === $re( array() )['ripe'], 'nothing composed, nothing held by a rule: quiet' );
$v = $re( array( '2026-09' => $t0 + 41 * 3600 ) );
ok( true === $v['ripe'] && '2026-09 posts in 41 h unless held' === $v['note'], 'a composed, unposted, unheld month ripens it, carrying the remaining window: ' . $v['note'] );
$v = $re( array( '2026-09' => $t0 - 1 ) );
ok( true === $v['ripe'] && str_contains( $v['note'], 'past its window' ), 'past the window and still unposted: ripe, says the next pass posts it' );
$v = $re( array(), array( '2026-08' => array( 'openai crawling.train moved from 60 in 2026-07 to 241, more than 3x' ) ) );
ok( true === $v['ripe'] && '2026-08 held: openai crawling.train moved from 60 in 2026-07 to 241, more than 3x' === $v['note'], 'a month a rule held ripens it with the reason (an owner hold has no reason and stays quiet)' );
ok( false === snt_watch_ripe_rights_evidence( array(), $t0 )['ripe'] && str_contains( snt_watch_ripe_rights_evidence( array(), $t0 )['note'], 'not loaded' ), 'no module: never ripe, says why' );
ok( in_array( 'rights_evidence_review', array_column( snt_watches(), 'id' ), true ), 'the rights evidence watch is registered' );
$sw = static fn( $swings ) => snt_watch_ripe_rights_evidence( array(), $t0, array( 'pending' => array( '2026-11' => $t0 + 7200, '2026-12' => $t0 + 7200 ), 'swings' => $swings ) )['note'];
ok( '2026-11 posts in 2 h unless held, stating a train swing | 2026-12 posts in 2 h unless held' === $sw( array( '2026-11', '2026-08' ) ) && ! str_contains( $sw( array() ), 'swing' ), 'a waiting month whose record states a swing says so, and only that month: ' . $sw( array( '2026-11', '2026-08' ) ) );

// 2026-10-11: a watch's `read` that names an admin screen ("Tab › Leaf") names
// one that exists: the top tab's label and a sub-tab label as they read today.
// "Connections › MCP connect" sent the owner to a leaf that moved to AI › MCP Clients.
$__src    = (string) file_get_contents( __DIR__ . '/../inc/admin-tabs-data.php' ) . (string) file_get_contents( __DIR__ . '/../inc/machine-readers-admin.php' );
preg_match_all( "/'tab'\\s*=>\\s*'[\\w-]+',\\s*(?:\\/\\/[^\\n]*\\n\\s*)*'label'\\s*=>\\s*'([^']+)'/", $__src, $__tops );
preg_match_all( "/'label'\\s*=>\\s*(?:__\\(\\s*)?'([^']+)'/", $__src, $__subs );
$__bad = array();
foreach ( snt_watches() as $w ) {
	foreach ( explode( ';', (string) $w['read'] ) as $part ) {
		$seg = array_map( 'trim', explode( '›', preg_replace( '/\\s*\\(.*$/', '', $part ) ) );
		if ( count( $seg ) >= 2 && ( ! in_array( $seg[0], $__tops[1], true ) || ! in_array( $seg[1], $__subs[1], true ) ) ) {
			$__bad[] = $w['id'] . ': ' . trim( $part );
		}
	}
}
ok( array() === $__bad && count( $__tops[1] ) > 5, 'every screen a watch names exists: ' . ( implode( ' | ', $__bad ) ?: 'all ' . count( $__tops[1] ) . ' top tabs read' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
