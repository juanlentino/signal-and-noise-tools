<?php
/**
 * Signal & Noise Tools: the calls this plugin makes into OpenStation, each a
 * no-op while the shell is absent. The hooks and functions it consumes are
 * listed in docs/openstation-compat.md; tests/openstation-compat.php keeps it so.
 *
 * @package SignalNoiseTools
 * @since 10.43.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** True when OpenStation is active. */
function snt_os_active() {
	return function_exists( 'openstation_register_command' );
}

/** Register a Cmd+K command. */
function snt_os_register_command( $args = array() ) {
	return function_exists( 'openstation_register_command' ) ? openstation_register_command( $args ) : null;
}

/** Register a Station Home card. */
function snt_os_register_station_home_card( $slug, $args = array() ) {
	return function_exists( 'openstation_register_station_home_card' ) ? openstation_register_station_home_card( $slug, $args ) : null;
}

/** True when widgets can be registered. */
function snt_os_register_widget_available() {
	return function_exists( 'openstation_register_widget' );
}

/** Register a desktop widget. */
function snt_os_register_widget( $id, $args = array() ) {
	return function_exists( 'openstation_register_widget' ) ? openstation_register_widget( $id, $args ) : null;
}

/** True when icons can be registered. */
function snt_os_register_icon_available() {
	return function_exists( 'openstation_register_icon' );
}

/** Register a desktop icon. */
function snt_os_register_icon( $id, $args = array() ) {
	return function_exists( 'openstation_register_icon' ) ? openstation_register_icon( $id, $args ) : null;
}

/** Whether this user has the shell on; false when it is absent. */
function snt_os_is_enabled() {
	return function_exists( 'openstation_is_enabled' ) && (bool) openstation_is_enabled();
}

/** Ability name to Copilot tool name; null when the shell is absent. */
function snt_os_ai_ability_tool_name( $ability_name ) {
	return function_exists( 'openstation_ai_ability_tool_name' ) ? openstation_ai_ability_tool_name( $ability_name ) : null;
}
