<?php
/**
 * Signal & Noise Tools: what a text of the model may not bring into a page.
 *
 * sn_note_es_accept() reads an answer as it came. sn_note_es_brings() reads
 * what is about to be saved, after every filter, with the reader that agent
 * writes go through (inc/sn-apply/active-content.php): a shortcode, a block, a
 * script, a frame, an event handler or an address that embeds is saved only if
 * one of the two texts that it was made from has it, the same apart from the
 * words that a reader sees or hears.
 *
 * @package SignalNoiseTools
 * @since 2027.1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/sn-apply/active-content.php';

/** How deep the sign of a sign is read. No text of this site goes past the second. */
const SN_NOTE_ES_SIGNS = 5;

/** The shortcodes of this site in a value, as written and sorted, each with all of its brackets: core prints one between two pairs as text. */
function sn_note_es_shortcodes( $html ): array {
	$names = implode( '|', array_map( 'preg_quote', array_keys( (array) ( $GLOBALS['shortcode_tags'] ?? array() ) ) ) );
	if ( '' === $names ) {
		return array();
	}
	preg_match_all( "/\\[+\\/?(?:$names)(?![\\w-])[^\\]]*\\]*/", (string) $html, $m );
	sort( $m[0] );
	return $m[0];
}

/**
 * Has an answer the shortcodes of the original, and no bracket more: as
 * written, as the sign for it, and as the sign of that sign?
 *
 * @param string $answer What the model gave.
 * @param string $source The original value.
 * @return bool
 */
function sn_note_es_same_codes( string $answer, string $source ): bool {
	for ( $i = 0; $i < SN_NOTE_ES_SIGNS; ++$i ) {
		if ( substr_count( $answer, '[' ) > substr_count( $source, '[' ) || sn_note_es_shortcodes( $answer ) !== sn_note_es_shortcodes( $source ) ) {
			return false;
		}
		$was    = $answer;
		$answer = sn_note_es_decode( $answer );
		$source = sn_note_es_decode( $source );
		if ( $was === $answer ) {
			return true;
		}
	}
	return false;
}

/**
 * What would run, as written, without the words that a reader sees or hears: a
 * tag or a block may hold some beside a setting. A script, a handler and the
 * page inside a frame have none. A text with a shortcode is known by it.
 *
 * @param string $its As the reader gives it.
 * @return string
 */
function sn_note_es_wordless( string $its ): string {
	$word = static fn() => 'x';
	if ( ! str_starts_with( $its, '<' ) ) {
		return implode( ' ', sn_note_es_shortcodes( $its ) ) ?: $its;
	}
	try {
		$new = str_starts_with( $its, '<!--' ) ? sn_note_es_rewrite( $its, $word ) : sn_note_es_walk_html( $its, 'core/html', $word );
	} catch ( DomainException $e ) {
		$new = $its;
	}
	return is_wp_error( $new ) ? $its : $new;
}

/**
 * What would run in these texts, each with its name. What stands around the
 * words of a body is read without them, and each of them by itself. A body where
 * it is not certain what runs counts as a whole.
 *
 * @param string[] $texts Bodies and fields.
 * @return array<string,string> As written => its name.
 */
function sn_note_es_active( array $texts ): array {
	$out = array();
	foreach ( array_map( 'strval', $texts ) as $text ) {
		$codes  = sn_note_es_shortcodes( $text );
		$out   += array_combine( $codes, $codes );
		$values = sn_note_es_values( $text );
		$values = is_wp_error( $values ) ? array() : array_column( $values, 'text' );
		$frame  = sn_note_es_put( $text, array_fill( 0, count( $values ), 'x' ) );
		$found  = snt_sn_apply_active_text( $text ); // A shortcode that two texts make together.
		$unsure = str_contains( $text, '<!--' ) ? sn_note_es_unsure( $text ) : '';
		foreach ( array( is_wp_error( $frame ) ? $text : $frame, ...$values ) as $one ) {
			array_push( $found, ...snt_sn_apply_active_in_body( $one ) );
		}
		foreach ( $found as list( $name, $its ) ) {
			$out[ $name . ' ' . sn_note_es_wordless( $its ) ] = ltrim( $name, '<' );
		}
		if ( '' !== $unsure ) {
			$out[ $text ] = $unsure;
		}
	}
	return $out;
}

/**
 * Null, or why these texts may not be saved.
 *
 * @param string[] $texts As they are about to be saved.
 * @param string[] $from  The English and the Spanish that they were made from.
 * @return WP_Error|null
 */
function sn_note_es_brings( array $texts, array $from ): ?WP_Error {
	$new = array_diff_key( sn_note_es_active( $texts ), sn_note_es_active( $from ) );
	/* translators: %s: what it is, such as a shortcode. */
	return $new ? new WP_Error( 'sn_note_es_shape', sprintf( __( 'The Spanish would bring something into the page that neither the English nor the Spanish has, so nothing was saved: %s', 'signal-and-noise-tools' ), mb_substr( (string) reset( $new ), 0, 80 ) ) ) : null;
}
