<?php
/**
 * What the head of a Page in Spanish says, by its kind (sn_lang_page_kind()):
 * one the engine translated waits to be read, as a note does, but for a pillar
 * and the research; one the owner wrote and one whose words are in the code
 * never wait. Then the lists that
 * name Pages in public, and the head and the sitemap of the tags in Spanish.
 *
 * Run: php tests/page-es-head.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-site.php';
function doing_action( $h ) { return true; }
function get_bloginfo( $k ) { return 'Site'; }
function get_query_var( $k ) { return ''; }
function get_post_time( $f, $g, $p ) { return '2026-10-01T10:00:00+00:00'; }
function get_post_modified_time( $f, $g, $p ) { return 'U' === $f ? 1000 : '2026-12-29T10:00:00+00:00'; }
function get_post_thumbnail_id( $p ) { return 0; }
function wp_get_post_terms( $id, $tax, $a ) { return array(); }
function strip_shortcodes( $s ) { return $s; }
function get_shortcode_regex() { return '(\[)(sn_stats)()()()(\])'; }
function snt_word_count( $s ) { return 3; }
function sn_get_reading_time( $p ) { return 5; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_post_ancestors( $p ) { return array(); }
function is_wp_error( $v ) { return false; }
function is_paged() { return false; }
function wp_get_document_title() { return 'Notas: Metadata musical — Site'; }
function parse_blocks( $s ) { return array(); }
function has_blocks( $s ) { return false; }
function get_page_uri( $p ) { $p = get_post( $p ? $p : null ); /* Core: none named is the one being viewed. */ return $p ? ( $p->post_parent ? get_page_uri( $p->post_parent ) . '/' : '' ) . $p->post_name : false; }
function wp_count_terms( $a ) { return 3; }
function get_term_link( $t ) { return home_url( '/notes/tag/' . $t->slug . '/' ); }
function term_description( $t ) { return "<p>About {$t->name}.</p>"; }
function get_objects_in_term( $id, $tax ) { return $GLOBALS['in_tag'][ $id ] ?? array(); }
function get_terms( $a ) { return $GLOBALS['terms']; }
function url_to_postid( $url ) { foreach ( $GLOBALS['site'] as $id => $p ) { if ( get_permalink( $id ) === $url ) { return $id; } } return 0; }
function post_password_required( $p ) { return false; }
function sn_es_text( $en ) { return array( 'About Music metadata.' => 'Sobre la metadata.' )[ $en ] ?? ''; } // inc/spanish-text.php.
abstract class WP_Sitemaps_Provider { protected $name, $object_type; } // phpcs:ignore
const SNT_ML_REBUILD_HOOK = 'snt_ml_rebuild';
const SNT_ML_REBUILD_ASYNC_HOOK = 'snt_ml_rebuild_async';
$GLOBALS['supports'] = array( 'sn-notes-in-spanish', 'sn-pages-in-spanish' );
foreach ( array( 'post-settings', 'bilingual', 'seo-meta-parts', 'seo-head-parts', 'seo-og-parts', 'seo-schema', 'sitemap', 'indexnow', 'site-map-json', 'analytics-live-pages', 'seo-validators', 'seo-delivery-parts' ) as $f ) { require_once __DIR__ . "/../inc/$f.php"; }
note_es_site();
$made = static fn( $en, $more = array() ) => array( '_sn_en_counterpart' => $en, '_sn_es_text_hash' => 'x' ) + $more;
put( 30, 'page', 'publish', 'accessibility' ); put( 31, 'page', 'publish', 'accesibilidad', $made( 30 ) );
put( 32, 'page', 'publish', 'stats', array(), array( 'post_content' => '[sn_stats]' ) ); put( 33, 'page', 'publish', 'estadisticas', array( '_sn_en_counterpart' => 32 ) );
put( 34, 'page', 'publish', 'music' ); put( 35, 'page', 'publish', 'musica', array( '_sn_en_counterpart' => 34 ) );
put( 36, 'page', 'publish', 'call', array( '_sn_noindex' => '1' ) ); put( 37, 'page', 'publish', 'llamada', $made( 36, array( '_sn_noindex' => '1', '_sn_es_read' => '1' ) ) );
put( 38, 'page', 'publish', 'verify' ); put( 39, 'page', 'publish', 'verificar', array( '_sn_en_counterpart' => 38 ) );

/** The head of the view, its robots map, and its graph. */
function head( $id, $uri = '' ) {
	$GLOBALS['q'] = $id;
	$_SERVER['REQUEST_URI'] = '' !== $uri ? $uri : (string) parse_url( get_permalink( $id ), PHP_URL_PATH );
	ob_start(); do_action( 'wp_head' ); $html = ob_get_clean();
	preg_match( '~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $m );
	return array( $html, apply_filters( 'wp_robots', array() ), array_column( json_decode( $m[1] ?? '', true )['@graph'] ?? array(), null, '@type' ) );
}
$both = static fn( $id ) => false !== strpos( head( $id )[0], 'hreflang="es"' );
$no   = static fn( $id ) => isset( head( $id )[1]['noindex'] );
$live = static fn( $id ) => null !== sn_analytics_live_pages_resolve( (string) parse_url( get_permalink( $id ), PHP_URL_PATH ) );
$all  = static fn( $id ) => array( ! $no( $id ), sn_post_is_indexable( $id ), sn_indexnow_covers( get_post( $id ) ), sn_site_map_visible( get_post( $id ) ), $live( $id ), ! in_array( $id, sn_sitemap_excluded_ids( 'page' ), true ) );

echo "Group: translated, and not read yet\n";
ok( array_fill( 0, 6, false ) === $all( 31 ), 'noindex, and out of the sitemap, IndexNow, the site map and the live list' );
ok( ! $both( 31 ) && ! $both( 30 ) && array_fill( 0, 6, true ) === $all( 30 ), 'no hreflang from either side; its English Page is as it was' );
$GLOBALS['q'] = 31;
ok( 'noindex, follow' === ( apply_filters( 'wp_headers', array() )['X-Robots-Tag'] ?? '' ), 'the same in a header' );
$GLOBALS['supports'] = array( 'sn-notes-in-spanish' );
ok( array_fill( 0, 6, false ) === $all( 31 ), 'with any theme' );
$GLOBALS['supports'][] = 'sn-pages-in-spanish';
meta( 31, '_sn_es_read', '1' );
ok( array_fill( 0, 6, true ) === $all( 31 ) && $both( 31 ) && $both( 30 ), 'read: all of them, and hreflang from both sides' );
[ $html, , $graph ] = head( 31 );
ok( array( '@type' => 'WebPage', '@id' => 'https://x.test/accessibility/', 'url' => 'https://x.test/accessibility/' ) === ( $graph['WebPage']['translationOfWork'] ?? null ) && 'es-AR' === $graph['WebPage']['inLanguage'], 'its WebPage is in Spanish and names the original' );
ok( false !== strpos( $html, 'property="og:locale" content="es_AR"' ) && false !== strpos( $html, 'property="og:url" content="https://x.test/accesibilidad/"' ), 'its card too, at its own address' );
$GLOBALS['site'][30]->post_status = 'draft'; $GLOBALS['changed']++;
ok( ! isset( head( 31 )[2]['WebPage']['translationOfWork'] ), 'an original that is not public is not named' );
$GLOBALS['site'][30]->post_status = 'publish'; $GLOBALS['changed']++;

echo "\nGroup: a pillar, translated and with no mark\n";
put( 40, 'page', 'publish', 'over-detection', array( '_sn_pillar' => '1' ) ); put( 41, 'page', 'publish', 'over-detection-es', $made( 40 ) );
ok( ! sn_note_es_is_read( 41 ) && array_fill( 0, 6, true ) === $all( 41 ) && $both( 41 ) && $both( 40 ), 'indexed, in every list and with hreflang from both sides, from the first day' );
meta( 11, '_sn_pillar', '1' ); $note = sn_note_es_is_unread( 21 ); meta( 11, '_sn_pillar', '' );
ok( true === $note, 'only a Page can be one: a note waits, whatever its English one holds' );
meta( 40, '_sn_pillar', '' );
ok( array_fill( 0, 6, false ) === $all( 41 ) && ! $both( 40 ), 'the mark of its English Page decides: without it, it waits as the others do' );
unset( $GLOBALS['site'][40], $GLOBALS['site'][41] ); $GLOBALS['changed']++;

echo "\nGroup: the research, /provenance/ and what is below it, translated and with no mark\n";
put( 50, 'page', 'publish', 'provenance' ); put( 51, 'page', 'publish', 'firma-de-origen', $made( 50 ) );
put( 52, 'page', 'publish', 'objections', array(), array( 'post_parent' => 50 ) ); put( 53, 'page', 'publish', 'objeciones', $made( 52 ), array( 'post_parent' => 51 ) );
foreach ( array( 50 => 51, 52 => 53 ) as $en => $es ) {
	ok( ! sn_note_es_is_read( $es ) && '' === get_post_meta( $en, '_sn_pillar' ) && array_fill( 0, 6, true ) === $all( $es ) && $both( $es ) && $both( $en ), get_page_uri( $es ) . ': indexed, in every list and with hreflang from both sides, from the first day, and no pillar' );
	$GLOBALS['q'] = $es;
	ok( ! isset( apply_filters( 'wp_headers', array() )['X-Robots-Tag'] ), 'and its header says nothing against it' );
}
put( 54, 'page', 'publish', 'provenance-x' ); put( 55, 'page', 'publish', 'otra', $made( 54 ) );
ok( array_fill( 0, 6, false ) === $all( 55 ) && ! $both( 54 ), 'a Page whose address only begins with that word waits' );
put( 56, 'page', 'publish', 'suelta', $made( 0 ) ); $GLOBALS['q'] = 50;
ok( true === sn_note_es_is_unread( 56 ), 'one with no English Page waits, whatever page is being viewed' );
foreach ( range( 50, 56 ) as $id ) { unset( $GLOBALS['site'][ $id ] ); } $GLOBALS['changed']++;

echo "\nGroup: the other kinds, with no mark\n";
foreach ( array( 33 => 'coded', 35 => 'written' ) as $id => $kind ) {
	ok( $kind === sn_lang_page_kind( $id ) && array_fill( 0, 6, true ) === $all( $id ) && $both( $id ) && ! isset( head( $id )[2]['WebPage']['translationOfWork'] ), "$kind: indexed, with hreflang, from the first day" );
}
ok( $no( 37 ) && ! sn_post_is_indexable( 37 ), 'an unlisted Page stays unlisted in Spanish, read or not' );
ok( ! $both( 37 ) && ! $both( 36 ), 'and neither names the other in hreflang' );
meta( 35, '_sn_noindex', '1' ); $one = array( $both( 34 ), $both( 35 ) ); meta( 35, '_sn_noindex', '' );
ok( array( false, false ) === $one && $both( 34 ) && $both( 35 ), 'nor when only one of the two is unlisted; both listed, they do' );
ok( ! sn_post_is_indexable( 39 ) && ! sn_post_is_indexable( 38 ) && array( '/verify', '/verificar' ) === sn_noindex_route_paths(), 'the page that checks a note stays out, at both addresses' );
sn_note_es_register();
ok( isset( $GLOBALS['registered_meta']['page']['_sn_es_read'], $GLOBALS['registered_meta']['sn_note_es']['_sn_es_read'] ), 'the read mark is registered for Pages as well' );

echo "\nGroup: a tag in Spanish\n";
$tag = static function ( $id, $slug, $name, $notes, $count ) { $t = new WP_Term(); foreach ( array( 'term_id' => $id, 'slug' => $slug, 'name' => $name, 'count' => $count, 'description' => "About $name." ) as $k => $v ) { @$t->$k = $v; } $GLOBALS['in_tag'][ $id ] = $notes; return $t; }; // phpcs:ignore
foreach ( array( 14 => 24, 15 => 25, 16 => 26 ) as $en => $es ) { put( $en, 'post', 'publish', "n$en" ); put( $es, 'sn_note_es', 'publish', "e$es", array( '_sn_en_counterpart' => $en, '_sn_es_read' => '1' ) ); }
$ready = $tag( 7, 'music-metadata', 'Music metadata', array( 14, 15, 16 ), 3 ); $few = $tag( 8, 'c2pa', 'C2PA', array( 14, 11 ), 5 );
$GLOBALS['terms'] = array( $ready, $few );
$GLOBALS['tag'] = $ready; [ $html, $robots, $graph ] = head( 0, '/notas/etiqueta/music-metadata/' );
ok( false !== strpos( $html, '<link rel="canonical" href="https://x.test/notas/etiqueta/music-metadata/">' ) && false !== strpos( $html, '<meta name="description" content="Sobre la metadata.">' ), 'its own canonical, and its description in Spanish' );
ok( ! isset( $robots['noindex'] ) && false !== strpos( $html, 'hreflang="es" href="https://x.test/notas/etiqueta/music-metadata/"' ), 'three notes read: indexed, with hreflang' );
$trail = array_column( $graph['BreadcrumbList']['itemListElement'], 'item', 'name' );
ok( 'es-AR' === $graph['CollectionPage']['inLanguage'] && array( 'Site' => 'https://x.test/', 'Notas' => 'https://x.test/notas/', 'Metadata musical' => 'https://x.test/notas/etiqueta/music-metadata/' ) === $trail, 'its schema and its trail are in Spanish' );
[ $html, $robots, $graph ] = head( 0, '/notes/tag/music-metadata/' );
ok( false !== strpos( $html, '<link rel="canonical" href="https://x.test/notes/tag/music-metadata/">' ) && 'en-US' === $graph['CollectionPage']['inLanguage'] && isset( array_column( $graph['BreadcrumbList']['itemListElement'], 'item', 'name' )['Music metadata'] ), 'the English one is as it was' );
$GLOBALS['tag'] = $few; [ $html, $robots ] = head( 0, '/notas/etiqueta/c2pa/' );
ok( isset( $robots['noindex'] ) && false === strpos( $html, 'hreflang' ) && false === strpos( $html, 'name="description"' ), 'one note read: noindex, no hreflang, and no description in English' );
ok( ! isset( head( 0, '/notes/tag/c2pa/' )[1]['noindex'] ), 'which says nothing of its English page' );
unset( $GLOBALS['tag'] ); [ $html, $robots, $graph ] = head( 0, '/notas/etiquetas/' );
ok( false !== strpos( $html, '<link rel="canonical" href="https://x.test/notas/etiquetas/">' ) && ! isset( $robots['noindex'] ) && 'es-AR' === $graph['CollectionPage']['inLanguage'] && isset( array_column( $graph['BreadcrumbList']['itemListElement'], 'item', 'name' )['Etiquetas'] ), 'the list of tags too' );
$added = array(); $server = (object) array( 'registry' => new class( $added ) { public $all = array(); public function __construct() {} public function add_provider( $name, $provider ) { $this->all[ $name ] = $provider; } } );
do_action( 'wp_sitemaps_init', $server ); $map = $server->registry->all['etiquetas'] ?? null;
ok( $map && array( array( 'loc' => 'https://x.test/notas/etiqueta/music-metadata/' ) ) === $map->get_url_list( 1 ) && array() === $map->get_url_list( 2 ) && 1 === $map->get_max_num_pages(), 'the sitemap has a list of the tags that are ready, and no other' );
$GLOBALS['supports'] = array( 'sn-notes-in-spanish' );
ok( array() === $map->get_url_list( 1 ) && 0 === $map->get_max_num_pages(), 'empty with a theme that cannot show them' );

echo "\nGroup: the strings of the head\n";
$file = include __DIR__ . '/../languages/es/seo.l10n.php';
ok( 'signal-and-noise-tools' === $file['domain'] && isset( $file['messages']['Every tag on the notes, with what it gathers and how many notes carry it.'], $file['messages']['The %d tags on the notes, each with what it gathers and how many notes carry it.'] ), 'the description of the list of tags is in the Spanish file' );
done();
