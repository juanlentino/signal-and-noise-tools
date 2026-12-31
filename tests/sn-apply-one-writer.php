<?php
/**
 * Tests: an edit writes only over the text its checks read.
 *
 * The door's gates read a post, then the write stores it whole. Between the
 * two, another request may store the same post. The call then takes the post's
 * lock, reads the stored row again, and writes only when it still says what
 * the gates read. If not, it gives the answer for a fingerprint that no longer
 * matches, and the post stays as the other request left it.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-one-writer.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
require __DIR__ . '/lib/sn-apply-door.php';

$p    = static fn( $text ) => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
$one  = 'The first sentence is long enough to be found.';
$two  = 'The second sentence is long enough to be found.';
$head = "<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">A heading</h4>\n<!-- /wp:heading -->";
$body = $p( $one ) . "\n\n" . $p( $two ) . "\n\n$head";
$hash = snt_corpus_content_hash( $body );
$mine = array( 'phrase' => $one, 'replacement' => 'My own words are long enough as well.' );

/** Another request stores new text in post 7: the database has it, this request's cache does not. */
$other = static function () use ( $two ) { $GLOBALS['db']['posts'][7]['post_content'] = str_replace( $two, 'Their own words stand here now, long enough.', $GLOBALS['db']['posts'][7]['post_content'] ); };
$text  = static fn() => $GLOBALS['db']['posts'][7]['post_content'];
/** The locks the last call took, in order. */
$taken = static fn() => preg_match_all( "/GET_LOCK\( '(snt_[0-9a-f]{32})'/", implode( "\n", $GLOBALS['did'] ), $m ) ? $m[1] : array();

echo "Group: alone\n";
snt_door_post( 7, $body );
$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
ok( $r['applied'] && str_contains( $text(), 'My own words' ), 'one edit writes' );
$locks = $taken();
$did  = array_values( array_filter( $GLOBALS['did'], static fn( $s ) => ! str_contains( $s, 'options' ) ) );
$lock = preg_match( "/GET_LOCK\( '(snt_[0-9a-f]{32})', 5 \)/", implode( "\n", $did ), $m ) ? $m[1] : 'none';
$from = (int) array_search( "SELECT GET_LOCK( '$lock', 5 )", $did, true );
ok( array( "SELECT GET_LOCK( '$lock', 5 )", 'read posts 7', 'write posts 7', "SELECT RELEASE_LOCK( '$lock' )" ) === array_slice( $did, $from, 4 ), 'it takes the lock of its post, reads the stored row, writes, and frees the lock' );
snt_door_post( 8, $body );
snt_door( 'sentence_replace', 8, $mine, $hash, false );
ok( 'none' !== $lock && ! str_contains( implode( "\n", $GLOBALS['did'] ), $lock ), 'another post has another lock' );
snt_door_post( 7, $body );
snt_door( 'sentence_replace', 7, $mine, $hash, true );
ok( ! str_contains( implode( "\n", $GLOBALS['did'] ), $lock ) && $body === $text(), 'a dry run takes no lock and writes nothing' );
require __DIR__ . '/../inc/maturity-roadmap-merge.php';
require __DIR__ . '/../inc/maturity-roadmap-shortcode.php';
$r = snt_door( 'roadmap_board', array( 'scope' => 'maturity_roadmap' ), array( 'reset' => true ), sn_maturity_roadmap_board_fingerprint( sn_maturity_roadmap_effective_board() ), false );
ok( $r['applied'] && 3 === count( $locks ) && array_slice( $locks, 1 ) === $taken(), 'an edit takes its post\'s lock and those of the two logs; a change without a post takes those of the logs only' );

echo "\nGroup: another request writes first\n";
$head_fp = snt_block_fp_fingerprint( parse_blocks( $body )[4], 7, '0/4' );
$head_as = array( 'replacement_markup' => str_replace( array( '4', 'A heading' ), array( '3', 'A heading' ), $head ), 'migration_type' => 'heading-hierarchy-skip' );
foreach ( array( 'publish', 'revision' ) as $mode ) {
	foreach ( array(
		'a sentence' => array( 'sentence_replace', $mine, $hash ),
		'a block found by its own fingerprint' => array( 'block_migration', $head_as, $head_fp ),
	) as $what => $call ) {
		foreach ( array( 'after the gates read the post', 'while the call waits for the lock' ) as $when ) {
			snt_door_post( 7, $body );
			if ( str_starts_with( $when, 'after' ) ) { $GLOBALS['between'] = $other; } else { $GLOBALS['wpdb']->on_lock = static function () use ( $other ) { $GLOBALS['wpdb']->on_lock = null; $other(); }; }
			$r = snt_door( $call[0], 7, $call[1], $call[2], false, $mode );
			$GLOBALS['wpdb']->on_lock = null;
			ok( ! $r['applied'] && str_contains( $text(), 'Their own words' ) && str_contains( $text(), $one ), "$what, $mode, another write $when: the other text stays" );
			ok( 'snt_sn_apply_fingerprint_stale' === $r['code'] && 409 === $r['status'] && false === $r['gates']['fingerprint']['passed'] && str_contains( $r['told'], 'the content_hash of sn_posts, or a new scan for a fingerprint that came from one' ), '...and the answer is the one for a fingerprint that no longer matches, and says where a new one comes from' );
		}
	}
}
snt_door_post( 7, $body );
$GLOBALS['between'] = $other;
$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
ok( $hash === ( $r['gates']['fingerprint']['expected'] ?? '' ) && snt_corpus_content_hash( $text() ) === ( $r['gates']['fingerprint']['observed'] ?? '' ), 'the answer names the hash of the text as it stands now' );
$again = snt_door( 'sentence_replace', 7, $mine, $r['gates']['fingerprint']['observed'], false );
ok( $again['applied'] && str_contains( $text(), 'Their own words' ) && str_contains( $text(), 'My own words' ), 'with that hash the same edit goes in beside the other one' );

foreach ( array( 'in the database' => array( 'db' ), 'in the cache the two requests share as well' => array( 'db', 'seen' ) ) as $where => $layers ) {
	snt_door_post( 7, $body );
	$GLOBALS['between'] = static function () use ( $layers ) { foreach ( $layers as $layer ) { $GLOBALS[ $layer ]['posts'][7]['post_excerpt'] = 'Their excerpt, written a moment ago.'; } };
	$r = snt_door( 'surfaces', 7, array( 'excerpt' => 'My excerpt, written at the same time and long enough to pass every check of its length.' ), null, false );
	ok( 409 === $r['status'] && 'Their excerpt, written a moment ago.' === $GLOBALS['db']['posts'][7]['post_excerpt'], "an excerpt has no fingerprint, and it is held to the same rule: the other one stands $where" );
}

foreach ( array( 'post_title' => 'Their title', 'post_status' => 'private' ) as $field => $value ) {
	snt_door_post( 7, $body );
	$GLOBALS['between'] = static function () use ( $field, $value ) { $GLOBALS['db']['posts'][7][ $field ] = $value; };
	$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
	ok( 409 === $r['status'] && $body === $text() && $value === $GLOBALS['db']['posts'][7][ $field ], "another request changes the $field: the edit waits for a new reading, and that change stays" );
}

snt_door_post( 7, $body );
$GLOBALS['between'] = static function () { $GLOBALS['db']['posts'][7]['post_name'] = 'new-address'; };
$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
ok( $r['applied'] && 'new-address' === $GLOBALS['db']['posts'][7]['post_name'], 'a new address saved in that moment stops nothing, and stays' );

echo "\nGroup: the lock says\n";
snt_door_post( 7, $body );
$GLOBALS['wpdb']->answer = '0';
$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
ok( 409 === $r['status'] && 'snt_sn_apply_post_busy' === $r['code'] && $body === $text(), 'still taken after the wait: a 409 with a code of its own, and nothing is written' );
ok( 'Another write to this post is still running, and this call wrote nothing to it. Try again with this post alone, not in a list.' === trim( $r['told'], ' |' ) && true === ( $r['gates']['fingerprint']['passed'] ?? null ), '...it says that another write is running, and the fingerprint still passes' );
$GLOBALS['wpdb']->answer = null;
$r = snt_door( 'sentence_replace', 7, $mine, $hash, false );
ok( $r['applied'], 'nothing at all: the edit goes in, on the row it just read' );
$GLOBALS['wpdb']->answer = '1';

echo "\nGroup: a list of posts\n";
$excerpt = array( 'type' => 'surfaces', 'payload' => array( 'excerpt' => 'My excerpt, written at the same time and long enough to pass every check of its length.' ) );
$send    = static function ( $target, $key ) use ( $excerpt ) {
	$GLOBALS['seen'] = array( 'posts' => array(), 'options' => array() );
	$GLOBALS['did']  = array();
	return snt_ability_sn_apply( array( 'target' => $target, 'change' => $excerpt, 'mode' => 'publish', 'dry_run' => false ) + ( '' === $key ? array() : array( 'idempotency_key' => $key ) ) );
};
$ends = array(
	'snt_sn_apply_post_busy'         => static function () { $GLOBALS['wpdb']->answer = '0'; },
	'snt_sn_apply_fingerprint_stale' => static function () { $GLOBALS['db']['posts'][7]['post_title'] = 'Their title'; },
);
foreach ( $ends as $code => $first ) {
	foreach ( array( 'without a key' => '', 'with one key for every call' => 'k1' ) as $how => $key ) {
		$GLOBALS['db']['options'] = array();
		snt_door_post( 7, $body );
		snt_door_post( 8, $body );
		$GLOBALS['wpdb']->on_lock = static function () use ( &$first_lock, $first ) { $GLOBALS['wpdb']->answer = '1'; if ( ! $first_lock++ ) { $first(); } };
		$first_lock = 0;
		$list = $send( array( array( 'post_id' => 7 ), array( 'post_id' => 8 ) ), $key );
		$GLOBALS['wpdb']->on_lock = null;
		$GLOBALS['wpdb']->answer  = '1';
		ok( $code === ( $list['results'][0]['error']['code'] ?? '' ) && str_ends_with( $list['results'][0]['error']['message'], 'with this post alone, not in a list.' ) && $list['results'][1]['applied'], "$code, $how: the first post is refused with what to do next, the second is written" );
		$alone = $send( array( 'post_id' => 7 ), $key );
		ok( is_array( $alone ) && $alone['applied'] && ! $alone['replayed'] && $excerpt['payload']['excerpt'] === $GLOBALS['db']['posts'][7]['post_excerpt'], '...and that post sent alone is written' );
	}
}

$users = array();
foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( __DIR__ . '/../inc', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
	if ( 'php' === $file->getExtension() && preg_match( '/^(?!function).*\bsn_mcp_rw_alone\(/m', (string) file_get_contents( $file->getPathname() ) ) ) { $users[] = $file->getFilename(); }
}
sort( $users );
ok( array( 'citations-store.php', 'gates.php', 'jev-meter.php', 'mcp-rw-audit.php', 'note-es-mend.php', 'note-es-translate-queue.php', 'one-writer.php', 'owner-devices-store.php', 'purge-ledger.php', 'spend.php', 'usage-log.php' ) === $users, 'the lock is asked for by the write door, its two logs, the purge ledger, the owner device lists, the citation inbox, the ledgers of AI costs, and the queue and the renames of the notes in Spanish: a save in the editor asks for no post\'s lock' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
