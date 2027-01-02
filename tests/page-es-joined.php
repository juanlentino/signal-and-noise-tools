<?php
/**
 * Standalone test: a form of S&N > Content and its Spanish Page from end to
 * end, and the pages that code prints beside it. The three parts run for real
 * and call each other: the forms and their two abilities
 * (inc/abilities-content-forms*.php, inc/admin-post-actions/), the queue that
 * translates a Page (inc/note-es*.php, inc/bilingual*.php) and the sentences
 * that code prints (inc/spanish-text*.php, languages/es/).
 *
 * Played here: WordPress's tables, the AI plugin's ability, the two readings
 * and the sending to the edge cache.
 *
 * Run: php tests/page-es-joined.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
function sn_cf_is_configured() { return true; }
function sn_cf_note_tags_supported() { return false; }
function sn_cf_purge_post_copies( $id, $post ) {}
function sn_seo_record_render_change() { $GLOBALS['dated'] = true; }
function sn_cf_purge_urls( $urls ) { array_push( $GLOBALS['cleared'], ...$urls ); return true; }
function get_terms( $a ) { return array_map( static fn( $text ) => (object) array( 'description' => $text ), $GLOBALS['tags'] ); }
function is_404() { return false; }
function is_singular( $types = '' ) { return in_array( get_post_type( $GLOBALS['viewed'] ), (array) $types, true ); }
function get_queried_object_id() { return $GLOBALS['viewed']; }
function is_admin() { return false; }
function is_feed() { return false; }
function is_robots() { return false; }
function is_trackback() { return false; }
function load_textdomain( ...$a ) { return true; }
function unload_textdomain( ...$a ) { return true; }
function url_to_postid( $url ) { $url = apply_filters( 'url_to_postid', $url ); return (int) ( get_page_by_path( trim( (string) parse_url( $url, PHP_URL_PATH ), '/' ) )->ID ?? 0 ); }
function wp_nonce_field( ...$a ) {}
function sn_admin_post_url() { return admin_url( 'admin-post.php' ); }
const SN_PROV_VERIFY_TEST = true; // Its route is not hooked.
$GLOBALS['cleared'] = $GLOBALS['tags'] = array();
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
foreach ( array( 'content-surfaces', 'sn-apply/plan-changes', 'generated-page-contract', 'now-page', 'uses-page', 'page-sync-engine', 'workflow-page', 'workflow-page-render', 'admin-forms/resume-page', 'admin-forms/workflow-page', 'admin-post-actions/content', 'admin-post-actions/workflow', 'admin-post-actions/note-es', 'abilities-content-forms', 'spanish-text', 'provenance-verify', 'public-stats-words' ) as $f ) { require_once SNT_PATH . "inc/$f.php"; }
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$words  = static fn( $id ) => trim( wp_strip_all_tags( get_post( $id )->post_content ) );
$row    = static fn( $title, $line, $show, $url = null ) => array( 'title' => $title, 'line' => $line, 'show' => $show ? '1' : '' ) + ( $url ? array( 'url' => $url ) : array() );
$status = static function ( $form ) { new_request(); return snt_content_form_status( array( 'form' => $form ) )['forms'][ $form ]; };
$line   = static function () { new_request(); ob_start(); sn_admin_render_workflow_section(); return html_entity_decode( ob_get_clean(), ENT_QUOTES, 'UTF-8' ); };
/** The owner saves the Workflow form, as admin-post hands it over. Two rows are not on the page. */
$save_form = static function ( $first, $shown = false ) use ( $row ) {
	new_request();
	return sn_handle_workflow_save( wp_slash( array( 'workflow' => array(
		'title' => 'Workflow', 'dek' => 'How the work goes.',
		'map_heading' => 'The map', 'map' => array( $row( 'Planning', $first, true ), $row( 'Zebra ledger', 'Nobody sees the zebra.', false ), $row( 'Walrus table', 'It is on the page now.', $shown ) ),
		'proof_heading' => 'Proof', 'proof' => array( $row( 'A zebra repository', 'With zebra notes.', false, 'https://example.test/zebra' ) ),
	) ) ) );
};
$apply = static function ( $form, $changes, $dry = false ) use ( $status ) { $print = $status( $form )['fingerprint']; return snt_content_form_apply( array( 'form' => $form, 'fingerprint' => $print, 'changes' => $changes, 'dry_run' => $dry ) ); };

echo "Group: a save of the form makes the Spanish Page\n";
ok( 0 === strpos( sn_handle_note_es_start( array() ), 'note_es_' ) && 'on' === sn_note_es_queue()['state'], 'Start was pressed' );
ok( 'workflow_saved' === $save_form( 'I write it down first.' ), 'the owner saves the form' );
$en = get_page_by_path( 'workflow' )->ID;
ok( 'queued' === $state( $en ) && 0 === sn_note_es_any( $en ) && array() === $w['asked'], 'its Spanish Page is in the queue, and nothing was asked yet' );
ok( 'working' === $status( 'workflow' )['spanish']['state'] && str_contains( $line(), 'The Spanish page is being translated.' ), 'the form and the ability say so' );
$tick();
$es = sn_note_es_any( $en );
ok( $es && 'publish' === get_post_status( $es ) && 'como-trabajo-con-ia' === get_page_uri( $es ) && str_contains( $words( $es ), 'I writeo ito downo firsto.' ), 'one pass later it is published at its address, with its text' );
$says = $status( 'workflow' );
ok( array( 'state' => 'done', 'text' => 'The Spanish page is up to date.', 'url' => 'https://example.test/como-trabajo-con-ia/' ) === $says['spanish'] && $says['page']['matches_form'] && str_contains( $line(), '>/como-trabajo-con-ia/</a>' ), 'both say that it is up to date, with its address' );

foreach ( array( 'unlisted' => '1', 'listed again' => '' ) as $how => $value ) {
	$GLOBALS['cleared'] = array(); $GLOBALS['dated'] = false; update_post_meta( $en, '_sn_noindex', $value ); new_request();
	ok( array( 'https://example.test/como-trabajo-con-ia/', 'https://example.test/workflow/' ) === $GLOBALS['cleared'] && $GLOBALS['dated'] && $value === get_post_meta( $es, '_sn_noindex', true ), "the English Page is $how by that row alone: the Spanish one follows, both are cleared once, and every page sends a new date" );
}

echo "\nGroup: a row that is not on the page\n";
$none = static function () use ( &$w, $asked, $kept, $status, $line, $es ) {
	$form = $w['opt']['sn_workflow_page'];
	unset( $w['opt']['sn_workflow_page'] );
	$out = $asked() . $kept( array() );
	$w['opt']['sn_workflow_page'] = $form;
	return ! preg_match( '/zebra/i', $out . serialize( $status( 'workflow' ) ) );
};
ok( str_contains( serialize( $w['opt']['sn_workflow_page'] ), 'Zebra ledger' ) && 1 === preg_match( '/Planning/', $asked() ), 'the form keeps it, and the shown one was sent' );
ok( $none(), 'it is in no request, in no other stored row and in no answer' );
ok( array( 'map' => 2, 'proof' => 1 ) === $says['hidden_rows'], 'the ability counts it and says nothing else' );

echo "\nGroup: an agent changes the form\n";
$n   = count( $w['asked'] );
$try = array( 'map' => array( array( 'title' => 'Planning', 'line' => 'I draw it first.' ) ) );
ok( array( 'map' ) === $apply( 'workflow', $try, true )['changed'] && 'done' === $state( $en ) && str_contains( $words( $en ), 'I write it' ), 'a dry run changes nothing' );
$did = $apply( 'workflow', $try );
ok( ! is_wp_error( $did ) && 'working' === $did['spanish']['state'] && 'queued' === $state( $en ) && 'publish' === get_post_status( $es ), 'a real one queues the Spanish Page, which stays out meanwhile' );
$tick();
ok( $es === sn_note_es_any( $en ) && str_contains( $words( $es ), 'I drawo ito firsto.' ) && sn_post_is_indexable( get_post( $es ) ) && $n < count( $w['asked'] ), 'the same Page has the new text, and search engines may list it as before' );
ok( str_contains( serialize( $w['opt']['sn_workflow_page'] ), 'Zebra ledger' ) && $none(), 'the hidden rows are kept, and still in nothing that is sent' );

echo "\nGroup: a row that goes on the page and off it\n";
$save_form( 'I draw it first.', true ); $tick();
ok( str_contains( $words( $es ), 'Walruso' ) && 'publish' === get_post_status( $es ), 'on: it is translated' );
$save_form( 'I draw it first.' );
ok( 'draft' === get_post_status( $es ) && '' === $status( 'workflow' )['spanish']['url'], 'off: the Spanish Page leaves the site in the same save, and the form gives no address' );
$tick();
ok( 'publish' === get_post_status( $es ) && ! str_contains( $words( $es ), 'Walrus' ), 'and it is back without the row' );

echo "\nGroup: edited by hand\n";
$mine = str_replace( 'I drawo ito firsto.', 'Primero lo dibujo.', get_post( $es )->post_content );
$save( $es, array( 'post_content' => $mine ) );
$n = count( $w['asked'] ); $c = count( $w['checked'] );
ok( 'workflow_saved' === $save_form( 'I say it aloud first.' ), 'the form is saved again' );
ok( 'working' === $status( 'workflow' )['spanish']['state'] && 'queued' === $state( $en ) && str_contains( $line(), 'the texts that changed are being checked.' ), 'the form says that it is in the queue, to be checked' );
$tick(); $tick();
ok( $mine === get_post( $es )->post_content && 'publish' === get_post_status( $es ) && $n === count( $w['asked'] ) && 1 === count( $w['checked'] ) - $c, 'checked once and it still says the same: the edit stays as it is and nothing is translated' );
ok( 'done' === $status( 'workflow' )['spanish']['state'] && str_contains( $line(), 'The Spanish page is up to date.' ) && sn_note_es_hand_edited( $es ), 'the form says that it is up to date, and it still counts as edited by hand' );
ok( $none(), 'and the hidden rows are nowhere' );

echo "\nGroup: the other two forms\n";
$about = $page( 'about', 'x' ); $page( 'sobre-mi', 'x', array( 'meta_input' => array( '_sn_en_counterpart' => $about ) ) );
foreach ( array( 'now' => array( 'ahora', array( 'A long book' ), 'A longo booko' ), 'uses' => array( 'sobre-mi/lo-que-uso', array( array( 'name' => 'Lamp', 'note' => 'A warm light' ) ), 'A warmo lighto' ) ) as $form => list( $path, $items, $has ) ) {
	$did = $apply( $form, array( 'groups' => array( array( 'label' => 'Desk', 'items' => $items ) ) ) );
	$tick(); $tick();
	$its = sn_note_es_any( $did['page']['id'] );
	ok( 'working' === $did['spanish']['state'] && $its && $path === get_page_uri( $its ) && str_contains( $words( $its ), $has ) && 'done' === $status( $form )['spanish']['state'], "$form: saved, queued and published at /$path/" );
}

echo "\nGroup: the sentences that code prints\n";
add_shortcode( 'sn_public_stats', '__return_empty_string' );
$stats = $page( 'stats', '[sn_public_stats]' ); $page( 'verify', '' ); new_request(); sn_lang_seed_pages(); new_request();
$had = array_key_first( ( include SNT_PATH . 'languages/es/roadmap.l10n.php' )['messages'] );
$GLOBALS['tags'] = array( 'What the tide tables leave out.', $had );
$n = count( $w['asked'] ); $tick(); $tick();
$draw = static function ( $id, $uri, $print ) { new_request(); $GLOBALS['viewed'] = $id; $_SERVER['REQUEST_URI'] = $uri; sn_es_load(); try { return $print(); } finally { sn_es_unload(); } };
$tag  = static fn() => sn_es_html( 'What the tide tables leave out.' );
ok( 'What the tide tables leave out.' === $draw( $stats, '/stats/', $tag ) && 'Whato theo tideo tableso leaveo outo.' === $draw( sn_note_es_any( $stats ), '/estadisticas/', $tag ), 'the description of a tag is translated by the same queue and said in Spanish on /estadisticas/ only' );
ok( $n + 1 === count( $w['asked'] ) && ! str_contains( $asked(), esc_html( $had ) ) && esc_html( sn_es_catalog()[ $had ] ) === $draw( sn_note_es_any( $stats ), '/estadisticas/', static fn() => sn_es_html( $had ) ), 'one that the files have is not asked for, and is said as they have it' );
$verify = get_page_by_path( 'verificar' );
foreach ( array( true, false ) as $ready ) { $w['pages'] = $ready; $_SERVER['REQUEST_URI'] = '/verificar/?note=x'; new_request(); ok( $verify && sn_prov_verify_is_request( '/verificar/?note=x' ) && ! sn_prov_verify_is_request( '/verificar/otra/' ) && 'es' === $draw( $verify->ID, '/verificar/', 'sn_lang_current' ), '/verificar/ is the verify page in Spanish, ' . ( $ready ? 'with this theme' : 'and with an older one' ) ); }
$w['pages'] = true;
$mark = static fn( $path ) => static fn() => sn_public_stats_link_lang( $path );
ok( array( '', ' lang="es"', ' hreflang="en" lang="en"', '' ) === array( $draw( $stats, '/stats/', $mark( '/now/' ) ), $draw( $stats, '/stats/', $mark( '/ahora/' ) ), $draw( sn_note_es_any( $stats ), '/estadisticas/', $mark( '/now/' ) ), $draw( sn_note_es_any( $stats ), '/estadisticas/', $mark( '/ahora/' ) ) ), 'Most read marks the title in the other language, on both pages' );
$GLOBALS['by_path'] = 0; new_request();
ok( ! sn_note_es_ids( 'queued' ) && ! sn_note_es_due() && 0 === $GLOBALS['by_path'], 'with nothing queued, asking whether there is work looks no Page up' );
done();
