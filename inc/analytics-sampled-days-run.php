<?php
/**
 * Signal & Noise Tools: the nightly run behind the sampled-day record
 * (inc/analytics-sampled-days.php). It writes nothing, and records why, when
 * the over-cap list did not read (bots would read as human and fake an
 * onset), a read failed, or a set reached the row cap.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read the trailing 90 site days and merge. The class expression is the
 * rollup's own (sn_analytics_rollup_class_select()).
 */
function sn_analytics_sampled_days_run() {
	if ( ! function_exists( 'sn_analytics_config' ) || ! sn_analytics_config() || ! function_exists( 'sn_analytics_stitched_rows' ) ) {
		return;
	}
	$done = static function ( $outcome ) {
		update_option( SN_ANALYTICS_SAMPLED_RUN_OPT, array( 'at' => time(), 'outcome' => $outcome ), false );
		if ( 'wrote' !== $outcome ) {
			error_log( '[sn-analytics] sampled-day record not written: ' . $outcome );
		}
	};
	$cap = sn_analytics_overcap_vdays();
	if ( empty( $cap['ok'] ) ) {
		$done( 'overcap_failed' );
		return;
	}
	// A cut list lets over-cap visitor-days read as human, and the record is
	// never pruned, so a bot's sampled rows would mark a day estimated for good.
	if ( ! empty( $cap['truncated'] ) ) {
		$done( 'overcap_truncated' );
		return;
	}
	$tz    = sn_analytics_site_tz_name();
	$class = sn_analytics_rollup_class_select();
	$sets  = sn_analytics_stitched_rows(
		static fn( $source, $range ) => sn_analytics_sampled_sql( $source, $range, $tz, $class ),
		sn_analytics_trailing_from( SN_ANALYTICS_SAMPLED_WINDOW_DAYS ),
		gmdate( 'Y-m-d H:i:s' )
	);
	if ( null === $sets ) {
		$done( 'read_failed' );
		return;
	}
	$cap = defined( 'SN_ANALYTICS_AE_ROW_CAP' ) ? SN_ANALYTICS_AE_ROW_CAP : 10000;
	if ( array() !== array_filter( $sets, static fn( $s ) => count( $s ) >= $cap ) ) {
		$done( 'truncated' );
		return;
	}
	update_option( SN_ANALYTICS_SAMPLED_OPT, sn_analytics_sampled_merge( (array) get_option( SN_ANALYTICS_SAMPLED_OPT, array() ), sn_analytics_sampled_fold( $sets ) ), false );
	$done( 'wrote' );
}
add_action( 'sn_analytics_rollup_daily', 'sn_analytics_sampled_days_run', 20 ); // SN_ANALYTICS_ROLLUP_DAILY_HOOK, after the rollup; never the 15-minute on-demand hook.
