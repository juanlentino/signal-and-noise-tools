<?php
/**
 * Signal & Noise Tools -- Content Health check: broken links.
 *
 * Check 3: broken internal links -- internal links in post_content that 404 or return network errors (cached HEAD requests).
 *
 * Split VERBATIM out of inc/health-checks.php in v9.81.0 (mirroring the
 * analytics-render-*.php split); every function name is unchanged. Loaded
 * by the inc/health-checks.php orchestrator, which owns the shared
 * constants and sn_health_pack_check().
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/html-hrefs.php'; // sn_html_a_hrefs(): link targets, read by core's HTML parser.

// What one scan may spend on live probes, so that every scan ends.
if ( ! defined( 'SN_HEALTH_LINK_MAX_PROBES' ) ) {
	define( 'SN_HEALTH_LINK_MAX_PROBES', 500 );
}
if ( ! defined( 'SN_HEALTH_LINK_TIME_BUDGET' ) ) {
	define( 'SN_HEALTH_LINK_TIME_BUDGET', 180 ); // seconds of cumulative probing
}

/* ─────────────────────────────────────────────────────────────────────
 * CHECK 3: broken internal links
 * Extract internal links (same-site origin OR root-relative) from
 * post_content of published posts. HEAD each (24h transient-cached), up to
 * a number of probes and of seconds. Flag 4xx + 5xx + network failures.
 * ───────────────────────────────────────────────────────────────────── */
function sn_health_check_broken_links() {
	global $wpdb;

	$findings = array();
	$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
	// Both bail-outs below returned an empty result with NO hint at all, so a
	// check that never examined a single link was indistinguishable from one
	// that examined every link and found none broken.
	if ( ! $site_host ) { return sn_health_pack_check( 'Broken internal links', $findings, '', 'site host could not be resolved' ); }

	$posts = $wpdb->get_results(
		"SELECT ID, post_title, post_content FROM {$wpdb->posts}
		 WHERE post_status = 'publish'
		   AND post_type IN ('post','page')
		   AND post_content REGEXP '<a[[:space:]][^>]*href='
		 LIMIT 500",
		ARRAY_A
	);
	if ( ! is_array( $posts ) ) { return sn_health_pack_check( 'Broken internal links', $findings, '', 'post query failed' ); }

	// Build a deduplicated URL → posts-using-it map first.
	$url_to_posts = array();
	foreach ( $posts as $p ) {
		$urls = sn_health_extract_internal_links( (string) $p['post_content'], $site_host );
		foreach ( $urls as $u ) {
			$url_to_posts[ $u ][] = array(
				'post_id'    => (int) $p['ID'],
				'post_title' => (string) $p['post_title'],
			);
		}
	}

	// Probe each unique URL. A cached answer is free and is always read.
	$probes  = 0;
	$missed  = 0;
	$started = microtime( true );
	foreach ( $url_to_posts as $url => $usages ) {
		if ( false === get_transient( sn_health_probe_cache_key( 'sn_health_link_', $url ) ) ) {
			if ( $probes >= SN_HEALTH_LINK_MAX_PROBES || ( microtime( true ) - $started ) > SN_HEALTH_LINK_TIME_BUDGET ) {
				++$missed;
				continue;
			}
			++$probes;
		}
		$status = sn_health_link_status( $url );
		if ( ! empty( $status['skipped'] ) || $status['ok'] ) {
			continue; // healthy, or a live page behind a bot challenge (not broken)
		}
		$findings[] = array(
			'subject_type'  => 'internal_link',
			'subject_url'   => $url,
			'subject_label' => $url,
			'subject_id'    => 0,
			'edit_url'      => $usages[0]['edit_url'] ?? admin_url( 'post.php?post=' . $usages[0]['post_id'] . '&action=edit' ),
			'note'          => sprintf( 'HTTP %d on probe: used in %d post(s). First use: %s', $status['code'], count( $usages ), $usages[0]['post_title'] ),
		);
	}

	$partial = $missed > 0
		/* translators: 1: number of links not reached, 2: number of links. */
		? sprintf( __( '%1$d of %2$d links not reached in this scan', 'signal-and-noise-tools' ), $missed, count( $url_to_posts ) )
		: null;
	return sn_health_pack_check( 'Broken internal links', $findings, 'Update or remove each link in the editor. Probe results cache for 24h.', $partial );
}

/**
 * Pull <a href="..."> URLs out of $content that point at $site_host
 * or are root-relative. Anchors, mailto:, tel:, javascript: are
 * stripped. Returns a deduped array.
 *
 * The hrefs come from core's HTML parser (sn_html_a_hrefs), already decoded
 * as a browser decodes them. #1188 was this function probing `?a=1&amp;lang=en`
 * verbatim, so the server saw a literal `amp;lang` parameter and a page that
 * needed `lang` answered 404.
 */
function sn_health_extract_internal_links( $content, $site_host ) {
	$out = array();
	foreach ( sn_html_a_hrefs( $content ) as $href ) {
		$href = trim( $href );
		if ( '' === $href || '#' === $href[0] ) { continue; }
		if ( preg_match( '#^(mailto:|tel:|javascript:|data:)#i', $href ) ) { continue; }

		if ( '/' === $href[0] && ( ! isset( $href[1] ) || '/' !== $href[1] ) ) {
			// Root-relative — internal by definition.
			$out[ home_url( $href ) ] = true;
			continue;
		}
		$h = wp_parse_url( $href, PHP_URL_HOST );
		if ( $h && strtolower( $h ) === strtolower( $site_host ) ) {
			$out[ $href ] = true;
		}
	}
	return array_keys( $out );
}

/**
 * 24h-cached HEAD probe. Returns { ok: bool, code: int, skipped?: bool, reason?: string }.
 * A network error (no answer) is skipped with reason no_answer and never cached. A bot-challenge
 * interstitial (a 403/503 carrying `cf-mitigated: challenge`, e.g. a same-host
 * path behind Cloudflare) is a LIVE page gating bots, not a broken link, so it is
 * marked skipped — the same treatment the external link-rot probe gives a
 * challenged citation (see sn_health_is_bot_challenge() in health-probe-classify.php).
 */
function sn_health_link_status( $url ) {
	// v10.48.1: enforce the same-host invariant HERE, not only in the extractor.
	// CMA audit 2026-08-05 INFO-3 flagged that the external-link prober runs its
	// candidates through sn_ssrf_host_blocked() while this one trusted its caller.
	// Deliberately NOT that guard: it blocks private/CGNAT ranges, and this prober's
	// only legitimate target is the site's own host — on a LAN or internal-staging
	// install home_url() resolves into exactly those ranges, so importing it would
	// make the check inert precisely where it is most often run by hand. Keying on
	// the site HOST is strictly stronger for this call site (one host admitted,
	// versus every public one) and is resolution-independent. Not cached: the
	// comparison is free, and a skip must never be able to mask a later fix.
	$probe_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$site_host  = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	if ( '' === $probe_host || '' === $site_host || $probe_host !== $site_host ) {
		return array( 'ok' => true, 'code' => 0, 'skipped' => true, 'reason' => 'off_host' );
	}

	$cache_key = sn_health_probe_cache_key( 'sn_health_link_', $url );
	$cached    = get_transient( $cache_key );
	if ( is_array( $cached ) ) {
		return $cached;
	}

	$resp = wp_remote_head( $url, array(
		'timeout'     => SN_HEALTH_LINK_TIMEOUT,
		// v4.14.2: do not follow redirects. The host filter validates only the
		// FIRST hop, so a same-host open redirect to 169.254.169.254 was followed
		// to the cloud-metadata service (LOW SSRF). 0 = the link's own status is
		// terminal — matches the v4.14.1 outbound-hardening peers.
		'redirection' => 0,
		'sslverify'   => true,
		'headers'     => array( 'User-Agent' => 'SignalNoiseTools/' . ( defined( 'SNT_VERSION' ) ? SNT_VERSION : '?' ) . ' health-check' ),
	) );

	if ( is_wp_error( $resp ) ) {
		// No answer (timeout, refused) says nothing about the link: the probe
		// failed, not the page. Unverifiable, and not cached, so the next scan
		// asks again instead of repeating one bad request for 24 hours.
		return array( 'ok' => true, 'code' => 0, 'skipped' => true, 'reason' => 'no_answer' );
	} else {
		$final  = $resp;
		$code   = (int) wp_remote_retrieve_response_code( $resp );
		// Some sites reject HEAD with 405; retry with GET in that case.
		if ( 405 === $code || 501 === $code ) {
			// The status and the headers are all that is read, so a small body will do.
			$resp2 = wp_remote_get( $url, array( 'timeout' => SN_HEALTH_LINK_TIMEOUT, 'redirection' => 0, 'limit_response_size' => 1024 ) );
			if ( is_wp_error( $resp2 ) ) {
				return array( 'ok' => true, 'code' => 0, 'skipped' => true, 'reason' => 'no_answer' );
			} else {
				$final = $resp2;
				$code  = (int) wp_remote_retrieve_response_code( $resp2 );
			}
		}
		$headers = $final ? wp_remote_retrieve_headers( $final ) : array();
		if ( sn_health_is_bot_challenge( $code, $headers ) ) {
			// A live page behind a Cloudflare bot challenge — gating automated
			// clients, not a dead link. Mark unverifiable (skipped) instead of
			// flagging it; mirrors the external link-rot probe.
			$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'bot_challenge' );
		} elseif ( sn_health_is_edge_gated( $code, $headers ) ) {
			// A live internal page the Cloudflare edge is blocking/rate-limiting this
			// probe (403/429 + cf-ray, no cf-mitigated). juanlentino.com is fully
			// CF-fronted, so a bare-403 probe would false-flag live pages as broken.
			// Unverifiable, not broken; mirrors the external link-rot probe.
			$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'edge_gated' );
		} elseif ( sn_health_is_nonstandard_status( $code ) ) {
			// A non-standard status (outside HTTP 100–599) — an anti-bot refusal like
			// LinkedIn's HTTP 999, not a real status and never "gone". Same shared
			// classifier the external link-rot probe uses; kept here so the two probes
			// agree. Unlikely on a same-host internal probe, but folded in for parity.
			$result = array( 'ok' => true, 'code' => $code, 'skipped' => true, 'reason' => 'nonstandard_status' );
		} else {
			$result = array( 'ok' => ( $code >= 200 && $code < 400 ), 'code' => $code );
		}
	}

	set_transient( $cache_key, $result, SN_HEALTH_LINK_CACHE_TTL );
	return $result;
}
