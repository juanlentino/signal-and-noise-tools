<?php
/**
 * Shared bootstrap for tests/rights-evidence-credited.php: WordPress stubs, a
 * fake sensor keyed by the days a read asks for, a one-signal ledger, and the
 * real modules (the row normalizer and the crediting rules included, so an
 * impostor row is one by the rules the site runs).
 */
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400 ) as $c => $v ) {
	if ( ! defined( $c ) ) { define( $c, $v ); }
}
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['__k'] = array( 'opt' => array(), 'transients' => array(), 'posts' => array(), 'fetch' => array(), 'by_days' => array(), 'aggregate' => null, 'rights' => array( 'ok' => true, 'truncated' => false, 'rows' => array() ) );
function __( $s, $d = null ) { return $s; }
function add_action( $t, $c, $p = 10, $a = 1 ) { return true; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
function apply_filters( $h, $v ) { return $v; }
function register_post_meta( $t, $k, $a ) { return true; }
function wp_generate_uuid4() { return '00000000-0000-4000-8000-000000000000'; }
function get_post_meta( $id, $k = '', $s = false ) { return ''; }
function update_post_meta( $id, $k, $v ) { return true; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__k']['opt'] ) ? $GLOBALS['__k']['opt'][ $k ] : $d; }
function add_option( $k, $v, $d = '', $a = null ) { if ( ! array_key_exists( $k, $GLOBALS['__k']['opt'] ) ) { $GLOBALS['__k']['opt'][ $k ] = $v; } return true; }
// on_update: a case's double for a write that dies (it throws) or does not land (it returns false).
function update_option( $k, $v, $a = null ) {
	if ( isset( $GLOBALS['__k']['on_update'] ) && false === ( $GLOBALS['__k']['on_update'] )( $k, $v ) ) { return false; }
	$GLOBALS['__k']['opt'][ $k ] = $v;
	return true;
}
function get_transient( $k ) { return $GLOBALS['__k']['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['__k']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__k']['transients'][ $k ] ); return true; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_event( $t, $r, $h ) { return true; }
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function sn_prov_worker_url() { return 'https://prov.example/'; }
function sn_prov_hmac_secret() { return 's3'; }
function sn_prov_url_allowed( $u ) { return true; }
function snt_mr_config() { return array( 'url' => 'https://s', 'token' => 't' ); }
function snt_mr_sensor_info() { return array( 'version' => '1.31.0' ); }
const SNT_MR_RIGHTS_EXCLUDE = array( 'dev', 'ops' );
// The aggregate answers by the days asked for when a case sets one (the read
// of the month and the longer read of the month before are different reads).
function snt_mr_fetch( $days = 30, $view = 'aggregate', array $filter = array() ) {
	$GLOBALS['__k']['fetch'][] = array( $days, $view );
	if ( isset( $GLOBALS['__k']['on_fetch'] ) ) { ( $GLOBALS['__k']['on_fetch'] )(); } // what lands while the sensor is being read
	return 'rights' === $view ? $GLOBALS['__k']['rights'] : ( $GLOBALS['__k']['by_days'][ $days ] ?? $GLOBALS['__k']['aggregate'] );
}
function sn_prov_integrity_ledger_base() { return 'https://raw.example/ledger/main/'; }
// One signal, anchored in block 100 (2026-07-01), in force ever since.
function sn_prov_integrity_http_fetch( $url ) {
	$j = static fn( $v ) => array( 'code' => 200, 'body' => json_encode( $v ) );
	if ( str_ends_with( $url, '/index.json' ) ) { return $j( array( 'rights_signals' => array( array( 'slug' => 'tdm-policy', 'version' => 1 ) ) ) ); }
	if ( str_ends_with( $url, 'rights-signals/tdm-policy/v1.json' ) ) { return $j( array( 'content_hash' => str_repeat( 'a', 64 ), 'ots' => array( 'status' => 'confirmed', 'bitcoin_block' => 100 ) ) ); }
	if ( str_contains( $url, '/block-height/' ) ) { return array( 'code' => 200, 'body' => str_repeat( '0', 62 ) . '64' ); }
	if ( str_contains( $url, '/api/block/' ) ) { return $j( array( 'height' => 100, 'timestamp' => strtotime( '2026-07-01T00:00:00Z' ) ) ); }
	return array( 'code' => 404, 'body' => '' );
}
function wp_remote_post( $url, $args ) { $GLOBALS['__k']['posts'][] = json_decode( $args['body'], true ); return $GLOBALS['__k']['reply'] ?? array( 'code' => 200, 'body' => json_encode( array( 'ok' => true, 'ots_status' => 'pending', 'ledger_path' => 'rights-evidence/x/v1.json' ) ) ); }
function is_wp_error( $t ) { return false; }
function wp_remote_retrieve_response_code( $r ) { return $r['code']; }
function wp_remote_retrieve_body( $r ) { return $r['body']; }

$inc = __DIR__ . '/../../inc/';
foreach ( array( 'provenance-core', 'machine-readers-taxonomy', 'rights-evidence-compose', 'machine-readers-render', 'machine-readers-basis', 'rights-evidence-ledger', 'rights-evidence-dry-run', 'rights-evidence-review', 'rights-evidence-credited', 'rights-evidence-hold-by', 'rights-evidence', 'rights-evidence-post-now' ) as $f ) {
	require $inc . $f . '.php';
}

/** One aggregate row as the sensor sends it, through the real normalizer. */
function re_row( $family, $day, $hits, array $tax = array() ) {
	return array( 'family' => $family, 'surface' => 'html', 'day' => $day, 'hits' => $hits )
		+ snt_mr_normalize_taxonomy_fields( $tax + array( 'purpose' => 'train', 'taxonomy_version' => '1.6.0', 'vendor' => $family, 'agent' => $family . '-bot' ) );
}

/** A rotator's reads on one day: five vendors' crawler names from one network, none verified. */
function re_rotator( $day, $hits ) {
	$out = array();
	foreach ( array( 'openai', 'anthropic', 'bytedance', 'meta-ai', 'mistral' ) as $family ) {
		$out[] = re_row( $family, $day, $hits, array( 'network' => 'Rotator LLC' ) );
	}
	return $out;
}
