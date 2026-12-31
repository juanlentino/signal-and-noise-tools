<?php
/**
 * Cloudflare cache calls that read the answer (20.9.0).
 *
 * Every automatic purge used to be fire-and-forget: a non-blocking POST whose
 * response nobody read. A rejected token, a throttle or a timeout looked the
 * same as success, and the post-save probe was the only thing that could
 * notice, two minutes later, by finding a stale page. 3 of the last 20 saves
 * escalated to a zone purge that way.
 *
 * Now the call blocks, the answer is read, a transient failure is retried on
 * a schedule, and a failure nothing can retry is written down for the alert
 * email. Nothing here needs a person unless that record exists.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_CF_RETRY_HOOK    = 'sn_cf_purge_retry';
const SN_CF_FAILURE_OPT   = 'sn_cf_purge_failure';
const SN_CF_RETRY_DELAYS  = array( 60, 300, 900 ); // seconds before tries 2, 3 and 4.
// 2026-10-13: when every page's HTML was last refreshed by a confirmed call:
// a zone purge or invalidate, or a purge or invalidate of the theme's
// whole-site tag (a save, a Site Editor save, a probe escalation). Attention
// reads it to retire a stale-probe row the refresh superseded. A note's own
// tags (sn_cf_purge_note) cover one note, so they do not stamp it.
const SN_CF_LAST_HTML_REFRESH_OPT = 'sn_cf_last_html_refresh';
// A code update marks pages stale instead of deleting them (2026-10-13). Held
// empty since 20.9.0 until an install showed the 304 fix holding at the edge:
// notes now carry a Last-Modified equal to the update time (cache research,
// 2026-10-13), so a revalidation fetches the new markup. Cloudflare serves the
// old copy while it refreshes, and serves it if the new code fails. A content
// change (a save, a manual purge) still deletes.
const SN_CF_SOFT_TRIGGERS = array( 'update', 'rollover' );

/**
 * Whether a failed call is worth another try. PURE. A transport error (0), a
 * throttle (429) and a Cloudflare 5xx pass with time; a 4xx does not.
 *
 * @param int $http HTTP status, 0 on a transport error.
 * @return bool
 */
function sn_cf_retryable( $http ) {
	$http = (int) $http;
	return 0 === $http || 429 === $http || $http >= 500;
}

/**
 * Which endpoint a whole-zone refresh uses. PURE. A code update marks pages
 * stale (`invalidate_cache`, Cloudflare 2026-09-28): they refresh on the next
 * request and the old copy stays available if the new code fails. Everything
 * else deletes (`purge_cache`): changed content must not be served again.
 *
 * @param string $trigger The purge ledger's trigger.
 * @return string
 */
function sn_cf_edge_endpoint( $trigger ) {
	return in_array( (string) $trigger, SN_CF_SOFT_TRIGGERS, true ) ? 'invalidate_cache' : 'purge_cache';
}

/**
 * Send one cache call and act on the answer.
 *
 * @param string $endpoint `purge_cache` or `invalidate_cache`.
 * @param array  $body     Request body (files, prefixes, tags or purge_everything).
 * @param int    $attempt  0 on the first try.
 * @return bool True when Cloudflare confirmed it.
 */
function sn_cf_api_send( $endpoint, $body, $attempt = 0 ) {
	$endpoint = 'invalidate_cache' === $endpoint ? 'invalidate_cache' : 'purge_cache';
	$body     = (array) $body;
	$attempt  = max( 0, (int) $attempt );
	if ( ! sn_cf_is_configured() ) {
		return false;
	}
	$GLOBALS['sn_cf_send_last'] = 'failed';
	// The endpoint this call ended on: a refused invalidate falls back to a
	// purge below, and the recursive call overwrites this.
	$GLOBALS['sn_cf_send_endpoint'] = $endpoint;
	// A call that covers every page says every page may have changed, so the
	// date pages and feeds send as Last-Modified moves first: a copy checked
	// against the origin after this is fetched again, not renewed. A repeat of
	// the same call leaves it (sn_schedule_try_purge()).
	if ( 0 === $attempt && empty( $GLOBALS['sn_cf_send_keeps_date'] ) && sn_cf_body_refreshes_html( $body ) && function_exists( 'sn_seo_record_render_change' ) ) {
		sn_seo_record_render_change();
	}
	$r = sn_cf_api_post_blocking( '/zones/' . sn_cf_get_zone() . '/' . $endpoint, $body );
	$GLOBALS['sn_cf_send_http'] = (int) $r['http']; // read by sn_cf_purge_everything_verified().
	if ( ! empty( $r['cf_success'] ) ) {
		$GLOBALS['sn_cf_send_last'] = 'ok';
		sn_cf_purge_failure_clear( $body, $endpoint );
		if ( sn_cf_body_refreshes_html( $body ) ) {
			update_option( SN_CF_LAST_HTML_REFRESH_OPT, time(), false );
		}
		if ( isset( $body['purge_everything'] ) ) {
			// Stamped on confirmation only (first try or a retry): the attention
			// list reads the zone time as proof a refresh superseded older stale
			// rows, and the Cloudflare screen shows the other as "Last purge".
			// The zone time is a PURGE's proof only: an invalidate leaves the old
			// copy in place until each page is next requested.
			if ( 'purge_cache' === $endpoint ) {
				update_option( SN_CF_LAST_ZONE_PURGE_OPT, time(), false );
			}
			// 'mode' tells the two status boxes a mark-stale from a delete.
			update_option( SN_CF_LAST_PURGE_OPT, array( 'time' => time(), 'kind' => 'all', 'mode' => 'purge_cache' === $endpoint ? 'purge' : 'invalidate' ), false );
			// A retry has no open ledger row: the request that queued it wrote
			// edge false. Its success is a row of its own.
			if ( $attempt > 0 ) {
				snt_purge_ledger_add( array( 'trigger' => 'cron:' . SN_CF_RETRY_HOOK, 'redis' => false, 'pages' => false, 'edge' => true, 'cloudways' => 'not run' ) + ( 'invalidate_cache' === $endpoint ? array( 'scope' => 'invalidate' ) : array() ) );
			}
		}
		return true;
	}
	$retry = sn_cf_retryable( $r['http'] );
	// Invalidate refused outright: do the purge it replaced.
	if ( 'invalidate_cache' === $endpoint && ! $retry ) {
		return sn_cf_api_send( 'purge_cache', $body, $attempt );
	}
	// A purge by prefix refused outright, now or on a retry: purge the zone.
	if ( isset( $body['prefixes'] ) && ! $retry ) {
		return sn_cf_purge_everything() && 'ok' === sn_cf_send_last();
	}
	$delays = SN_CF_RETRY_DELAYS;
	// A retry WordPress could not store is no retry: fall through and record
	// it. One already waiting with the same arguments (WordPress refuses a
	// duplicate within ten minutes) is a retry all the same.
	if ( $retry && isset( $delays[ $attempt ] ) && function_exists( 'wp_schedule_single_event' ) ) {
		// Calls by tag share one retry, of the whole-site tag: it covers them
		// all, and a retry for each would bring the same burst back.
		$args = array( $endpoint, isset( $body['tags'] ) && sn_cf_tagged() ? sn_cf_site_tag_body() : $body, $attempt + 1 );
		if ( ( function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( SN_CF_RETRY_HOOK, $args ) )
			|| true === wp_schedule_single_event( time() + $delays[ $attempt ], SN_CF_RETRY_HOOK, $args ) ) {
			$GLOBALS['sn_cf_send_last'] = 'queued';
			return false;
		}
	}
	update_option(
		SN_CF_FAILURE_OPT,
		array(
			'time'     => time(),
			'http'     => (int) $r['http'],
			'endpoint' => $endpoint,
			'attempts' => $attempt + 1,
			'scope'    => md5( (string) wp_json_encode( $body ) ),
			'what'     => isset( $body['purge_everything'] ) ? 'everything' : ( isset( $body['tags'] ) ? 'tags' : count( (array) ( $body['files'] ?? $body['prefixes'] ?? array() ) ) . ' urls' ),
		),
		false
	);
	return false;
}
add_action( SN_CF_RETRY_HOOK, 'sn_cf_api_send', 10, 3 );

/**
 * Whether a call's body covers every page's HTML: the whole zone, or the
 * theme's whole-site tag. PURE.
 *
 * @param array $body Request body.
 * @return bool
 */
function sn_cf_body_refreshes_html( array $body ) {
	if ( ! empty( $body['purge_everything'] ) ) {
		return true;
	}
	return defined( 'SN_EDGE_CACHE_TAG' ) && '' !== (string) constant( 'SN_EDGE_CACHE_TAG' )
		&& in_array( (string) constant( 'SN_EDGE_CACHE_TAG' ), array_map( 'strval', (array) ( $body['tags'] ?? array() ) ), true );
}

/**
 * Clear the failure record when a confirmed call covers what failed: the
 * whole zone, the whole-site tag when a call by tag failed, or the same call
 * again. A success for some other URL list or some other tag leaves it: that
 * content may still be stale.
 *
 * @param array  $body     The confirmed call's body.
 * @param string $endpoint The endpoint that confirmed it.
 * @return void
 */
function sn_cf_purge_failure_clear( array $body, $endpoint = 'purge_cache' ) {
	// Only the whole zone covers everything. The theme's tag covers tagged
	// pages, so every other call by tag, but not a directly purged file (the
	// resume PDF) or an asset.
	// And only a PURGE of either: an invalidate keeps the old copy at the edge,
	// so it does not stand in for a failed purge of content that was removed.
	$wide = isset( $body['purge_everything'] ) && 'purge_cache' === $endpoint;
	$site = ! $wide && 'purge_cache' === $endpoint && sn_cf_body_refreshes_html( $body );
	// A zone refresh covers every narrower call still waiting to retry; left
	// scheduled, one could fail later and report content already fresh.
	if ( $wide && function_exists( 'wp_unschedule_hook' ) ) {
		wp_unschedule_hook( SN_CF_RETRY_HOOK );
	}
	// The tag's own retries, whichever try they wait for: just done.
	if ( $site && function_exists( 'wp_clear_scheduled_hook' ) ) {
		foreach ( array_keys( SN_CF_RETRY_DELAYS ) as $i ) {
			wp_clear_scheduled_hook( SN_CF_RETRY_HOOK, array( 'purge_cache', sn_cf_site_tag_body(), $i + 1 ) );
		}
	}
	$f = get_option( SN_CF_FAILURE_OPT, false );
	if ( ! is_array( $f ) ) {
		return;
	}
	$same = md5( (string) wp_json_encode( $body ) ) === (string) ( $f['scope'] ?? '' ) && ( 'purge_cache' === $endpoint || $endpoint === (string) ( $f['endpoint'] ?? '' ) );
	if ( $wide || $same || ( $site && 'tags' === ( $f['what'] ?? '' ) ) ) {
		delete_option( SN_CF_FAILURE_OPT );
	}
}

/**
 * How the last send in this request ended: 'ok' (confirmed), 'queued' (a
 * retry is stored) or 'failed' (recorded).
 *
 * @return string
 */
function sn_cf_send_last() {
	return (string) ( $GLOBALS['sn_cf_send_last'] ?? 'failed' );
}

/**
 * The endpoint the last send in this request ended on: `purge_cache` or
 * `invalidate_cache` ('' before any send).
 *
 * @return string
 */
function sn_cf_send_endpoint() {
	return (string) ( $GLOBALS['sn_cf_send_endpoint'] ?? '' );
}

/**
 * Does the theme tag its cached responses (theme 15.2.0+)?
 *
 * @return bool
 */
function sn_cf_tagged() {
	return defined( 'SN_EDGE_CACHE_TAG' ) && '' !== (string) constant( 'SN_EDGE_CACHE_TAG' );
}

/**
 * The body of a purge of the whole-site tag. One place, because cron finds a
 * waiting retry by its exact arguments. Ask sn_cf_tagged() first.
 *
 * @return array{tags:string[]}
 */
function sn_cf_site_tag_body() {
	// constant(): PHPStan reads a defined() guard only in the function that holds it.
	return array( 'tags' => array( (string) constant( 'SN_EDGE_CACHE_TAG' ) ) );
}

/**
 * Purge everything that carries SN_EDGE_CACHE_TAG: the theme's cached pages,
 * feeds and machine files (15.2.0), and every other answer WordPress gives
 * (inc/cloudflare-purge-tags.php). One call covers every address a save can
 * touch. False when the theme does not tag yet.
 *
 * @param string $trigger The ledger's trigger: 'save', 'probe' (a stale
 *                        post-save probe escalating), 'site-editor' or
 *                        'schedule' (a scheduled block's boundary).
 * @return bool
 */
function sn_cf_purge_tag( $trigger = 'save' ) {
	if ( ! sn_cf_tagged() ) {
		return false;
	}
	$confirmed = sn_cf_api_send( 'purge_cache', sn_cf_site_tag_body() );
	// 2026-10-05: one tag purge empties every tagged page, so it is a purge
	// the ledger must count; since #1850 every save sent one and none was
	// recorded, and the week's count read low. Same rule as a zone purge:
	// the edge leg is true only when Cloudflare confirmed it in this request.
	if ( ( $confirmed || 'queued' === sn_cf_send_last() ) && function_exists( 'snt_purge_ledger_add' ) ) {
		snt_purge_ledger_add( array( 'trigger' => (string) $trigger, 'scope' => 'tag', 'redis' => false, 'pages' => false, 'edge' => $confirmed, 'cloudways' => 'not run' ) );
	}
	return $confirmed;
}

/**
 * The failure nothing could retry, or null. Cleared by a confirmed call that covers it.
 *
 * @return array{time:int,http:int,endpoint:string,attempts:int,what:string}|null
 */
function sn_cf_purge_failure() {
	$f = get_option( SN_CF_FAILURE_OPT, false );
	return is_array( $f ) && ! empty( $f['time'] ) ? $f : null;
}
