<?php
/**
 * Signal & Noise Tools — identity-salt window readout (Measurement → Analytics).
 *
 * A PASSIVE date-window readout (not a Health check, not an alarm) of the
 * analytics Worker's daily-rotating visitor-identity salt — the forward-secrecy
 * transparency artifact: yesterday's salt is deleted at rotation, so the window
 * of what the operator could ever correlate is visible as plain dates.
 *
 * Data source: the answer the worker-version card reads from `GET /_sn/version`
 * (sn_worker_version_get(): one request, one cache, one outbound gate).
 * Worker v1.14.0+ adds a top-level public "salt" object:
 *   { rotate_tz, today_day, today_present, today_expires_at, prev_day,
 *     prev_present, prev_expires_at, next_present, key_count }
 * Salt VALUES never appear anywhere — key names are dates, expirations are unix
 * seconds; this is public by design. On a KV list failure the whole "salt"
 * member is null (never a fabricated shape).
 *
 * Absent-vs-null discipline (the realtime-zero-vs-null rule, via
 * array_key_exists throughout): a MISSING "salt" member means the deployed
 * worker predates the readout; "salt": null means the worker answered but could
 * not list its keys. Different answers, rendered differently. Within the
 * window, an absent field degrades to null — the renderer skips the line rather
 * than inventing a value.
 *
 * Admin-only render.
 *
 * @package SignalNoiseTools
 * @since 9.71.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize the raw "salt" object into the fixed-contract window. Pure.
 * array_key_exists discipline: an absent field is null (unknown), never an
 * invented value; a present null stays null; types are strict — a non-bool
 * presence flag or non-numeric expiry degrades to null rather than coercing.
 *
 * @since 9.71.0
 * @param array $salt Decoded "salt" object from the Worker.
 * @return array Normalized window (all nine contract keys always present).
 */
function sn_salt_window_normalize( $salt ) {
	$str = static function ( $key ) use ( $salt ) {
		return array_key_exists( $key, $salt ) && is_scalar( $salt[ $key ] ) && ! is_bool( $salt[ $key ] )
			? sanitize_text_field( (string) $salt[ $key ] )
			: '';
	};
	$bool_or_null = static function ( $key ) use ( $salt ) {
		return array_key_exists( $key, $salt ) && is_bool( $salt[ $key ] ) ? $salt[ $key ] : null;
	};
	$int_or_null = static function ( $key ) use ( $salt ) {
		return array_key_exists( $key, $salt ) && is_numeric( $salt[ $key ] ) ? (int) $salt[ $key ] : null;
	};
	return array(
		'rotate_tz'        => $str( 'rotate_tz' ),
		'today_day'        => $str( 'today_day' ),
		'today_present'    => $bool_or_null( 'today_present' ),
		'today_expires_at' => $int_or_null( 'today_expires_at' ),
		'prev_day'         => $str( 'prev_day' ),
		'prev_present'     => $bool_or_null( 'prev_present' ),
		'prev_expires_at'  => $int_or_null( 'prev_expires_at' ),
		'next_present'     => $bool_or_null( 'next_present' ),
		'key_count'        => $int_or_null( 'key_count' ),
	);
}

/**
 * The salt window from the worker-version answer. States (each rendered
 * differently; absent and null are different answers):
 *   - 'unreachable': no answer, or a cached one without a salt entry.
 *   - 'old-worker':  the Worker sends no "salt" member (before v1.14.0).
 *   - 'kv-failed':   "salt": null (the worker answered but could not list its
 *                    keys) or a contract-violating non-array, never a window.
 *   - 'ok':          a normalized window.
 *
 * @since 9.71.0
 * @return array{state:string,window:?array,fetched_at:int}
 */
function sn_salt_window_get() {
	$answer = sn_worker_version_get();
	$data   = (array) ( $answer['data'] ?? array() );
	$state  = 'unreachable';
	if ( array_key_exists( 'salt', $data ) ) {
		$state = is_array( $data['salt'] ) ? 'ok' : ( false === $data['salt'] ? 'old-worker' : 'kv-failed' );
	}
	return array(
		'state'      => $state,
		'window'     => 'ok' === $state ? $data['salt'] : null,
		'fetched_at' => (int) ( $answer['fetched_at'] ?? 0 ),
	);
}

/**
 * Format a unix expiry as a site-local timestamp plus a relative phrase —
 * "2026-07-18 03:00 (in 2 days)" / "… (2 days ago)" (the deploy widget's
 * "X ago" voice).
 *
 * @since 9.71.0
 * @param int $ts Unix seconds.
 * @return string
 */
function sn_salt_window_format_expiry( $ts ) {
	$ts  = (int) $ts;
	$now = time();
	$rel = $ts >= $now
		/* translators: %s: human-readable time interval, e.g. "2 days" */
		? sprintf( __( 'in %s', 'signal-and-noise-tools' ), human_time_diff( $now, $ts ) )
		/* translators: %s: human-readable time interval, e.g. "2 days" */
		: sprintf( __( '%s ago', 'signal-and-noise-tools' ), human_time_diff( $ts, $now ) );
	return wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $ts ) . ' (' . $rel . ')';
}

/**
 * What the salt window says, as plain sentences, the same on both surfaces
 * (2026-10-12 audit: the colon swaps for em dashes left "Today's salt: …
 * (not minted yet (it appears …)) rotates …", and two failure lines started
 * lowercase). Each failure state stays distinct (see the card below).
 *
 * @param array<string,mixed>|null $result sn_salt_window_get().
 * @return array{ok:bool,lines:string[]}
 */
function sn_salt_window_lines( $result ) {
	$state = is_array( $result ) && array_key_exists( 'state', $result ) ? (string) $result['state'] : 'unreachable';
	if ( 'old-worker' === $state ) {
		return array( 'ok' => false, 'lines' => array( __( 'Not read: the Worker predates the salt window readout (it needs v1.14.0+).', 'signal-and-noise-tools' ) ) );
	}
	if ( 'kv-failed' === $state ) {
		return array( 'ok' => false, 'lines' => array( __( 'Not read: the Worker answered, but it could not list its salt keys (a KV read failed at the edge).', 'signal-and-noise-tools' ) ) );
	}
	if ( 'ok' !== $state || ! is_array( $result['window'] ?? null ) ) {
		return array( 'ok' => false, 'lines' => array( __( 'Not read: the Worker did not answer.', 'signal-and-noise-tools' ) ) );
	}
	$w         = (array) $result['window'];
	$tz        = '' !== (string) ( $w['rotate_tz'] ?? '' ) ? (string) $w['rotate_tz'] : 'UTC';
	$today_day = '' !== (string) ( $w['today_day'] ?? '' ) ? (string) $w['today_day'] : __( 'day not reported', 'signal-and-noise-tools' );
	$prev_day  = '' !== (string) ( $w['prev_day'] ?? '' ) ? (string) $w['prev_day'] : __( 'day not reported', 'signal-and-noise-tools' );
	$lines     = array();
	$lines[]   = false === ( $w['today_present'] ?? null )
		/* translators: 1: today's salt day; 2: rotation timezone. */
		? sprintf( __( 'Today’s salt (%1$s) is not minted yet: it appears with the first visit of the day, and rotates at midnight (%2$s).', 'signal-and-noise-tools' ), $today_day, $tz )
		/* translators: 1: today's salt day; 2: rotation timezone. */
		: sprintf( __( 'Today’s salt (%1$s) rotates at midnight (%2$s).', 'signal-and-noise-tools' ), $today_day, $tz );
	if ( false === ( $w['prev_present'] ?? null ) ) {
		/* translators: %s: yesterday's salt day. */
		$lines[] = sprintf( __( 'Yesterday’s salt (%s) has already expired: forward secrecy holding.', 'signal-and-noise-tools' ), $prev_day );
	} elseif ( true === ( $w['prev_present'] ?? null ) ) {
		$lines[] = null !== ( $w['prev_expires_at'] ?? null )
			/* translators: 1: yesterday's salt day; 2: expiry readout. */
			? sprintf( __( 'Yesterday’s salt (%1$s) expires %2$s.', 'signal-and-noise-tools' ), $prev_day, sn_salt_window_format_expiry( $w['prev_expires_at'] ) )
			/* translators: %s: yesterday's salt day. */
			: sprintf( __( 'Yesterday’s salt (%s) has no expiry recorded.', 'signal-and-noise-tools' ), $prev_day );
	}
	if ( null !== ( $w['key_count'] ?? null ) ) {
		/* translators: %s: number of salt keys currently at the edge. */
		$lines[] = sprintf( _n( '%s salt key at the edge.', '%s salt keys at the edge.', (int) $w['key_count'], 'signal-and-noise-tools' ), number_format_i18n( (int) $w['key_count'] ) );
	}
	// It says when it was read (PR #2025 review: the merged Pipeline box had dropped it).
	$fetched_at = (int) ( $result['fetched_at'] ?? 0 );
	if ( $fetched_at > 0 ) {
		/* translators: %s: human-readable time interval, e.g. "2 minutes" */
		$lines[] = sprintf( __( 'Checked %s ago.', 'signal-and-noise-tools' ), human_time_diff( $fetched_at, time() ) );
	}
	return array( 'ok' => true, 'lines' => $lines );
}

/**
 * Render the "Identity salt window" readout into the analytics settings
 * reference column (after the worker-version card). Calm and informational —
 * an info notice at best, an em-dash line per failure state; never a red
 * alarm, never a fabricated date. The failure states stay DISTINCT: kv-failed
 * (the worker answered; its own KV list failed) never wears the failed-fetch
 * copy — "could not read the worker" would be factually false there and send
 * the operator curling a healthy endpoint. The worker-version card, rendered
 * directly above, probes live on its nonce-verified "Re-check now"; this card
 * reads the answer that probe cached. Admin-only.
 *
 * @since 9.71.0
 */
function sn_salt_window_render_card() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$result = sn_salt_window_get();
	$said   = sn_salt_window_lines( $result );

	echo '<h3 class="sn-fieldset-h">' . esc_html__( 'Identity salt window', 'signal-and-noise-tools' ) . '</h3>';
	echo '<p class="sn-an-settings-help">' . esc_html__( 'The visitor-identity salt rotates daily at the edge and yesterday’s is deleted: forward secrecy by construction. Key names are dates and expiry times only; salt values never leave the Worker.', 'signal-and-noise-tools' ) . '</p>';

	// The failure states stay DISTINCT (sn_salt_window_lines()): kv-failed means
	// the worker WAS read, and "did not answer" there would misdirect a diagnosis.
	if ( ! $said['ok'] ) {
		echo '<p class="sn-an-empty">' . esc_html( $said['lines'][0] ) . '</p>';
		return;
	}

	// The last line is "Checked … ago." when the probe time is known; muted, as before.
	$body  = '';
	$last  = count( $said['lines'] ) - 1;
	$timed = (int) ( $result['fetched_at'] ?? 0 ) > 0;
	foreach ( $said['lines'] as $i => $line ) {
		$body .= ( $timed && $i === $last ? '<p class="sn-an-empty">' : '<p>' ) . esc_html( $line ) . '</p>';
	}

	wp_admin_notice( $body, array( 'type' => 'info', 'additional_classes' => array( 'notice-alt', 'inline' ), 'paragraph_wrap' => false ) );
}
