<?php
/**
 * Search Console URL Inspection coverage — v13.63.0.
 *
 * Properties: (1) normalization derives `indexed` from Google's coverageState
 * wording and never guesses (missing state → null; a transport error → an
 * error entry); (2) the sync inspects every published post once, keyed by the
 * weave join key, posts the property as siteUrl, and stores errors as errors;
 * (3) readers never fetch; (4) the summary counts indexed / not / unknown /
 * errors and lists the not-indexed paths and canonical mismatches; (5) the
 * cron equals readiness (schedule when ready, unschedule when not) and is on
 * the opt-in gate map so cron_health does not call its absence "missing".
 */

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }
if ( ! defined( 'DAY_IN_SECONDS' ) ) { define( 'DAY_IN_SECONDS', 86400 ); }
function __( $s, $d = null ) { return $s; }
function _n( $a, $b, $n, $d = null ) { return 1 === (int) $n ? $a : $b; }
function number_format_i18n( $n, $dec = 0 ) { return number_format( (float) $n, (int) $dec ); }
$GLOBALS['__hooks'] = array();
function add_action( $t, $c, $p = 10, $a = 1 ) { $GLOBALS['__hooks'][] = array( $t, $c ); return true; }
function add_filter( $t, $c, $p = 10, $a = 1 ) { return true; }
class WP_Error { public $c; public $m; public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; } public function get_error_code() { return $this->c; } public function get_error_message() { return $this->m; } }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
$GLOBALS['__opt'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__opt'] ) ? $GLOBALS['__opt'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__opt'][ $k ] = $v; $GLOBALS['__writes'][] = $k; return true; }
$GLOBALS['__writes'] = array(); $GLOBALS['__seen_mid_run'] = array();
$GLOBALS['__sched'] = array();
function wp_next_scheduled( $h, $args = array() ) { return $GLOBALS['__sched'][ $h . '|' . json_encode( $args ) ] ?? ( $GLOBALS['__sched'][ $h ] ?? false ); }
function wp_schedule_single_event( $ts, $h, $args = array() ) { $GLOBALS['__sched'][ $h . '|' . json_encode( $args ) ] = array( $ts, 'single' ); $GLOBALS['__singles'][] = array( $ts, $h, $args ); return true; }
$GLOBALS['__singles'] = array();
$GLOBALS['__post_objects'] = array();
function get_post( $id ) { return $GLOBALS['__post_objects'][ (int) $id ] ?? null; }
function wp_schedule_event( $ts, $rec, $h ) { $GLOBALS['__sched'][ $h ] = array( $ts, $rec ); return true; }
function wp_unschedule_event( $ts, $h ) { unset( $GLOBALS['__sched'][ $h ] ); return true; }
$GLOBALS['__ready'] = true;
function snt_gsc_sync_is_ready() { return $GLOBALS['__ready']; }
function sn_setting( $k, $d = null ) { return 'search_console.property' === $k ? 'https://example.test/' : $d; }
$GLOBALS['__posts'] = array( 11 => 'https://example.test/notes/alpha/', 12 => 'https://example.test/notes/beta/', 13 => 'https://example.test/notes/gamma/' );
function get_posts( $a ) { $GLOBALS['__get_posts_args'] = $a; return array_keys( $GLOBALS['__posts'] ); }
function get_permalink( $id ) { $id = is_object( $id ) ? (int) $id->ID : $id; return $GLOBALS['__posts'][ $id ] ?? ''; }
// 2026-10-22: targets ask sn_post_is_indexable(), which reads the post and its meta.
foreach ( array_keys( $GLOBALS['__posts'] ) as $sn_id ) {
	$GLOBALS['__post_objects'][ $sn_id ] = (object) array( 'ID' => $sn_id, 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '' );
}
$GLOBALS['__meta'] = array();
function get_post_meta( $id, $k, $s = false ) { return $GLOBALS['__meta'][ (int) $id ][ $k ] ?? ''; }
// The TAXONOMY seam (v13.109.0). Declared here, before the module loads, so
// function_exists('get_terms') is TRUE — without these the tag branch is
// skipped silently and every assertion about it passes vacuously.
$GLOBALS['__terms'] = array();
function get_terms( $a ) { $GLOBALS['__get_terms_args'] = $a; $o = array(); foreach ( $GLOBALS['__terms'] as $tid => $url ) { $t = new stdClass(); $t->term_id = $tid; $o[] = $t; } return $o; }
function get_term_link( $tid, $tax = '' ) { return $GLOBALS['__terms'][ $tid ] ?? new WP_Error( 'bad_term', 'no such term' ); }

// The network seam: url => response.
$GLOBALS['__api'] = array(); $GLOBALS['__posted'] = array();
function snt_gsc_api_post( $url, $body, $timeout = 30 ) { $GLOBALS['__posted'][] = array( $url, $body, $timeout ); $GLOBALS['__seen_mid_run'][] = get_option( SNT_GSC_COVERAGE_OPTION, null ); $k = $body['inspectionUrl']; return $GLOBALS['__api'][ $k ] ?? new WP_Error( 'snt_gsc_api_error', 'HTTP 500' ); }

require_once __DIR__ . '/../inc/path-join-key.php';
require_once __DIR__ . '/../inc/search-console-coverage.php';

echo "search console coverage — v13.63.0\n\n";
$NOW = 1_800_000_000;
$indexed = static fn( $canon = 'https://example.test/notes/alpha/' ) => array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'PASS', 'coverageState' => 'Submitted and indexed', 'indexingState' => 'INDEXING_ALLOWED', 'robotsTxtState' => 'ALLOWED', 'pageFetchState' => 'SUCCESSFUL', 'crawledAs' => 'MOBILE', 'lastCrawlTime' => '2026-08-28T10:00:00Z', 'googleCanonical' => $canon, 'userCanonical' => 'https://example.test/notes/alpha/' ) ) );
$crawled_not = array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'NEUTRAL', 'coverageState' => 'Crawled - currently not indexed', 'indexingState' => 'INDEXING_ALLOWED', 'lastCrawlTime' => '2026-08-01T00:00:00Z' ) ) );
$discovered  = array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'NEUTRAL', 'coverageState' => 'Discovered - currently not indexed' ) ) );

// ─── (1) normalization ───
$n = snt_gsc_coverage_normalize( $indexed(), $NOW );
ok( true === $n['indexed'] && 'PASS' === $n['verdict'] && true === $n['canonical_match'] && '2026-08-28T10:00:00Z' === $n['last_crawl_time'], 'Submitted and indexed → indexed:true, canonical match, crawl time carried' );
ok( false === snt_gsc_coverage_normalize( $crawled_not, $NOW )['indexed'] && false === snt_gsc_coverage_normalize( $discovered, $NOW )['indexed'], '"Crawled - currently not indexed" and "Discovered - …" → indexed:false' );
ok( true === snt_gsc_coverage_normalize( array( 'inspectionResult' => array( 'indexStatusResult' => array( 'coverageState' => 'Indexed, not submitted in sitemap' ) ) ), $NOW )['indexed'], '"Indexed, not submitted in sitemap" → indexed:true (Google\'s wording, not ours)' );
$nc = snt_gsc_coverage_normalize( array( 'inspectionResult' => array( 'indexStatusResult' => array( 'verdict' => 'NEUTRAL' ) ) ), $NOW );
ok( null === $nc['indexed'] && null === $nc['canonical_match'], 'missing coverageState / canonicals → null, never a guessed false' );
ok( false === snt_gsc_coverage_normalize( $indexed( 'https://example.test/notes/other/' ), $NOW )['canonical_match'], 'a differing Google canonical → canonical_match:false' );
$e = snt_gsc_coverage_normalize( new WP_Error( 'snt_gsc_api_error', 'Search Console API error (HTTP 429): quota' ), $NOW );
ok( 'snt_gsc_api_error' === $e['error'] && false !== strpos( $e['message'], '429' ) && ! isset( $e['indexed'] ), 'a transport/API error is an error entry carrying Google\'s words, with no indexed field at all' );
ok( 'no_index_status' === snt_gsc_coverage_normalize( array( 'inspectionResult' => array() ), $NOW )['error'], 'a 200 with no indexStatusResult is an error, not "unknown coverage"' );

// ─── (2) the sync ───
$GLOBALS['__api'] = array( 'https://example.test/notes/alpha/' => $indexed(), 'https://example.test/notes/beta/' => $crawled_not ); // gamma → error
$p = snt_gsc_coverage_sync();
ok( is_array( $p ) && 3 === $p['inspected'] && 1 === $p['errors'] && false === $p['capped'], 'sync: three posts inspected, one API error counted as an error' );
ok( array( '/notes/alpha', '/notes/beta', '/notes/gamma' ) === array_keys( $p['entries'] ), 'entries keyed by the WEAVE join key (trailing slash stripped) — the same spelling the GSC rows and the scan use' );
ok( 11 === $p['entries']['/notes/alpha']['post_id'] && 'https://example.test/notes/alpha/' === $p['entries']['/notes/alpha']['url'], 'each entry carries post_id + the exact URL inspected' );
ok( 'post' === ( $p['entries']['/notes/alpha']['kind'] ?? '' ) && 0 === ( $p['entries']['/notes/alpha']['term_id'] ?? -1 ), 'and names its kind, so a consumer never has to infer it from the path' );
ok( SNT_GSC_INSPECT_URL === $GLOBALS['__posted'][0][0] && 'https://example.test/' === $GLOBALS['__posted'][0][1]['siteUrl'] && 'https://example.test/notes/alpha/' === $GLOBALS['__posted'][0][1]['inspectionUrl'], 'POSTs the absolute inspection URL with the property as siteUrl and the permalink as inspectionUrl' );
ok( SNT_GSC_COVERAGE_MAX_URLS === ( $GLOBALS['__get_posts_args']['posts_per_page'] ?? 0 ) && 'publish' === ( $GLOBALS['__get_posts_args']['post_status'] ?? '' ), 'walks published content, bounded by the per-run cap' );

/* ── THE POPULATION (v13.109.0) ────────────────────────────────────────────
 * Nothing pinned WHICH post types were walked, and for a long time it was
 * `post` alone. Every Page — the provenance hub and its three essays, the
 * maturity pages, Start Here — was therefore absent from the coverage map,
 * and its zero-impression reading looked like a negative finding when it was
 * actually an unanswerable question. This map is the ONLY discriminator
 * between "not indexed" and "indexed with no query demand"; a population that
 * silently omits a third of the site cannot be that.
 *
 * Asserted as a SET, not as a literal: the bug was a scalar 'post' where an
 * array belonged, so `=== 'post'` is exactly the shape that must never
 * return true again.
 */
$sn_types = $GLOBALS['__get_posts_args']['post_type'] ?? null;
ok( is_array( $sn_types ), 'the population is a SET of post types — a bare scalar is the shape that silently excluded pages' );
ok( is_array( $sn_types ) && in_array( 'post', $sn_types, true ), 'posts are inspected (the notes corpus)' );
ok( is_array( $sn_types ) && in_array( 'page', $sn_types, true ), 'and PAGES are inspected — /provenance, its essays, the maturity pages' );
ok( false === ( $GLOBALS['__get_posts_args']['has_password'] ?? null ), 'password-protected content is excluded — its coverage is not public business' );
ok( $p === get_option( SNT_GSC_COVERAGE_OPTION ), 'stored as one option' );
$GLOBALS['__ready'] = false;
ok( is_wp_error( snt_gsc_coverage_sync() ), 'not ready → WP_Error, nothing inspected' );
$GLOBALS['__ready'] = true;

// ─── (3) readers never fetch ───
$before = count( $GLOBALS['__posted'] );
ok( false === snt_gsc_coverage_for_path( 'https://example.test/notes/beta/' )['indexed'] && null === snt_gsc_coverage_for_path( '/notes/nope' ) && $before === count( $GLOBALS['__posted'] ), 'for_path joins through the key (a full URL finds /notes/beta) and never posts' );

// ─── (4) the summary ───
$s = snt_gsc_coverage_summary( snt_gsc_coverage_data() );
ok( 1 === $s['indexed'] && 1 === $s['not_indexed'] && 0 === $s['unknown'] && 1 === $s['errors'] && 3 === $s['inspected'], 'summary: 1 indexed, 1 not, 1 error' );
ok( array( '/notes/beta' ) === array_column( $s['not_indexed_paths'], 'path' ) && 'Crawled - currently not indexed' === $s['not_indexed_paths'][0]['coverage_state'], 'the not-indexed list names the path and Google\'s coverage state' );
ok( array( 'Submitted and indexed' => 1, 'Crawled - currently not indexed' => 1 ) === $s['by_coverage_state'], 'coverage states tallied verbatim' );
ok( false === snt_gsc_coverage_summary( null )['synced'] && 0 === snt_gsc_coverage_summary( null )['inspected'], 'never synced → synced:false, zeros are real zeros of a run that did not happen' );

// ─── (5) cron equals readiness; on the gate map ───
ok( in_array( SNT_GSC_COVERAGE_HOOK, array_map( static fn( $h ) => $h[0], $GLOBALS['__hooks'] ), true ), 'the cron action is registered' );
snt_gsc_coverage_schedule();
ok( 'weekly' === ( $GLOBALS['__sched'][ SNT_GSC_COVERAGE_HOOK ][1] ?? '' ), 'ready → scheduled weekly' );
$GLOBALS['__ready'] = false; snt_gsc_coverage_schedule();
ok( ! isset( $GLOBALS['__sched'][ SNT_GSC_COVERAGE_HOOK ] ), 'not ready → unscheduled (absence-when-false is correct, not missing)' );
require_once __DIR__ . '/lib/inc-population.php';
$cd = snt_test_cron_dashboard_src(); // 2026-10-14: the gate map moved to a parts file; read every part.
ok( 1 === preg_match( "/'SNT_GSC_COVERAGE_HOOK',\s*'sn_gsc_coverage_weekly',\s*'snt_gsc_sync_is_ready'/", $cd ), 'the opt-in gate map pairs the hook with snt_gsc_sync_is_ready (cron_health must not call readiness-absence "missing")' );
ok( 1 === preg_match( "/'SNT_GSC_COVERAGE_HOOK',\s*'sn_gsc_coverage_weekly'\s*\)/", $cd ), 'and it is on the SN-owned hooks list' );


// ─── v13.64.0: incremental, resumable, timed ───
echo "\nGroup: v13.64.0 — a slow or interrupted run keeps what it got\n";
$GLOBALS['__ready'] = true; $GLOBALS['__opt'] = array(); $GLOBALS['__writes'] = array(); $GLOBALS['__posted'] = array(); $GLOBALS['__seen_mid_run'] = array();
$GLOBALS['__api'] = array( 'https://example.test/notes/alpha/' => $indexed(), 'https://example.test/notes/beta/' => $crawled_not );
$p2 = snt_gsc_coverage_sync();
ok( 15 === ( $GLOBALS['__posted'][0][2] ?? 0 ), 'each inspection carries the 15s per-call timeout, not the client\'s 30s default' );
$mid = $GLOBALS['__seen_mid_run'];
ok( is_array( $mid[1] ) && 1 === count( $mid[1]['entries'] ) && false === $mid[1]['complete'], 'INCREMENTAL: before the 2nd inspection the option already holds the 1st entry, complete:false' );
ok( is_array( $mid[2] ) && 2 === count( $mid[2]['entries'] ) && false === $mid[2]['complete'], 'and before the 3rd it holds two' );
ok( true === $p2['complete'] && 3 === $p2['inspected'] && 0 === $p2['skipped'], 'the finished payload is complete with every target inspected' );
$st = snt_gsc_coverage_last_status();
ok( is_array( $st ) && true === $st['ok'] && $st['finished_at'] >= $st['started_at'] && 3 === $st['targets'] && 1 === $st['errors'], 'status record: ok, timing, targets, errors' );
ok( SNT_GSC_COVERAGE_STATUS === $GLOBALS['__writes'][0] && null === get_option( 'x', null ), 'the status record is written FIRST (started, ok:null) — "is it running" is answerable' );
// resume: fresh entries are kept and not re-inspected; ERROR entries are re-tried
$GLOBALS['__posted'] = array();
$p3 = snt_gsc_coverage_sync();
ok( 1 === count( $GLOBALS['__posted'] ) && 'https://example.test/notes/gamma/' === $GLOBALS['__posted'][0][1]['inspectionUrl'], 'RESUME: only the errored gamma is re-inspected; alpha and beta are fresh and skipped' );
ok( 2 === $p3['skipped'] && 3 === $p3['inspected'] && true === $p3['complete'], 'skipped counted, map still complete' );
$GLOBALS['__posted'] = array();
snt_gsc_coverage_sync( true );
ok( 3 === count( $GLOBALS['__posted'] ), 'force: everything re-inspected' );
// an interrupted run reads as incomplete
$partial = get_option( SNT_GSC_COVERAGE_OPTION ); $partial['complete'] = false; update_option( SNT_GSC_COVERAGE_OPTION, $partial );
ok( false === snt_gsc_coverage_summary( snt_gsc_coverage_data() )['complete'] && true === snt_gsc_coverage_summary( snt_gsc_coverage_data() )['synced'], 'summary: complete:false while synced:true — a partial map is a partial map, not an absent one' );


// ─── v13.65.0: inbound links ride the not-indexed rows ───
echo "\nGroup: v13.65.0 inbound links\n";
$GLOBALS['__ready'] = true; $GLOBALS['__opt'] = array(); $GLOBALS['__api'] = array( 'https://example.test/notes/alpha/' => $indexed(), 'https://example.test/notes/beta/' => $crawled_not );
snt_gsc_coverage_sync( true );
$s0 = snt_gsc_coverage_summary( snt_gsc_coverage_data() );
ok( false === $s0['inbound_available'] && null === $s0['not_indexed_paths'][0]['inbound_links'], 'no counts passed → inbound_available:false and inbound_links:null (not computed, not zero)' );
$s1 = snt_gsc_coverage_summary( snt_gsc_coverage_data(), array( '/notes/beta' => array( 'inbound' => 3, 'linked_from' => array( 11, 12, 13 ) ) ) );
ok( true === $s1['inbound_available'] && 3 === $s1['not_indexed_paths'][0]['inbound_links'], 'counts passed → the not-indexed row carries its inbound count' );
$s2 = snt_gsc_coverage_summary( snt_gsc_coverage_data(), array() );
ok( null === $s2['not_indexed_paths'][0]['inbound_links'], '2026-10-22: counts computed but the path absent → null: the graph holds every published note and page, so a path it lacks is not a node (unknown), never a zero' );
$s3 = snt_gsc_coverage_summary( snt_gsc_coverage_data(), array( '/notes/beta' => array( 'inbound' => 0, 'linked_from' => array() ) ) );
ok( 0 === $s3['not_indexed_paths'][0]['inbound_links'], '   ...and a node with no inbound links is a real zero' );


/* ── TAG ARCHIVES + THE ID COLLISION (v13.109.0) ───────────────────────────
 * Tag archives are NOT in the sitemap (core emits posts-post and posts-page
 * only) and yet six of them earn impressions — Google reached them by
 * following links. A URL that ranks and has never been inspected is precisely
 * the blind spot this map exists to close.
 *
 * The collision case below is the reason targets are keyed "post:<id>" /
 * "term:<id>" instead of by bare id. term_ids and post_ids are independent
 * sequences, so they WILL eventually coincide. Under int keys one silently
 * overwrites the other: nothing errors, nothing looks wrong, one URL simply
 * stops being inspected. Post 11 and TERM 11 are deliberately both present.
 */
$GLOBALS['__terms'] = array( 11 => 'https://example.test/tag/provenance/', 77 => 'https://example.test/tag/writing/' );
$GLOBALS['__api'] = array(
	'https://example.test/notes/alpha/'     => $indexed(),
	'https://example.test/notes/beta/'      => $indexed( 'https://example.test/notes/beta/' ),
	'https://example.test/notes/gamma/'     => $indexed( 'https://example.test/notes/gamma/' ),
	'https://example.test/tag/provenance/'  => $indexed( 'https://example.test/tag/provenance/' ),
	'https://example.test/tag/writing/'     => $indexed( 'https://example.test/tag/writing/' ),
);
// $force = true bypasses the resume carry-forward; no option reset needed.
$pt = snt_gsc_coverage_sync( true );
ok( 5 === (int) $pt['inspected'], 'three posts AND two tag archives inspected — the tag branch is reached, not skipped' );
ok( isset( $pt['entries']['/tag/provenance'] ) && isset( $pt['entries']['/tag/writing'] ), 'tag archives land under their own join keys' );
ok( 11 === (int) ( $pt['entries']['/notes/alpha']['post_id'] ?? 0 ), 'post 11 survives' );
ok( 11 === (int) ( $pt['entries']['/tag/provenance']['term_id'] ?? 0 ), 'and TERM 11 survives alongside it — the id spaces do not collide' );
ok( 'term' === ( $pt['entries']['/tag/provenance']['kind'] ?? '' ) && 0 === (int) ( $pt['entries']['/tag/provenance']['post_id'] ?? -1 ), 'a tag archive is kind:term with post_id 0, never post 0 from an (int) cast' );
ok( true === ( $GLOBALS['__get_terms_args']['hide_empty'] ?? null ) && 'post_tag' === ( $GLOBALS['__get_terms_args']['taxonomy'] ?? '' ), 'empty tag archives are excluded — thin pages should not spend quota' );

// A term whose link cannot be resolved (get_term_link returns WP_Error) must
// be SKIPPED, not inspected as an empty URL. The stub returns WP_Error for any
// term id not in __terms, so an id with no entry exercises exactly that.
$GLOBALS['__terms'] = array( 4242 => '' );
$pe = snt_gsc_coverage_sync( true );
ok( false === isset( $pe['entries'][''] ), 'a term with no resolvable link is skipped rather than inspected as an empty URL' );
$GLOBALS['__terms'] = array();

echo "\nGroup: one URL on its own clock (v14.7.0) -- publish schedules two single inspections\n";
$GLOBALS['__ready'] = true;
$GLOBALS['__sched'] = array(); $GLOBALS['__singles'] = array();
$np = (object) array( 'ID' => 900, 'post_type' => 'post', 'post_status' => 'publish', 'post_password' => '' );
$GLOBALS['__post_objects'][900] = $np; $GLOBALS['__posts'][900] = 'https://example.test/notes/new-note/';
snt_gsc_coverage_on_publish( 'publish', 'future', $np );
ok( 2 === count( $GLOBALS['__singles'] ) && array( 900, 3 ) === $GLOBALS['__singles'][0][2] && array( 900, 10 ) === $GLOBALS['__singles'][1][2], 'publish → two single events for THIS post, at day 3 and day 10' );
ok( abs( $GLOBALS['__singles'][0][0] - ( time() + 3 * DAY_IN_SECONDS ) ) < 5 && abs( $GLOBALS['__singles'][1][0] - ( time() + 10 * DAY_IN_SECONDS ) ) < 5, '   ...at the right instants' );
snt_gsc_coverage_on_publish( 'publish', 'future', $np );
ok( 2 === count( $GLOBALS['__singles'] ), '   ...a second publish transition schedules nothing more (idempotent per post + pass)' );
$GLOBALS['__singles'] = array(); $GLOBALS['__sched'] = array();
snt_gsc_coverage_on_publish( 'publish', 'publish', $np );
ok( array() === $GLOBALS['__singles'], '   ...an UPDATE (publish → publish) schedules nothing: two calls per new note, not per save' );
snt_gsc_coverage_on_publish( 'draft', 'publish', $np );
snt_gsc_coverage_on_publish( 'publish', 'draft', (object) array( 'ID' => 901, 'post_type' => 'page', 'post_status' => 'publish' ) );
ok( array() === $GLOBALS['__singles'], '   ...an update, an unpublish, and a PAGE schedule nothing' );
$GLOBALS['__ready'] = false;
snt_gsc_coverage_on_publish( 'publish', 'draft', $np );
ok( array() === $GLOBALS['__singles'], '   ...and nothing is scheduled while Search Console is not configured' );
$GLOBALS['__ready'] = true;

// The single inspection writes into the SAME map the weekly run writes.
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ] = array( 'property' => 'https://example.test/', 'synced_at' => 100, 'started_at' => 100, 'complete' => true, 'inspected' => 1, 'errors' => 0, 'skipped' => 0, 'capped' => false, 'entries' => array( '/notes/old' => array( 'coverage_state' => 'Submitted and indexed', 'indexed' => true, 'inspected_at' => 100, 'post_id' => 1 ) ) );
$GLOBALS['__api']['https://example.test/notes/new-note/'] = array( 'inspectionResult' => array( 'indexStatusResult' => array( 'coverageState' => 'Discovered - currently not indexed', 'verdict' => 'NEUTRAL' ) ) );
$GLOBALS['__posted'] = array();
$e = snt_gsc_inspect_one( 900, 3 );
$map = get_option( SNT_GSC_COVERAGE_OPTION );
ok( is_array( $e ) && 'Discovered - currently not indexed' === $e['coverage_state'] && 900 === $e['post_id'] && 1 === count( $GLOBALS['__posted'] ), 'inspect_one: ONE API call, the entry normalized like the weekly run\'s, tagged with the post' );
ok( isset( $map['entries']['/notes/new-note'] ) && isset( $map['entries']['/notes/old'] ) && 2 === $map['inspected'] && $map['synced_at'] > 100, '   ...merged into the same map: the old entry kept, inspected 1 → 2, synced_at moved' );
ok( true === $map['complete'], '   ...and the weekly run\'s completeness is untouched (this is not a run)' );
$GLOBALS['__posted'] = array();
ok( null === snt_gsc_inspect_one( 900, 10 ) && array() === $GLOBALS['__posted'], '   ...a second pass while the entry is fresh spends NOTHING (the weekly run may have got there first)' );
// 2026-10-31: the owner's Check now forces past freshness, and is not a run: synced_at stays.
$sync_before = get_option( SNT_GSC_COVERAGE_OPTION )['synced_at'];
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ]['synced_at'] = 100;
$f = snt_gsc_inspect_one( 900, 0, true );
ok( is_array( $f ) && 1 === count( $GLOBALS['__posted'] ) && 100 === get_option( SNT_GSC_COVERAGE_OPTION )['synced_at'], '   ...a FORCED pass spends one call on a fresh entry and leaves synced_at alone (the headline\'s map date stays the run\'s)' );
// Review 2026-10-31: a forced pass that fails (timeout, 429) never overwrites a good answer.
$good = get_option( SNT_GSC_COVERAGE_OPTION )['entries']['/notes/new-note'];
unset( $GLOBALS['__api']['https://example.test/notes/new-note/'] );
$f = snt_gsc_inspect_one( 900, 0, true );
$kept = get_option( SNT_GSC_COVERAGE_OPTION )['entries']['/notes/new-note'];
ok( is_array( $f ) && isset( $f['error'] ) && $good === array_intersect_key( $kept, $good ) && 'snt_gsc_api_error' === ( $kept['last_error'] ?? '' ), '   ...a FORCED pass that errors returns the error and keeps the good entry, the refusal beside it' );
$GLOBALS['__api']['https://example.test/notes/new-note/'] = array( 'inspectionResult' => array( 'indexStatusResult' => array( 'coverageState' => 'Discovered - currently not indexed', 'verdict' => 'NEUTRAL' ) ) );
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ]['synced_at'] = $sync_before;
$GLOBALS['__posted'] = array();
$np->post_status = 'draft';
ok( null === snt_gsc_inspect_one( 900, 10 ) && array() === $GLOBALS['__posted'], '   ...an unpublished post spends nothing' );
$np->post_status = 'publish';
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ] = null;
$e = snt_gsc_inspect_one( 900, 3 );
$map = get_option( SNT_GSC_COVERAGE_OPTION );
ok( is_array( $e ) && is_array( $map ) && false === $map['complete'] && 1 === count( $map['entries'] ), '   ...with NO map yet, one is started and marked incomplete: a single inspection is never mistaken for a full run' );

echo "\nGroup: 2026-10-22, the sweep skips singulars the indexable predicate refuses\n";
$GLOBALS['__posts'][14] = 'https://example.test/verify/';
$GLOBALS['__posts'][15] = 'https://example.test/call/';
$GLOBALS['__post_objects'][14] = (object) array( 'ID' => 14, 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => '' );
$GLOBALS['__post_objects'][15] = (object) array( 'ID' => 15, 'post_type' => 'page', 'post_status' => 'publish', 'post_password' => '' );
$GLOBALS['__meta'][15]['_sn_noindex'] = '1';
$tg = snt_gsc_coverage_targets();
ok( ! in_array( 'https://example.test/verify/', $tg, true ) && ! in_array( 'https://example.test/call/', $tg, true ), '/verify (the route serves noindex) and /call (_sn_noindex) spend no quota' );
ok( in_array( 'https://example.test/notes/alpha/', $tg, true ), '   ...an indexable note is still a target' );
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ] = null;
$GLOBALS['__posted'] = array();
ok( null === snt_gsc_inspect_one( 14, 3 ) && array() === $GLOBALS['__posted'], '   ...and the single inspection skips /verify too' );

echo "\nGroup: a refused inspection keeps the last answer, and says so\n";
function snt_cron_report_failure( $reason ) { $GLOBALS['__reported'][] = (string) $reason; } // inc/cron-report-failure.php, pinned in tests/cron-history.php.
$GLOBALS['__posts'] = array( 11 => 'https://example.test/notes/alpha/', 12 => 'https://example.test/notes/beta/', 13 => 'https://example.test/notes/gamma/' );
$GLOBALS['__terms'] = array(); $GLOBALS['__meta'] = array();
$old_at = time() - 7 * DAY_IN_SECONDS;
$seed   = static fn( $state, $id, $slug ) => array( 'coverage_state' => $state, 'indexed' => 0 === strpos( $state, 'Submitted' ), 'inspected_at' => $old_at, 'kind' => 'post', 'post_id' => $id, 'term_id' => 0, 'url' => "https://example.test/notes/$slug/" );
$map0   = array( 'property' => 'https://example.test/', 'synced_at' => $old_at, 'started_at' => $old_at, 'complete' => true, 'inspected' => 4, 'errors' => 0, 'skipped' => 0, 'capped' => false, 'entries' => array(
	'/notes/alpha' => $seed( 'Submitted and indexed', 11, 'alpha' ),
	'/notes/beta'  => $seed( 'Crawled - currently not indexed', 12, 'beta' ),
	'/notes/gamma' => $seed( 'Submitted and indexed', 13, 'gamma' ),
	'/notes/gone'  => $seed( 'Submitted and indexed', 99, 'gone' ),
) );
$GLOBALS['__opt'] = array( SNT_GSC_COVERAGE_OPTION => $map0 );
$GLOBALS['__api'] = array(); $GLOBALS['__posted'] = array(); $GLOBALS['__seen_mid_run'] = array();
$GLOBALS['__reported'] = array();
$r = snt_gsc_coverage_sync(); // Google refuses every one.
ok( array( 'Search Console did not answer for any page: HTTP 500' ) === $GLOBALS['__reported'], 'all refused: the job is stored as failed, with the reason once' );
$s = snt_gsc_coverage_summary( $r );
ok( 3 === count( $GLOBALS['__posted'] ), 'week-old answers are asked again' );
ok( 2 === $s['indexed'] && 1 === $s['not_indexed'] && 3 === $s['errors'], 'all refused: the counts are the last answers, and the three refusals are counted too' );
ok( $old_at === $r['entries']['/notes/alpha']['inspected_at'] && 'snt_gsc_api_error' === $r['entries']['/notes/alpha']['last_error'] && 'HTTP 500' === $r['entries']['/notes/alpha']['last_error_message'] && $r['entries']['/notes/alpha']['last_error_at'] >= $old_at + 6 * DAY_IN_SECONDS, '   ...each keeps the date of its answer, with the refusal, its words and its date beside it' );
ok( ! isset( $r['entries']['/notes/alpha']['error'] ), '   ...and never the `error` key, which readers take for "no answer at all"' );
ok( $old_at === $r['synced_at'], '   ...the map keeps the date it was last answered' );
ok( false === snt_gsc_coverage_last_status()['ok'] && 3 === snt_gsc_coverage_last_status()['errors'], '   ...and the run is recorded as not ok' );
ok( ! isset( $r['entries']['/notes/gone'] ), 'a page no longer in the walk leaves the map' );
ok( 3 === count( $GLOBALS['__seen_mid_run'][0]['entries'] ) && $old_at === $GLOBALS['__seen_mid_run'][0]['synced_at'] && false === $GLOBALS['__seen_mid_run'][0]['complete'], 'a run that stops at its first inspection has lost nothing' );
$w = snt_gsc_coverage_unanswered_words( $r['entries'] );
ok( false !== strpos( $w, '3 pages' ) && false !== strpos( $w, 'HTTP 500' ) && false !== strpos( $w, gmdate( 'Y-m-d' ) ), 'the panel sentence gives how many, the reason and the day: ' . $w );
ok( '' === snt_gsc_coverage_unanswered_words( $map0['entries'] ), '   ...and is empty when every page was answered' );
$w = snt_gsc_coverage_kept_words( $r['entries']['/notes/alpha'] );
ok( false !== strpos( $w, 'HTTP 500' ) && false !== strpos( $w, gmdate( 'Y-m-d' ) ) && false !== strpos( $w, gmdate( 'Y-m-d', $old_at ) ), 'one page\'s sentence gives both days and the reason: ' . $w );
$w = array( 'indexed' => true, 'inspected_at' => $old_at, 'last_error' => 'x', 'last_error_message' => 'Quota exceeded.', 'last_error_at' => $old_at );
ok( false === strpos( snt_gsc_coverage_kept_words( $w ) . snt_gsc_coverage_unanswered_words( array( $w ) ), '.)' ), 'a reason that ends in a period is not given a second one' );
ok( '' === snt_gsc_coverage_kept_words( $map0['entries']['/notes/alpha'] ), '   ...and is empty for a page Google answered' );

$GLOBALS['__api'] = array( 'https://example.test/notes/beta/' => $indexed( 'https://example.test/notes/beta/' ) );
$GLOBALS['__reported'] = array();
$r = snt_gsc_coverage_sync();
ok( array() === $GLOBALS['__reported'], 'one page answered: the job did its work' );
ok( true === $r['entries']['/notes/beta']['indexed'] && ! isset( $r['entries']['/notes/beta']['last_error'] ) && 2 === $r['errors'], 'the next answer replaces the kept one and drops its refusal' );
ok( true === snt_gsc_coverage_last_status()['ok'] && $r['synced_at'] > $old_at, '   ...one page answered: the run is ok and the map\'s date moves' );
$GLOBALS['__posted'] = array();
snt_gsc_coverage_sync();
ok( 2 === count( $GLOBALS['__posted'] ), 'a page whose last inspection was refused is asked again, a fresh one is not' );

// The day-3 and day-10 pass keeps a good answer too.
$GLOBALS['__opt'][ SNT_GSC_COVERAGE_OPTION ] = $map0; $GLOBALS['__api'] = array();
$f = snt_gsc_inspect_one( 11, 3 );
$m = get_option( SNT_GSC_COVERAGE_OPTION );
ok( isset( $f['error'] ) && true === $m['entries']['/notes/alpha']['indexed'] && 'HTTP 500' === $m['entries']['/notes/alpha']['last_error_message'] && $old_at === $m['synced_at'], 'a refused single pass reports the refusal and keeps the answer and the map\'s date' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
