<?php
/**
 * Tests: the read kill switch covers the READ PATH, not one route on it (F2).
 *
 * The threat model's §8 found this while scoping roadmap 3D:
 * `sn_mcp_read_permission()` was referenced in exactly one place — the MCP
 * endpoint's read route — so the native Abilities run-route
 * (/wp-abilities/v1/abilities/<slug>/run) never consulted the switch. An
 * owner-identity caller reached every read ability with `sn_mcp_read_enabled`
 * set to OFF, while the switch read as though it had closed the door.
 *
 * Harmless while the only caller is the owner's laptop. Load-bearing the moment
 * it is not — which is exactly what 3D would change, and why this is fixed
 * BEFORE any broker exists rather than bundled with one.
 *
 * THE ASSERTION THAT MATTERS MOST is the negative one: the READ switch must not
 * darken the WRITE door. The two doors' guards are deliberately isolated, and a
 * fix that closed both would be a worse bug than the one it replaced.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
	public function get_error_code() { return $this->code; }
}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function __( $s, $d = null ) { return (string) $s; }
function apply_filters( $t, $v ) { return $v; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__filters'][ $t ][] = $c; return true; }
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $k ] : $d; }
// null: every capability is held. An array: only the capabilities it names.
$GLOBALS['__caps'] = null;
function current_user_can( $c ) { return null === $GLOBALS['__caps'] || in_array( $c, $GLOBALS['__caps'], true ); }
$GLOBALS['__signed_in'] = true;
function is_user_logged_in() { return $GLOBALS['__signed_in']; }
// N1 (2026-10-26): an Application Password caller, and the abilities it may name.
function rest_get_authenticated_app_password() { return $GLOBALS['__app_pw'] ?? null; }
class RG_Ability { private $ro; public function __construct( $ro ) { $this->ro = $ro; } public function get_meta() { return array( 'annotations' => array( 'readonly' => $this->ro ) ); } }
function wp_get_ability( $slug ) { return array_key_exists( $slug, $GLOBALS['__abil'] ?? array() ) ? new RG_Ability( $GLOBALS['__abil'][ $slug ] ) : null; }

require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-read-guard.php';

/** A minimal REST request stand-in: the guard only ever asks for the route. */
class RG_Req {
	private $route;
	public function __construct( $r ) { $this->route = $r; }
	public function get_route() { return $this->route; }
}

$read_slugs = sn_mcp_allowlist();
$rw_slugs   = sn_mcp_rw_allowlist();
$a_read     = $read_slugs[0];
$a_write    = $rw_slugs[0];

echo "Group: the route's slug is extracted, or nothing is claimed\n";
ok( 'signal-noise/get-analytics-events' === sn_mcp_read_guard_route_slug( '/wp-abilities/v1/abilities/signal-noise/get-analytics-events/run' ), 'a run route yields its ability slug' );
ok( '' === sn_mcp_read_guard_route_slug( '/wp-abilities/v1/abilities' ), 'the catalogue route is not a run route' );
ok( '' === sn_mcp_read_guard_route_slug( '/wp/v2/posts' ), 'an unrelated namespace yields nothing' );
ok( '' === sn_mcp_read_guard_route_slug( '/wp-abilities/v1/abilities/signal-noise/x/run/extra' ), 'a route that merely CONTAINS /run is not a run route' );
ok( '' === sn_mcp_read_guard_route_slug( '' ), 'an empty route yields nothing' );
ok( 'signal-noise/get-analytics-events' === sn_mcp_read_guard_route_slug( '/WP-Abilities/V1/Abilities/signal-noise/get-analytics-events/Run' ), 'a differently cased run route yields the same slug, verbatim (core routes case-insensitively)' );

echo "\nGroup: with the switch OFF, nothing changes\n";
$GLOBALS['__options'] = array();
ok( null === sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) ), 'an untouched switch lets a read ability through (fail-open-on-absence preserved)' );
$GLOBALS['__options']['sn_mcp_read_enabled'] = 1;
ok( null === sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) ), 'an explicitly enabled switch lets it through' );

echo "\nGroup: with the switch ON, the read path is closed — not just the MCP route\n";
$GLOBALS['__options']['sn_mcp_read_enabled'] = 0;
$denied = sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) );
ok( is_wp_error( $denied ), 'a READ ability on the native run route is refused' );
ok( 'sn_mcp_read_disabled' === $denied->get_error_code(), 'and refused with the SAME code the MCP door uses — one switch, one verdict' );
ok( 403 === ( $denied->data['status'] ?? 0 ), 'as a 403' );

echo "\nGroup: a caller who is not signed in gets core's own answer, switch on or off\n";
$GLOBALS['__signed_in'] = false;
$anon_on = array();
foreach ( $read_slugs as $slug ) {
	if ( null !== sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $slug . '/run' ) ) ) {
		$anon_on[] = $slug;
	}
}
ok( array() === $anon_on, 'switch on, no user: the guard gives no answer for any of the ' . count( $read_slugs ) . ' read abilities, so core answers as it does for any ability' . ( $anon_on ? ' (answered: ' . implode( ',', $anon_on ) . ')' : '' ) );
$GLOBALS['__signed_in'] = true;
ok( is_wp_error( sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) ) ), 'switch on, signed in: refused as before' );

echo "\nGroup: switch on, every signed-in caller is refused on every read ability\n";
$callers = array(
	'a signed-in caller with no capability'          => array(),
	'a signed-in caller holding only edit_others_posts' => array( 'edit_others_posts' ),
	'an administrator'                               => null,
);
foreach ( $callers as $who => $caps ) {
	$GLOBALS['__caps'] = $caps;
	$refused           = 0;
	$let_through       = array();
	foreach ( $read_slugs as $slug ) {
		$r = sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $slug . '/run' ) );
		if ( is_wp_error( $r ) && 'sn_mcp_read_disabled' === $r->get_error_code() ) {
			$refused++;
		} else {
			$let_through[] = $slug;
		}
	}
	ok( count( $read_slugs ) > 0 && count( $read_slugs ) === $refused, "switch on, $who: refused as sn_mcp_read_disabled on all " . count( $read_slugs ) . ' read abilities' . ( $let_through ? ' (not refused: ' . implode( ',', $let_through ) . ')' : '' ) );
}
$GLOBALS['__caps'] = null;

echo "\nGroup: THE NEGATIVE ONE — the read switch must not darken the WRITE door\n";
// The two doors' guards are deliberately isolated (mcp-read-guard.php's header
// says so). A read kill that also killed writes would be a worse bug than F2.
$w = sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_write . '/run' ) );
ok( null === $w, "a WRITE ability ($a_write) is untouched by the READ switch" );
$unknown = sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/some/unregistered-thing/run' ) );
ok( null === $unknown, 'an ability on neither allowlist is not claimed by this guard' );
ok( null === sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp/v2/posts' ) ), 'an unrelated REST route is untouched even with the switch on' );

echo "\nGroup: the guard never overrides an answer someone else already gave\n";
$prior = new WP_Error( 'someone_elses_refusal', 'x', array( 'status' => 401 ) );
$out   = sn_mcp_read_guard_run_route( $prior, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) );
ok( $out === $prior, 'a non-null prior result passes through untouched' );

echo "\nGroup: every read ability is covered, not a sample\n";
$missed = array();
foreach ( $read_slugs as $slug ) {
	if ( ! is_wp_error( sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $slug . '/run' ) ) ) ) {
		$missed[] = $slug;
	}
}
ok( array() === $missed, 'all ' . count( $read_slugs ) . ' read abilities are refused' . ( $missed ? ' — MISSED: ' . implode( ',', $missed ) : '' ) );
$leaked = array();
foreach ( $rw_slugs as $slug ) {
	if ( is_wp_error( sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $slug . '/run' ) ) ) ) {
		$leaked[] = $slug;
	}
}
ok( array() === $leaked, 'and none of the ' . count( $rw_slugs ) . ' write abilities is' . ( $leaked ? ' — LEAKED: ' . implode( ',', $leaked ) : '' ) );

echo "\nGroup: N1, the switch also closes this plugin's other reads to an Application Password caller\n";
$GLOBALS['__options']['sn_mcp_read_enabled'] = 0;
$off_door_read = 'signal-noise/get-post-content'; // read-only, on neither door
$theme_read    = 'signal-and-noise/some-theme-read';
// $a_write is marked read-only on purpose, like describe-tags (read-only, on
// the write door because it bills an AI call): only the rw-door exclusion can
// keep it out of the read switch.
$GLOBALS['__abil'] = array( $off_door_read => true, $theme_read => true, 'signal-noise/block-migrations-apply' => false, 'core/get-site-info' => true, $a_write => true );
$run = static function ( $slug ) { return sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $slug . '/run' ) ); };
$GLOBALS['__app_pw'] = null;
ok( ! in_array( $off_door_read, $read_slugs, true ) && null === $run( $off_door_read ), 'the owner\'s cookie session keeps an off-door read with the switch on (wp-admin uses them)' );
$GLOBALS['__app_pw'] = '11111111-2222-4333-8444-555555555555';
$m = $run( $off_door_read );
ok( is_wp_error( $m ) && 'sn_mcp_read_disabled' === $m->get_error_code(), 'an Application Password caller is refused an off-door read, with the door\'s code' );
ok( is_wp_error( $run( $theme_read ) ), 'the theme\'s reads are covered too' );
ok( null === $run( 'signal-noise/block-migrations-apply' ), 'a write ability is never touched by the read switch' );
ok( null === $run( $a_write ), 'nor is anything on the write door' );
ok( null === $run( 'core/get-site-info' ), 'another plugin\'s ability is not this guard\'s business' );
ok( null === $run( 'signal-noise/not-registered' ), 'an unregistered slug steps aside so core answers 404' );
$GLOBALS['__options']['sn_mcp_read_enabled'] = 1;
ok( null === $run( $off_door_read ), 'with the switch off, the same caller reads as before' );
$GLOBALS['__app_pw'] = null;

echo "\nGroup: the constant still wins, and still cannot be flipped by a leaked password\n";
$GLOBALS['__options']['sn_mcp_read_enabled'] = 1;
define( 'SN_MCP_READ_DISABLED', true );
$c = sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) );
ok( is_wp_error( $c ), 'the wp-config constant closes the run route even with the option enabled' );

echo "\nGroup: the ceiling covers remote slugs, but the READ switch does not darken them\n";
// The remote slug is deliberately off sn_mcp_allowlist(). Left alone, that means
// its run route gets no ceiling at all. The ceiling is about LOAD, so extending
// it is right; the kill switch is about AUTHORIZATION, and the remote slug has
// its own — one that fails CLOSED, unlike this one.
require_once __DIR__ . '/../inc/mcp/mcp-remote-guard.php';
$remote_slug  = sn_mcp_remote_slugs()[0];
$remote_route = '/wp-abilities/v1/abilities/' . $remote_slug . '/run';

ok( true === sn_mcp_read_guard_is_read_path( $remote_route ), 'the remote run route IS on the read path, so the ceiling reaches it' );

// The negative assertion below is only meaningful while the READ switch is
// ENGAGED — otherwise it would pass for the boring reason that the guard is
// letting everything through. So state that precondition, accurately.
//
// WHY IT IS STATED VIA THE CONSTANT, and do not "improve" this by writing the
// option instead: the group above calls define( 'SN_MCP_READ_DISABLED', true ),
// and define() is permanent. Every group placed after it sees the constant
// engaged no matter what sn_mcp_read_enabled holds, so an option-based
// assertion here would be VACUOUS — it would pass with the option set either
// way, while its label claimed it had exercised the option route. It cannot be
// exercised at this point in the file at all. If the option route needs its own
// check, it belongs in a group ABOVE the define(), or in another suite.
ok(
	defined( 'SN_MCP_READ_DISABLED' ) && true === SN_MCP_READ_DISABLED && true === sn_mcp_read_kill_switch_engaged(),
	'the read switch is engaged here BY THE CONSTANT, so the next assertion is not vacuous'
);
ok( null === sn_mcp_read_guard_run_route( null, null, new RG_Req( $remote_route ) ), 'THE NEGATIVE ONE: the READ kill switch does not darken a remote slug' );
$GLOBALS['__abil'][ $remote_slug ] = true;
$GLOBALS['__app_pw']               = '11111111-2222-4333-8444-555555555555';
ok( null === sn_mcp_read_guard_run_route( null, null, new RG_Req( $remote_route ) ), 'nor for an Application Password caller: the remote guard owns its slugs (N1 keeps the isolation)' );
$GLOBALS['__app_pw'] = null;
ok( is_wp_error( sn_mcp_read_guard_run_route( null, null, new RG_Req( '/wp-abilities/v1/abilities/' . $a_read . '/run' ) ) ), 'while it still darkens a genuine read-allowlist slug' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
