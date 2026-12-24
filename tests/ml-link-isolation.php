<?php
/**
 * The link graph (v10.83.0): inc/ml-link-isolation.php and
 * inc/ml-link-graph-paths.php. How many published notes and pages link to
 * each one.
 *
 * THE CORRECTNESS STORY IS ENTIRELY IN THE HREF NORMALISER. `/notes/foo/`,
 * `/notes/foo` and `https://juanlentino.com/notes/foo/?utm=x#section` are the
 * same target. Get that wrong in the strict direction and every note reads as
 * isolated; get it wrong in the loose direction and nothing does. Both
 * failures are quiet, which is why the normaliser is pinned case by case
 * below rather than only through the graph.
 *
 * @since plugin v10.83.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

error_reporting( E_ALL );
$GLOBALS['__php_errors'] = array();
set_error_handler( function ( $no, $str, $file, $line ) {
	$GLOBALS['__php_errors'][] = "$str @ $file:$line";
	return true;
} );

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code = $code; $this->message = $message; $this->data = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_data() { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $x ) { return $x instanceof WP_Error; } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }
$GLOBALS['__test_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['__test_actions'][ $tag ][] = $cb; return true; }
}
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://juanlentino.com' . $p; } }
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://juanlentino.com/wp-admin/' . $p; } }

function tf_post( $id, $status, $slug, $content, $title = null ) {
	$p = new stdClass();
	$p->ID           = $id;
	$p->post_title   = $title ?? "Post $id";
	$p->post_name    = $slug;
	$p->post_status  = $status;
	$p->post_type    = 'post';
	$p->post_content = $content;
	return $p;
}

$link = function ( $href, $text = 'x' ) { return '<p>See <a href="' . $href . '">' . $text . '</a>.</p>'; };

$GLOBALS['__posts'] = array();
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args ) {
		$out = array();
		$want = (array) ( $args['post_status'] ?? array( 'publish' ) );
		foreach ( $GLOBALS['__posts'] as $p ) {
			if ( $p->post_type !== ( $args['post_type'] ?? 'post' ) ) { continue; }
			if ( ! in_array( $p->post_status, $want, true ) ) { continue; }
			$out[] = $p;
		}
		$cap = (int) ( $args['posts_per_page'] ?? -1 );
		return $cap > 0 ? array_slice( $out, 0, $cap ) : $out;
	}
}

require_once __DIR__ . '/lib/wp-html-api.php'; // core's real HTML API: the code under test reads markup through it.
require __DIR__ . '/../inc/ml-kernel.php';
require __DIR__ . '/../inc/corpus-inspect.php';
require __DIR__ . '/../inc/ml-link-isolation.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "The link graph: where a link points, and which notes link to which (v10.83.0)\n\n";

/* ══════════════════════════════════════════════════════════════════
 * 1. THE NORMALISER — where all the correctness lives
 * ══════════════════════════════════════════════════════════════════ */

$same = array(
	'https://juanlentino.com/notes/foo/'            => 'absolute, trailing slash',
	'https://juanlentino.com/notes/foo'             => 'absolute, no trailing slash',
	'http://juanlentino.com/notes/foo/'             => 'absolute over http',
	'//juanlentino.com/notes/foo/'                  => 'protocol-relative',
	'/notes/foo/'                                   => 'root-relative',
	'/notes/foo'                                    => 'root-relative, no slash',
	'https://juanlentino.com/notes/foo/?utm=x'      => 'query string ignored',
	'https://juanlentino.com/notes/foo/#section-2'  => 'fragment ignored',
	'https://juanlentino.com/notes/foo/?a=1#b'      => 'query AND fragment ignored',
	'https://JUANLENTINO.COM/notes/FOO/'            => 'host and path case-folded',
);
foreach ( $same as $href => $why ) {
	ok( '/notes/foo' === snt_ml_link_target_path( $href ), "normalises to '/notes/foo': $why" );
}

// External and non-target hrefs must resolve to nothing at all.
$none = array(
	'https://example.com/notes/foo/' => 'a DIFFERENT host is not an internal link',
	'https://example.com/foo'        => 'external, short path',
	'mailto:hi@example.com'          => 'mailto',
	'tel:+15551234'                  => 'tel',
	'#section-2'                     => 'a pure fragment is a same-page jump, not a link to a note',
	'javascript:void(0)'             => 'javascript: pseudo-URL',
	''                               => 'empty href',
	'/'                              => 'the site root is not a note',
	'https://juanlentino.com/'       => 'the absolute site root is not a note',
);
foreach ( $none as $href => $why ) {
	ok( '' === snt_ml_link_target_path( $href ), "resolves to nothing: $why" );
}

/* ══════════════════════════════════════════════════════════════════
 * 2. 2026-10-22: PAGES JOIN THE GRAPH (inbound counts per URL)
 * ══════════════════════════════════════════════════════════════════ */

require_once __DIR__ . '/../inc/path-join-key.php';
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $p ) {
		if ( ! is_object( $p ) ) {
			$id = (int) $p;
			$p  = null;
			foreach ( $GLOBALS['__posts'] as $q ) {
				if ( (int) $q->ID === $id ) { $p = $q; }
			}
		}
		if ( ! $p ) { return ''; }
		return isset( $p->url ) ? $p->url : 'https://juanlentino.com/notes/' . $p->post_name . '/';
	}
}
function tf_page( $id, $path, $content, $title = null ) {
	$p = tf_post( $id, 'publish', basename( rtrim( $path, '/' ) ), $content, $title );
	$p->post_type = 'page';
	$p->url       = 'https://juanlentino.com' . $path;
	return $p;
}
$GLOBALS['__posts'] = array(
	// A note links the /about/uses page and a TAG archive whose last segment is also "uses".
	1  => tf_post( 1, 'publish', 'gear', $link( '/about/uses/' ) . $link( '/tag/uses/' ) ),
	// A note whose slug collides with a page's last segment: path matching keeps them apart.
	2  => tf_post( 2, 'publish', 'now', '<p>none</p>' ),
	3  => tf_post( 3, 'publish', 'linked-by-page', '<p>none</p>' ),
	20 => tf_page( 20, '/about/uses/', '<p>none</p>' ),
	21 => tf_page( 21, '/now/', $link( '/notes/linked-by-page/' ) . $link( 'https://juanlentino.com/provenance/as-substrate' ) ),
	22 => tf_page( 22, '/provenance/as-substrate/', '<p>none</p>' ),
	23 => tf_page( 23, '/sobre-mi/', $link( '/now/' ) ),
	24 => tf_post( 24, 'draft', 'draft-src', $link( '/about/uses/' ) ),
);
$ib = snt_ml_inbound_by_path();
ok( 1 === ( $ib['/about/uses']['inbound'] ?? null ) && array( 1 ) === ( $ib['/about/uses']['linked_from'] ?? null ), 'a page is a TARGET: /about/uses counts the note that links it, and a draft source does not count' );
ok( 1 === ( $ib['/notes/linked-by-page']['inbound'] ?? null ) && array( '/now' ) === ( $ib['/notes/linked-by-page']['linked_from_paths'] ?? null ), 'a page is a SOURCE: a note linked only from /now has one inbound link, named by path' );
ok( 1 === ( $ib['/provenance/as-substrate']['inbound'] ?? null ), 'a /provenance child is reached by its full path, absolute link without a slash' );
ok( 1 === ( $ib['/now']['inbound'] ?? null ) && 0 === ( $ib['/notes/now']['inbound'] ?? null ), 'the page /now and the note /notes/now are two nodes: the Spanish twin\'s link lands on the page only' );
ok( 0 === ( $ib['/notes/gear']['inbound'] ?? null ) && isset( $ib['/sobre-mi'] ), 'every published note and page is a node, a zero is a real zero' );
ok( ! isset( $ib['/notes/draft-src'] ) && ! isset( $ib['/tag/uses'] ), 'drafts and tag archives are not nodes' );

/* ══════════════════════════════════════════════════════════════════
 * 3. THE MODULE: NO HOOKS, NO NETWORK
 * ══════════════════════════════════════════════════════════════════ */

$module = file_get_contents( __DIR__ . '/../inc/ml-link-isolation.php' );
ok( false === strpos( $module, 'add_action' ) && false === strpos( $module, 'add_filter' ),
	'the module registers NO hooks — it cannot fire on a reader request' );
ok( false === stripos( $module, 'wp_remote' ) && false === stripos( $module, 'openai' ) && false === stripos( $module, 'anthropic' ),
	'NO NEW MODEL and no network: this is corpus arithmetic, the ML family standing never' );

ok( array() === $GLOBALS['__php_errors'],
	'no PHP notices, warnings or deprecations: ' . implode( ' | ', $GLOBALS['__php_errors'] ) );


// ─── v13.65.0: the graph is pure and inbound counts join by path ───
echo "\nGroup: v13.65.0 link graph + inbound_by_path\n";
$g = snt_ml_link_graph( array(
	tf_post( 1, 'publish', 'alpha', '<a href="/notes/beta/">b</a> <a href="https://juanlentino.com/notes/beta/">b again</a> <a href="/notes/alpha/">self</a>' ),
	tf_post( 2, 'publish', 'beta',  '<a href="/notes/alpha/">a</a> <a href="/notes/nope/">gone</a>' ),
	tf_post( 3, 'publish', 'gamma', '' ),
	tf_post( 4, 'publish', 'delta', '<a href="https://example.com/notes/gamma/">g</a>' ),
	tf_post( 5, 'publish', 'epsilon', '<a href="https://juanlentino.com/notes/delta/">d</a>' ),
	tf_post( 6, 'publish', 'zeta', '<a href="/notes/delta">d</a>' ),
), 'juanlentino.com' );
ok( 1 === $g['beta']['inbound'] && array( 1 ) === $g['beta']['linked_from'], 'two links from one source count ONCE; linked_from names the source post' );
ok( 1 === $g['alpha']['inbound'] && 1 === $g['alpha']['outbound'], 'a self-link is not an edge in either direction' );
ok( 0 === $g['gamma']['inbound'] && 0 === $g['gamma']['outbound'] && 1 === $g['beta']['outbound'], 'a link to a non-note is not an edge; gamma is isolated' );
ok( 0 === $g['delta']['outbound'], 'a link to another host is not an edge, even when its path names a note' );
ok( 2 === $g['delta']['inbound'] && array( 5, 6 ) === $g['delta']['linked_from'], 'two notes that link the same one count twice, by an absolute and by a relative link' );
ok( array() === snt_ml_link_graph( array(), 'juanlentino.com' ), 'no notes: an empty graph' );
if ( ! function_exists( 'get_permalink' ) ) { function get_permalink( $id ) { return 'https://juanlentino.com/notes/' . array( 1 => 'alpha', 2 => 'beta', 3 => 'gamma' )[ $id ] . '/'; } }
if ( ! function_exists( 'sn_path_join_key' ) ) { require_once __DIR__ . '/../inc/path-join-key.php'; }
$GLOBALS['__posts'] = array( tf_post( 1, 'publish', 'alpha', '<a href="/notes/beta/">b</a>' ), tf_post( 2, 'publish', 'beta', '' ), tf_post( 3, 'publish', 'gamma', '' ) );
$by = snt_ml_inbound_by_path();
ok( array( '/notes/alpha', '/notes/beta', '/notes/gamma' ) === array_keys( $by ) && 1 === $by['/notes/beta']['inbound'] && 0 === $by['/notes/alpha']['inbound'], 'inbound_by_path: keyed by the weave join key (trailing slash stripped), counts from the same graph' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
