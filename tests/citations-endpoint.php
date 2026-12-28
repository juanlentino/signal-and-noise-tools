<?php
/**
 * Standalone tests for the citation inbox and its discovery advertisement.
 * @since plugin v11.27.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_CIT_TEST', true );

if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( '__' ) ) { function __( $t, $d = '' ) { return $t; } }
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://juanlentino.com' . $p; } }
if ( ! function_exists( 'rest_url' ) ) { function rest_url( $p = '' ) { return 'https://juanlentino.com/wp-json/' . ltrim( $p, '/' ); } }
if ( ! function_exists( 'add_action' ) ) { function add_action() { return true; } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES ); } }
if ( ! function_exists( 'esc_url_raw' ) ) { function esc_url_raw( $u ) { return (string) $u; } }
if ( ! function_exists( 'headers_sent' ) ) { function headers_sent() { return false; } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $s ) { return trim( (string) $s ); } }
if ( ! function_exists( 'wp_unslash' ) ) { function wp_unslash( $s ) { return $s; } }
$GLOBALS['__transients'] = array();
$GLOBALS['__overlap'] = false; // true: requests overlap, so each reads before any other has written.
if ( ! function_exists( 'get_transient' ) ) { function get_transient( $k ) { return $GLOBALS['__overlap'] ? false : ( $GLOBALS['__transients'][ $k ] ?? false ); } }
$GLOBALS['__object_cache'] = null; // an array: a persistent object cache is there.
function wp_using_ext_object_cache() { return is_array( $GLOBALS['__object_cache'] ); }
function wp_cache_add( $k, $v, $g = '', $t = 0 ) { if ( isset( $GLOBALS['__object_cache'][ "$g:$k" ] ) ) { return false; } $GLOBALS['__object_cache'][ "$g:$k" ] = $v; $GLOBALS['__cache_ttl'] = $t; return true; }
function wp_cache_incr( $k, $n = 1, $g = '' ) { return isset( $GLOBALS['__object_cache'][ "$g:$k" ] ) && empty( $GLOBALS['__cache_no_incr'] ) ? $GLOBALS['__object_cache'][ "$g:$k" ] += $n : false; }
function wp_cache_decr( $k, $n = 1, $g = '' ) { return isset( $GLOBALS['__object_cache'][ "$g:$k" ] ) && empty( $GLOBALS['__cache_no_incr'] ) ? $GLOBALS['__object_cache'][ "$g:$k" ] -= $n : false; }
if ( ! function_exists( 'set_transient' ) ) { function set_transient( $k, $v, $t = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; } }
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

// site state, swappable per assertion
$GLOBALS['__posts']     = array( 'https://juanlentino.com/notes/x' => 42 );
$GLOBALS['__private']   = array();
$GLOBALS['__singular']  = true;
$GLOBALS['__queried']   = 42;
function url_to_postid( $u ) { return $GLOBALS['__posts'][ $u ] ?? 0; }
function is_post_publicly_viewable( $id ) { return ! in_array( (int) $id, $GLOBALS['__private'], true ); }
function is_singular() { return $GLOBALS['__singular']; }
function get_queried_object_id() { return $GLOBALS['__queried']; }
$GLOBALS['__blocked'] = array( 'internal.local', '127.0.0.1', '10.0.0.5', '2130706433', '0x7f.1' );
$GLOBALS['__looked_up'] = array();
function sn_ssrf_host_blocked( $h ) { $GLOBALS['__looked_up'][] = $h; return in_array( strtolower( (string) $h ), $GLOBALS['__blocked'], true ); }

// the claim recorder is spied, not exercised — the store has its own suite
$GLOBALS['__recorded'] = array();
$GLOBALS['__record_result'] = 'created';
$GLOBALS['__in_flight'] = 0; // so many more requests arrive before the claim being recorded is done.
function sn_cit_record( $s, $t, $p = 0 ) {
	$GLOBALS['__recorded'][] = array( $s, $t, $p );
	while ( $GLOBALS['__in_flight'] > 0 ) { $n = $GLOBALS['__in_flight']--; burst( "https://busy.example/p$n", "192.0.2.$n" ); }
	return $GLOBALS['__record_result'];
}

// v13.109.5: refusals are WP_Error now, so the suite must read a status off two
// shapes. sn_status_of() is the single reader -- a per-assertion `->status` or
// `->data['status']` would have let half the file drift to whichever shape the
// author happened to have in mind.
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $c = '', $m = '', $d = null ) { $this->code = $c; $this->message = $m; $this->data = $d; }
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data() { return $this->data; }
	}
}
function sn_is_wp_error( $t ) { return $t instanceof WP_Error; }
function sn_status_of( $r ) {
	if ( $r instanceof WP_Error ) { return (int) ( $r->data['status'] ?? 0 ); }
	return (int) $r->status;
}

class WP_REST_Response {
	public $data; public $status;
	public function __construct( $d, $s = 200 ) { $this->data = $d; $this->status = $s; }
}
class Fake_Request {
	private $p;
	public function __construct( $p ) { $this->p = $p; }
	public function get_param( $k ) { return $this->p[ $k ] ?? ''; }
}

require __DIR__ . '/../inc/citations-core.php';
require __DIR__ . '/../inc/citations-endpoint.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function post( $source, $target ) { $GLOBALS['__transients'] = array(); $GLOBALS['__recorded'] = array(); return sn_cit_handle_webmention( new Fake_Request( array( 'source' => $source, 'target' => $target ) ) ); }
echo "citation graph — inbox + discovery — v11.27.0\n\n";

$good_target = 'https://juanlentino.com/notes/x/';

// ── the happy path ──────────────────────────────────────────────────────────
$r = post( 'https://example.com/post', $good_target );
ok( sn_status_of( $r ) === 202, 'a well-formed claim is 202 Accepted, not 200 OK' );
ok( $r->data['tier'] === 'unverified', 'the response states the claim is unverified' );
ok( false !== stripos( $r->data['message'], 'not confirmation' ), 'the body says in words that acceptance is not confirmation' );
ok( count( $GLOBALS['__recorded'] ) === 1 && $GLOBALS['__recorded'][0][2] === 42, 'the claim is recorded against the resolved post' );

// ── rejections ──────────────────────────────────────────────────────────────
ok( sn_status_of( post( '', $good_target ) ) === 400, 'a missing source is a 400' );
ok( sn_status_of( post( 'https://example.com/p', '' ) ) === 400, 'a missing target is a 400' );
ok( sn_status_of( post( 'not-a-url', $good_target ) ) === 400, 'a non-absolute source is a 400' );
ok( sn_status_of( post( 'ftp://example.com/p', $good_target ) ) === 400, 'a non-http(s) source is a 400' );
ok( sn_status_of( post( $good_target, $good_target ) ) === 400, 'source equal to target is a 400' );
ok( sn_status_of( post( 'https://juanlentino.com/notes/x/', 'https://juanlentino.com/notes/x' ) ) === 400, 'the same URL spelled two ways is still self-citation' );
ok( sn_status_of( post( 'https://juanlentino.com/other/', $good_target ) ) === 400, 'an on-site source is refused — this inbox is for INBOUND citations' );
ok( sn_status_of( post( 'https://internal.local/p', $good_target ) ) === 400, 'a source on a blocked host is refused BEFORE it is ever stored' );
ok( count( $GLOBALS['__recorded'] ) === 0, 'and refusing it wrote nothing' );

// ── target must be ours, and public ─────────────────────────────────────────
ok( sn_status_of( post( 'https://example.com/p', 'https://elsewhere.com/page' ) ) === 400, 'a target on another site is refused' );
ok( sn_status_of( post( 'https://example.com/p', 'https://juanlentino.com/nope/' ) ) === 400, 'a target that resolves to no post is refused' );
$GLOBALS['__private'] = array( 42 );
ok( sn_status_of( post( 'https://example.com/p', $good_target ) ) === 400, 'a non-publicly-viewable target is refused — the inbox is not a draft oracle' );
$GLOBALS['__private'] = array();
ok( sn_status_of( post( 'https://example.com/p', $good_target ) ) === 202, 'control: the same target is accepted once it is public again' );

// ── the store refusing is surfaced, not swallowed ───────────────────────────
$GLOBALS['__record_result'] = 'invalid';
ok( sn_status_of( post( 'https://example.com/p', $good_target ) ) === 400, 'a store-level refusal becomes a 400, not a false 202' );
$GLOBALS['__record_result'] = 'exists';
ok( sn_status_of( post( 'https://example.com/p', $good_target ) ) === 202, 'a duplicate ping is still 202 — idempotent, per the spec' );
$GLOBALS['__record_result'] = 'created';

// ── target resolution is its own contract ───────────────────────────────────
ok( sn_cit_resolve_target( $good_target ) === 42, 'a trailing slash still resolves' );
ok( sn_cit_resolve_target( 'https://ELSEWHERE.com/x' ) === 0, 'a foreign origin resolves to nothing' );
ok( sn_cit_resolve_target( 'garbage' ) === 0, 'an unparseable target resolves to nothing' );

// ── discovery: the half that makes the inbox reachable ──────────────────────
ok( false !== strpos( sn_cit_endpoint_url(), '/wp-json/signal-noise/v1/webmention' ), 'the endpoint has a stable public URL' );
$GLOBALS['__singular'] = true; $GLOBALS['__queried'] = 42;
ok( sn_cit_should_advertise() === true, 'a publicly viewable singular page advertises the inbox' );
ob_start(); sn_cit_advertise_head(); $head = ob_get_clean();
ok( false !== strpos( $head, 'rel="webmention"' ), 'the head carries a rel=webmention link' );
ok( false !== strpos( $head, '/wp-json/signal-noise/v1/webmention' ), 'and it points at the real endpoint' );
$GLOBALS['__singular'] = false;
ok( sn_cit_should_advertise() === false, 'a non-singular view advertises nothing' );
ob_start(); sn_cit_advertise_head(); $none = ob_get_clean();
ok( '' === $none, 'and emits no markup at all' );
$GLOBALS['__singular'] = true; $GLOBALS['__private'] = array( 42 );
ok( sn_cit_should_advertise() === false, 'a non-public singular page does not advertise' );
$GLOBALS['__private'] = array();

/* ════════════════════════════════════════════════════════════════════════
 * v13.109.4 — the REGISTRATION contract, and discovery computed not literal
 *
 * The suite above exercises the handler by calling it directly, which is the
 * right way to test its branches but skips the layer that decides whether the
 * handler is reachable AT ALL. sn_cit_register_route() had never been called by
 * any test: the namespace, the route, the method allowlist and the deliberately
 * public permission_callback were entirely unpinned, so a refactor could move
 * the route, add GET, or "tighten" the permission callback and every assertion
 * above would still pass while discovery silently broke.
 *
 * The advertisement assertions were also matching a HARDCODED literal
 * ('/wp-json/signal-noise/v1/webmention'). A literal cannot catch drift: change
 * the constants and the head link moves, but a test looking for the old string
 * fails in a way that reads like a broken link rather than a moved one — and a
 * test looking for the NEW string would have to be edited to match, which is not
 * a test. Below, the expected URL is COMPUTED from the same constants the
 * emitter uses, so the two cannot disagree.
 * ════════════════════════════════════════════════════════════════════════ */

$GLOBALS['__routes'] = array();
if ( ! function_exists( 'register_rest_route' ) ) {
	function register_rest_route( $ns, $route, $args = array() ) {
		$GLOBALS['__routes'][] = array( 'ns' => $ns, 'route' => $route, 'args' => $args );
		return true;
	}
}

sn_cit_register_route();
ok( 1 === count( $GLOBALS['__routes'] ), 'sn_cit_register_route() registers exactly one route' );
$reg = $GLOBALS['__routes'][0];

ok( 'signal-noise/v1' === $reg['ns'], 'the route lives in the signal-noise/v1 namespace' );
ok( '/webmention' === $reg['route'], 'and its path is /webmention' );
// POST only. A receiver that also answered GET would leak inbox existence to
// crawlers and invite drive-by probing of the target resolver.
ok( 'POST' === $reg['args']['methods'], 'it accepts POST and nothing else' );
ok( false === strpos( (string) $reg['args']['methods'], 'GET' ), '...GET is not in the method list' );
// Public BY PROTOCOL NECESSITY (see the file docblock). Pinned deliberately so
// that a future "harden the endpoints" sweep has to change this line on purpose
// rather than silently making the inbox unreachable to every sender on the web.
ok( '__return_true' === $reg['args']['permission_callback'], 'the permission callback is public by protocol necessity, and that is pinned on purpose' );
ok( true === $reg['args']['args']['source']['required'], 'source is declared required' );
ok( true === $reg['args']['args']['target']['required'], 'target is declared required' );

// ── one error vocabulary (v13.109.5) ───────────────────────────────────────
// Before this, the endpoint spoke TWO error shapes, both 400: core's
// {code, message, data:{status}} for a param-level rejection, and a bare
// {error: "..."} from the handler with no machine-readable code, so a sender
// could not branch on the reason without string-matching English. Handler
// refusals are WP_Error now; the human-readable strings are unchanged.
$cases = array(
	array( '',                              $good_target,                        'sn_cit_missing_params',        'source and target are both required' ),
	array( 'not-a-url',                     $good_target,                        'sn_cit_invalid_source',        'source must be an absolute http(s) URL' ),
	array( $good_target,                    $good_target,                        'sn_cit_source_equals_target',  'source and target must differ' ),
	array( 'https://juanlentino.com/other/', $good_target,                       'sn_cit_source_not_offsite',    'source must be off-site' ),
	array( 'https://internal.local/p',      $good_target,                        'sn_cit_source_unreachable',    'source host is not reachable from this site' ),
	array( 'https://example.com/p',         'https://elsewhere.com/page',        'sn_cit_target_not_found',      'target is not a publicly viewable resource on this site' ),
);
foreach ( $cases as $c ) {
	list( $src, $tgt, $code, $msg ) = $c;
	$r  = post( $src, $tgt );
	$is = sn_is_wp_error( $r );
	// Short-circuit on $is: if the shape ever reverts to a bare response, the
	// accessor calls below would FATAL and kill the suite mid-run, hiding every
	// later assertion. A crash is not a refutation -- these must report.
	ok( $is, "refusal is a WP_Error, not a bare string body: $code" );
	ok( 400 === sn_status_of( $r ), "...still 400, unchanged: $code" );
	ok( $is && $code === $r->get_error_code(), "...carrying the named code $code" );
	ok( $is && $msg === $r->get_error_message(), "...and the original human string, verbatim: $code" );
}

// The seventh refusal is store-level and needs the recorder to say so.
$GLOBALS['__record_result'] = 'invalid';
$r7 = post( 'https://example.com/p', $good_target );
ok( sn_is_wp_error( $r7 ) && 'sn_cit_not_recorded' === $r7->get_error_code(), 'a store-level refusal is sn_cit_not_recorded' );
ok( 400 === sn_status_of( $r7 ), '...and is still a 400, not a false 202' );
$GLOBALS['__record_result'] = 'created';

// Every code is distinct: two conditions sharing one code is the same failure
// as no code at all -- the sender still cannot tell them apart.
$codes = array_map( static function ( $c ) { return $c[2]; }, $cases );
$codes[] = 'sn_cit_not_recorded';
ok( count( $codes ) === count( array_unique( $codes ) ), 'every refusal condition has its OWN code (' . count( $codes ) . ' distinct)' );
// Prefix matches the module, which is the convention the sibling public
// endpoint follows (sn_prov_bad_sig in inc/provenance-webhook.php).
$prefixed = array_filter( $codes, static function ( $c ) { return 0 === strpos( $c, 'sn_cit_' ); } );
ok( count( $prefixed ) === count( $codes ), '...and every code carries the module prefix sn_cit_' );

// The accept path is untouched: still a WP_REST_Response, still 202.
$accepted = post( 'https://example.com/p', $good_target );
ok( ! sn_is_wp_error( $accepted ), 'the ACCEPT path is still a response, not an error' );
ok( 202 === sn_status_of( $accepted ), '...and still 202' );

// PARAM-LEVEL is core's and stays core's. `required => true` below means a real
// HTTP POST with no params never reaches the handler: the REST server answers
// first with rest_missing_callback_param. That code is NOT ours to rename, so
// what is pinned here is the declaration that produces it.
ok( true === $reg['args']['args']['source']['required'], 'source stays declared required, so core still answers rest_missing_callback_param before the handler' );
ok( true === $reg['args']['args']['target']['required'], '...and target likewise' );

// ── discovery, computed from the constants rather than a literal ────────────
$expected_url = rest_url( SN_CIT_REST_NS . SN_CIT_REST_ROUTE );
ok( $expected_url === sn_cit_endpoint_url(), 'sn_cit_endpoint_url() is exactly rest_url(ns . route) — no second spelling of the path' );

$GLOBALS['__singular'] = true; $GLOBALS['__queried'] = 42; $GLOBALS['__private'] = array();
ob_start(); sn_cit_advertise_head(); $head2 = ob_get_clean();
ok( false !== strpos( $head2, 'href="' . esc_url( $expected_url ) . '"' ), 'the <link rel=webmention> href equals the COMPUTED endpoint URL, so markup and route cannot drift' );
ok( false !== strpos( $head2, 'href="' . esc_url( rest_url( $reg['ns'] . $reg['route'] ) ) . '"' ), '...and equals the URL built from the REGISTERED namespace + route, closing the loop' );

// The Link header is the other half of discovery and must name the same URL.
ok( function_exists( 'sn_cit_advertise_header' ), 'the Link-header half exists' );

/* ── NEGATIVE CONTROLS ───────────────────────────────────────────────────
   The registration assertions must be able to fail. A stub that recorded
   nothing would let every one of them pass vacuously on an empty array. */
ok( ! empty( $GLOBALS['__routes'][0]['args'] ), 'NEGATIVE CONTROL: the recorder captured real args — an empty capture would pass the shape checks vacuously' );
$fake = array( 'ns' => 'other/v2', 'route' => '/elsewhere', 'args' => array( 'methods' => 'GET, POST' ) );
ok( 'signal-noise/v1' !== $fake['ns'] && false !== strpos( $fake['args']['methods'], 'GET' ),
	'...and the same checks reject a moved route that also answers GET' );

/* ── 2026-10-16 audit: the flood limits ───────────────────────────────────
   10 claims per IP per hour, 20 per source host per day, and a 429 once the
   store says the unverified inbox is full. burst() keeps the buckets between
   calls, unlike post() above. */
function burst( $source, $ip ) { $_SERVER['REMOTE_ADDR'] = $ip; return sn_cit_handle_webmention( new Fake_Request( array( 'source' => $source, 'target' => 'https://juanlentino.com/notes/x/' ) ) ); }
$GLOBALS['__transients'] = array();
$codes = array();
for ( $i = 1; $i <= 11; $i++ ) { $codes[] = sn_status_of( burst( "https://ip-flood-$i.example/p", '198.51.100.1' ) ); }
ok( array_fill( 0, 10, 202 ) === array_slice( $codes, 0, 10 ), 'ten claims from one IP in an hour are accepted' );
$r = burst( 'https://ip-flood-12.example/p', '198.51.100.1' );
ok( 429 === $codes[10] && 429 === sn_status_of( $r ) && 'sn_cit_rate_limited_ip' === $r->get_error_code(), 'the eleventh from that IP is a named 429' );
ok( 202 === sn_status_of( burst( 'https://ip-flood-13.example/p', '198.51.100.2' ) ), 'a different IP is not affected' );
$GLOBALS['__transients'] = array();
$GLOBALS['__recorded']   = array();
$ok = 0;
for ( $i = 1; $i <= 21; $i++ ) { $r = burst( "https://spam.example/p$i", '192.0.2.' . $i ); $ok += 202 === sn_status_of( $r ) ? 1 : 0; }
ok( 20 === $ok && 429 === sn_status_of( $r ) && 'sn_cit_rate_limited_host' === $r->get_error_code(), 'twenty claims from one source host in a day are accepted, the twenty-first is a named 429, from fresh IPs' );
ok( 20 === count( $GLOBALS['__recorded'] ), '...and the refused one wrote nothing' );
ok( 202 === sn_status_of( burst( 'https://SPAM2.example/p', '192.0.2.200' ) ), 'another source host is not affected' );
$GLOBALS['__transients'] = array();
$GLOBALS['__record_result'] = 'capped';
$r = post( 'https://example.com/p', $good_target );
ok( 429 === sn_status_of( $r ) && 'sn_cit_inbox_full' === $r->get_error_code() && 'the citation inbox takes no new claim right now; try again later' === $r->get_error_message(), 'a store at the unverified cap answers a named 429, not a 400 and not a false 202' );
$GLOBALS['__record_result'] = 'created';
$GLOBALS['__transients'] = array( 'sn_cit_rl_' . md5( 'ip|198.51.100.9' ) => array( 'n' => 10, 'until' => time() - 1 ) );
ok( 202 === sn_status_of( burst( 'https://late.example/p', '198.51.100.9' ) ), 'an expired window lets the sender back in' );

/* ── the source is another site ───────────────────────────────────────────── */
foreach ( array( 'http://juanlentino.com/other/', 'https://www.juanlentino.com/', 'https://JuanLentino.com./other/', 'https://juanlentino.com:8443/other/', 'http://WWW.juanlentino.com.:8080/' ) as $own ) {
	$r = post( $own, $good_target );
	ok( 400 === sn_status_of( $r ) && 'sn_cit_source_not_offsite' === $r->get_error_code(), "the site's own host is not a source: $own" );
}
foreach ( array( 'https://notjuanlentino.com/p', 'https://notes.juanlentino.com/p', 'https://juanlentino.com.example/p', 'https://wwwjuanlentino.com/p' ) as $other ) {
	ok( 202 === sn_status_of( post( $other, $good_target ) ), "another host is: $other" );
}

/* ── the request asks no name server ──────────────────────────────────────── */
$GLOBALS['__looked_up'] = array();
ok( 202 === sn_status_of( post( 'https://slow.example/p', $good_target ) ) && array() === $GLOBALS['__looked_up'], 'a name is accepted as it is: the hourly check looks it up' );
foreach ( array( '127.0.0.1', '10.0.0.5', '127.0.0.1.', '2130706433', '0x7F.1', '[::1]', '[fd00::1]', 'localhost', 'LOCALHOST.', 'app.localhost', 'printer.local', 'db.internal', 'intranet', 'bücher.example', 'a..example' ) as $private ) {
	$r = post( "http://$private/p", $good_target );
	ok( 400 === sn_status_of( $r ) && 'sn_cit_source_unreachable' === $r->get_error_code() && array() === $GLOBALS['__recorded'], "refused at once: $private" );
}
foreach ( array( '203.0.113.80', 'abc.de', '0xcafe.example', 'xn--bcher-kva.example', 'my_blog.example', '9gag.example' ) as $public ) {
	ok( 202 === sn_status_of( post( "http://$public/p", $good_target ) ), "accepted: $public" );
}

/* ── a host's budget counts the claims that took a place ──────────────────── */
/** Twenty-five claims for one host from fresh addresses, then one good one: its status. */
function after_25( $target, $result ) {
	$GLOBALS['__transients'] = array();
	$GLOBALS['__object_cache'] = is_array( $GLOBALS['__object_cache'] ) ? array() : null;
	for ( $i = 1; $i <= 26; $i++ ) {
		$_SERVER['REMOTE_ADDR'] = "192.0.2.$i";
		$GLOBALS['__record_result'] = 26 === $i ? 'created' : $result;
		$r = sn_cit_handle_webmention( new Fake_Request( array( 'source' => "https://blog.example/p$i", 'target' => 26 === $i ? 'https://juanlentino.com/notes/x/' : $target ) ) );
	}
	return sn_status_of( $r );
}
foreach ( array( 'transients' => null, 'a persistent object cache' => array() ) as $where => $cache ) {
	$GLOBALS['__object_cache'] = $cache;
	ok( 202 === after_25( 'https://juanlentino.com/nope/', 'created' ), "$where: a claim for a page that is not here leaves the host's budget alone" );
	ok( 202 === after_25( $good_target, 'exists' ), "$where: so does a claim that is known already" );
	ok( 202 === after_25( $good_target, 'capped' ), "$where: and one that found the inbox full" );
	ok( 429 === after_25( $good_target, 'created' ), "$where: twenty-five that were recorded use it up" );

	$GLOBALS['__object_cache']  = $cache;
	$GLOBALS['__transients']    = array();
	$GLOBALS['__recorded']      = array();
	$GLOBALS['__record_result'] = 'exists';
	$GLOBALS['__in_flight']     = 39;
	burst( 'https://busy.example/p40', '192.0.2.40' );
	ok( 20 === count( $GLOBALS['__recorded'] ), "$where: of forty claims in flight at once, twenty reach the store" );
	$GLOBALS['__record_result'] = 'created';
	$codes = array();
	for ( $i = 1; $i <= 21; $i++ ) { $codes[] = sn_status_of( burst( "https://busy.example/new$i", "203.0.113.$i" ) ); }
	ok( array_merge( array_fill( 0, 20, 202 ), array( 429 ) ) === $codes, "$where: ...and when none of the forty took a place, the whole budget is there" );
}

/* ── one number for each request ──────────────────────────────────────────── */
$GLOBALS['__object_cache'] = array();
$GLOBALS['__transients']   = array();
$GLOBALS['__overlap']      = true;
$codes = array();
for ( $i = 1; $i <= 12; $i++ ) { $codes[] = sn_status_of( burst( "https://overlap-$i.example/p", '198.51.100.20' ) ); }
ok( array_merge( array_fill( 0, 10, 202 ), array( 429, 429 ) ) === $codes, 'with a persistent object cache, twelve claims that overlap are numbered by the cache: ten pass' );
$codes = array();
for ( $i = 1; $i <= 22; $i++ ) { $codes[] = sn_status_of( burst( "https://one-host.example/p$i", '198.51.100.' . ( 100 + $i ) ) ); }
ok( array_merge( array_fill( 0, 20, 202 ), array( 429, 429 ) ) === $codes && array() === $GLOBALS['__transients'], '...and twenty of twenty-two for one source host, with no transient written' );
$window = time() - 1000; // its second window began a thousand seconds ago.
sn_cit_rate_hit( 'edge', 1, $window );
ok( str_ends_with( array_key_last( $GLOBALS['__object_cache'] ), '_1' ), 'a number belongs to one window: its key carries the index' );
ok( abs( $window - 1000 - $GLOBALS['__cache_ttl'] ) < 60, '...and it is kept for the rest of that window' );
$GLOBALS['__overlap']       = false;
$GLOBALS['__cache_no_incr'] = true;
$codes = array();
for ( $i = 1; $i <= 12; $i++ ) { $codes[] = sn_status_of( burst( "https://no-incr-$i.example/p", '198.51.100.21' ) ); }
ok( 429 === end( $codes ) && array() !== $GLOBALS['__transients'], 'a cache that cannot count falls back to the transient' );
$GLOBALS['__cache_no_incr'] = false;
$GLOBALS['__object_cache']  = null;

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
