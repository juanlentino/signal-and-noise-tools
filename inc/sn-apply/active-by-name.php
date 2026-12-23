<?php
/**
 * Signal & Noise Tools: what WordPress prints in place of a name.
 *
 * Some text is plain in the stored body and a form, a frame or a style sheet
 * on the page: a block, a block's settings, a shortcode, a web address alone on
 * its line. active-constructs.php asks here about each. An agent write adds the
 * blocks and the settings listed here, and none of the rest. The owner places
 * those in the editor, and an agent may edit the text around them.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The blocks an agent may add. Each prints the markup saved in it, which
 * active-constructs.php reads. The three of this site print their own text.
 */
const SNT_SN_APPLY_PLAIN_BLOCKS = array( 'core/paragraph', 'core/heading', 'core/list', 'core/list-item', 'core/quote', 'core/pullquote', 'core/code', 'core/preformatted', 'core/verse', 'core/table', 'core/details', 'core/image', 'core/group', 'core/columns', 'core/column', 'core/buttons', 'core/button', 'core/separator', 'core/spacer', 'core/html', 'core/shortcode', 'signal-noise/sidenote', 'signal-noise/term', 'signal-noise/pull-quote' );

/** The settings they may carry, at any depth. WordPress prints each as a class, a length, a color or a number, or not at all. An `anchor` is an id (active-attributes.php). */
const SNT_SN_APPLY_PLAIN_SETTINGS = array( 'align', 'aspectRatio', 'background', 'backgroundColor', 'blockGap', 'border', 'borderColor', 'bottom', 'className', 'color', 'columnCount', 'contentSize', 'dimensions', 'dropCap', 'elements', 'flexWrap', 'fontFamily', 'fontSize', 'fontStyle', 'fontWeight', 'gradient', 'hasFixedLayout', 'height', 'id', 'isStackedOnMobile', 'justifyContent', 'layout', 'left', 'letterSpacing', 'level', 'lineHeight', 'link', 'linkDestination', 'margin', 'metadata', 'minHeight', 'minimumColumnWidth', 'name', 'ordered', 'orientation', 'padding', 'radius', 'reversed', 'right', 'scale', 'showContent', 'sizeSlug', 'spacing', 'start', 'style', 'tagName', 'text', 'textAlign', 'textColor', 'textDecoration', 'textTransform', 'top', 'type', 'typography', 'verticalAlignment', 'wideSize', 'width' );

/** What such a setting says: words, numbers, lengths and color functions, and neither an address nor the class the page keeps for its links to the next note. */
const SNT_SN_APPLY_PLAIN_VALUE = '~^(?!.*(?:url *\(|//|sn-post-closing))[\w .,:#%|/()+-]*$~iuD';

/** The text of this site's three blocks, read as markup. */
const SNT_SN_APPLY_BLOCK_TEXT = array( 'content', 'term', 'definition', 'body', 'attribution' );

/** What an agent's text may not hold, wherever it stands: each name with its pattern. */
const SNT_SN_APPLY_ACTIVE_TEXT = array(
	// A block comment leaves the page, and the two halves join.
	'a shortcode split by a block' => '@\[[^<>&/\[\]\x00-\x20=]*<!--@',
	// So does a character wp_kses() drops. XML has no place for these, nor for U+FFFE and U+FFFF, and a feed is XML.
	'a control character'          => '/[\x00-\x08\x0B\x0C\x0E-\x1F]|\xEF\xBF[\xBE\xBF]/',
	// A feed prints an excerpt between <![CDATA[ and this.
	'the end of a CDATA section'   => '/\]\]>/',
	// Core ends a page or a teaser at one of these, and takes out what follows it up to an end of its own.
	'a More or page break mark'    => '~<!--(?:| /?wp:)(?:more|nextpage)[^>]{0,80}~',
);

/** The shortcodes they may add: this site's own, with settings as plain as a block's. Core reads a backslash in one as the start of an escape. */
const SNT_SN_APPLY_PLAIN_SHORTCODE = '~^\[(?:sn_\w+|current_year)[\w .,:#%|/()+="\'@-]*$~uD';

/**
 * $html as core's filter leaves it: what a sidenote or a pull quote prints, and
 * what core stores for an account that may not post every element.
 *
 * @param string $html Markup or prose. Text with no < and no > stays as it is.
 * @return string
 */
function snt_sn_apply_active_kept( $html ) {
	return strpbrk( $html, '<>' ) ? wp_kses_post( $html ) : $html;
}

/**
 * What stands in $text itself. A shortcode is found as core finds it, and again
 * as a list prints the text: without its tags, or without the block comments
 * first and then without its tags.
 *
 * @param string $text Markup, prose or a block's text.
 * @return array<int,array{0:string,1:string}> Name and own text, as snt_sn_apply_active_found() lists them.
 */
function snt_sn_apply_active_text( $text ) {
	$found = array();
	foreach ( SNT_SN_APPLY_ACTIVE_TEXT as $name => $pattern ) {
		preg_match_all( $pattern, $text, $hits );
		foreach ( $hits[0] as $hit ) {
			$found[] = array( $name, $hit );
		}
	}
	$codes = implode( '|', array_map( 'preg_quote', array_keys( array( 'allterrain_form' => 1 ) + (array) ( $GLOBALS['shortcode_tags'] ?? array() ) ) ) );
	$bare  = array_map( 'strip_tags', array( $text, (string) preg_replace( '/<!--.*?-->/s', '', $text ) ) ); // a script's text is read too.
	foreach ( array_merge( array( $text ), $bare ) as $read ) {
		preg_match_all( "/\[?\[($codes)(?![\w-])[^\]]*\]{0,2}/", $read, $hits, PREG_SET_ORDER ); // between [[ and ]], core prints one as text.
		foreach ( $hits as list( $hit, $code ) ) {
			if ( ! preg_match( SNT_SN_APPLY_PLAIN_SHORTCODE, rtrim( $hit, ']' ) ) ) {
				$found[] = array( "the [$code] shortcode", $hit );
			}
		}
		// A shortcode leaves its own output on the page, often none, and what stands on its two sides joins.
		preg_match_all( "/\[\/?[^<>&\/\[\]\\x00-\\x20=]*\[(?:$codes)(?![\w-])/", $read, $hits );
		foreach ( $hits[0] as $hit ) {
			$found[] = array( 'a shortcode split by a shortcode', $hit );
		}
	}
	return $found;
}

/**
 * The block $b is paused on: one outside the list by its name, and each of its
 * settings that is outside the list, or says more than a plain value.
 *
 * @param WP_Block_Processor $b
 * @param string             $raw The delimiter as written.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_block( $b, $raw ) {
	$name = $b->get_block_type();
	if ( ! in_array( $name, SNT_SN_APPLY_PLAIN_BLOCKS, true ) ) {
		return array( array( "the $name block", $raw ) );
	}
	$found    = array();
	$settings = new RecursiveArrayIterator( (array) $b->allocate_and_return_parsed_attributes() );
	foreach ( new RecursiveIteratorIterator( $settings, RecursiveIteratorIterator::SELF_FIRST ) as $key => $value ) {
		if ( is_string( $value ) && in_array( $key, SNT_SN_APPLY_BLOCK_TEXT, true ) ) {
			array_push( $found, ...snt_sn_apply_active_found( '"' . $value ) );
		} elseif ( 'anchor' === $key && is_string( $value ) ) {
			array_push( $found, ...snt_sn_apply_active_id( $value ) );
		} elseif ( ! in_array( $key, SNT_SN_APPLY_PLAIN_SETTINGS, true ) ) {
			$found[] = array( "\"$key\" in the $name block", $raw );
		} elseif ( is_string( $value ) && ! preg_match( SNT_SN_APPLY_PLAIN_VALUE, $value ) ) {
			$found[] = array( "the value of \"$key\" in the $name block", $raw );
		}
	}
	return $found;
}

/**
 * Everything active in a whole body: its constructs, and each web address core
 * would turn into an embed. The two patterns are WP_Embed::autoembed()'s own (a
 * tag with a < in it is named by itself). Both are read on the body as stored and
 * as core's filter leaves it, each as get_the_content() hands it on: the comments
 * of the owner's More and page-break blocks are out, and a line ends at their
 * marks and at a carriage return, as wpautop() ends it.
 *
 * @param string $body A post's content.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_in_body( $body ) {
	$body  = (string) $body;
	$found = snt_sn_apply_active_found( $body );
	$read  = preg_replace( array( '/<!-- \/?wp:(?:more|nextpage).*? -->/', '/<!--(?:more.*?|nextpage)-->|\r/' ), array( '', "\n" ), array( $body, snt_sn_apply_active_kept( $body ) ) );
	foreach ( $read as $text ) {
		foreach ( array( '|^\s*(https?://[^\s<>"]+)\s*$|im', '|<p(?: [^<>]*)?>\s*(https?://[^\s<>"]+)\s*</p>|i' ) as $alone ) {
			preg_match_all( $alone, $text, $addresses );
			foreach ( $addresses[1] as $address ) {
				$found[] = array( 'an embed', $address );
			}
		}
	}
	return $found;
}
