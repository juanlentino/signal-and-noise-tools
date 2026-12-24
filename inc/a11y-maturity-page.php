<?php
/**
 * Signal & Noise — the accessibility explainer ([sn_a11y_maturity]).
 * Sixth maturity sibling: the existing /accessibility/ page's claims,
 * restated in the family skeleton. Every claim here mirrors what that page
 * already publishes (skip links, keyboard, reduced motion, forced colors,
 * WCAG 2.1 AA self-assessed, and the named gaps) — this module adds FORMAT,
 * never new claims. Scope statuses deliberately mirror the published gaps
 * as 'planned' so the coverage map is honest by construction.
 *
 * @package SignalNoiseTools @since 10.11.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/maturity-page.php'; // sn_maturity_page(): the markup and the stylesheet.

/** @return array<string,array{0:string,1:string,2:string}> */
function sn_a11y_maturity_layers() {
	return array(
		'reach' => array( __( 'Reach', 'signal-and-noise-tools' ), __( 'Can everyone get in?', 'signal-and-noise-tools' ), __( 'Skip links, landmarks, and a heading order a screen reader can walk - structure first, styling second', 'signal-and-noise-tools' ) ),
		'drive' => array( __( 'Drive', 'signal-and-noise-tools' ), __( 'Can everyone operate it?', 'signal-and-noise-tools' ), __( 'Full keyboard navigation with visible focus; nothing on the site requires a pointer', 'signal-and-noise-tools' ) ),
		'calm'  => array( __( 'Calm', 'signal-and-noise-tools' ), __( 'Does it respect settings?', 'signal-and-noise-tools' ), __( 'A reduced-motion preference is honored as an instruction, and forced-colors and high-contrast modes are supported rather than fought', 'signal-and-noise-tools' ) ),
		'read'  => array( __( 'Read', 'signal-and-noise-tools' ), __( 'Can everyone read it?', 'signal-and-noise-tools' ), __( 'Type scale, contrast, and spacing designed to a named standard - WCAG 2.1 AA, self-assessed, with the assessor named as the site itself', 'signal-and-noise-tools' ) ),
		'admit' => array( __( 'Admit', 'signal-and-noise-tools' ), __( 'What is still broken?', 'signal-and-noise-tools' ), __( 'The gaps are published next to the wins, with a way to report what the self-assessment missed', 'signal-and-noise-tools' ) ),
	);
}

/** @return array<string,array{0:string,1:string}> */
function sn_a11y_maturity_scope() {
	// Planned rows (SVG alt text, third-party embeds) moved to the hub-wide
	// [sn_maturity_roadmap] — the per-page scope shows what acts TODAY; the
	// roadmap owns the future tense. The seam still accepts 'planned' rows
	// via the filter for the release that flips one live.
	$scope = array(
		'keyboard' => array( __( 'Keyboard navigation', 'signal-and-noise-tools' ), 'live' ),
		'motion'   => array( __( 'Reduced motion', 'signal-and-noise-tools' ), 'live' ),
		'colors'   => array( __( 'Forced colors', 'signal-and-noise-tools' ), 'live' ),
	);
	return apply_filters( 'sn_a11y_maturity_scope', $scope );
}

/** @return string[] */
function sn_a11y_maturity_principles() {
	return array(
		__( 'Accessibility is a design-system requirement, not a bolt-on.', 'signal-and-noise-tools' ),
		__( 'Self-assessed means exactly that: the standard is named, and so is who checked.', 'signal-and-noise-tools' ),
		__( 'The gaps are published next to the wins.', 'signal-and-noise-tools' ),
		__( 'Motion asks permission: a reduced-motion setting is an instruction, not a suggestion.', 'signal-and-noise-tools' ),
		__( 'Forced colors are the reader\'s choice; the site adapts to them, never overrides them.', 'signal-and-noise-tools' ),
		__( 'Keyboard is a first-class input, not a fallback.', 'signal-and-noise-tools' ),
		__( 'A report from a reader outranks the self-assessment.', 'signal-and-noise-tools' ),
		__( 'Decoration never carries meaning alone.', 'signal-and-noise-tools' ),
		// THE NINTH. Graduated off the hub roadmap board (v12.6.3) when the
		// Accessibility done column filled: the board's done ceiling forces a
		// shipped row down a level rather than letting the column grow, and
		// this page is where it lands. Longer than its siblings because it
		// carries a mechanism, not an aphorism -- the same asymmetry the AI
		// page took on for the same reason.
		__( 'Structural scans repair heading order, and every repair is fingerprint-bound - a fix that cannot prove the block is still where it was does not land.', 'signal-and-noise-tools' ),
		// THE TENTH. Graduated off the hub roadmap board (v13.8.2) when the
		// Accessibility done column filled again — the same ceiling, the same
		// landing. Mechanism-bearing like the ninth: it is the per-palette
		// contrast discipline that shipped as the source half of the audit
		// whose computed half (theme v12.8.0) filled the column.
		__( 'Contrast is enforced per palette, never per token - every ink/surface pair re-checked against each palette the site serves, and non-text edges held to 3:1 with alpha composited against the real surface beneath, not assumed opaque.', 'signal-and-noise-tools' ),
		// THE ELEVENTH and TWELFTH. Graduated off the hub roadmap board
		// (v13.18.0) when the Accessibility done column reached the ceiling a
		// third time. They arrive as a PAIR by owner direction: coverage and
		// quality are one story in two halves, and landing only the older would
		// have left this page explaining whether a description exists while the
		// board still carried whether it is any good.
		__( 'A description is checked as the name a screen reader would announce, never as an attribute - artwork drawn inline carries no alt attribute to find, so a sweep that looks for one calls every drawing broken.', 'signal-and-noise-tools' ),
		__( 'Coverage is not quality: a filename echoed, a caption repeated, or a description naming a category rather than the picture is raised for a person to accept or reject - never silently rewritten.', 'signal-and-noise-tools' ),
	);
}

/**
 * [sn_a11y_maturity format="full|table|principles|scope|compact"], drawn by sn_maturity_page().
 *
 * @param array|string $atts Shortcode attributes (core passes '' when bare).
 * @return string
 */
function sn_a11y_maturity_shortcode( $atts = array() ) {
	return sn_maturity_page(
		'sn_a11y_maturity',
		$atts,
		'sn-a11y-maturity',
		array(
			'title'       => __( 'How accessibility works here', 'signal-and-noise-tools' ),
			'intro'       => __( 'Five layers, from structure a screen reader can walk to a public list of what is still broken. The standard is WCAG 2.1 AA, self-assessed, and the honest part is the last layer: the gaps are named, and a reader\'s report outranks the assessment.', 'signal-and-noise-tools' ),
			'rows'        => sn_a11y_maturity_layers(),
			'principles'  => sn_a11y_maturity_principles(),
			'compact'     => __( 'Accessibility as a design-system requirement, to a named standard, with the remaining gaps published next to the wins.', 'signal-and-noise-tools' ),
			'scope_title' => __( 'Coverage', 'signal-and-noise-tools' ),
			'scope'       => 'sn_a11y_maturity_scope',
		)
	);
}
add_shortcode( 'sn_a11y_maturity', 'sn_a11y_maturity_shortcode' );
