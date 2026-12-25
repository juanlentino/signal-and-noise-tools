<?php
/**
 * The slug gate (inc/bilingual-head.php): /services/music/ does not count as /music/.
 *
 * Run: php tests/bilingual-slug-gate.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }
$GLOBALS['q'] = null;
function add_action( $h, $c, $p = 10, $a = 1 ) {}

echo "\nThe slug gate (inc/bilingual-head.php):\n";
function is_page( $s ) { return 'music' === $s && isset( $GLOBALS['q'] ) && 'music' === $GLOBALS['q']->post_name; }
function is_singular( $t ) { return true; }
function get_queried_object() { return $GLOBALS['q']; }
function get_post_field( $f, $id ) { return 5 === $id ? 'music' : 'services'; }
function sn_lang_en_counterpart( $id ) { return $GLOBALS['q']->en ?? 0; }
function add_filter( $h, $c, $p = 10, $a = 1 ) {}
require_once __DIR__ . '/../inc/bilingual-head.php';
$GLOBALS['q'] = (object) array( 'ID' => 5, 'post_name' => 'music', 'post_parent' => 0 );
ok( true === sn_lang_is_page( 'music' ), '/music/ is the music page' );
$GLOBALS['q'] = (object) array( 'ID' => 6, 'post_name' => 'musica', 'post_parent' => 0, 'en' => 5 );
ok( true === sn_lang_is_page( 'music' ), '/musica/ is too' );
$GLOBALS['q'] = (object) array( 'ID' => 17, 'post_name' => 'music', 'post_parent' => 395 );
ok( false === sn_lang_is_page( 'music' ), '/services/music/ is not' );
$GLOBALS['q'] = (object) array( 'ID' => 19, 'post_name' => 'musica', 'post_parent' => 3642, 'en' => 5 );
ok( false === sn_lang_is_page( 'music' ), '/servicios/musica/ is not' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
