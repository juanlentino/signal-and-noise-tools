<?php
/**
 * Signal & Noise Tools: the six desktop widgets.
 *
 * Registered on `init` priority 6. ORDER IS REGISTRATION ORDER:
 * openstation_register_widget() has no `sort` arg (seed.push,
 * src/widgets/registry.ts), so the order below is the order on the desktop.
 *
 * Read the block comment below before changing a default height: each one says
 * whether it is MEASURED or BUDGETED, and against what. The loader,
 * inc/desktop-mode-integration.php, carries the notes that span the modules.
 *
 * @package SignalNoiseTools
 * @since 1.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the desktop widgets (init:6).
 *
 * MUST be `init`: the shell reads the widget registry eagerly at
 * admin_enqueue_scripts:10, before any same-priority callback of ours.
 */
add_action( 'init', function() {
	if ( ! snt_os_active() ) {
		return;
	}

	// Its own availability check: the shell could ship commands without widgets.
	if ( snt_os_register_widget_available() ) {
		// The shell copies label, description and icon onto the widget def; its
		// picker lists the description under the label.
		//
		// Every card is movable + resizable; both default FALSE in the shell.
		// `movable` renders a thin chrome header (grip + label + remove) and drag
		// starts ONLY from that chrome, so the buttons inside a card stay
		// clickable; `resizable` adds the 8 grip handles. The column drives the
		// geometry while a card is docked: the default_* sizes apply the first
		// time a card floats.
		//
		// ONE WIDGET PER DOMAIN, so the same number never shows on two cards.
		//
		// THE GEOMETRY, measured against OpenStation 1.0.0's own
		// assets/css/desktop.css with the real DOM `frame.ts` builds (card >
		// chrome > body), at the docked column width:
		//
		//   card width  = 320 (.os-widgets) − 2×4 (.os-widgets__list padding)
		//               = 312
		//   chrome      = 6 + 20 (the 20×20 close/redock tiles are the tallest
		//                 children) + 6 + 1px border = 33
		//   body        = content + 2×16 padding
		//
		// default_width is 312 for EVERY card, exactly the docked width, so
		// taking a card off the column does not reflow its contents mid drag.
		//
		// default_height is the size a card starts at the first time it floats.
		// MEASURED means read off the real card; BUDGETED means added up from its
		// rows, so measure it live before trimming. A saved layout keeps its own
		// height.
		//
		// fit_content (OpenStation 1.1.15, WordPress/openstation #988/#989):
		// when the content needs more room than the card's height, a floating
		// card grows to fit it, capped at the smaller of max_height and the
		// bottom of the work area (20px of air); SN sets no max_height, so the
		// work area is the cap. When the content shrinks it shrinks back, never
		// below the height the owner saved (or default_height on a card never
		// resized). Past the cap the body scrolls. Width and position never
		// change, and only a vertical pull sets a new saved height; a pull
		// shorter than the content grows back on release.
		//
		// min_* are FLOORS, not targets: 240 × 120 keeps a `label … value` row
		// legible and leaves room for chrome + padding + a headline. They are a
		// legibility judgment, not a measurement.
		$sn_drag = array(
			'movable'       => true,
			'resizable'     => true,
			'min_width'     => 240,
			'min_height'    => 120,
			'default_width' => 312,
			'fit_content'   => true,
		);

		// The ids are stored in the owner's desktop layout, so they stay as they
		// are whatever the label says: sn-site-views is SN Traffic, sn-health is
		// SN Systems, sn-anchors is SN Provenance. Do not reuse a retired id, a
		// saved layout may still hold its slot: sn-audience, sn-rss-subscribers,
		// sn-uptime, sn-cron, sn-quick-actions, sn-machine-readers, sn-pulse,
		// sn-cache.
		snt_os_register_widget( 'sn-site-views', array_merge( $sn_drag, array(
			'label'          => 'SN Traffic',
			'description'    => 'Views over 14 days with the trend, then who came and from where: countries, devices, sources, Hacker News, search, feed subscribers, top pages.',
			'icon'           => 'dashicons-chart-area',
			'script'         => 'sn-desktop-mode-widget-views',
			// BUDGETED: headline, today row, sparkline, delta, top pages and link
			// ~360; four groups at a hairline and a heading (~36) each and ~20px a
			// row (3 countries, 4 sources, 1 Hacker News story at up to two lines, 3
			// one-line rows for devices, search and feed), ~760 in all; This week (a
			// hairline, a heading and three rows) ~96; the reach row ~30; the
			// busiest state (Campaigns: 2 rows and "+N more") ~60; the forecast line
			// (up to two lines), the Read at foot and the surge line, together ~60. A
			// Campaigns group, shown only when a tagged link was followed, takes ~100.
			'default_height' => 1010,
		) ) );

		snt_os_register_widget( 'sn-reading', array_merge( $sn_drag, array(
			'label'          => 'SN Reading',
			'description'    => 'What readers do here: scroll depth, time per view, visits, custom events, Core Web Vitals.',
			'icon'           => 'dashicons-book-alt',
			'script'         => 'sn-desktop-mode-widget-groups',
			// BUDGETED: a window line, a heading per group with its rows at ~22px,
			// and the link.
			'default_height' => 575,
		) ) );

		// "Is the queue fed, and what goes out next." Fetch-on-render via the
		// content-queue ability; labels are the site timezone's.
		snt_os_register_widget( 'sn-queue', array_merge( $sn_drag, array(
			'label'          => 'SN Queue',
			'description'    => 'The coming six weeks as a calendar with a dot per scheduled note, the selected day\'s notes (the next up first), how far ahead the queue covers ("Covered through Jan 25, 2027 (103 days)") with the scheduled count, the drafts by title with a suggested slot each (never scheduled), any gap in the schedule, and the last three published.',
			'icon'           => 'dashicons-calendar-alt',
			'script'         => 'sn-desktop-mode-widget-queue',
			// MEASURED on the live desk with the real queue (26 scheduled, six week
			// rows, the next-up box with a three-line title, the stats row, one
			// cadence line at its longest, three published and the link), chrome
			// included: 627 at 265 wide, 585 at 312, + 19 for the runway sentence,
			// which cannot share its row with the counts below about 360 wide. So
			// 650 starts with one cadence line in view. The busiest state (an
			// overdue line, the gap line, three drafts and three Later rows, ~180px
			// more) grows the card (fit_content).
			'default_height' => 650,
		) ) );

		snt_os_register_widget( 'sn-health', array_merge( $sn_drag, array(
			'label'          => 'SN Systems',
			'description'    => 'Uptime, content-health checks and scheduled cron in one line when all is well, and what is wrong when not. Clear DB overrides.',
			'icon'           => 'dashicons-shield-alt',
			'script'         => 'sn-desktop-mode-widget-health',
			// BUDGETED: the verdict line, three sections at a hairline, a heading and
			// one row (~52 each), the full-width button (~44), the link, chrome and
			// padding = ~360 when all is clear; the Availability and Response rows
			// ~40; the busiest state (2 checks, 2 could-not-run, 2 monitors down, each
			// with "+N more") ~60; the Edge and Cache sections, the cron-day row,
			// incidents and slowest ~140.
			'default_height' => 600,
		) ) );

		snt_os_register_widget( 'sn-deploy-status', array_merge( $sn_drag, array(
			'label'          => 'SN Deploy Status',
			'description'    => 'Theme, plugin, and worker versions with last deploy time, and a forced update check.',
			'icon'           => 'dashicons-update',
			'script'         => 'sn-desktop-mode-widget',
			// MEASURED at ~450 on the owner's desk: the two-row grid, five worker rows
			// (~22px each), three group headings, two hairlines, the workers' own
			// deploy line and the Check for updates button.
			'default_height' => 470,
		) ) );

		// Pending Notes with their live in-flight Bitcoin tx (N/6, captured by the
		// worker's pending callbacks) + a Sweep action; idles at an honest "N notes
		// anchored". Fetch-on-render via the anchor-status ability: the aggregate
		// walks every Note's chain meta, which must never ride a page-load
		// localize. The machine readers ride under it (the edge sensor, never
		// summed with SN Traffic's beacon readership).
		snt_os_register_widget( 'sn-anchors', array_merge( $sn_drag, array(
			'label'          => 'SN Provenance',
			'description'    => 'Anchor status with an on-demand sweep, the Internet Archive run, and who reads by machine: identity and declared AI-training reads.',
			'icon'           => 'dashicons-admin-links',
			'script'         => 'sn-desktop-mode-widget-anchors',
			// BUDGETED on a measured idle card (167; 194 with two pending rows): the
			// Internet Archive line (wraps to three); the machine readers (a hairline,
			// a heading, up to five rows, ~136); the second link wrapping the action
			// row (~28); the rights-files row and the top crawler family row (~20
			// each); the busiest state (2 recording, 2 pending, each with "+N more")
			// ~60; signatures, rights evidence, last posted and DOIs ~100.
			'default_height' => 620,
		) ) );
	}
}, 6 );
