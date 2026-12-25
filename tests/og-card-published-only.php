<?php
/**
 * A share card exists only while its post is published without a password.
 *
 * The test every path asks, the generator, a post that changes while its card is
 * drawn, a save that holds an older copy of its post, the save sync, the
 * permanent delete, and the edge request each removal sends.
 * tests/og-card-folder-check.php covers the five-minute check.
 *
 * Run: php tests/og-card-published-only.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

require __DIR__ . '/lib/og-card-fixture.php';

echo "Group: the test every path asks\n";
ok( true === sn_og_card_allowed_for_post( post_in( 1, 'publish' ) ), 'a published post without a password may have a card' );
ok( false === sn_og_card_allowed_for_post( post_in( 1, 'publish', 'pw' ) ), 'a published post with a password may not' );
foreach ( $others as $status ) {
	ok( false === sn_og_card_allowed_for_post( post_in( 1, $status ) ), "a post in state $status may not" );
}
ok( false === sn_og_card_allowed_for_post( (object) array( 'ID' => 1 ) ), 'an object that carries no status may not' );

echo "\nGroup: the generator stops before it reads a font\n";
foreach ( $others as $status ) {
	post_in( 2, $status );
	$GLOBALS['__asked'] = array();
	ok( false === sn_generate_og_card( 2 ) && ! in_array( 'sn_og_font_paths', $GLOBALS['__asked'], true ), "state $status: no card, no font asked" );
}
post_in( 2, 'publish' );
$GLOBALS['__asked'] = array();
sn_generate_og_card( 2 );
ok( in_array( 'sn_og_font_paths', $GLOBALS['__asked'], true ), 'control: a published post reaches the fonts' );

echo "\nGroup: the post changes while its card is drawn\n";
$GLOBALS['__fonts'] = array( 'bebas' => __FILE__, 'dmmono' => __FILE__ ); // Not fonts: GD warns, and still writes the file.
$png                = sn_og_upload_dir()['path'] . '/post-5.png';
$changes            = array(
	'withdrawn to draft'  => static fn() => post_in( 5, 'draft' ),
	'trashed'             => static fn() => post_in( 5, 'trash' ),
	'given a password'    => static fn() => post_in( 5, 'publish', 'pw' ),
	'deleted permanently' => static function () { unset( $GLOBALS['__posts'][5] ); },
);
foreach ( $changes as $label => $change ) {
	post_in( 5, 'publish' )->post_excerpt = 'A line.';
	$GLOBALS['__copies'] = array( 5 => $GLOBALS['__posts'][5] );
	$GLOBALS['__during'] = $change;
	$GLOBALS['__edge']   = array();
	ok( false === @sn_generate_og_card( 5 ) && ! file_exists( $png ) && array( "$folder/post-5.png" ) === $GLOBALS['__edge'], "$label: no card is left, and the edge drops its address" );
}
$GLOBALS['__during'] = null;
$GLOBALS['__copies'] = array();
$GLOBALS['__edge']   = array();
post_in( 5, 'publish' )->post_excerpt = 'A line.';
$old = array();
set_error_handler( static function ( $no, $message ) use ( &$old ) { return (bool) $old[] = $message; }, E_DEPRECATED );
ok( true === @sn_generate_og_card( 5 ) && file_exists( $png ) && array() === $GLOBALS['__edge'], 'control: a post that did not change keeps the card it got' );
restore_error_handler();
ok( array() === $old, 'drawing a card calls no function this PHP has deprecated: ' . implode( ', ', $old ) );
$GLOBALS['wpdb']->down = true;
ok( true === @sn_generate_og_card( 5 ) && file_exists( $png ), 'a read that fails removes nothing: the five-minute check decides' );
$GLOBALS['wpdb']->down = false;
unlink( $png );

echo "\nGroup: the stored post decides, not the copy a request holds\n";
$copy = post_in( 5, 'draft' );
$copy->post_excerpt  = 'A line.';
$GLOBALS['__copies'] = array( 5 => $copy );
post_in( 5, 'publish' );
ok( true === @sn_generate_og_card( 5 ) && file_exists( $png ), 'the copy says draft and the stored post is published: the card is made' );
$GLOBALS['__edge'] = array();
fire( 'wp_after_insert_post', 5, $copy, true, $copy );
ok( file_exists( $png ) && array() === $GLOBALS['__edge'], 'a draft save that ends after the post was published leaves its card alone' );
$GLOBALS['wpdb']->down = true;
fire( 'wp_after_insert_post', 5, $copy, true, $copy );
ok( ! file_exists( $png ) && array( "$folder/post-5.png" ) === $GLOBALS['__edge'], 'when the stored post cannot be read, the copy decides' );
$GLOBALS['wpdb']->down = false;
$GLOBALS['__copies']   = array();
$GLOBALS['__fonts']    = array();

echo "\nGroup: a save that leaves the published state removes the card, then its edge copies\n";
$was = post_in( 3, 'publish' );
foreach ( $others as $status ) {
	$file = card_on_disk( 3 );
	$post = post_in( 3, $status );
	$GLOBALS['__edge'] = array();
	ok( null === sn_og_image_url_for_post( $post ), "state $status: the page names no card" );
	fire( 'wp_after_insert_post', 3, $post, true, $was );
	ok( ! file_exists( $file ), "state $status: the save removes the file" );
	ok( array( "$folder/post-3.png" ) === $GLOBALS['__edge'] && ! in_array( $file, $GLOBALS['__then'], true ), "state $status: the edge drops that address, whatever its query string, once the file is gone" );
}
$GLOBALS['__edge'] = array();
fire( 'wp_after_insert_post', 3, post_in( 3, 'draft' ), true, $was );
ok( array() === $GLOBALS['__edge'], 'control: a draft that never had a card asks the edge nothing' );
$file = card_on_disk( 3 );
$GLOBALS['__keep'] = $file;
ok( false === sn_og_delete_card( 3 ) && array() === $GLOBALS['__edge'], 'a file the disk will not delete: the answer is false, and the edge is not asked' );
$GLOBALS['__keep'] = '';

echo "\nGroup: a page and its translation\n";
function sn_lang_es_counterpart( $id ) { return 40 === $id ? 41 : 0; }
foreach ( array( 40, 41 ) as $id ) { post_in( $id, 'publish' )->post_type = 'page'; $GLOBALS['__posts'][ $id ]->post_excerpt = 'A line.'; }
$es                 = sn_og_upload_dir()['path'] . '/post-41.png';
$GLOBALS['__fonts'] = array( 'bebas' => __FILE__, 'dmmono' => __FILE__ );
@fire( 'wp_after_insert_post', 40, $GLOBALS['__posts'][40], true, null );
ok( file_exists( $es ), 'a save of the English page draws the Spanish card again: it may quote that page' );
ok( in_array( "$folder/post-41.png", $GLOBALS['__edge'], true ), 'and the edge drops its address, which stays the same' );
unlink( $es ); post_in( 40, 'draft' );
@fire( 'wp_after_insert_post', 40, $GLOBALS['__posts'][40], true, null );
ok( file_exists( $es ), 'and so does taking the English page down' );
unlink( $es );
$GLOBALS['__fonts'] = $GLOBALS['__edge'] = array();
@fire( 'wp_after_insert_post', 40, $GLOBALS['__posts'][40], true, null );
ok( array() === $GLOBALS['__edge'], 'a Spanish card that is not drawn again asks the edge nothing' );
$GLOBALS['__fonts'] = array( 'bebas' => __FILE__, 'dmmono' => __FILE__ );
$en                 = $GLOBALS['__posts'][40];
unset( $GLOBALS['__posts'][40] ); // deleted without the trash: no save of it is left to follow.
ok( isset( $GLOBALS['__hooks']['after_delete_post'] ), 'a permanent delete is followed when the page is gone' );
@fire( 'after_delete_post', 40, $en );
ok( file_exists( $es ) && array( "$folder/post-41.png" ) === $GLOBALS['__edge'], 'and the Spanish card is drawn again, without the page it quoted' );
unlink( $es );
$GLOBALS['__fonts'] = $GLOBALS['__edge'] = array();

echo "\nGroup: a save of a published post makes its card\n";
foreach ( array( 'post' => true, 'page' => true, 'wp_block' => false ) as $type => $drawn ) {
	$post = post_in( 3, 'publish' );
	$post->post_type    = $type;
	$GLOBALS['__asked'] = array();
	fire( 'wp_after_insert_post', 3, $post, true, post_in( 4, 'draft' ) );
	ok( $drawn === in_array( 'sn_og_font_paths', $GLOBALS['__asked'], true ), "type $type: " . ( $drawn ? 'the save reaches the generator' : 'a save makes no card' ) );
}
ok( file_exists( $file ) && array() === $GLOBALS['__edge'], 'control: a published post keeps its card' );
fire( 'before_delete_post', 3, $post );
ok( ! file_exists( $file ) && array( "$folder/post-3.png" ) === $GLOBALS['__edge'], 'a permanent delete removes the file and its edge copies' );

cards_done();
