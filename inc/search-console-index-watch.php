<?php
/**
 * Signal & Noise Tools: the index_gap watch. A published note or page Google
 * has not indexed SNT_GSC_INDEX_WATCH_DAYS after it went live.
 *
 * Why 14: a new note is inspected on its own at day 3 and day 10
 * (SNT_GSC_INSPECT_ONE_DAYS), and the weekly run looks again within seven
 * days of that. A note still out at day 14 has had Google's own second look
 * and a full weekly pass, and is no longer "give it a few days".
 *
 * Reads the stored coverage map only, so the brief and sn-status{watches}
 * never spend inspection quota. Clears on its own when the weekly map reads
 * the page indexed. The URL Inspection API cannot request indexing, so the
 * note hands the owner a direct inspection link for each path and says to
 * click Request indexing there.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/indexable.php';
require_once __DIR__ . '/search-console-coverage-keep.php';

const SNT_GSC_INDEX_WATCH_DAYS = 14;

/** A direct Search Console URL Inspection link. PURE. */
function snt_gsc_inspect_link( $property, $url ) {
	return 'https://search.google.com/search-console/inspect?resource_id=' . rawurlencode( (string) $property ) . '&id=' . rawurlencode( (string) $url );
}

/**
 * Is this entry a published note or page Google has not indexed (and not by
 * noindex on purpose)? Noindex is the plugin's own per-page decision
 * (sn_post_settings_get_noindex, the flag the robots meta and the sitemap both
 * read), not only Google's state: Google may never have fetched the page to
 * see the tag, as with /call. Pure apart from that one post-meta read.
 */
function snt_gsc_index_gap_candidate( $e ) {
	if ( ! is_array( $e ) || isset( $e['error'] ) || 'post' !== ( $e['kind'] ?? 'post' ) || false !== ( $e['indexed'] ?? null )
		|| 0 === stripos( (string) ( $e['coverage_state'] ?? '' ), 'excluded by' ) || (int) ( $e['post_id'] ?? 0 ) <= 0 ) {
		return false;
	}
	// 2026-10-22: the one indexable predicate (inc/indexable.php), so a page the
	// plugin serves noindex by its route (/verify) is out as surely as _sn_noindex.
	return sn_post_is_indexable( (int) $e['post_id'] );
}

/** Since when Google may list a note or page, as unix time: its date, or the day it opened when that is later, as for a translated one. */
function snt_gsc_out_since( int $id ): int {
	return max( (int) get_post_time( 'U', true, $id ), function_exists( 'sn_note_es_open_since' ) ? sn_note_es_open_since( $id ) : 0 );
}

/**
 * Candidates published at least $days ago, oldest first. PURE.
 *
 * @param array $entries   Coverage map entries, keyed by join path.
 * @param array $published post_id => publish unix time.
 * @param int   $now
 * @param int   $days
 * @return array<int,array{path:string,url:string,state:string,days:int}>
 */
function snt_gsc_index_stuck( $entries, $published, $now, $days ) {
	$out = array();
	foreach ( (array) $entries as $path => $e ) {
		$at = snt_gsc_index_gap_candidate( $e ) ? (int) ( $published[ (int) $e['post_id'] ] ?? 0 ) : 0;
		if ( $at <= 0 || ( $now - $at ) < (int) $days * DAY_IN_SECONDS ) {
			continue;
		}
		$out[] = array( 'path' => (string) $path, 'url' => (string) ( $e['url'] ?? '' ), 'state' => (string) $e['coverage_state'], 'days' => (int) floor( ( $now - $at ) / DAY_IN_SECONDS ), 'post_id' => (int) $e['post_id'] );
	}
	usort( $out, static function ( $a, $b ) {
		return $b['days'] <=> $a['days'];
	} );
	return $out;
}

/**
 * Ripe while a published note or page sits unindexed past the line. Trailing
 * parameters are test seams; false/null read the site.
 *
 * @param array            $watch     The watch row (unused).
 * @param int              $now
 * @param array|null|false $data      Coverage map; false reads it.
 * @param array|null       $published post_id => publish time; null reads it.
 * @param string|null      $property  Search Console property; null reads it.
 * @param array|null       $bing      Bing answers by path; null reads them.
 * @param array|null       $marks     The owner's "requested" marks (2026-10-31); null reads them.
 * @return array{ripe:bool,note:string}
 */
function snt_watch_ripe_index_gap( $watch, $now, $data = false, $published = null, $property = null, $bing = null, $marks = null ) {
	unset( $watch );
	if ( false === $data ) {
		$data = snt_gsc_coverage_data();
	}
	if ( ! is_array( $data ) ) {
		return array( 'ripe' => false, 'note' => 'coverage not synced yet' );
	}
	$entries = (array) ( $data['entries'] ?? array() );
	if ( null === $published ) {
		$published = array();
		foreach ( $entries as $e ) {
			if ( snt_gsc_index_gap_candidate( $e ) ) {
				$published[ (int) $e['post_id'] ] = snt_gsc_out_since( (int) $e['post_id'] );
			}
		}
	}
	$property = null === $property ? ( (string) sn_setting( 'search_console.property', '' ) ) : (string) $property;
	$bing     = null === $bing ? sn_bing_url_info_data() : (array) $bing;
	$stuck    = snt_gsc_index_stuck( $entries, $published, (int) $now, SNT_GSC_INDEX_WATCH_DAYS );
	// A row marked requested, with no crawl since, waits quietly for 14 days.
	$marks    = null === $marks ? snt_gsc_requested_marks() : (array) $marks;
	$quiet    = snt_gsc_quiet_paths( $entries, $marks, (int) $now );
	$all      = count( $stuck );
	$stuck    = array_values( array_filter( $stuck, static fn( $r ) => ! in_array( $r['path'], $quiet, true ) ) );
	$waiting  = $all - count( $stuck );
	$missed   = snt_gsc_coverage_unanswered( $entries )['count'];
	$unread   = $missed > 0 ? sprintf( 1 === $missed ? 'no answer from Google for %d page on the last check' : 'no answer from Google for %d pages on the last check', $missed ) : '';
	if ( array() === $stuck && $waiting > 0 ) {
		return array( 'ripe' => false, 'note' => sprintf( '%d waiting on Google after your request', $waiting ) . ( '' !== $unread ? '; ' . $unread : '' ) );
	}
	if ( array() === $stuck ) {
		$young = 0;
		foreach ( $entries as $e ) {
			$young += snt_gsc_index_gap_candidate( $e ) ? 1 : 0;
		}
		return array( 'ripe' => false, 'note' => 'none past ' . SNT_GSC_INDEX_WATCH_DAYS . ' days' . ( $young ? sprintf( '; %d newer still waiting', $young ) : '' ) . ( '' !== $unread ? '; ' . $unread : '' ) );
	}
	$parts = array();
	foreach ( $stuck as $r ) {
		$b       = sn_bing_url_info_label( $bing[ $r['path'] ] ?? null );
		$parts[] = sprintf( '%s (%s, %d days open to search engines; %s): %s', $r['path'], $r['state'], $r['days'], null === $b ? 'Bing not read yet' : $b, snt_gsc_inspect_link( $property, $r['url'] ) );
	}
	$paths = array_column( $stuck, 'path' );
	sort( $paths );
	return array(
		'ripe' => true,
		'key'  => implode( '|', $paths ), // the state is which pages are out; the note also counts days and reads Bing.
		'note' => sprintf( '%d published notes or pages not indexed after %d days: ', count( $stuck ), SNT_GSC_INDEX_WATCH_DAYS ) . implode( ' | ', $parts )
			. '. The API cannot request indexing: open each link and click Request indexing.'
			. ( $waiting > 0 ? sprintf( ' %d more waiting on Google after your request.', $waiting ) : '' )
			. ( '' !== $unread ? ' There was ' . $unread . '; an earlier answer still counts.' : '' ),
	);
}
