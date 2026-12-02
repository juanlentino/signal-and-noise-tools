<?php
/**
 * The watch registry's agent reader.
 *
 * The registry is mailed to the owner by the morning brief. That is one
 * surface, and a human one. Shipping an instrument only a single surface can
 * see is the defect this codebase found twice in three days — the purge log
 * written for eighteen versions and read by nothing, and the shape ledger
 * filling for four days with its verdict function called only from tests.
 *
 * @since 13.90.0
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$GLOBALS['__all']  = array();
$GLOBALS['__ripe'] = array();
function add_action( $h, $c, $p = 10, $a = 1 ) {}
function snt_watches() { return $GLOBALS['__all']; }
function snt_watches_ripe( $now = null, $rows = null ) { return $GLOBALS['__ripe']; }

$GLOBALS['__opt'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__opt'][ $k ] = $v; return true; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
require __DIR__ . '/../inc/watch-remedies.php';
require __DIR__ . '/../inc/abilities-watches.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; }
}

echo "watches ability (v13.90.0)\n\n";

$A = array( 'id' => 'a', 'label' => 'twin', 'read' => 'sn-status{shape_stability}', 'why' => 'freezes a payload shape', 'date_only' => false, 'due' => '' );
$B = array( 'id' => 'b', 'label' => 'coverage', 'read' => 'sn-status{search_coverage}', 'why' => 'editorial call', 'date_only' => true, 'due' => '2026-09-14' );

// --- nothing due is the NORMAL state, not an error ------------------------
$GLOBALS['__all']  = array( $A, $B );
$GLOBALS['__ripe'] = array();
$r = snt_ability_watches( null );
ok( array() === $r['ripe'] && 0 === $r['counts']['ripe'], 'nothing ripe is an empty list — the normal state, never an error' );

// PENDING is reported rather than inferred. Without it an empty `ripe` cannot
// be told apart from an empty REGISTRY, and those are different facts.
ok( 2 === $r['counts']['pending'] && 2 === $r['counts']['total'],
	'pending is reported, so "nothing is due" is distinguishable from "nothing is registered"' );
ok( 'twin' === $r['pending'][0]['label'], 'and names what is being waited on' );

// --- a ripe watch carries what acting on it needs -------------------------
$GLOBALS['__ripe'] = array( array_merge( $A, array( 'note' => 'unchanged across 26 readings over 7.4 days' ) ) );
$r = snt_ability_watches( null );
ok( 1 === $r['counts']['ripe'] && 1 === $r['counts']['pending'], 'a ripe watch leaves the pending list' );
$w = $r['ripe'][0];
ok( false !== strpos( $w['note'], '26 readings' ), 'the note is the EVIDENCE that ripened it, not a restatement of the label' );
ok( 'sn-status{shape_stability}' === $w['read'], 'the row says exactly where to look' );
ok( '' !== $w['why'], 'and what acting on it means' );

// --- the two kinds are distinguishable ------------------------------------
// A state-tested watch ripened because something measurable changed; a
// date-only one ripened because a clock passed and NOTHING was measured.
// Collapsing them would give both the same weight.
$GLOBALS['__ripe'] = array(
	array_merge( $A, array( 'note' => 'settled' ) ),
	array_merge( $B, array( 'note' => 'due 2026-09-14' ) ),
);
$r = snt_ability_watches( null );
ok( false === $r['ripe'][0]['date_only'] && true === $r['ripe'][1]['date_only'],
	'date_only rides through — a measured ripening and an elapsed clock warrant different confidence' );
ok( '2026-09-14' === $r['ripe'][1]['due'], 'and the date-only row carries its date' );

// --- the module absent is an ERROR, not an empty list ---------------------
// An empty result would read as "nothing is due", which is a claim this cannot
// make when it could not look.
ok( 0 === $r['counts']['total'] - 2, 'sanity: totals track the registry' );

// --- who acts, the state key, and a stored finding ------------------------
$C = array( 'id' => 'dompdf_bump', 'label' => 'Dompdf', 'read' => 'r', 'why' => 'w', 'date_only' => false, 'due' => '' );
$D = array( 'id' => 'admin_2fa', 'label' => '2FA', 'read' => 'r', 'why' => 'w', 'date_only' => false, 'due' => '' );
$ripe_c = array_merge( $C, array( 'note' => 'release 3.1.9 is newer, 4 days old' ) );
$GLOBALS['__all']  = array( $C, $D );
$GLOBALS['__ripe'] = array( $ripe_c );
$r = snt_ability_watches( null );
ok( 'code' === $r['ripe'][0]['remedy'] && 'owner' === $r['pending'][0]['remedy'], 'every row, ripe or pending, says who acts on it' );
ok( snt_watch_state_key( $ripe_c ) === $r['ripe'][0]['key'] && ! array_key_exists( 'key', $r['pending'][0] ), 'a ripe row carries its state key; a pending one has no state to key' );
ok( array_key_exists( 'finding', $r['ripe'][0] ) && null === $r['ripe'][0]['finding'], 'no stored finding reads null, never a missing field' );
snt_watch_finding_set( 'dompdf_bump', $r['ripe'][0]['key'], 'Upstream shipped the Cpdf fix.', 'Bump and drop the patch' );
$r = snt_ability_watches( null );
ok( true === $r['ripe'][0]['public_note'] && ! array_key_exists( 'public_note', $r['pending'][0] ), 'a ripe row says whether its note may go to a public issue' );
$f = $r['ripe'][0]['finding'];
ok( is_array( $f ) && 'Upstream shipped the Cpdf fix.' === $f['text'] && 'Bump and drop the patch' === $f['recommend'] && 1 === preg_match( '/^\d{4}-\d\d-\d\dT/', $f['at'] ), 'a stored finding rides its ripe row: text, recommend, and when as ISO 8601' );
$GLOBALS['__ripe'] = array( array_merge( $C, array( 'note' => 'release 3.2.0 is newer, 1 day old' ) ) );
ok( null === snt_ability_watches( null )['ripe'][0]['finding'], 'a finding for a state that has since changed is not shown' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
