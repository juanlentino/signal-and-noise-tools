<?php
/**
 * Signal & Noise Tools — settings storage + accessors.
 *
 * Single wp_option ('sn_settings') stores all site-identity
 * configuration as a structured array across 5 categories:
 * identity, social, og, login, seo_copy. Code throughout the
 * plugin reads via `sn_setting('cat.field')` with dot-paths.
 *
 * Defaults are generic — pulled from WP built-ins (get_bloginfo)
 * where possible — keeping the plugin portable for new installs.
 *
 * Added in v1.8.0 (2026-05-16, Phase 11.5).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The aliases the note Reply row may use: the five /contact aliases the
 * mailbox filters.
 *
 * A function, not a constant: the settings form, its native twin, the save
 * handler and the theme filter all read this list, they load in different
 * orders, and the standalone suites each load a different subset. The settings
 * form and the save handler offer research alone when this file is not loaded:
 * fail closed, because an alias the mailbox does not filter must never be
 * offered or stored.
 *
 * @since 13.17.0
 * @return string[] Allowed local parts.
 */
function sn_note_reply_aliases() {
	return array( 'research', 'press', 'speaking', 'role', 'music' );
}


const SN_SETTINGS_OPTION = 'sn_settings';

// The rest of the module lives in three parts files, loaded in this order so
// the init hook keeps its place.
require_once __DIR__ . '/settings-defaults-parts.php';
require_once __DIR__ . '/settings-accessors-parts.php';
require_once __DIR__ . '/settings-save-parts.php';
