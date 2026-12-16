<?php
/**
 * Signal & Noise Tools: the abilities declared to the Core AI plugin's AI
 * Workspace. Data only; the rule is in inc/ai-workspace-tools.php.
 *
 * WHAT ADMISSION MEANS: once the owner turns on the AI plugin's admission
 * switch, an ability listed here is offered to the Workspace assistant, and
 * what it returns is sent to the model provider. So the bar is the output,
 * field by field, not the annotations: an ability stays only when every field
 * is a count, a status word, a timestamp, a flag, or a name the plugin itself
 * defines. A URL, a path, a title, free text, a remote service's error
 * string, a user, an IP or a token anywhere in the payload keeps it off.
 *
 * One ability passes (2026-12-16). Read and left off, with the reason:
 *  - watches: ripe notes name stale application passwords, administrators
 *    with no second factor, where the login address is published, modified
 *    file paths, Cloudflare error text and agent-written findings. The remote
 *    twin withholds the same (inc/abilities-remote-set-watches-parts.php).
 *  - get-health-scan: partial and failed rows carry post ids, post titles
 *    (possibly unpublished) and a reason.
 *  - cache-freshness: `purges.rows` are open-ended ledger rows, with a
 *    trigger the caller names and whatever a writer merges in.
 *  - get-cron-history (a handler's free-text error), list-cron-events (event
 *    arguments), uptime-status and get-deploy-status (force_refresh fetches
 *    outward), get-analytics-summary (queries the analytics store), anything
 *    about keys or accounts, and every write.
 *
 * tests/ai-workspace-tools.php pins this list to its exact set, so adding a
 * name fails until its fields are read and a field test is written; a
 * deny-list and a remote-twin wrapper check stand behind that.
 * tests/cron-dashboard.php runs the registered callback on a fixture with
 * missing jobs and one overdue job, and pins the exact top-level keys, the
 * exact keys of an overdue row, and the type of every value, then pins the
 * same on a fixture where everything is on schedule (the `good` branch).
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @return array<string,string> Ability name => why it is safe.
 */
function snt_ai_workspace_tools() {
	return array(
		// Returns: ok, status, checked_at, recurring, on_schedule, overdue[] { job, cadence, overdue_by },
		// missing[], cron_disabled_constant, cron_stalled_no_runner, disable_wp_cron, summary.
		'signal-noise/cron-health-summary' => 'Whether scheduled jobs are healthy: a status word, counts, flags, a timestamp, cron hook names, and one sentence built from the counts. Local schedule state; its remote twin serves it unchanged.',
	);
}
