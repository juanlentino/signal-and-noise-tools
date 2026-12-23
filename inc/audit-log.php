<?php
/**
 * Signal & Noise Tools — Login hardening audit log.
 *
 * Captures 5 login-related events:
 *
 *   login_success         per-event row (timestamp + username; no IP)
 *   login_failed          day-bucketed counter
 *   wp_login_404          day-bucketed counter (from inc/login-hide.php)
 *   wp_admin_unauth_404   day-bucketed counter (from inc/login-hide.php)
 *   password_reset        day-bucketed counter
 *
 * Lockouts are the login guard's own decisions (inc/audit-log-guard.php). The
 * retired `lockout_triggered` counter is no longer written; old buckets keep
 * it, and the counters reader and the export still return it.
 *
 * MFA errors are additive fields within login_failed: mfa_failed,
 * mfa_throttled and mfa_other. Legacy buckets have no classification.
 *
 * Plus a per-day `unique_ips_count` computed via an ephemeral hashed-IP
 * transient set with 25h TTL. The set rolls forward at day-flip into the
 * long-term counter; the hashes themselves never persist beyond 25h. It holds
 * at most SN_AUDIT_UNIQUE_IPS_CAP addresses, an IPv6 address counting by its
 * /64 network; a day that saw more is marked `unique_ips_floor`.
 *
 * Storage:
 *   - Counters: the autoloaded option `sn_audit_log_v1` (schema-versioned),
 *     one small bucket per day.
 *   - Rows (sign-ins and changes): the option `sn_audit_events_v1`, not
 *     autoloaded (inc/audit-log-events.php).
 *   - Ephemeral: transient `sn_audit_today_ips` (25h TTL), shaped
 *     `{ day: 'Y-m-d', ips: { hashed_ip_fragment => 1 } }`. Keyed to its own
 *     day so a day flip resets the set independent of the TTL (#1225).
 *
 * Retention: 90 days, enforced by daily cron `sn_audit_log_prune`.
 *
 * 4-surface dispatch (per project pattern; converges on snt_audit_*_impl()):
 *   - wp-admin form (Security → Audit log sub-tab, in inc/audit-log-admin.php)
 *   - REST routes signal-noise/v1/audit/* (co-located below)
 *   - Abilities (registered in inc/abilities-registration.php)
 *   - desktop-mode ⌘K commands (registered in inc/desktop-mode-commands.php)
 *
 * @package SignalNoiseTools
 * @since 3.8.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_AUDIT_OPTION         = 'sn_audit_log_v1';
const SN_AUDIT_TRANSIENT_IPS  = 'sn_audit_today_ips';
const SN_AUDIT_IPS_TTL        = 25 * HOUR_IN_SECONDS;
const SN_AUDIT_UNIQUE_IPS_CAP = 2000;
const SN_AUDIT_LOGIN_SUCCESS_CAP = 500;
const SN_AUDIT_PRUNE_HOOK     = 'sn_audit_log_prune';

require_once __DIR__ . '/audit-log-events.php'; // the rows and their own option.
require_once __DIR__ . '/audit-log-guard.php'; // lockouts from the login guard's decisions (2026-10-18).
require_once __DIR__ . '/audit-log-changes.php'; // account and site setting changes (2026-10-18).
require_once __DIR__ . '/audit-log-app-passwords.php'; // app-password sign-ins and lifecycle (2026-10-24).

// Subsets of login_failed, never additional events in summary totals.
const SN_AUDIT_MFA_FAILURE_TYPES = array( 'mfa_failed', 'mfa_throttled', 'mfa_other' );

const SN_AUDIT_COUNTER_TYPES = array(
	'login_failed',
	'wp_login_404',
	'wp_admin_unauth_404',
	'password_reset',
);

/**
 * Get the counters blob, lazy-initializing if missing. Its two row lists stay
 * in the shape, empty: the rows are read with snt_audit_get_events().
 *
 * @return array Always returns the valid schema-v1 shape.
 */
function snt_audit_get_blob() {
	$blob = get_option( SN_AUDIT_OPTION, null );
	if ( ! is_array( $blob ) || ! isset( $blob['schema_version'] ) ) {
		$blob = array(
			'schema_version' => 1,
			'created_at'     => time(),
			'counters'       => array(),
			'login_success'  => array(),
			'changes'        => array(),
		);
	}
	return $blob;
}

/**
 * Hash an IP to a 16-char hex fragment, salted with wp_salt('auth').
 *
 * `wp_salt('auth')` rotates with the WP auth salt, so collision search is
 * bounded to a 16-char namespace per salt epoch. We never need cross-epoch
 * retention since the transient set lives only 25h.
 *
 * @param string $ip Raw IP address.
 * @return string 16-char hex hash.
 */
function snt_audit_hash_ip( $ip ) {
	$salt = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : '';
	return substr( hash( 'sha256', (string) $ip . $salt ), 0, 16 );
}

/**
 * Get today's date key (YYYY-MM-DD) in the site timezone.
 *
 * @return string
 */
function snt_audit_today_key() {
	return wp_date( 'Y-m-d' );
}

/* ════════════════════════════════════════════════════════════════════════
 * Pure-function impls (4-surface dispatch convergence).
 * Every dispatch surface (admin form, REST, Abilities, desktop-mode ⌘K)
 * calls these. No surface duplicates business logic.
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * Increment a per-day counter. Lazy-initializes the blob if missing.
 * Also updates the ephemeral unique-IPs transient set if $ip is provided.
 *
 * @param string      $event_type One of SN_AUDIT_COUNTER_TYPES.
 * @param string|null $ip         Raw IP (will be hashed). Optional.
 * @param string      $mfa_type   Optional MFA subset of login_failed.
 */
function snt_audit_increment_counter_impl( $event_type, $ip = null, $mfa_type = '' ) {
	if ( ! in_array( $event_type, SN_AUDIT_COUNTER_TYPES, true ) ) {
		return;
	}

	$blob = snt_audit_get_blob();
	if ( snt_audit_has_rows( $blob ) ) {
		snt_audit_update_events(); // An earlier version stored them here: move them first.
		$blob = snt_audit_get_blob();
	}
	$today = snt_audit_today_key();

	if ( ! isset( $blob['counters'][ $today ] ) ) {
		$blob['counters'][ $today ] = array_fill_keys( SN_AUDIT_COUNTER_TYPES, 0 );
		$blob['counters'][ $today ]['unique_ips_count'] = 0;
	}

	$blob['counters'][ $today ][ $event_type ] = (int) ( $blob['counters'][ $today ][ $event_type ] ?? 0 ) + 1;

	if ( 'login_failed' === $event_type && in_array( $mfa_type, SN_AUDIT_MFA_FAILURE_TYPES, true ) ) {
		$blob['counters'][ $today ][ $mfa_type ] = (int) ( $blob['counters'][ $today ][ $mfa_type ] ?? 0 ) + 1;
	}

	// Update unique-IPs transient set if we have an IP.
	//
	// #1225: the set's 25h TTL was refreshed on every new entry (set_transient
	// re-arms the TTL each call), so under steady daily traffic it never
	// expired — a returning IP from yesterday still matched today's "unique"
	// check and was undercounted, and the transient grew without bound.
	// Keying the set to its own day and resetting on a day flip makes today's
	// uniqueness check independent of the TTL entirely.
	if ( null !== $ip && '' !== $ip && empty( $blob['counters'][ $today ]['unique_ips_floor'] ) ) {
		$is_v6 = false === strpos( $ip, '.' ) && filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 );
		$hash  = snt_audit_hash_ip( $is_v6 ? wp_privacy_anonymize_ip( $ip ) : $ip ); // Core keeps the /64 network of an IPv6 address.
		$set   = get_transient( SN_AUDIT_TRANSIENT_IPS );
		if ( ! is_array( $set ) || ( $set['day'] ?? '' ) !== $today ) {
			$set = array(
				'day' => $today,
				'ips' => array(),
			);
		}
		if ( ! isset( $set['ips'][ $hash ] ) ) {
			if ( count( $set['ips'] ) >= SN_AUDIT_UNIQUE_IPS_CAP ) {
				$blob['counters'][ $today ]['unique_ips_floor'] = true;
			} else {
				$set['ips'][ $hash ] = 1;
				set_transient( SN_AUDIT_TRANSIENT_IPS, $set, SN_AUDIT_IPS_TTL );
				$blob['counters'][ $today ]['unique_ips_count'] = (int) ( $blob['counters'][ $today ]['unique_ips_count'] ?? 0 ) + 1;
			}
		}
	}

	update_option( SN_AUDIT_OPTION, $blob, true );
}

/**
 * Record a successful login as a per-event row.
 * No IP stored — just timestamp + username.
 *
 * @param int    $user_id   The logged-in user's ID.
 * @param string $username  The login username (preserved as-stored, even if user later deleted).
 */
function snt_audit_record_login_success_impl( $user_id, $username ) {
	$row = array(
		'ts'   => time(),
		'user' => (string) $username,
	);
	snt_audit_update_events(
		static function ( $events ) use ( $row ) {
			$events['login_success'][] = $row;
			// Cap to SN_AUDIT_LOGIN_SUCCESS_CAP: drop the oldest rows.
			$events['login_success'] = array_slice( $events['login_success'], -SN_AUDIT_LOGIN_SUCCESS_CAP );
			return $events;
		}
	);
}

/**
 * Return the last N days of counter data, newest-first.
 *
 * @param int $days How many trailing days. Default 30, max 90.
 * @return array<int,array> Each row: { date, login_failed, wp_login_404, wp_admin_unauth_404, lockout_triggered, password_reset, unique_ips_count, unique_ips_floor }
 */
function snt_audit_get_counters_impl( $days = 30 ) {
	$days  = max( 1, min( (int) sn_setting( 'audit.retention_days', 90 ), (int) $days ) );
	$blob  = snt_audit_get_blob();
	$apw   = snt_audit_app_pw_days();
	$out   = array();
	$today = time();

	for ( $i = 0; $i < $days; $i++ ) {
		$date   = wp_date( 'Y-m-d', $today - $i * DAY_IN_SECONDS );
		$bucket = $blob['counters'][ $date ] ?? array();
		// App-password sign-ins: additive fields like the MFA ones, kept out of
		// SN_AUDIT_COUNTER_TYPES so MCP traffic never inflates the totals.
		$bucket['app_password_ok']     = (int) ( $apw[ $date ]['ok'] ?? 0 );
		$bucket['app_password_failed'] = (int) ( $apw[ $date ]['failed'] ?? 0 );
		$out[]  = array(
			'date'                => $date,
			'login_failed'        => (int) ( $bucket['login_failed']        ?? 0 ),
			'mfa_failed'          => (int) ( $bucket['mfa_failed'] ?? 0 ),
			'mfa_throttled'       => (int) ( $bucket['mfa_throttled'] ?? 0 ),
			'mfa_other'           => (int) ( $bucket['mfa_other'] ?? 0 ),
			'wp_login_404'        => (int) ( $bucket['wp_login_404']        ?? 0 ),
			'wp_admin_unauth_404' => (int) ( $bucket['wp_admin_unauth_404'] ?? 0 ),
			'lockout_triggered'   => (int) ( $bucket['lockout_triggered']   ?? 0 ),
			'password_reset'      => (int) ( $bucket['password_reset']      ?? 0 ),
			'unique_ips_count'    => (int) ( $bucket['unique_ips_count']    ?? 0 ),
			'unique_ips_floor'    => ! empty( $bucket['unique_ips_floor'] ),
			'app_password_ok'     => $bucket['app_password_ok'],
			'app_password_failed' => $bucket['app_password_failed'],
		);
	}

	return $out;
}

/**
 * Return the last N days of successful-login rows, newest-first.
 *
 * @param int $days How many trailing days. Default 30, max 90.
 * @return array<int,array> Each row: { ts, user, formatted }
 */
function snt_audit_get_login_successes_impl( $days = 30 ) {
	$days   = max( 1, min( (int) sn_setting( 'audit.retention_days', 90 ), (int) $days ) );
	$cutoff = time() - $days * DAY_IN_SECONDS;
	$out    = array();

	foreach ( snt_audit_get_events()['login_success'] as $row ) {
		if ( (int) $row['ts'] < $cutoff ) {
			continue;
		}
		$out[] = array(
			'ts'        => (int) $row['ts'],
			'user'      => (string) $row['user'],
			'formatted' => wp_date( 'Y-m-d H:i:s', (int) $row['ts'] ),
		);
	}

	// Newest first.
	usort( $out, function( $a, $b ) {
		return $b['ts'] <=> $a['ts'];
	} );

	return $out;
}

/**
 * Build the hero-card summary: last 24h totals, last 7d trend, unique attackers 24h, guard lockouts (7d).
 *
 * @return array { last_24h: { failed_total, recon_total, all_total }, last_7d_vs_prior: { current, prior, pct_delta }, unique_attackers_24h: int, unique_ips_floor: bool, guard: array }
 */
function snt_audit_get_summary_impl() {
	$counters_7  = snt_audit_get_counters_impl( 7 );  // includes today
	$counters_14 = snt_audit_get_counters_impl( 14 ); // for prior-7 comparison

	// Today's row (index 0).
	$today_row = $counters_7[0] ?? array();
	$last_24h  = array(
		'failed_total' => (int) ( $today_row['login_failed'] ?? 0 ),
		'recon_total'  => (int) ( $today_row['wp_login_404'] ?? 0 ) + (int) ( $today_row['wp_admin_unauth_404'] ?? 0 ),
		'all_total'    => 0,
	);
	foreach ( SN_AUDIT_COUNTER_TYPES as $type ) {
		$last_24h['all_total'] += (int) ( $today_row[ $type ] ?? 0 );
	}

	// 7-day vs prior-7-day trend. Sum all counter types across each window.
	$current_sum = 0;
	$prior_sum   = 0;
	for ( $i = 0; $i < 7; $i++ ) {
		foreach ( SN_AUDIT_COUNTER_TYPES as $type ) {
			$current_sum += (int) ( $counters_14[ $i ][ $type ] ?? 0 );
			$prior_sum   += (int) ( $counters_14[ $i + 7 ][ $type ] ?? 0 );
		}
	}
	$pct_delta = 0;
	if ( $prior_sum > 0 ) {
		$pct_delta = (int) round( ( ( $current_sum - $prior_sum ) / $prior_sum ) * 100 );
	} elseif ( $current_sum > 0 ) {
		$pct_delta = 100; // From-zero growth.
	}

	return array(
		'last_24h'             => $last_24h,
		'last_7d_vs_prior'     => array(
			'current'   => $current_sum,
			'prior'     => $prior_sum,
			'pct_delta' => $pct_delta,
		),
		'unique_attackers_24h' => (int) ( $today_row['unique_ips_count'] ?? 0 ),
		'unique_ips_floor'     => ! empty( $today_row['unique_ips_floor'] ), // The day saw more than the set holds.
		'guard'                => snt_audit_guard_lockouts(),
	);
}

/**
 * Drop counter buckets and login_success rows older than the configured
 * retention (sn_setting('audit.retention_days'), default 90).
 * Returns prune stats.
 *
 * Also drops account and setting changes older than the window.
 *
 * @return array { counter_buckets_dropped: int, login_rows_dropped: int, change_rows_dropped: int }
 */
function snt_audit_prune_impl() {
	$cutoff      = strtotime( '-' . (int) sn_setting( 'audit.retention_days', 90 ) . ' days' );
	$cutoff_date = wp_date( 'Y-m-d', $cutoff );

	// Prune the rows first: this also moves any still stored with the counters.
	$dropped_rows    = 0;
	$dropped_changes = 0;
	$stored          = snt_audit_update_events(
		static function ( $events ) use ( $cutoff, &$dropped_rows, &$dropped_changes ) {
			$before                  = count( $events['login_success'] );
			$events['login_success'] = array_values( array_filter( $events['login_success'], function( $row ) use ( $cutoff ) {
				return (int) $row['ts'] >= $cutoff;
			} ) );
			$dropped_rows = $before - count( $events['login_success'] );

			list( $events, $dropped_changes ) = snt_audit_prune_changes( $events, $cutoff );
			return $events;
		}
	);

	// Prune counter buckets.
	$blob            = snt_audit_get_blob();
	$dropped_buckets = 0;
	foreach ( array_keys( $blob['counters'] ) as $date_key ) {
		if ( $date_key < $cutoff_date ) {
			unset( $blob['counters'][ $date_key ] );
			$dropped_buckets++;
		}
	}

	update_option( SN_AUDIT_OPTION, $blob, true );
	snt_audit_app_pw_prune( $cutoff_date );

	return array(
		'counter_buckets_dropped' => $dropped_buckets,
		'login_rows_dropped'      => $stored ? $dropped_rows : 0,
		'change_rows_dropped'     => $stored ? $dropped_changes : 0,
	);
}

/* ════════════════════════════════════════════════════════════════════════
 * Event capture hook callbacks.
 * ════════════════════════════════════════════════════════════════════════ */

/**
 * wp_login action callback. Records the per-event row.
 *
 * @param string  $user_login Username that logged in.
 * @param WP_User $user       User object.
 */
function snt_audit_capture_login_success_cb( $user_login, $user ) {
	if ( ! $user instanceof WP_User ) {
		return;
	}
	// Two-Factor runs later on wp_login and exits into the MFA challenge.
	// Its public provider check includes WebAuthn and backup providers.
	$check = array( 'Two_Factor_Core', 'is_user_using_two_factor' );
	if ( is_callable( $check ) && call_user_func( $check, $user->ID ) ) {
		return;
	}
	snt_audit_record_login_success_impl( (int) $user->ID, $user_login );
	do_action( 'snt_login_auth_outcome', 'login_success' );
}
add_action( 'wp_login', 'snt_audit_capture_login_success_cb', 10, 2 );

/**
 * Record a completed MFA login. Revalidation is not a new login.
 *
 * @param WP_User $user Authenticated user supplied by Two-Factor.
 */
function snt_audit_capture_mfa_success_cb( $user ) {
	if ( $user instanceof WP_User ) {
		snt_audit_record_login_success_impl( (int) $user->ID, $user->user_login );
		do_action( 'snt_login_auth_outcome', 'mfa_success' );
	}
}
add_action( 'two_factor_user_authenticated', 'snt_audit_capture_mfa_success_cb', 10, 1 );

/**
 * Capture one failure, retaining MFA error categories without error text or credentials.
 *
 * Two-Factor forwards provider failures to wp_login_failed. Listening to the
 * WebAuthn provider's own failure hook as well would count the same event twice.
 *
 * @param string        $username Login username (not stored).
 * @param WP_Error|null $error    Authentication errors, absent on older callers.
 */
function snt_audit_capture_login_failed_cb( $username, $error = null ) {
	$mfa_type = '';
	if ( $error instanceof WP_Error ) {
		$codes = $error->get_error_codes();
		if ( in_array( 'two_factor_invalid', $codes, true ) ) {
			$mfa_type = 'mfa_failed';
		} elseif ( in_array( 'two_factor_too_fast', $codes, true ) ) {
			$mfa_type = 'mfa_throttled';
		} else {
			foreach ( $codes as $code ) {
				if ( is_string( $code ) && 0 === strpos( $code, 'two_factor_' ) ) {
					$mfa_type = 'mfa_other';
					break;
				}
			}
		}
	}
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : '';
	snt_audit_increment_counter_impl( 'login_failed', $ip, $mfa_type );
	do_action( 'snt_login_auth_outcome', $mfa_type ? $mfa_type : 'auth_failed' );
}
add_action( 'wp_login_failed', 'snt_audit_capture_login_failed_cb', 10, 2 );

/**
 * after_password_reset action callback. Increments the daily counter.
 * No IP capture — password_reset is post-auth, IP context not meaningful.
 *
 * @param WP_User $user The user whose password was reset (unused; future use possible).
 */
function snt_audit_capture_password_reset_cb( $user ) {
	snt_audit_increment_counter_impl( 'password_reset' );
}
add_action( 'after_password_reset', 'snt_audit_capture_password_reset_cb', 10, 1 );

/* ════════════════════════════════════════════════════════════════════════
 * Retention cron registration.
 *
 * Daily cron `sn_audit_log_prune` fires snt_audit_prune_impl(). Scheduled
 * via init hook (idempotent: check wp_next_scheduled before scheduling).
 * Cron-dashboard module (inc/cron-dashboard.php) will automatically pick
 * this up and display it in the SN admin Cron tab.
 * ════════════════════════════════════════════════════════════════════════ */

add_action( 'init', function() {
	if ( ! wp_next_scheduled( SN_AUDIT_PRUNE_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', SN_AUDIT_PRUNE_HOOK );
	}
} );

add_action( SN_AUDIT_PRUNE_HOOK, 'snt_audit_prune_impl' );
