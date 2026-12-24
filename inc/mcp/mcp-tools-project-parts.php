<?php
/**
 * Signal & Noise Tools: mcp-tools.php, the annotations, the tool projection
 * and list, and the success and error results.
 *
 * Split from inc/mcp/mcp-tools.php (house line cap, 2026-10-16); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * R6 (lane SEC-C): translate an ability's own meta.annotations (WP Abilities
 * vocabulary: 'readonly'/'destructive'/'idempotent', lowercase, no Hint
 * suffix) into MCP's tool-annotations vocabulary (readOnlyHint/
 * destructiveHint/idempotentHint). Every rw-door tool gets all THREE keys
 * explicitly, always — never omit one and let an MCP client apply its own
 * default, which is exactly the gap Finding B identified (an omitted
 * destructiveHint silently becomes `true` client-side).
 *
 * Precedence per key:
 *   - readOnlyHint: the ability's own 'readonly' if declared, else false
 *     (MCP's own default).
 *   - idempotentHint: the ability's own 'idempotent' if declared, else false
 *     (MCP's own default — every rw-door ability in this codebase declares
 *     one, but the fallback exists for a future addition that doesn't).
 *   - destructiveHint: the ability's own 'destructive' if declared, else
 *     false when the ability is already readOnlyHint:true (a read-only tool
 *     cannot be destructive by definition), else MCP's own maximally-cautious
 *     default (true). Core stores an undeclared annotation as null.
 *
 * @param object $ability A WP_Ability (or test stand-in) exposing get_meta().
 * @return array{readOnlyHint:bool,destructiveHint:bool,idempotentHint:bool}
 */
function sn_mcp_ability_annotations( $ability ) {
	$meta = method_exists( $ability, 'get_meta' ) ? (array) $ability->get_meta() : array();
	$decl = isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array();

	$read_only = ! empty( $decl['readonly'] );

	return array(
		'readOnlyHint'    => $read_only,
		'destructiveHint' => isset( $decl['destructive'] ) ? (bool) $decl['destructive'] : ! $read_only,
		'idempotentHint'  => ! empty( $decl['idempotent'] ),
	);
}

/**
 * Project a WP_Ability into an MCP Tool. inputSchema passes through the
 * ability's own JSON Schema; outputSchema is included only when declared, and
 * is wrapped (sn_mcp_project_output_schema) when its root isn't guaranteed to
 * already be a JSON object. The read door advertises annotations.readOnlyHint
 * ONLY (truthful — every read-door ability is read-only by curation; this
 * single-key shape is byte-frozen, unrelated to R6). The rw door (v9.51.0,
 * lane SEC-C, R6) advertises a fully-populated annotations object via
 * sn_mcp_ability_annotations(). v9.50.0 through v9.50.x omitted rw
 * annotations entirely; R6 replaces that with a translated set.
 *
 * @param object $ability A WP_Ability (or test stand-in) exposing the accessors.
 * @param string $door    SN_MCP_DOOR_READ (default) or SN_MCP_DOOR_RW.
 * @return array<string,mixed>
 */
function sn_mcp_project_tool( $ability, $door = SN_MCP_DOOR_READ ) {
	$label = (string) $ability->get_label();
	$desc  = (string) $ability->get_description();
	$tool  = array(
		'name'        => sn_mcp_tool_name_from_slug( $ability->get_name() ),
		'description' => trim( '' === $desc ? $label : $label . ': ' . $desc ),
		'inputSchema' => sn_mcp_normalize_schema( $ability->get_input_schema() ),
	);
	$out = $ability->get_output_schema();
	if ( is_array( $out ) && ! empty( $out ) ) {
		$tool['outputSchema'] = sn_mcp_project_output_schema( $out );
	}
	if ( SN_MCP_DOOR_READ === $door ) {
		$tool['annotations'] = array( 'readOnlyHint' => true );
	} elseif ( SN_MCP_DOOR_RW === $door ) {
		$tool['annotations'] = sn_mcp_ability_annotations( $ability );
	}
	return $tool;
}

/**
 * Build the tools/list result: project every allowlisted ability (for the
 * given door) that resolves. The rw door's tools/list is the rw allowlist
 * ONLY — the read door's tools are never duplicated into it; a client wanting
 * reads uses the read door.
 *
 * @param string $door SN_MCP_DOOR_READ (default) or SN_MCP_DOOR_RW.
 * @return array{tools:array<int,array<string,mixed>>}
 */
function sn_mcp_list_tools( $door = SN_MCP_DOOR_READ ) {
	$tools = array();
	foreach ( sn_mcp_allowlist_for_door( $door ) as $slug ) {
		$ability = sn_mcp_get_ability( $slug );
		if ( $ability ) {
			$tools[] = sn_mcp_project_tool( $ability, $door );
		}
	}
	return array( 'tools' => $tools );
}

/**
 * A successful MCP tool result: both a text block (human) and structuredContent
 * (agent). isError:false.
 *
 * MCP requires structuredContent to be a JSON object: a PHP empty array encodes
 * to [] via wp_json_encode, so it must be cast to an object here to encode as
 * {}. The text block is unaffected: it stays the JSON-encoded $data, compact.
 *
 * Compact since 2026-10-26: pretty
 * printing cost 28-34% of every text block in tokens (sn-posts 80,475 B →
 * 57,670 B) and structuredContent already carries the same data. Slashes stay
 * unescaped so paths and URLs read as written.
 *
 * @param mixed $data
 * @return array<string,mixed>
 */
function sn_mcp_success_result( $data ) {
	// Core's cast (7.2), told only that the value is an object: an empty array
	// becomes {} and nothing nested is touched, byte for byte what the hand
	// cast did (tests/mcp-json-client-prep-on-core.php).
	$structured = is_array( $data ) ? wp_prepare_json_value_for_client( $data, array( 'type' => 'object' ) ) : $data;
	return array(
		'content'           => array(
			array( 'type' => 'text', 'text' => (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES ) ),
		),
		'structuredContent' => $structured,
		'isError'           => false,
	);
}

/**
 * A tool-level error result (MCP convention: tool failures are results with
 * isError:true, not JSON-RPC errors).
 *
 * @param string $message
 * @return array<string,mixed>
 */
function sn_mcp_error_result( $message ) {
	return array(
		'content' => array( array( 'type' => 'text', 'text' => (string) $message ) ),
		'isError' => true,
	);
}

