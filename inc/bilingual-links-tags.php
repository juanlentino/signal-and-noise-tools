<?php
/**
 * Signal & Noise Tools: the HTML reader that writes "(en inglés)" at the end
 * of a link's text. Core's tag processor finds the place; core has no method
 * that inserts markup, so this adds the one it needs, on the processor's own
 * list of edits, the way core's subclasses do.
 *
 * Loaded by inc/bilingual-links.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core's tag processor, plus one method.
 */
class SN_Lang_Link_Tags extends WP_HTML_Tag_Processor {

	/**
	 * Say, inside the link the processor stands on, that its page is in
	 * English. Nothing is added to a link without visible text (an icon says
	 * it in its name) or where the text says it already, in the link or right
	 * after it. The processor ends after the link.
	 *
	 * @param string $label The words, e.g. "(en inglés)".
	 * @return void
	 */
	public function say_english( $label ) {
		$text = '';
		while ( $this->next_token() ) {
			if ( '#text' === $this->get_token_type() ) {
				$text .= $this->get_modifiable_text();
				continue;
			}
			if ( 'A' === $this->get_tag() ) {
				break;
			}
		}
		if ( 'A' !== $this->get_tag() || ! $this->is_tag_closer() || ! $this->set_bookmark( 'link-end' ) ) {
			return;
		}
		$at    = $this->bookmarks['link-end']->start;
		$after = mb_strcut( $this->html, $at + $this->bookmarks['link-end']->length, 80 );
		$this->release_bookmark( 'link-end' );
		if ( '' === trim( $text ) || false !== mb_stripos( $text, 'en inglés' ) || 1 === preg_match( '~^(?:\s|&nbsp;)*\(en inglés~iu', $after ) ) {
			return;
		}
		$this->lexical_updates[] = new WP_HTML_Text_Replacement( $at, 0, '<span class="sn-en-tag" lang="es"> ' . esc_html( $label ) . '</span>' );
	}
}
