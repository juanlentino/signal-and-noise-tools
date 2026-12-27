<?php
/**
 * Signal & Noise: the design of the /verify page, taken from the theme.
 *
 * The page prints its own document and loads no theme stylesheet, so the names
 * of the theme's design (colors, fonts, lines, capitals) do not exist there.
 * WordPress resolves them, the saved look included, and this file prints the
 * ones that assets/css/prov-verify.css reads.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/health-check-color-drift.php'; // sn_health_normalize_hex().

/**
 * The theme's colors that the page was drawn beside. A dark color goes to the
 * page once it differs from this, because the page has a warmer dark side of
 * its own; the shades below follow once a color they are made of differs.
 */
const SN_PROV_VERIFY_DRAWN = array(
	'--wp--preset--color--void'           => '#ffffff',
	'--wp--preset--color--bone'           => '#000000',
	'--wp--preset--color--blood'          => '#e00404',
	'--wp--custom--color--dark--void'     => '#0a0a0a',
	'--wp--custom--color--dark--asphalt'  => '#171717',
	'--wp--custom--color--dark--concrete' => '#383838',
	'--wp--custom--color--dark--rust'     => '#9e9e9e',
	'--wp--custom--color--dark--bone'     => '#ffffff',
	'--wp--custom--color--dark--blood'    => '#ff4c47',
);

/**
 * The page's shades that the theme has no name for: what they are made of, and
 * how they are mixed from the page's own colors when one of those changes.
 */
const SN_PROV_VERIFY_SHADES = array(
	'paper'        => array( array( 'void', 'bone' ), 'color-mix(in srgb,var(--bone) 5%,var(--void))' ),
	'rule'         => array( array( 'void', 'bone' ), 'color-mix(in srgb,var(--bone) 17%,var(--void))' ),
	'concrete-ink' => array( array( 'void', 'bone' ), 'color-mix(in srgb,var(--bone) 60%,var(--void))' ),
	'signal-ink'   => array( array( 'blood' ), 'color-mix(in srgb,var(--blood) 78%,var(--bone))' ),
	'added'        => array( array( 'blood' ), 'color-mix(in srgb,var(--blood) 16%,transparent)' ),
);

/**
 * The theme's names for the page, as one :root rule. Empty when WordPress or
 * the theme gives none: the stylesheet then uses its own values.
 *
 * @return string
 */
function sn_prov_verify_look() {
	if ( ! function_exists( 'wp_get_global_stylesheet' ) ) {
		return '';
	}
	// The first rule is :root; the rules after it belong to single blocks.
	$sheet = (string) strstr( (string) wp_get_global_stylesheet( array( 'variables' ) ), '}', true );
	preg_match_all( '/(--wp--[\w-]+)\s*:\s*([^;{}<>]+)(?=;|$)/', $sheet, $m );
	$given = array_combine( $m[1], array_map( 'trim', $m[2] ) );

	$changed = static function ( $name ) use ( $given ) {
		return isset( $given[ $name ] ) && sn_health_normalize_hex( $given[ $name ] ) !== SN_PROV_VERIFY_DRAWN[ $name ];
	};

	preg_match_all( '/var\((--(?:wp|sn-look)-[\w-]+)/', (string) file_get_contents( SNT_PATH . 'assets/css/prov-verify.css' ), $m ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file.
	$names = $m[1];
	$reads = array_flip( $names );
	$out   = array();
	for ( $i = 0; isset( $names[ $i ] ); $i++ ) { // The list grows: a value may point at another name.
		$name = $names[ $i ];
		if ( isset( $out[ $name ] ) || ! isset( $given[ $name ] ) || ( false !== strpos( $name, '--dark--' ) && isset( SN_PROV_VERIFY_DRAWN[ $name ] ) && ! $changed( $name ) ) ) {
			continue;
		}
		$out[ $name ] = $given[ $name ];
		preg_match_all( '/var\(\s*(--wp--[\w-]+)/', $given[ $name ], $m );
		array_push( $names, ...$m[1] );
	}

	foreach ( SN_PROV_VERIFY_SHADES as $shade => list( $from, $mix ) ) {
		foreach ( array( '' => '--wp--preset--color--', 'dark-' => '--wp--custom--color--dark--' ) as $side => $prefix ) {
			$name = '--sn-look-' . $side . $shade;
			foreach ( $from as $color ) {
				if ( isset( $reads[ $name ] ) && $changed( $prefix . $color ) ) {
					$out[ $name ] = $mix;
				}
			}
		}
	}

	$css = '';
	foreach ( $out as $name => $value ) {
		$css .= $name . ':' . $value . ';';
	}
	return '' === $css ? '' : ':root{' . $css . '}';
}
