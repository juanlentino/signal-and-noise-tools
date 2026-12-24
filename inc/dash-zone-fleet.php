<?php
/**
 * Signal & Noise: Dashboard fleet cards.
 *
 * One card per component, with the version it reports. A component whose version
 * is null was never probed, and its card says so: "current" is a claim, and an
 * unprobed component cannot support it.
 *
 * @package SignalNoiseTools
 * @since 11.28.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param array<string,string|null|array{version:string,reason:string}> $components
 *        name => version. A plain string or null is a version (null = never probed).
 *        An ARRAY carries the probe's own `reason` so a budget-skipped probe can be
 *        told apart from one that ran and failed.
 * @return array<int,array<string,mixed>> Cards, in the order given.
 */
function sn_dash_zone_fleet( array $components ) {
	$cards = array();
	foreach ( $components as $name => $component ) {
		// Unwrap FIRST. An array is neither null nor '', so testing the raw value
		// would call it measured and render the literal string "Array".
		$version = is_array( $component ) ? (string) ( $component['version'] ?? '' ) : $component;
		$reason  = is_array( $component ) ? (string) ( $component['reason'] ?? '' ) : '';
		$skew    = is_array( $component ) && ! empty( $component['contract_skew'] );

		$measured = null !== $version && '' !== $version;
		$warming  = ! $measured && 'warming' === $reason;

		$value = $measured ? (string) $version : ( $warming ? __( 'warming…', 'signal-and-noise-tools' ) : __( 'not read', 'signal-and-noise-tools' ) );
		if ( $skew ) {
			// The contract comparison the probe carries (v13.22.0) finally
			// renders somewhere: cross-repo skew lands at INSTALL time, and
			// this console is where the install is looked at.
			$value .= sprintf(
				/* translators: 1: live contract version, 2: expected contract version */
				__( '; contract skew: live %1$s, expected %2$s', 'signal-and-noise-tools' ),
				'' !== (string) $component['contract_live'] ? (string) $component['contract_live'] : '?',
				(string) $component['contract_expected']
			);
		}

		$cards[] = array(
			'label' => (string) $name,
			'value' => $value,
			// A warming probe is PENDING, not unknown (v11.16.0): cold is not broken.
			'measured'  => $measured || $warming,
			// A VERSION is never an alarm (drift is reported elsewhere) — but a
			// contract skew has no other reporter, so it is the one thing that
			// earns this card attention.
			'attention' => $skew,
		);
	}
	return $cards;
}

/**
 * Component name => version for the fleet cards.
 *
 * A component with no version returns null, so its card reads "not read" and
 * never passes for current.
 *
 * NOT snt_deploy_status_for(): that takes 'theme'|'plugin' only and returns a
 * STRUCT, so passing it a worker key returns plugin data and the card renders
 * "Array". Worker versions come from snt_deploy_workers_status(), where `live`
 * is the version actually answering.
 *
 * Theme and plugin are NOT in the worker registry; they arrive as the structs
 * already in scope in snt_dashboard_tab_data().
 *
 * @since 11.28.0
 * @param array<string,mixed> $theme   snt_deploy_status_for( 'theme' ) struct.
 * @param array<string,mixed> $plugin  snt_deploy_status_for( 'plugin' ) struct.
 * @param array<int,array>    $workers snt_deploy_workers_status() rows.
 * @return array<string,string|null>
 */
function snt_dashboard_fleet_components( $theme, $plugin, $workers = array() ) {
	$theme_v  = is_array( $theme ) ? (string) ( $theme['current'] ?? '' ) : '';
	$plugin_v = is_array( $plugin ) ? (string) ( $plugin['current'] ?? '' ) : '';

	$out = array(
		'Theme'  => '' !== $theme_v ? $theme_v : null,
		'Plugin' => '' !== $plugin_v ? $plugin_v : null,
	);

	foreach ( $workers as $worker ) {
		if ( ! is_array( $worker ) ) {
			continue;
		}
		$label = (string) ( $worker['label'] ?? '' );
		if ( '' === $label ) {
			continue;
		}
		// `live` is the version the worker actually answered with. Empty means it
		// did not answer — but WHY matters: a budget-skipped probe is pending,
		// while one that ran and failed is genuinely unknown. Pass the reason
		// through so sn_dash_zone_fleet() can tell them apart instead of
		// reporting our own probe budget as a fact about the fleet.
		$live   = (string) ( $worker['live'] ?? '' );
		$reason = (string) ( $worker['reason'] ?? '' );

		// v13.26.0: a contract SKEW rides along. Only workers with a
		// contract_path carry the keys at all, and only match === false is
		// worth a component's attention — a matching contract is the quiet
		// normal, and absence means "this worker has no contract to check".
		if ( '' !== $live && false === ( $worker['contract_match'] ?? null ) ) {
			$out[ $label ] = array(
				'version'           => $live,
				'reason'            => '',
				'contract_skew'     => true,
				'contract_live'     => (string) ( $worker['contract_live'] ?? '' ),
				'contract_expected' => (string) ( $worker['contract_expected'] ?? '' ),
			);
			continue;
		}

		$out[ $label ] = '' !== $live
			? $live
			: array(
				'version' => '',
				'reason'  => $reason,
			);
	}

	return $out;
}
