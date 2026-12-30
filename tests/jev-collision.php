<?php
/**
 * The collision gate (16.4.0): the corpus, the state, one Noul per note,
 * the judge's line and cap, the check's hash skip and its failure record,
 * the hook's status filter, the lane map's pairs, the three abilities, and
 * the client-side warnings. Run: php tests/jev-collision.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$GLOBALS['__c'] = array( 'opt' => array(), 'posts' => array(), 'meta' => array(), 'calls' => array(), 'answer' => null, 'actions' => array(), 'abilities' => array(), 'key' => 'k' );
function __( $s, $d = null ) { return $s; }
function add_action( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__c']['actions'][ $t ][] = $c; return true; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return add_action( $t, $c, $p, $a ); }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__c']['opt'] ) ? $GLOBALS['__c']['opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__c']['opt'][ $k ] = $v; return true; }
function get_post_meta( $id, $k = '', $single = false ) { return $GLOBALS['__c']['meta'][ $id ][ $k ] ?? ''; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['__c']['meta'][ $id ][ $k ] = strip_tags( stripslashes( $v ) ); return true; } // as core: unslashed, then sanitize_textarea_field().
function wp_slash( $v ) { return addslashes( $v ); }
function get_posts( $a ) { $o = array(); foreach ( $GLOBALS['__c']['posts'] as $id => $p ) { if ( 'publish' === $p->post_status && ( false !== ( $a['has_password'] ?? null ) || '' === ( $p->post_password ?? '' ) ) ) { $o[] = $id; } } return $o; }
function get_post( $id ) { return $GLOBALS['__c']['posts'][ $id ] ?? null; }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function strip_shortcodes( $s ) { return $s; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function sanitize_textarea_field( $s ) { return $s; }
function register_post_meta( $t, $k, $a ) { $GLOBALS['__c']['registered'][ $k ] = $a; }
function wp_register_ability( $slug, $args ) { $GLOBALS['__c']['abilities'][ $slug ] = $args; }
function snt_ability_perm_manage_options() { return true; }
function sn_jev_key() { return $GLOBALS['__c']['key']; }
function sn_jev_is_ready() { return '' !== sn_jev_key(); }
function sn_jev_ask( $state, array $questions, $key = null ) {
	$GLOBALS['__c']['calls'][] = array( 'state' => $state, 'questions' => $questions );
	$a = $GLOBALS['__c']['answer'];
	return is_callable( $a ) ? $a( $state, $questions ) : $a;
}
function mkpost( $id, $status, $title, $content = 'Body.', $excerpt = 'Desc.' ) {
	$p = new stdClass(); $p->ID = $id; $p->post_type = 'post'; $p->post_status = $status; $p->post_title = $title; $p->post_content = $content; $p->post_excerpt = $excerpt;
	$GLOBALS['__c']['posts'][ $id ] = $p; return $p;
}
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; } else { $fail++; echo "FAIL: $m\n"; } }

require __DIR__ . '/../inc/jev-collision.php';
require __DIR__ . '/../inc/abilities-jev.php';
foreach ( $GLOBALS['__c']['actions']['init'] ?? array() as $cb ) { $cb(); }
foreach ( $GLOBALS['__c']['actions']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }

// A: corpus is the published notes minus the one being judged; text is flattened.
mkpost( 1, 'publish', 'Two kinds  of <b>provenance</b>', 'x', 'A &amp; B' );
mkpost( 2, 'publish', 'Falsifiability is the line' );
mkpost( 3, 'draft', 'A new draft', str_repeat( 'word ', 400 ) );
$corpus = sn_jev_collision_corpus( 3 );
ok( array_keys( $corpus ) === array( 1, 2 ), 'A1 corpus is the published notes except the draft' );
ok( 'Two kinds of provenance' === $corpus[1]['title'] && 'A & B' === $corpus[1]['description'], 'A2 title and description flattened and decoded' );
ok( ! isset( sn_jev_collision_corpus( 1 )[1] ), 'A3 a published note is excluded from its own corpus' );

mkpost( 4, 'publish', 'A note with a password' )->post_password = 'pw';
ok( array( 1, 2 ) === array_keys( sn_jev_collision_corpus( 3 ) ), 'A4 a note with a password is not in the corpus' );
unset( $GLOBALS['__c']['posts'][4] );

// B: state carries the draft's opening (capped) and the corpus keyed by nID.
$state = sn_jev_collision_state( get_post( 3 ), $corpus );
ok( 'A new draft' === $state['draft']['title'] && strlen( $state['draft']['opening'] ) <= SN_JEV_COLLISION_OPENING, 'B1 draft opening is capped at ' . SN_JEV_COLLISION_OPENING );
ok( isset( $state['notes']['n1']['title'], $state['notes']['n2']['description'] ), 'B2 notes keyed nID with title and description' );

// C: one Noul per note, the question names the draft and the note, with what/examples on both sides.
$q = sn_jev_collision_questions( $corpus );
ok( array_keys( $q ) === array( 'n1', 'n2' ), 'C1 one question per note keyed nID' );
ok( 'noul' === $q['n1']['type'] && str_contains( $q['n1']['instructions'], 'notes.n1' ) && str_contains( $q['n1']['instructions'], 'same central argument' ), 'C2 the question asks about the same central argument against notes.nID' );
ok( isset( $q['n1']['criteria']['true']['what'], $q['n1']['criteria']['true']['examples'], $q['n1']['criteria']['false']['what'] ), 'C3 both sides carry what and examples' );

// D: judge sorts desc, counts at or above the line, keeps five.
$big = array(); for ( $i = 1; $i <= 8; $i++ ) { $big[ $i ] = array( 'title' => "N$i", 'description' => '' ); }
$answers = array(); foreach ( $big as $i => $_ ) { $answers[ "n$i" ] = array( 'type' => 'noul', 'noul' => $i / 10 ); }
$j = sn_jev_collision_judge( $answers, $big );
ok( count( $j['rows'] ) === SN_JEV_COLLISION_KEEP && 8 === $j['rows'][0]['id'] && 'N8' === $j['rows'][0]['title'] && 0.8 === $j['rows'][0]['noul'], 'D1 top five sorted desc with title' );
ok( 4 === $j['collisions'], 'D2 collisions counts rows at or above 0.5 (0.5,0.6,0.7,0.8)' );
ok( sn_jev_collision_judge( array(), $big ) === array( 'rows' => array(), 'collisions' => 0 ), 'D3 no answers, no rows' );

// E: the check stores the record, skips on an unchanged hash, refreshes on force, keeps prev on failure.
$GLOBALS['__c']['answer'] = array( 'ok' => true, 'code' => 200, 'answers' => array( 'n1' => array( 'type' => 'noul', 'noul' => 0.72 ), 'n2' => array( 'type' => 'noul', 'noul' => 0.1 ) ), 'usage' => array( 'input_tokens' => 900 ), 'error' => '' );
$r1 = sn_jev_collision_check( 3 );
ok( 1 === $r1['collisions'] && 2 === $r1['against'] && '' === $r1['error'] && 900 === $r1['input_tokens'] && 1 === count( $GLOBALS['__c']['calls'] ), 'E1 first check asks once and stores one collision' );
$stored = json_decode( get_post_meta( 3, SN_JEV_COLLISION_META, true ), true );
ok( 0.72 === $stored['rows'][0]['noul'] && 1 === $stored['rows'][0]['id'], 'E2 record is JSON in post meta with the row' );
sn_jev_collision_check( 3 );
ok( 1 === count( $GLOBALS['__c']['calls'] ), 'E3 unchanged draft: no second request' );
sn_jev_collision_check( 3, true );
ok( 2 === count( $GLOBALS['__c']['calls'] ), 'E4 force asks again' );
get_post( 3 )->post_title = 'A changed draft';
sn_jev_collision_check( 3 );
ok( 3 === count( $GLOBALS['__c']['calls'] ), 'E5 a changed draft asks again' );
$GLOBALS['__c']['answer'] = array( 'ok' => false, 'code' => 500, 'answers' => array(), 'usage' => array(), 'error' => 'boom' );
get_post( 3 )->post_title = 'A changed draft again';
$r4 = sn_jev_collision_check( 3 );
ok( 1 === $r4['collisions'] && str_contains( $r4['error'], 'boom' ), 'E6 a failed request keeps the previous rows and records the error' );
ok( sn_jev_collision_check( 99 ) === array( 'error' => 'not-a-note' ), 'E7 unknown post is not-a-note' );
$stored = json_decode( get_post_meta( 3, SN_JEV_COLLISION_META, true ), true );
ok( is_array( $stored ) && $r4 === $stored, 'E10 a failed request stores a record that reads back whole' );
$GLOBALS['__c']['answer'] = array( 'ok' => false, 'code' => 502, 'answers' => array(), 'usage' => array(), 'error' => 'HTTP 502 <div class="x' );
$r4 = sn_jev_collision_check( 3, true );
ok( $r4 === json_decode( get_post_meta( 3, SN_JEV_COLLISION_META, true ), true ) && 1 === $r4['collisions'], 'E10b a reason with an open tag in it does not cost the earlier rows' );
$was = $GLOBALS['__c']['posts'][1]->post_title;
$GLOBALS['__c']['posts'][1]->post_title = 'The "master" \\ copy and Año’s end';
$GLOBALS['__c']['answer'] = array( 'ok' => true, 'code' => 200, 'answers' => array( 'n1' => array( 'type' => 'noul', 'noul' => 0.72 ) ), 'usage' => array(), 'error' => '' );
$r5 = sn_jev_collision_check( 3, true );
$stored = json_decode( get_post_meta( 3, SN_JEV_COLLISION_META, true ), true );
ok( 'The "master" \\ copy and Año’s end' === ( $stored['rows'][0]['title'] ?? null ) && $r5 === $stored, 'E11 a title with quotes, a backslash and accents reads back as written' );
$GLOBALS['__c']['posts'][1]->post_title = $was;
$n = count( $GLOBALS['__c']['calls'] );
mkpost( 4, 'draft', 'A draft with a password' )->post_password = 'pw';
ok( array( 'error' => 'not-a-note' ) === sn_jev_collision_check( 4, true ) && $n === count( $GLOBALS['__c']['calls'] ) && '' === get_post_meta( 4, SN_JEV_COLLISION_META, true ), 'E9 a draft with a password is not judged: no request, nothing stored' );
unset( $GLOBALS['__c']['posts'][4] );
$GLOBALS['__c']['key'] = '';
ok( sn_jev_collision_check( 3 ) === array( 'error' => 'no-key' ), 'E8 no key, no request' );
$GLOBALS['__c']['key'] = 'k';

// F: the hook judges draft/pending/future posts only.
$hook = $GLOBALS['__c']['actions']['wp_after_insert_post'][0];
$GLOBALS['__c']['answer'] = array( 'ok' => true, 'code' => 200, 'answers' => array(), 'usage' => array(), 'error' => '' );
$n = count( $GLOBALS['__c']['calls'] );
$hook( 1, get_post( 1 ) );
ok( $n === count( $GLOBALS['__c']['calls'] ), 'F1 a published note is not judged on save' );
mkpost( 4, 'pending', 'Pending one' ); $hook( 4, get_post( 4 ) );
ok( $n + 1 === count( $GLOBALS['__c']['calls'] ), 'F2 a pending note is judged' );
$page = mkpost( 5, 'draft', 'A page' ); $page->post_type = 'page'; $hook( 5, $page );
ok( $n + 1 === count( $GLOBALS['__c']['calls'] ), 'F3 a page is not judged' );

// G: registered meta shows in REST's edit context, as a string.
ok( isset( $GLOBALS['__c']['registered'][ SN_JEV_COLLISION_META ] ) && array( 'schema' => array( 'context' => array( 'edit' ) ) ) === $GLOBALS['__c']['registered'][ SN_JEV_COLLISION_META ]['show_in_rest'] && 'string' === $GLOBALS['__c']['registered'][ SN_JEV_COLLISION_META ]['type'], 'G1 meta registered for the editor, in the edit context' );

// G2: the verdict is the server's. Core asks auth_callback before a REST meta write (WP_REST_Meta_Fields::update_meta_value), so false here is rest_cannot_update there.
if ( ! function_exists( '__return_false' ) ) { function __return_false() { return false; } }
if ( ! function_exists( 'current_user_can' ) ) { function current_user_can( $cap, ...$a ) { return true; } }
ok( false === call_user_func( $GLOBALS['__c']['registered'][ SN_JEV_COLLISION_META ]['auth_callback'], true, SN_JEV_COLLISION_META, 3, 1, 'edit_post_meta', array() ), 'G2 a REST write to the collision meta is refused, even for a user who can edit the post' );
// G3: what the editor really sends. Core's post entity is `mergedEdits: { meta: true }`, so ANY meta edit
// carries every meta key the record has, these two included, whatever a panel script deletes. The request
// is the place to drop them: before core's meta handler, which would otherwise ask auth_callback and fail
// the save. A stand-in with WP_REST_Request's two methods the filter uses.
$req = static function ( $meta ) {
	return new class( $meta ) implements ArrayAccess {
		public $params;
		public function __construct( $meta ) { $this->params = null === $meta ? array() : array( 'meta' => $meta ); }
		public function offsetExists( $k ): bool { return isset( $this->params[ $k ] ); }
		public function offsetGet( $k ): mixed { return $this->params[ $k ] ?? null; }
		public function offsetSet( $k, $v ): void { $this->params[ $k ] = $v; }
		public function offsetUnset( $k ): void { unset( $this->params[ $k ] ); }
		public function set_param( $k, $v ) { $this->params[ $k ] = $v; }
	};
};
$drop = $GLOBALS['__c']['actions']['rest_pre_insert_post'][0] ?? null;
ok( 'sn_jev_rest_drop_readings' === $drop, 'G3 the drop runs on rest_pre_insert_post, ahead of the meta write' );
$prepared = new stdClass();
foreach ( array(
	'never judged: the editor sends the empty defaults' => array( '_sn_jev_collision' => '', '_sn_jev_tells' => '' ),
	'stale: the editor sends the reading it loaded'     => array( '_sn_jev_collision' => '{"checked":1,"hits":[]}', '_sn_jev_tells' => '{"judged":1}' ),
	'changed: a client tries to blank the verdict'      => array( '_sn_jev_collision' => '{"checked":9,"hits":[]}', '_sn_jev_tells' => 'x' ),
) as $label => $sent ) {
	$r = $req( $sent + array( '_sn_seo_title' => 'Kept', 'footnotes' => '[]' ) );
	ok( $prepared === sn_jev_rest_drop_readings( $prepared, $r ) && array( '_sn_seo_title' => 'Kept', 'footnotes' => '[]' ) === $r['meta'], "G3 $label: both readings leave the request, every other key stays" );
}
$r = $req( null );
sn_jev_rest_drop_readings( $prepared, $r );
ok( array() === $r->params, 'G3 a write with no meta is left as it came' );

// H: 16.7.2, the per-note map is gone; the corpus for the pairs group.
$GLOBALS['__c']['posts'] = array(); $GLOBALS['__c']['calls'] = array();
mkpost( 1, 'publish', 'One' ); mkpost( 2, 'publish', 'Two' ); mkpost( 3, 'publish', 'Three' );

// P: the lane map: the corpus once per chunk, one terse Noul per unordered pair, the rubric on the first question of a chunk only.
$ch = sn_jev_lane_pair_questions( array( 3, 1, 2 ), 2 );
ok( 2 === count( $ch ) && array( 'n1_n3', 'n2_n3' ) === array_keys( $ch[0] ) && array( 'n1_n2' ) === array_keys( $ch[1] ), 'P1 three ids give three unordered pairs, keyed low_high, chunked at two' );
ok( isset( $ch[0]['n1_n3']['criteria']['true']['examples'] ) && ! isset( $ch[0]['n2_n3']['criteria'] ) && isset( $ch[1]['n1_n2']['criteria'] ), 'P2 the rubric rides on the first question of each chunk; the rest name the pair' );
ok( str_contains( $ch[0]['n1_n3']['instructions'], 'notes.n1' ) && str_contains( $ch[0]['n1_n3']['instructions'], 'notes.n3' ) && str_contains( $ch[0]['n1_n3']['instructions'], 'same central argument' ), 'P3 the pair question names both notes' );
ok( array() === sn_jev_lane_pair_questions( array( 7 ) ) && 946 === array_sum( array_map( 'count', sn_jev_lane_pair_questions( range( 1, 44 ) ) ) ) && 4 === count( sn_jev_lane_pair_questions( range( 1, 44 ) ) ), 'P4 one id has no pair; 44 ids give 946 pairs in four chunks of 300' );
$GLOBALS['__c']['calls'] = array(); $GLOBALS['__c']['opt'] = array();
$GLOBALS['__c']['answer'] = function ( $state, $q ) { $a = array(); foreach ( array_keys( $q ) as $k ) { $a[ $k ] = array( 'type' => 'noul', 'noul' => 'n1_n2' === $k ? 0.9 : ( 'n2_n3' === $k ? 0.5 : 0.2 ) ); } return array( 'ok' => true, 'code' => 200, 'answers' => $a, 'usage' => array( 'input_tokens' => 5000 ), 'error' => '' ); };
$m3 = sn_jev_lane_map();
ok( $m3['ok'] && 1 === $m3['requests'] && 3 === $m3['judged'] && 2 === $m3['pairs'] && 5000 === $m3['input_tokens'] && 1 === count( $GLOBALS['__c']['calls'] ), 'P5 ONE request for three notes, two pairs at or above the line' );
ok( array( 'n1', 'n2', 'n3' ) === array_keys( $GLOBALS['__c']['calls'][0]['state']['notes'] ) && 'One' === $GLOBALS['__c']['calls'][0]['state']['notes']['n1']['title'] && 3 === count( $GLOBALS['__c']['calls'][0]['questions'] ), 'P6 the state is the corpus keyed nID, sent once' );
$l3 = sn_jev_lanes();
ok( 1 === $l3['requests'] && 0.9 === $l3['pairs'][0]['noul'] && 1 === $l3['pairs'][0]['a'] && 2 === $l3['pairs'][0]['b'] && 'Two' === $l3['pairs'][0]['b_title'] && 0.5 === $l3['pairs'][1]['noul'], 'P7 pairs sorted desc with titles; 0.5 exactly counts; requests stored' );
$GLOBALS['__c']['answer'] = array( 'ok' => false, 'code' => 401, 'answers' => array(), 'usage' => array(), 'error' => 'unauthorized' );
$m4 = sn_jev_lane_map();
ok( ! $m4['ok'] && 1 === $m4['failed'] && 0 === $m4['judged'] && 0 === $m4['pairs'], 'P8 a refused chunk: failed, nothing judged' );
ok( ! array_key_exists( 'mode', snt_ability_jev_lane_map( array( 'mode' => 'notes' ) ) ), 'P9 16.7.2: no mode; the ability ignores one' );

// I: the three abilities.
$ab = $GLOBALS['__c']['abilities'];
ok( isset( $ab['signal-noise/jev-collision-check'], $ab['signal-noise/jev-lane-map'], $ab['signal-noise/jev-lanes'] ), 'I1 three abilities registered' );
ok( false === $ab['signal-noise/jev-collision-check']['meta']['annotations']['readonly'] && false === $ab['signal-noise/jev-lane-map']['meta']['annotations']['readonly'] && true === $ab['signal-noise/jev-lanes']['meta']['annotations']['readonly'], 'I2 two writes, one read' );
ok( ! snt_ability_jev_collision_check( array() )['ok'] && 'post_id required' === snt_ability_jev_collision_check( array() )['error'], 'I3 collision-check requires post_id' );
$l = snt_ability_jev_lanes();
ok( $l['ok'] && $l['mapped'] && 0 === count( $l['pairs'] ) && 1 === $l['failed'], 'I4 jev-lanes hands the stored map out (the failed one from P8: zero pairs, failed=1)' );
$GLOBALS['__c']['opt'] = array();
ok( false === snt_ability_jev_lanes()['mapped'], 'I5 no map yet reads as mapped=false' );

// J: the client-side warnings, from the JS source.
$js = file_get_contents( __DIR__ . '/../assets/pre-publish-gate.js' );
ok( str_contains( $js, 'collisionWarnings' ) && str_contains( $js, '_sn_jev_collision' ) && str_contains( $js, 'Notes are never edited after publication' ), 'J1 the gate reads the meta and names the irreversibility' );
ok( str_contains( $js, 'r.noul >= 0.6' ) && ! str_contains( $js, 'r.noul >= 0.5' ), 'J2 the panel warns at 0.6 (16.4.1); the server keeps 0.5 for the count and the map' );

echo "Result: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
