<?php
/**
 * Tests for the A4 "path decay at scale" data layer — batching the decay
 * classifier across the whole catalogue, cross-referenced with the B5 evergreen
 * flag to surface refresh candidates (cooling AND not flagged evergreen).
 *
 * Pure helpers only (the $wpdb batch reader is a thin untested accessor, matching
 * the analytics-posts.php test philosophy). Run: php tests/analytics-posts-lifecycle.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function get_permalink( $id ) { return $GLOBALS['__perma'][ $id ] ?? false; }

require_once __DIR__ . '/../inc/analytics-posts-lifecycle.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

echo "A4 lifecycle-at-scale data layer\n\n";

// ── classify: reuses the share-based decay, adds the refresh-candidate flag ──
echo "Group: classify (decay shape + refresh candidate)\n";
// 90% of lifetime in week 1 → spike; not a refresh candidate.
$spike = array( 0 => 90, 8 => 10 );
$c = sn_analytics_lifecycle_classify( $spike, SN_POSTS_DECAY_DAYS, false );
ok( 'spike' === $c['decay'] && false === $c['refresh_candidate'], 'spike (front-loaded) is not a refresh candidate' );

// 60% in week 1 (60 of 100) → cooling; not evergreen-flagged → refresh candidate.
$cooling = array( 0 => 40, 3 => 20, 30 => 40 );
$c = sn_analytics_lifecycle_classify( $cooling, SN_POSTS_DECAY_DAYS, false );
ok( 'cooling' === $c['decay'] && true === $c['refresh_candidate'], 'cooling + not evergreen → refresh candidate' );

// Same cooling series, but the editor flagged it evergreen → NOT a candidate.
$c = sn_analytics_lifecycle_classify( $cooling, SN_POSTS_DECAY_DAYS, true );
ok( 'cooling' === $c['decay'] && false === $c['refresh_candidate'], 'cooling + evergreen flag → editor overrode, not a candidate' );

// Sustained tail (≤50% in week 1) → sustained shape; never a candidate.
$eg = array( 0 => 10, 20 => 20, 60 => 30 );
$c = sn_analytics_lifecycle_classify( $eg, SN_POSTS_DECAY_DAYS, false );
ok( 'sustained' === $c['decay'] && false === $c['refresh_candidate'], 'sustained shape is never a refresh candidate' );

// No data → empty shape, not a candidate.
$c = sn_analytics_lifecycle_classify( array(), SN_POSTS_DECAY_DAYS, false );
ok( '' === $c['decay'] && false === $c['refresh_candidate'], 'no data → empty shape, not a candidate' );

// ── candidates: aligns each path's series to day-of-life, keeps the cooling posts ──
echo "\nGroup: candidates (posts × batched series → the cooling posts)\n";
$may   = strtotime( '2026-05-01 00:00:00 UTC' );
$post  = static fn( $id, $path, $evergreen = false ) => array( 'id' => $id, 'permalink' => 'https://x.test' . $path, 'path' => $path, 'publish_ts' => $may, 'evergreen' => $evergreen );
$cools = static fn( $scale ) => array( array( 'day' => '2026-05-01', 'views' => 40 * $scale ), array( 'day' => '2026-05-04', 'views' => 20 * $scale ), array( 'day' => '2026-06-15', 'views' => 40 * $scale ) );
$posts = array( $post( 1, '/a/' ), $post( 2, '/b/', true ), $post( 3, '/c/' ), $post( 4, '/d/' ), $post( 5, '/e/' ), $post( 6, '/f/' ) );
$found = sn_analytics_posts_lifecycle_candidates( $posts, array(
	'/a/' => $cools( 1 ),
	'/b/' => $cools( 9 ), // marked evergreen by the editor
	// '/c/' absent: no traffic
	'/d/' => $cools( 3 ),
	'/e/' => $cools( 1 ),
	'/f/' => array( array( 'day' => '2026-05-01', 'views' => 90 ) ), // a spike
) );
ok( array( 4, 1, 5 ) === array_column( $found, 'id' ), 'only the cooling, unflagged posts, most lifetime views first, equal ones in the order given: ' . json_encode( array_column( $found, 'id' ) ) );
ok( array( 300, 100, 100 ) === array_column( $found, 'lifetime' ), 'lifetime = the sum of the path series' );
ok( 'https://x.test/d/' === ( $found[0]['permalink'] ?? '' ), 'each one carries its address' );

// v14.6.0: A SHAPE NEEDS A SAMPLE. Measured live 2026-09-13: the highest
// lifetime count across 41 notes was 14, and notes were classified on 6 and 7
// views. Below SN_POSTS_SHAPE_MIN_VIEWS there is no shape and no candidate,
// however spike-like the seven views look.
$thin = array( 0 => 6, 1 => 1 ); // 7 views, all early: a textbook "spike" on no sample
$c = sn_analytics_lifecycle_classify( $thin, SN_POSTS_DECAY_DAYS, false );
ok( '' === $c['decay'] && false === $c['refresh_candidate'], 'seven views classify as NOTHING (floor ' . SN_POSTS_SHAPE_MIN_VIEWS . ')' );
$edge = array( 0 => 2, 30 => 12 ); // 14 views, cooling-shaped: one short of the floor
$c = sn_analytics_lifecycle_classify( $edge, SN_POSTS_DECAY_DAYS, false );
ok( '' === $c['decay'] && false === $c['refresh_candidate'], 'fourteen views: still no shape, still no candidate' );
$edge[30] = 13; // 15: the floor
$c = sn_analytics_lifecycle_classify( $edge, SN_POSTS_DECAY_DAYS, false );
ok( '' !== $c['decay'], 'fifteen views: a shape is claimed (' . $c['decay'] . ')' );
ok( array() === sn_analytics_posts_lifecycle_candidates( array( $post( 9, '/t/' ) ), array( '/t/' => array( array( 'day' => '2026-05-01', 'views' => 2 ), array( 'day' => '2026-06-15', 'views' => 12 ) ) ) ), 'a thin note is never a refresh candidate' );

echo "\n$pass passed, $fail failed\n";
exit( $fail === 0 ? 0 : 1 );
