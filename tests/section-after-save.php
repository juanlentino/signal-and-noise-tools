<?php
/**
 * Settings > General, classic page: the save comes back to the section that was
 * open. assets/admin.js puts the open section in the form (run here under node),
 * sn_handle_admin_post() carries it to the page it redirects to, and the
 * section tabs mark it open. CLI-only.
 *
 * Run: php tests/section-after-save.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );

function add_action() { return true; }
function add_filter() { return true; }
function __( $t ) { return $t; }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function admin_url( $p = '' ) { return 'https://example.test/wp-admin/' . $p; }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_key( $s ) { return is_scalar( $s ) ? preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $s ) ) : ''; }
function wp_unslash( $v ) { return $v; }
function check_admin_referer() { return 1; }
function current_user_can() { return true; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
class SN_Redirected extends Exception {}
function wp_safe_redirect( $url ) { throw new SN_Redirected( $url ); }
function sn_handle_save_identity() { return 'identity_saved'; }
function sn_handle_save_login() { return 'login_saved'; }

require __DIR__ . '/../inc/admin-tabs-data.php';
require __DIR__ . '/../inc/admin-legacy-redirect.php';
require __DIR__ . '/../inc/admin-tabs.php';
require __DIR__ . '/../inc/admin-post-handler.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** Post a form from a page; the query of the page it lands on. */
function landing_of( $action, array $post, $sub = 'general' ) {
	$_POST    = $post;
	$_REQUEST = $post + array( 'page' => 'sn-theme-options', 'tab' => 'settings', 'sub' => $sub );
	try {
		sn_handle_admin_post( $action );
	} catch ( SN_Redirected $e ) {
		parse_str( (string) parse_url( $e->getMessage(), PHP_URL_QUERY ), $query );
		return $query;
	}
	return array();
}
/** The section the page marks open for a query. */
function open_section( array $query ) {
	$_GET = $query;
	ob_start();
	sn_admin_render_section_tabs( 'settings', 'general' );
	preg_match_all( '/class="sn-sub-tab is-active" href="#sn-sec-([a-z-]+)"/', (string) ob_get_clean(), $m );
	return implode( ',', $m[1] );
}

$at = array( 'page' => 'sn-theme-options', 'sn_flash' => 'identity_saved', 'tab' => 'settings', 'sub' => 'general' );
foreach ( array( 'identity', 'social', 'open-graph', 'seo-copy' ) as $section ) {
	$query = landing_of( 'save_identity', array( 'sn_section' => $section ) );
	ok( $at + array( 'sn_section' => $section ) === $query && $section === open_section( $query ), "a save from $section lands on $section, with its message" );
}
ok( $at === landing_of( 'save_identity', array() ) && 'identity' === open_section( $at ), 'a form that names no section lands as before, on the first one' );
ok( array( 'page' => 'sn-theme-options', 'sn_flash' => 'login_saved', 'tab' => 'settings', 'sub' => 'security' ) === landing_of( 'save_login', array( 'login_slug' => 'x' ), 'security' ), 'another form is untouched' );
ok( 'identity' === open_section( array( 'sn_section' => 'nowhere' ) ) && 'identity' === open_section( array( 'sn_section' => array( 'x' ) ) ), 'a section the pane does not have opens the first one' );

echo "\nassets/admin.js\n";
$run = static fn( $hash, $marked ) => json_decode( (string) shell_exec( 'node ' . escapeshellarg( __DIR__ . '/js/admin-section-tabs.js' ) . ' ' . escapeshellarg( $hash ) . ' ' . escapeshellarg( $marked ) . ' 2>&1' ), true );
$got = $run( '', 'social' );
ok( array( 'social', 'social' ) === ( $got['opened'] ?? null ), 'the section the page marks open is the one shown, and the one the form names' );
ok( array( 'seo-copy', 'seo-copy' ) === ( $got['picked'] ?? null ) && 1 === ( $got['fields'] ?? null ), 'opening another section names that one instead, in one field' );
ok( array( 'seo-copy', 'seo-copy' ) === ( $run( '#sn-sec-seo-copy', 'identity' )['opened'] ?? null ), 'a link to a section still opens it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
