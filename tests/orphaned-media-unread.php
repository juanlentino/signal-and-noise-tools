<?php
/**
 * Orphaned media: an image that could not be checked is not an unused image.
 *
 * WordPress answers a failed read with nothing (null, an empty list, an empty
 * string) and leaves the reason in $wpdb->last_error, which the next read
 * clears. Every read of the check fails here in turn: the scan does not list
 * the image and says so, and the Delete button deletes nothing and says so.
 *
 * Run: php tests/orphaned-media-unread.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
	public function __construct( public $code = '', public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
/** Core's $wpdb as far as the check reads it: a read clears last_error, a failed one sets it. */
class Unread_Wpdb {
	public $posts      = 'wp_posts';
	public $postmeta   = 'wp_postmeta';
	public $last_error = '';
	public function prepare( $sql, ...$args ) {
		foreach ( $args as $a ) { $sql = preg_replace( '/%[ds]/', addcslashes( (string) $a, '\\$' ), $sql, 1 ); }
		return str_replace( '%%', '%', $sql );
	}
	public function esc_like( $s ) { return $s; }
	/** @return bool Whether this read answers. */
	public function read( $sql ) {
		$fails            = '' !== $GLOBALS['fails'] && 1 === preg_match( $GLOBALS['fails'], $sql );
		$this->last_error = $fails ? 'Lost connection to MySQL server during query' : '';
		return ! $fails;
	}
	public function get_var( $sql ) { return $this->read( $sql ) ? '0' : null; } // nothing refers to any image.
	public function get_col( $sql ) { return $this->read( $sql ) ? array() : array(); }
	public function get_results( $sql ) { return $this->read( $sql ) ? $GLOBALS['images'] : array(); }
}
$GLOBALS['wpdb'] = new Unread_Wpdb();

function add_action() {}
function __( $s ) { return $s; }
function _n( $one, $many, $n ) { return 1 === $n ? $one : $many; }
function wp_basename( $p ) { return basename( (string) $p ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function current_user_can() { return true; }
function delete_transient() { return true; }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'attachment', 'guid' => "https://example.test/up/image-$id.jpg" ); }
function wp_delete_attachment( $id ) { $GLOBALS['deleted'][] = $id; return get_post( $id ); }
function get_theme_mod() { return 0; }
function get_option( $k, $d = false ) { if ( 'site_icon' === $k ) { $GLOBALS['wpdb']->read( 'option site_icon' ); } return $d; } // not autoloaded: one read.
// Core keeps a post's meta after the first read, a failed one as "has none".
function wp_cache_delete( $id, $group ) { unset( $GLOBALS['cache'][ $group ][ $id ] ); return true; }
function meta_of( $id ) {
	if ( ! isset( $GLOBALS['cache']['post_meta'][ $id ] ) ) {
		$GLOBALS['cache']['post_meta'][ $id ] = $GLOBALS['wpdb']->read( "meta of $id" ) ? array( 'file' => "image-$id-scaled.jpg" ) : array();
	}
	return $GLOBALS['cache']['post_meta'][ $id ];
}
function get_attached_file( $id ) { return meta_of( $id )['file'] ?? ''; }
function wp_get_original_image_path( $id ) { $GLOBALS['wpdb']->read( "post row of $id" ); return false; }
function wp_get_attachment_metadata( $id ) { return meta_of( $id ); }
function wp_get_attachment_url() { return false; }

require_once __DIR__ . '/../inc/health-checks.php';
require_once __DIR__ . '/../inc/ai-orphan-suggest.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
/** A new request in which the reads matching $fails do not answer. */
function request( $fails ) { $GLOBALS['fails'] = $fails; $GLOBALS['deleted'] = array(); $GLOBALS['cache'] = array(); $GLOBALS['wpdb']->last_error = ''; }

$row               = static fn( $id ) => array( 'ID' => $id, 'post_title' => "Image $id", 'guid' => "https://example.test/up/image-$id.jpg", 'post_date_gmt' => '2020-01-01 00:00:00' );
$GLOBALS['images'] = array( $row( 7 ), $row( 8 ) );

request( '' );
$check = sn_health_check_orphaned_media();
ok( 2 === $check['count'] && null === $check['skipped'], 'control: with every read answered, both unused images are listed' );
ok( true === ( snt_ai_orphan_apply_impl( 7 )['deleted'] ?? null ) && array( 7 ) === $GLOBALS['deleted'], 'control: and Delete deletes one' );

$reads = array(
	'the featured images'     => '/_thumbnail_id/',
	'the site icon'           => '/site_icon/',
	'the image block'         => '/REGEXP/',
	'the image\'s own record' => '/^meta of/',
	'the original file'       => '/^post row/',
	'the post bodies'         => '/post_content LIKE/',
	'the custom fields'       => '/meta_value LIKE/',
);
foreach ( $reads as $what => $fails ) {
	echo "\nRead: $what\n";
	request( $fails );
	$r = snt_ai_orphan_apply_impl( 7 );
	ok( array() === $GLOBALS['deleted'], 'Delete deletes nothing' );
	ok( $r instanceof WP_Error && 'snt_orphan_not_checked' === $r->get_error_code() && 503 === $r->get_error_data()['status'], 'and answers that it could not check' );
	ok( empty( $GLOBALS['cache']['post_meta'][7] ) === ! isset( $GLOBALS['cache']['post_meta'][7] ), 'no record is left behind as "has none"' );
	request( $fails );
	$check = sn_health_check_orphaned_media();
	ok( 0 === $check['count'] && is_string( $check['skipped'] ), 'the scan lists no image, and says it did not check them' );
}

echo "\nOne image of two\n";
request( '/image-8\.jpg/' );
$check = sn_health_check_orphaned_media();
ok( array( 7 ) === array_column( $check['findings'], 'subject_id' ), 'the image that was checked is listed, the other is not' );
ok( 0 === strpos( (string) $check['skipped'], '1 image could not be checked' ), 'and the check says how many it could not check: ' . $check['skipped'] );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
