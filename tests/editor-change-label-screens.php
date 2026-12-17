<?php
/**
 * Where the change-label script loads (inc/editor-change-label.php). A save
 * asks to be checked only where this script is present, so every screen that
 * can save a signed note or page through the editor's savePost must load it:
 * the post editor, and the Site Editor, where a page can be edited too.
 *
 * Run: php tests/editor-change-label-screens.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', 'test' ); }
$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}
$GLOBALS['can'] = true; $GLOBALS['active'] = true; $GLOBALS['loaded'] = array();
function add_action() { return true; }
function add_filter() { return true; }
function current_user_can( $cap ) { return $GLOBALS['can']; }
function sn_prov_active() { return $GLOBALS['active']; }
function plugins_url( $path = '' ) { return 'https://example.test/' . $path; }
function wp_enqueue_script( $handle ) { $GLOBALS['loaded'][] = $handle; }
function wp_set_script_translations() { return true; }
require_once SNT_PATH . 'inc/editor-change-label.php';

$on = static function ( $screen ) { $GLOBALS['loaded'] = array(); snt_change_label_enqueue( $screen ); return $GLOBALS['loaded']; };
$both = array( 'snt-editor-change-label-logic', 'snt-editor-change-label' );
ok( $both === $on( 'post.php' ) && $both === $on( 'post-new.php' ), 'the post editor loads the label step' );
ok( $both === $on( 'site-editor.php' ), 'so does the Site Editor, where a signed page can be edited and saved' );
ok( array() === $on( 'edit.php' ) && array() === $on( 'widgets.php' ) && array() === $on( 'index.php' ), 'no other admin screen loads it' );
$GLOBALS['can'] = false;
ok( array() === $on( 'post.php' ), 'nor does a user who cannot edit posts' );
$GLOBALS['can'] = true; $GLOBALS['active'] = false;
ok( array() === $on( 'site-editor.php' ), 'nor any screen while provenance is off' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
