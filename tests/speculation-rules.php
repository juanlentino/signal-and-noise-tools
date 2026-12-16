<?php
/**
 * Standalone fixture tests for inc/speculation-rules.php (v4.10.0, T6).
 *
 * Verifies the two WP-core Speculation Rules filter callbacks:
 *   - sn_speculation_configuration()      → wp_speculation_rules_configuration
 *   - sn_speculation_href_exclude_paths() → wp_speculation_rules_href_exclude_paths
 *
 * Plus the settings-roundtrip regression (modelled on
 * tests/settings-save-preserves-subtrees.php): saving the Identity tab must
 * NOT clobber a pre-existing `perf` subtree (the whole-option-replace hazard).
 *
 * Run: php tests/speculation-rules.php
 *
 * @since plugin v4.10.0
 */

// SECURITY: CLI / WP-CLI only (mirrors sibling fixtures).
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
    http_response_code( 404 );
    exit;
}

define( 'ABSPATH', '/' );

// ── Minimal WP + settings stubs (match real types/effects, not just shape) ──
$GLOBALS['__options'] = array();
function get_option( $name, $default = false ) {
    return array_key_exists( $name, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $name ] : $default;
}
function update_option( $name, $value ) {
    $GLOBALS['__options'][ $name ] = $value;
    return true;
}
function get_bloginfo( $what ) {
    return $what === 'name' ? 'TestSite' : '';
}
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_title( $s ) { return strtolower( trim( (string) $s ) ); }
function esc_url_raw( $s ) { return trim( (string) $s ); }
// Real stripslashes_deep behavior (sn_settings_save() unslashes its payload
// as of v9.36.1) — a no-op for the clean literals this fixture passes.
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
// add_filter is a no-op here — we call the callbacks directly to test behavior.
if ( ! function_exists( 'add_filter' ) ) { function add_filter() {} }

// Configurable login slug stub (real impl lives in inc/login-hide.php, which
// runs WP-dependent file-scope code we don't want to load standalone).
$GLOBALS['__login_slug'] = 'sn-login';
function sn_login_get_slug() { return $GLOBALS['__login_slug']; }

// 17.4.4 (#1612): settings.php hooks register_setting() on init at file scope.
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
require __DIR__ . '/../inc/settings.php';
require __DIR__ . '/../inc/speculation-rules.php';

$pass = 0;
$fail = 0;
function assertEq( $expected, $actual, $label ) {
    global $pass, $fail;
    if ( $expected === $actual ) {
        $pass++;
        echo "PASS: $label\n";
    } else {
        $fail++;
        echo "FAIL: $label — expected " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . "\n";
    }
}
function assertContains( $needle, array $haystack, $label ) {
    global $pass, $fail;
    if ( in_array( $needle, $haystack, true ) ) {
        $pass++;
        echo "PASS: $label\n";
    } else {
        $fail++;
        echo "FAIL: $label — " . var_export( $needle, true ) . " not in " . var_export( $haystack, true ) . "\n";
    }
}
function assertNotContains( $needle, array $haystack, $label ) {
    global $pass, $fail;
    if ( ! in_array( $needle, $haystack, true ) ) {
        $pass++;
        echo "PASS: $label\n";
    } else {
        $fail++;
        echo "FAIL: $label — " . var_export( $needle, true ) . " unexpectedly in " . var_export( $haystack, true ) . "\n";
    }
}

// ── 1. Default: perf.speculative_loading deep-merges to true on a fresh install ──
sn_setting_reset_cache();
assertEq( true, sn_setting( 'perf.speculative_loading', 'SENTINEL' ), 'fresh install: perf.speculative_loading defaults to true (deep-merge)' );

// ── 2. Config filter ON: returns prerender/moderate ──
sn_setting_reset_cache();
$config_on = sn_speculation_configuration( array( 'mode' => 'auto', 'eagerness' => 'auto' ) );
assertEq( array( 'mode' => 'prerender', 'eagerness' => 'moderate' ), $config_on, 'config ON returns prerender/moderate' );
// 2026-10-24: core passes null for a logged-in visitor; that stays off.
assertEq( null, sn_speculation_configuration( null ), 'core\'s null (a logged-in visitor) stays null: no prerender for the admin bar' );

// ── 3. Config filter OFF: core's own configuration passes through unchanged ──
// 2026-11: a plugin setting complements a core function and never turns it
// off. Off used to return null, which removed core's own speculative loading.
sn_setting_update( 'perf.speculative_loading', false );
sn_setting_reset_cache();
$core_default = array( 'mode' => 'auto', 'eagerness' => 'auto' );
assertEq( $core_default, sn_speculation_configuration( $core_default ), 'config OFF returns the incoming array unchanged: core\'s own default applies' );
$other = array( 'mode' => 'prefetch', 'eagerness' => 'eager' );
assertEq( $other, sn_speculation_configuration( $other ), 'config OFF passes through whatever another filter set, untouched' );
assertEq( null, sn_speculation_configuration( null ), 'config OFF: core\'s null (a logged-in visitor, plain permalinks) stays null' );
assertContains( '/contact/*', sn_speculation_href_exclude_paths( array(), 'prefetch' ), 'config OFF: /contact/* is still excluded, since core\'s own rules are now emitted' );

// Re-enable for the exclude-path tests.
sn_setting_update( 'perf.speculative_loading', true );
sn_setting_reset_cache();

// ── 4. Exclude-paths is ADDITIVE: keeps a pre-existing path, adds /contact/* ──
$GLOBALS['__login_slug'] = 'sn-login';
$existing = array( '/secret-area/*' );
$result   = sn_speculation_href_exclude_paths( $existing, 'prerender' );
assertContains( '/secret-area/*', $result, 'exclude-paths keeps the pre-existing path' );
assertContains( '/contact/*', $result, 'exclude-paths adds /contact/*' );

// ── 5. Does NOT re-add core-owned exclusions (core already excludes these) ──
assertNotContains( '/wp-admin/*', $result, 'exclude-paths does NOT re-add /wp-admin/*' );
assertNotContains( '/wp-login.php', $result, 'exclude-paths does NOT re-add /wp-login.php' );

// ── 6. The login slug is NEVER in the exclusions (2026-10-18) ──
// The rules are printed into every public page, so listing the masked login
// slug here published the door on every page (found live after a slug
// change). Nothing public links to the door, and speculation rules only act
// on links on the page, so the exclusion protected nothing.
$GLOBALS['__login_slug'] = 'my-secret-login';
$result_custom = sn_speculation_href_exclude_paths( array(), 'prerender' );
assertNotContains( '/my-secret-login', $result_custom, 'the bare login slug is not published in the rules' );
assertNotContains( '/my-secret-login/*', $result_custom, 'nor its wildcard' );
assertEq( 0, count( array_filter( $result_custom, static function ( $p ) { return false !== strpos( $p, 'my-secret-login' ); } ) ), 'no rule mentions the slug at all' );
$GLOBALS['__login_slug'] = 'sn-login';

// ── 7. Core 7.2's /random/ is not listed (2026-12-16) ──
// The list is an inline script on every public page, and the theme's strict
// CSP (a Cloudflare Transform Rule) lists its hash; this plugin prints no
// link to /random/, so listing it would change that hash and protect
// nothing. Exactly one path is ours.
assertEq( array( '/contact/*' ), sn_speculation_href_exclude_paths( array(), 'prerender' ), 'the list S&N adds is /contact/* and nothing else: /random/ is not in it' );

// ── 7. Settings roundtrip: saving Identity preserves a pre-existing perf subtree ──
sn_setting_update( 'perf.speculative_loading', false );
sn_setting_reset_cache();
assertEq( false, sn_setting( 'perf.speculative_loading', 'SENTINEL' ), 'precondition: perf.speculative_loading set to false' );

sn_settings_save( array(
    'identity_site_name'        => 'New Site Name',
    'identity_site_description' => 'New tagline',
) );
sn_setting_reset_cache();

assertEq( 'New Site Name', sn_setting( 'identity.site_name', '' ), 'Identity save persisted its own field' );
assertEq( false, sn_setting( 'perf.speculative_loading', 'SENTINEL' ), 'perf subtree survives an Identity save (v4.10.0 preservation guard)' );

echo "\n";
echo "Result: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
