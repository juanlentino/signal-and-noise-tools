<?php
/**
 * Signal & Noise — A4: path decay at scale (the refresh candidates).
 *
 * sn_analytics_posts_decay() (inc/analytics-posts.php) classifies a single post's
 * decay shape from its early-life share of lifetime views. This module runs it
 * across the WHOLE published catalogue (capped for scale) and cross-references the B5 evergreen
 * flag (inc/post-evergreen.php) to surface REFRESH CANDIDATES — posts the data
 * says are cooling that the editor has NOT marked evergreen. The recommendation
 * card names them and the forecast reads their addresses.
 *
 * At scale the per-path series is read with ONE grouped query over the durable
 * daily rollup (not N per-path queries); everything else is pure + unit-tested.
 *
 * @package signal-and-noise-tools
 * @since 8.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/analytics-posts.php'; // decay/velocity/by-dol primitives.

const SN_POSTS_LIFECYCLE_MAX = 200;
/** Lifetime views below which no decay shape is claimed (v14.6.0). */
const SN_POSTS_SHAPE_MIN_VIEWS = 15;  // catalogue scan ceiling (matches the health stale-scan cap).
const SN_POSTS_LIFECYCLE_TTL = 21600; // 6h transient — a whole-catalogue read, refreshed a few times a day.

/* ─────────────────────────────── pure logic ─────────────────────────────── */

/**
 * Classify one post's lifecycle: its decay shape plus whether it's a refresh
 * candidate. A candidate is a post the data says is COOLING that the editor has
 * NOT flagged evergreen — the actionable intersection of A4 and B5. Spikes
 * (front-loaded, their moment passed) and sustained shapes are never candidates.
 *
 * @param array<int,int> $by_dol       [day_of_life => views]
 * @param int            $early_days   Early-life window (SN_POSTS_DECAY_DAYS).
 * @param bool           $is_evergreen Editor's _sn_evergreen flag.
 * @return array{decay:string,refresh_candidate:bool}
 */
function sn_analytics_lifecycle_classify( $by_dol, $early_days, $is_evergreen ) {
	// v14.6.0: A SHAPE NEEDS A SAMPLE. Measured 2026-09-13, the highest
	// lifetime count across 41 notes was 14, and notes were classified on 6
	// and 7 views. Below the floor there is no shape, only a gap, and every
	// consumer (the insights forecast, the recommendation card) inherits
	// that here rather than each deciding it.
	$total = 0;
	foreach ( (array) $by_dol as $v ) {
		$total += (int) $v;
	}
	$decay     = $total >= SN_POSTS_SHAPE_MIN_VIEWS ? sn_analytics_posts_decay( $by_dol, $early_days ) : '';
	$candidate = ( 'cooling' === $decay ) && ! $is_evergreen;
	return array(
		'decay'             => $decay,
		'refresh_candidate' => $candidate,
	);
}

/**
 * The refresh candidates among the posts, most lifetime views first. Pure: the
 * caller supplies posts (with the evergreen flag resolved) and the path→series
 * map from the single grouped query. Lifetime is summed from the series, so no
 * separate per-path lifetime query is needed.
 *
 * @param array $posts          [{id,permalink,path,publish_ts,evergreen}]
 * @param array $series_by_path [path => [{day:'Y-m-d',views:int}]]
 * @return array<int,array{id:int,permalink:string,lifetime:int}>
 */
function sn_analytics_posts_lifecycle_candidates( $posts, $series_by_path ) {
	$out = array();
	foreach ( (array) $posts as $p ) {
		$by_dol = sn_analytics_posts_daily_by_dol( $series_by_path[ $p['path'] ] ?? array(), $p['publish_ts'] );
		if ( sn_analytics_lifecycle_classify( $by_dol, SN_POSTS_DECAY_DAYS, $p['evergreen'] )['refresh_candidate'] ) {
			$out[] = array( 'id' => $p['id'], 'permalink' => $p['permalink'], 'lifetime' => array_sum( $by_dol ) );
		}
	}
	usort( $out, static fn( $a, $b ) => $b['lifetime'] <=> $a['lifetime'] );
	return $out;
}

/* ───────────────────────── orchestration (impure) ───────────────────────── */

/**
 * All published posts (capped) with the fields the candidates need,
 * including the resolved evergreen flag.
 *
 * @param int $limit Scan ceiling.
 * @return array<int,array<string,mixed>>
 */
function sn_analytics_posts_lifecycle_catalogue( $limit = SN_POSTS_LIFECYCLE_MAX ) {
	$q = new WP_Query( array(
		'post_type'           => array( 'post' ),
		'post_status'         => 'publish',
		'posts_per_page'      => max( 1, (int) $limit ),
		'orderby'             => 'date',
		'order'               => 'DESC',
		'no_found_rows'       => true,
		'ignore_sticky_posts' => true,
	) );
	$out = array();
	foreach ( (array) $q->posts as $p ) {
		$out[] = array(
			'id'         => (int) $p->ID,
			'permalink'  => (string) get_permalink( $p->ID ),
			'path'       => sn_analytics_post_path( $p->ID ),
			'publish_ts' => (int) get_post_time( 'U', true, $p->ID ),
			'evergreen'  => function_exists( 'sn_post_is_evergreen' ) ? sn_post_is_evergreen( $p->ID ) : false,
		);
	}
	return $out;
}

/**
 * ONE grouped read of the durable daily rollup for a set of paths — the "at
 * scale" query that replaces N per-path series reads.
 *
 * @param string[] $paths Stored paths.
 * @return array<string,array<int,array{day:string,views:int}>> path => series
 */
function sn_analytics_paths_daily_series( $paths ) {
	global $wpdb;
	$paths = array_values( array_unique( array_filter( array_map( 'strval', (array) $paths ) ) ) );
	if ( empty( $paths ) ) {
		return array();
	}
	// Both stored spellings of each path (#1199); the series is folded back
	// onto the spelling the caller asked with, so its lookup key still matches.
	$asked = array();
	foreach ( $paths as $p ) {
		foreach ( sn_analytics_path_spellings( $p ) as $sp ) {
			$asked[ $sp ] = $asked[ $sp ] ?? $p;
		}
	}
	$paths = array_keys( $asked );
	$table        = $wpdb->prefix . SN_ANALYTICS_DAILY_TABLE;
	$placeholders = implode( ', ', array_fill( 0, count( $paths ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is a fixed %s list; $paths bound below.
	$sql  = "SELECT path, day, SUM(views) AS views FROM {$table}
			 WHERE class = 'human' AND path IN ({$placeholders})
			 GROUP BY path, day ORDER BY path ASC, day ASC";
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $paths ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	$out  = array();
	if ( is_array( $rows ) ) {
		foreach ( $rows as $r ) {
			$key = $asked[ (string) $r['path'] ] ?? (string) $r['path'];
			$day = (string) $r['day'];
			if ( isset( $out[ $key ][ $day ] ) ) {
				$out[ $key ][ $day ]['views'] += (int) $r['views']; // both spellings on one day fold into one point
			} else {
				$out[ $key ][ $day ] = array( 'day' => $day, 'views' => (int) $r['views'] );
			}
		}
	}
	foreach ( $out as &$series ) {
		ksort( $series ); // day-ascending across both spellings
		$series = array_values( $series );
	}
	unset( $series );
	return $out;
}

/**
 * The refresh candidates of the whole catalogue. Transient-cached (a
 * whole-catalogue read). Null when there are no published posts.
 *
 * @param int $limit Scan ceiling.
 * @return array<int,array{id:int,permalink:string,lifetime:int}>|null
 */
function sn_analytics_posts_lifecycle( $limit = SN_POSTS_LIFECYCLE_MAX ) {
	$catalogue = sn_analytics_posts_lifecycle_catalogue( $limit );
	if ( empty( $catalogue ) ) {
		return null;
	}

	$ids = wp_list_pluck( $catalogue, 'id' );
	// Fold the evergreen flags into the key so ticking a post's "Evergreen" box (the
	// B5 editorial override this whole arc exists to honour) busts this list
	// immediately — otherwise a freshly-flagged post would keep reading as a refresh
	// candidate for up to the 6h TTL, on the exact same-day traffic.
	$evergreen_sig = implode( '', array_map(
		function ( $p ) {
			return ! empty( $p['evergreen'] ) ? '1' : '0';
		},
		$catalogue
	) );
	$cache_key = 'sn_posts_refresh_' . md5( implode( ',', $ids ) . '|' . $evergreen_sig . '|' . gmdate( 'Y-m-d' ) );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$candidates = sn_analytics_posts_lifecycle_candidates( $catalogue, sn_analytics_paths_daily_series( wp_list_pluck( $catalogue, 'path' ) ) );
	set_transient( $cache_key, $candidates, SN_POSTS_LIFECYCLE_TTL );
	return $candidates;
}
