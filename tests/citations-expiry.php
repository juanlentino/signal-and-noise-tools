<?php
/**
 * Tests: old claims that never verified leave the citation inbox by themselves,
 * every other claim stays, and the inbox takes new claims again.
 *
 * Run: php tests/citations-expiry.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/citations-inbox.php';

const OLD = array( 'failed_checks' => 3 );
/** One week passes: every stored time is a week older. */
function week() { $GLOBALS['wpdb']->db->exec( "UPDATE wp_sn_citations SET first_seen_gmt = datetime( first_seen_gmt, '-7 days', '-1 minute' ), last_checked_gmt = datetime( last_checked_gmt, '-7 days', '-1 minute' )" ); }
/** A day later, the hourly job runs once more. */
function next_day() { $GLOBALS['wpdb']->db->exec( "UPDATE wp_sn_citations SET last_checked_gmt = datetime( last_checked_gmt, '-1 day', '-1 minute' )" ); sn_cit_verify_batch(); }
function stays( $name, $days, $checked, $more, $case ) { fresh(); claim( $name, $days, $checked, $more ); sn_cit_verify_batch( 0 ); ok( null !== row( $name ), $case ); }

echo "Group: a claim whose page never answers\n";
fresh();
ok( 'created' === sn_cit_record( 'https://dead.example/p', NOTE, 1 ), 'a claim comes in' );
$hash = sn_cit_pair_hash( 'https://dead.example/p', NOTE );
for ( $n = 0; $n < 5; $n++ ) { sn_cit_verify_batch(); $left[] = null !== row( $hash ); week(); }
ok( array( true, true, true, true, true ) === $left, 'it is there at the end of each of its first five weekly checks' );
sn_cit_verify_batch();
next_day();
ok( null === row( $hash ), 'a day after a check that failed, with 30 days and three failed checks behind it, it has left' );
ok( 'created' === sn_cit_record( 'https://dead.example/p', NOTE, 1 ), 'when its source sends it again, it is a new claim' );

echo "\nGroup: a check that does not end\n";
$ends = static function () { throw new Error( 'the run ends here' ); };
$run  = static function () { try { sn_cit_verify_batch(); return true; } catch ( Error $e ) { return false; } };
fresh();
claim( 'leaves', 31, 2, OLD );
claim( 'ends', 1, null, array( 'failed_checks' => 0 ) );
$GLOBALS['web']['https://ends.example/p'] = $ends;
ok( false === $run() && null === row( 'leaves' ), 'the old claims have left before the first page of a run is asked for' );
ok( 1 === (int) row( 'ends' )->failed_checks && 'unverified' === row( 'ends' )->tier && null !== row( 'ends' )->last_checked_gmt, 'a check counts from its start' );
for ( $n = 0; $n < 5; $n++ ) { week(); $run(); }
$GLOBALS['wpdb']->db->exec( "UPDATE wp_sn_citations SET last_checked_gmt = datetime( last_checked_gmt, '-1 day', '-1 minute' )" );
ok( true === $run() && null === row( 'ends' ), 'a claim whose checks never end leaves like one whose page never answers' );
fresh();
claim( 'ends', 40, 8, array( 'tier' => 'verified', 'failed_checks' => 2 ) );
$GLOBALS['web']['https://ends.example/p'] = $ends;
$run();
ok( 'verified' === row( 'ends' )->tier && null === row( 'ends' )->failed_checks, 'one that has a public tier when such a check starts is marked to stay' );

echo "\nGroup: every one of the conditions is needed\n";
fresh();
claim( 'leaves', 31, 2, OLD );
sn_cit_verify_batch( 0 );
ok( null === row( 'leaves' ), 'control: old, checked, failed three times: it leaves' );
stays( 'young', 29, 2, OLD, 'a claim of 29 days stays' );
stays( 'tried', 31, 2, array( 'failed_checks' => 2 ), 'one with two failed checks stays' );
stays( 'unread', 400, null, array( 'failed_checks' => 0 ), 'one that was never checked stays' );
stays( 'unknown', 400, 2, array(), 'one stored before failed checks were counted stays' );
stays( 'reading', 400, 0.5, OLD, 'one whose check began less than a day ago stays: its page may be open now' );
stays( 'due', 400, 8, OLD, 'one that is due for a check stays: a run may have it in hand' );
stays( 'gone', 400, 2, OLD + array( 'tier' => 'asserted' ), 'one whose page answered without the link stays' );
stays( 'shown', 400, 2, OLD + array( 'approved' => 1, 'approved_tier' => 'verified' ), 'one the owner approved stays' );
fresh();
claim( 'leaves', 31, 2, OLD );
$GLOBALS['pin'] = false;
sn_cit_verify_batch();
ok( null !== row( 'leaves' ), 'while pages cannot be read, nothing leaves' );

echo "\nGroup: a claim that verified once stays\n";
foreach ( array( 'verified' => LINK, 'unattributed' => '<a href="' . NOTE . '">cited</a>' ) as $tier => $page ) {
	fresh();
	sn_cit_record( 'https://once.example/p', NOTE, 1 );
	$hash = sn_cit_pair_hash( 'https://once.example/p', NOTE );
	sn_cit_verify_batch(); // no answer yet.
	week();
	$GLOBALS['web']['https://once.example/p'] = array( 200, $page );
	sn_cit_verify_batch();
	$was = row( $hash )->tier;
	$GLOBALS['web'] = array();
	for ( $n = 0; $n < 60; $n++ ) { week(); sn_cit_verify_batch(); next_day(); }
	ok( $tier === $was && null !== row( $hash ) && 'unverified' === row( $hash )->tier, "$tier once, then sixty weeks without an answer: it stays" );
}
fresh();
claim( 'refused', 40, 8, OLD );
$GLOBALS['wpdb']->refuse = static fn( $data ) => isset( $data['source_title'] );
$GLOBALS['web']['https://refused.example/p'] = array( 200, '<title>T</title>' . LINK );
sn_cit_verify_batch();
ok( 'verified' === row( 'refused' )->tier && null === row( 'refused' )->failed_checks, 'the verdict that verifies a claim marks it to stay in the same write, also when its title is refused' );
fresh();
claim( 'before', 40, 8, array( 'tier' => 'verified', 'failed_checks' => 2 ) );
sn_cit_verify_batch();
ok( 'unverified' === row( 'before' )->tier && null === row( 'before' )->failed_checks, 'a claim that has a public tier when its check fails is marked to stay' );
fresh();
claim( 'both', 40, 8, OLD );
$GLOBALS['web']['https://both.example/p'] = static function () { sn_cit_update_verdict( row( 'both' )->id, 'verified', 200 ); return new No_Answer(); };
sn_cit_verify_batch();
next_day();
ok( null !== row( 'both' ) && null === row( 'both' )->failed_checks, 'two checks at once, one that verifies and one without an answer: it stays' );

echo "\nGroup: the inbox takes claims again\n";
fresh();
$wpdb->db->beginTransaction();
for ( $i = 0; $i < SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "junk$i", 31, 2, array( 'failed_checks' => $i % 2 ? 3 : 1 ) ); }
$wpdb->db->commit();
claim( 'waiting', 400, 2, array( 'tier' => 'verified' ) );
$first = names();
ok( 'capped' === sn_cit_record( 'https://new.example/p', NOTE, 1 ) && $first === names(), 'at the limit a new claim is refused and no stored claim leaves for it' );
sn_cit_verify_batch( 0 );
ok( SN_CIT_UNVERIFIED_CAP / 2 + 1 === count( names() ) && null !== row( 'waiting' ) && 'created' === sn_cit_record( 'https://new.example/p', NOTE, 1 ), 'after the job the old claims that never verified have left, the rest is there, and a new claim is taken' );
fresh();
$wpdb->db->beginTransaction();
for ( $i = 0; $i < SN_CIT_UNVERIFIED_CAP; $i++ ) { claim( "kept$i", 400, 2 ); }
$wpdb->db->commit();
ok( 'created' === sn_cit_record( 'https://new.example/p', NOTE, 1 ), 'the claims that stay for good do not count against the limit' );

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
