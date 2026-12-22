<?php
/**
 * Signal & Noise Tools: the attributes of an element an agent writes.
 *
 * A script reads its settings from attributes and from elements by their id, so
 * both are lists here, as blocks and settings are in active-by-name.php. An agent
 * write adds the attributes core's list for posts gives the element, without its
 * popovers and commands and with four data- names only, and the ones below. The
 * owner adds the rest in the editor, and an agent may edit the text around them.
 * What some of the others say is read too: an id, a class, a style and a web address.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** What an element core's list does not name (SNT_SN_APPLY_MORE_ELEMENTS) may carry, beside what core lets on every element: how a still drawing and a picture's sources are written. */
const SNT_SN_APPLY_MORE_ATTRIBUTES = array( 'clip-path', 'clip-rule', 'clippathunits', 'cx', 'cy', 'd', 'dominant-baseline', 'dx', 'dy', 'fill', 'fill-opacity', 'fill-rule', 'focusable', 'font-family', 'font-size', 'font-style', 'font-weight', 'gradienttransform', 'gradientunits', 'height', 'letter-spacing', 'marker-end', 'marker-mid', 'marker-start', 'markerheight', 'markerunits', 'markerwidth', 'mask', 'maskunits', 'media', 'offset', 'opacity', 'orient', 'patterncontentunits', 'patterntransform', 'patternunits', 'points', 'preserveaspectratio', 'r', 'refx', 'refy', 'rx', 'ry', 'sizes', 'srcset', 'stop-color', 'stop-opacity', 'stroke', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-linecap', 'stroke-linejoin', 'stroke-opacity', 'stroke-width', 'text-anchor', 'transform', 'type', 'viewbox', 'width', 'x', 'x1', 'x2', 'xmlns', 'y', 'y1', 'y2' );

/** The data- attributes a write may add, of those core's editor saves in a plain block: what a link points at (a post's id, or an address), and how a table cell is aligned. */
const SNT_SN_APPLY_DATA_ATTRIBUTES = array( 'a data-id', 'a data-type', 'td data-align', 'th data-align' );

/** Refused whatever core's list says, or a filter adds to it: a handler, and what opens a box over the page. */
const SNT_SN_APPLY_ACTIVE_ATTRIBUTES = '/^(?:on|popover|command)/';

/** An id, or a block's anchor: words in lower case joined by hyphens, and none of those WordPress, the contact form and this site keep for the page itself. A script reads the first element that has one. */
const SNT_SN_APPLY_PLAIN_ID = '~^(?!(?:wp|atf|a11y-speak)(?:-|$)|sn-(?:related|[\w-]*(?:data|config|manifest))$|-|.*-(?:-|$))[\p{Ll}\p{Lo}\p{M}\p{N}-]+$~uD';

/**
 * Whether a write may add this attribute to this element.
 *
 * @param string $tag    Element name, lowercase.
 * @param string $name   Attribute name, lowercase.
 * @param array  $listed The names the element may carry, as keys.
 * @return bool
 */
function snt_sn_apply_attribute_is_plain( $tag, $name, array $listed ) {
	if ( 0 === strpos( $name, 'data-' ) ) {
		return in_array( "$tag $name", SNT_SN_APPLY_DATA_ATTRIBUTES, true );
	}
	return isset( $listed[ $name ] ) && ! preg_match( SNT_SN_APPLY_ACTIVE_ATTRIBUTES, $name );
}

/**
 * An id that is not a plain one, by its own name.
 *
 * @param string $id Decoded.
 * @return array<int,array{0:string,1:string}> Name and own text, as snt_sn_apply_active_found() lists them.
 */
function snt_sn_apply_active_id( $id ) {
	return preg_match( SNT_SN_APPLY_PLAIN_ID, $id ) ? array() : array( array( 'id="' . mb_substr( $id, 0, 60 ) . '"', $id ) );
}

/**
 * An inline style that takes its element out of the text and over the page. A
 * backslash can spell any property, and a comment can stand before the colon.
 *
 * @param string $css Decoded declarations.
 * @return bool
 */
function snt_sn_apply_active_style( $css ) {
	return 1 === preg_match( '~(?<![\w-])position\s*(?::|/\*)|\\\\~i', $css );
}

/**
 * What the attributes of the tag $p is paused on hold. Each has its whole tag as
 * its own text, so it stays on the element that has it. An id has itself.
 *
 * @param WP_HTML_Tag_Processor $p
 * @param string                $raw    The tag as written.
 * @param string                $tag    Element name, lowercase.
 * @param array                 $listed The names it may carry, as keys.
 * @return array<int,array{0:string,1:string}>
 */
function snt_sn_apply_active_attributes( $p, $raw, $tag, array $listed ) {
	$found = array();
	$urls  = array_merge( wp_kses_uri_attributes(), array( 'data-id' ) );
	foreach ( (array) $p->get_attribute_names_with_prefix( '' ) as $name ) {
		$value = $p->get_attribute( $name );
		$value = is_string( $value ) ? $value : '';
		if ( ! snt_sn_apply_attribute_is_plain( $tag, $name, $listed ) ) {
			$found[] = array( $name . '=', $raw );
		}
		if ( 'class' === $name && false !== strpos( $value, 'sn-post-closing' ) ) { // the J and K keys follow the first link in one.
			$found[] = array( 'the class of the links to the next note', $raw );
		}
		if ( 'id' === $name ) {
			array_push( $found, ...snt_sn_apply_active_id( $value ) );
		}
		if ( 'style' === $name && snt_sn_apply_active_style( $value ) ) {
			$found[] = array( 'a positioned style', $raw );
		}
		if ( 'style' === $name && snt_sn_apply_text_script_url( $value ) ) {
			$found[] = array( 'javascript:', $raw );
		}
		if ( in_array( $name, $urls, true ) && wp_kses_bad_protocol( $value, wp_allowed_protocols() ) !== wp_kses_no_null( $value ) ) {
			$scheme  = preg_split( '/:|&#0*58;|&#x0*3a;/i', (string) preg_replace( '/[\x00-\x20]+/', '', $value ), 2 )[0];
			$found[] = array( strtolower( $scheme ) . ':', $raw );
		}
	}
	return $found;
}
