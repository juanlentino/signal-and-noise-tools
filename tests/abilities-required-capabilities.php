<?php
/**
 * Abilities gated on manage_options alone declare it to core, and nothing
 * about who may run them moved.
 *
 * Core 7.2 added `required_capabilities` to wp_register_ability(). It ADDS
 * to the permission callback (WP_Ability::check_permissions() at tag 7.2.0:
 * every listed capability first, then the callback, both must pass), so the
 * declaration sits BESIDE snt_ability_perm_manage_options, never in its
 * place. For a callback that is exactly current_user_can( 'manage_options' ),
 * "manage_options and manage_options" is the same answer for every user.
 *
 * What the declaration buys is core's own: the capability is in the ability's
 * REST record, and wp_get_abilities( has_required_capabilities ) can leave
 * out abilities the asking user could never run.
 *
 * Pinned:
 *  1. every registration in inc/ whose callback is the manage_options helper
 *     declares array( 'manage_options' ), and no other registration declares
 *     anything (the remote twins and every callback that checks more than
 *     one thing are untouched);
 *  2. on core's real WP_Ability, the declared ability answers exactly as the
 *     undeclared one, for an administrator and for everyone else.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/abilities-required-capabilities.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

echo "1. the source: every manage_options-only registration, and only those\n";
$helper   = "'permission_callback'\s*=>\s*'snt_ability_perm_manage_options',";
$declared = "'required_capabilities'\s*=>\s*array\( 'manage_options' \),";
$n_helper = 0; $n_pair = 0; $n_any = 0; $bare = array(); $stray = array();
$files    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( __DIR__ . '/../inc', FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	if ( 'php' !== $file->getExtension() ) { continue; }
	$src  = (string) file_get_contents( $file->getPathname() );
	$name = 'inc' . str_replace( (string) realpath( __DIR__ . '/../inc' ), '', (string) realpath( $file->getPathname() ) );
	$h    = preg_match_all( "/^\s*{$helper}/m", $src );
	$p    = preg_match_all( "/^(\s*){$helper}[^\n]*\n\\1{$declared}/m", $src );
	$a    = preg_match_all( "/^\s*'required_capabilities'\s*=>/m", $src );
	$n_helper += $h; $n_pair += $p; $n_any += $a;
	if ( $h !== $p ) { $bare[] = "$name ($p of $h)"; }
	if ( $a !== $p ) { $stray[] = "$name ($a declared, $p beside the helper)"; }
}
ok( $n_helper >= 90, "found the registrations ($n_helper use snt_ability_perm_manage_options)" );
ok( array() === $bare, "all $n_helper declare array( 'manage_options' ) on the next line" . ( $bare ? ' [missing: ' . implode( ', ', $bare ) . ']' : '' ) );
ok( array() === $stray && $n_any === $n_pair, 'no other registration declares required_capabilities' . ( $stray ? ' [' . implode( ', ', $stray ) . ']' : '' ) );
$helper_src = (string) file_get_contents( __DIR__ . '/../inc/abilities-permission-helpers.php' );
ok( 1 === preg_match( "/function snt_ability_perm_manage_options\(\) \{\s*return current_user_can\( 'manage_options' \);\s*\}/", $helper_src ), 'the helper is still exactly current_user_can( \'manage_options\' ): the identity below rests on it' );

echo "2. core's WP_Ability: the same answer with and without the declaration\n";
require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'abilities-api/class-wp-ability.php' ) );
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return $s; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function _doing_it_wrong( $fn, $msg, $ver ) { $GLOBALS['__rc_wrong'][] = "$fn: $msg"; }
function wp_parse_args( $a, $d = array() ) { return array_merge( $d, (array) $a ); }
function sanitize_key( $k ) { return strtolower( (string) $k ); }
if ( ! function_exists( 'array_all' ) ) { function array_all( array $a, callable $f ) { foreach ( $a as $k => $v ) { if ( ! $f( $v, $k ) ) { return false; } } return true; } } // core's compat.php polyfill; native from PHP 8.4.
$GLOBALS['__rc_caps'] = array(); $GLOBALS['__rc_asked'] = 0; $GLOBALS['__rc_wrong'] = array();
function current_user_can( $cap, ...$args ) { $GLOBALS['__rc_asked']++; return in_array( $cap, $GLOBALS['__rc_caps'], true ); }

$GLOBALS['__rc_abilities'] = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__rc_abilities'][ $slug ] = $args; }
foreach ( array( 'abilities-permission-helpers.php', 'abilities-watches.php', 'abilities-sn-posts.php', 'abilities-provenance.php', 'abilities-corpus-integrity.php', 'abilities-system-register-parts.php', 'uptime-status.php', 'abilities-health.php', 'abilities-analytics-sections.php', 'abilities-remote-set-parts.php' ) as $f ) {
	require_once __DIR__ . '/../inc/' . $f;
}
do_action( 'wp_abilities_api_init' );

$users  = array( 'an administrator' => array( 'manage_options', 'edit_posts', 'read' ), 'an editor' => array( 'edit_posts', 'read' ), 'a visitor' => array() );
$n_same = 0; $n_decl = 0; $diff = array(); $twins = 0; $twin_decl = array();
foreach ( $GLOBALS['__rc_abilities'] as $slug => $args ) {
	if ( 'snt_ability_perm_manage_options' !== ( $args['permission_callback'] ?? null ) ) {
		$twins++;
		if ( array_key_exists( 'required_capabilities', $args ) ) { $twin_decl[] = $slug; }
		continue;
	}
	$n_decl++;
	$args['execute_callback'] = static function () { return array(); };
	$bare = $args;
	unset( $bare['required_capabilities'] );
	$with    = new WP_Ability( $slug, $args );
	$without = new WP_Ability( $slug, $bare );
	if ( array( 'manage_options' ) !== $with->get_required_capabilities() ) { $diff[] = "$slug: core did not take the declaration"; }
	foreach ( $users as $who => $caps ) {
		$GLOBALS['__rc_caps'] = $caps;
		$a = $with->check_permissions( array() );
		$b = $without->check_permissions( array() );
		if ( $a !== $b || $a !== in_array( 'manage_options', $caps, true ) ) { $diff[] = "$slug as $who: " . var_export( $a, true ) . ' vs ' . var_export( $b, true ); } else { $n_same++; }
	}
}
ok( $n_decl >= 15, "the capture exercised real registrations ($n_decl gated on manage_options, $twins on another callback)" );
ok( array() === $diff && $n_same === $n_decl * count( $users ), "declared and undeclared give the same answer, $n_same of " . ( $n_decl * count( $users ) ) . ' ability-and-user pairs' . ( $diff ? ' [' . implode( '; ', array_slice( $diff, 0, 5 ) ) . ']' : '' ) );
ok( $twins > 0 && array() === $twin_decl, "the $twins registrations on another callback (the remote twins among them) declare nothing" . ( $twin_decl ? ' [' . implode( ', ', $twin_decl ) . ']' : '' ) );
ok( array() === $GLOBALS['__rc_wrong'], 'core raised no _doing_it_wrong over the declaration' . ( $GLOBALS['__rc_wrong'] ? ' [' . implode( '; ', array_slice( array_unique( $GLOBALS['__rc_wrong'] ), 0, 3 ) ) . ']' : '' ) );

// The declaration is additive in core: a capability alone never opens what the callback closes.
$GLOBALS['__rc_caps'] = array( 'manage_options' );
$closed = new WP_Ability( 'signal-noise/rc-control', array( 'label' => 'x', 'description' => 'x', 'category' => 'x', 'execute_callback' => static function () { return 1; }, 'permission_callback' => static function () { return false; }, 'required_capabilities' => array( 'manage_options' ) ) );
ok( false === $closed->check_permissions(), 'control: holding the capability does not open an ability whose callback says no (core adds, it does not replace)' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
