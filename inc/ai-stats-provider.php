<?php
/**
 * Signal & Noise Tools: Search Console queries for the Core AI plugin's
 * Content Gap Suggestions.
 *
 * AI 1.6.0 reads "what people search for" from a stats provider
 * (`WordPress\AI\Stats\Stats_Provider_Interface`, listed on the
 * `wpai_stats_providers` filter) and ships one, for Jetpack Stats. This site
 * runs no Jetpack; it already stores Google's own answer to that question
 * (inc/search-console-store.php). This adds that store as a second provider,
 * AFTER the plugin's own: the registry takes the first provider that is
 * available, so a site with Jetpack Stats connected keeps using it.
 *
 * WHAT A ROW IS: `{term, count}`, where count is the query's IMPRESSIONS in
 * the stored window: how many times a search for it showed this site. Not
 * clicks: a gap is exactly a query that is searched and not clicked. Jetpack's
 * count is visits that arrived from the term, so the two providers do not
 * count the same thing, and the feature only ranks and thresholds on it.
 *
 * REAL DATA ONLY. The store holds ONE window (28 days, ending 3 days back),
 * not a per-day series, so a caller's `days` cannot be cut to size. The rows
 * are returned only when the stored window is no longer than the period asked
 * for and ended within the last week (a sync that stopped is not "the last 30
 * days"); otherwise the list is empty. A cold store is an empty list and an
 * unavailable provider. The counts are the stored window's, so a 30-day ask
 * is answered with 28 days of impressions: fewer days, never more.
 *
 * The unanswered-queries list (inc/search-console-unanswered.php) is NOT
 * blended in: its rows are query x page pairs under a cap, a different count
 * of the same searches, and adding them would count a query twice.
 *
 * MARKUP AND LINE BREAKS ARE REMOVED FROM A TERM; NOTHING ELSE IS FILTERED HERE.
 * This provider drops no term for what it says. The AI plugin does that on
 * its side: Content Gap Suggestions hands every provider's rows to
 * `Search_Term_Filter::filter()`, called from
 * includes/Abilities/Content_Gap_Suggestions/Content_Gap_Suggestions.php:117
 * at tag 1.6.0 (the Experiments directory has a file of the same name), which
 * drops emails and runs of five or more digits before anything reaches the
 * model.
 *
 * Nothing here is personal data: Search Console reports aggregate query text
 * and withholds rare queries itself; no page, position, click or visitor
 * leaves with a row.
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * How long ago the stored window may have ended and still be "the trailing
 * days". Search Console lags 3 days and the sync is daily; a week leaves room
 * for a few missed runs and no more.
 */
const SNT_AI_STATS_MAX_AGE_DAYS = 7;

/** The interface's documented default, and the most rows ever returned (the store keeps 100). */
const SNT_AI_STATS_DEFAULT_LIMIT = 50;
const SNT_AI_STATS_MAX_LIMIT     = 100;

/**
 * The stored queries as provider rows. Pure.
 *
 * @param array|null $data  snt_gsc_data().
 * @param int        $limit Most rows to return.
 * @param int        $days  Trailing days the caller asked about.
 * @param int        $now   Unix time.
 * @return array<int,array{term:string,count:int}>
 */
function snt_ai_stats_queries( $data, $limit, $days, $now ) {
	if ( ! is_array( $data ) || empty( $data['queries'] ) || ! is_array( $data['queries'] ) ) {
		return array();
	}
	// A date is YYYY-MM-DD or it is nothing: strtotime( '' . ' UTC' ) is NOW,
	// which would pass an absent window as a fresh one.
	$window = is_array( $data['window'] ?? null ) ? $data['window'] : array();
	// \z, not $, so a trailing newline fails; the round trip rejects a date
	// PHP would roll forward (November 31 is not December 1).
	$date   = static function ( $v ) {
		$t = is_string( $v ) && 1 === preg_match( '/\A\d{4}-\d{2}-\d{2}\z/', $v ) ? strtotime( $v . ' UTC' ) : false;
		return false !== $t && gmdate( 'Y-m-d', $t ) === $v ? $t : false;
	};
	$start  = $date( $window['start'] ?? null );
	$end    = $date( $window['end'] ?? null );
	$days   = max( 1, (int) $days );
	if ( false === $start || false === $end || $end < $start || $end > $now
		|| ( $end - $start ) / DAY_IN_SECONDS + 1 > $days
		|| $end < $now - SNT_AI_STATS_MAX_AGE_DAYS * DAY_IN_SECONDS ) {
		return array();
	}
	$rows = array();
	foreach ( $data['queries'] as $row ) {
		$term  = is_array( $row ) ? trim( (string) preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) ( $row['key'] ?? '' ) ) ) ) : '';
		$count = is_array( $row ) ? (int) ( $row['impressions'] ?? 0 ) : 0;
		if ( '' !== $term && $count > 0 ) {
			$rows[] = array( 'term' => $term, 'count' => $count );
		}
	}
	usort( $rows, static function ( $a, $b ) { return $b['count'] <=> $a['count']; } );
	$limit = is_numeric( $limit ) && (int) $limit > 0 ? (int) $limit : SNT_AI_STATS_DEFAULT_LIMIT;
	return array_slice( $rows, 0, min( $limit, SNT_AI_STATS_MAX_LIMIT ) );
}

/**
 * Add the provider class after the AI plugin's own. The class implements an
 * interface that exists only while the AI plugin is loaded, so its file is
 * required here, behind that check, and never at plugin load.
 *
 * @param mixed $classes Provider class names, tried in order.
 * @return mixed
 */
function snt_ai_stats_register_provider( $classes ) {
	if ( ! is_array( $classes ) || ! interface_exists( 'WordPress\\AI\\Stats\\Stats_Provider_Interface' ) ) {
		return $classes;
	}
	require_once __DIR__ . '/ai-stats-provider-class.php';
	if ( ! in_array( 'SNT_AI_Stats_Provider', $classes, true ) ) {
		$classes[] = 'SNT_AI_Stats_Provider';
	}
	return $classes;
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'wpai_stats_providers', 'snt_ai_stats_register_provider' );
}
