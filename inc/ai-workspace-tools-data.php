<?php
/**
 * Signal & Noise Tools: the abilities declared to the Core AI plugin's AI
 * Workspace. Data only; the rule is in inc/ai-workspace-tools.php.
 *
 * One line per ability, saying what it returns and why that is safe to hand to
 * the owner's assistant. Every one answers from what this site already stored
 * or from local state: no input that triggers a fetch, no secret, no keyring
 * material, no visitor row, no per-code number.
 *
 * Deliberately NOT here: anything that reaches out (uptime-status and
 * get-deploy-status take force_refresh; get-analytics-summary queries the
 * analytics store), anything about keys or accounts, get-cron-history (a
 * handler's free-text error message), and every write.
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
		'signal-noise/get-health-scan'     => 'The last stored Content-Health scan as counts per check, with each check\'s label and fix hint. Never starts a scan.',
		'signal-noise/cron-health-summary' => 'Whether scheduled jobs are healthy: a status word, overdue and unscheduled job names, and whether WP-Cron is disabled. Local schedule state only.',
		'signal-noise/cache-freshness'     => 'The stored verdict of the last cache purge and the post-save probe tallies. Reads the purge log; probes nothing.',
		'signal-noise/watches'             => 'The registered watches (deferred decisions) and which have come due, with their own notes. The plugin\'s to-do list, read from stored state.',
	);
}
