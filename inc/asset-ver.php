<?php
/**
 * Signal & Noise: the `ver` of a front-end asset.
 *
 * One function, no hooks. Each file that enqueues a front-end asset requires
 * this one itself, so it also loads on its own in a test.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `ver` for one of this plugin's front-end assets: the file's modification
 * time, so the URL changes when the file does.
 *
 * @param string $path Absolute path to the asset file.
 * @return string Digits, or the fixed fallback when the file is not there.
 */
function snt_asset_ver( $path ) {
	$mtime = is_string( $path ) && is_file( $path ) ? filemtime( $path ) : false;
	return false !== $mtime ? (string) $mtime : 'sn';
}
