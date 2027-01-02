<?php
/**
 * A Spanish note, and a Spanish Page the engine translated, are open to search
 * engines from the day they are published, and kept out while their English one
 * is unlisted, off the site or behind a password. One rule for both. A Page the
 * owner wrote, one that code prints, and the home page are not asked. Then the
 * step that runs once and tells search engines about the ones that were waiting,
 * and since when each one has been open.
 *
 * Run: php tests/note-es-open.php
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
function sn_setting( $k, $d = '' ) { return 'indexnow.enabled' === $k ? true : $d; }
require __DIR__ . '/lib/note-es-site.php';
function wp_is_post_revision( $id ) { return false; }
function wp_is_post_autosave( $id ) { return false; }
function update_option( $k, $v, $a = null ) { $GLOBALS['options'][ $k ] = $v; }
function wp_schedule_single_event( $at, $hook, $args = array() ) { $GLOBALS['sent'][] = $args[0]; return true; }
function sn_schema_date_modified( $p ) { return '2026-12-31'; }
function get_shortcode_regex() { return '(\[)(sn_stats)()()()(\])'; }
function get_page_uri( $p ) { $p = get_post( $p ); return ( $p->post_parent ? get_page_uri( $p->post_parent ) . '/' : '' ) . $p->post_name; }
function sn_cf_purge_tag( $t = 'save' ) { $GLOBALS['sent'][] = "purge:$t"; return true; }
function sn_seo_record_render_change() { $GLOBALS['sent'][] = 'date'; }
foreach ( array( 'bilingual', 'sitemap', 'indexnow' ) as $f ) { require __DIR__ . "/../inc/$f.php"; }
note_es_site();
$made = static fn( $en, $more = array() ) => array( '_sn_en_counterpart' => $en, '_sn_es_text_hash' => 'x' ) + $more;
put( 30, 'page', 'publish', 'accessibility' ); put( 31, 'page', 'publish', 'accesibilidad', $made( 30 ) );
put( 32, 'page', 'publish', 'now' ); put( 33, 'page', 'publish', 'ahora', $made( 32, array( '_sn_es_read' => '1' ) ) );
put( 34, 'page', 'publish', 'provenance' ); put( 35, 'page', 'publish', 'firma-de-origen', $made( 34 ) );
put( 36, 'page', 'publish', 'objections', array(), array( 'post_parent' => 34 ) ); put( 37, 'page', 'publish', 'objeciones', $made( 36 ), array( 'post_parent' => 35 ) );
put( 38, 'page', 'publish', 'essay', array( '_sn_pillar' => '1' ) ); put( 39, 'page', 'publish', 'ensayo', $made( 38 ) );
put( 40, 'page', 'publish', 'stats', array(), array( 'post_content' => '[sn_stats]' ) ); put( 41, 'page', 'publish', 'estadisticas', array( '_sn_en_counterpart' => 40 ) );
put( 42, 'page', 'publish', 'music' ); put( 43, 'page', 'publish', 'musica', array( '_sn_en_counterpart' => 42 ) );
$GLOBALS['options']['sn_indexnow_key'] = str_repeat( 'a', 32 );

$robots = static function ( $id ) { $GLOBALS['q'] = $id; return array( in_array( 'noindex', apply_filters( 'sn_seo_robots_directives', array() ), true ), isset( apply_filters( 'wp_headers', array() )['X-Robots-Tag'] ) ); };
$listed = static fn( $id ) => ! in_array( $id, apply_filters( 'wp_sitemaps_posts_query_args', array(), get_post_type( $id ) )['post__not_in'] ?? array(), true );
$pair   = static function ( $id ) { $GLOBALS['q'] = $id; return array( 'x' ) === apply_filters( 'sn_lang_hreflang_pair', array( 'x' ) ); };
$ping   = static function ( $fn ) { $GLOBALS['sent'] = array(); $fn(); return $GLOBALS['sent']; };
$list   = static fn( $id ) => array( get_permalink( $id ), 'https://x.test/' . ( 'page' === get_post_type( $id ) ? 'notes/' : 'notas/' ) );
$saved  = static fn( $id ) => $ping( static fn() => sn_indexnow_on_insert( $id, get_post( $id ), true, null ) );
$open   = static fn( $es, $en ) => array( false, false ) === $robots( $es ) && $listed( $es ) && $pair( $es ) && $pair( $en ) && array( $list( $es ) ) === $saved( $es );
$shut   = static fn( $es, $en ) => array( true, true ) === $robots( $es ) && ! $listed( $es ) && ! $pair( $es ) && ! $pair( $en ) && array() === $saved( $es );

/** Run a check with the English one changed, and put it back. */
$with = static function ( $en, $field, $value, $check ) {
	$was = '_' === $field[0] ? get_post_meta( $en, $field ) : $GLOBALS['site'][ $en ]->$field;
	$set = static function ( $v ) use ( $en, $field ) { if ( '_' === $field[0] ) { meta( $en, $field, $v ); } else { $GLOBALS['site'][ $en ]->$field = $v; $GLOBALS['changed']++; } };
	$set( $value ); $out = $check(); $set( $was );
	return $out;
};
$away = array( 'unlisted' => array( '_sn_noindex', '1' ), 'behind a password' => array( 'post_password', 'x' ), 'not published' => array( 'post_status', 'draft' ) );

foreach ( array( 'a note' => array( 21, 11 ), 'a Page' => array( 31, 30 ), 'a page of the research' => array( 37, 36 ), 'a pillar' => array( 39, 38 ) ) as $what => [ $es, $en ] ) {
	echo "Group: $what, translated and with no mark\n";
	ok( $open( $es, $en ), 'published: no noindex, in the sitemap, hreflang from both sides, and IndexNow is told' );
	foreach ( $away as $why => [ $field, $value ] ) {
		ok( $with( $en, $field, $value, static fn() => $shut( $es, $en ) ), "its English one is $why: out of all of them" );
	}
	ok( $open( $es, $en ), 'and open again when that ends' );
	$gone = $with( $en, 'post_status', 'draft', static fn() => $ping( static fn() => sn_indexnow_on_transition( 'draft', 'publish', get_post( $es ) ) ) );
	ok( array( $list( $es ) ) === $gone, 'when it follows its English one off the site, IndexNow hears that the address is gone' );
}
put( 23, 'sn_note_es', 'publish', 'sola' ); put( 45, 'page', 'publish', 'suelta', $made( 0 ) );
ok( ! sn_post_is_indexable( 22 ) && ! sn_post_is_indexable( 23 ) && ! sn_post_is_indexable( 45 ), 'a draft is out, and so is a note or a translated Page with no English one' );
ok( sn_note_es_is_read( 21 ) && sn_note_es_is_read( 31 ), 'the theme asks whether one is read before it links to it: always' );

echo "\nGroup: the ones the engine did not write\n";
foreach ( array( 'that code prints' => array( 41, 40 ), 'the owner wrote' => array( 43, 42 ), 'of the home page' => array( 2, 1 ) ) as $what => [ $es, $en ] ) {
	ok( $open( $es, $en ), "a Page $what: open" );
	ok( $with( $en, '_sn_noindex', '1', static fn() => array( false, false ) === $robots( $es ) && $listed( $es ) && ! $pair( $es ) && ! $pair( $en ) && array( $list( $es ) ) === $saved( $es ) ), 'its English one unlisted: it answers for itself, and hreflang goes' );
}

echo "\nGroup: once, after the update\n";
$GLOBALS['can'] = false;
ok( array() === $ping( 'sn_note_es_open_once' ) && ! isset( get_option( 'sn_spanish_pages_seeded_v1', array() )['opened'] ), 'a person who may not publish pages does not start it' );
$GLOBALS['can'] = true; $GLOBALS['options']['sn_spanish_pages_seeded_v1'] = array( 'mended' => 5 );
put( 24, 'sn_note_es', 'publish', 'oculta', array( '_sn_en_counterpart' => 14 ) ); put( 14, 'post', 'publish', 'hidden', array( '_sn_noindex' => '1' ) );
$sent = $ping( 'sn_note_es_open_once' );
ok( array( 'date', 'purge:spanish', array( 'https://x.test/notas/sin-leer/', 'https://x.test/accesibilidad/' ) ) === $sent, 'the date, one purge, and one list: the note and the Page that were waiting, and none that was open before or is still out' );
ok( 5 === get_option( 'sn_spanish_pages_seeded_v1' )['mended'] && '1' === get_post_meta( 20, '_sn_es_read' ) && '1' === get_post_meta( 33, '_sn_es_read' ), 'what else is written there stays, and so do the old rows' );
ok( array() === $ping( 'sn_note_es_open_once' ), 'the next admin page sends nothing' );
$since = static fn( $id ) => sn_note_es_open_since( $id ); $day = get_option( 'sn_spanish_pages_seeded_v1' )['opened'];
ok( array( $day, $day ) === array( $since( 21 ), $since( 31 ) ), 'a note and a Page that were waiting count from that day' );
ok( array( 0 ) === array_values( array_unique( array_map( $since, array( 20, 33, 35, 37, 39, 41, 43, 2, 11, 30, 45 ) ) ) ), 'one that was open before, one the owner wrote, and an English one do not' );
meta( 21, '_sn_es_out_at', $day + 9 ); meta( 31, '_sn_es_out_at', $day - 9 ); meta( 39, '_sn_es_out_at', $day - 5 );
ok( array( $day + 9, $day, $day - 5 ) === array_map( $since, array( 21, 31, 39 ) ), 'one that went out later counts from then, and one that never waited from its own day' );
unset( $GLOBALS['options']['sn_spanish_pages_seeded_v1'] ); unset( $GLOBALS['site'][21], $GLOBALS['site'][31] ); $GLOBALS['changed']++;
ok( array() === $ping( 'sn_note_es_open_once' ) && isset( get_option( 'sn_spanish_pages_seeded_v1' )['opened'] ), 'with none waiting it clears nothing, and it is done' );
done();
