<?php
/**
 * Signal & Noise Tools: each door's credentials reach their own door only.
 *
 * The Application Password bound to /mcp-rw is a full administrator credential
 * to WordPress. Before this, nothing held it outside the door: it reached the
 * destructive abilities neither door exposes (clear-template-overrides,
 * run-cron-event, merge-tags) and every core route (/wp/v2/posts,
 * /wp/v2/settings, ...). 2026-10-26 MCP doors audit, N5 and N0.
 *
 * On any REST request authenticated by a door's own credential, only that
 * door's own route and the run routes of that door's tools are allowed;
 * everything else is refused before dispatch, 403, and written to the rw audit
 * log. The write door has one, the read door as many as the owner selected
 * (mcp-read-binding.php). A password that left a door (mcp-door-passwords.php) is
 * refused on every REST route until a door selects it again. Credentials that
 * never belonged to a door, and the owner's own cookie-authenticated session,
 * are untouched.
 *
 * Runs at rest_pre_dispatch 9, before the door guards at 10: a bound read
 * credential on a read tool's run route passes here and is still closed by the
 * read kill switch there.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PURE: may a door's bound credential use this route?
 *
 * @param string   $route      The REST route, as WP_REST_Request::get_route() gives it.
 * @param string[] $door_slugs The door's allowlist.
 * @param string   $door_route The door's own route (default: the write door).
 * @return bool
 */
function sn_mcp_rw_credential_scope_allows( $route, array $door_slugs, $door_route = '/signal-noise/v1/mcp-rw' ) {
	$route = strtolower( rtrim( (string) $route, '/' ) );
	if ( $door_route === $route ) {
		return true;
	}
	// Core matches routes case-insensitively, so the slug is read the same way;
	// the allowlist comparison stays exact, as the registry's is.
	if ( 1 !== preg_match( '#^/wp-abilities/v[0-9]+/abilities/(.+)/run$#', $route, $m ) ) {
		return false;
	}
	return in_array( $m[1], $door_slugs, true );
}

/**
 * rest_pre_dispatch, before every door guard (priority 9): refuse a door's
 * bound credential outside its door. Never overrides an earlier answer.
 *
 * @param mixed       $result
 * @param mixed       $server
 * @param object|null $request
 * @return mixed
 */
function sn_mcp_rw_credential_scope( $result, $server = null, $request = null ) {
	if ( null !== $result || ! is_object( $request ) || ! method_exists( $request, 'get_route' ) ) {
		return $result;
	}
	// mcp-capabilities.php, mcp-rw-guard.php and mcp-read-binding.php load before this file.
	$authenticated = sn_mcp_rw_authenticated_app_password_uuid();
	if ( '' === $authenticated ) {
		return $result;
	}
	$route = (string) $request->get_route();
	$bound = sn_mcp_rw_bound_uuid();
	if ( '' !== $bound && hash_equals( $bound, $authenticated ) ) {
		if ( sn_mcp_rw_credential_scope_allows( $route, sn_mcp_rw_allowlist() ) ) {
			return $result;
		}
		$error = new WP_Error(
			'sn_mcp_rw_credential_out_of_scope',
			__( 'The MCP write door\'s Application Password works only on the write door and its tools.', 'signal-and-noise-tools' ),
			array( 'status' => 403 )
		);
	} elseif ( in_array( $authenticated, sn_mcp_door_passwords( 'read' ), true ) ) {
		if ( sn_mcp_rw_credential_scope_allows( $route, sn_mcp_allowlist(), '/signal-noise/v1/mcp' ) ) {
			return $result;
		}
		$error = new WP_Error(
			'sn_mcp_read_credential_out_of_scope',
			__( 'An Application Password selected for the MCP read door works only on the read door and its tools.', 'signal-and-noise-tools' ),
			array( 'status' => 403 )
		);
		$tag = 'read-route:';
	} elseif ( isset( sn_mcp_retired_passwords()[ $authenticated ] ) ) {
		$error = new WP_Error(
			'sn_mcp_retired_credential',
			__( 'This Application Password was taken off its MCP door and no longer works on the REST API. Select it for a door again in S&N Home, Settings › AI, or sign in with another one.', 'signal-and-noise-tools' ),
			array( 'status' => 403 )
		);
		$tag   = 'retired-route:';
		if ( '/signal-noise/v1/mcp' === strtolower( rtrim( $route, '/' ) ) ) {
			sn_mcp_read_note_unselected( $authenticated ); // The door's own check never sees it.
		}
	} else {
		return $result;
	}
	// Only the write door's own password is logged on every refusal. The others
	// are tagged and share SN_MCP_READ_SCOPE_AUDIT_PER_DAY rows a day: these
	// refusals run before the read rate limit, and the rw audit log keeps 1,000
	// rows for 30 days (31 UTC days at most), so they can fill at most 620 and
	// never roll the write door's rows out, nor mail the owner per request.
	if ( isset( $tag ) && ! sn_mcp_read_scope_audit_allowed() ) {
		return $error;
	}
	// Truncated: the route is caller-chosen.
	sn_mcp_rw_audit_record( ( $tag ?? 'route:' ) . substr( $route, 0, 120 ), array(), 'denied', $error );
	return $error;
}

const SN_MCP_READ_SCOPE_AUDIT_PER_DAY = 20;

/**
 * Count one read-scope or retired refusal against today's audit allowance (UTC day).
 *
 * @return bool True while the day has room left.
 */
function sn_mcp_read_scope_audit_allowed() {
	$key = 'sn_mcp_read_scope_audit_' . gmdate( 'Ymd' );
	$n   = (int) get_transient( $key );
	if ( $n >= SN_MCP_READ_SCOPE_AUDIT_PER_DAY ) {
		return false;
	}
	set_transient( $key, $n + 1, 2 * 86400 );
	return true;
}

add_filter( 'rest_pre_dispatch', 'sn_mcp_rw_credential_scope', 9, 3 );
