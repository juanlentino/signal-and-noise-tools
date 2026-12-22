<?php
/**
 * Shared by the share-card suites: the real card module on a temporary uploads
 * folder, a posts table, and a record of what the edge was asked to drop.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

$GLOBALS['__base']   = sys_get_temp_dir() . '/sn-og-published-' . getmypid();
$GLOBALS['__up_err'] = false;
$GLOBALS['__posts']  = array();
$GLOBALS['__opts']   = array();
$GLOBALS['__hooks']  = array(); // Hook => array( callback, number of arguments it takes ).
$GLOBALS['__asked']  = array(); // Filters the generator asked.
$GLOBALS['__edge']   = array(); // Addresses the edge was asked to drop.
$GLOBALS['__then']   = array(); // The files on disk when it was last asked.
$GLOBALS['__keep']   = '';      // A file the disk refuses to delete.
$GLOBALS['__fonts']  = array(); // Font files the generator is given; none stops it before it draws.
$GLOBALS['__during'] = null;    // Runs while a card is being drawn.
$GLOBALS['__copies'] = array(); // Copies of posts that this request already holds.
// GD draws when it is here. These stand in for it when it is not.
if ( ! function_exists( 'imagettftext' ) ) {
	function imagettftext() {}
	function imagecreatetruecolor() {}
	function imagecolorallocate() {}
	function imagefilledrectangle() {}
	function imagedestroy() {}
	function imagepng( $im, $path ) { return (bool) file_put_contents( $path, 'PNG' ); }
}
function sn_og_imagettfbbox() { return array( 0, 0, 100, 0, 100, 10, 0, 10 ); }
require __DIR__ . '/og-posts-table.php';
/** The copy this request holds, or a fresh one from the table. */
function get_post( $p = null ) { return is_object( $p ) ? $p : ( $GLOBALS['__copies'][ (int) $p ] ?? $GLOBALS['__posts'][ (int) $p ] ?? null ); }
function has_post_thumbnail( $post ) { return false; }
function get_post_modified_time( $f = 'U', $gmt = false, $post = null ) { return 1234; }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['__base'], 'baseurl' => 'https://example.test/uploads', 'error' => $GLOBALS['__up_err'] ); }
function wp_mkdir_p( $d ) { return is_dir( $d ) || mkdir( $d, 0777, true ); }
function wp_delete_file( $f ) { return $f !== $GLOBALS['__keep'] && unlink( $f ); }
function add_action( $tag, $cb, $priority = 10, $args = 1 ) { $GLOBALS['__hooks'][ $tag ] = array( $cb, $args ); }
function wp_is_post_revision() { return false; }
function wp_is_post_autosave() { return false; }
function add_filter() {}
function apply_filters( $tag, $value ) {
	$GLOBALS['__asked'][] = $tag;
	if ( 'sn_og_card_title' === $tag && $GLOBALS['__during'] ) { ( $GLOBALS['__during'] )(); }
	return 'sn_og_font_paths' === $tag ? $GLOBALS['__fonts'] : $value;
}
function get_option( $k, $d = false ) { return $GLOBALS['__opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['__opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__opts'][ $k ] ); return true; }
function sn_cf_purge_prefix( $url ) {
	$GLOBALS['__edge'][] = $url;
	$GLOBALS['__then']   = (array) glob( $GLOBALS['__base'] . '/sn-og/*' );
	return true;
}

require __DIR__ . '/../../inc/og-card-generator.php';

/** Fire a hook the way WordPress does: the callback gets as many arguments as it registered for. */
function fire( $tag, ...$args ) {
	list( $cb, $n ) = $GLOBALS['__hooks'][ $tag ];
	return $cb( ...array_slice( $args, 0, $n ) );
}
/** Store a post in a state, and return it. */
function post_in( $id, $status, $password = '' ) {
	return $GLOBALS['__posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => 'post', 'post_status' => $status, 'post_password' => $password, 'post_title' => 'T', 'post_content' => 'Body.', 'post_excerpt' => '' );
}
/** Put a card file on disk for an id, and return its path. */
function card_on_disk( $id ) {
	$path = sn_og_upload_dir()['path'] . "/post-$id.png";
	file_put_contents( $path, 'PNG' );
	return $path;
}
/** Remove the folder, print the result and stop. */
function cards_done() {
	global $pass, $fail;
	array_map( 'unlink', (array) glob( $GLOBALS['__base'] . '/sn-og/*' ) );
	rmdir( $GLOBALS['__base'] . '/sn-og' );
	rmdir( $GLOBALS['__base'] );
	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail > 0 ? 1 : 0 );
}
$folder = 'https://example.test/uploads/sn-og';
$others = array( 'draft', 'pending', 'private', 'future', 'trash', 'auto-draft', 'inherit' );
