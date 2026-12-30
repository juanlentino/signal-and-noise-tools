<?php
/**
 * Tests: the time of the hourly check of the citation inbox. A run starts claims for so
 * long, and a claim it does not reach waits for the next one. Each claim has its own
 * time, the same however many are due, so its verdict is the same too.
 *
 * Run: php tests/citations-time.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$GLOBALS['clock'] = 1000000.0; // seconds. Only the web below moves it.
require __DIR__ . '/lib/citations-inbox.php';

/** A page that answers after so many seconds. A request that may not take that long gets no answer. */
function after( $seconds, $page ) {
	return static function ( $args ) use ( $seconds, $page ) {
		$GLOBALS['clock'] += min( $seconds, $args['timeout'] );
		return $seconds < $args['timeout'] ? $page : new No_Answer();
	};
}
const NEVER = 3600; // no request takes that long.
$cited = '<a href="' . NOTE . '">cited</a>';

echo "\nGroup: one run\n";
fresh();
for ( $i = 1; $i <= 30; $i++ ) { claim( "slow$i", 40 - $i, null, array( 'failed_checks' => 0 ) ); $GLOBALS['web'][ "https://slow$i.example/p" ] = after( NEVER, null ); }
$from = $GLOBALS['clock'];
$done = sn_cit_verify_batch();
ok( 11 === $done && 11 === count( $GLOBALS['asked'] ), 'a run starts a claim only while there is time for a whole request, and says how many it checked: ' . $done );
ok( SN_CIT_RUN_SECONDS >= $GLOBALS['clock'] - $from, '...so claims whose pages do not answer keep it no longer than its time' );
ok( null !== row( 'slow11' )->last_checked_gmt && null === row( 'slow12' )->last_checked_gmt && 0 === (int) row( 'slow12' )->failed_checks, 'the claims it did not reach are as they were' );
ok( 11 === sn_cit_verify_batch() && null !== row( 'slow22' )->last_checked_gmt && null === row( 'slow23' )->last_checked_gmt, '...and the next run goes on with them' );
fresh();
for ( $i = 1; $i <= 30; $i++ ) {
	claim( "far$i", 40 - $i, 8, array( 'tier' => 'unattributed', 'approved' => 1, 'approved_tier' => 'unattributed' ) );
	foreach ( array( 'p', 'q', 'r' ) as $n => $page ) { $GLOBALS['web'][ "https://far$i.example/$page" ] = after( 6, array( 302, '', "https://far$i.example/" . array( 'q', 'r', 's' )[ $n ] ) ); }
	$GLOBALS['web'][ "https://far$i.example/s" ] = after( 6, array( 200, LINK ) );
}
$from = $GLOBALS['clock'];
$done = sn_cit_verify_batch();
$took = $GLOBALS['clock'] - $from;
ok( 4 === $done && 'verified' === row( 'far4' )->tier && 'unattributed' === row( 'far5' )->tier, 'the last claim a run starts has its whole time too' );
ok( $took > SN_CIT_RUN_SECONDS && $took <= SN_CIT_RUN_SECONDS + SN_CIT_MAX_HOPS * SN_CIT_PAGE_SECONDS, "...so a run may end later than its time, by one request for each redirect at most: $took seconds" );

echo "\nGroup: a claim has the same time, however many are due\n";
/** A verified claim checked by a run, the oldest of $due: its tier, whether its note shows it, and how long each request could take. */
function checked( $web, $due, $approved, $guard = null ) {
	fresh();
	claim( 'known', 9, 9, array( 'tier' => 'verified', 'last_status' => 200, 'target_post_id' => 1 ) + ( $approved ? array( 'approved' => 1, 'approved_tier' => 'verified' ) : array() ) );
	for ( $i = 1; $i < $due; $i++ ) { claim( "other$i", 9, 8 ); }
	$GLOBALS['guard'] = $guard;
	$GLOBALS['web']   = $web;
	sn_cit_verify_batch();
	$mine = count( array_filter( $GLOBALS['asked'], static fn( $url ) => str_starts_with( $url, 'https://known.' ) ) );
	return array( row( 'known' )->tier, array() !== sn_cit_for_post( 1 ), array_map( static fn( $t ) => round( $t, 1 ), array_slice( $GLOBALS['limits'], 0, $mine ) ) );
}
$p     = 'https://known.example/p';
$q     = 'https://known.example/q';
$r     = 'https://known.example/r';
$did   = 'https://known.example/.well-known/did.json';
$moved = static fn( $to ) => array( 302, '', $to );
$lost  = static function ( $host ) { if ( 'known.example' !== $host ) { return false; } $GLOBALS['clock'] += 20; return true; };
foreach ( array(
	// The web, the guard, then for an approved citation and for another claim: the tier, and the time of each request.
	'a page that does not answer'              => array( array( $p => after( NEVER, null ) ), null, array( 'unverified', array( 8 ) ), array( 'unverified', array( 8 ) ) ),
	'one whose second address does not answer' => array( array( $p => after( 2, $moved( $q ) ), $q => after( NEVER, null ) ), null, array( 'unverified', array( 8, 8 ) ), array( 'unverified', array( 8, 6 ) ) ),
	'a host whose name is not found in time'   => array( array( $p => array( 200, LINK ) ), $lost, array( 'unverified', array() ), array( 'unverified', array() ) ),
	'a page that answers at its third address' => array( array( $p => after( 5, $moved( $q ) ), $q => after( 5, $moved( $r ) ), $r => after( 5, array( 200, LINK ) ) ), null, array( 'verified', array( 8, 8, 8 ) ), array( 'unverified', array( 8, 3 ) ) ),
	'a slow page, and a site with no identity' => array( array( $p => after( 6, array( 200, $cited ) ), $did => after( 1, array( 404, '' ) ) ), null, array( 'unattributed', array( 8, 8 ) ), array( 'unattributed', array( 8, 2 ) ) ),
) as $case => list( $web, $guard, $shown, $other ) ) {
	foreach ( array( 1, 13, 60 ) as $due ) {
		$got = checked( $web, $due, true, $guard );
		ok( array( $shown[0], 'verified' === $shown[0] ) === array( $got[0], $got[1] ) && $shown[1] == $got[2], "$case, $due due, approved: $shown[0]" . ( 'verified' === $shown[0] ? ', and its note shows it' : ', and its note does not show it' ) . ' (' . $got[0] . '; ' . implode( ', ', $got[2] ) . ')' );
		$got = checked( $web, $due, false, $guard );
		ok( $other[0] === $got[0] && $other[1] == $got[2], "...and not approved: $other[0] (" . $got[0] . '; ' . implode( ', ', $got[2] ) . ')' );
	}
}

echo "\nGroup: one claim\n";
/** A verified claim with this web, checked with so many seconds for all of it. */
function check( $web, $seconds = 60 ) {
	fresh();
	claim( 'known', 9, 8, array( 'tier' => 'verified', 'last_status' => 200 ) );
	$GLOBALS['web'] = $web;
	return sn_cit_verify_row( row( 'known' ), $GLOBALS['clock'] + $seconds );
}
check( array( $p => array( 200, LINK ) ), 0.5 );
ok( array( 1 ) === $GLOBALS['limits'], 'a request may take a second at least, which is the least cURL takes' );
ok( 'unverified' === check( array( $p => after( 0.5, $moved( $q ) ), $q => array( 200, LINK ) ), 0.3 ) && array( $p ) === $GLOBALS['asked'], 'when its time is over, no other address is asked, and the page was not read' );
ok( 302 === (int) row( 'known' )->last_status, '...and the status is the one its last address gave' );
ok( 'unverified' === check( array( $p => $moved( $q ) ) ) && 0 === (int) row( 'known' )->last_status, '...or none, when its last address gave no answer' );
ok( 'asserted' === check( array( $p => after( 0.5, array( 200, 'no link' ) ) ), 0.3 ), 'a page that did answer is read, however late' );

echo "\nGroup: a page that cites the note, and the identity of its site\n";
ok( 'verified' === check( array( $p => after( 0.5, array( 200, $cited ) ) ), 0.3 ) && array( $p ) === $GLOBALS['asked'], 'no time is left to ask for the identity: the one known before stands' );
ok( 'verified' === row( 'known' )->tier && 200 === (int) row( 'known' )->last_status, '...and the page was read, so its status is stored' );
foreach ( array(
	'does not answer about it'              => array(),
	'does not answer at the second address' => array( $did => $moved( 'https://known.example/did' ) ),
	'answers 429'                           => array( $did => array( 429, '' ) ),
	'answers 503'                           => array( $did => array( 503, '' ) ),
) as $case => $web ) {
	ok( 'verified' === check( $web + array( $p => array( 200, $cited ) ) ) && in_array( $did, $GLOBALS['asked'], true ), "so it does when the site $case" );
}
ok( 'verified' === check( array( $p => array( 200, $cited ), $did => after( 0.5, $moved( 'https://known.example/did' ) ) ), 0.3 ) && 2 === count( $GLOBALS['asked'] ), '...or when the answer is at another address and no time is left' );
ok( 'unattributed' === check( array( $p => array( 200, $cited ), $did => array( 404, '' ) ) ), 'control: a site that answers without one has none' );
fresh();
claim( 'new', 1, null, array( 'failed_checks' => 0 ) );
$GLOBALS['web'] = array( 'https://new.example/p' => array( 200, $cited ) );
sn_cit_verify_batch();
ok( 'unattributed' === row( 'new' )->tier && null === row( 'new' )->failed_checks, 'a new claim whose page cites the note is unattributed until an identity is found, and does not leave by itself' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
