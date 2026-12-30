<?php
/**
 * Tests: rights evidence, credited train reads and the hold that resolves
 * itself (inc/rights-evidence-credited.php and the pass that calls it).
 * Every month here is after 2026-09-27, so a row can be an impostor: before
 * that date every row is unverifiable, credited, and the cases would pass
 * whatever the code did.
 * Run: php tests/rights-evidence-credited.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/rights-evidence-boot.php';

$now  = strtotime( '2026-12-09T22:00:00Z' ); // The month under test is 2026-11; its read asks for 40 days, October's for 71.
$W    = SN_RIGHTS_EVIDENCE_REVIEW;
$nov  = array( 'month' => '2026-11', 'start' => '2026-11-01', 'end' => '2026-11-30' );
$real = static fn( $day, $hits ) => re_row( 'openai', $day, $hits, array( 'verified_bot' => 'AI Crawler', 'network' => 'OpenAI' ) );
$read = static fn( array $rows, $truncated = false ) => array( 'ok' => true, 'truncated' => $truncated, 'rows' => $rows );
$prev = static fn( array $summary ) => array( 'uuid' => 'p', 'content_hash' => 'h', 'status' => 'confirmed', 'block' => 1, 'ledger_path' => 'rights-evidence/p/v1.json', 'at' => 1, 'error' => '', 'summary' => $summary );
$boot = static function ( array $opt, array $aggregate, array $by_days = array() ) {
	unset( $GLOBALS['__k']['on_update'], $GLOBALS['__k']['on_fetch'] );
	$GLOBALS['__k'] = array_merge( $GLOBALS['__k'], array( 'opt' => $opt + array( 'sn_rights_evidence_hold' => array() ), 'transients' => array(), 'posts' => array(), 'fetch' => array(), 'aggregate' => $aggregate, 'by_days' => $by_days, 'rights' => array( 'ok' => true, 'truncated' => false, 'rows' => array() ) ) );
};
$stored = static fn( $family = 'openai' ) => sn_rights_evidence_data()['2026-11'][ $family ] ?? array();
$record = static fn( $family = 'openai' ) => json_decode( (string) ( $stored( $family )['canonical'] ?? '{}' ), true );

// A: the count. A rotator's reads are claimed, never credited.
$mixed = array_merge( re_rotator( '2026-11-10', 400 ), array( $real( '2026-11-11', 70 ), $real( '2026-12-02', 9 ) ) );
ok( 70 === sn_rights_evidence_train_credited( 'openai', $nov, $mixed ), 'A1 credited train leaves out the rotator network and the days outside the month' );
ok( 470 === sn_rights_evidence_train_credited( 'openai', $nov, array_values( array_diff_key( $mixed, array( 4 => 1 ) ) ) ), 'A2 four vendors from one network is not a rotator: the same reads are credited, so A1 is the rule and not the fixture' );

// B: the record carries both counts, and the worker's invariants still hold.
$boot( array(), $read( $mixed ) );
$r = sn_rights_evidence_run( $now );
$p = $record();
ok( 5 === $r['composed'] && 470 === $p['crawling']['train'] && 70 === $p['crawling']['train_credited'], 'B1 crawling.train stays the claimed count; train_credited sits beside it: ' . json_encode( $r ) );
ok( 2 === $p['schema'] && 'claimed user agent' === $p['identity']['basis'] && 470 === array_sum( $p['identity']['crawling']['train'] ) && is_string( $p['identity']['credited'] ?? null ) && '' !== $p['identity']['credited'], 'B2 schema 2, the claimed basis and the identity triple are untouched (the worker refuses anything else); identity.credited says what the credited count leaves out' );
ok( array( 'reads' => 470, 'train' => 470, 'train_verified' => 70, 'train_credited' => 70 ) === $stored()['summary'], 'B3 the kept summary carries the credited count for next month: ' . json_encode( $stored()['summary'] ?? null ) );

// C: the rule compares credited counts, and a swing never holds.
$boot( array( SN_RIGHTS_EVIDENCE_OPTION => array( '2026-10' => array( 'openai' => $prev( array( 'reads' => 60, 'train' => 60, 'train_credited' => 60 ) ) ) ) ), $read( $mixed ) );
$r = sn_rights_evidence_run( $now );
ok( '' === $r['error'] && array() === sn_rights_evidence_held() && array() === sn_rights_evidence_hold_reasons() && ! isset( $record()['crawling']['train_swing'] ), 'C1 a swing only in impostor reads (claimed 60 to 470, credited 60 to 70) holds nothing and states nothing: ' . json_encode( $r ) );
$boot( array( SN_RIGHTS_EVIDENCE_OPTION => array( '2026-10' => array( 'openai' => $prev( array( 'reads' => 60, 'train' => 60, 'train_credited' => 60 ) ) ) ) ), $read( array( $real( '2026-11-11', 241 ) ) ) );
$r     = sn_rights_evidence_run( $now );
$swing = 'openai credited crawling.train moved from 60 in 2026-10 to 241, more than 3x';
ok( '' === $r['error'] && array() === sn_rights_evidence_held() && $swing === ( $record()['crawling']['train_swing'] ?? null ) && $swing === ( $stored()['summary']['train_swing'] ?? null ), 'C2 a swing that survives crediting is stated in the record and the summary, and holds nothing: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );
$canonical = (string) $stored()['canonical'];
$r         = sn_rights_evidence_run( $now + $W );
ok( 1 === $r['posted'] && $canonical === ( $GLOBALS['__k']['posts'][0]['canonical'] ?? null ), 'C3 and it posts once its review window has passed, with nobody lifting anything' );

// D: the previous month kept no credited count (every record posted before this rule).
$october = array_merge( re_rotator( '2026-10-12', 2215 ), array( $real( '2026-10-13', 60 ), $real( '2026-11-11', 70 ) ) );
$old     = array( SN_RIGHTS_EVIDENCE_OPTION => array( '2026-10' => array( 'openai' => $prev( array( 'reads' => 2275, 'train' => 2275 ) ) ) ) );
$boot( $old, $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
sn_rights_evidence_run( $now );
ok( in_array( array( 71, 'aggregate' ), $GLOBALS['__k']['fetch'], true ) && ! isset( $record()['crawling']['train_swing'] ), 'D1 October is re-read from the sensor (71 days) and credited: 60 to 70 is no swing, though the claimed 2275 to 70 is' );
$boot( $old, $read( array( $real( '2026-11-11', 241 ) ) ), array( 71 => $read( $october ) ) );
sn_rights_evidence_run( $now );
ok( 'openai credited crawling.train moved from 60 in 2026-10 to 241, more than 3x; the 2026-10 count was re-read from the sensor, its record carries the claimed count 2275' === ( $record()['crawling']['train_swing'] ?? null ), 'D2 a re-read count says it was re-read: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );
$cut = $read( array_merge( re_rotator( '2026-10-12', 2215 ), array( $real( '2026-10-31', 60 ) ) ), true );
$boot( $old, $read( array( $real( '2026-11-11', 241 ) ) ), array( 71 => $cut, 41 => $cut ) ); // 41: the read from October 31 on.
sn_rights_evidence_run( $now );
ok( 'openai claimed crawling.train moved from 2275 in 2026-10 to 241, more than 3x; no credited count for 2026-10 was kept or could be re-read, so the claimed counts are compared' === ( $record()['crawling']['train_swing'] ?? null ), 'D3 a re-read cut off inside October is not used: claimed against claimed, and the record says so: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );

// E: a sensor fault never posts, and its hold clears itself when a later read covers the month.
$boot( array(), $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ) ), true ) );
$r   = sn_rights_evidence_run( $now );
$why = sn_rights_evidence_hold_reasons();
ok( 0 === $r['composed'] && array( '2026-11' ) === sn_rights_evidence_held() && str_contains( implode( ' ', $why['2026-11'] ?? array() ), 'truncated' ) && array() === $stored() && 'rule' === sn_rights_evidence_hold_by( '2026-11' ), 'E1 an aggregate read cut off on the month\'s last day composes nothing and holds the month, by the rule, with the reason: ' . json_encode( $why ) );
$r = sn_rights_evidence_run( $now + $W );
ok( 0 === $r['posted'] && array() === $GLOBALS['__k']['posts'] && array( '2026-11' ) === sn_rights_evidence_held() && $why === sn_rights_evidence_hold_reasons(), 'E2 and it stays held while the read stays cut off: nothing posts, the reason is as it was' );
$GLOBALS['__k']['aggregate'] = $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ) ) );
$later = $now + $W + DAY_IN_SECONDS;
$r     = sn_rights_evidence_run( $later );
ok( 1 === $r['composed'] && $r['ok'] && array() === sn_rights_evidence_held() && array() === sn_rights_evidence_hold_reasons() && '' === sn_rights_evidence_hold_by( '2026-11' ) && $later + $W === ( $stored()['review_until'] ?? null ) && array() === $GLOBALS['__k']['posts'], 'E4 a later pass that reads the month completely releases the rule\'s hold with no Lift and composes into a new window: ' . json_encode( $r ) );
$r = sn_rights_evidence_run( $later + $W );
ok( 1 === $r['posted'] && 75 === ( json_decode( (string) ( $GLOBALS['__k']['posts'][0]['canonical'] ?? '{}' ), true )['crawling']['train_credited'] ?? null ), 'E5 and it posts when that window ends' );
$boot( array(), $read( array( $real( '2026-11-11', 70 ) ) ) );
$GLOBALS['__k']['rights'] = array( 'ok' => true, 'truncated' => true, 'rows' => array( array( 'family' => 'openai', 'observed_at' => '2026-11-05T00:00:00Z', 'path' => '/license.xml', 'hits' => 1, 'purpose' => 'train' ) ) );
$r = sn_rights_evidence_run( $now );
ok( 1 === $r['composed'] && array() === sn_rights_evidence_held() && false === $record()['rights_reads']['complete'] && true === $record()['crawling']['complete'] && 70 === $record()['crawling']['train_credited'], 'E3 a rights stream at its cap is no fault: the record says rights_reads.complete false, as before, and the crawling counts are whole: ' . json_encode( $r ) );

// F: a month a rule holds is worked again; an unmarked hold is the owner's.
$jump = 'openai crawling.train moved from 2275 in 2026-10 to 182, more than 3x';
$held = static fn( array $reasons, array $by = array( '2026-11' => 'rule' ) ) => $old + array( 'sn_rights_evidence_hold_by' => $by, 'sn_rights_evidence_hold' => array( '2026-11' ), 'sn_rights_evidence_backlog' => array( '2026-11' ), 'sn_rights_evidence_hold_reasons' => $reasons ? array( '2026-11' => $reasons ) : array() );
$bytes = static fn( $c ) => array( 'uuid' => 'u', 'content_hash' => 'h', 'canonical' => $c, 'status' => 'composed', 'ledger_path' => '', 'at' => 1, 'review_until' => $now - 9 * DAY_IN_SECONDS, 'summary' => array( 'reads' => 887, 'train' => 182 ), 'error' => '' );
$with  = static function ( array $opt, array $families = array( 'openai' ) ) use ( $bytes ) {
	foreach ( $families as $family ) { $opt[ SN_RIGHTS_EVIDENCE_OPTION ]['2026-11'][ $family ] = $bytes( '{"old":1}' ); }
	return $opt;
};
ok( 'rule' === ( $boot( $with( $held( array( $jump ) ) ), $read( array() ) ) ?? sn_rights_evidence_hold_by( '2026-11' ) ) && 'owner' === ( $boot( $with( $held( array(), array() ) ), $read( array() ) ) ?? sn_rights_evidence_hold_by( '2026-11' ) ) && 'owner' === ( $boot( $with( $held( array( $jump ), array() ) ), $read( array() ) ) ?? sn_rights_evidence_hold_by( '2026-11' ) ) && '' === sn_rights_evidence_hold_by( '2026-10' ), 'F0 a hold marked rule is the rule\'s; a hold with no mark is the owner\'s, with or without a reason; a month not held has none' );
$boot( $with( $held( array( $jump ) ) ), $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
$r = sn_rights_evidence_run( $now );
ok( array() === $GLOBALS['__k']['posts'] && $r['ok'] && array() === sn_rights_evidence_held() && array() === sn_rights_evidence_hold_reasons() && 70 === ( $stored()['summary']['train_credited'] ?? null ) && $now + $W === ( $stored()['review_until'] ?? null ) && ! isset( $record()['crawling']['train_swing'] ) && 1 === count( array_filter( $GLOBALS['__k']['fetch'], static fn( $c ) => array( 40, 'aggregate' ) === $c ) ), 'F1 the old jump hold is released, the bytes composed under the old rule are never sent, and the month is recomposed into a fresh window from one read: ' . json_encode( $r ) );
$r = sn_rights_evidence_run( $now + $W );
ok( 1 === $r['posted'] && 70 === ( json_decode( (string) ( $GLOBALS['__k']['posts'][0]['canonical'] ?? '{}' ), true )['crawling']['train_credited'] ?? null ) && array() === sn_rights_evidence_backlog(), 'F2 then posts on its own and leaves the backlog: ' . json_encode( $r ) );
foreach ( array( 'the owner\'s own hold' => array(), 'an unmarked hold with a reason' => array( $jump ) ) as $case => $reasons ) {
	$boot( $with( $held( $reasons, array() ) ), $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
	sn_rights_evidence_run( $now );
	sn_rights_evidence_run( $now + $W );
	ok( array( '2026-11' ) === sn_rights_evidence_held() && '{"old":1}' === ( $stored()['canonical'] ?? null ) && array() === $GLOBALS['__k']['posts'], "F3 $case still holds: nothing released, nothing recomposed, nothing posted" );
}
// Who placed a hold is stored, not read off the reason: the owner's outranks a rule's, whichever came first.
foreach ( array( 'the owner holds, then a rule adds a reason' => array( '', 'sensor: timeout' ), 'a rule holds, then the owner does' => array( 'sensor: timeout', '' ) ) as $case => $order ) {
	$boot( $with( $old ), $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
	foreach ( $order as $reason ) { sn_rights_evidence_hold_month( '2026-11', $reason ); }
	sn_rights_evidence_run( $now );
	ok( 'owner' === sn_rights_evidence_hold_by( '2026-11' ) && array( '2026-11' ) === sn_rights_evidence_held() && '{"old":1}' === ( $stored()['canonical'] ?? null ), "F3b $case: the owner's, and only a Lift releases it" );
}
$boot( $with( $old ), $read( array( $real( '2026-11-11', 70 ) ) ) );
sn_rights_evidence_hold_month( '2026-11', 'the worker refused openai: crawling: x', 'worker' );
sn_rights_evidence_run( $now );
ok( 'worker' === sn_rights_evidence_hold_by( '2026-11' ) && array( '2026-11' ) === sn_rights_evidence_held(), 'F3c a hold the worker\'s refusal placed is not released by a re-read: the bytes were wrong, not the read' );
sn_rights_evidence_release_hold( '2026-11' );
ok( array() === sn_rights_evidence_held() && array() === sn_rights_evidence_hold_reasons() && '' === sn_rights_evidence_hold_by( '2026-11' ) && array() === get_option( 'sn_rights_evidence_hold_by' ), 'F3d a release takes the month off the hold with its reasons and its mark' );
// Atomic: when the replacement does not compose, the old records and the old hold are exactly as they were.
$before = $with( $held( array( $jump ) ) );
$boot( $before, $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ) ), true ) );
$r = sn_rights_evidence_run( $now );
ok( str_contains( $r['error'], 'truncated' ) && $before[ SN_RIGHTS_EVIDENCE_OPTION ] === sn_rights_evidence_data() && array( '2026-11' ) === sn_rights_evidence_held() && array( '2026-11' => array( $jump ) ) === sn_rights_evidence_hold_reasons(), 'F4 a read that does not cover the month changes nothing: the stored records, the hold and its reasons are as they were: ' . json_encode( $r ) );
$before = $with( $held( array( $jump ) ), array( 'openai', 'anthropic' ) );
$boot( $before, $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
sn_rights_evidence_run( $now );
$why = sn_rights_evidence_hold_reasons()['2026-11'] ?? array();
ok( $before[ SN_RIGHTS_EVIDENCE_OPTION ] === sn_rights_evidence_data() && array( '2026-11' ) === sn_rights_evidence_held() && 'rule' === sn_rights_evidence_hold_by( '2026-11' ) && array( $jump, 'the sensor no longer lists anthropic for 2026-11, so its stored record has no replacement and the month stays held; lift to post what is stored' ) === $why, 'F5 a read that no longer shows a family with stored bytes replaces nothing, and the hold says so in words the watch carries: ' . json_encode( $why ) );
sn_rights_evidence_run( $now + DAY_IN_SECONDS );
ok( $why === ( sn_rights_evidence_hold_reasons()['2026-11'] ?? array() ) && 'rule' === sn_rights_evidence_hold_by( '2026-11' ), 'F5b said once, and the hold is still the rule\'s' );

// The cut-off edge, both sides: oldest first, so a cut read covers the month only when it reaches a later day.
$boot( array(), $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ), $real( '2026-12-01', 1 ) ), true ) );
$r = sn_rights_evidence_run( $now );
ok( 1 === $r['composed'] && array() === sn_rights_evidence_held() && true === $record()['crawling']['complete'] && 75 === $record()['crawling']['train'], 'E6 a truncated read whose last row is after the month\'s last day composes the month as complete (E1 is the other side: a last row ON that day holds)' );

// G: a read cut off inside the month goes on from its last day, in shorter windows (40 days, then 27 from 14 November, then 17 from the 24th).
$aggs   = static fn() => array_values( array_filter( $GLOBALS['__k']['fetch'], static fn( $f ) => 'aggregate' === $f[1] ) );
$pieces = array(
	40 => $read( array( $real( '2026-10-31', 1000 ), $real( '2026-11-01', 10 ), $real( '2026-11-14', 3 ) ), true ),
	27 => $read( array( $real( '2026-11-12', 900 ), $real( '2026-11-14', 20 ), $real( '2026-11-24', 4 ) ), true ),
	17 => $read( array( $real( '2026-11-23', 800 ), $real( '2026-11-24', 40 ), $real( '2026-11-30', 5 ) ) ),
);
$boot( array(), array(), $pieces );
$r = sn_rights_evidence_run( $now );
ok( 1 === $r['composed'] && array( array( 40, 'aggregate' ), array( 27, 'aggregate' ), array( 17, 'aggregate' ) ) === $aggs() && true === $record()['crawling']['complete'], 'G1 three pieces cover the month and it composes as complete: ' . json_encode( array( $r['error'], $aggs() ) ) );
ok( 75 === ( $record()['crawling']['train'] ?? null ), 'G2 each day is counted once, from the piece that holds all of it (10 + 20 + 40 + 5): ' . json_encode( $record()['crawling']['train'] ?? null ) );
$boot( array(), array(), array( 27 => array( 'ok' => false, 'error' => 'http_503' ) ) + $pieces );
$r = sn_rights_evidence_run( $now );
ok( 0 === $r['composed'] && str_contains( $r['error'], 'http_503' ) && array( '2026-11' ) === sn_rights_evidence_held(), 'G3 a piece that fails composes nothing and gives its reason' );
$boot( array(), array(), array( 17 => $read( array( $real( '2026-11-24', 4 ) ), true ) ) + $pieces );
$r = sn_rights_evidence_run( $now );
ok( 0 === $r['composed'] && 3 === count( $aggs() ) && str_contains( $r['error'], 'truncated' ), 'G4 a day too long for one read ends it: the month is held, with the reason' );
$days = array();
for ( $d = 1; $d <= 30; $d++ ) { $days[ sn_rights_evidence_read_days( sprintf( '2026-11-%02d', $d ), $now ) ] = $read( array( $real( sprintf( '2026-11-%02d', $d ), 1 ), $real( sprintf( '2026-11-%02d', min( 30, $d + 1 ) ), 1 ) ), true ); }
$boot( array(), array(), $days );
$r = sn_rights_evidence_run( $now );
ok( 0 === $r['composed'] && 8 === count( $aggs() ), 'G5 eight pieces at most in one pass: ' . count( $aggs() ) );
$boot( $old, $read( array( $real( '2026-11-11', 241 ) ) ), array( 71 => $read( array_merge( re_rotator( '2026-10-12', 2215 ), array( $real( '2026-10-13', 5 ) ) ), true ), 59 => $read( array( $real( '2026-10-13', 60 ), $real( '2026-11-02', 1 ) ), true ) ) );
sn_rights_evidence_run( $now );
ok( str_starts_with( (string) ( $record()['crawling']['train_swing'] ?? '' ), 'openai credited crawling.train moved from 60 in 2026-10 to 241' ), 'G6 the previous month is re-read in pieces too: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );

// H: the swap survives an interruption, and the owner's Hold landing mid-pass.
$two   = static fn() => $with( $held( array( $jump ) ), array( 'openai', 'anthropic' ) );
$fresh = $read( array( $real( '2026-11-11', 70 ), re_row( 'anthropic', '2026-11-12', 30, array( 'verified_bot' => 'AI Crawler', 'network' => 'Anthropic' ) ) ) );
$safe  = static function () use ( $now ) { // Held, or nothing of the month is old: an old record is never left free to post.
	$old_left = array_filter( (array) ( sn_rights_evidence_data()['2026-11'] ?? array() ), static fn( $e ) => '{"old":1}' === ( $e['canonical'] ?? '' ) );
	return in_array( '2026-11', sn_rights_evidence_held(), true ) || ! $old_left;
};
$broke = array();
for ( $n = 1; $n <= 8; $n++ ) { // The pass dies at its n-th write, wherever that falls.
	$boot( $two(), $fresh );
	$k = 0;
	$GLOBALS['__k']['on_update'] = static function () use ( &$k, $n ) { if ( ++$k === $n ) { throw new RuntimeException( 'died' ); } return true; };
	try { sn_rights_evidence_run( $now ); } catch ( RuntimeException $e ) { unset( $e ); }
	unset( $GLOBALS['__k']['on_update'] );
	$GLOBALS['__k']['transients'] = array(); // the dead pass's lock, expired
	$was_safe = $safe();
	sn_rights_evidence_run( $now + DAY_IN_SECONDS );
	if ( ! $was_safe || $GLOBALS['__k']['posts'] ) { $broke[] = $n; }
}
ok( array() === $broke, 'H1 a pass that dies at any write leaves the month held or wholly replaced, and the next pass posts nothing: broke at write ' . implode( ',', $broke ) );
$boot( $two(), $fresh );
$GLOBALS['__k']['on_update'] = static fn( $key ) => SN_RIGHTS_EVIDENCE_OPTION !== $key; // the records' write does not land
sn_rights_evidence_run( $now );
$r = sn_rights_evidence_run( $now + $W );
ok( array( '2026-11' ) === sn_rights_evidence_held() && '{"old":1}' === $stored()['canonical'] && array() === $GLOBALS['__k']['posts'], 'H2 when the records\' write does not land the hold is not released: the old records stay held and nothing posts' );
$boot( $two(), $fresh );
$GLOBALS['__k']['on_fetch'] = static function () { $GLOBALS['__k']['opt']['sn_rights_evidence_hold_by'] = array( '2026-11' => 'owner' ); }; // the owner's Hold lands during the sensor read
sn_rights_evidence_run( $now );
unset( $GLOBALS['__k']['on_fetch'] );
$r = sn_rights_evidence_run( $now + $W );
ok( array( '2026-11' ) === sn_rights_evidence_held() && 'owner' === sn_rights_evidence_hold_by( '2026-11' ) && array() === $GLOBALS['__k']['posts'] && 0 === $r['posted'], 'H3 a hold the owner takes while the sensor is read is not released by that pass: still held, the owner\'s, nothing posts' );

// G: the two paths the cases above do not walk.
$jan = strtotime( '2027-01-05T22:00:00Z' ); // The current month is December; November is a backlog month, 66 days of read.
$boot( $with( $held( array( $jump ) ) ), $read( array( $real( '2026-11-11', 70 ), $real( '2026-12-11', 9 ) ) ) );
$r = sn_rights_evidence_run( $jan );
ok( '2026-11' === $r['month'] && 1 === $r['composed'] && array() === sn_rights_evidence_held() && $jan + $W === ( $stored()['review_until'] ?? null ), 'G1 a rule-held month that is no longer the current one is still worked from the backlog and released: ' . json_encode( $r ) );
$boot( array(), $read( array( $real( '2026-11-11', 70 ) ) ) );
sn_rights_evidence_run( $now );
$GLOBALS['__k']['reply'] = array( 'code' => 422, 'body' => json_encode( array( 'ok' => false, 'error' => 'rights-evidence refused', 'divergences' => array( array( 'crawling', 'x' ) ) ) ) );
$r = sn_rights_evidence_run( $now + $W );
unset( $GLOBALS['__k']['reply'] );
$r2 = sn_rights_evidence_run( $now + $W + DAY_IN_SECONDS );
ok( 1 === $r['refused'] && 'worker' === sn_rights_evidence_hold_by( '2026-11' ) && 1 === $r2['composed'] && array( '2026-11' ) === sn_rights_evidence_held() && 1 === count( $GLOBALS['__k']['posts'] ), 'G2 a worker refusal holds as the worker: the family is recomposed, and no pass releases the hold or sends again: ' . json_encode( $r2 ) );

echo "Result: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
