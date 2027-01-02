<?php
/**
 * Signal & Noise Tools: the notes in Spanish, is it certain where code ends?
 * A note is read only if core's tag processor and a browser end each of its
 * elements at the same place. Where that is not certain, nothing is sent and
 * the reason names the element. See note-es-translate-segments.php.
 *
 * @package SignalNoiseTools
 * @since 2027.1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/html-token-spans.php';

/** Core reads these whole, and so does a browser, but not inside one of SN_NOTE_ES_OTHER. */
const SN_NOTE_ES_WHOLE = array( 'script', 'style', 'iframe', 'xmp', 'noembed', 'noframes', 'title', 'textarea' );

/** A drawing, a formula, a list of options and a template have rules of their own. */
const SN_NOTE_ES_OTHER = array( 'svg', 'math', 'select', 'template' );

/** What may hold ordinary HTML inside one of these. With an element in it, the end tag of the drawing or the list may not be its end for a browser. */
const SN_NOTE_ES_MIXED = array( 'desc', 'foreignobject', 'annotation-xml', 'mi', 'mo', 'mn', 'ms', 'mtext', 'template' );

/**
 * The first element of a body whose end is not certain: one that is left open,
 * one with a block or the end of a <noscript> in its tag, or one that core
 * reads whole, with markup in it, where a browser may not.
 *
 * @param string $content A whole body, or the HTML of one block.
 * @return string Its name, or '' when all are certain.
 */
function sn_note_es_unsure( string $content ): string {
	$open = array(); // How many of each of SN_NOTE_ES_OTHER are open.
	$html = '';      // The one of SN_NOTE_ES_MIXED that is open.
	$lost = false;   // There was an element in it: up to the end of the body, no end tag is sure.
	$end  = 0;
	for ( $p = snt_html_span_processor( $content ); $p->next_token(); ) {
		list( $start, $end ) = $p->token_span();
		$piece               = substr( $content, $start, $end - $start );
		$tag                 = strtolower( (string) $p->get_tag() );
		$other               = $lost || '' !== $html || array_sum( $open ) > 0;
		if ( '#text' === $p->get_token_type() ) {
			continue;
		}
		if ( preg_match( '~^.+?(?:<!--\s+/?wp:|</noscript)~is', $piece ) || ( $other && preg_match( '~^<!\[CDATA\[(?!.*\]\]>$)~s', $piece ) ) ) {
			return $tag ? $tag : 'comment';
		}
		if ( $other && in_array( $tag, SN_NOTE_ES_WHOLE, true ) && ! $p->is_tag_closer() ) {
			$held = preg_replace( '~<!\[CDATA\[[^<]*\]\]>~', '', substr( $piece, 1, max( 0, (int) strripos( $piece, '</' ) - 1 ) ) );
			if ( preg_match( '~<[a-z/!?]~i', (string) $held ) ) {
				return $tag;
			}
		}
		$empty = $p->has_self_closing_flag() && in_array( $tag, array( 'svg', 'math' ), true );
		if ( in_array( $tag, SN_NOTE_ES_OTHER, true ) && ! $empty ) {
			$open[ $tag ] = max( 0, ( $open[ $tag ] ?? 0 ) + ( $p->is_tag_closer() ? -1 : 1 ) );
		}
		if ( '' !== $html && '' !== $tag ) {
			$ends = $tag === $html && $p->is_tag_closer();
			$lost = $lost || ! $ends;
			$html = $ends ? '' : $html;
		} elseif ( $other && ! $p->is_tag_closer() && in_array( $tag, SN_NOTE_ES_MIXED, true ) ) {
			$html = $tag;
		}
	}
	return preg_match( '~^</?([a-z][a-z0-9:-]*)|^.~is', substr( $content, $end ), $m ) ? strtolower( $m[1] ?? 'comment' ) : '';
}

/**
 * Null, or why a body is not read.
 *
 * @param string $content A whole body, or the HTML of one block.
 * @return WP_Error|null
 */
function sn_note_es_certain( string $content ): ?WP_Error {
	$unsure = sn_note_es_unsure( $content );
	/* translators: %s: the name of an HTML element, such as script. */
	return '' === $unsure ? null : new WP_Error( 'sn_note_es_unreadable', sprintf( __( 'The translation is not certain where this element ends: %s. Close it, or take out the code or the markup inside it.', 'signal-and-noise-tools' ), $unsure ) );
}
