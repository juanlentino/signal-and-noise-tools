<?php
/**
 * Signal & Noise Tools: which Application Passwords each MCP door has selected,
 * and which ones left a door.
 *
 * A password that leaves a door (replaced, removed or cleared) goes on the
 * retired list first and leaves the door second, so there is no moment when it
 * is on neither. mcp-rw-credential-scope.php refuses a retired password on
 * every REST route. It counts as retired until it is selected for a door again
 * or WordPress deletes it. The password itself is the owner's: nothing here
 * deletes it.
 *
 * Shared by the read and the write door's setters. It calls into neither door's
 * guard, so the two stay apart.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_MCP_DOOR_PASSWORD_OPTIONS    = array( 'read' => 'sn_mcp_read_app_password_uuid', 'rw' => 'sn_mcp_rw_app_password_uuid' );
const SN_MCP_RETIRED_PASSWORDS_OPTION = 'sn_mcp_retired_app_passwords';

/**
 * The UUIDs a door has selected, lowercased. One stored string counts as a list of one.
 *
 * @param string $door read or rw.
 * @return string[]
 */
function sn_mcp_door_passwords( $door ) {
	$uuids = array();
	foreach ( (array) get_option( SN_MCP_DOOR_PASSWORD_OPTIONS[ $door ], '' ) as $uuid ) {
		if ( is_string( $uuid ) && '' !== $uuid ) {
			$uuids[] = strtolower( $uuid );
		}
	}
	return array_values( array_unique( $uuids ) );
}

/**
 * The retired list as stored, its UUIDs lowercased.
 *
 * @return array<string,string>
 */
function sn_mcp_retired_stored() {
	return array_change_key_case( (array) get_option( SN_MCP_RETIRED_PASSWORDS_OPTION, array() ) );
}

/**
 * The retired passwords, UUID => the door it left. One that a door has
 * selected again is not retired, whatever the stored list still holds.
 *
 * @return array<string,string>
 */
function sn_mcp_retired_passwords() {
	$selected = array_merge( sn_mcp_door_passwords( 'read' ), sn_mcp_door_passwords( 'rw' ) );
	return array_diff_key( sn_mcp_retired_stored(), array_flip( $selected ) );
}

/**
 * Store a door's selection. Judged by reading back, since update_option()
 * also answers false for a value that did not change.
 *
 * @param string   $door  read or rw.
 * @param string[] $uuids Lowercased UUIDs; empty clears the door.
 * @return bool False when a write did not take: the door keeps what it had.
 */
function sn_mcp_store_door_passwords( $door, array $uuids ) {
	$uuids   = array_values( array_unique( $uuids ) );
	$leaving = array_fill_keys( array_diff( sn_mcp_door_passwords( $door ), $uuids ), (string) $door );
	if ( array() !== $leaving ) {
		update_option( SN_MCP_RETIRED_PASSWORDS_OPTION, $leaving + sn_mcp_retired_stored(), false );
		if ( array() !== array_diff_key( $leaving, sn_mcp_retired_stored() ) ) {
			return false;
		}
	}
	update_option( SN_MCP_DOOR_PASSWORD_OPTIONS[ $door ], 'rw' === $door ? (string) ( $uuids[0] ?? '' ) : $uuids );
	return sn_mcp_door_passwords( $door ) === $uuids;
}

/**
 * WordPress deleted an Application Password: it leaves the door that had it,
 * and needs no place on the retired list.
 *
 * @param int   $user_id Account ID.
 * @param array $item    Core's item for the deleted password.
 * @return void
 */
function sn_mcp_forget_deleted_password( $user_id, $item ) {
	unset( $user_id );
	$uuid = strtolower( (string) ( $item['uuid'] ?? '' ) );
	foreach ( array_keys( SN_MCP_DOOR_PASSWORD_OPTIONS ) as $door ) {
		$selected = sn_mcp_door_passwords( $door );
		if ( in_array( $uuid, $selected, true ) ) {
			sn_mcp_store_door_passwords( $door, array_diff( $selected, array( $uuid ) ) );
		}
	}
	$stored = sn_mcp_retired_stored();
	if ( isset( $stored[ $uuid ] ) ) {
		unset( $stored[ $uuid ] );
		update_option( SN_MCP_RETIRED_PASSWORDS_OPTION, $stored, false );
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_delete_application_password', 'sn_mcp_forget_deleted_password', 10, 2 );
}
