<?php
/**
 * Standalone test: the addresses in Spanish that are not one Page or one note
 * (inc/bilingual-routes.php, inc/bilingual-feed.php): the list of tags, a tag,
 * the feed, a Page below the list of notes and the page that verifies a note.
 *
 * Run: php tests/bilingual-routes.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
const SN_SITEMAP_TAG_MIN_NOTES = 3;
class WP_Term { public $term_id, $slug, $name, $taxonomy = 'post_tag'; public function __construct( $id, $slug ) { $this->term_id = $id; $this->slug = $slug; $this->name = ucfirst( $slug ); } } // phpcs:ignore
$GLOBALS['terms'] = array( 'ai' => new WP_Term( 7, 'ai' ), 'rare' => new WP_Term( 8, 'rare' ) ); $GLOBALS['tagged'] = array( 7 => array(), 8 => array() );
$GLOBALS['q'] = null; $GLOBALS['is404'] = $GLOBALS['feed'] = $GLOBALS['paged'] = false;
function get_term_by( $f, $slug, $tax ) { return 'slug' === $f && 'post_tag' === $tax ? $GLOBALS['terms'][ $slug ] ?? false : false; }
function get_term_link( $t ) { return home_url( "/tag/{$t->slug}/" ); }
function get_objects_in_term( $id, $tax ) { return $GLOBALS['tagged'][ $id ]; }
function get_queried_object() { return $GLOBALS['q']; }
function get_queried_object_id() { return (int) ( $GLOBALS['q']->ID ?? 0 ); }
function is_404() { return $GLOBALS['is404']; }
function is_feed() { return $GLOBALS['feed']; }
function is_paged() { return $GLOBALS['paged']; }
function is_home() { return false; }
function is_tag() { return $GLOBALS['q'] instanceof WP_Term; }
function is_singular( $t = '' ) { return $GLOBALS['q'] instanceof WP_Post && ( ! $t || in_array( $GLOBALS['q']->post_type, (array) $t, true ) ); }
function get_bloginfo( $k ) { return 'name' === $k ? 'A site' : ''; }
require __DIR__ . '/lib/note-es-world.php';
$w = &$GLOBALS['w'];
$w['pages'] = true; wp_set_current_user( 1 );
$put = static fn( $type, $name, $en = 0, $more = array() ) => wp_insert_post( wp_slash( $more + array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $name, 'post_name' => $name, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00', 'meta_input' => $en ? array( '_sn_en_counterpart' => $en ) : array() ) ) );
$at  = static function ( $uri, $on = null, $gone = false ) { $_SERVER['REQUEST_URI'] = $uri; $GLOBALS['q'] = is_int( $on ) ? get_post( $on ) : $on; $GLOBALS['is404'] = $gone; };
$ask = static function ( $uri, $vars = array( 'as' => 'core' ) ) use ( $at ) { $at( $uri ); return apply_filters( 'request', $vars ); };
$notes = $put( 'page', 'notes' ); $notas = $put( 'page', 'notas', $notes, array() );
$start = $put( 'page', 'start-here', 0, array( 'post_parent' => $notes ) ); $here = $put( 'page', 'empeza-aca', $start, array( 'post_parent' => $notas ) );
$n1 = $put( 'post', 'one' ); $e1 = $put( 'sn_note_es', 'una', $n1 );
$core = array( 'as' => 'core' );

echo "Group: what an address asks WordPress for\n";
ok( array( 'post_type' => 'sn_note_es', 'feed' => 'feed' ) === $ask( '/notas/feed/' ), '/notas/feed/ is the feed of the notes in Spanish' );
ok( $core === $ask( '/notas/una/' ) && $core === $ask( '/notas/' ) && $core === $ask( '/notes/one/' ) && $core === $ask( '/' ), 'a note, the list and every other address are left to WordPress' );
ok( array( 'tag' => 'ai', 'post_type' => 'sn_note_es' ) === $ask( '/notas/etiqueta/ai/' ), '/notas/etiqueta/ai/ is the tag' );
ok( array( 'pagename' => 'notas/empeza-aca' ) === $ask( '/notas/empeza-aca/?x=1' ), 'a Page below the list is that Page' );
$files = array_map( static fn( $slug ) => $put( 'attachment', $slug, 0, array( 'post_status' => 'inherit' ) ), array( 'empeza-aca', 'etiquetas' ) );
ok( array( 'pagename' => 'notas/empeza-aca' ) === $ask( '/notas/empeza-aca/' ), 'also when a media file elsewhere has that name' );
$at( '/notas/etiquetas/' ); ok( 'tags' === sn_lang_route(), 'and the list of tags stays the list of tags' );
foreach ( $files as $id ) { unset( $w['posts'][ $id ] ); } snt_test_changed(); new_request();
ok( array( 'pagename' => 'notas/empeza-aca', 'preview' => 'true' ) === $ask( '/notas/empeza-aca/?preview=true', array( 'as' => 'core', 'preview' => 'true' ) ), 'and its preview is the preview of that Page' );
ok( $core === $ask( '/notas/nada/' ) && $core === $ask( '/notas/etiqueta/ai/page/2/' ), 'an address nobody has stays as it was' );
$old = $put( 'sn_note_es', 'etiquetas', $put( 'post', 'labels' ) );
$twin = $put( 'sn_note_es', 'empeza-aca-dos', $put( 'post', 'dos' ) ); $GLOBALS['w']['posts'][ $twin ]['post_name'] = 'empeza-aca'; new_request();
ok( $core === $ask( '/notas/empeza-aca/' ), 'a note that has the address already is never hidden' );
$at( '/notas/etiquetas/' ); ok( '' === sn_lang_route(), 'nor one at the address of the list of tags' );
foreach ( array( $twin, $old ) as $id ) { unset( $w['posts'][ $id ] ); } snt_test_changed();
$w['pages'] = false;
ok( $core === $ask( '/notas/feed/' ) && $core === $ask( '/notas/empeza-aca/' ) && $core === $ask( '/notas/etiqueta/ai/' ), 'with a theme that cannot show them nothing changes' );
$w['pages'] = true;

echo "\nGroup: the Page behind an address\n";
$to_id = static fn( $u ) => apply_filters( 'url_to_postid', $u );
ok( "https://example.test/?page_id=$here" === $to_id( 'https://example.test/notas/empeza-aca/' ) && "https://example.test/?page_id=$here" === $to_id( '/notas/empeza-aca' ), 'url_to_postid() finds a Page below the list' );
foreach ( array( 'https://example.test/notas/una/', 'https://example.test/notas/nada/', 'https://example.test/about/', 'https://other.test/notas/empeza-aca/' ) as $u ) { ok( $u === $to_id( $u ), "$u is left alone" ); }

echo "\nGroup: names kept for these addresses\n";
$bad = static fn( $slug, $type = 'sn_note_es' ) => apply_filters( 'wp_unique_post_slug_is_bad_flat_slug', false, $slug, $type );
ok( array( 'empeza-aca', 'etiquetas', 'etiqueta', 'feed' ) === sn_lang_reserved_note_slugs() && $bad( 'etiquetas' ) && $bad( 'empeza-aca' ) && ! $bad( 'una' ) && ! $bad( 'etiquetas', 'post' ), 'a new note in Spanish cannot take one; an English one can' );
ok( 'etiqueta-2' === get_post( $put( 'sn_note_es', 'etiqueta', $n1, array( 'post_status' => 'draft', 'post_name' => wp_unique_post_slug( 'etiqueta', 0, 'draft', 'sn_note_es', 0 ) ) ) )->post_name, 'it gets the next free one' );

echo "\nGroup: which route\n";
foreach ( array( '/verificar/' => 'verify', '/verificar?note=x' => 'verify', '/notas/etiquetas/' => 'tags', '/notas/etiqueta/ai/' => 'tag', '/notas/feed/' => 'feed', '/verify/' => '', '/notes/tags/' => '', '/tag/ai/' => '', '/notas/' => '', '/notas/una/' => '', '/' => '' ) as $uri => $is ) { $at( $uri ); ok( $is === sn_lang_route(), "$uri: " . ( $is ?: 'none' ) ); }
$at( '/verificar/' ); ok( 'es' === sn_lang_current(), 'a route is in Spanish' );
$mine = $put( 'page', 'verificar' ); ok( '' === sn_lang_route(), 'a Page of the owner\'s own at /verificar/ is not covered' );
$verify = $put( 'page', 'verify' ); update_post_meta( $mine, '_sn_en_counterpart', $verify ); ok( 'verify' === sn_lang_route(), 'the one paired with /verify/ is the route' );
$w['pages'] = false;
foreach ( array( '/notas/etiquetas/', '/notas/etiqueta/ai/', '/notas/feed/' ) as $uri ) { $at( $uri ); ok( '' === sn_lang_route(), "$uri: none with a theme that cannot show them" ); }
$at( '/verificar/' ); ok( 'verify' === sn_lang_route() && 'es' === sn_lang_current(), 'the published Page at /verificar/ stays the route with any theme: the plugin draws it' );
$to = static function ( $row ) use ( $mine ) { wp_update_post( wp_slash( array( 'ID' => $mine ) + $row ) ); new_request(); return sn_lang_route(); };
ok( '' === $to( array( 'post_status' => 'draft' ) ), 'not a draft' ); $to( array( 'post_status' => 'publish' ) );
delete_post_meta( $mine, '_sn_en_counterpart' ); ok( '' === $to( array() ), 'nor a Page of the owner\'s own' ); update_post_meta( $mine, '_sn_en_counterpart', $verify );
$kept = $w['posts'][ $mine ]; unset( $w['posts'][ $mine ] ); snt_test_changed(); new_request(); ok( '' === sn_lang_route(), 'nor an address with no Page' ); $w['posts'][ $mine ] = $kept; snt_test_changed(); new_request();
$w['pages'] = true; ok( 'verify' === sn_lang_route(), 'and with a theme that can it is the same' );
unset( $_SERVER['REQUEST_URI'] ); ok( '' === sn_lang_route(), 'none without an address' );
ok( sn_lang_path_is_spanish( '/notas.json' ) && sn_lang_path_is_spanish( '/verificar.md' ) && ! sn_lang_path_is_spanish( '/verify.json' ), 'the copy of a Spanish page for machines is Spanish too' );

echo "\nGroup: both addresses of a pair\n";
$index = array( 'en' => 'https://example.test/notes/tags/', 'es' => 'https://example.test/notas/etiquetas/' );
$ai    = array( 'en' => 'https://example.test/tag/ai/', 'es' => 'https://example.test/notas/etiqueta/ai/' );
$at( '/notes/tags/' ); ok( $index === sn_lang_pair_urls(), '/notes/tags/ names /notas/etiquetas/' );
$at( '/notas/etiquetas/' ); ok( $index === sn_lang_pair_urls(), 'and the other way round' );
$at( '/tag/ai/', $GLOBALS['terms']['ai'] ); ok( $ai === sn_lang_pair_urls(), 'a tag names its Spanish page' );
$at( '/notas/etiqueta/ai/', $GLOBALS['terms']['ai'] ); ok( $ai === sn_lang_pair_urls() && $ai['es'] === sn_lang_tag_url( $GLOBALS['terms']['ai'] ), 'and the other way round' );
$at( '/notas/etiqueta/nada/', null, true ); ok( array() === sn_lang_pair_urls() && 'es' === sn_lang_current(), 'a tag that is not there has no pair; its page is in Spanish' );
$at( '/verificar/', $mine ); ok( array( 'en' => 'https://example.test/verify/', 'es' => 'https://example.test/verificar/' ) === sn_lang_pair_urls(), 'the verify pair comes from its two Pages' );
$w['pages'] = false; $at( '/notes/tags/' ); $off = sn_lang_pair_urls(); $at( '/tag/ai/', $GLOBALS['terms']['ai'] );
ok( array() === $off && array() === sn_lang_pair_urls(), 'with a theme that cannot show them there is no pair' ); $w['pages'] = true;

echo "\nGroup: a tag that is ready for search\n";
$hreflang = static fn() => apply_filters( 'sn_lang_hreflang_pair', sn_lang_pair_urls() );
for ( $i = 0; $i < 3; $i++ ) { $en = $put( 'post', "t$i" ); $es = $put( 'sn_note_es', "e$i", $en ); $GLOBALS['tagged'][7][] = (string) $en; }
$GLOBALS['tagged'][7][] = (string) $put( 'post', 'only-english' );
$at( '/tag/ai/', $GLOBALS['terms']['ai'] );
update_post_meta( $en, '_sn_noindex', '1' );
ok( ! sn_lang_tag_is_ready( $GLOBALS['terms']['ai'] ) && array() === $hreflang(), 'three notes in Spanish, one of them out of search with its English one: not yet, and no hreflang' );
update_post_meta( $en, '_sn_noindex', '' );
ok( sn_lang_tag_is_ready( $GLOBALS['terms']['ai'] ) && $ai === $hreflang(), 'three in search: ready' );
$GLOBALS['paged'] = true; ok( array() === $hreflang(), 'its second page names no other' ); $GLOBALS['paged'] = false;
$at( '/notas/etiquetas/' ); ok( $index === $hreflang(), 'the list of tags always names its pair' );

echo "\nGroup: links\n";
$to = static fn( $u ) => sn_lang_link_target( $u );
ok( array( 'lang' => 'es', 'url' => 'https://example.test/notas/etiquetas/' ) === $to( '/notes/tags/' ), 'a link to the list of tags' );
ok( array( 'lang' => 'es', 'url' => $ai['es'] ) === $to( '/notes/tag/ai/' ) && array( 'lang' => 'es', 'url' => $ai['es'] ) === $to( 'https://example.test/tag/ai/' ), 'a link to a tag, in both forms' );
ok( 'en' === $to( '/tag/nada/' )['lang'], 'a tag that is not there stays English' );
ok( 'https://example.test/notas/empeza-aca/' === $to( '/notes/start-here/' )['url'], 'a Page below the list of notes' );
$w['pages'] = false; ok( 'en' === $to( '/notes/tags/' )['lang'] && 'en' === $to( '/tag/ai/' )['lang'], 'with a theme that cannot show them they stay English' ); $w['pages'] = true;

echo "\nGroup: the feed\n";
$query = static function ( $type, $main = true ) {
	$q = new class( $type, $main ) {
		public $set = array(); private $type; private $main;
		public function __construct( $type, $main ) { $this->type = $type; $this->main = $main; }
		public function is_feed() { return true; }
		public function is_main_query() { return $this->main; }
		public function get( $k ) { return 'post_type' === $k ? $this->type : ''; }
		public function set( $k, $v ) { $this->set[ $k ] = $v; }
	};
	do_action( 'pre_get_posts', $q );
	return $q->set;
};
$none = array( 'post__in' => array( 0 ) );
$GLOBALS['feed'] = true;
$at( '/notas/feed/' ); ok( array() === $query( 'sn_note_es' ), '/notas/feed/ carries them' );
$at( '/feed/?post_type=sn_note_es' ); ok( $none === $query( 'sn_note_es' ), 'any other feed that names the type is empty' );
$w['pages'] = false; $at( '/notas/feed/' ); ok( $none === $query( 'sn_note_es' ), 'this one too with a theme that cannot show them' ); $w['pages'] = true;
update_post_meta( $notas, '_sn_meta_description', 'Notas de trabajo.' );
$rss = static fn( $k, $v = 'core' ) => apply_filters( 'get_bloginfo_rss', $v, $k );
$at( '/notas/feed/' );
ok( 'Notas | A site' === apply_filters( 'get_wp_title_rss', 'core', '' ) && 'Notas de trabajo.' === $rss( 'description' ) && 'es-AR' === $rss( 'language' ) && 'https://example.test/notas/' === $rss( 'url' ) && 'core' === $rss( 'name' ), 'its title, description, language and address are the Spanish list\'s' );
ok( 1 === apply_filters( 'option_rss_use_excerpt', '0' ), 'each note with its summary' );
ok( '' === apply_filters( 'sn_websub_hub', 'hub' ), 'and it names no hub: only a note in English tells one' );
$at( '/feed/' );
ok( 'hub' === apply_filters( 'sn_websub_hub', 'hub' ), 'the English feed names its hub' );
ok( 'core' === apply_filters( 'get_wp_title_rss', 'core', '' ) && 'core' === $rss( 'language' ) && '0' === apply_filters( 'option_rss_use_excerpt', '0' ), 'the English feed keeps its own' );
done();
