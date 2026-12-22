<?php
/**
 * Signal & Noise Tools: what WordPress prints in place of a name.
 *
 * Some text is plain in the stored body and a form, a frame or a style sheet
 * on the page: a block or a shortcode, a web address alone on its line, a
 * block's own CSS. active-constructs.php asks here about each. An agent write
 * adds none of them. The owner places them in the editor, and one the post
 * already holds never blocks an edit around it.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Blocks that print a form, or any widget. */
const SNT_SN_APPLY_FORM_BLOCKS = array( 'core/loginout', 'core/legacy-widget', 'core/search', 'core/comments', 'core/post-comments', 'core/post-comments-form', 'allterrain-forms/form' );

/**
 * The shortcodes in $text that print a form or a player, and any that a block
 * comment splits: the comment leaves the page, and the two halves join.
 *
 * @param string $text Markup, prose or a block attribute.
 * @return array<int,array{0:string,1:string}> Name and own text, as snt_sn_apply_active_found() lists them.
 */
function snt_sn_apply_active_shortcodes( $text ) {
	$found = array();
	preg_match_all( '/\[(allterrain_form|embed|video|audio|playlist)(?![\w-])[^\]]*/', $text, $tags, PREG_SET_ORDER );
	foreach ( $tags as $tag ) {
		$found[] = array( 'allterrain_form' === $tag[1] ? 'a form shortcode' : 'a media shortcode', $tag[0] );
	}
	preg_match_all( '@\[[^<>&/\[\]\x00-\x20=]*<!--@', $text, $split );
	foreach ( $split[0] as $half ) {
		$found[] = array( 'a shortcode split by a block', $half );
	}
	return $found;
}

/**
 * What the block $b is paused on prints by its name or its attributes.
 *
 * @param WP_Block_Processor $b
 * @param string             $raw        The delimiter as written.
 * @param array              $attributes Its decoded attributes.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_block( $b, $raw, array $attributes ) {
	$found = array();
	if ( $b->opens_block( ...SNT_SN_APPLY_FORM_BLOCKS ) ) {
		$found[] = array( 'the ' . $b->get_block_type() . ' block', $raw );
	}
	if ( 'embed-video' === ( $attributes['backgroundType'] ?? '' ) ) {
		$found[] = array( 'an embed', $raw );
	}
	// Core prints these as CSS values. A value that ends its own declaration goes on as CSS of its own.
	$printed = array_filter( $attributes, static fn( $name ) => preg_match( '/^(?:style|layout|separator)$|(?:color|gradient)(?:value)?$/i', (string) $name ), ARRAY_FILTER_USE_KEY );
	foreach ( new RecursiveIteratorIterator( new RecursiveArrayIterator( $printed ), RecursiveIteratorIterator::SELF_FIRST ) as $key => $value ) {
		$text = is_array( $value ) ? '' : (string) $value;
		if ( ( 'css' === $key && '' !== trim( $text ) ) || false !== strpbrk( $text, ';{}' ) ) {
			$found[] = array( 'custom CSS in a block', $text );
		}
		if ( 'position' === $key ) {
			$found[] = array( 'a positioned style', (string) wp_json_encode( $value ) );
		}
		$found = array_merge( $found, snt_sn_apply_active_style( $text ) );
	}
	return $found;
}

/**
 * An inline style that takes its element out of the text and over the page. A
 * backslash can spell any property, and a comment can stand before the colon.
 *
 * @param string $css Decoded declarations.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_style( $css ) {
	return preg_match( '~(?<![\w-])position\s*(?::|/\*)|\\\\~i', $css ) ? array( array( 'a positioned style', $css ) ) : array();
}

/**
 * Everything active in a whole body: its constructs, and each web address core
 * would turn into an embed. The two patterns are WP_Embed::autoembed()'s own (a
 * tag with a < in it is named by itself), read on the text core gives them:
 * get_the_content() has taken the comments of a More or page-break block out by
 * then, and the text ends at its marker.
 *
 * @param string $body A post's content.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_in_body( $body ) {
	$found = snt_sn_apply_active_found( $body );
	$read  = preg_replace( array( '/<!-- \/?wp:(?:more|nextpage).*? -->/', '/<!--(?:more.*?|nextpage)-->/' ), array( '', "\n" ), (string) $body ) ?? (string) $body;
	foreach ( array( '|^\s*(https?://[^\s<>"]+)\s*$|im', '|<p(?: [^<>]*)?>\s*(https?://[^\s<>"]+)\s*</p>|i' ) as $alone ) {
		preg_match_all( $alone, $read, $addresses );
		foreach ( $addresses[1] as $address ) {
			$found[] = array( 'an embed', $address );
		}
	}
	return $found;
}
