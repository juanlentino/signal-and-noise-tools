<?php
/**
 * Signal & Noise Tools — Abilities API: is the edge serving the current render?
 *
 * WHY THIS EXISTS, and it is not a flattering reason. `snt_cf_freshness_summary()`
 * has had exactly two readers since v11.29.0 — the Classic Admin ops cell and
 * the OpenStation cache tile — and no machine reader at all. Six releases
 * (v13.86.0 through v13.91.1) went into making that readout correct, and every
 * one of them was verified by asking the owner to look at a widget and describe
 * it back.
 *
 * That is the third instrument-with-no-agent-reader in this plugin in a week:
 * the purge log written for eighteen versions and read by nothing, the shape
 * ledger filling for four days with its verdict called only from tests, and
 * this. Each got a reader when somebody asked a question it could not answer —
 * never at review. A surface with two renderers looks finished right up until
 * that question.
 *
 * READ-ONLY over the SAME derive layer both widgets render, so a third surface
 * cannot drift from the other two. It triggers no probe: a scan of the edge is
 * what the post-save probe and the manual purge do, and a reader that measured
 * would change what it reports by being asked.
 *
 * @package SignalNoiseTools
 * @since   13.92.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_abilities_api_init', function() {
	wp_register_ability( 'signal-noise/cache-freshness', array(
		'label'               => 'Edge Cache Freshness',
		'description'         => 'Reports whether the edge is serving the current render, from the same derive layer the Classic Admin cell and the OpenStation tile render — so all three surfaces cannot disagree. `last` is the verdict of the most recent purge: `fresh` (the edge served the current render), `stale` (it did not), `pending` (a purge fired and its deferred verification has not run yet — an auto purge, which is what a plugin or theme update triggers, writes no verdict until its cron verify lands about 75 seconds later), or `unknown` (no usable report at all). READ `pending` AS A KNOWN STATE, not a failure: a purge demonstrably happened and `last_time` says when. `post_save` counts POST-SAVE probes only — manual purges do not write there, so those figures cannot be moved by pressing Purge, and a rising `stale` there means a per-post purge genuinely failed to clear the edge. `state: never_probed` means no verdict has ever been recorded, which is an absence of evidence and never a clean edge. Read-only; triggers no probe, because a reader that measured would change what it reports by being asked.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_cache_freshness',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'state'     => array(
					'type'        => 'string',
					'enum'        => array( 'never_probed', 'recorded' ),
					'description' => 'never_probed is an absence of evidence, never a clean edge.',
				),
				'last'      => array(
					'type'        => 'string',
					'enum'        => array( 'fresh', 'stale', 'pending', 'unknown' ),
					'description' => 'The most recent purge verdict. pending means verification is scheduled, not that anything is wrong.',
				),
				'last_time' => array( 'type' => array( 'integer', 'null' ) ),
				'last_iso'  => array( 'type' => array( 'string', 'null' ) ),
				'headline'  => array( 'type' => 'string', 'description' => 'The sentence both widgets show, from the shared producer.' ),
				'phrase'    => array( 'type' => 'string', 'description' => 'The age line both widgets show, from the shared producer.' ),
				'probe_scope' => array(
					'type'        => 'string',
					'description' => 'WHICH URLs the verdict covers. `permalink` means the post\'s own URL only — the archive pages, the sitemap and the feed are purged but NOT probed, so a `fresh` verdict is a statement about one URL, not about the edge. Read it before reading `last`.',
				),
				'post_save' => array(
					'type'        => 'object',
					'description' => 'probes / stale / escalated over POST-SAVE probes only. Manual purges never write here, so pressing Purge cannot move them. READ `retired` FIRST: true means a save now purges the theme\'s cache tag and no probe runs, so these counts are the old per-URL path\'s history, last written at `last_run` (2026-10-05).',
				),
				'refused'   => array(
					'type'        => array( 'object', 'null' ),
					'description' => 'The last page refresh Cloudflare refused or did not answer, retries included, that no later call has covered: time, iso, http (0 = no answer), what (tags, everything, or how many addresses) and attempts. The pages it was for can still be served from an older copy until it is refreshed again or the copy runs out. Null when none is waiting. A refresh still being retried is a purges row with no confirmation, not this.',
				),
				'purges'    => array(
					'type'        => 'object',
					'description' => '20.7.0: the purge ledger. last_7_days and by_trigger (a floor when last_7_days_is_floor: the 50-row ring filled inside the week) (manual, update, rollover, styles, save, related, site-editor (a menu, template, template part or synced pattern save), schedule (a scheduled block opened or closed), probe (a stale post-save probe escalating), provenance (a signature or a Bitcoin confirmation arrived), zenodo (a DOI was issued), surfaces (an agent saved a search title or description), discography (a sync changed the credits on /music, or the featured release changed), discography_notes (its release notes changed), cron:<hook>), by_scope (the same rows split by what they emptied: save:tag empties every tagged page, save:note purges only the tag of one note and the list tag because the save changed nothing another page lists; related:note purges the tags of the notes whose related list a rebuild changed, related:tag the whole tag when over 100 changed or the theme has no per-note tags; provenance:note, zenodo:note and surfaces:note purge only the page whose record changed; when Cloudflare cannot take one of these calls by tag at that moment, the row has no confirmation and the retry, shared with the others that wait, empties every tagged page and writes no row; site-editor:tag, schedule:tag and probe:tag empty every tagged page and keep images, styles and scripts, probe:zone is the zone purge a probe falls back to when Cloudflare refuses the tag call, update:invalidate and rollover:invalidate mark the whole zone stale instead of deleting it, so each page refreshes on its next request and the old copy serves meanwhile), redis_flushes_7d (purges that emptied the whole object cache), whether Breeze\'s own update purge is hooked (should read removed; Breeze is deactivated, and the breeze_active health check goes red if it returns) and whether its nightly purge is scheduled (should read off), and the last 20 rows, each with trigger, scope when it has one, redis, pages, edge and the Cloudways answer ("retired: Varnish is off for this app" since 2026-10-13; the app purge was removed 2026-10-14, and older rows keep the words they were written with). A note save writes a save row and, when the related-notes rebuild it schedules changes a related list, a related row after it, so a busy week of edits fills the 50-row ring before the week ends: last_7_days_is_floor reading true is then expected, not a fault, and the counts are floors. A healthy week has zero redis flushes outside manual.',
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'        => true,
				'destructive'     => false,
				'idempotent'      => true,
				'openWorldHint' => false,
			),
		),
	) );
} );

/**
 * The refresh that did not go out, from the record the alerts read.
 *
 * @return array{time:int,iso:string,http:int,what:string,attempts:int}|null
 */
function snt_cache_freshness_refused() {
	$f = function_exists( 'sn_cf_purge_failure' ) ? sn_cf_purge_failure() : null;
	return is_array( $f ) ? array(
		'time'     => (int) $f['time'],
		'iso'      => gmdate( 'c', (int) $f['time'] ),
		'http'     => (int) ( $f['http'] ?? 0 ),
		'what'     => (string) ( $f['what'] ?? '' ),
		'attempts' => (int) ( $f['attempts'] ?? 0 ),
	) : null;
}

/**
 * Ability execute callback: signal-noise/cache-freshness.
 *
 * @param array|null $input Unused; the ability takes no arguments.
 * @return array|WP_Error
 */
function snt_ability_cache_freshness( $input ) {
	unset( $input );

	$sum = snt_cf_freshness_summary();

	// NULL from the summary is "nothing has ever been recorded". Reporting that
	// as a clean edge would be the 2026-08-15 failure exactly: a green readout
	// over a 27-hour-old render.
	if ( ! is_array( $sum ) ) {
		return array(
			'state'     => 'never_probed',
			'last'      => 'unknown',
			'last_time' => null,
			'last_iso'  => null,
			'headline'  => snt_cf_freshness_headline( 'unknown' ),
			'phrase'    => '',
			'post_save' => array_merge( array( 'probes' => 0, 'stale' => 0, 'escalated' => 0 ), function_exists( 'snt_cf_probe_status' ) ? snt_cf_probe_status() : array() ),
			'probe_scope' => 'permalink',
			'refused'   => snt_cache_freshness_refused(),
			'purges'    => function_exists( 'snt_purge_ledger_summary' ) ? snt_purge_ledger_summary() : array(),
		);
	}

	$t = (int) ( $sum['last_time'] ?? 0 );

	return array(
		'state'     => 'recorded',
		'last'      => (string) ( $sum['last'] ?? 'unknown' ),
		'last_time' => $t > 0 ? $t : null,
		// ISO beside the epoch, because correlating a verdict against a deploy
		// is the usual question and nobody should do that against a unix stamp.
		'last_iso'  => $t > 0 ? gmdate( 'c', $t ) : null,
		// The words BOTH widgets render, carried so a third surface cannot
		// phrase the same verdict differently.
		'headline'  => (string) ( $sum['headline'] ?? '' ),
		'phrase'    => (string) ( $sum['phrase'] ?? '' ),
		// #1008: the probe fetches get_permalink() and nothing else, while the
		// purge covers the archive, its paginated pages, /provenance/, the feed
		// and the sitemap. Saying so in the payload is the difference between
		// "the edge is fresh" and "the one URL we definitely purged is fresh".
		'probe_scope' => 'permalink',
		'post_save' => array(
			'probes'    => (int) ( $sum['total'] ?? 0 ),
			'stale'     => (int) ( $sum['stale'] ?? 0 ),
			'escalated' => (int) ( $sum['escalated'] ?? 0 ),
		) + ( function_exists( 'snt_cf_probe_status' ) ? snt_cf_probe_status() : array() ),
		'refused'   => snt_cache_freshness_refused(),
		'purges'    => function_exists( 'snt_purge_ledger_summary' ) ? snt_purge_ledger_summary() : array(),
	);
}
