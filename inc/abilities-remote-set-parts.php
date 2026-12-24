<?php
/**
 * Signal & Noise Tools: the remote set, Increment 2: the seven original twins.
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

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	wp_register_ability( 'signal-noise/remote-get-analytics-events', array(
		'label'               => 'Get custom events (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/get-analytics-events. '
			. 'Returns top custom events (name → events/visitors) for a window '
			. '(range: 7|14|30|90|365|all; values validated by the origin). Read-only. '
			. 'NOTE: takes range ONLY — no class argument exists on this ability. '
			. 'Reachable only by a principal holding the sn_read_remote_analytics '
			. 'capability, and only while the remote door is explicitly enabled.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_remote_analytics_events',
		'execute_callback'    => 'sn_ability_get_analytics_events',
		'input_schema'        => array(
			'type'       => 'object',
			'default'    => array(),
			'properties' => array(
				'range' => array( 'type' => array( 'string', 'integer' ), 'default' => 30 ),
			),
			'additionalProperties' => false,
		),
		// output_schema: copied BYTE-IDENTICAL from the admin registration in
		// inc/abilities-analytics.php — the parity pin in tests enforces ===.
		'output_schema'       => array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
		),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	// 2026-11-17 (owner): remote-get-insights and remote-get-narration retired from
	// the door. Both read 7-day caches that only an admin run fills (the weekly
	// narration was retired in v9.4.1, the insights cron is opt-in and off), so the
	// door, which cannot start a run, could only ever answer null. The local
	// get-insights and get-narration abilities stay.

	wp_register_ability( 'signal-noise/remote-uptime-status', array(
		'label'               => 'Get Better Stack uptime status (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/uptime-status. '
			. 'Returns the Better Stack monitor + heartbeat states (name, status, '
			. 'level) from the origin\'s cache, plus 30-day availability, incident counts '
			. 'and (18.2.0) 90-day availability from the warmed caches (null when cold). '
			. 'The 24h response keys (response_ms, median_ms, max_ms, max_region, max_at) '
			. 'are always null here: only the admin detail tier reads them. '
			. 'Served from the origin\'s cache; '
			. 'there is no force_refresh remotely — no arguments are accepted. '
			. 'configured=false means no API token is saved yet (not an error). '
			. 'Read-only. Reachable only by a principal holding the '
			. 'sn_read_remote_analytics capability, and only while the remote door '
			. 'is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_uptime_status',
		'execute_callback'    => 'snt_ability_uptime_status',
		'input_schema'        => array(
			// The admin ability accepts force_refresh (a deliberate cache bypass
			// that hits an upstream API fresh). The twin DOES NOT CARRY THE KEY:
			// a phone caller must not spend the origin's upstream quotas, and the
			// 2am case needs the last known answer, not a fresh probe. The edge
			// gate refuses the key too — two layers, deliberately redundant.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_uptime_status_output_schema(),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	wp_register_ability( 'signal-noise/remote-get-health-scan', array(
		'label'               => 'Get content-health scan summary (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/get-health-scan. '
			. 'Returns a compact summary of the last cached Content-Health scan: '
			. 'the total finding count, the flagged checks ranked by count (each '
			. 'with its label, count, and fix hint), the passed/total check '
			. 'tally, and every skipped check with the reason it could not run. '
			. 'Returns null when no scan has run yet. Read-only — never '
			. 'triggers a scan. Reachable only by a principal holding the '
			. 'sn_read_remote_analytics capability, and only while the remote door '
			. 'is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_health_scan',
		'execute_callback'    => 'snt_ability_get_health_scan',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_health_scan_output_schema(),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	wp_register_ability( 'signal-noise/remote-get-rss-stats', array(
		'label'               => 'Get RSS feed activity statistics (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/get-rss-stats. '
			. 'Returns the most recent RSS feed request timestamp + 24h / 7d / 30d '
			. 'totals + unique visitor counts + feed opens (a floor). Read-only. Reachable only by a '
			. 'principal holding the sn_read_remote_analytics capability, and only '
			. 'while the remote door is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_rss_stats',
		'execute_callback'    => 'snt_ability_get_rss_stats',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		// output_schema: the admin registration in inc/abilities-content.php
		// minus the local-door-only data.counts_304_since (2026-10-24); the
		// strip pin in tests/abilities-remote-set.php enforces it.
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'   => array( 'type' => 'boolean' ),
				'data' => array(
					'type'        => 'object',
					'description' => 'Stats payload from sn_rss_tracker_window_stats_multi().',
					'properties'  => array(
						'last_request'          => array(
							'type'        => array( 'string', 'null' ),
							'description' => 'UTC timestamp of the most recent RSS feed request (Y-m-d H:i:s), or null if no requests recorded.',
						),
						'last_request_relative' => array(
							'type'        => 'string',
							'description' => 'Human-readable relative time (e.g. "3 hours ago"). Empty string when no last_request.',
						),
						'windows'               => array(
							'type'                 => 'object',
							'description'          => 'Per-window aggregate counts. Keys are day-counts (1, 7, 30). Each value has total request count + count of distinct ua_hash values.',
							'additionalProperties' => array(
								'type'       => 'object',
								'properties' => array(
									'total'   => array(
										'type'        => 'integer',
										'description' => 'Total RSS feed requests in this window.',
										'minimum'     => 0,
									),
									'uniques' => array(
										'type'        => 'integer',
										'description' => 'Distinct ua_hash count in this window (proxy for unique subscriber clients).',
										'minimum'     => 0,
									),
								),
							),
						),
						'subscribers'           => array(
							'type'        => array( 'object', 'null' ),
							'description' => 'Subscribers as reported by the readers (inc/feed-subscribers.php). A CEILING: per day, each aggregator fetcher\'s max self-reported count per feed, plus 1 per direct reader (distinct UA with no count); estimate_7d is the busiest day in the last 7. Never add it to feed_opens or feed clicks. Null when the module is not loaded.',
							'properties'  => array(
								'basis'          => array( 'type' => 'string', 'enum' => array( 'ceiling' ) ),
								'window'         => array( 'type' => 'string', 'enum' => array( 'max_day_7d' ) ),
								'note'           => array( 'type' => 'string' ),
								'estimate_7d'    => array( 'type' => 'integer', 'minimum' => 0 ),
								'peak_day'       => array( 'type' => array( 'string', 'null' ) ),
								'aggregators'    => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'fetcher'     => array( 'type' => 'string' ),
											'subscribers' => array( 'type' => 'integer', 'minimum' => 0 ),
										),
									),
								),
								'direct_readers' => array( 'type' => 'integer', 'minimum' => 0 ),
								'flagged'        => array(
									'type'        => 'array',
									'description' => 'Fetchers whose claim exceeded 1,000,000 and was capped: likely spoofed.',
									'items'       => array( 'type' => 'string' ),
								),
							),
						),
						'feed_opens'            => array(
							'type'        => array( 'object', 'null' ),
							'description' => 'Feed opens from the pixel in each full-text feed item (inc/feed-opens.php). A FLOOR, read as "at least": readers that block images never load it. Null when the module is not loaded.',
							'properties'  => array(
								'basis'     => array( 'type' => 'string', 'enum' => array( 'floor' ) ),
								'note'      => array( 'type' => 'string' ),
								'total_7d'  => array( 'type' => 'integer', 'minimum' => 0 ),
								'total_30d' => array( 'type' => 'integer', 'minimum' => 0 ),
								'top_30d'   => array(
									'type'  => 'array',
									'items' => array(
										'type'       => 'object',
										'properties' => array(
											'post_id' => array( 'type' => 'integer' ),
											'title'   => array( 'type' => 'string' ),
											'opens'   => array( 'type' => 'integer', 'minimum' => 0 ),
										),
									),
								),
							),
						),
					),
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );

	wp_register_ability( 'signal-noise/remote-get-deploy-status', array(
		'label'               => 'Get theme + plugin deploy status (remote)',
		'description'         => 'Remote-scoped twin of signal-noise/get-deploy-status. '
			. 'Returns current theme version, current plugin version, latest '
			. 'available versions from GitHub, and whether updates are available. '
			. 'Served from the origin\'s cache; there is no force_refresh remotely '
			. '(see sn_remote_uptime_status) — no arguments are accepted. '
			. 'Read-only. Reachable only by a principal holding the '
			. 'sn_read_remote_analytics capability, and only while the remote door '
			. 'is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_deploy_status',
		'execute_callback'    => 'snt_ability_remote_get_deploy_status',
		'input_schema'        => array(
			// The admin ability accepts force_refresh (a deliberate cache bypass
			// that hits an upstream API fresh). The twin DOES NOT CARRY THE KEY:
			// a phone caller must not spend the origin's upstream quotas, and the
			// 2am case needs the last known answer, not a fresh probe. The edge
			// gate refuses the key too — two layers, deliberately redundant.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		// The local schema's fields by name, so a field added there stays out of
		// this schema. runtime (contract 13), last_worker_deploy and last_deploy_at
		// are on the local door only.
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array_intersect_key(
				snt_deploy_status_output_schema()['properties'],
				array_flip( array( 'theme', 'plugin', 'last_deploy', 'last_deploy_component', 'last_gha_run', 'core', 'workers' ) )
			),
		),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting — see file header.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );
} );
