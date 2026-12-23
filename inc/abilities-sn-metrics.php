<?php
/**
 * Signal & Noise Tools — Abilities API: sn_metrics (read-door coherence,
 * owner-reopened consolidation 2026-08-25, sibling of sn-status).
 *
 * "How is the site being read?" in one call: a sectioned batch over the
 * three readership reads. Same pattern, same contracts as sn-status —
 * sectioned batch (sn-site-facts precedent), uniform per-section
 * {error:"unavailable"} degradation via snt_sn_site_facts_dispatch(),
 * WP_Error only for invalid input, registered NEW ALONGSIDE OLD.
 *
 * Shared window args, verified against the LIVE source registrations
 * (inc/abilities-analytics.php, inc/abilities-content.php — not the spec):
 * `range` reaches analytics_summary and analytics_events (both default 30,
 * origin-validated values); `class` reaches analytics_summary only (default
 * human). rss_stats takes no input — its payload carries its own fixed 7d
 * and 30d windows — so both args are ignored for it. Args are forwarded
 * ONLY to the sources whose schemas declare them: forwarding `class` to
 * analytics_events would trip its additionalProperties:false and degrade a
 * healthy section to {error:"unavailable"} — the R1 bug's mirror image
 * (dead by extra args instead of dead by missing ones).
 *
 * @package SignalNoiseTools
 * @since 13.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	wp_register_ability( 'signal-noise/sn-metrics', array(
		'label'               => 'Batch-read readership metrics (consolidated)',
		'description'         => 'One coherent answer to "how is the site being read?": a sectioned batch over the readership reads. analytics_summary (range totals with the honest-denominator semantics: prefer view_visit_ratio, engagement times are MILLISECONDS), analytics_events (top custom events), rss_stats (feed fetches; its own fixed 7d/30d windows), machine_readers, analytics_top_content (pages with visits, scroll, time, and Search Console impressions and position over search_window), 404_log, analytics_sources (labels with category), analytics_series (views and visits per day), analytics_geography (country), analytics_devices, analytics_journeys (entry and exit pages, human only), analytics_query (an allowlisted query: one or two dimensions, the second always day; see `query`), analytics_rows (counted rows by one to four of path, referrer, country, region, city, device, link_code, resume_lane, day and hour, the shape the remote door serves; see `rows`), analytics_fields (what analytics_rows accepts, before querying: every dimension and metric with its unit, meaning and store), analytics_sessions (sessions one by one, the Sessions tab\'s unit: start and end in site time, place, device, source, pages in order with time and scroll, returning, link code; see `sessions`), and analytics_vitals (field Core Web Vitals: p75 and the good, needs improvement and poor shares for LCP, INP and CLS, site-wide, per device and for the top `limit` paths; samples 0 reads as null figures, never 0, and small_sample flags thin cells), and bot_signals_flagged (owner-only: each presumed-human visitor-day of the last `range` days, 1 to 90, whose bot-signal score reaches the threshold, and apart the near misses one point below, with day, source, place, device, browser, OS, network, views, time, the signals that fired and the relay and intent flags; no visitor code, IP or user agent; nothing subtracted), and relay_networks (owner-only: page views of the last `range` days, 1 to 90, on networks whose name matches akamai or fastly, by ASN, network name, stored class, browser and OS, with a summary of the ASNs behind the Safari-on-Apple views the relay rule presumes human; no visitor code, IP or user agent; nothing changed or subtracted). Windows follow the site\'s own day. Sources, geography, devices, journeys and query name every row however small (no floor; withheld is always zero). `range` (default 30) and `class` (default human) apply as each section\'s description says. Each entry carries its source ability\'s exact payload. If a source refuses, that ONE section degrades to {error:"unavailable"}; the call fails as a whole only on invalid input (empty or unknown sections, or a bad query).',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_sn_metrics',
		'input_schema'        => array(
			'type'                 => 'object', // 'sections' is required — no bodyless-GET null union (sn-site-facts precedent).
			'required'             => array( 'sections' ),
			'properties'           => array(
				'sections' => array(
					'type'     => 'array',
					'items'    => array(
						'type' => 'string',
						'enum' => array_keys( snt_sn_metrics_map() ),
					),
					'minItems' => 1,
				),
				'range'    => array(
					'type'        => array( 'string', 'integer' ),
					'default'     => 30,
					'description' => 'Window for analytics_summary and analytics_events (source-validated: 7|14|30|90|365|all). Ignored by rss_stats. For machine_readers the sensor clamps to 1-90, so 365 and all are refused there (as on bot_signals_flagged and relay_networks, which take 1-90 days), and the payload\'s own days_covered reports how many days it actually holds — asking for 90 and being handed 32 is not an error, it is when the sensor started.',
				),
				'class'    => array(
					'type'        => 'string',
					'default'     => 'human',
					'description' => 'Traffic class (human|suspect|bot; human is presumed human (not flagged), an inferred class) for analytics_summary, top_content, sources, series, geography, devices and query. journeys is recorded for human traffic only and says so; the others ignore it. This site\'s own tools (first-party: the x-sn-first-party header, a proof, or a SignalNoise- user agent, a claim) are in none of the three; analytics_summary counts them separately as first_party, the same for every class.',
				),
				'limit'    => array(
					'type'        => 'integer',
					'minimum'     => 1,
					'maximum'     => 500,
					'description' => 'Rows for analytics_top_content (default 5, max 100), sources, geography, devices and journeys (default 25), and the top paths analytics_vitals reads (default 25, max 50).',
				),
				'rows'     => array(
					'type'        => 'object',
					'description' => 'analytics_rows only: {dimensions, from, to, source, path, referrer, sort, limit}; class comes from the top level, and so does range unless rows carries from and to (YYYY-MM-DD, site time). dimensions is one to four of path, referrer, country, region, city, device, link_code, resume_lane, day, hour, entry, exit, returning (link_code: the code of a coded link, /r/CODE for the résumé, or cv/CODE for the Spanish CV\'s, /cv/CODE; resume_lane: the /resume lane a view showed, music, operations or (unknown), from Analytics Engine; entry, exit and returning are a session\'s, from source sessions, grouped only with country, region, city, device, day or hour); source auto|stored|events|sessions, and the answer names the one used (stored rollups kept forever, or Analytics Engine, about 90 days). Paths outside site content read (unmatched); path "(unmatched)" breaks that bucket down by cleaned path (visitor_path, with probe, suggested_target, and status and referrer_host from the 404 log). Referrers are hostnames, every value is named however small. Out-of-set values fail the whole call.',
				),
				'sessions' => array(
					'type'        => 'object',
					'description' => 'analytics_sessions only: {from, to, hours, page, per_page}; class comes from the top level. from and to are site days (default today), or hours 1 to 72 for the last N hours; page from 1, per_page 1 to 200 (default 50). Sessions that START in the window, newest first. Out-of-set values fail that section.',
				),
				'series'   => array(
					'type'        => 'string',
					'enum'        => array( 'day' ),
					'description' => 'machine_readers only: "day" adds `daily` (one entry per UTC date, oldest first, zero-filled; first and last dates partial; daily fields sum to the window figures) and `daily_total_exact`. Omitted, the section is unchanged.',
				),
				'query'    => array(
					'type'        => 'object',
					'description' => 'analytics_query only: {dimensions, metrics, filters, compare, order_by, order, limit}. range and class come from the top level. Unknown words fail the whole call (422).',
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
 * input_schema enum and the dispatch loop.
 *
 * @return array<string,string>
 */
function snt_sn_metrics_map() {
	return array(
		'analytics_summary' => 'signal-noise/get-analytics-summary',
		'analytics_events'  => 'signal-noise/get-analytics-events',
		'rss_stats'         => 'signal-noise/get-rss-stats',
		// v13.44.0. "How the site is read" is exactly what the machine-readers
		// sensor measures, and until now NO MCP tool exposed it — the identity
		// fold (v13.43.0) included, which is why answering "one agent or
		// fifteen?" required shell access to the origin.
		'machine_readers'   => 'signal-noise/get-machine-readers-summary',
		// The third analytics sibling. summary and events were already
		// sections; this one was simply omitted from the family.
		'analytics_top_content' => 'signal-noise/get-analytics-top-content',
		// How the site is read, and fails to be read.
		'404_log'           => 'signal-noise/get-404-log',
		// 20.4.0: the dashboard's other readings, and a query over them.
		'analytics_sources'   => 'signal-noise/get-analytics-sources',
		'analytics_series'    => 'signal-noise/get-analytics-series',
		'analytics_geography' => 'signal-noise/get-analytics-geography',
		'analytics_devices'   => 'signal-noise/get-analytics-devices',
		'analytics_journeys'  => 'signal-noise/get-analytics-journeys',
		'analytics_query'     => 'signal-noise/analytics-query',
		// Owner brief 2026-10-10: counted rows by path, referrer, country,
		// device or day; its twin is the remote door's one query tool.
		'analytics_rows'      => 'signal-noise/analytics-rows',
		// Theme audit idea 4 (2026-10-12): field Core Web Vitals at p75 by device and top path.
		'analytics_vitals'    => 'signal-noise/get-analytics-vitals',
		'analytics_fields'    => 'signal-noise/analytics-fields', // 2026-11-01: what the reads accept, before querying.
		'analytics_sessions'  => 'signal-noise/analytics-sessions', // 2026-11-01: sessions one by one (the Sessions tab's list).
		'bot_signals_flagged' => 'signal-noise/bot-signals-flagged', // 2026-11-11: the human visitor-days the bot-signal score flags, owner-only.
		'relay_networks'      => 'signal-noise/relay-networks', // 2026-11-22: the ASNs behind the relay rule's network names, owner-only.
	);
}

/**
 * Ability execute callback: signal-noise/sn-metrics.
 *
 * @param array|null $input { sections: string[], range?: string|int, class?: string }.
 * @return array{ok:bool,sections:array}|WP_Error
 */
function snt_ability_sn_metrics( $input ) {
	$input = is_array( $input ) ? $input : array();
	$map   = snt_sn_metrics_map();

	$sections = isset( $input['sections'] ) ? array_values( array_unique( array_map( 'strval', (array) $input['sections'] ) ) ) : array();
	if ( empty( $sections ) ) {
		return new WP_Error( 'snt_metrics_empty', __( 'sections must be a non-empty array.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	$unknown = array_values( array_diff( $sections, array_keys( $map ) ) );
	if ( ! empty( $unknown ) ) {
		return new WP_Error(
			'snt_metrics_unknown',
			sprintf(
				/* translators: %s: comma-separated list of unrecognized section names. */
				__( 'Unknown section(s): %s', 'signal-and-noise-tools' ),
				implode( ', ', $unknown )
			),
			array( 'status' => 422 )
		);
	}

	// Defaults mirror the sources' own schema defaults; the sources validate
	// the VALUES (they own the accepted sets — an enum here would silently
	// narrow the capability if a source widened its set, the same reasoning
	// as sn-remote-mcp's ARG_SCHEMA_BY_KEY).
	$range = isset( $input['range'] ) ? $input['range'] : 30;
	$class = isset( $input['class'] ) ? (string) $input['class'] : 'human';
	$limit = isset( $input['limit'] ) ? (int) $input['limit'] : null;
	$query = array_merge( isset( $input['query'] ) && is_array( $input['query'] ) ? $input['query'] : array(), array( 'range' => $range, 'class' => $class ) );

	// A bad query fails the call: the dispatch below folds every WP_Error into
	// {error:"unavailable"}, which would read a typo as an outage.
	if ( in_array( 'analytics_query', $sections, true ) && function_exists( 'snt_mq_validate' ) ) {
		$valid = snt_mq_validate( $query );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
	}
	$rows_in = isset( $input['rows'] ) && is_array( $input['rows'] ) ? $input['rows'] : array();
	// A custom window (rows.from and rows.to) replaces the top-level range; the read refuses both at once.
	$rows = array_merge( $rows_in, isset( $rows_in['from'] ) || isset( $rows_in['to'] ) ? array( 'class' => $class ) : array( 'range' => $range, 'class' => $class ) );
	if ( in_array( 'analytics_rows', $sections, true ) && function_exists( 'snt_arows_validate' ) ) {
		$valid = snt_arows_validate( $rows, true ); // The local door: the "(unmatched)" breakdown is allowed here.
		$valid = is_wp_error( $valid ) ? $valid : snt_arows_resolve( $valid ); // a window it cannot answer, too.
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
	}
	$sessions = array_merge( isset( $input['sessions'] ) && is_array( $input['sessions'] ) ? $input['sessions'] : array(), array( 'class' => $class ) );
	if ( in_array( 'analytics_sessions', $sections, true ) && function_exists( 'snt_analytics_sessions_check' ) ) {
		$valid = snt_analytics_sessions_check( $sessions );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
	}
	// The machine-readers series, as the remote twin takes it. A bad value fails
	// the call, as a bad query does, rather than reading as an outage.
	$series = $input['series'] ?? null;
	if ( null !== $series && 'day' !== $series ) {
		return new WP_Error( 'ability_invalid_input', 'series must be "day" or omitted.', array( 'status' => 400 ) );
	}
	$windowed = array_filter( array( 'range' => $range, 'class' => $class, 'limit' => $limit ), static fn( $v ) => null !== $v );

	// Per-section args, forwarded only where the source schema declares them.
	// machine_readers and analytics_top_content take `days`, not `range` — the
	// sn-metrics-level `range` arg is renamed on the way in, same as `class` is
	// scoped to analytics_summary only.
	$args_by_section = array(
		'analytics_summary'     => array( 'range' => $range, 'class' => $class ),
		'analytics_events'      => array( 'range' => $range ),
		'rss_stats'             => array(),
		'machine_readers'       => array( 'days' => $range ) + ( null === $series ? array() : array( 'series' => $series ) ),
		'analytics_top_content' => array( 'limit' => null === $limit ? 5 : min( 100, $limit ) ) + $windowed, // its own cap is 100
		'404_log'               => array(),
		'analytics_sources'     => $windowed,
		'analytics_series'      => array( 'range' => $range, 'class' => $class ),
		'analytics_geography'   => $windowed,
		'analytics_devices'     => $windowed,
		'analytics_journeys'    => array_diff_key( $windowed, array( 'class' => 1 ) ),
		'analytics_query'       => $query,
		'analytics_rows'        => $rows,
		'analytics_vitals'      => $windowed,
		'analytics_fields'      => array(),
		'analytics_sessions'    => $sessions,
		'bot_signals_flagged'   => array( 'days' => $range ), // 1 to 90: 365 and all are refused there, as machine_readers refuses them.
		'relay_networks'        => array( 'days' => $range ), // 1 to 90, as bot_signals_flagged.
	);

	$out = array();
	foreach ( $sections as $section ) {
		$out[ $section ] = snt_sn_site_facts_dispatch( $map[ $section ], $args_by_section[ $section ] ?? array() );
	}

	return array(
		'ok'       => true,
		'sections' => $out,
	);
}
