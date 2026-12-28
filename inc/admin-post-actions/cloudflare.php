<?php
/**
 * Signal & Noise: admin POST handlers: the Cloudflare monitor.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: cf_monitor_refresh
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 14.9.0: run the Cloudflare monitor now (token verify, zone, firewall).
 * Read-only against Cloudflare.
 *
 * @param array<string,mixed> $post
 * @return string Flash code.
 */
function sn_handle_cf_monitor_refresh( $post ) {
	unset( $post );
	$r = sn_cf_monitor_refresh();
	sn_cf_posture_refresh(); // 15.4.0: settings, DNSSEC and the custom rules too.
	return ! empty( $r['configured'] ) ? 'cf_monitor_refreshed' : 'cf_purged_unconfigured';
}

