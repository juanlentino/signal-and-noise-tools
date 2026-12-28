<?php
/**
 * Signal & Noise Tools: the AI Copilot surface.
 *
 * Four things, all riding the shell's filters: the tool-schema repair that runs
 * at PHP_INT_MAX (so it sees the complete list every turn), the prune list of
 * abilities dropped from that list, the removal of the remote-door twins from
 * the agents Tools picker, and the system-prompt appendix teaching the Copilot
 * our analytics vocabulary.
 *
 * TOOL DEFINITIONS ARE RENT, NOT PURCHASE. Every read-only ability is
 * auto-enrolled and its name + description + input_schema is serialized into
 * EVERY turn, before the user's question is read. Adding one costs tokens
 * forever; the prune list is how that budget is paid.
 *
 * @package SignalNoiseTools
 * @since 9.52.5
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Repair the AI Copilot's tool schemas at the boundary.
 *
 * The shell offers EVERY read-only ability on the site as a Copilot tool, with no
 * opt-in, and passes the ability's input_schema through RAW as the tool's
 * `parameters`. Anthropic requires input_schema.type to be the literal string
 * "object" and refuses oneOf/allOf/anyOf at the top level, and one malformed tool
 * fails the whole request with a 400: Ask AI stops, not just that tool.
 *
 * Our own abilities declare 'type' => 'object' with a top-level 'default' =>
 * array() (core's idiom, which WP_Ability::normalize_input() runs a null input
 * with). The repair is for everyone else's: it applies to EVERY tool, because a
 * top-level union is always invalid for the provider. Nested property unions are
 * left alone: the provider only constrains the top level, and rewriting them
 * would silently narrow an ability's real contract.
 *
 * sn_mcp_normalize_schema() (inc/mcp/mcp-tools-schema-parts.php) is the same
 * normalizer the MCP door uses. The filter passes a second argument, $context, which this
 * callback does not need.
 */
add_filter( 'openstation_ai_tools', function( $tools ) {
	if ( ! is_array( $tools ) ) {
		return $tools;
	}

	// PRUNE before normalize: snt_dm_ai_pruned_abilities() is every one of our
	// abilities not kept by snt_dm_ai_copilot_kept_abilities(). Pruning removes a
	// tool from the COPILOT LIST ONLY; the ability stays registered, REST/MCP-
	// callable, pickable for an agent and usable by the UI.
	//
	// MATCH ON THE STRIPPED NAME. The shell strips the namespace and underscores
	// the slug (signal-noise/export-audit-log → export_audit_log) via
	// openstation_ai_ability_tool_name() BEFORE this filter sees the tool. We call
	// that same function, so our match cannot drift from its transform; if it is
	// unavailable we skip pruning rather than guess. For what a stripped name can
	// collide with, see snt_dm_ai_pruned_abilities().
	if ( function_exists( 'openstation_ai_ability_tool_name' ) ) {
		$prune = array();
		foreach ( snt_dm_ai_pruned_abilities() as $ability ) {
			$prune[ (string) snt_os_ai_ability_tool_name( $ability ) ] = true;
		}
		if ( $prune ) {
			$tools = array_values( array_filter( $tools, static function ( $tool ) use ( $prune ) {
				$name = ( is_array( $tool ) && isset( $tool['name'] ) ) ? (string) $tool['name'] : '';
				return '' === $name || ! isset( $prune[ $name ] );
			} ) );
		}
	}

	foreach ( $tools as $i => $tool ) {
		// Skip anything without an array `parameters`: never fabricate a schema
		// for a tool that declares none.
		if ( ! is_array( $tool ) || ! isset( $tool['parameters'] ) || ! is_array( $tool['parameters'] ) ) {
			continue;
		}
		// NO "already conformant" skip: normalize unconditionally. The list of
		// constructs the provider refuses is the provider's, not ours, so a guard
		// that looks for known bad shapes lets the next one through. The
		// normalizer is idempotent (a conformant schema comes out identical) and
		// costs a few array ops per request.
		//
		// PHP_INT_MAX for the same reason: others may inject tools through this
		// filter at any priority, so we run last.
		$tools[ $i ]['parameters'] = sn_mcp_normalize_schema( $tool['parameters'] );
	}

	return $tools;
}, PHP_INT_MAX );

/**
 * The plugin abilities Ask AI keeps. Every other signal-noise/ ability is
 * dropped from the Copilot's tool list.
 *
 * Measured live on 2026-11-11: each Ask AI call carried 125 tool definitions
 * (about 156k characters) before the question was read, and this plugin's 86
 * were 122k of them, while the AI request log shows Ask AI calling only a
 * handful. So the list is opt-in: a new ability costs Ask AI nothing until its
 * line is added here.
 *
 * Dropping a tool removes it from the COPILOT'S LIST ONLY. Every ability stays
 * registered, REST-callable, MCP-exposed and pickable for an agent (the agents
 * runner builds its tools from the picks, not through openstation_ai_tools).
 *
 * @since 2026-11-11
 * @return string[] Full ability names.
 */
function snt_dm_ai_copilot_kept_abilities() {
	return array(
		'signal-noise/sn-posts',
		'signal-noise/list-posts',
		'signal-noise/get-post-content',
		'signal-noise/content-queue',
		'signal-noise/get-analytics-summary',
		'signal-noise/live-now',
		'signal-noise/provenance-integrity-status',
	);
}

/**
 * Abilities dropped from the Copilot's per-turn tool list.
 *
 * Every registered signal-noise/ ability not in
 * snt_dm_ai_copilot_kept_abilities(), plus the remote-door twins in
 * sn_mcp_remote_slugs(): their permission callback passes only the bridge
 * principal, so the in-process Copilot loop could never run one. They are listed
 * explicitly so they drop even before the registry is read.
 *
 * OURS ONLY. Only this plugin's namespace is cut: the theme's signal-and-noise/
 * tools, OpenStation's and core's are never touched. Seam caveat: the caller
 * matches on the STRIPPED tool name the shell produces, because the namespace is
 * gone before any plugin can filter the tool list (the shell's own ability list
 * exposes no filter). A third-party ability whose slug stripped to one of these
 * exact names would also drop; on 2026-11-11 none of the 39 other live tools
 * collided.
 *
 * @since 9.59.0
 * @return string[] Full SN ability names to drop from the Copilot tool list.
 */
function snt_dm_ai_pruned_abilities() {
	$ours = array();
	foreach ( (array) wp_get_abilities() as $ability ) {
		$name = ( is_object( $ability ) && method_exists( $ability, 'get_name' ) ) ? (string) $ability->get_name() : '';
		if ( 0 === strpos( $name, 'signal-noise/' ) ) {
			$ours[] = $name;
		}
	}
	return array_values( array_diff( array_unique( array_merge( $ours, sn_mcp_remote_slugs() ) ), snt_dm_ai_copilot_kept_abilities() ) );
}

/**
 * Drop the remote-door twins from the agents Tools picker.
 *
 * The picker projects every registered ability into a row (OpenStation
 * includes/agents/abilities.php) and the agent runner executes the pick
 * in-process, so a remote twin is a row that can never run: the same refusal
 * as the Copilot case above. Same policy source, sn_mcp_remote_slugs().
 *
 * @param mixed $rows Catalog rows, each { slug, label, description, category, readonly }.
 * @return mixed The rows without the remote twins; a non-array passes through.
 */
function snt_dm_agent_catalogue_prune( $rows ) {
	if ( ! is_array( $rows ) ) {
		return $rows;
	}
	$drop = array_flip( sn_mcp_remote_slugs() );
	return array_values( array_filter( $rows, static function ( $row ) use ( $drop ) {
		$slug = ( is_array( $row ) && isset( $row['slug'] ) ) ? (string) $row['slug'] : '';
		return '' === $slug || ! isset( $drop[ $slug ] );
	} ) );
}

// openstation_agent_abilities_catalogue is an Experimental seam (OpenStation
// docs/hooks-reference.md) with no desktop_mode_ alias. The function that applies
// it lives in includes/agents/abilities.php, which OpenStation requires on
// plugins_loaded at priority 5 and only while the agents feature is on, so the
// guard reads at priority 10, after it. A load-time function_exists here would
// never pass.
add_action( 'plugins_loaded', function () {
	if ( ! function_exists( 'openstation_agents_abilities_catalogue' ) ) {
		return;
	}
	add_filter( 'openstation_agent_abilities_catalogue', 'snt_dm_agent_catalogue_prune' );
} );

/**
 * Teach the Copilot the analytics vocabulary its own tools return but never
 * define.
 *
 * openstation_ai_system_prompt_appendix is Stable and STACKED across plugins (the
 * shell concatenates every plugin's appendix), so we append and keep to OUR
 * nouns: the exact terms get-analytics-summary / get-analytics-events emit.
 * EVERY WORD IS RENT: it ships on every Ask AI turn, so there are only the
 * definitions the tool outputs need. A test caps it at 600 chars.
 *
 * The definitions are the REAL ones (inc/analytics-rollup.php):
 *   - visits = count(DISTINCT visitor-day hash): approximate unique visitors, NOT
 *     sessions, and the text says so because the model would assume sessions.
 *   - time_avg is mean dwell in MILLISECONDS; scroll_avg is a 0-100 percent.
 *   - views is sample-corrected, visits is a raw distinct count, so their ratio
 *     is an estimate.
 *
 * Upstream fires this filter TWICE per request in the ordinary case (the
 * primary /ai/search run AND the follow-up composed-reply leg, each starting
 * from a FRESH $appendix). The marker check below makes the append idempotent
 * by CONTENT rather than by a once-per-request flag: a flag would suppress the
 * second legitimate call.
 *
 * Registered with accepted_args=2: the call site passes $ctx_for_filter as a 2nd
 * argument, which this callback does not use.
 *
 * @since 9.59.0
 */
add_filter( 'openstation_ai_system_prompt_appendix', function ( $appendix ) {
	$appendix = (string) $appendix;
	$marker   = 'Signal & Noise analytics vocabulary.';
	if ( false !== strpos( $appendix, $marker ) ) {
		return $appendix; // Already present.
	}
	return trim( $appendix . "\n" . implode( ' ', array(
		$marker,
		'Traffic is classed human, suspect, or bot by a rule (inferred, not verified): human means presumed human (not flagged); every reported figure is presumed-human-only unless a class is named.',
		'"views" is sample-corrected pageviews; "visits" is approximate unique visitors (visitor-day hashes), NOT sessions: treat views and visits as estimates, not an exact ratio.',
		'scroll_avg is mean scroll depth (0-100%); time_avg is mean dwell time in MILLISECONDS.',
		'A null metric means never measured, not zero; a real zero is reported as 0.',
	) ) );
}, 10, 2 );
