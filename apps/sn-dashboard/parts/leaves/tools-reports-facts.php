<?php
/**
 * S&N Dashboard, Integrity > Reports: the "Plugin environment" box (#1599).
 *
 * Two Site Health Info panels carried facts that reached no leaf. From
 * `snt_dashboard_debug_information()` (inc/dash-debug-info.php): which
 * plugin serves WordPress's own `wp-*` JS handles (the field
 * inc/script-package-origin.php bought with an incident) and the database
 * template override count (this theme's templates and parts). From
 * `sn_footprint_debug_information()` (inc/plugin-footprint.php): the
 * plugin-directory size. Here they are facts rows in one box, from the same
 * readers the panels call. The footprint's per-entry rows are private on the
 * Info panel (filenames), so the leaf paints the total only.
 * Nothing is computed here.
 *
 * @package SignalNoiseTools
 * @since 17.4.4
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	defined( 'OPENSTATION_STANDALONE' ) || exit;
}

/**
 * The footprint row: the total size. $base is only ever overridden by tests,
 * as on the Info panel.
 *
 * @param string|null $base Override for tests; defaults to the plugin root.
 * @return array<int,array<string,mixed>>
 */
function tools_reports_footprint_rows( $base = null ) {
	// ponytail: one directory walk per paint, what the Info panel costs on Site Health.
	return array(
		array(
			'label' => __( 'Total plugin-directory size', 'signal-and-noise-tools' ),
			'value' => \sn_footprint_text( \sn_footprint_sizes( rtrim( $base ?? SNT_PATH, '/' ) ) ),
		),
	);
}

/**
 * The box.
 *
 * @return string
 */
function tools_reports_facts_html() {
	$rows = array_merge(
		array(
			array(
				'label' => __( 'WordPress JS packages served by', 'signal-and-noise-tools' ),
				'value' => (string) \snt_script_package_override_summary(),
			),
			array(
				'label' => __( 'Database template overrides', 'signal-and-noise-tools' ),
				'value' => number_format_i18n( (int) \snt_dashboard_override_count() ),
			),
		),
		tools_reports_footprint_rows()
	);
	return \snt_kit_section(
		__( 'Plugin environment', 'signal-and-noise-tools' ),
		\snt_kit_kv( $rows ),
		__( 'What Site Health\'s Info tab says about this plugin, from the same reads.', 'signal-and-noise-tools' )
	);
}
