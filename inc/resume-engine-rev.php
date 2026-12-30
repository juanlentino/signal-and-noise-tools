<?php
/**
 * Signal & Noise Tools: renders /resume again once per page-engine revision.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * v10.37.4+ — version-keyed /resume regenerate, replacing the
 * one-shot-per-tweak pattern (v8 was the last): bump the rev whenever
 * sn_resume_hero_blocks() (or any body-shaping engine code) changes and
 * the stored body re-renders once on the next admin load after update.
 * A change that only spells the same look another way (a theme name for a
 * typed value) keeps the rev: the stored page takes it the next time the
 * plugin writes that page (a published résumé, a new PDF, the Spanish text).
 */
const SN_RESUME_ENGINE_REV = 8; // 8 = the bands follow the order of Sections (owner, 2026-12-30); 7 = the one résumé (owner, 2026-11-12): one body from the operations settings, no switch, marks or hunks, the kicker and the verified-credits line; 2 = eyebrow band kicker above the hero columns; 3 = publication cards drop constrained layout (full-width titles); 4 = two lanes and receipt marks (brief #2); 5 = the layout pass (switch beside the title, built grid, h2 headline, receipts out of headings, no duplicate paper mark, nbsp before the rail dots); 6 = edition marks (what only one lane holds, hunks to the other lane's bands, h2 anchors, the legend and formats lines).

/**
 * Re-render /resume once per engine revision, and once after its PDF is
 * withdrawn (inc/resume-pdf/withdraw.php), on an admin load by somebody who can
 * publish pages. /cv/ follows: the revision is part of its sync state
 * (inc/resume-es.php).
 */
function sn_resume_engine_regen() {
	if ( SN_RESUME_ENGINE_REV === (int) get_option( 'sn_resume_engine_rev' ) || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	if ( sn_page_schedule_overdue( SN_RESUME_SLUG ) ) {
		return; // the next admin load tries again.
	}
	sn_resume_sync_page();
	update_option( 'sn_resume_engine_rev', SN_RESUME_ENGINE_REV, false );
}
add_action( 'admin_init', 'sn_resume_engine_regen' );
