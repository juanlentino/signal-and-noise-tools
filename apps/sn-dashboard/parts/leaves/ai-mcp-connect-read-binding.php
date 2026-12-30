<?php
/**
 * Settings > AI (AI > MCP Clients until 2026-11): the Application Passwords
 * selected for the read door, the native twin of
 * inc/admin-forms/mcp-connect-read-binding.php (same state, words, fields
 * `sn_mcp_read_uuids[<uuid>]` and action `bind_mcp_read_credential`).
 *
 * @package SignalNoise
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The read door's section. Each box has its own field name: `<os-form>` keeps
 * one value per name, so a repeated `[]` name would arrive as one password.
 *
 * @return string
 */
function mcp_connect_read_binding_html() {
	$s      = \sn_admin_mcp_read_binding_state();
	$title  = __( 'Read door', 'signal-and-noise-tools' );
	$lede   = __( 'Whether it answers, and which Application Passwords may call it', 'signal-and-noise-tools' );
	$status = function_exists( __NAMESPACE__ . '\\switches_door_html' ) ? switches_door_html( 'read' ) : '';
	if ( $s['off'] ) {
		$status .= \snt_kit_notice( 'warn', '<b>' . \snt_kit_esc( __( 'The read door is off.', 'signal-and-noise-tools' ) ) . '</b> ' . \snt_kit_esc( __( 'Selecting an Application Password does not open it while it is off.', 'signal-and-noise-tools' ) ) );
	}
	$line    = \snt_kit_esc( \sn_admin_mcp_read_binding_status( $s ) );
	$status .= 0 === $s['selected'] ? \snt_kit_notice( 'warn', $line ) : '<p class="snt-prose">' . $line . '</p>';
	$status .= mcp_connect_retired_html( 'read' );

	if ( empty( $s['rows'] ) ) {
		$profile = get_edit_profile_url() . '#application-passwords-section';
		return \snt_kit_section( $title, $status . '<p class="snt-prose">' . \snt_kit_esc( __( 'You have no other Application Password to select: create one under your profile first.', 'signal-and-noise-tools' ) ) . ' ' . \snt_kit_door( __( 'Your profile', 'signal-and-noise-tools' ), $profile ) . '</p>', $lede );
	}

	$heading = __( 'Application Passwords', 'signal-and-noise-tools' );
	$boxes   = '';
	foreach ( $s['rows'] as $row ) {
		$boxes .= \snt_kit_field( 'checkbox', 'sn_mcp_read_uuids[' . $row['uuid'] . ']', $row['label'], $row['selected'], array( 'value' => '1' ) );
	}
	$group  = \snt_kit_tag( 'div', array( 'class' => 'snt-field-static', 'role' => 'group', 'aria-label' => $heading ), '<span class="snt-field-static__k">' . \snt_kit_esc( $heading ) . '</span><os-stack gap="8" padding="0">' . $boxes . '</os-stack><span class="snt-field-static__hint">' . \snt_kit_esc( __( 'Your profile\'s Application Passwords, minus the write door\'s: each door needs its own.', 'signal-and-noise-tools' ) . ' ' . \sn_admin_mcp_pick_note() ) . '</span>' );
	$button = static fn( $label, $variant ) => \snt_kit_tag( 'os-button', array( 'variant' => $variant, 'data-snt-form-submit' => true ), \snt_kit_esc( $label ) );
	$save   = __( 'Save read-door passwords', 'signal-and-noise-tools' );
	$form   = \snt_kit_form( 'bind_mcp_read_credential', $group . \snt_kit_tag( 'os-cluster', array( 'class' => 'snt-save-row', 'gap' => '8' ), $button( $save, 'primary' ) ), array( 'submit' => $save, 'class' => 'snt-form--saves-inline', 'columns' => '1' ) );
	if ( $s['selected'] > 0 ) {
		$all  = __( 'Unselect all', 'signal-and-noise-tools' );
		$form = \snt_kit_tag( 'div', array( 'class' => 'snt-bind-row' ), $form . \snt_kit_form(
			'bind_mcp_read_credential',
			$button( $all, 'danger' ),
			array(
				'submit'  => $all,
				'class'   => 'snt-form--saves-inline',
				'hidden'  => array( 'sn_mcp_read_unbind' => '1' ),
				'confirm' => \sn_admin_mcp_read_unselect_question(),
				'danger'  => true,
			)
		) );
	}
	return \snt_kit_section( $title, $status . $form, $lede );
}
