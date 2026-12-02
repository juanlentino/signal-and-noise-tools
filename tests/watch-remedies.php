<?php
/**
 * Watch remedies (inc/watch-remedies.php): who acts on a ripe watch, the
 * stable key of one ripe state, and the finding an agent stores against it.
 *
 * Run: php tests/watch-remedies.php
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

$GLOBALS['__opt']      = array();
$GLOBALS['__autoload'] = array();
function get_option( $k, $d = false ) { return $GLOBALS['__opt'][ $k ] ?? $d; }
function update_option( $k, $v, $autoload = null ) { $GLOBALS['__opt'][ $k ] = $v; $GLOBALS['__autoload'][ $k ] = $autoload; return true; }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/\s+/', ' ', strip_tags( (string) $s ) ) ); }
function did_action( $h ) { return 0; }

require __DIR__ . '/../inc/watches.php';
require __DIR__ . '/../inc/watch-remedies.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) {
	global $pass, $fail;
	if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; }
}

echo "watch remedies\n\n";

// --- every registered watch chooses its remedy ----------------------------
$ids     = array_column( snt_watches(), 'id' );
$missing = array_values( array_diff( $ids, array_keys( SNT_WATCH_REMEDIES ) ) );
ok( array() === $missing, 'every registered watch names its remedy in SNT_WATCH_REMEDIES' . ( $missing ? '; missing: ' . implode( ', ', $missing ) : '' ) );
$gone = array_values( array_diff( array_keys( SNT_WATCH_REMEDIES ), $ids ) );
ok( array() === $gone, 'and the map names no watch that is not registered' . ( $gone ? '; left over: ' . implode( ', ', $gone ) : '' ) );
ok( array() === array_diff( array_values( SNT_WATCH_REMEDIES ), array( 'code', 'diagnose', 'owner' ) ), 'a remedy is code, diagnose or owner, nothing else' );
ok( 'code' === snt_watch_remedy( 'dompdf_bump' ) && 'code' === snt_watch_remedy( 'connector_key_wipe_65551' ), 'a repo change is code' );
foreach ( array( 'app_passwords', 'admin_2fa', 'public_username', 'login_door_leak' ) as $id ) {
	ok( 'owner' === snt_watch_remedy( $id ), "account security stays with the owner: $id" );
}
ok( 'diagnose' === snt_watch_remedy( 'rights_evidence_review' ) && 'diagnose' === snt_watch_remedy( 'index_gap' ), 'the rest is diagnose' );
ok( 'diagnose' === snt_watch_remedy( 'no_such_watch' ), 'an unknown id reads diagnose, never code' );

// --- the state key ---------------------------------------------------------
$a = array( 'id' => 'x', 'note' => '/services/music (Discovered, 25 days since publish); slowest 20h ago; 3 hours ago' );
$b = array( 'id' => 'x', 'note' => '/services/music (Discovered, 26 days since publish); slowest 21h ago; 1 hour ago' );
ok( snt_watch_state_key( $a ) === snt_watch_state_key( $b ), 'a day or hour counter moving does not change the key' );
ok( snt_watch_state_key( $a ) !== snt_watch_state_key( array( 'id' => 'x', 'note' => str_replace( '/services/music', '/services/consulting', $a['note'] ) ) ), 'a different subject does' );
ok( snt_watch_state_key( $a ) !== snt_watch_state_key( array( 'id' => 'y', 'note' => $a['note'] ) ), 'and so does a different watch' );
$m10 = array( 'id' => 'r', 'note' => '2026-10 held: anthropic moved from 2275 to 525' );
$m11 = array( 'id' => 'r', 'note' => '2026-11 held: anthropic moved from 2275 to 525' );
ok( snt_watch_state_key( $m10 ) !== snt_watch_state_key( $m11 ), 'a figure that is not a counter (a month, a count) is part of the state' );
$k1 = array( 'id' => 'x', 'note' => 'one thing', 'key' => '/a|/b' );
$k2 = array( 'id' => 'x', 'note' => 'another thing entirely', 'key' => '/a|/b' );
ok( snt_watch_state_key( $k1 ) === snt_watch_state_key( $k2 ) && snt_watch_state_key( $k1 ) !== snt_watch_state_key( array( 'id' => 'x', 'note' => 'one thing' ) ), 'a key the ripe callback returned wins over the note' );
ok( 1 === preg_match( '/^x:[0-9a-f]{12}$/', snt_watch_state_key( $k1 ) ), 'the key is the id and a short hash' );

// snt_watches_ripe() keeps a verdict's key.
function t_ripe_keyed( $w, $now ) { return array( 'ripe' => true, 'note' => 'n', 'key' => 'K' ); }
function t_ripe_plain( $w, $now ) { return array( 'ripe' => true, 'note' => 'n' ); }
$rows = snt_watches_ripe( 1, array(
	array( 'id' => 'k', 'label' => 'k', 'date_only' => false, 'due' => '', 'ripe' => 't_ripe_keyed' ),
	array( 'id' => 'p', 'label' => 'p', 'date_only' => false, 'due' => '', 'ripe' => 't_ripe_plain' ),
) );
ok( 'K' === ( $rows[0]['key'] ?? null ) && ! isset( $rows[1]['key'] ), 'snt_watches_ripe() keeps a key the callback returned and invents none' );

// --- the finding store -----------------------------------------------------
$row = array( 'id' => 'x', 'note' => 'four pages, 25 days since publish' );
$key = snt_watch_state_key( $row );
ok( null === snt_watch_finding( $row ), 'no finding stored reads null' );
snt_watch_finding_set( 'x', $key, "Sitemap lists all four.\n<script>alert(1)</script>Linked from /services.", ' Click <b>Request indexing</b> ' );
$f = snt_watch_finding( $row );
ok( is_array( $f ) && false === strpos( $f['text'], '<' ) && false !== strpos( $f['text'], 'Linked from /services.' ), 'the text is stored plain, markup stripped' );
ok( 'Click Request indexing' === ( $f['recommend'] ?? '' ) && (int) ( $f['at'] ?? 0 ) > 0, 'with its recommendation and when it was written' );
ok( false === ( $GLOBALS['__autoload'][ SNT_WATCH_FINDINGS_OPT ] ?? null ), 'in one option that is not autoloaded' );
ok( is_array( snt_watch_finding( array( 'id' => 'x', 'note' => 'four pages, 26 days since publish' ) ) ), 'the finding still shows a day later' );
ok( null === snt_watch_finding( array( 'id' => 'x', 'note' => 'five pages, 26 days since publish' ) ), 'a finding for a state that changed is stale and not shown' );
ok( null === snt_watch_finding( array( 'id' => 'other', 'note' => $row['note'] ) ), 'nor is it shown under another watch' );
snt_watch_finding_set( 'x', $key, str_repeat( 'a', 5000 ), str_repeat( 'b', 900 ) );
$f = snt_watch_finding( $row );
ok( 2000 === strlen( $f['text'] ) && 300 === strlen( $f['recommend'] ), 'text is capped at 2000 characters and the recommendation at 300' );
snt_watch_finding_set( 'y', 'y:000000000000', 'second', '' );
ok( 2 === count( get_option( SNT_WATCH_FINDINGS_OPT ) ) && is_array( snt_watch_finding( $row ) ), 'one finding per watch, the others kept' );

// The rights note as the callback writes it: a month and counts are the state, the hours to post are a counter.
$r1 = array( 'id' => 'rights_evidence_review', 'note' => '2026-11 held: anthropic crawling.train moved from 2275 in 2026-10 to 525, more than 3x; 2026-12 posts in 20 h' );
$r2 = array( 'id' => 'rights_evidence_review', 'note' => str_replace( 'in 20 h', 'in 21 h', $r1['note'] ) );
ok( snt_watch_state_key( $r1 ) === snt_watch_state_key( $r2 ), 'a real rights note: the hours left to post do not change the key' );
ok( snt_watch_state_key( $r1 ) !== snt_watch_state_key( array( 'id' => 'rights_evidence_review', 'note' => str_replace( 'to 525', 'to 526', $r1['note'] ) ) ) && snt_watch_state_key( $r1 ) !== snt_watch_state_key( array( 'id' => 'rights_evidence_review', 'note' => str_replace( '2026-11 held', '2026-12 held', $r1['note'] ) ) ), 'its counts and its month do' );

// csp_hashes is a diagnosis, never a code change: the policy is a Cloudflare rule, and adding the hash of a script nobody recognizes is what the policy exists to prevent.
ok( 'diagnose' === snt_watch_remedy( 'csp_hashes' ), 'csp_hashes is diagnosed, not automated' );
// The watch agent's runbooks (tools/watch-agent): every one names a registered watch, and the three shared ones exist.
$books = array_map( function ( $f ) { return basename( $f, '.md' ); }, glob( __DIR__ . '/../tools/watch-agent/runbooks/*.md' ) );
$ids   = array_column( snt_watches(), 'id' );
ok( array() === array_diff( array_filter( $books, function ( $b ) { return '_' !== $b[0]; } ), $ids ), 'every runbook is named after a registered watch' );
ok( array() === array_diff( array( '_diagnose', '_code', '_cut' ), $books ) && is_file( __DIR__ . '/../tools/watch-agent/RUNBOOK.md' ), 'the main runbook and the three shared ones exist' );
foreach ( array_filter( $books, function ( $b ) { return '_' !== $b[0]; } ) as $b ) {
	if ( 'owner' === snt_watch_remedy( $b ) ) { ok( false, "an owner watch ($b) has no runbook: it is never automated" ); }
}

// A note or a why goes into a public issue only for a watch listed as public-safe, and only a code one.
foreach ( SNT_WATCH_PUBLIC_NOTES as $id ) {
	ok( 'code' === snt_watch_remedy( $id ), "a public-safe note belongs to a code watch: $id" );
}
ok( snt_watch_public_note( 'dompdf_bump' ) && ! snt_watch_public_note( 'ipv6_build_ranges' ) && ! snt_watch_public_note( 'connector_key_wipe_65551' ) && ! snt_watch_public_note( 'secrets_api_keyring_storage' ), 'an upstream version bump is public-safe; the login guard and the key stores are not' );
ok( ! snt_watch_public_note( 'index_gap' ) && ! snt_watch_public_note( 'app_passwords' ) && ! snt_watch_public_note( 'no_such_watch' ), 'a diagnose, an owner and an unknown watch are never public-safe' );

// The two code watches whose note is a sentence from a gauge key on their decision, not on its wording.
function sn_shape_stability( $subject, $now ) { return array( 'state' => 'settled', 'reason' => $GLOBALS['__shape_reason'] ); }
function snt_ipv6_criterion_stored() { return array( 'decision' => 'build_ranges', 'reason' => $GLOBALS['__ipv6_reason'] ); }
$keys = array();
foreach ( array( 'first wording, share 12.4% over 9 observations', 'second wording, share 13.1% over 11 observations' ) as $reason ) {
	$GLOBALS['__shape_reason'] = $reason;
	$GLOBALS['__ipv6_reason']  = $reason;
	$s = snt_watch_ripe_shape_settled( array(), 1 );
	$i = snt_watch_ripe_ipv6_criterion( array(), 1 );
	$keys[] = array( snt_watch_state_key( array( 'id' => 'reader_anomalies_twin' ) + $s ), snt_watch_state_key( array( 'id' => 'ipv6_build_ranges' ) + $i ) );
}
ok( $keys[0] === $keys[1], 'reader_anomalies_twin and ipv6_build_ranges keep one key while their gauge rewords its reason' );

// Every ability a runbook names is registered somewhere in inc/.
$named = array();
foreach ( array_merge( glob( __DIR__ . '/../tools/watch-agent/runbooks/*.md' ), array( __DIR__ . '/../tools/watch-agent/RUNBOOK.md' ) ) as $file ) {
	preg_match_all( '~signal-noise/[a-z0-9-]+~', (string) file_get_contents( $file ), $m );
	$named = array_merge( $named, $m[0] );
}
$src = '';
foreach ( glob( __DIR__ . '/../inc/{,*/}*.php', GLOB_BRACE ) as $file ) { $src .= file_get_contents( $file ); }
$unknown = array();
foreach ( array_unique( $named ) as $slug ) {
	if ( false === strpos( $src, "'" . $slug . "'" ) ) { $unknown[] = $slug; }
}
ok( count( array_unique( $named ) ) >= 5 && array() === $unknown, 'every ability the runbooks name is registered' . ( $unknown ? '; unknown: ' . implode( ', ', $unknown ) : '' ) );

// --- the brief's lines -----------------------------------------------------
ok( array() === snt_watch_finding_lines( null ), 'no finding, no lines' );
$lines = snt_watch_finding_lines( array( 'text' => 'Sitemap lists all four.', 'recommend' => 'Click Request indexing', 'at' => gmmktime( 12, 0, 0, 12, 2, 2026 ) ) );
ok( 2 === count( $lines ) && 'AI finding, Dec 2: Sitemap lists all four.' === $lines[0] && 'Recommended: Click Request indexing' === $lines[1], 'a finding reads as its text, marked as AI-written and dated, then the recommendation' );
ok( 1 === count( snt_watch_finding_lines( array( 'text' => 't', 'recommend' => '', 'at' => 1 ) ) ), 'no recommendation, no Recommended line' );

// --- the one-line form the Systems card and the Attention row print -------
$sr = array( 'id' => 'short', 'note' => 'a state' );
ok( '' === snt_watch_finding_short( $sr ), 'no finding, no short line' );
snt_watch_finding_set( 'short', snt_watch_state_key( $sr ), 'All four pages pass every check.', 'Request indexing for 4 pages' );
ok( 1 === preg_match( '/^AI, [A-Z][a-z]{2} \d{1,2}: Request indexing for 4 pages$/', snt_watch_finding_short( $sr ) ), 'the short line is marked AI, dated, and is the recommendation: ' . snt_watch_finding_short( $sr ) );
snt_watch_finding_set( 'short', snt_watch_state_key( $sr ), str_repeat( 'word ', 100 ), '' );
$short = snt_watch_finding_short( $sr );
ok( false !== strpos( $short, 'word word' ) && mb_strlen( $short ) <= 220 && '...' === substr( $short, -3 ), 'with no recommendation it is the start of the text, cut and marked as cut' );
ok( '' === snt_watch_finding_short( array( 'id' => 'short', 'note' => 'another state' ) ), 'a finding for a state that changed prints nothing' );

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
