<?php
/**
 * Signal & Noise Tools: what happens to a watch once it is ripe.
 *
 * A watch (inc/watches.php) says something came due. This file says who acts
 * on it, gives one ripe state a stable key, and keeps the finding an agent
 * wrote against that state. Nothing here changes a watch or clears one.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The remedy per watch id. A new watch has to choose: tests/watch-remedies.php
 * fails while a registered id is missing here.
 *
 *   code     a change in this repository; it goes to the factory.
 *   diagnose an agent investigates and writes a finding; the owner, or a
 *            fixed rule, decides.
 *   owner    account security. Never automated.
 */
const SNT_WATCH_REMEDIES = array(
	'reader_anomalies_twin'       => 'code',
	'ipv6_build_ranges'           => 'code',
	'connector_key_wipe_65551'    => 'code',
	'mcp_adapter_read_door'       => 'code',
	'secrets_api_keyring_storage' => 'code',
	'dompdf_bump'                 => 'code',
	'wave4_telemetry'             => 'code',
	'bot_signals_validation'      => 'diagnose',
	'rights_evidence_review'      => 'diagnose',
	'alerts_fired'                => 'diagnose',
	'archive_push_failed'         => 'diagnose',
	'analytics_v2_frozen_bad'     => 'diagnose',
	'guard_routes'                => 'diagnose',
	'file_integrity'              => 'diagnose',
	'public_stats_machines'       => 'diagnose',
	'index_gap'                   => 'diagnose',
	'csp_hashes'                  => 'diagnose', // the policy is a Cloudflare rule; a hash of unknown origin is never added by a machine.
	'app_passwords'               => 'owner',
	'admin_2fa'                   => 'owner',
	'public_username'             => 'owner',
	'login_door_leak'             => 'owner',
);

/**
 * The code watches whose note and why may be copied into a public issue: an
 * upstream version, a date, a shape that settled. Everything else stays on
 * the site, and a new watch is private until it is named here.
 */
const SNT_WATCH_PUBLIC_NOTES = array( 'dompdf_bump', 'mcp_adapter_read_door', 'wave4_telemetry', 'reader_anomalies_twin' );

/**
 * A watch's remedy. An unknown id reads diagnose: looking is always safe,
 * and a repo change or an account action must be named on purpose.
 *
 * @param string $id Watch id.
 * @return string code|diagnose|owner
 */
function snt_watch_remedy( $id ) {
	return SNT_WATCH_REMEDIES[ (string) $id ] ?? 'diagnose';
}

/**
 * Whether a watch's note and why may go into a public issue. Only a listed
 * watch that is still a code one.
 *
 * @param string $id Watch id.
 * @return bool
 */
function snt_watch_public_note( $id ) {
	return in_array( (string) $id, SNT_WATCH_PUBLIC_NOTES, true ) && 'code' === snt_watch_remedy( $id );
}

/**
 * A stable key for one ripe state, so an agent can tell a state it already
 * handled from one that changed. PURE.
 *
 * The ripe callback's own `key` when it returned one; else the note with its
 * running counters taken out ("25 days since publish", "20h ago"), since a
 * counter moves every day while the state stays the same. Any other figure in
 * a note is part of the state: a callback whose note carries a moving figure
 * that is not a day or hour counter should return its own key.
 *
 * @param array $row A ripe watch row from snt_watches_ripe().
 * @return string "<id>:<12 hex>"
 */
function snt_watch_state_key( array $row ) {
	$id    = (string) ( $row['id'] ?? '' );
	$state = (string) ( $row['key'] ?? '' );
	if ( '' === $state ) {
		$state = (string) preg_replace( '~\d+(?:\.\d+)?\s*(?:days?|d|hours?|hrs?|h|minutes?|mins?|m)\b(?:\s+ago)?~i', '', (string) ( $row['note'] ?? '' ) );
	}
	return $id . ':' . substr( sha1( $id . "\n" . $state ), 0, 12 );
}

// The finding an agent stores against a ripe state, and its printed forms.
require_once __DIR__ . '/watch-findings.php';
