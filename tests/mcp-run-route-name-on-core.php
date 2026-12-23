<?php
/**
 * A run request names one ability: the one in its path. On core's REAL
 * WP_REST_Request, so the parameter order is core's own and never a stub's.
 *
 * The property, for every place a request can carry a `name`: either the
 * request is refused before dispatch, or the `name` core reads once the route
 * has matched is the ability in the path.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/mcp-run-route-name-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'WPINC' ) ) { define( 'WPINC', 'wp-includes' ); }

require __DIR__ . '/lib/wp-html-api.php';
snt_test_require_core( dirname( snt_test_html_api_dir() ), array( 'class-wp-error.php', 'plugin.php', 'rest-api.php', 'class-wp-http-response.php', 'rest-api/class-wp-rest-response.php', 'rest-api/class-wp-rest-request.php' ) );

function is_wp_error( $t ) { return $t instanceof WP_Error; }
function absint( $n ) { return abs( (int) $n ); }
function wp_is_json_media_type( $t ) { return 1 === preg_match( '#^application/(.+\+)?json\b#i', (string) $t ); } // core keeps it in load.php
function sn_door_refusals_record( $door, $rule ) { $GLOBALS['__counted'][] = "$door|$rule"; return true; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

require __DIR__ . '/../inc/mcp/mcp-run-route-name.php';

$GLOBALS['__counted'] = array();
const PATH_ABILITY  = 'signal-noise/list-cron-events';
const OTHER_ABILITY = 'signal-noise/sn-apply';

/** One request, as WP_REST_Server builds it before dispatch: method, route, query, body. */
function run_request( $method, array $put, $route = '/wp-abilities/v1/abilities/' . PATH_ABILITY . '/run' ) {
	$r = new WP_REST_Request( $method, $route );
	$r->set_query_params( $put['query'] ?? array() );
	if ( 'POST' === $method ) { $r->set_body_params( $put['form'] ?? array() ); } // PHP parses a form body for POST only.
	if ( isset( $put['json'] ) ) { $r->set_header( 'content-type', 'application/json' ); $r->set_body( json_encode( $put['json'] ) ); }
	if ( isset( $put['form'] ) && 'POST' !== $method ) { $r->set_header( 'content-type', 'application/x-www-form-urlencoded' ); $r->set_body( http_build_query( $put['form'] ) ); }
	return $r;
}
/** Refused as core's dispatch() and its batch route both take it: a response carrying the error. */
function refused( $answer ) { return $answer instanceof WP_REST_Response && 400 === $answer->get_status() && 'sn_run_route_two_names' === ( $answer->get_data()['code'] ?? '' ); }
/** What core's run controller reads after the route has matched. */
function name_core_reads( WP_REST_Request $r ) { $r->set_url_params( array( 'name' => PATH_ABILITY ) ); return $r['name']; }

echo "Another ability's name, wherever it rides, is refused\n";
$other = array( 'name' => OTHER_ABILITY );
foreach ( array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ) as $method ) {
	foreach ( array( 'query', 'json', 'form' ) as $place ) {
		$r      = run_request( $method, array( $place => $other ) );
		$answer = sn_mcp_run_route_one_name( null, null, $r );
		$reads  = name_core_reads( $r );
		if ( PATH_ABILITY === $reads ) { // GET with a form body: core never reads it.
			ok( null === $answer, "$method, $place: core does not read it, so the request is left alone" );
			continue;
		}
		ok( refused( $answer ), "$method, $place: refused, 400" );
	}
}
foreach ( array( 'an array' => array( OTHER_ABILITY ), 'an empty string' => '', 'false' => false, 'another letter case' => strtoupper( PATH_ABILITY ) ) as $what => $name ) {
	ok( refused( sn_mcp_run_route_one_name( null, null, run_request( 'POST', array( 'json' => array( 'name' => $name ) ) ) ) ), "$what as the name is refused" );
}
ok( refused( sn_mcp_run_route_one_name( null, null, run_request( 'POST', array( 'query' => $other ), '/WP-Abilities/V1/Abilities/' . PATH_ABILITY . '/Run' ) ) ), 'a differently cased route is the same route' );
ok( count( $GLOBALS['__counted'] ) > 10 && array( 'direct|run_route_two_names' ) === array_values( array_unique( $GLOBALS['__counted'] ) ), 'each refusal is counted, under one rule' );

echo "\nEvery ordinary run request is left alone\n";
$GLOBALS['__counted'] = array();
foreach ( array(
	'no name, JSON input'       => array( 'POST', array( 'json' => array( 'input' => array( 'name' => 'x' ) ) ) ),
	'no name, query input'      => array( 'DELETE', array( 'query' => array( 'input' => array( 'name' => 'x' ) ) ) ),
	'no name, no body'          => array( 'GET', array() ),
	'a null name'               => array( 'POST', array( 'json' => array( 'name' => null ) ) ),
	"the path's own name again" => array( 'POST', array( 'json' => array( 'name' => PATH_ABILITY ) ) ),
) as $what => $c ) {
	$r = run_request( $c[0], $c[1] );
	ok( null === sn_mcp_run_route_one_name( null, null, $r ) && PATH_ABILITY === name_core_reads( $r ), "$what passes, and core reads the ability in the path" );
}
foreach ( array( '/wp/v2/posts', '/wp-abilities/v1/abilities', '/wp-abilities/v1/abilities/' . PATH_ABILITY, '/signal-noise/v1/mcp-rw' ) as $route ) {
	ok( null === sn_mcp_run_route_one_name( null, null, run_request( 'POST', array( 'query' => $other ), $route ) ), "$route is not a run route: its name parameter is its own" );
}
$prior = new WP_Error( 'earlier', 'x' );
ok( $prior === sn_mcp_run_route_one_name( $prior, null, run_request( 'POST', array( 'json' => $other ) ) ), 'an earlier answer is never overridden' );
ok( array() === $GLOBALS['__counted'], 'and none of those is counted' );

echo "\nWiring\n";
ok( 8 === has_filter( 'rest_pre_dispatch', 'sn_mcp_run_route_one_name' ), 'on rest_pre_dispatch at 8: before the credential scope (9), the door guards (10) and the read limit (11)' );
$boot = (string) file_get_contents( __DIR__ . '/../signal-and-noise-tools.php' );
ok( false !== strpos( $boot, "inc/mcp/mcp-run-route-name.php'" ), 'the plugin loads it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
