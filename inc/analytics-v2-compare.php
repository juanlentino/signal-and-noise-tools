<?php
/**
 * Signal & Noise Tools: the stored verdict on the second-generation analytics
 * datasets, and the stored record of the days Analytics Engine sampled, for
 * agents. No live read.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function snt_ability_analytics_dual_write() {
	$stored = get_option( SN_ANALYTICS_V2_VERIFIED_OPT, null );
	return array(
		'verdict'      => is_array( $stored ) ? $stored : (object) array(),
		'sampled_days' => sn_analytics_sampled_report( (array) get_option( SN_ANALYTICS_SAMPLED_OPT, array() ), (array) get_option( SN_ANALYTICS_SAMPLED_RUN_OPT, array() ) ),
	);
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/analytics-dual-write', array(
		'label'               => 'Analytics: do the new datasets hold what the old one holds?',
		'description'         => 'Two stored records, no live read. `verdict` is the final answer of the comparison between the legacy analytics dataset and the two second-generation ones ({ok, day, clean_from, events_ok, at, why, frozen}; empty when none is stored: the reads then follow the same final verdict kept in the plugin\'s code, ok with clean_from 2026-10-17 and events_ok). The reads follow it: while `ok` is true, a read whose window starts on or after `clean_from` uses the new datasets (custom events only while `events_ok` is true too). The comparison itself ended when analytics worker 2.0.0 stopped the legacy write. `sampled_days` is the stored per-site-day record of what Analytics Engine sampled (see its schema). For sampling since 2026-11-17, read `sampling_since_fix` on sn-metrics{analytics_summary}. Read-only.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_analytics_dual_write',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => array( 'type' => 'object', 'properties' => array( 'verdict' => array( 'type' => 'object' ), 'sampled_days' => array( 'type' => 'object', 'description' => 'The stored sampled-day record, kept by the nightly rollup for the last 90 site days and never pruned: {onset, days:[{day, estimated, events:{ev:{sampled, stored, stands_for, human:{sampled, stored, stands_for}}}}]}. `stored` is the rows Analytics Engine kept, `stands_for` the events they stand for; `estimated` means a counted-human row that day was sampled, and `onset` is the earliest such day, as a 90-day read saw it. `last_run` is {at, outcome} of the nightly run (wrote, overcap_failed, read_failed, truncated, never_ran): an empty record is evidence of nothing unless a run wrote. Reports label those days estimated (sampled); no number is changed.' ) ) ),
		'meta'                => array( 'show_in_rest' => true, 'mcp' => array( 'public' => true, 'type' => 'tool' ), 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ) ),
	) );
} );
