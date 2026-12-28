<?php
/**
 * Signal & Noise — admin POST handlers: uptime/spend monitoring and performance budgets.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: monitoring_save, perf_save
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * v4.10.0 (T6): save the speculative loading switch (Settings > Front end
 * since 2026-11; Site > Performance before). Writes the boolean through
 * sn_setting_update('perf.speculative_loading', …); the
 * wp_speculation_rules_configuration filter reads it on the next page load:
 * on is prerender/moderate, off is core's own default.
 */
function sn_handle_perf_save( $post ) {
	$enabled = ! empty( $post['speculative_loading'] );
	sn_setting_update( 'perf.speculative_loading', $enabled );
	return 'perf_saved';
}
