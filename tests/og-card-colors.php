<?php
/**
 * The colors of a share card: the theme names them in its design files, under
 * settings.custom.share-image, and a card is drawn with them. The saved look
 * wins over the theme's palette. A theme without the names, or with a value that
 * is no color, gets the plugin's own four.
 *
 * Run: php tests/og-card-colors.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }

/** Core's own rule: a path that is not set gives back all the settings. */
function wp_get_global_settings( $path = array() ) {
	$at = $GLOBALS['__settings'];
	foreach ( $path as $key ) {
		if ( ! isset( $at[ $key ] ) ) { return $GLOBALS['__settings']; }
		$at = $at[ $key ];
	}
	return $at;
}
require __DIR__ . '/lib/og-card-fixture.php';

/** The settings of a site: the names for share images, the palette of the theme and the colors of a saved look. */
function site( $names, array $saved = array() ) {
	$rows  = static fn( $colors ) => array_map( static fn( $slug, $color ) => compact( 'slug', 'color' ), array_keys( $colors ), $colors );
	$theme = array( 'void' => '#ffffff', 'rust' => '#666666', 'bone' => '#000000', 'blood' => '#e00404' );
	$GLOBALS['__settings'] = array(
		'color'  => array( 'palette' => array( 'theme' => $rows( $theme ) ) + ( $saved ? array( 'custom' => $rows( $saved ) ) : array() ) ),
		'custom' => array( 'line' => array( 'thin' => '1px' ) ) + ( null === $names ? array() : array( 'share-image' => $names ) ),
	);
}
$own   = array( 'ground' => array( 255, 255, 255 ), 'text' => array( 0, 0, 0 ), 'quiet' => array( 102, 102, 102 ), 'accent' => array( 224, 4, 4 ) );
$names = array( 'ground' => 'var(--wp--preset--color--void)', 'text' => 'var(--wp--preset--color--bone)', 'quiet' => '#666666', 'accent' => 'var(--wp--preset--color--blood)' );

echo "Group: the colors of today\n";
site( $names, array( 'void' => '#fff', 'rust' => '#333333', 'bone' => '#000', 'blood' => '#e00404' ) );
ok( $own === sn_og_colors(), 'the names of the theme and the saved look give the four colors of today' );
site( null );
ok( $own === sn_og_colors(), 'a theme without the names: the same four' );
$GLOBALS['__settings'] = array();
ok( $own === sn_og_colors(), 'a site without any settings: the same four' );

echo "\nGroup: other colors\n";
site( $names, array( 'void' => '#102030', 'bone' => '#FED', 'blood' => '#40a0ff' ) );
$other = array( 'ground' => array( 16, 32, 48 ), 'text' => array( 255, 238, 221 ), 'quiet' => array( 102, 102, 102 ), 'accent' => array( 64, 160, 255 ) );
ok( $other === sn_og_colors(), 'a saved look with another palette: its colors, short and in capitals too, and the quiet text as written' );
site( array( 'quiet' => 'var(--wp--preset--color--rust)' ) + $names, array( 'rust' => '#333333' ) );
ok( array( 51, 51, 51 ) === sn_og_colors()['quiet'], 'a palette color is the one of the saved look, before the one of the theme' );
foreach ( array( 'rgb(1,2,3)', 'red', '#12345', '#11223344', 'var(--wp--preset--color--nope)', 'var(--wp--custom--color--accent-fill)', 'var:preset|color|bone', '', 5, null, array( '#112233' ) ) as $bad ) {
	site( array( 'text' => $bad ) + $names, array( 'void' => '#102030' ) );
	ok( $own === sn_og_colors(), json_encode( $bad ) . ' is no color to draw with: all four stay the ones of today, so text and ground still go together' );
}
site( array_diff_key( $names, array( 'accent' => 1 ) ), array( 'void' => '#102030' ) );
ok( $own === sn_og_colors(), 'one name is missing: the same' );
site( '#112233' );
ok( $own === sn_og_colors(), 'the names are no list: the same' );

echo "\nGroup: the drawn card\n";
if ( ! extension_loaded( 'gd' ) ) {
	echo "NOTE: this PHP has no GD, so no card is drawn here.\n";
} else {
	$font = __DIR__ . '/../lib/pdf/fonts/Lato-Regular.ttf'; // Any font does: the colors are looked at.
	$GLOBALS['__fonts'] = array( 'bebas' => $font, 'dmmono' => $font );
	post_in( 7, 'publish' )->post_excerpt = 'A line.';
	/** Whether each color stands in the part of the card it is for: the page, the bar, the small text, the title, the line below it, the last line. */
	$drawn = static function ( $c ) {
		sn_generate_og_card( 7 );
		$im    = imagecreatefrompng( sn_og_upload_dir()['path'] . '/post-7.png' );
		$found = static function ( $x1, $y1, $x2, $y2 ) use ( $im ) {
			$all = array();
			for ( $x = $x1; $x < $x2; $x++ ) { for ( $y = $y1; $y < $y2; $y++ ) { $c = imagecolorat( $im, $x, $y ); $all[ $c ] = ( $all[ $c ] ?? 0 ) + 1; } }
			return $all;
		};
		$in = static fn( $rgb, $part ) => isset( $part[ ( $rgb[0] << 16 ) + ( $rgb[1] << 8 ) + $rgb[2] ] );
		return array( $in( $c['ground'], $found( 0, 0, 1, 1 ) ), $in( $c['accent'], $found( 80, 80, 81, 81 ) ), $in( $c['quiet'], $found( 80, 110, 400, 135 ) ), $in( $c['text'], $found( 80, 150, 400, 255 ) ), $in( $c['quiet'], $found( 80, 420, 400, 460 ) ), $in( $c['accent'], $found( 80, 545, 400, 575 ) ) );
	};
	$png = sn_og_upload_dir()['path'] . '/post-7.png';
	site( null );
	ok( array_fill( 0, 6, true ) === $drawn( $own ), 'a theme without the names: every part has its color' );
	$before = md5_file( $png );
	site( $names, array( 'rust' => '#333333' ) );
	ok( array_fill( 0, 6, true ) === $drawn( $own ) && md5_file( $png ) === $before, 'with the names of today the file is the same, byte for byte' );
	site( array( 'quiet' => '#90b0a0' ) + $names, array( 'void' => '#102030', 'bone' => '#ffeedd', 'blood' => '#40a0ff' ) );
	ok( array_fill( 0, 6, true ) === $drawn( array( 'quiet' => array( 144, 176, 160 ) ) + $other ) && md5_file( $png ) !== $before, 'with other colors every part takes the new one' );
}

cards_done();
