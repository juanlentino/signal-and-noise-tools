<?php
/**
 * Signal & Noise: MCP tool calls in the Core AI plugin's request log.
 *
 * AI 1.6.0 keeps one log of AI activity (Tools > AI Request Logs) and names
 * `mcp_tool` as one of its four types, but writes no `mcp_tool` row itself.
 * `WordPress\AI\log_ai_request()` (includes/helpers.php) is its public way in,
 * so a call through one of our MCP doors is added there too. Our own
 * `sn_tool_call` table stays the record the retirement gate reads; this is a
 * second copy where core's reader already looks, not a replacement.
 *
 * WHAT IS SENT: the tool name, an outcome word and the duration. Nothing else.
 * No arguments, no result, no `context`, no `input_preview`/`output_preview`,
 * no error message (a WP_Error's text is free text and can quote a caller's
 * input). The AI plugin adds the time and the current user id on its side.
 *
 * WHICH CALLS: the MCP doors only (`read`, `rw`, `remote`). A `direct`
 * execution is not an MCP tool call, and it includes the AI plugin's own
 * Workspace agent runs, which that plugin already logs as type `agent`.
 * A call for a name that is not a registered ability (a typo, a probe) is
 * not forwarded: that name is the caller's text, not a tool. It stays in our
 * own table, which the owner alone reads. The telemetry kill switch
 * (`sn_mcp_telemetry_enabled`) silences this copy with the original.
 *
 * The AI plugin absent, or its logging experiment off: nothing happens. The
 * helper returns false when logging is off and is never loaded when the plugin
 * is not.
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The AI request log row for one recorded call, or null when the call is not
 * an MCP tool call. Pure.
 *
 * @param string $tool_name  The tool name as the door recorded it.
 * @param string $door       'read' | 'rw' | 'remote' | 'direct' | 'agent'.
 * @param string $outcome    Our telemetry outcome word.
 * @param int    $latency_ms Duration in milliseconds.
 * @return array{type:string,operation:string,status:string,duration_ms:int}|null
 */
function sn_mcp_telemetry_ai_log_row( $tool_name, $door, $outcome, $latency_ms ) {
	if ( '' === $tool_name || ! in_array( $door, array( 'read', 'rw', 'remote' ), true ) ) {
		return null;
	}
	// The AI log's own status words: success, error, timeout, denied.
	$status = array(
		'ok'      => 'success',
		'refused' => 'denied',
	);
	return array(
		'type'        => 'mcp_tool',
		'operation'   => $tool_name,
		'status'      => $status[ $outcome ] ?? 'error',
		'duration_ms' => (int) $latency_ms,
	);
}

/**
 * Write that row to the AI plugin's log when the plugin is there. Fail-open:
 * a broken log never reaches the tool call.
 *
 * @param string $tool_name  Tool name.
 * @param string $door       Door.
 * @param string $outcome    Outcome word.
 * @param int    $latency_ms Duration in milliseconds.
 * @return void
 */
function sn_mcp_telemetry_ai_log( $tool_name, $door, $outcome, $latency_ms ) {
	if ( ! function_exists( 'WordPress\\AI\\log_ai_request' ) || ! function_exists( 'wp_has_ability' ) ) {
		return;
	}
	$row = sn_mcp_telemetry_ai_log_row( $tool_name, $door, $outcome, $latency_ms );
	if ( null === $row ) {
		return;
	}
	try {
		// A door records a call before it knows the tool exists (rate limit,
		// not found), so the name can be whatever the caller typed. Only the
		// name of a registered ability is a name; anything else is not sent.
		if ( ! wp_has_ability( str_replace( '__', '/', $tool_name ) ) ) {
			return;
		}
		\WordPress\AI\log_ai_request( $row );
	} catch ( \Throwable $e ) {
		return;
	}
}
