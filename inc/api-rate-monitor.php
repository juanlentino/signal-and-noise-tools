<?php
/**
 * Signal & Noise Tools — Outgoing API rate-limit monitor.
 *
 * Listens to WP's `http_response` filter on every wp_remote_* call,
 * reads the rate-limit headers of api.github.com, and stores the latest
 * snapshot in a site transient.
 *
 * Why http_response and not a counter we maintain ourselves: the server's
 * rate-limit headers are the source of truth. Our counter would drift if
 * any caller bypassed our wrapper (e.g. another plugin hitting the same
 * endpoint, or WP core itself for translation API calls). Reading the
 * server's response means we always have the authoritative number.
 *
 * Verified against WP source: `apply_filters('http_response', $response,
 * $parsed_args, $url)` in wp-includes/class-wp-http.php fires after the
 * request completes successfully. $response is guaranteed array (never
 * WP_Error). accept_args = 3.
 *
 * Email warning: throttled to once-per-day per host, only when remaining
 * drops below SNT_RATE_WARN_THRESHOLD (10%). Uses get_option('admin_email').
 *
 * Added in v1.13.0 (2026-05-16).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/mail-send.php'; // the one sender: HTML with a plain-text alternative.

const SNT_RATE_CACHE_KEY_PREFIX = 'sn_rate_limit_';
const SNT_RATE_CACHE_TTL        = 5 * MINUTE_IN_SECONDS;
const SNT_RATE_WARN_THRESHOLD   = 0.10; // 10% remaining triggers email.
const SNT_RATE_WARN_LOCK_PREFIX = 'sn_rate_warned_';
const SNT_RATE_WARN_LOCK_TTL    = DAY_IN_SECONDS;

/**
 * http_response filter: record GitHub's rate-limit snapshot. Cloudflare sends
 * no such headers (inc/cloudflare-monitor.php). Always returns $response unchanged.
 */
add_filter( 'http_response', function( $response, $parsed_args, $url ) {
	$host = 'api.github.com';
	if ( wp_parse_url( $url, PHP_URL_HOST ) !== $host ) {
		return $response;
	}

	$remaining = wp_remote_retrieve_header( $response, 'x-ratelimit-remaining' );
	$limit     = wp_remote_retrieve_header( $response, 'x-ratelimit-limit' );
	$reset     = wp_remote_retrieve_header( $response, 'x-ratelimit-reset' ); // Unix epoch.

	// Servers that don't return rate-limit headers (or returned 5xx
	// without them) skip recording — we keep whatever the last good
	// snapshot was.
	if ( $remaining === '' || $limit === '' ) {
		return $response;
	}

	$snapshot = array(
		'remaining'  => (int) $remaining,
		'limit'      => (int) $limit,
		'reset_at'   => $reset !== '' ? (int) $reset : 0,
		'fetched_at' => time(),
		'label'      => 'GitHub API',
	);

	set_site_transient( SNT_RATE_CACHE_KEY_PREFIX . sanitize_key( $host ), $snapshot, SNT_RATE_CACHE_TTL );

	snt_rate_limit_maybe_warn( $host, $snapshot );

	return $response;
}, 10, 3 );

/**
 * Public helper. Returns the latest snapshot for a tracked host or null.
 *
 * @param string $host  e.g. 'api.github.com'
 * @return array|null   ['remaining', 'limit', 'reset_at', 'fetched_at', 'label']
 */
function snt_rate_limit_status( $host ) {
	$snap = get_site_transient( SNT_RATE_CACHE_KEY_PREFIX . sanitize_key( $host ) );
	return is_array( $snap ) ? $snap : null;
}

/**
 * The rows of the API limits panel with their latest snapshots (null when
 * there is none; Cloudflare never has one). Used by the deploy widget.
 */
function snt_rate_limit_all_statuses() {
	$out = array();
	foreach ( array( 'api.github.com' => 'GitHub API', 'api.cloudflare.com' => 'Cloudflare API' ) as $host => $label ) {
		$out[ $host ] = array(
			'label'    => $label,
			'snapshot' => snt_rate_limit_status( $host ),
		);
	}
	return $out;
}

/**
 * Compute a state bucket for UI coloring.
 *   ok    = >= 25% remaining
 *   warn  = 10-25% remaining
 *   crit  = < 10% remaining (also triggers email)
 *   unknown = no snapshot yet, or limit was zero/missing
 */
function snt_rate_limit_state( $snapshot ) {
	if ( ! is_array( $snapshot ) || empty( $snapshot['limit'] ) ) {
		return 'unknown';
	}
	$pct = $snapshot['remaining'] / $snapshot['limit'];
	if ( $pct < SNT_RATE_WARN_THRESHOLD ) {
		return 'crit';
	}
	if ( $pct < 0.25 ) {
		return 'warn';
	}
	return 'ok';
}

/**
 * Send a throttled wp_mail() warning when a tracked host crosses
 * below the SNT_RATE_WARN_THRESHOLD. Throttle: once per day per host
 * (transient lock), or an hour when the warning did not leave.
 *
 * Doesn't fire on 'unknown' state (no snapshot or zero limit) — we
 * only warn on hard data.
 */
function snt_rate_limit_maybe_warn( $host, $snapshot ) {
	if ( 'crit' !== snt_rate_limit_state( $snapshot ) ) {
		return;
	}

	$lock_key = SNT_RATE_WARN_LOCK_PREFIX . sanitize_key( $host );
	if ( get_site_transient( $lock_key ) ) {
		return; // Already warned today.
	}
	set_site_transient( $lock_key, 1, 60 * MINUTE_IN_SECONDS ); // until the send below answers.

	$admin_email = (string) get_option( 'admin_email' );
	if ( ! $admin_email || ! is_email( $admin_email ) ) {
		return;
	}

	$pct          = (int) round( ( $snapshot['remaining'] / max( 1, $snapshot['limit'] ) ) * 100 );
	$reset_human  = $snapshot['reset_at'] ? human_time_diff( time(), $snapshot['reset_at'] ) : 'unknown';
	$site_name    = (string) wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

	$subject = sprintf( '[%s] %s rate limit low: %d%% remaining', $site_name, $snapshot['label'], $pct );
	$body    = sprintf(
		"Signal & Noise rate-limit monitor:\n\n" .
		"Host: %s (%s)\n" .
		"Remaining: %d / %d (%d%%)\n" .
		"Window resets in: %s\n" .
		"Triggered at: %s UTC\n\n" .
		"This is the daily-throttled warning. You will not receive another email for this host for 24 hours, even if remaining drops further.\n\n" .
		"The API limits are on the Signal & Noise dashboard in wp-admin.\n\n" .
		"Mitigation:\n" .
		"  - GitHub: define SNT_GITHUB_TOKEN in wp-config.php to raise the unauthenticated limit of 60 requests an hour to 5,000 an hour.\n",
		$snapshot['label'],
		$host,
		(int) $snapshot['remaining'],
		(int) $snapshot['limit'],
		$pct,
		$reset_human,
		gmdate( 'Y-m-d H:i:s' )
	);

	if ( sn_mail_send_text( $admin_email, $subject, $body ) ) { // HTML plus this text (inc/mail-send.php).
		set_site_transient( $lock_key, 1, SNT_RATE_WARN_LOCK_TTL );
	}
}
