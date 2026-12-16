<?php
/**
 * Signal & Noise Tools — `signal-noise/keyring-status`: every credential's
 * SOURCE and last VERDICT on the read door, as the `keyring` section of
 * sn-status. Never a value, never a probe; reads what the keyring resolves
 * and what "Verify all" stored.
 *
 * @package SignalNoiseTools
 * @since 15.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @param mixed $input Unused.
 * @return array<string,mixed>
 */
function snt_ability_keyring_status( $input = null ) {
	unset( $input );
	if ( ! function_exists( 'sn_keyring' ) ) {
		return array( 'state' => 'unavailable', 'rows' => array(), 'verified_at' => null );
	}
	$verdicts = function_exists( 'sn_keyring_verdicts' ) ? sn_keyring_verdicts() : array();
	$rows     = array();
	$at       = 0;
	foreach ( sn_keyring() as $id => $row ) {
		$v      = isset( $verdicts[ $id ] ) && is_array( $verdicts[ $id ] ) ? $verdicts[ $id ] : null;
		$at     = max( $at, (int) ( $v['at'] ?? 0 ) );
		$rows[] = array(
			'id'      => (string) $id,
			'group'   => (string) $row['group'],
			'source'  => sn_keyring_source( $id ),
			'set'     => '' !== sn_credential( $id ),
			'derives' => 'site' === ( $row['derive'] ?? '' ),
			'verdict' => is_array( $v ) ? (string) ( $v['status'] ?? '' ) : null,
			'detail'  => is_array( $v ) ? (string) ( $v['detail'] ?? '' ) : null,
		);
	}
	return array( 'state' => $at > 0 ? 'verified' : 'never_verified', 'rows' => $rows, 'verified_at' => $at > 0 ? $at : null, 'changes' => function_exists( 'sn_keyring_changes' ) ? sn_keyring_changes() : array() );
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/keyring-status', array(
		'label'               => 'Keyring Status',
		'description'         => 'Every credential the plugin holds (Settings › Accounts and connections), one row each: its id and group, where its value comes from (`source`: constant | site | option | empty), whether it is set, whether it derives from the site secret, and the last "Verify all" verdict with its sentence (ok | refused | error | unset | none). `changes` lists the last 50 writes to any keyring option (row, set or clear, `fp`, which code path); `fp` is an 8-hex keyed fingerprint that tells two values apart (equal values, equal fp, until the site salts are rotated) and reveals no part of either; it is empty for a clear, a switch, or a line logged before 2026-10-26. NEVER a value nor any part of one. `state: never_verified` means Verify all has not run. A `refused` sensor row names which side differs; a `none` verdict means the row has no probe and the tab that uses it is the witness. Read-only; never probes.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_keyring_status',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'state'       => array( 'type' => 'string', 'enum' => array( 'unavailable', 'never_verified', 'verified' ) ),
				'verified_at' => array( 'type' => array( 'integer', 'null' ) ),
				'rows'        => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'description' => 'id, group, source, set, derives, verdict, detail; never a value.' ) ),
				'changes'     => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'description' => 'The last 50 keyring option writes, oldest first: at, row, verb (set|clear|switch_site|switch_saved), fp (keyed fingerprint, or empty), source (keyring_save|keyring_generate|cron|rest|cli|admin|other), user; never a value nor any part of one.' ) ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
		),
	) );
} );
