<?php
/**
 * Signal & Noise — the Worker→origin bridge (R3 §3D, Increment 1 bridge half).
 *
 * ONE route, POST /signal-noise/v1/bridge, that lets the remote analytics Worker
 * call exactly the slugs on sn_mcp_remote_slugs() and nothing else.
 *
 * THE REGISTRATION GATE IS THE DESIGN. The route is registered only when the
 * remote kill switch is on, SN_BRIDGE_TOKEN is defined AND the request carries
 * it. Every other request therefore meets a route that does not exist, and core
 * answers it, rather than a handler that decides to refuse. An unregistered
 * route cannot be reached by a handler bug, a filter ordering mistake, or a
 * future refactor.
 *
 * It also refuses to leak: an earlier draft answered 503 when the secret was
 * missing, to separate misconfiguration from a client error. A 503 tells an
 * unauthenticated caller the route exists and the site means to serve it, which
 * is exactly the reconnaissance a 404 denies. Diagnosis lives in the admin
 * status panel, which is authenticated.
 *
 * THE SECRET IS A CONSTANT, NOT AN OPTION, and that is stronger rather than more
 * awkward: an option is readable by anything that reaches the database — an
 * admin-level compromise, a plugin vulnerability, a leaked SQL dump — while
 * wp-config.php is readable by no web request. Same reasoning as
 * SN_MCP_READ_DISABLED and SN_MCP_REMOTE_DISABLED. 15.2.0 let the keyring fill
 * an empty constant from an option or the site secret, against this rule;
 * 2026-10-26 took that back. Do not
 * re-add a filter or a fallback here: a database read must not open the bridge.
 *
 * Prior art for verifying an INBOUND Worker credential is
 * inc/analytics-refresh-rest.php, which compares SN_SRV_TOKEN with hash_equals().
 * (SN_MR_READ_TOKEN in inc/machine-readers-api.php is OUTBOUND — WP calling a
 * Worker — and is not the pattern here.)
 *
 * @package SignalNoiseTools
 * @since 10.101.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The bridge secret, or '' when it is not usable.
 *
 * Absent and empty are deliberately the same answer: a constant defined as ''
 * must never authenticate anybody.
 *
 * @return string
 */
function sn_bridge_secret() {
	// The constant, or nothing. No filter: see the file docblock.
	return ( defined( 'SN_BRIDGE_TOKEN' ) && '' !== (string) SN_BRIDGE_TOKEN )
		? (string) SN_BRIDGE_TOKEN
		: '';
}

/**
 * Does the Authorization header carry the configured secret?
 *
 * hash_equals() rather than === so the comparison does not leak the secret's
 * prefix through timing. Mirrors inc/analytics-refresh-rest.php.
 *
 * An empty $secret refuses everything. That case cannot reach here through
 * sn_bridge_register_routes() — the route would not exist — but the function is
 * public and must not become an authenticator for a misconfigured site if it is
 * ever called from somewhere else.
 *
 * @param string|null $header The raw Authorization header.
 * @param string      $secret The configured secret.
 * @return bool
 */
function sn_bridge_bearer_matches( $header, $secret ) {
	$secret = (string) $secret;
	if ( '' === $secret ) {
		return false;
	}
	$header = (string) $header;
	if ( 0 !== strncmp( $header, 'Bearer ', 7 ) ) {
		return false;
	}
	return hash_equals( $secret, substr( $header, 7 ) );
}

/**
 * The in-flight verification flag.
 *
 * A module-scoped static rather than a global so nothing outside this file can
 * set it. The capability filter consults ONLY this — never the request — so a
 * request that did not pass verification cannot be granted anything even if the
 * filter is somehow still attached.
 *
 * @param bool $value
 * @return void
 */
function sn_bridge_set_verified( $value ) {
	sn_bridge_verified_state( (bool) $value );
}

/**
 * @return bool
 */
function sn_bridge_is_verified() {
	return sn_bridge_verified_state( null );
}

/**
 * Single owner of the flag's storage.
 *
 * @param bool|null $set Null reads; a bool writes.
 * @return bool
 */
function sn_bridge_verified_state( $set = null ) {
	static $verified = false;
	if ( null !== $set ) {
		$verified = (bool) $set;
	}
	return $verified;
}

/**
 * Grant the remote capability, and ONLY while a verified request is in flight.
 *
 * Attached to `user_has_cap` for the duration of one dispatch and removed in a
 * `finally`. Grants exactly one capability — never a role, never
 * manage_options, and never anything derived from the request.
 *
 * @param array $allcaps
 * @return array
 */
function sn_bridge_grant_capability( $allcaps ) {
	if ( ! sn_bridge_is_verified() ) {
		return $allcaps;
	}
	$allcaps = is_array( $allcaps ) ? $allcaps : array();
	$cap     = defined( 'SN_MCP_REMOTE_CAPABILITY' ) ? SN_MCP_REMOTE_CAPABILITY : 'sn_read_remote_analytics';
	$allcaps[ $cap ] = true;
	return $allcaps;
}

/**
 * The refusal an UNAUTHENTICATED caller sees — byte-identical to the one
 * WordPress itself returns for a route that was never registered.
 *
 * WHY IT IS COPIED FROM CORE RATHER THAN NAMED OURSELVES. The registration gate
 * means "switch off" and "secret absent" are a route that does not exist, and
 * core answers that with `rest_no_route` / 404. If our own pre-auth refusal
 * carries a DIFFERENT code or message, an anonymous prober still separates the
 * two — the status matches but the body does not, and a REST client reads the
 * body. Answering 404 instead of 401 (v11.0.0) closed the status half of that
 * oracle and left the body half open. This closes it.
 *
 * The literal is core's own, built once by sn_rest_no_route_error() in
 * inc/rest-no-route.php (which also explains why it uses the `default` text
 * domain). The bridge returns that shared error rather than a copy, so the two
 * bodies cannot drift.
 *
 * A caller who ALREADY HOLDS the secret is answered with sn_bridge_not_found
 * instead. That distinction is deliberate: they are authenticated, so telling
 * them the slug was unknown leaks nothing, and the Worker gets a code it can log.
 *
 * @return WP_Error
 */
function sn_bridge_absent_route_error() {
	return sn_rest_no_route_error();
}

/**
 * Should the bridge route exist at all on this request?
 *
 * BOTH gates, and neither alone. The kill switch is checked through the remote
 * guard so there is one definition of "the remote door is open".
 *
 * @return bool
 */
function sn_bridge_should_register() {
	if ( ! function_exists( 'sn_mcp_remote_kill_switch_engaged' ) ) {
		return false;
	}
	if ( sn_mcp_remote_kill_switch_engaged() ) {
		return false;
	}
	return '' !== sn_bridge_secret();
}

/**
 * Does the HTTP request being served carry the key?
 *
 * Asked before there is a request object, so the header is read through the
 * server: the same get_headers() that fills the request the handler checks.
 *
 * @param object|null $server The REST server.
 * @return bool
 */
function sn_bridge_request_has_key( $server ) {
	if ( ! is_object( $server ) || ! method_exists( $server, 'get_headers' ) ) {
		return false;
	}
	$headers = $server->get_headers( wp_unslash( $_SERVER ) );
	return sn_bridge_bearer_matches( $headers['AUTHORIZATION'] ?? '', sn_bridge_secret() );
}

/**
 * Register the route for a request that carries the key, or do nothing at all.
 *
 * Without the key the path is one that was never registered, and core gives its
 * own answer to it: whatever the method, the letter case or the body, and in
 * status, headers and text alike.
 *
 * @param object|null $server The REST server, as rest_api_init passes it.
 * @return void
 */
function sn_bridge_register_routes( $server = null ) {
	if ( ! sn_bridge_should_register() || ! sn_bridge_request_has_key( $server ) ) {
		return;
	}
	if ( ! function_exists( 'register_rest_route' ) ) {
		return;
	}
	register_rest_route(
		'signal-noise/v1',
		'/bridge',
		array(
			'methods'             => 'POST',
			// Absent from GET /wp-json/signal-noise/v1.
			'show_in_index'       => false,
			// Authentication happens in the handler, in ONE ordered place, so
			// there is never a state where a partially-authenticated request is
			// already inside the abilities layer.
			'permission_callback' => '__return_true',
			'callback'            => 'sn_bridge_handle_request',
		)
	);
}

const SN_BRIDGE_ROUTE = '/signal-noise/v1/bridge';

/**
 * rest_post_dispatch: count a call that came without the key, so a mistyped key
 * on the Worker's side shows on the owner's status card. The answer is made by
 * then and passes through untouched. The path is matched the way core matches one.
 *
 * @param mixed       $response
 * @param mixed       $server
 * @param object|null $request
 * @return mixed
 */
function sn_bridge_count_refused_key( $response, $server = null, $request = null ) {
	if ( is_object( $request ) && 'POST' === $request->get_method()
		&& preg_match( '@^' . SN_BRIDGE_ROUTE . '$@i', (string) $request->get_route() )
		&& sn_bridge_should_register()
		&& ! sn_bridge_bearer_matches( $request->get_header( 'authorization' ), sn_bridge_secret() ) ) {
		$body = (array) $request->get_json_params();
		sn_bridge_report( 'refused_auth', is_string( $body['slug'] ?? null ) ? $body['slug'] : '' );
	}
	return $response;
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'rest_api_init', 'sn_bridge_register_routes' );
	add_filter( 'rest_post_dispatch', 'sn_bridge_count_refused_key', 10, 3 );
}

/**
 * Report an outcome to the observability module, if one is installed.
 *
 * OBSERVATIONAL, AND SUBORDINATE TO THE DOOR. The function_exists() guard is
 * the whole contract: the bridge behaves byte-identically with no recorder
 * present, which tests/mcp-bridge-route.php pins by running its entire suite
 * without one. A broken log must not be able to shut the door, and must not be
 * able to open it either.
 *
 * @param string $outcome One of SN_MCP_REMOTE_OUTCOMES.
 * @param string $slug    The requested slug, or ''.
 * @return void
 */
function sn_bridge_report( $outcome, $slug = '' ) {
	if ( function_exists( 'sn_mcp_remote_record' ) ) {
		sn_mcp_remote_record( $outcome, $slug );
	}
}

/**
 * Handle one bridge call.
 *
 * VERIFICATION ORDER, each step failing closed:
 *
 *   0. both gates still open      -> else 404 (rest_no_route)
 *   1. Bearer matches             -> else 404 (rest_no_route)
 *   2. slug is on the remote list -> else 404 sn_bridge_not_found (never 403)
 *   3. the ability resolves       -> else 404 sn_bridge_not_found
 *
 * STEPS 0 AND 1 ARE DEFENSE IN DEPTH, not the primary control. The registration
 * gate already read the key from this request, and the handler reads it again.
 * It also guaranteed both gates were open when `rest_api_init` ran, so step 0 can
 * only differ from it inside the window between registration and dispatch on a
 * SINGLE request — an owner unchecking the toggle mid-flight. That is not a
 * durable bypass and was never one; re-checking simply means the last word on
 * "is the door open" is read as late as possible rather than as early. It shares
 * a predicate with registration on purpose: two answers to that question is how
 * they drift apart.
 *
 * STEP 2 ANSWERS 404, NOT 403, ON PURPOSE. A 403 confirms the slug exists and
 * turns this endpoint into an enumeration oracle for the remote allowlist.
 * sn_mcp_call_tool() already answers unknown tools with -32602 rather than a
 * permission error; this is the REST-shaped equivalent.
 *
 * There is no separate scope check: THE REMOTE SLUG LIST IS THE SCOPE. With one
 * secret and one list, a per-secret scope field would encode the same fact twice
 * and could drift out of step with it.
 *
 * @param object $request The REST request.
 * @return array|WP_Error
 */
function sn_bridge_handle_request( $request ) {
	// Read the slug up front FOR REPORTING ONLY. No refusal below branches on
	// it before authentication — doing so would rebuild the enumeration oracle
	// the ordering exists to deny. It is recorded, not acted on.
	$body = ( is_object( $request ) && method_exists( $request, 'get_json_params' ) )
		? (array) $request->get_json_params()
		: array();
	$slug = isset( $body['slug'] ) ? (string) $body['slug'] : '';
	$args = ( isset( $body['args'] ) && is_array( $body['args'] ) ) ? $body['args'] : array();

	// STEP 0 — the gates, read again as late as possible. Same predicate as
	// registration, so there is one definition of "the door is open".
	if ( ! sn_bridge_should_register() ) {
		sn_bridge_report( 'refused_shut', $slug );
		return sn_bridge_absent_route_error();
	}

	$header = is_object( $request ) && method_exists( $request, 'get_header' )
		? $request->get_header( 'authorization' )
		: null;

	// A BAD BEARER ANSWERS EXACTLY WHAT AN UNREGISTERED ROUTE ANSWERS, AND THAT
	// IS THE POINT. An earlier version answered 401 here, which told an
	// unauthenticated caller the route exists and the site means to serve it —
	// exactly the leak this design folded the old 503 into registration to
	// prevent. v11.0.0 changed it to 404, which closed the STATUS half of the
	// oracle and left the BODY half open: `sn_bridge_not_found` / "Not found."
	// still read differently from core's `rest_no_route`, and a REST client
	// reads the body. sn_bridge_absent_route_error() is core's, verbatim.
	//
	// So an anonymous probe cannot distinguish: switch off, secret absent, wrong
	// secret, or a plugin that was never installed. A caller who ALREADY HOLDS
	// the secret still learns 400-vs-404 and a distinct code, which is
	// deliberate — they are authenticated, so it leaks nothing.
	if ( ! sn_bridge_bearer_matches( $header, sn_bridge_secret() ) ) {
		sn_bridge_report( 'refused_auth', $slug );
		return sn_bridge_absent_route_error();
	}

	if ( '' === $slug ) {
		sn_bridge_report( 'refused_request', '' );
		return new WP_Error(
			'sn_bridge_bad_request',
			__( 'Missing slug.', 'signal-and-noise-tools' ),
			array( 'status' => 400 )
		);
	}

	if ( ! function_exists( 'sn_mcp_remote_slugs' ) || ! in_array( $slug, sn_mcp_remote_slugs(), true ) ) {
		sn_bridge_report( 'refused_slug', $slug );
		return new WP_Error(
			'sn_bridge_not_found',
			__( 'Not found.', 'signal-and-noise-tools' ),
			array( 'status' => 404 )
		);
	}

	$ability = function_exists( 'wp_get_ability' ) ? wp_get_ability( $slug ) : null;
	if ( ! $ability ) {
		sn_bridge_report( 'refused_slug', $slug );
		return new WP_Error(
			'sn_bridge_not_found',
			__( 'Not found.', 'signal-and-noise-tools' ),
			array( 'status' => 404 )
		);
	}

	// Grant, dispatch, and ALWAYS put it back. The finally is the reason this is
	// safe: an ability that throws must not leave the capability attached.
	sn_bridge_set_verified( true );
	add_filter( 'user_has_cap', 'sn_bridge_grant_capability', 10, 1 );
	// The call log files this dispatch under the remote door, never as the
	// plugin's own polling (abilities-lifecycle-guard.php, 2026-10-12).
	$door = function_exists( 'sn_ability_guard_door' );
	if ( $door ) {
		sn_ability_guard_door( 'remote' );
	}
	try {
		$out = $ability->execute( $args );
	} finally {
		remove_filter( 'user_has_cap', 'sn_bridge_grant_capability', 10 );
		sn_bridge_set_verified( false );
		if ( $door ) {
			sn_ability_guard_door( '' );
		}
	}

	// A WP_Error from execute() (schema, permission) is not a use: recording it
	// as dispatched advanced last_used and the daily count for a call that
	// did nothing (#1213).
	sn_bridge_report( is_wp_error( $out ) ? 'refused_request' : 'dispatched', $slug );

	// #1238: core's ability_invalid_input carries no status, so the REST layer
	// defaults it to 500 and the remote worker reads a rejected argument value
	// as an origin outage. A refused input is the caller's 400. An error that
	// already names its status keeps it.
	if ( is_wp_error( $out ) && 'ability_invalid_input' === $out->get_error_code() ) {
		$data = is_array( $out->data ?? null ) ? $out->data : array();
		if ( ! isset( $data['status'] ) ) {
			$data['status'] = 400;
			$out->data      = $data;
		}
	}

	return is_wp_error( $out ) ? $out : array( 'ok' => true, 'data' => $out );
}
