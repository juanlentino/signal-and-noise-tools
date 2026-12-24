<?php
/**
 * Signal & Noise Tools — the maturity pages' shared layout sheet
 * (assets/maturity-layout-front.css): the page track and the spec-sheet bands
 * for the hub and the seven system pages (2026-10-06).
 *
 * Loaded in the HEAD on a page whose content carries a maturity shortcode,
 * like the stats page's sheet: the sheets with the look (maturity-front.css,
 * maturity-index-front.css) enqueue at render time, and a layout carried there
 * could load late, paint narrow first and jump. The roadmap keeps its own wide
 * layout and is not listed.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/asset-ver.php'; // snt_asset_ver(): the file timestamp for `ver`.

/**
 * The shortcodes whose pages take the layout.
 *
 * @return string[]
 */
function sn_maturity_layout_shortcodes() {
	return array( 'sn_maturity_index', 'sn_analytics_maturity', 'sn_a11y_maturity', 'sn_ai_maturity', 'sn_ops_maturity', 'sn_ml_maturity', 'sn_machine_maturity', 'sn_provenance_maturity' );
}

/**
 * Does this content carry one of them? PURE apart from has_shortcode().
 *
 * @param string $content Post content.
 * @return bool
 */
function sn_maturity_layout_wanted( $content ) {
	foreach ( sn_maturity_layout_shortcodes() as $tag ) {
		if ( has_shortcode( (string) $content, $tag ) ) {
			return true;
		}
	}
	return false;
}

/** Register the sheet once, so the head path and the render path share it. */
function sn_maturity_layout_register() {
	wp_register_style( 'sn-maturity-layout-front', plugins_url( 'assets/maturity-layout-front.css', SNT_PATH . 'signal-and-noise-tools.php' ), array(), snt_asset_ver( SNT_PATH . 'assets/maturity-layout-front.css' ) );
}

/** Enqueue the sheet in the head on a page that wants it. */
function sn_maturity_layout_enqueue() {
	sn_maturity_layout_register();
	$post = get_post();
	if ( is_singular() && $post && sn_maturity_layout_wanted( (string) $post->post_content ) ) {
		wp_enqueue_style( 'sn-maturity-layout-front' );
	}
}

/**
 * The fallback: a maturity shortcode that renders from somewhere other than
 * the post's own content (a synced pattern, a template, a content filter)
 * still gets the sheet, in the footer (Codex on #1943). The head path above
 * stays the first-paint path; this one only fills the gap.
 *
 * @param string $output Rendered shortcode output, returned unchanged.
 * @param string $tag    Shortcode tag.
 * @return string
 */
function sn_maturity_layout_on_render( $output, $tag ) {
	if ( in_array( $tag, sn_maturity_layout_shortcodes(), true ) && function_exists( 'wp_enqueue_style' ) ) {
		sn_maturity_layout_register();
		wp_enqueue_style( 'sn-maturity-layout-front' );
	}
	return $output;
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_enqueue_scripts', 'sn_maturity_layout_enqueue' );
	add_filter( 'do_shortcode_tag', 'sn_maturity_layout_on_render', 10, 2 );
}
