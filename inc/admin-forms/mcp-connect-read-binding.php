<?php
/**
 * Settings > AI (AI > MCP Clients until 2026-11): the Application Passwords
 * selected for the read door. Twin of apps/sn-dashboard/parts/leaves/
 * ai-mcp-connect-read-binding.php: same state, fields, action and words.
 *
 * The door accepts the ticked ones and refuses every other one
 * (inc/mcp/mcp-read-binding.php); each works only on /mcp and the read door's
 * tools (inc/mcp/mcp-rw-credential-scope.php). The write door's bound password
 * is left out of the list: each door's scope refuses the other door's routes.
 *
 * @package SignalNoise
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/mcp/mcp-read-binding.php';

/**
 * The read door's selection, shared by both twins: one row per password that
 * can be ticked. A selected one that this account cannot name keeps a row, so
 * it can be unticked.
 *
 * @return array{rows:array<int,array{uuid:string,name:string,label:string,selected:bool}>,selected:int,off:bool}
 */
function sn_admin_mcp_read_binding_state() {
	$selected = sn_mcp_door_passwords( 'read' );
	$refused  = sn_mcp_read_unselected_uses();
	$rw_bound = sn_mcp_rw_bound_uuid();
	$rows     = array();
	foreach ( (array) WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) as $pw ) {
		$uuid = is_array( $pw ) ? strtolower( (string) ( $pw['uuid'] ?? '' ) ) : '';
		if ( '' !== $uuid && $uuid !== $rw_bound ) {
			$rows[] = array( 'uuid' => $uuid, 'name' => (string) ( $pw['name'] ?? '' ), 'label' => sn_admin_mcp_read_row_label( $pw, (int) ( $refused[ $uuid ] ?? 0 ) ), 'selected' => in_array( $uuid, $selected, true ) );
		}
	}
	foreach ( array_diff( $selected, array_column( $rows, 'uuid' ) ) as $uuid ) {
		$unknown = __( 'one this screen can’t find (revoked, or another user’s)', 'signal-and-noise-tools' );
		$rows[]  = array( 'uuid' => $uuid, 'name' => $unknown, 'label' => $unknown, 'selected' => true );
	}
	return array(
		'rows'     => $rows,
		'selected' => count( $selected ),
		'off'      => function_exists( 'sn_mcp_read_kill_switch_engaged' ) && sn_mcp_read_kill_switch_engaged(),
	);
}

/**
 * One password's label: the owner's name for it, its age, WordPress's own last
 * use, and when this door last refused it (plain text, escaped by the caller).
 *
 * @param array $pw         Core's item.
 * @param int   $refused_at When the read door last refused it, 0 for never.
 * @return string
 */
function sn_admin_mcp_read_row_label( array $pw, $refused_at ) {
	$now   = time();
	$parts = array( (string) ( $pw['name'] ?? '' ) );
	if ( ! empty( $pw['created'] ) ) {
		/* translators: %s: relative time. */
		$parts[] = sprintf( __( 'created %s ago', 'signal-and-noise-tools' ), human_time_diff( (int) $pw['created'], $now ) );
	}
	/* translators: %s: relative time. */
	$parts[] = empty( $pw['last_used'] ) ? __( 'never used', 'signal-and-noise-tools' ) : sprintf( __( 'last used %s ago', 'signal-and-noise-tools' ), human_time_diff( (int) $pw['last_used'], $now ) );
	if ( $refused_at > 0 ) {
		/* translators: %s: relative time. */
		$parts[] = sprintf( __( 'refused on this door %s ago', 'signal-and-noise-tools' ), human_time_diff( $refused_at, $now ) );
	}
	return implode( ', ', $parts );
}

/**
 * The status line, in the same words on both twins (plain text, escaped by the caller).
 *
 * @param array $s From sn_admin_mcp_read_binding_state().
 * @return string
 */
function sn_admin_mcp_read_binding_status( array $s ) {
	if ( 0 === $s['selected'] ) {
		return __( 'None selected: the read door refuses every Application Password. Tick the ones your clients sign in with, then save.', 'signal-and-noise-tools' );
	}
	$names = array_column( array_filter( $s['rows'], static fn( $row ) => $row['selected'] ), 'name' );
	/* translators: %s: Application Password names, separated by commas. */
	return sprintf( __( 'Selected: %s. The read door refuses every other Application Password, and these work only on /mcp and the read door\'s tools.', 'signal-and-noise-tools' ), implode( ', ', $names ) );
}

/** @return string The connect step between creating a password and using it, on both twins; a link to Settings › AI follows. */
function sn_admin_mcp_select_step() {
	return __( 'Select it for the read door, or bind it to the write door. A door refuses every Application Password that is not its own, so do this before you give it to a client:', 'signal-and-noise-tools' );
}

/** @return string The question both twins ask before the door is cleared. */
function sn_admin_mcp_read_unselect_question() {
	return __( 'Unselect every Application Password of the read door? The door refuses all of them, and the REST API no longer accepts the ones it had.', 'signal-and-noise-tools' );
}

/**
 * The classic form, painted in the MCP doors box of Settings > AI.
 */
function sn_admin_render_mcp_read_binding() {
	$s = sn_admin_mcp_read_binding_state();
	echo '<p class="sn-callout-h">' . esc_html__( 'Read-door Application Passwords', 'signal-and-noise-tools' ) . '</p>';
	if ( $s['off'] ) {
		echo '<p><strong>' . esc_html__( 'The read door is off.', 'signal-and-noise-tools' ) . '</strong> ' . esc_html__( 'Selecting an Application Password does not open it while it is off.', 'signal-and-noise-tools' ) . '</p>';
	}
	echo '<p>' . esc_html( sn_admin_mcp_read_binding_status( $s ) ) . '</p>';
	sn_admin_render_mcp_retired( 'read' );
	if ( empty( $s['rows'] ) ) {
		echo '<p>' . esc_html__( 'You have no other Application Password to select: create one under your profile first.', 'signal-and-noise-tools' ) . ' <a href="' . esc_url( get_edit_profile_url() . '#application-passwords-section' ) . '">' . esc_html__( 'Your profile', 'signal-and-noise-tools' ) . '</a></p>';
		return;
	}
	echo '<form method="post" action="' . esc_url( sn_admin_post_url() ) . '">';
	wp_nonce_field( 'sn_bind_mcp_read_credential' );
	echo '<input type="hidden" name="action" value="sn_bind_mcp_read_credential">';
	echo '<fieldset class="sn-field"><legend class="sn-field-label">' . esc_html__( 'Application Passwords', 'signal-and-noise-tools' ) . '</legend>';
	foreach ( $s['rows'] as $row ) {
		echo '<label class="snt-checkbox-row"><input type="checkbox" name="sn_mcp_read_uuids[' . esc_attr( $row['uuid'] ) . ']" value="1"' . checked( $row['selected'], true, false ) . '> ' . esc_html( $row['label'] ) . '</label>';
	}
	echo '<p class="sn-field-helper">' . esc_html( __( 'Your profile\'s Application Passwords, minus the write door\'s: each door needs its own.', 'signal-and-noise-tools' ) . ' ' . sn_admin_mcp_pick_note() ) . '</p></fieldset>';
	echo '<div class="sn-fieldset-actions"><button type="submit" class="button button-primary">' . esc_html__( 'Save read-door passwords', 'signal-and-noise-tools' ) . '</button>';
	if ( $s['selected'] > 0 ) {
		echo ' <button type="submit" form="sn-mcp-read-unbind" class="button button-link-delete" data-snt-confirm="' . esc_attr( sn_admin_mcp_read_unselect_question() ) . '" data-snt-confirm-danger="1">' . esc_html__( 'Unselect all', 'signal-and-noise-tools' ) . '</button>';
	}
	echo '</div></form>';
	if ( $s['selected'] > 0 ) {
		echo '<form id="sn-mcp-read-unbind" method="post" action="' . esc_url( sn_admin_post_url() ) . '" hidden>';
		wp_nonce_field( 'sn_bind_mcp_read_credential', '_wpnonce', true, true );
		echo '<input type="hidden" name="action" value="sn_bind_mcp_read_credential"><input type="hidden" name="sn_mcp_read_unbind" value="1"></form>';
	}
}
