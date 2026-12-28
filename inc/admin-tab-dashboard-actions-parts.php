<?php
/**
 * Signal & Noise Tools: admin-tab-dashboard.php, the override names.
 *
 * Loaded by inc/admin-tab-dashboard.php. The file header there describes the
 * module.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The attention items, the classic strip and the diagnostics block live in
// inc/dash-attention.php (2026.10.4 audit, batch 4).

/* ════════════════════════════════════════════════════════════════════════
 * RENDER HELPERS
 * ════════════════════════════════════════════════════════════════════════ */

// v11.28.0: the Site Health > Info panel moved to inc/dash-debug-info.php and
// took its add_filter with it. It never rendered on this tab — it lived here
// only by history.

/**
 * The override names, `post_type/post_name` each, for both twins' Database
 * overrides list (inc/dash-attention.php, dashboard-operations.php).
 *
 * @since 11.29.0
 * @param array $overrides Override posts.
 * @return array<int,string>
 */
function snt_dashboard_override_names( array $overrides ) {
	$names = array();
	foreach ( $overrides as $tpl ) {
		if ( is_object( $tpl ) && isset( $tpl->post_type, $tpl->post_name ) ) {
			$names[] = (string) $tpl->post_type . '/' . (string) $tpl->post_name;
		}
	}
	return $names;
}
