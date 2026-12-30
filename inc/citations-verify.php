<?php
/**
 * Signal & Noise — the verified citation graph: the adjudicator.
 *
 * Fetches a claimed source and applies the ladder in citations-core.php. This is
 * the only module here that touches the network, and every request goes through
 * the shared SSRF host guard.
 *
 * REDIRECTS ARE FOLLOWED BY HAND. Core's wp_http_validate_url() does block
 * 169.254.0.0/16 (wp-includes/http.php, 7.1.4), so that range is not the reason.
 * The loop stays because core's redirect check validates one gethostbyname()
 * address, exempts the home host and can be switched off by the
 * http_request_host_is_external filter, while sn_ssrf_host_blocked() checks
 * every A record on each hop, and each hop is a separate request the
 * http_api_curl pin can bind. So the transport is pinned to `redirection => 0`
 * and each hop is re-validated through the guard before it is followed. A
 * source that redirects more than SN_CIT_MAX_HOPS times is left `unverified`:
 * unread, not disproved. So is one that redirects to another site: a page is
 * credited to the site it is on, and the claim names the site that sent it.
 *
 * @package SignalNoiseTools
 * @since 11.27.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_CIT_MAX_HOPS     = 3;
const SN_CIT_CRON_HOOK    = 'sn_citations_verify_batch';
const SN_CIT_MAX_BYTES    = 512000; // a citing page is prose; half a megabyte is generous.
const SN_CIT_PAGE_SECONDS = 8;  // for one request, and for all the requests of a claim the owner has not approved.
const SN_CIT_RUN_SECONDS  = 90; // for this long a run starts claims.
const SN_CIT_RUN_CLAIMS   = 100; // the most claims one run checks: well above what a sender may send in an hour (SN_CIT_RATE_IP_MAX).

/**
 * Rename the Content-Encoding header of a raw response, so core does not decode the
 * page: it is taken as cURL hands it over, at most SN_CIT_MAX_BYTES of it. Only the
 * header block is changed. Pure.
 *
 * @param string $response Headers and body, by reference.
 * @return void
 */
function sn_cit_mark_decoded( &$response ) {
	$parts    = explode( "\r\n\r\n", (string) $response, 2 );
	$parts[0] = preg_replace( '/^content-encoding:/mi', 'X-Decoded-Encoding:', $parts[0] );
	$response = implode( "\r\n\r\n", $parts );
}

/**
 * Fetch a URL with the guard applied on every hop, within the site it names.
 *
 * @param string $url
 * @param float  $until The time, as microtime() gives it, after which nothing more is asked for.
 * @return array{ok:bool,status:int,body:string,final_url:string} The status is the one the last address gave, 0 when it gave none.
 */
function sn_cit_fetch( $url, $until = INF ) {
	$out = array(
		'ok'        => false,
		'status'    => 0,
		'body'      => '',
		'final_url' => '',
	);
	$next = sn_cit_normalize_url( $url );
	$site = wp_parse_url( $next, PHP_URL_HOST );

	for ( $hop = 0; $hop <= SN_CIT_MAX_HOPS; $hop++ ) {
		if ( '' === $next || microtime( true ) >= $until ) {
			return $out;
		}
		$host = wp_parse_url( $next, PHP_URL_HOST );
		if ( ! $host || sn_ssrf_host_blocked( $host ) ) {
			return $out; // fails closed: unresolvable or internal is not fetched.
		}
		$out['status'] = 0;
		add_action( 'requests-requests.before_parse', 'sn_cit_mark_decoded' );
		$res = wp_safe_remote_get(
			$next,
			array(
				'timeout'     => max( 1, min( SN_CIT_PAGE_SECONDS, $until - microtime( true ) ) ),
				'redirection' => 0,
				'limit_response_size' => SN_CIT_MAX_BYTES,
				'user-agent'  => 'signal-and-noise-citation-verifier (+' . home_url( '/' ) . ')',
			)
		);
		remove_action( 'requests-requests.before_parse', 'sn_cit_mark_decoded' );
		if ( is_wp_error( $res ) ) {
			return $out;
		}
		$code          = (int) wp_remote_retrieve_response_code( $res );
		$out['status'] = $code;

		if ( $code >= 300 && $code < 400 ) {
			$loc = wp_remote_retrieve_header( $res, 'location' );
			if ( '' === (string) $loc ) {
				return $out;
			}
			// Re-normalize, which also rejects a relative or non-http(s) Location.
			$next = sn_cit_normalize_url( $loc );
			if ( ! sn_host_same_site( $site, wp_parse_url( $next, PHP_URL_HOST ) ) ) {
				return $out; // another site: its page is not this one's.
			}
			continue;
		}
		if ( 200 !== $code ) {
			return $out; // a 404/500 is a failed read, not a removed link.
		}
		$out['ok']        = true;
		$out['body']      = (string) wp_remote_retrieve_body( $res );
		$out['final_url'] = $next;
		return $out;
	}
	return $out; // too many hops: unread.
}

/**
 * Best-effort <title>: the text of the first TITLE element core's HTML parser
 * finds, decoded, whitespace collapsed. A title is text, so markup written
 * inside one is kept as the characters it is; every surface that prints the
 * stored title escapes it. Pure.
 *
 * @param string $html
 * @return string
 */
function sn_cit_extract_title( $html ) {
	$tags = new WP_HTML_Tag_Processor( (string) $html );
	if ( ! $tags->next_tag( 'TITLE' ) ) {
		return '';
	}
	return trim( (string) preg_replace( '#\s+#u', ' ', $tags->get_modifiable_text() ) );
}

/**
 * Does the source ORIGIN publish a discoverable identity? The page's own markup
 * is checked first (free — it is already fetched); only then does this spend a
 * request on the origin's did.json. Deliberately the same mechanisms this site
 * publishes: the probe applies the standard the site itself meets.
 *
 * @param string $origin
 * @param string $html
 * @param float  $until See sn_cit_fetch().
 * @return bool|null Null when the origin gave no answer about it: none at all, one that says
 *                   it cannot answer now (429 or 5xx), or no time was left for it.
 */
function sn_cit_probe_identity( $origin, $html, $until = INF ) {
	if ( sn_cit_html_has_identity( $html ) ) {
		return true;
	}
	if ( '' === $origin ) {
		return false;
	}
	$did = sn_cit_fetch( $origin . '/.well-known/did.json', $until );
	if ( $did['ok'] && false !== stripos( $did['body'], 'did:web:' ) ) {
		return true;
	}
	$answered = $did['status'] && 429 !== $did['status'] && $did['status'] < 500;
	return $answered && microtime( true ) < $until ? false : null;
}

/**
 * Adjudicate one row and persist the verdict. A page that has not answered when the
 * claim's time is over was not read, and the verdict says so. A claim that has left
 * the inbox since the run began is not checked.
 *
 * @param object $row
 * @param float  $until See sn_cit_fetch().
 * @return string The tier written; '' when it has left.
 */
function sn_cit_verify_row( $row, $until = INF ) {
	$id     = isset( $row->id ) ? (int) $row->id : 0;
	$source = isset( $row->source_url ) ? (string) $row->source_url : '';
	$target = isset( $row->target_url ) ? (string) $row->target_url : '';
	if ( ! sn_cit_mark_checked( $id ) ) {
		return '';
	}
	$fetch        = sn_cit_fetch( $source, $until );
	$link_present = $fetch['ok'] && sn_cit_html_links_to( $fetch['body'], $target );
	// Only worth probing identity when the citation itself still stands; an
	// `asserted` row's identity does not change what the site may claim. An origin
	// that did not answer leaves the identity as it was known.
	$identity_found = $link_present ? sn_cit_probe_identity( sn_cit_origin( $source ), $fetch['body'], $until ) : false;
	$identity_found = $identity_found ?? ( isset( $row->tier ) && 'verified' === $row->tier );

	$tier  = sn_cit_tier( $fetch['ok'], $link_present, $identity_found );
	$title = sn_cit_extract_title( $fetch['body'] );
	// A page that gave no title, or did not answer, keeps the stored one.
	sn_cit_update_verdict( $id, $tier, (int) $fetch['status'], '' !== $title ? $title : null );
	return $tier;
}

/**
 * Cron batch. Bounded so a burst of claims cannot turn one cron tick into a
 * crawl of the open web. Anyone may name a source, so sources are read only over
 * a connection the guard can pin; without one the claims wait, unchecked. The old
 * claims that never verified leave first, so that does not wait for the checks.
 *
 * A run starts claims while there is time for a whole request: the claims it does not
 * reach stay due, and the next one checks them. The time of a claim does not depend on
 * how many are due, so neither does its verdict. One that the owner approved is on a
 * public page: it has a whole request for its page and for each redirect. The last
 * claim of a run may end after the run's time.
 *
 * @param int $limit   The most claims to check.
 * @param int $seconds How long to start claims.
 * @return int Rows checked.
 */
function sn_cit_verify_batch( $limit = SN_CIT_RUN_CLAIMS, $seconds = SN_CIT_RUN_SECONDS ) {
	$end = microtime( true ) + $seconds;
	delete_expired_transients( true ); // the inbox's counts (inc/citations-rate.php), also beside a persistent object cache.
	if ( ! sn_ssrf_pinning_available() ) {
		return 0;
	}
	sn_cit_remove_old();
	$rows = sn_cit_due_for_check( (int) $limit );
	$done = 0;
	foreach ( $rows as $row ) {
		$now = microtime( true );
		if ( $end - $now < SN_CIT_PAGE_SECONDS ) {
			break;
		}
		$requests = empty( $row->approved ) ? 1 : 1 + SN_CIT_MAX_HOPS;
		if ( '' !== sn_cit_verify_row( $row, $now + $requests * SN_CIT_PAGE_SECONDS ) ) {
			++$done;
		}
	}
	return $done;
}

function sn_cit_schedule_cron() {
	if ( ! wp_next_scheduled( SN_CIT_CRON_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', SN_CIT_CRON_HOOK );
	}
}

if ( ! defined( 'SN_CIT_TEST' ) || ! SN_CIT_TEST ) {
	add_action( 'init', 'sn_cit_maybe_install' );
	add_action( 'init', 'sn_cit_schedule_cron' );
	add_action( SN_CIT_CRON_HOOK, 'sn_cit_verify_batch' );
}
