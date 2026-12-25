<?php
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'SNT_PATH' ) ) {
	define( 'SNT_PATH', dirname( __DIR__ ) . '/' );
}
$GLOBALS['__pv_meta'] = array();
$GLOBALS['__pv_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $cb ) {
		$GLOBALS['__pv_actions'][] = array( $hook, $cb );
		return true; }
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {
		return true; }
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $t, $v ) {
		return $v; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $d, $f = 0, $depth = 512 ) {
		return json_encode( $d, $f, $depth ); }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s, $rb = false ) {
		return trim( strip_tags( (string) $s ) ); }
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $p ) {
		return is_object( $p ) ? $p->post_title : ''; }
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $k, $single = false ) {
		$v = $GLOBALS['__pv_meta'][ $id ][ $k ] ?? null;
		return $single ? ( null === $v ? '' : $v ) : ( null === $v ? array() : array( $v ) );
	}
}
// Core's slash contract: update_post_meta() unslashes, so writers hand it slashed data.
if ( ! function_exists( 'wp_slash' ) ) {
	function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $k, $v ) {
		$GLOBALS['__pv_meta'][ $id ][ $k ] = wp_unslash( $v );
		return true; }
}
if ( ! function_exists( 'add_post_meta' ) ) {
	function add_post_meta( $id, $k, $v, $unique = false ) { return $unique && isset( $GLOBALS['__pv_meta'][ $id ][ $k ] ) ? false : update_post_meta( $id, $k, $v ); }
}
if ( ! function_exists( 'wp_generate_uuid4' ) ) {
	$GLOBALS['__pv_uidc'] = 0;
	function wp_generate_uuid4() {
		return sprintf( '00000000-0000-4000-8000-%012d', ++$GLOBALS['__pv_uidc'] ); }
}
if ( ! function_exists( 'do_action' ) ) {
	function do_action() {
		return null; }
}
// Options store, Worker transport, post lookup.
$GLOBALS['__pv_options']   = array(); // options store (get_option/update_option)
$GLOBALS['__pv_http']      = array(); // captured wp_remote_post calls: [ url, args ]
$GLOBALS['__pv_note_ids']  = array(); // ids the get_posts stub returns (date ASC)
$GLOBALS['__pv_posts']     = array(); // id => post object, for the get_post stub
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $k, $d = false ) {
		return $GLOBALS['__pv_options'][ $k ] ?? $d; }
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $k, $v, $a = null ) {
		$GLOBALS['__pv_options'][ $k ] = $v;
		return true; }
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public function __construct( $c = '', $m = '', $d = array() ) {
			$this->code = $c; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $t ) {
		return $t instanceof WP_Error; }
}
if ( ! function_exists( 'wp_remote_post' ) ) {
	function wp_remote_post( $url, $args = array() ) {
		$GLOBALS['__pv_http'][] = array( $url, $args );
		return array( 'response' => array( 'code' => 202 ), 'body' => '' );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) {
	function wp_remote_retrieve_response_code( $r ) {
		return $r['response']['code'] ?? 0; }
}
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args = array() ) {
		return $GLOBALS['__pv_note_ids']; }
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		return $GLOBALS['__pv_posts'][ (int) $id ] ?? null; }
}
if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( $k = '' ) {
		return 'Signal & Noise'; }
}

// ── v9.21.1 outbound-hardening stubs (CMA LOW-1) ──────────────────────────
$GLOBALS['__pv_http_get']    = array(); // captured wp_remote_get calls: [ url, args ]
$GLOBALS['__pv_ledger_body'] = array( 'ots' => array( 'status' => 'confirmed', 'bitcoin_block' => 900001 ) );
if ( ! function_exists( 'wp_remote_get' ) ) {
	function wp_remote_get( $url, $args = array() ) {
		$GLOBALS['__pv_http_get'][] = array( $url, $args );
		return array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $GLOBALS['__pv_ledger_body'] ) );
	}
}
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) {
	function wp_remote_retrieve_body( $r ) {
		return $r['body'] ?? ''; }
}
if ( ! function_exists( 'wp_http_validate_url' ) ) {
	function wp_http_validate_url( $u ) {
		if ( ! is_string( $u ) || '' === $u ) {
			return false; }
		$p = parse_url( $u );
		if ( ! is_array( $p ) || empty( $p['scheme'] ) || empty( $p['host'] ) ) {
			return false; }
		return in_array( strtolower( $p['scheme'] ), array( 'http', 'https' ), true ) ? $u : false;
	}
}
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( $url, $component = -1 ) {
		return -1 === $component ? parse_url( $url ) : parse_url( $url, $component );
	}
}
// Deterministic resolver seam (defined BEFORE ssrf-guard.php so its
// function_exists() guard keeps THIS one). Encoded metadata IP is blocked; the
// ledger host is forced internal only when __pv_block_ghraw is set, so the
// blocked-path test can prove the gate covers even the trusted ledger host.
if ( ! function_exists( 'sn_ssrf_resolve_host' ) ) {
	function sn_ssrf_resolve_host( $host ) {
		if ( filter_var( $host, FILTER_VALIDATE_IP ) ) {
			return $host;
		}
		if ( 'raw.githubusercontent.com' === $host && ! empty( $GLOBALS['__pv_block_ghraw'] ) ) {
			return '10.0.0.9';
		}
		return '2852039166' === $host ? '169.254.169.254' : '93.184.216.34';
	}
}

require_once SNT_PATH . 'inc/ssrf-guard.php';
require_once SNT_PATH . 'inc/provenance-core.php';
require_once SNT_PATH . 'inc/provenance-webhook.php'; // SN_PROV_CONFIRM_HOOK
require_once SNT_PATH . 'inc/provenance-genesis.php';

$pass = 0;
$fail = 0;
function gn_eq( $e, $a, $m ) {
	global $pass, $fail;
	if ( $e === $a ) {
		++$pass;
		echo "  PASS: $m\n";
	} else {
		++$fail;
		echo "  FAIL: $m\n    Expected: " . var_export( $e, true ) . "\n    Actual: " . var_export( $a, true ) . "\n";
	}
}
function gn_make_post( $id, $title, $body, $date ) {
	$p               = new stdClass();
	$p->ID           = $id;
	$p->post_title   = $title;
	$p->post_content = $body;
	$p->post_date    = $date;
	$p->post_date_gmt = $date;
	$p->post_author  = 1;
	return $p;
}

echo "Genesis suite\n\nOpening an admin page builds and sends nothing\n";
$GLOBALS['__pv_posts'][201]                     = gn_make_post( 201, 'Note A', '<p>Alpha body.</p>', '2025-02-01 00:00:00' );
$GLOBALS['__pv_note_ids']                       = array( 201 );
$GLOBALS['__pv_options']['sn_prov_worker_url']  = 'https://worker.example/';
$GLOBALS['__pv_options']['sn_prov_hmac_secret'] = 'shh';
foreach ( array( array(), array( 'root' => str_repeat( 'ab', 32 ), 'date' => '2026-07-09', 'status' => 'unsent' ) ) as $state ) {
	$GLOBALS['__pv_options'][ SN_PROV_GENESIS_OPT ] = $state;
	foreach ( $GLOBALS['__pv_actions'] as $action ) {
		if ( 'admin_init' === $action[0] ) {
			$action[1]();
		}
	}
	gn_eq( $state, get_option( SN_PROV_GENESIS_OPT ), 'the stored snapshot stays as it was: ' . ( $state['status'] ?? 'none' ) );
	gn_eq( array( 0, array() ), array( count( $GLOBALS['__pv_http'] ), sn_prov_get_chain( 201 ) ), 'no request, and no entry on a note without a chain' );
}

echo "\nNo version gap after a genesis v0 entry\n";
sn_prov_append_commit( 201, array( 'version' => 0, 'content_hash' => str_repeat( 'cd', 32 ), 'status' => 'genesis', 'genesis' => true, 'committed_at' => '2026-07-09T00:00:00Z' ) );
$updated = sn_prov_record( gn_make_post( 201, 'Note A (revised)', '<p>Alpha body, materially revised.</p>', '2025-02-01 00:00:00' ), 'Juan Lentino' );
gn_eq( 2, count( (array) $updated ), 'the chain holds the v0 genesis entry plus the new commit' );
gn_eq( 1, $updated[1]['version'] ?? null, 'the first commit after genesis is version 1, not 2 (no gap)' );
gn_eq( str_repeat( 'cd', 32 ), $updated[1]['parent'] ?? null, 'its parent is the genesis v0 content_hash' );

echo "\nA confirmation applies to the option (genesis is not a post)\n";
$GLOBALS['__pv_options'][ SN_PROV_GENESIS_OPT ] = array(
	'root'   => str_repeat( 'ab', 32 ),
	'date'   => '2026-07-09',
	'status' => 'pending',
);
gn_eq( true, sn_prov_apply_genesis_confirmation( array( 'content_hash' => str_repeat( 'ab', 32 ), 'status' => 'confirmed', 'bitcoin_block' => 902417 ) ), 'genesis confirm applied' );
gn_eq( 'confirmed', get_option( SN_PROV_GENESIS_OPT )['status'], 'genesis option flipped to confirmed' );
gn_eq( 902417, get_option( SN_PROV_GENESIS_OPT )['bitcoin_block'], 'genesis bitcoin_block recorded when present' );
// Integrity: a mismatched root is rejected, option untouched.
$GLOBALS['__pv_options'][ SN_PROV_GENESIS_OPT ]['status'] = 'pending';
gn_eq( false, sn_prov_apply_genesis_confirmation( array( 'content_hash' => str_repeat( 'ff', 32 ), 'status' => 'confirmed' ) ), 'genesis confirm with a mismatched root is rejected' );
gn_eq( 'pending', get_option( SN_PROV_GENESIS_OPT )['status'], 'rejected genesis confirm leaves status pending' );
// A non-confirmed status is a no-op.
gn_eq( false, sn_prov_apply_genesis_confirmation( array( 'content_hash' => str_repeat( 'ab', 32 ), 'status' => 'pending' ) ), 'genesis confirm requires status=confirmed' );

echo "\nThe ledger read: redirection=0 and the shared address check\n";
// genesis_refresh(): redirection => 0 on the ledger GET; a blocked ledger host → no GET, status untouched.
$GLOBALS['__pv_options'][ SN_PROV_GENESIS_OPT ] = array( 'root' => str_repeat( 'ab', 32 ), 'date' => '2026-07-11', 'status' => 'pending' );
$GLOBALS['__pv_block_ghraw'] = false;
$GLOBALS['__pv_http_get']    = array();
sn_prov_genesis_refresh();
gn_eq( 'confirmed', get_option( SN_PROV_GENESIS_OPT )['status'], 'genesis_refresh flips pending → confirmed from the ledger record' );
gn_eq( 1, count( $GLOBALS['__pv_http_get'] ), 'genesis_refresh fired one GET for the allowed ledger host' );
gn_eq( 0, $GLOBALS['__pv_http_get'][0][1]['redirection'] ?? -1, 'genesis_refresh GET sets redirection => 0' );

$GLOBALS['__pv_options'][ SN_PROV_GENESIS_OPT ] = array( 'root' => str_repeat( 'ab', 32 ), 'date' => '2026-07-11', 'status' => 'pending' );
$GLOBALS['__pv_block_ghraw'] = true;
$GLOBALS['__pv_http_get']    = array();
sn_prov_genesis_refresh();
gn_eq( 'pending', get_option( SN_PROV_GENESIS_OPT )['status'], 'genesis_refresh leaves status pending when the ledger host is blocked' );
gn_eq( 0, count( $GLOBALS['__pv_http_get'] ), 'genesis_refresh fires NO GET when blocked' );
$GLOBALS['__pv_block_ghraw'] = false;

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
