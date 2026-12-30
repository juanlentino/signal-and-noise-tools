<?php
/**
 * Read-only analytics Abilities — let AI agents and the abilities REST controller
 * read durable analytics without the dashboard UI. Non-destructive, idempotent.
 *
 * Abilities registered:
 *   - signal-noise/get-analytics-summary  — range totals: the kept-deprecated
 *                                           legacy quartet (views, visits,
 *                                           scroll_avg, time_avg) PLUS the
 *                                           honest Phase A vocabulary (spec §4:
 *                                           unique_visitor_days, gated
 *                                           pageview_visits, viewless_visits,
 *                                           transparent ratios, exact per-view
 *                                           / per-visit engagement,
 *                                           integrity_violation,
 *                                           exact_metrics_since)
 *   - signal-noise/get-analytics-events   — top custom events (name →
 *                                           events/visitors) for a window
 *
 * Permission: snt_ability_perm_manage_options (manage_options cap).
 * Execution delegates to the same read accessors the dashboard uses.
 *
 * @package SignalAndNoiseTools
 * @since   6.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-likely-automated.php'; // likely_automated: its reader and the schema both doors share.
require_once __DIR__ . '/analytics-lanes-first-party.php'; // first_party: this site's own tools beside the classes, local door only.
require_once __DIR__ . '/analytics-strict-human.php'; // strict: human less strict rule v2's two removals, local door only.
require_once __DIR__ . '/analytics-reads.php'; // reads: proven reading, both doors.
require_once __DIR__ . '/analytics-sampling-since.php'; // sampling_since_fix: both doors.
require_once __DIR__ . '/abilities-analytics-events.php'; // the get-analytics-events and get-analytics-top-content callbacks.

add_action( 'wp_abilities_api_init', function () {
	// v13.33.0: top pages, the one thing the desktop sn-site-views widget shows
	// that no ability exposed. Wraps sn_analytics_top_paths(), the same reader the
	// Analytics screen's Top content panel uses, so the numbers cannot diverge.
	//
	// Read-only, which means OpenStation's AI Copilot would AUTO-ENROLL it as a tool;
	// since 2026-11-11 only snt_dm_ai_copilot_kept_abilities() reach Ask AI, but the
	// same schema serves MCP, REST and agents. It therefore mirrors its siblings (an
	// object with a top-level default): one malformed tool 400s the entire
	// assistant, and the plugin's openstation_ai_tools normalizer at
	// PHP_INT_MAX keeps the list provider-safe.
	wp_register_ability( 'signal-noise/get-analytics-top-content', array(
		'label'               => 'Get top content',
		'description'         => 'Top pages by first-party pageviews over a window, highest first, on the site\'s own day. `range` (7|14|30|90|365|all) wins over `days` (1-90, default 7); `limit` 1-100 (default 5); `class` human|suspect|bot (default human). Each page carries views, visits (visitor-days with a page view on it), scroll_avg, time_avg (milliseconds), and impressions and position from Search Console, whose own window is search_window (it does not follow range); null when Google has no row for the page. viewless_visits is how many visits of the whole window had no page view on the path they are stored under; no page counts them. Paths are site-relative. Read-only.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_get_analytics_top_content',
		'input_schema'        => array(
			// A readonly ability (GET) receives null when the caller omits
			// ?input=; core runs that with the top-level default, as its siblings do.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'days'  => array( 'type' => 'integer', 'default' => 7, 'minimum' => 1, 'maximum' => 90 ),
				'range' => array( 'type' => array( 'string', 'integer' ), 'description' => '7|14|30|90|365|all; wins over days.' ),
				'limit' => array( 'type' => 'integer', 'default' => 5, 'minimum' => 1, 'maximum' => 100 ),
				'class' => array( 'type' => 'string', 'default' => 'human' ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'days'          => array( 'type' => 'integer' ),
				'range'         => array( 'type' => array( 'string', 'integer', 'null' ) ),
				'from'          => array( 'type' => 'string' ),
				'to'            => array( 'type' => 'string' ),
				'class'         => array( 'type' => 'string' ),
				'search_window' => array( 'type' => array( 'object', 'null' ) ),
				'viewless_visits' => array( 'type' => array( 'integer', 'null' ), 'description' => 'The same figure as in analytics_summary. Null when it is not known for every day of the window; a day without it counts all its visits under their pages.' ),
				'pages' => array(
					'type'        => 'array',
					'description' => 'Highest first. Empty array when the window has no measured pageviews — that IS a measurement, unlike null.',
					'items'       => array(
						'type'       => 'object',
						'properties' => array(
							'path'        => array( 'type' => 'string' ),
							'views'       => array( 'type' => 'integer' ),
							'visits'      => array( 'type' => 'integer' ),
							'scroll_avg'  => array( 'type' => 'number' ),
							'time_avg'    => array( 'type' => 'number' ),
							'impressions' => array( 'type' => array( 'integer', 'null' ) ),
							'position'    => array( 'type' => array( 'number', 'null' ) ),
						),
					),
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		),
	) );

	wp_register_ability( 'signal-noise/get-analytics-events', array(
		'label'               => 'Get custom events',
		'description'         => 'Returns top custom events (name → events/visitors) for a window. Read-only; historical Plausible-imported data.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'sn_ability_get_analytics_events',
		'input_schema'        => array(
			'type'       => 'object',
			'default'    => array(),
			'properties' => array(
				'range' => array( 'type' => array( 'string', 'integer' ), 'default' => 30 ),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'  => 'array',
			'items' => array( 'type' => 'object' ),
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

	wp_register_ability( 'signal-noise/get-analytics-summary', array(
		'label'               => 'Get analytics summary',
		// Every denominator documented (Phase A spec §4 — "show the most"):
		// an AI caller must be able to pick the right field from this text
		// alone, so each metric names its exact denominator and its traps.
		'description'         => 'Returns range analytics totals (range: 7|14|30|90|365|all, class: human|suspect|bot). Read-only. '
			. sn_analytics_reads_description()
			. 'A day the source did not answer for is in the totals as it is stored; sn-status{recompute}.not_read names those days. '
			. 'Classes are inferred, not verified: `human` is presumed human (not flagged): not a stored bot, on a network the one counted-human rule accepts, and under the page-view cap; `suspect` failed the network rule; `bot` is a self-declared bot user agent or a visitor-day over the cap. `basis` says so (inferred). '
			. '`likely_automated` (class human only, null otherwise) sits BESIDE the totals and is subtracted from nothing: the beacon\'s observe-only bot-signal score (sum of the weights of the signals a visitor-day fired, at or above the threshold of 3) per UTC day, summed over the range. visitor_days is how many presumed-human visitor-days scored likely automated, scored_visitor_days how many carried the signals at all; measured_days counts the range\'s UTC days with signals stored and unmeasured_days the rest (before the beacon carried the signals, or not yet stored by the nightly read); visitor_days is null when no day is measured. A heuristic, basis inferred. '
			. 'Denominators, honestly named: '
			. '`unique_visitor_days` includes visitor-days that fired no pageview (e.g. feed/beacon-only), so it can exceed `views`; `unique_visitor_days` is its honest alias. '
			. '(The wp-admin Sessions tab is a third unit again: within-day sessions from the live session engine, resetting at UTC midnight: no field here carries it.) '
			. '`pageview_visits` is the headline visit metric: visitor-days with at least one pageview. `views >= pageview_visits` holds by construction, so this ratio cannot invert '
			. '(`integrity_violation: true` means a genuine rollup bug upstream, values served unclamped). '
			. '`viewless_visits` = unique_visitor_days - pageview_visits (visitor-days with zero pageviews). '
			. 'Ratios: `view_visit_ratio` = views/pageview_visits (>=1); `pageviews_per_visitor_day` = views/unique_visitor_days (may be <1). '
			. 'PREFER `view_visit_ratio` when judging engagement: `pageviews_per_visitor_day` is DILUTED BY DESIGN by feed- and beacon-only visitor-days '
			. '(a server-side feed beacon creates a visitor-day with no pageview), so it reads below 1.0 on a healthy site and a low value there is not a defect to investigate. '
			. 'Engagement in two exact denominations, both in MILLISECONDS: `time_avg_per_view` = time_sum/views; `time_avg_per_visit` = time_sum/unique_visitor_days, diluted by viewless days. '
			. '(The beacon reports `performance.now()` deltas in ms and nothing downstream converts, so 38690 is ~39 SECONDS, not ~11 hours. Divide by 1000 before presenting it.) '
			. 'Scroll depth (v9.64.0 unit): `scroll_avg_per_view` = 25 * scroll_events / views and `scroll_avg_per_visit` = 25 * scroll_events / unique_visitor_days (diluted by viewless days): the mean max scroll depth (0-100 on most rows; a weighted estimate under sampling, so a thin group can read above 100), '
			. 'because the beacon fires one cumulative milestone event per 25/50/75/100% reached, each at most once per view; scroll_sum is stored as the same identity since v9.66.0 (25 * scroll_events, true depth units: a full-depth view contributes 100, not the pre-v9.66.0 raw milestone-point 250) and feeds no ratio. '
						. 'Exact engagement + gated fields are null over any range containing days before `exact_metrics_since` (Y-m-d; null until the backfill has run): a data discontinuity, not an error. '
			. 'This site\'s own tools (first-party: the x-sn-first-party header, a proof, or a SignalNoise- user agent, a claim) are in none of the three classes and are counted separately as `first_party` (without page views of /_sn/canary, the hourly ingest canary), the same for every class: page views, and proven and claimed apart with their visitor-days, over the complete days of the range the traffic lanes store (from, through, days; partial when that is less than the range, as it is whenever the range includes today); null when no day of the range is stored. Before analytics worker 2.1.0 a SignalNoise- user agent was not told apart: its page views sit in the class they were read as (suspect, for a check run from a data center), and claimed reads 0 for those days. '
			. '`days_not_read` lists the days of the range (Y-m-d) the source did not answer for in full: the totals hold what was stored for them, which is too low or nothing, so do not read them as quiet days. Empty when every day was read; the reason is in sn-status{recompute}. '
			. '`strict` (class human only, null otherwise) is a second human figure beside the presumed-human totals, never in their place: `human` is not changed and nothing is subtracted from it. visitor_days and views are the totals above less what strict rule v2 (`rule`: strict_v2) takes out, for two reasons counted apart and never folded together: `removed`, automation signals (' . SNT_STRICT_HUMAN_REASON . ') and `removed_no_engagement`, no engagement recorded (' . SNT_STRICT_NO_ENGAGEMENT_REASON . ' Automation wins where both apply, so a visitor-day is removed once; null when no UTC day of the range has that reading, never 0). Removals are read from the nightly per-day bot-signal store, so they are counted over UTC days (as likely_automated is) and over the visitor-days that carried the signals; `window` (and `window_no_engagement`) is the first and last UTC day of the range with that reading stored, and partial when that is narrower than the range (fewer days\' removals). Null when no UTC day of the range has it (not measured, never 0). Basis inferred.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'sn_ability_get_analytics_summary_local',
		'input_schema'        => array(
			// A readonly ability (GET) receives null when the caller omits
			// ?input=; core runs that with the top-level default (see purge-all-caches).
			'type'       => 'object',
			'default'    => array(),
			'properties' => array(
				'range' => array( 'type' => array( 'string', 'integer' ), 'default' => 30 ),
				'class' => array( 'type' => 'string', 'default' => 'human' ),
			),
			'additionalProperties' => false,
		),
		// ADDITIVE ONLY (this plugin normalizes ability schemas at
		// openstation_ai_tools — never rename/remove a field). Property order
		// mirrors the sn_analytics_range_totals() response; nullable unions
		// mark exactly where the derive layer returns null ("never measured" /
		// pre-backfill — never a fabricated 0).
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'views'                     => array( 'type' => 'integer' ),
				'unique_visitor_days'       => array( 'type' => array( 'integer', 'null' ) ),
				'pageview_visits'           => array( 'type' => array( 'integer', 'null' ) ),
				'viewless_visits'           => array( 'type' => array( 'integer', 'null' ) ),
				'view_visit_ratio'          => array( 'type' => array( 'number', 'null' ) ),
				'pageviews_per_visitor_day' => array( 'type' => array( 'number', 'null' ) ),
				'scroll_avg_per_view'       => array( 'type' => array( 'number', 'null' ) ),
				'time_avg_per_view'         => array( 'type' => array( 'number', 'null' ) ),
				'scroll_avg_per_visit'      => array( 'type' => array( 'number', 'null' ) ),
				'time_avg_per_visit'        => array( 'type' => array( 'number', 'null' ) ),
				'integrity_violation'       => array( 'type' => 'boolean' ),
				'exact_metrics_since'       => array( 'type' => array( 'string', 'null' ) ),
				'likely_automated'          => snt_analytics_likely_automated_schema(),
				'basis'                     => array( 'type' => 'string', 'enum' => array( 'inferred' ) ),
				'reads'                     => sn_analytics_reads_schema(),
				'sampling_since_fix'        => sn_analytics_sampling_since_schema(),
				// Local door only: the remote twin's schema stops at basis (tests/abilities-remote-analytics.php).
				'first_party'               => sn_lanes_first_party_schema(),
				'strict'                    => sn_analytics_strict_human_schema(), // local door only, like first_party.
				'days_not_read'             => array( 'type' => 'array', 'items' => array( 'type' => 'string' ) ), // local door only.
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
 * Execute callback for signal-noise/get-analytics-summary.
 * Resolves window from input, delegates to sn_analytics_range_totals().
 *
 * @param array|null $input  Optional. { range?: int|string, class?: string }.
 * @return array             The full sn_analytics_range_totals() contract: the
 *                           legacy quartet (views/visits/scroll_avg/time_avg)
 *                           plus every spec-§4 derived field and
 *                           exact_metrics_since — see the output_schema above.
 */
function sn_ability_get_analytics_summary( $input ) {
	$input = is_array( $input ) ? $input : array();
	if ( isset( $input['range'] ) && function_exists( 'snt_analytics_range_is_valid' ) && ! snt_analytics_range_is_valid( $input['range'] ) ) {
		return new WP_Error( 'ability_invalid_input', 'range must be one of 7, 14, 30, 90, 365 or "all".', array( 'status' => 400 ) ); // #1239
	}
	$range = snt_analytics_resolve_range( $input['range'] ?? 30 );
	$class = snt_analytics_resolve_class( $input['class'] ?? 'human' );
	list( $from, $to ) = snt_analytics_range_dates( $range );
	$totals = sn_analytics_range_totals( $from, $to, $class );
	// v10.0.0 BREAK: the deprecated legacy quartet leaves the PUBLIC surface.
	// `visits` was an approximate visitor-day count that agents read as
	// sessions; scroll_avg/time_avg were views-weighted approximations of
	// per-event means. The honest fields (unique_visitor_days,
	// pageview_visits, scroll_avg_per_view, time_avg_per_visit, …) have
	// carried the real semantics since v9.4x. Stripped at the ability
	// boundary ONLY: sn_analytics_range_totals() still returns them for
	// internal consumers (the Dashboard widget renders all three, and
	// annotations gate on visits), so no owner-facing surface changes.
	unset( $totals['visits'], $totals['scroll_avg'], $totals['time_avg'] );
	// 2026.10.1: beside the totals, never subtracted from them. Read from the
	// nightly per-day store (inc/analytics-likely-automated.php): this call
	// never queries Analytics Engine.
	$totals['likely_automated'] = sn_analytics_likely_automated( $from, $to, $class );
	$totals['basis']            = 'inferred';
	// 2026-11-14: proven reading, the headline, from the nightly store (inc/analytics-reads.php).
	$totals['reads'] = sn_analytics_reads_figure( $from, $to, $class );
	// 2026-11-17: whether any human row was sampled since the per-kind index fix (inc/analytics-sampling-since.php).
	$totals['sampling_since_fix'] = sn_analytics_sampling_since();
	return $totals;
}

/**
 * Execute callback for signal-noise/get-analytics-summary (the local door):
 * the shared payload plus first_party, this site's own tools beside the
 * classes, strict and days_not_read. The remote twin keeps sn_ability_get_analytics_summary(), so its
 * pinned contract does not move (the RSS twin's pattern).
 *
 * @param array|null $input Optional. { range?: int|string, class?: string }.
 * @return array|WP_Error
 */
function sn_ability_get_analytics_summary_local( $input ) {
	$out = sn_ability_get_analytics_summary( $input );
	if ( is_array( $out ) ) {
		$input = is_array( $input ) ? $input : array();
		list( $from, $to )  = snt_analytics_range_dates( snt_analytics_resolve_range( $input['range'] ?? 30 ) );
		$out['first_party'] = sn_lanes_first_party_figure( $from, $to );
		// 2026-11-11: the strict human figure beside human (inc/analytics-strict-human.php).
		$out['strict'] = 'human' === snt_analytics_resolve_class( $input['class'] ?? 'human' ) ? sn_analytics_strict_human( $from, $to, $out ) : null;
		$out['days_not_read'] = sn_analytics_days_not_read( $from, $to ); // 2026-12-29 (inc/analytics-days-read.php).
	}
	return $out;
}
