<?php
/**
 * Tests: the first gate's whole answer, in every type whose fingerprint is that
 * of the post's whole text.
 *
 * With no fingerprint, with one that is no longer the text's, and with no post,
 * each type gives the same fields in the same order: what was expected, what was
 * seen, the sentence, the code and the status. With the right one it passes, with
 * the text a write would store where the type has one, or it says that the plan
 * is what was refused.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-gate1-answers.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
require __DIR__ . '/lib/sn-apply-door.php';

$p    = static fn( $text ) => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
$line = 'A good long line that stands in the first block.';
$body = $p( $line ) . "\n\n" . $p( 'See <a href="https://site.example/n21/">the linked note</a> for more of it.' );
$hash = snt_corpus_content_hash( $body );
snt_door_post( 7, $body );

$swap  = array( 'phrase' => $line, 'replacement' => 'Another line that stands in the first block.' );
$after = str_replace( $line, $swap['replacement'], $body );
$sent  = 'pass the content_hash observed via sn_posts for this post before proposing ';
$stale = 'Live post content has changed since this fingerprint was observed (re-fetch sn_posts\' content_hash and retry: the stale-branch merge conflict).';
// type => [ payload, what a call without a fingerprint is told, what one with an old fingerprint is told, the text a write would store ].
$types = array(
	'batch'            => array( array( 'changes' => array( array( 'type' => 'sentence_replace', 'payload' => $swap ) ) ), "change.fingerprint is required for batch: {$sent}the changes.", $stale, $after ),
	'sentence_replace' => array( $swap, "change.fingerprint is required for sentence_replace: {$sent}the edit.", $stale, $after ),
	'link_reshape'     => array( array( 'current_anchor' => 'the linked note', 'new_anchor' => 'linked note' ), "change.fingerprint is required for link_reshape: {$sent}the reshape.", $stale, str_replace( '<a href="https://site.example/n21/">the ', 'the <a href="https://site.example/n21/">', $body ) ),
	'unlink'           => array( array( 'anchor_text' => 'the linked note' ), "change.fingerprint is required for unlink: {$sent}the unlink.", $stale, strtr( $body, array( '<a href="https://site.example/n21/">' => '', '</a>' => '' ) ) ),
	'block_insert'     => array( array( 'position' => 'end', 'blocks' => $p( 'New.' ) ), "change.fingerprint is required for block_insert: {$sent}the edit.", $stale, "$body\n\n" . $p( 'New.' ) ),
	'block_replace'    => array( array( 'block_path' => '0/0', 'blocks' => $p( 'New.' ) ), "change.fingerprint is required for block_replace: {$sent}the edit.", $stale, str_replace( $line, 'New.', $body ) ),
	'block_delete'     => array( array( 'block_path' => '0/0' ), "change.fingerprint is required for block_delete: {$sent}the edit.", $stale, substr( $body, strlen( $p( $line ) ) + 2 ) ),
	'block_move'       => array( array( 'block_path' => '0/0', 'position' => 'end' ), "change.fingerprint is required for block_move: {$sent}the edit.", $stale, substr( $body, strlen( $p( $line ) ) + 2 ) . "\n\n" . $p( $line ) ),
	'restore_revision' => array( array(), "change.fingerprint is required for restore_revision: {$sent}a restore.", $stale, null ),
	'delete_draft'     => array( array(), 'change.fingerprint is required for delete_draft: pass the content_hash from create_draft\'s rollback object, from sn_posts, or from this response\'s gates.fingerprint.observed (a dry_run:true call is the read step).', 'The draft\'s content has changed since this fingerprint was observed (re-fetch its content_hash and retry: the stale-branch merge conflict).', null ),
);
$answer = static fn( $passed, $expected, $observed, $detail, $new_content = null ) => array( 'passed' => $passed, 'expected' => $expected, 'observed' => $observed, 'skipped' => null, 'detail' => $detail, 'new_content' => $new_content );
$gate   = static fn( $type, array $payload, array $fingerprint, $post_id = 7 ) => snt_sn_apply_gate1_fingerprint( $type, array( 'post_id' => $post_id ), array( 'type' => $type, 'payload' => $payload ) + $fingerprint );
foreach ( $types as $type => list( $payload, $missing, $changed, $new_content ) ) {
	echo "Group: $type\n";
	$got = $gate( $type, $payload, array() );
	ok( $answer( false, null, $hash, $missing ) + array( 'error_code' => 'snt_sn_apply_missing_fingerprint', 'error_status' => 422 ) === $got, 'no fingerprint: nothing expected, the text\'s own hash seen, its sentence, and a 422 of its own' );
	ok( $answer( false, 'old', $hash, $changed ) === $gate( $type, $payload, array( 'fingerprint' => 'old' ) ), 'an old fingerprint: both hashes and the sentence, with no code or status of its own' );
	ok( $answer( false, '', $hash, $changed ) === $gate( $type, $payload, array( 'fingerprint' => '' ) ), 'an empty one was sent, so it is compared and is not a missing one' );
	ok( $answer( false, 'old', null, 'post_not_found' ) === $gate( $type, $payload, array( 'fingerprint' => 'old' ), 8 ), 'no such post: nothing seen' );
	ok( $answer( true, $hash, $hash, 'batch' === $type ? '1 changes verified against the live content.' : null, $new_content ) === $gate( $type, $payload, array( 'fingerprint' => $hash ) ), 'the right one passes' . ( null === $new_content ? '' : ', with the text a write would store' ) );
}

echo "Group: what is refused before the fingerprint is read, and after\n";
// type => [ a payload that breaks its own rule, that rule's refusal ].
foreach ( array(
	'sentence_replace' => array( array( 'phrase' => 'short', 'replacement' => 'x' ), snt_sn_apply_sentence_pair_error( 'short', 'x' ) ),
	'link_reshape'     => array( array( 'current_anchor' => 'same', 'new_anchor' => 'same' ), snt_sn_apply_link_reshape_pair_error( 'same', 'same' ) ),
	'unlink'           => array( array(), snt_sn_apply_unlink_anchor_error( '' ) ),
	'block_insert'     => array( array(), snt_sn_apply_block_edit_payload_error( 'block_insert', array() ) ),
) as $type => list( $payload, $rule ) ) {
	foreach ( array( 'no' => array(), 'an old' => array( 'fingerprint' => 'old' ), 'the right' => array( 'fingerprint' => $hash ) ) as $which => $fingerprint ) {
		ok( $answer( false, $fingerprint['fingerprint'] ?? '', null, $rule->get_error_message() ) + array( 'error_code' => $rule->get_error_code(), 'error_status' => 422 ) === $gate( $type, $payload, $fingerprint ), "$type with $which fingerprint: its own rule comes first, and nothing is seen" );
	}
}
$plan = snt_sn_apply_plan_changes( $body, array() );
ok( $answer( false, $hash, $hash, $plan->get_error_message() ) + array( 'error_code' => 'snt_sn_apply_changes_empty', 'error_status' => 422, 'fingerprint_ok' => true, 'plan_error' => $plan->get_error_message() ) === $gate( 'batch', array(), array( 'fingerprint' => $hash ) ), 'a batch without changes: the fingerprint is right, and the plan is what is refused' );
$none = $gate( 'unlink', array( 'anchor_text' => 'nowhere' ), array( 'fingerprint' => $hash ) );
ok( array( $hash, $hash, 409 ) === array( $none['expected'], $none['observed'], $none['error_status'] ) && ! isset( $none['plan_error'] ), 'a link that is not in the text is a 409 with both hashes' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
