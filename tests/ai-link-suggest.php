<?php
/**
 * Standalone fixture tests for the v7.4.0 unlinked-mentions Suggest+Apply
 * impls (inc/ai-link-suggest.php). Mirrors the drift machinery: raw-position
 * resolution via snt_ai_drift_locate_in_raw(), md5 window fingerprint via
 * snt_ai_drift_fingerprint(), 409 on concurrent edit.
 *
 * Run: php tests/ai-link-suggest.php
 * @since plugin v7.4.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'DAY_IN_SECONDS' ) )  { define( 'DAY_IN_SECONDS', 86400 ); }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
if ( ! defined( 'ARRAY_A' ) )         { define( 'ARRAY_A', 'ARRAY_A' ); }

// ── WP stubs ──
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $s ) { return $s; } }
if ( ! function_exists( 'admin_url' ) ) { function admin_url( $p = '' ) { return 'https://x.test/wp-admin/' . $p; } }
// v8.4.1: map-backed option stubs — the verdict store is a DURABLE
// autoload=no option now (transients are flush-volatile under Breeze and
// the v10.22.0 auto-purges flush on every update, resurrecting judged
// pairs — the owner-reported "persistent entries").
$GLOBALS['__options'] = array();
$GLOBALS['__option_autoload'] = array();
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $autoload = null ) { $GLOBALS['__options'][ $k ] = $v; $GLOBALS['__option_autoload'][ $k ] = $autoload; return true; } }
if ( ! function_exists( 'get_theme_mod' ) ) { function get_theme_mod( $k, $d = false ) { return $d; } }
if ( ! function_exists( 'wp_basename' ) ) { function wp_basename( $p ) { return basename( (string) $p ); } }
if ( ! function_exists( 'wp_get_attachment_metadata' ) ) { function wp_get_attachment_metadata( $id ) { return array(); } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $v ) { return json_encode( $v ); } }
if ( ! function_exists( 'strip_shortcodes' ) ) { function strip_shortcodes( $s ) { return preg_replace( '/\[[^\]]*\]/', '', (string) $s ); } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); } }
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://x.test' . $p; } }
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return -1 === $c ? parse_url( (string) $u ) : parse_url( (string) $u, $c ); } }
if ( ! function_exists( 'esc_url' ) ) { function esc_url( $u ) { return str_replace( array( '"', "'", '<', '>' ), '', (string) $u ); } }
if ( ! function_exists( 'get_permalink' ) ) { function get_permalink( $p ) { $id = is_object( $p ) ? $p->ID : (int) $p; return 'https://x.test/notes/' . ( $GLOBALS['__posts'][ $id ]->post_name ?? $id ) . '/'; } }

class WP_Error {
	public $code; public $message; public $data;
	public function __construct( $code = '', $message = '', $data = array() ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }

$GLOBALS['__posts'] = array();
function mk_post( $id, $title, $name, $content, $status = 'publish' ) {
	$p = new stdClass();
	$p->ID = $id; $p->post_title = $title; $p->post_name = $name;
	$p->post_content = $content; $p->post_status = $status;
	$p->post_type         = 'post';
	$p->post_modified_gmt = '2026-07-01 00:00:00';
	$GLOBALS['__posts'][ $id ] = $p;
	return $p;
}
function get_post( $id ) { return $GLOBALS['__posts'][ (int) $id ] ?? null; }
// Core's rule, reduced to what these fixtures need: published, and of a type that has a page.
function is_post_publicly_viewable( $p ) { return 'publish' === $p->post_status && 'post' === ( $p->post_type ?? 'post' ); }

$GLOBALS['__can_edit'] = true;
function current_user_can( $cap, $id = 0 ) { return $GLOBALS['__can_edit']; }

$GLOBALS['__updated'] = null;   // captured wp_update_post payload
$GLOBALS['__update_result'] = 1;
$GLOBALS['__next_modified'] = null; // v8.4.5: opt-in — simulate the modified-stamp bump a real update performs
// #1177: the writer now hands core wp_slash()ed data; the stub keeps the value as-is so the assertions below read what was sent.
if ( ! function_exists( 'wp_slash' ) ) { function wp_slash( $v ) { return $v; } }
function wp_update_post( $arr, $wp_error = false ) {
	$GLOBALS['__updated'] = $arr;
	$id = (int) ( $arr['ID'] ?? 0 );
	if ( null !== $GLOBALS['__next_modified'] && isset( $GLOBALS['__posts'][ $id ] ) ) {
		$GLOBALS['__posts'][ $id ]->post_modified_gmt = $GLOBALS['__next_modified'];
	}
	return $GLOBALS['__update_result'];
}

$GLOBALS['__transients'] = array();
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }

// ── AI seam stubs (call-counted for the cache test) ──
$GLOBALS['__ai_gate'] = null;   // null = available; WP_Error = gated
function snt_ai_require_text_generation() { return $GLOBALS['__ai_gate']; }
$GLOBALS['__ai_calls'] = 0;
$GLOBALS['__ai_response'] = '{"verdict":"link","reason":"Directly references the essay."}';
function snt_ai_generate_with_constraints( $prompt, $system, $max_tokens = 256, $feature = 'generic' ) {
	$GLOBALS['__ai_calls']++;
	return $GLOBALS['__ai_response'];
}

$GLOBALS['wpdb'] = new stdClass(); // unused by these impls; satisfies file-scope expectations.

require_once __DIR__ . '/lib/wp-core-kses.php'; // The splice check reads the post with core's HTML API and kses.
require_once dirname( __DIR__ ) . '/inc/sn-apply/plan-changes.php'; // whether a scheduled post may be written now.
require_once __DIR__ . '/../inc/health-checks.php';          // sn_health_contains_note_link
require_once __DIR__ . '/../inc/ai-drift-phrase-suggest.php'; // locator + fingerprint (reused)
require_once __DIR__ . '/../inc/ai-link-suggest.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

// ── fixtures: target + a source with block markup BEFORE the mention so raw
// offset != stripped offset (the drift v4.1.1 raw-vs-stripped lesson). ──
mk_post( 2, 'Honesty has to be the cheap option', 'cheap-option', '<p>target body</p>' );
mk_post( 1, 'Source note', 'source-a',
	"<!-- wp:paragraph -->\n<p>Preamble paragraph.</p>\n<!-- /wp:paragraph -->\n<!-- wp:paragraph -->\n<p>I said honesty has to be the cheap option and meant it.</p>\n<!-- /wp:paragraph -->" );

echo "\nTest: snt_ai_link_suggest_impl — happy path\n";
$res = snt_ai_link_suggest_impl( 1, 2 );
ok( is_array( $res ) && true === ( $res['ok'] ?? false ), 'returns ok array' );
ok( 'link' === ( $res['verdict'] ?? '' ), 'verdict passes through' );
ok( 'honesty has to be the cheap option' === ( $res['anchor'] ?? '' ), 'anchor is the mention as it appears in prose' );
ok( 'https://x.test/notes/cheap-option/' === ( $res['target_url'] ?? '' ), 'target_url is the target permalink' );
$raw = $GLOBALS['__posts'][1]->post_content;
ok( ( $res['position'] ?? -1 ) === strpos( $raw, 'honesty has to be the cheap option' ), 'position is the RAW-content offset (not stripped coords)' );
ok( 32 === strlen( (string) ( $res['fingerprint'] ?? '' ) ), 'fingerprint is md5 (32 hex chars)' );
ok( snt_ai_drift_fingerprint( $raw, $res['anchor'], $res['position'] ) === $res['fingerprint'], 'fingerprint matches the drift fingerprint contract at the resolved position' );
ok( '' !== ( $res['context_snippet'] ?? '' ), 'context snippet present' );
ok( 1 === $GLOBALS['__ai_calls'], 'one AI call made' );

echo "\nTest: verdict cache short-circuits the AI\n";
$res2 = snt_ai_link_suggest_impl( 1, 2 );
ok( 1 === $GLOBALS['__ai_calls'], 'second suggest for the same (source, target, modified) makes NO AI call' );
ok( ( $res2['verdict'] ?? '' ) === 'link' && ( $res2['fingerprint'] ?? '' ) === $res['fingerprint'], 'cached verdict + fresh fingerprint returned' );

echo "\nTest: verdict memory is DURABLE (v8.4.1) and PER-ROW (v8.4.3)\n";
$GLOBALS['__transients'] = array(); // a cache flush (Breeze purge, v10.22.0 auto-purge) wipes every transient
$res3 = snt_ai_link_suggest_impl( 1, 2 );
ok( 1 === $GLOBALS['__ai_calls'], 'verdict survives a full transient flush — no AI re-bill' );
// v8.4.5: ID-only key; stamps live in the payload (stamp-keyed rows orphaned
// on every Apply because wp_update_post bumps post_modified).
$vkey = 'sn_link_verdict_' . md5( '1|2' );
ok( is_array( $GLOBALS['__options'][ $vkey ] ?? null ), 'verdict lives in its OWN ID-keyed option row (v8.4.3 per-row, v8.4.5 ID-keyed)' );
ok( '2026-07-01 00:00:00' === ( $GLOBALS['__options'][ $vkey ]['src_mod'] ?? '' ) && 1 === ( $GLOBALS['__options'][ $vkey ]['src_id'] ?? 0 ) && 2 === ( $GLOBALS['__options'][ $vkey ]['tgt_id'] ?? 0 ), 'payload carries source stamp + both ids' );
ok( false === ( $GLOBALS['__option_autoload'][ $vkey ] ?? null ), 'verdict row is autoload=no' );
ok( ! isset( $GLOBALS['__options']['sn_ai_link_verdicts'] ), 'the v8.4.1 shared-map option is NOT written' );

echo "\nTest: v8.4.5 — a source edit busts the cache but OVERWRITES the same row\n";
$GLOBALS['__posts'][1]->post_modified_gmt = '2026-07-01 06:00:00';
$res3b = snt_ai_link_suggest_impl( 1, 2 );
ok( 2 === $GLOBALS['__ai_calls'], 'stamp mismatch is a cache miss (edit invalidation preserved)' );
$link_rows = 0;
foreach ( array_keys( $GLOBALS['__options'] ) as $k ) { if ( 0 === strpos( $k, 'sn_link_verdict_' ) ) { $link_rows++; } }
ok( 1 === $link_rows, 're-suggest overwrote the SAME row — no orphan pileup per stamp generation' );
ok( '2026-07-01 06:00:00' === ( $GLOBALS['__options'][ $vkey ]['src_mod'] ?? '' ), 'row carries the fresh source stamp' );
$GLOBALS['__posts'][1]->post_modified_gmt = '2026-07-01 00:00:00'; // restore for later sections

echo "\nTest: suggest guards\n";
$GLOBALS['__ai_gate'] = new WP_Error( 'snt_ai_unavailable', 'no provider' );
ok( is_wp_error( snt_ai_link_suggest_impl( 1, 2 ) ), 'AI gate error propagates' );
$GLOBALS['__ai_gate'] = null;
ok( 'snt_ai_post_not_found' === snt_ai_link_suggest_impl( 99, 2 )->get_error_code(), 'missing source → 404 code' );
ok( 'snt_ai_post_not_found' === snt_ai_link_suggest_impl( 1, 99 )->get_error_code(), 'missing target → 404 code' );
ok( 'snt_ai_link_invalid' === snt_ai_link_suggest_impl( 1, 1 )->get_error_code(), 'self pair → invalid' );

// The text of a post with a password stays out of the prompt; the target is a page a visitor can open.
$same = $GLOBALS['__posts'][1]->post_content;
mk_post( 5, 'A source with a password', 'locked-source', $same )->post_password = 'pw';
mk_post( 6, 'Honesty has to be the cheap option', 'locked-target', '<p>target body</p>' )->post_password = 'pw';
mk_post( 7, 'Honesty has to be the cheap option', 'no-page', '<p>target body</p>' )->post_type = 'no_page';
mk_post( 8, 'A draft source', 'draft-source', $same, 'draft' );
$asked = $GLOBALS['__ai_calls'];
foreach ( array( array( 5, 2, 'a source with a password' ), array( 1, 6, 'a target with a password' ), array( 1, 7, 'a target of a type without a page' ) ) as list( $s, $t, $what ) ) {
	$e = snt_ai_link_suggest_impl( $s, $t );
	ok( is_wp_error( $e ) && 'snt_ai_post_not_found' === $e->get_error_code() && 404 === ( $e->get_error_data()['status'] ?? 0 ), $what . ' → 404' );
}
ok( $asked === $GLOBALS['__ai_calls'], 'and none of the three asks the AI' );
$e = snt_ai_link_suggest_impl( 8, 2 );
ok( is_array( $e ) && $asked + 1 === $GLOBALS['__ai_calls'], 'a draft source is judged' );

// already linked → 409 (stale finding).
mk_post( 3, 'Already linked source', 'source-b', '<p>see <a href="/notes/cheap-option/">honesty has to be the cheap option</a></p>' );
$e = snt_ai_link_suggest_impl( 3, 2 );
ok( 'snt_ai_link_already_linked' === $e->get_error_code() && 409 === ( $e->get_error_data()['status'] ?? 0 ), 'already-linked source → 409' );

// mention gone → 409.
mk_post( 4, 'No mention source', 'source-c', '<p>entirely unrelated prose</p>' );
ok( 'snt_ai_mention_drifted' === snt_ai_link_suggest_impl( 4, 2 )->get_error_code(), 'mention absent → drifted 409' );

// fenced JSON is parsed; garbage is a runtime error.
$GLOBALS['__options'] = array();
$GLOBALS['__ai_response'] = "```json\n{\"verdict\":\"skip\",\"reason\":\"generic phrase\"}\n```";
ok( 'skip' === ( snt_ai_link_suggest_impl( 1, 2 )['verdict'] ?? '' ), 'markdown-fenced verdict JSON parsed' );
$GLOBALS['__options'] = array();
$GLOBALS['__ai_response'] = 'not json at all';
ok( 'snt_ai_runtime_error' === snt_ai_link_suggest_impl( 1, 2 )->get_error_code(), 'unparseable AI response → runtime error' );
$GLOBALS['__options'] = array();
$GLOBALS['__ai_response'] = '{"verdict":"banana","reason":"?"}';
ok( 'unsure' === ( snt_ai_link_suggest_impl( 1, 2 )['verdict'] ?? '' ), 'out-of-enum verdict coerces to unsure' );

echo "\nTest: truncation salvage (v8.4.1 — the persistent unparseable-verdict bug)\n";
// A response cut off by the token budget has no closing brace, so neither
// plain decode nor the brace-span retry can save it. verdict is the FIRST
// field by prompt design — the field-level regex rescues the decision.
$p = snt_ai_parse_verdict_json( '{"verdict":"skip","reason":"the overlap is superfic' );
ok( is_array( $p ) && 'skip' === ( $p['verdict'] ?? '' ), 'truncated-mid-reason: verdict rescued' );
$p = snt_ai_parse_verdict_json( "Here is my verdict:\n{\"verdict\":\"link\",\"reason\":\"good match\",\"anchor\":\"the seat was nev" );
ok( is_array( $p ) && 'link' === ( $p['verdict'] ?? '' ) && 'good match' === ( $p['reason'] ?? '' ), 'preamble + truncated-mid-anchor: verdict AND complete reason rescued' );
ok( ! isset( $p['anchor'] ), 'truncated anchor NOT half-captured (link degrades to advice-only downstream)' );
ok( null === snt_ai_parse_verdict_json( 'I cannot judge this pair.' ), 'true garbage still returns null' );
$GLOBALS['__options'] = array();
$GLOBALS['__ai_response'] = '{"verdict":"skip","reason":"cut mid sente';
ok( 'skip' === ( snt_ai_link_suggest_impl( 1, 2 )['verdict'] ?? '' ), 'impl-level: truncated response no longer a runtime error' );

echo "\nTest: verdict store unit contract (per-row since v8.4.3)\n";
// Prune walks the options table — give the store a wpdb stub backed by the
// same __options map so age/cap/migration paths are exercised for real.
if ( ! function_exists( 'maybe_unserialize' ) ) { function maybe_unserialize( $v ) { return $v; } }
class US_WPDB {
	public $options = 'wp_options';
	public function get_results( $q ) {
		$out = array();
		foreach ( $GLOBALS['__options'] as $k => $v ) {
			if ( 0 === strpos( $k, 'sn_link_verdict_' ) || 0 === strpos( $k, 'sn_pair_verdict_' ) ) {
				$o = new stdClass();
				$o->option_name  = $k;
				$o->option_value = $v;
				$out[] = $o;
			}
		}
		return $out;
	}
}
$GLOBALS['wpdb'] = new US_WPDB();
if ( ! function_exists( 'delete_option' ) ) { function delete_option( $k ) { unset( $GLOBALS['__options'][ $k ] ); return true; } }

$GLOBALS['__options'] = array();
snt_ai_verdict_store_set( 'sn_link_verdict_k1', array( 'verdict' => 'skip', 'reason' => 'r' ) );
$got = snt_ai_verdict_store_get( 'sn_link_verdict_k1' );
ok( is_array( $got ) && 'skip' === $got['verdict'] && ! empty( $got['ts'] ), 'round-trip + ts stamped' );
ok( null === snt_ai_verdict_store_get( 'sn_link_verdict_missing' ), 'missing key → null' );
// Per-row isolation — the no-clobber property that fixes the Suggest All
// race: writing one verdict must never rewrite another verdict's row.
snt_ai_verdict_store_set( 'sn_pair_verdict_k2', array( 'verdict' => 'unsure' ) );
ok( is_array( $GLOBALS['__options']['sn_link_verdict_k1'] ) && is_array( $GLOBALS['__options']['sn_pair_verdict_k2'] ), 'each verdict is its own option row; a second write leaves the first row untouched' );
// Age pruning: a row past the max age is dropped on the next write.
$GLOBALS['__options']['sn_link_verdict_old'] = array( 'verdict' => 'skip', 'ts' => time() - 200 * 86400 );
snt_ai_verdict_store_set( 'sn_link_verdict_k3', array( 'verdict' => 'skip' ) );
ok( ! isset( $GLOBALS['__options']['sn_link_verdict_old'] ), 'stale rows (>180d) pruned on write' );
ok( isset( $GLOBALS['__options']['sn_link_verdict_k1'] ), 'fresh rows survive pruning' );
// Cap pruning: oldest evicted beyond the cap.
$GLOBALS['__options'] = array();
$now = time();
for ( $i = 0; $i < 300; $i++ ) {
	$GLOBALS['__options'][ 'sn_link_verdict_k' . $i ] = array( 'verdict' => 'skip', 'ts' => $now - 400 + $i );
}
snt_ai_verdict_store_set( 'sn_link_verdict_newest', array( 'verdict' => 'link' ) );
$verdict_rows = 0;
foreach ( $GLOBALS['__options'] as $k => $v ) { if ( 0 === strpos( $k, 'sn_link_verdict_' ) ) { $verdict_rows++; } }
ok( 300 === $verdict_rows, 'store capped at 300 rows' );
ok( ! isset( $GLOBALS['__options']['sn_link_verdict_k0'] ) && isset( $GLOBALS['__options']['sn_link_verdict_newest'] ), 'oldest evicted, newest kept' );
// One-time migration: the short-lived v8.4.1 map splits into rows and is dropped.
$GLOBALS['__options'] = array(
	'sn_ai_link_verdicts' => array(
		'sn_link_verdict_m1' => array( 'verdict' => 'skip', 'reason' => 'r', 'ts' => time() ),
		'sn_pair_verdict_m2' => array( 'verdict' => 'unsure', 'ts' => time() ),
	),
);
snt_ai_verdict_store_set( 'sn_link_verdict_m3', array( 'verdict' => 'link' ) );
ok( is_array( $GLOBALS['__options']['sn_link_verdict_m1'] ?? null ) && is_array( $GLOBALS['__options']['sn_pair_verdict_m2'] ?? null ), 'v8.4.1 map entries migrated to per-key rows' );
ok( ! isset( $GLOBALS['__options']['sn_ai_link_verdicts'] ), 'legacy map option dropped after migration' );
$GLOBALS['__options'] = array();

echo "\nTest: v8.4.5 — snt_ai_verdict_store_restamp (Apply must not orphan sibling verdicts)\n";
$now = time();
$GLOBALS['__options'] = array(
	// post 40 as SOURCE of a pair, as TARGET of a pair, as SOURCE of a mention.
	'sn_pair_verdict_' . md5( '40|41' ) => array( 'verdict' => 'skip', 'src_id' => 40, 'tgt_id' => 41, 'src_mod' => 'OLD-A', 'tgt_mod' => 'OLD-B', 'ts' => $now - 100 ),
	'sn_pair_verdict_' . md5( '42|40' ) => array( 'verdict' => 'skip', 'src_id' => 42, 'tgt_id' => 40, 'src_mod' => 'OLD-C', 'tgt_mod' => 'OLD-A', 'ts' => $now - 100 ),
	'sn_link_verdict_' . md5( '40|43' ) => array( 'verdict' => 'skip', 'src_id' => 40, 'tgt_id' => 43, 'src_mod' => 'OLD-A', 'ts' => $now - 100 ),
	'sn_link_verdict_' . md5( '44|45' ) => array( 'verdict' => 'skip', 'src_id' => 44, 'tgt_id' => 45, 'src_mod' => 'OLD-D', 'ts' => $now - 100 ),
);
snt_ai_verdict_store_restamp( 40, 'NEW-STAMP' );
$r1 = $GLOBALS['__options'][ 'sn_pair_verdict_' . md5( '40|41' ) ];
$r2 = $GLOBALS['__options'][ 'sn_pair_verdict_' . md5( '42|40' ) ];
$r3 = $GLOBALS['__options'][ 'sn_link_verdict_' . md5( '40|43' ) ];
$r4 = $GLOBALS['__options'][ 'sn_link_verdict_' . md5( '44|45' ) ];
ok( 'NEW-STAMP' === $r1['src_mod'] && 'OLD-B' === $r1['tgt_mod'], 'pair where post is SOURCE: src_mod restamped, tgt_mod untouched' );
ok( 'NEW-STAMP' === $r2['tgt_mod'] && 'OLD-C' === $r2['src_mod'], 'pair where post is TARGET: tgt_mod restamped, src_mod untouched' );
ok( 'NEW-STAMP' === $r3['src_mod'] && ! isset( $r3['tgt_mod'] ), 'mention row restamped; no tgt_mod invented on a single-stamp row' );
ok( 'OLD-D' === $r4['src_mod'], 'unrelated row untouched' );
ok( $now - 100 === $r1['ts'], 'restamp preserves ts — judgment age is not reset' );
$GLOBALS['__options'] = array();

echo "\nTest: v8.4.5 — legacy stamp-keyed mention row is read once and migrated\n";
mk_post( 30, 'Legacy Mention Target', 'legacy-mention-target', '<p>target body</p>' );
mk_post( 31, 'Legacy Mention Source', 'legacy-mention-source', '<p>I discussed Legacy Mention Target at length.</p>' );
$legacy_key = 'sn_link_verdict_' . md5( '31|30|2026-07-01 00:00:00' );
$GLOBALS['__options'][ $legacy_key ] = array( 'verdict' => 'skip', 'reason' => 'judged pre-v8.4.5', 'ts' => time() );
$calls_before = $GLOBALS['__ai_calls'];
$res_legacy   = snt_ai_link_suggest_impl( 31, 30 );
ok( $GLOBALS['__ai_calls'] === $calls_before, 'legacy row is a cache HIT — no AI re-bill for a pre-upgrade judgment' );
ok( 'skip' === ( $res_legacy['verdict'] ?? '' ), 'legacy verdict passes through' );
$new_key = 'sn_link_verdict_' . md5( '31|30' );
ok( is_array( $GLOBALS['__options'][ $new_key ] ?? null ) && 31 === ( $GLOBALS['__options'][ $new_key ]['src_id'] ?? 0 ), 'legacy row migrated to the ID-keyed row with ids + stamp' );
ok( ! isset( $GLOBALS['__options'][ $legacy_key ] ), 'legacy row deleted after migration' );
$GLOBALS['__options'] = array();

echo "\nTest: token budget pin (v8.4.1)\n";
ok( 200 === SNT_AI_LINK_SUGGEST_MAX_TOKENS, 'link budget raised to 200 (two-field response headroom)' );

echo "\nTest: snt_ai_link_apply_impl — happy path\n";
$GLOBALS['__ai_response'] = '{"verdict":"link","reason":"r"}';
$GLOBALS['__options'] = array();
$s = snt_ai_link_suggest_impl( 1, 2 );
$out = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], $s['fingerprint'], $s['target_url'] );
ok( is_array( $out ) && true === ( $out['ok'] ?? false ), 'apply returns ok' );
$written = (string) ( $GLOBALS['__updated']['post_content'] ?? '' );
ok( false !== strpos( $written, '<a href="https://x.test/notes/cheap-option/">honesty has to be the cheap option</a>' ), 'mention wrapped in the target link' );
ok( 1 === substr_count( $written, '<a href="https://x.test/notes/cheap-option/">' ), 'exactly one link inserted' );
ok( false !== strpos( $written, 'Preamble paragraph.' ), 'surrounding content untouched' );

echo "\nTest: v8.4.5 — Apply restamps the source's sibling verdicts (the owner's treadmill)\n";
// Judge → apply → re-scan resurrected every OTHER judged pair on the same
// source, because the apply's own wp_update_post bumped the stamp their keys
// embedded. Apply must re-stamp its post's sibling rows: OUR splice is not
// an owner edit.
$GLOBALS['__options'][ 'sn_pair_verdict_' . md5( '1|50' ) ] = array( 'verdict' => 'skip', 'src_id' => 1, 'tgt_id' => 50, 'src_mod' => '2026-07-01 00:00:00', 'tgt_mod' => 'T', 'ts' => time() );
$GLOBALS['__options'][ 'sn_link_verdict_' . md5( '1|51' ) ] = array( 'verdict' => 'skip', 'src_id' => 1, 'tgt_id' => 51, 'src_mod' => '2026-07-01 00:00:00', 'ts' => time() );
$GLOBALS['__next_modified'] = '2026-07-02 23:00:00'; // the bump a real wp_update_post performs
$out2 = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], $s['fingerprint'], $s['target_url'] );
$GLOBALS['__next_modified'] = null;
ok( is_array( $out2 ) && true === ( $out2['ok'] ?? false ), 'apply succeeds' );
ok( '2026-07-02 23:00:00' === ( $GLOBALS['__options'][ 'sn_pair_verdict_' . md5( '1|50' ) ]['src_mod'] ?? '' ), 'sibling PAIR verdict restamped to the post-apply stamp (stays suppressed on re-scan)' );
ok( '2026-07-02 23:00:00' === ( $GLOBALS['__options'][ 'sn_link_verdict_' . md5( '1|51' ) ]['src_mod'] ?? '' ), 'sibling MENTION verdict restamped too' );
$GLOBALS['__posts'][1]->post_modified_gmt = '2026-07-01 00:00:00'; // restore for later sections

echo "\nTest: apply — multi-occurrence disambiguation via context\n";
// The two occurrences need genuinely distinct 200-char neighborhoods —
// the locator disambiguates by stripped-window similarity, so a fixture
// where both windows cover the same short text cannot resolve (and the
// shipped drift contract falls back to the first occurrence on a tie).
mk_post( 5, 'Multi source', 'source-d',
	'<p>First: honesty has to be the cheap option here, in a paragraph about pricing strategy and the long-term cost of dishonest work, which continues at length so the first occurrence owns a distinct neighborhood of words all its own.</p>' .
	"\n" .
	'<p>Entirely different closing thoughts about UNIQUE-MARKER trust and craft: honesty has to be the cheap option again, this time framed around reader trust and the compounding value of saying true things plainly and often.</p>' );
$raw5   = $GLOBALS['__posts'][5]->post_content;
// Derive the context the way suggest does: stripped window around the SECOND occurrence.
$strip5 = wp_strip_all_tags( strip_shortcodes( $raw5 ) );
$sec_s  = strpos( $strip5, 'honesty has to be the cheap option', strpos( $strip5, 'UNIQUE-MARKER' ) );
$ctx    = trim( substr( $strip5, max( 0, $sec_s - 80 ), 200 ) );
$second = strpos( $raw5, 'honesty has to be the cheap option', strpos( $raw5, 'UNIQUE-MARKER' ) );
$fp     = snt_ai_drift_fingerprint( $raw5, 'honesty has to be the cheap option', $second );
$out = snt_ai_link_apply_impl( 5, 'honesty has to be the cheap option', $ctx, $fp, 'https://x.test/notes/cheap-option/' );
ok( is_array( $out ) && true === ( $out['ok'] ?? false ), 'second-occurrence apply succeeds' );
$written = (string) $GLOBALS['__updated']['post_content'];
ok( false !== strpos( $written, "First: honesty has to be the cheap option here" ), 'FIRST occurrence untouched' );
ok( false !== strpos( $written, 'UNIQUE-MARKER trust and craft: <a href="https://x.test/notes/cheap-option/">honesty' ), 'SECOND occurrence (context match) wrapped' );

echo "\nTest: apply guards\n";
// already inside an <a> → 400.
mk_post( 6, 'Linked source', 'source-e', '<p>see <a href="/elsewhere/">honesty has to be the cheap option</a></p>' );
$raw6 = $GLOBALS['__posts'][6]->post_content;
$p6   = strpos( $raw6, 'honesty' );
$fp6  = snt_ai_drift_fingerprint( $raw6, 'honesty has to be the cheap option', $p6 );
$e = snt_ai_link_apply_impl( 6, 'honesty has to be the cheap option', '', $fp6, 'https://x.test/notes/cheap-option/' );
ok( 'snt_ai_link_already_linked' === $e->get_error_code() && 400 === ( $e->get_error_data()['status'] ?? 0 ), 'anchor inside existing <a> → 400' );

// <aside> before the anchor must NOT trip the inside-anchor guard.
mk_post( 7, 'Aside source', 'source-f', '<aside>note</aside><p>honesty has to be the cheap option</p>' );
$raw7 = $GLOBALS['__posts'][7]->post_content;
$p7   = strpos( $raw7, 'honesty' );
ok( false === snt_ai_link_position_inside_anchor( $raw7, $p7 ), '<aside> does not read as an open <a> (tag-name boundary)' );

// fingerprint mismatch → 409.
$e = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], str_repeat( '0', 32 ), $s['target_url'] );
ok( 'snt_ai_apply_conflict' === $e->get_error_code() && 409 === ( $e->get_error_data()['status'] ?? 0 ), 'fingerprint mismatch → 409' );

// anchor gone → 409.
$e = snt_ai_link_apply_impl( 4, 'honesty has to be the cheap option', '', $s['fingerprint'], $s['target_url'] );
ok( 'snt_ai_apply_conflict' === $e->get_error_code(), 'anchor absent from content → 409' );

// permission → 403.
$GLOBALS['__can_edit'] = false;
$e = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], $s['fingerprint'], $s['target_url'] );
ok( 'snt_ai_capability' === $e->get_error_code(), 'edit_post denial → 403' );
$GLOBALS['__can_edit'] = true;

// cross-host target → 422; empty anchor → 422.
$e = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], $s['fingerprint'], 'https://evil.example/phish' );
ok( 'snt_ai_link_target_invalid' === $e->get_error_code(), 'cross-host target_url → 422' );
$e = snt_ai_link_apply_impl( 1, '', '', $s['fingerprint'], $s['target_url'] );
ok( 'snt_ai_anchor_invalid' === $e->get_error_code(), 'empty anchor → 422' );

// wp_update_post failure → 500.
$GLOBALS['__update_result'] = new WP_Error( 'db', 'boom' );
$e = snt_ai_link_apply_impl( 1, $s['anchor'], $s['context_snippet'], $s['fingerprint'], $s['target_url'] );
ok( 'snt_ai_write_failed' === $e->get_error_code(), 'wp_update_post WP_Error → 500' );
$GLOBALS['__update_result'] = 1;

echo "\nTest: v8.1.1 — mention already inside a link degrades to advice-only\n";
// Same class as the pair-suggest live incident: a mention of the target's
// title can sit inside an existing <a> to a THIRD note; apply would 400.
mk_post( 20, 'Provenance At Every Layer', 'provenance-at-every-layer', '<p>target body</p>' );
mk_post( 21, 'Quoting Source', 'quoting-source',
	"<!-- wp:paragraph -->\n<p>Lead-in text here.</p>\n<!-- /wp:paragraph -->\n<!-- wp:paragraph -->\n<p>Last week I wrote <a href=\"/notes/another-note\">Provenance At Every Layer</a> as a follow-up.</p>\n<!-- /wp:paragraph -->" );
$GLOBALS['__ai_response'] = '{"verdict":"link","reason":"Real reference."}';
$res = snt_ai_link_suggest_impl( 21, 20 );
ok( is_array( $res ) && 'link' === ( $res['verdict'] ?? '' ), 'verdict still computed on inside-anchor degrade' );
ok( false === ( $res['can_apply'] ?? true ), 'mention inside an existing <a> => advice-only (apply would 400)' );
ok( '' === ( $res['anchor'] ?? 'x' ) && -1 === ( $res['position'] ?? 0 ), 'anchor + position emptied when inside a link' );

echo "\nTest: v8.1.1 — happy path gains can_apply true (additive)\n";
$GLOBALS['__posts'][1]->post_modified_gmt = '2026-07-03 00:00:00';
$GLOBALS['__ai_response'] = '{"verdict":"link","reason":"Directly references the essay."}';
$res = snt_ai_link_suggest_impl( 1, 2 );
ok( true === ( $res['can_apply'] ?? false ) && '' !== ( $res['anchor'] ?? '' ), 'normal mention carries can_apply true + full splice contract' );

echo "\nTest: v8.1.1 — prose-preamble JSON salvage (shared parser)\n";
$GLOBALS['__posts'][1]->post_modified_gmt = '2026-07-03 01:00:00';
$GLOBALS['__ai_response'] = 'Sure! {"verdict":"skip","reason":"Coincidental."} Done.';
$res = snt_ai_link_suggest_impl( 1, 2 );
ok( is_array( $res ) && 'skip' === ( $res['verdict'] ?? '' ), 'preamble-wrapped JSON parses via brace salvage' );

echo "\nTest: link_insert cannot break out of an attribute value\n";
// The anchor sits inside an alt and a title, so the link's own quote closes
// the value and the URL's path becomes attributes: `/onclick=alert(1)` is a
// real handler. The splice check reads the post before and after and refuses.
foreach ( array(
	30 => '<figure><img src="/a.jpg" alt="honesty has to be the cheap option"/></figure>',
	31 => '<p><span title="honesty has to be the cheap option">x</span></p>',
) as $id => $markup ) {
	mk_post( $id, 'Attr source', 'attr-' . $id, $markup );
	$GLOBALS['__updated'] = null;
	$raw = $GLOBALS['__posts'][ $id ]->post_content;
	$fpa = snt_ai_drift_fingerprint( $raw, 'honesty has to be the cheap option', strpos( $raw, 'honesty' ) );
	$e   = snt_ai_link_apply_impl( $id, 'honesty has to be the cheap option', '', $fpa, 'https://x.test/onclick=alert(1)' );
	ok( is_wp_error( $e ) && 'snt_sn_apply_active_content' === $e->get_error_code() && array( 30 === $id ? 'a < or > inside <img' : 'a < or > inside <span' ) === ( $e->get_error_data()['constructs'] ?? array() ) && null === $GLOBALS['__updated'], "link_insert into an attribute value is refused by the name of the tag it would break, writing nothing (post $id)" );
}
// Control: the same target_url in a TEXT node is a harmless (odd) path, so it links.
mk_post( 32, 'Text source', 'text-32', '<p>Plainly, honesty has to be the cheap option for everyone.</p>' );
$raw32 = $GLOBALS['__posts'][32]->post_content;
$fp32  = snt_ai_drift_fingerprint( $raw32, 'honesty has to be the cheap option', strpos( $raw32, 'honesty' ) );
$out   = snt_ai_link_apply_impl( 32, 'honesty has to be the cheap option', '', $fp32, 'https://x.test/notes/cheap-option/' );
ok( is_array( $out ) && false !== strpos( (string) $GLOBALS['__updated']['post_content'], '<a href="https://x.test/notes/cheap-option/">honesty has to be the cheap option</a>' ), 'control: a normal link_insert in a text node still writes the link' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
