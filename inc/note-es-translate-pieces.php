<?php
/**
 * Signal & Noise Tools: the notes in Spanish, where a block's HTML is cut.
 * Core's tag processor reads it: a quoted value is part of its tag, and a
 * script, a style and a frame are one piece with what they hold. What comes here
 * has passed note-es-translate-sure.php. See note-es-translate-html.php.
 *
 * @package SignalNoiseTools
 * @since 2027.1.1
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/html-token-spans.php';

/** Core reads these two whole, and the text in them is one that a reader sees: the name of a drawing, a text field. */
const SN_NOTE_ES_NAMED = array( 'title', 'textarea' );

/**
 * Text and tag by turns, as core's wp_html_split() gives them. Joined, they are the HTML.
 *
 * @param string $html HTML.
 * @return string[] Text at the even places, and a tag or a comment at the odd ones.
 */
function sn_note_es_pieces( string $html ): array {
	$out = array( '' );
	$end = 0;
	for ( $p = snt_html_span_processor( $html ); $p->next_token(); ) {
		list( $start, $end ) = $p->token_span();
		$piece               = substr( $html, $start, $end - $start );
		$tag                 = strtolower( (string) $p->get_tag() );
		if ( '#text' === $p->get_token_type() ) {
			$out[ count( $out ) - 1 ] .= $piece;
		} elseif ( in_array( $tag, SN_NOTE_ES_NAMED, true ) && ! $p->is_tag_closer() ) {
			$first = snt_html_span_processor( '<b' . substr( $piece, strlen( $tag ) + 1 ) ); // Under a name that core does not read whole, its tag ends where it ends.
			$first->next_token();
			$from = $first->token_span()[1] + strlen( $tag ) - 1;
			$to   = (int) strripos( $piece, '</' );
			array_push( $out, substr( $piece, 0, $from ), ...sn_note_es_pieces( substr( $piece, $from, $to - $from ) ) );
			array_push( $out, substr( $piece, $to ), '' );
		} else {
			array_push( $out, $piece, '' );
		}
	}
	return $end < strlen( $html ) ? array( ...$out, substr( $html, $end ), '' ) : $out; // One that is left open holds the rest.
}
