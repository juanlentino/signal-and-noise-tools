<?php
/**
 * Signal & Noise Tools: what a browser would run in a piece of markup.
 *
 * The reader behind the active-content refusal (active-content.php). Built on
 * core: WP_HTML_Tag_Processor walks the tokens and decodes each attribute the
 * way a browser does (`&#106avascript:` and `java&#9;script:` both read as
 * `javascript:`), wp_kses_allowed_html( 'post' ) says which elements a post may
 * hold, wp_kses_bad_protocol() judges every URL attribute, and
 * WP_Block_Processor finds the block comments, which active-by-name.php reads.
 *
 * Between the stored text and the browser, WordPress takes out block comments
 * and page breaks, runs shortcodes, and applies filters that end a tag at its
 * first `>`. So every added tag holds one `<` and one `>` (in a value they are
 * `&lt;` and `&gt;`), and a block comment or a shortcode stands between tags.
 * Then each of those readers and the browser see the same tags.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../html-token-spans.php';
require_once __DIR__ . '/active-by-name.php';
require_once __DIR__ . '/active-attributes.php';

/** Refused whatever core's post allowlist says (it lists `object`, `video`, `audio`, `track` and `dialog`): each loads, runs or plays a file of its own, or opens over the page. */
const SNT_SN_APPLY_ACTIVE_ALWAYS = array( 'script', 'iframe', 'object', 'embed', 'video', 'audio', 'track', 'dialog' );

/** What core's post allowlist does not name: the still drawing elements of an inline SVG figure, a picture's sources, and an isolated name. */
const SNT_SN_APPLY_MORE_ELEMENTS = array( 'picture', 'source', 'bdi', 'svg', 'g', 'defs', 'desc', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'marker', 'clippath', 'mask', 'pattern', 'lineargradient', 'radialgradient', 'stop' );

/**
 * The active constructs in $html, one entry per occurrence, read as written and
 * as core's filter leaves it. Always both, equal or not, so that what the filter
 * changes elsewhere does not change how often one is counted.
 *
 * @param string $html Markup or prose.
 * @return array<int,array{0:string,1:string}> Name, as a refusal words it
 *         ("<script", "onerror="), and the construct's own text, so a compare
 *         sees a changed script or handler as well as an added one.
 */
function snt_sn_apply_active_found( $html ) {
	$html  = (string) $html;
	$kept  = snt_sn_apply_active_kept( $html );
	$found = snt_sn_apply_active_read( $html );
	if ( preg_match( '/&#1(?:2[89]|[345]\d);/', "$html\n$kept", $code ) ) { // the codes core rewrites as it saves a text (convert_invalid_entities()).
		$found[] = array( "the character code $code[0]", $html );
	}
	return array_merge( $found, $kept === $html ? $found : snt_sn_apply_active_read( $kept ) );
}

/**
 * One reading of snt_sn_apply_active_found(). PURE.
 *
 * @param string $html Markup or prose.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_read( $html ) {
	$found = snt_sn_apply_active_text( $html );
	if ( false === strpos( $html, '<' ) ) {
		return array_merge( $found, snt_sn_apply_text_script_url( html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
	}
	$core    = wp_kses_allowed_html( 'post' );
	$drawn   = (array) ( $core['em'] ?? array() ) + array_flip( SNT_SN_APPLY_MORE_ATTRIBUTES ); // `em` has what core lets on every element, and no more.
	$allowed = array_diff_key( $core + array_fill_keys( SNT_SN_APPLY_MORE_ELEMENTS, $drawn ), array_flip( SNT_SN_APPLY_ACTIVE_ALWAYS ) );
	for ( $b = new WP_Block_Processor( $html ); $b->next_delimiter(); ) {
		$span = $b->get_span();
		array_push( $found, ...snt_sn_apply_active_block( $b, substr( $html, $span->start, $span->length ) ) );
	}
	$end  = 0;
	$kept = 0; // the end of a broken tag's text, which holds the ones inside it.
	$p     = snt_html_span_processor( $html );
	$head  = null; // the text of the second-level heading the reader is in, decoded: a note prints it again in its list of contents.
	$heads = array();
	while ( $p->next_token() ) {
		list( $start, $end ) = $p->token_span();
		$raw                 = substr( $html, $start, $end - $start );
		$type                = $p->get_token_type();
		if ( false !== strpos( $raw, '<!--', 1 ) ) {
			$found[] = array( 'a block comment inside a tag or a comment', $raw );
		}
		// The name pattern is do_shortcode()'s own. In text only a closing `[/name]` counts: it hands the tags before it to the shortcode.
		if ( '#comment' !== $type && preg_match_all( '@\[' . ( '#tag' === $type ? '/?' : '/' ) . '([^<>&/\[\]\x00-\x20=]++)@', $raw, $names ) && array_filter( $names[1], 'shortcode_exists' ) ) {
			$found[] = array( 'a shortcode in or around a tag', $raw );
		}
		if ( '#text' === $type ) {
			if ( preg_match( '/<(?:\[|$)/', $raw ) ) {
				$found[] = array( 'a bare < before a block or shortcode', '' );
			}
			array_push( $found, ...snt_sn_apply_text_script_url( $p->get_modifiable_text() ) );
		} elseif ( '#tag' === $type ) {
			array_push( $found, ...snt_sn_apply_active_in_tag( $p, $raw, $allowed ) );
		} elseif ( $start >= $kept && 0 !== strpos( $raw, '<!--' ) ) { // `<![CDATA[`, `<?`, `<!x>`, `</3>`: where it ends depends on who reads it.
			$kept    = (int) strpos( $html . ']]>', ']]>', $start );
			$found[] = array( 'a broken tag ' . substr( $raw, 0, 12 ), substr( $html, $start, $kept - $start ) );
		}
		if ( 'H2' === $p->get_tag() && $p->is_tag_closer() ) {
			$heads[] = (string) $head;
			$head    = null;
		} elseif ( 'H2' === $p->get_tag() ) {
			$head = (string) $head;
		} elseif ( null !== $head && '#text' === $type ) {
			$head .= $p->get_modifiable_text();
		} elseif ( null !== $head && preg_match( '~^<!--\s+wp:signal-noise/~', $raw ) ) { // it prints its own text there.
			$found[] = array( 'a block of this site inside a heading', $raw );
		}
	}
	if ( null !== $head ) { // that list takes a heading's text up to its end tag.
		$found[] = array( 'a heading left open', '' );
	}
	foreach ( array_merge( $heads, array( (string) $head ) ) as $head ) {
		array_push( $found, ...snt_sn_apply_active_text( str_replace( '<', '&lt;', $head ) ) );
	}
	if ( $p->paused_at_incomplete_token() ) {
		$tail    = substr( $html, $end );
		$found[] = array( 'an unclosed ' . strtok( $tail, " \t\r\n\f/>" ), $tail );
	}
	return $found;
}

/**
 * The active constructs of the tag $p is paused on.
 *
 * @param WP_HTML_Tag_Processor $p
 * @param string                $raw     The tag as written, with its text for an element core reads whole (script, title, textarea).
 * @param array                 $allowed The elements a write may add, each with the attributes it may carry.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_in_tag( $p, $raw, array $allowed ) {
	$tag   = strtolower( (string) $p->get_tag() );
	$close = $p->is_tag_closer();
	if ( ! $close && ! isset( $allowed[ $tag ] ) ) {
		return array( array( '<' . $tag, $raw ) ); // its attributes are part of it, here and in the next one.
	}
	// Core reads these two whole, text and closing tag included. Their text is plain in HTML and markup inside SVG or MathML.
	$tags = ! $close && in_array( $tag, array( 'title', 'textarea' ), true ) ? 2 : 1;
	if ( substr_count( $raw, '<' ) > $tags || substr_count( $raw, '>' ) > $tags ) {
		return array( array( 'a < or > inside <' . ( $close ? '/' : '' ) . $tag, $raw ) );
	}
	return $close ? array() : snt_sn_apply_active_attributes( $p, $raw, $tag, (array) $allowed[ $tag ] );
}

/**
 * `javascript:` in text that is not yet an attribute: a block attribute or a
 * quoted URL in prose. Control characters and spaces are dropped first, as a
 * browser drops them before it reads a scheme.
 *
 * @param string $text Decoded text.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_text_script_url( $text ) {
	$probe = (string) preg_replace( '/[\x00-\x20]+/', '', (string) $text );
	return preg_match( '/["\'=(]javascript:/i', $probe ) ? array( array( 'javascript:', '' ) ) : array();
}
