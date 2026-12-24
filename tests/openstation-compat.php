<?php
/**
 * Standalone fixture tests for inc/openstation-compat.php: the wrappers this
 * plugin calls OpenStation through. Each one answers safely when OpenStation
 * is not installed, and calls the shell's own function when it is.
 *
 * Run: php tests/openstation-compat.php
 *
 * @since plugin v10.43.0
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require_once __DIR__ . '/lib/inc-population.php'; // #987: inc/ is walked, not top-level-globbed.
define( 'ABSPATH', '/' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

require_once __DIR__ . '/../inc/openstation-compat.php';

echo "openstation-compat — v10.43.0\n\n";

/* ════════════════════════════════════════════════════════════════════════
 * 1. OpenStation is not installed.
 * ════════════════════════════════════════════════════════════════════════ */

ok( false === snt_os_active(), 'snt_os_active() is false without OpenStation' );
ok( false === snt_os_register_widget_available(), 'snt_os_register_widget_available() is false without OpenStation' );
ok( false === snt_os_register_icon_available(), 'snt_os_register_icon_available() is false without OpenStation' );
ok( false === snt_os_is_enabled(), 'snt_os_is_enabled() is false without OpenStation' );
ok( null === snt_os_register_command( array( 'slug' => 'x' ) ), 'snt_os_register_command() returns null without OpenStation (never fatals)' );
ok( null === snt_os_register_widget( 'x', array() ), 'snt_os_register_widget() returns null without OpenStation' );
ok( null === snt_os_register_icon( 'x', array() ), 'snt_os_register_icon() returns null without OpenStation' );
ok( null === snt_os_ai_ability_tool_name( 'signal-noise/x' ), 'snt_os_ai_ability_tool_name() returns null without OpenStation' );

/* ════════════════════════════════════════════════════════════════════════
 * 2. OpenStation is installed: every wrapper calls the shell's function.
 *
 *    Declared CONDITIONALLY: PHP hoists unconditional top-level functions to
 *    the start of the script, which would make section 1 false.
 * ════════════════════════════════════════════════════════════════════════ */

if ( ! function_exists( 'openstation_register_command' ) ) {
	function openstation_register_command( $args = array() ) { $GLOBALS['__os_calls'][] = array( 'fn' => 'openstation_register_command', 'args' => $args ); return 'os-command'; }
}
if ( ! function_exists( 'openstation_register_widget' ) ) {
	function openstation_register_widget( $id, $args = array() ) { $GLOBALS['__os_calls'][] = array( 'fn' => 'openstation_register_widget', 'id' => $id ); return 'os-widget'; }
}
if ( ! function_exists( 'openstation_register_icon' ) ) {
	function openstation_register_icon( $id, $args = array() ) { $GLOBALS['__os_calls'][] = array( 'fn' => 'openstation_register_icon', 'id' => $id ); return 'os-icon'; }
}
if ( ! function_exists( 'openstation_is_enabled' ) ) {
	function openstation_is_enabled() { return true; }
}
if ( ! function_exists( 'openstation_ai_ability_tool_name' ) ) {
	function openstation_ai_ability_tool_name( $name ) { return 'os:' . $name; }
}

ok( true === snt_os_active(), 'snt_os_active() is true once OpenStation exists' );
ok( true === snt_os_register_widget_available(), 'widget registration is available' );
ok( true === snt_os_register_icon_available(), 'icon registration is available' );
ok( true === snt_os_is_enabled(), 'snt_os_is_enabled() calls openstation_is_enabled()' );

$GLOBALS['__os_calls'] = array();
ok( 'os-command' === snt_os_register_command( array( 'slug' => 'sn-cmd-x' ) ), 'snt_os_register_command() calls openstation_register_command() and returns its value' );
ok( 'os-widget' === snt_os_register_widget( 'sn-widget-x', array() ), 'snt_os_register_widget() calls openstation_register_widget()' );
ok( 'os-icon' === snt_os_register_icon( 'sn-icon-x', array() ), 'snt_os_register_icon() calls openstation_register_icon()' );
ok( 'os:signal-noise/x' === snt_os_ai_ability_tool_name( 'signal-noise/x' ), 'snt_os_ai_ability_tool_name() calls the shell transform' );
ok( 3 === count( $GLOBALS['__os_calls'] ), 'each register wrapper called the shell exactly once (command, widget, icon)' );

// ── the doc cannot go stale silently (v12.6.4) ──────────────────────────
//
// Two failures kept recurring in this file's own history: a docblock asserting
// a version the owner had already moved past, and upstream `file.php:LINE`
// citations that every release invalidates. Both are hand-maintained facts
// with nothing checking them, which is the shape that survives for months.
//
// These pins replace the hand-maintained parts with derived ones. The NAME of
// a hook is stable — verified unchanged across v1.1.0, v1.1.1 and v1.1.2 —
// so names are what the doc cites. Line numbers are not stable and are now
// forbidden outright.
echo "\n── docs/openstation-compat.md is self-checking ──\n";

$doc_path = __DIR__ . '/../docs/openstation-compat.md';
$doc      = (string) file_get_contents( $doc_path );
ok( '' !== $doc, 'the compat doc is readable' );

// 1. Every openstation_* name this plugin CONSUMES must be documented.
//    Adding an integration point without documenting it now fails here,
//    rather than being noticed two releases later.
$inc_names = array();
foreach ( snt_test_inc_files() as $f ) {
	// The lookbehind is load-bearing. Without it this matched `openstation_shell`
	// inside OUR OWN `sn_login_request_is_openstation_shell()` and demanded we
	// document a name upstream has never had. Same missing-boundary bug as
	// `revision.php` matching inside `restore-revision.php` in
	// tests/sn-apply-surface-coverage.php — a substring is not a symbol.
	if ( preg_match_all( '/(?<![A-Za-z0-9_])openstation_[a-z0-9_]+/', (string) file_get_contents( $f ), $m ) ) {
		foreach ( $m[0] as $name ) { $inc_names[ $name ] = true; }
	}
}
$inc_names = array_keys( $inc_names );
sort( $inc_names );
$undocumented = array();
foreach ( $inc_names as $name ) {
	if ( false === strpos( $doc, $name ) ) { $undocumented[] = $name; }
}
// CONTROL for the boundary above: a real seam name is found, and the same name
// embedded in a longer identifier is NOT. Without this the lookbehind could be
// tightened into matching nothing and the sweep would pass over an empty set.
$os_probe = array();
preg_match_all( '/(?<![A-Za-z0-9_])openstation_[a-z0-9_]+/', 'openstation_register_widget( $x ); sn_login_request_is_openstation_shell( $y );', $os_probe );
ok( array( 'openstation_register_widget' ) === $os_probe[0],
	'BOUNDARY: a bare seam name matches, the same text inside our own identifier does not — got [' . implode( ', ', $os_probe[0] ) . ']' );

ok( array() !== $inc_names, 'the sweep found openstation_* names to check (guards against a regex that matches nothing)' );
ok(
	array() === $undocumented,
	'every openstation_* name consumed by inc/ is documented' . ( $undocumented ? ' — MISSING: ' . implode( ', ', $undocumented ) : ' (' . count( $inc_names ) . ' names)' )
);

// 1b. The VERIFICATION STAMP. The doc's "last verified against vX" was prose
//     only, and it sat at v1.1.2 while upstream shipped v1.1.3, v1.1.4, v1.1.5
//     and v1.1.6 — a manual verification going stale is invisible unless the
//     claim is somewhere a machine can read it. The stamp is that place, and
//     the prose must agree with it, so the two cannot drift.
//
//     This pins SHAPE and AGREEMENT, not truth: nothing here can confirm the
//     seams still exist upstream, because that needs the network and a tag.
//     What it removes is the silent case — a stamp that is missing, malformed,
//     or contradicted by the sentence beside it.
if ( preg_match( '/<!--\s*openstation-verified:\s*(v[0-9]+\.[0-9]+\.[0-9]+)\s+([0-9]{4}-[0-9]{2}-[0-9]{2})\s*-->/', $doc, $stamp ) ) {
	ok( true, 'the doc carries a machine-readable verification stamp (' . $stamp[1] . ', ' . $stamp[2] . ')' );

	// The prose heading must name the SAME version. A stamp nobody updated
	// beside a sentence somebody did is worse than neither.
	$prose = array();
	preg_match_all( '/\*\*Last verified against `(v[0-9]+\.[0-9]+\.[0-9]+)`\*\*/', $doc, $prose );
	ok( array( $stamp[1] ) === array_unique( $prose[1] ),
		'the prose "Last verified against" names exactly the stamped version — stamp ' . $stamp[1]
		. ', prose [' . implode( ', ', array_unique( $prose[1] ) ) . ']' );

	// A date that cannot be parsed is a stamp that cannot be aged.
	ok( false !== strtotime( $stamp[2] ), 'the stamped date parses, so its age is readable' );
} else {
	ok( false, 'the doc carries a machine-readable verification stamp <!-- openstation-verified: vX.Y.Z YYYY-MM-DD --> — it is MISSING or malformed' );
}

// 2. No upstream file.php:LINE citations. They are wrong on the next release
//    and there is no error state for a stale line number — it just quietly
//    points at the wrong code. Cite the file and the call expression instead;
//    both survive a release, and the call expression is what you would grep
//    for anyway.
preg_match_all( '/[A-Za-z0-9_-]+\.php:[0-9]+/', $doc, $lm );
ok(
	array() === $lm[0],
	'the doc cites no upstream line numbers' . ( $lm[0] ? ' — found ' . count( $lm[0] ) . ': ' . implode( ', ', array_slice( array_unique( $lm[0] ), 0, 6 ) ) : '' )
);

preg_match_all( '/[A-Za-z0-9_-]+\.php:[0-9]+/', (string) file_get_contents( __DIR__ . '/../inc/openstation-compat.php' ), $cm );
ok(
	array() === $cm[0],
	'the compat layer cites no upstream line numbers either' . ( $cm[0] ? ' — found ' . count( $cm[0] ) . ': ' . implode( ', ', array_unique( $cm[0] ) ) : '' )
);

// 3. #1619: the #819 sentence states the upstream STATE and agrees with the
//    code. While the runtime's open_url skips the remap registry the plugin
//    carries two interceptors (armDoorClicks in assets/os-settings-tab.js and
//    the app's openLink asking tryNativeRemap first, 14.7.6). The doc read
//    "filed and fixed alongside" for an OPEN pull request, the one record
//    that read as if the interceptors were already redundant. When #819
//    merges and ships in a release the site runs, the interceptors go and
//    this sentence moves with them: the pin below fails in either direction.
$m819 = array();
preg_match( '/[^\n]*WordPress\/openstation#820[^\n]*/', $doc, $m819 );
$s819 = (string) ( $m819[0] ?? '' );
$has_interceptor = false !== strpos( (string) file_get_contents( __DIR__ . '/../assets/os-settings-tab.js' ), 'function armDoorClicks' );
ok( '' !== $s819 && false === strpos( $s819, 'fixed alongside' ), 'the doc names the #820 gap without calling #819 fixed' );
ok( $has_interceptor && false !== strpos( $s819, '#819 (open, unmerged' ),
	'the #819 sentence reads open/unmerged while assets/os-settings-tab.js still carries armDoorClicks, the interceptor that exists because it is' );
ok( false !== strpos( $s819, 'os-settings-tab.js' ) && false !== strpos( $s819, 'tryNativeRemap' ),
	'...and it records both interceptors, so the compat doc no longer reads as if they were redundant' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
