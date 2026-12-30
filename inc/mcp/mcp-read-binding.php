<?php
/**
 * Signal & Noise Tools: the Application Passwords selected for the read door.
 *
 * The read door accepts an Application Password only when the owner selected it
 * in Settings > AI; with none selected it refuses every one. A selected
 * password works on /signal-noise/v1/mcp and the run routes of the read door's
 * tools, nowhere else (mcp-rw-credential-scope.php). A signed-in browser
 * session is not an Application Password and is let in as before.
 *
 * A password used on the door without being selected is noted with the time, so
 * the screen can say which one a client is signing in with.
 *
 * Its own file, not the read guard: the write door's side reads it too, and the
 * door guards must not import each other.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/mcp-door-passwords.php'; // Each door's selection and the retired list, shared with the write door's setter.

const SN_MCP_READ_UNSELECTED_OPTION = 'sn_mcp_read_unselected_uses';

/**
 * Store the read door's selection; an empty list clears it. Refuses the whole
 * list when one UUID is malformed or is the write door's: each door's scope
 * refuses the other door's routes, so one password on both would be refused on
 * both.
 *
 * @param string[] $uuids
 * @return bool False when refused, or when a write did not take: the door keeps what it had.
 */
function sn_mcp_set_read_bound_uuids( array $uuids ) {
	$uuids = array_map( static fn( $uuid ) => strtolower( trim( (string) $uuid ) ), $uuids );
	foreach ( $uuids as $uuid ) {
		if ( 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid ) || in_array( $uuid, sn_mcp_door_passwords( 'rw' ), true ) ) {
			return false;
		}
	}
	return sn_mcp_store_door_passwords( 'read', $uuids );
}

/**
 * The read door's answer to this request's Application Password: null when it
 * is selected, or when the request carries none (a browser session).
 *
 * @return WP_Error|null
 */
function sn_mcp_read_credential_error() {
	$uuid = strtolower( (string) rest_get_authenticated_app_password() );
	if ( '' === $uuid || in_array( $uuid, sn_mcp_door_passwords( 'read' ), true ) ) {
		return null;
	}
	sn_mcp_read_note_unselected( $uuid );
	return new WP_Error(
		'sn_mcp_read_credential_not_selected',
		__( 'This Application Password is not selected for the MCP read door. The site owner selects it in S&N Home, Settings › AI, under Read door.', 'signal-and-noise-tools' ),
		array( 'status' => 403 )
	);
}

/**
 * Note that the read door refused a password, at most one write an hour each.
 *
 * @param string $uuid Lowercased.
 * @return void
 */
function sn_mcp_read_note_unselected( $uuid ) {
	$uses = (array) get_option( SN_MCP_READ_UNSELECTED_OPTION, array() );
	if ( time() - (int) ( $uses[ $uuid ] ?? 0 ) >= 3600 ) {
		update_option( SN_MCP_READ_UNSELECTED_OPTION, array( $uuid => time() ) + $uses, false );
	}
}

/**
 * Passwords the read door refused and that are still not selected: UUID => the
 * last time, to the hour. Screens turn the UUID into the name the owner gave.
 *
 * @return array<string,int>
 */
function sn_mcp_read_unselected_uses() {
	return array_diff_key( (array) get_option( SN_MCP_READ_UNSELECTED_OPTION, array() ), array_flip( sn_mcp_door_passwords( 'read' ) ) );
}

/**
 * Both doors in counts, for the credentials ability: how many Application
 * Passwords each accepts, how many left it, and, on the read door, how many it
 * refused that are still not selected, with the last time. Never an identifier.
 *
 * @return array{read:array<string,int|null>,write:array<string,int>}
 */
function sn_mcp_door_passwords_counts() {
	$left = array_count_values( sn_mcp_retired_passwords() );
	$uses = sn_mcp_read_unselected_uses();
	return array(
		'read'  => array(
			'selected'        => count( sn_mcp_door_passwords( 'read' ) ),
			'retired'         => $left['read'] ?? 0,
			'refused'         => count( $uses ),
			'last_refused_at' => array() === $uses ? null : (int) max( $uses ),
		),
		'write' => array( 'selected' => count( sn_mcp_door_passwords( 'rw' ) ), 'retired' => $left['rw'] ?? 0 ),
	);
}

/**
 * WordPress deleted an Application Password: it leaves the notes.
 * sn_mcp_forget_deleted_password() takes it off its door.
 *
 * @param int   $user_id Account ID.
 * @param array $item    Core's item for the deleted password.
 * @return void
 */
function sn_mcp_read_forget_deleted( $user_id, $item ) {
	unset( $user_id );
	$uuid = strtolower( (string) ( $item['uuid'] ?? '' ) );
	$uses = (array) get_option( SN_MCP_READ_UNSELECTED_OPTION, array() );
	if ( isset( $uses[ $uuid ] ) ) {
		update_option( SN_MCP_READ_UNSELECTED_OPTION, array_diff_key( $uses, array( $uuid => 1 ) ), false );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_delete_application_password', 'sn_mcp_read_forget_deleted', 10, 2 );
}
