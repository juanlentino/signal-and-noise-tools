<?php
/**
 * Signal & Noise Tools: rights evidence, the review window and the holds.
 *
 * The first pass of a month composes and stores its records with
 * `review_until` (compose time + SN_RIGHTS_EVIDENCE_REVIEW) and posts
 * nothing; a later pass posts a composed month once its window has closed
 * (see sn_rights_evidence_window_closed()) when the month is not held. The hold list is the opt-out. Two rules hold a month
 * on their own, each with a stored reason: a compose or ledger-walk error,
 * and a per-family crawling.train that moved more than
 * SN_RIGHTS_EVIDENCE_JUMP_FACTOR times either way against the previous
 * month's posted value. The worker's 422 refusal holds too
 * (inc/rights-evidence-post-now.php). Nothing here fetches or posts.
 *
 * @package SignalNoiseTools
 * @since 20.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** How long a composed month waits before a pass may post it. */
const SN_RIGHTS_EVIDENCE_REVIEW = 3 * DAY_IN_SECONDS;

/**
 * A pass this close before review_until counts the window closed. The daily
 * pass runs at a fixed time and the window is measured from when the
 * composing pass finished, so it closed a few minutes after the third pass
 * and every month waited a fourth day (September 2026: 21:45:24 against a
 * 21:43 pass).
 */
const SN_RIGHTS_EVIDENCE_REVIEW_SLACK = HOUR_IN_SECONDS;

/** A train count that moved more than this factor either way holds the month. */
const SN_RIGHTS_EVIDENCE_JUMP_FACTOR = 3;

/** Both counts must be at least this for the jump rule to apply. */
const SN_RIGHTS_EVIDENCE_JUMP_FLOOR = 50;

/** A stored hold reason is cut to this many characters. */
const SN_RIGHTS_EVIDENCE_REASON_MAX = 300;

/**
 * Why each month was held automatically: month => reasons. A month the owner
 * held by hand has none.
 *
 * @return array<string,string[]>
 */
function sn_rights_evidence_hold_reasons() {
	$r = get_option( 'sn_rights_evidence_hold_reasons', array() );
	return is_array( $r ) ? $r : array();
}

/**
 * Put a month on the hold list, with a reason when a rule placed it, and
 * queue it in the backlog so a lift is worked even after the calendar moves on.
 *
 * @param string $ym     YYYY-MM.
 * @param string $reason Why ('' for an owner's hold); cut at SN_RIGHTS_EVIDENCE_REASON_MAX bytes.
 */
function sn_rights_evidence_hold_month( $ym, $reason = '' ) {
	$held = sn_rights_evidence_held();
	if ( ! in_array( $ym, $held, true ) ) {
		$held[] = $ym;
		update_option( 'sn_rights_evidence_hold', array_values( $held ), false );
	}
	$reason = trim( (string) $reason );
	// Cut at a byte limit without splitting a UTF-8 character.
	$reason = function_exists( 'mb_strcut' ) ? mb_strcut( $reason, 0, SN_RIGHTS_EVIDENCE_REASON_MAX, 'UTF-8' ) : substr( $reason, 0, SN_RIGHTS_EVIDENCE_REASON_MAX );
	if ( '' !== $reason ) {
		$all        = sn_rights_evidence_hold_reasons();
		$all[ $ym ] = array_values( array_unique( array_merge( (array) ( $all[ $ym ] ?? array() ), array( $reason ) ) ) );
		update_option( 'sn_rights_evidence_hold_reasons', $all, false );
	}
	sn_rights_evidence_backlog_set( array_merge( sn_rights_evidence_backlog(), array( $ym ) ) );
}

/**
 * Whether a review window has closed for a pass at $now: up to
 * SN_RIGHTS_EVIDENCE_REVIEW_SLACK before review_until counts. The one
 * comparison the pass, in_review and the words share.
 *
 * ponytail: a pass more than an hour late still slips a day; widen the slack
 * if server cron ever drifts that far.
 *
 * @param int $until review_until (0: stored before the window existed, due).
 * @param int $now   Unix time.
 * @return bool
 */
function sn_rights_evidence_window_closed( $until, $now ) {
	return $until - SN_RIGHTS_EVIDENCE_REVIEW_SLACK <= $now;
}

/**
 * Whether a month waits in its review window: something of it is composed and
 * unposted, and every such entry's review_until is still ahead. An entry with
 * no review_until (stored before the window existed) is due.
 *
 * @param string $ym  YYYY-MM.
 * @param int    $now Unix time.
 * @return bool
 */
function sn_rights_evidence_in_review( $ym, $now ) {
	$waiting = 0;
	foreach ( (array) ( sn_rights_evidence_data()[ $ym ] ?? array() ) as $e ) {
		if ( ! is_array( $e ) || '' === (string) ( $e['canonical'] ?? '' ) || '' !== (string) ( $e['ledger_path'] ?? '' ) ) {
			continue;
		}
		if ( sn_rights_evidence_window_closed( (int) ( $e['review_until'] ?? 0 ), $now ) ) {
			return false;
		}
		$waiting++;
	}
	return $waiting > 0;
}

/**
 * Months with composed, unposted bytes that are not held: month => when a
 * pass may first post one of them, the earliest review_until among its
 * unposted entries less SN_RIGHTS_EVIDENCE_REVIEW_SLACK (0 when one carries
 * none: it is due). Every consumer (the watch, the ability's in_review, the
 * admin words) reads this, so none names a later time than the pass acts on.
 *
 * @return array<string,int> Oldest month first.
 */
function sn_rights_evidence_pending() {
	$held = sn_rights_evidence_held( false );
	$out  = array();
	foreach ( sn_rights_evidence_data() as $ym => $families ) {
		if ( in_array( (string) $ym, $held, true ) ) {
			continue;
		}
		foreach ( (array) $families as $e ) {
			if ( is_array( $e ) && '' !== (string) ( $e['canonical'] ?? '' ) && '' === (string) ( $e['ledger_path'] ?? '' ) ) {
				// The earliest: each entry posts on its own window.
				// When a pass may post it: the slack hour before review_until,
				// so the watch, the ability and the admin all name the moment
				// the pass acts on (0 stays 0: due).
				$until               = max( 0, (int) ( $e['review_until'] ?? 0 ) - SN_RIGHTS_EVIDENCE_REVIEW_SLACK );
				$out[ (string) $ym ] = isset( $out[ (string) $ym ] ) ? min( $out[ (string) $ym ], $until ) : $until;
			}
		}
	}
	ksort( $out );
	return $out;
}

/**
 * When a pending month posts, in words.
 *
 * @param int $until When a pass may post it (sn_rights_evidence_pending()).
 * @param int $now   Unix time.
 * @return string
 */
function sn_rights_evidence_window_words( $until, $now ) {
	if ( $until <= $now ) {
		return 'window passed, posts at the next pass';
	}
	// The site's timezone and format (2026-10-12 audit: the one UTC stamp on Measurement).
	$when = function_exists( 'wp_date' ) ? wp_date( get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' ), $until ) : gmdate( 'Y-m-d H:i', $until ) . ' UTC';
	return sprintf( 'posts after %s (%d h left)', $when, (int) ceil( ( $until - $now ) / 3600 ) );
}

/**
 * The counts the jump rule compares, kept after the bytes leave for the ledger.
 *
 * @param array $payload A composed record.
 * @return array{reads:int,train:int,train_verified?:int}
 */
function sn_rights_evidence_summary( array $payload ) {
	$out = array(
		'reads' => (int) ( $payload['crawling']['reads'] ?? 0 ),
		'train' => (int) ( $payload['crawling']['train'] ?? 0 ),
	);
	// How much of the train count Cloudflare verified (schema 2's identity
	// block). Kept so a hold reason can say whether a move was in checked
	// crawlers or in clients that only claimed the name. Absent, not 0, on a
	// record that has no identity block, or whose month has days from before
	// the sensor recorded verification (unverifiable is not unverified).
	if ( isset( $payload['identity']['crawling']['train']['verified'] ) && 0 === (int) ( $payload['identity']['crawling']['train']['unverifiable'] ?? 0 ) ) {
		$out['train_verified'] = (int) $payload['identity']['crawling']['train']['verified'];
	}
	return $out;
}

/**
 * PURE. Did a train count move more than the factor either way, with both at
 * or above the floor? Exactly the factor is not a jump.
 *
 * @param int $prev The previous month's posted value.
 * @param int $cur  This month's.
 * @return bool
 */
function sn_rights_evidence_train_jump( $prev, $cur ) {
	$prev = (int) $prev;
	$cur  = (int) $cur;
	return $prev >= SN_RIGHTS_EVIDENCE_JUMP_FLOOR && $cur >= SN_RIGHTS_EVIDENCE_JUMP_FLOOR
		&& ( $cur > SN_RIGHTS_EVIDENCE_JUMP_FACTOR * $prev || $prev > SN_RIGHTS_EVIDENCE_JUMP_FACTOR * $cur );
}

/**
 * The jump reason for one family's freshly composed summary, '' when none:
 * only against a previous-month entry that was posted (a ledger path, not a
 * conflict) and kept a summary.
 *
 * @param string $ym      YYYY-MM being composed.
 * @param string $family  Sensor family slug.
 * @param array  $summary {reads, train}.
 * @return string
 */
function sn_rights_evidence_jump_reason( $ym, $family, array $summary ) {
	$start = strtotime( $ym . '-01T00:00:00Z' );
	if ( false === $start ) {
		return '';
	}
	$prev_ym = gmdate( 'Y-m', gmmktime( 0, 0, 0, (int) gmdate( 'n', $start ) - 1, 1, (int) gmdate( 'Y', $start ) ) );
	$prev    = sn_rights_evidence_data()[ $prev_ym ][ $family ] ?? null;
	if ( ! is_array( $prev ) || '' === (string) ( $prev['ledger_path'] ?? '' ) || 'conflict' === (string) ( $prev['status'] ?? '' ) || ! isset( $prev['summary']['train'] ) ) {
		return '';
	}
	$was = (int) $prev['summary']['train'];
	$now = (int) ( $summary['train'] ?? 0 );
	if ( ! sn_rights_evidence_train_jump( $was, $now ) ) {
		return '';
	}
	// The rule still compares the counts as collected (claimed user agent,
	// owner ruling 2026-10-01). The verified part is said beside them, so the
	// reader can tell crawlers changing from an impostor's volume changing.
	$verified = '';
	if ( isset( $summary['train_verified'] ) ) {
		$verified = isset( $prev['summary']['train_verified'] )
			? sprintf( ' (Cloudflare verified %d of %d then, %d of %d now)', (int) $prev['summary']['train_verified'], $was, (int) $summary['train_verified'], $now )
			: sprintf( ' (Cloudflare verified %d of %d now)', (int) $summary['train_verified'], $now );
	}
	return sprintf( '%s crawling.train moved from %d in %s to %d, more than %dx', $family, $was, $prev_ym, $now, SN_RIGHTS_EVIDENCE_JUMP_FACTOR ) . $verified;
}

/**
 * A worker refusal's divergences as one line.
 *
 * @param string $family    Sensor family slug.
 * @param mixed  $divergences [[block, message], ...].
 * @return string
 */
function sn_rights_evidence_refusal_reason( $family, $divergences ) {
	$parts = array();
	foreach ( (array) $divergences as $d ) {
		$d       = array_values( (array) $d );
		$parts[] = trim( (string) ( $d[0] ?? '' ) . ': ' . (string) ( $d[1] ?? '' ), ': ' );
	}
	return sprintf( 'the worker refused %s: %s', $family, $parts ? implode( '; ', $parts ) : 'no divergences given' );
}

/**
 * Months other than $current with an entry neither on the ledger nor final:
 * bytes stored and unposted (composed, unanchored), or refused and awaiting
 * recompose.
 *
 * @param string $current The last complete month, YYYY-MM.
 * @return string[]
 */
function sn_rights_evidence_stranded( $current ) {
	$out = array();
	foreach ( sn_rights_evidence_data() as $ym => $families ) {
		if ( (string) $ym === (string) $current ) {
			continue;
		}
		foreach ( (array) $families as $e ) {
			if ( is_array( $e ) && ( '' !== (string) ( $e['canonical'] ?? '' ) || 'refused' === (string) ( $e['status'] ?? '' ) ) ) { // Posting drops the bytes, and a refused entry has no path.
				$out[] = (string) $ym;
				break;
			}
		}
	}
	return $out;
}
