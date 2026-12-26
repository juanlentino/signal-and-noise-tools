<?php
/**
 * Signal & Noise — the operations explainer ([sn_ops_maturity]).
 * Fifth maturity sibling: how the site watches itself — scheduled health
 * scans, outside-in uptime probes, plain-language narration of scheduled
 * work, clean updates, and gated, versioned change. Drawn by
 * sn_maturity_page(). The principles here are the codified lessons
 * of real incidents (the healthy-readout trap, zero-vs-unknown, left-over
 * files): that lineage is the page's authority.
 *
 * SECURITY CONTRACT (test-enforced in tests/maturity-family.php): model,
 * never levers — no check names, hook names, endpoint paths, hosts, vendor
 * names, or internal prefixes in any rendered format.
 *
 * @package SignalNoiseTools @since 10.11.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/maturity-page.php'; // sn_maturity_page(): the markup and the stylesheet.

/** @return array<string,array{0:string,1:string,2:string}> */
function sn_ops_maturity_layers() {
	return array(
		'watch'   => array( __( 'Watch', 'signal-and-noise-tools' ), __( 'What checks the site?', 'signal-and-noise-tools' ), __( 'A scheduled health scan runs more than a dozen independent checks across the stack and raises a standing attention flag when anything reads wrong - a flag that stays up until a person clears the cause', 'signal-and-noise-tools' ) ),
		'probe'   => array( __( 'Probe', 'signal-and-noise-tools' ), __( 'Who watches from outside?', 'signal-and-noise-tools' ), __( 'Uptime is probed from outside the site\'s own infrastructure, because a server reporting itself healthy proves little about whether readers can reach it', 'signal-and-noise-tools' ) ),
		'narrate' => array( __( 'Narrate', 'signal-and-noise-tools' ), __( 'Can the site explain itself?', 'signal-and-noise-tools' ), __( 'Scheduled work leaves a plain-language narration of what ran and what changed, so "what happened overnight" is a read, not an investigation', 'signal-and-noise-tools' ) ),
		'clean'   => array( __( 'Clean', 'signal-and-noise-tools' ), __( 'What happens to leftovers?', 'signal-and-noise-tools' ), __( 'A theme or plugin update replaces the whole folder of the old version, so its files do not stay behind', 'signal-and-noise-tools' ) ),
		'gate'    => array( __( 'Gate', 'signal-and-noise-tools' ), __( 'How does change arrive?', 'signal-and-noise-tools' ), __( 'Every change ships through automated review gates and lands versioned and tagged, with the changelog public - so what is running is always a fact, never a guess', 'signal-and-noise-tools' ) ),
	);
}

/** @return array<string,array{0:string,1:string}> */
function sn_ops_maturity_scope() {
	$scope = array(
		'health'    => array( __( 'Health scans', 'signal-and-noise-tools' ), 'live' ),
		'uptime'    => array( __( 'Outside-in uptime', 'signal-and-noise-tools' ), 'live' ),
		'narration' => array( __( 'Overnight narration', 'signal-and-noise-tools' ), 'live' ),
		'janitor'   => array( __( 'Clean updates', 'signal-and-noise-tools' ), 'live' ),
		'gates'     => array( __( 'Release gates', 'signal-and-noise-tools' ), 'live' ),
	);
	return apply_filters( 'sn_ops_maturity_scope', $scope );
}

/** @return string[] */
function sn_ops_maturity_principles() {
	return array(
		__( 'A healthy readout must be able to go red: any check that cannot fail is decoration.', 'signal-and-noise-tools' ),
		__( 'Silence is not success - scheduled work reports what it did, and a quiet failure is treated as the worst kind.', 'signal-and-noise-tools' ),
		__( 'Zero and unknown are different answers, and the site never confuses them.', 'signal-and-noise-tools' ),
		__( 'An unreachable check reads unreachable, never failed and never passed.', 'signal-and-noise-tools' ),
		__( 'The site is watched from outside itself; self-reporting alone is not evidence.', 'signal-and-noise-tools' ),
		__( 'A theme or plugin update replaces the old version whole: files that are no longer part of it do not stay behind.', 'signal-and-noise-tools' ),
		__( 'Machines review every change before a person ships it, and every release is tagged and reversible.', 'signal-and-noise-tools' ),
		__( 'Operational history is kept: what ran, when, and what it touched.', 'signal-and-noise-tools' ),
		// THE NINTH. Graduated off the hub roadmap board (v13.18.0) when the
		// Operations done column reached the ceiling. Only half of that row was
		// new here: its "unknown" discipline is already the third principle
		// above, so this sentence carries the half stated nowhere on this page --
		// consolidation, that the signals answer from ONE surface. Model level
		// throughout, per this file's security contract: no check is named.
		__( 'Operational state answers from one surface, not several - what the site checks of itself, what runs on a schedule, whether readers can reach it, and what is deployed are read in the same place, and any of them may answer unknown.', 'signal-and-noise-tools' ),
		// THE TENTH. Graduated off the hub roadmap board (2026-08-28) when the
		// Operations done column reached the ceiling again. The morning brief's
		// narration half already stands as this page's Narrate layer; this
		// sentence carries the half stated nowhere -- the injection posture of
		// operational mail. Model level per this file's security contract: the
		// PRACTICE, not the pipeline.
		__( 'What the site mails its owner is built from operational facts alone - no generated prose and no reader-facing content rides the path, so nothing written into a page can arrive in the inbox wearing the site\'s own voice.', 'signal-and-noise-tools' ),
	);
}

/**
 * [sn_ops_maturity format="full|table|principles|scope|compact"], drawn by sn_maturity_page().
 *
 * @param array|string $atts Shortcode attributes (core passes '' when bare).
 * @return string
 */
function sn_ops_maturity_shortcode( $atts = array() ) {
	return sn_maturity_page(
		'sn_ops_maturity',
		$atts,
		'sn-ops-maturity',
		array(
			'title'       => __( 'How this site runs itself', 'signal-and-noise-tools' ),
			'intro'       => __( 'Five layers of self-operation, each shaped by an incident that taught it something. The site checks itself on a schedule, gets checked from outside, narrates its own overnight work, replaces old versions whole, and only changes through gates.', 'signal-and-noise-tools' ),
			'rows'        => sn_ops_maturity_layers(),
			'principles'  => sn_ops_maturity_principles(),
			'compact'     => __( 'The site checks itself on a schedule, gets checked from outside, narrates its own work, replaces old versions whole, and only changes through gates.', 'signal-and-noise-tools' ),
			'scope_title' => __( 'Coverage', 'signal-and-noise-tools' ),
			'scope'       => 'sn_ops_maturity_scope',
		)
	);
}
add_shortcode( 'sn_ops_maturity', 'sn_ops_maturity_shortcode' );
