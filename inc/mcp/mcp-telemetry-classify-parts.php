<?php
/**
 * Signal & Noise: MCP Layer B telemetry, the WP_Error classifier (status-less schema codes, throttle codes) and the row builder.
 *
 * Split from inc/mcp/mcp-telemetry.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Error codes without an array( 'status' => N ) payload that an ability can
 * return and that are the CALLER's fault, not a server failure.
 * 'sn_tag_not_unused' comes from sn_tag_delete_unused() and is passed on by
 * signal-noise/prune-unused-tags: a tag id that got posts since the scan. The
 * insights and narration errors about encoding or reading an AI answer are
 * server failures, so the default (server_error) is right for them. A
 * status-less error that an ability passes on belongs HERE only when it is the
 * caller's fault.
 *
 * @return string[]
 */
function sn_mcp_telemetry_status_less_schema_codes() {
	return array( 'sn_tag_not_unused' );
}

/**
 * Status-429 codes that are NOT the rw door's own rate-limit gate (that
 * case is classified directly in sn_mcp_call_tool(), before execute() is
 * even reached) but still represent a throttle/cap an ability itself
 * enforces: 'snt_surfaces_throttled', the per-post write cap in
 * inc/abilities-update-post-surfaces.php. Any other 429 is a rate limit.
 *
 * @return string[]
 */
function sn_mcp_telemetry_throttle_codes() {
	return array( 'snt_surfaces_throttled' );
}

/**
 * Classify an execute() WP_Error, status-first, never by matching words in the
 * error code: 'missing' in a code also matches snt_impl_missing, a genuine
 * HTTP-500 server condition. The caller-fault codes without a status are in
 * sn_mcp_telemetry_status_less_schema_codes(). get_error_data() with no
 * argument returns the FIRST registered code's data.
 *
 *   - status 429                        -> refused (refusal_gate 'rate_limit',
 *                                          or 'write_throttle' for the codes
 *                                          in sn_mcp_telemetry_throttle_codes()).
 *   - status 400-428 or 431-499         -> schema_error (a 4xx band is, by
 *                                          construction, the ability
 *                                          rejecting what the CALLER supplied).
 *   - status >= 500                     -> server_error.
 *   - no status, code in the status-less
 *     schema list (see above)           -> schema_error.
 *   - no status, any other code         -> server_error (honest default: an
 *                                          unexplained failure is not proven
 *                                          to be the caller's fault).
 *
 * v13.48.0: the return also carries `error_detail` and `error_status`, the two
 * diagnostic-only fields. They ride along here rather than being fetched again
 * at each call site because this function is the one place that still holds the
 * real WP_Error object — downstream, the result has already been flattened to
 * message-only, which is the same reason error_code was captured here.
 * Neither field influences the classification.
 *
 * @param mixed $error A WP_Error (or test stand-in) exposing get_error_code()
 *                      and get_error_data().
 * @return array{outcome:string,refusal_gate:string|null,error_code:string|null,error_detail:string|null,error_status:int|null}
 */
function sn_mcp_telemetry_classify_wp_error( $error ) {
	$code   = sn_mcp_telemetry_error_code( $error );
	$detail = sn_mcp_telemetry_error_detail( $error );
	$data   = ( is_object( $error ) && method_exists( $error, 'get_error_data' ) )
		? $error->get_error_data()
		: null;
	$status = ( is_array( $data ) && isset( $data['status'] ) && is_numeric( $data['status'] ) )
		? (int) $data['status']
		: null;
	$error_status = sn_mcp_telemetry_error_status_allowed( $status );

	/**
	 * Every return below carries the same diagnostic pair, so a new outcome
	 * branch cannot silently drop them.
	 *
	 * @param string      $outcome
	 * @param string|null $gate
	 * @return array<string,mixed>
	 */
	$verdict = static function ( $outcome, $gate ) use ( $code, $detail, $error_status ) {
		return array(
			'outcome'      => $outcome,
			'refusal_gate' => $gate,
			'error_code'   => $code,
			'error_detail' => $detail,
			'error_status' => $error_status,
		);
	};

	if ( null !== $status ) {
		if ( 429 === $status ) {
			$gate = in_array( $code, sn_mcp_telemetry_throttle_codes(), true ) ? 'write_throttle' : 'rate_limit';
			return $verdict( 'refused', $gate );
		}
		// v11.8.0: 409 is a lost race (a stale fingerprint, a moved anchor, a
		// reused idempotency key), not malformed input, so it leaves the 4xx
		// band first: filed as schema_error it would hide the contention rate.
		// No refusal_gate: a conflict is not a gate refusal.
		if ( 409 === $status ) {
			return $verdict( 'conflict', null );
		}
		if ( ( $status >= 400 && $status <= 428 ) || ( $status >= 431 && $status <= 499 ) ) {
			return $verdict( 'schema_error', null );
		}
		if ( $status >= 500 ) {
			return $verdict( 'server_error', null );
		}
	}

	if ( in_array( $code, sn_mcp_telemetry_status_less_schema_codes(), true ) ) {
		return $verdict( 'schema_error', null );
	}

	return $verdict( 'server_error', null );
}

/**
 * PURE row builder — every piece of state is a parameter, mirroring
 * inc/mcp/mcp-rw-audit.php's sn_mcp_rw_audit_build_row() split so this is
 * directly unit-testable without a WP bootstrap.
 *
 * @param string      $ts           'Y-m-d H:i:s.vvv' UTC.
 * @param string      $door         'read' | 'rw'.
 * @param string      $actor        'human' | 'app-pw:<8 chars>' today. 'routine:<name>'
 *                                  is RESERVED for a later phase (no code path
 *                                  produces it yet — see sn_mcp_telemetry_actor()).
 * @param string      $tool_name
 * @param string      $args_shape
 * @param string      $args_hash
 * @param string      $outcome      'ok'|'schema_error'|'conflict'|'not_found'|'refused'|'server_error'.
 * @param string|null $refusal_gate
 * @param int         $latency_ms
 * @param int|null    $result_count
 * @param string|null $change_type  Allowlisted sn-apply change.type, or null.
 *                                  Appended last so existing positional callers
 *                                  keep working. @since v11.8.0.
 * @param string|null $error_code   Allowlisted WP_Error code captured by the
 *                                  classifier, or null.
 * @param string|null $dimensions   Sorted comma-joined section list, or null.
 * @param string|null $error_detail DIAGNOSTIC ONLY — the WP_Error's message,
 *                                  bounded to 255 bytes. Never aggregated.
 *                                  Appended last, so existing positional
 *                                  callers keep working. @since v13.48.0.
 * @param int|null    $error_status DIAGNOSTIC ONLY — the WP_Error's status.
 *                                  Never aggregated. @since v13.48.0.
 * @return array<string,mixed>
 */
function sn_mcp_telemetry_build_row( $ts, $door, $actor, $tool_name, $args_shape, $args_hash, $outcome, $refusal_gate, $latency_ms, $result_count, $change_type = null, $error_code = null, $dimensions = null, $error_detail = null, $error_status = null ) {
	return array(
		'ts'           => (string) $ts,
		'layer'        => 'server',
		'door'         => (string) $door,
		'actor'        => (string) $actor,
		'tool_name'    => (string) $tool_name,
		'args_shape'   => (string) $args_shape,
		'args_hash'    => (string) $args_hash,
		'outcome'      => (string) $outcome,
		'refusal_gate' => null === $refusal_gate ? null : (string) $refusal_gate,
		'latency_ms'   => (int) $latency_ms,
		'result_count' => null === $result_count ? null : (int) $result_count,
		'candidate_id' => null, // Reserved; always NULL this session.
		// Persist-choke bound (review LOW): the column is VARCHAR(32); a
		// longer identifier must resolve to NULL here, never silent SQL
		// truncation — the same belt the error_code grammar re-applies.
		'change_type'  => ( null === $change_type || strlen( (string) $change_type ) > 32 ) ? null : (string) $change_type,
		// v13.46.0. Same refuse-rather-than-cut rule as change_type above.
		'dimensions'   => ( null === $dimensions || strlen( (string) $dimensions ) > SN_MCP_TELEMETRY_DIMENSIONS_MAX ) ? null : (string) $dimensions,
		'error_code'   => 'ok' === $outcome ? null : sn_mcp_telemetry_error_code_allowed( $error_code ),
		// v13.48.0, diagnostic-only pair. Same success-forces-NULL rule as
		// error_code: a row that did not fail has nothing to explain, so an
		// internal caller cannot attach prose to a successful call. The 255
		// bound is re-applied here rather than trusted from the extractor,
		// because build_row() is the persist choke point and a future caller
		// may pass a raw string positionally.
		'error_detail' => ( 'ok' === $outcome || ! is_string( $error_detail ) || '' === $error_detail )
			? null
			: substr( $error_detail, 0, SN_MCP_TELEMETRY_ERROR_DETAIL_MAX ),
		'error_status' => 'ok' === $outcome ? null : sn_mcp_telemetry_error_status_allowed( $error_status ),
	);
}
