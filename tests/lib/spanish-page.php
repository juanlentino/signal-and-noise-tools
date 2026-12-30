<?php
/**
 * A Spanish page, for a test: core's real hooks, and stand-ins for core's texts,
 * figures and dates that ask the same filters core asks. Set $GLOBALS['lang']
 * and call draw() to start a page, undraw() to end it.
 *
 * With $GLOBALS['marking'] on, every sentence of the plugin comes out between
 * ⟦ and ⟧, and $GLOBALS['asked'] lists the English ones that were asked for
 * while a Spanish page was drawn.
 *
 * Needs SNT_WP_HTML_API=<wp>/wp-includes/html-api.
 */
$inc = dirname( rtrim( (string) getenv( 'SNT_WP_HTML_API' ), '/' ) );
if ( ! is_file( "$inc/plugin.php" ) ) {
	echo "FAIL: core is not on this machine. Run bash tools/fetch-wp-test-core.sh <dir>, then set SNT_WP_HTML_API=<dir>/wp-includes/html-api.\nResult: 0 passed, 1 failed.\n";
	exit( 1 );
}
require_once "$inc/plugin.php";
defined( 'ABSPATH' ) || define( 'ABSPATH', '/' );
defined( 'SNT_PATH' ) || define( 'SNT_PATH', dirname( __DIR__, 2 ) . '/' );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );

$pass = 0;
$fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	$c ? $pass++ : $fail++;
	echo ( $c ? '  ok  - ' : '  FAIL - ' ) . "$m\n";
}
function result() {
	global $pass, $fail;
	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail > 0 ? 1 : 0 );
}

foreach ( array( 'is' => array(), 'lang' => 'es', 'loaded' => array(), 'marking' => false, 'asked' => array() ) as $k => $v ) {
	$GLOBALS[ $k ] = $v;
}
function is_admin() { return ! empty( $GLOBALS['is']['is_admin'] ); }
function is_feed() { return ! empty( $GLOBALS['is']['is_feed'] ); }
function is_robots() { return ! empty( $GLOBALS['is']['is_robots'] ); }
function is_trackback() { return ! empty( $GLOBALS['is']['is_trackback'] ); }
const SN_LANG_ES_TAG = 'es-AR';
const SN_LANG_PAIR_META = '_sn_en_counterpart';
function sn_lang_current() { return $GLOBALS['lang']; }
function load_textdomain( ...$a ) {
	$GLOBALS['loaded'][] = $a;
	return true;
}
function unload_textdomain( $d ) {
	$GLOBALS['loaded']   = array();
	$GLOBALS['unloaded'] = $d;
	return true;
}
function draw( $lang = 'es' ) {
	$GLOBALS['lang'] = $lang;
	do_action( 'template_redirect' );
	return sn_es_drawing();
}
function undraw() { do_action( 'shutdown' ); }

/** What core's gettext finds: the loaded files' text, else the original. */
function translated( $key, $en ) {
	static $files = array();
	if ( array() === $GLOBALS['loaded'] ) {
		return $en;
	}
	foreach ( $GLOBALS['loaded'] as $a ) {
		$files[ $a[1] ] = $files[ $a[1] ] ?? ( include $a[1] )['messages'];
		if ( isset( $files[ $a[1] ][ $key ] ) ) {
			return $files[ $a[1] ][ $key ];
		}
	}
	return $en;
}
function marked( $text, $key, $d ) {
	if ( 'signal-and-noise-tools' !== $d || ! $GLOBALS['marking'] ) {
		return $text;
	}
	if ( sn_es_drawing() ) {
		$GLOBALS['asked'][ $key ] = true;
	}
	return "⟦{$text}⟧";
}
function __( $s, $d = 'default' ) { return apply_filters( "gettext_$d", marked( translated( $s, $s ), $s, $d ), $s, $d ); }
function _x( $s, $c, $d = 'default' ) { return apply_filters( "gettext_with_context_$d", marked( translated( "$c\4$s", $s ), "$c\4$s", $d ), $s, $c, $d ); }
function _n( $one, $many, $n, $d = 'default' ) {
	$key = "$one\0$many";
	return apply_filters( "ngettext_$d", marked( explode( "\0", translated( $key, $key ) )[ 1 === (int) $n ? 0 : 1 ], $key, $d ), $one, $many, $n, $d );
}
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function esc_html__( $s, $d = 'default' ) { return esc_html( __( $s, $d ) ); }
function esc_attr__( $s, $d = 'default' ) { return esc_attr( __( $s, $d ) ); }
function esc_html_e( $s, $d = 'default' ) { echo esc_html__( $s, $d ); }
function esc_attr_e( $s, $d = 'default' ) { echo esc_attr__( $s, $d ); }
function absint( $n ) { return abs( (int) $n ); }
function number_format_i18n( $n, $d = 0 ) { return apply_filters( 'number_format_i18n', number_format( (float) $n, $d ), $n, $d ); }
function wp_timezone() { return new DateTimeZone( 'America/New_York' ); }
function wp_date( $f, $ts = null, $tz = null ) {
	$tz = $tz ? $tz : wp_timezone();
	return apply_filters( 'wp_date', ( new DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz )->format( $f ), $f, $ts, $tz );
}
function date_i18n( $f, $ts = false ) { return wp_date( $f, $ts, new DateTimeZone( 'UTC' ) ); }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function is_wp_error( $x ) { return false; }
function get_terms( $a ) { return array_values( array_filter( $GLOBALS['terms'] ?? array(), static fn( $t ) => ! ( $a['hide_empty'] ?? true ) || 0 !== ( $t->count ?? 1 ) ) ); }
function home_url( $path = '' ) { return 'https://example.com' . $path; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function plugins_url( $path = '', $plugin = '' ) { return 'https://example.com/p/' . $path; }
function add_shortcode( $tag, $cb ) { $GLOBALS['shortcodes'][ $tag ] = $cb; }
function wp_enqueue_style( ...$a ) {}
function wp_enqueue_script( ...$a ) {}
$GLOBALS['options'] = array();
$GLOBALS['titles']  = array( 77 => 'Alpha & the <Signal>', 88 => 'Privacidad', 99 => 'La nota uno' );
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function get_the_title( $p = 0 ) { return $GLOBALS['titles'][ is_object( $p ) ? $p->ID : (int) $p ] ?? ''; }
function get_post_field( $f, $id ) { return ''; }
function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['meta'][ (int) $id ][ $key ] ?? ''; }
function get_permalink( $p = 0 ) { return $GLOBALS['links'][ is_object( $p ) ? $p->ID : (int) $p ] ?? ''; }
function get_posts( $args ) {
	if ( isset( $args['meta_key'] ) || ! empty( $args['has_password'] ) ) {
		return array();
	}
	$posts = $GLOBALS['posts'] ?? array();
	return 'ids' === ( $args['fields'] ?? '' ) ? array_column( $posts, 'ID' ) : $posts;
}
