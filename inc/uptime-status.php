<?php
/**
 * Signal & Noise Tools — in-admin Better Stack status panel, data layer
 * (v8.2.0, arc 3).
 *
 * Owner-requested: the Better Stack monitor + heartbeat states rendered
 * NATIVELY inside wp-admin (dashboard widget + Webhooks-tab rail panel).
 * No iframe, no third-party embed, no public route — the public status
 * page stays Better Stack-hosted, and a status page served by the site
 * it reports on would die with the site anyway.
 *
 * Data flow: admin render outputs an instant shell (mount div); JS calls
 * the readonly `signal-noise/uptime-status` ability via sntAbilityRun;
 * the ability calls sn_uptime_status_fetch() here, which GETs the Uptime
 * API (monitors + heartbeats, Bearer token) and caches the normalized
 * snapshot in a 90s transient. Renders are therefore ZERO-COST (the
 * dashboard renders on every admin login, the discipline every home box
 * keeps; see inc/dash-widget.php); the remote round-trip only ever happens
 * inside the ability call. Failures return WP_Error and are NEVER
 * cached, so a Better Stack blip clears on the next panel load.
 *
 * Token: SN_BETTERSTACK_API_TOKEN in wp-config.php wins; otherwise the
 * non-autoloaded sn_betterstack_api_token option, saved from the Uptime
 * monitoring fieldset (mirrors the Cloudflare token idiom in
 * inc/cloudflare-purge.php: obscured display via sn_mask_secret(),
 * paste-to-update, 'clear' to remove; the raw value never renders).
 * A read-scoped Uptime API token is all this needs.
 *
 * Two payload tiers since v8.4.0 (the stats display moved to the
 * Dashboard → Analytics page, owner call):
 *   - LIGHT (sn_uptime_status_fetch): statuses only, 2 calls, 90s cache.
 *     Feeds the Signal & Noise widget's Uptime section + the Webhooks rail.
 *   - DETAIL (sn_uptime_status_detail): + 30d/90d availability, median
 *     and slowest response time (24h), and the incidents log. Feeds the Analytics
 *     page monitor. Every stat tier is independently cached, fails SOFT
 *     (null, never an exception), and circuit-breaks on first failure so
 *     a down summary API is neither waited on nor hammered.
 *
 * Endpoints (betterstack.com/docs/uptime/api, verified 2026-07-02):
 *   GET api/v2/monitors · api/v2/heartbeats
 *   GET api/v2/monitors/{id}/sla · api/v2/heartbeats/{id}/availability
 *   GET api/v2/monitors/{id}/response-times   (last 24h, seconds)
 *   GET api/v3/incidents                       (NOTE: v3, not v2)
 * All JSON:API; list pagination deliberately not walked (first page is
 * plenty for this site's monitor count).
 *
 * @package SignalNoiseTools
 * @since 8.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The 24h median + slowest-check read (and its transient key) lives here.
require_once __DIR__ . '/uptime-status-response.php';

define( 'SN_UPTIME_STATUS_TOKEN_OPT', 'sn_betterstack_api_token' );
define( 'SN_UPTIME_STATUS_TRANSIENT', 'sn_uptime_status_snapshot' );
define( 'SN_UPTIME_STATUS_AVAIL_TRANSIENT', 'sn_uptime_availability' );
define( 'SN_UPTIME_STATUS_AVAIL_90D_TRANSIENT', 'sn_uptime_availability_90d' );
define( 'SN_UPTIME_STATUS_INCIDENTS_TRANSIENT', 'sn_uptime_incidents' );
define( 'SN_UPTIME_STATUS_TTL', 90 );
// 18.1.0 — the hourly 30d-availability warmer. Its TTL outlives the cadence so
// the light tier's cache-only read never finds the map cold between runs.
define( 'SN_UPTIME_STATUS_AVAIL_WARM_HOOK', 'sn_uptime_availability_hourly' );
define( 'SN_UPTIME_STATUS_AVAIL_WARM_TTL', 7200 );
// 18.2.0 — the 90d map, warmed every 6h (flag transient) and kept for 8h so
// the light tier's peek never finds it cold between refreshes.
define( 'SN_UPTIME_STATUS_AVAIL_90D_WARM_TTL', 28800 );
define( 'SN_UPTIME_STATUS_AVAIL_90D_WARMED', 'sn_uptime_availability_90d_warmed' );
define( 'SN_UPTIME_STATUS_AVAIL_90D_EVERY', 21600 );
// 18.3.0 — the version whose caches the warmer last refilled right after an update.
define( 'SN_UPTIME_STATUS_WARMED_VERSION_OPT', 'sn_uptime_warmed_for_version' );
// Version-less base (v8.4.0): monitors/SLA/response-times live on v2,
// incidents on v3 — callers pass the versioned path.
define( 'SN_UPTIME_STATUS_API_BASE', 'https://uptime.betterstack.com/api/' );

/**
 * Resolve the active Uptime API token. Constant wins over option.
 *
 * @return string Empty string when neither is configured.
 */
function sn_uptime_status_token() {
	if ( defined( 'SN_BETTERSTACK_API_TOKEN' ) && SN_BETTERSTACK_API_TOKEN ) {
		return (string) SN_BETTERSTACK_API_TOKEN;
	}
	return (string) get_option( SN_UPTIME_STATUS_TOKEN_OPT, '' );
}

/**
 * True when a token is available (panel surfaces render their mount).
 *
 * @return bool
 */
function sn_uptime_status_configured() {
	return '' !== sn_uptime_status_token();
}

/**
 * Map a Better Stack status string to a display level.
 * up → ok (green) · down → alert (red) · paused / pending /
 * maintenance / validating → warn (amber, "attention but not on fire").
 *
 * @param string $status Raw API status.
 * @return string ok|warn|alert
 */
function sn_uptime_status_level( $status ) {
	if ( 'up' === $status ) {
		return 'ok';
	}
	if ( 'down' === $status ) {
		return 'alert';
	}
	return 'warn';
}

/**
 * One authed GET against the Uptime API. Fixed host (not admin-settable),
 * https, no redirects — so no SSRF surface; the token never appears in
 * errors or logs.
 *
 * @param string $resource Versioned path, e.g. 'v2/monitors' or 'v3/incidents'.
 * @return array|WP_Error Decoded {data:…} array or WP_Error.
 */
function sn_uptime_status_api_get( $resource ) {
	$resp = wp_remote_get( SN_UPTIME_STATUS_API_BASE . $resource, array(
		'timeout'     => 5,
		'redirection' => 0,
		'sslverify'   => true,
		'headers'     => array(
			'Authorization' => 'Bearer ' . sn_uptime_status_token(),
			'Accept'        => 'application/json',
		),
	) );
	if ( is_wp_error( $resp ) ) {
		return new WP_Error( 'unreachable', 'Better Stack request failed (' . $resource . ').' );
	}
	$code = (int) wp_remote_retrieve_response_code( $resp );
	if ( 200 !== $code ) {
		return new WP_Error( 'unreachable', 'Better Stack returned HTTP ' . $code . ' (' . $resource . ').' );
	}
	$decoded = json_decode( wp_remote_retrieve_body( $resp ), true );
	if ( ! is_array( $decoded ) || ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
		return new WP_Error( 'unreachable', 'Better Stack response was not JSON:API (' . $resource . ').' );
	}
	return $decoded;
}

/**
 * Whether a monitored URL belongs to this site: its host is the site's host
 * or a subdomain of it (www. ignored on both sides). A resource with no URL
 * (a heartbeat) is ours. PURE.
 *
 * 2026-10-09, the owner: the Better Stack account also watches Panacea
 * Studio, another site. Its monitor counted in "N of N up", "Slowest" and
 * the verdict on this site's desk. Decided by URL, not by name, so a site
 * added to the account later is left out without a list to keep.
 *
 * @param string $url       The monitored URL ('' for none).
 * @param string $site_host This site's host.
 * @return bool
 */
function sn_uptime_status_is_ours( $url, $site_host ) {
	$url = (string) $url;
	if ( '' === $url ) {
		return true;
	}
	$bare = static fn( $h ) => preg_replace( '/^www\./', '', strtolower( (string) $h ) );
	// A ping or TCP monitor stores a bare host ("example.com"), which has no
	// host until it is given a scheme-relative prefix (review on #1977).
	$host = $bare( wp_parse_url( str_contains( $url, '//' ) ? $url : '//' . $url, PHP_URL_HOST ) );
	$site = $bare( $site_host );
	if ( '' === $site || '' === $host ) {
		return true; // nothing to compare against: never hide a monitor on a guess
	}
	return $host === $site || str_ends_with( $host, '.' . $site );
}

/** This site's host, for sn_uptime_status_is_ours(). */
function sn_uptime_status_site_host() {
	return (string) wp_parse_url( home_url(), PHP_URL_HOST );
}

/**
 * Normalize one JSON:API resource into a display row. The id rides along
 * (v8.3.0) so the availability layer can join its per-resource summaries.
 *
 * @param array  $item JSON:API resource ({id,type,attributes}).
 * @param string $kind 'monitor' or 'heartbeat'.
 * @return array {kind,id,name,status,level,checked_at}
 */
function sn_uptime_status_row( $item, $kind ) {
	$attrs  = isset( $item['attributes'] ) && is_array( $item['attributes'] ) ? $item['attributes'] : array();
	$name   = (string) ( $attrs['pronounceable_name'] ?? $attrs['name'] ?? $item['id'] ?? '' );
	$status = (string) ( $attrs['status'] ?? 'pending' );
	return array(
		'kind'       => $kind,
		'id'         => (string) ( $item['id'] ?? '' ),
		'name'       => $name,
		'status'     => $status,
		'level'      => sn_uptime_status_level( $status ),
		'checked_at' => isset( $attrs['last_checked_at'] ) ? (string) $attrs['last_checked_at'] : null,
	);
}

/**
 * Windowed availability + incident counts per resource (v8.3.0; window
 * parametrized v8.4.0). One map keyed "kind:id" → {availability:float|null,
 * incidents:int|null}, from the per-resource summary endpoints (monitors
 * use /sla, heartbeats use /availability — same attribute shape). Each
 * window caches on its own transient (30d: 1h; 90d: 6h — the wider the
 * window, the slower it moves). Failure is SOFT and circuit-broken: on the
 * first failed call the remaining calls are skipped and an all-null map is
 * cached for 10 minutes — statuses must never be held hostage by, or
 * hammer, the summary endpoints.
 *
 * @param array  $rows      Normalized snapshot rows (kind + id are read).
 * @param int    $days      Window size in days.
 * @param string $transient Transient key for this window's map.
 * @param int    $ttl       Success TTL in seconds.
 * @return array Map of "kind:id" → array|null.
 */
function sn_uptime_status_availability_map( $rows, $days = 30, $transient = SN_UPTIME_STATUS_AVAIL_TRANSIENT, $ttl = 3600 ) {
	$cached = get_transient( $transient );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$from   = gmdate( 'Y-m-d', time() - $days * 86400 );
	$to     = gmdate( 'Y-m-d' );
	$map    = array();
	$broken = false;

	foreach ( $rows as $row ) {
		$key = $row['kind'] . ':' . $row['id'];
		if ( $broken || '' === $row['id'] ) {
			$map[ $key ] = null;
			continue;
		}
		$path = ( 'monitor' === $row['kind']
			? 'v2/monitors/' . rawurlencode( $row['id'] ) . '/sla'
			: 'v2/heartbeats/' . rawurlencode( $row['id'] ) . '/availability'
		) . '?from=' . $from . '&to=' . $to;
		$resp = sn_uptime_status_api_get( $path );
		if ( is_wp_error( $resp ) || ! isset( $resp['data']['attributes'] ) || ! is_array( $resp['data']['attributes'] ) ) {
			$broken      = true;
			$map[ $key ] = null;
			continue;
		}
		$attrs       = $resp['data']['attributes'];
		$map[ $key ] = array(
			'availability' => isset( $attrs['availability'] ) ? (float) $attrs['availability'] : null,
			'incidents'    => isset( $attrs['number_of_incidents'] ) ? (int) $attrs['number_of_incidents'] : null,
		);
	}

	set_transient( $transient, $map, $broken ? 600 : $ttl );
	return $map;
}

/**
 * Recent incidents (v3 endpoint — the one resource NOT on v2), normalized
 * and sorted newest first. resolved_at null = ongoing. 5 min TTL so an
 * active incident shows promptly; failures return null (renderers show an
 * "unavailable" line) and are never cached.
 *
 * @return array|null List of {name,cause,started_at,resolved_at,ongoing,duration_s} or null.
 */
function sn_uptime_status_incidents() {
	$cached = get_transient( SN_UPTIME_STATUS_INCIDENTS_TRANSIENT );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$resp = sn_uptime_status_api_get( 'v3/incidents?per_page=25' );
	if ( is_wp_error( $resp ) ) {
		return null;
	}

	$incidents = array();
	$site      = sn_uptime_status_site_host();
	foreach ( (array) $resp['data'] as $item ) {
		$attrs = isset( $item['attributes'] ) && is_array( $item['attributes'] ) ? $item['attributes'] : array();
		if ( ! sn_uptime_status_is_ours( (string) ( $attrs['url'] ?? '' ), $site ) ) {
			continue; // another site's incident, as its monitor is left out above
		}
		$start = isset( $attrs['started_at'] ) ? (string) $attrs['started_at'] : '';
		$end   = isset( $attrs['resolved_at'] ) && null !== $attrs['resolved_at'] ? (string) $attrs['resolved_at'] : null;
		$s_ts  = $start ? strtotime( $start ) : false;
		$e_ts  = $end ? strtotime( $end ) : false;
		$incidents[] = array(
			'name'        => (string) ( $attrs['name'] ?? $attrs['url'] ?? '' ),
			'cause'       => (string) ( $attrs['cause'] ?? '' ),
			'started_at'  => $start,
			'resolved_at' => $end,
			'ongoing'     => null === $end,
			'duration_s'  => ( false !== $s_ts && false !== $e_ts ) ? max( 0, $e_ts - $s_ts ) : null,
		);
	}
	usort( $incidents, function ( $a, $b ) {
		return strcmp( $b['started_at'], $a['started_at'] ); // ISO 8601 sorts lexically
	} );
	$incidents = array_slice( $incidents, 0, 10 );

	set_transient( SN_UPTIME_STATUS_INCIDENTS_TRANSIENT, $incidents, 300 );
	return $incidents;
}

/**
 * Fetch the normalized status snapshot: monitors first, then heartbeats.
 * Serves the 90s transient unless $force; failures are returned as
 * WP_Error and never cached (next panel load retries).
 *
 * @param bool $force Bypass the transient.
 * @return array|WP_Error {fetched_at:int, rows:array} or WP_Error.
 */
function sn_uptime_status_fetch( $force = false ) {
	if ( ! sn_uptime_status_configured() ) {
		return new WP_Error( 'not_configured', 'No Better Stack API token configured.' );
	}

	if ( ! $force ) {
		$cached = get_transient( SN_UPTIME_STATUS_TRANSIENT );
		if ( is_array( $cached ) ) {
			return $cached;
		}
	}

	$monitors = sn_uptime_status_api_get( 'v2/monitors' );
	if ( is_wp_error( $monitors ) ) {
		return $monitors;
	}
	$heartbeats = sn_uptime_status_api_get( 'v2/heartbeats' );
	if ( is_wp_error( $heartbeats ) ) {
		return $heartbeats;
	}

	$rows = array();
	$site = sn_uptime_status_site_host();
	foreach ( $monitors['data'] as $item ) {
		// Another site's monitor on the same account is not this site's uptime.
		if ( ! sn_uptime_status_is_ours( (string) ( $item['attributes']['url'] ?? '' ), $site ) ) {
			continue;
		}
		$rows[] = sn_uptime_status_row( $item, 'monitor' );
	}
	foreach ( $heartbeats['data'] as $item ) {
		$rows[] = sn_uptime_status_row( $item, 'heartbeat' );
	}

	// v8.4.0: statuses ONLY — the widget/rail path stays at two calls. The
	// stat merges (availability windows, response times) live in
	// sn_uptime_status_detail(), which the Analytics page requests.

	$snapshot = array(
		'fetched_at' => time(),
		'rows'       => $rows,
	);
	set_transient( SN_UPTIME_STATUS_TRANSIENT, $snapshot, SN_UPTIME_STATUS_TTL );
	return $snapshot;
}

/**
 * The full monitor payload for the Analytics page (v8.4.0): status rows
 * enriched with 30d + 90d availability, incident counts, and the median
 * and slowest response time (24h), plus the recent-incidents log. Composes the independent
 * cache tiers — each fails soft to null, so a partial Better Stack outage
 * degrades the table, never the page.
 *
 * @param bool $force Bypass the STATUS transient (stat tiers keep their own cadences).
 * @return array|WP_Error {fetched_at, rows, incidents:array|null} or WP_Error.
 */
function sn_uptime_status_detail( $force = false ) {
	$snap = sn_uptime_status_fetch( $force );
	if ( is_wp_error( $snap ) ) {
		return $snap;
	}

	$rows = $snap['rows'];
	$a30  = sn_uptime_status_availability_map( $rows, 30, SN_UPTIME_STATUS_AVAIL_TRANSIENT, 3600 );
	$a90  = sn_uptime_status_availability_map( $rows, 90, SN_UPTIME_STATUS_AVAIL_90D_TRANSIENT, 21600 );
	$rt   = sn_uptime_status_response_map( $rows );

	foreach ( $rows as $i => $row ) {
		$key                             = $row['kind'] . ':' . $row['id'];
		$e30                             = isset( $a30[ $key ] ) && is_array( $a30[ $key ] ) ? $a30[ $key ] : null;
		$e90                             = isset( $a90[ $key ] ) && is_array( $a90[ $key ] ) ? $a90[ $key ] : null;
		$rows[ $i ]['availability']      = $e30 ? $e30['availability'] : null;
		$rows[ $i ]['incidents_30d']     = $e30 ? $e30['incidents'] : null;
		$rows[ $i ]['availability_90d']  = $e90 ? $e90['availability'] : null;
		$rows[ $i ] = array_merge( $rows[ $i ], sn_uptime_status_response_fields( $rt[ $key ] ?? null ) );
	}

	return array(
		'fetched_at' => $snap['fetched_at'],
		'rows'       => $rows,
		'incidents'  => sn_uptime_status_incidents(),
	);
}

/**
 * Hourly warmer for the 30d availability map (18.1.0). The light tier reads
 * that map cache-only, so without a warmer it was null unless the Analytics
 * page had been opened within the hour, which made the phone's uptime read
 * useless for "did it stay up?". Refreshes on a schedule the owner controls:
 * one call per monitor/heartbeat per hour, never on a caller's request.
 *
 * @return void
 */
function sn_uptime_status_warm_availability() {
	if ( ! sn_uptime_status_configured() ) {
		return;
	}
	$snap = sn_uptime_status_fetch();
	if ( is_wp_error( $snap ) ) {
		return;
	}
	// The map returns its cache when warm; drop it so each run refreshes.
	delete_transient( SN_UPTIME_STATUS_AVAIL_TRANSIENT );
	sn_uptime_status_availability_map( $snap['rows'], 30, SN_UPTIME_STATUS_AVAIL_TRANSIENT, SN_UPTIME_STATUS_AVAIL_WARM_TTL );

	// 18.2.0: the 90d window moves slowly, so it refreshes every 6h, not hourly.
	if ( false === get_transient( SN_UPTIME_STATUS_AVAIL_90D_WARMED ) ) {
		delete_transient( SN_UPTIME_STATUS_AVAIL_90D_TRANSIENT );
		sn_uptime_status_availability_map( $snap['rows'], 90, SN_UPTIME_STATUS_AVAIL_90D_TRANSIENT, SN_UPTIME_STATUS_AVAIL_90D_WARM_TTL );
		set_transient( SN_UPTIME_STATUS_AVAIL_90D_WARMED, 1, SN_UPTIME_STATUS_AVAIL_90D_EVERY );
	}
}
add_action( SN_UPTIME_STATUS_AVAIL_WARM_HOOK, 'sn_uptime_status_warm_availability' );
/**
 * Refill right after an update (18.3.0). Updating to 18.2.0 on 2026-09-24
 * left every availability figure null on the phone until the next hourly
 * run, up to an hour. Once per SNT_VERSION on admin_init (the shape of
 * inc/uptime-heartbeat-removal.php), queue one warmer run now and drop the
 * 90d flag so both windows refill. Queued, not inlined: the warm is ~8
 * Better Stack calls and does not belong on an admin page load.
 *
 * @return bool True when a refill was queued.
 */
function sn_uptime_status_warm_on_version_change() {
	$version = defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '';
	if ( '' === $version || ! sn_uptime_status_configured() || $version === get_option( SN_UPTIME_STATUS_WARMED_VERSION_OPT, '' ) ) {
		return false;
	}
	update_option( SN_UPTIME_STATUS_WARMED_VERSION_OPT, $version, false );
	delete_transient( SN_UPTIME_STATUS_AVAIL_90D_WARMED );
	wp_schedule_single_event( time(), SN_UPTIME_STATUS_AVAIL_WARM_HOOK );
	return true;
}
add_action( 'admin_init', 'sn_uptime_status_warm_on_version_change' );

/**
 * Refill right after the update purge. The theme's update purge
 * clears the transient group, so the light tier read availability null until
 * a queued run met a cron tick, which waited for the next admin load or the
 * host's system cron. Queue the warmer due now and spawn cron, the way the
 * live poll does for an overdue refresh (inc/analytics-live.php). Core refuses
 * a second single event within 10 minutes, so purges in a row queue one run;
 * spawn_cron() keeps its own lock. A purge that keeps the transients (a styles
 * save) queues nothing.
 *
 * @param array $args The purge's parsed args (sn_after_full_cache_flush).
 * @return bool True when a refill was queued.
 */
function sn_uptime_status_warm_after_flush( $args = array() ) {
	$args    = is_array( $args ) ? $args : array();
	$flushed = ! array_key_exists( 'object_cache', $args ) || ! empty( $args['object_cache'] )
		|| ! array_key_exists( 'sn_transients', $args ) || ! empty( $args['sn_transients'] );
	if ( ! $flushed || ! sn_uptime_status_configured() ) {
		return false;
	}
	delete_transient( SN_UPTIME_STATUS_AVAIL_90D_WARMED ); // The 90d window refills too.
	$queued = true === wp_schedule_single_event( time(), SN_UPTIME_STATUS_AVAIL_WARM_HOOK );
	if ( function_exists( 'spawn_cron' ) ) {
		spawn_cron();
	}
	return $queued;
}
add_action( 'sn_after_full_cache_flush', 'sn_uptime_status_warm_after_flush', 40, 1 );
add_action( 'init', function () {
	if ( sn_uptime_status_configured() && ! wp_next_scheduled( SN_UPTIME_STATUS_AVAIL_WARM_HOOK ) ) {
		wp_schedule_event( time() + 300, 'hourly', SN_UPTIME_STATUS_AVAIL_WARM_HOOK );
	}
}, 20 );

/**
 * Ability execute callback. Two payload tiers (v8.4.0): light (statuses,
 * stat keys null — the widget/rail path) and detail=true (full monitor:
 * stats populated + the incidents log — the Analytics page path). Three
 * states either way, none of them exceptions: unconfigured (prompt state,
 * not an error), payload, unreachable (configured + error message).
 *
 * @param array|null $input {force_refresh?:bool, detail?:bool}.
 * @return array {configured,fetched_at,rows,incidents,error}
 */
function snt_ability_uptime_status( $input = null ) {
	if ( ! sn_uptime_status_configured() ) {
		return array(
			'configured' => false,
			'fetched_at' => 0,
			'rows'       => array(),
			'incidents'  => null,
			'error'      => '',
		);
	}
	$force  = is_array( $input ) && ! empty( $input['force_refresh'] );
	$detail = is_array( $input ) && ! empty( $input['detail'] );

	$payload = $detail ? sn_uptime_status_detail( $force ) : sn_uptime_status_fetch( $force );
	if ( is_wp_error( $payload ) ) {
		return array(
			'configured' => true,
			'fetched_at' => 0,
			'rows'       => array(),
			'incidents'  => null,
			'error'      => $payload->get_error_message(),
		);
	}

	$rows = $payload['rows'];
	if ( ! $detail ) {
		// Stable row shape across tiers: stat keys present, null unless cached.
		// 18.1.0: 30d availability + incidents come from the warmer's map when
		// it is warm. A PEEK, never a fetch — the light tier still makes only
		// the two status calls, and the remote twin (which shares this
		// callback) still spends no upstream quota of its own.
		$a30 = get_transient( SN_UPTIME_STATUS_AVAIL_TRANSIENT );
		$a90 = get_transient( SN_UPTIME_STATUS_AVAIL_90D_TRANSIENT ); // 18.2.0.
		foreach ( $rows as $i => $row ) {
			$key                            = $row['kind'] . ':' . $row['id'];
			$e30                            = is_array( $a30 ) && isset( $a30[ $key ] ) && is_array( $a30[ $key ] ) ? $a30[ $key ] : null;
			$e90                            = is_array( $a90 ) && isset( $a90[ $key ] ) && is_array( $a90[ $key ] ) ? $a90[ $key ] : null;
			$rows[ $i ]['availability']     = $e30 ? $e30['availability'] : null;
			$rows[ $i ]['incidents_30d']    = $e30 ? $e30['incidents'] : null;
			$rows[ $i ]['availability_90d'] = $e90 ? $e90['availability'] : null;
			$rows[ $i ] = array_merge( $rows[ $i ], sn_uptime_status_response_fields( null ) );
		}
	}

	return array(
		'configured' => true,
		'fetched_at' => (int) $payload['fetched_at'],
		'rows'       => $rows,
		'incidents'  => $detail ? $payload['incidents'] : null,
		'error'      => '',
	);
}

/**
 * Output schema of uptime-status and of its remote twin. A change here changes
 * the remote contract, which tests/remote-contract-shapes.php pins.
 *
 * @return array<string,mixed>
 */
function snt_uptime_status_output_schema() {
	return array(
		'type'       => 'object',
		'properties' => array(
			'configured' => array( 'type' => 'boolean' ),
			'fetched_at' => array( 'type' => 'integer' ),
			'rows'       => array(
				'type'  => 'array',
				'items' => array(
					'type'       => 'object',
					'properties' => array(
						'kind'          => array( 'type' => 'string', 'enum' => array( 'monitor', 'heartbeat' ) ),
						'id'            => array( 'type' => 'string' ),
						'name'          => array( 'type' => 'string' ),
						'status'        => array( 'type' => 'string' ),
						'level'         => array( 'type' => 'string', 'enum' => array( 'ok', 'warn', 'alert' ) ),
						'checked_at'    => array( 'type' => array( 'string', 'null' ) ),
						'availability'  => array( 'type' => array( 'number', 'null' ), 'description' => '30-day availability percentage; on the light tier read from the hourly-warmed cache (null when cold); null whenever the summary endpoint was unavailable.' ),
						'incidents_30d' => array( 'type' => array( 'integer', 'null' ) ),
						'availability_90d' => array( 'type' => array( 'number', 'null' ) ),
						'response_ms'   => array( 'type' => array( 'integer', 'null' ), 'description' => 'MEDIAN response time over the last 24h in ms (monitors only, detail tier; null when not read). Until 2026-10-13 this was the mean, which a few checks near the timeout inflated; same value as median_ms.' ),
						'median_ms'     => array( 'type' => array( 'integer', 'null' ), 'description' => 'Median response time over the last 24h in ms, across every region (monitors only, detail tier; null when not read).' ),
						'max_ms'        => array( 'type' => array( 'integer', 'null' ), 'description' => 'The slowest single check over the last 24h in ms (monitors only, detail tier; null when not read).' ),
						'max_region'    => array( 'type' => array( 'string', 'null' ), 'description' => 'Where the slowest check ran, in words (the US, Europe, Asia, Australia; an undocumented code as given); null when not read.' ),
						'max_at'        => array( 'type' => array( 'string', 'null' ), 'description' => 'When the slowest check ran (ISO 8601, UTC, as Better Stack reports it); null when not read.' ),
					),
				),
			),
			'incidents'  => array(
				'type'        => array( 'array', 'null' ),
				'description' => 'Recent incidents, newest first (detail tier only; null on the light tier or when the incidents endpoint was unavailable).',
				'items'       => array(
					'type'       => 'object',
					'properties' => array(
						'name'        => array( 'type' => 'string' ),
						'cause'       => array( 'type' => 'string' ),
						'started_at'  => array( 'type' => 'string' ),
						'resolved_at' => array( 'type' => array( 'string', 'null' ) ),
						'ongoing'     => array( 'type' => 'boolean' ),
						'duration_s'  => array( 'type' => array( 'integer', 'null' ) ),
					),
				),
			),
			'error'      => array( 'type' => 'string' ),
		),
	);
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/uptime-status', array(
		'label'               => 'Get Better Stack uptime status',
		'description'         => 'Returns the Better Stack monitor + heartbeat states (name, status, level) from a 90s server-side cache, plus 30d/90d availability and 30d incident counts when the warmer has the caches warm (never fetched on this path). Pass detail=true for the full monitor payload: 30d + 90d availability, incident counts, the 24h response time as a median plus the slowest single check (its ms, region and time), and the recent-incidents log (independently cached tiers: 1h/6h/15min/5min). Pass force_refresh=true to bypass the status cache. Read-only; safe to call anytime. configured=false means no API token is saved yet (not an error); null stats mean that summary tier was unavailable (statuses are still authoritative).',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_uptime_status',
		'input_schema'        => array(
			// A readonly ability (GET) receives null when the caller omits
			// ?input=; core runs that with the top-level default (see the
			// purge-all-caches comment).
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(
				'force_refresh' => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Bypass the 90s snapshot transient and hit the Uptime API fresh.',
				),
				'detail'        => array(
					'type'        => 'boolean',
					'default'     => false,
					'description' => 'Return the full monitor payload: availability windows, median and slowest response times, and the incidents log (the Analytics page tier).',
				),
			),
			'additionalProperties' => false,
		),
		'output_schema'       => snt_uptime_status_output_schema(),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
		),
	) );
} );

/**
 * The async mount shell shared by the widget and the rail panel. Its own
 * container by design — .sn-status-box is a sealed two-child flex row
 * (see the open-wide redesign), so the panel never nests inside one.
 *
 * @return string
 */
function sn_uptime_status_mount_html() {
	return '<div class="sn-uptime-status" data-sn-uptime-status>'
		. '<p class="sn-uw-loading">' . esc_html__( 'Checking Better Stack…', 'signal-and-noise-tools' ) . '</p>'
		. '</div>';
}

