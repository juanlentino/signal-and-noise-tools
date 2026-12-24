<?php
/**
 * Standalone fixture tests for inc/provenance-integrity.php (v9.80.0).
 *
 * The server-side provenance integrity sweep: the /verify page checks one
 * Note at a time, client-side, only when a reader visits — the 2026-07-21
 * flattened-content_text repair was exactly the drift class a scheduled
 * fleet self-check would have caught first. This suite drives the sweep
 * through stubbed HTTP: the clean pass, EACH failure leg of the triangle
 * (hash mismatch / twin drift / twin unreachable / ledger missing / ledger
 * hash mismatch / key mismatch), the unreachable-vs-mismatch distinction
 * (an outage is not drift), the per-run cap with oldest-checked-first
 * rotation, the durable autoload=no state option, the health-scan check
 * envelope, and the readonly status ability ([object,null] input union).
 *
 * Run: php tests/provenance-integrity.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );
define( 'SNT_PATH', dirname( __DIR__ ) . '/' );

// ── WP stubs ────────────────────────────────────────────────────────────────
$GLOBALS['__pi_actions'] = array();
function add_action( $tag, $cb = null, $prio = 10, $args = 1 ) { $GLOBALS['__pi_actions'][ $tag ][] = $cb; return true; }
function add_filter() { return true; }
function apply_filters( $tag, $value ) { return $value; }
function do_action() {}

$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_option_autoload'] = array();
function get_option( $key, $default = false ) {
	return array_key_exists( $key, $GLOBALS['__pi_options'] ) ? $GLOBALS['__pi_options'][ $key ] : $default;
}
function update_option( $key, $value, $autoload = null ) {
	$GLOBALS['__pi_options'][ $key ] = $value;
	$GLOBALS['__pi_option_autoload'][ $key ] = $autoload;
	return true;
}

$GLOBALS['__pi_meta'] = array();
function get_post_meta( $post_id, $key, $single = false ) {
	$v = $GLOBALS['__pi_meta'][ (int) $post_id ][ $key ] ?? '';
	return $single ? $v : ( '' === $v ? array() : array( $v ) );
}
function update_post_meta( $post_id, $key, $value ) { $GLOBALS['__pi_meta'][ (int) $post_id ][ $key ] = $value; return true; }

$GLOBALS['__pi_fleet'] = array();
$GLOBALS['__pi_get_posts_args'] = array();
function get_posts( $args = array() ) { $GLOBALS['__pi_get_posts_args'][] = $args; return $GLOBALS['__pi_fleet']; }

// v12.6.6: the sweep now resolves a subject KIND, so the harness must supply a
// real post. Two WP seams, stubbed to match core's documented behaviour:
//   - get_post() returns a WP_Post-shaped object whose post_type is the
//     discriminator (pages and posts share wp_posts; post_type tells them apart).
//   - has_term() answers for 'category' ONLY on post_type 'post', because core
//     registers that taxonomy as register_taxonomy( 'category', 'post', … ).
//     A page can therefore never be a Note, which is what makes the page branch
//     of sn_prov_subject_kind() the only way a page is ever signed.
$GLOBALS['__pi_post_types'] = array();
function get_post( $post_id = 0 ) {
	$id = (int) ( is_object( $post_id ) ? $post_id->ID : $post_id );
	if ( 0 === $id ) {
		return null;
	}
	return (object) array(
		'ID'        => $id,
		'post_type' => (string) ( $GLOBALS['__pi_post_types'][ $id ] ?? 'post' ),
	);
}
function has_term( $term = '', $taxonomy = '', $post = null ) {
	$id   = (int) ( is_object( $post ) ? $post->ID : $post );
	$type = (string) ( $GLOBALS['__pi_post_types'][ $id ] ?? 'post' );
	return 'category' === $taxonomy && 'post' === $type;
}
function get_permalink( $post_id ) { return 'https://example.com/notes/note-' . (int) $post_id . '/'; }
function get_the_title( $post ) { return 'Note ' . ( is_object( $post ) ? (int) $post->ID : (int) $post ); }
function wp_json_encode( $d, $f = 0, $depth = 512 ) { return json_encode( $d, $f, $depth ); }
function wp_strip_all_tags( $s, $rb = false ) {
	$s = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s );
	return trim( strip_tags( $s ) );
}
function wp_generate_uuid4() { return 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'; }

// Published key expectation (production: inc/provenance-did.php + inc/provenance-webhook.php).
$GLOBALS['__pi_pubkey_b64'] = 'PUBKEYB64==';
function sn_prov_key_id() { return 'sn-ed25519-2026-07'; }
function sn_prov_pubkey_b64() { return $GLOBALS['__pi_pubkey_b64']; }

// Ability registrar capture.
$GLOBALS['__pi_abilities'] = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__pi_abilities'][ $slug ] = $args; return true; }

// sn_health_pack_check lives in inc/health-checks.php (not loadable standalone).
// Mirror the REAL envelope builder exactly (inc/health-checks.php:1239-1246).
function sn_health_pack_check( $label, $findings, $fix_hint = '', $skipped = null ) {
	return array(
		'count'    => count( $findings ),
		'findings' => $findings,
		'label'    => $label,
		'fix_hint' => $fix_hint,
		'skipped'  => ( is_string( $skipped ) && '' !== $skipped ) ? $skipped : null,
	);
}

require SNT_PATH . 'inc/provenance-core.php';
require SNT_PATH . 'inc/provenance-integrity.php';
require_once __DIR__ . '/lib/inc-population.php'; // snt_test_provenance_integrity_src(): the shell and its parts (split 2026-10-14)

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

// ── Fixture helpers ─────────────────────────────────────────────────────────

/** Build a chain commit whose payload REALLY hashes to content_hash (or is tampered). */
function pi_commit( $uid, $version, $content, $status, $tamper = false ) {
	$payload = array(
		'algo'         => 'sn-normalize-v1',
		'author'       => 'Juan Lentino',
		'content'      => $content,
		'note_uid'     => $uid,
		'published_at' => '2026-07-01T00:00:00Z',
		'title'        => 'T',
		'parent'       => null,
		'version'      => (int) $version,
	);
	$hash = sn_prov_content_hash( sn_prov_canonical_json( $payload ) );
	if ( $tamper ) { $payload['content'] = $content . ' SILENTLY EDITED'; }
	return array( 'version' => (int) $version, 'parent' => null, 'content_hash' => $hash, 'payload' => $payload, 'status' => $status );
}

/** Install a Note: uid meta + chain meta. */
function pi_note( $post_id, $uid, array $chain ) {
	update_post_meta( $post_id, SN_PROV_UID_META, $uid );
	update_post_meta( $post_id, SN_PROV_CHAIN_META, $chain );
}

/** Fetcher stub: substring-matched URL map; logs every fetch. */
$GLOBALS['__pi_fetch_log'] = array();
function pi_fetcher( array $map ) {
	return function ( $url ) use ( $map ) {
		$GLOBALS['__pi_fetch_log'][] = $url;
		foreach ( $map as $needle => $resp ) {
			if ( false !== strpos( $url, $needle ) ) { return $resp; }
		}
		return array( 'code' => 404, 'body' => '' );
	};
}
function pi_json( $data ) { return array( 'code' => 200, 'body' => json_encode( $data ) ); }

$UID1  = '11111111-2222-4333-8444-555555555555';
$PARAS = "Para one has words.\n\nPara two has more words.";     // payload keeps paragraphs
$FLAT  = 'Para one has words. Para two has more words.';        // twin content_text is ONE flattened line
$KEYS_OK = pi_json( array( 'schema' => 'sn-provenance-keys-v1', 'keys' => array( array( 'id' => 'sn-ed25519-2026-07', 'public_key_base64' => 'PUBKEYB64==' ) ) ) );

// ── Group: flatten — the whitespace-collapse comparison form ────────────────
echo "\nGroup: flatten reuses sn-normalize-v1 + collapses ALL whitespace (the 2026-07-21 live-match class)\n";
ok( sn_prov_integrity_flatten( $PARAS ) === sn_prov_integrity_flatten( $FLAT ),
	'paragraph payload vs one-line twin: same words in the same order MATCH under the collapse' );
ok( sn_prov_integrity_flatten( $PARAS ) !== sn_prov_integrity_flatten( 'Para one has words. Para two has DIFFERENT words.' ),
	'different words still differ — the collapse never erases real drift' );
ok( 'A B' === sn_prov_integrity_flatten( "<p>A&nbsp;</p>\r\n<p> B\t</p>" ),
	'markup, NBSP, CRLF, tabs all fold through the SHARED normalizer (no second divergent pipeline)' );

// ── Group: twin/ledger URL derivations ──────────────────────────────────────
echo "\nGroup: URL derivations\n";
ok( 'https://example.com/notes/note-7.json' === sn_prov_integrity_twin_url( 'https://example.com/notes/note-7/' ),
	'twin URL strips the trailing slash and appends .json (mirrors the /verify JS)' );
ok( 'https://raw.githubusercontent.com/juanlentino/signal-and-noise-provenance/main/' === sn_prov_integrity_ledger_base(),
	'ledger raw base uses the same owner/repo filters as /verify' );

// ── Group: batch selection — cap + oldest-checked-first rotation ────────────
echo "\nGroup: batch selection (pure)\n";
$ids = array( 1, 2, 3, 4, 5 );
ok( array( 3, 1, 2 ) === sn_prov_integrity_select_batch( $ids, array( 1 => 50, 2 => 60, 3 => 0, 4 => 70, 5 => 80 ), 3 ),
	'never-checked (0) first, then oldest-checked ascending, capped at 3' );
ok( array( 1, 2, 3, 4, 5 ) === sn_prov_integrity_select_batch( $ids, array(), 10 ),
	'a cap above the fleet returns the whole fleet (stable id order for ties)' );
// v14.7.3: a subject whose last verdict FAILED is re-read ahead of the
// rotation, every run. Before this, 46 subjects at 10 a run meant a fix (or a
// reversed edit) could not be confirmed for five days: three intact pages sat
// in the Attention queue as twin drift for the whole rotation. Two guards:
// never-read subjects still go first, and failing takes at most half the cap.
$LC = array( 1 => 50, 2 => 60, 3 => 0, 4 => 70, 5 => 80 );
ok( array( 3, 4, 1 ) === sn_prov_integrity_select_batch( $ids, $LC, 3, array( 4 ) ),
	'never-read (3) first, then the failing subject (4) although checked most recently, then the rotation (1)' );
ok( array( 3, 4, 5, 1 ) === sn_prov_integrity_select_batch( $ids, $LC, 4, array( 5, 4 ) ),
	'several failing subjects sort oldest-checked first among themselves (4 before 5), then the rotation' );
ok( array( 3, 1, 2 ) === sn_prov_integrity_select_batch( $ids, $LC, 3, array( 5, 4, 1 ) ),
	'failing takes at most half the cap (3 → 1 slot): never-read 3, failing 1 (oldest of the three), rotation 2 — the rotation always moves' );
ok( array( 3, 1, 2 ) === sn_prov_integrity_select_batch( $ids, $LC, 3 ),
	'no failing list: the rotation is unchanged' );
ok( array( 3 ) === sn_prov_integrity_select_batch( $ids, array( 1 => 50, 2 => 60, 3 => 30, 4 => 70, 5 => 80 ), 1, array( 4 ) ),
	'cap 1: half a slot rounds to none, the rotation keeps its one — coverage before re-confirmation when there is room for only one' );
ok( 10 === SN_PROV_INTEGRITY_NOTES_PER_RUN, 'the per-run cap is a named constant (10)' );

// ── Group: check_note — clean pass ──────────────────────────────────────────
echo "\nGroup: check_note — the clean triangle\n";
pi_note( 101, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) ) );
$commit1 = sn_prov_get_chain( 101 )[0];
$fetch = pi_fetcher( array(
	'/notes/note-101.json'      => pi_json( array( 'content_text' => $FLAT, 'note_uid' => $UID1 ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $commit1['content_hash'], 'ots' => array( 'bitcoin_txid' => 'ab12' ) ) ),
) );
$r = sn_prov_integrity_check_note( 101, $fetch );
ok( is_array( $r ) && array() === $r['failures'], 'all three legs hold: zero failures' );
ok( $UID1 === ( $r['uid'] ?? '' ) && 1 === ( $r['version'] ?? 0 ), 'result carries the uid + latest version' );

// ── Group: check_note — leg (a) hash mismatch ───────────────────────────────
echo "\nGroup: leg (a) — stored payload vs anchored hash\n";
pi_note( 102, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'confirmed', true ) ) );
$r = sn_prov_integrity_check_note( 102, $fetch );
ok( in_array( 'hash_mismatch', $r['failures'], true ),
	'a tampered stored payload no longer reproduces the anchored content hash → hash_mismatch' );

// ── Group: check_note — leg (b) twin drift vs unreachable ───────────────────
echo "\nGroup: leg (b) — twin drift is NOT twin unreachable\n";
pi_note( 103, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) ) );
$ledger_ok = array( '/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $commit1['content_hash'] ) ) );
$r = sn_prov_integrity_check_note( 103, pi_fetcher( array(
	'/notes/note-103.json' => pi_json( array( 'content_text' => 'Para one has words. Para two got REWRITTEN.' ) ),
) + $ledger_ok ) );
ok( in_array( 'twin_drift', $r['failures'], true ), 'a twin whose words changed → twin_drift' );
ok( ! in_array( 'twin_unreachable', $r['failures'], true ), 'drift is never doubled as unreachable' );

$r = sn_prov_integrity_check_note( 103, pi_fetcher( array(
	'/notes/note-103.json' => array( 'code' => 0, 'body' => '' ),
) + $ledger_ok ) );
ok( in_array( 'twin_unreachable', $r['failures'], true ), 'a network-dead twin → twin_unreachable' );
ok( ! in_array( 'twin_drift', $r['failures'], true ), 'an outage is NOT drift: no twin_drift claim without a fetched twin' );

$r = sn_prov_integrity_check_note( 103, pi_fetcher( array(
	'/notes/note-103.json' => array( 'code' => 500, 'body' => 'edge error' ),
) + $ledger_ok ) );
ok( in_array( 'twin_unreachable', $r['failures'], true ) && ! in_array( 'twin_drift', $r['failures'], true ),
	'a 500/no-JSON twin is unreachable, never drift' );

$r = sn_prov_integrity_check_note( 103, pi_fetcher( array(
	'/notes/note-103.json' => pi_json( array( 'content_text' => $FLAT ) ),
) + $ledger_ok ) );
ok( array() === $r['failures'], 'the flattened one-line twin with the same words passes clean (the exact 2026-07-21 class, pinned server-side)' );

// ── Group: check_note — leg (c) ledger missing / unreachable / contradiction ─
echo "\nGroup: leg (c) — ledger missing vs unreachable vs contradiction\n";
$twin_ok = array( '/notes/note-103.json' => pi_json( array( 'content_text' => $FLAT ) ) );
$r = sn_prov_integrity_check_note( 103, pi_fetcher( $twin_ok + array(
	'/notes/' . $UID1 . '/v1.json' => array( 'code' => 404, 'body' => '' ),
) ) );
ok( in_array( 'ledger_missing', $r['failures'], true ), 'a 404 ledger record → ledger_missing (a real answer: the record is absent)' );
ok( ! in_array( 'ledger_unreachable', $r['failures'], true ), 'missing is not unreachable' );

$r = sn_prov_integrity_check_note( 103, pi_fetcher( $twin_ok + array(
	'/notes/' . $UID1 . '/v1.json' => array( 'code' => 0, 'body' => '' ),
) ) );
ok( in_array( 'ledger_unreachable', $r['failures'], true ) && ! in_array( 'ledger_missing', $r['failures'], true ),
	'a network-dead ledger → ledger_unreachable, never ledger_missing (an outage is not drift)' );

$r = sn_prov_integrity_check_note( 103, pi_fetcher( $twin_ok + array(
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . str_repeat( 'f', 64 ) ) ),
) ) );
ok( in_array( 'ledger_hash_mismatch', $r['failures'], true ), 'a ledger record attesting a DIFFERENT hash → ledger_hash_mismatch' );

// A pending-only chain has no ledger record yet — the leg must be skipped.
pi_note( 104, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'pending' ) ) );
$GLOBALS['__pi_fetch_log'] = array();
$r = sn_prov_integrity_check_note( 104, pi_fetcher( array(
	'/notes/note-104.json' => pi_json( array( 'content_text' => $FLAT ) ),
) ) );
ok( array() === $r['failures'], 'a pending (not-yet-confirmed) anchor skips the ledger leg — no false ledger_missing' );
$pi_ledger_fetches = array_filter( $GLOBALS['__pi_fetch_log'], static function ( $u ) { return false !== strpos( $u, 'raw.githubusercontent.com' ); } );
ok( array() === $pi_ledger_fetches, 'no ledger fetch is even attempted for an unconfirmed chain' );

// A genesis-only chain (v0 only) has nothing real to verify.
pi_note( 105, $UID1, array( array( 'version' => 0, 'status' => 'genesis', 'content_hash' => 'x' ) ) );
ok( null === sn_prov_integrity_check_note( 105, $fetch ), 'genesis-only chain → null (nothing verifiable yet)' );

// ── Group: check_note — leg (d) the key the RECORD names is still published ──
echo "\nGroup: check_note — leg (d) the signing key a Note depends on is still published\n";
// The fleet-level keys probe asks only whether the CURRENT key id is served.
// After a rotation every historical Note depends on a RETIRED key, and dropping
// that entry strands all of them — silently, because no check looked. The key
// each commit names is already published on its ledger record (pubkey_id); this
// leg holds the key document to it.
$pi_d_chain = array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) );
$pi_d_chain[0]['pubkey_id'] = 'sn-ed25519-2025-01'; // retired: signed before the rotation
pi_note( 106, $UID1, $pi_d_chain );
$pi_d_fetch = pi_fetcher( array(
	'/notes/note-106.json'                                     => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json'                             => pi_json( array( 'content_hash' => $pi_d_chain[0]['content_hash'] ) ),
) );

$r = sn_prov_integrity_check_note( 106, $pi_d_fetch, array( 'sn-ed25519-2026-07' ) );
ok( in_array( 'signing_key_unpublished', $r['failures'], true ),
	'a Note signed by a key the document no longer publishes is a finding, not silence' );

$r = sn_prov_integrity_check_note( 106, $pi_d_fetch, array( 'sn-ed25519-2026-07', 'sn-ed25519-2025-01' ) );
ok( ! in_array( 'signing_key_unpublished', $r['failures'], true ),
	'a retired key still listed alongside the active one keeps its Notes verifiable' );

// An unreadable key document is an OUTAGE — already reported fleet-level. It
// must never become a per-Note drift claim: absence is only a finding when the
// document was actually read.
$r = sn_prov_integrity_check_note( 106, $pi_d_fetch, null );
ok( ! in_array( 'signing_key_unpublished', $r['failures'], true ),
	'an unreachable key document produces no per-Note key finding (outage never fabricates drift)' );

// A commit predating pubkey_id names no key, so there is nothing to hold the
// document to. No claim either way.
$pi_d_legacy = array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) );
pi_note( 107, $UID1, $pi_d_legacy );
$r = sn_prov_integrity_check_note( 107, pi_fetcher( array(
	'/notes/note-107.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => $pi_d_legacy[0]['content_hash'] ) ),
) ), array( 'sn-ed25519-2026-07' ) );
ok( ! in_array( 'signing_key_unpublished', $r['failures'], true ),
	'a commit that names no key makes no claim about the key document' );

// ── Group: outage classification helper ─────────────────────────────────────
echo "\nGroup: outage vs drift classification\n";
foreach ( array( 'twin_unreachable', 'ledger_unreachable', 'keys_unreachable' ) as $leg ) {
	ok( sn_prov_integrity_is_outage( $leg ), "$leg classifies as an outage" );
}
foreach ( array( 'hash_mismatch', 'twin_drift', 'ledger_missing', 'ledger_hash_mismatch', 'key_mismatch', 'signing_key_unpublished' ) as $leg ) {
	ok( ! sn_prov_integrity_is_outage( $leg ), "$leg classifies as real drift/contradiction" );
}

// ── Group: keys verdict ─────────────────────────────────────────────────────
echo "\nGroup: keys/provenance-keys.json still serves the published key id\n";
ok( 'ok' === sn_prov_integrity_keys_probe( pi_fetcher( array( 'keys/provenance-keys.json' => $KEYS_OK ) ) )['verdict'],
	'matching id + matching key bytes → ok' );
ok( 'key_mismatch' === sn_prov_integrity_keys_probe( pi_fetcher( array(
	'keys/provenance-keys.json' => pi_json( array( 'keys' => array( array( 'id' => 'some-other-key', 'public_key_base64' => 'ZZZZ' ) ) ) ),
) ) )['verdict'], 'published key id absent from the ledger key file → key_mismatch' );
ok( 'key_mismatch' === sn_prov_integrity_keys_probe( pi_fetcher( array(
	'keys/provenance-keys.json' => pi_json( array( 'keys' => array( array( 'id' => 'sn-ed25519-2026-07', 'public_key_base64' => 'DIFFERENT==' ) ) ) ),
) ) )['verdict'], 'right id but different key bytes → key_mismatch (a swapped key must not pass on its label)' );
ok( 'keys_unreachable' === sn_prov_integrity_keys_probe( pi_fetcher( array(
	'keys/provenance-keys.json' => array( 'code' => 0, 'body' => '' ),
) ) )['verdict'], 'network-dead key file → keys_unreachable — an outage, not a key rotation claim' );

// ── Group: run_sweep — cap, rotation, durable state ─────────────────────────
echo "\nGroup: run_sweep — cap + rotation + autoload=no state\n";
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_meta']    = array();
$fleet = range( 201, 213 ); // 13 chainless notes: rotation mechanics without fixture weight
foreach ( $fleet as $pid ) { update_post_meta( $pid, SN_PROV_UID_META, 'uid-' . $pid ); }
$GLOBALS['__pi_fleet'] = $fleet;
$sweep_fetch = pi_fetcher( array( 'keys/provenance-keys.json' => $KEYS_OK ) );

$s1 = sn_prov_integrity_run_sweep( $sweep_fetch );
ok( 10 === $s1['checked'] && 13 === $s1['fleet'], 'first run checks exactly the cap (10 of 13)' );
$disc = end( $GLOBALS['__pi_get_posts_args'] );
ok( 'publish' === ( $disc['post_status'] ?? '' ) && SN_PROV_UID_META === ( $disc['meta_key'] ?? '' ),
	'discovery mirrors the provenance system: published posts carrying the uid meta' );
$state1 = get_option( SN_PROV_INTEGRITY_OPT );
ok( is_array( $state1 ) && 10 === count( $state1['notes'] ), 'per-Note last-checked state persisted for the batch' );
ok( false === $GLOBALS['__pi_option_autoload'][ SN_PROV_INTEGRITY_OPT ],
	'state is stored autoload=no (durable option — transients are flush-volatile on this stack)' );

// Age the first batch so the 3 unvisited notes (0) sort first on run 2.
$s2 = sn_prov_integrity_run_sweep( $sweep_fetch );
$state2 = get_option( SN_PROV_INTEGRITY_OPT );
ok( 13 === count( $state2['notes'] ), 'second run reaches the 3 unvisited notes first — full coverage accrues across runs' );
foreach ( array( 211, 212, 213 ) as $pid ) {
	ok( isset( $state2['notes'][ $pid ] ), "note $pid (unvisited on run 1) was picked up by run 2's rotation" );
}
ok( 'ok' === $s2['keys'], 'the run-level keys verdict rides the sweep summary' );

// v14.7.3: a FAILING subject is re-read before its turn in the rotation.
// Give 202 a stored mismatch verdict from "yesterday" and the freshest
// last_checked in the fleet; the old selector would have left it at the back
// for a full rotation. Only mismatch-class failures qualify: 203 with an
// outage-only verdict is a gap, not a verdict, and waits its turn.
$state2 = get_option( SN_PROV_INTEGRITY_OPT );
$t0 = time();
foreach ( $state2['notes'] as $pid => $row ) { $state2['notes'][ $pid ]['last_checked'] = $t0 - 5000 - (int) $pid; }
$state2['notes'][202]['failures']     = array( 'twin_drift' );
$state2['notes'][202]['last_checked'] = $t0 - 2;   // freshest in the fleet
$state2['notes'][203]['failures']     = array( 'twin_unreachable' );
$state2['notes'][203]['last_checked'] = $t0 - 2;
update_option( SN_PROV_INTEGRITY_OPT, $state2, false );
sn_prov_integrity_run_sweep( $sweep_fetch );
$state2b = get_option( SN_PROV_INTEGRITY_OPT );
ok( (int) $state2b['notes'][202]['last_checked'] > $t0 - 2,
	'a subject whose last verdict was twin_drift is re-read on the very next run, although it was the most recently checked' );
ok( (int) $state2b['notes'][203]['last_checked'] === $t0 - 2,
	'an outage-only verdict (twin_unreachable) does NOT jump the queue: a gap in evidence is not a finding to hurry back to' );
ok( (int) $state2b['notes'][201]['last_checked'] === $t0 - 5000 - 201,
	'nor does no_signed_commit (the other 11 chainless notes): absence is an owner-side state no re-read clears, so 202 was not crowded out by them' );

// A deleted note's state row is pruned.
$GLOBALS['__pi_fleet'] = array( 201, 202 );
sn_prov_integrity_run_sweep( $sweep_fetch );
$state3 = get_option( SN_PROV_INTEGRITY_OPT );
ok( 2 === count( $state3['notes'] ), 'notes gone from the fleet are pruned from state' );

// ── Group: run_sweep — the key document reaches the per-Note leg ────────────
echo "\nGroup: run_sweep — leg (d) is reached with the published ids, not skipped\n";
// The keys document is fleet-level and fetched ONCE per sweep, so leg (d) can
// only work if the sweep hands its ids down. A correct leg reached without them
// is the same bug as no leg at all — pinned end to end rather than by unit.
$pi_s_chain = array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) );
$pi_s_chain[0]['pubkey_id'] = 'sn-ed25519-2025-01'; // retired and dropped from the document
pi_note( 108, $UID1, $pi_s_chain );
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_fleet']   = array( 108 );
$s_d = sn_prov_integrity_run_sweep( pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK, // publishes sn-ed25519-2026-07 only
	'/notes/note-108.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => $pi_s_chain[0]['content_hash'] ) ),
) ) );
$pi_s_state = get_option( SN_PROV_INTEGRITY_OPT );
$pi_s_fail  = (array) ( $pi_s_state['notes'][108]['failures'] ?? array() );
ok( in_array( 'signing_key_unpublished', $pi_s_fail, true ),
	'the sweep passes the published key ids into check_note (leg (d) fires end to end)' );
ok( 1 === (int) $s_d['failed'],
	'and it counts as drift, not as an outage' );

// ── Group: run_sweep — honest summary counts ────────────────────────────────
echo "\nGroup: run_sweep — clean vs failed vs unreachable are distinct counts\n";
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_meta']    = array();
$UIDA = 'aaaaaaaa-1111-4222-8333-444444444444';
$UIDB = 'bbbbbbbb-1111-4222-8333-444444444444';
$UIDC = 'cccccccc-1111-4222-8333-444444444444';
pi_note( 301, $UIDA, array( pi_commit( $UIDA, 1, $PARAS, 'confirmed' ) ) );
pi_note( 302, $UIDB, array( pi_commit( $UIDB, 1, $PARAS, 'confirmed' ) ) );
pi_note( 303, $UIDC, array( pi_commit( $UIDC, 1, $PARAS, 'confirmed' ) ) );
$hashA = sn_prov_get_chain( 301 )[0]['content_hash'];
$hashB = sn_prov_get_chain( 302 )[0]['content_hash'];
$hashC = sn_prov_get_chain( 303 )[0]['content_hash'];
$GLOBALS['__pi_fleet'] = array( 301, 302, 303 );
$mixed_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK,
	'/notes/note-301.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UIDA . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hashA ) ),
	'/notes/note-302.json'         => pi_json( array( 'content_text' => 'Totally different words now.' ) ),
	'/notes/' . $UIDB . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hashB ) ),
	'/notes/note-303.json'         => array( 'code' => 0, 'body' => '' ),
	'/notes/' . $UIDC . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hashC ) ),
) );
$s = sn_prov_integrity_run_sweep( $mixed_fetch );
ok( 3 === $s['checked'] && 1 === $s['clean'] && 1 === $s['failed'] && 1 === $s['unreachable'],
	'clean/failed/unreachable each count once — an outage never inflates the drift count' );

// ── Group: findings builder + the health-scan check ─────────────────────────
echo "\nGroup: findings + sn_health_check_provenance_integrity\n";
$state = sn_prov_integrity_state();
$findings = sn_prov_integrity_findings( $state );
// PARITY: every failure code check_note can emit must have a reader-facing
// sentence. A finding nobody can read is not a finding — and the next leg added
// is exactly the one that will be missed, because the code path works and only
// the prose is absent. Derived from the source, so a new code fails this
// without anyone remembering to update a list.
$pi_src   = snt_test_provenance_integrity_src();
// Single-quoted pattern on purpose: in a DOUBLE-quoted PHP string the
// literal $failures interpolates and the pattern silently matches nothing.
preg_match_all( '/\\$failures\\[\\] = \\x27([a-z_]+)\\x27/', $pi_src, $pi_m );
$pi_emitted = array_values( array_unique( $pi_m[1] ?? array() ) );
ok( count( $pi_emitted ) >= 8, 'the code scan really found the emitted failure codes (' . count( $pi_emitted ) . ')' );
// The discriminator is NOT "is a row produced" — $legs[ $code ] ?? $code falls
// back to the RAW code, so a row always is, and that assertion could never
// fail. What the fallback cannot fake is prose: an unmapped code leaks its own
// snake_case identifier into the reader-facing sentence.
$pi_unreadable = array();
foreach ( $pi_emitted as $pi_code ) {
	$pi_rows = sn_prov_integrity_findings( array( 'notes' => array( 999 => array( 'failures' => array( $pi_code ), 'uid' => 'u', 'title' => 't', 'url' => '' ) ) ) );
	$pi_note = (string) ( $pi_rows[0]['note'] ?? '' );
	if ( '' === $pi_note || false !== strpos( $pi_note, $pi_code ) ) {
		$pi_unreadable[] = $pi_code;
	}
}
ok( array() === $pi_unreadable, 'every emitted failure code renders a reader-facing finding (unreadable: ' . implode( ', ', $pi_unreadable ) . ')' );
ok( 2 === count( $findings ), 'two findings: the drifted note and the unreachable note (clean note absent)' );
$by_id = array();
foreach ( $findings as $f ) { $by_id[ (int) $f['subject_id'] ] = $f; }
ok( isset( $by_id[302] ) && false !== strpos( $by_id[302]['note'], 'twin' ) && false !== strpos( $by_id[302]['note'], 'drift' ),
	'the drifted note\'s finding names the failed leg (twin drift)' );
ok( isset( $by_id[303] ) && false !== strpos( $by_id[303]['note'], 'unreachable' ) && false !== strpos( $by_id[303]['note'], 'not drift' ),
	'the unreachable note\'s finding says outage, not drift — distinct wording' );
ok( isset( $by_id[303] ) && false === strpos( $by_id[303]['note'], 'twin drift' ),
	'the unreachable finding never claims drift' );
ok( 'provenance_integrity' === ( $findings[0]['subject_type'] ?? '' ), 'findings carry the provenance_integrity subject type' );

// key_mismatch surfaces as its own finding.
$key_state = $state;
$key_state['last_sweep']['keys'] = 'key_mismatch';
$kf = sn_prov_integrity_findings( $key_state );
$key_rows = array_values( array_filter( $kf, static function ( $f ) { return 0 === (int) $f['subject_id']; } ) );
ok( 1 === count( $key_rows ) && false !== strpos( $key_rows[0]['note'], 'provenance-keys.json' ),
	'a key mismatch yields a fleet-level finding naming keys/provenance-keys.json' );

// The real check callback (runs the sweep, then reports accrued state).
// The optional $fetcher forwards to the sweep — the same injection seam the
// sweep itself exposes; production calls it bare (default HTTP fetcher).
$check = sn_health_check_provenance_integrity( $mixed_fetch );
ok( 'Provenance integrity' === $check['label'], 'check label pinned' );
ok( 2 === $check['count'], 'the check FLAGS the two failing notes' );
ok( '' !== $check['fix_hint'], 'the check ships a fix hint' );

// All-clean pass state.
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_fleet']   = array( 301 );
$check2 = sn_health_check_provenance_integrity( $mixed_fetch );
ok( 0 === $check2['count'] && array() === $check2['findings'], 'a fully clean fleet passes with zero findings' );
ok( false !== strpos( $check2['fix_hint'], 'rotat' ), 'the pass-state hint explains the rotating coverage' );

// ── Group: the readonly status ability ──────────────────────────────────────
echo "\nGroup: signal-noise/provenance-integrity-status\n";
ok( isset( $GLOBALS['__pi_actions']['wp_abilities_api_init'] ), 'registration rides the canonical wp_abilities_api_init hook' );
foreach ( $GLOBALS['__pi_actions']['wp_abilities_api_init'] as $cb ) { call_user_func( $cb ); }
$ab = $GLOBALS['__pi_abilities']['signal-noise/provenance-integrity-status'] ?? null;
ok( is_array( $ab ), 'provenance-integrity-status registered' );
ok( 'diagnostics' === ( $ab['category'] ?? '' ), 'category comes from the REGISTERED set (diagnostics)' );
ok( 'snt_ability_perm_manage_options' === ( $ab['permission_callback'] ?? '' ), 'manage_options-gated like its diagnostics siblings' );
ok( true === ( $ab['meta']['annotations']['readonly'] ?? null ), 'annotated readonly (GET run-path)' );
ok( 'object' === ( $ab['input_schema']['type'] ?? null ) && array() === ( $ab['input_schema']['default'] ?? null ),
	'input schema is an object with a top-level default: bodyless GET delivers null, core runs it with the default (Group E law)' );

// Execute: null before any sweep; the summary + failing rows after; NEVER sweeps.
$GLOBALS['__pi_options'] = array();
ok( null === snt_ability_provenance_integrity_status( null ), 'no sweep yet → null (never fabricates a green fleet)' );
$GLOBALS['__pi_fleet'] = array( 301, 302, 303 );
sn_prov_integrity_run_sweep( $mixed_fetch );
$pre_fetches = count( $GLOBALS['__pi_fetch_log'] );
$pre_queries = count( $GLOBALS['__pi_get_posts_args'] );
$status = snt_ability_provenance_integrity_status( null );
ok( is_array( $status ) && 3 === $status['checked'] && 1 === $status['failed'], 'ability returns the latest sweep summary' );
ok( 2 === count( $status['failing'] ?? array() ), 'ability lists the per-note failures (drifted + unreachable)' );
$status_row = null;
foreach ( $status['failing'] as $row ) { if ( 302 === (int) $row['post_id'] ) { $status_row = $row; } }
ok( null !== $status_row && in_array( 'twin_drift', $status_row['failures'], true ), 'a failing row names WHICH leg failed' );
ok( $pre_fetches === count( $GLOBALS['__pi_fetch_log'] ) && $pre_queries === count( $GLOBALS['__pi_get_posts_args'] ),
	'the ability is a pure read: no HTTP fetch, no post query — it never triggers a sweep' );

// ── Group: wiring pins (source containment) ─────────────────────────────────
echo "\nGroup: wiring — loader + scan registration + no parallel cron\n";
$loader_src = (string) file_get_contents( SNT_PATH . 'signal-and-noise-tools.php' );
ok( false !== strpos( $loader_src, "inc/provenance-integrity.php" ), 'the plugin loader requires inc/provenance-integrity.php' );
$scan_src = (string) file_get_contents( SNT_PATH . 'inc/health-checks.php' );
ok( false !== strpos( $scan_src, "'provenance_integrity'" ) && false !== strpos( $scan_src, 'sn_health_check_provenance_integrity()' ),
	'sn_health_run_scan() registers the provenance_integrity check (rides the existing scan cadence)' );
$module_src = snt_test_provenance_integrity_src();
ok( '' !== $module_src && false === strpos( $module_src, 'wp_schedule_event' ), 'no parallel cron invented — the sweep rides the health scan' );
ok( '' !== $module_src && false === strpos( $module_src, 'register_rest_route' ), 'no new bare REST route — the ability is the only new surface' );
ok( '' !== $module_src && false === strpos( $module_src, 'set_transient' ), 'durable state never rides flush-volatile transients' );

// ── Group: v9.81.0 — persistent-404 escalation + malformed ledger record ────
echo "\nGroup: v9.81.0 — a ledger record that EXISTS but lacks content_hash is a finding, not silence\n";
pi_note( 401, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) ) );
$r = sn_prov_integrity_check_note( 401, pi_fetcher( array(
	'/notes/note-401.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'ots' => array( 'bitcoin_txid' => 'ab12' ) ) ), // record EXISTS, no content_hash
) ) );
ok( in_array( 'ledger_record_malformed', $r['failures'], true ),
	'a ledger record without content_hash → ledger_record_malformed (was silent)' );
ok( ! in_array( 'ledger_hash_mismatch', $r['failures'], true ), 'malformed is not a hash contradiction' );
ok( ! sn_prov_integrity_is_outage( 'ledger_record_malformed' ), 'ledger_record_malformed classifies as real drift, not outage' );

echo "\nGroup: v9.81.0 — three consecutive twin 404s escalate to twin_missing\n";
ok( 3 === SN_PROV_INTEGRITY_404_STREAK, 'the escalation threshold is a named constant (3)' );
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_meta']    = array();
pi_note( 501, $UID1, array( pi_commit( $UID1, 1, $PARAS, 'confirmed' ) ) );
$hash501 = sn_prov_get_chain( 501 )[0]['content_hash'];
$GLOBALS['__pi_fleet'] = array( 501 );
$twin404_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK,
	'/notes/note-501.json'         => array( 'code' => 404, 'body' => '' ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hash501 ) ),
) );
sn_prov_integrity_run_sweep( $twin404_fetch );
$row = get_option( SN_PROV_INTEGRITY_OPT )['notes'][501];
ok( in_array( 'twin_unreachable', $row['failures'], true ) && ! in_array( 'twin_missing', $row['failures'], true ),
	'sweep 1: a twin 404 stays an outage-class twin_unreachable' );
sn_prov_integrity_run_sweep( $twin404_fetch );
$row = get_option( SN_PROV_INTEGRITY_OPT )['notes'][501];
ok( ! in_array( 'twin_missing', $row['failures'], true ), 'sweep 2: still not escalated' );
sn_prov_integrity_run_sweep( $twin404_fetch );
$row = get_option( SN_PROV_INTEGRITY_OPT )['notes'][501];
ok( in_array( 'twin_missing', $row['failures'], true ) && ! in_array( 'twin_unreachable', $row['failures'], true ),
	'sweep 3: three consecutive 404s escalate to the REAL twin_missing finding (replacing the outage code)' );
ok( ! sn_prov_integrity_is_outage( 'twin_missing' ), 'twin_missing classifies as real drift, not outage' );
$mf = sn_prov_integrity_findings( sn_prov_integrity_state() );
$m501 = null;
foreach ( $mf as $f ) { if ( 501 === (int) $f['subject_id'] ) { $m501 = $f; } }
ok( null !== $m501 && false !== strpos( $m501['note'], 'missing' ) && false === strpos( $m501['note'], 'outage, not drift' ),
	'the twin_missing finding speaks as a real finding, not outage wording' );

// A network error (code 0) between 404s resets the streak — CONSECUTIVE means consecutive.
$twin_net_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK,
	'/notes/note-501.json'         => array( 'code' => 0, 'body' => '' ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hash501 ) ),
) );
sn_prov_integrity_run_sweep( $twin_net_fetch );
sn_prov_integrity_run_sweep( $twin404_fetch );
$row = get_option( SN_PROV_INTEGRITY_OPT )['notes'][501];
ok( ! in_array( 'twin_missing', $row['failures'], true ),
	'a network error resets the 404 streak (an outage between 404s never counts toward escalation)' );

// A recovered twin clears both the streak and the failure.
$twin_ok_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK,
	'/notes/note-501.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hash501 ) ),
) );
sn_prov_integrity_run_sweep( $twin_ok_fetch );
$row = get_option( SN_PROV_INTEGRITY_OPT )['notes'][501];
ok( array() === $row['failures'], 'a recovered twin clears the note clean again' );

echo "\nGroup: v9.81.0 — three consecutive keys-file 404s escalate to keys_missing\n";
$GLOBALS['__pi_options'] = array();
$keys404_fetch = pi_fetcher( array(
	'/notes/note-501.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hash501 ) ),
	// keys/provenance-keys.json intentionally unmatched → the stub's default 404.
) );
$s = sn_prov_integrity_run_sweep( $keys404_fetch );
ok( 'keys_unreachable' === $s['keys'], 'sweep 1: a keys 404 stays keys_unreachable' );
$s = sn_prov_integrity_run_sweep( $keys404_fetch );
ok( 'keys_unreachable' === $s['keys'], 'sweep 2: still not escalated' );
$s = sn_prov_integrity_run_sweep( $keys404_fetch );
ok( 'keys_missing' === $s['keys'], 'sweep 3: three consecutive 404s escalate to keys_missing' );
ok( ! sn_prov_integrity_is_outage( 'keys_missing' ), 'keys_missing classifies as real drift, not outage' );
$kf2 = sn_prov_integrity_findings( sn_prov_integrity_state() );
$key_rows2 = array_values( array_filter( $kf2, static function ( $f ) { return 0 === (int) $f['subject_id']; } ) );
ok( 1 === count( $key_rows2 ) && false !== strpos( $key_rows2[0]['note'], 'provenance-keys.json' )
	&& false !== strpos( $key_rows2[0]['note'], 'absent' ),
	'keys_missing yields a fleet-level finding naming the absent key file' );
// A network error resets the keys streak too.
$keys_net_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => array( 'code' => 0, 'body' => '' ),
	'/notes/note-501.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hash501 ) ),
) );
sn_prov_integrity_run_sweep( $keys_net_fetch );
$s = sn_prov_integrity_run_sweep( $keys404_fetch );
ok( 'keys_unreachable' === $s['keys'], 'a keys network error resets the 404 streak' );
// Recovery clears the streak + verdict.
$s = sn_prov_integrity_run_sweep( $twin_ok_fetch );
ok( 'ok' === $s['keys'], 'a recovered keys file goes back to ok' );

// ── Group: v12.6.6 — the sweep can SEE a signed page, and looks in pages/ ───
echo "\nGroup: v12.6.6 — signed pages are in the corpus, and in the right directory\n";

// THE CORPUS. get_posts() defaults to post_type 'post' (documented), and this
// sweep took that default explicitly. A signed PAGE was therefore never in the
// corpus at all: the instrument built to catch ledger drift could not see half
// the subjects it watches, and reported health over the half it could.
$GLOBALS['__pi_get_posts_args'] = array();
$GLOBALS['__pi_fleet']          = array();
sn_prov_integrity_run_sweep( pi_fetcher( array() ) );
$swept_args = $GLOBALS['__pi_get_posts_args'][0] ?? array();
$swept_type = $swept_args['post_type'] ?? '';
ok( is_array( $swept_type ) && in_array( 'page', $swept_type, true ) && in_array( 'post', $swept_type, true ),
	'the sweep asks for BOTH post types — a signed page is in the corpus, not silently outside it' );
ok( 'post' !== $swept_type, 'and it is no longer the bare "post" that made the omission read as normal' );

// THE DIRECTORY. This line said notes/ unconditionally, so a signed page was
// looked up in a directory it could never be in — a confident ledger_missing
// produced by asking the wrong question.
$UIDP = 'dddddddd-eeee-4fff-8aaa-bbbbbbbbbbbb';
$GLOBALS['__pi_post_types'][201] = 'page';
$GLOBALS['__pi_meta'][201][ SN_PROV_SIGN_META ] = '1';
pi_note( 201, $UIDP, array( pi_commit( $UIDP, 1, $PARAS, 'confirmed' ) ) );
$commitp = sn_prov_get_chain( 201 )[0];
$asked   = array();
$page_fetch = function ( $url ) use ( &$asked, $UIDP, $commitp, $FLAT ) {
	$asked[] = $url;
	if ( false !== strpos( $url, '.json' ) && false !== strpos( $url, 'note-201' ) ) {
		return pi_json( array( 'content_text' => $FLAT, 'note_uid' => $UIDP ) );
	}
	if ( false !== strpos( $url, '/pages/' . $UIDP . '/v1.json' ) ) {
		return pi_json( array( 'content_hash' => 'sha256:' . $commitp['content_hash'], 'ots' => array( 'bitcoin_txid' => 'cd34' ) ) );
	}
	return array( 'json' => null, 'code' => 404 );
};
$r = sn_prov_integrity_check_note( 201, $page_fetch );
$ledger_asks = array_values( array_filter( $asked, function ( $u ) use ( $UIDP ) {
	return false !== strpos( $u, $UIDP );
} ) );
ok( array() !== $ledger_asks && false !== strpos( $ledger_asks[0], '/pages/' ),
	'a signed PAGE resolves its ledger record under pages/ — the directory follows the subject kind' );
ok( false === strpos( implode( ' ', $ledger_asks ), '/notes/' ),
	'and it never asks notes/ for a page — that lookup could only ever 404 and be reported as drift' );
ok( ! in_array( 'ledger_missing', $r['failures'], true ),
	'so the page does NOT report ledger_missing: its record was found where it actually lives' );

// AN UNRESOLVED KIND IS A GAP, NEVER A GUESS. The old code had no third state:
// every subject got notes/. A page whose opt-in is gone resolves to no kind at
// all, and the sweep must say so rather than invent a directory and call the
// resulting 404 a missing record.
$GLOBALS['__pi_meta'][201][ SN_PROV_SIGN_META ] = '';
$asked = array();
$r     = sn_prov_integrity_check_note( 201, $page_fetch );
ok( in_array( 'subject_kind_unresolved', $r['failures'], true ),
	'an unresolvable subject kind is its own finding — a gap, never a drift claim' );
ok( ! in_array( 'ledger_missing', $r['failures'], true ),
	'and it is NOT reported as a missing ledger record — that would blame the ledger for our own unanswered question' );
ok( array() === array_values( array_filter( $asked, function ( $u ) use ( $UIDP ) { return false !== strpos( $u, $UIDP ); } ) ),
	'no ledger URL is fetched at all when the directory is unknown — nothing is guessed' );

// The finding must be NAMED, or it renders as a bare slug on the health surface.
$named = sn_prov_integrity_findings( array( 'notes' => array( 201 => array( 'failures' => array( 'subject_kind_unresolved' ) ) ) ) );
ok( array() !== $named && false !== strpos( wp_json_encode( $named ), 'ledger directory is unknown' ),
	'the new finding carries a human label, so it never surfaces as a raw code' );

// The map itself never defaults. There is deliberately no fallback to notes/.
ok( 'notes' === sn_prov_ledger_dir( 'note' ) && 'pages' === sn_prov_ledger_dir( 'page' ),
	'sn_prov_ledger_dir maps the two known kinds' );
$js = (string) file_get_contents( __DIR__ . '/../assets/js/prov-verify-core.js' );
foreach ( array( 'note', 'page' ) as $kind ) {
	$dir = sn_prov_ledger_dir( $kind );
	ok( 1 === preg_match( '/SUBJECT_ROOTS\s*=\s*\{[^}]*\b' . $kind . '\s*:\s*[\'"]' . $dir . '[\'"]/', $js ), "kind '$kind' is '$dir' in prov-verify-core.js SUBJECT_ROOTS too" );
}
ok( '' === sn_prov_ledger_dir( '' ) && '' === sn_prov_ledger_dir( 'revision' ) && '' === sn_prov_ledger_dir( 'wibble' ),
	'and returns EMPTY for anything else — no notes/ default, because a guessed directory in an append-only ledger is not recoverable' );

// ── Group: leg (b) prefers content_signed (v14.7.1) ─────────────────────────
// THE SIGNED-PAGE CLASS. A signed Page's body carries `[sn_reading_time]`
// and a core/post-date block. The twin's content_text is RENDERED ("5 min
// read · May 7, 2026"); the payload signs the RAW body ("[sn_reading_time]",
// no date). Three pages read as twin_drift the moment they were minted
// (2026-09-14) and nothing had drifted. The twin now carries content_signed,
// the raw-normalized prose, added by sn_prov_twin_content_signed() through
// the theme's document filter; leg (b) compares against THAT when present.
echo "\nGroup: leg (b) — content_signed is compared when the twin carries it (the signed-Page class)\n";
$RAW_PAGE  = "A short read · [sn_reading_time]\n\nMusic has a verification problem.";
$RENDERED  = 'A short read · 5 min read May 7, 2026 Music has a verification problem.';
pi_note( 104, $UID1, array( pi_commit( $UID1, 1, $RAW_PAGE, 'confirmed' ) ) );
$commit104 = sn_prov_get_chain( 104 )[0];
$ledger104 = array( '/notes/' . $UID1 . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $commit104['content_hash'] ) ) );
$r = sn_prov_integrity_check_note( 104, pi_fetcher( array(
	'/notes/note-104.json' => pi_json( array( 'content_text' => $RENDERED ) ),
) + $ledger104 ) );
ok( in_array( 'twin_drift', $r['failures'], true ),
	'precondition: a twin with ONLY rendered content_text reads as drift against the raw-signed payload (the live 2026-09-14 class)' );
$r = sn_prov_integrity_check_note( 104, pi_fetcher( array(
	'/notes/note-104.json' => pi_json( array( 'content_text' => $RENDERED, 'content_signed' => sn_prov_normalize_v2( $RAW_PAGE ) ) ),
) + $ledger104 ) );
ok( array() === $r['failures'],
	'the same twin carrying content_signed (the raw-normalized prose) passes clean: rendered text is no longer read as an edit' );
$r = sn_prov_integrity_check_note( 104, pi_fetcher( array(
	'/notes/note-104.json' => pi_json( array( 'content_text' => $RENDERED, 'content_signed' => sn_prov_normalize_v2( "A short read · [sn_reading_time]\n\nMusic has a verification PROBLEM, rewritten." ) ) ),
) + $ledger104 ) );
ok( in_array( 'twin_drift', $r['failures'], true ),
	'content_signed that differs from the payload is still drift: the field is compared, never trusted' );

// THE HOOK ITSELF. It adds the field only for a provenance subject and
// computes it with the SAME normalization the payload used.
$doc_in = array( 'content_text' => $RENDERED );
$page_obj = (object) array( 'ID' => 201, 'post_type' => 'page', 'post_content' => $RAW_PAGE );
$GLOBALS['__pi_meta'][201][ SN_PROV_SIGN_META ] = '1';
$doc_out = sn_prov_twin_content_signed( $doc_in, $page_obj );
ok( ( $doc_out['content_signed'] ?? null ) === sn_prov_normalize_v2( $RAW_PAGE ),
	'sn_prov_twin_content_signed adds content_signed = sn_prov_normalize_v2( post_content ) for a signed page' );
ok( ( $doc_out['content_text'] ?? '' ) === $RENDERED, 'and leaves content_text (the rendered reading) untouched' );
$GLOBALS['__pi_meta'][201][ SN_PROV_SIGN_META ] = '';
$doc_out = sn_prov_twin_content_signed( $doc_in, $page_obj );
ok( ! isset( $doc_out['content_signed'] ), 'a page that is not a provenance subject gets no content_signed: the twin keeps its shape' );

// ── Group: unverifiable is neither clean nor drift (v13.70.0) ───────────────
// PLACED LAST, and it resets the fixtures: the groups above read accrued state
// from sn_prov_integrity_state(), so a reset in the middle of the file silently
// empties their inputs (10 assertions went red exactly that way while writing
// this).
echo "\nGroup: run_sweep — a subject with NO signed commit is its own count\n";
$GLOBALS['__pi_options'] = array();
$GLOBALS['__pi_meta']    = array();
$GLOBALS['__pi_post_types'] = array();
$UIDG = 'dddddddd-1111-4222-8333-444444444444';
$UIDH = 'eeeeeeee-1111-4222-8333-444444444444';
pi_note( 401, $UIDG, array( pi_commit( $UIDG, 1, $PARAS, 'confirmed' ) ) );      // a real, signed chain
pi_note( 402, $UIDH, array( array( 'version' => 0, 'status' => 'genesis', 'content_hash' => 'x' ) ) ); // genesis only: nothing to verify
$hashG = sn_prov_get_chain( 401 )[0]['content_hash'];
$GLOBALS['__pi_fleet'] = array( 401, 402 );
$uv_fetch = pi_fetcher( array(
	'keys/provenance-keys.json'    => $KEYS_OK,
	'/notes/note-401.json'         => pi_json( array( 'content_text' => $FLAT ) ),
	'/notes/' . $UIDG . '/v1.json' => pi_json( array( 'content_hash' => 'sha256:' . $hashG ) ),
) );
$s = sn_prov_integrity_run_sweep( $uv_fetch );
ok( 1 === $s['clean'] && 0 === $s['unreachable'] && 1 === $s['failed'],
	'THE FALSE GREEN: a chainless subject no longer counts as CLEAN (it used to take the clean branch and report the healthiest possible verdict over the one row nothing was verified about)' );
ok( 2 === $s['checked'] && ( $s['clean'] + $s['failed'] + $s['unreachable'] ) === $s['checked'],
	'and the buckets still sum to checked — no silent fourth state' );
ok( ! array_key_exists( 'unverifiable', $s ),
	'THE SHAPE IS FROZEN: no new summary key, because this payload has a byte-identical remote twin and the contract hash covers its output_schema (a counter here is a contract bump + a worker release)' );
$uv_findings = sn_prov_integrity_findings( sn_prov_integrity_state() );
$uv_row = array_values( array_filter( $uv_findings, static function ( $f ) { return 402 === (int) $f['subject_id']; } ) );
ok( 1 === count( $uv_row ) && false !== strpos( $uv_row[0]['note'], 'Provenance integrity cannot be checked' ) && false === strpos( $uv_row[0]['note'], 'triangle' ) && false !== strpos( $uv_row[0]['note'], 'no proof exists' ),
	'and it is FLAGGED, with a note that says nothing was checked rather than naming a failed leg' );
ok( false === strpos( $uv_row[0]['note'], 'failed for v0' ), 'never "check failed for v0" — there was no v-anything to check' );

// THE FLEET GATE: a UID is not a subject (the v13.69.1 lesson, second site).
$GLOBALS['__pi_post_types'][402] = 'page'; // a page with no opt-in meta: not a subject
$s = sn_prov_integrity_run_sweep( $uv_fetch );
ok( 1 === $s['fleet'] && 1 === $s['checked'] && 1 === $s['clean'] && 0 === $s['failed'],
	'a UID-bearing page nobody opted in leaves the fleet entirely — not walked, not counted, not "clean"' );
$GLOBALS['__pi_post_types'] = array();

echo "\nfailure sentences are one table, reachable on their own\n";
ok( false !== strpos( sn_prov_integrity_failure_sentence( 'ledger_unreachable' ), 'could not be reached' ), 'the unreachable sentence names an outage' );
ok( false !== strpos( sn_prov_integrity_failure_sentence( 'twin_drift' ), 'twin drift' ), 'the drift sentence names drift' );
ok( 'bogus_code' === sn_prov_integrity_failure_sentence( 'bogus_code' ), 'an unknown code comes back as itself, never as an invented sentence' );
ok( false !== strpos( sn_prov_integrity_failure_sentence( 'key_mismatch' ), 'key mismatch' ) && false !== strpos( sn_prov_integrity_failure_sentence( 'key_mismatch' ), 'different key bytes' ), 'the keys probe\'s key_mismatch verdict has a sentence: the bytes disagree, not the id' );
ok( false !== strpos( sn_prov_integrity_failure_sentence( 'keys_not_configured' ), 'not checked' ), 'a probe that was skipped for want of a key is a gap sentence, never a mismatch' );

// 19.3.3: canonical JSON emits U+2028/U+2029 raw, byte-identical to the
// worker's JSON.stringify; PHP escaped them, so such a note never anchored.
$lt = sn_prov_canonical_json( array( 'b' => "x\u{2029}y", 'a' => "x\u{2028}y" ) );
ok( '{"a":"x' . "\u{2028}" . 'y","b":"x' . "\u{2029}" . 'y"}' === $lt, 'line and paragraph separators are emitted raw, like JSON.stringify' );
$js = trim( (string) shell_exec( 'command -v node >/dev/null && node -e ' . escapeshellarg( 'process.stdout.write(JSON.stringify({a:"x\u2028y",b:"x\u2029y"}))' ) ) );
ok( '' === $js || $js === $lt, 'and match node\'s JSON.stringify byte for byte' . ( '' === $js ? ' (node absent, skipped)' : '' ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
