<?php
/**
 * Signal & Noise Tools: settings storage + accessors, the writer (sn_settings_save).
 *
 * Split from inc/settings.php (house line cap, 2026-10-15); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sanitize + persist settings from a $_POST submission.
 *
 * @param array $raw Raw (still-slashed) $_POST data from the Identity tab form.
 * @return bool True on update_option success.
 */
function sn_settings_save( $raw ) {
	// WP core slashes all of $_POST (wp_magic_quotes()), and update_option()
	// — unlike update_post_meta() — does NOT unslash on write. Without this,
	// every apostrophe gains a backslash layer PER SAVE (n → 2n+1, since the
	// form re-echoes the stored value): the v9.36.x /provenance og:description
	// read "what\\\\…\'s human" in link previews after five Identity saves.
	$raw = wp_unslash( (array) $raw );

	$sanitized = array();

	// knows_about — textarea, one topic per line. Trim each, drop empties.
	$knows_about_raw   = (string) ( $raw['identity_knows_about'] ?? '' );
	$knows_about_lines = preg_split( '/\r\n|\r|\n/', $knows_about_raw );
	$knows_about_clean = array();
	foreach ( $knows_about_lines as $line ) {
		$clean = sanitize_text_field( trim( (string) $line ) );
		if ( '' !== $clean ) {
			$knows_about_clean[] = $clean;
		}
	}

	$sanitized['identity'] = array(
		'person_name'  => sanitize_text_field( (string) ( $raw['identity_person_name'] ?? '' ) ),
		// v6.17.0 (D5): availability line. Part of the Identity form payload, so
		// it persists directly with the rest of the identity subtree.
		'availability' => sanitize_text_field( (string) ( $raw['identity_availability'] ?? '' ) ),
	);

	// Site name, tagline and locale override core's Settings > General. A field
	// left empty, or holding what core already says, stores nothing: the key is
	// omitted so sn_setting() reads core's live value (same reason as job_title
	// below). A value that differs from core is stored and wins.
	foreach ( array( 'site_name', 'site_description', 'locale' ) as $identity_key ) {
		$identity_value = sanitize_text_field( (string) ( $raw[ 'identity_' . $identity_key ] ?? '' ) );
		if ( '' !== $identity_value && sn_settings_identity_core( $identity_key ) !== $identity_value ) {
			$sanitized['identity'][ $identity_key ] = $identity_value;
		}
	}

	// job_title / knows_about have no entry in sn_settings_defaults() — the
	// fallback lives entirely in each sn_setting() call site's own $default
	// arg (e.g. seo-schema.php's Person builder). array_replace_recursive()
	// in sn_setting() keeps a present-but-empty key instead of falling
	// through, so storing '' / [] here permanently overrides that fallback.
	// Omit the key on a blank save so the field reverts to the caller
	// default instead of emitting "jobTitle": "" / "knowsAbout": [] forever.
	$job_title = sanitize_text_field( (string) ( $raw['identity_job_title'] ?? '' ) );
	if ( '' !== $job_title ) {
		$sanitized['identity']['job_title'] = $job_title;
	}
	if ( ! empty( $knows_about_clean ) ) {
		$sanitized['identity']['knows_about'] = $knows_about_clean;
	}

	$same_as_raw   = (array) ( $raw['social_same_as'] ?? array() );
	$same_as_clean = array();
	foreach ( $same_as_raw as $url ) {
		$url = esc_url_raw( trim( (string) $url ) );
		if ( $url ) {
			$same_as_clean[] = $url;
		}
	}
	$sanitized['social'] = array(
		'twitter_handle' => sanitize_text_field( (string) ( $raw['social_twitter_handle'] ?? '' ) ),
		'same_as'        => array_values( $same_as_clean ),
	);

	$sanitized['og'] = array(
		'default_image_url' => esc_url_raw( (string) ( $raw['og_default_image_url'] ?? '' ) ),
		'card_width'        => max( 1, (int) ( $raw['og_card_width'] ?? 1200 ) ),
		'card_height'       => max( 1, (int) ( $raw['og_card_height'] ?? 630 ) ),
	);

	// Preserve existing login slug when login_slug isn't in $raw — happens
	// when save_identity fires after v1.9.0 moved the slug field to its
	// own Login tab. Without this, saving Identity would clobber the
	// configured slug back to 'sn-login'.
	$existing_slug = (string) sn_setting( 'login.slug', 'sn-login' );
	$sanitized['login'] = array(
		'slug' => sanitize_title( (string) ( $raw['login_slug'] ?? $existing_slug ) ),
	);

	$sanitized['seo_copy'] = array(
		'home_title'             => sanitize_text_field( (string) ( $raw['seo_home_title'] ?? '' ) ),
		'home_description'       => sanitize_textarea_field( (string) ( $raw['seo_home_description'] ?? '' ) ),
		'notes_title'            => sanitize_text_field( (string) ( $raw['seo_notes_title'] ?? '' ) ),
		'notes_description'      => sanitize_textarea_field( (string) ( $raw['seo_notes_description'] ?? '' ) ),
		'provenance_title'       => sanitize_text_field( (string) ( $raw['seo_provenance_title'] ?? '' ) ),
		'provenance_description' => sanitize_textarea_field( (string) ( $raw['seo_provenance_description'] ?? '' ) ),
	);

	// One record holds every setting, and this form holds five of its parts. The
	// other parts are written on other screens and stay as they are stored.
	$stored = get_option( SN_SETTINGS_OPTION, array() );
	return (bool) update_option( SN_SETTINGS_OPTION, $sanitized + ( is_array( $stored ) ? $stored : array() ) );
}
