<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the texts inside a block's HTML.
 * note-es-translate-pieces.php gives the tags and the text between them; core's
 * tag processor reads and writes an attribute. See note-es-translate-segments.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/note-es-translate-pieces.php';

/** In a Custom HTML block the text of these is not translated: it is code, or what a machine printed. */
const SN_NOTE_ES_VERBATIM = array( 'pre', 'code', 'kbd', 'samp' );

/**
 * Is there a letter or a number in this HTML?
 *
 * @param string $html HTML.
 * @return bool
 */
function sn_note_es_has_words( $html ) {
	return 1 === preg_match( '/[\p{L}\p{N}]/u', sn_note_es_decode( (string) preg_replace( '~<[^>]*>~', ' ', (string) $html ) ) );
}

/** HTML text as plain characters. */
function sn_note_es_decode( $html ) {
	return html_entity_decode( (string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * The elements that hold a block type's rich text, from its registered attributes.
 *
 * @param string $name Block name.
 * @return array<int,array{0:string,1:string}> Tag and class, either may be ''.
 */
function sn_note_es_rich_elements( $name ) {
	$type = '' === $name ? null : WP_Block_Type_Registry::get_instance()->get_registered( $name );
	$out  = array();
	$read = static function ( $attributes, $parent ) use ( &$read, &$out ) {
		foreach ( (array) $attributes as $a ) {
			$selector = is_array( $a ) ? (string) ( $a['selector'] ?? $parent ) : '';
			$source   = is_array( $a ) ? (string) ( $a['source'] ?? '' ) : '';
			if ( 'query' === $source ) {
				$read( $a['query'] ?? array(), $selector );
			}
			foreach ( 'rich-text' === $source ? explode( ',', $selector ) : array() as $one ) {
				if ( preg_match( '~([a-z][a-z0-9]*)?(?:\.([\w-]+))?$~i', trim( (string) preg_replace( '~[:\[].*~', '', $one ) ), $m ) && $m[0] ) {
					$out[] = array( strtolower( $m[1] ?? '' ), $m[2] ?? '' );
				}
			}
		}
	};
	$read( $type ? $type->attributes : array(), '' );
	return $out;
}

/** Does this opening tag start one of those elements? */
function sn_note_es_opens( $token, $tag, array $elements ) {
	foreach ( '/' === ( $token[1] ?? '' ) ? array() : $elements as $e ) {
		if ( ( '' === $e[0] || $tag === $e[0] ) && ( '' === $e[1] || preg_match( '~\sclass="(?:[^"]*\s)?' . preg_quote( $e[1], '~' ) . '[\s"]~', $token ) ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Pass the texts of a block's HTML through the callback.
 *
 * @param string   $html Block HTML, with SN_NOTE_ES_INNER for each inner block.
 * @param string   $name Block name.
 * @param callable $each See sn_note_es_rewrite().
 * @return string
 * @throws DomainException Naming a block whose text no route reads.
 */
function sn_note_es_walk_html( $html, $name, callable $each ) {
	$free     = 'core/html' === $name;
	$elements = $free ? array() : sn_note_es_rich_elements( $name );
	$out      = '';
	$inside   = '';  // The element whose value is being collected.
	$value    = '';
	$depth    = 0;
	$code     = array();  // The open SN_NOTE_ES_VERBATIM elements: true for the one that says lang="en".
	foreach ( sn_note_es_pieces( $html ) as $k => $token ) {
		$tag = $k % 2 && preg_match( '~^</?([a-z][a-z0-9:-]*)~i', $token, $m ) ? strtolower( $m[1] ) : '';
		if ( '' !== $inside ) {
			$depth += $tag === $inside ? ( '/' === $token[1] ? -1 : 1 ) : 0;
			if ( $depth > 0 ) {
				$value .= $token;
				continue;
			}
			$out   .= sn_note_es_rich_value( $value, $name, $each ) . $token;
			$inside = '';
			continue;
		}
		if ( $k % 2 ) {
			$token = in_array( $tag, array( 'style', 'script' ), true ) ? $token : sn_note_es_tag_text( $token, $name, $each );
			if ( $free && in_array( $tag, SN_NOTE_ES_VERBATIM, true ) ) {
				$token = sn_note_es_verbatim_tag( $token, $code );
			}
			$out .= $token;
			if ( sn_note_es_opens( $token, $tag, $elements ) ) {
				list( $inside, $value, $depth ) = array( $tag, '', 1 );
			}
			continue;
		}
		if ( ! $free && sn_note_es_has_words( $token ) && ! preg_match( '~^\s*https?://\S+\s*$~', $token ) ) {
			throw new DomainException( '' === $name ? 'text outside a block' : $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught in sn_note_es_rewrite().
		}
		if ( $code && ! in_array( true, $code, true ) && sn_note_es_has_words( $token ) && ! str_ends_with( $out, '<span lang="en">' ) ) {
			$token = '<span lang="en">' . $token . '</span>'; // Its element has a label in Spanish, so the language goes on the text. One written before has it.
		}
		$out .= $free && ! $code ? sn_note_es_trimmed( $token, 'plain', $each ) : $token;
	}
	if ( '' !== $inside ) {
		throw new DomainException( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught in sn_note_es_rewrite().
	}
	return $out;
}

/**
 * A tag of code in a Custom HTML block: the text inside stays in English and
 * says so, unless an element around it already does. One with a name, which is
 * in Spanish, leaves that to what it holds.
 *
 * @param string $token The tag.
 * @param bool[] $code  The open ones; this one is added or taken off.
 * @return string
 */
function sn_note_es_verbatim_tag( $token, array &$code ) {
	if ( '/' === $token[1] ) {
		array_pop( $code );
		return $token;
	}
	$tag = new WP_HTML_Tag_Processor( $token );
	$tag->next_tag();
	$marks  = ! in_array( true, $code, true ) && ! preg_match( SN_NOTE_ES_SPOKEN, $token ) && null === $tag->get_attribute( 'aria-labelledby' );
	$code[] = $marks || null !== $tag->get_attribute( 'lang' );
	if ( $marks && null === $tag->get_attribute( 'lang' ) ) {
		$tag->set_attribute( 'lang', 'en' );
	}
	return $tag->get_updated_html();
}

/** A rich value, in pieces when a block sits inside it (a list in a list item). */
function sn_note_es_rich_value( $value, $name, callable $each ) {
	$pieces = explode( SN_NOTE_ES_INNER, $value );
	foreach ( $pieces as $piece ) {
		if ( false !== strpos( $piece, '<!--' ) || preg_match( '~<[^>]*' . substr( SN_NOTE_ES_SPOKEN, 1, -2 ) . '\s*["\'][^"\']*\p{L}~iu', $piece ) ) {
			throw new DomainException( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught in sn_note_es_rewrite().
		}
	}
	return implode( SN_NOTE_ES_INNER, array_map( static fn( $p ) => sn_note_es_trimmed( $p, 'rich', $each ), $pieces ) );
}

/** One text through the callback; the space around it stays where it was. */
function sn_note_es_trimmed( $html, $kind, callable $each ) {
	if ( ! sn_note_es_has_words( $html ) || ! preg_match( '~^(\s*)(.*?)(\s*)$~s', $html, $m ) ) {
		return $html;
	}
	$new = $each( $m[2], $kind );
	return $m[1] . ( $new !== $m[2] && 'plain' === $kind ? esc_html( sn_note_es_decode( $new ) ) : $new ) . $m[3];
}

/** The attributes of one tag that a reader sees or hears. */
function sn_note_es_tag_text( $token, $name, callable $each ) {
	if ( ! preg_match( SN_NOTE_ES_SPOKEN, $token ) ) {
		return $token;
	}
	$end = preg_match( '~^<(' . implode( '|', SN_NOTE_ES_NAMED ) . ')\b~i', $token, $m ) ? "</$m[1]>" : ''; // Core wants the end of these two.
	$tag = new WP_HTML_Tag_Processor( $token . $end );
	if ( ! $tag->next_tag() ) {
		throw new DomainException( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught in sn_note_es_rewrite().
	}
	foreach ( array( 'alt', 'title', 'aria-label', 'placeholder' ) as $attr ) {
		$text = esc_html( (string) $tag->get_attribute( $attr ) );
		$new  = sn_note_es_has_words( $text ) ? $each( $text, 'plain' ) : $text;
		if ( $new !== $text ) {
			$tag->set_attribute( $attr, sn_note_es_decode( $new ) );
		}
	}
	return substr( $tag->get_updated_html(), 0, -strlen( $end ) ?: null );
}
