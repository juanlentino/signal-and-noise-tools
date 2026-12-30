<?php
/**
 * Signal & Noise — admin POST action handlers (loader).
 *
 * The handlers live in inc/admin-post-actions/, one file per domain.
 *
 * Every handler is fn( array $post ): string that performs the action's side
 * effects (option writes, filter dispatch, module calls) and returns a
 * ?sn_flash=… code, and sn_handle_admin_post() (inc/admin-post-handler.php)
 * routes to it through the sn_admin_post_handlers() map. That map binds an
 * action name to a function NAME, never to a file, so no consumer knows which
 * file holds a handler.
 *
 * Handlers receive the RAW $_POST and unslash per-field. save_identity passes
 * the raw array straight to sn_settings_save(), which wp_unslash()es the
 * whole payload itself: without that, every save adds one backslash layer to
 * every apostrophe.
 *
 * This file is required BY PATH from signal-and-noise-tools.php and from the
 * test suite, so it stays even though it declares nothing itself.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// __DIR__ rather than SNT_PATH: the test suite requires this file without the
// plugin bootstrap, so that constant is not guaranteed to be defined. Order
// matches the order the functions had in the pre-split file; the contract makes
// it irrelevant, but preserving it removes a variable.
require_once __DIR__ . '/admin-post-actions/system.php';
require_once __DIR__ . '/admin-post-actions/cloudflare.php';
require_once __DIR__ . '/admin-post-actions/health-insights.php';
require_once __DIR__ . '/admin-post-actions/webhooks.php';
require_once __DIR__ . '/admin-post-actions/reports.php';
require_once __DIR__ . '/admin-post-actions/gsc-indexing.php'; // 2026-10-31: Integrity > Reports > Indexing, Mark requested and Check now
require_once __DIR__ . '/admin-post-actions/content.php';
require_once __DIR__ . '/admin-post-actions/workflow.php'; // 21.7.0: Content > Workflow (/workflow)
require_once __DIR__ . '/admin-post-actions/resume-draft.php'; // 19.9.0: /resume drafts (save, preview, publish, discard, revert)
require_once __DIR__ . '/admin-post-actions/scans.php';
require_once __DIR__ . '/admin-post-actions/monitoring.php';
require_once dirname( __DIR__ ) . '/inc/ai-model-catalog.php'; // 21.0.0: the model lists, the defaults, and the owner's typed ids
require_once __DIR__ . '/admin-post-actions/theme-ai.php';
require_once __DIR__ . '/admin-post-actions/reading.php'; // Notes per page and JSON feed items: one save for Settings > Reading and the native form
require_once __DIR__ . '/admin-post-actions/music.php';
require_once __DIR__ . '/admin-post-actions/keyring.php'; // 15.2.0: one form for every credential; Verify all
require_once __DIR__ . '/admin-post-actions/tags.php';
require_once __DIR__ . '/admin-post-actions/indexnow.php';
require_once __DIR__ . '/admin-post-actions/zenodo.php'; // 15.11.0
require_once __DIR__ . '/admin-post-actions/analytics.php';
require_once __DIR__ . '/admin-post-actions/gsc.php';
require_once __DIR__ . '/admin-post-actions/mcp.php';
require_once __DIR__ . '/admin-post-actions/mcp-doors.php'; // the read and write door switches, the write-door email, the related-notes source
require_once __DIR__ . '/admin-post-actions/rights-evidence.php'; // 20.0.0: view a held month's payloads, lift the hold
require_once __DIR__ . '/admin-post-actions/rights-evidence-retract.php'; // 20.1.0: post one signed retraction
require_once __DIR__ . '/admin-post-actions/note-es.php'; // start and stop the queue of the notes in Spanish
require_once __DIR__ . '/admin-post-actions/archive-push-existing.php'; // 21.1.0: start or resume the Internet Archive run over older notes
require_once __DIR__ . '/admin-post-actions/citations.php'; // forget one citation claim that is shown to nobody
require_once __DIR__ . '/admin-post-actions/owner-devices.php'; // 2026.10.18: enroll, revoke, revoke all (SN Traffic Lanes)
require_once __DIR__ . '/admin-post-actions/rights-evidence-post-now.php'; // 20.3.0: post a waiting month before its review window ends
