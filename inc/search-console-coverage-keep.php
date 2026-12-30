<?php
/**
 * Signal & Noise Tools: the index coverage map keeps Google's last answer.
 *
 * An inspection that fails says nothing about the page. The entry keeps the
 * last answer with its own `inspected_at`, and carries the failure beside it:
 * `last_error`, `last_error_message`, `last_error_at`. Never `error`: readers
 * take that key for a page Google has given no answer about.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Does this entry hold an answer from Google? PURE. */
function snt_gsc_coverage_is_answer( $e ) {
	return is_array( $e ) && ! isset( $e['error'] );
}

/** Answered inside the freshness window, and not refused since. PURE. */
function snt_gsc_coverage_is_fresh( $e, $now ) {
	return snt_gsc_coverage_is_answer( $e ) && ! isset( $e['last_error'] ) && ( (int) $now - (int) ( $e['inspected_at'] ?? 0 ) ) < SNT_GSC_COVERAGE_FRESH;
}

/**
 * The entry to store after an inspection. PURE.
 *
 * @param array|null $prev  The stored entry, when there is one.
 * @param array      $entry The new one: an answer, or a failure with `error`.
 * @return array
 */
function snt_gsc_coverage_keep( $prev, array $entry ) {
	if ( snt_gsc_coverage_is_answer( $entry ) || ! snt_gsc_coverage_is_answer( $prev ) ) {
		return $entry;
	}
	return array_merge(
		$prev,
		array_intersect_key( $entry, array_flip( array( 'kind', 'post_id', 'term_id', 'url' ) ) ),
		array(
			'last_error'         => (string) $entry['error'],
			'last_error_message' => (string) ( $entry['message'] ?? '' ),
			'last_error_at'      => (int) ( $entry['inspected_at'] ?? 0 ),
		)
	);
}

/**
 * The pages Google did not answer about when last asked: how many, and the
 * newest failure's words and time. PURE.
 *
 * @param array $entries Coverage map entries.
 * @return array{count:int,reason:string,at:int}
 */
function snt_gsc_coverage_unanswered( array $entries ) {
	$out = array( 'count' => 0, 'reason' => '', 'at' => 0 );
	foreach ( $entries as $e ) {
		if ( ! is_array( $e ) || ( ! isset( $e['error'] ) && ! isset( $e['last_error'] ) ) ) {
			continue;
		}
		++$out['count'];
		$at = (int) ( $e['last_error_at'] ?? ( $e['inspected_at'] ?? 0 ) );
		if ( '' === $out['reason'] || $at > $out['at'] ) {
			$out['at']     = $at;
			$out['reason'] = (string) ( $e['last_error_message'] ?? ( $e['message'] ?? ( $e['last_error'] ?? $e['error'] ) ) );
		}
	}
	return $out;
}

/** The Index coverage panel's sentence, or '' when every page was answered. */
function snt_gsc_coverage_unanswered_words( array $entries ) {
	$u = snt_gsc_coverage_unanswered( $entries );
	if ( 0 === $u['count'] ) {
		return '';
	}
	return sprintf(
		/* translators: 1: pages, 2: date, 3: Google's reason. */
		_n( 'Google did not answer for %1$s page on the last check (%2$s: %3$s). A page it answered about before keeps that answer in these counts.', 'Google did not answer for %1$s pages on the last check (%2$s: %3$s). A page it answered about before keeps that answer in these counts.', $u['count'], 'signal-and-noise-tools' ),
		number_format_i18n( $u['count'] ),
		gmdate( 'Y-m-d', $u['at'] ),
		rtrim( $u['reason'], ". \n" )
	);
}

/** One page's sentence when its answer is kept from an earlier check, or ''. */
function snt_gsc_coverage_kept_words( $e ) {
	if ( ! is_array( $e ) || ! isset( $e['last_error'] ) ) {
		return '';
	}
	return sprintf(
		/* translators: 1: date of the failed check, 2: Google's reason, 3: date of the answer shown. */
		__( 'Google did not answer on %1$s (%2$s). This is its answer from %3$s.', 'signal-and-noise-tools' ),
		gmdate( 'Y-m-d', (int) ( $e['last_error_at'] ?? 0 ) ),
		rtrim( (string) ( $e['last_error_message'] ?? $e['last_error'] ), ". \n" ),
		gmdate( 'Y-m-d', (int) ( $e['inspected_at'] ?? 0 ) )
	);
}
