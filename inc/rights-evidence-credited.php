<?php
/**
 * Signal & Noise Tools: rights evidence, credited train reads and the swing.
 *
 * A record keeps crawling.train by claimed user agent (the worker checks it
 * against the identity block) and carries crawling.train_credited beside it:
 * the same reads less the impostors, by the one credit ladder Machine Readers
 * uses (inc/machine-readers-basis-ladder.php). The more-than-3x rule compares
 * credited counts and holds nothing: a swing that survives crediting is
 * written into the record as crawling.train_swing and the month posts when
 * its review window ends (owner ruling 2026-12-09). A read that does not cover
 * the month is the one thing that holds: sn_rights_evidence_read_fault().
 *
 * @package SignalNoiseTools
 * @since Unreleased
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What train_credited leaves out, said in every record that carries it. */
const SN_RIGHTS_EVIDENCE_CREDITED_NOTE = 'crawling.train_credited is crawling.train less the reads the sensor could check that failed the check: a crawler Cloudflare verifies that it did not verify, a client outside the vendor\'s own networks, or a network that sent %d or more vendors\' crawler names with none verified. Reads that could not be checked stay credited.';

/**
 * PURE. A family's credited train reads in a month.
 *
 * @param string     $family Sensor family slug.
 * @param array      $month  {start, end}.
 * @param array      $rows   The read's aggregate rows, unfiltered.
 * @param array|null $ctx    snt_mr_credit_context() of the whole read; null builds it from $rows.
 * @return int
 */
function sn_rights_evidence_train_credited( $family, array $month, array $rows, $ctx = null ) {
	$ctx   = null === $ctx ? snt_mr_credit_context( $rows ) : $ctx;
	$train = 0;
	foreach ( $rows as $row ) {
		$day = (string) ( $row['day'] ?? '' );
		if ( (string) ( $row['family'] ?? '' ) === $family && $day >= $month['start'] && $day <= $month['end']
			&& 'train' === sn_rights_evidence_purpose_key( (string) ( $row['purpose'] ?? '' ) ) && snt_mr_is_credited( $row, $ctx ) ) {
			$train += max( 0, (int) ( $row['hits'] ?? 0 ) );
		}
	}
	return $train;
}

/**
 * Why a composed record's reads do not cover its month, '' when they do. Such
 * a record is never stored or posted: the caller returns this as the compose
 * error, which holds the month with it.
 *
 * @param array $payload A composed record.
 * @return string
 */
function sn_rights_evidence_read_fault( array $payload ) {
	if ( empty( $payload['crawling']['complete'] ) ) {
		return sprintf( 'sensor: the aggregate read was truncated before %s ended; a month whose read is incomplete is not posted', $payload['month'] );
	}
	foreach ( array( 'rights_reads', 'retrieval_reads', 'unlabelled_reads' ) as $block ) {
		if ( empty( $payload[ $block ]['complete'] ) ) {
			return sprintf( 'sensor rights stream: the %s read was truncated inside %s; a month whose read is incomplete is not posted', $payload['family'], $payload['month'] );
		}
	}
	return '';
}

/**
 * The previous month's credited train count, re-read from the sensor, for a
 * record posted before the count was kept. Null when the month has left the
 * sensor's window or the read does not cover it.
 *
 * ponytail: the re-read builds its credit context over its own, longer
 * window, so a network can be a rotator there and not in the month's own
 * read. Store the count at compose time (done from now on) is the fix.
 *
 * @param string     $family Sensor family slug.
 * @param array      $prev   {start, end, ts} of the previous month.
 * @param int        $now    Unix time.
 * @param array|null $read   The re-read, fetched once per compose (by reference).
 * @return int|null
 */
function sn_rights_evidence_reread_credited( $family, array $prev, $now, &$read ) {
	if ( null === $read ) {
		$read = array();
		$got  = sn_rights_evidence_in_window( $prev['ts'], $now ) ? snt_mr_fetch( sn_rights_evidence_read_days( $prev['start'], $now ) ) : array();
		$rows = (array) ( $got['rows'] ?? array() );
		// Oldest first: a truncated read covers the month only when it reaches a later day.
		if ( ! empty( $got['ok'] ) && ( empty( $got['truncated'] ) || max( array_merge( array( '' ), array_column( $rows, 'day' ) ) ) > $prev['end'] ) ) {
			$read = array( 'rows' => $rows, 'ctx' => snt_mr_credit_context( $rows ) );
		}
	}
	return $read ? sn_rights_evidence_train_credited( $family, $prev, $read['rows'], $read['ctx'] ) : null;
}

/**
 * The swing for one family, '' when none: its train count against the
 * previous month's posted record, credited against credited. A previous
 * record that kept no credited count is re-read from the sensor; when that
 * cannot be done the claimed counts are compared, and the sentence says so.
 *
 * @param string     $family   Sensor family slug.
 * @param string     $ym       YYYY-MM being composed.
 * @param int        $claimed  This month's crawling.train.
 * @param int        $credited This month's crawling.train_credited.
 * @param int        $now      Unix time.
 * @param array|null $read     The previous month's re-read (by reference, see above).
 * @return string
 */
function sn_rights_evidence_swing( $family, $ym, $claimed, $credited, $now, &$read ) {
	$prev_ym     = gmdate( 'Y-m', (int) strtotime( $ym . '-01T00:00:00Z -1 month' ) );
	list( $prev ) = sn_rights_evidence_ym_month( $prev_ym, $now );
	$posted      = sn_rights_evidence_data()[ $prev_ym ][ $family ] ?? null;
	if ( null === $prev || ! is_array( $posted ) || '' === (string) ( $posted['ledger_path'] ?? '' ) || 'conflict' === (string) ( $posted['status'] ?? '' ) || ! isset( $posted['summary']['train'] ) ) {
		return '';
	}
	$basis = 'credited';
	$cur   = (int) $credited;
	$note  = '';
	$was   = $posted['summary']['train_credited'] ?? null;
	if ( null === $was ) {
		$was  = sn_rights_evidence_reread_credited( $family, $prev, $now, $read );
		$note = sprintf( '; the %s count was re-read from the sensor, its record carries the claimed count %d', $prev_ym, (int) $posted['summary']['train'] );
	}
	if ( null === $was ) {
		$basis = 'claimed';
		$cur   = (int) $claimed;
		$was   = (int) $posted['summary']['train'];
		$note  = sprintf( '; no credited count for %s was kept or could be re-read, so the claimed counts are compared', $prev_ym );
	}
	if ( ! sn_rights_evidence_train_jump( (int) $was, $cur ) ) {
		return '';
	}
	return sprintf( '%s %s crawling.train moved from %d in %s to %d, more than %dx', $family, $basis, (int) $was, $prev_ym, $cur, SN_RIGHTS_EVIDENCE_JUMP_FACTOR ) . $note;
}

/**
 * A composed record with its credited train count, what that count leaves
 * out, and the swing when there is one. crawling.train, the identity triple
 * and the schema are untouched: the worker checks all three.
 *
 * @param array      $payload From sn_rights_evidence_compose().
 * @param array      $month   {month, start, end}.
 * @param array      $rows    The month's aggregate rows, unfiltered.
 * @param array      $ctx     snt_mr_credit_context( $rows ).
 * @param int        $now     Unix time.
 * @param array|null $read    The previous month's re-read (by reference).
 * @return array
 */
function sn_rights_evidence_with_credited( array $payload, array $month, array $rows, array $ctx, $now, &$read ) {
	$family   = (string) $payload['family'];
	$credited = sn_rights_evidence_train_credited( $family, $month, $rows, $ctx );
	$swing    = sn_rights_evidence_swing( $family, $month['month'], (int) $payload['crawling']['train'], $credited, $now, $read );
	$payload['crawling']['train_credited'] = $credited;
	$payload['identity']['credited']       = sprintf( SN_RIGHTS_EVIDENCE_CREDITED_NOTE, SN_MR_ROTATOR_MIN_AGENTS );
	if ( '' !== $swing ) {
		$payload['crawling']['train_swing'] = $swing;
	}
	return $payload;
}
