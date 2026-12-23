<?php
/**
 * inc/public-text-core.php: core's search and core's Footnotes block, held to
 * what a post's page holds now.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/public-text-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
require __DIR__ . '/lib/wp-core-blocks.php'; // core's own WP_Block_Processor.
$GLOBALS['wpdb'] = (object) array( 'posts' => 'wp_posts' );
$GLOBALS['t']    = array( 'editor' => false, 'body' => '', 'meta' => array(), 'on' => array() );
function add_filter( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['t']['on'][ $h ] = array( $cb, $n ); return true; }
function current_user_can( $cap ) { return 'edit_others_posts' === $cap && $GLOBALS['t']['editor']; }
function current_time( $type, $gmt = 0 ) { return strtotime( '2026-06-01 12:00:00 UTC' ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function get_post_field( $f, $id, $c = 'display' ) { return $GLOBALS['t']['body']; }
/** As core reads meta: the filter first, with as many arguments as it asked for, then what is stored. */
function get_post_meta( $id, $key = '', $single = false ) {
	list( $filter, $n ) = $GLOBALS['t']['on']['get_post_metadata'] ?? array( 'strval', 1 );
	$check = $filter( ...array_slice( array( null, $id, $key, $single, 'post' ), 0, $n ) );
	if ( null !== $check ) { return $single ? $check[0] : $check; }
	return '' === $key ? array_map( fn( $v ) => array( $v ), $GLOBALS['t']['meta'] ) : ( $GLOBALS['t']['meta'][ $key ] ?? '' );
}
class WP_Block_Supports { public static $block_to_render = null; }
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function is_registered( $name ) { return true; } }
require __DIR__ . '/../inc/public-text-core.php';

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m" . ( '' === $got ? '' : " (got: $got)" ) . "\n"; } }

ok( str_contains( file_get_contents( __DIR__ . '/../signal-and-noise-tools.php' ), "require_once __DIR__ . '/inc/public-text-core.php';" ), 'the plugin loads this file' );

echo "Group: a reader's search\n";
$sql  = " AND (((wp_posts.post_title LIKE '%w%') OR (wp_posts.post_excerpt LIKE '%w%') OR (wp_posts.post_content LIKE '%w%')))";
$body = "(CASE WHEN wp_posts.post_password <> '' OR wp_posts.post_content LIKE '%signal-noise/scheduled%' OR REPLACE( wp_posts.post_content, '\"blockVisibility\":{', '' ) LIKE '%blockVisibility%' THEN '' ELSE wp_posts.post_content END)";
foreach ( array( 'posts_search', 'posts_search_orderby' ) as $hook ) {
	$ask = $GLOBALS['t']['on'][ $hook ][0] ?? 'strval';
	ok( str_replace( 'wp_posts.post_content', $body, $sql ) === $ask( $sql ), "$hook: a body with a password, a Scheduled block or a hidden block is not matched, title and excerpt are" );
	ok( '' === $ask( '' ), "$hook: no search, no change" );
	$typed = "'%it\\'s wp_posts.post_content \\\\%'";
	ok( "(wp_posts.post_title LIKE $typed) OR ($body LIKE $typed) OR ($body NOT LIKE '%x%')" === ( $got = $ask( "(wp_posts.post_title LIKE $typed) OR (wp_posts.post_content LIKE $typed) OR (wp_posts.post_content NOT LIKE '%x%')" ) ), "$hook: the words a reader typed stay as typed", $got );
	$typed = "'%a\\\nwp_posts.post_content%'";
	ok( "$body LIKE $typed" === ( $got = $ask( "wp_posts.post_content LIKE $typed" ) ), "$hook: a line break in the words changes nothing", $got );
	$GLOBALS['t']['editor'] = true;
	ok( $sql === $ask( $sql ), "$hook: an editor searches what is stored" );
	$GLOBALS['t']['editor'] = false;
}
$db = new PDO( 'sqlite::memory:' ); $db->exec( 'CREATE TABLE wp_posts ( n TEXT, post_content TEXT, post_password TEXT )' ); // each body holds the word.
$with = fn( $set ) => '<!-- wp:paragraph' . ( $set ? ' {"metadata":{"blockVisibility":' . $set . '}}' : '' ) . ' --><p>w</p><!-- /wp:paragraph -->';
$size = '{"viewport":{"mobile":false}}';
foreach ( array( 'none' => $with( '' ), 'screen sizes' => $with( $size ), 'hidden' => $with( 'false' ), 'both' => $with( $size ) . $with( 'false' ) ) as $n => $text ) { $db->prepare( "INSERT INTO wp_posts VALUES ( ?, ?, '' )" )->execute( array( $n, $text ) ); }
$found = $db->query( 'SELECT n FROM wp_posts WHERE ' . ( $GLOBALS['t']['on']['posts_search'][0] )( "wp_posts.post_content LIKE '%w%'" ) . ' ORDER BY n' )->fetchAll( PDO::FETCH_COLUMN );
ok( array( 'none', 'screen sizes' ) === $found, 'a body whose blocks are hidden only on some screen sizes is matched, one with a hidden block is not', implode( ', ', $found ) );

echo "\nGroup: footnotes\n";
$note   = fn( $n ) => array( 'id' => "id-$n", 'content' => "Note $n" );
$mark   = fn( $n ) => "<p>w<sup data-fn=\"id-$n\"><a href=\"#id-$n\" id=\"id-$n-link\">$n</a></sup></p>";
$block  = fn( $a, $in ) => '<!-- wp:signal-noise/scheduled ' . $a . ' -->' . $in . '<!-- /wp:signal-noise/scheduled -->';
$listed = function ( $body ) use ( $note ) {
	$GLOBALS['t']['body'] = $body; $GLOBALS['t']['meta'] = array( 'footnotes' => json_encode( array( $note( 1 ), $note( 2 ), $note( 3 ) ) ) );
	$list = json_decode( get_post_meta( 7, 'footnotes', true ), true );
	return ( array_is_list( (array) $list ) ? '' : 'not a list: ' ) . implode( ',', array_column( (array) $list, 'id' ) );
};
$closed = $mark( 1 ) . $block( '{"from":"2099-01-01 00:00:00"}', $mark( 2 ) ) . $mark( 3 );
WP_Block_Supports::$block_to_render = array( 'blockName' => 'core/footnotes' );
ok( 'id-1,id-3' === ( $got = $listed( $closed ) ), 'the page: a footnote whose mark is in a closed block is left out', $got );
ok( 'id-1,id-2,id-3' === ( $got = $listed( $mark( 1 ) . $block( '{"until":"2099-01-01 00:00:00"}', $mark( 2 ) ) . $mark( 3 ) ) ), 'an open block: every footnote', $got );
$hidden = $mark( 1 ) . '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} -->' . $mark( 2 ) . '<!-- /wp:paragraph -->' . $mark( 3 );
ok( 'id-1,id-3' === ( $got = $listed( $hidden ) ), 'a footnote whose mark is in a hidden block is left out', $got );
ok( 'id-1,id-2,id-3' === ( $got = $listed( $mark( 1 ) ) ), 'a body without the block: core\'s list, untouched', $got );
$GLOBALS['t']['meta'] = array( 'footnotes' => 'not json' ); $GLOBALS['t']['body'] = $closed;
ok( 'not json' === get_post_meta( 7, 'footnotes', true ), 'a list that cannot be read is left to core' );
WP_Block_Supports::$block_to_render = null;
ok( 'id-1,id-2,id-3' === ( $got = $listed( $closed ) ), 'anywhere else, the editor included, the list is as stored', $got );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
