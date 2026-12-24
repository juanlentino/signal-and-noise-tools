<?php
/**
 * Signal & Noise: the seven system pages of the maturity hub, drawn from the
 * words that each *-maturity-page.php passes in. The format attribute, the
 * markup, the escaping and the stylesheet live here.
 *
 * @package SignalNoiseTools
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/asset-ver.php'; // snt_asset_ver(): the file timestamp for `ver`.

/**
 * [sn_*_maturity format="full|table|principles|scope|compact"]
 *
 * An unknown format falls back to 'full', and so does 'scope' on a page without
 * a coverage map. A status outside live, planned and never renders as 'planned'.
 * Neither value reaches a class attribute raw. The stylesheet is enqueued here
 * only, so it ships with the markup. Returns, never echoes.
 *
 * @param string       $tag    Shortcode tag.
 * @param array|string $atts   Shortcode attributes (core passes '' when bare).
 * @param string       $prefix The page's class prefix, a literal.
 * @param array        $page   The words: title, intro, rows (slug => [name,
 *                             question, engine]), principles, compact. Optional:
 *                             column (heading over the names), scope_title with
 *                             scope (callable: slug => [name, status]), extra
 *                             (callable: escaped HTML after the table, full only).
 * @return string Escaped HTML.
 */
function sn_maturity_page( $tag, $atts, $prefix, array $page ) {
	$atts    = shortcode_atts( array( 'format' => 'full' ), $atts, $tag );
	$formats = isset( $page['scope'] ) ? array( 'table', 'principles', 'scope', 'compact' ) : array( 'table', 'principles', 'compact' );
	$format  = in_array( $atts['format'], $formats, true ) ? $atts['format'] : 'full';
	$full    = 'full' === $format;
	wp_enqueue_style( 'sn-maturity-front', plugins_url( 'assets/maturity-front.css', SNT_PATH . 'signal-and-noise-tools.php' ), array(), snt_asset_ver( SNT_PATH . 'assets/maturity-front.css' ) );

	$out = '<div class="' . $prefix . ' ' . $prefix . '--' . esc_attr( $format ) . '">';
	if ( $full ) {
		$out .= '<h2>' . esc_html( $page['title'] ) . '</h2><p>' . esc_html( $page['intro'] ) . '</p>';
	}
	if ( $full || 'table' === $format ) {
		$out .= '<table class="' . $prefix . '-table"><thead><tr><th>' . esc_html( $page['column'] ?? __( 'Layer', 'signal-and-noise-tools' ) ) . '</th><th>' . esc_html__( 'Question', 'signal-and-noise-tools' ) . '</th><th>' . esc_html__( 'Engine', 'signal-and-noise-tools' ) . '</th></tr></thead><tbody>';
		foreach ( $page['rows'] as $slug => $row ) {
			$out .= '<tr class="' . $prefix . '-row--' . esc_attr( $slug ) . '"><td>' . esc_html( $row[0] ) . '</td><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
		}
		$out .= '</tbody></table>';
	}
	if ( $full && isset( $page['extra'] ) ) {
		$out .= $page['extra']();
	}
	if ( $full || 'principles' === $format ) {
		$out .= '<h3>' . esc_html__( 'Honest by construction', 'signal-and-noise-tools' ) . '</h3><ul class="' . $prefix . '-principles">';
		foreach ( $page['principles'] as $principle ) {
			$out .= '<li>' . esc_html( $principle ) . '</li>';
		}
		$out .= '</ul>';
	}
	if ( isset( $page['scope'] ) && ( $full || 'scope' === $format ) ) {
		$labels = array( 'live' => __( 'live', 'signal-and-noise-tools' ), 'planned' => __( 'planned', 'signal-and-noise-tools' ), 'never' => __( 'never', 'signal-and-noise-tools' ) );
		$out   .= '<h3>' . esc_html( $page['scope_title'] ) . '</h3><div class="' . $prefix . '-scope">';
		foreach ( $page['scope']() as $slug => $s ) {
			$status = ( isset( $s[1] ) && in_array( $s[1], array_keys( $labels ), true ) ) ? $s[1] : 'planned';
			$out   .= '<span class="' . $prefix . '-scope-badge ' . $prefix . '-scope-badge--' . esc_attr( $status ) . '"><strong>' . esc_html( $s[0] ?? $slug ) . '</strong> ' . esc_html( $labels[ $status ] ) . '</span>';
		}
		$out .= '</div>';
	}
	if ( 'compact' === $format ) {
		$out .= '<p class="' . $prefix . '-compact-intro">' . esc_html( $page['compact'] ) . '</p><div class="' . $prefix . '-strip">';
		foreach ( $page['rows'] as $slug => $row ) {
			$out .= '<span class="' . $prefix . '-badge ' . $prefix . '-badge--' . esc_attr( $slug ) . '">' . esc_html( $row[0] ) . '</span>';
		}
		$out .= '</div>';
	}
	return $out . '</div>';
}
