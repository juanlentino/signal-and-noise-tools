<?php
/**
 * Signal & Noise Tools: app-password lifecycle rows in the audit log (2026-10-24).
 *
 * Core's wp_create_application_password, wp_update_application_password and
 * wp_delete_application_password become change rows on the account
 * (snt_audit_record_change_impl). The row keeps the password name only: never
 * the new plaintext password (the creation callback takes two arguments, so it
 * is never passed in), the hash, the uuid or the last IP. An app password on an
 * administrator account is high: it signs in past 2FA. These fire after
 * authentication has settled, so asking who made the change is safe here.
 * Sign-in counts and refusals: inc/audit-log-app-passwords.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The password name, up to 100 bytes and cut between characters; never
 * anything else from the item.
 *
 * @param array $item Core's app-password item.
 * @return string
 */
function snt_audit_app_pw_name( $item ) {
	return is_array( $item ) ? mb_strcut( (string) ( $item['name'] ?? '' ), 0, 100, 'UTF-8' ) : '';
}

/**
 * Created. Two arguments only: the new plaintext password is never passed in.
 *
 * @param int   $user_id Account ID.
 * @param array $item    The new item.
 */
function snt_audit_app_pw_created_cb( $user_id, $item ) {
	$user = get_userdata( (int) $user_id );
	$high = $user && in_array( 'administrator', (array) $user->roles, true );
	snt_audit_record_change_impl( 'app_password_created', snt_audit_change_login( $user_id ), snt_audit_app_pw_name( $item ), $high );
}
add_action( 'wp_create_application_password', 'snt_audit_app_pw_created_cb', 10, 2 );

/**
 * Note which passwords a write is about to rename. Core stores the list when a
 * name changes, and also for the daily "last used" stamp while it is still
 * deciding who is signed in: only the names are compared here, and nothing
 * asks for the current user.
 *
 * @param int    $meta_id   Meta row ID.
 * @param int    $user_id   Account ID.
 * @param string $meta_key  Meta key.
 * @param mixed  $passwords The list about to be stored.
 */
function snt_audit_app_pw_renaming_cb( $meta_id, $user_id, $meta_key, $passwords ) {
	if ( '_application_passwords' !== $meta_key ) {
		return;
	}
	$before = array_column( (array) get_user_meta( (int) $user_id, $meta_key, true ), 'name', 'uuid' );
	foreach ( array_column( (array) $passwords, 'name', 'uuid' ) as $uuid => $name ) {
		if ( isset( $before[ $uuid ] ) && $before[ $uuid ] !== $name ) {
			$GLOBALS['snt_audit_app_pw_renamed'][ $uuid ] = true;
		}
	}
}
add_action( 'update_user_meta', 'snt_audit_app_pw_renaming_cb', 10, 4 );

/**
 * Renamed (core updates only the name). Core fires this for a save with the
 * same name too; a row is made only when the stored name changed.
 *
 * @param int   $user_id Account ID.
 * @param array $item    The item after the update.
 */
function snt_audit_app_pw_updated_cb( $user_id, $item ) {
	$uuid = (string) ( $item['uuid'] ?? '' );
	if ( empty( $GLOBALS['snt_audit_app_pw_renamed'][ $uuid ] ) ) {
		return;
	}
	unset( $GLOBALS['snt_audit_app_pw_renamed'][ $uuid ] );
	snt_audit_record_change_impl( 'app_password_updated', snt_audit_change_login( $user_id ), snt_audit_app_pw_name( $item ) );
}
add_action( 'wp_update_application_password', 'snt_audit_app_pw_updated_cb', 10, 2 );

/**
 * Revoked.
 *
 * @param int   $user_id Account ID.
 * @param array $item    The deleted item.
 */
function snt_audit_app_pw_revoked_cb( $user_id, $item ) {
	snt_audit_record_change_impl( 'app_password_revoked', snt_audit_change_login( $user_id ), snt_audit_app_pw_name( $item ) );
}
add_action( 'wp_delete_application_password', 'snt_audit_app_pw_revoked_cb', 10, 2 );
