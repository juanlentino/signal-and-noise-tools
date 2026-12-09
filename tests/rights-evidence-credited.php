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
ok( '' === $r['error'] && array() === sn_rights_evidence_held( false ) && array() === sn_rights_evidence_hold_reasons() && ! isset( $record()['crawling']['train_swing'] ), 'C1 a swing only in impostor reads (claimed 60 to 470, credited 60 to 70) holds nothing and states nothing: ' . json_encode( $r ) );
$boot( array( SN_RIGHTS_EVIDENCE_OPTION => array( '2026-10' => array( 'openai' => $prev( array( 'reads' => 60, 'train' => 60, 'train_credited' => 60 ) ) ) ) ), $read( array( $real( '2026-11-11', 241 ) ) ) );
$r     = sn_rights_evidence_run( $now );
$swing = 'openai credited crawling.train moved from 60 in 2026-10 to 241, more than 3x';
ok( '' === $r['error'] && array() === sn_rights_evidence_held( false ) && $swing === ( $record()['crawling']['train_swing'] ?? null ) && $swing === ( $stored()['summary']['train_swing'] ?? null ), 'C2 a swing that survives crediting is stated in the record and the summary, and holds nothing: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );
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
$boot( $old, $read( array( $real( '2026-11-11', 241 ) ) ), array( 71 => $cut ) );
sn_rights_evidence_run( $now );
ok( 'openai claimed crawling.train moved from 2275 in 2026-10 to 241, more than 3x; no credited count for 2026-10 was kept or could be re-read, so the claimed counts are compared' === ( $record()['crawling']['train_swing'] ?? null ), 'D3 a re-read cut off inside October is not used: claimed against claimed, and the record says so: ' . json_encode( $record()['crawling']['train_swing'] ?? null ) );

// E: a sensor fault never posts.
$boot( array(), $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ) ), true ) );
$r   = sn_rights_evidence_run( $now );
$why = implode( ' ', sn_rights_evidence_hold_reasons()['2026-11'] ?? array() );
ok( 0 === $r['composed'] && array( '2026-11' ) === sn_rights_evidence_held( false ) && str_contains( $why, 'truncated' ) && array() === $stored(), 'E1 an aggregate read cut off on the month\'s last day composes nothing and holds the month, with the reason: ' . $why );
$r = sn_rights_evidence_run( $now + $W );
ok( 0 === $r['posted'] && array() === $GLOBALS['__k']['posts'] && array( '2026-11' ) === sn_rights_evidence_held( false ), 'E2 and it stays held: nothing posts when a window would have ended' );
$boot( array(), $read( array( $real( '2026-11-11', 70 ) ) ) );
$GLOBALS['__k']['rights'] = array( 'ok' => true, 'truncated' => true, 'rows' => array( array( 'family' => 'openai', 'observed_at' => '2026-11-05T00:00:00Z', 'path' => '/license.xml', 'hits' => 1, 'purpose' => 'train' ) ) );
sn_rights_evidence_run( $now );
$why = implode( ' ', sn_rights_evidence_hold_reasons()['2026-11'] ?? array() );
ok( array( '2026-11' ) === sn_rights_evidence_held( false ) && str_contains( $why, 'rights stream' ) && str_contains( $why, 'truncated' ) && array() === $stored(), 'E3 a rights stream cut off inside the month holds it too: ' . $why );

// F: a month the old rule held (November 2026 as the live site stores it) is worked again.
$jump = 'openai crawling.train moved from 2275 in 2026-10 to 182, more than 3x';
$held = static fn( array $reasons ) => $old + array( 'sn_rights_evidence_hold' => array( '2026-11' ), 'sn_rights_evidence_backlog' => array( '2026-11' ), 'sn_rights_evidence_hold_reasons' => $reasons ? array( '2026-11' => $reasons ) : array() );
$with = static function ( array $opt ) use ( $now ) {
	$opt[ SN_RIGHTS_EVIDENCE_OPTION ]['2026-11'] = array( 'openai' => array( 'uuid' => 'u', 'content_hash' => 'h', 'canonical' => '{"old":1}', 'status' => 'composed', 'ledger_path' => '', 'at' => 1, 'review_until' => $now - 9 * DAY_IN_SECONDS, 'summary' => array( 'reads' => 887, 'train' => 182 ), 'error' => '' ) );
	return $opt;
};
$boot( $with( $held( array( $jump ) ) ), $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
$r = sn_rights_evidence_run( $now );
ok( array() === $GLOBALS['__k']['posts'] && array() === sn_rights_evidence_held( false ) && array() === sn_rights_evidence_hold_reasons() && 70 === ( $stored()['summary']['train_credited'] ?? null ) && $now + $W === ( $stored()['review_until'] ?? null ) && ! isset( $record()['crawling']['train_swing'] ), 'F1 the old jump hold is released, the bytes composed under the old rule are never sent, and the month is recomposed into a fresh window: ' . json_encode( $r ) );
$r = sn_rights_evidence_run( $now + $W );
ok( 1 === $r['posted'] && 70 === ( json_decode( (string) ( $GLOBALS['__k']['posts'][0]['canonical'] ?? '{}' ), true )['crawling']['train_credited'] ?? null ) && array() === sn_rights_evidence_backlog(), 'F2 then posts on its own and leaves the backlog: ' . json_encode( $r ) );
foreach ( array( 'the owner\'s own hold' => array(), 'a hold with another reason' => array( $jump, 'the worker refused openai: crawling: x' ) ) as $case => $reasons ) {
	$boot( $with( $held( $reasons ) ), $read( array( $real( '2026-11-11', 70 ) ) ), array( 71 => $read( $october ) ) );
	sn_rights_evidence_run( $now );
	sn_rights_evidence_run( $now + $W );
	ok( array( '2026-11' ) === sn_rights_evidence_held( false ) && '{"old":1}' === ( $stored()['canonical'] ?? null ) && array() === $GLOBALS['__k']['posts'], "F3 $case still holds: nothing released, nothing recomposed, nothing posted" );
}
$boot( $with( $held( array( $jump ) ) ), $read( array( $real( '2026-11-11', 70 ), $real( '2026-11-30', 5 ) ), true ) );
sn_rights_evidence_run( $now );
ok( array( '2026-11' ) === sn_rights_evidence_held( false ) && '{"old":1}' === ( $stored()['canonical'] ?? null ), 'F4 a read that does not cover the month releases nothing: the stored bytes are kept until it can be recomposed' );

echo "Result: $pass passed, $fail failed.\n";
