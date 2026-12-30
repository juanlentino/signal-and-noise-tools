<?php
/**
 * Signal & Noise: the verify page in its two languages. /verify/ and
 * /verificar/ are one document (inc/provenance-verify.php): this file gives it
 * the sentences its scripts write and the link to the other language.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/spanish-text.php'; // sn_es_drawing().

/**
 * The Spanish of what assets/js/prov-verify*.js write, as data the scripts
 * read: the page's rules on scripts allow no new inline one. '' on the English
 * page, where the scripts say their own English.
 *
 * @return string
 */
function sn_prov_verify_words_tag() {
	if ( ! sn_es_drawing() ) {
		return '';
	}
	$file = include dirname( __DIR__ ) . '/languages/es/verify-script.l10n.php';
	return '<script type="application/json" id="sn-verify-words-data">' . wp_json_encode( $file['messages'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "</script>\n";
}

/**
 * The link to this page in the other language, with the note being checked. ''
 * while there is only one, or the theme cannot show the Spanish one. It has the
 * class of the site's EN | ES switch, so sn_lang_links_in_spanish() leaves its
 * address as it is.
 *
 * @param string $uid     Checked note id, or ''.
 * @param int    $version Checked version, or 0.
 * @param string $kind    'note' or 'page'.
 * @return string
 */
function sn_prov_verify_language_link( $uid, $version, $kind ) {
	$pair = function_exists( 'sn_lang_pages_ready' ) && sn_lang_pages_ready() ? sn_lang_pair_urls() : array();
	if ( empty( $pair['en'] ) || empty( $pair['es'] ) ) {
		return '';
	}
	$note = '' === $uid ? array() : array_filter( array( 'note' => $uid, 'v' => $version, 'kind' => 'page' === $kind ? $kind : '' ) );
	list( $url, $lang, $name ) = sn_es_drawing() ? array( $pair['en'], 'en', 'English' ) : array( $pair['es'], SN_LANG_ES_TAG, 'Español' );
	return '<a class="sn-lang-switch__seg" href="' . esc_url( add_query_arg( $note, $url ) ) . '" hreflang="' . esc_attr( $lang ) . '" lang="' . esc_attr( $lang ) . '">' . esc_html( $name ) . '</a>';
}
