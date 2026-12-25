<?php
/**
 * Unit tests for the classic wp-admin command palette
 * (inc/command-palette.php and assets/command-palette.js).
 *
 * Fires the real admin_enqueue_scripts callback and reads what it enqueued,
 * then runs the script under node and reads the commands it registered.
 *
 * Run: php tests/command-palette.php
 *
 * @since plugin v4.11.0
 */

// SECURITY: CLI-only fixture. Direct HTTP GET would leak internal structure.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );

// ─── WP / first-party stubs ─────────────────────────────────────────────
$GLOBALS['__test_action_callbacks'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__test_action_callbacks'][ $tag ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap ) { return true; }
}
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src = '', $deps = array() ) { $GLOBALS['__test_deps'][ $handle ] = $deps; return true; }
}
// The enqueue is recorded by handle: the #1626 pins read it.
$GLOBALS['__test_enqueued'] = array();
if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $handle = '' ) {
		$GLOBALS['__test_enqueued'][] = $handle;
		return true;
	}
}
if ( ! function_exists( 'wp_set_script_translations' ) ) {
	function wp_set_script_translations() { return true; }
}
if ( ! function_exists( 'plugins_url' ) ) {
	function plugins_url( $path, $base = '' ) { return 'https://example.test/wp-content/plugins/sn/' . $path; }
}
// #1626: OpenStation request predicates, swappable per test. Both default to
// false (a classic wp-admin screen).
$GLOBALS['__os_shell'] = false;
$GLOBALS['__os_chromeless'] = false;
if ( ! function_exists( 'openstation_is_shell_request' ) ) {
	function openstation_is_shell_request() { return $GLOBALS['__os_shell']; }
}
if ( ! function_exists( 'openstation_is_chromeless_request' ) ) {
	function openstation_is_chromeless_request() { return $GLOBALS['__os_chromeless']; }
}

if ( ! defined( 'SNT_PATH' ) )    { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', '4.11.0' ); }

require_once __DIR__ . '/../inc/command-palette.php';

// ─── Helper: fire the enqueue callbacks + return the enqueued handles ────
function cpl_run_enqueue() {
	$GLOBALS['__test_enqueued'] = array();
	foreach ( $GLOBALS['__test_action_callbacks']['admin_enqueue_scripts'] ?? array() as $cb ) {
		$cb();
	}
	return $GLOBALS['__test_enqueued'];
}

// ─── Harness ─────────────────────────────────────────────────────────────
$pass = 0; $fail = 0;
function cpl_eq( $e, $a, $msg ) {
	global $pass, $fail;
	if ( $e === $a ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $e, true ) . "\n    Actual:   " . var_export( $a, true ) . "\n"; }
}

echo "Classic command palette suite\n";

// ─── Test 1 (#1626): one registration per document ───────────────────────
// On an OpenStation document the classic contributor is never enqueued: the
// shell's copy is the sn-cmd-* registration and a chromeless window's iframe
// bridge has nothing of ours to republish.
echo "\nTest 1: the contributor is gated off OpenStation documents\n";
$GLOBALS['__os_shell'] = true;
cpl_eq( array(), cpl_run_enqueue(), 'shell request: nothing is enqueued' );
$GLOBALS['__os_shell'] = false;
$GLOBALS['__os_chromeless'] = true;
cpl_eq( array(), cpl_run_enqueue(), 'chromeless window request: nothing is enqueued' );
$GLOBALS['__os_chromeless'] = false;
cpl_eq( array( 'snt-command-palette' ), cpl_run_enqueue(), 'classic wp-admin enqueues snt-command-palette' );
cpl_eq( true, in_array( 'snt-ability-run', $GLOBALS['__test_deps']['snt-command-palette'] ?? array(), true ), 'the script declares the ability runner it calls' );

// ─── Test 2: the script registers the four actions and nothing else ──────
// WordPress lists the admin menu, Add Post and a search over posts itself.
echo "\nTest 2: the commands the script registers, and what each one runs\n";
$out = json_decode( (string) shell_exec( 'node ' . escapeshellarg( __DIR__ . '/js/command-palette-commands.js' ) ), true );
cpl_eq(
	array(
		array( 'signal-noise/purge-caches', 'SN: Purge all caches' ),
		array( 'signal-noise/clear-template-overrides', 'SN: Clear template overrides' ),
		array( 'signal-noise/force-check-updates', 'SN: Force-check updates' ),
		array( 'signal-noise/get-deploy-status', 'SN: Show deploy status' ),
	),
	$out['commands'] ?? null,
	'the four actions, in order'
);
cpl_eq( array(), $out['requests'] ?? null, 'loading the script makes no request' );
cpl_eq(
	array(
		array( 'signal-noise/purge-all-caches', array() ),
		array( 'signal-noise/clear-template-overrides', array() ),
		array( 'signal-noise/get-deploy-status', array( 'force_refresh' => true ) ),
		array( 'signal-noise/get-deploy-status', null ),
	),
	$out['runs'] ?? null,
	'each command runs its ability with its input'
);
cpl_eq( 4, $out['closed'] ?? null, 'each command closes the palette' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
