<?php
/**
 * Standalone tests for the sn_posts consolidated ability (v10.26.0):
 * signal-noise/sn-posts. Absorbs list-posts + get-post-content; neither is
 * touched (new alongside old — verified against the live registrations by
 * tests/mcp-capabilities.php separately).
 *
 * Stub-fidelity notes (mirrors tests/abilities-corpus.php's own harness,
 * since this file reuses inc/corpus-inspect.php's real primitives):
 *   - WP_Query is the stand-in in tests/lib/wp-query-corpus-stub.php: it
 *     filters, orders and pages the fixture registry.
 *   - WP_Post-shaped fixtures are stdClass with the real field names.
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code; public $message; public $data;
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code = $code; $this->message = $message; $this->data = $data;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_data( $code = '' ) { return $this->data; }
		// Added with #984: the refusals this suite now asserts on carry their
		// substance in the MESSAGE (which key was unknown, which are valid).
		// Without this the stub could only check the code, which is exactly the
		// half that was already right.
		public function get_error_message( $code = '' ) { return $this->message; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $x ) { return $x instanceof WP_Error; } }
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }

$GLOBALS['__test_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $cb, $p = 10, $a = 1 ) { $GLOBALS['__test_actions'][ $tag ][] = $cb; return true; }
}

function tf_post( $id, $status, $post_type, $date, $modified, $extra = array() ) {
	$p = new stdClass();
	$p->ID            = $id;
	$p->post_title    = $extra['title'] ?? "Post $id";
	$p->post_name     = $extra['slug'] ?? "post-$id";
	$p->post_status   = $status;
	$p->post_type     = $post_type;
	$p->post_date     = $date;
	$p->post_modified = $modified;
	// #1196: post_modified is SITE-LOCAL wall time; post_modified_gmt is the
	// real UTC instant. Fixture simulates a site tz of America/New_York
	// (UTC-4 during DST: gmt = local + 4h) so a comparison that treats
	// post_modified as if it were already UTC is distinguishable from one
	// that correctly reads post_modified_gmt.
	$p->post_modified_gmt = $extra['modified_gmt'] ?? gmdate( 'Y-m-d H:i:s', strtotime( $modified . ' UTC' ) + 4 * 3600 );
	$p->post_content  = $extra['content'] ?? "Body of post $id.";
	$p->post_excerpt  = '';
	return $p;
}

$GLOBALS['__posts'] = array();
for ( $n = 1; $n <= 22; $n++ ) {
	$GLOBALS['__posts'][ $n ] = tf_post( $n, 'publish', 'post', sprintf( '2026-06-%02d 10:00:00', $n ), sprintf( '2026-07-%02d 10:00:00', $n ) );
}
$GLOBALS['__posts'][23] = tf_post( 23, 'draft', 'post', '2026-06-23 10:00:00', '2026-07-25 10:00:00', array( 'title' => 'Late draft' ) ); // newest-modified of all
$GLOBALS['__posts'][24] = tf_post( 24, 'publish', 'page', '2026-06-24 10:00:00', '2026-06-24 10:00:00', array( 'title' => 'A page', 'content' => 'Page body.' ) );
$GLOBALS['__posts'][25] = tf_post( 25, 'trash', 'post', '2026-06-25 10:00:00', '2026-06-25 10:00:00' );

if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) { return $GLOBALS['__posts'][ (int) $id ] ?? null; }
}
if ( ! function_exists( 'post_type_exists' ) ) {
	function post_type_exists( $t ) { return in_array( $t, array( 'post', 'page', 'revision' ), true ); }
}
if ( ! function_exists( 'get_post_type_object' ) ) {
	function get_post_type_object( $t ) {
		if ( ! post_type_exists( $t ) ) { return null; }
		$o = new stdClass();
		$o->public = in_array( $t, array( 'post', 'page' ), true );
		return $o;
	}
}
if ( ! function_exists( 'wp_get_post_terms' ) ) {
	function wp_get_post_terms( $id, $tax, $args = array() ) { return array(); }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
}
if ( ! function_exists( 'wp_trim_words' ) ) {
	function wp_trim_words( $text, $num = 55, $more = '&hellip;' ) { return (string) $text; }
}

// 2026-10-29: the search surfaces are postmeta, read through
// inc/surface-fields.php. Keyed by post id, then meta key, as core stores them.
$GLOBALS['__meta'] = array();
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) { return $GLOBALS['__meta'][ (int) $id ][ $key ] ?? ''; }
}

// Every walk asks core (WP_Query) for its page; the stand-in reads the
// same fixture registry. modified_since is pinned in full by abilities-sn-posts-modified-since.php.
require __DIR__ . '/lib/wp-query-corpus-stub.php';
require __DIR__ . '/../inc/word-count.php';
require __DIR__ . '/../inc/corpus-inspect.php';
require __DIR__ . '/../inc/abilities-sn-posts.php';
// The thresholds surface_checks grades by, loaded the way production loads them.
require __DIR__ . '/../inc/sn-validate-checks.php';
require __DIR__ . '/../inc/health-check-search-titles.php';

// ─── Telemetry wiring assert: pull in the real telemetry classifier + a wpdb
//     stand-in so one test proves a schema violation records outcome
//     schema_error through the REAL Layer B pipeline, not a re-implemented
//     assumption about it. ───────────────────────────────────────────────
class SN_Test_Wpdb_Posts {
	public $prefix = 'wp_'; public $insert_calls = array();
	public function get_charset_collate() { return 'utf8mb4'; }
	public function insert( $table, $data, $format = null ) { $this->insert_calls[] = array( 'table' => $table, 'data' => $data ); return 1; }
	public function prepare( $sql, ...$args ) { return $sql; }
	public function query( $sql ) { return 0; }
}
$GLOBALS['wpdb'] = new SN_Test_Wpdb_Posts();
$wpdb            = $GLOBALS['wpdb'];
if ( ! function_exists( 'apply_filters' ) ) { function apply_filters( $h, $v ) { return $v; } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $d, $f = 0 ) { return json_encode( $d, $f ); } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = null ) { $GLOBALS['__options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'dbDelta' ) ) { function dbDelta( $sql ) {} }
if ( ! function_exists( 'wp_rand' ) ) { function wp_rand( $a, $b ) { return $b; } } // never fire the prune gate in this fixture.
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
require __DIR__ . '/../inc/mcp/mcp-telemetry.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function eq( $e, $a, $m ) { ok( $e === $a, $m . ( $e === $a ? '' : ' (expected ' . var_export( $e, true ) . ', got ' . var_export( $a, true ) . ')' ) ); }

echo "sn_posts (consolidated) — plugin v10.26.0\n\n";

// ─── Cursor codec ──────────────────────────────────────────────────────
ok( 0 === snt_sn_posts_decode_cursor( null ), 'decode: null cursor -> offset 0' );
ok( 0 === snt_sn_posts_decode_cursor( '' ), 'decode: empty cursor -> offset 0' );
$enc = snt_sn_posts_encode_cursor( 5 );
ok( 5 === snt_sn_posts_decode_cursor( $enc ), 'encode/decode round-trips an offset' );
ok( null === snt_sn_posts_decode_cursor( 'not-valid-base64!!!' ), 'decode: malformed cursor -> null (signals reject)' );
ok( null === snt_sn_posts_decode_cursor( base64_encode( 'not-a-number' ) ), 'decode: base64-valid but non-numeric payload -> null' );

// ─── scope.kind validation ──────────────────────────────────────────────
$bad = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'nonsense' ) ) );
ok( is_wp_error( $bad ) && 'snt_posts_bad_scope' === $bad->get_error_code(), 'unknown scope.kind is rejected' );
ok( 422 === ( $bad->get_error_data()['status'] ?? null ), 'unknown scope.kind carries a 422 status' );

$bad_cursor = snt_ability_sn_posts( array( 'cursor' => '***' ) );
ok( is_wp_error( $bad_cursor ) && 'snt_posts_bad_cursor' === $bad_cursor->get_error_code(), 'malformed cursor is rejected (422)' );

// ─── scope.kind = 'all' (default), pagination ───────────────────────────
$page1 = snt_ability_sn_posts( array( 'max' => 5 ) );
ok( is_array( $page1 ) && true === $page1['ok'], 'default scope (all, post_type=post) returns an ok envelope' );
ok( 5 === $page1['count'], 'page size honors max=5' );
ok( true === $page1['has_more'], 'has_more is true when the walk exceeds one page' );
ok( is_string( $page1['cursor'] ), 'a non-empty next page carries a cursor string' );
ok( ! isset( $page1['posts'][0]['content'] ), 'include_content defaults false — no content field' );

$page2 = snt_ability_sn_posts( array( 'max' => 5, 'cursor' => $page1['cursor'] ) );
ok( 5 === $page2['count'], 'second page also returns 5' );
$ids_p1 = array_column( $page1['posts'], 'post_id' );
$ids_p2 = array_column( $page2['posts'], 'post_id' );
ok( empty( array_intersect( $ids_p1, $ids_p2 ) ), 'two pages never overlap' );
// Deterministic ordering: date DESC + ID DESC tie-break -> post 23 (draft,
// latest post_date is actually post 22's 06-22... wait: post 23's post_date
// is 06-23, the LATEST post_date of all 23 posts) sorts first.
ok( 23 === $page1['posts'][0]['post_id'], 'deterministic order: post 23 (latest post_date, incl. draft status) sorts first' );

// Two posts with one date: the higher ID comes first, also across a page boundary.
$GLOBALS['__posts'][31] = tf_post( 31, 'publish', 'post', '2026-06-22 10:00:00', '2026-06-22 10:00:00' );
$tie = array();
foreach ( array( 0, 1, 2 ) as $at ) {
	$tie[] = snt_ability_sn_posts( array( 'max' => 1, 'cursor' => snt_sn_posts_encode_cursor( $at ) ) )['posts'][0]['post_id'];
}
eq( array( 23, 31, 22 ), $tie, 'two posts with one date: the higher ID comes first, one page after the other' );
unset( $GLOBALS['__posts'][31] );

// Malformed but "beyond range" cursor is a NATURAL empty page, not an error.
$beyond = snt_ability_sn_posts( array( 'cursor' => snt_sn_posts_encode_cursor( 9999 ) ) );
ok( is_array( $beyond ) && 0 === $beyond['count'] && false === $beyond['has_more'], 'an in-range-but-past-the-end cursor returns an empty page, not an error' );

// max clamps (never rejects) above the ceiling.
$clamped = snt_ability_sn_posts( array( 'max' => 500 ) );
ok( 23 === $clamped['count'] && false === $clamped['has_more'], 'max above the 100 ceiling clamps down; the whole 23-post "post" corpus fits one page' );

// ─── scope.kind = 'post_type' ────────────────────────────────────────────
$missing_type = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_type' ) ) );
ok( is_wp_error( $missing_type ) && 'snt_posts_bad_scope' === $missing_type->get_error_code(), 'post_type scope without a post_type is rejected' );

$pages_scope = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_type', 'post_type' => 'page' ), 'include_content' => true ) );
ok( 1 === $pages_scope['count'], 'post_type=page scope finds exactly the 1 page fixture' );
ok( 'Page body.' === ( $pages_scope['posts'][0]['content'] ?? '' ), 'include_content attaches the body when the scope is small enough' );

$bad_type = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_type', 'post_type' => 'revision' ) ) );
ok( is_wp_error( $bad_type ) && 'snt_corpus_unknown_post_type' === $bad_type->get_error_code(), 'internal post type is rejected via the REUSED snt_corpus_post_type_error()' );

// ─── scope.kind = 'modified_since' ──────────────────────────────────────
$since = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'modified_since', 'modified_since' => '2026-07-15 00:00:00' ) ) );
ok( is_array( $since ) && true === $since['ok'], 'modified_since scope returns an ok envelope' );
ok( 9 === $since['count'], 'modified_since=2026-07-15 matches posts 15..22 (8) plus post 23 (07-25) = 9' );
ok( 23 === $since['posts'][0]['post_id'], 'newest-modified sorts first (post 23, modified 07-25)' );
ok( 22 === $since['posts'][1]['post_id'], 'second-newest is post 22 (modified 07-22)' );

$bad_since = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'modified_since', 'modified_since' => 'not-a-date-at-all-xyz' ) ) );
ok( is_wp_error( $bad_since ) && 'snt_posts_bad_scope' === $bad_since->get_error_code(), 'unparseable modified_since is rejected (422)' );

// #1196: the exact boundary from the issue. Site tz America/New_York
// (UTC-4). Post modified 2026-08-31 21:00 LOCAL = 2026-09-01 01:00 UTC —
// AFTER the 2026-09-01T00:00:00Z cutoff, so it must be INCLUDED. Comparing
// the local string as if it were already UTC reads it as BEFORE the cutoff
// and wrongly excludes it.
$GLOBALS['__posts'][30] = tf_post( 30, 'publish', 'post', '2026-08-31 10:00:00', '2026-08-31 21:00:00', array( 'title' => 'Boundary post', 'modified_gmt' => '2026-09-01 01:00:00' ) );
$boundary = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'modified_since', 'modified_since' => '2026-09-01T00:00:00Z' ) ) );
ok( is_array( $boundary ) && true === $boundary['ok'], 'boundary modified_since returns an ok envelope' );
$boundary_ids = array_column( $boundary['posts'], 'post_id' );
ok( in_array( 30, $boundary_ids, true ), 'a post modified after the UTC cutoff (but whose LOCAL clock reads earlier) is included' );
unset( $GLOBALS['__posts'][30] );

// ─── scope.kind = 'post_ids' ─────────────────────────────────────────────
$by_ids = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 1, 2, 25, 999, 1 ) ) ) );
ok( is_array( $by_ids ) && true === $by_ids['ok'], 'post_ids scope returns an ok envelope' );
ok( 2 === $by_ids['count'], 'duplicate IDs collapse; 2 fetchable posts (trash + unknown excluded)' );
$missing = $by_ids['missing']; sort( $missing );
ok( $missing === array( 25, 999 ), 'trash and unknown IDs are reported missing, not silently dropped' );
ok( null === $by_ids['cursor'] && false === $by_ids['has_more'], 'post_ids scope is never paginated (its whole bounded set returns in one page)' );

$empty_ids = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array() ) ) );
ok( is_wp_error( $empty_ids ) && 'snt_posts_bad_scope' === $empty_ids->get_error_code(), 'post_ids scope with an empty array is rejected' );

// ─── include_content HARD cap: reject, never truncate ───────────────────
$cap_hit = snt_ability_sn_posts( array( 'include_content' => true ) ); // default scope resolves to 23 posts > 20
ok( is_wp_error( $cap_hit ) && 'snt_posts_content_cap_exceeded' === $cap_hit->get_error_code(), 'include_content:true over the 20-post cap is REJECTED' );
ok( 422 === ( $cap_hit->get_error_data()['status'] ?? null ), 'the content-cap rejection carries a 422 status' );
$cap_past = snt_ability_sn_posts( array( 'include_content' => true, 'cursor' => snt_sn_posts_encode_cursor( 9999 ) ) );
ok( is_wp_error( $cap_past ) && $cap_hit->get_error_message() === $cap_past->get_error_message(), 'a cursor past the end is rejected with the same words and the same count' );

$many_ids = range( 1, 21 );
$cap_hit_ids = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => $many_ids ), 'include_content' => true ) );
ok( is_wp_error( $cap_hit_ids ) && 'snt_posts_content_cap_exceeded' === $cap_hit_ids->get_error_code(), 'the 20-post cap also applies to an explicit post_ids scope (21 IDs)' );

$exactly_20 = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => range( 1, 20 ) ), 'include_content' => true ) );
ok( ! is_wp_error( $exactly_20 ) && 20 === $exactly_20['count'], 'exactly 20 posts with include_content:true is accepted (the cap, not below it)' );

// Reject-never-truncate: confirm the rejection did NOT return a truncated 20-post page.
ok( is_wp_error( $cap_hit ), 'sanity re-confirm: the 23-post default scope with include_content is an outright error, never a silently truncated 20-row page' );

// ─── Ability registration ────────────────────────────────────────────────
$GLOBALS['__abilities'] = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; }
foreach ( $GLOBALS['__test_actions']['wp_abilities_api_init'] ?? array() as $cb ) { $cb(); }

$a = $GLOBALS['__abilities']['signal-noise/sn-posts'] ?? null;
ok( is_array( $a ), 'signal-noise/sn-posts is registered' );
ok( 'snt_ability_perm_read_corpus' === ( $a['permission_callback'] ?? '' ), 'sn-posts gates on edit_others_posts (corpus READ tier)' );
ok( true === ( $a['meta']['annotations']['readonly'] ?? false ) && false === ( $a['meta']['annotations']['destructive'] ?? true ) && true === ( $a['meta']['annotations']['idempotent'] ?? false ), 'sn-posts is annotated readonly + non-destructive + idempotent' );
ok( 'object' === ( $a['input_schema']['type'] ?? null ) && array() === ( $a['input_schema']['default'] ?? null ), 'sn-posts input schema is bodyless-GET-safe (an object with a top-level default, no required fields)' );
// additionalProperties:false: an undeclared or misspelled flag is refused over MCP
// before the callback runs, so every direct call above would stay green.
ok( 'boolean' === ( $a['input_schema']['properties']['include_surface_checks']['type'] ?? null ), 'the schema declares include_surface_checks, so MCP does not refuse the flag' );

// ─── Telemetry wiring: a REAL sn-posts schema violation, run through the
//     ACTUAL Layer B classifier (inc/mcp/mcp-telemetry.php's status-first
//     sn_mcp_telemetry_classify_wp_error()), records outcome schema_error —
//     not a hand-asserted stand-in for what the classifier would do. ───
$real_error = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'nonsense' ) ) );
ok( is_wp_error( $real_error ), 'sanity: the scenario really does produce a WP_Error' );
$classified = sn_mcp_telemetry_classify_wp_error( $real_error );
ok( 'schema_error' === $classified['outcome'], 'the REAL classifier scores this REAL sn-posts WP_Error (422, snt_posts_bad_scope) as schema_error' );
sn_mcp_telemetry_record( 'signal-noise__sn-posts', array( 'scope' => array( 'kind' => 'nonsense' ) ), 'read', $classified['outcome'], $classified['refusal_gate'], 3 );
ok( 1 === count( $wpdb->insert_calls ), 'telemetry wiring: one row recorded for the sn-posts schema-violation scenario' );
ok( 'schema_error' === $wpdb->insert_calls[0]['data']['outcome'], 'telemetry wiring: the inserted row carries outcome=schema_error end-to-end' );


/* ════════════════════════════════════════════════════════════════════════
 * status + fields filters (#984)
 *
 * Before these existed, sn-posts accepted `status` and `fields`, ignored both,
 * and returned the whole corpus reporting success. A caller could not tell
 * "my filter matched everything" from "my filter was never applied".
 * ════════════════════════════════════════════════════════════════════════ */
echo "\nstatus + fields filters\n";

// REGRESSION PIN, first: omitting both must be byte-identical to before.
$base = snt_ability_sn_posts( array( 'max' => 5 ) );
$again = snt_ability_sn_posts( array( 'max' => 5, 'status' => array(), 'fields' => array() ) );
eq( json_encode( $base['posts'] ), json_encode( $again['posts'] ), 'FILT.1: empty status/fields are the same as omitting them - existing callers see no change' );
ok( isset( $base['filtered'] ) && array() === $base['filtered'], 'FILT.2: the walk scope always reports filtered:[] so the shape is uniform' );

// status narrows, and count follows the filtered set.
$drafts = snt_ability_sn_posts( array( 'status' => array( 'draft' ), 'max' => 100 ) );
$only_drafts = true;
foreach ( $drafts['posts'] as $r ) { if ( 'draft' !== $r['status'] ) { $only_drafts = false; } }
ok( $only_drafts, 'FILT.3: status:["draft"] returns only drafts' );
ok( count( $drafts['posts'] ) > 0, 'FILT.4: ...and it is not vacuously empty (' . count( $drafts['posts'] ) . ' rows)' );
eq( count( $drafts['posts'] ), $drafts['count'], 'FILT.5: count matches the rows actually returned' );
$all = snt_ability_sn_posts( array( 'max' => 100 ) );
ok( count( $drafts['posts'] ) < count( $all['posts'] ), 'FILT.6: NEGATIVE CONTROL - the filtered set is strictly smaller than the unfiltered one, so the filter did something' );

// status filters BEFORE pagination.
$page = snt_ability_sn_posts( array( 'status' => array( 'draft' ), 'max' => 1 ) );
eq( 1, count( $page['posts'] ), 'FILT.7: a status filter with max:1 returns exactly one row' );
ok( true === $page['has_more'] || 1 === count( $drafts['posts'] ), 'FILT.8: ...and has_more describes the FILTERED set, not the whole corpus' );

// fields projects, and always keeps post_id.
$narrow = snt_ability_sn_posts( array( 'fields' => array( 'post_date' ), 'max' => 3 ) );
eq( array( 'post_id', 'post_date' ), array_keys( $narrow['posts'][0] ), 'FILT.9: fields:["post_date"] returns post_id + post_date only' );
$anon = snt_ability_sn_posts( array( 'fields' => array( 'title' ), 'max' => 3 ) );
ok( isset( $anon['posts'][0]['post_id'] ), 'FILT.10: post_id is forced in even when not asked for - an unidentifiable row is not a smaller answer' );

// composed.
$both = snt_ability_sn_posts( array( 'status' => array( 'draft' ), 'fields' => array( 'status' ), 'max' => 100 ) );
eq( array( 'post_id', 'status' ), array_keys( $both['posts'][0] ), 'FILT.11: status and fields compose' );

// an unknown field is a 422 that NAMES it - the whole point of the issue.
$bad_f = snt_ability_sn_posts( array( 'fields' => array( 'not_a_key' ) ) );
ok( is_wp_error( $bad_f ), 'FILT.12: an unknown field name REFUSES rather than silently returning a full row' );
eq( 422, (int) ( $bad_f->get_error_data()['status'] ?? 0 ), 'FILT.13: ...as a 422' );
ok( false !== strpos( $bad_f->get_error_message(), 'not_a_key' ), 'FILT.14: ...naming the offending key' );
ok( false !== strpos( $bad_f->get_error_message(), 'post_date' ), 'FILT.15: ...and listing the valid ones' );

$bad_s = snt_ability_sn_posts( array( 'status' => array( 'nonsense' ) ) );
ok( is_wp_error( $bad_s ) && false !== strpos( $bad_s->get_error_message(), 'nonsense' ), 'FILT.16: an unknown status refuses and names it' );

// content is gated on include_content.
$gated = snt_ability_sn_posts( array( 'fields' => array( 'content' ) ) );
ok( is_wp_error( $gated ) && false !== strpos( $gated->get_error_message(), 'include_content' ), 'FILT.17: fields:["content"] without include_content refuses and says which flag to set' );

// the field list is DERIVED from the row builder, not hardcoded.
$derived = snt_sn_posts_field_names();
eq( array_keys( snt_sn_posts_attach_surfaces( snt_corpus_post_row( (object) array( 'ID' => 0 ) ), false ) ), $derived, 'FILT.18: the valid-field list is derived from the row builder (the corpus row plus the search surfaces), so the two cannot drift' );


/* ── v13.108.0 — note-dossier ABSORBED as an opt-in field ──────────────────
 * The verdict was recorded in tests/mcp-capabilities.php as absorption-planned;
 * this is the build. New alongside old: signal-noise/note-dossier stays
 * registered and untouched, exactly as list-posts and get-post-content did.
 * The stub below IS the absorbed reader, so these assertions prove the wiring,
 * not the dossier's own content (that has its own suite). ── */
echo "Group: note-dossier absorbed into sn-posts\n";
if ( ! function_exists( 'snt_ability_note_dossier' ) ) {
	function snt_ability_note_dossier( $input ) {
		$GLOBALS['__dossier_calls'][] = $input;
		if ( 999 === (int) ( $input['post_id'] ?? 0 ) ) {
			return new WP_Error( 'snt_dossier_boom', 'ledger unreachable' );
		}
		return array( 'is_public' => true, 'blocks' => array(), 'fetched_at' => 123, 'days' => (int) ( $input['days'] ?? 0 ) );
	}
}
$GLOBALS['__dossier_calls'] = array();

$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'scope' => array( 'kind' => 'all' ) ) );
ok( is_wp_error( $r ) && 422 === ( $r->get_error_data()['status'] ?? 0 ), 'include_dossier on a corpus WALK is refused 422 — a per-note deep read is not a walk' );

$many = range( 1, SNT_SN_POSTS_MAX_DOSSIER_IDS + 1 );
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => $many ) ) );
ok( is_wp_error( $r ) && 'snt_posts_dossier_cap_exceeded' === $r->get_error_code(), 'over the dossier cap it REJECTS (422), never truncates — ' . SNT_SN_POSTS_MAX_DOSSIER_IDS . ' is the ceiling' );
ok( SNT_SN_POSTS_MAX_DOSSIER_IDS < SNT_CORPUS_MAX_CONTENT_IDS, 'the dossier cap is TIGHTER than the content cap — a dossier is subsystem reads, a body is one column' );

$first = array_key_first( $GLOBALS['__posts'] );
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( ! is_wp_error( $r ) && isset( $r['posts'][0]['dossier'] ), 'include_dossier attaches a dossier to the row' );
ok( 30 === (int) ( $GLOBALS['__dossier_calls'][0]['days'] ?? 0 ), 'dossier_days defaults to 30' );

$GLOBALS['__dossier_calls'] = array();
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'dossier_days' => 90, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( 90 === (int) ( $GLOBALS['__dossier_calls'][0]['days'] ?? 0 ), 'dossier_days passes through' );
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'dossier_days' => 4, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( 30 === (int) ( $GLOBALS['__dossier_calls'][1]['days'] ?? 0 ), 'an out-of-enum dossier_days falls back to 30 rather than reaching the reader' );

$r = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( ! is_wp_error( $r ) && ! isset( $r['posts'][0]['dossier'] ), 'without include_dossier the row carries NO dossier key — opt-in, not default' );

$r = snt_ability_sn_posts( array( 'fields' => array( 'dossier' ), 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( is_wp_error( $r ), "'dossier' is not a selectable field without include_dossier:true" );
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'fields' => array( 'dossier' ), 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( $first ) ) ) );
ok( ! is_wp_error( $r ) && isset( $r['posts'][0]['dossier'] ) && isset( $r['posts'][0]['post_id'] ), "'dossier' IS selectable with include_dossier, and post_id rides along as always" );

$GLOBALS['__posts'][999] = (object) array( 'ID' => 999, 'post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'boom', 'post_content' => '', 'post_date' => '2026-01-01 00:00:00', 'post_modified' => '2026-01-01 00:00:00', 'post_name' => 'boom' );
$r = snt_ability_sn_posts( array( 'include_dossier' => true, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 999 ) ) ) );
ok( ! is_wp_error( $r ) && isset( $r['posts'][0]['dossier']['error'] ) && 'snt_dossier_boom' === $r['posts'][0]['dossier']['error'],
	'a dossier that cannot be composed becomes an ERROR BLOCK on the row — never omitted, never a zero' );
unset( $GLOBALS['__posts'][999] );

echo "\nSearch surfaces (2026-10-29)\n";
$GLOBALS['__meta'] = array(
	1 => array( '_sn_seo_title' => str_repeat( 's', 57 ), '_sn_meta_description' => str_repeat( 'd', 152 ), '_sn_og_card_title' => 'Card one', '_sn_focus_keyword' => 'not a surface' ),
	2 => array( '_sn_meta_description' => str_repeat( 'd', 161 ), '_sn_seo_title' => str_repeat( 's', 66 ) ),
	3 => array( '_sn_meta_description' => str_repeat( 'd', 139 ) ),
);
$r   = snt_ability_sn_posts( array( 'fields' => array( 'seo_title', 'meta_description' ), 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 1, 4 ) ) ) );
$one = $r['posts'][0] ?? array();
eq( array( 'post_id', 'seo_title', 'meta_description' ), array_keys( $one ), 'fields selects the surfaces like any row key, post_id first' );
eq( str_repeat( 's', 57 ), $one['seo_title'] ?? null, 'seo_title is the stored _sn_seo_title' );
eq( str_repeat( 'd', 152 ), $one['meta_description'] ?? null, 'meta_description is the stored _sn_meta_description' );
eq( '', $r['posts'][1]['meta_description'] ?? null, 'an unset surface is "", not null and not absent' );

$full = snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 1 ) ) ) )['posts'][0];
eq( 'Card one', $full['og_card_title'] ?? null, 'the full row (no fields) carries og_card_title too' );
ok( ! array_key_exists( 'focus_keyword', $full ), 'focus_keyword is written by surfaces but is not a search surface, so the row leaves it out' );
ok( ! array_key_exists( 'surface_checks', $full ), 'surface_checks is opt-in: absent without the flag' );

$walk = snt_ability_sn_posts( array( 'fields' => array( 'meta_description' ), 'max' => 100 ) );
ok( ! is_wp_error( $walk ) && $walk['count'] > SNT_CORPUS_MAX_CONTENT_IDS, 'the surfaces ride a corpus walk past include_content\'s cap: postmeta, not bodies' );
$by_id = array_column( $walk['posts'] ?? array(), null, 'post_id' );
eq( str_repeat( 'd', 152 ), $by_id[1]['meta_description'] ?? null, 'the walk path reads the stored value, not just the post_ids path' );
eq( '', $by_id[5]['meta_description'] ?? null, 'and reports an unset one on the walk as ""' );
$walk_c = array_column( snt_ability_sn_posts( array( 'include_surface_checks' => true, 'max' => 100 ) )['posts'] ?? array(), null, 'post_id' );
eq( 'long', $walk_c[2]['surface_checks']['meta_description']['status'] ?? null, 'include_surface_checks grades the walk too' );

$typo = snt_ability_sn_posts( array( 'fields' => array( 'seo_titel' ) ) );
ok( is_wp_error( $typo ) && 422 === ( $typo->get_error_data()['status'] ?? 0 ) && false !== strpos( $typo->get_error_message(), 'seo_title' ),
	'a misspelled surface is a 422 whose valid-key list names seo_title' );

$gated = snt_ability_sn_posts( array( 'fields' => array( 'surface_checks' ) ) );
ok( is_wp_error( $gated ) && false !== strpos( $gated->get_error_message(), 'include_surface_checks:true' ), "'surface_checks' is selectable only with include_surface_checks:true, and the refusal says so" );

$c    = snt_ability_sn_posts( array( 'include_surface_checks' => true, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 1, 2, 3, 4 ) ) ) );
$chk  = array_column( array_map( static fn( $row ) => array( 'id' => $row['post_id'], 'c' => $row['surface_checks'] ), $c['posts'] ), 'c', 'id' );
eq( array( 'length' => 152, 'status' => 'ok' ), $chk[1]['meta_description'], '152 characters is inside the validator\'s range: ok' );
eq( array( 'length' => 57, 'status' => 'ok' ), $chk[1]['seo_title'], 'a 57-character title is ok' );
eq( 'long', $chk[2]['meta_description']['status'], '161 characters is long' );
eq( 'long', $chk[2]['seo_title']['status'], 'a 66-character title is past the health check\'s ceiling: long' );
eq( 'short', $chk[3]['meta_description']['status'], '139 characters is short' );
eq( array( 'length' => 0, 'status' => 'empty' ), $chk[4]['meta_description'], 'an unset description is empty, length 0' );
eq( 'empty', $chk[3]['seo_title']['status'], 'an unset title is empty, never short: seo_title has no floor' );
eq( 'short', snt_surface_length_check( 'meta_description', str_repeat( 'd', SNT_SN_VALIDATE_META_DESC_SOFT_MIN - 1 ) )['status'], 'the floor is the validator\'s constant: one under it is short' );
eq( 'ok', snt_surface_length_check( 'meta_description', str_repeat( 'd', SNT_SN_VALIDATE_META_DESC_SOFT_MAX ) )['status'], 'and its ceiling is inclusive, as the validator\'s is' );
eq( 'ok', snt_surface_length_check( 'seo_title', str_repeat( 's', SN_HEALTH_SEARCH_TITLE_MAX ) )['status'], 'the title ceiling is the health check\'s constant, inclusive' );
eq( 'ok', snt_surface_length_check( 'seo_title', str_repeat( 's', SN_HEALTH_SEARCH_TITLE_MAX ) . ' ' )['status'], 'the title is measured trimmed, as the health check measures it' );
eq( array( 'length' => 3, 'status' => 'empty' ), snt_surface_length_check( 'meta_description', '   ' ), 'a whitespace-only description is empty; its length is untrimmed, as the validator counts' );
eq( array( 'length' => 0, 'status' => 'empty' ), snt_surface_length_check( 'seo_title', '   ' ), 'a whitespace-only title is empty, length 0' );
eq( array( 'meta_description' => '_sn_meta_description', 'og_card_title' => '_sn_og_card_title', 'seo_title' => '_sn_seo_title', 'focus_keyword' => '_sn_focus_keyword' ), snt_surface_meta_keys(),
	'the map is exactly the four keys the publish write stores under (inc/abilities-update-post-surfaces.php), in sn-apply\'s order' );

$src = (string) file_get_contents( __DIR__ . '/../inc/surface-fields.php' ) . (string) file_get_contents( __DIR__ . '/../inc/abilities-sn-posts.php' );
ok( 0 === preg_match( '/\\b(140|160|65)\\b/', $src ), 'no threshold is restated: neither file carries 140, 160 or 65 as a literal' );
$diff = (string) file_get_contents( __DIR__ . '/../inc/sn-apply/executors-diff-parts.php' );
ok( 0 === preg_match( "/'_sn_(meta_description|seo_title|og_card_title|focus_keyword)'/", $diff ), 'sn-apply\'s surfaces diff and revision write spell no meta key of their own: one map, in inc/surface-fields.php' );
$GLOBALS['__meta'] = array();


echo "Group: the staged changes that wait, per row\n";
/** The reader's own answers are pinned in tests/abilities-sn-apply-restore-revision.php. */
function snt_sn_apply_waiting_changes( $post_id ) { return 1 === (int) $post_id ? array( array( 'revision_id' => 71 ) ) : array(); }
require __DIR__ . '/../inc/sn-apply/restore-revision.php';
require __DIR__ . '/../inc/sn-apply/revision.php';
snt_sn_apply_stage_meta( 2, '_sn_meta_description', 'A description that waits.' );
$staged = static fn( $input, $ids = array( 1, 2 ) ) => snt_ability_sn_posts( $input + array( 'include_staged_changes' => true, 'scope' => array( 'kind' => 'post_ids', 'post_ids' => $ids ) ) );
ok( 'boolean' === ( $a['input_schema']['properties']['include_staged_changes']['type'] ?? null ), 'the schema declares include_staged_changes' );
eq( array( array( array( 'revision_id' => 71 ) ), array() ), array_column( $staged( array() )['posts'] ?? array(), 'staged_changes' ), 'each row has its list, empty when nothing waits' );
ok( ! isset( snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => array( 1 ) ) ) )['posts'][0]['staged_changes'] ), 'without the flag the row has no such key' );
eq( array( 'post_id' => 1, 'staged_changes' => array( array( 'revision_id' => 71 ) ) ), $staged( array( 'fields' => array( 'staged_changes' ) ), array( 1 ) )['posts'][0] ?? null, "'staged_changes' is selectable with the flag" );
eq( array( array(), array( '_sn_meta_description' => 'A description that waits.' ) ), array_column( $staged( array() )['posts'] ?? array(), 'staged_meta_pending' ), 'a search description staged alone makes no revision: it is in the row as staged_meta_pending' );
eq( array( 'post_id' => 2, 'staged_meta_pending' => array( '_sn_meta_description' => 'A description that waits.' ) ), $staged( array( 'fields' => array( 'staged_meta_pending' ) ), array( 2 ) )['posts'][0] ?? null, "'staged_meta_pending' is selectable with the flag" );
ok( str_contains( $a['description'], 'staged_meta_pending' ), 'the description names it' );
$r = snt_ability_sn_posts( array( 'include_staged_changes' => true ) );
ok( is_wp_error( $r ) && 422 === $r->get_error_data()['status'] && str_contains( $r->get_error_message(), 'post_ids' ), 'on a walk it is refused, and the answer names the scope to use' );
$r = $staged( array(), range( 1, SNT_SN_POSTS_MAX_DOSSIER_IDS + 1 ) );
ok( is_wp_error( $r ) && 422 === $r->get_error_data()['status'], 'over the cap it is refused, never cut short' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
