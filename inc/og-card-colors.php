<?php
/**
 * Signal & Noise Tools: the colors of a generated share card.
 *
 * The theme names them in its design files, under settings.custom.share-image:
 * ground, text, quiet and accent. Each is a hex color or a color of the palette,
 * so a card follows the look of the site without a color typed here. The quiet
 * text has a value of its own in the theme: it is not the palette's "rust".
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/health-check-color-drift.php'; // sn_health_normalize_hex().
require_once __DIR__ . '/health-contrast-tokens.php';   // sn_health_contrast_named_palette().

/**
 * The four colors a card is drawn with, as red, green and blue.
 *
 * All four come from the design files or none does: a text color of one design
 * on the ground of another can be unreadable. None does when the theme has no
 * such names, or when one of them is no color this can draw.
 *
 * @return array{ground:int[],text:int[],quiet:int[],accent:int[]}
 */
function sn_og_colors() {
	$own     = array(
		'ground' => array( 255, 255, 255 ),
		'text'   => array( 0, 0, 0 ),
		'quiet'  => array( 102, 102, 102 ),
		'accent' => array( 224, 4, 4 ),
	);
	$palette = sn_health_contrast_named_palette(); // The saved look wins over the theme.
	if ( ! $palette ) {
		return $own;
	}
	// Read from the top: for a path that is not set, core answers with all the settings.
	$names  = wp_get_global_settings()['custom']['share-image'] ?? array();
	$colors = array();
	foreach ( array_keys( $own ) as $name ) {
		$value = is_string( $names[ $name ] ?? null ) ? trim( $names[ $name ] ) : '';
		if ( preg_match( '/^var\(--wp--preset--color--([\w-]+)\)$/', $value, $m ) ) {
			$value = $palette[ $m[1] ] ?? '';
		}
		$hex = sn_health_normalize_hex( $value );
		if ( '' === $hex ) {
			return $own;
		}
		$colors[ $name ] = array_map( 'hexdec', str_split( substr( $hex, 1 ), 2 ) );
	}
	return $colors;
}
