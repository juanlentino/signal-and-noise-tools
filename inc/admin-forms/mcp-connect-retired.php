<?php
/**
 * Settings > AI: what an MCP door does to the Application Password selected for
 * it, and the ones that left, named in that door's box
 * (inc/mcp/mcp-door-passwords.php). The words are shared by both twins; the
 * classic line is printed here, the native one by mcp_connect_retired_html().
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/mcp/mcp-door-passwords.php';

/** @return string What a door does to a password, under both pickers on both twins. */
function sn_admin_mcp_pick_note() {
	return __( 'Use a password made for this door only: once selected it stops working everywhere else on the REST API, and after it leaves the door the REST API refuses it until a door selects it again.', 'signal-and-noise-tools' );
}

/**
 * The sentence for one door, by the names the owner gave the passwords (plain
 * text, escaped by the caller), or '' when none of the current user's own
 * passwords left it. One this account cannot name is not mentioned: it can
 * only be revoked where it can be seen.
 *
 * @param string $door read or rw.
 * @return string
 */
function sn_admin_mcp_retired_text( $door ) {
	$retired = array_intersect( sn_mcp_retired_passwords(), array( (string) $door ) );
	$names   = array();
	foreach ( (array) WP_Application_Passwords::get_user_application_passwords( get_current_user_id() ) as $pw ) {
		if ( is_array( $pw ) && isset( $retired[ strtolower( (string) ( $pw['uuid'] ?? '' ) ) ] ) ) {
			$names[] = (string) ( $pw['name'] ?? '' );
		}
	}
	return array() === $names ? '' : sprintf(
		/* translators: %s: Application Password names, separated by commas. */
		__( 'No longer accepted on the REST API since leaving this door: %s. Select one again to use it, or revoke it in WordPress:', 'signal-and-noise-tools' ),
		implode( ', ', $names )
	);
}

/**
 * The classic line, with its link to the profile screen.
 *
 * @param string $door read or rw.
 * @return void
 */
function sn_admin_render_mcp_retired( $door ) {
	$text = sn_admin_mcp_retired_text( $door );
	if ( '' !== $text ) {
		echo '<p>' . esc_html( $text ) . ' <a href="' . esc_url( get_edit_profile_url() . '#application-passwords-section' ) . '">' . esc_html__( 'Your profile', 'signal-and-noise-tools' ) . '</a></p>';
	}
}
