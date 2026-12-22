<?php
/**
 * Tests: a signed-out request that names an author reaches the main query as
 * core's own not-found query, on every address form and for every value.
 *
 * Runs core's REAL WP::parse_request() and WP::send_headers() (class-wp.php, in
 * a namespace so header() is recorded) with inc/security-headers.php registered
 * on core's real hook API. The rewrite rules are a short list in the form
 * WordPress writes for /notes/%postname%/.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/author-query-on-core.php
 *
 * @package SignalNoiseTools
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
if ( ! is_readable( "$inc/class-wp.php" ) || ! is_readable( "$inc/plugin.php" ) ) {
	echo "FAIL: core's class-wp.php and plugin.php are not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n\nResult: 0 passed, 1 failed.\n";
	exit( 1 );
}
require_once "$inc/plugin.php"; // Core's hooks: add_filter(), apply_filters(), do_action_ref_array().

function home_url( $path = '' ) { return 'https://example.com' . $path; }
function is_admin() { return false; }
function is_singular() { return false; }
function is_user_logged_in() { return $GLOBALS['aq_signed_in']; }
function get_post_types( $args = array(), $output = 'names' ) { return array(); }
function get_taxonomies( $args = array(), $output = 'names' ) { return array(); }
function wp_resolve_numeric_slug_conflicts( $vars ) { return $vars; }
function get_option( $key ) { return array( 'html_type' => 'text/html', 'blog_charset' => 'UTF-8' )[ $key ] ?? false; }
function wp_get_nocache_headers() { return array( 'Cache-Control' => 'no-store' ); }
/** As core's WP_MatchesMapRegex: $matches[N] in a rule's query becomes the matched part of the path. */
function aq_match_map( $query, array $parts ) {
	return preg_replace_callback( '(\$matches\[([0-9]+)\])', static function ( $m ) use ( $parts ) { return urlencode( $parts[ (int) $m[1] ] ?? '' ); }, $query );
}

eval( 'namespace snwp;
function header( $h ) { $GLOBALS["aq_headers"][] = $h; }
function status_header( $c ) { $GLOBALS["aq_status"] = $c; }
function headers_sent() { return false; }
class WP_MatchesMapRegex { static function apply( $query, $parts ) { return \aq_match_map( $query, $parts ); } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- recorders in the class's namespace.
$src = str_replace( '#[AllowDynamicProperties]', '#[\AllowDynamicProperties]', (string) file_get_contents( "$inc/class-wp.php" ) );
eval( 'namespace snwp; ' . preg_replace( '/^<\?php/', '', $src, 1 ) ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- core's WP class, namespaced.
require __DIR__ . '/../inc/security-headers.php';

$GLOBALS['wp_rewrite'] = new class() {
	public $index                  = 'index.php';
	public $use_verbose_page_rules = false;
	public function wp_rewrite_rules() {
		return array(
			'^wp-json/(.*)?'                              => 'index.php?rest_route=/$matches[1]',
			'(feed|rdf|rss|rss2|atom|json)/?$'            => 'index.php?&feed=$matches[1]',
			'notes/author/([^/]+)/(feed|rdf|rss|rss2|atom|json)/?$' => 'index.php?author_name=$matches[1]&feed=$matches[2]',
			'notes/author/([^/]+)/page/?([0-9]{1,})/?$'   => 'index.php?author_name=$matches[1]&paged=$matches[2]',
			'notes/author/([^/]+)/?$'                     => 'index.php?author_name=$matches[1]',
			'tag/([^/]+)/?$'                              => 'index.php?tag=$matches[1]',
			'notes/([^/]+)(?:/([0-9]+))?/?$'              => 'index.php?name=$matches[1]&page=$matches[2]',
			'(.?.+?)(?:/([0-9]+))?/?$'                    => 'index.php?pagename=$matches[1]&page=$matches[2]',
		);
	}
};

/** One request through core's parser: the WP object, holding the vars the main query gets. */
function aq_request( $path, array $get = array(), array $post = array(), $signed_in = false ) {
	$_GET  = $get;
	$_POST = $post;
	$_SERVER['REQUEST_URI']  = $path;
	$_SERVER['PHP_SELF']     = '/index.php';
	$GLOBALS['aq_signed_in'] = $signed_in;
	$wp = new snwp\WP();
	$wp->add_query_var( 'rest_route' ); // Core adds it in rest_api_init().
	$wp->parse_request();
	return $wp;
}

$not_found = array( 'error' => '404' );
$values    = array( 'someone', 'no-one', '1', '999', '0', '', array( 'someone' ) );
$pages     = array( 'a note' => '/notes/a-note/', 'a page' => '/about/', 'the front page' => '/', 'a tag page' => '/tag/audio/', 'the site feed' => '/feed/' );

echo "Group: signed out, every address form and every value\n";
foreach ( array( 'author', 'author_name' ) as $var ) {
	foreach ( $pages as $label => $path ) {
		$other = array();
		foreach ( $values as $value ) {
			if ( $not_found !== aq_request( $path, array( $var => $value ) )->query_vars ) { $other[] = json_encode( $value ); }
			if ( $not_found !== aq_request( $path, array(), array( $var => $value ) )->query_vars ) { $other[] = 'form body ' . json_encode( $value ); }
		}
		ok( array() === $other, "$var on $label is core's not-found query" . ( $other ? ', not for: ' . implode( ', ', $other ) : '' ) );
	}
}
ok( $not_found === aq_request( '/', array( 's' => 'note', 'author_name' => 'someone' ) )->query_vars, 'so is a search with the parameter' );
foreach ( array( 'the author archive' => '', 'its second page' => 'page/2/', 'its feed' => 'feed/' ) as $label => $tail ) {
	ok( $not_found === aq_request( "/notes/author/someone/$tail" )->query_vars && $not_found === aq_request( "/notes/author/no-one/$tail" )->query_vars, "$label is core's not-found query for any name" );
}
foreach ( array( '', '0' ) as $route ) {
	ok( $not_found === aq_request( '/notes/a-note/', array( 'rest_route' => $route, 'author' => '1' ) )->query_vars, "rest_route=$route names no REST route, so the request is an ordinary one" );
}

echo "\nGroup: what core sends for it\n";
$wp = aq_request( '/notes/a-note/', array( 'author_name' => 'someone' ) );
$GLOBALS['aq_status']  = 200;
$GLOBALS['aq_headers'] = array();
$wp->send_headers();
ok( 404 === $GLOBALS['aq_status'], 'status 404' );
ok( in_array( 'Cache-Control: no-store', $GLOBALS['aq_headers'], true ), "core's no-cache headers" );
ok( in_array( 'Content-Type: text/html; charset=UTF-8', $GLOBALS['aq_headers'], true ), 'an HTML answer' );

echo "\nGroup: requests that pass through unchanged\n";
ok( 'a-note' === ( aq_request( '/notes/a-note/' )->query_vars['name'] ?? '' ), 'a note without the parameter' );
ok( 'someone' === ( aq_request( '/notes/author/someone/', array(), array(), true )->query_vars['author_name'] ?? '' ), 'the author archive, signed in' );
ok( '1' === ( aq_request( '/', array( 'author' => '1' ), array(), true )->query_vars['author'] ?? '' ), 'the parameter, signed in' );
$rest = array( 'author' => '1', 'rest_route' => '/wp/v2/posts' );
ok( $rest == aq_request( '/wp-json/wp/v2/posts', array( 'author' => '1' ) )->query_vars && $rest == aq_request( '/', $rest )->query_vars, 'a REST request, in both address forms' );
add_filter( 'sn_security_block_author_enum', static function () { return false; } );
ok( 'someone' === ( aq_request( '/notes/author/someone/' )->query_vars['author_name'] ?? '' ), 'every request while sn_security_block_author_enum is false' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
