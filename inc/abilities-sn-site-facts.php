<?php
/**
 * Signal & Noise Tools — Abilities API: sn_site_facts (MCP consolidation,
 * session 3).
 *
 * Consolidated tool absorbing 10 of the 11 abilities
 * ~/.claude/session-data/SN-MCP-new/sn-mcp-consolidation.md's mapping table
 * lists under sn_site_facts. `get-design-system-summary` is RETIRED, not
 * absorbed — its own description says it formats tokens for AI-prompt
 * embedding, a translation layer the raw design_tokens fact makes redundant
 * — so it is left registered and untouched, exactly like every other
 * absorbed-elsewhere ability this session.
 *
 * NAMING DEVIATION (shared with inc/abilities-sn-posts.php): the spec writes
 * bare `sn_site_facts`, but this server derives MCP tool names from ability
 * SLUGS via sn_mcp_tool_name_from_slug() ('/' → '__'), never from a
 * standalone name field — there is no seam to special-case a bare tool name
 * without forking that mapper for two slugs only. Registered as
 * `signal-noise/sn-site-facts`, which projects to the MCP tool name
 * `signal-noise__sn-site-facts`.
 *
 * CRITICAL property this file is built around: 9 of the original 10 fact
 * sources are THEME abilities (`signal-and-noise/*`) that this plugin's MCP
 * door merely re-exposes — the theme registers them, this plugin never
 * re-implements their logic. The three additive telemetry/drift facts are
 * plugin-internal reads. Each external fact is dispatched via wp_get_ability(<source
 * slug>)->execute(), mirroring inc/mcp/mcp-tools.php's own
 * check_permissions() → execute() sequence (see
 * snt_sn_site_facts_dispatch()) so a theme-absent site or a since-retired
 * source ability degrades that ONE fact to {error:"unavailable"} rather than
 * failing the whole call — every other requested fact still returns. The
 * tool itself only errors (a real WP_Error) on genuinely invalid INPUT:
 * an empty/unknown facts[] entry, or a missing `slug` when reading_time,
 * seo_route_meta, OR active_template was requested (see the R1 fix note below).
 *
 * Fact → source-slug map (verified by reading the LIVE registrations: the 9
 * theme slugs are read from inc/mcp/mcp-capabilities.php's sn_mcp_allowlist()
 * — the theme's own source is not in this repo, so most of its exact
 * input_schemas could not be independently confirmed at write time; see the
 * per-fact dispatch args below; the seo_route_meta argument name is an
 * assumption that remains open):
 *
 *   theme_version      -> signal-and-noise/get-theme-version           (no args)
 *   latest_theme_tag   -> signal-and-noise/get-latest-theme-tag        (no args)
 *   design_tokens      -> signal-and-noise/get-design-tokens           (no args)
 *   block_patterns     -> signal-and-noise/list-block-patterns         (no args)
 *   template_overrides -> signal-noise/list-template-overrides         (no args — PLUGIN slug, not theme)
 *   active_template    -> signal-and-noise/get-active-template-structure (args: slug + post_type —
 *                          slug is REQUIRED input; post_type is dispatched page-first with one
 *                          post retry; see R1 and the R2 note on
 *                          snt_sn_site_facts_dispatch_active_template())
 *   llms_txt           -> signal-and-noise/get-llms-txt                (no args)
 *   seo_route_meta     -> signal-and-noise/get-seo-route-meta          (args: slug — REQUIRED input)
 *   pillars            -> signal-and-noise/get-page-notes-pillars      (no args)
 *   reading_time       -> signal-and-noise/get-reading-time-for-slug   (args: slug — REQUIRED input, confirmed via
 *                          the `[sn_reading_time slug="..."]` shortcode contract in
 *                          tests/reading-time-shortcode-oracle.php)
 *   scan_telemetry     -> internal snt_scan_telemetry_summary()
 *   tool_telemetry     -> internal sn_mcp_telemetry_summary()
 *   configuration_drift -> internal snt_config_drift_status()
 *
 * R1 FIX (adversarial review round 2, same v10.26.0 ship): the first cut of
 * this file dispatched active_template with NO args, reasoning its
 * post_id/slug were both optional (an anyOf, not two required fields). That
 * reasoning was wrong at the EXECUTE level: the theme's real
 * sn_theme_ability_active_template_structure() (signal-and-noise theme repo,
 * inc/abilities-diagnostics-template-structure.php) resolves $post from EITHER
 * post_id OR slug and, when NEITHER is present, `$post` stays null and the
 * function returns `WP_Error('post_not_found', ..., array('status'=>404))`
 * deterministically — there is no no-args default path. Dispatched with no
 * args, every active_template call therefore degraded to
 * {error:'unavailable'} on a perfectly healthy site, forever — a
 * permanently dead fact that the original 31/31 green suite never caught
 * because no test ever put 'active_template' in a facts[] array. Fixed:
 * active_template joins reading_time + seo_route_meta in
 * snt_sn_site_facts_slug_required(), dispatched with a slug-carrying shape.
 * Requesting it without slug now takes the existing
 * snt_site_facts_missing_slug 400 path instead of a silent, permanent
 * {error:'unavailable'}. (R1's closing claim that get_page_by_path "needs no
 * post_type disambiguation for this tool's purposes" was itself wrong for
 * POST slugs — see the R2 note on snt_sn_site_facts_dispatch_active_template()
 * for the page-first + post-retry dispatch that superseded it.)
 *
 * @package SignalNoiseTools
 * @since 10.26.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/sn-site-facts', array(
		'label'               => 'Batch-read site facts (consolidated)',
		'description'         => 'Consolidated read for the site facts otherwise requiring sequential calls (get-design-system-summary is retired, not absorbed — its raw counterpart design_tokens supersedes it): theme_version, latest_theme_tag, design_tokens, block_patterns, template_overrides, active_template, llms_txt, seo_route_meta, pillars, reading_time, scan_telemetry, tool_telemetry, configuration_drift, pattern_content, language_pairs. language_pairs is plugin-internal: every published English page or note that has a published Spanish one, as {type, en:{post_id,url}, es:{post_id,url}}. pattern_content (v13.3.0) is plugin-internal: ONE registered block pattern\'s full record INCLUDING its serialized markup, by exact name via the top-level `pattern` input (REQUIRED when this fact is requested; 400 if missing) — block_patterns lists names/titles/keywords but not markup, which is enough to know a pattern exists and not enough to author against it, so a caller composing blocks for sn-apply block_insert/block_replace had to guess. A name the registry does not hold returns {registered:false, name} in the fact slot — an answer, distinct from {error:"unavailable"} (read path missing). configuration_drift is plugin-internal and returns only changed dot-path keys/counts against the acknowledged effective-settings snapshot, never stored values. tool_telemetry (v11.9.0) is plugin-internal, not a theme dispatch: the 30-day rollup of the sn_tool_call Layer B table — by_tool gives per (tool_name, door, outcome) calls, avg latency and last_call; by_change_type gives the same split for sn_apply\'s change.type, the dimension added in v11.8.0 so an INDIVIDUAL change type can be retired or kept on evidence rather than hiding inside sn_apply\'s aggregate; by_dimension (v13.46.0) answers what by_change_type structurally CANNOT: change_type records a section only when a call requested EXACTLY ONE (a fabricated first-of-three would not be honest), so the more the batch tools are used AS DESIGNED the blinder it gets — by_dimension counts every section a call requested, giving “appeared in N calls” beside change_type’s “was the sole dimension of N calls”; a section batched with others is invisible to the first and visible to the second, and neither number is fabricated. by_error_code names the plugin-authored failure identifiers per tool and outcome so distinct causes do not collapse into one bucket. refusals counts every write a door declined, one row per door and rule ({door, rule, d7, d30}, busiest first, a rule that never fired is not listed), with total_7, total_30 and log_readable: it merges the log\'s refused, schema_error, invalid_input and conflict rows on write tools with the write door\'s own credential and kill-switch checks, which are decided before the log and counted separately. Counts only, never a payload. The outcome vocabulary includes "conflict" (HTTP 409, optimistic-concurrency contention — a lost race), which v11.8.0 split out of schema_error so fingerprint contention is distinguishable from malformed input; historical rows predating that release still carry 409s as schema_error and cannot be reclassified, so a window spanning it shows the mix shift for non-behavioural reasons. table_present has the same meaning as in scan_telemetry. scan_telemetry (v10.61.0) is plugin-internal, not a theme dispatch: the per-scan_type 30-day rollup of the sn_scan_run telemetry table — per (scan_type, outcome): runs, avg duration_ms, avg total_candidates (yield), avg apply-hint coverage, last_run — plus table_present, which distinguishes an honest empty window (true, no rows) from a missing/failed table (false: the fail-open insert path has been eating rows and no number here is a measurement). Pass the subset you need in `facts`; `slug` is REQUIRED when reading_time, seo_route_meta, OR active_template is requested — each targets a specific post and has no site-wide default (400 if missing for any of the three). active_template accepts BOTH page and post slugs: it is resolved page-first, then retried once as a post. Returns a map keyed by requested fact. Each fact dispatches to its real underlying ability (most are theme-owned; this tool never duplicates their logic) — if the theme is absent, a source ability is unregistered, or its own permission/execute step fails, that ONE fact\'s entry becomes {error:"unavailable"} while every other requested fact still returns normally. The call as a whole only fails on invalid input: an empty or unrecognized facts[] entry, or a missing required slug or pattern.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_sn_site_facts',
		'input_schema'        => array(
			'type'                 => 'object', // 'facts' is required, so no bodyless-GET default (mirrors keyword-candidates' precedent).
			'required'             => array( 'facts' ),
			'properties'           => array(
				'facts' => array(
					'type'     => 'array',
					'items'    => array(
						'type' => 'string',
						'enum' => array_keys( snt_sn_site_facts_map() ),
					),
					'minItems' => 1,
				),
				'slug'  => array(
					'type'        => 'string',
					'description' => 'Required when facts includes reading_time, seo_route_meta, or active_template (400 if any of those is requested and slug is missing or blank). Ignored by every other fact.',
				),
				'pattern' => array(
					'type'        => 'string',
					'description' => 'Required when facts includes pattern_content (400 if requested and this is missing or blank): the full registered pattern name, e.g. "signal-noise/references". Ignored by every other fact.',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'    => array( 'type' => 'boolean' ),
				'facts' => array( 'type' => 'object' ),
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

/* ════════════════════════════════════════════════════════════════════════
 * Fact map + slug requirement — declared as plain functions (not a `const`
 * array literal) so the input_schema registration above can call
 * snt_sn_site_facts_map() directly without a PHP 8.3 first-class-callable-in-
 * const-expression concern.
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * fact name => source ability slug. The single source of truth for both the
 * input_schema's enum and the dispatch loop.
 *
 * @return array<string,string>
 */
function snt_sn_site_facts_map() {
	return array(
		'theme_version'      => 'signal-and-noise/get-theme-version',
		'latest_theme_tag'   => 'signal-and-noise/get-latest-theme-tag',
		'design_tokens'      => 'signal-and-noise/get-design-tokens',
		'block_patterns'     => 'signal-and-noise/list-block-patterns',
		'template_overrides' => 'signal-noise/list-template-overrides',
		'active_template'    => 'signal-and-noise/get-active-template-structure',
		'llms_txt'           => 'signal-and-noise/get-llms-txt',
		'seo_route_meta'     => 'signal-and-noise/get-seo-route-meta',
		'pillars'            => 'signal-and-noise/get-page-notes-pillars',
		'reading_time'       => 'signal-and-noise/get-reading-time-for-slug',
		// v14.7.0 — THE FACT TO CALL BEFORE COMPOSING MARKUP: every house
		// editorial convention (patterns, block styles, className conventions,
		// dynamic blocks, idioms) with an exemplar, placement and whether its
		// text is anchor-reachable. The theme owns the data; sn-validate warns
		// on markup that matches a shape here but not its form.
		'editorial_conventions' => 'signal-and-noise/get-editorial-conventions',
		// v10.61.0 — PLUGIN-INTERNAL, not an ability dispatch: resolved by a
		// direct call to snt_scan_telemetry_summary() in the execute loop
		// (the active_template special-case precedent). The sentinel value is
		// never passed to wp_get_ability().
		'scan_telemetry'     => 'internal:scan-telemetry-summary',
		// v11.9.0 — PLUGIN-INTERNAL, same pattern as scan_telemetry above.
		// The sn_tool_call (Layer B) rollup. v11.8.0 added the change_type
		// dimension and the conflict outcome to that table and left it with no
		// read path, so the evidence the consolidation program retires
		// surfaces on was collected and unreachable. This is that path.
		'tool_telemetry'     => 'internal:tool-telemetry-summary',
		'configuration_drift' => 'internal:configuration-drift-status',
		// v13.3.0 — PLUGIN-INTERNAL: one registered block pattern's serialized
		// markup, by name (requires the top-level `pattern` input). The
		// block_patterns fact lists names/titles/keywords but not markup, so
		// an MCP caller composing blocks for sn-apply block_insert /
		// block_replace had to guess at the 8 signal-noise patterns' content
		// (six are core-block compositions with no block.json to read). Read
		// directly from WP_Block_Type_Registry's sibling
		// WP_Block_Patterns_Registry — the same registry sn_validate's
		// block_pattern_registered check already reads; no theme dispatch
		// exists to duplicate.
		'pattern_content'    => 'internal:pattern-content',
		// PLUGIN-INTERNAL: the published English and Spanish pages and notes, paired.
		'language_pairs'     => 'internal:language-pairs',
	);
}

/**
 * Facts requiring the top-level `pattern` input (the slug_required shape,
 * second verse): pattern_content targets one registered pattern by name and
 * has no site-wide default — 400 when requested without it.
 *
 * @return string[]
 */
function snt_sn_site_facts_pattern_required() {
	return array( 'pattern_content' );
}

/**
 * Facts requiring the top-level `slug` input. active_template joined this
 * set in the R1 fix (see file docblock) — its source ability has no
 * no-args default path; an empty-args call deterministically 404s at the
 * theme's own execute level, so dispatching it without slug was a
 * permanently dead fact, not a graceful degradation.
 *
 * @return string[]
 */
function snt_sn_site_facts_slug_required() {
	return array( 'reading_time', 'seo_route_meta', 'active_template' );
}

/* ════════════════════════════════════════════════════════════════════════
 * Execute
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * Dispatch one fact's source ability: check_permissions() then execute(),
 * the same two-step sequence inc/mcp/mcp-tools.php's sn_mcp_call_tool()
 * uses, so a theme-absent or permission-denied source degrades to the
 * documented {error:"unavailable"} shape rather than a PHP fatal or an
 * unguarded WP_Error passthrough (which would leak the source ability's own
 * internal error code/message into a facts map value — this tool's own
 * contract is uniform per-fact degradation, not error forwarding).
 *
 * @param string $ability_slug
 * @param array  $args
 * @return mixed|array{error:string} The ability's raw result, or {error:'unavailable'}.
 */
function snt_sn_site_facts_dispatch( $ability_slug, $args ) {
	$ability = wp_get_ability( $ability_slug );
	if ( ! $ability ) {
		return array( 'error' => 'unavailable' ); // Theme absent, or the source ability was retired/unregistered.
	}
	// Core 7.2's order: prepare, then permission, then execute.
	$input = $ability->prepare_input( $args );
	if ( is_wp_error( $input ) ) {
		return array( 'error' => 'unavailable' );
	}
	$perm = $ability->check_permissions( $input );
	if ( is_wp_error( $perm ) || false === $perm ) {
		return array( 'error' => 'unavailable' );
	}
	$result = $ability->execute( $args );
	if ( is_wp_error( $result ) ) {
		return array( 'error' => 'unavailable' );
	}
	return $result;
}

/**
 * active_template only: page-first dispatch with a single post retry.
 *
 * R2 FIX (verified live 2026-08-02): the theme's real
 * sn_theme_ability_active_template_structure() slug branch defaults
 * post_type to 'page' (abilities-diagnostics-template-structure.php:
 * get_page_by_path( $slug, OBJECT, $input['post_type'] ?? 'page' )), so a
 * bare-slug dispatch can NEVER resolve a post's slug: every POST slug
 * degraded to {error:'unavailable'} while page slugs worked. The theme
 * schema already accepts post_type enum('post','page'); fixed plugin-side
 * (this file owns the dispatch shape, the theme contract is unchanged):
 * dispatch {slug, post_type:'page'} first — explicit now, but identical to
 * the previous effective behavior, so page slugs are resolved in one call
 * exactly as before — and only on failure retry ONCE with post_type:'post'.
 * Only when both lookups fail does the fact degrade to the documented
 * {error:'unavailable'}. The retry keys off the collapsed unavailable shape
 * (this dispatcher's uniform degradation contract deliberately erases the
 * source error), so a theme-absent/permission-denied first attempt also
 * retries once — a harmless second degradation, never a behavior change.
 *
 * @param string $ability_slug
 * @param string $slug
 * @return mixed|array{error:string}
 */
function snt_sn_site_facts_dispatch_active_template( $ability_slug, $slug ) {
	$page_hit = snt_sn_site_facts_dispatch( $ability_slug, array( 'slug' => $slug, 'post_type' => 'page' ) );
	if ( array( 'error' => 'unavailable' ) !== $page_hit ) {
		return $page_hit;
	}
	return snt_sn_site_facts_dispatch( $ability_slug, array( 'slug' => $slug, 'post_type' => 'post' ) );
}

/**
 * pattern_content's read (v13.3.0): one registered block pattern's full
 * registry record — serialized markup included — by exact name. Reads
 * WP_Block_Patterns_Registry directly (the registry sn_validate's
 * block_pattern_registered check already consumes; patterns registered from
 * the theme's patterns/*.php files arrive here with their PHP already
 * evaluated to markup, which is exactly the composable form a block_insert /
 * block_replace caller needs).
 *
 * Three-state honesty, the scan_telemetry convention: {error:'unavailable'}
 * = the registry class itself is absent (the read PATH is missing);
 * {registered:false, name} = the registry answered and does not hold this
 * name (a typo'd or retired pattern — an ANSWER, not an outage);
 * a full record = the pattern, markup included.
 *
 * @param string $pattern Full registered name, e.g. 'signal-noise/references'.
 * @return array
 */
function snt_sn_site_facts_pattern_content( $pattern ) {
	if ( ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
		return array( 'error' => 'unavailable' );
	}
	$registry = WP_Block_Patterns_Registry::get_instance();
	$record   = $registry->is_registered( $pattern ) ? $registry->get_registered( $pattern ) : null;
	if ( ! is_array( $record ) || ! isset( $record['content'] ) ) {
		return array(
			'registered' => false,
			'name'       => (string) $pattern,
		);
	}
	return array(
		'registered'  => true,
		'name'        => (string) ( $record['name'] ?? $pattern ),
		'title'       => (string) ( $record['title'] ?? '' ),
		'description' => (string) ( $record['description'] ?? '' ),
		'categories'  => array_values( array_map( 'strval', (array) ( $record['categories'] ?? array() ) ) ),
		'keywords'    => array_values( array_map( 'strval', (array) ( $record['keywords'] ?? array() ) ) ),
		'content'     => (string) $record['content'],
	);
}

/**
 * Ability execute callback: signal-noise/sn-site-facts.
 *
 * @param array|null $input { facts: string[], slug?: string }.
 * @return array{ok:bool,facts:array}|WP_Error
 */
function snt_ability_sn_site_facts( $input ) {
	$input = is_array( $input ) ? $input : array();
	$map   = snt_sn_site_facts_map();

	$facts = isset( $input['facts'] ) ? array_values( array_unique( array_map( 'strval', (array) $input['facts'] ) ) ) : array();
	if ( empty( $facts ) ) {
		return new WP_Error( 'snt_site_facts_empty', __( 'facts must be a non-empty array.', 'signal-and-noise-tools' ), array( 'status' => 422 ) );
	}
	$unknown = array_values( array_diff( $facts, array_keys( $map ) ) );
	if ( ! empty( $unknown ) ) {
		return new WP_Error(
			'snt_site_facts_unknown',
			sprintf(
				/* translators: %s: comma-separated list of unrecognized fact names. */
				__( 'Unknown fact(s): %s', 'signal-and-noise-tools' ),
				implode( ', ', $unknown )
			),
			array( 'status' => 422 )
		);
	}

	$slug         = isset( $input['slug'] ) ? trim( (string) $input['slug'] ) : '';
	$slug_needed  = array_values( array_intersect( $facts, snt_sn_site_facts_slug_required() ) );
	if ( ! empty( $slug_needed ) && '' === $slug ) {
		return new WP_Error(
			'snt_site_facts_missing_slug',
			sprintf(
				/* translators: %s: comma-separated list of facts requiring slug. */
				__( 'slug is required when requesting: %s', 'signal-and-noise-tools' ),
				implode( ', ', $slug_needed )
			),
			array( 'status' => 400 )
		);
	}

	// v13.3.0 — the slug contract's exact shape for pattern_content's own
	// required input: missing-when-needed is a 400 caller error at the door,
	// never a degraded per-fact value.
	$pattern        = isset( $input['pattern'] ) ? trim( (string) $input['pattern'] ) : '';
	$pattern_needed = array_values( array_intersect( $facts, snt_sn_site_facts_pattern_required() ) );
	if ( ! empty( $pattern_needed ) && '' === $pattern ) {
		return new WP_Error(
			'snt_site_facts_missing_pattern',
			sprintf(
				/* translators: %s: comma-separated list of facts requiring pattern. */
				__( 'pattern is required when requesting: %s', 'signal-and-noise-tools' ),
				implode( ', ', $pattern_needed )
			),
			array( 'status' => 400 )
		);
	}

	$out = array();
	foreach ( $facts as $fact ) {
		if ( 'active_template' === $fact ) {
			$out[ $fact ] = snt_sn_site_facts_dispatch_active_template( $map[ $fact ], $slug );
			continue;
		}
		if ( 'scan_telemetry' === $fact ) {
			// Plugin-internal read (v10.61.0): the sn_scan_run 30-day rollup —
			// never an ability dispatch; degrades to the uniform shape when the
			// telemetry module is absent. table_present:false inside a returned
			// summary is a DIFFERENT signal (query failed / table missing) than
			// this unavailable shape (module not loaded) — zero and null are
			// different answers.
			$out[ $fact ] = function_exists( 'snt_scan_telemetry_summary' )
				? snt_scan_telemetry_summary()
				: array( 'error' => 'unavailable' );
			continue;
		}
		if ( 'tool_telemetry' === $fact ) {
			// Plugin-internal read (v11.9.0): the sn_tool_call 30-day rollup.
			// Same three-state honesty as scan_telemetry above — 'unavailable'
			// means the telemetry module is not loaded, table_present:false
			// inside a returned summary means the table is missing or the
			// query failed, and an empty rollup with table_present:true is a
			// genuinely quiet window. Those are three different answers and
			// none of them is "zero calls".
			$out[ $fact ] = function_exists( 'sn_mcp_telemetry_summary' )
				? sn_mcp_telemetry_summary()
				: array( 'error' => 'unavailable' );
			// Which protocol version each door's clients announce: today's
			// counts and the kept last-seen stamps (inc/mcp/mcp-protocol-seen.php).
			if ( function_exists( 'sn_mcp_protocol_seen' ) && is_array( $out[ $fact ] ) && ! isset( $out[ $fact ]['error'] ) ) {
				$out[ $fact ]['protocols'] = sn_mcp_protocol_seen();
			}
			// Every write a door declined, door x rule x count over 7 and 30 days.
			if ( function_exists( 'sn_door_refusals_read' ) && is_array( $out[ $fact ] ) && ! isset( $out[ $fact ]['error'] ) ) {
				$out[ $fact ]['refusals'] = sn_door_refusals_read();
			}
			continue;
		}
		if ( 'configuration_drift' === $fact ) {
			$out[ $fact ] = function_exists( 'snt_config_drift_status' )
				? snt_config_drift_status()
				: array( 'error' => 'unavailable' );
			continue;
		}
		if ( 'language_pairs' === $fact ) {
			$out[ $fact ] = function_exists( 'sn_note_es_language_pairs' ) ? sn_note_es_language_pairs() : array( 'error' => 'unavailable' );
			continue;
		}
		if ( 'pattern_content' === $fact ) {
			// Plugin-internal read (v13.3.0): one pattern's registry record,
			// markup included, by exact registered name. A name the registry
			// does not hold degrades to a NAMED per-fact shape (not the
			// generic 'unavailable', which means the read PATH is missing —
			// a typo'd name and an absent registry are different answers).
			$out[ $fact ] = snt_sn_site_facts_pattern_content( $pattern );
			continue;
		}
		$args         = in_array( $fact, snt_sn_site_facts_slug_required(), true ) ? array( 'slug' => $slug ) : array();
		$out[ $fact ] = snt_sn_site_facts_dispatch( $map[ $fact ], $args );
	}

	return array(
		'ok'    => true,
		'facts' => $out,
	);
}
