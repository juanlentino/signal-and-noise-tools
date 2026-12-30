<?php
/**
 * inc/schedule-enclosures.php: the audio and video a feed attaches to a post,
 * held to what the post's page shows now.
 *
 * do_enclose(), rss_enclosure() and atom_enclosure() are core's, as far as the
 * addresses go: which ones are stored, and which tag is printed.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/schedule-enclosures.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
require __DIR__ . '/lib/wp-core-blocks.php'; // core's own WP_Block_Processor.
require __DIR__ . '/lib/cron-store-stub.php';
$GLOBALS['t'] = array( 'now' => '2026-06-01 12:00:00', 'body' => '', 'status' => 'publish', 'enclosure' => array(), 'meta' => array(), 'on' => array() );
function add_filter( $h, $cb, $p = 10, $n = 1 ) { $GLOBALS['t']['on'][ $h ] = array( $cb, $n ); return true; }
function apply_filters( $h, ...$args ) { list( $cb, $n ) = $GLOBALS['t']['on'][ $h ] ?? array( null, 0 ); return $cb ? $cb( ...array_slice( $args, 0, $n ) ) : $args[0]; }
function current_time( $type, $gmt = 0 ) { return strtotime( $GLOBALS['t']['now'] . ' UTC' ); }
function get_post( $id = null ) { return (object) array( 'ID' => 7, 'post_content' => $GLOBALS['t']['body'], 'post_status' => $GLOBALS['t']['status'] ); }
function get_post_status( $id = null ) { return $GLOBALS['t']['status']; }
function get_post_type( $id = null ) { return $GLOBALS['t']['type'] ?? 'post'; }
function add_post_meta( $id, $key, $value, $unique = false ) { $GLOBALS['t']['meta'][] = array( $id, $key, $value, $unique ); return 1; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function esc_url( $url ) { return str_replace( array( '&', "'" ), array( '&#038;', '&#039;' ), $url ); }
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function is_registered( $name ) { return true; } }
/** Core's, from wp-includes/functions.php and canonical.php. */
function wp_extract_urls( $content ) {
	preg_match_all( "#([\"']?)((?:([\w-]+:)?//?)[^\s()<>]+[.](?:\([\w\d]+\)|(?:[^`!()\[\]{}:'\".,<>«»“”‘’\s]|(?:[:]\d+)?/?)+))\\1#", $content, $m );
	return array_values( array_unique( array_map( static fn( $link ) => str_replace( ';', '', html_entity_decode( $link ) ), $m[2] ) ) );
}
function strip_fragment_from_url( $url ) { return explode( '#', $url )[0]; }
/** do_enclose(): every address of the stored body that answers as audio or video, kept once. */
function do_enclose() {
	foreach ( apply_filters( 'enclosure_links', wp_extract_urls( $GLOBALS['t']['body'] ), 7 ) as $url ) {
		$url = strip_fragment_from_url( $url );
		if ( str_contains( $url, '.mp3' ) && ! in_array( $url, $GLOBALS['t']['enclosure'], true ) ) { $GLOBALS['t']['enclosure'][] = $url; }
	}
	return implode( ' ', array_map( 'basename', $GLOBALS['t']['enclosure'] ) );
}
/** The tags of one feed item, as rss_enclosure() or atom_enclosure() prints them. */
function feed_tags( $hook, $tag ) {
	$out = '';
	foreach ( $GLOBALS['t']['enclosure'] as $url ) { $out .= apply_filters( $hook, sprintf( $tag, esc_url( $url ) ) ); }
	return $out;
}
require __DIR__ . '/../inc/public-text.php';
if ( is_file( __DIR__ . '/../inc/schedule-enclosures.php' ) ) { require __DIR__ . '/../inc/schedule-enclosures.php'; }

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m" . ( '' === $got ? '' : " (got: $got)" ) . "\n"; } }

$audio  = static fn( $url ) => '<!-- wp:audio --><figure class="wp-block-audio"><audio controls src="' . $url . '"></audio></figure><!-- /wp:audio -->';
$block  = static fn( $attrs, $in ) => "<!-- wp:signal-noise/scheduled $attrs -->$in<!-- /wp:signal-noise/scheduled -->";
$window = '{"from":"2026-07-01 00:00:00","until":"2026-08-01 00:00:00"}';
$song   = 'https://example.org/media/song.mp3?a=1&amp;b=2#t=30'; // as the editor stores it.
$body   = $audio( 'https://example.org/open.mp3' ) . $block( $window, $audio( $song ) );
$feeds  = array( 'rss_enclosure' => '<enclosure url="%s" length="1" type="" />', 'atom_enclosure' => '<link href="%s" rel="enclosure" length="1" type="" />' );

echo "Group: what is kept\n";
$GLOBALS['t']['body'] = $body;
ok( 'open.mp3' === ( $got = do_enclose() ), 'before the window: the audio on the page is kept, the one in the closed block is not', $got );
$GLOBALS['t']['enclosure'] = array();
$GLOBALS['t']['body']      = $body . $audio( 'https://example.org/media/song.mp3?a=1&amp;b=2' );
ok( 'open.mp3 song.mp3?a=1&b=2' === ( $got = do_enclose() ), 'an address the page also shows outside the block is kept', $got );
$GLOBALS['t']['enclosure'] = array();
$GLOBALS['t']['body']      = $audio( 'https://example.org/open.mp3' );
ok( 'open.mp3' === ( $got = do_enclose() ), 'a post without the block: core\'s list', $got );

echo "\nGroup: what a feed prints\n";
$GLOBALS['t']['body']      = $body;
$GLOBALS['t']['enclosure'] = array( 'https://example.org/open.mp3', 'https://example.org/media/song.mp3?a=1&b=2' ); // kept earlier.
foreach ( $feeds as $hook => $tag ) {
	foreach ( array( '2026-06-01 12:00:00' => false, '2026-07-02 00:00:00' => true, '2026-08-02 00:00:00' => false ) as $now => $open ) {
		$GLOBALS['t']['now'] = $now;
		$got                 = feed_tags( $hook, $tag );
		ok( str_contains( $got, 'open.mp3' ) && $open === str_contains( $got, 'song.mp3' ), "$hook on $now: the block's audio is " . ( $open ? 'there' : 'left out' ), $got );
	}
}
$GLOBALS['t']['body'] = $audio( 'https://example.org/other.mp3' );
ok( 2 === substr_count( feed_tags( 'rss_enclosure', $feeds['rss_enclosure'] ), '<enclosure' ), 'an address no closed block holds is printed as core prints it' );

echo "\nGroup: when a block opens\n";
$queue = 'sn_schedule_queue_enclosures';
$ask   = static function ( $status ) use ( $queue ) {
	$GLOBALS['t']['status'] = $status; $GLOBALS['t']['meta'] = array(); $GLOBALS['__cron_events'] = array();
	if ( function_exists( $queue ) ) { $queue( 7 ); $queue( 7 ); }
	return array( $GLOBALS['t']['meta'][0] ?? null, count( $GLOBALS['__cron_events'] ) );
};
ok( array( array( 7, '_encloseme', '1', true ), 1 ) === $ask( 'publish' ), 'core looks for the audio and video of the post again, once' );
ok( array( null, 0 ) === $ask( 'private' ), 'not for a post that is not published' );
$GLOBALS['t']['type'] = 'page';
ok( array( null, 0 ) === $ask( 'publish' ), 'not for a page: core looks for enclosures in posts' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
