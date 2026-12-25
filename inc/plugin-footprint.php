<?php
/**
 * The size of the plugin folder, per top-level entry: the "plugin footprint"
 * panel on Site Health > Info. The desktop's "Plugin environment" box on
 * Integrity > Reports shows the total from the same reader.
 *
 * It only measures. Nothing here changes a file.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bytes per top-level entry, or null where the read gave no figure (core's
 * recurse_dirsize() does that for an unreadable top-level folder and when time
 * runs out; it leaves an unreadable folder further down out of the sum).
 *
 * The cache array keeps core's walk away from its `dirsize_cache` transient:
 * the sizes are read fresh and none are stored.
 *
 * @param string $base Folder to measure.
 * @return array<string,int|null>
 */
function sn_footprint_sizes( $base ) {
	$cache = array();
	$sizes = array();
	foreach ( array_diff( @scandir( $base ) ?: array(), array( '.', '..' ) ) as $name ) {
		$path           = $base . '/' . $name;
		$bytes          = is_dir( $path ) ? recurse_dirsize( $path, null, null, $cache ) : @filesize( $path );
		$sizes[ $name ] = is_int( $bytes ) ? $bytes : null;
	}
	return $sizes;
}

/**
 * The sum as text, or "Not available" when a part of it is unknown.
 *
 * @param array<int|null> $sizes
 * @return string
 */
function sn_footprint_text( array $sizes ) {
	return array() === $sizes || in_array( null, $sizes, true )
		? __( 'Not available', 'signal-and-noise-tools' )
		: (string) size_format( array_sum( $sizes ), 1 );
}

/**
 * debug_information filter: the Site Health > Info panel.
 *
 * @param array       $info Core's panels.
 * @param string|null $base Override for tests; defaults to the plugin root.
 * @return array
 */
function sn_footprint_debug_information( $info, $base = null ) {
	$sizes  = sn_footprint_sizes( rtrim( $base ?? SNT_PATH, '/' ) );
	$fields = array(
		'total_size' => array(
			'label' => __( 'Total plugin-directory size', 'signal-and-noise-tools' ),
			'value' => sn_footprint_text( $sizes ),
		),
	);
	foreach ( $sizes as $name => $bytes ) {
		$fields[ 'entry_' . preg_replace( '/[^a-z0-9_]/', '_', strtolower( $name ) ) ] = array(
			'label'   => $name,
			'value'   => sn_footprint_text( array( $bytes ) ),
			'private' => true, // filenames are internal-layout detail, not user-facing content.
		);
	}

	$info['snt_footprint'] = array(
		'label'       => __( 'Signal & Noise — plugin footprint', 'signal-and-noise-tools' ),
		'description' => __( 'Top-level plugin-directory entries and their sizes.', 'signal-and-noise-tools' ),
		'fields'      => $fields,
	);

	return $info;
}
add_filter( 'debug_information', 'sn_footprint_debug_information' );
