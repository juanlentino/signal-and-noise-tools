<?php
/**
 * A small site for the suites of the notes in Spanish: core's own hooks,
 * formatting, kses, block parser and HTML API over posts, rows, options,
 * events and users kept in arrays. NOT a suite (tests/run.sh reads tests/*.php).
 *
 * The plugin's own files run for real: inc/bilingual.php with inc/note-es.php,
 * inc/post-settings.php, inc/indexnow.php. The AI plugin's ability is answered
 * by $GLOBALS['w']['answer'], a callable that gets the content and returns what
 * the model would. Nothing here reaches a provider.
 *
 * As in core, a request reads a post, its rows, an option, a list of posts and
 * the booked events once and answers from that copy until it writes them or
 * drops the copy. $GLOBALS['w'] is what is stored; new_request() starts with no
 * copies, and another_request( $f ) runs $f as someone else's in the middle of
 * this one.
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
define( 'SNT_PATH', dirname( __DIR__, 2 ) . '/' );
foreach ( array( 'MINUTE' => 60, 'HOUR' => 3600, 'DAY' => 86400 ) as $k => $v ) { define( $k . '_IN_SECONDS', $v ); }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function done() { global $pass, $fail; echo "\nResult: $pass passed, $fail failed.\n"; exit( $fail ? 1 : 0 ); }

$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
if ( ! is_file( "$inc/formatting.php" ) ) {
	echo "FAIL: core is not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\nResult: 0 passed, 1 failed.\n";
	exit( 1 );
}
define( 'SNT_TEST_WITH_BLOCKS_PHP', true );
require "$inc/plugin.php";
require "$inc/class-wp-error.php";
require "$inc/formatting.php";
require "$inc/shortcodes.php";
unset( $GLOBALS['shortcode_tags'] ); // wp-core-kses.php names the site's.
require __DIR__ . '/wp-core-blocks.php';
require __DIR__ . '/wp-core-kses.php';
add_filter( 'sanitize_title', 'sanitize_title_with_dashes', 10, 3 );

$GLOBALS['w'] = array( 'posts' => array(), 'meta' => array(), 'opt' => array( 'blog_charset' => 'UTF-8' ), 'cron' => array(), 'user' => 0, 'caps' => array( 1 => true ), 'theme' => true, 'pages' => false, 'redirects' => array(), 'month' => 0.0, 'budget' => 0, 'usage' => array(), 'asked' => array(), 'checked' => array(), 'answer' => null, 'check' => null, 'ability' => true );
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n, $d = 0 ) { return number_format( (float) $n, $d ); }
function wp_date( $f, $t = null ) { return gmdate( $f, $t ?? time() ); }
function esc_html__( $s, $d = null ) { return esc_html( $s ); }
function esc_attr__( $s, $d = null ) { return esc_attr( $s ); }
function sn_cf_purge_together( $step ) { $step(); }
function absint( $n ) { return abs( (int) $n ); }
function is_utf8_charset() { return true; }
function _canonical_charset( $c ) { return "UTF-8"; }
function wp_is_valid_utf8( $s ) { return mb_check_encoding( $s, 'UTF-8' ); }
function wp_has_noncharacters( string $s ): bool { return false; }
function mbstring_binary_safe_encoding() {}
function reset_mbstring_encoding() {}
function is_wp_error( $x ) { return $x instanceof WP_Error; }

// ── What this request has read.
$GLOBALS['w']['changed'] = 0; // Core's stamp: some post or row was written.
function new_request() { $GLOBALS['copy'] = array( 'opt' => array(), 'cron' => $GLOBALS['w']['cron'], 'posts' => array(), 'meta' => array(), 'changed' => null, 'lists' => array() ); }
new_request();
function another_request( callable $f, $user = 1 ) {
	$mine = array( $GLOBALS['copy'], $GLOBALS['w']['user'] );
	new_request();
	$GLOBALS['w']['user'] = $user;
	try { return $f(); } finally { list( $GLOBALS['copy'], $GLOBALS['w']['user'] ) = $mine; }
}
function snt_test_changed() { $GLOBALS['copy']['changed'] = ++$GLOBALS['w']['changed']; }
function wp_cache_delete( $k, $group = '' ) {
	if ( 'options' === $group ) { unset( $GLOBALS['copy']['opt'][ $k ] ); $GLOBALS['copy']['cron'] = 'alloptions' === $k ? null : $GLOBALS['copy']['cron']; } // Core keeps the events in an option that every request loads at its start.
	return true;
}
function clean_post_cache( $id ) { $id = $id instanceof WP_Post ? $id->ID : (int) $id; if ( get_post( $id ) ) { unset( $GLOBALS['copy']['posts'][ $id ], $GLOBALS['copy']['meta'][ $id ] ); snt_test_changed(); } }

function get_option( $k, $d = false ) { if ( ! array_key_exists( $k, $GLOBALS['copy']['opt'] ) ) { $GLOBALS['copy']['opt'][ $k ] = $GLOBALS['w']['opt'][ $k ] ?? null; } return $GLOBALS['copy']['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { if ( get_option( $k ) === $v ) { return false; } $GLOBALS['w']['opt'][ $k ] = $GLOBALS['copy']['opt'][ $k ] = $v; return true; }
function add_option( $k, $v, $x = '', $a = null ) { return false === get_option( $k ) && update_option( $k, $v ); }
function delete_option( $k ) { unset( $GLOBALS['w']['opt'][ $k ], $GLOBALS['copy']['opt'][ $k ] ); return true; }
function get_current_user_id() { return $GLOBALS['w']['user']; }
function wp_set_current_user( $id ) { $GLOBALS['w']['user'] = (int) $id; kses_init(); }
function user_can( $id, $cap, ...$x ) { $c = $GLOBALS['w']['caps'][ (int) $id ] ?? false; return is_array( $c ) ? in_array( $cap, $c, true ) : (bool) $c; }
function current_user_can( $cap, ...$x ) { return user_can( $GLOBALS['w']['user'], $cap ); }
function current_theme_supports( $f ) { return (bool) ( $GLOBALS['w'][ array( 'sn-notes-in-spanish' => 'theme', 'sn-pages-in-spanish' => 'pages' )[ $f ] ?? '' ] ?? false ); }
function sn_redirect_target( $path ) { return in_array( $path, $GLOBALS['w']['redirects'], true ) ? '/x' : ''; }
function snt_test_cron() { return $GLOBALS['copy']['cron'] ??= $GLOBALS['w']['cron']; }
function wp_next_scheduled( $h, $a = array() ) { return snt_test_cron()[ $h ] ?? false; }
function wp_schedule_event( $at, $every, $h, $a = array() ) { $GLOBALS['w']['cron'] = $GLOBALS['copy']['cron'] = array( $h => $at ) + snt_test_cron(); return true; } // Core stores the whole list each time.
function wp_clear_scheduled_hook( $h, $a = array() ) { $GLOBALS['w']['cron'] = $GLOBALS['copy']['cron'] = array_diff_key( snt_test_cron(), array( $h => 1 ) ); return 1; }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function sn_setting( $k, $d = null ) { return 'theme.ai_monthly_budget' === $k ? $GLOBALS['w']['budget'] : ( $GLOBALS['w']['set'][ $k ] ?? $d ); }

// ── Posts and their rows, with core's save filters and its order of hooks.
#[AllowDynamicProperties]
class WP_Post { public function __construct( array $row ) { foreach ( $row as $k => $v ) { $this->$k = $v; } } }
function _prime_post_caches( $ids, $terms = true, $meta = true ) { foreach ( $ids as $id ) { $GLOBALS['copy']['posts'][ $id ] ??= $GLOBALS['w']['posts'][ $id ] ?? null; } }
function get_post( $id ) { if ( $id instanceof WP_Post ) { return $id; } $id = (int) $id; if ( ! isset( $GLOBALS['copy']['posts'][ $id ] ) ) { $GLOBALS['w']['alone'] = ( $GLOBALS['w']['alone'] ?? 0 ) + 1; _prime_post_caches( array( $id ) ); } $row = $GLOBALS['copy']['posts'][ $id ]; return $row ? new WP_Post( $row ) : null; }
function get_post_type( $id ) { return get_post( $id )->post_type ?? false; }
function get_post_status( $id ) { return get_post( $id )->post_status ?? false; }
function get_the_title( $id ) { return get_post( $id )->post_title ?? ''; }
function get_post_meta( $id, $k = '', $one = false ) { $GLOBALS['copy']['meta'][ $id ] ??= $GLOBALS['w']['meta'][ $id ] ?? array(); return '' === $k ? $GLOBALS['copy']['meta'][ $id ] : $GLOBALS['copy']['meta'][ $id ][ $k ] ?? ( $one ? '' : array() ); }
function update_post_meta( $id, $k, $v ) { $v = wp_unslash( $v ); $v = is_scalar( $v ) ? (string) $v : $v; $was = get_post_meta( $id )[ $k ] ?? null; if ( $was === $v ) { return false; } $GLOBALS['w']['meta'][ $id ][ $k ] = $v; unset( $GLOBALS['copy']['meta'][ $id ] ); snt_test_changed(); do_action( null === $was ? 'added_post_meta' : 'updated_post_meta', 0, $id, $k, $v ); return true; }
function delete_post_meta( $id, $k ) { $was = isset( $GLOBALS['w']['meta'][ $id ][ $k ] ); unset( $GLOBALS['w']['meta'][ $id ][ $k ], $GLOBALS['copy']['meta'][ $id ] ); if ( $was ) { snt_test_changed(); do_action( 'deleted_post_meta', array( 0 ), $id, $k, '' ); } return $was; }
function wp_unique_post_slug( $slug, $id, $status, $type, $parent ) { foreach ( $GLOBALS['w']['posts'] as $p ) { if ( $p['ID'] !== (int) $id && ( $p['post_type'] === $type || ( 'page' === $type && 'attachment' === $p['post_type'] ) ) && $p['post_name'] === $slug && ( 'page' !== $type || (int) $p['post_parent'] === (int) $parent ) ) { return $slug . '-2'; } } return apply_filters( 'wp_unique_post_slug_is_bad_flat_slug', false, $slug, $type ) ? $slug . '-2' : $slug; }
function wp_insert_post( $row, $err = false ) {
	$id   = (int) ( $row['ID'] ?? 0 );
	$old  = $GLOBALS['w']['posts'][ $id ] ?? null;
	$row  = wp_unslash( $row );
	$meta = $row['meta_input'] ?? array();
	unset( $row['meta_input'], $row['edit_date'] );
	foreach ( array( 'title', 'content', 'excerpt' ) as $f ) { if ( isset( $row[ "post_$f" ] ) ) { $row[ "post_$f" ] = wp_unslash( apply_filters( "{$f}_save_pre", wp_slash( $row[ "post_$f" ] ) ) ); } }
	$id  = $id ? $id : 1 + max( array_merge( array( 0 ), array_keys( $GLOBALS['w']['posts'] ) ) );
	$new = array( 'ID' => $id ) + $row + ( $old ?? array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => '', 'post_content' => '', 'post_excerpt' => '', 'post_name' => '', 'post_parent' => 0, 'post_author' => 1, 'post_date' => '', 'post_date_gmt' => '', 'post_password' => '' ) );
	if ( in_array( $new['post_status'], array( 'publish', 'future' ), true ) && '' !== $new['post_date_gmt'] ) { $new['post_status'] = $new['post_date_gmt'] > gmdate( 'Y-m-d H:i:s' ) ? 'future' : 'publish'; } // The date decides, both ways.
	$was = $old['post_status'] ?? 'new';
	if ( 'trash' === $new['post_status'] && ! in_array( $was, array( 'new', 'trash' ), true ) ) { $meta['_wp_desired_post_slug'] = $new['post_name']; $new['post_name'] .= '__trashed'; } // The Trash frees the address, as in core.
	if ( 'trash' === $was && 'trash' !== $new['post_status'] ) { $new['post_name'] = get_post_meta( $id, '_wp_desired_post_slug', true ); }
	$GLOBALS['w']['posts'][ $id ] = $new;
	foreach ( $meta as $k => $v ) { update_post_meta( $id, $k, wp_slash( $v ) ); } // Before the copy goes, as in core: who hears of a row still reads the post from before.
	unset( $GLOBALS['copy']['posts'][ $id ], $GLOBALS['copy']['meta'][ $id ] );
	snt_test_changed();
	do_action( 'transition_post_status', $new['post_status'], $old['post_status'] ?? 'new', get_post( $id ) );
	if ( $old ) { do_action( 'post_updated', $id, get_post( $id ), new WP_Post( $old ) ); if ( 'sn_note_es' !== $new['post_type'] ) { $GLOBALS['w']['revisions'][ $id ][] = $new; } } // As in core: what an update saved is kept, a first save is not.
	do_action( "save_post_{$new['post_type']}", $id, get_post( $id ), null !== $old );
	do_action( 'wp_after_insert_post', $id, get_post( $id ), null !== $old, $old ? new WP_Post( $old ) : null );
	return $id;
}
function wp_update_post( $row, $err = false ) { return wp_insert_post( $row + wp_slash( get_object_vars( get_post( $row['ID'] ) ) ), $err ); } // Over the copy this request has, as core does.
function wp_trash_post( $id ) { update_post_meta( $id, '_wp_trash_meta_status', get_post_status( $id ) ); return wp_update_post( array( 'ID' => $id, 'post_status' => 'trash' ) ); }
function wp_untrash_post( $id ) { delete_post_meta( $id, '_wp_trash_meta_status' ); return wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) ); }
if ( ! function_exists( 'wp_get_post_revisions' ) ) { function wp_get_post_revisions( $id, $q = array() ) { return array_map( static fn( $row ) => new WP_Post( $row ), array_slice( array_reverse( $GLOBALS['w']['revisions'][ $id ] ?? array() ), 0, $q['posts_per_page'] ?? null ) ); } }
function get_posts( $q ) {
	$key = ( $GLOBALS['copy']['changed'] ??= $GLOBALS['w']['changed'] ) . serialize( $q );
	$ids = $GLOBALS['copy']['lists'][ $key ] ??= snt_test_query( $q );
	if ( 'ids' === ( $q['fields'] ?? '' ) ) { return $ids; }
	_prime_post_caches( $ids ); // A list of whole posts reads them together.
	return array_map( 'get_post', $ids );
}
function snt_test_query( $q ) {
	$GLOBALS['w']['queries'] = ( $GLOBALS['w']['queries'] ?? 0 ) + 1;
	$out = array();
	foreach ( $GLOBALS['w']['posts'] as $id => $p ) {
		if ( ! in_array( $p['post_type'], (array) ( $q['post_type'] ?? 'post' ), true ) || ! in_array( $p['post_status'], (array) ( $q['post_status'] ?? 'publish' ), true ) ) { continue; }
		if ( isset( $q['meta_key'] ) && ! isset( $q['meta_value'] ) && ! isset( $GLOBALS['w']['meta'][ $id ][ $q['meta_key'] ] ) ) { continue; }
		if ( isset( $q['meta_key'], $q['meta_value'] ) && (string) ( $GLOBALS['w']['meta'][ $id ][ $q['meta_key'] ] ?? '' ) !== (string) ( $q['meta_value'] ?? '' ) ) { continue; }
		if ( false === ( $q['has_password'] ?? null ) && '' !== $p['post_password'] ) { continue; }
		$out[ $id ] = 'ID' === ( $q['orderby'] ?? '' ) ? $id : $p['post_date'];
	}
	'ASC' === ( $q['order'] ?? 'DESC' ) ? asort( $out ) : arsort( $out );
	return ( $q['posts_per_page'] ?? -1 ) > 0 ? array_slice( array_keys( $out ), 0, $q['posts_per_page'] ) : array_keys( $out );
}

// ── The other half, for real: the type and its pair, the search fields, what may be indexed and whom IndexNow tells.
function get_locale() { return 'en_US'; }
function current_time( $type, $gmt = 0 ) { return $GLOBALS['w']['now'] ?? time(); } // The site is on UTC.
function wp_cache_get_last_changed( $group ) { return (string) ( $GLOBALS['copy']['changed'] ??= $GLOBALS['w']['changed'] ); }
function update_postmeta_cache( $ids ) { array_map( 'get_post_meta', $ids ); }
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
const OBJECT = 'OBJECT';
function get_page_uri( $p ) { $p = get_post( $p ); $up = $p->post_parent ? get_post( $p->post_parent ) : null; return ( $up ? get_page_uri( $up ) . '/' : '' ) . $p->post_name; }
// As in core: a type named alone finds a media file at the address too, a list finds its types only, and '.' is the name of a draft that has none yet.
function get_page_by_path( $path, $out = OBJECT, $type = 'page' ) { $GLOBALS['by_path'] = ( $GLOBALS['by_path'] ?? 0 ) + 1; $media = null; $path = trim( $path, './' ); foreach ( array_keys( $GLOBALS['w']['posts'] ) as $id ) { $p = get_post( $id ); if ( ( '' === $p->post_name && 'auto-draft' !== $p->post_status ) || 'trash' === $p->post_status || get_page_uri( $p ) !== $path ) { continue; } if ( in_array( $p->post_type, (array) $type, true ) ) { return $p; } if ( ! is_array( $type ) && 'attachment' === $p->post_type ) { $media = $p; } } return $media; }
function get_post_field( $f, $id ) { return get_post( $id )->$f ?? ''; }
function wp_schedule_single_event( $at, $h, $a = array() ) { $GLOBALS['w']['once'][] = array( $h, $a ); return true; }
function wp_parse_url( $u, $part = -1 ) { return parse_url( $u, $part ); }
function home_url( $p = '' ) { return 'https://example.test' . $p; }
// A suite about the edge cache or the addresses brings its own.
if ( ! function_exists( 'sn_cf_is_configured' ) ) { function sn_cf_is_configured() { return false; } }
if ( ! function_exists( 'sn_cf_listed_fields' ) ) { function sn_cf_listed_fields( $post, array $extra ) { return array( $post->post_title, $post->post_name, $post->post_excerpt ); } }
if ( ! function_exists( 'sn_seo_record_render_change' ) ) { function sn_seo_record_render_change() {} }
if ( ! function_exists( 'get_permalink' ) ) { function get_permalink( $p ) { $p = get_post( $p ); return home_url( 'publish' === $p->post_status ? array( 'post' => '/notes/', 'sn_note_es' => '/notas/', 'page' => '/' )[ $p->post_type ] . get_page_uri( $p ) . '/' : '/?p=' . $p->ID ); } }
foreach ( array( 'post-settings', 'bilingual', 'indexnow' ) as $f ) { require SNT_PATH . "inc/$f.php"; }

// ── Core's block types, the parts the reader uses: attributes as core and the theme register them.
class WP_Block_Type_Registry {
	public static function get_instance() { static $i; return $i ??= new self(); }
	public function is_registered( $name ) { return null !== $this->get_registered( $name ); }
	public function get_registered( $name ) {
		$rich  = static fn( $sel ) => array( 'type' => 'rich-text', 'source' => 'rich-text' ) + ( $sel ? array( 'selector' => $sel ) : array() );
		$cells = array( 'type' => 'array', 'source' => 'query', 'selector' => 'td,th', 'query' => array( 'content' => $rich( '' ), 'scope' => array( 'type' => 'string', 'source' => 'attribute', 'attribute' => 'scope' ) ) );
		$rows  = static fn( $part ) => array( 'type' => 'array', 'source' => 'query', 'selector' => "$part tr", 'query' => array( 'cells' => $cells ) );
		$types = array(
			'core/paragraph' => array( 'content' => $rich( 'p' ), 'dropCap' => array( 'type' => 'boolean' ) ),
			'core/heading'   => array( 'content' => $rich( 'h1,h2,h3,h4,h5,h6' ), 'level' => array( 'type' => 'number' ) ),
			'core/list-item' => array( 'content' => $rich( 'li' ) ),
			'core/list'      => array( 'ordered' => array( 'type' => 'boolean' ), 'values' => array( 'type' => 'string', 'source' => 'html', 'selector' => 'ol,ul' ) ),
			'core/table'     => array( 'caption' => $rich( 'figcaption' ), 'head' => $rows( 'thead' ), 'body' => $rows( 'tbody' ), 'foot' => $rows( 'tfoot' ) ),
			'core/image'     => array( 'caption' => $rich( '.wp-element-caption' ), 'alt' => array( 'type' => 'string', 'source' => 'attribute', 'selector' => 'img', 'attribute' => 'alt' ) ),
			'core/quote'     => array( 'citation' => $rich( 'cite' ) ),
			'core/code'      => array( 'content' => $rich( 'code' ) ),
			'core/group' => array(), 'core/columns' => array(), 'core/column' => array(), 'core/html' => array(), 'core/embed' => array( 'caption' => $rich( 'figcaption' ) ), 'core/shortcode' => array(), 'core/spacer' => array(),
		);
		if ( isset( $types[ $name ] ) ) { return (object) array( 'attributes' => $types[ $name ], 'render_callback' => null ); }
		return 0 === strpos( $name, 'signal-noise/' ) ? (object) array( 'attributes' => array(), 'render_callback' => 'x' ) : null;
	}
}

if ( ! function_exists( "sn_cf_purge_tag" ) ) { function sn_cf_purge_tag( $t = "save" ) { return true; } }
