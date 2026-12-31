<?php
/**
 * Standalone test: the map of the Pages in Spanish, what kind each one is, when
 * its address is refused, and the ones the seed publishes
 * (inc/bilingual-pages.php, inc/bilingual-address.php, inc/bilingual-seed.php).
 *
 * Run: php tests/bilingual-pages.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
const SN_SETTINGS_OPTION = 'sn_settings';
require __DIR__ . '/lib/note-es-world.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
add_shortcode( 'sn_public_stats', '__return_empty_string' );
add_shortcode( 'sn_box', '__return_empty_string' );
$page = static fn( $path, $body = '', $more = array() ) => wp_insert_post( wp_slash( $more + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => ucfirst( basename( $path ) ), 'post_name' => basename( $path ), 'post_parent' => '.' === dirname( $path ) ? 0 : get_page_by_path( dirname( $path ) )->ID, 'post_content' => $body, 'post_date_gmt' => '2026-01-01 10:00:00', 'post_date' => '2026-01-01 10:00:00' ) ) );

echo "Group: the map\n";
$map = sn_lang_pages();
ok( 25 === count( $map ) && 13 === count( array_keys( array_column( $map, 'kind' ), 'translated', true ) ) && 12 === count( array_keys( array_column( $map, 'kind' ), 'coded', true ) ), 'twenty-five Pages: thirteen the engine translates, twelve that code prints' );
ok( array() === array_filter( $map, static fn( $r ) => array( 'path', 'title', 'kind', 'description' ) !== array_keys( $r ) || '' === $r['title'] || ( 'coded' === $r['kind'] ) !== ( '' !== $r['description'] ) ), 'each row has its four parts; the coded ones carry their Spanish description' );
ok( 'Qué se lee en este sitio y desde dónde llegan los lectores, con cifras propias y sin seguir a nadie.' === $map['stats']['description'], 'what /estadisticas/ says it holds' );
ok( str_contains( $map['maturity/roadmap']['description'], 'qué está planificado' ), 'the roadmap says "planificado", as its board does' );
$paths = array_column( $map, 'path' );
ok( count( $paths ) === count( array_unique( $paths ) ), 'no two share an address' );
$early = array_filter( $paths, static fn( $p, $i ) => str_contains( $p, '/' ) && ! in_array( dirname( $p ), array_merge( array_slice( $paths, 0, $i ), array( 'notas', 'sobre-mi' ) ), true ), ARRAY_FILTER_USE_BOTH );
ok( array() === $early, 'a parent comes before its children' );
$seed    = sn_lang_seed_map();
$spanish = array_map( static fn( $r ) => $r['path'], $map ) + array_combine( array_column( $seed, 1 ), array_keys( $seed ) );
$apart   = array_filter( $spanish, static fn( $es, $en ) => dirname( $es ) !== ( str_contains( $en, '/' ) ? $spanish[ dirname( $en ) ] : '.' ), ARRAY_FILTER_USE_BOTH );
ok( array() === $apart, 'each one is below the Spanish Page of its English parent' );
$research = array_filter( $map, static fn( $en ) => str_starts_with( $en, 'provenance' ), ARRAY_FILTER_USE_KEY );
ok( array( 'provenance' => 'firma-de-origen', 'provenance/over-detection' => 'firma-de-origen/over-detection', 'provenance/as-substrate' => 'firma-de-origen/as-substrate', 'provenance/without-institutions' => 'firma-de-origen/without-institutions', 'provenance/objections' => 'firma-de-origen/objeciones' ) === array_map( static fn( $r ) => $r['path'], $research ), 'the research pages are at /firma-de-origen/ and under it' );
ok( array( 'Firma de Origen', '=', '=', '=', 'Objeciones' ) === array_column( $research, 'title' ) && array( 'translated' ) === array_unique( array_column( $research, 'kind' ) ), 'the engine translates them, and a paper keeps its English title' );
require __DIR__ . '/lib/pages-with-papers.php';
$more = sn_lang_pages();
ok( 'provenance' === array_key_first( $more ) && 'notes/start-here' === array_key_first( $map ) && $map == $more, 'the sn_lang_pages filter changes the rows: here their order, and nothing else' );
unset( $GLOBALS['hooks']['sn_lang_pages'] );
ok( false === sn_lang_pages_ready(), 'not ready with a theme that does not say so' );
$w['pages'] = true;
ok( true === sn_lang_pages_ready(), 'ready with one that does' );

echo "\nGroup: the kind of a Page\n";
$about = $page( 'about', 'x' ); $sobre = $page( 'sobre-mi', 'y', array( 'meta_input' => array( '_sn_en_counterpart' => $about ) ) );
$plain = $page( 'lab', 'x' );
ok( '' === sn_lang_page_kind( $plain ) && '' === sn_lang_page_kind( 0 ), 'no pair and not in the map: none' );
ok( 'written' === sn_lang_page_kind( $about ) && 'written' === sn_lang_page_kind( $sobre ), 'paired by hand and not in the map: written, from both sides' );
$note = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'now' ) );
ok( '' === sn_lang_page_kind( $note ), 'a note is no Page' );
$prov  = $page( 'provenance', '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->' );
$stats = $page( 'stats', "<!-- wp:shortcode -->\n[sn_public_stats]\n<!-- /wp:shortcode -->" );
ok( 'translated' === sn_lang_page_kind( $prov ) && 'coded' === sn_lang_page_kind( $stats ), 'without a Spanish Page yet: what the map says' );
foreach ( array( '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->[sn_public_stats]' => 'words beside the shortcode', '[sn_box]Words[/sn_box]' => 'words inside one', '[[sn_public_stats]]' => 'a shortcode shown as text' ) as $body => $what ) {
	$other = $page( 'colophon', $body );
	ok( 'translated' === sn_lang_page_kind( $other ), "a coded Page with $what: the engine translates it" );
	unset( $w['posts'][ $other ] ); snt_test_changed();
}
$verify = $page( 'verify', '<p>Never shown.</p>' );
ok( 'coded' === sn_lang_page_kind( $verify ), 'but not /verify/, whose body nobody sees' );
$own = $page( 'privacidad', 'mine', array( 'meta_input' => array( '_sn_en_counterpart' => $privacy = $page( 'privacy-policy', 'x' ) ) ) );
ok( 'written' === sn_lang_page_kind( $own ) && 'written' === sn_lang_page_kind( $privacy ), 'a Spanish Page the owner made for one of the map is written' );
$made = $page( 'accesibilidad', 'x', array( 'post_status' => 'draft', 'meta_input' => array( '_sn_en_counterpart' => $a11y = $page( 'accessibility', '[sn_public_stats]' ), '_sn_es_text_hash' => 'h' ) ) );
ok( 'translated' === sn_lang_page_kind( $made ) && 'translated' === sn_lang_page_kind( $a11y ), 'one the engine wrote is translated, a draft too, whatever the English body is now' );
wp_update_post( array( 'ID' => $a11y, 'post_name' => 'access' ) );
ok( 'translated' === sn_lang_page_kind( $made ), 'also when its English Page has another address now' );
wp_update_post( array( 'ID' => $a11y, 'post_name' => 'accessibility' ) );

echo "\nGroup: an address that is taken\n";
ok( '' === sn_lang_address_refusal( 'estadisticas', $stats ), 'a free one' );
$stranger = $page( 'ahora', 'x' ); $now = $page( 'now', 'x' );
ok( 'slug taken' === sn_lang_address_refusal( 'ahora', $now ), 'another Page has it' );
ok( 'already paired' === sn_lang_address_refusal( 'privacidad', $privacy ), 'this English Page has its Spanish one there' );
ok( 'already paired' === sn_lang_address_refusal( 'otra', $privacy ), 'or anywhere else' );
$w['redirects'] = array( '/colofon' );
$ai = $page( 'maturity/ai-maturity', 'x', array( 'post_parent' => $page( 'maturity', 'x' ) ) );
ok( 'redirect exists' === sn_lang_address_refusal( 'colofon', $stats ), 'a redirect uses it' );
ok( 'no parent page' === sn_lang_address_refusal( 'madurez/ia', $ai ), 'its parent is not there yet' );
$notas = $page( 'notas', '', array( 'meta_input' => array( '_sn_en_counterpart' => $page( 'notes' ) ) ) ); $start = $page( 'notes/start-here' );
ok( '' === sn_lang_address_refusal( 'notas/empeza-aca', $start ) && $notas === sn_lang_parent_page( 'notas/empeza-aca', $start ), 'below the list of notes' );
$file = static fn( $slug, $up = 0 ) => wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_name' => $slug, 'post_parent' => $up ) );
$media = $file( 'madurez' );
ok( 'slug taken' === sn_lang_address_refusal( 'madurez', $stats ), 'a media file has it' );
ok( 'no parent page' === sn_lang_address_refusal( 'madurez/ia', $ai ), 'and is no parent for the Page below' );
unset( $w['posts'][ $media ] ); $other = $page( 'madurez', 'Another page.' );
ok( 'no parent page' === sn_lang_address_refusal( 'madurez/ia', $ai ) && 0 === sn_lang_parent_page( 'madurez/ia', $ai ), 'nor is a Page that has the address and is not the Spanish one of its English parent' );
$pair = $page( 'los-sistemas', 'x', array( 'meta_input' => array( '_sn_en_counterpart' => get_page_by_path( 'maturity' )->ID ) ) );
ok( '' === sn_lang_address_refusal( 'madurez/ia', $ai ) && $pair === sn_lang_parent_page( 'madurez/ia', $ai ), 'it goes below that one, at whatever address you gave it' );
$page( 'los-sistemas/ia', 'x' );
ok( 'slug taken' === sn_lang_address_refusal( 'madurez/ia', $ai ), 'and that is where the address is looked at' );
$file( 'empeza-aca' );
ok( '' === sn_lang_address_refusal( 'notas/empeza-aca', $start ), 'one with that name at another address is not in the way' );
$own = $file( 'empeza-aca', $notas );
ok( 'slug taken' === sn_lang_address_refusal( 'notas/empeza-aca', $start ), 'one attached to the parent is' );
unset( $w['posts'][ $own ] ); snt_test_changed(); new_request();
wp_insert_post( array( 'post_type' => 'sn_note_es', 'post_status' => 'publish', 'post_name' => 'empeza-aca' ) );
ok( 'slug taken' === sn_lang_address_refusal( 'notas/empeza-aca', $start ), 'where a note in Spanish has it' );

echo "\nGroup: the seed publishes the coded Pages\n";
$w['posts'] = $w['meta'] = $w['opt'] = $w['redirects'] = array(); $w['pages'] = false; new_request();
$page( 'home', 'x' );
$stats = $page( 'stats', "<!-- wp:shortcode -->\n[sn_public_stats]\n<!-- /wp:shortcode -->", array( 'meta_input' => array( '_wp_page_template' => 'page-stats', '_sn_noindex' => '1' ) ) );
$page( 'maturity', '[sn_public_stats]', array( 'meta_input' => array( '_wp_page_template' => 'wide' ) ) );
$page( 'maturity/ai-maturity', '[sn_public_stats]' );
$page( 'maturity/roadmap', '[sn_public_stats]', array( 'post_status' => 'draft' ) );
$page( 'colophon', '<!-- wp:paragraph --><p>Words.</p><!-- /wp:paragraph -->' );
$page( 'verify', '<p>Never shown.</p>' );
$page( 'now', 'x' );
$seed = static function () { new_request(); sn_lang_seed_pages(); new_request(); };
$at   = static fn( $path ) => get_page_by_path( $path );
$seed();
ok( ! $at( 'estadisticas' ) && ! isset( $w['opt'][ SN_LANG_SEED_OPT ]['skipped']['estadisticas'] ), 'not with a theme that cannot show them, and nothing is written down' );
$w['pages'] = true; $seed();
$es = $at( 'estadisticas' );
ok( $es && 'publish' === $es->post_status && 'Estadísticas' === $es->post_title && $stats === sn_lang_en_counterpart( $es->ID ), '/estadisticas/ is published and paired' );
ok( str_contains( $es->post_content, '[sn_public_stats]' ) && $es->post_excerpt === sn_lang_pages()['stats']['description'] && get_post_meta( $es->ID, '_sn_meta_description', true ) === $es->post_excerpt, 'with the shortcode of the English body and its Spanish description' );
ok( '' === get_post_meta( $es->ID, '_wp_page_template', true ) && '1' === get_post_meta( $es->ID, '_sn_noindex', true ), 'the template named after the English slug is not copied; the search setting is' );
ok( 'wide' === get_post_meta( $at( 'madurez' )->ID, '_wp_page_template', true ), 'any other template is' );
ok( $at( 'madurez/ia' ) && $at( 'madurez' )->ID === (int) $at( 'madurez/ia' )->post_parent, 'the parent first, then its child, in one run' );
ok( $at( 'verificar' ) && '' === $at( 'verificar' )->post_content, '/verificar/ takes no body: the plugin draws it' );
ok( 'coded' === sn_lang_page_kind( $es->ID ) && 'coded' === sn_lang_page_kind( $stats ), 'and what it made is coded' );
$skip = $w['opt'][ SN_LANG_SEED_OPT ]['skipped'];
ok( ! $at( 'colofon' ) && 'the engine translates it' === $skip['colofon'], 'a coded Page with words of its own is left for the engine' );
ok( 'English page is not public' === $skip['madurez/hoja-de-ruta'] && 'no English page' === $skip['madurez/operaciones'], 'an English Page that is not public, or not there, is written down' );
ok( ! $at( 'ahora' ) && ! isset( $skip['ahora'] ), 'a translated Page is not the seed\'s' );
$n = count( $w['posts'] ); wp_trash_post( $at( 'madurez/ia' )->ID ); $seed();
ok( ! $at( 'madurez/ia' ) && $n === count( $w['posts'] ), 'once each: one the owner deleted is not made again' );

echo "\nGroup: a child whose parent is not there\n";
$drop = static function ( $path ) use ( &$w ) { unset( $w['opt'][ SN_LANG_SEED_OPT ]['created'][ $path ], $w['opt'][ SN_LANG_SEED_OPT ]['skipped'][ $path ] ); };
$drop( 'madurez/ia' ); $drop( 'madurez' );
wp_trash_post( $at( 'madurez' )->ID ); $w['redirects'] = array( '/madurez' ); $seed();
ok( 'redirect exists' === $w['opt'][ SN_LANG_SEED_OPT ]['skipped']['madurez'] && ! isset( $w['opt'][ SN_LANG_SEED_OPT ]['skipped']['madurez/ia'] ) && ! $at( 'madurez/ia' ), 'the parent is refused and written down; the child is not' );
$before = $w['opt']; $seed();
ok( $before === $w['opt'], 'while it waits an admin page writes nothing' );
$w['redirects'] = array(); $drop( 'madurez' ); $seed();
ok( $at( 'madurez/ia' ) && $at( 'madurez' )->ID === (int) $at( 'madurez/ia' )->post_parent, 'and it is made on the next one after its parent' );
$w['posts'] = array_filter( $w['posts'], static fn( $row ) => ! str_starts_with( $row['post_name'], 'madurez' ) && ! in_array( $row['post_name'], array( 'ia', 'estadisticas' ), true ) ); snt_test_changed();
foreach ( array( 'madurez/ia', 'madurez', 'estadisticas' ) as $path ) { $drop( $path ); }
$media = array( $file( 'estadisticas' ), $file( 'madurez' ) ); $seed(); $skip = $w['opt'][ SN_LANG_SEED_OPT ]['skipped'];
ok( 'slug taken' === ( $skip['estadisticas'] ?? '' ) && ! $at( 'estadisticas-2' ), 'a media file has the address of a coded Page: nothing is made at another one, and the reason is written down' );
ok( 'slug taken' === ( $skip['madurez'] ?? '' ) && ! isset( $skip['madurez/ia'] ) && ! array_filter( $w['posts'], static fn( $row ) => 'ia' === $row['post_name'] ), 'one has the address of a parent: its child waits, and is not put below the file' );
foreach ( $media as $id ) { unset( $w['posts'][ $id ] ); } snt_test_changed(); foreach ( array( 'madurez', 'estadisticas' ) as $path ) { $drop( $path ); } $seed();
ok( $at( 'estadisticas' ) && $at( 'madurez/ia' ), 'asked again without the files, they are made' );
$w['caps'][2] = array( 'edit_posts' ); $drop( 'estadisticas' ); wp_trash_post( $at( 'estadisticas' )->ID ); wp_set_current_user( 2 ); $seed();
ok( ! $at( 'estadisticas' ), 'nobody who may not publish Pages starts it' );
done();
