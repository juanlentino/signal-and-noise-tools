<?php
/**
 * Signal & Noise Tools: the signed record follows a Scheduled block.
 *
 * A record holds what a visitor can read when it is made, so a block's text is
 * in it only while the block is open. A block opens or closes without a save;
 * this file notices, and the sender (sn_prov_reconcile_post()) then records the
 * page as it reads now, as the next version.
 *
 * Only a post that contains the block is ever looked at here.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Does the newest record say something else than the page, because a Scheduled
 * block opened or closed? Only the body is compared: nothing else follows the
 * clock.
 *
 * @param WP_Post|object $post
 * @return bool
 */
function sn_prov_schedule_moved( $post ) {
	$raw = (string) ( $post->post_content ?? '' );
	if ( ! str_contains( $raw, 'signal-noise/scheduled' ) || ! sn_prov_active() || '' === sn_prov_subject_kind( $post ) ) {
		return false;
	}
	$chain = sn_prov_get_chain( $post->ID );
	$head  = $chain ? end( $chain ) : array();
	return (int) ( $head['version'] ?? 0 ) >= 1
		&& (string) ( $head['payload']['content'] ?? '' ) !== sn_prov_normalize_v2( sn_scheduled_visible_content( $raw ) );
}

/**
 * Every five minutes, with the schedule's own check: send for each public
 * subject whose block opened or closed. A post still in its settle window is
 * left to its own dispatch, so an editing pass is not cut short.
 */
function sn_prov_schedule_tick() {
	$posts = get_posts( array(
		'post_type'      => sn_prov_subject_post_types(),
		'post_status'    => 'publish',
		'has_password'   => false,
		'numberposts'    => -1,
		's'              => 'signal-noise/scheduled',
		'sentence'       => true,
		'search_columns' => array( 'post_content' ),
	) );
	foreach ( $posts as $post ) {
		if ( sn_prov_schedule_moved( $post ) && ! sn_prov_is_settling( $post->ID ) ) {
			sn_prov_reconcile_post( $post->ID );
		}
	}
}
add_action( 'sn_schedule_reconcile', 'sn_prov_schedule_tick', 20 );
