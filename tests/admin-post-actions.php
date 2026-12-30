<?php
/**
 * Unit tests for the extracted admin POST action handlers
 * (inc/admin-post-actions.php) + the dispatch map (inc/admin-post-handler.php).
 *
 * Before v4.5.3 these lived inside a 270-line if/elseif in
 * sn_handle_admin_post() with ZERO unit coverage. Each handler is now a
 * standalone fn( array $post ): string returning a flash code, so flash +
 * side effects are assertable directly.
 *
 * Run: php tests/admin-post-actions.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );

$GLOBALS['__options'] = array();
function get_option( $name, $default = false ) {
	return array_key_exists( $name, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $name ] : $default;
}
function update_option( $name, $value, $autoload = null ) {
	$changed = ! array_key_exists( $name, $GLOBALS['__options'] ) || $GLOBALS['__options'][ $name ] !== $value;
	$GLOBALS['__options'][ $name ] = $value;
	return $changed; // mirror WP: returns false when the value is unchanged
}
function delete_option( $name ) { $had = array_key_exists( $name, $GLOBALS['__options'] ); unset( $GLOBALS['__options'][ $name ] ); return $had; } // false when there was nothing to delete, as core.
$GLOBALS['__tag_purges'] = array();
function sn_cf_purge_tag( $trigger = 'save' ) { $GLOBALS['__tag_purges'][] = $trigger; return true; }
function get_bloginfo( $what ) { return ''; }
function sanitize_text_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; }
function sanitize_textarea_field( $s ) { return is_string( $s ) ? trim( strip_tags( $s ) ) : ''; } // v7.5.0: strip tags like real WP (the now_save tag-strip assertion depends on it)
function sanitize_title( $s ) { return strtolower( trim( preg_replace( '~[^a-z0-9\-]+~i', '-', (string) $s ), '-' ) ); }
function esc_url_raw( $s ) { return $s; }
function wp_unslash( $v ) { return $v; }
function add_action( $hook, $cb = null, $p = 10, $a = 1 ) {}
$GLOBALS['__applied'] = array();
function apply_filters( $hook, $value, ...$args ) { $GLOBALS['__applied'][] = array( $hook, $args ); return $value; }
// The theme's purge chain is listening (2026.10.4: a settings save that
// changed something refreshes the cached pages).
function has_filter( $hook ) { return 'sn_purge_all_caches_result' === $hook; }
// Reason-surfacing task: sn_analytics_parse_funnels() (inc/analytics-sessions.php,
// required below so sn_handle_analytics_funnels_save()'s real parse path — and
// the flash-code encoding tests further down — are exercised, not stubbed)
// translates its reason text via __().
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }

// ─── Stubs for the Insights "Create draft" handler (T5) ──────────────
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) { define( 'MINUTE_IN_SECONDS', 60 ); }
class PA_WP_Error {
	public $code; public $message;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->message = $m; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $v ) { return $v instanceof PA_WP_Error; }
}
$GLOBALS['__transients'] = array();
function set_transient( $k, $v, $exp = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function get_transient( $k ) { return isset( $GLOBALS['__transients'][ $k ] ) ? $GLOBALS['__transients'][ $k ] : false; }
function delete_transient( $k ) { unset( $GLOBALS['__transients'][ $k ] ); return true; }
function get_current_user_id() { return 9; }
function get_edit_post_link( $id, $context = 'display' ) {
	return 'https://example.test/wp-admin/post.php?post=' . (int) $id . '&action=edit';
}
// v4.13.0: real Music-Identity constants (SN_SPOTIFY_*_OPT, SN_MUSO_PROFILE_OPT)
// + the real sn_spotify_invalidate_token() the save handler calls — bind the
// handler tests to the ACTUAL constant values, never test-local copies.
foreach ( array( 'NOW', 'ABOUT', 'USES', 'RESUME' ) as $slug ) { define( "SN_{$slug}_SLUG", strtolower( $slug ) ); }
function sn_page_schedule_overdue( $path ) { return false; } // tests/scheduled-post-direct-writes.php has the other answer.
require_once __DIR__ . '/../inc/muso-api.php';
require_once __DIR__ . '/../inc/spotify-api.php';

// v4.14.0: featured-release parser + constant (for sn_handle_music_save). The
// test guard suppresses the module's add_filter registration on require.
define( 'SN_MUSIC_FEATURED_TEST', true );
require_once __DIR__ . '/../inc/discography-store.php';
require_once __DIR__ . '/../inc/music-featured.php';

// Stub the sync orchestrator so sn_handle_music_sync() is testable without the
// Muso/Spotify network path (tests/discography-sync.php covers the real sync).
$GLOBALS['__music_sync_result'] = true;
$GLOBALS['__music_sync_calls']  = 0;
function sn_discography_run_sync() {
	$GLOBALS['__music_sync_calls']++;
	return $GLOBALS['__music_sync_result'];
}

require_once __DIR__ . '/../inc/settings.php';
// Reason-surfacing task: sn_handle_analytics_funnels_save() calls
// sn_analytics_parse_funnels() + reads SN_ANALYTICS_FUNNELS_ERR_KINDS, both
// defined here — required before admin-post-actions.php for load-order parity
// with the real bootstrap (signal-and-noise-tools.php), even though PHP only
// resolves the calls at invocation time.
require_once __DIR__ . '/../inc/analytics-sessions.php';
require_once __DIR__ . '/../inc/admin-post-actions.php';

// v6.23.0: sn_handle_analytics_exclude_save() sanitizes via the owner-exclusion
// module. The module registers an sn_beacon_enabled filter at load — stub
// add_filter; wp_roles + sanitize_key back the role allow-list. (The filter +
// status fns aren't exercised here; only the sanitizer feeds the handler.)
if ( ! function_exists( 'add_filter' ) ) { function add_filter( $h, $cb, $p = 10, $a = 1 ) {} }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $k ) ); } }
if ( ! function_exists( 'wp_roles' ) ) {
	function wp_roles() {
		return new class() { public function get_names() { return array( 'administrator' => 'Administrator', 'editor' => 'Editor' ); } };
	}
}
require_once __DIR__ . '/../inc/beacon-owner-exclusion.php';

require_once __DIR__ . '/../inc/admin-post-handler.php';
require_once __DIR__ . '/../inc/north-star.php'; // sn_handle_north_star_save
require_once __DIR__ . '/../inc/analytics-recompute.php'; // sn_handle_analytics_recompute
require_once __DIR__ . '/../inc/publish-window.php'; // sn_publish_window_minutes(), the clamp
require_once __DIR__ . '/../inc/publish-window-settings.php'; // sn_handle_analytics_publish_window_save
// Task 8: the schedule_run_now / schedule_repurge map entries point at handler
// bodies that live in inc/schedule-admin.php (kept there to keep the subsystem
// cohesive). Require it so the map's "every handler is callable" assertion can
// resolve them, the same pattern as requiring admin-post-actions.php above for
// its own handlers. The file registers no hooks at load and calls its
// sn_schedule_* dependencies only when a handler or a renderer runs, so
// requiring it in isolation is safe.
require_once __DIR__ . '/../inc/schedule-admin.php';
// v8.10.0 Redirects arc: the redirect_* map entries point at handler bodies in
// inc/redirects-admin.php (same subsystem-cohesion pattern as schedule-admin
// above). Its only load-time side effect is one add_action() for the render
// hook (add_action is stubbed above), so requiring it in isolation is safe.
require_once __DIR__ . '/../inc/redirects-admin.php';
// 2026-11-09: sn_handle_queue_weekday_save lives with the SN Queue's weekday rules.
require_once __DIR__ . '/../inc/abilities-content-queue-weekdays.php';
// v9.68.0: the analytics_landing_preview_save entry (and the whole
// flag-gated Overview (preview) lab it pointed into) is GONE — the mock
// graduated to the permanent, default 'overview' tab, which carries no
// admin-post surface of its own.

$pass = 0; $fail = 0;
function pa_eq( $e, $a, $msg ) {
	global $pass, $fail;
	if ( $e === $a ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $e, true ) . "\n    Actual:   " . var_export( $a, true ) . "\n"; }
}
function pa_reset_store() { $GLOBALS['__options'] = array(); sn_setting_reset_cache(); }

echo "\nTest: sn_handle_save_login()\n";
pa_reset_store();
pa_eq( 'login_empty', sn_handle_save_login( array() ), 'missing slug → login_empty' );
pa_eq( 'login_empty', sn_handle_save_login( array( 'login_slug' => '   ' ) ), 'blank slug → login_empty' );
pa_eq( 'login_saved', sn_handle_save_login( array( 'login_slug' => 'Secret Door' ) ), 'valid slug → login_saved' );
pa_eq( 'secret-door', sn_setting( 'login.slug' ), 'slug persisted + sanitized' );

echo "\nTest: sn_handle_audit_save_retention() clamps [7,365]\n";
pa_reset_store();
sn_handle_audit_save_retention( array( 'audit_retention_days' => 999 ) );
pa_eq( 365, sn_setting( 'audit.retention_days' ), '999 → 365 (max)' );
sn_handle_audit_save_retention( array( 'audit_retention_days' => 2 ) );
pa_eq( 7, sn_setting( 'audit.retention_days' ), '2 → 7 (min)' );
sn_handle_audit_save_retention( array( 'audit_retention_days' => 90 ) );
pa_eq( 90, sn_setting( 'audit.retention_days' ), '90 passes through' );
pa_eq( 'audit_retention_saved', sn_handle_audit_save_retention( array( 'audit_retention_days' => 45 ) ), 'changed → audit_retention_saved' );

echo "\nTest: sn_handle_save_identity()\n";
pa_reset_store();
pa_eq( 'identity_saved', sn_handle_save_identity( array( 'identity_site_name' => 'Acme' ) ), 'first save → identity_saved' );
pa_eq( 'identity_unchanged', sn_handle_save_identity( array( 'identity_site_name' => 'Acme' ) ), 'identical re-save → identity_unchanged' );
// 2026.10.4 audit (batch 4): the hint says the live site shows the change on
// its next request; the edge caches HTML, so a changed save purges it.
$purges = static fn() => array_values( array_filter( $GLOBALS['__applied'], static fn( $c ) => 'sn_purge_all_caches_result' === $c[0] ) );
pa_reset_store();
$GLOBALS['__applied'] = array();
sn_handle_save_identity( array( 'identity_site_name' => 'Acme' ) );
$p = $purges();
pa_eq( 1, count( $p ), 'a save that changed the identity purges the cached pages once' );
pa_eq( array( 'template_overrides' => false, 'object_cache' => false, 'sn_transients' => false, 'package_caches' => false, 'repopulate' => false, 'trigger' => 'settings' ), $p[0][1][0] ?? null, '...through the theme chain, named "settings" in the purge ledger: page caches only, never the overrides, the transients, the update checks or a blocking repopulate (review on #2020, P3-4)' );
$GLOBALS['__applied'] = array();
sn_handle_save_identity( array( 'identity_site_name' => 'Acme' ) );
pa_eq( 0, count( $purges() ), 'an unchanged save purges nothing' );
$GLOBALS['__applied'] = array();
sn_handle_save_theme( array( 'theme_notes_per_page' => 30 ) );
pa_eq( 1, count( $purges() ), 'a changed Front-End save purges too (notes per page is rendered)' );
$GLOBALS['__applied'] = array();
sn_handle_save_theme( array( 'theme_notes_per_page' => 30 ) );
pa_eq( 0, count( $purges() ), '...and the same values again purge nothing' );

echo "\nTest: sn_handle_music_save() — Muso profile; the Spotify creds are the keyring's now (15.3.1)\n";
pa_reset_store();
pa_eq( 'music_saved', sn_handle_music_save( array( 'sn_spotify_id' => 'real-id', 'sn_spotify_secret' => 'real-secret', 'sn_muso_profile' => 'pid-123' ) ), 'profile → music_saved' );
pa_eq( 'pid-123', get_option( SN_MUSO_PROFILE_OPT ), 'muso profile id persisted' );
pa_eq( false, array_key_exists( SN_SPOTIFY_ID_OPT, $GLOBALS['__options'] ) || array_key_exists( SN_SPOTIFY_SECRET_OPT, $GLOBALS['__options'] ), '15.3.1: posted Spotify fields are ignored here; the keyring handler owns those options' );
pa_eq( 'music_unchanged', sn_handle_music_save( array( 'sn_muso_profile' => 'pid-123' ) ), 'same profile → music_unchanged' );

// Changing the profile to a new value → music_saved.
pa_reset_store();
update_option( SN_MUSO_PROFILE_OPT, 'pid-old', false );
pa_eq( 'music_saved', sn_handle_music_save( array( 'sn_muso_profile' => 'pid-new' ) ), 'new profile id → music_saved' );
pa_eq( 'pid-new', get_option( SN_MUSO_PROFILE_OPT ), 'profile id updated' );
// Same profile re-submitted → music_unchanged.
pa_eq( 'music_unchanged', sn_handle_music_save( array( 'sn_muso_profile' => 'pid-new' ) ), 'identical profile, no cred change → music_unchanged' );

echo "\nTest: sn_handle_music_sync() drives the sync orchestrator (T6)\n";
$GLOBALS['__music_sync_calls']  = 0;
$GLOBALS['__music_sync_result'] = true;
pa_eq( 'music_synced', sn_handle_music_sync( array() ), 'successful sync → music_synced' );
pa_eq( 1, $GLOBALS['__music_sync_calls'], 'sync handler invokes sn_discography_run_sync once' );
update_option( SN_DISCOGRAPHY_OPTION, array( 'last_error' => 'Spotify failed for 1 of 3 releases.' ) );
pa_eq( 'music_synced_no_spotify', sn_handle_music_sync( array() ), 'credits synced while Spotify failed → its own code' );
require_once __DIR__ . '/../inc/admin-flash-messages.php';
pa_eq( 'warning', sn_admin_flash_messages()['music_synced_no_spotify'][0] ?? '', 'and that code has a warning to show' );
delete_option( SN_DISCOGRAPHY_OPTION );
$GLOBALS['__music_sync_result'] = false;
pa_eq( 'music_sync_failed', sn_handle_music_sync( array() ), 'failed sync (last-good kept) → music_sync_failed' );

echo "\nTest: sn_handle_music_save() — featured release (v4.14.0)\n";
pa_reset_store();
pa_eq( 'music_saved', sn_handle_music_save( array( 'sn_music_featured' => 'https://open.spotify.com/album/4m2880jivSbbyEGAKfITCa' ) ), 'valid featured URL → music_saved' );
$feat = get_option( SN_MUSIC_FEATURED_OPT );
pa_eq( 'album', is_array( $feat ) ? $feat['type'] : '', 'featured type parsed + stored' );
pa_eq( '4m2880jivSbbyEGAKfITCa', is_array( $feat ) ? $feat['id'] : '', 'featured id parsed + stored' );

// Invalid URL → error flash, nothing written.
pa_reset_store();
pa_eq( 'music_featured_invalid', sn_handle_music_save( array( 'sn_music_featured' => 'not a spotify link' ) ), 'invalid featured URL → music_featured_invalid' );
pa_eq( false, array_key_exists( SN_MUSIC_FEATURED_OPT, $GLOBALS['__options'] ), 'invalid featured: nothing stored' );

// 'clear' removes the featured option.
$GLOBALS['__options'][ SN_MUSIC_FEATURED_OPT ] = array( 'type' => 'track', 'id' => '6MuumbyTsu4CLaniAN0lBW' );
pa_eq( 'music_saved', sn_handle_music_save( array( 'sn_music_featured' => 'clear' ) ), "'clear' featured → music_saved" );
pa_eq( false, array_key_exists( SN_MUSIC_FEATURED_OPT, $GLOBALS['__options'] ), 'featured cleared' );
pa_eq( 'music_unchanged', sn_handle_music_save( array( 'sn_music_featured' => 'clear' ) ), 'nothing to clear → music_unchanged' );

// A changed player refreshes the pages that show it.
pa_reset_store();
$disco = static function () { return count( array_filter( $GLOBALS['__tag_purges'], static fn( $t ) => 'discography' === $t ) ); };
$GLOBALS['__tag_purges'] = array();
sn_handle_music_save( array( 'sn_music_featured' => 'https://open.spotify.com/album/4m2880jivSbbyEGAKfITCa' ) );
pa_eq( 1, $disco(), 'a new featured release purges the pages once' );
sn_handle_music_save( array( 'sn_music_featured' => 'https://open.spotify.com/album/4m2880jivSbbyEGAKfITCa', 'sn_muso_profile' => 'pid-9' ) );
pa_eq( 1, $disco(), 'the same release again, with another profile id, does not' );
sn_handle_music_save( array( 'sn_music_featured' => 'clear' ) );
pa_eq( 2, $disco(), 'clearing it does' );

// Re-submitting the same featured (the round-tripped open URL) → unchanged.
$GLOBALS['__options'][ SN_MUSIC_FEATURED_OPT ] = array( 'type' => 'album', 'id' => '4m2880jivSbbyEGAKfITCa' );
pa_eq( 'music_unchanged', sn_handle_music_save( array( 'sn_music_featured' => 'https://open.spotify.com/album/4m2880jivSbbyEGAKfITCa' ) ), 'same featured re-submitted → music_unchanged' );

// ─── Analytics credential handlers (S2) ──────────────────────────────────────
// Define the option-name constants (mirrors analytics-api.php). Done here (not
// via require_once of analytics-api.php) because the real module uses
// wp_remote_post which isn't available in this CLI harness.
if ( ! defined( 'SN_CF_ANALYTICS_TOKEN_OPT' ) ) { define( 'SN_CF_ANALYTICS_TOKEN_OPT', 'sn_cf_analytics_token' ); }
if ( ! defined( 'SN_CF_ACCOUNT_ID_OPT' ) )      { define( 'SN_CF_ACCOUNT_ID_OPT', 'sn_cf_account_id' ); }
// SN_ANALYTICS_ERR_KEY is a class const in analytics-api.php (not required in this
// harness); define an equivalent so sn_handle_analytics_test()'s delete_transient()
// call resolves without a PHP fatal.
if ( ! defined( 'SN_ANALYTICS_ERR_KEY' ) )       { define( 'SN_ANALYTICS_ERR_KEY', 'sn_analytics_last_error' ); }

// sn_mask_secret is referenced in flash-messages but not needed inside
// the handler; it's already absent from this harness and that's fine.

// Seam functions — toggled via $GLOBALS so each test controls their return value.
// The real implementations are in inc/analytics-api.php; these thin stubs let the
// handler run in the CLI test environment without network access.
if ( ! function_exists( 'sn_analytics_config' ) ) {
	function sn_analytics_config() {
		return isset( $GLOBALS['__analytics_config'] ) ? $GLOBALS['__analytics_config'] : null;
	}
}
if ( ! function_exists( 'sn_analytics_probe' ) ) {
	function sn_analytics_probe() {
		return isset( $GLOBALS['__analytics_probe'] ) ? (bool) $GLOBALS['__analytics_probe'] : false;
	}
}

echo "\nTest: sn_handle_analytics_test() — unconfigured, ok, err\n";
$GLOBALS['__analytics_config'] = null;
pa_eq( 'analytics_test_unconfigured', sn_handle_analytics_test( array() ), 'null config → analytics_test_unconfigured' );
$GLOBALS['__analytics_config'] = array( 'account_id' => 'acct', 'token' => 'tok' );
$GLOBALS['__analytics_probe']  = true;
pa_eq( 'analytics_test_ok', sn_handle_analytics_test( array() ), 'probe ok → analytics_test_ok' );
$GLOBALS['__analytics_probe'] = false;
pa_eq( 'analytics_test_err', sn_handle_analytics_test( array() ), 'probe err → analytics_test_err' );
// The notice renders on the next request: the handler keeps this test's own
// error (code and message only; the URL carries the account id).
$GLOBALS['__ae_last_err'] = array( 'url' => 'https://api.cloudflare.com/client/v4/accounts/SECRETACCT/x', 'code' => 403, 'message' => 'no permission', 'when' => time() );
if ( ! function_exists( 'sn_analytics_last_error' ) ) {
	function sn_analytics_last_error( $since = 0 ) { $e = $GLOBALS['__ae_last_err']; return is_array( $e ) && (int) $e['when'] >= (int) $since ? $e : null; } // as inc/analytics-api.php
}
sn_handle_analytics_test( array() );
pa_eq( array( 'code' => 403, 'message' => 'no permission' ), get_transient( 'sn_analytics_test_error' ), 'a failed test keeps its own error for the notice, without the URL' );
$GLOBALS['__ae_last_err']['when'] = time() - 120;
sn_handle_analytics_test( array() );
pa_eq( false, get_transient( 'sn_analytics_test_error' ), 'an error recorded before the test began is not kept as the test\'s' );
$GLOBALS['__analytics_probe'] = true;
$GLOBALS['__ae_last_err']['when'] = time();
sn_handle_analytics_test( array() );
pa_eq( false, get_transient( 'sn_analytics_test_error' ), 'a passing test drops the previous test\'s error' );

echo "\nTest: sn_handle_analytics_exclude_save (v6.23.0 owner/role exclusion)\n";
$GLOBALS['__options']['sn_settings'] = array();
sn_setting_reset_cache();
pa_eq( 'analytics_exclude_saved', sn_handle_analytics_exclude_save( array( 'sn_exclude_roles' => array( 'administrator', 'bogus_role' ) ) ), 'exclude-save: returns saved flash on change' );
pa_eq( array( 'administrator' ), sn_setting( 'analytics.exclude_roles', array() ), 'exclude-save: persists only valid (sanitized) roles' );
pa_eq( 'analytics_exclude_unchanged', sn_handle_analytics_exclude_save( array( 'sn_exclude_roles' => array( 'administrator' ) ) ), 'exclude-save: identical set returns unchanged flash' );
pa_eq( 'analytics_exclude_saved', sn_handle_analytics_exclude_save( array() ), 'exclude-save: no checkboxes clears the set' );
pa_eq( array(), sn_setting( 'analytics.exclude_roles', 'SENTINEL' ), 'exclude-save: cleared set persists as empty array' );

echo "\nTest: sn_handle_analytics_owner_device (2026-10-12: S&N Home's Exclude this device)\n";
if ( ! function_exists( 'is_user_logged_in' ) ) { function is_user_logged_in() { return ! empty( $GLOBALS['__pa_user_roles'] ); } }
if ( ! function_exists( 'wp_get_current_user' ) ) { function wp_get_current_user() { return (object) array( 'roles' => (array) ( $GLOBALS['__pa_user_roles'] ?? array() ) ); } }
$GLOBALS['__pa_user_roles'] = array();
pa_eq( 'analytics_exclude_unchanged', sn_handle_analytics_owner_device( array( 'sn_owner_device' => 'bogus' ) ), 'owner-device: an unknown verb changes nothing' );
pa_eq( 'analytics_exclude_unchanged', sn_handle_analytics_owner_device( array( 'sn_owner_device' => 'mark' ) ), 'owner-device: a user who is not excluded cannot flag the device (the box does not offer it)' );
pa_eq( 'sn_handle_analytics_owner_device', sn_admin_post_handlers()['analytics_owner_device'] ?? null, 'owner-device: the action is on the dispatcher map' );

// ─── sn_handle_tag_fit_apply: stored-pass allow-list enforcement (16.9.0; the shape of v6.39.2's; 16.9.2 remove only) ─
//
// The apply handler must NOT trust client-supplied (post,term) pairs. Jev's
// stored tag-fit pass is the allow-list: remove only a tag it read as
// attached for reach, on an editable Note the user can edit. Applied pairs
// leave the stored pass. Since 16.9.2 the pass proposes no tags, so an
// assign[] map is not a form the handler reads at all.
$GLOBALS['__test_set_terms_calls'] = array();
$GLOBALS['__test_remove_terms_calls'] = array();
if ( ! function_exists( 'wp_set_object_terms' ) ) {
	function wp_set_object_terms( $object_id, $terms, $taxonomy, $append = false ) {
		$GLOBALS['__test_set_terms_calls'][] = array( 'post' => (int) $object_id, 'terms' => array_values( array_map( 'intval', (array) $terms ) ), 'tax' => $taxonomy, 'append' => (bool) $append );
		return array_map( 'intval', (array) $terms );
	}
}
if ( ! function_exists( 'wp_remove_object_terms' ) ) {
	function wp_remove_object_terms( $object_id, $terms, $taxonomy ) {
		$GLOBALS['__test_remove_terms_calls'][] = array( 'post' => (int) $object_id, 'terms' => array_values( array_map( 'intval', (array) $terms ) ), 'tax' => $taxonomy );
		return true;
	}
}
$GLOBALS['__test_post_types'] = array();
if ( ! function_exists( 'get_post_type' ) ) {
	function get_post_type( $id ) {
		return $GLOBALS['__test_post_types'][ (int) $id ] ?? 'post';
	}
}
$GLOBALS['__test_caps'] = array();
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap, $id = 0 ) {
		$id = (int) $id;
		return array_key_exists( $id, $GLOBALS['__test_caps'] ) ? (bool) $GLOBALS['__test_caps'][ $id ] : true;
	}
}
if ( ! function_exists( 'absint' ) ) {
	function absint( $v ) { return abs( (int) $v ); }
}
require_once dirname( __DIR__ ) . '/inc/jev-tags.php';

/** A stored pass: post => [misfit term ids] (score 0.3, confidence 0.7) plus one fine tag 77 per post. */
function pa_fit_pass( array $misfits ) {
	$notes = array();
	foreach ( $misfits as $pid => $ids ) {
		$notes[ $pid ]['title']    = 'Note ' . $pid;
		$notes[ $pid ]['attached'] = array_merge(
			array( array( 'id' => 77, 'name' => 'T77', 'score' => 1.8, 'confidence' => 0.9 ) ),
			array_map( static function ( $t ) { return array( 'id' => (int) $t, 'name' => 'T' . $t, 'score' => 0.3, 'confidence' => 0.7 ); }, $ids )
		);
	}
	$GLOBALS['__options'][ SN_JEV_TAGS_OPTION ] = array( 'synced_at' => 1, 'tags' => 9, 'notes' => $notes, 'usage' => array(), 'last_error' => '' );
}

function pa_removed_for( $pid ) {
	foreach ( $GLOBALS['__test_remove_terms_calls'] as $c ) {
		if ( $c['post'] === (int) $pid ) { return $c['terms']; }
	}
	return null;
}

echo "\nTest: sn_handle_tag_fit_apply() honors the stored-pass allow-list\n";

// Happy path: both listed misfits removed, the pass forgets them, the fine tag stays.
$GLOBALS['__test_set_terms_calls'] = array(); $GLOBALS['__test_remove_terms_calls'] = array();
$GLOBALS['__test_post_types']      = array();
$GLOBALS['__test_caps']            = array();
pa_fit_pass( array( 101 => array( 31, 32 ) ) );
pa_eq( 'tag_fit_applied', sn_handle_tag_fit_apply( array( 'remove' => array( 101 => array( 31, 32 ) ) ) ), 'returns tag_fit_applied' );
pa_eq( array( 31, 32 ), pa_removed_for( 101 ), 'both listed misfits removed' );
pa_eq( array( 77 ), array_column( $GLOBALS['__options'][ SN_JEV_TAGS_OPTION ]['notes'][101]['attached'], 'id' ), 'applied pairs leave the stored pass; the fine tag stays' );
pa_eq( 0, count( $GLOBALS['__test_set_terms_calls'] ), 'nothing is ever assigned' );

// Forged TERM: a term id Jev never listed as a misfit for this post is dropped, the fine tag included.
$GLOBALS['__test_remove_terms_calls'] = array();
pa_fit_pass( array( 101 => array( 31 ) ) );
sn_handle_tag_fit_apply( array( 'remove' => array( 101 => array( 31, 77, 99 ) ) ) );
pa_eq( array( 31 ), pa_removed_for( 101 ), 'unlisted term 99 and the fine tag 77 intersected out; only 31 removed' );

// assign[] is not a form: a well-formed assign map writes nothing.
$GLOBALS['__test_set_terms_calls'] = array(); $GLOBALS['__test_remove_terms_calls'] = array();
pa_fit_pass( array( 101 => array( 31 ) ) );
pa_eq( 'tag_fit_nothing', sn_handle_tag_fit_apply( array( 'assign' => array( 101 => array( 11 ) ) ) ), 'assign[] is ignored since 16.9.2' );
pa_eq( 0, count( $GLOBALS['__test_set_terms_calls'] ) + count( $GLOBALS['__test_remove_terms_calls'] ), 'nothing written' );

// Forged POST — a post id absent from the pass is rejected entirely.
$GLOBALS['__test_remove_terms_calls'] = array();
pa_fit_pass( array( 101 => array( 31 ) ) );
sn_handle_tag_fit_apply( array( 'remove' => array( 202 => array( 31 ) ) ) );
pa_eq( null, pa_removed_for( 202 ), 'post 202 (never listed) gets no wp_remove_object_terms call' );

// Wrong POST TYPE — listed post is not a Note (e.g. a page) → rejected.
$GLOBALS['__test_remove_terms_calls'] = array();
$GLOBALS['__test_post_types']      = array( 303 => 'page' );
pa_fit_pass( array( 303 => array( 31 ) ) );
sn_handle_tag_fit_apply( array( 'remove' => array( 303 => array( 31 ) ) ) );
pa_eq( null, pa_removed_for( 303 ), 'non-Note (page) post rejected even though it was in the pass' );

// No CAP — user cannot edit_post the target → rejected.
$GLOBALS['__test_remove_terms_calls'] = array();
$GLOBALS['__test_post_types']      = array();
$GLOBALS['__test_caps']            = array( 404 => false );
pa_fit_pass( array( 404 => array( 31 ) ) );
sn_handle_tag_fit_apply( array( 'remove' => array( 404 => array( 31 ) ) ) );
pa_eq( null, pa_removed_for( 404 ), 'edit_post denied → no wp_remove_object_terms call' );

// A shrug is not a misfit: a stored row under the line at low confidence is not removable.
$GLOBALS['__test_remove_terms_calls'] = array();
$GLOBALS['__test_caps']            = array();
$GLOBALS['__options'][ SN_JEV_TAGS_OPTION ] = array( 'synced_at' => 1, 'tags' => 9, 'notes' => array( 101 => array( 'title' => 'N', 'attached' => array( array( 'id' => 31, 'name' => 'T31', 'score' => 0.3, 'confidence' => 0.6 ) ) ) ), 'usage' => array(), 'last_error' => '' );
pa_eq( 'tag_fit_nothing', sn_handle_tag_fit_apply( array( 'remove' => array( 101 => array( 31 ) ) ) ), 'a 0.6-confidence row is not on the allow-list' );

// No pass at all: nothing is applied (cannot validate, so reject).
$GLOBALS['__test_remove_terms_calls'] = array();
unset( $GLOBALS['__options'][ SN_JEV_TAGS_OPTION ] );
pa_eq( 'tag_fit_nothing', sn_handle_tag_fit_apply( array( 'remove' => array( 101 => array( 31 ) ) ) ), 'no stored pass → nothing applied' );
pa_eq( 0, count( $GLOBALS['__test_remove_terms_calls'] ), 'no stored pass → no wp_remove_object_terms call' );

// ─── sn_handle_tag_group_apply: the theme's headings, from Content › Tags (17.2.0) ─
echo "\nTest: sn_handle_tag_group_apply() files tags through the theme's meta\n";
pa_eq( 'tag_group_unavailable', sn_handle_tag_group_apply( array( 'group' => array( 5 => 'built' ) ) ), 'without the theme functions the handler refuses' );
if ( ! defined( 'SN_TAG_GROUP_META' ) ) { define( 'SN_TAG_GROUP_META', 'sn_tag_group' ); }
$GLOBALS['__tg_meta'] = array(); $GLOBALS['__tg_writes'] = array();
$GLOBALS['__tg_terms'] = array( 5 => (object) array( 'term_id' => 5, 'slug' => 'c2pa' ), 6 => (object) array( 'term_id' => 6, 'slug' => 'brand-new' ) );
function sn_notes_tag_group_ids() { return array( 'record', 'settles', 'built', 'work' ); }
function sn_notes_tag_group_of( $t ) { return $GLOBALS['__tg_meta'][ $t->term_id ] ?? ''; }
function sn_notes_tag_group_effective( $t ) { $m = sn_notes_tag_group_of( $t ); return '' !== $m ? $m : ( 'c2pa' === $t->slug ? 'record' : '' ); }
if ( ! function_exists( 'get_term' ) ) { function get_term( $id, $tax = '' ) { return $GLOBALS['__tg_terms'][ (int) $id ] ?? null; } }
if ( ! function_exists( 'update_term_meta' ) ) { function update_term_meta( $id, $k, $v ) { $GLOBALS['__tg_meta'][ (int) $id ] = $v; $GLOBALS['__tg_writes'][] = array( (int) $id, $v ); return true; } }
if ( ! function_exists( 'delete_term_meta' ) ) { function delete_term_meta( $id, $k ) { unset( $GLOBALS['__tg_meta'][ (int) $id ] ); $GLOBALS['__tg_writes'][] = array( (int) $id, null ); return true; } }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $s ) { return preg_replace( '/[^a-z0-9_\\-]/', '', strtolower( (string) $s ) ); } }
$GLOBALS['__test_caps'] = array();
pa_eq( 'tag_group_applied', sn_handle_tag_group_apply( array( 'group' => array( 5 => 'record', 6 => 'built', 99 => 'built' ) ) ), 'files the one that changes' );
pa_eq( array( array( 6, 'built' ) ), $GLOBALS['__tg_writes'], 'brand-new is written; c2pa already renders under record from the seed; 99 is no term' );
$GLOBALS['__tg_writes'] = array();
pa_eq( 'tag_group_nothing', sn_handle_tag_group_apply( array( 'group' => array( 6 => 'built', 5 => '' ) ) ), 'a value in force, and unfiling a seeded tag with no meta: nothing to write' );
pa_eq( array(), $GLOBALS['__tg_writes'], 'no write for either' );
pa_eq( 'tag_group_applied', sn_handle_tag_group_apply( array( 'group' => array( 6 => 'nonsense' ) ) ), 'an unknown id is unfiled: the filing is removed' );
pa_eq( array( array( 6, null ) ), $GLOBALS['__tg_writes'], 'the meta is deleted, never set to junk' );
$GLOBALS['__tg_writes'] = array(); $GLOBALS['__test_caps'] = array( 6 => false );
pa_eq( 'tag_group_nothing', sn_handle_tag_group_apply( array( 'group' => array( 6 => 'work' ) ) ), 'without edit_term on the tag nothing is written' );
$GLOBALS['__test_caps'] = array();

// tag_fit_run: no key → unavailable; the sync's verdict maps to the flash.
$GLOBALS['__fit_ready'] = false;
if ( ! function_exists( 'sn_jev_is_ready' ) ) { function sn_jev_is_ready() { return $GLOBALS['__fit_ready']; } }
pa_eq( 'tag_fit_unavailable', sn_handle_tag_fit_run( array() ), 'tag_fit_run without a key: unavailable' );

echo "\nTest: sn_admin_post_handlers() map is complete + callable\n";
$map = sn_admin_post_handlers();
pa_eq( 96, count( $map ), 'map has 96 actions' ); // Unreleased: +2 note_es_start, note_es_stop (Content > Notes in Spanish) · Unreleased: -2 purge_caches, cf_purge_now (no screen offers them) · Unreleased: ml_embed_compare removed · Unreleased: +1 citation_approval (Integrity > Citations: show a citation on its note, or hide it) · Unreleased: related_source_save removed, the ranking saves with save_theme; 2026.11.62: +3 mcp_doors_save, mcp_rw_notify_save, related_source_save (controls for four stored choices that had none, 2026-11-24) · Unreleased: +1 reading_save (Notes per page and JSON feed items, the native twin of Settings > Reading, 2026-11-24) · Unreleased: -1 resume_operations_setup (the résumé editor's setup box is gone, 2026-11-12) · Unreleased: +1 queue_weekday_save (Connections > Scheduled: the SN Queue's weekday rules, 2026-11-09) · Unreleased: -1 resume_pdf_private (no PDF carries the phone, owner 2026-11-02) · Unreleased: +1 resume_operations_setup (Content > Resume: the operations résumé's starting content, into the draft, 2026-11-01) · Unreleased: +2 gsc_mark_requested, gsc_check_now (Integrity > Reports > Indexing: mark a row requested, inspect the list live, 2026-10-31) · Unreleased: +1 bind_mcp_read_credential (Tools > MCP: the read door's optional credential binding, 2026-10-26 audit N0) · Unreleased: +1 zenodo_doi_line_save (Connections > Zenodo: the DOI downloads line on /provenance, 2026-10-21) · Unreleased: +1 analytics_publish_window_save (Measurement > Analytics > Setup > Publish windows, 2026-10-16) · Unreleased: +4 keyring_generate, owner_device_enroll, owner_device_revoke, owner_device_revoke_all (SN Traffic Lanes: the owner identity keys and device enrollment) · Unreleased: +1 analytics_owner_device (S&N Home's Exclude this device, 2026-10-12 audit) · Unreleased: +1 workflow_save (Content > Workflow: the /workflow page editor) · Unreleased: +1 citation_forget (Integrity > Citations: remove one claim shown to nobody) · 21.1.0: +1 archive_push_existing (Tools > Provenance: the Internet Archive run over older notes) · Unreleased: +2 rights_evidence_hold, rights_evidence_post_now (Monitoring > Machine Readers: hold a month in its review window, or post it now) · +1 rights_evidence_retract (Monitoring > Machine Readers: post one signed retraction per click) · +2 rights_evidence_view, rights_evidence_lift (Monitoring > Machine Readers: a held month's dry-run payloads, and lifting its hold) · +6 resume_draft_save, resume_preview_page, resume_preview_pdf, resume_publish, resume_discard, resume_revert; -1 resume_save (/resume drafts: saving never publishes, the old save-and-publish route is gone) · +1 analytics_recompute (re-roll 90 days of history under the current human rule) · +1 north_star_save (Measurement → Analytics → North star) · +2 resume_pdf_generate, resume_pdf_private (Content → Resume: build the public resume PDF; stream a private copy with the phone, docs/RESUME-PDF.md) · 17.2.0: +1 tag_group_apply (file tags under the theme headings; the theme's term meta) · 16.9.0: tag_ai_suggest + tag_ai_apply OUT, tag_fit_run + tag_fit_apply IN · 15.11.0: +3 zenodo_env_save, zenodo_deposit_batch, zenodo_deposit_one (Connections → Zenodo) · 15.2.0: +2 keyring_save, keyring_verify; −4 cf_save, analytics_save, analytics_use_central_token, monitoring_save (their forms moved to the keyring) · 14.10.0: +1 analytics_use_central_token (drop the separate analytics token; one Cloudflare credential set) · 14.9.0: +1 cf_monitor_refresh (the Cloudflare monitor: token verify, zone analytics, firewall events) · item 8: +1 ml_embed_compare (the TF-IDF vs embeddings runner: the instrument shipped without a caller) · R6b: +3 gsc_test / gsc_property_save / gsc_sync (the client chain: prove the credential, choose the property, pull the window) · R6b: +1 gsc_credential_save (Measurement → Search Console; the service-account key the search reports will spend) · R6a: +1 scheduled_reads_save (read-door-only daily runs) · R6a: +1 morning_brief_save · R3 §3D Increment 1 (bridge half): +1 remote_toggle (the remote analytics door's wp-admin switch: sn_mcp_remote_enabled is absent-means-OFF, so without this the door needed WP-CLI to turn on AND off) · v10.47.0: +1 redirect_404_clear_probes (dismiss scanner noise, keep real broken links) · v10.46.0: +2 ai_settings_save (AI tab, split out of save_theme) + analytics_collector_save (collector endpoint moved off Content → RSS) · v10.33.0: +1 resume_save (/resume structured editor) · v10.0.0: -2 release_notes_draft (Release Notes surface retired) + apply_reading_time_cleanup (broken legacy-cleanup UI retired; the finder/applier functions and the shortcode stay) · v9.85.0: +1 machine_readers_save (Machine Readers sensor settings, Session 3) · v9.68.0: -1 analytics_landing_preview_save (the flag-gated Overview (preview) graduated to the permanent default tab: no flag, no toggle) · v9.67.0: +1 analytics_landing_preview_save (Overview (preview) flag toggle; handler lived in inc/analytics-view-overview-lab.php, the schedule-admin precedent) · v9.51.0 (R9, lane SEC-C): +1 bind_mcp_rw_credential (MCP write-door credential binding) · S2 §3: +1 analytics_funnels_save (owner-defined session funnels) · v9.36.0: +1 analytics_tuning_save (settings hub engine tuning) · v9.5.0: -2 narration_run + narration_settings_save (weekly-digest surface retired, R2) · v9.2.0: +1 narration_settings_save (relocated to the Intelligence tab, then retired) · v9.0.0: -1 analytics_import (Plausible-CSV importer retired, D1) · v8.10.0: +5 redirect_add/update/delete + redirect_404_delete/clear (Redirects arc) · v5.1.0: +3 indexnow · v5.2.0: +2 analytics (save/test) · v6.0.0: +1 analytics_import · v6.1.0: +1 analytics_export · v6.23.0: +1 analytics_exclude_save · v6.30.0: +1 narration_run · v6.36.0: +1 tag_merge · v6.37.0: +3 tag_ai_suggest/apply + tag_prune_unused · v6.40.0: +2 schedule_run_now/schedule_repurge · v6.51.0: -1 insights_create_draft (advisor no longer prescribes posts) · v7.2.0: +1 security_digest_save · v7.5.0: +1 now_save (/now page editor) · v7.6.0: +1 uses_save (/uses page editor) · v8.0.0: +1 schedule_swap_run_now (version swaps)
foreach ( $map as $action => $cb ) {
	pa_eq( true, is_callable( $cb ), "handler for '$action' is callable" );
}

// ─── sn_handle_insights_run() — report the REAL failure (v7.0.1) ─────────────
// The bug: EVERY WP_Error collapsed to 'insights_failed' → the flash registry's
// blanket "check that an AI provider is configured" copy, even though AI was
// configured + billing (the weekly digest, same transport, worked). The handler
// must (a) record the real error, (b) send only the genuine ai-unavailable case
// to the configure-AI copy, (c) surface every other (insights-specific) failure,
// (d) clear the stale error after a successful scan.
$GLOBALS['__insights_scan_result']  = null;
$GLOBALS['__insights_stored_error'] = null;
$GLOBALS['__insights_cleared']      = false;
if ( ! function_exists( 'snt_insights_run_scan' ) ) {
	function snt_insights_run_scan( $force = false ) {
		$GLOBALS['__insights_scan_last_force'] = (bool) $force;
		return $GLOBALS['__insights_scan_result'];
	}
}
if ( ! function_exists( 'snt_insights_store_last_error' ) ) {
	function snt_insights_store_last_error( $err ) {
		$GLOBALS['__insights_stored_error'] = is_wp_error( $err )
			? array( 'code' => $err->get_error_code(), 'message' => $err->get_error_message() )
			: 'NON_ERROR';
	}
}
if ( ! function_exists( 'snt_insights_clear_last_error' ) ) {
	function snt_insights_clear_last_error() { $GLOBALS['__insights_cleared'] = true; }
}

echo "\nTest: sn_handle_insights_run() reports the REAL failure, not a blanket 'configure AI'\n";
// Genuine AI-unavailable → the ONE case that keeps the configure-AI copy.
$GLOBALS['__insights_stored_error'] = null;
$GLOBALS['__insights_scan_result']  = new PA_WP_Error( 'snt_insights_ai_unavailable', 'AI client not available. Configure a provider in Settings.' );
pa_eq( 'insights_ai_unavailable', sn_handle_insights_run( array() ), 'ai-unavailable error → insights_ai_unavailable (configure-AI copy is correct here)' );

// Downstream, insights-specific parse failure → insights_failed (surfaces the
// real error), NOT the misleading "configure AI" copy.
$GLOBALS['__insights_stored_error'] = null;
$GLOBALS['__insights_scan_result']  = new PA_WP_Error( 'snt_insights_invalid_json', 'AI response was not valid JSON.' );
pa_eq( 'insights_failed', sn_handle_insights_run( array() ), 'parse failure → insights_failed (real error, not blamed on AI config)' );

// Transport/runtime failure (shared AI client) → also insights_failed.
$GLOBALS['__insights_scan_result'] = new PA_WP_Error( 'snt_ai_empty_response', 'AI returned an empty response.' );
pa_eq( 'insights_failed', sn_handle_insights_run( array() ), 'empty-response transport error → insights_failed' );

// Success → insights_scanned; the force flag is forwarded. The scan keeps and
// clears its own error (tests/insights.php, Test 23b): a kept answer handed back
// must not take a newer error away.
$GLOBALS['__insights_cleared']    = false;
$GLOBALS['__insights_scan_result'] = array( 'scanned_at' => 1, 'recommendations' => array() );
pa_eq( 'insights_scanned', sn_handle_insights_run( array( 'force' => '1' ) ), 'success → insights_scanned' );
pa_eq( true, $GLOBALS['__insights_scan_last_force'], 'force flag forwarded to the scan' );
pa_eq( array( false, null ), array( $GLOBALS['__insights_cleared'], $GLOBALS['__insights_stored_error'] ), 'the button neither stores nor clears the error itself' );

// ─── v9.5.0 (R2): the weekly-digest POST surface was retired ─────────────────
// Both digest handlers (run + settings-save) are gone. The advisor Settings save
// is untouched and still writes only its own weekly-scan toggle (no digest key).
echo "\nTest: digest POST actions retired (R2); advisor save unaffected\n";
pa_eq( false, function_exists( 'sn_handle_narration_run' ), 'R2: sn_handle_narration_run removed' );
pa_eq( false, function_exists( 'sn_handle_narration_settings_save' ), 'R2: sn_handle_narration_settings_save removed' );
pa_eq( false, isset( sn_admin_post_handlers()['narration_run'] ), 'R2: narration_run gone from the action map' );
pa_eq( false, isset( sn_admin_post_handlers()['narration_settings_save'] ), 'R2: narration_settings_save gone from the action map' );
$GLOBALS['__options']['sn_settings'] = array();
sn_setting_reset_cache();
sn_handle_save_insights_settings( array( 'insights_weekly_cron' => '1' ) );
pa_eq( true, sn_setting( 'insights.weekly_cron_enabled' ), 'save_insights_settings still writes the advisor cron toggle' );

// ── v8.0.1: capture the CF purge seam. Input-aware stub (records the exact
// URL sets crossing the boundary, per the marshalling rule) — a boolean stub
// would pass even if the handler purged the wrong route.
$GLOBALS['__purged_url_sets'] = array();
function sn_cf_purge_urls( $urls ) { $GLOBALS['__purged_url_sets'][] = (array) $urls; return true; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }

// ── v7.5.0: now_save (/now page editor) ──────────────────────────────
echo "\nTest: sn_handle_now_save\n";
require_once __DIR__ . '/../inc/now-page.php';
// v10.33.3 seam: sync-call recorders (the resume group's pattern) so the
// always-resync contract is assertable for /now and /about/uses too.
$GLOBALS['__now_syncs']  = 0;
$GLOBALS['__uses_syncs'] = 0;
function sn_now_sync_page() { $GLOBALS['__now_syncs']++; }
function sn_uses_sync_page() { $GLOBALS['__uses_syncs']++; }

// One card, as the form posts it: a label, and the items as lines.
$card = static fn( $page, $label, $items ) => array( $page => array( 'groups' => array( array( 'label' => $label, 'items' => $items ) ) ) );
pa_eq( 'now_saved', sn_handle_now_save( $card( 'now', 'Building', 'shipping' ) ), 'valid content → now_saved' );
pa_eq( 'Building', sn_now_page_sections()[0]['label'] ?? '', 'content persisted + parseable' );
// v8.0.1 purge-on-save: a successful save must purge the live route from the
// edge (both slash variants — the theme's matcher accepts /now and /now/, so
// either form may sit in the CF cache).
pa_eq( 1, count( $GLOBALS['__purged_url_sets'] ), 'valid save → exactly one edge-purge dispatch' );
pa_eq( array( 'https://example.test/now', 'https://example.test/now/' ), $GLOBALS['__purged_url_sets'][0] ?? null, 'purge carries both /now slash variants' );
pa_eq( 'now_resynced', sn_handle_now_save( $card( 'now', 'Building', 'shipping' ) ), 'identical re-save → now_resynced (v10.33.3: unchanged content still re-renders — the engine may have changed)' );
pa_eq( 3, $GLOBALS['__now_syncs'], 'unchanged re-save STILL regenerates the /now page (sn_now_page_save syncs unconditionally + the handler resync; the REAL v10.33.3 gap here was the missing edge purge)' );
pa_eq( 2, count( $GLOBALS['__purged_url_sets'] ), 'resync purges the route too' );
pa_eq( 'now_incomplete', sn_handle_now_save( $card( 'now', '', 'an item with no label' ) ), 'an item under no label refused, not silently saved' );
pa_eq( 'Building', sn_now_page_sections()[0]['label'] ?? '', 'refused save leaves the prior content intact' );
pa_eq( 2, count( $GLOBALS['__purged_url_sets'] ), 'refused save → NO purge (live page did not change)' );
$syncs = $GLOBALS['__now_syncs'];
pa_eq( 'now_cleared', sn_handle_now_save( $card( 'now', '  ', " \n " ) ), 'whitespace-only → cleared' );
pa_eq( 0, count( sn_now_page_sections() ), 'cleared → no stored sections' );
pa_eq( $syncs, $GLOBALS['__now_syncs'], 'clearing never regenerates the /now page: it keeps its content' );
pa_eq( 3, count( $GLOBALS['__purged_url_sets'] ), 'clearing the saved list → purge' );
// tag-stripping rides the per-field sanitize pass.
sn_handle_now_save( $card( 'now', 'Hostile <script>', '<script>alert(1)</script>item' ) );
pa_eq( false, strpos( (string) ( sn_now_page_get()['raw'] ?? '<script>' ), '<script>' ), 'tags stripped from stored raw' );
pa_eq( 'now_cleared', sn_handle_now_save( array() ), 'a post with no cards → cleared' ); // and reset

// ── v7.6.0: uses_save (/uses page editor) ────────────────────────────
echo "\nTest: sn_handle_uses_save\n";
require_once __DIR__ . '/../inc/uses-page.php';

$GLOBALS['__purged_url_sets'] = array(); // reset the capture for the uses route
pa_eq( 'uses_saved', sn_handle_uses_save( $card( 'uses', 'Interface', 'SSL UF8 | Advanced DAW controller' ) ), 'valid content → uses_saved' );
pa_eq( 'SSL UF8', sn_uses_parse_groups( (string) ( sn_uses_page_get()['raw'] ?? '' ) )[0]['items'][0]['name'] ?? '', 'content persisted + name|note parsed' );
pa_eq( 1, count( $GLOBALS['__purged_url_sets'] ), 'valid uses save → exactly one edge-purge dispatch' );
pa_eq( array( 'https://example.test/about/uses', 'https://example.test/about/uses/' ), $GLOBALS['__purged_url_sets'][0] ?? null, 'purge carries both /about/uses slash variants' );
pa_eq( 'uses_resynced', sn_handle_uses_save( $card( 'uses', 'Interface', 'SSL UF8 | Advanced DAW controller' ) ), 'identical re-save → uses_resynced (unchanged content still re-renders)' );
pa_eq( 3, $GLOBALS['__uses_syncs'], 'unchanged uses re-save STILL regenerates the page (save syncs unconditionally + handler resync; the real gap was the missing edge purge)' );
pa_eq( 2, count( $GLOBALS['__purged_url_sets'] ), 'uses resync purges the route too' );
pa_eq( 'uses_incomplete', sn_handle_uses_save( $card( 'uses', '', 'a name with no label' ) ), 'an item under no label refused' );
$syncs = $GLOBALS['__uses_syncs'];
pa_eq( 'uses_cleared', sn_handle_uses_save( $card( 'uses', '  ', " \n " ) ), 'whitespace-only → cleared' );
pa_eq( null, sn_uses_page_get(), 'cleared → no stored list' );
pa_eq( $syncs, $GLOBALS['__uses_syncs'], 'clearing never regenerates the /about/uses page: it keeps its content' );
pa_eq( 3, count( $GLOBALS['__purged_url_sets'] ), 'clearing the uses list → purge' );
require_once __DIR__ . '/../inc/admin-flash-messages.php';
$flash = sn_admin_flash_messages();
pa_eq( 'Saved Now list cleared. /now keeps its current content until the next save.', $flash['now_cleared'][1], 'the now_cleared notice says the page stays' );
pa_eq( 'Saved Uses list cleared. /about/uses keeps its current content until the next save.', $flash['uses_cleared'][1], 'the uses_cleared notice says the page stays' );

// ── v10.41.0: structured Now/Uses rows (the form posts group/item arrays;
// the handler serializes them back into the SAME `## Label` text and rides
// the existing save path — data layers untouched, flash codes unchanged) ──
echo "\nTest: sn_handle_now_save (structured rows, v10.41.0)\n";

pa_eq(
	'now_saved',
	sn_handle_now_save( array( 'now' => array( 'groups' => array(
		array( 'label' => 'Building', 'items' => array( 'shipping MCP', 'writing tests' ) ),
		array( 'label' => '', 'items' => array( '', ' ' ) ), // fully blank row → pruned, not refused
	) ) ) ),
	'structured rows → now_saved'
);
pa_eq( "## Building\n- shipping MCP\n- writing tests", (string) ( sn_now_page_get()['raw'] ?? '' ), 'stored raw is the canonical `## Label` text (blank group pruned)' );
pa_eq(
	array( array( 'label' => 'Building', 'items' => array( 'shipping MCP', 'writing tests' ) ) ),
	sn_now_parse_sections( (string) ( sn_now_page_get()['raw'] ?? '' ) ),
	'ROUND-TRIP: parse(serialize(rows)) === the posted rows'
);
pa_eq(
	'now_resynced',
	sn_handle_now_save( array( 'now' => array( 'groups' => array(
		array( 'label' => 'Building', 'items' => array( 'shipping MCP', 'writing tests' ) ),
	) ) ) ),
	'identical structured re-save → now_resynced (unchanged content still re-renders)'
);
pa_eq(
	'now_incomplete',
	sn_handle_now_save( array( 'now' => array( 'groups' => array(
		array( 'label' => '', 'items' => array( 'an orphan item' ) ),
	) ) ) ),
	'items under a BLANK label refused (in text form they would silently merge into the previous section)'
);
pa_eq( 'Building', sn_now_page_sections()[0]['label'] ?? '', 'refused structured save leaves prior content intact' );
pa_eq(
	'now_incomplete',
	sn_handle_now_save( array( 'now' => array( 'groups' => array(
		array( 'label' => 'Header only', 'items' => array() ),
	) ) ) ),
	'label-only document refused, not silently cleared'
);
// Review-caught (v10.41.0 adversarial round): a label-only group BESIDE a
// valid group must refuse the whole save too. Emitted bare, the document
// still parses to >=1 section, so the zero-parse guard passes, the flash says
// saved — and the parser drops the bare header, so the section the owner just
// typed is invisible on re-render and permanently lost on the next save.
pa_eq(
	'now_incomplete',
	sn_handle_now_save( array( 'now' => array( 'groups' => array(
		array( 'label' => 'Building', 'items' => array( 'shipping MCP' ) ),
		array( 'label' => 'Header only', 'items' => array( '', ' ' ) ),
	) ) ) ),
	'label-only group beside a valid group refused — never a success flash over a dropped section'
);
pa_eq( 'Building', sn_now_page_sections()[0]['label'] ?? '', 'mixed-document refusal leaves prior content intact' );
// An item STARTING with '#' must stay an item: the serializer's `- ` prefix
// shields it from the header regex on the next parse.
sn_handle_now_save( array( 'now' => array( 'groups' => array(
	array( 'label' => 'Edge', 'items' => array( '## not a header', "two\nlines" ) ),
) ) ) );
pa_eq(
	array( array( 'label' => 'Edge', 'items' => array( '## not a header', 'two lines' ) ) ),
	sn_now_parse_sections( (string) ( sn_now_page_get()['raw'] ?? '' ) ),
	'#-leading item survives round-trip as an item; embedded newline collapsed (an item is one LINE by format)'
);
pa_eq( 'now_cleared', sn_handle_now_save( array( 'now' => array( 'groups' => array() ) ) ), 'zero rows posted → cleared' );
pa_eq( 0, count( sn_now_page_sections() ), 'structured clear → no stored sections' );

echo "\nTest: sn_handle_uses_save (structured rows, v10.41.0)\n";
$GLOBALS['__purged_url_sets'] = array();
pa_eq(
	'uses_saved',
	sn_handle_uses_save( array( 'uses' => array( 'groups' => array(
		array( 'label' => 'Interface', 'items' => array(
			array( 'name' => 'SSL UF8', 'note' => 'Advanced DAW controller' ),
			array( 'name' => 'Bare thing', 'note' => '' ),
			array( 'name' => '', 'note' => '' ), // blank pair → pruned
		) ),
	) ) ) ),
	'structured pairs → uses_saved'
);
pa_eq( "## Interface\n- SSL UF8 | Advanced DAW controller\n- Bare thing", (string) ( sn_uses_page_get()['raw'] ?? '' ), 'stored raw is the canonical pair text (noteless item has no pipe, blank pair pruned)' );
pa_eq( 1, count( $GLOBALS['__purged_url_sets'] ), 'structured uses save rides the same purge path' );
// Pipe discipline: '|' is the FORMAT's separator. A pipe in a NAME cannot
// round-trip (the parser would split at it) — stripped at serialize. A pipe
// in a NOTE is safe (the parser splits on the FIRST pipe only) — preserved.
sn_handle_uses_save( array( 'uses' => array( 'groups' => array(
	array( 'label' => 'Pipes', 'items' => array(
		array( 'name' => 'A|B', 'note' => 'kept | as-is' ),
	) ),
) ) ) );
$pipe_groups = sn_uses_parse_groups( (string) ( sn_uses_page_get()['raw'] ?? '' ) );
pa_eq( 'AB', $pipe_groups[0]['items'][0]['name'] ?? '', 'pipe stripped from name (cannot survive the pair format)' );
pa_eq( 'kept | as-is', $pipe_groups[0]['items'][0]['note'] ?? '', 'pipe preserved in note (first-pipe split protects it)' );
pa_eq(
	'uses_incomplete',
	sn_handle_uses_save( array( 'uses' => array( 'groups' => array(
		array( 'label' => '', 'items' => array( array( 'name' => 'orphan', 'note' => '' ) ) ),
	) ) ) ),
	'uses items under a blank label refused'
);
pa_eq(
	'uses_incomplete',
	sn_handle_uses_save( array( 'uses' => array( 'groups' => array(
		array( 'label' => 'Desk', 'items' => array( array( 'name' => '', 'note' => 'note with no name' ) ) ),
	) ) ) ),
	'note without a name refused (the pair format drops name-less lines — a silent-save would lose it)'
);
pa_eq(
	'uses_incomplete',
	sn_handle_uses_save( array( 'uses' => array( 'groups' => array(
		array( 'label' => 'Interface', 'items' => array( array( 'name' => 'SSL UF8', 'note' => '' ) ) ),
		array( 'label' => 'Empty group', 'items' => array( array( 'name' => '', 'note' => '' ) ) ),
	) ) ) ),
	'label-only uses group beside a valid group refused (review-caught: bare header saved fine, then vanished)'
);
pa_eq( 'Pipes', $pipe_groups[0]['label'] ?? '', 'refused uses save leaves prior content intact' );
pa_eq( 'uses_cleared', sn_handle_uses_save( array( 'uses' => array( 'groups' => array() ) ) ), 'zero uses rows → cleared' );
pa_eq( null, sn_uses_page_get(), 'structured uses clear → no stored list' );

// ── v8.0.1: health_scan flash splits on the finding count ─────────────
echo "\nTest: sn_handle_health_scan findings-aware flash\n";
require_once __DIR__ . '/../inc/health-summary.php'; // real sn_health_finding_total — the accessor the handler counts with
$GLOBALS['__health_scan_result'] = array(
	'scanned_at' => 1,
	'elapsed_ms' => 5,
	'checks'     => array( 'a' => array( 'count' => 0 ), 'b' => array( 'count' => 0 ) ),
);
function sn_health_run_scan() { return $GLOBALS['__health_scan_result']; }
pa_eq( 'health_scanned_clean', sn_handle_health_scan( array() ), '0 findings → health_scanned_clean (not "findings below")' );
$GLOBALS['__health_scan_result']['checks']['b']['count'] = 3;
pa_eq( 'health_scanned', sn_handle_health_scan( array() ), 'findings present → health_scanned' );
// The manual re-run drops the two 6h edge transients so the scan measures
// afresh — otherwise a stale WAF/header verdict survived the button press.
$GLOBALS['__transients']['sn_health_cf_headers_probe']       = array( 'x-frame-options' );
$GLOBALS['__transients']['sn_health_cf_waf_abilities_probe'] = 'open';
sn_handle_health_scan( array() );
pa_eq( false, get_transient( 'sn_health_cf_headers_probe' ), 'manual re-run drops the header-probe transient' );
pa_eq( false, get_transient( 'sn_health_cf_waf_abilities_probe' ), 'manual re-run drops the WAF-witness transient' );

// ─── v9.2.0: sn-analytics (Dashboard submenu) POST routing ───────────────────
echo "\nTest: sn_admin_post_dashboard_redirect_url + allowlist (v9.2.0)\n";
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return '/wp-admin/' . $p; } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $args, $url = '' ) { return (string) $url . ( strpos( (string) $url, '?' ) !== false ? '&' : '?' ) . http_build_query( (array) $args ); } }
$durl = sn_admin_post_dashboard_redirect_url( 'sn-analytics', 'analytics_saved' );
pa_eq( true, null !== $durl, 'dashboard redirect url returned for sn-analytics' );
pa_eq( true, strpos( (string) $durl, 'index.php' ) !== false, 'redirect targets index.php not admin.php' );
pa_eq( true, strpos( (string) $durl, 'page=sn-analytics' ) !== false, 'redirect keeps the page' );
pa_eq( true, strpos( (string) $durl, 'sn_view=overview' ) !== false, 'redirect lands on the default tab (overview since v9.68.0; content before; intelligence retired at R2)' );
pa_eq( true, strpos( (string) $durl, 'sn_flash=analytics_saved' ) !== false, 'redirect carries the flash' );
pa_eq( null, sn_admin_post_dashboard_redirect_url( 'sn-theme-options', 'x' ), 'non-dashboard page returns null (falls through to admin.php path)' );
pa_eq( true, in_array( 'sn-analytics', sn_admin_post_allowed_pages(), true ), 'sn-analytics is an allowed POST page' );

// ─────────────────────────────────────────────────────────────────────────
echo "\nGroup: sn_analytics_funnels_error_flash_code — code building (reason-surfacing task)\n";
// ─────────────────────────────────────────────────────────────────────────
// Pure encode: (line, kind) detail entries -> 'analytics_funnels_invalid_<line>k<kindIndex>[-...]'.
// Exercised directly against crafted errors_detail arrays — no textarea/parse
// path involved — so the encoding contract is pinned in isolation from the
// parser's own behavior (covered separately in tests/analytics-funnels.php).
function pa_detail( $line, $kind ) { return array( 'line' => $line, 'kind' => $kind, 'message' => "Line $line: stub" ); }

pa_eq( 'analytics_funnels_invalid', sn_analytics_funnels_error_flash_code( array() ), 'no errors -> the bare code (no suffix)' );
pa_eq( 'analytics_funnels_invalid_2k4', sn_analytics_funnels_error_flash_code( array( pa_detail( 2, 'few' ) ) ), 'one entry -> one <line>k<kindIndex> pair (few = index 4)' );
pa_eq(
	'analytics_funnels_invalid_1k0-2k1-3k2-4k3-5k5',
	sn_analytics_funnels_error_flash_code( array(
		pa_detail( 1, 'colon' ),
		pa_detail( 2, 'name' ),
		pa_detail( 3, 'long' ),
		pa_detail( 4, 'step' ),
		pa_detail( 5, 'many' ),
	) ),
	'every kind maps to its stable SN_ANALYTICS_FUNNELS_ERR_KINDS index, pairs stay in input order'
);

$eleven = array();
for ( $i = 1; $i <= 11; $i++ ) { $eleven[] = pa_detail( $i, 'colon' ); }
$capped = sn_analytics_funnels_error_flash_code( $eleven );
pa_eq( 'analytics_funnels_invalid_1k0-2k0-3k0-4k0-5k0', $capped, 'cap at 5: only the first five entries are encoded, extras dropped silently' );
pa_eq( 5, substr_count( $capped, 'k' ), 'cap at 5: exactly five pairs ride the code, not eleven' );

// No free text: the SOURCE textarea content never reaches the code, no matter
// what the caller stuffs into 'message' or an out-of-enum 'kind' — only
// digits + the fixed 'k'/'-' separators may appear after the prefix.
$hostile_detail = array(
	array( 'line' => 3, 'kind' => "'; DROP TABLE wp_options; --", 'message' => 'Line 3: <script>alert(1)</script>' ),
	pa_detail( 4, 'few' ),
);
$hostile_code = sn_analytics_funnels_error_flash_code( $hostile_detail );
pa_eq( 'analytics_funnels_invalid_4k4', $hostile_code, 'an entry with a kind outside the closed enum is skipped, never encoded as free text' );
pa_eq( 1, preg_match( '/^analytics_funnels_invalid(_\d{1,4}k[0-5](-\d{1,4}k[0-5])*)?$/', $hostile_code ), 'encoded code matches the digits/k/dash-only shape — no free text can ride along' );

// A malformed detail entry (missing keys, non-numeric line) never fatals or
// warns — it is simply not encodable, same as an out-of-enum kind.
pa_eq( 'analytics_funnels_invalid', sn_analytics_funnels_error_flash_code( array( array( 'kind' => 'few' ) ) ), 'a detail entry missing "line" is skipped, not fatal' );
pa_eq( 'analytics_funnels_invalid', sn_analytics_funnels_error_flash_code( array( array( 'line' => 0, 'kind' => 'few' ) ) ), 'a detail entry with line 0 is skipped (line must be >= 1)' );

// ─────────────────────────────────────────────────────────────────────────
echo "\nGroup: sn_handle_analytics_funnels_save — end-to-end pair-format flash codes (reason-surfacing task)\n";
// ─────────────────────────────────────────────────────────────────────────
pa_reset_store();
pa_eq( 'analytics_funnels_invalid_1k1', sn_handle_analytics_funnels_save( array( 'sn_funnels' => ' : /a > /b' ) ), 'empty funnel name -> the "name" kind (index 1)' );
pa_eq( 'analytics_funnels_invalid_1k4', sn_handle_analytics_funnels_save( array( 'sn_funnels' => 'One step: /a' ) ), 'fewer than 2 steps -> the "few" kind (index 4)' );
pa_eq( 'analytics_funnels_invalid_1k3', sn_handle_analytics_funnels_save( array( 'sn_funnels' => 'Name:: /a > /b' ) ), 'stray double colon -> the "step" kind (index 3)' );

// ── Unreleased: resume_draft_save (the /resume editor saves a DRAFT) ─────
// The v10.33.0 resume_save route (save and publish in one click) is gone; its
// parsing pins moved here, onto the handler the form posts now.
echo "\nTest: sn_handle_resume_draft_save\n";
require_once __DIR__ . '/../inc/resume-page.php';
require_once __DIR__ . '/../inc/resume-draft.php';
$GLOBALS['__resume_syncs'] = 0;
function sn_resume_sync_page() { $GLOBALS['__resume_syncs']++; }

$GLOBALS['__purged_url_sets'] = array(); // reset the capture for the resume route
$resume_post = array(
	'resume' => array(
		'hero'       => array( 'summary' => 'Twenty years.' ),
		'experience' => array(
			array( 'org' => 'PANACEA STUDIO', 'dates' => '2016 - Present', 'location' => 'Buenos Aires', 'roles' => array(
				array( 'title' => 'Founder', 'bullets' => array( "Argentina's <strong>toughest</strong> market." ) ),
			) ),
		),
	),
);
pa_eq( 'resume_draft_saved', sn_handle_resume_draft_save( $resume_post ), 'valid structured POST: resume_draft_saved' );
pa_eq( 'PANACEA STUDIO', sn_resume_draft_get()['experience'][0]['org'] ?? '', 'document persisted to the draft slot' );
pa_eq( "Argentina's <strong>toughest</strong> market.", sn_resume_draft_get()['experience'][0]['roles'][0]['bullets'][0] ?? '', 'apostrophes and bullet emphasis survive the save path intact (no backslash gain)' );
pa_eq( 0, count( $GLOBALS['__purged_url_sets'] ), 'a draft save purges nothing' );
pa_eq( 0, $GLOBALS['__resume_syncs'], 'a draft save never regenerates the page' );
// string array keys (the JS clone path posts non-numeric keys) save fine.
$keyed_post = $resume_post;
$keyed_post['resume']['experience']['nabc1'] = array( 'org' => 'NEW ORG', 'roles' => array() );
pa_eq( 'resume_draft_saved', sn_handle_resume_draft_save( $keyed_post ), 'string-keyed rows (JS-added): saved' );
pa_eq( 'NEW ORG', sn_resume_draft_get()['experience'][1]['org'] ?? '', 'string-keyed row reindexed into position' );
// refusal: a document with no experience org and no publication title is
// never stored; the earlier draft stands.
pa_eq( 'resume_draft_refused', sn_handle_resume_draft_save( array( 'resume' => array( 'hero' => array( 'summary' => 'only a hero' ) ) ) ), 'anchor-less document: resume_draft_refused' );
pa_eq( 'PANACEA STUDIO', sn_resume_draft_get()['experience'][0]['org'] ?? '', 'refused save leaves the stored draft intact' );
pa_eq( 'resume_draft_refused', sn_handle_resume_draft_save( array() ), 'missing resume[] entirely: resume_draft_refused, no fatal' );
pa_eq( false, function_exists( 'sn_handle_resume_save' ) || isset( sn_admin_post_handlers()['resume_save'] ), 'the old save-and-publish route is gone: no handler, no dispatcher entry' );

// ─── Gap #4 (native Connections › Cron): the two toggles read a native OFF ───
// An unchecked os-checkbox-label arrives as boolean false and expands to ''
// (snt_os_host_expand); isset('') is true, so the isset() read could switch
// either toggle ON but never OFF. The digest twin (v7.2.0) already read
// ! empty(); these two now do too. The secondary verbs are pinned alongside:
// each returns its own flash and writes no toggle.
echo "\nTest: morning_brief_save / scheduled_reads_save read a native unchecked box as OFF\n";
require_once __DIR__ . '/../inc/openstation-host-pipelines.php';
$GLOBALS['__brief_sends'] = 0; $GLOBALS['__reads_runs'] = 0; $GLOBALS['__drift_acks'] = 0;
function snt_morning_brief_send( $test = false ) { $GLOBALS['__brief_sends']++; return true; }
function snt_scheduled_reads_run() { $GLOBALS['__reads_runs']++; return array( 'ran_at' => 1 ); }
function snt_config_drift_acknowledge() { $GLOBALS['__drift_acks']++; }
pa_reset_store();
pa_eq( 'morning_brief_saved', sn_handle_morning_brief_save( snt_os_host_expand( array( 'snt_morning_brief_enabled' => true ) ) ), 'native checked brief box → morning_brief_saved' );
pa_eq( true, sn_setting( 'operations.morning_brief_enabled' ), 'native checked brief box turns the toggle ON' );
pa_eq( 'morning_brief_saved', sn_handle_morning_brief_save( snt_os_host_expand( array( 'snt_morning_brief_enabled' => false ) ) ), 'native unchecked brief box → morning_brief_saved' );
pa_eq( false, sn_setting( 'operations.morning_brief_enabled' ), 'native unchecked brief box (\'\' after expand) turns the toggle OFF' );
pa_eq( 'scheduled_reads_saved', sn_handle_scheduled_reads_save( snt_os_host_expand( array( 'snt_scheduled_reads_enabled' => true ) ) ), 'native checked reads box → scheduled_reads_saved' );
pa_eq( true, sn_setting( 'operations.scheduled_reads_enabled' ), 'native checked reads box turns the toggle ON' );
pa_eq( 'scheduled_reads_saved', sn_handle_scheduled_reads_save( snt_os_host_expand( array( 'snt_scheduled_reads_enabled' => false ) ) ), 'native unchecked reads box → scheduled_reads_saved' );
pa_eq( false, sn_setting( 'operations.scheduled_reads_enabled' ), 'native unchecked reads box (\'\' after expand) turns the toggle OFF' );
$before = $GLOBALS['__options'];
pa_eq( 'morning_brief_test_sent', sn_handle_morning_brief_save( snt_os_host_expand( array( 'snt_morning_brief_test' => '1' ) ) ), 'Send test brief → morning_brief_test_sent' );
pa_eq( 'config_drift_acknowledged', sn_handle_morning_brief_save( snt_os_host_expand( array( 'snt_config_drift_acknowledge' => '1' ) ) ), 'Acknowledge current settings → config_drift_acknowledged' );
pa_eq( 'scheduled_reads_ran', sn_handle_scheduled_reads_save( snt_os_host_expand( array( 'snt_scheduled_reads_now' => '1' ) ) ), 'Run now → scheduled_reads_ran' );
pa_eq( array( 1, 1, 1 ), array( $GLOBALS['__brief_sends'], $GLOBALS['__drift_acks'], $GLOBALS['__reads_runs'] ), 'each secondary verb ran its own routine once' );
pa_eq( $before, $GLOBALS['__options'], 'the secondary verbs write no toggle' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
