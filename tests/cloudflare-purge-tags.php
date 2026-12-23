<?php
/**
 * Guard: the answers WordPress builds carry the site's cache tags, and an
 * answer made for one reader is not stored (inc/cloudflare-purge-tags.php).
 *
 * The theme's two rules are stubbed with the shapes they have in its
 * inc/cache-headers-rules.php and inc/cache-headers-hooks.php.
 *
 * Run: php tests/cloudflare-purge-tags.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['f'] = array(); $GLOBALS['tagged'] = true; $GLOBALS['note'] = 0; $GLOBALS['singular'] = false; $GLOBALS['lists'] = false; $_COOKIE = array();
function add_filter( $h, $c, $p = 10, $a = 1 ) { $GLOBALS['f'][ $h ] = $c; $GLOBALS['at'][ $h ] = array( $p, $a ); }
function sn_cf_tagged() { return $GLOBALS['tagged']; }
function is_singular() { return $GLOBALS['singular']; }
function wp_get_nocache_headers() { return array( 'Cache-Control' => 'no-cache, must-revalidate, max-age=0, no-store, private', 'Last-Modified' => false ); }
function sn_edge_cache_note_id() { return $GLOBALS['note']; }
function sn_edge_cache_request_lists() { return $GLOBALS['lists']; }
function sn_edge_cache_tags( $kind, $note_id, $lists ) { return implode( ',', array_merge( array( 'sn-render' ), $note_id > 0 ? array( 'sn-note-' . $note_id ) : array(), 'machine' === $kind || $lists ? array( 'sn-lists' ) : array() ) ); }
class Server { public $sent = array(); function send_header( $k, $v ) { $this->sent[ $k ] = $v; } }

require __DIR__ . '/../inc/cloudflare-purge-tags.php';
$front = static fn( $h = array() ) => isset( $GLOBALS['f']['wp_headers'] ) ? $GLOBALS['f']['wp_headers']( $h ) : $h;
$rest  = static function ( $served = false ) { $s = new Server(); $r = isset( $GLOBALS['f']['rest_pre_serve_request'] ) ? $GLOBALS['f']['rest_pre_serve_request']( $served, null, null, $s ) : null; return array( $r, $s->sent ); };
$keep  = static fn( $send ) => isset( $GLOBALS['f']['rest_send_nocache_headers'] ) ? $GLOBALS['f']['rest_send_nocache_headers']( $send ) : $send;

ok( str_contains( file_get_contents( __DIR__ . '/../inc/cloudflare-purge.php' ), "require_once __DIR__ . '/cloudflare-purge-tags.php';" ), 'the plugin loads this file' );

echo "Group: the tags\n";
ok( 'sn-render,sn-lists' === ( $front()['Cache-Tag'] ?? '' ), 'a sitemap, a résumé file or a redirect: the site\'s tag and the lists\' tag' );
$GLOBALS['note'] = 7; $GLOBALS['singular'] = true;
ok( 'sn-render,sn-note-7' === ( $front()['Cache-Tag'] ?? '' ), 'an answer about one note (its Markdown copy, its redirect): the note\'s own tag, as its page' );
$GLOBALS['note'] = 0;
ok( 'sn-render' === ( $front()['Cache-Tag'] ?? '' ), 'an answer about a page: the site\'s tag, as its page' );
$GLOBALS['lists'] = true;
ok( 'sn-render,sn-lists' === ( $front()['Cache-Tag'] ?? '' ), 'an answer about a page that lists notes (its 304): both tags, as its page' );
$GLOBALS['lists'] = false;
$GLOBALS['singular'] = false;
ok( array( false, array( 'Cache-Tag' => 'sn-render,sn-lists' ) ) === $rest() && true === $rest( true )[0], 'a REST answer: the site\'s tag and the lists\' tag, and core still decides who serves it' );
ok( array( 5, 4 ) === ( $GLOBALS['at']['rest_pre_serve_request'] ?? null ), 'sent with the answer core has finished, so the ?_envelope form carries them too' );
ok( ! isset( $front()['Cache-Control'] ) && false === $keep( false ), 'an ordinary reader: no cache lifetime is added' );

echo "\nGroup: an answer made for one reader\n";
foreach ( array( 'wp-postpass_abc' => 'who opened a post with its password', 'comment_author_abc' => 'who left a comment', 'wordpress_logged_in_abc' => 'with a session' ) as $cookie => $who ) {
	$_COOKIE = array( 'other' => '1', $cookie => 'x' );
	ok( false !== strpos( (string) ( $front()['Cache-Control'] ?? '' ), 'no-store' ) && true === $keep( false ), "a reader $who: every page and REST answer leaves as no-store" );
}
ok( wp_get_nocache_headers() === array_intersect_key( $front( array( 'Cache-Control' => 'max-age=600, must-revalidate', 'Last-Modified' => 'Tue' ) ), wp_get_nocache_headers() ), 'whatever lifetime and date the answer had' );
$_COOKIE = array( 'sn_owner' => '1', 'my_wp-postpass_abc' => 'x' );
ok( array( 'Cache-Control' => 'max-age=600' ) === array_diff_key( $front( array( 'Cache-Control' => 'max-age=600' ) ), array( 'Cache-Tag' => 1 ) ) && false === $keep( false ), 'any other cookie: the answer keeps its lifetime' );
function nocache_headers() {}
$_COOKIE = array( 'wordpress_logged_in_abc' => 'x' );
ok( false === sn_cf_answer_no_store_last(), 'a login cookie alone registers no header callback' );
$_COOKIE = array();

echo "\nGroup: a route that writes its own Cache-Control, read as php-cgi sends it\n";
$cgi  = trim( (string) shell_exec( 'command -v php-cgi 2>/dev/null' ) );
$cgi  = '' !== $cgi ? $cgi : ( is_executable( dirname( PHP_BINARY ) . '/php-cgi' ) ? dirname( PHP_BINARY ) . '/php-cgi' : '' );
$boot = sys_get_temp_dir() . '/sn-cloudflare-purge-tags-' . getmypid() . '.php';
$sent = static function ( array $cookies, $body ) use ( $cgi, $boot ) {
	file_put_contents(
		$boot,
		'<?php define( "ABSPATH", "/" ); $_COOKIE = ' . var_export( $cookies, true ) . '; function add_filter() {}'
		// Core's own, as wp-includes/functions.php sends them.
		. 'function nocache_headers() { if ( headers_sent() ) { return; } header_remove( "Last-Modified" ); header( "Expires: Wed, 11 Jan 1984 05:00:00 GMT" ); header( "Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private" ); }'
		. 'require ' . var_export( dirname( __DIR__ ) . '/inc/cloudflare-purge-tags.php', true ) . ';'
		. 'header( "Cache-Control: public, max-age=300" ); header( "Last-Modified: Tue, 01 Dec 2026 00:00:00 GMT" ); header( "X-Robots-Tag: noindex" ); ' . $body
	);
	return explode( "\r\n\r\n", (string) shell_exec( escapeshellarg( $cgi ) . ' -d cgi.force_redirect=0 ' . escapeshellarg( $boot ) . ' 2>&1' ) )[0] . "\r\n";
};
if ( '' === $cgi ) {
	$ci = (string) getenv( 'CI' ); // Under CI a missing binary fails: a skipped header check there is a false green.
	ok( '' === $ci || 'false' === $ci, 'php-cgi is installed, so the sent headers can be read' );
} else {
	foreach ( array( 'with a body' => 'echo "the answer";', 'in pieces' => 'echo "a"; flush(); echo "b";', 'without a body' => 'http_response_code( 301 ); header( "Location: /x" );' ) as $how => $body ) {
		foreach ( array( 'wp-postpass_abc' => 'who opened a post with its password', 'comment_author_abc' => 'who left a comment' ) as $cookie => $who ) {
			$h = $sent( array( $cookie => 'x' ), $body );
			ok( 1 === substr_count( $h, 'Cache-Control:' ) && str_contains( $h, "Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private\r\n" ) && ! str_contains( $h, 'Last-Modified:' ) && str_contains( $h, "X-Robots-Tag: noindex\r\n" ), "a reader $who, an answer $how: no-store, and the route's other headers as they were" );
		}
		foreach ( array( 'no cookie' => array(), 'any other cookie' => array( 'sn_owner' => '1', 'my_wp-postpass_abc' => 'x' ), 'a login cookie alone' => array( 'wordpress_logged_in_abc' => 'x' ) ) as $who => $cookies ) {
			$h = $sent( $cookies, $body );
			ok( str_contains( $h, "Cache-Control: public, max-age=300\r\n" ) && str_contains( $h, 'Last-Modified: Tue' ) && str_contains( $h, "X-Robots-Tag: noindex\r\n" ) && ! str_contains( $h, 'Expires:' ), "$who, an answer $how: every header as the route wrote it" );
		}
	}
	unlink( $boot );
}

echo "\nGroup: a theme that does not tag\n";
$GLOBALS['tagged'] = false;
ok( array( 'A' => 'b' ) === $front( array( 'A' => 'b' ) ) && array( false, array() ) === $rest(), 'headers pass through as they are' );
$_COOKIE = array( 'wp-postpass_abc' => 'x' );
ok( false !== strpos( (string) ( $front()['Cache-Control'] ?? '' ), 'no-store' ) && true === $keep( false ), 'and an answer made for one reader is no-store all the same' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
