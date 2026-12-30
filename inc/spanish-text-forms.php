<?php
/**
 * Signal & Noise Tools: figures and dates in their Spanish form, while a
 * Spanish page is drawn (inc/spanish-text.php): 1.234,5 and 29 de diciembre de
 * 2026. Only the four written dates change; Y-m-d, c and hours stay, because
 * those are read by machines too.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_ES_DATES = array(
	'F j, Y' => 'j \d\e F \d\e Y',
	'F Y'    => 'F \d\e Y',
	'M j'    => 'j M',
	'M j, Y' => 'j M Y',
);

const SN_ES_MONTHS = array( 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre' );

/**
 * A figure: a point for thousands, a comma for decimals.
 *
 * @param string    $formatted Core's text.
 * @param int|float $number    The number.
 * @param int       $decimals  Decimal places.
 * @return string
 */
function sn_es_number( $formatted, $number, $decimals = 0 ) {
	return sn_es_drawing() ? number_format( (float) $number, absint( $decimals ), ',', '.' ) : $formatted;
}

/**
 * A written date, in the time zone it was asked for.
 *
 * @param string            $date      Core's text.
 * @param string            $format    The format asked for.
 * @param int               $timestamp Unix time.
 * @param DateTimeZone|null $timezone  Its zone.
 * @return string
 */
function sn_es_date( $date, $format, $timestamp, $timezone = null ) {
	if ( ! sn_es_drawing() || ! isset( SN_ES_DATES[ $format ] ) ) {
		return $date;
	}
	$at    = ( new DateTimeImmutable( '@' . (int) $timestamp ) )->setTimezone( $timezone instanceof DateTimeZone ? $timezone : wp_timezone() );
	$month = SN_ES_MONTHS[ (int) $at->format( 'n' ) - 1 ];
	// The month goes in after PHP has written the rest: its name holds letters PHP reads as formats.
	$text = $at->format( strtr( SN_ES_DATES[ $format ], array( 'F' => '%\F', 'M' => '%\M' ) ) );
	return str_replace( array( '%F', '%M' ), array( $month, substr( $month, 0, 3 ) ), $text );
}

if ( function_exists( 'add_filter' ) ) {
	add_filter( 'number_format_i18n', 'sn_es_number', 10, 3 );
	add_filter( 'wp_date', 'sn_es_date', 10, 4 );
}
