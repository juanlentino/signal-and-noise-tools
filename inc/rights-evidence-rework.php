<?php
/**
 * Signal & Noise Tools: rights evidence, months the old jump rule held.
 *
 * Until 2026-12-09 a train count that moved more than 3x held its month until
 * the owner lifted it. The rule no longer holds, so a month whose every stored
 * reason is one of those is worked again: when it can be composed under the
 * credited rule, its unposted bytes and the hold are dropped, and the pass
 * that follows composes it into a new review window. The owner's own hold
 * (no stored reason) and a hold with any other reason are never touched.
 *
 * @package SignalNoiseTools
 * @since Unreleased
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** A hold reason the old jump rule wrote (inc/rights-evidence-review.php, before the credited rule). */
const SN_RIGHTS_EVIDENCE_OLD_JUMP = '/^[a-z0-9-]+ crawling\.train moved from \d+ in \d{4}-\d{2} to \d+, more than \d+x/';

/**
 * Whether a month is held by the old jump rule and nothing else.
 *
 * ponytail: an owner hold placed on a month that later gained a jump reason
 * reads the same as a rule hold. The admin offers Hold only on a month that is
 * not held, so the two cannot be stacked from the screen.
 *
 * @param string $ym YYYY-MM.
 * @return bool
 */
function sn_rights_evidence_swing_held( $ym ) {
	$reasons = array_map( 'strval', (array) ( sn_rights_evidence_hold_reasons()[ $ym ] ?? array() ) );
	return $reasons && ! preg_grep( SN_RIGHTS_EVIDENCE_OLD_JUMP, $reasons, PREG_GREP_INVERT ) && in_array( $ym, sn_rights_evidence_held( false ), true );
}

/**
 * Release every month the old jump rule held that can be composed again. A
 * month past the sensor's window, or whose read fails today, is left exactly
 * as it is: held, its stored bytes kept, tried again by the next pass.
 *
 * ponytail: the probe composes the month and the pass then composes it again,
 * two sensor reads on the one pass that releases a month. Store the probe's
 * payloads if that ever matters.
 *
 * @param int $now Unix time.
 */
function sn_rights_evidence_rework_swing_holds( $now ) {
	foreach ( sn_rights_evidence_held( false ) as $ym ) {
		if ( ! sn_rights_evidence_swing_held( $ym ) ) {
			continue;
		}
		$probe = sn_rights_evidence_compose_ym( $ym, $now );
		if ( '' !== $probe['error'] || ! $probe['payloads'] ) {
			continue;
		}
		$data = sn_rights_evidence_data();
		// Bytes composed under the old rule and never posted. What is on the ledger stays.
		$data[ $ym ] = array_filter( (array) ( $data[ $ym ] ?? array() ), static fn( $e ) => ! is_array( $e ) || '' === (string) ( $e['canonical'] ?? '' ) || '' !== (string) ( $e['ledger_path'] ?? '' ) );
		update_option( SN_RIGHTS_EVIDENCE_OPTION, $data, false );
		$reasons = sn_rights_evidence_hold_reasons();
		unset( $reasons[ $ym ] );
		update_option( 'sn_rights_evidence_hold_reasons', $reasons, false );
		update_option( 'sn_rights_evidence_hold', array_values( array_diff( sn_rights_evidence_held( false ), array( $ym ) ) ), false );
	}
}
