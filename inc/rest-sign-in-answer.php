<?php
/**
 * Signal & Noise Tools: a refused REST sign-in reads the same whatever the
 * reason was.
 *
 * When core reports the refusal (its check at 90 on rest_authentication_errors),
 * the client gets one status, code and message. When it goes on with the request
 * as signed out, that is the same for every reason. The audit log keeps the
 * reason: it listens on application_password_failed_authentication.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replace core's Application Password error, and only that one: core returns
 * the very object it stored, so identity covers every reason, also one that
 * another plugin adds. A new error is returned; core's own stays as it is.
 *
 * @param WP_Error|null|true $result What the earlier checks answered.
 * @return WP_Error|null|true
 */
function snt_rest_sign_in_answer( $result ) {
	if ( ! is_wp_error( $result ) || ( $GLOBALS['wp_rest_application_password_status'] ?? null ) !== $result ) {
		return $result;
	}
	return new WP_Error(
		'rest_sign_in_refused',
		__( 'The sign-in was refused. Check the user name and the Application Password.', 'signal-and-noise-tools' ),
		array( 'status' => 401 )
	);
}
add_filter( 'rest_authentication_errors', 'snt_rest_sign_in_answer', 91 );
