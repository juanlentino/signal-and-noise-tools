<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the texts of a note.
 *
 * One walk reads a note and writes it: each visible text goes through a
 * callback and what comes back takes its place, so the values that are read
 * and the places they return to are the same list. Three routes:
 *
 * 1. The rich text a block type registers (attributes with the source
 *    `rich-text`, those inside a query included), as the AI plugin's own
 *    translation reads it.
 * 2. The text attributes of the site's own blocks (SN_NOTE_ES_BLOCK_TEXT).
 * 3. In a Custom HTML block, the words between the tags; the markup, styles
 *    and scripts stay as they are.
 *
 * Visible text that none of them reads stops the note, by the block's name,
 * except what sn_note_es_passes_untouched() lets through as it is.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The site's own blocks: attribute => rich (inline tags) or plain. */
const SN_NOTE_ES_BLOCK_TEXT = array(
	'signal-noise/term'       => array( 'term' => 'plain', 'definition' => 'plain' ),
	'signal-noise/sidenote'   => array( 'content' => 'rich' ),
	'signal-noise/pull-quote' => array( 'body' => 'rich', 'attribution' => 'rich' ),
);

/** Stands for an inner block while a block's own HTML is read. */
const SN_NOTE_ES_INNER = '<!--sn-inner-->';

/** Attributes a reader sees or hears. */
const SN_NOTE_ES_SPOKEN = '~\s(alt|title|aria-label|placeholder)\s*=~i';

require_once __DIR__ . '/note-es-translate-sure.php';
require_once __DIR__ . '/note-es-translate-html.php';

/**
 * The texts of a note, in reading order.
 *
 * @param string $content Block markup.
 * @return array<int,array{text:string,kind:string}>|WP_Error HTML for both kinds; a plain one holds no tags.
 */
function sn_note_es_values( $content ) {
	$out  = array();
	$walk = sn_note_es_rewrite(
		$content,
		static function ( $text, $kind ) use ( &$out ) {
			$out[] = array( 'text' => $text, 'kind' => $kind );
			return $text;
		}
	);
	return is_wp_error( $walk ) ? $walk : $out;
}

/**
 * The same note with other texts, given in the order sn_note_es_values() reads them.
 *
 * @param string   $content Block markup.
 * @param string[] $texts   One per value.
 * @return string|WP_Error
 */
function sn_note_es_put( $content, array $texts ) {
	$used = 0;
	$new  = sn_note_es_rewrite(
		$content,
		static function ( $text ) use ( $texts, &$used ) {
			return $texts[ $used++ ] ?? $text;
		}
	);
	return is_wp_error( $new ) || count( $texts ) === $used ? $new : new WP_Error( 'sn_note_es_count', __( 'The texts do not match the note.', 'signal-and-noise-tools' ) );
}

/**
 * Pass every text of a note through a callback.
 *
 * @param string   $content Block markup.
 * @param callable $each    ( string $html, 'rich'|'plain' ): string.
 * @return string|WP_Error
 */
function sn_note_es_rewrite( $content, callable $each ) {
	$no = sn_note_es_certain( (string) $content );
	if ( $no ) {
		return $no;
	}
	try {
		return serialize_blocks( array_map( static fn( $b ) => sn_note_es_walk( $b, $each ), parse_blocks( (string) $content ) ) );
	} catch ( DomainException $e ) {
		/* translators: %s: the name of a block type. */
		return new WP_Error( 'sn_note_es_unreadable', sprintf( __( 'The translation cannot read the text in: %s.', 'signal-and-noise-tools' ), $e->getMessage() ) );
	}
}

/**
 * One block and the blocks inside it.
 *
 * @param array    $block Parsed block.
 * @param callable $each  See sn_note_es_rewrite().
 * @return array
 * @throws DomainException Naming a block whose text no route reads.
 */
function sn_note_es_walk( array $block, callable $each ) {
	$name = (string) $block['blockName'];
	if ( 'core/code' === $name || sn_note_es_passes_untouched( $name, $block ) ) {
		return $block;
	}
	$own = SN_NOTE_ES_BLOCK_TEXT[ $name ] ?? array();
	if ( ! $own && sn_note_es_draws_its_own_text( $name, $block ) ) {
		throw new DomainException( $name ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- caught above; escaped where it is shown.
	}
	foreach ( $own as $attr => $kind ) {
		$raw  = (string) ( $block['attrs'][ $attr ] ?? '' );
		$text = 'plain' === $kind ? esc_html( $raw ) : $raw;
		$new  = sn_note_es_has_words( $text ) ? $each( $text, $kind ) : $text;
		if ( $new !== $text ) {
			$block['attrs'][ $attr ] = 'plain' === $kind ? sn_note_es_decode( $new ) : $new;
		}
	}
	$html = implode( '', array_map( static fn( $c ) => $c ?? SN_NOTE_ES_INNER, $block['innerContent'] ) );
	$back = array();
	foreach ( explode( SN_NOTE_ES_INNER, sn_note_es_walk_html( $html, $name, $each ) ) as $i => $piece ) {
		if ( $i > 0 ) {
			$back[] = null;
		}
		$back[] = $piece;
	}
	$block['innerContent'] = $back;
	$block['innerBlocks']  = array_map( static fn( $b ) => sn_note_es_walk( $b, $each ), $block['innerBlocks'] );
	return $block;
}

/**
 * Does this block go to the Spanish side as it is? The rail of papers and the
 * date, which are drawn in the page's language, and a shortcode of this site with no
 * words of its own, in its block or outside any.
 *
 * @param string $name  Block name; '' for markup outside a block.
 * @param array  $block Parsed block.
 * @return bool
 */
function sn_note_es_passes_untouched( string $name, array $block ): bool {
	if ( in_array( $name, array( 'signal-noise/pillar-essays', 'core/post-date' ), true ) ) {
		return true;
	}
	$html = (string) ( $block['innerHTML'] ?? '' );
	return in_array( $name, array( '', 'core/shortcode' ), true ) && preg_match( '/' . get_shortcode_regex() . '/', $html, $first )
		&& ! sn_lang_has_own_text( $html ) && ! preg_match( '/=\s*["\'][^"\']*\p{L}\s+\p{L}/u', $html );
}

/**
 * Does this block print text that is not in the note's own markup? A block
 * saved with no HTML is drawn on the server; one from another plugin may keep
 * a phrase in its settings.
 *
 * @param string $name  Block name; '' for markup outside a block.
 * @param array  $block Parsed block.
 * @return bool
 */
function sn_note_es_draws_its_own_text( $name, array $block ) {
	if ( '' === $name ) {
		return false;
	}
	if ( ! $block['innerBlocks'] && '' === trim( (string) $block['innerHTML'] ) ) {
		return true;
	}
	$words = array_filter( array_diff_key( (array) $block['attrs'], array( 'className' => 1 ) ), 'is_string' );
	return 0 !== strpos( $name, 'core/' ) && (bool) preg_grep( '/\p{L}\s+\p{L}/u', $words );
}
