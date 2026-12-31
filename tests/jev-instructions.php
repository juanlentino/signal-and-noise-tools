<?php
/**
 * Every set of questions the plugin has for Jev, through sn_jev_ask()
 * (inc/typesafe-client.php): each goes out as the connector takes it, its
 * instructions one text with the question first and then its note, and the
 * connector's cache is asked for the same questions that are sent.
 *
 * Run: php tests/jev-instructions.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$GLOBALS['__j'] = array( 'opt' => array( 'sn_typesafe_api_key' => 'k' ), 'calls' => array(), 'answer' => null );
function add_action() { return true; }
function add_filter() { return true; }
function apply_filters( $t, $v ) { return $v; }
function get_option( $k, $d = false ) { return $GLOBALS['__j']['opt'][ $k ] ?? $d; }
class WP_Error { public $m; public $d; function __construct( $c = '', $m = '', $d = null ) { $this->m = $m; $this->d = $d; } function get_error_message() { return $this->m; } function get_error_data() { return $this->d; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
require __DIR__ . '/stubs/jev-connector.php';
foreach ( array( 'typesafe-client', 'jev-notes', 'jev-tags', 'jev-query-fit', 'jev-collision', 'jev-tells' ) as $f ) { require dirname( __DIR__ ) . "/inc/$f.php"; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$GLOBALS['__j']['answer'] = array( 'response' => array( 'code' => 200 ), 'body' => '{"answers":{},"usage":{}}' );
$sets = array(
	'notes'     => sn_jev_note_questions(),
	'tags'      => sn_jev_tags_questions( array( 10, 20 ) ),
	'fit'       => sn_jev_fit_questions( array( array( 'query' => 'a' ), array( 'query' => 'b' ) ) ),
	'collision' => sn_jev_collision_questions( array( 1 => array( 'title' => 'A' ), 3 => array( 'title' => 'B' ) ) ),
	'lane map'  => sn_jev_lane_pair_questions( array( 1, 3, 5 ) )[0],
	'tells'     => sn_jev_tells_questions( 2 ),
);
$asks = array_map( static fn( $file ) => preg_match_all( '~(?<!function )sn_jev_ask\( ~', (string) file_get_contents( $file ) ), glob( dirname( __DIR__ ) . '/inc/*.php' ) );
ok( 7 === array_sum( $asks ), 'the plugin asks in seven places, with these six sets (the tells in two)' );
foreach ( $sets as $name => $set ) {
	$GLOBALS['__j']['calls'] = array();
	$r    = sn_jev_ask( 's', $set, 'other' );
	$sent = $GLOBALS['__j']['calls'][0]['questions'] ?? array();
	ok( $r['ok'] && '' === \JevConnector\refusal( $sent ), "$name: the connector takes it" . ( $r['ok'] ? '' : ': ' . $r['error'] ) );
	$text = static fn( $i ) => is_array( $i ) ? $i['question'] . "\n" . $i['note'] : $i;
	ok( array_keys( $set ) === array_keys( $sent ) && array_map( $text, array_column( $set, 'instructions' ) ) === array_column( $sent, 'instructions' ), "$name: each question whole, then its note" );
	$rest = static fn( $q ) => array_diff_key( $q, array( 'instructions' => 1 ) );
	ok( array_map( $rest, $set ) === array_map( $rest, $sent ), "$name: its type and criteria as they were" );
	ok( $sent && $sent === ( $GLOBALS['__j']['looked_up']['questions'] ?? null ), "$name: the cache is asked for what is sent" );
}

$r = sn_jev_ask( 's', array( 'q' => array( 'type' => 'noul', 'instructions' => array( 'note' => 'N.', 'question' => 'Q?' ) ) ) );
ok( "Q?\nN." === end( $GLOBALS['__j']['calls'] )['questions']['q']['instructions'], 'the question goes first, wherever it was written' );
sn_jev_ask( 's', array( 'q' => array( 'type' => 'noul', 'instructions' => array( 'question' => 'Q?' ) ) ) );
ok( 'Q?' === end( $GLOBALS['__j']['calls'] )['questions']['q']['instructions'], 'and alone when it has no note' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
