<?php
/**
 * Tests: the queue of the citation inbox. Every check moves its claim out of the
 * head of the queue, every claim gets its turn, a full inbox keeps a citation that
 * waits for the owner, and a check that finds no title keeps the stored one.
 *
 * Run: php tests/citations-queue.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/citations-inbox.php';

echo "Group: a checked claim leaves the head of the queue\n";
fresh();
claim( 'behind', 1, null );
for ( $i = 1; $i <= 10; $i++ ) { claim( "long$i", 2, null ); $GLOBALS['web'][ "https://long$i.example/p" ] = array( 200, '<title>' . str_repeat( 'é', 200 ) . '</title>' . LINK ); }
$GLOBALS['web']['https://behind.example/p'] = array( 200, '<title>Behind</title>' . LINK );
ok( 10 === sn_cit_verify_batch( 10 ) && null === row( 'behind' )->last_checked_gmt, 'a run of ten claims checks the ten oldest' );
sn_cit_verify_batch( 10 );
ok( 'verified' === row( 'behind' )->tier && null !== row( 'behind' )->last_checked_gmt, 'the next run reaches the claim behind them' );
ok( 'verified' === row( 'long1' )->tier && str_repeat( 'é', 200 ) === row( 'long1' )->source_title, 'a title of 200 two-byte characters is stored whole' );
fresh();
claim( 'longer', 1, null );
$GLOBALS['web']['https://longer.example/p'] = array( 200, '<title>' . str_repeat( '語', 300 ) . '</title>' . LINK );
sn_cit_verify_batch();
ok( str_repeat( '語', 255 ) === row( 'longer' )->source_title, 'a title of 300 characters is stored as its first 255 characters' );
fresh();
claim( 'emoji', 9, 8, array( 'source_title' => 'Known title' ) );
$GLOBALS['wpdb']->refuse = static fn( $data ) => 1 === preg_match( '/[\x{10000}-\x{10FFFF}]/u', (string) ( $data['source_title'] ?? '' ) );
$GLOBALS['web']['https://emoji.example/p'] = array( 200, '<title>Launch 🚀</title>' . LINK );
sn_cit_verify_batch();
$r = row( 'emoji' );
ok( 'verified' === $r->tier && 200 === (int) $r->last_status && 'Known title' === $r->source_title && $r->last_checked_gmt > gmdate( 'Y-m-d H:i:s', time() - 60 ), 'a title its column cannot hold: the verdict, the status and the time are stored without it' );
fresh();
claim( 'refused', 2, null );
claim( 'behind', 1, null );
$GLOBALS['wpdb']->refuse = static fn( $data ) => isset( $data['tier'] );
$GLOBALS['web']['https://refused.example/p'] = array( 200, LINK );
sn_cit_verify_batch( 1 );
ok( null !== row( 'refused' )->last_checked_gmt, 'when no verdict can be written, the time of the check is stored' );
sn_cit_verify_batch( 1 );
ok( null !== row( 'behind' )->last_checked_gmt, '...and the next claim gets its turn' );
fresh();
claim( 'slow', 2, null );
$GLOBALS['web']['https://slow.example/p'] = static function () use ( &$stored ) { $stored = row( 'slow' )->last_checked_gmt; return array( 200, LINK ); };
sn_cit_verify_batch();
ok( null !== $stored && 'verified' === row( 'slow' )->tier, 'the time of a check is stored before the page is asked for' );

echo "\nGroup: every claim gets its turn\n";
fresh();
$wpdb->db->beginTransaction();
for ( $i = 0; $i < SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "old$i", 4000 - $i, 8 ); }
for ( $day = 1; $day <= 9; $day++ ) {
	sn_cit_verify_batch( 240 ); // a day on which the runs reach 240 claims.
	$wpdb->db->exec( "UPDATE wp_sn_citations SET last_checked_gmt = datetime( last_checked_gmt, '-1 day' )" );
}
$wpdb->db->commit();
ok( 7 * 240 < SN_CIT_UNVERIFIED_CAP && SN_CIT_UNVERIFIED_CAP === count( array_unique( $GLOBALS['asked'] ) ), 'with more claims than a week of checks, nine days reach every one' );
claim( 'just-in', 0, null );
ok( 1 === sn_cit_verify_batch( 1 ) && null !== row( 'just-in' )->last_checked_gmt, 'a claim nobody has checked comes before those that are due again' );
fresh();
claim( 'asked', 2, null );
claim( 'left', 1, null );
$GLOBALS['web'] = array( 'https://asked.example/p' => static function () { $GLOBALS['wpdb']->db->exec( "DELETE FROM wp_sn_citations WHERE pair_hash = 'left'" ); return array( 200, LINK ); }, 'https://left.example/p' => array( 200, LINK ) );
ok( 1 === sn_cit_verify_batch() && array( 'https://asked.example/p' ) === $GLOBALS['asked'] && array( 'asked' ) === names(), 'a claim that left the inbox during a run is not checked and not counted' );

echo "\nGroup: a full inbox keeps a citation that waits for the owner\n";
fresh();
claim( 'waiting', 400, 8, array( 'tier' => 'verified' ) );
$wpdb->db->beginTransaction();
for ( $i = 0; $i < SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "junk$i", 20, 1, array( 'failed_checks' => 2 ) ); }
$wpdb->db->commit();
$age = static fn( $time ) => $GLOBALS['wpdb']->db->exec( "UPDATE wp_sn_citations SET last_checked_gmt = datetime( 'now', '$time' ) WHERE pair_hash = 'waiting'" );
sn_cit_verify_batch( 1 ); // its weekly check, and the page does not answer this once.
$age( '-1 hour' );
ok( 'unverified' === row( 'waiting' )->tier, 'its page does not answer this once' );
$age( '-6 days' ); // the check longest ago of all.
ok( 'created' === sn_cit_record( 'https://fresh.example/p', NOTE, 1 ) && null !== row( 'waiting' ) && SN_CIT_UNVERIFIED_CAP + 1 === count( names() ), 'at the limit a new claim takes the place of another one, not of a citation that waits for the owner' );
$GLOBALS['web']['https://waiting.example/p'] = array( 200, LINK );
$age( '-8 days' );
sn_cit_verify_batch( 2 ); // the new claim, then this one.
ok( null !== row( 'waiting' ) && 'verified' === row( 'waiting' )->tier, 'its next check gets an answer and verifies it again' );

echo "\nGroup: a check keeps the claim and its title\n";
fresh();
claim( 'gone', 400, 8 );
ok( 1 === sn_cit_verify_batch() && null !== row( 'gone' ), 'a claim stored before its failed checks were counted stays, however old it is' );
foreach ( array(
	'silent'   => array( null, 'unverified', 'A good title', 'a page that does not answer keeps the stored title' ),
	'untitled' => array( LINK, 'verified', 'A good title', 'so does one that answers without a title' ),
	'blank'    => array( '<title> </title><p>no link</p>', 'asserted', 'A good title', '...with an empty one' ),
	'broken'   => array( "<title>A good \xE9 title</title>" . LINK, 'verified', 'A good title', '...and with one that is not valid UTF-8' ),
	'renamed'  => array( '<title>0</title>' . LINK, 'verified', '0', 'any other title replaces it' ),
) as $name => list( $body, $tier, $title, $case ) ) {
	claim( $name, 9, 8, array( 'source_title' => 'A good title' ) );
	if ( null !== $body ) { $GLOBALS['web'][ "https://$name.example/p" ] = array( 200, $body ); }
	ok( 1 === sn_cit_verify_batch() && array( $tier, $title ) === array( row( $name )->tier, row( $name )->source_title ), $case );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
