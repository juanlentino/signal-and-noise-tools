<?php
/**
 * Standalone test: the one line about the Spanish Page that a form of
 * S&N > Content shows (sn_note_es_page_line()), from each state to the next.
 *
 * Run: php tests/page-es-line.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
require __DIR__ . '/lib/pages-with-papers.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$now  = $page( 'now', $p( 'Reading a book.' ), array( 'post_title' => 'Now' ) );
$line = static fn( $id = 0 ) => array_values( sn_note_es_page_line( $id ? $id : $now ) );
$says = static fn( $words ) => ok( $words === array_slice( $line(), 0, 2 ), $words[0] . ': ' . $words[1] );

echo "Group: from nothing to done\n";
$w['pages'] = false;
ok( array( 'off', 'The installed theme cannot show this page in Spanish yet.', '' ) === $line(), 'a theme that cannot show it says so' );
$w['pages'] = true;
ok( array( 'none', 'This page has no Spanish version yet.', '' ) === $line(), 'nothing was made' );
sn_note_es_queue_note( $now );
$says( array( 'working', 'The Spanish page is being translated. It waits until you press Start in Notes in Spanish.' ) );
sn_note_es_start();
$says( array( 'working', 'The Spanish page is being translated.' ) );
sn_note_es_stop();
$says( array( 'working', 'The Spanish page is being translated. The queue is stopped, so it waits until you start it.' ) );
sn_note_es_start();
sn_note_es_hold( new WP_Error( 'snt_ai_over_budget', 'The monthly limit is reached.' ) );
$says( array( 'working', 'The Spanish page is being translated. On hold: The monthly limit is reached.' ) );
sn_note_es_start(); $tick();
ok( array( 'done', 'The Spanish page is up to date.', get_permalink( sn_note_es_any( $now ) ) ) === $line() && '/ahora/' === parse_url( $line()[2], PHP_URL_PATH ), 'published: with its address' );

echo "\nGroup: after it was made\n";
$es = sn_note_es_any( $now );
$save( $es, array( 'post_content' => $p( 'Mi texto.' ) ) );
$says( array( 'done', 'The Spanish page is up to date.' ) );
$save( $now, array( 'post_content' => $p( 'Reading two books.' ) ) );
$says( array( 'working', 'The Spanish page was edited by hand, and the texts that changed are being checked.' ) );
sn_note_es_stop();
$says( array( 'working', 'The Spanish page was edited by hand, and the texts that changed are being checked. The queue is stopped, so it waits until you start it.' ) );
sn_note_es_start();
$tick();
$says( array( 'done', 'The Spanish page is up to date.' ) );
ok( sn_note_es_hand_edited( $es ) && $p( 'Mi texto.' ) === get_post( $es )->post_content, 'checked: it is in line with the edit as it was, and still counts as edited by hand' );
update_post_meta( $es, '_sn_es_stale', '1' ); // Marked, and not in the queue: one from before the update, until the first admin page.
$says( array( 'edited', 'The Spanish page was edited by hand and is out of date.' ) );
ok( '' !== $line()[2], 'it is still published, so its address is there' );
$save( $es, array( 'post_status' => 'draft' ) );
ok( '' === $line()[2], 'a draft has none' );

echo "\nGroup: a Page that cannot be made, and others\n";
$page( 'accesibilidad', $p( 'Otra.' ) );
$access = $page( 'accessibility', $p( 'Big letters.' ) );
sn_note_es_start(); $tick();
ok( array( 'failed', 'The Spanish page was not updated: slug taken: /accesibilidad/', '' ) === $line( $access ), 'failed, with the reason' );
$object = $page( 'provenance/objections', $p( 'Some say no.' ) );
$save( get_post( $object )->post_parent, array( 'post_status' => 'draft' ) );
sn_note_es_queue_note( $object ); $tick();
ok( array( 'working', 'The Spanish page is being translated. It waits: no parent page: /firma-de-origen/', '' ) === $line( $object ), 'one that waits for its parent says so' );
ok( 'none' === $line( $es )[0] && 'none' === $line( 99999 )[0], 'a Spanish Page, or none at all, has no line of its own' );

done();
