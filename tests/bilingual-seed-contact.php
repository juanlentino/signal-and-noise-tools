<?php
/**
 * The Spanish pages the seed publishes (inc/bilingual-seed.php): the two contact
 * pages, and the list of notes once the theme can draw it.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$pass = 0; $fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok  - $label\n"; } else { $fail++; echo "  FAIL - $label\n"; }
}

const OBJECT = 'OBJECT';
const SN_LANG_PAIR_META  = '_sn_en_counterpart';
const SN_SETTINGS_OPTION = 'sn_settings';
const SN_NOTE_ES_TYPE    = 'sn_note_es';
const SN_NOTE_ES_SLUG    = 'notas';
function add_action( $h, $c ) {}
function current_theme_supports( $f ) { return 'sn-notes-in-spanish' === $f && ! empty( $GLOBALS['theme_draws_notas'] ); }
function current_user_can( $c ) { return $GLOBALS['can']; }
function get_option( $k, $d = false ) { return $GLOBALS['options'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; }
function add_option( $k, $v ) { if ( isset( $GLOBALS['options'][ $k ] ) ) { return false; } $GLOBALS['options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['options'][ $k ] ); }
function get_page_by_path( $p, $o = '', $t = 'page' ) { return isset( $GLOBALS['pages'][ $p ] ) ? (object) array( 'ID' => $GLOBALS['pages'][ $p ] ) : null; }
function get_post( $id ) { return (object) array( 'post_parent' => 9 === $id ? 8 : 0 ); } // /contact/personal/ is below /contact/.
function get_page_uri( $id ) { return (string) array_search( $id, $GLOBALS['pages'], true ); }
function get_post_meta( $id, $k, $s ) { return $GLOBALS['rows'][ $id ]['meta_input'][ $k ] ?? ( 8 === $id && '_wp_page_template' === $k ? 'page-contact' : '' ); }
function get_post_field( $f, $id ) { return $GLOBALS['body'][ $id ] ?? ''; }
function sn_note_es_any( $en ) { foreach ( $GLOBALS['rows'] as $id => $row ) { if ( $en === ( $row['meta_input']['_sn_en_counterpart'] ?? 0 ) && in_array( $id, $GLOBALS['pages'], true ) ) { return $id; } } return 0; }
function sn_redirect_target( $u ) { return in_array( $u, $GLOBALS['redirects'], true ) ? '/x' : ''; }
function wp_slash( $v ) { return $v; }
function is_wp_error( $v ) { return false; }
function sn_cf_purge_together( $step ) { $GLOBALS['together'] = true; $step(); $GLOBALS['together'] = false; }
function wp_insert_post( $row, $e ) {
	$GLOBALS['alone'] = ( $GLOBALS['alone'] ?? 0 ) + (int) empty( $GLOBALS['together'] );
	$id                      = 100 + count( $GLOBALS['rows'] );
	$GLOBALS['rows'][ $id ]  = $row;
	$parent                  = array_search( $row['post_parent'] ?? 0, $GLOBALS['pages'], true );
	$GLOBALS['pages'][ ( $parent ? "$parent/" : '' ) . $row['post_name'] ] = $id;
	return $id;
}
require __DIR__ . '/../inc/bilingual-pages.php';
require __DIR__ . '/../inc/bilingual-address.php';
require __DIR__ . '/../inc/bilingual-seed.php';

/** The live site today: five pairs seeded, the English contact pages, the form on the first. */
function site() {
	$GLOBALS['can']       = true;
	$GLOBALS['theme_draws_notas'] = false;
	$GLOBALS['rows']      = array();
	$GLOBALS['redirects'] = array();
	$GLOBALS['pages']     = array( 'about' => 2, 'contact' => 8, 'contact/personal' => 9 );
	$GLOBALS['body']      = array( 8 => '<p>Hi</p>[allterrain_form id="41"]' );
	$GLOBALS['options']   = array(
		SN_LANG_SEED_OPT => array( 'created' => array( 'inicio' => 1, 'sobre-mi' => 2, 'musica' => 3, 'servicios' => 4, 'cv' => 5 ), 'skipped' => array() ),
		'sn_settings'    => array( 'identity' => array( 'availability' => 'Available for any type of work', 'person_name' => 'X' ) ),
	);
	return static fn() => sn_lang_seed_pages();
}

echo "Group: the live site's next admin load\n";
site()();
[ $a, $b ] = array_values( $GLOBALS['rows'] ) + array( array(), array() );
ok( 2 === count( $GLOBALS['rows'] ), 'two pages, and none of the five before them again' );
ok( 0 === ( $GLOBALS['alone'] ?? 0 ), 'the pages are made together, so the edge is cleared once' );
ok( 'contacto' === $a['post_name'] && 'publish' === $a['post_status'] && 8 === $a['meta_input']['_sn_en_counterpart'], '/contacto/ is published and paired with /contact/' );
ok( 'personal' === $b['post_name'] && 100 === $b['post_parent'] && 9 === $b['meta_input']['_sn_en_counterpart'], '/contacto/personal/ is its child, paired with /contact/personal/' );
ok( 1 === substr_count( $a['post_content'], '[allterrain_form id="41"]' ) && false === strpos( $a['post_content'], '[contact_form]' ), 'it shows the form the English page shows, whichever that is' );
ok( 1 === substr_count( $a['post_content'], '[sn_availability]' ), 'and the availability line' );
ok( $a['meta_input']['_sn_meta_description'] && $a['meta_input']['_sn_meta_description'] !== $b['meta_input']['_sn_meta_description'], 'each has a description of its own' );
ok( 'page-contact' === $a['meta_input']['_wp_page_template'] && ! isset( $b['meta_input']['_wp_page_template'] ), 'each has the template its English page was given, if any' );
ok( 'closed' === $a['comment_status'] && 'closed' === $b['ping_status'], 'comments and pings closed' );
ok( 'Disponible para todo tipo de trabajo' === $GLOBALS['options']['sn_settings']['identity']['availability_es'] && 'X' === $GLOBALS['options']['sn_settings']['identity']['person_name'], 'the Spanish availability line is filled, the other settings kept' );
ok( ! isset( $GLOBALS['options'][ SN_LANG_SEED_LOCK ] ), 'the lock is released' );
sn_lang_seed_pages();
$GLOBALS['pages'] = array_diff_key( $GLOBALS['pages'], array( 'contacto' => 1, 'contacto/personal' => 1 ) );
sn_lang_seed_pages();
ok( 2 === count( $GLOBALS['rows'] ), 'never made again, not even after the owner deletes them' );

echo "\nGroup: what stops it\n";
$run = site(); $GLOBALS['can'] = false; $run();
ok( ! $GLOBALS['rows'], 'a visitor who cannot publish pages' );
$run = site(); $GLOBALS['pages']['contacto'] = 77; $run();
ok( array( 'contacto' => 'slug taken' ) === $GLOBALS['options'][ SN_LANG_SEED_OPT ]['skipped'] && ! $GLOBALS['rows'], 'a page already at /contacto/ is left as it is, and nothing is put below it: /contacto/personal/ waits' );
ok( ! isset( $GLOBALS['options']['sn_settings']['identity']['availability_es'] ), 'and the settings with it' );
$run = site(); $GLOBALS['redirects'] = array( '/contacto' ); $run();
ok( ! $GLOBALS['rows'] && ! isset( $GLOBALS['options'][ SN_LANG_SEED_OPT ]['skipped']['contacto/personal'] ), 'a redirect at /contacto: neither page, no orphan child; the child waits for its parent' );
$run = site(); $GLOBALS['body'][8] = 'no form'; $run();
ok( ! $GLOBALS['rows'], 'an English page without a form: no page that lacks one' );

echo "\nGroup: the availability line\n";
foreach ( array( 'another English text' => array( 'availability' => 'Booked until May' ), 'a Spanish text already there' => array( 'availability' => 'Available for any type of work', 'availability_es' => 'Mío' ) ) as $what => $identity ) {
	$run = site(); $GLOBALS['options']['sn_settings']['identity'] = $identity; $run();
	ok( $identity === $GLOBALS['options']['sn_settings']['identity'], "$what is left alone" );
}
$run = site(); $run();
$GLOBALS['options']['sn_settings']['identity']['availability_es'] = '';
unset( $GLOBALS['options'][ SN_LANG_SEED_OPT ]['created']['contacto/personal'], $GLOBALS['pages']['contacto/personal'] );
$run();
ok( 3 === count( $GLOBALS['rows'] ) && '' === $GLOBALS['options']['sn_settings']['identity']['availability_es'], 'once: a line the owner emptied stays empty when a later page is made' );

echo "\nGroup: the list of notes\n";
$run = site(); $GLOBALS['pages']['notes'] = 6; $run();
$seen = (array) $GLOBALS['options'][ SN_LANG_SEED_OPT ]['created'] + (array) $GLOBALS['options'][ SN_LANG_SEED_OPT ]['skipped'];
ok( ! isset( $GLOBALS['pages']['notas'], $seen['notas'] ) && ! isset( $seen['notas'] ), 'a theme that cannot draw it: not made, and not written down as handled' );
$GLOBALS['theme_draws_notas'] = true;
$run();
$list = $GLOBALS['rows'][ $GLOBALS['pages']['notas'] ?? 0 ] ?? array();
ok( 'publish' === ( $list['post_status'] ?? '' ) && 'Notas' === $list['post_title'] && 6 === $list['meta_input']['_sn_en_counterpart'] && '' === $list['post_content'], 'the theme that can is installed later: /notas/ is published, paired with /notes/; the theme draws its body' );
ok( 0 === strpos( $list['post_excerpt'] ?? '', 'Notas de trabajo sobre música' ) && $list['post_excerpt'] === $list['meta_input']['_sn_meta_description'], 'with its Spanish description' );
$run();
ok( 3 === count( $GLOBALS['rows'] ), 'once' );

echo "\nGroup: a page without a written text\n";
$row = sn_lang_seed_row( 'inicio', sn_lang_seed_map()['inicio'], 1 );
ok( 'draft' === $row['post_status'] && '' === $row['post_content'], 'is an empty draft' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
