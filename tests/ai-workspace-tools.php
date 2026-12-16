<?php
/**
 * inc/ai-workspace-tools.php: a short, curated list of read-only abilities
 * declares itself to the Core AI plugin's AI Workspace (AI 1.6.0 Tool_Policy:
 * annotations readonly true, destructive false, open_world false, and
 * meta['ai-workspace']['public'] true).
 *
 * Run: php tests/ai-workspace-tools.php
 */

if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$pass = 0;
$fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
$GLOBALS['__filters'] = array();
function add_filter( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['__filters'][ $h ][] = array( $cb, $p, $a ); }

require __DIR__ . '/../inc/ai-workspace-tools.php';

$safe = array( 'meta' => array( 'mcp' => array( 'public' => true ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ) ) );
$name = 'signal-noise/cron-health-summary';

echo "\n-- the AI plugin absent --\n";
ok( $safe === snt_ai_workspace_declare( $safe, $name ), 'no AI Workspace on the site: the registration is untouched' );

eval( 'namespace WordPress\AI\Experiments\AI_Workspace; class Tool_Policy {}' );

echo "\n-- a listed ability --\n";
$out = snt_ai_workspace_declare( $safe, $name );
ok( false === ( $out['meta']['annotations']['open_world'] ?? null ), 'open_world false is added, the key core and the AI plugin read' );
ok( true === ( $out['meta']['ai-workspace']['public'] ?? null ), 'the Workspace is named on its own key' );
ok( ! array_key_exists( 'public', $out['meta'] ), 'meta.public is NOT set: that is every public channel, and the MCP adapter falls back to it' );
ok( $safe['meta']['mcp'] === $out['meta']['mcp'] && false === $out['meta']['annotations']['openWorldHint'], 'MCP exposure and the existing annotations are left as they were' );

$closed = $safe;
$closed['meta']['mcp']['public'] = false;
$out2 = snt_ai_workspace_declare( $closed, $name );
ok( true === ( $out2['meta']['ai-workspace']['public'] ?? null ) && array( 'public' => false ) === $out2['meta']['mcp'], 'an ability closed to MCP (meta.mcp.public false) stays closed to MCP when it is declared to the Workspace' );

echo "\n-- translate, never assert --\n";
foreach ( array(
	'no openWorldHint declared'  => array( 'readonly' => true, 'destructive' => false ),
	'openWorldHint true'         => array( 'readonly' => true, 'destructive' => false, 'openWorldHint' => true ),
	'not readonly'               => array( 'readonly' => false, 'destructive' => false, 'openWorldHint' => false ),
	'destructive not declared'   => array( 'readonly' => true, 'openWorldHint' => false ),
	'destructive'                => array( 'readonly' => true, 'destructive' => true, 'openWorldHint' => false ),
) as $label => $ann ) {
	$in = array( 'meta' => array( 'annotations' => $ann ) );
	ok( $in === snt_ai_workspace_declare( $in, $name ), "a listed ability with $label is left alone: the list cannot make an ability say more than its own registration does" );
}
ok( array( 'meta' => array() ) === snt_ai_workspace_declare( array( 'meta' => array() ), $name ), 'no annotations at all: left alone' );

echo "\n-- everything else --\n";
ok( $safe === snt_ai_workspace_declare( $safe, 'signal-noise/get-analytics-summary' ), 'an unlisted ability of ours is untouched' );
ok( $safe === snt_ai_workspace_declare( $safe, 'core/get-site-info' ), 'another plugin\'s ability is untouched' );
ok( 'x' === snt_ai_workspace_declare( 'x', $name ), 'args that are not an array pass through' );

echo "\n-- the list --\n";
$list = snt_ai_workspace_tools();
ok( array( 'signal-noise/cron-health-summary' ) === array_keys( $list ), 'the list is EXACTLY this set. Adding an ability here requires reading every field its callback returns (what is admitted goes to the model provider) and adding a field test like the one in tests/cron-dashboard.php; got: ' . implode( ', ', array_keys( $list ) ) );
ok( count( $list ) <= 6, 'the list is short (' . count( $list ) . '); an empty list is allowed' );
ok( array_key_exists( $name, $list ), 'the ability the cases above use is on the list, so they test the listed path' );
$src = '';
require_once __DIR__ . '/lib/inc-population.php';
foreach ( snt_test_inc_files() as $f ) { $src .= file_get_contents( $f ); }
foreach ( $list as $ability => $why ) {
	ok( is_string( $why ) && strlen( $why ) > 20, "$ability says why it is safe" );
	$at = strpos( $src, "wp_register_ability( '$ability'" );
	ok( false !== $at, "$ability is a registered ability" );
	$body = false === $at ? '' : substr( $src, $at, (int) strpos( $src, 'wp_register_ability(', $at + 20 ) - $at ?: 9000 );
	ok( 1 === preg_match( "/'readonly'\s*=>\s*true/", $body ) && 1 === preg_match( "/'destructive'\s*=>\s*false/", $body ) && 1 === preg_match( "/'openWorldHint'\s*=>\s*false/", $body ), "$ability's own registration declares readonly, not destructive, openWorldHint false" );
	ok( 0 === preg_match( "/force_refresh|wp_remote_|wp_safe_remote_/", $body ), "$ability takes no force_refresh and makes no HTTP call in its registration" );
}

echo "\n-- what must never be declared --\n";
// An admitted ability's output goes to the model provider. Each name here
// returns something that must not: a reason each.
$deny = array(
	'signal-noise/watches'               => 'notes name stale application passwords, administrators without a second factor, where the login address is published, modified file paths, and agent-written text',
	'signal-noise/get-health-scan'       => 'partial and failed rows carry post ids, post titles (possibly unpublished) and a reason',
	'signal-noise/cache-freshness'       => 'purges.rows are open-ended ledger rows (a trigger the caller names, whatever a writer merges in)',
	'signal-noise/get-cron-history'      => 'a handler\'s free-text error message',
	'signal-noise/list-cron-events'      => 'cron event arguments',
	'signal-noise/keyring-status'        => 'keyring material',
	'signal-noise/get-deploy-status'     => 'force_refresh fetches outward; versions and runtime are exploit-selection data',
	'signal-noise/uptime-status'         => 'force_refresh fetches outward',
	'signal-noise/get-analytics-summary' => 'queries the analytics store',
	'signal-noise/get-analytics-events'  => 'analytics rows',
	'signal-noise/analytics-rows'        => 'analytics rows',
);
foreach ( $deny as $out_name => $reason ) {
	ok( ! array_key_exists( $out_name, $list ), "$out_name is not on the list ($reason)" );
}
// A remote twin that runs anything but the local ability's own callback is a
// wrapper: the repo already decided some of that output must not leave the
// owner's machine. Such an ability is never declared.
$twins = 0;
foreach ( array_keys( $list ) as $ability ) {
	$twin = str_replace( 'signal-noise/', 'signal-noise/remote-', $ability );
	$cb   = static function ( $n ) use ( $src ) {
		$at = strpos( $src, "wp_register_ability( '$n'" );
		return false !== $at && preg_match( "/'execute_callback'\s*=>\s*'([a-z_0-9]+)'/", substr( $src, $at, 6000 ), $m ) ? $m[1] : null;
	};
	if ( null !== $cb( $twin ) ) {
		$twins++;
		ok( $cb( $twin ) === $cb( $ability ), "$ability's remote twin runs the same callback (" . $cb( $twin ) . '): nothing is redacted or withheld for a remote reader' );
	}
}
ok( null === ( static function () use ( $src ) { $at = strpos( $src, "wp_register_ability( 'signal-noise/remote-watches'" ); return false !== $at && preg_match( "/'execute_callback'\s*=>\s*'snt_ability_watches'/", substr( $src, $at, 6000 ) ) ? 1 : null; } )(), 'the twin guard can see a wrapper: remote-watches does not run the local watches callback' );
echo "  (twins compared: $twins; every returned field of a listed ability is pinned in tests/cron-dashboard.php)\n";

echo "\n-- the hook --\n";
$hook = $GLOBALS['__filters']['wp_register_ability_args'][0] ?? array();
ok( array( 'snt_ai_workspace_declare', 10, 2 ) === $hook, 'one filter on wp_register_ability_args, two arguments' );
ok( ! isset( $GLOBALS['__filters']['wpai_workspace_tool_admission_enabled'] ) && ! isset( $GLOBALS['__filters']['wpai_workspace_tool_candidates'] ), 'the AI plugin\'s site-wide admission switch and its candidate list are not touched' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
