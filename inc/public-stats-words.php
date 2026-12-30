<?php
/**
 * Signal & Noise Tools: what /stats says about a stored figure, made at print.
 *
 * The payload is one for /stats/ and /estadisticas/, so it holds English labels
 * and country codes; the words, the country names and the form of a percent are
 * those of the page being drawn (inc/spanish-text.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/spanish-text.php';

/**
 * A source or a country by the name a visitor reads. A brand is itself.
 *
 * @param string $label The stored label: Direct, Other, a brand or a country code.
 * @return string
 */
function sn_public_stats_row_label( $label ) {
	$label = (string) $label;
	if ( 'Direct' === $label ) {
		return __( 'Direct', 'signal-and-noise-tools' );
	}
	if ( 'Other' === $label ) {
		return __( 'Other', 'signal-and-noise-tools' );
	}
	if ( 1 !== preg_match( '/^[A-Z]{2}$/', $label ) || ! class_exists( 'Locale' ) ) {
		return $label;
	}
	$name = (string) Locale::getDisplayRegion( '-' . $label, sn_es_drawing() ? 'es' : 'en' );
	return '' === $name ? $label : $name;
}

/**
 * A reading row by its key: the stored label is the desktop card's, in English.
 *
 * @param array $row A row of sn_public_stats_reading_rows().
 * @return string
 */
function sn_public_stats_reading_label( array $row ) {
	$labels = array(
		'reads'    => __( 'Reads (10 seconds on the page, half of it scrolled, or a click)', 'signal-and-noise-tools' ),
		'half'     => __( 'Views that reached half the page', 'signal-and-noise-tools' ),
		'depth'    => __( 'Average depth reached', 'signal-and-noise-tools' ),
		'time'     => __( 'Average time per view', 'signal-and-noise-tools' ),
		'one_page' => __( 'One page only', 'signal-and-noise-tools' ),
	);
	return $labels[ $row['key'] ?? '' ] ?? (string) $row['label'];
}

/**
 * A percent or a time in the form of the page: "12%" and "1m 05s", or "12 %"
 * and "1 min 05 s".
 *
 * @param string $text The figure as it is written in English.
 * @return string
 */
function sn_public_stats_form( $text ) {
	return sn_es_drawing() ? (string) preg_replace( array( '/(?<=\d)%/', '/(?<=\d)m(?= )/', '/(?<=\d)s$/' ), array( ' %', ' min', ' s' ), (string) $text ) : (string) $text;
}

/**
 * What a link of Most read says about its page's language, when that is not the
 * one of the page being drawn: its title is then read in its own. On a Spanish
 * page the link says it too, so it stays on the address the views are of.
 * assets/live-now.js marks the rows of Being read now in the same way.
 *
 * @param string $path Site-relative path.
 * @return string Attributes, with a leading space, or ''.
 */
function sn_public_stats_link_lang( $path ) {
	$es = function_exists( 'sn_lang_is_spanish_post' ) && sn_lang_is_spanish_post( url_to_postid( home_url( (string) $path ) ) );
	if ( ! sn_es_drawing() ) {
		return $es ? ' lang="es"' : '';
	}
	return $es ? '' : ' hreflang="en"' . ( '/' === $path ? '' : ' lang="en"' ); // Home is a word of this page, not a title.
}
