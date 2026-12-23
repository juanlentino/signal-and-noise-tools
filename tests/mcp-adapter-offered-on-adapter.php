<?php
/**
 * Tests: the one read-only line on the Core MCP adapter card.
 *
 * When the adapter is active, the card on AI > MCP Clients counts this
 * plugin's abilities its DEFAULT server would serve, by the adapter's own
 * rule (McpAbilityExposure::is_public(), run for real here over every real
 * registration), or from the same meta keys when that rule cannot be called.
 * The line is text, shows only when the adapter is active, and never calls
 * the set "public": those abilities reach only a client that has already
 * signed in as an administrator.
 *
 * Run: SNT_WP_HTML_API=<dir>/wp-includes/html-api SNT_MCP_ADAPTER=<dir>/mcp-adapter php tests/mcp-adapter-offered-on-adapter.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/mcp-adapter-boot.php';
require __DIR__ . '/lib/mcp-adapter-doors.php';

function esc_url( $u ) { return (string) $u; }
function wp_get_abilities() { return $GLOBALS['__all_abilities'] ?? array(); }
// Core's real rest_url() is loaded here; these are the five calls it makes on a plain-permalink site.
function trailingslashit( $v ) { return rtrim( (string) $v, '/' ) . '/'; }
function get_home_url( $b = null, $path = '', $scheme = null ) { return 'https://example.test' . $path; }
function add_query_arg( $k, $v, $url ) { return $url . '?' . $k . '=' . $v; }
function is_ssl() { return false; }
function is_admin() { return false; }
require __DIR__ . '/../inc/admin-forms/mcp-connect-status.php';

echo "The Core MCP adapter card: how many of our abilities its default server would serve\n\n";

snt_test_register_read_door();
$rule = array( 'WP\\MCP\\Abilities\\McpAbilityExposure', 'is_public' );
$mk   = static function ( $slug, array $meta ) { return snt_test_ability( $slug, array( 'meta' => $meta ) ); };

// Every real registration, after the floor this plugin hooks on wp_register_ability_args.
$all = array();
foreach ( $GLOBALS['__ab'] as $slug => $args ) {
	$all[] = snt_test_ability( $slug, (array) apply_filters( 'wp_register_ability_args', $args, $slug ) );
}
$by_adapter = sn_mcp_adapter_offered( $all, $rule );
$by_meta    = sn_mcp_adapter_offered( $all, null );
$expected   = array_filter( $all, static function ( $a ) { return WP\MCP\Abilities\McpAbilityExposure::is_public( $a ); } );
$outside    = array_diff( array_map( static function ( $a ) { return $a->get_name(); }, $expected ), sn_mcp_allowlist() );
ok( count( $all ) > count( sn_mcp_allowlist() ) && count( $expected ) > 0, count( $all ) . ' real registrations were read, and the adapter\'s rule offers ' . count( $expected ) . ' of them' );
ok( count( $GLOBALS['__skipped'] ?? array() ) <= 2 && array() === array_diff( sn_mcp_allowlist(), array_keys( $GLOBALS['__ab'] ) ), 'not every registration: ' . count( $GLOBALS['__skipped'] ?? array() ) . ' registration callbacks need more of the plugin than this process loads and are skipped (at most 2, so the reach cannot shrink unseen); every read-allowlist ability is among those read' );
ok( array( 'count' => count( $expected ), 'by' => 'adapter' ) === $by_adapter, 'the count is the adapter\'s own rule, run for real, and says so' );
ok( $by_adapter['count'] === $by_meta['count'] && 'meta' === $by_meta['by'], 'the fallback reads the same meta keys to the same number over every real registration, and says it is the fallback' );
ok( array() === $outside, 'nothing outside the read allowlist is counted: the floor holds (' . implode( ',', $outside ) . ')' );

// The read door's switch, as the adapter's own discover and execute tools see it.
function wp_has_ability( $slug ) { return isset( $GLOBALS['__abilities'][ $slug ] ); }
$adapter_answers = static function ( $enabled ) {
	$GLOBALS['__options']['sn_mcp_read_enabled'] = $enabled;
	$GLOBALS['__caps']['read']                   = true;
	$GLOBALS['__all_abilities'] = $GLOBALS['__abilities'] = array();
	foreach ( $GLOBALS['__ab'] as $slug => $args ) {
		$GLOBALS['__abilities'][ $slug ] = snt_test_ability( $slug, (array) apply_filters( 'wp_register_ability_args', $args, $slug ) );
	}
	$GLOBALS['__all_abilities'] = $GLOBALS['__abilities'];
	$found = array_column( WP\MCP\Abilities\DiscoverAbilitiesAbility::execute()['abilities'], 'name' );
	$runs  = array_filter( sn_mcp_allowlist(), static function ( $slug ) { return true === WP\MCP\Abilities\ExecuteAbilityAbility::check_permission( array( 'ability_name' => $slug, 'parameters' => array() ) ); } );
	return array( count( array_intersect( $found, sn_mcp_allowlist() ) ), count( $runs ) );
};
$open = $adapter_answers( '1' );
$shut = $adapter_answers( '0' );
ok( count( $expected ) === $open[0] && $open[1] > 0, 'read door on: the adapter discovers ' . $open[0] . ' of its tools and agrees to run ' . $open[1] );
ok( array( 0, 0 ) === $shut, 'read door off: it discovers ' . $shut[0] . ' and runs ' . $shut[1] );
ok( $open === $adapter_answers( '1' ), 'on again: the same tools as before' );

// The rule itself, on hand-made abilities.
$fixtures = array(
	$mk( 'signal-noise/a', array( 'mcp' => array( 'public' => true ) ) ),      // counted
	$mk( 'signal-and-noise/b', array( 'public' => true ) ),                    // counted: meta.public when meta.mcp.public is unset
	$mk( 'signal-noise/c', array( 'public' => true, 'mcp' => array( 'public' => false ) ) ),
	$mk( 'signal-noise/d', array( 'public' => true, 'mcp' => 'malformed' ) ),
	$mk( 'signal-noise/e', array() ),
	$mk( 'signal-noise/g', array( 'public' => false, 'mcp' => array( 'public' => true ) ) ), // counted: the explicit flag wins both ways
	$mk( 'other-plugin/f', array( 'mcp' => array( 'public' => true ) ) ),      // not ours
);
ok( 3 === sn_mcp_adapter_offered( $fixtures, $rule )['count'] && 3 === sn_mcp_adapter_offered( $fixtures, null )['count'], 'only ours are counted, an explicit meta.mcp.public wins both ways, a malformed meta.mcp is not offered: 3 of 7 by either rule' );
ok( array( 'count' => 0, 'by' => 'meta' ) === sn_mcp_adapter_offered( array(), null ), 'no abilities: zero, not unknown' );
$throws = static function () { throw new TypeError( 'the rule changed shape' ); };
ok( array( 'count' => 3, 'by' => 'meta' ) === sn_mcp_adapter_offered( $fixtures, $throws ), 'a rule that throws does not take the admin page down: the count falls back to the meta keys and says so' );

// The sentence.
$line = sn_admin_mcp_adapter_offered_line( array( 'count' => 53, 'by' => 'adapter' ) );
$none = sn_admin_mcp_adapter_offered_line( array( 'count' => 0, 'by' => 'meta' ) );
ok( 0 === strpos( $line, '53 of this plugin’s abilities are offered ' ) && false !== strpos( $line, 'to MCP clients that have already signed in as an administrator' ), 'the line gives the number and who can reach them: ' . $line );
ok( false !== strpos( $line, 'the adapter’s own rule' ) && false !== strpos( $none, 'the same meta keys' ), 'it says which of the two rules counted' );
ok( 0 === strpos( $none, 'None of this plugin’s abilities are offered ' ) && false !== strpos( sn_admin_mcp_adapter_offered_line( array( 'count' => 1, 'by' => 'adapter' ) ), '1 of this plugin’s abilities is offered ' ), 'zero reads "None", one reads in the singular' );
ok( false === stripos( $line . $none, 'public' ), 'the line never says "public": nothing here is offered to an anonymous caller' );
ok( '' === sn_admin_mcp_adapter_offered_line( null ), 'no count, no line' );

// The card: the line shows only when the adapter is active.
$card = static function ( array $state ) {
	return sn_admin_mcp_status_cards( $state + array( 'adapter_url' => 'https://example.test/wp-json/mcp/mcp-adapter-default-server' ) )[2];
};
$on   = $card( array( 'adapter_active' => true, 'adapter_offered' => array( 'count' => 53, 'by' => 'adapter' ) ) );
$off  = $card( array( 'adapter_active' => false, 'adapter_offered' => array( 'count' => 53, 'by' => 'adapter' ) ) );
ok( 'Core MCP adapter' === $on['label'] && false !== strpos( $on['meta_html'], esc_html( $line ) ) && false !== strpos( $on['meta_html'], '<code>https://example.test/' ), 'adapter active: the card carries the line as text, beside its address' );
ok( false === strpos( $off['meta_html'], 'offered' ) && false === strpos( $card( array( 'adapter_active' => true ) )['meta_html'], 'offered' ), 'adapter absent, or active with no count: no line' );
ok( ! isset( $on['pill'] ) && 'Present' === $on['value'], 'the line adds no pill and no color: the card still reads Present, in words' );

// The live gatherer: the real adapter class is loaded here, so the card is live.
$GLOBALS['__all_abilities'] = $fixtures;
$state                      = sn_admin_mcp_status_state();
ok( true === $state['adapter_active'] && array( 'count' => 3, 'by' => 'adapter' ) === $state['adapter_offered'], 'the live state counts wp_get_abilities() by the adapter\'s rule when the adapter class is there' );
// The adapter builds no default server when its own filter says no (McpAdapter.php:174): then nothing is offered.
add_filter( 'mcp_adapter_create_default_server', static function () { return false; } );
$off_state = sn_admin_mcp_status_state();
$off_line  = sn_admin_mcp_adapter_offered_line( $off_state['adapter_offered'] );
ok( array( 'count' => 0, 'by' => 'off' ) === $off_state['adapter_offered'] && 0 === strpos( $off_line, 'None of this plugin’s abilities are offered' ) && false !== strpos( $off_line, 'default server is switched off' ) && false === stripos( $off_line, 'public' ), 'default server switched off by the adapter\'s own filter: the line says none are offered, and why' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
