<?php
/**
 * Signal & Noise Tools — Search Console URL Inspection: index coverage per post.
 *
 * The disagreement scan (v13.57.0) found 26 of 37 notes with zero Google
 * impressions in a month, and could not say which of two different problems
 * that was: NOT INDEXED (a crawl or quality question) or INDEXED WITH NO QUERY
 * DEMAND (a topic question). Search Analytics cannot tell them apart — a page
 * Google never shows and a page Google never indexed both read as no rows.
 * The URL Inspection API can, per URL, with the service account already on
 * file: verdict, coverage state, indexing state, last crawl, canonical
 * agreement. Quota is 2,000 inspections a day per property; this needs one
 * per published post, weekly.
 *
 * Stored, never live: the weekly cron inspects and writes one option; every
 * reader (the sn-status section, the disagreement scan's evidence, the Search
 * view) reads the stored map. A reader can never make the origin spend quota.
 *
 * Keyed by the weave join key (sn_path_join_key), so it joins the GSC page
 * rows and the scan's post paths without a third spelling.
 *
 * @package SignalNoiseTools
 * @since 13.63.0
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/indexable.php'; // the one indexable predicate: what the sitemap lists is what the sweep inspects.
require_once __DIR__ . '/search-console-coverage-keep.php'; // a failed inspection keeps Google's last answer.

const SNT_GSC_COVERAGE_HOOK     = 'sn_gsc_coverage_weekly';
const SNT_GSC_COVERAGE_OPTION   = 'snt_gsc_coverage';
const SNT_GSC_INSPECT_URL       = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
const SNT_GSC_COVERAGE_MAX_URLS = 200; // per run; the API allows 2,000/day and the corpus is ~40.
const SNT_GSC_COVERAGE_STATUS   = 'snt_gsc_coverage_status';
const SNT_GSC_COVERAGE_TIMEOUT  = 15;                 // seconds per inspection; Google usually answers in 3-15s.
const SNT_GSC_COVERAGE_FRESH    = 6 * DAY_IN_SECONDS; // an entry younger than this is not re-inspected (resume).

/**
 * Normalize one inspection response. PURE.
 *
 * `indexed` is derived from Google's own coverageState wording ("Submitted and
 * indexed", "Indexed, not submitted in sitemap") — null when the state is
 * missing, never a guessed false. A missing result is `{error}`.
 *
 * @param array|WP_Error $resp The API response (or transport error).
 * @param int            $now
 * @return array
 */
function snt_gsc_coverage_normalize( $resp, $now ) {
	if ( is_wp_error( $resp ) ) {
		return array( 'error' => (string) $resp->get_error_code(), 'message' => (string) $resp->get_error_message(), 'inspected_at' => (int) $now );
	}
	$r = is_array( $resp ) && is_array( $resp['inspectionResult']['indexStatusResult'] ?? null ) ? $resp['inspectionResult']['indexStatusResult'] : null;
	if ( null === $r ) {
		return array( 'error' => 'no_index_status', 'message' => 'The response carried no indexStatusResult.', 'inspected_at' => (int) $now );
	}
	$coverage = (string) ( $r['coverageState'] ?? '' );
	$gc       = (string) ( $r['googleCanonical'] ?? '' );
	$uc       = (string) ( $r['userCanonical'] ?? '' );
	$indexed  = '' === $coverage ? null : ( 0 === stripos( $coverage, 'submitted and indexed' ) || 0 === stripos( $coverage, 'indexed' ) );
	return array(
		'verdict'          => (string) ( $r['verdict'] ?? '' ),
		'coverage_state'   => $coverage,
		'indexing_state'   => (string) ( $r['indexingState'] ?? '' ),
		'robots_txt_state' => (string) ( $r['robotsTxtState'] ?? '' ),
		'page_fetch_state' => (string) ( $r['pageFetchState'] ?? '' ),
		'crawled_as'       => (string) ( $r['crawledAs'] ?? '' ),
		'last_crawl_time'  => (string) ( $r['lastCrawlTime'] ?? '' ),
		'google_canonical' => $gc,
		'user_canonical'   => $uc,
		'canonical_match'  => ( '' === $gc || '' === $uc ) ? null : ( $gc === $uc ),
		'indexed'          => $indexed,
		'inspected_at'     => (int) $now,
	);
}

/**
 * One inspection. Network seam: snt_gsc_api_post() with the absolute URL.
 *
 * @param string $url      The page URL (the permalink, exactly as served).
 * @param string $property The Search Console property (siteUrl).
 * @return array|WP_Error
 */
function snt_gsc_inspect_url( $url, $property ) {
	return snt_gsc_api_post( SNT_GSC_INSPECT_URL, array(
		'inspectionUrl' => (string) $url,
		'siteUrl'       => (string) $property,
		'languageCode'  => 'en-US',
	), SNT_GSC_COVERAGE_TIMEOUT );
}

/**
 * The published posts AND pages to inspect: id => permalink. Bounded by the
 * per-run cap.
 *
 * v13.109.0: pages joined the population. Until now this was `post` only, so
 * every Page on the site — /provenance and its three essays, the maturity
 * pages, Start Here — had NEVER been inspected. That is not a small omission:
 * this map is the discriminator the zero-impressions reading needs. A page
 * with no impressions is either not indexed (crawl or quality) or indexed with
 * no query demand, and Search Analytics cannot tell those apart — which is the
 * reason this file exists. Excluding pages meant the question was unanswerable
 * for a third of the site, and the absence read like a finding.
 *
 * The cap was never the constraint: 200/run against an API that allows
 * 2,000/day, for a corpus of ~40 posts + ~28 pages. The post_type filter was.
 *
 * Cost of the widening is bounded by the resume rule, not by the new total:
 * entries younger than SNT_GSC_COVERAGE_FRESH are skipped, so the first run
 * after this spends quota on the pages alone.
 *
 * Keys are "post:<id>" / "term:<id>", NOT bare ids. A term_id and a post_id
 * are independent sequences and WILL collide — tag 1495 and note 1495 both
 * exist eventually — and an int-keyed array would silently drop one of the
 * two. Nothing about the resulting map would look wrong; one URL would just
 * never be inspected. The prefix is the whole reason this returns strings.
 *
 * @return array<string,string>
 */
function snt_gsc_coverage_targets() {
	$out = array();

	// has_password => false: a protected page's coverage is not public
	// business, and the same gate guards the pillar descriptors two files
	// over.
	$ids = (array) get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'has_password' => false, 'posts_per_page' => SNT_GSC_COVERAGE_MAX_URLS, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ) );
	foreach ( $ids as $id ) {
		// 2026-10-22: a singular the site keeps out of the index (/verify,
		// served noindex by its route; /call, _sn_noindex) spent quota
		// every week. The same predicate the sitemap asks.
		if ( ! sn_post_is_indexable( (int) $id ) ) {
			continue;
		}
		$url = (string) get_permalink( (int) $id );
		if ( '' !== $url ) {
			$out[ 'post:' . (int) $id ] = $url;
		}
	}

	// v13.109.0: tag archives. They are NOT in the sitemap — core emits only
	// posts-post and posts-page here — and yet six of them earn impressions,
	// so Google found them by following links. A URL that ranks and has never
	// been inspected is exactly the blind spot this map exists to remove.
	// hide_empty: an archive with no posts is a thin page nobody should spend
	// quota on.
	if ( function_exists( 'get_terms' ) ) {
		$terms = get_terms( array( 'taxonomy' => 'post_tag', 'hide_empty' => true, 'number' => SNT_GSC_COVERAGE_MAX_URLS ) );
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$tid = (int) ( is_object( $term ) ? ( $term->term_id ?? 0 ) : 0 );
				if ( $tid <= 0 ) {
					continue;
				}
				$link = get_term_link( $tid, 'post_tag' );
				if ( ! is_string( $link ) || '' === $link ) {
					continue; // get_term_link returns WP_Error for a bad term.
				}
				$out[ 'term:' . $tid ] = $link;
			}
		}
	}

	return $out;
}

/**
 * Inspect every target and store the map — INCREMENTALLY.
 *
 * v13.64.0: the first version wrote one option at the end, so a run that was
 * slow (Google answers each inspection in 3-15s; 37 posts is minutes) or
 * interrupted (a killed WP-CLI, a PHP time limit) left NOTHING. Now:
 *  - the option is written after EVERY inspection, with complete:false until
 *    the walk finishes, so a partial run is a partial map, not an absent one;
 *  - a status record (started/finished/elapsed/inspected/errors) is written at
 *    start and end, so "is it running / did it finish" is answerable;
 *  - RESUME: entries younger than SNT_GSC_COVERAGE_FRESH are kept and skipped
 *    unless $force, so a re-run after an interruption only spends quota on
 *    what is missing.
 *
 * @param bool $force Re-inspect everything, ignoring fresh entries.
 * @return array|WP_Error The stored payload.
 */
function snt_gsc_coverage_sync( $force = false ) {
	if ( ! snt_gsc_sync_is_ready() ) {
		return new WP_Error( 'snt_gsc_not_ready', 'Search Console is not configured.' );
	}
	$property = (string) sn_setting( 'search_console.property', '' );
	$targets  = snt_gsc_coverage_targets();
	$started  = time();
	$prev     = snt_gsc_coverage_data();
	$entries  = array();
	$done     = array();
	$answered = 0;
	$errors   = 0;
	$skipped  = 0;

	// The map starts from the last entries of the pages still in the walk, so a
	// run that stops or is refused loses no answer, and a removed page leaves.
	// Resume: a fresh one is not asked again.
	foreach ( $targets as $url ) {
		$key = sn_path_join_key( $url );
		if ( ! isset( $prev['entries'][ $key ] ) ) {
			continue;
		}
		$entries[ $key ] = $prev['entries'][ $key ];
		if ( ! $force && snt_gsc_coverage_is_fresh( $entries[ $key ], $started ) ) {
			$done[ $key ] = true;
		}
	}

	$write = static function ( $complete ) use ( &$entries, &$answered, &$errors, &$skipped, $property, $started, $targets, $prev ) {
		// The map's date is the last time Google answered: a run with no answer keeps it.
		$held    = is_array( $prev ) && 0 === $answered && ( ! $complete || $errors > 0 );
		$payload = array(
			'property'  => $property,
			'synced_at' => $held ? (int) $prev['synced_at'] : time(),
			'started_at' => $started,
			'complete'  => (bool) $complete,
			'inspected' => count( $entries ),
			'errors'    => $errors,
			'skipped'   => $skipped,
			'capped'    => count( $targets ) >= SNT_GSC_COVERAGE_MAX_URLS,
			'entries'   => $entries,
		);
		update_option( SNT_GSC_COVERAGE_OPTION, $payload, false );
		return $payload;
	};
	update_option( SNT_GSC_COVERAGE_STATUS, array( 'started_at' => $started, 'finished_at' => 0, 'ok' => null, 'targets' => count( $targets ), 'resumed' => count( $done ) ), false );

	$payload = $write( false );
	foreach ( $targets as $id => $url ) {
		$key = sn_path_join_key( $url );
		if ( '' === $key ) {
			continue;
		}
		if ( isset( $done[ $key ] ) ) {
			$skipped++;
			continue; // fresh from the previous run.
		}
		$entry = snt_gsc_coverage_normalize( snt_gsc_inspect_url( $url, $property ), time() );
		// $id is "post:<n>" / "term:<n>" (see snt_gsc_coverage_targets). Split it
		// rather than casting: (int) "term:12" is 0, which would have reported
		// every tag archive as post 0.
		$parts            = explode( ':', (string) $id, 2 );
		$kind             = 2 === count( $parts ) ? $parts[0] : 'post';
		$oid              = (int) ( $parts[1] ?? $parts[0] );
		$entry['kind']    = $kind;
		$entry['post_id'] = 'post' === $kind ? $oid : 0;
		$entry['term_id'] = 'term' === $kind ? $oid : 0;
		$entry['url']     = $url;
		if ( isset( $entry['error'] ) ) {
			$errors++;
		} else {
			$answered++;
		}
		$done[ $key ]    = true;
		$entries[ $key ] = snt_gsc_coverage_keep( $entries[ $key ] ?? null, $entry );
		$payload = $write( false ); // after EVERY inspection: an interrupted run keeps what it got.
	}
	$payload  = $write( true );
	$ok       = 0 === $errors || $answered > 0; // a run Google answered nothing of is not a reading.
	if ( $ok && function_exists( 'snt_gsc_coverage_history_record' ) ) {
		snt_gsc_coverage_history_record( $payload ); // the run's reading is kept, not overwritten.
	}
	if ( ! $ok && function_exists( 'snt_cron_report_failure' ) ) {
		snt_cron_report_failure( 'Search Console did not answer for any page: ' . snt_gsc_coverage_unanswered( $entries )['reason'] ); // the job is stored as failed.
	}
	if ( function_exists( 'snt_gsc_sitemaps_sync' ) ) {
		snt_gsc_sitemaps_sync( $property ); // one sitemaps.list read per run.
	}
	if ( function_exists( 'sn_bing_url_info_sync' ) ) {
		sn_bing_url_info_sync( $payload ); // Bing's view of the not-indexed set, bounded.
	}
	$finished = time();
	update_option( SNT_GSC_COVERAGE_STATUS, array( 'started_at' => $started, 'finished_at' => $finished, 'elapsed' => $finished - $started, 'ok' => $ok, 'targets' => count( $targets ), 'inspected' => count( $entries ), 'errors' => $errors, 'skipped' => $skipped ), false );
	return $payload;
}

/** The last run's status record, or null. */
function snt_gsc_coverage_last_status() {
	$s = get_option( SNT_GSC_COVERAGE_STATUS, null );
	return is_array( $s ) && isset( $s['started_at'] ) ? $s : null;
}

/** The stored map, or null when never synced. */
function snt_gsc_coverage_data() {
	$d = get_option( SNT_GSC_COVERAGE_OPTION, null );
	return is_array( $d ) && isset( $d['synced_at'], $d['entries'] ) ? $d : null;
}

/** One path's entry, or null (never inspected, or never synced). */
function snt_gsc_coverage_for_path( $path ) {
	$d = snt_gsc_coverage_data();
	if ( null === $d ) {
		return null;
	}
	$key = sn_path_join_key( (string) $path );
	return isset( $d['entries'][ $key ] ) && is_array( $d['entries'][ $key ] ) ? $d['entries'][ $key ] : null;
}

/**
 * Counts and the lists a reader acts on. PURE.
 *
 * @param array|null $d       snt_gsc_coverage_data().
 * @param array|null $inbound v13.65.0: snt_ml_inbound_by_path(); null = not computed (rows carry inbound_links:null).
 * @param array|null $bing    sn_bing_url_info_data(); rows carry `bing` in plain words, null when Bing was not asked.
 * @return array
 */
function snt_gsc_coverage_summary( $d, $inbound = null, $bing = null ) {
	if ( ! is_array( $d ) ) {
		return array( 'synced' => false, 'complete' => false, 'inspected' => 0, 'indexed' => 0, 'not_indexed' => 0, 'unknown' => 0, 'errors' => 0, 'by_coverage_state' => array(), 'not_indexed_paths' => array(), 'canonical_mismatch' => array() );
	}
	$idx = 0; $not = 0; $unk = 0; $err = 0; $states = array(); $not_paths = array(); $mismatch = array();
	foreach ( (array) $d['entries'] as $path => $e ) {
		if ( ! is_array( $e ) ) {
			continue;
		}
		if ( isset( $e['error'] ) ) {
			$err++;
			continue;
		}
		$err += isset( $e['last_error'] ) ? 1 : 0; // refused on the last check; its earlier answer still counts below.
		$cs = (string) ( $e['coverage_state'] ?? '' );
		$states[ '' === $cs ? '(none)' : $cs ] = (int) ( $states[ '' === $cs ? '(none)' : $cs ] ?? 0 ) + 1;
		if ( true === ( $e['indexed'] ?? null ) ) {
			$idx++;
		} elseif ( false === ( $e['indexed'] ?? null ) ) {
			$not++;
			$not_paths[] = array(
				'path'            => (string) $path,
				'coverage_state'  => $cs,
				'last_crawl_time' => (string) ( $e['last_crawl_time'] ?? '' ),
				'verdict'         => (string) ( $e['verdict'] ?? '' ),
				// v13.65.0: how many OTHER published notes and pages link here
				// (pages joined the graph 2026-10-22). null = not computed, or the
				// path is not a graph node (a tag archive): unknown, never zero.
				'inbound_links'   => is_array( $inbound ) && isset( $inbound[ (string) $path ] ) ? (int) ( $inbound[ (string) $path ]['inbound'] ?? 0 ) : null,
				'url'             => (string) ( $e['url'] ?? '' ),
				'bing'            => function_exists( 'sn_bing_url_info_label' ) ? sn_bing_url_info_label( is_array( $bing ) ? ( $bing[ (string) $path ] ?? null ) : null ) : null,
			);
		} else {
			$unk++;
		}
		if ( false === ( $e['canonical_match'] ?? null ) ) {
			$mismatch[] = array( 'path' => (string) $path, 'google_canonical' => (string) $e['google_canonical'], 'user_canonical' => (string) $e['user_canonical'] );
		}
	}
	arsort( $states );
	return array(
		'synced'             => true,
		'inbound_available'  => is_array( $inbound ),
		'complete'           => ! array_key_exists( 'complete', $d ) || ! empty( $d['complete'] ), // v13.64.0: false = a run is in progress or was interrupted.
		'synced_at'          => (int) ( $d['synced_at'] ?? 0 ),
		'capped'             => ! empty( $d['capped'] ),
		'inspected'          => (int) ( $d['inspected'] ?? 0 ),
		'indexed'            => $idx,
		'not_indexed'        => $not,
		'unknown'            => $unk,
		'errors'             => $err,
		'by_coverage_state'  => $states,
		'not_indexed_paths'  => $not_paths,
		'canonical_mismatch' => $mismatch,
	);
}

/** Schedule equals readiness — the same contract as the daily sync. */
function snt_gsc_coverage_schedule() {
	$next = wp_next_scheduled( SNT_GSC_COVERAGE_HOOK );
	if ( snt_gsc_sync_is_ready() ) {
		if ( ! $next ) {
			wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'weekly', SNT_GSC_COVERAGE_HOOK );
		}
		return;
	}
	if ( $next ) {
		wp_unschedule_event( $next, SNT_GSC_COVERAGE_HOOK );
	}
}
add_action( 'init', 'snt_gsc_coverage_schedule' );
add_action( SNT_GSC_COVERAGE_HOOK, 'snt_gsc_coverage_sync' );

// ── One URL, on its own clock (v14.7.0) ───────────────────────────────────
//
// The weekly run is the floor. A note published on Wednesday was not looked
// at until Monday, and a "Discovered - currently not indexed" verdict on a
// new note is the one Google most often moves on its own within days. Two
// single inspections per new post, at day 3 and day 10, keep the corpus
// map current where it changes fastest, at two API calls against a daily
// quota of 2,000. The result is written into the SAME map the weekly run
// writes, so the Posts view and the Attention reader see it without a new
// store.

const SNT_GSC_INSPECT_ONE_HOOK = 'sn_gsc_inspect_one';
/** Delays after publish, in days, at which one new post is inspected. */
const SNT_GSC_INSPECT_ONE_DAYS = array( 3, 10 );

/**
 * On publish, schedule the two single inspections for that post.
 *
 * @param string  $new_status
 * @param string  $old_status
 * @param WP_Post $post
 * @return void
 */
function snt_gsc_coverage_on_publish( $new_status, $old_status, $post ) {
	if ( 'publish' !== (string) $new_status || 'publish' === (string) $old_status || 'post' !== (string) ( $post->post_type ?? '' ) ) {
		return;
	}
	if ( ! snt_gsc_sync_is_ready() ) {
		return;
	}
	$id = (int) $post->ID;
	foreach ( SNT_GSC_INSPECT_ONE_DAYS as $days ) {
		$at = time() + (int) $days * DAY_IN_SECONDS;
		if ( ! wp_next_scheduled( SNT_GSC_INSPECT_ONE_HOOK, array( $id, (int) $days ) ) ) {
			wp_schedule_single_event( $at, SNT_GSC_INSPECT_ONE_HOOK, array( $id, (int) $days ) );
		}
	}
}
add_action( 'transition_post_status', 'snt_gsc_coverage_on_publish', 10, 3 );

/**
 * Inspect one published post now and merge the entry into the coverage map.
 *
 * Idempotent and quota-aware: a post that is no longer published, or whose
 * entry is already fresher than SNT_GSC_COVERAGE_FRESH, spends nothing.
 * Never touches the run status (that belongs to the weekly run); the map's
 * `synced_at` moves on an answer so readers know the entry is current. $force (the
 * owner's Check now, inc/search-console-requested.php) skips the freshness
 * guard and leaves `synced_at` alone: a few rows checked is not the map.
 *
 * @param int  $post_id
 * @param int  $days    Which scheduled pass this is (for the log only).
 * @param bool $force   Inspect even when fresh; do not move synced_at.
 * @return array|WP_Error|null The written entry, WP_Error, or null when skipped.
 */
function snt_gsc_inspect_one( $post_id, $days = 0, $force = false ) {
	unset( $days );
	if ( ! snt_gsc_sync_is_ready() ) {
		return new WP_Error( 'snt_gsc_not_ready', 'Search Console is not configured.' );
	}
	$post = get_post( (int) $post_id );
	if ( ! is_object( $post ) || ! sn_post_is_indexable( $post ) ) {
		return null; // unpublished, protected, or kept out of the index on purpose.
	}
	$url = (string) get_permalink( $post );
	$key = sn_path_join_key( $url );
	if ( '' === $url || '' === $key ) {
		return null;
	}
	$d = snt_gsc_coverage_data();
	$entries = is_array( $d ) ? (array) $d['entries'] : array();
	$prev    = isset( $entries[ $key ] ) && is_array( $entries[ $key ] ) ? $entries[ $key ] : null;
	if ( ! $force && snt_gsc_coverage_is_fresh( $prev, time() ) ) {
		return null; // the weekly run got there first.
	}
	$property         = (string) sn_setting( 'search_console.property', '' );
	$entry            = snt_gsc_coverage_normalize( snt_gsc_inspect_url( $url, $property ), time() );
	$entry['kind']    = 'post';
	$entry['post_id'] = (int) $post->ID;
	$entry['term_id'] = 0;
	$entry['url']     = $url;
	$entries[ $key ]  = snt_gsc_coverage_keep( $prev, $entry ); // a failure (timeout, 429) keeps the last answer; the caller gets the failure.
	$payload = is_array( $d ) ? $d : array( 'property' => $property, 'started_at' => time(), 'complete' => false, 'inspected' => 0, 'errors' => 0, 'skipped' => 0, 'capped' => false );
	$payload['entries']   = $entries;
	$payload['synced_at'] = ( $force || isset( $entry['error'] ) ) && isset( $payload['synced_at'] ) ? $payload['synced_at'] : time();
	$payload['inspected'] = count( $entries );
	update_option( SNT_GSC_COVERAGE_OPTION, $payload, false );
	return $entry;
}
add_action( SNT_GSC_INSPECT_ONE_HOOK, 'snt_gsc_inspect_one', 10, 2 );
