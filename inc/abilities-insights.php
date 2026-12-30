<?php
/**
 * Signal & Noise Tools — Abilities API: insights.
 *
 * Two abilities exposing the Open-Question Advisor (cross-system synthesis of
 * Plausible analytics + publish history + webhook delivery patterns + cron
 * freshness, surfacing zero or more unexplored open questions for the Notes).
 *
 *   - signal-noise/run-insights-scan  (triggers a fresh scan; cached 7d)
 *   - signal-noise/get-insights        (returns the cached result)
 *
 * Both wrap impl helpers in inc/insights.php.
 *
 * @package SignalNoiseTools
 * @since 4.1.3 (registrations from 3.6.0)
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/run-insights-scan', array(
		'label'               => 'Run Insights Synthesis Scan',
		'description'         => 'Triggers a cross-system synthesis scan that reads Plausible analytics, publish history, webhook delivery patterns, and cron freshness, then surfaces zero or more unexplored open questions worth developing for the site\'s Notes. The recommendations array may be empty when nothing clears the bar (recommend nothing is a valid result). It does not prescribe posts. Cached for 7 days. Pass force=true to bypass the cache.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_run_insights_scan',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'force' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'If true, bypass the 7-day cache and run a fresh AI call.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'scanned_at'      => array( 'type' => 'integer' ),
				'elapsed_ms'      => array( 'type' => 'integer' ),
				'signal_summary'  => array(
					'type'       => 'object',
					'properties' => array(
						'posts_count'     => array( 'type' => 'integer' ),
						'excerpts_count'  => array( 'type' => 'integer' ),
						'webhooks_count'  => array( 'type' => 'integer' ),
						'cron_hooks_seen' => array( 'type' => 'integer' ),
					),
				),
				// May be empty: "recommend nothing" is a valid, expected result.
				'recommendations' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'id'            => array( 'type' => 'string' ),
							'question'      => array( 'type' => 'string', 'description' => 'An unexplored open question or facet worth developing.' ),
							'adjacent_note' => array( 'type' => 'string', 'description' => 'Which existing note this extends or sits adjacent to.' ),
							'why_uncovered' => array( 'type' => 'string', 'description' => 'Why the existing notes do not already cover this.' ),
							'wall_check'    => array( 'type' => 'string', 'description' => 'Confirms the question stays on the research side (not a product, value prop, or the reserved thesis).' ),
							'target'        => array( 'type' => array( 'object', 'null' ) ),
						),
					),
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'        => false,
				'destructive'     => false,
				'idempotent'      => false,
				'openWorldHint' => false,
			),
		),
	) );

	wp_register_ability( 'signal-noise/get-insights', array(
		'label'               => 'Get Last Insights Scan',
		'description'         => 'Returns the cached result of the last synthesis scan (open-questions array + metadata). The recommendations array may be empty (recommend nothing). last_error (code, message, at) is there when the newest scan did not finish: beside the scan still kept, or with scanned_at null when none is. Returns null when no scan is kept and none failed: none has run, or the last one that finished is over seven days old.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_get_insights',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => array( 'object', 'null' ),
			'properties' => array(
				'scanned_at'      => array( 'type' => array( 'integer', 'null' ) ),
				'elapsed_ms'      => array( 'type' => array( 'integer', 'null' ) ),
				'signal_summary'  => array( 'type' => array( 'object', 'null' ) ),
				'recommendations' => array( 'type' => 'array' ),
				'last_error'      => array( 'type' => 'object', 'description' => 'Only when the newest scan did not finish: { code, message, at }.' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'        => true,
				'destructive'     => false,
				'idempotent'      => true,
				'openWorldHint' => false,
			),
		),
	) );
} );

/**
 * Ability execute callback: signal-noise/run-insights-scan.
 * Thin wrapper around snt_insights_run_scan().
 * @since 3.6.0
 */
function snt_ability_run_insights_scan( $input ) {
	// v10.34.0: a forced scan does real work every call; the native run-route has
	// no rate limit of its own. Throttle a runaway loop (generous cap; admin-only).
	if ( function_exists( 'snt_ability_rate_gate' ) ) {
		$gate = snt_ability_rate_gate( 'run_insights_scan', 10, 60 );
		if ( is_wp_error( $gate ) ) {
			return $gate;
		}
	}
	$force = is_array( $input ) && ! empty( $input['force'] );
	return snt_insights_run_scan( $force );
}

/**
 * Ability execute callback: signal-noise/get-insights.
 * The kept scan, with the reason of a newer one that did not finish.
 * @since 3.6.0
 */
function snt_ability_get_insights( $input ) {
	$scan = snt_insights_last_scan();
	$err  = snt_insights_last_error();
	if ( null === $err ) {
		return $scan;
	}
	$scan = is_array( $scan ) ? $scan : array( 'scanned_at' => null, 'elapsed_ms' => null, 'signal_summary' => null, 'recommendations' => array() );
	return $scan + array( 'last_error' => array_intersect_key( $err, array_flip( array( 'code', 'message', 'at' ) ) ) );
}
