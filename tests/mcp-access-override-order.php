<?php
/**
 * What each MCP surface serves when the owner saves an "exposed" override in
 * the AI plugin's MCP Access screen. A characterization, not a block.
 *
 * Two callbacks run on wp_register_ability_args:
 *
 *   priority 10   sn_mcp_adapter_public_floor()  (inc/mcp/mcp-endpoint.php)
 *                 this plugin's DEFAULT: off the adapter unless on the read door.
 *   priority 100  Exposure_Overrides::filter_ability_args()
 *                 (WordPress/ai tag 1.6.0, includes/Experiments/MCP_Adapter/,
 *                 hooked in MCP_Adapter.php:64) writes the saved choice from
 *                 the wpai_mcp_exposed_abilities option into meta.mcp.public.
 *
 * The later one wins, so the owner's saved choice outranks the default. That
 * is the intended order (owner call 2026-12-15: the default is a default, not
 * a lock; this plugin does not undo a choice made in the AI plugin's screen).
 * If someone moves the floor to a later priority, the "owner's choice" pins
 * below go red.
 *
 *   last          sn_mcp_adapter_follow_read_switch()  (inc/mcp/mcp-endpoint.php)
 *                 with the read door's switch off, the read door's abilities
 *                 are off the adapter as well. With it on, nothing changes.
 *
 * The plugin's OWN doors never read meta.mcp.public. They serve from their
 * allowlists alone, so an override changes nothing there. The override reaches
 * only the MCP Adapter's default server (McpAbilityExposure::is_public(),
 * WordPress/mcp-adapter v0.7.3), which resolves from the stored ability.
 *
 * Run: php tests/mcp-access-override-order.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

// A hook table that keeps priority, as core's does.
$GLOBALS['__f'] = array(); $GLOBALS['__opt'] = array();
function add_filter( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__f'][ $t ][ $p ][] = array( $c, $a ); return true; }
function add_action( $t, $c, $p = 10, $a = 1 ) { return true; }
function apply_filters( $t, $v, ...$rest ) {
	$by = $GLOBALS['__f'][ $t ] ?? array();
	ksort( $by );
	foreach ( $by as $cbs ) {
		foreach ( $cbs as $cb ) { $v = $cb[0]( ...array_slice( array_merge( array( $v ), $rest ), 0, $cb[1] ) ); }
	}
	return $v;
}
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function __( $s, $d = null ) { return $s; }

require_once __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require_once __DIR__ . '/../inc/mcp/mcp-read-guard.php';
require_once __DIR__ . '/../inc/mcp/mcp-endpoint.php';

$hooked = $GLOBALS['__f']['wp_register_ability_args'];
ok( array( array( 'sn_mcp_adapter_public_floor', 2 ) ) === $hooked[10], 'the floor is hooked once, at priority 10: a default, ahead of the AI plugin\'s 100' );
ok( array( array( 'sn_mcp_adapter_follow_read_switch', 2 ) ) === ( $hooked[ PHP_INT_MAX ] ?? null ) && 2 === count( $hooked ), 'the read switch is followed last, after every other filter, and nothing else is hooked' );

// The AI plugin's filter, for an ability outside its own namespace that is not
// deprecated: untouched without a saved override, the saved flag with one.
add_filter( 'wp_register_ability_args', static function ( $args, $name ) {
	$overrides = (array) get_option( 'wpai_mcp_exposed_abilities', array() );
	if ( array_key_exists( $name, $overrides ) ) {
		$args['meta']['mcp']['public'] = (bool) $overrides[ $name ];
	}
	return $args;
}, 100, 2 );

// The adapter's reading of the stored meta (McpAbilityExposure::is_meta_public).
$adapter_serves = static function ( $slug, $meta ) {
	$final = apply_filters( 'wp_register_ability_args', array( 'label' => 'x', 'meta' => $meta ), $slug )['meta'];
	return isset( $final['mcp']['public'] ) ? (bool) $final['mcp']['public'] : true === ( $final['public'] ?? false );
};
$flagged = array( 'mcp' => array( 'public' => true ) );
$write   = 'signal-noise/purge-all-caches';
$read    = sn_mcp_allowlist()[0];
ok( in_array( $write, sn_mcp_rw_allowlist(), true ) && ! in_array( $write, sn_mcp_allowlist(), true ), "$write is a write-door tool, off the read door" );

ok( false === $adapter_serves( $write, $flagged ), 'no override saved: a write ability flagged public by hand is not served by the adapter (the default)' );
ok( true === $adapter_serves( $read, $flagged ), 'no override saved: a read-door tool is served by the adapter' );

$GLOBALS['__opt']['wpai_mcp_exposed_abilities'] = array( $write => true, $read => false );
ok( true === $adapter_serves( $write, $flagged ), 'owner saved "exposed" for a write ability: the adapter serves it. The owner\'s choice in the AI plugin\'s screen outranks this plugin\'s default' );
ok( true === $adapter_serves( $write, array() ), 'the same holds for a write ability that never flagged itself' );
ok( false === $adapter_serves( $read, $flagged ), 'owner saved "hidden" for a read-door tool: the adapter stops serving it' );

// This plugin's own doors: the allowlists, whatever the override says.
ok( false === sn_mcp_is_allowed( $write, SN_MCP_DOOR_READ ) && true === sn_mcp_is_allowed( $write, SN_MCP_DOOR_RW ), 'own doors, "exposed" override saved: the write ability is still write-door only' );
ok( true === sn_mcp_is_allowed( $read, SN_MCP_DOOR_READ ), 'own doors, "hidden" override saved: the read door still serves its tool' );
$held = 'signal-noise/clear-template-overrides';
$GLOBALS['__opt']['wpai_mcp_exposed_abilities'][ $held ] = true;
ok( false === sn_mcp_is_allowed( $held, SN_MCP_DOOR_READ ) && false === sn_mcp_is_allowed( $held, SN_MCP_DOOR_RW ) && true === $adapter_serves( $held, array() ), 'an ability held off both doors stays off both; an "exposed" override puts it on the adapter only' );

// The read door's switch, off. It closes the read door's abilities here too,
// whatever was saved for them; a choice about any other ability still stands.
$read_two = sn_mcp_allowlist()[1];
$GLOBALS['__opt']['wpai_mcp_exposed_abilities'] = array( $write => true, $read_two => true );
ok( true === $adapter_serves( $read, $flagged ) && true === $adapter_serves( $read_two, array() ), 'read door on: its tools are served, one of them by a saved "exposed"' );
$GLOBALS['__opt']['sn_mcp_read_enabled'] = '0';
$left = array_filter( sn_mcp_allowlist(), static function ( $slug ) use ( $adapter_serves, $flagged ) {
	return $adapter_serves( $slug, $flagged ) || $adapter_serves( $slug, array( 'public' => true ) ) || $adapter_serves( $slug, array() );
} );
ok( array() === $left, 'read door off: the adapter serves none of its ' . count( sn_mcp_allowlist() ) . ' tools, by either flag or by a saved "exposed"' );
$off_args = apply_filters( 'wp_register_ability_args', array( 'label' => 'x', 'category' => 'tools', 'meta' => array( 'show_in_rest' => true, 'mcp' => array( 'public' => true, 'type' => 'tool' ) ) ), $read );
ok( array( 'label' => 'x', 'category' => 'tools', 'meta' => array( 'show_in_rest' => true, 'mcp' => array( 'public' => false, 'type' => 'tool' ) ) ) === $off_args, 'only that one flag changes: the ability stays registered, for REST and for wp-admin' );
ok( true === $adapter_serves( $write, $flagged ), 'read door off: the owner\'s "exposed" for an ability of no read door still stands' );
ok( true === $adapter_serves( 'core/get-site-info', $flagged ), 'and another plugin\'s ability is never touched' );
$GLOBALS['__opt']['sn_mcp_read_enabled'] = '1';
ok( true === $adapter_serves( $read, $flagged ), 'read door on again: served again' );

// What still stands on the adapter path: this plugin's transport floor.
ok( 'manage_options' === apply_filters( 'mcp_adapter_default_transport_permission_user_capability', 'read' ), 'the adapter\'s transport still asks manage_options, override or not' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
