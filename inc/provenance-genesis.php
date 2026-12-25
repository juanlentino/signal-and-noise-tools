<?php
/**
 * Signal & Noise Tools — Notes provenance: genesis snapshot.
 *
 * The status of the one RFC 6962 Merkle snapshot of the Notes that were
 * published before the commit chain existed. The snapshot was taken once, and
 * its record is in the public ledger; nothing here builds or sends one. This
 * file names the option that holds the root and its status, and applies the
 * confirmation when the ledger or the Worker reports it.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_PROV_GENESIS_OPT = 'sn_prov_genesis'; // {root, date, status, bitcoin_block}

/**
 * Refresh genesis status from the ledger's genesis record. Flips
 * SN_PROV_GENESIS_OPT to 'confirmed' once the root's .ots is anchored.
 */
function sn_prov_genesis_refresh() {
	$state = get_option( SN_PROV_GENESIS_OPT, array() );
	if ( ! is_array( $state ) || 'pending' !== ( $state['status'] ?? '' ) ) {
		return;
	}
	$url = sn_prov_ledger_raw_url( 'genesis/' . $state['date'] . '-root.json' );
	if ( '' === $url || ! sn_prov_url_allowed( $url ) ) {
		return;
	}
	$res = wp_remote_get( $url, array(
		'timeout'     => 15,
		'redirection' => 0,
	) );
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return;
	}
	$record = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( is_array( $record ) && 'confirmed' === ( $record['ots']['status'] ?? '' ) ) {
		$state['status']        = 'confirmed';
		$state['bitcoin_block'] = (int) ( $record['ots']['bitcoin_block'] ?? 0 );
		update_option( SN_PROV_GENESIS_OPT, $state, false );
	}
}
add_action( SN_PROV_CONFIRM_HOOK, 'sn_prov_genesis_refresh' );

/**
 * Apply the Worker's confirm callback for the genesis sentinel (note_uid
 * "genesis"). Genesis is not a Note post, so sn_prov_apply_confirmation() drops
 * it — this flips the persisted genesis OPTION to 'confirmed' instead, so the
 * confirmation lands immediately (like a Note), not only on the next hourly
 * refresh. Integrity belt: the callback's content_hash must match the persisted
 * root, and the status must be 'confirmed'. The callback is Ed25519-signed by the
 * Worker (sn_prov_confirm_permission), so its fields are authenticated.
 *
 * @param array $data Confirm payload { content_hash, status, bitcoin_block? }.
 * @return bool True when the option was updated.
 */
function sn_prov_apply_genesis_confirmation( array $data ) {
	$state = get_option( SN_PROV_GENESIS_OPT, array() );
	if ( ! is_array( $state ) || empty( $state['root'] ) ) {
		return false;
	}
	if ( isset( $data['content_hash'] ) && (string) $data['content_hash'] !== (string) $state['root'] ) {
		return false;
	}
	if ( 'confirmed' !== (string) ( $data['status'] ?? '' ) ) {
		return false;
	}
	$state['status'] = 'confirmed';
	if ( isset( $data['bitcoin_block'] ) ) {
		$state['bitcoin_block'] = (int) $data['bitcoin_block'];
	}
	update_option( SN_PROV_GENESIS_OPT, $state, false );
	return true;
}

/** Raw ledger URL for a path (filterable; default GitHub raw). */
function sn_prov_ledger_raw_url( $path ) {
	$owner = (string) apply_filters( 'sn_prov_ledger_owner', 'juanlentino' );
	$repo  = (string) apply_filters( 'sn_prov_ledger_repo', 'signal-and-noise-provenance' );
	if ( '' === $owner || '' === $repo ) {
		return '';
	}
	return "https://raw.githubusercontent.com/{$owner}/{$repo}/main/{$path}";
}
