<?php
/**
 * Signal & Noise Tools — Abilities API: sn_status (read-door coherence,
 * owner-reopened consolidation 2026-08-25).
 *
 * "Is the site healthy?" costs ten door calls today. This tool answers the
 * whole question in one, using the SECTIONED-BATCH pattern sn-site-facts
 * proved (caller names the sections it wants; each answer keeps its source's
 * exact shape under its own key) — deliberately NOT the original spec's
 * sn_health, whose five-way merge of disjoint return shapes the wave-2
 * verdict sheet rejected as straining the merge-by-return-shape rule.
 *
 * Registered NEW ALONGSIDE OLD: all ten source abilities stay doored until a
 * telemetry window justifies a wave-4 retirement, exactly as waves 1–2 did.
 *
 * Every section dispatches through snt_sn_site_facts_dispatch() (the
 * check_permissions() → execute() sequence with uniform degradation), so an
 * unregistered or refusing source degrades that ONE section to
 * {error:"unavailable"} while every other requested section still returns.
 * The call itself only errors (a real WP_Error) on invalid INPUT: an
 * empty/unknown sections[] entry, or a missing `hook` when cron_history was
 * requested.
 *
 * THE R1 LESSON, APPLIED AT WRITE TIME instead of at review time:
 * get-cron-history's input_schema REQUIRES `hook` (inc/abilities-cron.php —
 * verified by reading the live registration, not the spec). Dispatched with
 * no args it would 422 at the source and degrade to {error:'unavailable'}
 * forever — sn-site-facts shipped exactly that bug for active_template and
 * needed an adversarial review round to catch it. So `hook` is a top-level
 * input required when (and only when) cron_history is requested, mirroring
 * sn-site-facts' slug contract.
 *
 * @package SignalNoiseTools
 * @since 13.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/sn-status', array(
		'label'               => 'Batch-read operational status (consolidated)',
		'description'         => 'One coherent answer to "what is the site\'s operational state?" — a sectioned batch over the ten narrow status reads: uptime (Better Stack readout), deploy (worker/plugin/theme deploy state), health_scan (last cached content-health summary; null when no scan has run), anchor (provenance OTS anchoring state), provenance_integrity (ledger integrity readout), ipv6_criterion (the pre-committed login-defense gauge: share_pct, measured_days, window_complete, and a named decision), ai_cache_probe (whether Anthropic prompt caching would pay, from recorded calls), cadence (publish + cron rhythm deviations), cron_scheduled (currently scheduled cron events), and cron_history (recorded firings of ONE hook — `hook` is REQUIRED input when this section is requested, because the source ability has no all-hooks default; 400 if missing). The narrow tools\' inputs reach their sections: force_refresh (deploy and uptime: refetch instead of the cached read), detail (uptime: the full monitor payload), hook (cron_history, and narrows cron_scheduled to that hook), sn_only (cron_scheduled: SN-owned hooks only) and limit (cron_history: rows, 1 to 100). Every other section ignores them. The map also carries later sections, among them recompute (the analytics history recompute: state, stalled, cursor, the unit a partial run died in), mail (whether the mail server takes the site\'s email, since when not and why) and spanish_notes (the notes in Spanish: totals, the queue with the reason when it is on hold, spend, and one row per note). Pass the subset you need in `sections`; each entry in the returned map carries its source ability\'s exact payload shape — this tool never reshapes, so answers match the narrow tools byte-for-byte. If a source is unregistered or refuses, that ONE section degrades to {error:"unavailable"} while the rest still return. The call only fails as a whole on invalid input (empty/unknown sections, or the missing cron_history hook).',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_sn_status',
		'input_schema'        => array(
			'type'                 => 'object', // 'sections' is required — no bodyless-GET null union (sn-site-facts precedent).
			'required'             => array( 'sections' ),
			'properties'           => array(
				'sections'      => array(
					'type'     => 'array',
					'items'    => array(
						'type' => 'string',
						'enum' => array_keys( snt_sn_status_map() ),
					),
					'minItems' => 1,
				),
				'hook'          => array(
					'type'        => 'string',
					'description' => 'Required when sections includes cron_history (400 if missing or blank). Also narrows cron_scheduled to this hook. Ignored by every other section.',
				),
				// 2026-10-24: the singles' own inputs, so a caller never falls back to one.
				'force_refresh' => array(
					'type'        => 'boolean',
					'description' => 'deploy and uptime: clear their caches and read fresh, as get-deploy-status and uptime-status do. Ignored by every other section.',
				),
				'detail'        => array(
					'type'        => 'boolean',
					'description' => 'uptime: the full monitor payload (availability windows, response times, incidents). Ignored by every other section.',
				),
				'sn_only'       => array(
					'type'        => 'boolean',
					'description' => 'cron_scheduled: SN-owned hooks only. Ignored by every other section.',
				),
				'limit'         => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 100,
					'description' => 'cron_history: rows to return, newest first (the source defaults to 10). Ignored by every other section.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'       => array( 'type' => 'boolean' ),
				'sections' => array( 'type' => 'object' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		),
	) );
} );

/**
 * section name => source ability slug. Single source of truth for the
 * input_schema enum and the dispatch loop. All ten sources are PLUGIN
 * abilities — unlike sn-site-facts, no section crosses into the theme.
 *
 * @return array<string,string>
 */
function snt_sn_status_map() {
	return array(
		'uptime'               => 'signal-noise/uptime-status',
		'deploy'               => 'signal-noise/get-deploy-status',
		'health_scan'          => 'signal-noise/get-health-scan',
		'anchor'               => 'signal-noise/anchor-status',
		'provenance_integrity' => 'signal-noise/provenance-integrity-status',
		'ipv6_criterion'       => 'signal-noise/login-defense-ipv6-criterion',
		'ai_cache_probe'       => 'signal-noise/ai-cache-probe-status',
		'cadence'              => 'signal-noise/cadence-flags',
		'cron_scheduled'       => 'signal-noise/list-cron-events',
		'cron_history'         => 'signal-noise/get-cron-history',
		// v13.52.0 — the MODEL over the two rows above: status + derived summary
		// + overdue/missing evidence, sharing the Site Health overdue rule. This
		// is the section the remote door twins; the detail rows stay local.
		'cron_health'          => 'signal-noise/cron-health-summary',
		// v13.44.0. Operational state, beside deploy and health_scan.
		'collector'            => 'signal-noise/get-collector-status',
		// manage_options, so it belongs here and NOT on sn-validate, which is
		// read_corpus — that placement would cross permission tiers.
		'corpus_integrity'     => 'signal-noise/corpus-integrity-scan',
		// v13.57.0 — measurement weave Phase 1: Search Console on the read door
		// as SECTIONS (default-to-consolidated-reads), over data the daily sync
		// already stores. Before this, GSC sat on ZERO doors.
		'search_performance'   => 'signal-noise/search-performance',
		'search_drift'         => 'signal-noise/search-drift',
		'search_crossexam'     => 'signal-noise/search-crossexam',
		// v13.62.0 — weave Phase 5: the stored enum-drift report (never fetches).
		'family_drift'         => 'signal-noise/family-drift',
		// v13.63.0 — the stored URL Inspection map (weekly); never inspects on read.
		'search_coverage'      => 'signal-noise/search-coverage',
		// 2026-10-22: the indexing guard, the URLs to request, the stuck ones, the publish check.
		'indexing_requests'    => 'signal-noise/indexing-requests',
		'inbound_pass'         => 'signal-noise/inbound-pass', // v13.68.0
		// v14.6.1 — the Posts tab as data: one row per note, three flags, gaps as gaps.
		'posts_signals'        => 'signal-noise/posts-signals',
		// v13.90.0 — what the site is waiting on, and what has come due.
		'watches'              => 'signal-noise/watches',
		// v13.92.0 — is the edge serving the current render? Same derive layer both
		// widgets render, so three surfaces cannot disagree.
		'cache'                => 'signal-noise/cache-freshness',
		// 14.9.0 — the Cloudflare monitor: token, zone, firewall (stored daily).
		'cloudflare'           => 'signal-noise/cloudflare-status',
		// 18.0.0 — the 5xx rollup alone: our failures, not the perimeter. Twinned remote.
		'edge_errors'          => 'signal-noise/edge-errors-summary',
		// 15.2.0 — every credential's source and last verdict; never a value.
		'keyring'              => 'signal-noise/keyring-status',
		// 23.2.0 — the site right now: live counts, the hour, pages, sources and the live-surge signal.
		'live'                 => 'signal-noise/live-now',
		// 16.6.0 — Jev's spend this credit cycle, from the site's own ledger.
		'jev_spend'            => 'signal-noise/jev-meter',
		// 19.4.3 — the analytics history recompute: state, cursor, the unit it died in.
		'recompute'            => 'signal-noise/analytics-recompute-status',
		// Beacon bot signals, observe-only: the nightly per-cohort reading.
		'bot_signals'          => 'signal-noise/bot-signals',
		// 2026-12-29: whether the mail server takes the site's email, since when not and why.
		'mail'                 => 'signal-noise/mail-status',
		// 2026-12-29: the notes in Spanish: totals, the queue and why it is on hold.
		'spanish_notes'        => 'signal-noise/spanish-notes-status',
	);
}

/**
 * section => the optional inputs its source ability declares. A source that
 * renames or drops one fails tests/sn-status-inputs-drift.php, which reads
 * the real registrations.
 *
 * @return array<string,string[]>
 */
function snt_sn_status_takes() {
	return array(
		'deploy'         => array( 'force_refresh' ),
		'uptime'         => array( 'force_refresh', 'detail' ),
		'cron_scheduled' => array( 'hook', 'sn_only' ),
		'cron_history'   => array( 'hook', 'limit' ),
	);
}

/**
 * Ability execute callback: signal-noise/sn-status.
 *
 * @param array|null $input { sections: string[], hook?: string, limit?: int, sn_only?: bool, force_refresh?: bool, detail?: bool }.
 * @return array{ok:bool,sections:array}|WP_Error
 */
function snt_ability_sn_status( $input ) {
	$input = is_array( $input ) ? $input : array();
	$map   = snt_sn_status_map();

	$sections = isset( $input['sections'] ) ? array_values( array_unique( array_map( 'strval', (array) $input['sections'] ) ) ) : array();
	if ( empty( $sections ) ) {
		return new WP_Error( 'snt_status_empty', __( 'sections must be a non-empty array.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	$unknown = array_values( array_diff( $sections, array_keys( $map ) ) );
	if ( ! empty( $unknown ) ) {
		return new WP_Error(
			'snt_status_unknown',
			sprintf(
				/* translators: %s: comma-separated list of unrecognized section names. */
				__( 'Unknown section(s): %s', 'signal-and-noise-tools' ),
				implode( ', ', $unknown )
			),
			array( 'status' => 422 )
		);
	}

	$hook = isset( $input['hook'] ) ? trim( (string) $input['hook'] ) : '';
	if ( in_array( 'cron_history', $sections, true ) && '' === $hook ) {
		return new WP_Error(
			'snt_status_missing_hook',
			__( 'hook is required when requesting cron_history — the source ability records history per hook and has no all-hooks default.', 'signal-and-noise-tools' ),
			array( 'status' => 400 )
		);
	}

	// Each input reaches only the sources whose schemas declare it, and only
	// when the caller set it, so a bare request dispatches exactly as before.
	$given = array_filter(
		array(
			'hook'          => '' !== $hook ? $hook : null,
			'limit'         => isset( $input['limit'] ) ? (int) $input['limit'] : null,
			'sn_only'       => isset( $input['sn_only'] ) ? (bool) $input['sn_only'] : null,
			'force_refresh' => isset( $input['force_refresh'] ) ? (bool) $input['force_refresh'] : null,
			'detail'        => isset( $input['detail'] ) ? (bool) $input['detail'] : null,
		),
		static fn( $v ) => null !== $v
	);
	$takes = snt_sn_status_takes();

	$out = array();
	foreach ( $sections as $section ) {
		$args = array_intersect_key( $given, array_flip( $takes[ $section ] ?? array() ) );
		$out[ $section ] = snt_sn_site_facts_dispatch( $map[ $section ], $args );
	}

	return array(
		'ok'       => true,
		'sections' => $out,
	);
}
