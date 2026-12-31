<?php
/**
 * Tests: sentence_replace, link_reshape, unlink, one drift_replace, one
 * emdash_replace, one link_insert, block_migration, pattern_adoption, a batch
 * of edits, an excerpt and restore_revision leave a scheduled post scheduled.
 *
 * WordPress publishes a scheduled post on any write once its time is less than
 * a minute away or has passed. These edits then refuse the post and write
 * nothing. A post scheduled for later takes the edit and keeps its status and
 * its date. In revision mode the edit is stored as a revision, and the post
 * itself is not written. A published post whose date is still ahead becomes
 * scheduled on any write, and a text edit says so with a 500. An excerpt sent
 * with other fields is refused with all of them. A refused restore leaves no
 * rollback revision, and the staged fields stay staged. A live block write drops
 * its candidate from the cached scan. A refused one, or one stored as a
 * revision, keeps it.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-scheduled-text-edits.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
function sn_cf_refresh_record( $id ) { update_post_meta( $id, '_sn_head_touched', time() ); } // inc/cloudflare-purge-record.php, without an edge.
require __DIR__ . '/lib/sn-apply-door.php';
function wp_get_post_revision( &$id ) { $row = get_post( $id ); return $row && 'revision' === $row->post_type ? $row : null; }
/** As core: the revision's three fields go through wp_update_post(). */
function wp_restore_post_revision( $id ) { return wp_update_post( array( 'ID' => get_post( $id )->post_parent ) + array_intersect_key( get_post( $id, ARRAY_A ), array_flip( array( 'post_title', 'post_content', 'post_excerpt' ) ) ) ); }

$text = 'The first sentence is long enough to be found.';
$body = "<!-- wp:paragraph -->\n<p>$text Read <a href=\"https://site.example/a/\">the long page about it</a> next.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">A heading</h4>\n<!-- /wp:heading -->";
$hash = snt_corpus_content_hash( $body );
$mine = array( 'phrase' => $text, 'replacement' => 'My own words are long enough as well.' );
$word = array( 'phrase' => 'next', 'replacement' => 'after this', 'fingerprint' => snt_ai_drift_fingerprint( $body, 'next', strpos( $body, 'next' ) ) );
$link = array( 'anchor' => 'first sentence', 'context_snippet' => '', 'target_url' => 'https://site.example/n8/', 'target_post_id' => 8 );
$link_print = snt_ai_drift_fingerprint( $body, 'first sentence', strpos( $body, 'first sentence' ) );
$told = static fn( $i ) => snt_block_fp_fingerprint( parse_blocks( $body )[ $i ], 7, "0/$i" );
$head = array( 'migration_type' => 'heading-hierarchy-skip', 'replacement_markup' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">A heading</h2>\n<!-- /wp:heading -->" );
$pull = array( 'pattern_type' => 'pull-quote', 'replacement_markup' => "<!-- wp:pullquote -->\n<figure class=\"wp-block-pullquote\"><blockquote><p>$text</p></blockquote></figure>\n<!-- /wp:pullquote -->" );
snt_door_post( 8, $body );

/** Store post 7, dated this many seconds from now. Returns its row. */
function scheduled( $seconds, $status = 'future' ) {
	$date = gmdate( 'Y-m-d H:i:s', time() + $seconds );
	snt_door_post( 7, $GLOBALS['body'], array( 'post_status' => $status, 'post_date' => $date, 'post_date_gmt' => $date ) );
	return $GLOBALS['db']['posts'][7];
}

foreach ( array(
	'sentence_replace'               => array( 'sentence_replace', $mine ),
	'link_reshape'                   => array( 'link_reshape', array( 'current_anchor' => 'the long page about it', 'new_anchor' => 'long page' ) ),
	'unlink'                         => array( 'unlink', array( 'anchor_text' => 'the long page about it' ) ),
	'drift_replace'                  => array( 'drift_replace', $word, $word['fingerprint'] ),
	'emdash_replace'                 => array( 'emdash_replace', $word, $word['fingerprint'] ),
	'link_insert'                    => array( 'link_insert', $link, $link_print ),
	'block_migration'                => array( 'block_migration', $head, $told( 2 ) ),
	'pattern_adoption'               => array( 'pattern_adoption', $pull, $told( 0 ) ),
	'edits of type sentence_replace' => array( 'sentence_replace', array( 'edits' => array( $mine ) ) ),
	'edits of type drift_replace'    => array( 'drift_replace', array( 'edits' => array( $word ) ) ),
) as $what => $case ) {
	list( $type, $payload ) = $case;
	$print                  = $case[2] ?? $hash;
	echo "\nGroup: $what\n";
	foreach ( array( 'whose time passed five minutes ago' => -300, 'due in half a minute' => 30 ) as $when => $seconds ) {
		$before = scheduled( $seconds );
		$r      = snt_door( $type, 7, $payload, $print, false );
		ok( 'snt_sn_apply_schedule_overdue' === $r['code'] && 409 === $r['status'], "$what: a scheduled post $when refuses the edit, a 409 by name" );
		ok( $before === $GLOBALS['db']['posts'][7] && ! in_array( 'write posts 7', $GLOBALS['did'], true ), '...and is not written, so it stays scheduled' );
	}
	$before = scheduled( -300 );
	$r      = snt_door( $type, 7, $payload, $print, false, 'revision' );
	ok( $r['applied'] && $before === $GLOBALS['db']['posts'][7], "$what: in revision mode the edit is stored beside such a post, which stays as it is" );
	$before = scheduled( 30 * DAY_IN_SECONDS );
	$r      = snt_door( $type, 7, $payload, $print, false );
	$after  = $GLOBALS['db']['posts'][7];
	ok( $r['applied'] && $body !== $after['post_content'] && $before === array_replace( $after, array( 'post_content' => $body ) ), "$what: a post scheduled for next month takes the edit, and only its text changes" );
	scheduled( DAY_IN_SECONDS, 'publish' );
	$r     = snt_door( $type, 7, $payload, $print, false );
	$after = $GLOBALS['db']['posts'][7];
	ok( ! $r['applied'] && 'snt_sn_apply_schedule_violation' === $r['code'] && 500 === $r['status'], "$what: a published post dated tomorrow answers a 500 that names the change of status" );
	ok( 'future' === $after['post_status'] && $body !== $after['post_content'], '...the text is stored, and the post is scheduled for its date' );
}

echo "\nGroup: an excerpt\n";
$fields = array( 'excerpt' => 'The new excerpt of this post.', 'seo_title' => 'A new title for search', 'meta_description' => 'A new description of this post.' );
foreach ( array( 'whose time passed five minutes ago' => -300, 'due in half a minute' => 30 ) as $when => $seconds ) {
	$before = scheduled( $seconds );
	$r      = snt_door( 'surfaces', 7, $fields, null, false );
	ok( 'snt_sn_apply_schedule_overdue' === $r['code'] && 409 === $r['status'], "a scheduled post $when refuses the excerpt, a 409 by name" );
	ok( $before === $GLOBALS['db']['posts'][7] && ! in_array( 'write posts 7', $GLOBALS['did'], true ), '...and is not written, so it stays scheduled' );
	ok( array() === ( $GLOBALS['db']['meta'][7] ?? array() ) && false === get_transient( 'snt_surfaces_writes_7' ), '...no other field of the call is stored, and it does not count as a write' );
	$GLOBALS['db']['meta'] = $GLOBALS['transients'] = array();
}
$before = scheduled( -300 );
$r      = snt_door( 'surfaces', 7, $fields, null, true );
ok( 'ok' === $r['code'] && 'The new excerpt of this post.' === ( $r['after']['excerpt'] ?? '' ), 'a dry run on such a post still shows what the call asks for' );
$r = snt_door( 'surfaces', 7, array( 'excerpt' => $fields['excerpt'] ), null, false, 'revision' );
ok( $r['applied'] && $before === $GLOBALS['db']['posts'][7], 'in revision mode the excerpt is stored beside such a post, which stays as it is' );
$r = snt_door( 'surfaces', 7, array( 'seo_title' => 'A new title for search' ), null, false );
ok( $r['applied'] && $before === $GLOBALS['db']['posts'][7] && 'A new title for search' === get_post_meta( 7, '_sn_seo_title', true ), 'a call without an excerpt writes no post, so such a post takes it' );
$before = scheduled( 30 * DAY_IN_SECONDS );
$r      = snt_door( 'surfaces', 7, $fields, null, false );
ok( $r['applied'] && array( 'post_excerpt' => $fields['excerpt'] ) + $before == $GLOBALS['db']['posts'][7], 'a post scheduled for next month takes the excerpt, and only its excerpt changes' );

echo "\nGroup: restore_revision\n";
$back = array( 'post_title' => 'The title before', 'post_content' => str_replace( $text, 'The sentence as it was before.', $body ), 'post_excerpt' => 'The excerpt before.' );
snt_door_post( 9, '', array( 'post_type' => 'revision', 'post_status' => 'inherit', 'post_parent' => 7 ) + $back );
update_metadata( 'post', 9, SNT_SN_APPLY_STAGED_NOTE, array( 'whole' => true ) ); // A way back: it restores all three.
foreach ( array( 'whose time passed five minutes ago' => -300, 'due in half a minute' => 30, 'for next month' => 30 * DAY_IN_SECONDS ) as $when => $seconds ) {
	$GLOBALS['db']['meta'] = $GLOBALS['transients'] = array();
	$before = scheduled( $seconds );
	snt_door( 'surfaces', 7, array( 'seo_title' => 'A new title for search' ), null, false, 'revision' );
	$rows = count( $GLOBALS['db']['posts'] );
	$r    = snt_door( 'restore_revision', 7, array( 'revision_id' => 9 ), $hash, true );
	ok( 'ok' === $r['code'] && $before === $GLOBALS['db']['posts'][7], "a scheduled post $when: a dry run shows the restore" );
	$r = snt_door( 'restore_revision', 7, array( 'revision_id' => 9 ), $hash, false );
	if ( $seconds > 60 ) {
		ok( $r['applied'] && $back + $before == $GLOBALS['db']['posts'][7], '...the restore changes only its title, text and excerpt' );
		ok( 'A new title for search' === get_post_meta( 7, '_sn_seo_title', true ), '...and stores the staged field' );
		continue;
	}
	ok( 'snt_sn_apply_schedule_overdue' === $r['code'] && 409 === $r['status'], '...the restore is refused, a 409 by name' );
	ok( $before === $GLOBALS['db']['posts'][7] && $rows === count( $GLOBALS['db']['posts'] ), '...the post is not written, so it stays scheduled, and no rollback revision is left' );
	ok( array() === $GLOBALS['db']['meta'] && array( '_sn_seo_title' => 'A new title for search' ) === snt_sn_apply_pending_staged_meta_for_post( 7 ), '...and the staged field stays staged' );
}

echo "\nGroup: the cached scan of a block write\n";
foreach ( array(
	'block_migration'  => array( 'snt_block_migrations_candidates_1', $head, $told( 2 ), 'migration_type' ),
	'pattern_adoption' => array( 'snt_pattern_adoption_candidates_1', $pull, $told( 0 ), 'pattern_type' ),
) as $type => list( $key, $payload, $print, $kind ) ) {
	$scan = array( 'candidates' => array( array( 'post_id' => 7, $kind => $payload[ $kind ], 'block_fingerprint' => $print ) ), 'counts' => array(), 'scanned_at' => time() );
	foreach ( array( 'a refused write keeps' => array( -300, 'publish', 1 ), 'a stored revision keeps' => array( DAY_IN_SECONDS, 'revision', 1 ), 'a live write drops' => array( DAY_IN_SECONDS, 'publish', 0 ) ) as $what => list( $seconds, $mode, $left ) ) {
		$GLOBALS['transients'] = array( $key => $scan );
		scheduled( $seconds );
		snt_door( $type, 7, $payload, $print, false, $mode );
		ok( $left === count( $GLOBALS['transients'][ $key ]['candidates'] ), "$type: $what the candidate" );
	}
}

echo "\nGroup: a store that fails\n";
$GLOBALS['store_fails'] = true;
foreach ( array(
	'drift_replace'    => array( $word, $word['fingerprint'], 'snt_ai_write_failed' ),
	'emdash_replace'   => array( $word, $word['fingerprint'], 'snt_ai_write_failed' ),
	'link_insert'      => array( $link, $link_print, 'snt_ai_write_failed' ),
	'block_migration'  => array( $head, $told( 2 ), 'snt_block_migration_write_failed' ),
	'pattern_adoption' => array( $pull, $told( 0 ), 'snt_pattern_adoption_write_failed' ),
) as $type => list( $payload, $print, $code ) ) {
	$before = scheduled( 30 * DAY_IN_SECONDS );
	$r      = snt_door( $type, 7, $payload, $print, false );
	ok( $code === $r['code'] && 500 === $r['status'] && str_starts_with( $r['told'], 'wp_update_post failed: Could not update post in the database. |' ), "$type: a failed store is a 500 with the database's own sentence" );
}
$GLOBALS['transients'] = array();
$r = snt_door( 'surfaces', 7, $fields, null, false );
ok( 'db_update_error' === $r['code'] && 500 === $r['status'], 'an excerpt: a failed store keeps the name core gives it' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
