<?php
/**
 * This site's shortcodes in a block template and in a post's own text
 * (inc/reading-time.php, inc/ml-paths-render.php), on WordPress's own hooks and
 * shortcode code (wp-includes/plugin.php, shortcodes.php, formatting.php), with
 * the theme's bridge hooked as the theme hooks it.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/template-shortcodes-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
foreach ( array( 'plugin', 'formatting', 'kses', 'shortcodes' ) as $file ) {
	if ( ! is_file( "$inc/$file.php" ) ) {
		echo "FAIL: core's $file.php is not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\n";
		echo "Result: 0 passed, 1 failed.\n";
		exit( 1 );
	}
	require "$inc/$file.php";
}
function __( $s ) { return $s; }
require __DIR__ . '/../inc/reading-time.php';
require __DIR__ . '/../inc/ml-paths-render.php';

$pass = 0; $fail = 0;
function ok( $c, $m, $got = '' ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m" . ( '' === $got ? '' : " (got: $got)" ) . "\n"; } }

add_shortcode( 'sn_reading_time', static fn( $a ) => '6 min read' . ( empty( $a['slug'] ) ? '' : ' of ' . $a['slug'] ) );
add_shortcode( 'sn_reading_path', static fn() => '<nav>the path</nav>' );
add_shortcode( 'audio', static fn( $a ) => '<audio src="' . ( $a['src'] ?? '' ) . '">' );

/** The theme's bridge, inc/reading-path-slot.php. It counts its own runs here. */
function sn_reading_path_render_block_bridge( $html ) {
	if ( ! str_contains( $html, '[sn_reading_path' ) ) { return $html; }
	++$GLOBALS['bridge'];
	return do_shortcode( shortcode_unautop( $html ) );
}
$GLOBALS['bridge'] = 0;
add_filter( 'render_block', 'sn_reading_path_render_block_bridge', 10, 2 );
do_action( 'init' );

// What core does: a template's shortcodes and then its blocks (block-template.php); a post's blocks at 9 and its shortcodes at 11.
$printed  = static fn( $html ) => apply_filters( 'render_block', apply_filters( 'render_block', $html, array( 'blockName' => 'core/paragraph' ) ), array( 'blockName' => 'core/group' ) );
$template = static fn( $html ) => $printed( do_shortcode( shortcode_unautop( $html ) ) );
$post     = static fn( $html ) => do_shortcode( $printed( $html ) );

echo "Group: a template's shortcodes\n";
$note = '<!-- The slot of [sn_reading_path] is below. -->';
foreach ( array(
	'<p>Read: [sn_reading_time]</p>'                                     => '<p>Read: 6 min read</p>',
	'<p>[sn_reading_time slug="notes/a"] · twice: [sn_reading_time]</p>' => '<p>6 min read of notes/a · twice: 6 min read</p>',
	"<p>[sn_reading_path]</p>\n"                                         => "<nav>the path</nav>\n",
	$note                                                                => $note,
) as $in => $out ) {
	ok( $out === $template( $in ), $in, $template( $in ) );
}

echo "\nGroup: what a block has printed is text\n";
$list = '<li><a href="#x">Use [audio src=https://example.com/x.mp3 autoplay=1] in a note</a></li>';
foreach ( array(
	'a heading in the list of contents'            => '',
	'beside the reading time\'s name'              => '<li>[sn_reading_time]</li>',
	'beside the reading time of another page'      => '<li>[sn_reading_time slug="notes/a"]</li>',
	'beside the path\'s name'                      => '<li>[sn_reading_path]</li>',
	'beside a template comment that has that name' => $note,
	'beside the path\'s name with no end'          => '<li>[sn_reading_path and</li>',
	'beside a longer name'                         => '<li>[sn_reading_pathway]</li>',
) as $where => $html ) {
	$got = $printed( $list . $html );
	ok( str_starts_with( $got, $list ), "$where: [audio] stays text", $got );
}
ok( '<li>[sn_reading_timex]</li>' === $printed( '<li>[sn_reading_timex]</li>' ), 'a longer name is not the reading time\'s' );
ok( '<p>[sn_reading_path]</p>' === $printed( '<p>[sn_reading_path]</p>' ), 'the path is left to WordPress\'s own run' );
ok( '<p>6 min read</p>' === $printed( '<p>[sn_reading_time]</p>' ) && '<p>6 min read of notes/a</p>' === $printed( '<p>[sn_reading_time slug="notes/a"]</p>' ), 'the reading time is filled where the theme prints blocks alone, as on /notes' );

echo "\nGroup: a post's own text\n";
foreach ( array(
	'<p>[sn_reading_time], [sn_reading_path] and [audio src=x]</p>' => '<p>6 min read, <nav>the path</nav> and <audio src="x"></p>',
	'<p>[[audio src=x]]</p>'                                        => '<p>[audio src=x]</p>',
	'<p>[sn_reading_time] [[audio src=x]]</p>'                      => '<p>6 min read [audio src=x]</p>',
	'<p>[sn_reading_path] [[audio src=x]]</p>'                      => '<p><nav>the path</nav> [audio src=x]</p>',
	'<p>[[sn_reading_path]]</p>'                                    => '<p>[sn_reading_path]</p>',
) as $in => $out ) {
	ok( $out === $post( $in ), $in, $post( $in ) );
}
ok( 0 === $GLOBALS['bridge'], 'WordPress runs each of them once: the theme\'s bridge ran 0 times', (string) $GLOBALS['bridge'] );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
