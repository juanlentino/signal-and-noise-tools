<?php
/**
 * Standalone tests — Deploy Status Cloudflare workers (inc/deploy-workers.php).
 *
 * Pins:
 *   - registry contents (five worker ids / labels)
 *   - unprobeable honesty (probe_url null → live "unprobeable", state unknown)
 *   - behind-state computation (live < latest)
 *   - cache behavior (second live probe does not re-HTTP)
 *   - wrong-worker identity refusal
 *
 * Run: php tests/deploy-workers.php
 *
 * @package SignalNoiseTools
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'SNT_VERSION' ) ) {
	define( 'SNT_VERSION', '11.11.0-test' );
}

$pass = 0;
$fail = 0;

$GLOBALS['__dw_transients']      = array();
$GLOBALS['__dw_site_transients'] = array();
$GLOBALS['__dw_http']            = array(); // queue of responses
$GLOBALS['__dw_get_calls']       = array();
$GLOBALS['__dw_filters']         = array();
$GLOBALS['__dw_options']         = array(); // durable last-good store (v11.11.2)
$GLOBALS['__dw_scheduled']       = array(); // one-off warm events (v11.11.5)

// The mock records the RECURRENCE, not merely "something is scheduled". A
// single event and a recurring one are both truthy to wp_next_scheduled(), and
// the difference is the entire bug: a one-off warm fires once and stops, and
// the live-probe cache expires cold again ten minutes later.
$GLOBALS['__dw_schedules'] = array(); // hook => false (single) | 'sn_five_minutes'
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook ) { return isset( $GLOBALS['__dw_scheduled'][ $hook ] ) ? $GLOBALS['__dw_scheduled'][ $hook ] : false; }
	function wp_schedule_single_event( $ts, $hook ) {
		$GLOBALS['__dw_scheduled'][ $hook ] = $ts;
		$GLOBALS['__dw_schedules'][ $hook ] = false;
		return true;
	}
	function wp_schedule_event( $ts, $recurrence, $hook ) {
		$GLOBALS['__dw_scheduled'][ $hook ] = $ts;
		$GLOBALS['__dw_schedules'][ $hook ] = $recurrence;
		return true;
	}
	function wp_get_scheduled_event( $hook ) {
		if ( ! isset( $GLOBALS['__dw_scheduled'][ $hook ] ) ) { return false; }
		return (object) array(
			'hook'      => $hook,
			'timestamp' => $GLOBALS['__dw_scheduled'][ $hook ],
			'schedule'  => $GLOBALS['__dw_schedules'][ $hook ] ?? false,
		);
	}
	function wp_clear_scheduled_hook( $hook ) {
		unset( $GLOBALS['__dw_scheduled'][ $hook ], $GLOBALS['__dw_schedules'][ $hook ] );
		return 1;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $key, $default = false ) {
		return array_key_exists( $key, $GLOBALS['__dw_options'] ) ? $GLOBALS['__dw_options'][ $key ] : $default;
	}
	function update_option( $key, $value, $autoload = null ) {
		$GLOBALS['__dw_options'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
	function add_filter() {}
	function __( $t, $d = '' ) { return $t; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		if ( isset( $GLOBALS['__dw_filters'][ $tag ] ) && is_callable( $GLOBALS['__dw_filters'][ $tag ] ) ) {
			return call_user_func( $GLOBALS['__dw_filters'][ $tag ], $value );
		}
		return $value;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.test' . $path;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
	}
}
if ( ! function_exists( 'wp_http_validate_url' ) ) {
	function wp_http_validate_url( $u ) {
		if ( ! is_string( $u ) || '' === $u ) {
			return false;
		}
		$p = parse_url( $u );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return false;
		}
		return in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ? $u : false;
	}
}
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $s ) {
		return rtrim( (string) $s, '/\\' );
	}
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $k ) {
		return array_key_exists( $k, $GLOBALS['__dw_transients'] )
			? $GLOBALS['__dw_transients'][ $k ]
			: false;
	}
}
if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( $k, $v, $ttl = 0 ) {
		$GLOBALS['__dw_transients'][ $k ] = $v;
		return true;
	}
}
if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( $k ) {
		unset( $GLOBALS['__dw_transients'][ $k ] );
		return true;
	}
}
if ( ! function_exists( 'get_site_transient' ) ) {
	function get_site_transient( $k ) {
		return array_key_exists( $k, $GLOBALS['__dw_site_transients'] )
			? $GLOBALS['__dw_site_transients'][ $k ]
			: false;
	}
}
if ( ! function_exists( 'set_site_transient' ) ) {
	function set_site_transient( $k, $v, $ttl = 0 ) {
		$GLOBALS['__dw_site_transients'][ $k ] = $v;
		return true;
	}
}
if ( ! function_exists( 'delete_site_transient' ) ) {
	function delete_site_transient( $k ) {
		unset( $GLOBALS['__dw_site_transients'][ $k ] );
		return true;
	}
}
if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['__dw_get_calls'][] = array( 'url' => $url, 'args' => $args );
		if ( empty( $GLOBALS['__dw_http'] ) ) {
			return array( 'response' => array( 'code' => 0 ), 'body' => '' );
		}
		return array_shift( $GLOBALS['__dw_http'] );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $resp ) {
		return is_array( $resp ) && isset( $resp['response']['code'] ) ? (int) $resp['response']['code'] : 0;
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $resp ) {
		return is_array( $resp ) && isset( $resp['body'] ) ? (string) $resp['body'] : '';
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $t ) {
		return is_object( $t ) && is_a( $t, 'WP_Error' );
	}
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $c = '', $m = '' ) {
			$this->code    = $c;
			$this->message = $m;
		}
	}
}

// Fixed endpoints for the default registry (no analytics/provenance helpers loaded).
require_once __DIR__ . '/../inc/deploy-workers.php';
require_once __DIR__ . '/../inc/deploy-workers-seen.php';
require_once __DIR__ . '/../inc/mcp/mcp-remote-contract.php'; // phase 2: SN_REMOTE_CONTRACT_VERSION for the probe comparison

function dw_assert( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "  PASS: $msg\n";
	} else {
		++$fail;
		echo "  FAIL: $msg\n";
	}
}

function dw_http_json( $code, $body ) {
	return array(
		'response' => array( 'code' => $code ),
		'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
	);
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $d ) {
		return json_encode( $d );
	}
}

function dw_reset() {
	$GLOBALS['__dw_transients']      = array();
	$GLOBALS['__dw_site_transients'] = array();
	$GLOBALS['__dw_http']            = array();
	$GLOBALS['__dw_get_calls']       = array();
	$GLOBALS['__dw_filters']         = array();
	$GLOBALS['__dw_options']         = array();
}

// ─── A: registry contents ────────────────────────────────────────────
echo "Group A: registry contents (five workers)\n";
$reg  = snt_deploy_workers_registry();
$ids  = array_keys( $reg );
$want = array( 'sn-analytics', 'sn-provenance', 'sn-login-guard', 'sn-remote-mcp', 'sn-rights-signals' );
dw_assert( $ids === $want, 'registry keys are the five worker ids in order' );
dw_assert( 'Analytics' === ( $reg['sn-analytics']['label'] ?? '' ), 'analytics label' );
dw_assert( 'juanlentino/signal-and-noise-analytics-worker' === ( $reg['sn-analytics']['repo'] ?? '' ), 'analytics repo' );
dw_assert( 'https://juanlentino.com/_sn/version' === ( $reg['sn-analytics']['probe_url'] ?? '' ), 'analytics probe /_sn/version' );
dw_assert( 'version' === ( $reg['sn-analytics']['version_path'] ?? '' ), 'analytics version_path' );
dw_assert( 'source_commit' === ( $reg['sn-analytics']['commit_path'] ?? '' ), 'analytics commit_path' );
dw_assert( 'https://juanlentino.com/_sn/login-guard/status' === ( $reg['sn-login-guard']['probe_url'] ?? '' ), 'login-guard probe /_sn/login-guard/status' );
dw_assert( 'https://juanlentino.com/_sn/remote-mcp/status' === ( $reg['sn-remote-mcp']['probe_url'] ?? '' ), 'remote-mcp probe /_sn/remote-mcp/status' );
dw_assert( 'https://juanlentino.com/_sn/rights-signals/version' === ( $reg['sn-rights-signals']['probe_url'] ?? '' ), 'rights-signals probe /_sn/rights-signals/version' );
// Provenance: no SN_PROV_WORKER_URL in this harness → empty probe_url (not null).
dw_assert( '' === ( $reg['sn-provenance']['probe_url'] ?? 'MISSING' ), 'provenance probe empty when worker URL unset (not unprobeable)' );

// ─── B: unprobeable honesty ──────────────────────────────────────────
echo "\nGroup B: unprobeable honesty\n";
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'ghost' => array(
			'label'        => 'Ghost',
			'repo'         => 'juanlentino/ghost-worker',
			'probe_url'    => null, // NO version route
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'ghost',
		),
	);
};
// Seed a latest tag so the only reason for unknown is unprobeable live.
$GLOBALS['__dw_site_transients']['snt_dw_tag_ghost'] = '1.0.0';
$row = snt_deploy_worker_status_for( 'ghost', array( 'allow_probe' => true ) );
dw_assert( 'unprobeable' === ( $row['live'] ?? '' ), 'null probe_url → live "unprobeable"' );
dw_assert( 'unknown' === ( $row['state'] ?? '' ), 'unprobeable → state unknown (never ok)' );
dw_assert( 0 === count( $GLOBALS['__dw_get_calls'] ), 'unprobeable never issues HTTP' );
// Row still present in the full status list.
$list = snt_deploy_workers_status( array( 'probe_budget' => 5 ) );
dw_assert( 1 === count( $list ) && 'ghost' === ( $list[0]['id'] ?? '' ), 'unprobeable worker still appears as a row' );

// ─── C: behind-state computation ─────────────────────────────────────
echo "\nGroup C: behind-state computation\n";
dw_assert( 'behind' === snt_deploy_worker_state( '1.0.0', '1.2.0' ), 'live < latest → behind' );
dw_assert( 'ok' === snt_deploy_worker_state( '1.2.0', '1.2.0' ), 'live == latest → ok' );
dw_assert( 'ok' === snt_deploy_worker_state( '1.3.0', '1.2.0' ), 'live > latest → ok (ahead is not behind)' );
dw_assert( 'unknown' === snt_deploy_worker_state( '', '1.2.0' ), 'empty live → unknown' );
dw_assert( 'unknown' === snt_deploy_worker_state( 'unprobeable', '1.2.0' ), 'unprobeable live → unknown' );
dw_assert( 'unknown' === snt_deploy_worker_state( '1.0.0', '' ), 'empty latest → unknown' );

dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'sn-analytics' => array(
			'label'        => 'Analytics',
			'repo'         => 'juanlentino/signal-and-noise-analytics-worker',
			'probe_url'    => 'https://juanlentino.com/_sn/version',
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'sn-analytics',
		),
	);
};
// Live 1.0.0, latest tag 1.2.0 → behind.
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'        => 'sn-analytics',
	'version'       => '1.0.0',
	'source_commit' => 'abc123',
) );
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	array( 'name' => 'v1.2.0' ),
	array( 'name' => 'v1.1.0' ),
) );
$row = snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( '1.0.0' === ( $row['live'] ?? '' ), 'behind fixture: live from probe' );
dw_assert( '1.2.0' === ( $row['latest'] ?? '' ), 'behind fixture: latest from tags (not releases)' );
dw_assert( 'behind' === ( $row['state'] ?? '' ), 'behind fixture: state behind' );
dw_assert( 'abc123' === ( $row['source_commit'] ?? '' ), 'behind fixture: source_commit path' );

// ─── C2: a live version ahead of the cached tag re-fetches the tag ───
echo "\nGroup C2: a cached tag older than the running version is re-read\n";
dw_assert( true === snt_deploy_worker_tag_is_stale( '2.0.0', '1.13.0' ) && false === snt_deploy_worker_tag_is_stale( '1.13.0', '1.13.0' ) && false === snt_deploy_worker_tag_is_stale( '1.0.0', '1.2.0' ), 'stale only when live is NEWER than the tag' );
dw_assert( false === snt_deploy_worker_tag_is_stale( '', '1.2.0' ) && false === snt_deploy_worker_tag_is_stale( 'unprobeable', '1.2.0' ) && false === snt_deploy_worker_tag_is_stale( '2.0.0', '' ), 'no reading on either side is never stale' );
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'sn-remote-mcp' => array(
			'label'        => 'Remote MCP',
			'repo'         => 'juanlentino/sn-remote-mcp-worker',
			'probe_url'    => 'https://juanlentino.com/_sn/remote-mcp/status',
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'sn-remote-mcp',
		),
	);
};
// The tag cache still says 1.13.0 (it was read before the 2.0.0 release).
$GLOBALS['__dw_site_transients']['snt_dw_tag_sn-remote-mcp'] = '1.13.0';
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( 'worker' => 'sn-remote-mcp', 'version' => '2.0.0', 'source_commit' => 'def' ) );
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( array( 'name' => 'v2.0.0' ), array( 'name' => 'v1.13.0' ) ) );
$row = snt_deploy_worker_status_for( 'sn-remote-mcp', array( 'allow_probe' => true ) );
dw_assert( '2.0.0' === $row['live'] && '2.0.0' === $row['latest'] && 'ok' === $row['state'], 'live 2.0.0 against a cached 1.13.0 tag: the tag is re-read and the row reads 2.0.0, ok' );
$calls = count( $GLOBALS['__dw_get_calls'] );
// The tag never caught up (a release not yet tagged): the next read must not ask again.
$GLOBALS['__dw_site_transients']['snt_dw_tag_sn-remote-mcp'] = '1.13.0';
snt_deploy_worker_status_for( 'sn-remote-mcp', array( 'allow_probe' => true ) );
dw_assert( $calls === count( $GLOBALS['__dw_get_calls'] ), 'the early re-fetch happens at most once per five minutes, so a missing tag cannot spend the GitHub rate limit' );

echo "\nGroup C3: every warm probes, even inside the cache window\n";
$GLOBALS['__dw_transients']['snt_dw_live_sn-remote-mcp'] = array( 'ok' => true, 'live' => '1.13.0', 'commit' => 'old' );
$GLOBALS['__dw_http'] = array( dw_http_json( 200, array( 'worker' => 'sn-remote-mcp', 'version' => '2.0.0', 'source_commit' => 'new' ) ) );
$GLOBALS['__dw_get_calls'] = array();
snt_deploy_workers_warm_cb();
dw_assert( false !== strpos( (string) ( $GLOBALS['__dw_get_calls'][0]['url'] ?? '' ), '/_sn/remote-mcp/status' ) && '2.0.0' === ( $GLOBALS['__dw_transients']['snt_dw_live_sn-remote-mcp']['live'] ?? '' ), 'a warm inside the cache window still probes, so a deploy right after a probe is read on the next warm' );

// ─── D: cache behavior ───────────────────────────────────────────────
echo "\nGroup D: cache behavior\n";
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'sn-analytics' => array(
			'label'        => 'Analytics',
			'repo'         => 'juanlentino/signal-and-noise-analytics-worker',
			'probe_url'    => 'https://juanlentino.com/_sn/version',
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'sn-analytics',
		),
	);
};
$GLOBALS['__dw_site_transients']['snt_dw_tag_sn-analytics'] = '1.0.0';
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-analytics',
	'version' => '1.0.0',
) );
snt_deploy_worker_live_probe( 'sn-analytics', snt_deploy_workers_registry()['sn-analytics'], false );
$first_calls = count( $GLOBALS['__dw_get_calls'] );
dw_assert( 1 === $first_calls, 'first live probe issues one HTTP GET' );
// Second call must serve the transient.
snt_deploy_worker_live_probe( 'sn-analytics', snt_deploy_workers_registry()['sn-analytics'], false );
dw_assert( 1 === count( $GLOBALS['__dw_get_calls'] ), 'warm live probe does not re-HTTP' );
// force_refresh path: flush + re-probe.
snt_deploy_workers_flush_caches();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-analytics',
	'version' => '1.0.1',
) );
$r = snt_deploy_worker_live_probe( 'sn-analytics', snt_deploy_workers_registry()['sn-analytics'], true );
dw_assert( 2 === count( $GLOBALS['__dw_get_calls'] ), 'force after flush re-probes' );
dw_assert( '1.0.1' === ( $r['live'] ?? '' ), 'force probe returns fresh version' );
dw_assert( 0 === ( $GLOBALS['__dw_get_calls'][1]['args']['redirection'] ?? null ), 'the probe follows no redirect' );
$r = snt_deploy_worker_live_probe( 'sn-analytics', array( 'probe_url' => 'http://juanlentino.com/_sn/version' ), true );
dw_assert( 'blocked' === ( $r['error'] ?? '' ) && '' === ( $r['live'] ?? null ) && 2 === count( $GLOBALS['__dw_get_calls'] ), 'a plain-http address gives no version and fires no request' );

// Probe failure → unknown, never ok.
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'sn-analytics' => array(
			'label'        => 'Analytics',
			'repo'         => 'juanlentino/signal-and-noise-analytics-worker',
			'probe_url'    => 'https://juanlentino.com/_sn/version',
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'sn-analytics',
		),
	);
};
$GLOBALS['__dw_site_transients']['snt_dw_tag_sn-analytics'] = '1.0.0';
$GLOBALS['__dw_http'][] = dw_http_json( 500, 'nope' );
$row = snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( 'unknown' === ( $row['state'] ?? '' ), 'HTTP 500 probe → state unknown (never ok)' );
dw_assert( '' === ( $row['live'] ?? 'X' ), 'HTTP 500 probe → empty live' );

// Wrong worker identity.
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	return array(
		'sn-analytics' => array(
			'label'        => 'Analytics',
			'repo'         => 'juanlentino/signal-and-noise-analytics-worker',
			'probe_url'    => 'https://juanlentino.com/_sn/version',
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => 'sn-analytics',
		),
	);
};
$GLOBALS['__dw_site_transients']['snt_dw_tag_sn-analytics'] = '1.0.0';
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-login-guard', // wrong identity for this URL
	'version' => '9.9.9',
) );
$row = snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( 'unknown' === ( $row['state'] ?? '' ), 'wrong worker identity → unknown' );
dw_assert( '9.9.9' !== ( $row['live'] ?? '' ), 'wrong worker identity never trusts the version' );

// ─── E: probe_budget stagger ─────────────────────────────────────────
echo "\nGroup E: probe_budget\n";
dw_reset();
$GLOBALS['__dw_filters']['snt_deploy_workers_registry'] = static function () {
	$mk = static function ( $id ) {
		return array(
			'label'        => $id,
			'repo'         => 'juanlentino/' . $id,
			'probe_url'    => 'https://juanlentino.com/_sn/' . $id,
			'version_path' => 'version',
			'commit_path'  => 'source_commit',
			'worker_id'    => $id,
		);
	};
	return array(
		'a' => $mk( 'a' ),
		'b' => $mk( 'b' ),
		'c' => $mk( 'c' ),
	);
};
// Pre-seed tags so only live probes spend budget.
foreach ( array( 'a', 'b', 'c' ) as $id ) {
	$GLOBALS['__dw_site_transients'][ 'snt_dw_tag_' . $id ] = '1.0.0';
}
// One live response for the single budgeted probe.
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( 'worker' => 'a', 'version' => '1.0.0' ) );
$list = snt_deploy_workers_status( array( 'probe_budget' => 1 ) );
dw_assert( 3 === count( $list ), 'budget path still returns every row' );
dw_assert( 1 === count( $GLOBALS['__dw_get_calls'] ), 'probe_budget=1 issues one live GET on a cold registry' );
dw_assert( '1.0.0' === ( $list[0]['live'] ?? '' ), 'first worker spends the budget' );
dw_assert( '' === ( $list[1]['live'] ?? 'X' ), 'second worker stays cache-cold (empty live)' );
dw_assert( 'unknown' === ( $list[1]['state'] ?? '' ), 'cache-cold worker is unknown, not omitted' );
// v11.11.5: cold is not broken, and a cold render self-heals.
dw_assert( 'warming' === ( $list[1]['reason'] ?? '' ), 'a budget-skipped row says warming, never the internal skipped token' );
dw_assert( isset( $GLOBALS['__dw_scheduled']['snt_deploy_workers_warm'] ), 'a render that left workers cold schedules the one-off warm event' );
$GLOBALS['__dw_get_calls'] = array();
snt_deploy_workers_warm_cb();
dw_assert( count( $GLOBALS['__dw_get_calls'] ) >= 2, 'the warm cron probes the remaining cold workers with a full budget' );

// ── v11.11.2: a transport failure must not demote a KNOWN tag ──────────────
// Learned live during the 2026-08-17 GitHub outage: minutes after five tags
// were pushed, every worker card read "no GitHub tag" because the failure
// path cached '' over knowledge a successful fetch had already recorded.
dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( array( 'name' => 'v2.5.0' ), array( 'name' => 'v2.4.0' ) ) );
dw_assert( '2.5.0' === snt_deploy_worker_latest_tag( 'o/r', 'stale1' ), 'stale-on-error: good fetch records 2.5.0' );
unset( $GLOBALS['__dw_site_transients']['snt_dw_tag_stale1'] ); // expire the cache
$GLOBALS['__dw_http'][] = dw_http_json( 503, array( 'message' => 'outage' ) );
dw_assert( '2.5.0' === snt_deploy_worker_latest_tag( 'o/r', 'stale1' ), 'stale-on-error: a 503 serves the last GOOD tag, never null' );
dw_assert( '2.5.0' === ( $GLOBALS['__dw_site_transients']['snt_dw_tag_stale1'] ?? '' ), 'stale-on-error: the stale value re-caches (briefly) so the next render retries' );
// A POSITIVE 200-with-no-matching-tags is the only writer of the no-tag sentinel.
dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( array( 'name' => 'not-semver' ) ) );
dw_assert( null === snt_deploy_worker_latest_tag( 'o/r', 'stale2' ), 'a real empty tag list still reads as no tag' );
unset( $GLOBALS['__dw_site_transients']['snt_dw_tag_stale2'] );
$GLOBALS['__dw_http'][] = dw_http_json( 500, array() );
dw_assert( null === snt_deploy_worker_latest_tag( 'o/r', 'stale2' ), 'failure with NO prior good value stays null (never fabricates)' );


// ── v11.32.0: the warm must RECUR, or "warming…" is the steady state ───────
// Observed live: three worker cells read "warming…" for hours. The probes were
// fine — get-deploy-status returned real versions for all five. The mechanism
// is arithmetic: the dashboard probes with probe_budget 2 against FIVE
// workers, so on a cold cache three rows read `skipped` → "warming…", and the
// live-probe cache lives only SNT_DEPLOY_WORKER_LIVE_TTL_OK seconds. A one-off
// warm heals the next render and nothing keeps it warm after that, so on an
// admin screen visited every few hours "warming…" is what you almost always
// see. That is a lie by omission about a healthy fleet.
echo "\nGroup: the warm schedule\n";
$GLOBALS['__dw_scheduled'] = array();
$GLOBALS['__dw_schedules'] = array();

snt_deploy_workers_warm_schedule();
dw_assert( isset( $GLOBALS['__dw_scheduled']['snt_deploy_workers_warm'] ), 'the warm event is scheduled' );
dw_assert(
	! empty( $GLOBALS['__dw_schedules']['snt_deploy_workers_warm'] ),
	'THE WARM RECURS — a one-off fires once and lets every cache expire cold behind it'
);

// The load-bearing arithmetic, pinned as arithmetic: a recurrence LONGER than
// the cache TTL leaves a cold window on every cycle, and the whole fix
// evaporates. This assertion is what stops a later "let us make it hourly".
$sched = snt_deploy_workers_cron_schedules( array() );
$interval = (int) ( $sched['sn_five_minutes']['interval'] ?? 0 );
dw_assert( $interval > 0, 'the five-minute recurrence is registered on cron_schedules' );
dw_assert(
	$interval < SNT_DEPLOY_WORKER_LIVE_TTL_OK,
	'THE RECURRENCE IS SHORTER THAN THE CACHE TTL — otherwise the cache expires cold between runs and nothing is fixed'
);

// Idempotent: init runs on every request.
$was = $GLOBALS['__dw_scheduled']['snt_deploy_workers_warm'];
snt_deploy_workers_warm_schedule();
dw_assert( $was === $GLOBALS['__dw_scheduled']['snt_deploy_workers_warm'], 'scheduling is idempotent — init fires on every request' );

// Migration: installs carrying the OLD one-off event must be upgraded, not
// left on it. wp_next_scheduled() alone cannot tell them apart.
$GLOBALS['__dw_scheduled']['snt_deploy_workers_warm'] = 1000;
$GLOBALS['__dw_schedules']['snt_deploy_workers_warm'] = false;
snt_deploy_workers_warm_schedule();
dw_assert(
	! empty( $GLOBALS['__dw_schedules']['snt_deploy_workers_warm'] ),
	'A LEFTOVER ONE-OFF IS REPLACED by the recurrence — an existing install must not stay on the old event'
);

// ─── versioned-contract phase 2: the probe carries the contract comparison ───
echo "\nGroup: remote-MCP contract comparison (phase 2)\n";
dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'           => 'sn-remote-mcp',
	'version'          => '0.5.0',
	'contract_version' => SN_REMOTE_CONTRACT_VERSION,
) );
$r = snt_deploy_worker_live_probe( 'sn-remote-mcp', snt_deploy_workers_registry()['sn-remote-mcp'], true );
dw_assert( true === ( $r['contract_match'] ?? null ), 'live contract == declared mirror → contract_match true' );
dw_assert( SN_REMOTE_CONTRACT_VERSION === ( $r['contract_live'] ?? '' ), 'contract_live carries the probed value' );
dw_assert( SN_REMOTE_CONTRACT_VERSION === ( $r['contract_expected'] ?? '' ), 'contract_expected carries the plugin mirror' );

dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'           => 'sn-remote-mcp',
	'version'          => '9.9.9',
	'contract_version' => '999',
) );
$r = snt_deploy_worker_live_probe( 'sn-remote-mcp', snt_deploy_workers_registry()['sn-remote-mcp'], true );
dw_assert( false === ( $r['contract_match'] ?? null ), 'skewed live contract → contract_match false (observable, never refused)' );
dw_assert( '999' === ( $r['contract_live'] ?? '' ), 'the skewed value itself is carried, not collapsed' );

dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-remote-mcp',
	'version' => '0.4.0',
) );
$r = snt_deploy_worker_live_probe( 'sn-remote-mcp', snt_deploy_workers_registry()['sn-remote-mcp'], true );
dw_assert( false === ( $r['contract_match'] ?? null ), 'a /status without contract_version (pre-0.5.0 worker) → match false' );
dw_assert( '' === ( $r['contract_live'] ?? 'MISSING' ), "absent field probes as '' — \"never saw\" is not a value" );

dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-analytics',
	'version' => '1.4.0',
) );
$r = snt_deploy_worker_live_probe( 'sn-analytics', snt_deploy_workers_registry()['sn-analytics'], true );
dw_assert( ! array_key_exists( 'contract_match', $r ) && ! array_key_exists( 'contract_live', $r ),
	'a worker without contract_path gets NO contract keys — absence, not null-zeros' );

// ── v13.26.0: the status STRUCT carries the comparison through ─────────────
// The probe writing the fields is not enough — snt_deploy_worker_status_for()
// used to rebuild its row from a fixed key list, silently dropping them, so
// every consumer (fleet zone, get-deploy-status, sn-status{deploy}) read a
// probe that measured skew and a row that never mentioned it.
echo "\nGroup: status struct carries the contract comparison (v13.26.0)\n";
dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'           => 'sn-remote-mcp',
	'version'          => '1.1.0',
	'contract_version' => '999',
) );
$row = snt_deploy_worker_status_for( 'sn-remote-mcp', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( false === ( $row['contract_match'] ?? null ), 'status_for: skewed probe → contract_match false on the row' );
dw_assert( '999' === ( $row['contract_live'] ?? '' ), 'status_for: the skewed live value rides the row' );
dw_assert( SN_REMOTE_CONTRACT_VERSION === ( $row['contract_expected'] ?? '' ), 'status_for: the plugin mirror rides the row' );

dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array(
	'worker'  => 'sn-analytics',
	'version' => '1.21.0',
) );
$row = snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( ! array_key_exists( 'contract_match', $row ) && ! array_key_exists( 'contract_expected', $row ),
	'status_for: no contract_path → the row carries NO contract keys either' );

// --- When each worker was last deployed (inc/deploy-workers-seen.php) ---
$log = snt_deploy_workers_seen_merge( null, 'sn-analytics', '1.25.0', 1000 );
dw_assert( 1000 === $log['since'] && array( 'version' => '1.25.0', 'at' => null ) === $log['workers']['sn-analytics'] && null === $log['last'], 'seen: the first version read is a baseline, never a deploy' );
dw_assert( $log === snt_deploy_workers_seen_merge( $log, 'sn-analytics', '1.25.0', 2000 ), 'seen: the same version again changes nothing' );
dw_assert( $log === snt_deploy_workers_seen_merge( $log, 'sn-analytics', '', 2000 ) && $log === snt_deploy_workers_seen_merge( $log, 'sn-analytics', 'unprobeable', 2000 ), 'seen: no reading is not a version change' );
$once = snt_deploy_workers_seen_merge( $log, 'sn-analytics', '1.26.0', 3000 );
dw_assert( null === $once['last'] && '1.25.0' === $once['workers']['sn-analytics']['version'], 'seen: one read of a new version is not yet a deploy' );
$log2 = snt_deploy_workers_seen_merge( $once, 'sn-analytics', '1.26.0', 3300 );
dw_assert( array( 'id' => 'sn-analytics', 'version' => '1.26.0', 'at' => 3000 ) === $log2['last'] && 1000 === $log2['since'] && ! isset( $log2['workers']['sn-analytics']['pending'] ), 'seen: the second read in a row makes it a deploy, stamped at the first' );
$flip = $log;
foreach ( array( '1.26.0', '1.25.0', '1.26.0', '1.25.0', '1.26.0' ) as $k => $v ) { $flip = snt_deploy_workers_seen_merge( $flip, 'sn-analytics', $v, 4000 + $k * 300 ); }
dw_assert( null === $flip['last'] && '1.25.0' === $flip['workers']['sn-analytics']['version'], 'seen: a rollout answering old and new in turn never counts as a deploy' );
$log3 = snt_deploy_workers_seen_merge( $log2, 'sn-remote-mcp', '2.0.0', 4000 );
dw_assert( $log2['last'] === $log3['last'], 'seen: another worker\'s first read does not claim the last deploy' );
dw_assert( array( 'since' => gmdate( 'c', 1000 ) ) === snt_deploy_workers_seen_last( $log, array() ), 'seen: before any change the card says since when it has watched' );
dw_assert( array( 'label' => 'Analytics', 'version' => '1.26.0', 'at' => gmdate( 'c', 3000 ) ) === snt_deploy_workers_seen_last( $log3, array( 'sn-analytics' => 'Analytics' ) ), 'seen: the last deploy names the worker by its label' );
dw_assert( null === snt_deploy_workers_seen_last( false, array() ), 'seen: no log yet is null, not a date' );

dw_reset();
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( 'worker' => 'sn-analytics', 'version' => '1.25.0' ) );
snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( 'worker' => 'sn-analytics', 'version' => '1.26.0' ) );
snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
$GLOBALS['__dw_http'][] = dw_http_json( 200, array( 'worker' => 'sn-analytics', 'version' => '1.26.0' ) );
snt_deploy_worker_status_for( 'sn-analytics', array( 'allow_probe' => true, 'force' => true ) );
dw_assert( '1.26.0' === ( $GLOBALS['__dw_options'][ SNT_DEPLOY_WORKERS_SEEN_OPT ]['last']['version'] ?? '' ), 'seen: probes that read a new version twice record the deploy' );

$card = (string) file_get_contents( __DIR__ . '/../assets/desktop-mode-widget.js' );
dw_assert( false !== strpos( $card, "section( 'WordPress' )" ) && false !== strpos( $card, "section( 'Site' )" ) && false !== strpos( $card, "section( 'Workers' )" ) && strpos( $card, "section( 'WordPress' )" ) < strpos( $card, "section( 'Site' )" ) && strpos( $card, "section( 'Site' )" ) < strpos( $card, "section( 'Workers' )" ), 'card: WordPress, then Site, then Workers, each its own group' );
dw_assert( false !== strpos( $card, 'status.last_worker_deploy' ) && false !== strpos( $card, "'No worker deploy seen since '" ), 'card: the Workers group says its own last deploy, or since when it has watched' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
