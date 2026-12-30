<?php
/**
 * Signal & Noise — admin flash-message registry.
 *
 * Single source of truth for the ?sn_flash=… → admin-notice translation.
 * Before v4.5.4 this lived as a second if/elseif inside sn_theme_options_page(),
 * maintained ~40 lines away from the dispatcher that emits the codes — the two
 * had to be hand-kept in sync. Now the dispatcher emits a code and this module
 * owns the code → [severity, message] mapping. Three message shapes:
 *   1. exact-match static codes       → sn_admin_flash_messages()
 *   2. count/id-prefixed codes         → parsed in the resolver
 *   3. live-data codes (login/pl_test) → computed from current state
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Static flash code → [ severity, message-html ] map (exact-match codes only).
 *
 * Messages may contain inline markup (<a>, <code>, <strong>, HTML entities) —
 * the renderer runs them through wp_kses_post, so do NOT escape here.
 *
 * @return array<string,array{0:string,1:string}>
 */
function sn_admin_flash_messages() {
	return array(
		'identity_saved'            => array( 'success', 'Identity settings saved.' ),
		// 2026-10-25: the remote door switch answered these and no notice said so.
		'remote_enabled'            => array( 'success', 'Remote door enabled.' ),
		'remote_disabled'           => array( 'success', 'Remote door disabled: its requests are refused until you enable it again.' ),
		'remote_constant_locked'    => array( 'error', 'Nothing changed: SN_MCP_REMOTE_DISABLED in wp-config.php keeps the remote door off. Remove that line to use this switch.' ),
		'digest_saved'              => array( 'success', 'Security digest settings saved.' ),
		'digest_test_sent'          => array( 'success', 'Test digest sent to the admin email address.' ),
		'digest_test_failed'        => array( 'error', 'Test digest failed to send: check the mail configuration (the reason is on the Weekly security digest box, Settings › Notifications and reports).' ),
		'now_saved'                 => array( 'success', 'Now page saved: the live /now renders this content with today\'s date.' ),
		'now_cleared'               => array( 'info', 'Saved Now list cleared. /now keeps its current content until the next save.' ),
		'now_unchanged'             => array( 'info', 'No changes to save.' ),
		'now_unparseable'           => array( 'error', 'Nothing saved: the content parses to zero sections. Start each section with "## Label" and give it at least one item line.' ),
		'now_incomplete'            => array( 'error', 'Nothing saved: a card has a label with no items, or items with no label. Fill in or clear that card, then save again.' ),
		'now_failed'                => array( 'error', 'Now page save failed: the editor module is unavailable.' ),
		'now_resynced'              => array( 'success', 'No content changes: the live /now page was re-rendered with the current engine anyway.' ),
		'uses_resynced'             => array( 'success', 'No content changes: the live /about/uses page was re-rendered with the current engine anyway.' ),
		'page_schedule_overdue'     => array( 'error', 'Nothing was changed. This page is scheduled, and its time has passed or is less than a minute away, so saving it now would publish it. Wait until WordPress publishes it, or give it a later date, then try again.' ),
		'resume_pdf_generated'      => array( 'success', 'Resume PDF generated: the /resume Download link now points at it, and caches were purged.' ),
		'resume_pdf_failed'         => array( 'error', 'The résumé PDF was not built, and the /resume Download link is unchanged. The PDF box shows the error.' ),
		'resume_pdf_stream_failed'  => array( 'error', 'The PDF preview could not be built, so nothing was downloaded. A phone number in the résumé text stops every PDF; if the renderer failed, the PHP error log has its message.' ),
		'resume_pdf_ops_failed'     => array( 'warning', 'Music PDF generated: the /resume Download link points at it. The operations PDF was not built; the PDF box says why.' ),
		'resume_failed'             => array( 'error', 'Resume save failed: the editor module is unavailable.' ),
		'resume_draft_saved'        => array( 'success', 'Draft saved. The live /resume page is unchanged until you publish.' ),
		'resume_draft_refused'      => array( 'error', 'Draft not saved: the music résumé (the public page) needs at least one experience entry (with an organization) or one publication (with a title); rows marked "Operations only" do not count. The live page and any earlier draft are unchanged.' ),
		'resume_no_draft'           => array( 'info', 'There is no draft to act on.' ),
		'resume_preview_failed'     => array( 'error', 'The page preview could not be built: the /resume page or its generated body is unavailable.' ),
		'resume_nothing_to_publish' => array( 'info', 'Nothing to publish: the draft matches the live resume. The draft was cleared.' ),
		'resume_publish_failed'     => array( 'error', 'Nothing published: the save wrote nothing. The draft stands.' ),
		'resume_draft_failed'       => array( 'error', 'Draft not saved: the database did not take the write. The live page and any earlier draft are unchanged; save again.' ),
		'resume_published'          => array( 'success', 'Draft published: the live /resume page (and its PDF, when one exists) now show it.' ),
		'resume_published_pdf_failed' => array( 'error', 'Draft published: the live /resume page shows it, but a PDF could not be rebuilt; the PDF box says which. Generate PDF to retry.' ),
		'resume_draft_discarded'    => array( 'info', 'Draft discarded. The live /resume page is unchanged.' ),
		'rights_evidence_lifted'       => array( 'success', 'Hold lifted; nothing was posted now. The next daily pass posts the month\'s composed records once their review window has passed, composing first what is missing.' ),
		'rights_evidence_lift_refused' => array( 'error', 'Hold kept: the sensor or the provenance worker is not reachable, so the month could not be composed.' ),
		'rights_evidence_not_held'     => array( 'info', 'That month is not on hold.' ),
		'rights_evidence_retracted'       => array( 'success', 'Retraction posted. The worker signed it and committed it to the ledger with the record; it is anchored with the next OpenTimestamps pass. Wait for the ledger\'s checks before the next one.' ),
		'rights_evidence_retract_unconfigured' => array( 'error', 'Nothing posted: the provenance worker URL or its secret is not set, so a retraction cannot be signed.' ),
		'rights_evidence_retract_busy'    => array( 'info', 'Nothing posted: a rights evidence pass is running. Try again in a few minutes.' ),
		'rights_evidence_not_retractable' => array( 'info', 'Nothing posted: that record is not one that can be retracted (not confirmed on the ledger, already retracted, or no approved text).' ),
		'rights_evidence_held'            => array( 'success', 'Month held. Nothing of it posts until you lift the hold; its composed bytes stay stored and viewable.' ),
		'rights_evidence_not_pending'     => array( 'info', 'Nothing done: that month has no composed records waiting to post (already posted, held, or not composed yet).' ),
		'rights_evidence_posted_now'      => array( 'success', 'Posted. The worker signed every composed record of the month and committed it to the ledger; it is anchored with the next OpenTimestamps pass.' ),
		'rights_evidence_post_now_partial' => array( 'error', 'Not everything posted: the worker refused a record (the month is now held, the reason is shown under Rights evidence) or could not be reached (the daily pass retries).' ),
		'rights_evidence_post_now_unconfigured' => array( 'error', 'Nothing posted: the provenance worker URL or its secret is not set.' ),
		'note_es_started'               => array( 'success', 'Started. The first note is taken in about a minute, then about one every five minutes; this page shows the count.' ),
		'note_es_running'               => array( 'info', 'Already running; nothing was started twice.' ),
		'note_es_nothing'               => array( 'info', 'Nothing to translate now. New and changed notes will be taken by themselves.' ),
		'note_es_theme'                 => array( 'error', 'Nothing started: the installed theme cannot show the notes in Spanish yet.' ),
		'note_es_off'                   => array( 'error', 'Nothing started: Content Translation is off in the AI plugin.' ),
		'note_es_stopped'               => array( 'success', 'Stopped. The notes keep their place in the queue.' ),
		'archive_existing_started'      => array( 'success', 'Started. The first note is asked for in about a minute, then about one every five to ten minutes; this page shows the count.' ),
		'archive_existing_running'      => array( 'info', 'Already running; nothing was started twice.' ),
		'archive_existing_nothing'      => array( 'info', 'Nothing to push: every published note already has a push on record.' ),
		'archive_existing_unconfigured' => array( 'error', 'Nothing started: add SN_ARCHIVE_ACCESS_KEY and SN_ARCHIVE_SECRET_KEY to wp-config first.' ),
		'archive_existing_unscheduled'  => array( 'error', 'Nothing started: the first push could not be scheduled. Try again.' ),
		'citation_forgotten'        => array( 'success', 'Forgotten. If the source sends its webmention again, it is a new claim.' ),
		'citation_forget_none'      => array( 'info', 'Nothing removed: that claim is gone already, or its tier is verified or unattributed.' ),
		'citation_shown'            => array( 'success', 'Approved. The note lists this citation the next time its page is built.' ),
		'citation_hidden'           => array( 'success', 'Hidden. The note leaves this citation out the next time its page is built.' ),
		'citation_approval_none'    => array( 'info', 'Nothing changed: that citation is gone, is already as you chose, or its tier is not one a note shows.' ),
		'resume_no_prev'            => array( 'info', 'There is no earlier version to revert to.' ),
		'resume_reverted'           => array( 'success', 'Reverted: the previous version is live again. Revert once more to undo.' ),
		'resume_reverted_pdf_failed' => array( 'error', 'Reverted: the previous version is live again, but a PDF could not be rebuilt; the PDF box says which. Generate PDF to retry.' ),
		'uses_saved'                => array( 'success', 'Uses page saved: the live /about/uses renders this content.' ),
		'uses_cleared'              => array( 'info', 'Saved Uses list cleared. /about/uses keeps its current content until the next save.' ),
		'uses_unchanged'            => array( 'info', 'No changes to save.' ),
		'uses_unparseable'          => array( 'error', 'Nothing saved: the content parses to zero groups. Start each group with "## Label" and give it at least one item line.' ),
		'uses_incomplete'           => array( 'error', 'Nothing saved: a card has a label with no items, items with no label, or a note with no name. Fill in or clear that card, then save again.' ),
		'uses_failed'               => array( 'error', 'Uses page save failed: the editor module is unavailable.' ),
		'workflow_saved'            => array( 'success', 'Workflow saved: the live /workflow page renders this content.' ),
		'workflow_resynced'         => array( 'success', 'No content changes: the live /workflow page was re-rendered anyway.' ),
		'workflow_nothing'          => array( 'info', 'Saved. Nothing to publish yet: /workflow stays offline until a field or a shown row has content.' ),
		'workflow_offline'          => array( 'info', 'Saved. /workflow is set to draft or private, so the page holds this content but is not public.' ),
		'workflow_withdrawn'        => array( 'info', 'Saved. Nothing public is left, so /workflow was moved to draft and is offline.' ),
		'workflow_failed'           => array( 'error', 'Workflow page was not published: the editor module is unavailable or the page write was refused (see the error log).' ),
		'identity_unchanged'        => array( 'info', 'No changes to save.' ),
		'tag_merge_ok'              => array( 'success', 'Tags merged.' ),
		'tag_merge_error'           => array( 'error', 'Tag merge failed: one or more tags were no longer valid.' ),
		'tag_fit_read'              => array( 'success', 'Jev read every note against the tags it carries: review its picks in Jev: tag fit.' ),
		'tag_fit_failed'            => array( 'error', 'The tag-fit pass did not finish: Jev: tag fit gives the reason.' ),
		'tag_fit_unavailable'       => array( 'error', 'Install Tribar Connector for TypeSafe Jev and add the key under Settings › Connectors.' ),
		'tag_fit_applied'           => array( 'success', 'Tags removed; the next pass re-reads the notes.' ),
		'tag_fit_nothing'           => array( 'warning', 'Nothing applied: no checked row was one Jev listed.' ),
		'tag_group_applied'         => array( 'success', 'Filed; /notes/tags reads the new groups now.' ),
		'tag_group_nothing'         => array( 'warning', 'Nothing filed: every tag already renders where you set it.' ),
		'tag_group_unavailable'     => array( 'error', 'The theme\'s tag groups are not available (Signal & Noise theme 13.4.0 or later).' ),
		'tag_pruned'                => array( 'success', 'Unused tags deleted.' ),
		'tag_prune_error'           => array( 'error', 'Could not delete the selected tags.' ),
		'login_empty'               => array( 'error', 'Login slug cannot be empty.' ),
		'login_failed'              => array( 'error', 'Login slug save failed.' ),
		'cf_purged_unconfigured'    => array( 'warning', 'Cloudflare not configured: set the API token and zone ID first.' ),
		'cf_monitor_refreshed'      => array( 'success', 'Cloudflare monitor refreshed: token, zone, firewall and edge posture read.' ),
		'keyring_saved'             => array( 'success', 'Credentials saved. Press Verify all to check them.' ),
		'keyring_unchanged'         => array( 'info', 'Nothing changed: every field was empty or still obscured.' ),
		'keyring_verified'          => array( 'success', 'Every credential with a probe was accepted.' ),
		'keyring_verified_with_refusals' => array( 'warning', 'Verified: at least one credential was refused. Each row says which side to fix.' ),
		'keyring_unavailable'       => array( 'error', 'The keyring module is not loaded.' ),
		'keyring_unknown_row'       => array( 'error', 'No such credential row.' ),
		'keyring_locked'            => array( 'error', 'That credential is set in wp-config.php; edit it there.' ),
		'keyring_issued_as_shared'  => array( 'error', 'That is a token another service issued (it is already on the keyring); a site secret or worker secret must be its own value. Mint one: openssl rand -hex 32.' ),
		'keyring_generated'         => array( 'success', 'A new key was generated. Set it on both Workers right away (the commands are under Worker secrets): your enrolled devices are re-signed with it on your next wp-admin visit. The old key stays valid as the previous key until you clear that row.' ),
		'keyring_generate_refused'  => array( 'error', 'Only the owner key can be generated here.' ),
		'keyring_owner_key_shape'   => array( 'error', 'Paste the 64-character key from openssl rand -hex 32. To go back to the previous key, clear the previous row first. Nothing was saved.' ),
		'owner_device_enrolled'     => array( 'success', 'This browser is enrolled. Its visits are stored as yours once both Workers carry the owner key.' ),
		'owner_device_no_key'       => array( 'error', 'No owner key yet. Make one in Terminal with openssl rand -hex 32, paste it as the owner key in Settings &rsaquo; Accounts and connections, then set the same value on both Workers.' ),
		'owner_device_no_label'     => array( 'error', 'Give this browser a label, such as Laptop Chrome.' ),
		'owner_device_already'      => array( 'info', 'This browser is already enrolled.' ),
		'owner_device_headers_sent' => array( 'error', 'This page had already started sending, so the marker could not be set on this browser. Nothing was saved; enroll again.' ),
		'owner_device_busy'         => array( 'error', 'Another change to the device list was still being saved. Nothing changed; try again.' ),
		'owner_device_not_admin'    => array( 'error', 'Enrollment runs only from wp-admin. Nothing was saved.' ),
		'owner_device_list_changed' => array( 'error', 'The device list changed since this page loaded. Reload and try again; nothing was revoked.' ),
		'owner_device_revoked'      => array( 'success', 'Device revoked. The analytics Worker stops treating it as yours on its next refresh.' ),
		'owner_device_revoked_all'  => array( 'success', 'Every device revoked. To retire the key too, Generate a new one in Settings &rsaquo; Accounts and connections, set it on both Workers, then clear the previous owner key.' ),
		'owner_device_none'         => array( 'info', 'No devices are enrolled.' ),
		'keyring_duplicate'         => array( 'error', 'That value is already on another row. Two rows sharing a value means one leak opens both; use a different one.' ),
		'cf_monitor_unavailable'    => array( 'error', 'The Cloudflare monitor module is not loaded.' ),
		'wh_updated'                => array( 'success', 'Webhook updated.' ),
		'wh_update_refused'         => array( 'error', 'Nothing was saved: a webhook needs a name and a valid https:// address. It keeps the ones it had.' ),
		'wh_deleted'                => array( 'success', 'Webhook deleted. Pending retries (if any) will drop on next dispatch.' ),
		'wh_invalid'                => array( 'error', 'Could not add webhook: name and valid URL are required.' ),
		'wh_not_found'              => array( 'error', 'Webhook not found.' ),
		// 2026-10-31: Integrity > Reports > Indexing.
		'gsc_marked'                => array( 'success', 'Marked requested today. The row reads Google\'s answer against this mark, and waits quietly for 14 days unless Google crawls it and still leaves it out.' ),
		'gsc_mark_invalid'          => array( 'error', 'Not marked: that page is not on the inspection map, or Google has already indexed it.' ),
		'gsc_checked'               => array( 'success', 'Checked with Google just now: each row shows its answer.' ),
		'gsc_checked_errors'        => array( 'warning', 'Checked with Google just now, but some pages did not answer; those rows keep their last answer.' ),
		'gsc_check_partial'         => array( 'info', 'Checked part of the list before the time limit. Press Check now again for the rest.' ),
		'gsc_check_wait'            => array( 'info', 'Checked less than 10 minutes ago, so nothing was asked again: the rows already show Google\'s answer.' ),
		'gsc_not_ready'             => array( 'error', 'Not checked: Search Console is not connected.' ),
		// v8.10.0 Redirects arc.
		'redirect_added'            => array( 'success', 'Redirect saved.' ),
		'redirect_updated'          => array( 'success', 'Redirect updated.' ),
		'redirect_deleted'          => array( 'success', 'Redirect deleted: it stops resolving immediately.' ),
		'redirect_invalid'          => array( 'error', 'Could not save the redirect: a source path and a different target are both required.' ),
		'redirect_404_deleted'      => array( 'success', 'Removed from the 404 log.' ),
		'redirect_404_cleared'      => array( 'success', '404 log cleared.' ),
		// v10.47.0: the probe-only bulk dismiss.
		'redirect_404_probes_cleared' => array( 'success', 'Automated probes dismissed. Genuinely broken paths were kept.' ),
		'redirect_404_probes_none'    => array( 'info', 'No automated probes in the log.' ),
		'insights_scanned'          => array( 'success', 'Insights scan complete. Each open question has its own box, marked Open question (none, if nothing cleared the bar).' ),
		// v7.0.1: the genuine "no AI provider configured" case — the ONLY failure
		// that earns the configure-AI copy. Every other scan failure resolves via
		// the 'insights_failed' live-data branch below, which surfaces the REAL error.
		'insights_ai_unavailable'   => array( 'error', 'Insights scan failed: no AI provider is configured. Enable AI under Settings → AI, then add a provider and key under Settings → Connectors.' ),
		'insights_dismissed'        => array( 'success', 'Question dismissed.' ),
		'insights_snoozed'          => array( 'success', 'Question snoozed for 30 days.' ),
		'insights_done'             => array( 'success', 'Question marked as done.' ),
		'insights_settings_saved'   => array( 'success', 'Insights settings saved.' ),
		'health_scanned'            => array( 'success', 'Scan complete: the findings are listed by family.' ),
		// v8.0.1: findings-aware split — the static copy above promised "findings
		// below" even over a 0-findings screen. The scan handler counts the fresh
		// result and emits the clean code when nothing was flagged.
		'health_scanned_clean'      => array( 'success', 'Scan complete: all checks passing.' ),
		'pattern_adoption_scanned'  => array( 'success', 'Scan complete.' ),
		'block_migrations_scanned'  => array( 'success', 'Block migration scan complete.' ),
		'audit_retention_saved'     => array( 'success', 'Audit retention saved.' ),
		'audit_retention_unchanged' => array( 'info', 'Audit retention unchanged.' ),
		'morning_brief_saved'       => array( 'success', 'Morning brief and alert settings saved.' ),
		'morning_brief_test_sent'   => array( 'success', 'Test morning operations brief sent.' ),
		'morning_brief_test_failed' => array( 'error', 'Test morning operations brief could not be sent.' ),
		'config_drift_acknowledged' => array( 'success', 'Current settings acknowledged as the configuration baseline.' ),
		'scheduled_reads_saved'      => array( 'success', 'Scheduled read-only runs settings saved.' ),
		'scheduled_reads_ran'        => array( 'success', 'Read-only run completed; the outcome is in Scheduled read-only runs.' ),
		'scheduled_reads_run_failed' => array( 'error', 'The read-only run could not execute (MCP door unavailable).' ),
		'perf_saved'                => array( 'success', 'Performance settings saved.' ),
		'analytics_exclude_saved'   => array( 'success', 'Visit-exclusion settings saved.' ),
		'analytics_exclude_unchanged' => array( 'info', 'No changes to save.' ),
		'analytics_tuning_saved'     => array( 'success', 'Engine tuning saved. Signals recompute on the next dashboard load.' ),
		'north_star_saved'           => array( 'success', 'North star saved. The reading recomputes on the next load.' ),
		'north_star_unchanged'       => array( 'info', 'North star unchanged.' ),
		'analytics_tuning_unchanged' => array( 'info', 'Engine tuning unchanged.' ),
		'analytics_publish_window_saved'     => array( 'success', 'Publish window saved. Each note\'s report reads it on its next open.' ),
		'analytics_publish_window_unchanged' => array( 'info', 'Publish window unchanged.' ),
		// S2 §3 (v9.42.0 arc): owner-defined session funnels.
		'analytics_funnels_saved'    => array( 'success', 'Session funnels saved. The Sessions view reflects them on the next load.' ),
		'analytics_funnels_failed'   => array( 'error', 'Session funnels could not be saved: try again.' ),
		// v7.2.2: dropped the "or check that an AI provider is configured" clause —
		// the handler stores the real WP_Error and the box below shows it; blaming
		// AI config for a drafting failure is the same misdirection the insights
		// v7.0.1 fix removed.
		'theme_saved'               => array( 'success', 'Front-end settings saved.' ),
		'mcp_doors_saved'           => array( 'success', 'Door switch saved.' ),
		'mcp_doors_unknown'         => array( 'warning', 'That is not one of the doors, so nothing changed.' ),
		'mcp_doors_locked'          => array( 'warning', 'That door is locked by wp-config.php, so nothing was saved.' ),
		'mcp_rw_notify_saved'       => array( 'success', 'Write-door alerts saved.' ),
		'reading_saved'             => array( 'success', 'Notes per page and JSON feed items saved.' ),
		'theme_unchanged'           => array( 'info', 'No front-end settings changed.' ),
		// v10.46.0: the AI tab's own save (models + monthly budget), split out of
		// save_theme so each form reports on what it actually changed.
		'ai_settings_saved'         => array( 'success', 'AI settings saved.' ),
		'ai_settings_unchanged'     => array( 'info', 'No AI settings changed.' ),
		// v10.46.0: the collector endpoint's own save, moved here from Content → RSS.
		'analytics_collector_saved'     => array( 'success', 'Collector endpoint saved. Beacons post there from the next request.' ),
		'analytics_collector_unchanged' => array( 'info', 'Collector endpoint unchanged.' ),
		'analytics_collector_invalid'   => array( 'error', 'That is not a valid collector URL: it needs an <code>http</code> or <code>https</code> scheme and a host. The previous endpoint was kept.' ),
		'analytics_collector_failed'    => array( 'error', 'Collector endpoint could not be saved: the RSS tracker module is not loaded.' ),
		'music_saved'               => array( 'success', 'Music settings saved. Hit &ldquo;Sync now&rdquo; to refresh the discography with the new credentials.' ),
		'music_unchanged'           => array( 'info', 'No changes to save.' ),
		'music_synced'              => array( 'success', 'Discography synced from Muso.AI + Spotify. The <code>/music</code> timeline and schema now reflect the latest credits.' ),
		'music_synced_no_spotify'   => array( 'warning', 'Credits synced from Muso.AI. Spotify failed for some releases, and those keep the Spotify data they had. The error is under Status, in Last error.' ),
		'music_sync_failed'         => array( 'error', 'Sync failed: the previous discography was kept (no blank page). The error is under Status, in Last error.' ),
		'music_featured_invalid'    => array( 'error', 'That doesn&rsquo;t look like a Spotify link. Paste a track, album, or playlist URL (e.g. <code>https://open.spotify.com/album/&hellip;</code>) or <code>spotify:</code> URI.' ),
		'indexnow_saved'            => array( 'success', 'IndexNow settings saved. Changed URLs are submitted to search engines automatically.' ),
		'indexnow_key_regenerated'  => array( 'success', 'IndexNow key regenerated; search engines re-verify on the next submission.' ),
		'indexnow_pinged'           => array( 'success', 'Recent content queued for IndexNow submission.' ),
		'indexnow_disabled'         => array( 'error', 'Enable IndexNow first, then run the backfill.' ),
		'zenodo_env_saved'          => array( 'success', 'Zenodo environment saved. Sandbox DOIs are test DOIs and never reach a public surface.' ),
		'zenodo_doi_invalid'        => array( 'error', 'Nothing was saved: the ledger concept DOI is not a DOI. Paste it as <code>10.5281/zenodo.1234567</code> or as its doi.org link. An empty box clears it.' ),
		'zenodo_doi_line_saved'     => array( 'success', 'Saved. The downloads line on /provenance follows the next page load; it stays hidden while the Zenodo snapshot is missing or more than two days old.' ),
		'zenodo_no_token'           => array( 'error', 'No Zenodo token for this environment. Add it under Settings &rsaquo; Accounts and connections first.' ),
		'zenodo_batch_done'         => array( 'success', 'Deposited. The DOI is on the record and flows into the schema and the citation on the next paint.' ),
		'zenodo_batch_failed'       => array( 'error', 'The deposit did not publish. The ledger names the step and Zenodo&rsquo;s answer; a draft, if one was created, resumes on the next pass.' ),
		'zenodo_batch_empty'        => array( 'info', 'Nothing to deposit: every confirmed document carries a DOI, or none is confirmed yet.' ),
		'analytics_test_unconfigured' => array( 'error', 'Analytics not configured: set the account ID and read token first.' ),
		'analytics_recompute_started' => array( 'success', 'Recomputing 90 days of analytics history in the background. The status line in Overview shows progress.' ),
		'analytics_recompute_resumed' => array( 'success', 'Resuming the analytics history recompute from where it stopped.' ),
		'analytics_recompute_busy'    => array( 'info', 'A history recompute is already running.' ),
		'schedule_fired'              => array( 'success', 'Scheduled-content boundary fired. The row was advanced and its URLs purged.' ),
		'schedule_repurged'           => array( 'success', 'Scheduled-content URLs re-purged from Cloudflare.' ),
		'schedule_swap_fired'         => array( 'success', 'Version swap fired: the old version hid, the new one revealed, one edge purge dispatched.' ),
		'schedule_not_due'            => array( 'info', 'The page did not change: this row has no change due now. The page follows the dates in the block, so to bring a change forward, edit them there.' ),
		'schedule_purge_failed'       => array( 'error', 'The change is due, but its cache purge did not go out, so visitors can still get the old version. It is tried again every five minutes.' ),
		'schedule_repurge_failed'     => array( 'error', 'The cache purge did not go out, so the cached copies stay as they were. Check S&amp;N &rsaquo; Connections &rsaquo; Cloudflare, then press Re-purge again.' ),
		'schedule_invalid'            => array( 'error', 'That scheduled-content row was not found.' ),
		'queue_weekday_saved'         => array( 'success', 'Weekday rule saved. The SN Queue card and Cadence read it on their next refresh.' ),
		'queue_weekday_removed'       => array( 'success', 'Weekday rule removed.' ),
		'queue_weekday_invalid'       => array( 'error', 'Weekday rule not saved: the start must be a date, the end empty or on or after it, and at least one weekday checked (none removes the rule that starts that day, if there is one).' ),
		// R9 (v9.51.0, lane SEC-C): MCP write-door credential binding.
		'mcp_rw_bound'                => array( 'success', 'Write-door credential bound. <code>/mcp-rw</code> now accepts calls authenticated with that Application Password.' ),
		'mcp_rw_unbound'              => array( 'info', 'No Application Password is bound to the write door: every call to <code>/mcp-rw</code> is denied until you bind one.' ),
		'mcp_bind_failed'             => array( 'error', 'Nothing changed: the selection could not be stored. The door keeps the Application Passwords it had; save again.' ),
		'mcp_rw_bind_invalid'         => array( 'error', 'Could not bind that Application Password: it doesn&rsquo;t belong to your account, or no longer exists.' ),
		'mcp_rw_bind_choose'          => array( 'error', 'Nothing changed: choose an Application Password to bind. To unbind the write door, use Unbind.' ),
		'mcp_rw_bind_same_as_read'    => array( 'error', 'Not bound: that Application Password is selected for the read door. Each door needs its own, or neither door would accept it.' ),
		// The Application Passwords selected for the read door.
		'mcp_read_bound'              => array( 'success', 'Read-door Application Passwords saved. The read door accepts the selected ones and refuses every other one; each works only on <code>/mcp</code> and the read door&rsquo;s tools.' ),
		'mcp_read_unbound'            => array( 'info', 'No Application Password is selected for the read door: it refuses every one until you select one.' ),
		'mcp_read_bind_invalid'       => array( 'error', 'Nothing changed: one of those Application Passwords doesn&rsquo;t belong to your account, or no longer exists.' ),
		'mcp_read_bind_choose'        => array( 'error', 'Nothing changed: tick at least one Application Password. To clear the read door, use Unselect all.' ),
		'mcp_read_bind_same_as_write' => array( 'error', 'Nothing changed: one of those Application Passwords is bound to the write door. Each door needs its own, or neither door would accept it.' ),
		// v9.85.0 (Session 3): Machine Readers sensor settings.
		'machine_readers_saved'       => array( 'success', 'Machine Readers sensor settings saved. The panels read with the new credentials on the next load.' ),
		'gsc_credential_saved'        => array( 'success', 'Search Console credential saved. The private key is never displayed; Measurement › Search Console shows which key is stored.' ),
		'gsc_credential_cleared'      => array( 'success', 'Search Console credential removed.' ),
		'gsc_credential_unchanged'    => array( 'info', 'Search Console credential unchanged.' ),
		'gsc_credential_not_json'     => array( 'error', 'That is not valid JSON. Paste the whole downloaded key file, including the outer braces. The stored credential was not changed.' ),
		'gsc_credential_not_service_account' => array( 'error', 'That JSON is not a service-account key. An OAuth client JSON looks similar and comes from the same screen, but cannot be used here. The stored credential was not changed.' ),
		'gsc_credential_rejected'     => array( 'error', 'The pasted credential was rejected: a required field is missing or the private key is not a PEM block. Re-download the key from Google Cloud and paste it whole. The stored credential was not changed.' ),
		'gsc_test_ok'                 => array( 'success', 'Connection works. Pick one of the properties this service account can read, in Settings › Accounts and connections.' ),
		'gsc_test_no_properties'      => array( 'warning', 'The credential works, but this service account has been granted NO Search Console properties. Add its client_email in Search Console → Settings → Users and permissions.' ),
		'gsc_test_failed'             => array( 'error', 'The connection test failed. The reason is shown in Property.' ),
		'gsc_test_not_configured'     => array( 'error', 'There is no credential to test yet.' ),
		'gsc_property_saved'          => array( 'success', 'Search Console property selected. Run a sync on Measurement › Search Console to pull the first window.' ),
		'gsc_property_unchanged'      => array( 'info', 'No property was chosen.' ),
		'gsc_property_unknown'        => array( 'error', 'That property is not one this service account can read. Run Test connection on Measurement › Search Console to see the list it actually has.' ),
		'gsc_sync_ok'                 => array( 'success', 'Search Console data synced. It appears in Analytics → Search and as the Impr. and Pos. columns of Top pages.' ),
		'gsc_sync_failed'             => array( 'error', 'The sync failed. The reason is shown in Property.' ),
	);
}

/**
 * Decode an 'analytics_funnels_invalid_<line>k<kind>[-…]' suffix, already
 * whitelisted to [0-9k-] and length-capped by the caller, into a list of
 * {line,text} reason lines, or null when the suffix cannot be trusted at all:
 * ANY malformed or out-of-range pair, or an undefined
 * SN_ANALYTICS_FUNNELS_ERR_KINDS, degrades the WHOLE notice to the generic
 * message rather than mixing good and garbage lines. A partial decode of a
 * hostile code is worse than no detail.
 *
 * Range clamp (hostile-input hardening — a crafted ?sn_flash=… URL is
 * untrusted even after the character whitelist): a pair's line must be
 * 1-9999 (the parser's own maxima many times over — no real save ever
 * produces a line number outside this) and its kind index must be a valid
 * position in SN_ANALYTICS_FUNNELS_ERR_KINDS (0-5, six kinds); anything else
 * means the code was hand-crafted, never something
 * sn_handle_analytics_funnels_save() emitted, so it degrades rather than
 * risking an undefined-index warning or a garbage-mapped reason.
 *
 * Decode-side SOURCE cap (mirrors the encode-side cap in
 * sn_analytics_funnels_error_flash_code(), inc/admin-post-actions/analytics.php): only
 * the first FIVE pairs are ever rendered, even if a hostile code packs more
 * well-formed pairs into the 40-char budget.
 *
 * @since (reason-surfacing task)
 * @param string $suffix Whitelisted, length-capped suffix (already stripped of the 'analytics_funnels_invalid_' prefix).
 * @return array<int,array{line:int,text:string}>|null
 */
function sn_analytics_funnels_decode_pairs( $suffix ) {
	if ( ! defined( 'SN_ANALYTICS_FUNNELS_ERR_KINDS' ) ) {
		return null; // A suite without inc/analytics-sessions.php: degrade, never fatal.
	}
	$kinds = SN_ANALYTICS_FUNNELS_ERR_KINDS;
	$out   = array();
	foreach ( array_slice( explode( '-', $suffix ), 0, 5 ) as $token ) {
		if ( 1 !== preg_match( '/^(\d{1,4})k([0-5])$/', $token, $m ) ) {
			return null;
		}
		$line = (int) $m[1];
		$kind = $kinds[ (int) $m[2] ] ?? null;
		if ( $line < 1 || $line > 9999 || null === $kind ) {
			return null;
		}
		$text = sn_analytics_funnels_kind_message( $kind );
		if ( '' === $text ) {
			return null;
		}
		$out[] = array(
			'line' => $line,
			'text' => $text,
		);
	}
	return $out ? $out : null;
}

/**
 * Resolve a flash code to a [ severity, message-html ] notice, or null when the
 * code is unknown (renders no notice — matches the old "no matching branch").
 *
 * @param string $flash The ?sn_flash=… value (already sanitized by the caller).
 * @return array{0:string,1:string}|null
 */
function sn_admin_flash_to_notice( $flash ) {
	$static = sn_admin_flash_messages();
	if ( isset( $static[ $flash ] ) ) {
		return $static[ $flash ];
	}

	// Live-data codes — message computed from current state at render time.
	// A password left an MCP door: it stays in WordPress, so the notice links to where it is revoked.
	$left_a_door = array(
		'mcp_rw_replaced'   => 'Write-door credential replaced: <code>/mcp-rw</code> now accepts only the new Application Password. The one it had no longer works on the REST API.',
		'mcp_rw_removed'    => 'Write-door credential unbound: every call to <code>/mcp-rw</code> is denied until you bind one again. The Application Password it had no longer works on the REST API.',
		'mcp_read_replaced' => 'Read-door Application Passwords saved. The ones you unticked no longer work on the REST API.',
		'mcp_read_removed'  => 'Read door cleared: it refuses every Application Password until you select one. The ones it had no longer work on the REST API.',
	);
	if ( isset( $left_a_door[ $flash ] ) ) {
		return array( 'success', $left_a_door[ $flash ] . ' WordPress keeps Application Passwords until you <a href="' . esc_url( get_edit_profile_url() . '#application-passwords-section' ) . '">revoke them in your profile</a>.' );
	}
	if ( 'login_saved' === $flash ) {
		$slug_now  = sn_setting( 'login.slug', 'sn-login' );
		$login_url = home_url( '/' . $slug_now );
		return array( 'success', 'Login slug saved. New URL: <a href="' . esc_url( $login_url ) . '">' . esc_html( $login_url ) . '</a>' );
	}
	if ( 'login_guard_failed' === $flash ) {
		$err = (string) get_transient( 'sn_login_guard_error' );
		return array( 'error', 'Login slug NOT changed: the login guard could not be moved to the new address, so saving it would have left the door unguarded. Add Zone › Workers Routes › Edit to the Cloudflare token (Connections › Cloudflare) and save again.' . ( '' !== trim( $err ) ? ' <code>' . esc_html( substr( $err, 0, 300 ) ) . '</code>' : '' ) );
	}
	// 20.1.0: the worker's own words on a refused (409) or failed retraction.
	if ( 'rights_evidence_retract_refused' === $flash || 'rights_evidence_retract_failed' === $flash ) {
		$err  = (string) get_transient( 'sn_rights_evidence_retract_error' );
		$head = 'rights_evidence_retract_refused' === $flash ? 'Retraction refused by the worker; the record\'s status is unchanged.' : 'Retraction not posted: the worker could not be reached or answered with an error; the record\'s status is unchanged.';
		return array( 'error', $head . ( '' !== trim( $err ) ? ' <code>' . esc_html( substr( $err, 0, 300 ) ) . '</code>' : '' ) );
	}
	if ( 'analytics_test_ok' === $flash ) {
		return array( 'success', '&#10003; Analytics API reachable: credentials valid.' );
	}
	if ( 'analytics_test_err' === $flash ) {
		// The test's own error, kept by sn_handle_analytics_test(): the site-wide
		// last error may by now belong to another read.
		$err    = get_transient( 'sn_analytics_test_error' );
		$detail = is_array( $err ) ? 'HTTP ' . (int) $err['code'] . ' &middot; <code>' . esc_html( substr( (string) $err['message'], 0, 200 ) ) . '</code>' : 'no error was recorded for this test';
		return array( 'error', '&#10005; Analytics API call failed: ' . $detail );
	}
	// v7.0.1: surface the REAL insights-scan error (code + message) recorded by
	// sn_handle_insights_run(). The old blanket "check that an AI provider is
	// configured" copy fired for EVERY failure — parse errors, transport timeouts,
	// empty responses — even when AI was configured + billing (the weekly digest,
	// same transport, worked). The genuine no-provider case is handled by the
	// static 'insights_ai_unavailable' code above; this branch is everything else.
	if ( 'insights_failed' === $flash ) {
		$err = snt_insights_last_error();
		if ( is_array( $err ) && ! empty( $err['message'] ) ) {
			$detail = esc_html( mb_substr( (string) $err['message'], 0, 300, 'UTF-8' ) );
			if ( ! empty( $err['code'] ) ) {
				$detail .= ' (<code>' . esc_html( (string) $err['code'] ) . '</code>)';
			}
			$notice = 'Insights scan failed: ' . $detail . ' Your AI provider is configured and working (the weekly digest uses the same one), so this is an insights-specific failure, not a setup problem.';
			// v7.1.0: when the model's raw output was captured (a parse failure), show
			// a bounded snippet so the exact defect is visible without log-diving.
			// v7.1.1: widened 200 → 400 chars — a 200-char cut hid WHERE a truncated
			// array actually ended, which is the diagnostic that matters most.
			if ( ! empty( $err['raw'] ) ) {
				$notice .= ' The model returned: <code>' . esc_html( mb_substr( (string) $err['raw'], 0, 400, 'UTF-8' ) ) . '</code>';
			}
			// v13.20.4: show the call's TOKEN ACCOUNTING beside its text. A short
			// reply next to an exhausted output budget is a budget failure wearing
			// a parse failure's error code, and that is unreadable from the text
			// alone — which is exactly how the live `[ {` case looked like a JSON
			// bug for as long as nobody opened the request logs.
			if ( isset( $err['budget'] ) && is_array( $err['budget'] ) ) {
				$b    = $err['budget'];
				$max  = isset( $b['max_tokens'] ) ? (int) $b['max_tokens'] : 0;
				$done = ( isset( $b['completion'] ) && null !== $b['completion'] ) ? (int) $b['completion'] : null;
				$ch   = isset( $b['chars'] ) ? (int) $b['chars'] : 0;

				if ( null === $done ) {
					$notice .= ' No token record was found for this call, so the output budget cannot be checked here; see Tools &rarr; AI Request Logs.';
				} elseif ( $max > 0 && $done >= (int) floor( $max * 0.95 ) ) {
					$notice .= sprintf(
						' <strong>This is a budget failure, not a JSON one:</strong> the call generated its entire %1$s-token output budget and returned only %2$s characters of text. Output tokens that never reach the text are billed all the same; extended thinking counts against this budget. Raise <code>SN_INSIGHTS_MAX_TOKENS</code> (currently %1$s, hard-clamped at 4096), or turn thinking off for this call.',
						esc_html( number_format_i18n( $max ) ),
						esc_html( number_format_i18n( $ch ) )
					);
				} else {
					$notice .= sprintf(
						' For context: the call generated %1$s of its %2$s budgeted output tokens and returned %3$s characters; the budget was not the limit here.',
						esc_html( number_format_i18n( $done ) ),
						esc_html( number_format_i18n( $max ) ),
						esc_html( number_format_i18n( $ch ) )
					);
				}
			}
			return array( 'error', $notice );
		}
		return array( 'error', 'Insights scan failed, but no diagnostic was recorded. Re-run the scan; if it recurs, check the PHP error log.' );
	}
	// Count-prefixed codes — parse the trailing int into the message template.
	if ( 0 === strpos( $flash, 'cleared_' ) ) {
		$count = (int) substr( $flash, strlen( 'cleared_' ) );
		return array( 'success', $count . ' database override(s) cleared. Site is reading from theme files.' );
	}
	if ( 0 === strpos( $flash, 'reset_' ) ) {
		$count = (int) substr( $flash, strlen( 'reset_' ) );
		return array( 'success', 'Full reset: ' . $count . ' override(s) cleared + all caches purged.' );
	}
	// S2 §3 (v9.42.0 arc); pair-encoded reasons added (reason-surfacing task):
	// sn_handle_analytics_funnels_save() (inc/admin-post-actions/analytics.php) encodes
	// bad line(s) straight into the flash code, so nothing was saved AND the
	// notice can point at exactly which line(s) to fix, no transient plumbing
	// required. The suffix is '<line>k<kindIndex>[-<line>k<kindIndex>…]' (e.g.
	// '2k4-7k1'): it carries which of the six SN_ANALYTICS_FUNNELS_ERR_KINDS
	// fired on each line, so the notice can show the OWNER-FACING reason, not
	// just "check line N".
	if ( 0 === strpos( $flash, 'analytics_funnels_invalid' ) ) {
		$suffix = trim( substr( $flash, strlen( 'analytics_funnels_invalid' ) ), '_' );
		// T2/T3-review hardening: $flash already passed through sanitize_text_field()
		// upstream (inc/admin-page.php / inc/analytics-dashboard-page.php), but that
		// strips tags, not arbitrary characters — a hand-crafted ?sn_flash=…_<junk>
		// suffix could still carry stray quotes/unicode/overlong runs into this
		// notice. On the legitimate path the suffix is ONLY EVER digits with a
		// single 'k' inside each pair and '-' between pairs, so whitelist to
		// EXACTLY that charset and cap the length before it reaches the UI.
		// Worst-case length: 5 pairs of "9999k5" (6 chars) + 4 '-' separators =
		// 34 chars, safely inside the 40-char cap.
		$suffix = substr( preg_replace( '/[^0-9k\-]/', '', $suffix ), 0, 40 );

		// A bare code, or one that does not decode in full, gives the general message.
		$lines = '';
		foreach ( (array) sn_analytics_funnels_decode_pairs( $suffix ) as $pair ) {
			$lines .= '<br>' . esc_html( 'Line ' . $pair['line'] . ': ' . $pair['text'] );
		}
		return array( 'error', 'Funnels not saved: nothing changed.' . $lines );
	}

	// Id-prefixed codes — static message; the id is consumed elsewhere
	// (sn_theme_options_page massages $_GET['new_id'] for the Webhooks row highlight).
	if ( 0 === strpos( $flash, 'wh_added_' ) ) {
		return array( 'success', 'Webhook added. Copy its Signing secret now: it will not be shown again.' );
	}
	if ( 0 === strpos( $flash, 'wh_rotated_' ) ) {
		return array( 'success', 'Webhook updated. <strong>Signing secret was rotated</strong>: copy the new value from Signing secret before navigating away.' );
	}

	return null;
}
