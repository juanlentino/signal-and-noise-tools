<?php
/**
 * Signal & Noise Tools — Abilities API: Content-Health scan (read-only).
 *
 * Exposes the cached Content-Health scan (inc/health-checks.php) to AI /
 * automation callers as a compact summary — the agent-readable equivalent of the
 * "Signal & Noise" home widget + the Health tab. Projected through the shared
 * summary accessors (inc/health-summary.php) so it never disagrees with those
 * surfaces on "what is off".
 *
 *   - signal-noise/get-health-scan  (cached scan summary, or null)
 *
 * Read-only: reads sn_health_last_scan() ONLY and NEVER triggers a scan — a scan
 * walks all posts + does remote probes (expensive); the human "Run scan" button
 * and the scheduled scan own that.
 *
 * @package SignalNoiseTools
 * @since 7.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Output schema of get-health-scan and of its remote twin. A change here
 * changes the remote contract, which tests/remote-contract-shapes.php pins.
 *
 * @return array<string,mixed>
 */
function snt_health_scan_output_schema() {
	return array(
		'type'       => array( 'object', 'null' ),
		'properties' => array(
			'scanned_at'    => array( 'type' => array( 'integer', 'null' ) ),
			'elapsed_ms'    => array( 'type' => array( 'integer', 'null' ) ),
			'finding_total' => array(
				'type'        => 'integer',
				'description' => 'Fault-tier findings only, narrowed to the health surface. Advisory-tier counts live in advisory_total.',
			),
			// v8.0.4: additive — external link rot re-tiered to advisory
			// (third-party rot must not flip the site off "all clear").
			'advisory_total' => array(
				'type'        => 'integer',
				'description' => 'Advisory-tier findings (external link rot, link opportunities, evergreen stale posts) counted across EVERY surface. These render on the worklist, not the Health tab, so this number is deliberately not the one the Health surface shows.',
			),
			'checks_total'  => array( 'type' => 'integer' ),
			'checks_passed' => array(
				'type'        => 'integer',
				'description' => 'Checks that RAN and found nothing. A check that could not run (absent AI provider, unavailable theme palette, non-Cloudflare hosting) is NOT counted here — it is in checks_skipped. passed + skipped + flagged === total.',
			),
			'checks_skipped' => array(
				'type'        => 'integer',
				'description' => 'Checks that could not run this scan, so produced no evidence either way. Never folded into checks_passed: zero findings from a check that never executed is not a pass.',
			),
			'flagged'       => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'check'    => array( 'type' => 'string' ),
						'label'    => array( 'type' => 'string' ),
						'count'    => array( 'type' => 'integer' ),
						'fix_hint' => array( 'type' => 'string' ),
						'partial'  => array(
							'type'        => 'string',
							'description' => 'Why part of this check was not judged this scan, naming the posts (drift: failed AI calls); empty when every post was judged.',
						),
						'failed'   => array(
							'type'        => 'array',
							'description' => 'The posts behind `partial`, one row each: post_id, title, reason in words. Capped at 20. Absent or empty when not tracked (scans before 2026-10-14).',
							'items'       => array(
								'type'       => 'object',
								'properties' => array(
									'post_id' => array( 'type' => 'integer' ),
									'title'   => array( 'type' => 'string' ),
									'reason'  => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
			),
			'skipped'       => array(
				'type'        => 'array',
				'description' => 'The checks counted in checks_skipped, each with the reason it could not run (a missing token, a sandbox environment, failed AI calls). One entry per skipped check, so count( skipped ) === checks_skipped.',
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'check'  => array( 'type' => 'string' ),
						'label'  => array( 'type' => 'string' ),
						'reason' => array( 'type' => 'string' ),
					),
				),
			),
		),
	);
}

/**
 * The local door's schema: the shared one plus skipped_elsewhere. The remote
 * twin keeps the shared one, so its pinned contract does not move.
 *
 * @return array<string,mixed>
 */
function snt_health_scan_output_schema_local() {
	$schema                                    = snt_health_scan_output_schema();
	$schema['properties']['skipped_elsewhere'] = array_merge(
		$schema['properties']['skipped'],
		array( 'description' => 'Local door only: the checks shown on other screens (links, media, tags, content queues, trust and deploy checks) that could not run, or covered only a part, each with its reason, for example how many links the scan did not reach. Not in checks_skipped, which counts the Health tab\'s own checks. Empty when every one ran in full.' )
	);
	return $schema;
}

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/get-health-scan', array(
		'label'               => 'Get Content-Health Scan Summary',
		'description'         => 'Returns a compact summary of the last cached Content-Health scan: the total finding count, the flagged checks ranked by count (each with its label, count, and fix hint), the passed/total check tally, and every skipped check with the reason it could not run (skipped_elsewhere: the same for the checks other screens show). Returns null when no scan has run yet. Read-only — never triggers a scan (a scan walks all posts and probes links).',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_get_health_scan_local',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_health_scan_output_schema_local(),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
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
 * Ability execute callback: signal-noise/get-health-scan.
 *
 * Reads the cached scan (never runs one) and projects it through the shared
 * summary accessors so the agent view matches the widget + Health tab exactly.
 *
 * @param array|null $input Unused.
 * @return array|null|WP_Error Summary object, null when no scan, or WP_Error.
 */
function snt_ability_get_health_scan( $input ) {
	$scan = sn_health_last_scan();
	if ( ! is_array( $scan ) ) {
		return null;
	}
	// v11.16.2: the DENOMINATOR narrows with the numerator. sn_health_flagged_checks()
	// has scoped itself to the health surface since v11.16.1, so a hand count of the raw
	// $scan['checks'] made 'N of N passed' true by construction — a check flagged on
	// another surface (ledger_ci) left the numerator but stayed in the total.
	$surface = sn_health_scan_for_surface( $scan );
	$checks  = is_array( $surface['checks'] ?? null ) ? $surface['checks'] : array();
	$flagged = array();
	foreach ( sn_health_flagged_checks( $scan ) as $key => $check ) {
		$flagged[] = array(
			'check'    => (string) $key,
			'label'    => (string) ( $check['label'] ?? $key ),
			'count'    => (int) ( $check['count'] ?? 0 ),
			'fix_hint' => (string) ( $check['fix_hint'] ?? '' ),
			// Part of the check was not judged (drift: failed AI calls): the
			// sentence, and the structured rows behind it when the check keeps them.
			'partial'  => sn_health_check_partial_reason( $check ),
			'failed'   => array_values( (array) ( $check['failed'] ?? array() ) ),
		);
	}
	$partition = sn_health_check_partition( $scan );
	// 18.4.0: the NAMES behind checks_skipped. A remote caller saw "1 skipped"
	// and had to read the plugin source to learn which check and why; the
	// Health tab has always shown both. Same accessor as the tab, so the two
	// can never disagree about which checks did not run.
	$skipped = array();
	foreach ( sn_health_skipped_checks( $scan ) as $key => $check ) {
		$skipped[] = array(
			'check'  => (string) $key,
			'label'  => (string) ( $check['label'] ?? $key ),
			'reason' => (string) ( $check['skipped'] ?? '' ),
		);
	}

	return array(
		'scanned_at'     => isset( $scan['scanned_at'] ) ? (int) $scan['scanned_at'] : null,
		'elapsed_ms'     => isset( $scan['elapsed_ms'] ) ? (int) $scan['elapsed_ms'] : null,
		// v11.15.0: the HEADLINE numbers narrow to the health surface so a caller
		// asking "how many health findings" gets the same answer the tab shows.
		// Scoped inside the accessors since v11.16.1, and since v11.16.2 `flagged`
		// and BOTH check counts narrow with them — every number in this envelope
		// now describes the same population, so passed + flagged === total.
		'finding_total'  => sn_health_finding_total( $scan ),
		// The advisory TIER, wherever it renders: not narrowed to a surface.
		'advisory_total' => sn_health_advisory_total( $scan ),
		'checks_total'   => sn_health_check_total( $scan ),
		// ASK THE ACCESSOR. `count( $checks ) - count( $flagged )` was a hand
		// count — the fourth site of the class v11.16.2 fixed in three others,
		// and the only one that is a live MCP surface. A skipped check is not
		// flagged, so the subtraction counted it as PASSED, and this ability
		// would have reported 7 passed while the Health tab reported 5 passed
		// and 2 skipped: two numbers about one scan that disagree.
		'checks_passed'  => $partition['passed'],
		'checks_skipped' => $partition['skipped'],
		'flagged'        => $flagged,
		'skipped'        => $skipped,
	);
}

/**
 * Ability execute callback: signal-noise/get-health-scan on the local door, the
 * shared summary plus skipped_elsewhere. The remote twin runs
 * snt_ability_get_health_scan() itself.
 *
 * @param array|null $input Unused.
 * @return array|null|WP_Error
 */
function snt_ability_get_health_scan_local( $input ) {
	$out = snt_ability_get_health_scan( $input );
	return is_array( $out ) ? $out + array( 'skipped_elsewhere' => sn_health_skipped_elsewhere( sn_health_last_scan() ) ) : $out;
}
