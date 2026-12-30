<?php
/**
 * Signal & Noise Tools — external link-rot health check (D1).
 *
 * A 7th check for the Content Health scan (inc/health-checks.php). The internal
 * broken-links check (sn_health_check_broken_links) deliberately DROPS off-host
 * links — so cited external sources rot unwatched. This check extracts the
 * off-host links and HEAD-probes them, flagging 4xx/5xx/network failures. A
 * bot-challenge interstitial (a 403/429/503 carrying a vendor `*-mitigated:
 * challenge` header — Cloudflare-gated academic hosts like SSRN, or a Vercel
 * Security Checkpoint in front of a news site) is treated as unverifiable rather
 * than rot — the page is live, the edge is gating automated clients. See
 * sn_health_is_bot_challenge().
 *
 * SSRF HARDENING. Unlike the internal probe (which trusts same-host links and
 * skips validation), every off-host URL is validated BEFORE the request:
 *   - wp_http_validate_url(): blocks loopback + RFC-1918 + bad schemes, and
 *     (core 7.1.4) link-local 169.254/16 and CGNAT, for one resolved address;
 *   - sn_ssrf_host_blocked() (inc/ssrf-guard.php): resolves the host first and
 *     checks every A record, so it catches link-local / cloud-metadata
 *     (169.254/16) INCLUDING its encoded-IP forms, plus CGNAT +
 *     IPv6, failing closed on unresolvable. This is the shared guard webhooks
 *     uses too (extracted from this module in v6.13.1);
 *   - wp_safe_remote_* + redirection=0 — the host filter only validates the
 *     first hop, so following a redirect could reach a blocked host.
 * Probes are bounded (SN_HEALTH_EXTLINK_MAX_PROBES network calls per run) and
 * cached per-URL under a SEPARATE key prefix so an unguarded internal probe and
 * a guarded external probe can never collide on the same URL.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/html-hrefs.php'; // sn_html_a_hrefs(): link targets, read by core's HTML parser.

// Cap on NETWORK probes per scan (cached URLs are free), AND a cumulative
// wall-clock budget — external hosts are slow + rate-sensitive, and a blocking
// DNS lookup + a 5s HEAD + a 5s GET fallback can stack. Both bounds protect the
// synchronous Content-Health scan from exceeding max_execution_time.
if ( ! defined( 'SN_HEALTH_EXTLINK_MAX_PROBES' ) ) {
	define( 'SN_HEALTH_EXTLINK_MAX_PROBES', 15 );
}
if ( ! defined( 'SN_HEALTH_EXTLINK_TIME_BUDGET' ) ) {
	define( 'SN_HEALTH_EXTLINK_TIME_BUDGET', 20 ); // seconds of cumulative probing
}
// How long one link's answer stands. Longer than the internal check's day: at 15
// new links a daily scan, a list longer than that is walked over several scans,
// and an answer that ran out sooner would send every scan back to the start.
// ponytail: 14 days covers 210 links; a longer list needs a longer life here.
if ( ! defined( 'SN_HEALTH_EXTLINK_CACHE_TTL' ) ) {
	define( 'SN_HEALTH_EXTLINK_CACHE_TTL', 14 * 86400 ); // days in seconds.
}

// The SSRF host-guard (resolve-then-range-check, blocking link-local +
// loopback + RFC-1918 + reserved + CGNAT + IPv6 + encoded-IP bypasses, failing
// closed on unresolvable) lives in inc/ssrf-guard.php as sn_ssrf_host_blocked()
// since v6.13.1 — extracted from this D1 implementation so webhooks + link-rot +
// any future outbound module share ONE audited guard. This module just calls it.

/**
 * Pull <a href> URLs that point OFF this host (the inverse of
 * sn_health_extract_internal_links). Keeps absolute http(s) links whose host
 * differs from $site_host; drops same-host, root-relative, mailto/tel/js/data,
 * and anchors. Returns a deduped array.
 *
 * @param string $content   Post content HTML.
 * @param string $site_host This site's host.
 * @return string[]
 */
function sn_health_extract_external_links( $content, $site_host ) {
	$out = array();
	// Core's parser hands each href back decoded ("&amp;" is "&"), which is
	// what #1188 needed: the probe must ask for the URL a browser would.
	foreach ( sn_html_a_hrefs( $content ) as $href ) {
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] || '/' === $href[0] ) {
			continue; // empty, anchor, or root-relative (internal by definition)
		}
		if ( preg_match( '#^(mailto:|tel:|javascript:|data:)#i', $href ) ) {
			continue;
		}
		$scheme = strtolower( (string) wp_parse_url( $href, PHP_URL_SCHEME ) );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			continue; // only http(s) links are probeable
		}
		$h = wp_parse_url( $href, PHP_URL_HOST );
		if ( $h && strtolower( $h ) !== strtolower( $site_host ) ) {
			$out[ $href ] = true; // off-host
		}
	}
	return array_keys( $out );
}

// The bot-challenge classifier (sn_health_is_bot_challenge) lives in the shared
// inc/health-probe-classify.php so the internal broken-links probe and this
// external link-rot probe agree on what a Cloudflare challenge looks like.

/**
 * SSRF-guarded, cached HEAD probe of an EXTERNAL URL.
 *
 * @param string $url
 * @return array{ok:bool,code:int,skipped?:bool,reason?:string,cached?:bool,probed?:bool}
 */
function sn_health_external_link_status( $url ) {
	// Full SSRF guard (see file docblock). URLs that fail it are unverifiable,
	// not "rotted" — return skipped so the check ignores them. Not cached
	// (cheap to recompute, and we never want a skip to mask a later fix).
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( '' === (string) $url
		|| ! wp_http_validate_url( $url )
		|| ! in_array( strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true )
		|| sn_ssrf_host_blocked( $host )
	) {
		return array( 'ok' => true, 'code' => 0, 'skipped' => true, 'cached' => false );
	}

	$cache_key = sn_health_probe_cache_key( 'sn_extlink_', $url );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		$cached['cached'] = true;
		return $cached;
	}

	$args = array(
		'timeout'     => SN_HEALTH_LINK_TIMEOUT,
		'redirection' => 0, // first-hop only — a redirect could reach a blocked host.
		'sslverify'   => true,
		'headers'     => array( 'User-Agent' => 'SignalNoiseTools/' . ( defined( 'SNT_VERSION' ) ? SNT_VERSION : '?' ) . ' link-rot-check' ),
	);

	$resp     = wp_safe_remote_head( $url, $args );
	$head_err = is_wp_error( $resp );
	$final    = $head_err ? null : $resp;
	$code     = $head_err ? 0 : (int) wp_remote_retrieve_response_code( $resp );
	$err_msg  = $head_err ? (string) $resp->get_error_message() : '';

	// Retry with GET (still no redirects) when HEAD is unusable: a 405/501 (HEAD not
	// allowed) OR a network error. The network-error retry is the fix for the
	// caselaw.nationalarchives false positive — a single TRANSIENT blip on HEAD (a
	// momentary timeout / DNS / connection reset) would otherwise be recorded as rot
	// for a live citation. A second attempt via GET absorbs the blip; a genuinely
	// dead host still fails both and is flagged.
	if ( $head_err || 405 === $code || 501 === $code ) {
		// The status and the headers are all that is read, so a small body will do.
		$resp2 = wp_safe_remote_get( $url, $args + array( 'limit_response_size' => 1024 ) );
		if ( is_wp_error( $resp2 ) ) {
			$final   = null;
			$code    = 0;
			$err_msg = (string) $resp2->get_error_message();
		} else {
			$final   = $resp2;
			$code    = (int) wp_remote_retrieve_response_code( $resp2 );
			$err_msg = '';
		}
	}

	$headers = $final ? wp_remote_retrieve_headers( $final ) : array();
	if ( sn_health_is_bot_challenge( $code, $headers ) ) {
		// A live page behind a Cloudflare (or equivalent) bot challenge: the
		// resource exists, the edge is gating automated clients. Treat as
		// unverifiable (like an SSRF skip) rather than rotted — flagging it
		// would be a false positive, since a human in a browser reaches it.
		$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'bot_challenge' );
	} elseif ( sn_health_is_edge_gated( $code, $headers ) ) {
		// A live page the Cloudflare edge is BLOCKING or rate-limiting for this
		// automated client (403/429 with a cf-ray but no cf-mitigated challenge
		// — a WAF / Super-Bot-Fight-Mode "block", a separate enforcement from a
		// challenge). The resource exists; a human in a browser reaches it.
		// Unverifiable, not rot — same treatment as a challenge. A plain non-CF
		// 403 still rots (the prior guard against blanket-ignoring every 403).
		$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'edge_gated' );
	} elseif ( sn_health_is_nonstandard_status( $code ) ) {
		// A NON-STANDARD status (outside HTTP 100–599) — e.g. LinkedIn's HTTP
		// `999 Request denied` anti-bot refusal. The resource is LIVE for a
		// human; the server just rejects the non-browser probe. Not a real HTTP
		// status, so it can't mean "gone" (that is 404/410). Unverifiable, not
		// rot — same skip treatment as a CF challenge/block, but host-agnostic
		// (LinkedIn is not behind Cloudflare, so the edge classifiers miss it).
		$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'nonstandard_status' );
	} else {
		// A real HTTP status, or a network error (code 0). 2xx/3xx = ok. A code-0
		// carries the WP_Error reason so the finding note self-diagnoses
		// ("Unreachable (cURL error 28: …)") instead of an opaque "HTTP 0".
		$result = array( 'ok' => ( $code >= 200 && $code < 400 ), 'code' => $code );
		if ( 0 === $code && '' !== $err_msg ) {
			$result['error'] = $err_msg;
		}
	}

	// Cache DETERMINISTIC outcomes (a real HTTP status, or a skip) so they cost one
	// probe per TTL, not one per scan. A network error (code 0) is NEVER cached: it
	// is non-deterministic (a transient timeout / DNS / connection blip), so freezing
	// it would keep a live citation flagged for the whole TTL AND make "Re-run
	// scan" return the stale failure instead of re-verifying. Leaving it uncached lets
	// the next scan re-probe it; the GET retry above already absorbs most blips.
	// 'probed'/'cached' are per-call and set AFTER the write so they never persist —
	// a later cache hit must not look like a probe.
	if ( 0 !== (int) $result['code'] ) {
		set_transient( $cache_key, $result, SN_HEALTH_EXTLINK_CACHE_TTL );
	}
	$result['cached'] = false;
	$result['probed'] = true; // this call performed a live network request
	return $result;
}

/**
 * CHECK 7: rotted external (cited) links. Mirrors sn_health_check_broken_links
 * but for off-host URLs, with the SSRF guard + a per-run network-probe cap.
 *
 * @return array pack_check envelope.
 */
function sn_health_check_external_links() {
	global $wpdb;

	$label     = 'External link rot';
	$fix_hint  = 'Update or remove each rotted citation in the editor. Each scan asks up to 15 links it has no answer for, and an answer stands for 14 days, so a link that came back can stay listed until then; unverifiable (private/link-local), bot-challenged (e.g. a Cloudflare or Vercel checkpoint answering an automated probe with 403/429/503), or anti-bot-refused (e.g. LinkedIn returns HTTP 999) URLs are skipped, not flagged. An "Unreachable" result is a network error (timeout / DNS / connection): the probe retries once with GET and never caches the failure, so a transient blip clears on the next scan; only a persistently unreachable link is genuinely rotted.';
	$findings  = array();
	$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $site_host ) {
		return sn_health_pack_check( $label, $findings, $fix_hint, 'site host could not be resolved' );
	}

	$posts = $wpdb->get_results(
		"SELECT ID, post_title, post_content FROM {$wpdb->posts}
		 WHERE post_status = 'publish'
		   AND post_type IN ('post','page')
		   AND post_content REGEXP '<a[[:space:]][^>]*href='
		 LIMIT 500",
		ARRAY_A
	);
	if ( ! is_array( $posts ) || '' !== (string) ( $wpdb->last_error ?? '' ) ) {
		return sn_health_pack_check( $label, $findings, $fix_hint, 'post query failed' );
	}

	// Dedupe external URL → posts-using-it.
	$url_to_posts = array();
	foreach ( $posts as $p ) {
		foreach ( sn_health_extract_external_links( (string) $p['post_content'], $site_host ) as $u ) {
			$url_to_posts[ $u ][] = array(
				'post_id'    => (int) $p['ID'],
				'post_title' => (string) $p['post_title'],
			);
		}
	}

	$network_probes = 0;
	$missed         = 0;
	$started        = microtime( true );
	// In a new order each scan: a link that never answers is asked again every
	// time, and in a fixed order a few of those would take every scan's allowance.
	$urls = array_keys( $url_to_posts );
	shuffle( $urls );
	foreach ( $urls as $url ) {
		$usages = $url_to_posts[ $url ];
		// Bound the synchronous scan: skip NEW network probes once either the
		// per-run cap OR the cumulative wall-clock budget is hit. Already-cached
		// URLs stay free and remain reportable regardless.
		if ( false === get_transient( sn_health_probe_cache_key( 'sn_extlink_', $url ) )
			&& ( $network_probes >= SN_HEALTH_EXTLINK_MAX_PROBES
				|| ( microtime( true ) - $started ) > SN_HEALTH_EXTLINK_TIME_BUDGET )
		) {
			++$missed;
			continue;
		}
		$status = sn_health_external_link_status( $url );
		if ( ! empty( $status['probed'] ) ) {
			$network_probes++; // a live HEAD/GET ran (incl. a bot-challenge discovery)
		}
		if ( ! empty( $status['skipped'] ) || $status['ok'] ) {
			continue;
		}
		// A code-0 is a network error, not an HTTP status — render it as a
		// self-describing "Unreachable (<reason>)" so the user can tell "the host
		// refused/timed out on our probe" from a definitive 4xx/5xx.
		$probe = ( 0 === (int) $status['code'] )
			? 'Unreachable on probe' . ( ! empty( $status['error'] ) ? ' (' . $status['error'] . ')' : '' )
			: sprintf( 'HTTP %d on probe', (int) $status['code'] );
		$findings[ $url ] = array(
			'subject_type'  => 'external_link',
			'subject_url'   => $url,
			'subject_label' => $url,
			'subject_id'    => 0,
			'edit_url'      => admin_url( 'post.php?post=' . $usages[0]['post_id'] . '&action=edit' ),
			'note'          => sprintf( '%s: cited in %d post(s). First use: %s', $probe, count( $usages ), $usages[0]['post_title'] ),
		);
	}
	ksort( $findings ); // by address, so the list does not move between scans.

	$partial = $missed > 0
		/* translators: 1: number of links not reached, 2: number of links. */
		? sprintf( __( '%1$d of %2$d links not reached in this scan', 'signal-and-noise-tools' ), $missed, count( $url_to_posts ) )
		: null;
	return sn_health_pack_check( $label, array_values( $findings ), $fix_hint, $partial );
}
