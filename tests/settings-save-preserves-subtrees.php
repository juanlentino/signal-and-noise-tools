<?php
/**
 * Test: sn_settings_save(), the handler of the Identity form, keeps every part
 * of the settings record that its form does not hold.
 *
 * All settings live in one option and the form writes it whole. The parts of
 * other screens come from what is stored, not from a list of names, so a part
 * added later is kept without a change here. The last group stores one that no
 * code knows.
 *
 * @since plugin v4.5.2
 */

// SECURITY: CLI / WP-CLI only (mirrors sibling fixtures).
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
    http_response_code( 404 );
    exit;
}

define( 'ABSPATH', '/' );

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
// Sanitizers used by sn_settings_save() — identity transforms only.
function sanitize_text_field( $s ) { return trim( (string) $s ); }
function sanitize_textarea_field( $s ) { return trim( (string) $s ); }
function sanitize_title( $s ) { return strtolower( trim( (string) $s ) ); }
function esc_url_raw( $s ) { return trim( (string) $s ); }
// Real stripslashes_deep behavior (sn_settings_save() unslashes its payload
// as of v9.36.1) — a no-op for the clean literals this fixture passes.
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }

// 17.4.4 (#1612): settings.php hooks register_setting() on init at file scope.
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
require __DIR__ . '/../inc/settings.php';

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

// v12.19.0: the monitoring subtree was this test's deep-merge guinea pig via the
// Uptime Kuma heartbeat keys. That feature is gone and 'monitoring' now ships no
// defaults, so the same property is asserted against indexnow — a group that
// still HAS defaults. The property under test is unchanged.
sn_setting_reset_cache();
assertEq( '', sn_setting( 'seo_copy.home_title', 'SENTINEL' ), 'fresh install: seo_copy.home_title defaults to empty string (deep-merge)' );
assertEq( false, sn_setting( 'insights.weekly_cron_enabled', 'SENTINEL' ), 'fresh install: insights.weekly_cron_enabled defaults to false (deep-merge)' );
// v6.23.0: analytics owner-exclusion roles. MUST default to an EMPTY array so a
// user who unchecks every role can actually store "exclude nobody" — a non-empty
// default would resurface via array_replace_recursive (index-keyed merge).
assertEq( array(), sn_setting( 'analytics.exclude_roles', 'SENTINEL' ), 'fresh install: analytics.exclude_roles defaults to empty array (deep-merge)' );

// D5 (v6.17.0): the availability line lives IN the identity subtree (written by
// the Identity form itself), so it defaults to empty and round-trips directly.
assertEq( '', sn_setting( 'identity.availability', 'SENTINEL' ), 'fresh install: identity.availability defaults to empty string' );

// 1. Configure cross-tab settings the Identity form does NOT touch:
//    audit retention (Security tab) + a custom login slug (Login tab) +
//    the monitoring heartbeat (Webhooks tab).
sn_setting_update( 'audit.retention_days', 30 );
sn_setting_update( 'login.slug', 'my-secret-login' );
// v12.19.0: monitoring still receives writes (uptime-status + spend-watch store
// credentials under it), so it remains a valid subject for the survive-a-save
// property even though it ships no defaults.
sn_setting_update( 'monitoring.uptime_api_token', 'tok-survives' );
// v4.12.0: the theme subtree (the Settings > Front end form) is configured via
// sn_setting_update('theme.*', …), NOT in the Identity form payload. Same
// whole-option-replace hazard as audit/monitoring/perf above.
sn_setting_update( 'theme.related_count', 9 );
sn_setting_update( 'theme.palette_enabled', false );
sn_setting_update( 'theme.ai_model', 'claude-opus-4-8' );
sn_setting_update( 'indexnow.enabled', true );
// vX: the insights subtree (Insights tab → weekly-cron opt-in) is written via
// sn_setting_update('insights.weekly_cron_enabled', …) by sn_handle_save_insights_settings(),
// NOT in the Identity form payload. Same whole-option-replace hazard.
sn_setting_update( 'insights.weekly_cron_enabled', true );
// v6.23.0: the analytics subtree (Monitoring → Analytics → "Exclude my own
// visits") is written via sn_setting_update('analytics.exclude_roles', …) by
// sn_handle_analytics_exclude_save(), NOT in the Identity form payload. Same
// whole-option-replace hazard.
sn_setting_update( 'analytics.exclude_roles', array( 'administrator' ) );
sn_setting_reset_cache();

// Sanity: they're set before the Identity save.
assertEq( 30, (int) sn_setting( 'audit.retention_days', 90 ), 'precondition: audit.retention_days is 30' );
assertEq( 'my-secret-login', sn_setting( 'login.slug', 'sn-login' ), 'precondition: login.slug is custom' );

// 2. Save the Identity tab form (payload carries NO audit/login fields).
sn_settings_save( array(
    'identity_site_name'        => 'New Site Name',
    'identity_site_description' => 'New tagline',
) );
sn_setting_reset_cache();

// 3. Both cross-tab subtrees must survive the Identity save.
assertEq( 'New Site Name', sn_setting( 'identity.site_name', '' ), 'Identity save persisted its own field' );
assertEq( 'my-secret-login', sn_setting( 'login.slug', 'sn-login' ), 'login.slug survives an Identity save (existing v1.9.0 guard)' );
assertEq( 30, (int) sn_setting( 'audit.retention_days', 90 ), 'audit.retention_days survives an Identity save (v4.5.2 fix)' );
assertEq( 'tok-survives', sn_setting( 'monitoring.uptime_api_token', '' ), 'monitoring.uptime_api_token survives an Identity save (v4.9.0 guard, key updated v12.19.0)' );
assertEq( 9, (int) sn_setting( 'theme.related_count', 3 ), 'theme.related_count survives an Identity save (v4.12.0 guard)' );
assertEq( false, sn_setting( 'theme.palette_enabled', true ), 'theme.palette_enabled survives an Identity save (v4.12.0 guard)' );
assertEq( 'claude-opus-4-8', sn_setting( 'theme.ai_model', 'claude-sonnet-4-6' ), 'theme.ai_model survives an Identity save (v4.12.0 guard)' );
assertEq( true, sn_setting( 'indexnow.enabled', false ), 'indexnow.enabled survives an Identity save (v5.1.0 guard)' );
assertEq( true, sn_setting( 'insights.weekly_cron_enabled', false ), 'insights.weekly_cron_enabled survives an Identity save (insights-preserve guard)' );
assertEq( array( 'administrator' ), sn_setting( 'analytics.exclude_roles', array() ), 'analytics.exclude_roles survives an Identity save (v6.23.0 guard)' );

// D5 (v6.17.0): a second Identity save carrying the availability field persists
// it directly, and the parts of other screens still survive.
sn_settings_save( array(
	'identity_site_name'    => 'New Site Name',
	'identity_availability' => 'Available for select mixing work',
) );
sn_setting_reset_cache();
assertEq( 'Available for select mixing work', sn_setting( 'identity.availability', '' ), 'identity.availability round-trips through sn_settings_save' );
assertEq( 'my-secret-login', sn_setting( 'login.slug', 'sn-login' ), 'login.slug still survives after availability added' );
assertEq( true, sn_setting( 'indexnow.enabled', false ), 'indexnow.enabled still survives after availability added' );
assertEq( true, sn_setting( 'insights.weekly_cron_enabled', false ), 'insights.weekly_cron_enabled still survives after availability added' );
assertEq( array( 'administrator' ), sn_setting( 'analytics.exclude_roles', array() ), 'analytics.exclude_roles still survives after availability added' );

// v9.88.0 (hardening gate): machine_readers (v9.85.0). Its read token is
// write-only in the UI, so an Identity save clobbering it destroyed a value the
// owner cannot re-read. Fifth subtree in this recurring class.
sn_setting_update( 'machine_readers.read_token', 'secret-token' );
sn_settings_save( array( 'identity_site_name' => 'Another Save' ) );
sn_setting_reset_cache();
assertEq( 'secret-token', sn_setting( 'machine_readers.read_token', '' ), 'machine_readers.read_token survives an Identity save' );

// Every part the form does not hold stays exactly as stored: the ones with
// defaults, the ones without, and one that no code knows yet.
$form   = array( 'identity', 'social', 'og', 'login', 'seo_copy' );
$others = array_diff( array_keys( sn_settings_defaults() ), $form );
$others = array_merge( $others, array( 'machine_readers', 'a_part_added_later' ) );
$stored = array( 'identity' => array( 'person_name' => 'Before' ), 'login' => array( 'slug' => 'my-secret-login' ) );
foreach ( $others as $part ) {
	$stored[ $part ] = array( 'marker' => $part, 'list' => array( 1, 2 ) );
}
update_option( SN_SETTINGS_OPTION, $stored );
sn_setting_reset_cache();
sn_settings_save( array( 'identity_person_name' => 'After' ) );
$after = get_option( SN_SETTINGS_OPTION );
assertEq( true, count( $others ) >= 12, 'parts outside the form were read from the defaults (' . count( $others ) . ', floor 12)' );
foreach ( $others as $part ) {
	assertEq( $stored[ $part ], $after[ $part ] ?? null, "$part is stored as before after an Identity save" );
}
assertEq( 'After', $after['identity']['person_name'], 'the form still writes its own part' );
assertEq( array( 'slug' => 'my-secret-login' ), $after['login'], 'the sign-in part keeps its value when the form does not send it' );
// A field cleared in the form is cleared in the record, not brought back from it.
$stored['identity']['job_title'] = 'Old title';
update_option( SN_SETTINGS_OPTION, $stored );
sn_setting_reset_cache();
sn_settings_save( array( 'identity_person_name' => 'After', 'identity_job_title' => '' ) );
assertEq( false, isset( get_option( SN_SETTINGS_OPTION )['identity']['job_title'] ), 'a cleared field does not come back from the stored record' );
// A record that is not an array adds nothing: only the form's parts are stored.
update_option( SN_SETTINGS_OPTION, 'not a record' );
sn_setting_reset_cache();
sn_settings_save( array( 'identity_person_name' => 'After' ) );
$keys = array_keys( get_option( SN_SETTINGS_OPTION ) );
sort( $keys );
sort( $form );
assertEq( $form, $keys, 'a stored value that is not a record leaves no part of its own' );

echo "\n--- $pass passed, $fail failed ---\n";
exit( $fail > 0 ? 1 : 0 );
