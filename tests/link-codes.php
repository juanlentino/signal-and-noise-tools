<?php
/**
 * Tests: coded links (inc/link-codes.php). /r/CODE serves the résumé page and
 * /cv/CODE the CV (200, no redirect) so the code survives email apps; the code
 * is read back out of the stored path, never stored apart. Owner request,
 * 2026-10-31.
 *
 * Run: php tests/link-codes.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
if ( ! defined( 'OBJECT' ) ) { define( 'OBJECT', 'OBJECT' ); }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
$GLOBALS['hooks'] = array();
function add_filter( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['hooks'][ $h ][] = $cb; }
function add_action( $h, $cb = null, $p = 10, $a = 1 ) { add_filter( $h, $cb, $p, $a ); }
function wp_unslash( $v ) { return $v; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function __( $s, $d = null ) { return $s; }
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function get_permalink( $p = 0 ) { return 'https://x.test/' . ( 3411 === $p ? 'cv' : 'resume' ) . '/'; }
$GLOBALS['titles'] = array( 1184 => 'Resume', 3411 => 'Curriculum vitae' );
function get_the_title( $p = 0 ) { return $GLOBALS['titles'][ $p ] ?? 'Press'; }
$GLOBALS['page'] = (object) array( 'ID' => 1184, 'post_status' => 'publish', 'post_password' => '' );
$GLOBALS['cv']   = array( 'cv' => (object) array( 'ID' => 3411 ) ); // the CV, published.
function sn_jsonresume_page( $slug ) { return 'resume' === $slug ? $GLOBALS['page'] : ( $GLOBALS['cv'][ $slug ] ?? null ); }
function get_page_by_path( $path ) { return $GLOBALS['under'][ $path ] ?? null; } // core's: a page in any state, or a file attached to one.
function is_post_publicly_viewable( $p ) { return 'publish' === $p->post_status; }
$GLOBALS['reader'] = 0; // the post the signed-in user may read.
function current_user_can( $cap, $id = 0 ) { return 'read_post' === $cap && $id === $GLOBALS['reader']; }
$root = dirname( __DIR__ );
require $root . '/inc/link-codes.php';

echo "\nGroup: the code, read out of a path\n";
foreach ( array( '/r/hera' => 'hera', '/r/hera/' => 'hera', '/r/ab' => 'ab', '/r/start-her-2' => 'start-her-2', '/r/' . str_repeat( 'a', 40 ) => str_repeat( 'a', 40 ) ) as $p => $want ) {
	ok( $want === sn_link_code_from_path( $p ), "$p -> $want" );
}
foreach ( array( '/r/a', '/r/' . str_repeat( 'a', 41 ), '/r/Hera', '/r/Bad_Code!', '/r/he.ra', '/r/hera/x', '/r/', '/r', '/rx/hera', '/resume/', '', '/R/hera', '/r/hera?x=1', '//r/hera', "/r/hera\nx" ) as $p ) {
	ok( '' === sn_link_code_from_path( $p ), "not a code: '$p'" );
}

echo "\nGroup: the Spanish CV's codes\n";
foreach ( array( '/cv/json-lee' => 'cv/json-lee', '/cv/hera' => 'cv/hera', '/cv/hera/' => 'cv/hera', '/cv/ab' => 'cv/ab', '/cv/start-her-2' => 'cv/start-her-2', '/cv/feeds' => 'cv/feeds', '/cv/newsfeed' => 'cv/newsfeed', '/cv/pages' => 'cv/pages', '/cv/page' => 'cv/page', '/cv/page/' => 'cv/page', '/cv/2026' => 'cv/2026', '/r/feed' => 'feed', '/r/json' => 'json' ) as $p => $want ) {
	ok( $want === sn_link_code_from_path( $p ), "$p -> $want" );
}
foreach ( array( '/cv/', '/cv', '/cv/a', '/cv/Hera', '/cv/hera/x', '/cvx/hera', '/cv/json-resume.json', '/cv/json', '/cv/json/', '/cv/feed/', '/cv/feed/rss2/', '/cv/rdf', '/cv/rss', '/cv/rss2/', '/cv/atom', '/cv/embed/', '/cv/trackback/', '/cv/page/2/', '/cv/page2/', '/cv/comment-page-3/', '/cv.md' ) as $p ) {
	ok( '' === sn_link_code_from_path( $p ), "not a code: '$p'" );
}
ok( array( 'page_id' => 3411 ) === sn_link_code_request( array( 'pagename' => 'cv/hera' ), '/cv/hera?utm_source=x' ), '/cv/hera asks WordPress for the Spanish CV itself' );
ok( array( 'pagename' => 'cv', 'feed' => 'feed' ) === sn_link_code_request( array( 'pagename' => 'cv', 'feed' => 'feed' ), '/cv/feed/' ), 'what WordPress answers under /cv/ stays as it is' );
ok( false === sn_link_code_no_redirect( 'https://x.test/cv/', '/cv/hera' ) && in_array( 'noindex', sn_link_code_robots( array(), '/cv/hera' ), true ) && 'noindex' === ( sn_link_code_headers( array(), '/cv/hera' )['X-Robots-Tag'] ?? '' ), 'no redirect, and noindex in the meta and in the header' );
ok( 'u' === sn_link_code_no_redirect( 'u', '/cv/' ) && array( 'x' ) === sn_link_code_robots( array( 'x' ), '/cv/' ) && array() === sn_link_code_headers( array(), '/cv/' ), 'the CV itself is untouched' );
$GLOBALS['under']['cv/prensa'] = (object) array( 'ID' => 9, 'post_status' => 'publish' ); // with a password or without.
ok( array( 'pagename' => 'cv/prensa' ) === sn_link_code_request( array( 'pagename' => 'cv/prensa' ), '/cv/prensa/' ) && array( 'x' ) === sn_link_code_robots( array( 'x' ), '/cv/prensa/' ) && 'u' === sn_link_code_no_redirect( 'u', '/cv/prensa' ), 'a page published under /cv/ is that page and not a code' );
foreach ( array( 'draft', 'private', 'future' ) as $status ) {
	$GLOBALS['under']['cv/ana'] = (object) array( 'ID' => 11, 'post_status' => $status );
	ok( sn_link_code_request( array( 'pagename' => 'cv/ana' ), '/cv/ana' ) === sn_link_code_request( array( 'pagename' => 'cv/zoe' ), '/cv/zoe' ) && 'cv/ana' === sn_link_code_requested( '/cv/ana' ) && 'noindex' === ( sn_link_code_headers( array(), '/cv/ana' )['X-Robots-Tag'] ?? '' ), "$status: a visitor gets the CV, as with any other code" );
	$GLOBALS['reader'] = 11;
	ok( array( 'pagename' => 'cv/ana' ) === sn_link_code_request( array( 'pagename' => 'cv/ana' ), '/cv/ana' ) && 'cv/zoe' === sn_link_code_requested( '/cv/zoe' ), "$status: who may read the page gets the page" );
	$GLOBALS['reader'] = 0;
}
$GLOBALS['under']['hera'] = (object) array( 'ID' => 10, 'post_status' => 'publish' );
ok( array( 'page_id' => 1184 ) === sn_link_code_request( array(), '/r/hera' ), 'a page of the site with a code\'s name leaves /r/ alone' );
unset( $GLOBALS['cv']['cv'] );
ok( array( 'pagename' => 'cv/hera' ) === sn_link_code_request( array( 'pagename' => 'cv/hera' ), '/cv/hera' ), 'no published CV: the normal 404, never the résumé' );
$GLOBALS['cv'] = array( 'cv' => (object) array( 'ID' => 3411 ) );

echo "\nGroup: the route\n";
$route = static function ( $uri, $vars = array( 'pagename' => 'r/hera' ) ) { return sn_link_code_request( $vars, $uri ); };
ok( array( 'page_id' => 1184 ) === $route( '/r/hera' ), '/r/hera asks WordPress for the résumé page itself' );
ok( array( 'page_id' => 1184 ) === $route( '/r/hera/?utm_source=x' ), 'a trailing slash and a query string still find it' );
ok( array( 'pagename' => 'r/hera' ) === $route( '/r/Bad_Code!' ), 'a bad code leaves the request alone: the normal 404' );
ok( array( 'pagename' => 'about' ) === $route( '/about/', array( 'pagename' => 'about' ) ), 'every other request is untouched' );
$GLOBALS['page'] = null;
ok( array( 'pagename' => 'r/hera' ) === $route( '/r/hera' ), 'no published résumé: the normal 404, never another page' );
$GLOBALS['page'] = (object) array( 'ID' => 1184 );
ok( in_array( 'sn_link_code_request', $GLOBALS['hooks']['request'] ?? array(), true ), 'wired on request' );

echo "\nGroup: no redirect, noindex, canonical left to the page\n";
ok( false === sn_link_code_no_redirect( 'https://x.test/resume/', '/r/hera' ), 'core never redirects a code to /resume/ (the code would be lost)' );
ok( 'https://x.test/b/' === sn_link_code_no_redirect( 'https://x.test/b/', '/a' ), 'every other canonical redirect stands' );
ok( in_array( 'noindex', sn_link_code_robots( array( 'max-image-preview:large' ), '/r/hera' ), true ), 'the meta robots says noindex' );
ok( array( 'x' ) === sn_link_code_robots( array( 'x' ), '/resume/' ), 'the résumé itself keeps its robots' );
ok( 'noindex' === ( sn_link_code_headers( array(), '/r/hera' )['X-Robots-Tag'] ?? '' ), 'and an X-Robots-Tag header, the one the edge Markdown twin copies' );
ok( array() === sn_link_code_headers( array(), '/resume/' ), 'no header elsewhere' );
$hdr = sn_link_code_headers( array( 'Content-Type' => 'text/html' ), '/r/hera' );
ok( ! isset( $hdr['Set-Cookie'] ) && 'text/html' === $hdr['Content-Type'], 'adds no cookie, keeps the rest' );
foreach ( array( 'redirect_canonical' => 'sn_link_code_no_redirect', 'sn_seo_robots_directives' => 'sn_link_code_robots', 'wp_headers' => 'sn_link_code_headers' ) as $h => $cb ) {
	ok( in_array( $cb, $GLOBALS['hooks'][ $h ] ?? array(), true ), "wired on $h" );
}

echo "\nGroup: Live, admin only\n";
$live = sn_link_codes_live_from_rows( array(
	array( 'path' => '/r/hera', 'readers' => 1 ),
	array( 'path' => '/r/hera/', 'readers' => 2 ),
	array( 'path' => '/r/zed', 'readers' => 4 ),
	array( 'path' => '/about/', 'readers' => 9 ),
	array( 'path' => '/r/Bad', 'readers' => 3 ),
) );
ok( array( array( 'label' => 'Resume via zed', 'url' => 'https://x.test/resume/', 'readers' => 4 ), array( 'label' => 'Resume via hera', 'url' => 'https://x.test/resume/', 'readers' => 3 ) ) === $live, 'one row per code, both spellings summed, most readers first, labeled with the page title' );
ok( array() === sn_link_codes_live_from_rows( array( array( 'path' => '/about/', 'readers' => 1 ) ) ), 'no code read now: an empty list' );
ok( array( array( 'label' => 'Curriculum vitae via hera', 'url' => 'https://x.test/cv/', 'readers' => 2 ), array( 'label' => 'Resume via hera', 'url' => 'https://x.test/resume/', 'readers' => 1 ) ) === sn_link_codes_live_from_rows( array( array( 'path' => '/r/hera', 'readers' => 1 ), array( 'path' => '/cv/hera/', 'readers' => 2 ), array( 'path' => '/cv/', 'readers' => 5 ) ) ), 'one person, both links: a row each, named after its page; the plain CV is not a code' );
$GLOBALS['cv'] = array();
ok( array( array( 'label' => 'CV via hera', 'url' => 'https://x.test/cv/', 'readers' => 1 ) ) === sn_link_codes_live_from_rows( array( array( 'path' => '/cv/hera', 'readers' => 1 ) ) ), 'no published CV: its plain name and address' );
$GLOBALS['cv'] = array( 'cv' => (object) array( 'ID' => 3411 ) );
$GLOBALS['titles'][1184] = 'A writer&#8217;s r&eacute;sum&eacute; &#038; work'; // as WordPress prepares a title for a page's HTML.
ok( array( 'A writer’s résumé & work via hera' ) === array_column( sn_link_codes_live_from_rows( array( array( 'path' => '/r/hera', 'readers' => 1 ) ) ), 'label' ), 'the label is plain text: a title with a quote, an accent or an ampersand reads as written' );
$GLOBALS['titles'][1184] = 'Resume';
ok( 'resume' === sn_link_code_page( 'cvent' ) && 'cv' === sn_link_code_page( 'cv/ent' ), 'a résumé code that starts with cv is the résumé\'s' );

echo "\nGroup: the production path (core passes one argument; the URI is the request's)\n";
$_SERVER['REQUEST_URI'] = '/r/hera?utm_source=mail';
ok( array( 'page_id' => 1184 ) === sn_link_code_request( array( 'pagename' => 'r/hera' ) ), 'request: read from REQUEST_URI' );
ok( false === sn_link_code_no_redirect( 'https://x.test/resume/' ), 'redirect_canonical: read from REQUEST_URI' );
ok( in_array( 'noindex', sn_link_code_robots( array() ), true ), 'robots: read from REQUEST_URI' );
ok( 'noindex' === ( sn_link_code_headers( array() )['X-Robots-Tag'] ?? '' ) && 'noindex' === ( sn_link_code_headers( array(), new stdClass() )['X-Robots-Tag'] ?? '' ), 'wp_headers: read from REQUEST_URI, even if core hands over its WP object' );
$_SERVER['REQUEST_URI'] = '/about/';
ok( array( 'pagename' => 'about' ) === sn_link_code_request( array( 'pagename' => 'about' ) ) && 'u' === sn_link_code_no_redirect( 'u' ) && array() === sn_link_code_headers( array() ), 'any other request: untouched' );
unset( $_SERVER['REQUEST_URI'] );
ok( '' === sn_link_code_requested(), 'no request URI (cron, CLI): no code' );

echo "\nGroup: served content, the one shared test\n";
ok( sn_path_is_served( '/r/hera', array() ) && sn_path_is_served( '/about', array( '/about' => true ) ), 'a coded link or a real page' );
ok( ! sn_path_is_served( '/gone', array( '/about' => true ) ) && ! sn_path_is_served( '/r/Bad_Code', array() ), 'anything else is not' );
ok( sn_path_is_served( '/cv/hera', array() ) && ! sn_path_is_served( '/cv/feed', array() ), 'the CV\'s codes too, and no word of WordPress\'s own' );

echo "\nGroup: the same paths in SQL\n";
$db = new PDO( 'sqlite::memory:' );
$db->exec( 'PRAGMA case_sensitive_like = ON; CREATE TABLE t ( p TEXT )' );
$put = $db->prepare( 'INSERT INTO t VALUES ( ? )' );
foreach ( array( '/r/hera', '/r/hera/', '/r/Bad', '/cv/hera', '/cv/hera/', '/cv/', '/cv', '/resume/', '/cvx/a', '/rx/a' ) as $p ) { $put->execute( array( $p ) ); }
ok( array( '/cv/hera', '/cv/hera/', '/r/Bad', '/r/hera', '/r/hera/' ) === $db->query( 'SELECT p FROM t WHERE ' . sn_link_code_paths_sql( 'p' ) . ' ORDER BY p' )->fetchAll( PDO::FETCH_COLUMN ), 'every address that can hold a code, and never the plain CV (its visits would fill a capped read)' );
ok( array( '/cv/hera/', '/r/hera/' ) === $db->query( 'SELECT p FROM t WHERE ' . sn_link_code_paths_sql( 'p' ) . " AND p LIKE '%/' ORDER BY p" )->fetchAll( PDO::FETCH_COLUMN ), 'one condition: whatever is ANDed after it holds for both links' );

echo "\nGroup: the live read hands the coded rows to the admin list\n";
if ( ! defined( 'SN_ANALYTICS_REALTIME_WINDOW_MIN' ) ) { define( 'SN_ANALYTICS_REALTIME_WINDOW_MIN', 5 ); }
function sn_analytics_source( $f, $k = 'pageviews' ) { return 'ds'; }
function sn_analytics_trailing_from( $d ) { return '2026-10-30'; }
function sn_analytics_class_where( $c = 'human' ) { return '1=1'; }
function sn_analytics_excluded_path_sql() { return ''; }
function sn_analytics_overcap_where() { return ''; }
function url_to_postid( $u ) { return str_contains( $u, '/cv/2026' ) ? 3411 : ( str_contains( $u, '/cv/prensa' ) ? 9 : 0 ); } // core reads a number under a page as its page number.
function get_post_status( $id ) { return 'publish'; }
function post_password_required( $id ) { return false; }
function get_post_field( $f, $id ) { return ''; }
function get_post_type( $id ) { return 'page'; }
function get_post_meta( $id, $k, $s = false ) { return ''; }
$GLOBALS['live_rows'] = array( array( 'path' => '/r/hera', 'readers' => 2 ), array( 'path' => '/cv/2026', 'readers' => 1 ), array( 'path' => '/nowhere', 'readers' => 1 ) );
function sn_analytics_query( $sql ) { return $GLOBALS['live_rows']; }
require $root . '/inc/analytics-live-pages.php';
$links = null;
$pages = sn_analytics_live_pages_read( $links );
ok( array( array( 'label' => 'Resume via hera', 'url' => 'https://x.test/resume/', 'readers' => 2 ), array( 'label' => 'Curriculum vitae via 2026', 'url' => 'https://x.test/cv/', 'readers' => 1 ) ) === $links, 'the same read fills the admin list' );
ok( array() === $pages, 'and the public list stays without them (a coded path, a number too, resolves to no page)' );
ok( null !== sn_analytics_live_pages_resolve( '/cv/prensa' ), 'a page published under /cv/ is listed as any other' );
$GLOBALS['under']['cv/ana'] = (object) array( 'ID' => 11, 'post_status' => 'draft' );
$GLOBALS['reader']    = 11; // the owner, who may read the draft.
$GLOBALS['live_rows'] = array( array( 'path' => '/cv/prensa/', 'readers' => 3 ), array( 'path' => '/cv/ana', 'readers' => 2 ) );
$pages = sn_analytics_live_pages_read( $links );
ok( array( 'Press' ) === array_column( $pages, 'label' ) && array( 'Curriculum vitae via ana' ) === array_column( $links, 'label' ), 'and only there: no coded row repeats it. A name only a draft has is a code to every reader, so its row stays, for the draft\'s author too' );
$GLOBALS['reader'] = 0;
$GLOBALS['live_rows'] = null;
$links = 'stale';
ok( null === sn_analytics_live_pages_read( $links ) && null === $links, 'a failed read: both absent, never a stale list' );

echo "\nEvery text that explains a code names both links\n";
foreach ( array( 'inc/abilities-analytics-rows.php' => 1, 'inc/abilities-analytics-sessions.php' => 2, 'inc/abilities-sn-metrics.php' => 1, 'inc/analytics-fields.php' => 1, 'docs/ai-abilities-catalog.md' => 1 ) as $file => $times ) {
	ok( $times === substr_count( (string) file_get_contents( "$root/$file" ), '/cv/CODE' ), "$file: $times" );
}
foreach ( array(
	'inc/analytics-view-shares.php'           => array( 'or the same link code', 'a share of an /r/ or /cv/ link stays', 'crawler counts only on an /r/ or /cv/ link' ),
	'inc/abilities-analytics-sessions.php'    => array( 'the code of a coded résumé link, cv/CODE for a coded CV link', 'for /r/CODE or /cv/CODE, the same code', 'one page view on /r/CODE or /cv/CODE' ),
	'inc/abilities-live-now.php'              => array( 'a coded link is its page\\\'s title via CODE' ),
	'inc/share-echoes.php'                    => array( 'share only on an /r/ or /cv/ link', 'an /r/ or /cv/ link is never replaced' ),
) as $file => $words ) {
	foreach ( $words as $say ) {
		ok( str_contains( (string) file_get_contents( "$root/$file" ), $say ), "$file: $say" );
	}
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
