<?php
/**
 * Tests: the limit of the citation inbox. A full inbox takes a new claim in the place
 * of another one, claims that overlap stay within the limit, and an inbox that cannot
 * be counted takes none.
 *
 * Run: php tests/citations-full-inbox.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/citations-inbox.php';
require __DIR__ . '/../inc/citations-endpoint.php'; // SN_CIT_RATE_IP_MAX: what one sender may send in an hour.

echo "Group: a full inbox takes a new claim in the place of another one\n";
/** An inbox at its limit, every claim last checked $checked days ago, null for never. */
function full( $checked, $more ) {
	fresh();
	$GLOBALS['wpdb']->db->beginTransaction();
	for ( $i = 1; $i <= SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "junk$i", 20, $checked, $more ); }
	$GLOBALS['wpdb']->db->commit();
}
full( 1, array( 'failed_checks' => 1 ) );
$wpdb->db->exec( "UPDATE wp_sn_citations SET last_checked_gmt = datetime( last_checked_gmt, '-1 hour' ) WHERE pair_hash = 'junk700'" );
$was = names();
ok( 'created' === sn_cit_record( 'https://new.example/p', NOTE, 1 ), 'a new claim is taken' );
ok( array( 'junk700' ) === array_values( array_diff( $was, names() ) ) && SN_CIT_UNVERIFIED_CAP === count( names() ), 'the one checked longest ago leaves for it, and no other' );
ok( 'exists' === sn_cit_record( 'https://new.example/p', NOTE, 1 ) && SN_CIT_UNVERIFIED_CAP === count( names() ), 'a claim that is known takes no place' );
ok( 'created' === sn_cit_record( 'https://junk700.example/p', NOTE, 1 ), 'and the source of the one that left can send it again' );
$others = static function () {
	claim( 'gone', 400, 6, array( 'failed_checks' => 3, 'tier' => 'asserted' ) );
	claim( 'shown', 400, 6, array( 'failed_checks' => 3, 'approved' => 1, 'approved_tier' => 'verified' ) );
	claim( 'once', 400, 6 );
	claim( 'before', 400, null ); // it stays for good: it is not in the count, so its place would free none.
};
full( null, array( 'failed_checks' => 0 ) );
$wpdb->db->exec( "UPDATE wp_sn_citations SET first_seen_gmt = datetime( first_seen_gmt, '-1 hour' ) WHERE pair_hash = 'junk700'" );
$others();
$was = names();
ok( 'created' === sn_cit_record( 'https://new.example/p', NOTE, 1 ) && array( 'junk700' ) === array_values( array_diff( $was, names() ) ), 'when every claim waits for its first check, the one that has waited longest leaves' );
$wpdb->db->exec( "UPDATE wp_sn_citations SET failed_checks = 1, last_checked_gmt = datetime( 'now', '-2 hours' ) WHERE pair_hash = 'junk900'" );
$was = names();
ok( 'created' === sn_cit_record( 'https://newer.example/p', NOTE, 1 ) && array( 'junk900' ) === array_values( array_diff( $was, names() ) ), '...but one that had its turn leaves before any that waits' );
foreach ( array( 'came in' => array( null, 0 ), 'began a check' => array( 0.02, 1 ) ) as $case => list( $checked, $failed ) ) {
	full( $checked, array( 'failed_checks' => $failed, 'first_seen_gmt' => gmdate( 'Y-m-d H:i:s', time() - 1800 ) ) );
	$others();
	$was = names();
	ok( 'capped' === sn_cit_record( 'https://new.example/p', NOTE, 1 ) && $was === names(), "none leaves that $case within the hour, and none that answered without the link, was approved, verified once or was stored before the count" );
}
$wpdb->db->exec( "UPDATE wp_sn_citations SET failed_checks = 1, last_checked_gmt = datetime( 'now', '-2 hours' ) WHERE pair_hash = 'junk900'" );
$pair = sn_cit_pair_hash( 'https://junk1.example/p', NOTE );
$wpdb->db->exec( "UPDATE wp_sn_citations SET pair_hash = '$pair' WHERE pair_hash = 'junk1'" );
ok( 'exists' === sn_cit_insert_claim( $pair, 'https://junk1.example/p', NOTE, 1 ) && null !== row( 'junk900' ), 'a claim that was stored while this one waited for the lock is known: none leaves for it' );

echo "\nGroup: two senders send all they may, every hour for twelve days\n";
fresh();
$answers = array();
$wpdb->db->beginTransaction();
for ( $hour = 0; $hour < 12 * 24; $hour++ ) {
	sn_cit_verify_batch();
	for ( $i = 0; $i < 2 * SN_CIT_RATE_IP_MAX; $i++ ) { sn_cit_record( "https://h$hour-$i.example/p", NOTE, 1 ); } // no page of theirs answers.
	if ( 0 === $hour % 3 ) {
		$GLOBALS['web'][ "https://cites.example/p$hour" ] = array( 200, LINK );
		$answers[] = sn_cit_record( "https://cites.example/p$hour", NOTE, 1 );
	}
	$wpdb->db->exec( "UPDATE wp_sn_citations SET first_seen_gmt = datetime( first_seen_gmt, '-1 hour' ), last_checked_gmt = datetime( last_checked_gmt, '-1 hour' )" ); // an hour passes.
}
sn_cit_verify_batch();
$wpdb->db->commit();
ok( array( 'created' ) === array_values( array_unique( $answers ) ), 'every claim of a third sender is taken' );
ok( count( $answers ) === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_sn_citations WHERE tier = 'verified'" ), '...and each of its pages is read and verified' );
ok( SN_CIT_UNVERIFIED_CAP === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_sn_citations WHERE tier = 'unverified'" ), '...while the inbox is at its limit and no further' );

echo "\nGroup: two claims at once stay within the limit\n";
fresh();
$wpdb->db->beginTransaction();
for ( $i = 1; $i < SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "junk$i", 1, 1, array( 'failed_checks' => 1 ) ); }
$wpdb->db->commit();
$wpdb->counted = static function () use ( &$second ) { $second = sn_cit_record( 'https://second.example/p', NOTE, 1 ); };
$one = sn_cit_record( 'https://first.example/p', NOTE, 1 );
ok( array( 'created', 'capped' ) === array( $one, $second ) && SN_CIT_UNVERIFIED_CAP === count( names() ), 'one place left, two claims: one is taken, the other is refused' );
ok( array() === $wpdb->locks && 'exists' === sn_cit_record( 'https://first.example/p', NOTE, 1 ), 'the lock is given back, and a claim that is known is still answered as known' );

echo "\nGroup: a claim is taken only when the inbox can be counted under the lock\n";
foreach ( array( 'the lock' => '/GET_LOCK/', 'the count' => '/COUNT\(\*\)/' ) as $what => $silent ) {
	fresh();
	$GLOBALS['wpdb']->silent = $silent;
	ok( 'capped' === sn_cit_record( 'https://new.example/p', NOTE, 1 ) && array() === names(), "no answer about $what: a new claim is refused" );
	$GLOBALS['wpdb']->silent = '//';
	ok( 'created' === sn_cit_record( 'https://new.example/p', NOTE, 1 ), '...and taken once the database answers' );
}

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
