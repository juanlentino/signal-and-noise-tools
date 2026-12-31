<?php
/**
 * Signal & Noise Tools: the notes in Spanish, what an answer has to hold.
 *
 * The answer of a model is untrusted text. It goes through wp_kses() with the
 * tags of its original and no others, and it is taken only with the same tags,
 * attributes and addresses, before that filter and after it. A value never
 * takes the place of another: its number says where it goes.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The answer as it may be stored, or why it may not.
 *
 * @param string $source The original value, HTML.
 * @param string $answer What the model gave for it.
 * @param string $kind   rich | plain (no tags).
 * @return string|WP_Error
 */
function sn_note_es_accept( $source, $answer, $kind ) {
	$answer = trim( (string) $answer );
	$no     = static fn( $why ) => new WP_Error( 'sn_note_es_value', $why );
	if ( ! sn_note_es_has_words( $answer ) ) {
		return $no( __( 'no text came back', 'signal-and-noise-tools' ) );
	}
	// A comment could open a block and a bracket a shortcode.
	if ( preg_match( '~<[!?]~', $answer ) || substr_count( $answer, '[' ) > substr_count( $source, '[' ) || sn_note_es_shortcodes( $answer ) !== sn_note_es_shortcodes( $source ) ) {
		return $no( __( 'it holds more than text', 'signal-and-noise-tools' ) );
	}
	$long  = mb_strlen( sn_note_es_plain( $source ) );
	$ratio = mb_strlen( sn_note_es_plain( $answer ) ) / max( 1, $long );
	if ( $long >= 80 && ( $ratio < 0.5 || $ratio > 2.5 ) ) {
		return $no( __( 'its length does not fit the original', 'signal-and-noise-tools' ) );
	}
	if ( 'plain' === $kind ) {
		return 1 === count( wp_html_split( $answer ) ) ? esc_html( sn_note_es_decode( $answer ) ) : $no( __( 'it has tags and the original has none', 'signal-and-noise-tools' ) );
	}
	// Core's filter rewrites some styles and mends a broken tag, so what it leaves of the two is compared as well. A < in a text comes as &lt;.
	$allowed = sn_note_es_allowed( $source );
	$clean   = wp_kses( $answer, $allowed );
	$tags    = sn_note_es_tags( wp_kses( $source, $allowed ) );
	if ( null === $tags || preg_match( '~<(?![a-z/])~i', $answer ) || ! in_array( sn_note_es_tags( $answer ), array( $tags, sn_note_es_tags( $source ) ), true ) || sn_note_es_tags( $clean ) !== $tags ) {
		return $no( __( 'its tags or its links differ from the original', 'signal-and-noise-tools' ) );
	}
	return $clean;
}

/** The shortcodes of this site in a value, as written and sorted. */
function sn_note_es_shortcodes( $html ) {
	$names = implode( '|', array_map( 'preg_quote', array_keys( (array) ( $GLOBALS['shortcode_tags'] ?? array() ) ) ) );
	preg_match_all( "/\\[\\/?(?:$names)(?![\\w-])[^\\]]*/", sn_note_es_decode( $html ), $m );
	sort( $m[0] );
	return $m[0];
}

/** The words of a value, without tags. */
function sn_note_es_plain( $html ) {
	return trim( sn_note_es_decode( (string) preg_replace( '~<[^>]*>~', '', (string) $html ) ) );
}

/**
 * Every tag of a value with its attributes, sorted: Spanish may put two links
 * in another order, never change, lose or add one. Null when the tags cross,
 * one stays open or the last one has no end.
 *
 * @param string $html Value.
 * @return string[]|null
 */
function sn_note_es_tags( $html ) {
	$out  = array();
	$open = array();
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
		$name = (string) $tags->get_tag();
		if ( $tags->is_tag_closer() ) {
			if ( array_pop( $open ) !== $name ) {
				return null;
			}
			continue;
		}
		$attributes = array();
		foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attr ) {
			$attributes[ $attr ] = $tags->get_attribute( $attr );
		}
		ksort( $attributes );
		$out[] = $name . wp_json_encode( $attributes );
		if ( ! in_array( $name, array( 'BR', 'IMG', 'WBR', 'HR' ), true ) ) {
			$open[] = $name;
		}
	}
	sort( $out );
	return $open || $tags->paused_at_incomplete_token() ? null : $out;
}

/** The tags and attributes a value already has, in wp_kses()'s shape. */
function sn_note_es_allowed( $html ) {
	$out  = array();
	$tags = new WP_HTML_Tag_Processor( $html );
	while ( $tags->next_tag() ) {
		$name         = strtolower( (string) $tags->get_tag() );
		$out[ $name ] = array_merge( $out[ $name ] ?? array(), array_fill_keys( (array) $tags->get_attribute_names_with_prefix( '' ), true ) );
	}
	return $out;
}

/**
 * The numbered values of an answer. A number that comes twice, or after a
 * higher one, is left out, so it is asked again instead of guessed.
 *
 * @param string $answer Answer of the ability.
 * @return array<int,string>
 */
function sn_note_es_numbered( $answer ) {
	// The mark is on either side of the number: core's filter, in WordPress 7.2, writes the attributes of a tag in the order of the alphabet.
	preg_match_all( '~<p(?: data-is="[^"]*")? data-n="(\d+)"(?: data-is="[^"]*")?>(.*?)</p>~s', (string) $answer, $m, PREG_SET_ORDER );
	$times = array_count_values( array_column( $m, 1 ) );
	$out   = array();
	$last  = 0;
	foreach ( $m as $one ) {
		$n = (int) $one[1];
		if ( 1 === $times[ $one[1] ] && $n > $last ) {
			$out[ $n ] = $one[2];
			$last      = $n;
		}
	}
	return $out;
}

/** The places of the long values. */
function sn_note_es_long( array $values ) {
	return array_keys( array_filter( $values, static fn( $v ) => mb_strlen( sn_note_es_plain( $v['text'] ) ) >= 60 ) );
}

/** The places of the long values that came back as they were sent. */
function sn_note_es_unchanged( array $values, array $texts ) {
	return array_values( array_filter( sn_note_es_long( $values ), static fn( $i ) => sn_note_es_plain( $values[ $i ]['text'] ) === sn_note_es_plain( $texts[ $i ] ) ) );
}

/** Did most of the long values come back as they were sent? */
function sn_note_es_still_english( array $values, array $texts ) {
	return 2 * count( sn_note_es_unchanged( $values, $texts ) ) > count( sn_note_es_long( $values ) );
}
