<?php
/**
 * Standalone test: the Pages that a form writes (/now/, /about/uses/,
 * /workflow/), in Spanish, and what no Page or note may send or keep: a row of
 * the Workflow form that is not on its page, a block hidden in the editor, one
 * whose dates are closed.
 *
 * Every word that left the site and every stored row are searched, not the
 * Spanish text alone.
 *
 * Run: php tests/page-es-hidden.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
$GLOBALS['purged'] = array();
function sn_cf_is_configured() { return true; }
function sn_cf_note_tags_supported() { return false; }
function sn_cf_purge_post_copies( $id, $post ) {}
function sn_cf_purge_urls( $urls ) { array_push( $GLOBALS['purged'], ...$urls ); return true; }
function get_post_time() { return 0; }
function sn_schedule_get( $row ) { return array( 'target_ref' => (string) $row ); } // The row of a block names its post.
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
require __DIR__ . '/lib/pages-with-papers.php';
foreach ( array( 'content-surfaces', 'sn-apply/plan-changes', 'now-page', 'uses-page', 'page-sync-engine', 'workflow-page', 'workflow-page-render' ) as $f ) { require_once __DIR__ . "/../inc/$f.php"; }
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
$body   = static fn( $id ) => (string) ( get_post( $id )->post_content ?? '' );
$hide   = static fn( $html ) => str_replace( '<!-- wp:paragraph -->', '<!-- wp:paragraph {"metadata":{"blockVisibility":false}} -->', $html );
$window = static fn( $attrs, $html ) => '<!-- wp:signal-noise/scheduled ' . $attrs . " -->\n" . $html . "\n<!-- /wp:signal-noise/scheduled -->";
$live   = static fn( $id ) => 'publish' === get_post_status( sn_note_es_any( $id ) );
$all    = static function () use ( $tick ) { for ( $i = 0; $i < 6; $i++ ) { $tick(); } };
sn_note_es_start(); $GLOBALS['w']['opt'][ SN_NOTE_ES_QUEUE ] = array( 'state' => 'on', 'user' => 1 ); new_request();

echo "Group: the forms\n";
$about = $page( 'about', 'x' ); $page( 'sobre-mi', 'x', array( 'meta_input' => array( '_sn_en_counterpart' => $about ) ) );
sn_now_page_save( "## Reading\n- A long book\n- A short one" ); sn_now_sync_page();
sn_uses_page_save( "## Desk\n- Table | A wide table" ); sn_uses_sync_page();
$row  = static fn( $title, $line, $show ) => array( 'title' => $title, 'line' => $line, 'show' => $show ? '1' : '' );
$typed = $row( '', 'A sign &amp; its name.', true );
$form = static function ( array $map, array $proof = array() ) {
	sn_workflow_page_save( sn_workflow_normalize( array( 'title' => 'Workflow', 'dek' => 'How the work goes.', 'map_heading' => 'The map', 'map' => $map, 'proof_heading' => 'Proof', 'proof' => $proof, 'sample' => array( 'title' => 'One brief', 'body' => 'Keep the "zinc words" & mark them.' ) ), false ) );
	sn_workflow_sync_page();
};
$form( array( $row( 'Planning', 'I write it down.', true ), $row( 'Zebra ledger', 'Nobody sees the zebra.', false ), $row( 'Tests & "proof"', 'Red, then green & kept.', true ), $typed ), array( $row( 'A quiet zebra repository', 'With zebra notes.', false ) + array( 'url' => 'https://example.test/x' ) ) );
$now = get_page_by_path( 'now' )->ID; $uses = get_page_by_path( 'about/uses' )->ID; $flow = get_page_by_path( 'workflow' )->ID;
$all();
ok( 'ahora' === get_page_uri( sn_note_es_any( $now ) ) && str_contains( $body( sn_note_es_any( $now ) ), 'longo booko' ), 'saving the form of /now/ makes /ahora/' );
ok( 'sobre-mi/lo-que-uso' === get_page_uri( sn_note_es_any( $uses ) ) && str_contains( $body( sn_note_es_any( $uses ) ), 'wideo tableo' ), 'and that of /about/uses/ makes /sobre-mi/lo-que-uso/' );
$es = sn_note_es_any( $flow );
ok( 'como-trabajo-con-ia' === get_page_uri( $es ) && str_contains( $body( $es ), 'Planningo' ) && $live( $flow ), 'and that of /workflow/ makes /como-trabajo-con-ia/' );
$n = count( $w['asked'] ); sn_now_sync_page(); $all();
ok( $n === count( $w['asked'] ), 'the same form saved again: no second job' );
ok( str_contains( $body( $es ), '<code lang="en">Keep the &quot;zinc words&quot; &amp; mark them.</code></pre>' ) && ! str_contains( $asked(), 'zinc' ), 'the sample stays as it is, says it is in English, and is not sent' );
$rows = $w['opt']['sn_workflow_page']; unset( $w['opt']['sn_workflow_page'] );
ok( ! preg_match( '/zebra/i', $asked() . $kept( array() ) ), 'a row that is not on the page is in no request and in no other stored row' );
$w['opt']['sn_workflow_page'] = $rows; new_request();

echo "\nGroup: hidden after it was translated, with the queue stopped\n";
sn_note_es_stop();
$form( array( $row( 'Planning', 'I write it down.', true ), $row( 'Tests & "proof"', 'Red, then green & kept.', false ), $typed ) );
ok( ! $live( $flow ) && sn_note_es_withheld( $flow ), 'a row with & and quotes: its Spanish Page is off the site in the same request' );
$form( array( $row( 'Planning', 'I write it down.', true ), $row( 'Tests & "proof"', 'Red, then green & kept.', true ), $typed ) );
ok( $live( $flow ), 'and back when the row is' );
$form( array( $row( 'Planning', 'I write it down.', true ), $row( 'Tests & "proof"', 'Red, then green & kept.', true ), array( 'show' => '' ) + $typed ) );
ok( ! $live( $flow ), 'one that was typed with an entity: the same' );
$form( array( $row( 'Planning', 'I write it down.', true ), $row( 'Tests & "proof"', 'Red, then green & kept.', true ), $typed ) );
$form( array( $row( 'Planning, again', 'I write it down.', true ), $row( 'Tests & "proof"', 'Red, then green & kept.', true ), $typed ) );
ok( $live( $flow ), 'a row that was only changed: it stays, out of date' );
$put  = static fn( $slug, $html, $type = 'page' ) => 'page' === $type ? $page( $slug, $html ) : wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => $slug, 'post_name' => $slug, 'post_content' => $html, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
$make = static function ( $slug, $html, $type = 'page' ) use ( $put, $tick ) {
	sn_note_es_start(); $en = $put( $slug, $html, $type );
	sn_note_es_queue_note( $en ); for ( $i = 0; $i < 4; $i++ ) { $tick(); } sn_note_es_stop();
	return $en;
};
foreach ( array( 'privacy-policy' => 'page', 'a-note' => 'post' ) as $slug => $type ) {
	$en = $make( $slug, $p( 'One.' ) . $p( 'Two & "three".' ), $type ); $was = $live( $en );
	$save( $en, array( 'post_content' => $p( 'One.' ) . $hide( $p( 'Two & "three".' ) ) ) );
	ok( $was && ! $live( $en ), "$type, a block: off the site at once" );
	wp_update_post( array( 'ID' => sn_note_es_any( $en ), 'post_status' => 'publish' ) ); $save( $en, array( 'post_title' => "$slug again" ) );
	ok( $live( $en ), "$type: a person who publishes it again has decided, and the next English save leaves it" );
}
$code = "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>a &amp; b</code></pre>\n<!-- /wp:code -->"; $photo = "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.test/a.png\" alt=\"\"/></figure>\n<!-- /wp:image -->";
foreach ( array( 'code' => $code, 'image' => $photo ) as $name => $html ) {
	$en = $make( "with-$name", $p( 'One.' ) . $html, 'post' ); $was = $live( $en );
	$save( $en, array( 'post_content' => $p( 'One.' ) . str_replace( "wp:$name -->\n<", "wp:$name {\"metadata\":{\"blockVisibility\":false}} -->\n<", $html ) ) );
	ok( $was && ! $live( $en ), "a block with no text to translate, $name: the same" );
}
$en = $make( 'accessibility', $p( 'One.' ) . $p( 'Two.' ) ); $save( sn_note_es_any( $en ), array( 'post_title' => 'A mano' ) );
$save( $en, array( 'post_content' => $p( 'One.' ) . $hide( $p( 'Two.' ) ) ) );
ok( ! $live( $en ) && 'A mano' === get_post( sn_note_es_any( $en ) )->post_title, 'one edited by hand too, with its text as it was' );
delete_post_meta( sn_note_es_any( $en ), SN_NOTE_ES_SOURCE_TEXTS );
ok( ! sn_note_es_withheld( $en ), 'one stored before its texts were remembered: nothing is known, so nothing is hidden' );

echo "\nGroup: hidden and reworded, with the queue stopped\n";
$plan = $row( 'Planning', 'I write it down.', true ); $red = $row( 'Red first', 'Then it is green.', true ); $off = $row( 'Zebra ledger', 'Nobody sees the zebra.', false );
sn_note_es_start(); $form( array( $plan, $red, $off ) ); $all(); sn_note_es_stop(); $was = $live( $flow );
$form( array( $row( 'Planning', 'I write it all down.', true ), $red, $off ) );
ok( $was && $live( $flow ), 'a row reworded beside one that was hidden before: it stays, out of date' );
$form( array( $plan, $row( 'Crimson start', 'Later it passes.', false ), $off ) );
ok( ! $live( $flow ) && sn_note_es_withheld( $flow ), 'a row with its title and its line both reworded, switched off in the same save: off the site at once' );
$form( array( $plan, $red, $off ) );
ok( $live( $flow ), 'and back when the row is' );
$save( sn_note_es_any( $flow ), array( 'post_title' => 'A mano' ) ); $form( array( $plan, $row( 'Crimson start', 'Later it passes.', false ), $off ) );
ok( ! $live( $flow ) && 'A mano' === get_post( sn_note_es_any( $flow ) )->post_title, 'the same with a Spanish Page edited by hand, with its text as it was' );
$page( 'notas', '', array( 'meta_input' => array( '_sn_en_counterpart' => $page( 'notes' ) ) ) );
foreach ( array( 'notes/start-here' => 'page', 'b-note' => 'post' ) as $slug => $type ) {
	$en = $make( $slug, $p( 'One.' ) . $p( 'The price is ten.' ), $type ); $was = $live( $en );
	$save( $en, array( 'post_content' => $p( 'One.' ) . $hide( $p( 'The price is nine.' ) ) ) );
	ok( $was && ! $live( $en ), "$type, a paragraph with one word changed, hidden in the same save: off the site at once" );
	$save( $en, array( 'post_content' => $p( 'One.' ) . $p( 'The price is ten.' ) ) ); $back = $live( $en );
	$save( $en, array( 'post_content' => $p( 'One.' ) . $p( 'The price is nine.' ) ) ); $was = $back && $live( $en );
	$save( $en, array( 'post_content' => $p( 'One.' ) . $hide( $p( 'The price is nine.' ) ) ) );
	ok( $was && ! $live( $en ), "$type, changed in one save and hidden in a later one: the same" );
}

echo "\nGroup: the English one changes while the answer is on its way\n";
$during = static function ( $slug, $before, $after ) use ( $put, $all, $tick, $save, &$w ) {
	sn_note_es_start(); $all(); $all(); $en = $put( $slug, $before, 'post' ); $once = true;
	$w['answer'] = static function ( $content ) use ( &$once, $en, $after, $save ) { if ( $once ) { $once = false; another_request( static fn() => $save( $en, array( 'post_content' => $after ) ) ); } return snt_test_spanish( $content ); };
	$tick(); sn_note_es_stop(); $w['answer'] = 'snt_test_spanish';
	return $en;
};
$en = $during( 'c-note', $p( 'One.' ) . $p( 'The price is ten.' ), $p( 'One.' ) . $hide( $p( 'The price is nine.' ) ) );
ok( 0 === sn_note_es_any( $en ) && 'queued' === $state( $en ), 'reworded and hidden: nothing is stored, and it goes again' );
$en = $during( 'd-note', $p( 'One.' ) . $p( 'Two.' ) . $hide( $p( 'Old.' ) ), $p( 'One.' ) . $p( 'Two, changed.' ) . $hide( $p( 'Old.' ) ) );
ok( $live( $en ) && 'queued' === $state( $en ), 'only reworded, on one that hid something before: it is stored, and goes again' );

echo "\nGroup: what is sent is what the page shows\n";
$w['now'] = strtotime( '2026-06-01 12:00:00 UTC' );
$en = $make( 'call', $p( 'Ring me.' ) . $hide( $p( 'The hidden walrus.' ) ) . $window( '{"from":"2026-07-01 00:00:00"}', $p( 'The later walrus.' ) ) . $window( '{"until":"2026-08-01 00:00:00"}', $p( 'Only in summer.' ) ) );
$es = sn_note_es_any( $en );
ok( str_contains( $body( $es ), 'summero' ) && str_contains( $body( $es ), '{"until":"2026-08-01 00:00:00"}' ), 'an open window keeps its dates in Spanish' );
ok( ! preg_match( '/walrus/i', $asked() . $kept( array( $en ) ) ), 'a hidden block and a closed window: in no request and in no stored row but the English Page' );
$w['now'] = strtotime( '2026-08-02 12:00:00 UTC' ); $w['opt'][ SN_NOTE_ES_QUEUE ]['state'] = 'on'; new_request(); $GLOBALS['purged'] = array();
ok( ! str_contains( sn_scheduled_visible_content( $body( $es ) ), 'summero' ), 'and closes there on the same day' );
sn_note_es_stop(); $save( $en, array( 'post_content' => str_replace( 'Ring me.', 'Ring me soon.', $body( $en ) ) ) );
ok( $live( $en ), 'closed on both sides and another text reworded: it stays, out of date' );
sn_note_es_start(); $save( $en, array( 'post_content' => str_replace( 'Ring me soon.', 'Ring me.', $body( $en ) ) ) );
do_action( 'sn_schedule_fire', $en );
ok( $live( $en ) && 'queued' === $state( $en ) && in_array( get_permalink( $es ), $GLOBALS['purged'], true ), 'a window that turns asks for the Page again and clears its Spanish address' );
$tick(); $tick(); // The one edited by hand goes first now.
ok( str_contains( $body( $es ), 'latero walruso' ) && ! str_contains( $body( $es ), 'summero' ), 'what opened comes, what closed goes' );

echo "\nGroup: a window that turns while the answer is on its way\n";
$w['now'] = strtotime( '2026-08-02 12:00:00 UTC' ); $first = true;
$w['answer'] = static function ( $content ) use ( &$w, &$first ) { if ( $first ) { $w['now'] = strtotime( '2026-09-02 12:00:00 UTC' ); $first = false; } return snt_test_spanish( $content ); };
$en = $page( 'built-on-core', $p( 'Core.' ) . $window( '{"until":"2026-09-01 00:00:00"}', $p( 'A short season.' ) ) ); $tick();
$s = sn_note_es_state( $en );
ok( 0 === sn_note_es_any( $en ) && 'queued' === $s['state'] && 0 === $s['tries'] && 0 === sn_note_es_queue()['fails'], 'nothing is stored and it goes again: not a failure, no hold' );
$tick();
ok( $live( $en ) && ! str_contains( $body( sn_note_es_any( $en ) ), 'seasono' ), 'the next pass sends what is shown by then' );

echo "\nGroup: blocks that draw themselves\n";
add_shortcode( 'sn_stamp', '__return_empty_string' ); $w['answer'] = 'snt_test_spanish';
$en = $make( 'provenance', $p( 'One.' ) . "<!-- wp:shortcode -->\n[sn_stamp]\n<!-- /wp:shortcode -->\n\n[sn_stamp]\n\n<!-- wp:signal-noise/pillar-essays /-->" );
ok( $live( $en ) && 2 === substr_count( $body( sn_note_es_any( $en ) ), '[sn_stamp]' ) && str_contains( $body( sn_note_es_any( $en ) ), 'pillar-essays /-->' ), 'the rail of papers and a shortcode with no words go as they are' );
foreach ( array( 'over-detection', 'as-substrate' ) as $paper ) {
	$html = (string) file_get_contents( __DIR__ . "/fixtures/pages/$paper.html" );
	$one  = sn_note_es_values( $html );
	ok( str_contains( $html, '<!-- wp:post-date' ) && is_array( $one ) && count( $one ) > 5, "a paper is read, with the date in its byline: $paper" );
}
foreach ( array( 'another block of the theme' => '<!-- wp:signal-noise/tides /-->', 'a shortcode around words' => "<!-- wp:shortcode -->\n[sn_stamp]Some words[/sn_stamp]\n<!-- /wp:shortcode -->", 'a phrase in a shortcode' => "<!-- wp:shortcode -->\n[sn_stamp title=\"Some words\"]\n<!-- /wp:shortcode -->", 'one the site does not have' => "<!-- wp:shortcode -->\n[nope]\n<!-- /wp:shortcode -->" ) as $label => $html ) {
	$one = sn_note_es_values( $p( 'One.' ) . $html );
	ok( is_wp_error( $one ) && 'sn_note_es_unreadable' === $one->get_error_code(), "refused by name: $label" );
}

echo "\nGroup: a note translated before the marks were kept\n";
$made = static function ( $slug ) use ( $p, $all, $put ) {
	sn_note_es_start(); $en = $put( $slug, $p( 'One.' ) . $p( 'The price is ten.' ), 'post' ); $all();
	delete_post_meta( sn_note_es_any( $en ), SN_NOTE_ES_SOURCE_TEXTS ); delete_post_meta( sn_note_es_any( $en ), SN_NOTE_ES_HIDDEN_TEXTS );
	return $en;
};
$same = $made( 'before-one' ); $moved = $made( 'before-two' );
$es   = sn_note_es_any( $moved ); update_post_meta( $es, SN_NOTE_ES_SOURCE_HASH, 'another' );
ok( $live( $same ) && $live( $moved ), 'both are out' );
$seen = (array) get_option( SN_LANG_SEED_OPT, array() ); unset( $seen['queued'] ); update_option( SN_LANG_SEED_OPT, $seen );
new_request(); sn_note_es_queue_pages(); new_request();
ok( array( sn_note_es_mark( 'One.' ), sn_note_es_mark( 'The price is ten.' ) ) === get_post_meta( sn_note_es_any( $same ), SN_NOTE_ES_SOURCE_TEXTS, true ) && '' === get_post_meta( $es, SN_NOTE_ES_SOURCE_TEXTS, true ), 'it gets them on the first admin page, when English is still what it was made from' );
sn_note_es_stop(); $save( $same, array( 'post_content' => $p( 'One.' ) . $hide( $p( 'The price is ten.' ) ) ) );
ok( ! $live( $same ) && 'draft' === get_post_status( sn_note_es_any( $same ) ), 'so a paragraph that is hidden later takes it off the site too' );
done();
