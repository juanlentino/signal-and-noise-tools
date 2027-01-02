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
	// A comment could open a block and a bracket a shortcode. An end tag with no name is a comment too. Core's filter takes control characters out, so none may come.
	if ( preg_match( '~<[!?]|</(?![a-z])|[\x00-\x08\x0B\x0C\x0E-\x1F]~i', $answer ) || ! sn_note_es_same_codes( $answer, (string) $source ) ) {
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
		$out[] = sn_note_es_tag( $tags );
		if ( ! in_array( $name, array( 'BR', 'IMG', 'WBR', 'HR' ), true ) ) {
			$open[] = $name;
		}
	}
	sort( $out );
	return $open || $tags->paused_at_incomplete_token() ? null : $out;
}

/** The tag that $tags stands at: its name, and its attributes in order. */
function sn_note_es_tag( WP_HTML_Tag_Processor $tags ): string {
	$attributes = array();
	foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attr ) {
		$attributes[ $attr ] = $tags->get_attribute( $attr );
	}
	ksort( $attributes );
	return $tags->get_tag() . wp_json_encode( $attributes );
}

/**
 * A Spanish text with the tags that its English one has now, each in the place
 * of the one that it had before. Its words stay. What it gives back passed
 * sn_note_es_accept(), also when there was no tag to change.
 *
 * @param string  $text The text.
 * @param array   $en   Value of the English one, { text, kind }.
 * @param ?string $had  From sn_note_es_tags_mark(), for the English before.
 * @return ?string Null when it has other tags than the English had, or it is not certain which goes in the place of which.
 */
function sn_note_es_retag( string $text, array $en, ?string $had ): ?string {
	if ( sn_note_es_tags_mark( $text ) !== $had ) {
		return null;
	}
	$by    = static function ( array $pieces ) { // Name => tag => where it stands.
		$out = array();
		foreach ( $pieces as $i => $piece ) {
			$tags = new WP_HTML_Tag_Processor( $piece );
			if ( $tags->next_tag() ) {
				$out[ $tags->get_tag() ][ sn_note_es_tag( $tags ) ][] = $i;
			}
		}
		return $out;
	};
	$html  = wp_html_split( $text );
	$other = wp_html_split( $en['text'] );
	$now   = $by( $other );
	foreach ( $by( $html ) as $name => $tags ) {
		$gone = array_values( array_diff_key( $tags, $now[ $name ] ?? array() ) );
		$come = array_values( array_diff_key( $now[ $name ] ?? array(), $tags ) );
		$html = array_replace( $html, $gone && $come ? array_fill_keys( $gone[0], $other[ $come[0][0] ] ) : array() ); // One for one: with more of either, it does not pass here below.
	}
	$text = sn_note_es_accept( $en['text'], implode( '', $html ), $en['kind'] );
	return is_wp_error( $text ) ? null : $text;
}

/** Those tags as one mark; '' for a value with none. Tags that cross or stay open have that of the whole value. */
function sn_note_es_tags_mark( $html ): string {
	$tags = sn_note_es_tags( $html );
	return array() === $tags ? '' : md5( null === $tags ? 'open ' . $html : (string) wp_json_encode( $tags ) );
}

/** The same with the words that each tag stands between, so a link that went to other words shows. */
function sn_note_es_places_mark( string $html ): string {
	$pieces = array_map(
		static function ( $piece ) {
			$tags = new WP_HTML_Tag_Processor( $piece );
			return $tags->next_tag() ? sn_note_es_tag( $tags ) : ( str_starts_with( $piece, '</' ) ? strtoupper( $piece ) : sn_note_es_plain( $piece ) );
		},
		wp_html_split( $html )
	);
	return count( $pieces ) > 1 ? md5( implode( "\n", array_filter( $pieces, 'strlen' ) ) ) : '';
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
