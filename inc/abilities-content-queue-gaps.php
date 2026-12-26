<?php
/**
 * Signal & Noise Tools: the content queue's planned gaps (split from
 * inc/abilities-content-queue.php, 2026-10-12): the gaps the owner marked
 * planned (option sn_content_queue_planned_gaps, written by
 * POST signal-noise/v1/desktop/queue-gap-planned).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gaps the owner marked planned (2026-10-10: the holidays are on purpose). */
const SN_CONTENT_QUEUE_PLANNED_OPT = 'sn_content_queue_planned_gaps';

/**
 * The planned gaps, as "from|to" (Y-m-d), newest last, at most 20.
 *
 * @return string[]
 */
function sn_content_queue_planned_gaps() {
	$v = get_option( SN_CONTENT_QUEUE_PLANNED_OPT, array() );
	return array_values( array_filter( (array) $v, static fn( $k ) => is_string( $k ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}\|\d{4}-\d{2}-\d{2}\z/', $k ) ) );
}

/**
 * Marks one gap planned.
 *
 * @param string $from First empty day, Y-m-d.
 * @param string $to   Last empty day, Y-m-d.
 * @return bool False on a malformed range.
 */
function sn_content_queue_mark_planned( $from, $to ) {
	$from = (string) $from;
	$to   = (string) $to;
	$day = static function ( $d ) {
		return 1 === preg_match( '/^(\d{4})-(\d{2})-(\d{2})\z/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	};
	if ( ! $day( $from ) || ! $day( $to ) || $from > $to ) {
		return false;
	}
	$keep   = array_values( array_diff( sn_content_queue_planned_gaps(), array( $from . '|' . $to ) ) );
	$keep[] = $from . '|' . $to;
	update_option( SN_CONTENT_QUEUE_PLANNED_OPT, array_slice( $keep, -20 ), false );
	return true;
}

add_action( 'rest_api_init', static function () {
	register_rest_route( 'signal-noise/v1', '/desktop/queue-gap-planned', array(
		'methods'             => 'POST',
		'callback'            => static function ( WP_REST_Request $req ) {
			if ( ! sn_content_queue_mark_planned( $req->get_param( 'from' ), $req->get_param( 'to' ) ) ) {
				return new WP_Error( 'rest_invalid_param', 'from and to must be Y-m-d days, from first.', array( 'status' => 400 ) );
			}
			return rest_ensure_response( array( 'ok' => true ) );
		},
		'permission_callback' => function () {
			return current_user_can( 'manage_options' );
		},
		'args'                => array(
			'from' => array( 'type' => 'string', 'required' => true ),
			'to'   => array( 'type' => 'string', 'required' => true ),
		),
	) );
} );
