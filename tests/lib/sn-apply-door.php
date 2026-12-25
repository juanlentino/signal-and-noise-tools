<?php
/**
 * The whole write door on a small WordPress, for a suite that calls it as an
 * agent does: core's own block parser, HTML API and kses, and every file the
 * door loads.
 *
 * Posts and options stand in two layers, the database and this request's
 * cache, so a suite can store a row past the cache, as another request does.
 * $GLOBALS['between'] runs once in a call, after the first gate has read the
 * post and before anything is written. snt_door() makes one call and says what
 * came of it.
 */
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'DB_NAME', 'site' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'SNT_TEST_WITH_BLOCKS_PHP', true );

class WP_Error {
	public $code; public $message; private $data; // As in core, the data is read with get_error_data() only.
	public function __construct( $code = '', $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }

/** The database: its named lock, and the queries the checks make. */
class wpdb {
	public $prefix = 'wp_'; public $posts = 'wp_posts'; public $postmeta = 'wp_postmeta'; public $options = 'wp_options';
	public $answer = '1';   // What GET_LOCK says.
	public $on_lock = null; // Runs while the call waits for a lock.
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), is_array( $args[0] ?? null ) ? $args[0] : $args ); }
	public function get_var( $sql ) {
		$GLOBALS['did'][] = $sql;
		if ( str_contains( $sql, 'GET_LOCK' ) && $this->on_lock ) { ( $this->on_lock )(); }
		return str_contains( $sql, 'GET_LOCK' ) ? $this->answer : '1';
	}
	public $last_result = array();
	/** One option's row, past this request's cache. */
	public function query( $sql ) {
		$name              = preg_match( "/option_name = '([^']+)'/", $sql, $m ) ? $m[1] : '';
		$GLOBALS['did'][]  = "read options $name";
		$this->last_result = array_key_exists( $name, $GLOBALS['db']['options'] ) ? array( (object) array( 'option_value' => serialize( $GLOBALS['db']['options'][ $name ] ) ) ) : array();
		return count( $this->last_result );
	}
	public function get_col( $sql ) { return array(); }
	public function get_results( $sql, $output = null ) { return array(); }
	public function esc_like( $s ) { return addcslashes( (string) $s, '_%\\' ); }
}
$GLOBALS['wpdb'] = new wpdb();
$GLOBALS['db']   = array( 'posts' => array(), 'options' => array(), 'meta' => array() );
$GLOBALS['seen'] = array( 'posts' => array(), 'options' => array() );
$GLOBALS['did']  = array();
$GLOBALS['between'] = null;

function snt_door_read( $group, $key ) {
	if ( ! array_key_exists( $key, $GLOBALS['seen'][ $group ] ) && array_key_exists( $key, $GLOBALS['db'][ $group ] ) ) {
		$GLOBALS['did'][]                = "read $group $key";
		$GLOBALS['seen'][ $group ][ $key ] = $GLOBALS['db'][ $group ][ $key ];
	}
	return $GLOBALS['seen'][ $group ][ $key ] ?? null;
}
function wp_cache_get( $key, $group = '' ) { return $GLOBALS['seen'][ $group ][ $key ] ?? false; }
function wp_cache_delete( $key, $group = '' ) { unset( $GLOBALS['seen'][ $group ][ $key ] ); return true; }
function maybe_unserialize( $value ) { return unserialize( $value ); }
function get_post( $id = 0, $output = 'OBJECT' ) {
	$row = is_object( $id ) ? (array) $id : snt_door_read( 'posts', (int) $id );
	return null === $row ? null : ( 'ARRAY_A' === $output ? $row : (object) $row );
}
function get_option( $key, $default = false ) { return snt_door_read( 'options', $key ) ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['db']['options'][ $key ] = $GLOBALS['seen']['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['db']['options'][ $key ], $GLOBALS['seen']['options'][ $key ] ); return true; }
/** As core: the row it has in hand, with the changed fields, is stored whole. That publishes a scheduled post whose time is under a minute away or past, and schedules a published one whose date is later. */
function wp_update_post( $change, $wp_error = false ) {
	if ( ! empty( $GLOBALS['store_fails'] ) ) { return new WP_Error( 'db_update_error', 'Could not update post in the database.' ); }
	$id  = (int) $change['ID'];
	$row = array_merge( snt_door_read( 'posts', $id ), $change );
	if ( in_array( $row['post_status'], array( 'publish', 'future' ), true ) ) { $row['post_status'] = strtotime( $row['post_date_gmt'] ) - strtotime( gmdate( 'Y-m-d H:i:s' ) ) < 60 ? 'publish' : 'future'; }
	$GLOBALS['did'][] = "write posts $id";
	$GLOBALS['db']['posts'][ $id ] = $GLOBALS['seen']['posts'][ $id ] = $row;
	return $id;
}
function _wp_put_post_revision( $post ) {
	$id = 9000 + count( $GLOBALS['db']['posts'] );
	$GLOBALS['did'][]                = "write posts $id";
	$GLOBALS['db']['posts'][ $id ] = array( 'ID' => $id, 'post_type' => 'revision', 'post_parent' => $post['ID'] ) + $post;
	return $id;
}
function get_post_meta( $id, $key, $single = false ) { $v = $GLOBALS['db']['meta'][ $id ][ $key ] ?? null; return $single ? ( $v ?? '' ) : ( null === $v ? array() : array( $v ) ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['db']['meta'][ $id ][ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['db']['meta'][ $id ][ $key ] ); return true; }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl = 0 ) { $GLOBALS['transients'][ $key ] = $value; return true; }
function delete_transient( $key ) { return true; }

function apply_filters( $tag, $value ) {
	if ( 'sn_apply_granted_modes' === $tag ) {
		$then = $GLOBALS['between']; $GLOBALS['between'] = null;
		if ( $then ) { $then(); }
		return array( 'revision', 'publish' );
	}
	return $value;
}
function add_filter() { return true; }
function add_action() { return true; }
function do_action() {}
function add_shortcode() {}
function __( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_url( $u ) { return str_replace( '"', '%22', (string) $u ); }
function wp_slash( $v ) { return $v; } // what is stored is what was sent.
function current_user_can( $cap, $id = null ) { return true; }
function get_current_user_id() { return 1; }
function current_time( $type, $gmt = 0 ) { return '2026-12-01 10:00:00'; }
function home_url( $path = '' ) { return 'https://site.example' . $path; }
function get_permalink( $id ) { return home_url( "/n$id/" ); }
function wp_parse_url( $u, $part = -1 ) { return parse_url( $u, $part ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function post_type_exists( $t ) { return true; }
function post_type_supports( $t, $f ) { return true; }
function get_post_type_object( $t ) { return (object) array( 'public' => true ); }
function wp_revisions_to_keep( $post ) { return -1; }
function wp_get_post_revisions( $id, $args = null ) { return array(); }
function sanitize_textarea_field( $s ) { return sanitize_text_field( $s ); }
function has_action( $hook ) { return isset( $GLOBALS['handlers'][ $hook ] ); }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['booked'][ $hook ] ?? false; }
function wp_schedule_single_event( $when, $hook, $args = array(), $wp_error = false ) { $GLOBALS['booked'][ $hook ] = $when; return true; }
function get_term_by( $field, $value, $taxonomy = '' ) { return $GLOBALS['terms'][ $value ] ?? false; }
function get_term( $id, $taxonomy = '' ) { return array_column( $GLOBALS['terms'], null, 'term_id' )[ $id ] ?? null; }

require __DIR__ . '/wp-core-blocks.php';
require __DIR__ . '/wp-core-kses.php';
foreach ( array( 'corpus-inspect', 'block-fingerprint-engine', 'block-migrations-apply', 'pattern-adoption-apply', 'ai-drift-phrase-suggest', 'emdash-scan', 'ai-link-suggest', 'sn-validate-checks', 'sn-validate-checks-media', 'abilities-update-post-surfaces', 'ai-alt-text-suggest', 'cron-dashboard', 'abilities-cron', 'corpus-integrity-scan', 'tag-consolidation', 'abilities-dismiss', 'abilities-content', 'provenance-core', 'mcp/mcp-rw-audit', 'abilities-sn-apply' ) as $snt_door_file ) {
	require_once dirname( __DIR__, 2 ) . "/inc/$snt_door_file.php";
}

/** Store a post as if saved long ago, before any call: the database has it, this request has not read it, and the logs are empty. */
function snt_door_post( $id, $content, array $fields = array() ) {
	$GLOBALS['db']['options']      = array();
	$GLOBALS['db']['posts'][ $id ] = $fields + array( 'ID' => $id, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A title', 'post_content' => $content, 'post_excerpt' => 'An excerpt.', 'post_name' => "n$id", 'post_password' => '', 'post_parent' => 0, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00', 'post_modified' => '2026-01-01 10:00:00', 'post_modified_gmt' => '2026-01-01 10:00:00' );
	unset( $GLOBALS['seen']['posts'][ $id ] );
}

/**
 * One call at the door, as a new request. $id is a post's, or a whole target for a change that is not on a post.
 *
 * @return array{applied:bool,code:string,status:int,after:?string,told:string,gates:array} code: 'ok', or the refusal's.
 */
function snt_door( $type, $id, array $payload, $fingerprint, $dry_run, $mode = 'publish' ) {
	$GLOBALS['seen'] = array( 'posts' => array(), 'options' => array() );
	$GLOBALS['did']  = array();
	$change = array( 'type' => $type, 'payload' => $payload ) + ( null === $fingerprint ? array() : array( 'fingerprint' => $fingerprint ) );
	$said   = snt_ability_sn_apply( array( 'target' => is_array( $id ) ? $id : array( 'post_id' => $id ), 'change' => $change, 'mode' => $mode, 'dry_run' => $dry_run ) );
	$answer = is_wp_error( $said ) ? (array) json_decode( $said->get_error_message(), true ) : $said;
	return array(
		'applied' => ! empty( $answer['applied'] ),
		'code'    => is_wp_error( $said ) ? $said->get_error_code() : 'ok',
		'status'  => is_wp_error( $said ) ? (int) $said->get_error_data()['status'] : 200,
		'after'   => $answer['diff']['after'] ?? null,
		'told'    => implode( ' | ', array_merge( array( (string) ( $answer['error']['message'] ?? '' ), (string) ( $answer['gates']['fingerprint']['detail'] ?? '' ) ), array_column( $answer['gates']['validation']['findings'] ?? array(), 'message' ) ) ),
		'gates'   => $answer['gates'] ?? array(),
	);
}
