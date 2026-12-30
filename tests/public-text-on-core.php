<?php
/**
 * inc/public-text.php on core's REAL block reader and parser: whether a post's
 * text is public, and which part of a stored body is on the page now.
 *
 * The oracle is the block's own render callback over parse_blocks(), the way
 * core renders a page, with core's rule for a hidden block: the visible content
 * must hold the words the page shows and no others. The clock is fixed.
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
/** Core's list of block types: every one these bodies use but nope/unknown. */
class WP_Block_Type_Registry { public static function get_instance() { return new self(); } public function is_registered( $name ) { return 'nope/unknown' !== $name; } }
require_once __DIR__ . '/../inc/public-text.php';
require_once __DIR__ . '/../inc/schedule-block.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** What the page shows: core's parse, core's wp_render_block_visibility_support(), each Scheduled block through its render callback. */
function page_html( array $blocks ) {
	$out = '';
	foreach ( $blocks as $block ) {
		if ( false === ( $block['attrs']['metadata']['blockVisibility'] ?? null ) && WP_Block_Type_Registry::get_instance()->is_registered( $block['blockName'] ) ) { continue; }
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
$b    = static fn( $name, $attrs, $inner ) => "<!-- wp:$name $attrs -->\n$inner\n<!-- /wp:$name -->";
$set  = static fn( $value ) => '{"metadata":{"blockVisibility":' . $value . '}}';
$hide = $set( 'false' );
$cases += array(
	'a hidden block'                            => array( $p( 'w1' ) . $b( 'paragraph', $hide, '<p>w2</p>' ) . $p( 'w3' ), 'w1 w3' ),
	'a hidden block and all it holds'           => array( $b( 'group', $hide, '<div>w1 ' . $p( 'w2' ) . $s( $since, $p( 'w3' ) ) . '</div>' ) . $p( 'w4' ), 'w4' ),
	'a hidden block inside one that is shown'   => array( $b( 'group', '{}', '<div>' . $p( 'w1' ) . $b( 'heading', $hide, '<h2>w2</h2>' ) . $p( 'w3' ) . '</div>' ), 'w1 w3' ),
	'a hidden void block'                       => array( 'w1 <!-- wp:signal-noise/sidenote {"content":"w2","metadata":{"name":"x","blockVisibility":false}} /--> w3', 'w1 w3' ),
	'hidden inside an open Scheduled block'     => array( $s( $since, $p( 'w1' ) . $b( 'paragraph', $hide, '<p>w2</p>' ) ) . 'w3', 'w1 w3' ),
	'an open Scheduled block that is hidden'    => array( $s( '{"from":"2020-01-01 00:00:00","metadata":{"blockVisibility":false}}', 'w1' ) . 'w2', 'w2' ),
	'a hidden block with no closer'             => array( 'w1 <!-- wp:group ' . $hide . ' --><div>w2</div>' . $p( 'w3' ), 'w1' ),
	'the name written with an escape'           => array( $b( 'paragraph', '{"metadata":{"block\u0056isibility":false}}', '<p>w1</p>' ) . 'w2', 'w2' ),
	'hidden on one screen size: still served'   => array( $b( 'paragraph', $set( '{"viewport":{"mobile":false}}' ), '<p>w1</p>' ), 'w1' ),
	'a value that is not the boolean false'     => array( $b( 'paragraph', $set( '"false"' ), 'w1' ) . $b( 'paragraph', $set( '0' ), 'w2' ) . $b( 'paragraph', $set( 'null' ), 'w3' ) . $b( 'paragraph', $set( 'true' ), 'w4' ) . $b( 'paragraph', '{"metadata":"blockVisibility","blockVisibility":false}', 'w5' ), 'w1 w2 w3 w4 w5' ),
	'a type core does not know: still served'   => array( $b( 'nope/unknown', $hide, '<p>w1</p>' ), 'w1' ),
	'the setting named in prose'                => array( '<p>w1 "blockVisibility":false \u0056</p>', 'w1' ),
	'a closer with nothing open: the rest is served as it stands' => array( $p( 'w1' ) . '<!-- /wp:group -->' . $b( 'paragraph', $hide, '<p>w2</p>' ) . $s( $later, 'w3' ), 'w1 w2 w3' ),
	'a hidden block is not an open one'         => array( $b( 'group', $hide, 'w1' ) . '<!-- /wp:group -->' . $b( 'paragraph', $hide, '<p>w2</p>' ), 'w2' ),
	'closers in the wrong order still close'    => array( '<!-- wp:group -->w1 <!-- wp:quote -->w2 <!-- /wp:group --><!-- /wp:quote -->' . $b( 'paragraph', $hide, '<p>w3</p>' ) . 'w4', 'w1 w2 w4' ),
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
ok( $plain . $plain === sn_scheduled_visible_content( $plain . $b( 'group', $hide, $plain ) . $plain ), 'around a hidden block every other byte is as stored' );
$sized = $plain . $b( 'group', $set( '{"viewport":{"mobile":false}}' ), $plain ) . $b( 'nope/unknown', $hide, $plain );
ok( $sized === sn_scheduled_visible_content( $sized ), 'a body whose blocks are all served comes back byte for byte, whatever they are set to' );
foreach ( $cases as $name => $case ) {
	ok( $case[1] === words( sn_scheduled_visible_content( $case[0], true ) ), "asked to keep the limits of an open block, the same words: $name" );
}
$twice = $plain . $wrap( $since, $plain ) . $plain;
ok( $twice === sn_scheduled_visible_content( $twice, true ), 'and an open block stays as stored, with its dates' );
ok( $plain . $wrap( $since, 'w1' ) === sn_scheduled_visible_content( $plain . $wrap( $since, 'w1' . $s( $ended, 'w2' ) ), true ), 'a closed one inside it still goes' );
ok( '' === sn_scheduled_visible_content( null ) && '' === sn_scheduled_visible_content( '' ), 'an empty body is an empty string' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
