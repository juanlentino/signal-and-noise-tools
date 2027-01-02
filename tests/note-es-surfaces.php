<?php
/**
 * The smaller places a Spanish note shows: its reading time, its card, its box
 * of search settings, the anonymous REST answer, the reply inbox, and the
 * visit figures, private and public.
 *
 * Run: php tests/note-es-surfaces.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'SN_CIT_TEST', true );
define( 'HOUR_IN_SECONDS', 3600 );
require __DIR__ . '/lib/note-es-site.php';
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function update_post_meta( $id, $k, $v ) { meta( $id, $k, $v ); }
function add_shortcode( $t, $c ) {}
function snt_word_count( $s ) { return str_word_count( $s ); }
function strip_shortcodes( $s ) { return $s; }
function is_post_publicly_viewable( $p ) { return 'publish' === get_post_status( $p ); }
function get_terms( $a ) { return array(); }
function user_trailingslashit( $p ) { return rtrim( $p, '/' ) . '/'; }
function url_to_postid( $url ) { foreach ( $GLOBALS['site'] as $id => $p ) { if ( rtrim( get_permalink( $p ), '/' ) === rtrim( $url, '/' ) ) { return $id; } } return 0; }
function sn_generate_og_card( $id ) { $GLOBALS['cards'][] = $id; return true; }
function sn_cf_is_configured() { return false; }
function sn_seo_record_render_change() {}
require __DIR__ . '/../inc/bilingual.php';
foreach ( array( 'reading-time', 'og-card-generator-hooks-parts', 'og-card-generator-resolve-parts', 'post-settings', 'rest-hardening-policy', 'citations-endpoint', 'analytics-derive', 'analytics-rows-fetch', 'link-codes', 'redirects-store', 'public-stats-paths', 'public-stats' ) as $file ) {
	require_once __DIR__ . "/../inc/$file.php";
}
note_es_site();
$GLOBALS['site'][20]->post_content = str_repeat( 'palabra ', 900 );

echo "Group: a save\n";
do_action( 'wp_after_insert_post', 20, get_post( 20 ), true, null );
$minutes = (int) get_post_meta( 20, SN_READING_TIME_META_KEY );
ok( $minutes > 1, 'stores the reading time of the Spanish text' );
ok( array( 20 ) === ( $GLOBALS['cards'] ?? array() ), 'draws its card' );
ok( "$minutes MIN DE LECTURA" === sn_og_card_footer( get_post( 20 ) ) && '1 MIN READ' === sn_og_card_footer( get_post( 10 ) ), 'whose footer is in Spanish' );

echo "\nGroup: the editor and REST\n";
sn_post_settings_register_meta();
ok( isset( $GLOBALS['registered_meta']['sn_note_es']['_sn_seo_title'], $GLOBALS['registered_meta']['sn_note_es']['_sn_meta_description'] ), 'the search title and description can be corrected by hand' );
ok( ! isset( $GLOBALS['registered_meta']['sn_note_es']['_sn_prov_sign'] ), 'there is no signing control' );
ok( in_array( 'sn_note_es', snt_rest_hardening_policy()['strip'], true ), 'an anonymous REST answer carries no body, as with the notes' );

echo "\nGroup: the reply inbox\n";
$GLOBALS['q'] = 20; $es = sn_cit_should_advertise();
$GLOBALS['q'] = 10; $en = sn_cit_should_advertise();
ok( false === $es && true === $en, 'only the English note offers one' );

echo "\nGroup: visits\n";
$real = snt_arows_real_paths();
ok( isset( $real['/notas/leida'], $real['/notas/sin-leer'] ) && ! isset( $real['/notas/borrador'] ), 'the owner sees the visits of every published one by its address' );
$own = sn_public_stats_own_paths();
ok( isset( $own['/notas/leida'], $own['/notas/sin-leer'] ) && 'Sin-leer' === sn_public_stats_path_label( '/notas/sin-leer/' ), 'Most read and the live list name every published one' );
meta( 11, '_sn_noindex', '1' );
$own = sn_public_stats_own_paths();
ok( isset( $own['/notas/leida'] ) && ! isset( $own['/notas/sin-leer'] ), 'Most read does not name one whose English one is unlisted' );
ok( 'Leida' === sn_public_stats_path_label( '/notas/leida/' ) && '' === sn_public_stats_path_label( '/notas/sin-leer/' ), 'nor does the live list' );

done();
