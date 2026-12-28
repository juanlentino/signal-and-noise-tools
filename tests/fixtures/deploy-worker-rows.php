<?php
/**
 * The worker rows of get-deploy-status as inc/deploy-workers.php builds them,
 * as JSON: one row for each reason a version can be missing or unmatched, and
 * the row's label is that reason. Read by tests/desktop-status-resilience.cjs.
 *
 * Run: php tests/fixtures/deploy-worker-rows.php
 */
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {}
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function add_action() {}
function add_filter() {}
function get_option( $k, $d = false ) { return $d; }
function get_transient( $k ) { return false; }
function set_transient() { return true; }
function set_site_transient() { return true; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_http_validate_url( $u ) { return $u; }
function wp_remote_retrieve_response_code( $r ) { return $r[0]; }
function wp_remote_retrieve_body( $r ) { return $r[1]; }

// What each worker's address answers, by the reason it leads to.
$GLOBALS['answers'] = array(
	'network'       => new WP_Error(),
	'http-403'      => array( 403, '' ),
	'bad-response'  => array( 200, 'not JSON' ),
	'wrong-worker'  => array( 200, '{"worker":"another","version":"1.0.0"}' ),
	'no-version'    => array( 200, '{}' ),
	'no GitHub tag' => array( 200, '{"version":"1.0.0"}' ),
);
function wp_remote_get( $url ) { return $GLOBALS['answers'][ rawurldecode( basename( $url ) ) ] ?? new WP_Error(); }
// Every worker has a known newest tag but the one whose tag is not known.
function get_site_transient( $k ) { return str_contains( $k, 'noGitHubtag' ) ? false : '1.0.0'; }
function apply_filters( $hook, $value ) {
	if ( 'snt_deploy_workers_registry' !== $hook ) { return $value; }
	$out = array(
		'no-endpoint' => array( 'label' => 'no-endpoint', 'repo' => 'o/r', 'probe_url' => '' ),
		'blocked'     => array( 'label' => 'blocked', 'repo' => 'o/r', 'probe_url' => 'http://example.test/' ),
	);
	foreach ( array_keys( $GLOBALS['answers'] ) as $id ) {
		$out[ $id ] = array( 'label' => $id, 'repo' => 'o/r', 'probe_url' => 'https://example.test/' . rawurlencode( $id ), 'worker_id' => 'one' );
	}
	return $out + array( 'warming' => array( 'label' => 'warming', 'repo' => 'o/r', 'probe_url' => 'https://example.test/' ) );
}

require __DIR__ . '/../../inc/deploy-workers.php';

// One probe fewer than there are workers: the last one is not read yet.
echo json_encode( snt_deploy_workers_status( array( 'probe_budget' => count( snt_deploy_workers_registry() ) - 1 ) ) );
