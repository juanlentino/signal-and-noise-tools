<?php
/**
 * Signal & Noise Tools: the remote set, the three ratified twins (v13.52.0).
 *
 * Split from inc/abilities-remote-set.php (house line cap, 2026-10-13); a pure
 * move, no code changed. The file header there carries the isolation rules every
 * twin here follows. Loaded by require_once at the end of that file, in the
 * order the registrations always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Permission callbacks for the v13.52.0 twins. Each passes its own slug as a
 * LITERAL — same reasoning as every callback in inc/abilities-remote-set.php: a permission callback is
 * handed only the ability's arguments, never its own name.
 */
function snt_ability_perm_remote_provenance_integrity() {
	return sn_remote_analytics_allows( 'signal-noise/remote-provenance-integrity-status' );
}
function snt_ability_perm_remote_machine_readers() {
	return sn_remote_analytics_allows( 'signal-noise/remote-machine-readers-summary' );
}
function snt_ability_perm_remote_cron_health() {
	return sn_remote_analytics_allows( 'signal-noise/remote-cron-health-summary' );
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	/* ── v13.52.0: the three ratified twins (owner rulings).
	 * Each reads the output_schema function of its local ability.
	 * anchor is deliberately ABSENT: RULED LOCAL (D1) — its payload can name
	 * unpublished post titles and the parity rule forbids narrowing.
	 * ────────────────────────────────────────────────────────────────── */

	wp_register_ability( 'signal-noise/remote-provenance-integrity-status', array(
		'label'               => 'Get provenance integrity status (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/provenance-integrity-status. '
			. 'Latest stored integrity sweep: fleet/checked/clean/failed/unreachable '
			. 'counts plus the failing list. The sweep is post_status=publish, so '
			. 'failing[] can only name public titles. Served from the stored sweep; '
			. 'nothing is probed on request. Read-only. Reachable only by a principal '
			. 'holding the sn_read_remote_analytics capability, and only while the '
			. 'remote door is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_provenance_integrity',
		'execute_callback'    => 'snt_ability_provenance_integrity_status',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_provenance_integrity_output_schema(),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	wp_register_ability( 'signal-noise/remote-machine-readers-summary', array(
		'label'               => 'Get machine readers summary (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/get-machine-readers-summary. '
			. 'Aggregate crawler reads over a window: totals, top families, the '
			. 'AI-training slice and its per-surface breakdown. Counts only — no post '
			. 'bodies, no UA samples. series: "day" (optional) adds `daily`: one entry per UTC date, oldest first, zero-filled, each with day, total, first_party, ai_training, purposes and ai_surfaces that sum to the window figures; the window is rolling, so the first and last dates carry partial: true, and `daily_total_exact` says whether the per-day totals are exact. The sensor records no response status, so there is no ai_training_status. Read-only. Reachable only by a principal holding '
			. 'the sn_read_remote_analytics capability, and only while the remote door '
			. 'is explicitly enabled.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_remote_machine_readers',
		'execute_callback'    => 'snt_ability_get_machine_readers_summary',
		'input_schema'        => array(
			// The admin ability accepts days (1-90). The twin carries it too —
			// a window is a read parameter, not a lever.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'days' => array( 'type' => 'integer', 'minimum' => 1, 'maximum' => 90, 'default' => 30 ),
				'series' => array( 'type' => 'string', 'enum' => array( 'day' ) ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_machine_readers_output_schema(),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	wp_register_ability( 'signal-noise/remote-cron-health-summary', array(
		'label'               => 'Cron health, summarized (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/cron-health-summary — the '
			. 'model-never-levers product of the 2026-08-11 partition review. Status '
			. '(good|recommended|critical), a summary sentence derived from the same '
			. 'counts, and the overdue/missing evidence. No run levers exist on this '
			. 'surface: reading a verdict is not causing one. Read-only. Reachable '
			. 'only by a principal holding the sn_read_remote_analytics capability, '
			. 'and only while the remote door is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_cron_health',
		'execute_callback'    => 'snt_ability_cron_health_summary',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_cron_health_output_schema(),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );
} );
