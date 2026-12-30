<?php
/**
 * Standalone test: the pages "Most read" on /stats may name, and every address
 * their views are read under. inc/public-stats-paths.php runs here with the
 * real snt_arows_real_paths(), redirect list and link codes, on a small site of
 * stand-in posts.
 *
 * Run: php tests/public-stats-paths.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
$GLOBALS['__more_routes'] = array();
function apply_filters( $h, $v ) { return 'snt_alerts_archive_routes' === $h ? array_merge( $v, $GLOBALS['__more_routes'] ) : $v; }
function add_filter() {}
function home_url( $path = '' ) { return 'https://example.com' . $path; }
function user_trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function get_permalink( $p ) { return 'https://example.com' . ( is_object( $p ) ? $p : $GLOBALS['__site'][ $p ] )->at; }
// Core's query, as far as this list uses it: type, status, password and one meta key.
function get_posts( $args ) {
	$GLOBALS['__queries'][] = $args;
	$out = array_filter( $GLOBALS['__site'], static fn( $p ) =>
		in_array( $p->type, (array) $args['post_type'], true ) && $p->status === $args['post_status']
		&& ( ! isset( $args['has_password'] ) || $args['has_password'] === ( '' !== $p->password ) )
		&& ( ! isset( $args['meta_key'] ) || array_intersect( (array) ( $args['meta_value'] ?? $p->meta[ $args['meta_key'] ] ?? array() ), $p->meta[ $args['meta_key'] ] ?? array() ) ) );
	return 'ids' === ( $args['fields'] ?? '' ) ? array_column( $out, 'ID' ) : array_values( $out );
}
function get_post_type( $id ) { return $GLOBALS['__site'][ $id ]->type; }
function sn_note_es_is_unread( int $id ): bool { return 16 === $id; }
function get_post_meta( $id, $key ) { return $GLOBALS['__site'][ $id ]->meta[ $key ] ?? array(); }
function get_terms( $args ) { return empty( $args['hide_empty'] ) ? array( 'used', 'unused' ) : array( 'used' ); }
function get_term_link( $t, $taxonomy = '' ) { return in_array( $t, array( 'used', 'unused' ), true ) ? "https://example.com/notes/tag/$t/" : new stdClass(); } // core's WP_Error for a tag that is not there.
$GLOBALS['__merged'] = array( 'merged' => 'used', 2024 => 'used', 'emptied' => 'unused', 'lost' => 'no-such-tag', 'moved' => 'used' );
$GLOBALS['__redirects'] = array();
function get_option( $name, $default = false ) { return array( 'sn_redirects' => $GLOBALS['__redirects'], 'sn_tag_redirects' => $GLOBALS['__merged'] )[ $name ] ?? $default; }

function post( $id, $at, $type = 'page', array $meta = array(), $status = 'publish', $password = '' ) {
	$GLOBALS['__site'][ $id ] = (object) array( 'ID' => $id, 'at' => $at, 'type' => $type, 'meta' => $meta, 'status' => $status, 'password' => $password );
}
post( 1, '/notes/new-name/', 'post', array( '_wp_old_slug' => array( 'old-name', 'taken', 'locked', 'unlisted', 'sent-on', 'sent-away', 'sent-by-id' ) ) );
post( 15, '/notes/unlisted/', 'post', array( '_sn_noindex' => array( '1' ) ) );
post( 2, '/notes/taken/', 'post' );
post( 3, '/about/', 'page', array( '_sn_noindex' => array( '' ) ) ); // the box was ticked once, and is not now.
post( 4, '/sent-to-one/', 'page', array( '_sn_noindex' => array( '1' ), '_wp_old_slug' => array( 'sent-before' ) ) );
post( 16, '/privacidad/' ); // translated, and nobody has read it.
post( 14, '/Sent-Too/', 'page', array( '_sn_noindex' => array( '1' ) ) );
post( 5, '/notes/draft/', 'post', array(), 'draft' );
post( 6, '/family/', 'page', array(), 'private' );
post( 7, '/notes/locked/', 'post', array(), 'publish', 'pw' );
post( 8, '/provenance/', 'page', array(), 'draft' );
post( 9, '/%e6%97%a5/' );
post( 10, '/cv/press/' );
post( 11, '/file/', 'attachment' );
post( 12, '/Press-Kit/' );
post( 13, '/cv/', 'page', array( '_wp_old_slug' => array( 'resumen' ) ) );
foreach ( array(
	'/bio'         => '/about/',
	'/no-slash'    => 'about',
	'/capitals'    => '/About/',
	'/campaign'    => '/about/?utm_source=x',
	'/host-case'   => 'https://Example.COM/about/',
	'/Old-Press'   => 'https://example.com/Press-Kit',
	'/hop-1'       => '/hop-2', // saved before the hop it leads to.
	'/hop-2'       => '/hop-3/',
	'/hop-3'       => '/about/',
	'/loop-1'      => '/loop-2',
	'/loop-2'      => '/loop-1',
	'/one'         => '/sent-to-one/',
	'/gone'        => '/no-such-page/',
	'/away'        => 'https://other.example/x',
	'/shop'        => 'https://other.example/',
	'/their-bio'   => 'https://other.example/about/',
	'/short'       => '/?p=1',
	'/notes/taken' => '/about/',
	'/notes/sent-on' => '/about/', // an old name of a note, sent elsewhere by the owner.
	'/notes/sent-away' => 'https://other.example/x', // to another site,
	'/notes/sent-by-id' => '/?p=1', // and back to the note by its number.
	'/notes/tag/moved' => '/about/', // a merged tag's archive, too.
	'/to-home'     => 'https://example.com',
	'/to-home-id'  => 'https://example.com?p=1',
	'/to-theirs'   => 'https://other.example',
	'/cv/hera'     => '/about/',
	'/r/hera'      => '/about/',
	'/cv/zoe'      => '/cv/',
	'/to-press'    => '/cv/press/',
	2024           => '/about/',
) as $from => $to ) {
	$GLOBALS['__redirects'][ $from ] = array( 'to' => $to, 'status' => 301 );
}

require __DIR__ . '/../inc/analytics-derive.php';
require __DIR__ . '/../inc/analytics-rows-fetch.php';
require __DIR__ . '/../inc/link-codes.php';
require __DIR__ . '/../inc/redirects-store.php';
require __DIR__ . '/../inc/public-stats-paths.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "The site's own paths\n";
$real = array_keys( snt_arows_real_paths() ); sort( $real );
ok( array( '/', '/%e6%97%a5', '/Press-Kit', '/Sent-Too', '/about', '/cv', '/cv/press', '/index', '/notes', '/notes/new-name', '/notes/tag/used', '/notes/tags', '/notes/taken', '/notes/unlisted', '/privacidad', '/sent-to-one' ) === $real, 'home, the routes, published posts and pages with no password, and tags in use; no draft, private or protected one: ' . implode( ' ', $real ) );
ok( 1 === count( $GLOBALS['__queries'] ) && 'ids' !== ( $GLOBALS['__queries'][0]['fields'] ?? '' ), 'one query reads them all: a permalink asks for no post of its own' );

echo "\nThe addresses that count for each\n";
$own = sn_public_stats_own_paths();
foreach ( array(
	'/' => '/', '/about' => '/about', '/index' => '/index', '/notes/tags' => '/notes/tags', '/notes/tag/used' => '/notes/tag/used', '/%e6%97%a5' => '/%e6%97%a5', '/press-kit' => '/Press-Kit',
	'/notes/tag/merged' => '/notes/tag/used', '/notes/tag/2024' => '/notes/tag/used', '/notes/tag/moved' => '/about', '/notes/sent-by-id' => '/notes/new-name',
	'/notes/old-name' => '/notes/new-name', '/resumen' => '/cv', '/bio' => '/about', '/no-slash' => '/about', '/capitals' => '/about', '/campaign' => '/about', '/host-case' => '/about', '/old-press' => '/Press-Kit', '/hop-1' => '/about', '/hop-2' => '/about', '/hop-3' => '/about', '/notes/sent-on' => '/about', '/to-home' => '/',
) as $asked => $page ) {
	ok( $page === ( $own[ $asked ] ?? null ), "$asked counts for $page" );
}
ok( '/notes/taken' === $own['/notes/taken'], 'an old address another page has now belongs to that page' );
foreach ( array( '/notes/sent-away', '/notes/tag/emptied', '/notes/tag/lost', '/sent-to-one', '/sent-too', '/sent-before', '/one', '/gone', '/away', '/x', '/shop', '/their-bio', '/short', '/to-home-id', '/to-theirs', '/loop-1', '/loop-2', '/notes/draft', '/family', '/notes/locked', '/notes/unlisted', '/privacidad', '/provenance', '/file', '/notes/tag/unused' ) as $asked ) {
	ok( ! isset( $own[ $asked ] ), "$asked counts for no page" );
}
$codes = array_filter( array_merge( array_keys( $own ), array_values( $own ) ), 'sn_link_code_from_path' );
ok( array() === $codes && ! isset( $own['/to-press'] ), 'an address that reads as a code is in no public list: not a link, not one that is redirected, not a page published under /cv/ nor what leads to it' );
ok( array() === array_diff( $own, $real ), 'only the site\'s own spelling is ever printed' );
ok( array( -1 ) === array_values( array_unique( array_column( $GLOBALS['__queries'], 'posts_per_page' ) ) ), 'every query reads the whole site' );
$GLOBALS['__more_routes'] = array( '/shelf/' );
ok( array( '/notes/', '/notes/tags/', '/index/', '/shelf/' ) === snt_site_routes(), 'a route added with the filter is one of the site\'s own' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
