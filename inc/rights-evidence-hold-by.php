<?php
/**
 * Signal & Noise Tools: rights evidence, who placed a hold.
 *
 * Each held month is marked in `sn_rights_evidence_hold_by`: `owner` (Hold on
 * Machine Readers, no reason), `worker` (the worker refused a record: the
 * bytes were wrong) or `rule` (a compose fault: the read was). Only a rule's
 * hold clears itself, when a later pass composes the month completely
 * (sn_rights_evidence_compose_for_review()). The owner's and the worker's
 * stay until the owner lifts them. The strongest mark wins, whichever came
 * first.
 *
 * A hold stored before holds were marked is the rule's when every reason it
 * carries is one the old jump rule wrote (that rule held a month for a train
 * count that moved more than 3x; it holds nothing now), and the owner's
 * otherwise.
 *
 * @package SignalNoiseTools
 * @since Unreleased
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Who can place a hold, weakest first. */
const SN_RIGHTS_EVIDENCE_HOLD_BY = array( 'rule', 'worker', 'owner' );

/** A hold reason the old jump rule wrote. */
const SN_RIGHTS_EVIDENCE_OLD_JUMP = '/^[a-z0-9-]+ crawling\.train moved from \d+ in \d{4}-\d{2} to \d+, more than \d+x/';

/**
 * Who placed a month's hold: rule, worker or owner; '' when it is not held.
 *
 * @param string $ym YYYY-MM.
 * @return string
 */
function sn_rights_evidence_hold_by( $ym ) {
	if ( ! in_array( $ym, sn_rights_evidence_held( false ), true ) ) {
		return '';
	}
	$by = ( (array) get_option( 'sn_rights_evidence_hold_by', array() ) )[ $ym ] ?? '';
	if ( in_array( $by, SN_RIGHTS_EVIDENCE_HOLD_BY, true ) ) {
		return $by;
	}
	$reasons = array_map( 'strval', (array) ( sn_rights_evidence_hold_reasons()[ $ym ] ?? array() ) );
	return $reasons && ! preg_grep( SN_RIGHTS_EVIDENCE_OLD_JUMP, $reasons, PREG_GREP_INVERT ) ? 'rule' : 'owner';
}

/**
 * Mark who holds a month: the stronger of who held it already and $by.
 *
 * @param string $ym  YYYY-MM.
 * @param string $was sn_rights_evidence_hold_by() before this hold was placed.
 * @param string $by  rule, worker or owner.
 */
function sn_rights_evidence_hold_mark( $ym, $was, $by ) {
	$rank        = array_flip( SN_RIGHTS_EVIDENCE_HOLD_BY );
	$all         = (array) get_option( 'sn_rights_evidence_hold_by', array() );
	$all[ $ym ]  = ( $rank[ $was ] ?? -1 ) > ( $rank[ $by ] ?? -1 ) ? $was : $by;
	update_option( 'sn_rights_evidence_hold_by', $all, false );
}

/**
 * Take a month off the hold, with its reasons and its mark. The owner's Lift
 * and the pass that clears a rule's hold both end here.
 *
 * @param string $ym YYYY-MM.
 */
function sn_rights_evidence_release_hold( $ym ) {
	update_option( 'sn_rights_evidence_hold', array_values( array_diff( sn_rights_evidence_held( false ), array( $ym ) ) ), false );
	foreach ( array( 'sn_rights_evidence_hold_reasons', 'sn_rights_evidence_hold_by' ) as $option ) {
		$all = (array) get_option( $option, array() );
		unset( $all[ $ym ] );
		update_option( $option, $all, false );
	}
}
