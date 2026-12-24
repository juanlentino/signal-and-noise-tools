<?php
/**
 * Tests: sentence_replace, link_reshape, unlink and a batch of edits leave a
 * scheduled post scheduled.
 *
 * WordPress publishes a scheduled post on any write once its time is less than
 * a minute away or has passed. These edits then refuse the post and write
 * nothing. A post scheduled for later takes the edit and keeps its status and
 * its date. In revision mode the edit is stored as a revision, and the post
 * itself is not written. A published post whose date is still ahead becomes
 * scheduled on any write, and the answer says so with a 500.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-scheduled-text-edits.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
require __DIR__ . '/lib/sn-apply-door.php';

$text = 'The first sentence is long enough to be found.';
$body = "<!-- wp:paragraph -->\n<p>$text Read <a href=\"https://site.example/a/\">the long page about it</a> next.</p>\n<!-- /wp:paragraph -->";
$hash = snt_corpus_content_hash( $body );
$mine = array( 'phrase' => $text, 'replacement' => 'My own words are long enough as well.' );
$word = array( 'phrase' => 'next', 'replacement' => 'after this', 'fingerprint' => snt_ai_drift_fingerprint( $body, 'next', strpos( $body, 'next' ) ) );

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
	'edits of type sentence_replace' => array( 'sentence_replace', array( 'edits' => array( $mine ) ) ),
	'edits of type drift_replace'    => array( 'drift_replace', array( 'edits' => array( $word ) ) ),
) as $what => list( $type, $payload ) ) {
	echo "\nGroup: $what\n";
	foreach ( array( 'whose time passed five minutes ago' => -300, 'due in half a minute' => 30 ) as $when => $seconds ) {
		$before = scheduled( $seconds );
		$r      = snt_door( $type, 7, $payload, $hash, false );
		ok( 'snt_sn_apply_schedule_overdue' === $r['code'] && 409 === $r['status'], "$what: a scheduled post $when refuses the edit, a 409 by name" );
		ok( $before === $GLOBALS['db']['posts'][7] && ! in_array( 'write posts 7', $GLOBALS['did'], true ), '...and is not written, so it stays scheduled' );
	}
	$before = scheduled( -300 );
	$r      = snt_door( $type, 7, $payload, $hash, false, 'revision' );
	ok( $r['applied'] && $before === $GLOBALS['db']['posts'][7], "$what: in revision mode the edit is stored beside such a post, which stays as it is" );
	$before = scheduled( 30 * DAY_IN_SECONDS );
	$r      = snt_door( $type, 7, $payload, $hash, false );
	$after  = $GLOBALS['db']['posts'][7];
	ok( $r['applied'] && $body !== $after['post_content'] && $before === array_replace( $after, array( 'post_content' => $body ) ), "$what: a post scheduled for next month takes the edit, and only its text changes" );
	scheduled( DAY_IN_SECONDS, 'publish' );
	$r     = snt_door( $type, 7, $payload, $hash, false );
	$after = $GLOBALS['db']['posts'][7];
	ok( ! $r['applied'] && 'snt_sn_apply_schedule_violation' === $r['code'] && 500 === $r['status'], "$what: a published post dated tomorrow answers a 500 that names the change of status" );
	ok( 'future' === $after['post_status'] && $body !== $after['post_content'], '...the text is stored, and the post is scheduled for its date' );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
