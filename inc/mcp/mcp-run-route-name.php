<?php
/**
 * Signal & Noise Tools: a run request names one ability, the one in its path.
 *
 * A request to run an ability has the ability's name in its path, and may also
 * carry a `name` parameter. When that says anything else the request is refused
 * here, for every caller. So the credential scope, both switches, both rate
 * limits, the audit row and core all answer for the same ability.
 *
 * Runs at rest_pre_dispatch 8: the credential scope is at 9, the door guards
 * are at 10 and the read door's rate limit is at 11.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * rest_pre_dispatch: refuse a run request that names two abilities. Never
 * overrides an earlier answer.
 *
 * The route is matched after this filter, so the path is not a parameter yet:
 * get_param() answers here with what the request itself carries, in core's own
 * order, and with null when it carries no name.
 *
 * @param mixed       $result
 * @param mixed       $server
 * @param object|null $request
 * @return mixed
 */
function sn_mcp_run_route_one_name( $result, $server = null, $request = null ) {
	if ( null !== $result || ! is_object( $request ) || 1 !== preg_match( '#^/wp-abilities/v[0-9]+/abilities/(.+)/run$#i', (string) $request->get_route(), $m ) ) {
		return $result;
	}
	$name = $request->get_param( 'name' );
	if ( null === $name || $m[1] === $name ) {
		return $result;
	}
	sn_door_refusals_record( 'direct', 'run_route_two_names' );
	// As a response, which core's batch route takes too.
	return rest_convert_error_to_response( new WP_Error(
		'sn_run_route_two_names',
		__( 'This request names a different ability than its path does. Send it to the path of the ability you want, without a name parameter.', 'signal-and-noise-tools' ),
		array( 'status' => 400 )
	) );
}

add_filter( 'rest_pre_dispatch', 'sn_mcp_run_route_one_name', 8, 3 );
