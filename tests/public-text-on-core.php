<?php
/**
 * inc/public-text.php on core's REAL block reader and parser: whether a post's
 * text is public, and which part of a stored body is on the page now.
 *
 * The oracle is the block's own render callback over parse_blocks(), the way
 * core renders a page: the visible content must hold the words the page shows
 * and no others. The clock is fixed.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/public-text-on-core.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SN_SCHEDULE_BLOCK_TEST', true );
define( 'SNT_TEST_WITH_BLOCKS_PHP', true );
require_once __DIR__ . '/lib/wp-core-blocks.php';
function apply_filters( $h, $v ) { return $v; } // core's parse_blocks() asks for the parser class.
function current_time( $type, $gmt = 0 ) { return strtotime( '2026-06-01 12:00:00 UTC' ) + ( $gmt ? 0 : 7200 ); } // the site is two hours ahead of UTC.
require_once __DIR__ . '/../inc/public-text.php';
require_once __DIR__ . '/../inc/schedule-block.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** What the page shows: core's parse, each Scheduled block through its render callback. */
function page_html( array $blocks ) {
	$out = '';
	foreach ( $blocks as $block ) {
		$inner = 0; $html = '';
		foreach ( $block['innerContent'] as $chunk ) { $html .= is_string( $chunk ) ? $chunk : page_html( array( $block['innerBlocks'][ $inner++ ] ) ); }
		// Core drops an attribute whose type is not the declared one before it calls the block.
		$attrs = array_filter( (array) $block['attrs'], 'is_string' );
		$out  .= 'signal-noise/scheduled' === $block['blockName'] ? sn_scheduled_block_render( $attrs, $html ) : $html;
	}
	return $out;
}
function words( $s ) { preg_match_all( '/\bw\d+\b/', $s, $m ); return implode( ' ', $m[0] ); }
$s = static fn( $attrs, $inner ) => '<!-- wp:signal-noise/scheduled ' . ( '' === $attrs ? '' : $attrs . ' ' ) . "-->\n$inner\n<!-- /wp:signal-noise/scheduled -->";
$p = static fn( $w ) => "<!-- wp:paragraph -->\n<p>$w</p>\n<!-- /wp:paragraph -->";
$later = '{"from":"2099-01-01 00:00:00"}'; $since = '{"from":"2020-01-01 00:00:00"}'; $ended = '{"until":"2020-01-01 00:00:00"}';

echo "Group: whose text is public\n";
$post = static fn( $status, $pw = '' ) => (object) array( 'post_status' => $status, 'post_password' => $pw );
ok( true === sn_post_text_is_public( $post( 'publish' ) ), 'a published post without a password' );
foreach ( array( 'draft', 'private', 'future', 'pending', 'trash' ) as $status ) { ok( false === sn_post_text_is_public( $post( $status ) ), "not a $status post" ); }
ok( false === sn_post_text_is_public( $post( 'publish', 'pw' ) ) && false === sn_post_text_is_public( $post( 'publish', '0' ) ), 'not a post with a password, "0" included' );
ok( false === sn_post_text_is_public( null ) && false === sn_post_text_is_public( false ) && false === sn_post_text_is_public( (object) array( 'ID' => 1 ) ), 'not a missing post, nor one that carries no status' );

echo "\nGroup: the visible content is what the page shows\n";
$cases = array(
	'open since a past date'                    => array( $p( 'w1' ) . $s( $since, $p( 'w2' ) ) . $p( 'w3' ), 'w1 w2 w3' ),
	'opens later'                               => array( $p( 'w1' ) . $s( $later, $p( 'w2' ) ) . $p( 'w3' ), 'w1 w3' ),
	'ended'                                     => array( $s( $ended, $p( 'w1' ) ) . $p( 'w2' ), 'w2' ),
	'no dates'                                  => array( $s( '', $p( 'w1' ) ), 'w1' ),
	'several blocks, each by its own dates'     => array( $s( $later, 'w1' ) . $s( $since, 'w2' ) . $s( $ended, 'w3' ) . 'w4', 'w2 w4' ),
	'a closed block inside an open one'         => array( $s( $since, 'w1 ' . $s( $later, 'w2' ) . ' w3' ), 'w1 w3' ),
	'an open block inside a closed one'         => array( $s( $later, 'w1 ' . $s( $since, 'w2' ) . ' w3' ) . 'w4', 'w4' ),
	'a closed block inside a group'             => array( '<!-- wp:group --><div>' . $p( 'w1' ) . $s( $later, $p( 'w2' ) ) . '</div><!-- /wp:group -->', 'w1' ),
	'a start that is not a date stays closed'   => array( $s( '{"from":"soon"}', 'w1' ) . 'w2', 'w2' ),
	'an end that is not a date does not close'  => array( $s( '{"until":"soon"}', 'w1' ), 'w1' ),
	'a blank date is no limit'                  => array( $s( '{"from":"  ","until":" "}', 'w1' ), 'w1' ),
	'spaces around a date'                      => array( $s( '{"from":" 2099-01-01 00:00:00 "}', 'w1' ) . 'w2', 'w2' ),
	'a date of another type is not read'        => array( $s( '{"from":20990101}', 'w1' ) . $s( '{"until":20200101}', 'w2' ), 'w1 w2' ),
	'attributes that are not JSON'              => array( $s( '{"from":"2099-01-01 00:00:00",}', 'w1' ), 'w1' ),
	'a closed block with no closer'             => array( 'w1 <!-- wp:signal-noise/scheduled ' . $later . ' --><p>w2</p>' . $p( 'w3' ), 'w1' ),
	'a void block'                              => array( 'w1 <!-- wp:signal-noise/scheduled ' . $later . ' /--> w2', 'w1 w2' ),
	'the name in prose or an attribute'         => array( '<p title="signal-noise/scheduled">w1 signal-noise/scheduled</p>', 'w1' ),
);
foreach ( $cases as $name => $case ) {
	$seen = sn_scheduled_visible_content( $case[0] );
	ok( $case[1] === words( $seen ) && $case[1] === words( page_html( parse_blocks( $case[0] ) ) ), "$name: " . $case[1] );
}

echo "\nGroup: nothing else changes\n";
$plain = "<!-- wp:paragraph {\"x\":\"\\u002d\\u002d\"} -->\r\n<p>caf\xC3\xA9 &amp; <!-- a comment --> \xFF</p>\n<!-- /wp:paragraph -->  \n";
ok( $plain === sn_scheduled_visible_content( $plain ), 'a body without the block comes back byte for byte' );
$wrap = static fn( $attrs, $inner ) => '<!-- wp:signal-noise/scheduled ' . $attrs . ' -->' . $inner . '<!-- /wp:signal-noise/scheduled -->';
ok( $plain . $plain . $plain === sn_scheduled_visible_content( $plain . $wrap( $since, $plain ) . $plain ), 'an open block loses its two delimiters and no other byte' );
ok( $plain . $plain === sn_scheduled_visible_content( $plain . '<!-- wp:signal-noise/scheduled ' . $since . ' /-->' . $plain ), 'an empty one leaves nothing, its settings included' );
ok( $plain . $plain === sn_scheduled_visible_content( $plain . $s( $later, $plain ) . $plain ), 'around a closed block every other byte is as stored' );
ok( '' === sn_scheduled_visible_content( null ) && '' === sn_scheduled_visible_content( '' ), 'an empty body is an empty string' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
