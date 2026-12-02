<?php
/**
 * Signal & Noise Tools: the morning brief's watch section and its HTML part.
 *
 * A watch note used to be pasted into the paragraph verbatim, so the index_gap
 * watch arrived as one run-on sentence of raw Search Console URLs. Now a ripe
 * index_gap watch carries the ranked indexing request list (the one in
 * Integrity › Reports) as rows, and every watch renders as its own block: one
 * line per page in the text part, one list item with a short Inspect link in
 * the HTML part. A note with any other URL gets the shared link treatment
 * (inc/mail-text.php). Pure apart from the reads in the collector.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/morning-brief-pointers.php';

/**
 * Attach the ranked request list to a ripe index_gap watch. Stored reads only
 * (sn_indexing_report() never inspects or pings), so a cron send spends no quota.
 *
 * @param array $watches Ripe watch rows.
 * @return array
 */
function snt_morning_brief_watch_rows( array $watches ) {
	foreach ( $watches as $k => $w ) {
		// What an agent found about this state (inc/watch-remedies.php), if anything.
		$finding = function_exists( 'snt_watch_finding' ) ? snt_watch_finding( (array) $w ) : null;
		if ( null !== $finding ) {
			$watches[ $k ]['finding'] = $finding;
		}
		if ( 'index_gap' !== ( $w['id'] ?? '' ) || ! function_exists( 'sn_indexing_report' ) ) {
			continue;
		}
		// The brief always sends: a failing report leaves the watch's own note.
		try {
			$report = sn_indexing_report();
		} catch ( \Throwable $e ) {
			$report = null;
		}
		if ( ! is_array( $report ) ) {
			continue;
		}
		$bing = function_exists( 'sn_bing_url_info_data' ) ? (array) sn_bing_url_info_data() : array();
		$rows = array();
		// 2026-10-31: a row the owner marked requested, not crawled since, waits quietly.
		$cov   = function_exists( 'snt_gsc_coverage_data' ) ? snt_gsc_coverage_data() : null;
		$quiet = function_exists( 'snt_gsc_quiet_paths' ) ? snt_gsc_quiet_paths( is_array( $cov ) ? (array) ( $cov['entries'] ?? array() ) : array(), snt_gsc_requested_marks(), time() ) : array();
		$held  = 0;
		foreach ( (array) ( $report['request_list'] ?? array() ) as $r ) {
			$path   = (string) ( $r['path'] ?? '' );
			if ( in_array( $path, $quiet, true ) ) {
				++$held;
				continue;
			}
			$label  = function_exists( 'sn_bing_url_info_label' ) ? sn_bing_url_info_label( $bing[ $path ] ?? null ) : null;
			$rows[] = array(
				'path'           => $path,
				'coverage_state' => (string) ( $r['coverage_state'] ?? '' ),
				'days'           => (int) ( $r['days'] ?? 0 ),
				'inspect_url'    => (string) ( $r['inspect_url'] ?? '' ),
				'bing'           => null === $label ? 'Bing not read yet' : (string) $label,
			);
		}
		$watches[ $k ]['rows']       = $rows;
		$watches[ $k ]['rows_total'] = (int) ( $report['request_total'] ?? count( $rows ) + $held ) - $held;
	}
	return $watches;
}

/**
 * The words around a watch: heading, the lead-in to its rows, the closing line.
 *
 * @param array $w A ripe watch.
 * `read` is the human pointer, `screen` the admin leaf as a link, `agents`
 * the tool slugs kept out of the human lines (inc/morning-brief-summary.php).
 *
 * @return array{head:string,lead:string,close:string,read:string,screen:array|null,agents:string}
 */
function snt_morning_brief_watch_words( array $w ) {
	$rows  = (array) ( $w['rows'] ?? array() );
	$total = max( count( $rows ), (int) ( $w['rows_total'] ?? 0 ) );
	$days  = defined( 'SNT_INDEXING_REQUEST_DAYS' ) ? SNT_INDEXING_REQUEST_DAYS : 7;
	$lead  = sprintf( '%d %s on the indexing request list in Integrity › Reports, not indexed %d or more days after publish', $total, 1 === $total ? 'page is' : 'pages are', $days );
	$lead .= $total > count( $rows ) ? sprintf( '. The top %d, most urgent first:', count( $rows ) ) : '. Most urgent first:';
	$split  = snt_morning_brief_read_split( (string) ( $w['read'] ?? '' ) );
	$screen = snt_morning_brief_watch_screen( $w );
	$human  = array();
	foreach ( array_filter( explode( '; ', $split['human'] ), 'strlen' ) as $part ) {
		if ( null !== $screen && 0 === strpos( $part, $screen['label'] ) ) {
			$screen['label'] = $part; // the screen's own words, detail kept: "AI › MCP Clients (the Adapter card)".
			continue;
		}
		$human[] = $part;
	}
	return array(
		'head'   => sn_mail_sentence( 'Watch due: ' . (string) ( $w['label'] ?? $w['id'] ?? 'unnamed watch' ) ),
		'lead'   => $lead,
		'close'  => 'Search Console\'s API cannot request indexing: open each Inspect link and click Request indexing.',
		'read'   => array() !== $human ? sn_mail_sentence( 'Where to read it: ' . implode( '; ', $human ) ) : '',
		'screen' => $screen,
		'agents' => $split['agents'],
	);
}

/** A watch's stored finding as lines (AI-written, dated, then the recommendation); none when there is no finding. */
function snt_morning_brief_finding_lines( array $w ) {
	return function_exists( 'snt_watch_finding_lines' ) ? snt_watch_finding_lines( $w['finding'] ?? null ) : array();
}

/** One page as words: path, Google's state, days since publish, Bing. */
function snt_morning_brief_row_words( array $r ) {
	return sprintf( '%s: %s, %d %s since publish, %s', $r['path'], $r['coverage_state'], $r['days'], 1 === (int) $r['days'] ? 'day' : 'days', $r['bing'] );
}

/**
 * The text part's watch blocks.
 *
 * @param array $watches Ripe watches.
 * @return string '' when none are due.
 */
function snt_morning_brief_watches_text( array $watches ) {
	$out = '';
	foreach ( $watches as $w ) {
		$t = snt_morning_brief_watch_words( $w );
		if ( ! empty( $w['rows'] ) ) {
			$lines = array( $t['head'], $t['lead'] );
			foreach ( $w['rows'] as $r ) {
				$lines[] = '- ' . snt_morning_brief_row_words( $r );
				$lines[] = '  Inspect: ' . $r['inspect_url'];
			}
			$lines[] = $t['close'];
			$out    .= "\n" . implode( "\n", array_filter( array_merge( $lines, array( sn_mail_text_links( implode( "\n", array_filter( array_merge( snt_morning_brief_finding_lines( $w ), array( $t['read'] ) ), 'strlen' ) ) ) ) ), 'strlen' ) ) . snt_morning_brief_pointers_text( $t ) . "\n";
			continue;
		}
		$found = snt_morning_brief_finding_lines( $w );
		$out  .= "\n" . $t['head'] . "\n" . sn_mail_text_links( sn_mail_sentences( array( (string) ( $w['note'] ?? '' ) ) ) . ( array() !== $found ? "\n" . implode( "\n", $found ) : '' ) . ( '' !== $t['read'] ? "\n" . $t['read'] : '' ) ) . snt_morning_brief_pointers_text( $t ) . "\n";
	}
	return $out;
}

/**
 * The HTML part: the same labeled lines and watches, escaped, with short links.
 *
 * @param array $data From snt_morning_brief_collect().
 * @return string
 */
function snt_morning_brief_compose_html( $data ) {
	$title = 'Signal & Noise morning operations brief';
	$body  = '<h1 style="font-size:20px;margin:0 0 12px;">' . esc_html( $title ) . '</h1>'
		. snt_morning_brief_summary_html( $data );
	foreach ( (array) ( $data['watches'] ?? array() ) as $w ) {
		$t     = snt_morning_brief_watch_words( (array) $w );
		$body .= '<h2 style="font-size:17px;margin:20px 0 8px;">' . esc_html( $t['head'] ) . '</h2>';
		if ( ! empty( $w['rows'] ) ) {
			$body .= '<p>' . esc_html( $t['lead'] ) . '</p><ul>';
			foreach ( $w['rows'] as $r ) {
				$body .= '<li>' . esc_html( snt_morning_brief_row_words( $r ) ) . '. <a href="' . esc_url( $r['inspect_url'] ) . '">Inspect</a></li>';
			}
			$body .= '</ul><p>' . esc_html( $t['close'] ) . '</p>';
		} else {
			$body .= '<p>' . sn_mail_html_links( sn_mail_sentences( array( (string) ( $w['note'] ?? '' ) ) ) ) . '</p>';
		}
		foreach ( snt_morning_brief_finding_lines( (array) $w ) as $line ) {
			$body .= '<p>' . esc_html( $line ) . '</p>';
		}
		$body .= ( '' !== $t['read'] ? '<p>' . sn_mail_html_links( $t['read'] ) . '</p>' : '' ) . snt_morning_brief_pointers_html( $t );
	}
	return sn_mail_html_doc( $title, $body );
}
