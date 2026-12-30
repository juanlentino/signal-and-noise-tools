<?php
/**
 * Signal & Noise Tools: the live strip at the top of [sn_public_stats].
 *
 * /stats is edge-cached HTML, so this paints only the shell: assets/live-now.js
 * fills the figures from the public live route (inc/analytics-live.php). The
 * markup says "not read" (a reader without script and the Markdown twin read
 * it); where script runs, public-stats-front.css hides each part still marked
 * data-sn-live-pending until the first answer, so no "NOT READ" flashes in
 * display type (2026-10-31), and a read that fails writes the words again. A number baked into a page the edge keeps
 * for hours would be wrong for most of that time. Without JavaScript the
 * strip says the live figures need it; a figure that cannot be read stays
 * "not read" (an em dash until 2026-10-12), never 0.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/spanish-text.php';

/**
 * The strip's markup. PURE.
 *
 * @return string
 */
function sn_public_stats_live_html() {
	$fig = static function ( $key, $label, $sub, $extra = '' ) {
		$attrs = '';
		foreach ( sn_analytics_live_attrs( $key, 'human' ) as $k => $v ) {
			$attrs .= ' ' . esc_attr( $k ) . '="' . esc_attr( $v ) . '"';
		}
		return '<div class="sn-public-stats__live-fig">'
			. '<span class="sn-public-stats__live-n"' . $attrs . ' data-sn-live-pending>' . esc_html__( 'not read', 'signal-and-noise-tools' ) . '</span>'
			. '<span class="sn-public-stats__live-l">' . esc_html( $label ) . '</span>'
			. '<span class="sn-public-stats__sub">' . esc_html( $sub ) . '</span>'
			. $extra
			. '</div>';
	};
	// The last hour under Reading now: twelve 5-minute bars, drawn by
	// live-now.js; the note under them says the same thing in words.
	$hour = '<svg class="sn-public-stats__live-hour" data-sn-live-hour viewBox="0 0 240 34" preserveAspectRatio="none" role="img" aria-labelledby="sn-public-stats-live-hour-note"></svg>'
		. '<span class="sn-public-stats__live-ax" aria-hidden="true"><span>' . esc_html__( 'an hour ago', 'signal-and-noise-tools' ) . '</span><span>' . esc_html__( 'now', 'signal-and-noise-tools' ) . '</span></span>'
		. '<span class="sn-public-stats__sub" id="sn-public-stats-live-hour-note" data-sn-live-hour-note>' . esc_html__( 'Readers per 5 minutes over the last hour.', 'signal-and-noise-tools' ) . '</span>';
	// data-sn-live-busy: the script sets aria-busy while it waits (set here, it
	// would never clear for a reader without script).
	return '<section class="sn-public-stats__live" aria-labelledby="sn-public-stats-live-h" data-sn-live-busy>'
		. '<h2 id="sn-public-stats-live-h" class="sn-public-stats__live-h">' . esc_html__( 'Live', 'signal-and-noise-tools' ) . '</h2>'
		. '<div class="sn-public-stats__live-row">'
		. $fig( 'now', __( 'Reading now', 'signal-and-noise-tools' ), __( 'readers active in the last 5 minutes', 'signal-and-noise-tools' ), $hour )
		. $fig( 'today', __( 'Views today', 'signal-and-noise-tools' ), __( 'presumed human pageviews since midnight, site time', 'signal-and-noise-tools' ) )
		. '</div>'
		// Being read now: filled by live-now.js; only published public pages.
		. '<div class="sn-public-stats__live-pages">'
		. '<h3 id="sn-public-stats-live-pages-h">' . esc_html__( 'Being read now', 'signal-and-noise-tools' ) . '</h3>'
		. '<ol class="sn-public-stats__top" aria-labelledby="sn-public-stats-live-pages-h" data-sn-live-pages><li class="sn-public-stats__live-empty" data-sn-live-pending>' . esc_html__( 'not read', 'signal-and-noise-tools' ) . '</li></ol>'
		. '</div>'
		. '<p class="sn-public-stats__live-meta" data-sn-live-meta>' . esc_html__( 'The live figures need JavaScript.', 'signal-and-noise-tools' ) . '</p>'
		. '</section>';
}

/**
 * The updater, on the page that carries the shortcode: public route, 60 s.
 * Its config rides in sn_public_stats_live_config_tag(), not
 * wp_localize_script: localize prints an executing inline script whose bytes
 * vary, which a strict script-src (no 'unsafe-inline') blocks (2026-10-20).
 *
 * @return void
 */
function sn_public_stats_live_enqueue() {
	wp_enqueue_script( 'sn-live-now' );
}

/**
 * The config for live-now.js as a JSON data block. A non-JavaScript type runs
 * nothing, so CSP neither executes nor checks it; the deferred script reads
 * it by id. JSON_HEX_TAG leaves no "<" that could close the element.
 *
 * @return string
 */
function sn_public_stats_live_config_tag() {
	$cfg = array(
		'url'      => rest_url( 'signal-noise/v1/live' ),
		'interval' => 60,
		/* translators: %s: the time the live figures were last read, e.g. 14:03. */
		'updated'  => __( 'Updated %s', 'signal-and-noise-tools' ),
		'unknown'  => __( 'Not measured right now.', 'signal-and-noise-tools' ),
		'nobody'   => __( 'Nobody on a page right now.', 'signal-and-noise-tools' ),
		'readers'  => __( 'readers', 'signal-and-noise-tools' ),
		'reader'   => __( 'reader', 'signal-and-noise-tools' ),
		/* translators: 1: most readers in one 5-minute slot, 2: when, e.g. "10 minutes ago". */
		'hourPeak' => __( 'Peak %1$s, %2$s. Readers per 5 minutes over the last hour.', 'signal-and-noise-tools' ),
		/* translators: %s: minutes. */
		'agoMin'   => __( '%s minutes ago', 'signal-and-noise-tools' ),
		'agoNow'   => __( 'in the last 5 minutes', 'signal-and-noise-tools' ),
		'hourNone' => __( 'No readers in the last hour.', 'signal-and-noise-tools' ),
		'notRead'  => __( 'not read', 'signal-and-noise-tools' ),
		'home'     => __( 'Home', 'signal-and-noise-tools' ),
		'locale'   => sn_es_drawing() ? SN_LANG_ES_TAG : '', // a page in Spanish, and the form of its figures and hours; '' is English, and the visitor's own.
	);
	return '<script type="application/json" id="sn-live-now-config">' . wp_json_encode( $cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES ) . '</script>';
}
