<?php
/**
 * Standalone test: a Page, from English to Spanish. The same engine as a
 * note's (inc/note-es-translate*.php), over the Pages of the map
 * (inc/bilingual-pages.php): what is sent, where it is stored, what it follows,
 * and what stays out of it.
 *
 * Run: php tests/page-es-translate.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
require __DIR__ . '/lib/pages-with-papers.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
add_shortcode( 'sn_stamp', '__return_empty_string' );

echo "Group: the first time\n";
wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'auto-draft' ) ); // "Add page", opened and left.
$w['pages'] = false;
$hub    = $page( 'provenance', $p( 'Where a song comes from.' ) . "\n\n<!-- wp:signal-noise/pillar-essays /-->\n\n" . $p( 'And who says so.' ), array( 'post_title' => 'Provenance', 'post_excerpt' => 'A page about origin.' ) );
$paper  = $page( 'provenance/over-detection', $p( 'Too many flags.' ), array( 'post_title' => 'The Trouble with Flags', 'meta_input' => array( '_sn_seo_title' => 'Flags: the trouble' ) ) );
$object = $page( 'provenance/objections', $p( 'Some say no.' ) );
$call   = $page( 'call', $p( 'Ring me.' ), array( 'meta_input' => array( '_sn_noindex' => '1', '_wp_page_template' => 'page-wide' ) ) );
$now    = $page( 'now', "<!-- wp:html -->\n<h1>Now</h1><p>Reading a book.</p>\n<!-- /wp:html -->" );
$music  = $page( 'music', $p( 'Songs.' ) ); $musica = $page( 'musica', $p( 'Canciones.' ), array( 'meta_input' => array( '_sn_en_counterpart' => $music ) ) );
$stats  = $page( 'stats', '[sn_stamp]' );
$first  = static function () { new_request(); do_action( 'admin_init' ); new_request(); };
$first();
ok( '' === $state( $hub ), 'with a theme that cannot show them no Page is queued' );
$w['pages'] = true; $first();
ok( array( 'queued', 'queued', 'queued', 'queued', 'queued' ) === array_map( $state, array( $hub, $paper, $object, $call, $now ) ), 'the first admin page with one that can puts each translated Page in the queue' );
ok( '' === $state( $music ) && '' === $state( $musica ) && ! isset( $w['cron'][ SN_NOTE_ES_HOOK ] ), 'a Page the owner wrote is not, and nothing runs: the queue was never started' );
sn_note_es_set_state( $now, '' ); $first();
ok( '' === $state( $now ), 'once: a row of the map that came later has no place yet' );

echo "\nGroup: what is made\n";
$note = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A note', 'post_name' => 'a-note', 'post_content' => $p( 'Tides.' ), 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
sn_note_es_start();
ok( 'queued' === $state( $now ), 'and Start takes it' );
$tick();
ok( sn_note_es_for( $note ) > 0 && 0 === sn_note_es_any( $hub ), 'a note goes before the Pages' );
$tick(); $es = get_post( sn_note_es_any( $hub ) );
ok( $es && 'page' === $es->post_type && 'publish' === $es->post_status && 'firma-de-origen' === $es->post_name && 'Firma de Origen' === $es->post_title, 'then the first of the map: published at its address, with its title' );
ok( 0 === (int) $es->post_parent, 'at the top: a draft that has no name yet is not its parent' );
ok( 'translated' === sn_lang_page_kind( $es->ID ) && $hub === sn_lang_en_counterpart( $es->ID ) && 'done' === $state( $hub ), 'paired, and of the kind the engine translates' );
ok( str_contains( $es->post_content, '<!-- wp:signal-noise/pillar-essays /-->' ) && str_contains( $es->post_content, 'songo comeso fromo' ) && str_contains( $es->post_excerpt, 'abouto origino' ), 'its words and its summary are in Spanish; the rail of papers is as it was' );
ok( ! str_contains( $asked(), '>Provenance<' ) && str_contains( $asked(), '>A page about origin.<' ), 'a title the map gives is not asked for' );
$all = static function () use ( $tick ) { for ( $i = 0; $i < 8; $i++ ) { $tick(); } };
$all();
$p2 = get_post( sn_note_es_any( $paper ) );
ok( 'The Trouble with Flags' === $p2->post_title && 'Flags: the trouble' === get_post_meta( $p2->ID, '_sn_seo_title', true ) && $es->ID === (int) $p2->post_parent && '/firma-de-origen/over-detection/' === parse_url( get_permalink( $p2->ID ), PHP_URL_PATH ), 'a paper keeps its English titles, below its parent' );
$c2 = sn_note_es_any( $call );
ok( '1' === get_post_meta( $c2, '_sn_noindex', true ) && 'page-wide' === get_post_meta( $c2, '_wp_page_template', true ), 'the search setting and the template go with it' );
ok( ! get_post_meta( $c2, '_sn_pillar', true ), 'and nothing else' );
$n = count( $w['asked'] ); $all(); $first(); $save( $hub );
ok( $n === count( $w['asked'] ) && 'done' === $state( $hub ), 'saved again without a change: no second job' );
$save( $hub, array( 'post_title' => 'Provenance, again' ) ); $tick();
ok( 'Firma de Origen' === get_post( $es->ID )->post_title, 'the map\'s title stays when the English one changes' );
$save( $paper, array( 'post_title' => 'The Trouble with Marks' ) ); $all();
ok( 'The Trouble with Marks' === get_post( $p2->ID )->post_title, 'a kept title follows the English one' );
$save( $music, array( 'post_content' => $p( 'More songs.' ) ) );
ok( '' === $state( $music ) && 'Canciones.' === trim( wp_strip_all_tags( get_post( $musica )->post_content ) ), 'a Page the owner wrote is never queued nor written over' );
$save( $es->ID );
ok( '' === $state( $es->ID ), 'saving the Spanish one queues nothing' );

echo "\nGroup: the search fields of /provenance/\n";
$w['set']['seo_copy.provenance_title'] = 'Provenance for songs'; $w['set']['seo_copy.provenance_description'] = 'Who made it, and when.';
do_action( 'update_option_sn_settings', array( 'seo_copy' => array() ), array( 'seo_copy' => array( 'provenance_title' => 'Provenance for songs' ) ) );
ok( 'queued' === $state( $hub ), 'they are settings: a change of one queues it' );
$tick();
ok( str_contains( (string) get_post_meta( $es->ID, '_sn_seo_title', true ), 'foro songso' ) && str_contains( (string) get_post_meta( $es->ID, '_sn_meta_description', true ), 'mado' ) === false && '' !== get_post_meta( $es->ID, '_sn_meta_description', true ), 'and the Spanish Page has them in Spanish' );
do_action( 'update_option_sn_settings', array( 'x' => 1 ), array( 'x' => 2 ) );
ok( 'done' === $state( $hub ), 'another setting does not' );

echo "\nGroup: an address that is taken, a parent that is not there\n";
$ids = static function () use ( &$w ) { return array_keys( $w['posts'] ); };
$priv = $page( 'privacy-policy', $p( 'We keep little.' ) ); $w['redirects'] = array( '/privacidad' ); $n = count( $w['asked'] ); $tick();
ok( 'failed' === $state( $priv ) && str_contains( sn_note_es_state( $priv )['reason'], 'redirect exists' ) && $n === count( $w['asked'] ), 'a redirect: failed with the reason, and nothing was sent' );
$w['redirects'] = array(); sn_note_es_act( $priv ); $tick();
ok( 'done' === $state( $priv ) && get_page_by_path( 'privacidad' ), 'Translate again tries once more' );
$page( 'accesibilidad', 'x' ); $a11y = $page( 'accessibility', $p( 'For everyone.' ) ); $tick();
ok( 'failed' === $state( $a11y ) && str_contains( sn_note_es_state( $a11y )['reason'], 'slug taken' ), 'a Page of another kind there: the same' );
$file = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_name' => 'hecho-sobre-el-core' ) ); $n = count( $w['asked'] ); $core = $page( 'built-on-core', $p( 'Core first.' ) ); $tick();
ok( 'failed' === $state( $core ) && str_contains( sn_note_es_state( $core )['reason'], 'slug taken' ) && $n === count( $w['asked'] ) && ! get_page_by_path( 'hecho-sobre-el-core-2' ), 'a media file there: the same, nothing is sent and nothing is made at another address' );
unset( $w['posts'][ $file ] ); snt_test_changed(); sn_note_es_act( $core ); $tick();
ok( 'done' === $state( $core ) && get_page_by_path( 'hecho-sobre-el-core' ), 'and it is made once the file is gone' );
wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_name' => 'sobre-mi' ) );
$uses = $page( 'about/uses', $p( 'A desk.' ) ); $flow = $page( 'workflow', $p( 'First, read.' ) ); $tick();
ok( 'queued' === $state( $uses ) && str_contains( sn_note_es_state( $uses )['reason'], 'no parent page' ) && 'done' === $state( $flow ) && '' === sn_note_es_queue()['reason'], 'no parent page: it waits with the reason, and the next one is taken in the same pass' );
$sobre = $page( 'sobre-mi', 'x', array( 'meta_input' => array( '_sn_en_counterpart' => get_page_by_path( 'about' )->ID ) ) ); $tick();
ok( 'done' === $state( $uses ) && $sobre === (int) get_post( sn_note_es_any( $uses ) )->post_parent, 'and it is made once its parent is' );

echo "\nGroup: English leaves the site\n";
$gone = static fn( $id ) => get_post_status( $id );
$save( $call, array( 'post_password' => 'x' ) ); $locked = $gone( $c2 ); $save( $call, array( 'post_password' => '' ) );
ok( 'draft' === $locked && 'publish' === $gone( $c2 ), 'with a password its Spanish one goes to draft, and it is back without one' );
$save( $call, array( 'post_status' => 'draft' ) ); $draft = $gone( $c2 ); $save( $call, array( 'post_status' => 'publish' ) );
ok( 'draft' === $draft && 'publish' === $gone( $c2 ), 'unpublished and back' );
wp_trash_post( $call ); $trash = $gone( $c2 ); wp_untrash_post( $call ); $back = $gone( $c2 ); $save( $call, array( 'post_status' => 'publish' ) );
ok( 'trash' === $trash && 'draft' === $back && 'publish' === $gone( $c2 ), 'the Trash and back' );
$save( $music, array( 'post_status' => 'draft' ) ); $mine = $gone( $musica ); wp_trash_post( $music );
ok( 'publish' === $mine && 'publish' === $gone( $musica ), 'a Page the owner wrote never moves with its English one' );
$e2 = sn_note_es_any( $stats );
ok( $e2 && 'coded' === sn_lang_page_kind( $stats ) && '' === $state( $stats ), 'a coded Page has its Spanish one from the seed, and is not queued' );
$save( $stats, array( 'post_status' => 'private' ) ); $off = $gone( $e2 ); $save( $stats, array( 'post_status' => 'publish' ) );
ok( 'draft' === $off && 'publish' === $gone( $e2 ), 'and leaves and comes back with its English one' );
wp_trash_post( $stats ); $off = $gone( $e2 ); wp_untrash_post( $stats ); $save( $stats, array( 'post_status' => 'publish' ) );
ok( 'trash' === $off && 'publish' === $gone( $e2 ), 'the Trash too' );
update_post_meta( $stats, '_sn_noindex', '1' ); $on = get_post_meta( $e2, '_sn_noindex', true ); delete_post_meta( $stats, '_sn_noindex' );
ok( '1' === $on && '' === get_post_meta( $e2, '_sn_noindex', true ), 'made unlisted later, it takes its Spanish one with it, both ways' );
update_post_meta( $music, '_sn_noindex', '1' ); ok( '' === get_post_meta( $musica, '_sn_noindex', true ), 'not one the owner wrote' );
$w['pages'] = false; $save( $flow, array( 'post_status' => 'draft' ) );
ok( 'draft' === $gone( sn_note_es_any( $flow ) ), 'with a theme that cannot show them it still leaves the site' );
$w['pages'] = true; $save( $flow, array( 'post_status' => 'publish' ) );
do_action( 'before_delete_post', $flow, get_post( $flow ) );
ok( 'draft' === $gone( sn_note_es_any( $flow ) ), 'deleted without the Trash: its Spanish one is not left alone on the site' );

echo "\nGroup: edited by hand\n";
$mine = sn_note_es_any( $now );
$save( $mine, array( 'post_title' => 'Lo de ahora' ) ); $save( $now, array( 'post_content' => get_post( $now )->post_content . $p( 'Reading two books.' ) ) );
ok( '1' === get_post_meta( $mine, '_sn_es_stale', true ) && 'queued' === $state( $now ), 'its English changed: it is marked as out of date, and queued' );
$tick();
ok( 'Lo de ahora' === get_post( $mine )->post_title && str_contains( get_post( $mine )->post_content, 'twoo bookso' ) && '' === get_post_meta( $mine, '_sn_es_stale', true ) && 'done' === $state( $now ) && sn_note_es_hand_edited( $mine ), 'the new paragraph comes in Spanish and the title a person gave it stays: it is in line, and still edited by hand' );
sn_note_es_queue_note( $paper ); $w['pages'] = false; $save( $hub, array( 'post_content' => $p( 'Another text.' ) ) ); $n = count( $w['asked'] ); $tick();
ok( $n === count( $w['asked'] ) && 'done' === $state( $hub ) && 'queued' === $state( $paper ) && '' === sn_note_es_queue()['reason'], 'back to a theme that cannot show them: the queue leaves the Pages alone' );
done();
