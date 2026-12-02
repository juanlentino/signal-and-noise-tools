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

/** One option, not autoloaded: watch id => { key, text, recommend, at }. */
const SNT_WATCH_FINDINGS_OPT = 'sn_watch_findings';

/** The caps on a stored finding, in characters. */
const SNT_WATCH_FINDING_TEXT_MAX      = 2000;
const SNT_WATCH_FINDING_RECOMMEND_MAX = 300;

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

/**
 * Store an agent's finding for one watch state. Plain text only, capped. One
 * finding per watch: a newer one replaces it.
 *
 * @param string $id        Watch id.
 * @param string $key       The state key the finding is about.
 * @param string $text      What was found.
 * @param string $recommend The one recommended action, or ''.
 * @return array{key:string,text:string,recommend:string,at:int}
 */
function snt_watch_finding_set( $id, $key, $text, $recommend = '' ) {
	$all = get_option( SNT_WATCH_FINDINGS_OPT, array() );
	$all = is_array( $all ) ? $all : array();
	$row = array(
		'key'       => (string) $key,
		'text'      => mb_substr( sanitize_textarea_field( (string) $text ), 0, SNT_WATCH_FINDING_TEXT_MAX ),
		'recommend' => mb_substr( sanitize_text_field( (string) $recommend ), 0, SNT_WATCH_FINDING_RECOMMEND_MAX ),
		'at'        => time(),
	);
	$all[ (string) $id ] = $row;
	update_option( SNT_WATCH_FINDINGS_OPT, $all, false );
	return $row;
}

/**
 * The finding for a ripe watch, only while it is about the watch's current
 * state. A finding written for a state that has since changed is stale and
 * reads null: old advice under new facts is worse than none.
 *
 * @param array $row A ripe watch row.
 * @return array{text:string,recommend:string,at:int}|null
 */
function snt_watch_finding( array $row ) {
	$all = get_option( SNT_WATCH_FINDINGS_OPT, array() );
	$f   = is_array( $all ) ? ( $all[ (string) ( $row['id'] ?? '' ) ] ?? null ) : null;
	if ( ! is_array( $f ) || '' === (string) ( $f['text'] ?? '' ) || ! hash_equals( snt_watch_state_key( $row ), (string) ( $f['key'] ?? '' ) ) ) {
		return null;
	}
	return array( 'text' => (string) $f['text'], 'recommend' => (string) ( $f['recommend'] ?? '' ), 'at' => (int) ( $f['at'] ?? 0 ) );
}

/**
 * A finding as lines for the morning brief: the text, said to be AI-written
 * and dated, then the recommendation. PURE.
 *
 * @param array|null $finding From snt_watch_finding().
 * @return array<int,string>
 */
function snt_watch_finding_lines( $finding ) {
	if ( ! is_array( $finding ) || '' === (string) ( $finding['text'] ?? '' ) ) {
		return array();
	}
	$lines = array( 'AI finding, ' . gmdate( 'M j', (int) ( $finding['at'] ?? 0 ) ) . ': ' . (string) $finding['text'] );
	if ( '' !== (string) ( $finding['recommend'] ?? '' ) ) {
		$lines[] = 'Recommended: ' . (string) $finding['recommend'];
	}
	return $lines;
}
