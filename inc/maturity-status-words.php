<?php
/**
 * Signal & Noise Tools: how many roadmap items a status holds, in words. One
 * place for the maturity index and the board, so both say the same.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/spanish-text.php'; // sn_lang_in_english(), sn_es_html().

/**
 * "5 done", "2 planned". The two forms are one in English and two in Spanish.
 *
 * @param string $status done|planned|considering|later.
 * @param int    $n      How many.
 * @return string Plain text.
 */
function sn_maturity_status_count( $status, $n ) {
	switch ( $status ) {
		case 'done':
			/* translators: %d: number of roadmap items. */
			$words = _n( '%d done', '%d done', $n, 'signal-and-noise-tools' );
			break;
		case 'planned':
			/* translators: %d: number of roadmap items. */
			$words = _n( '%d planned', '%d planned', $n, 'signal-and-noise-tools' );
			break;
		case 'considering':
			/* translators: %d: number of roadmap items. */
			$words = _n( '%d considering', '%d considering', $n, 'signal-and-noise-tools' );
			break;
		default:
			/* translators: %d: number of roadmap items. */
			$words = _n( '%d later', '%d later', $n, 'signal-and-noise-tools' );
	}
	return sprintf( $words, $n );
}
