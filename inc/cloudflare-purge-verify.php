<?php
/**
 * Signal & Noise Tools: did the per-post Cloudflare purge actually work?
 *
 * A Cloudflare single-file purge must match the exact cache key and does not
 * reliably clear upper tiers under Tiered Cache, so a purge that was DISPATCHED
 * says nothing about whether the edge is FRESH. sn_cf_purge_urls() is
 * fire-and-forget and gives its caller no success signal.
 *
 * This module closes the loop: after a per-post purge, check the URL a reader
 * would actually get, and escalate ONCE if it is still stale: to the theme's
 * whole-site cache tag, and to the zone only if the tag call fails. A zone
 * purge always clears the upper tiers. The scheduled half is
 * inc/cloudflare-purge-probe.php.
 *
 * The comparison lives in pure functions so it is testable without HTTP.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/cloudflare-purge-probe-words.php'; // the escalation's words, shared by every surface.

/** Seconds to wait before probing. Long enough for a purge to propagate. */
const SN_CF_PROBE_DELAY = 120;

/** Hook name for the scheduled probe. */
const SN_CF_PROBE_HOOK = 'sn_cf_verify_post_purge';

/**
 * How many probe outcomes the log retains.
 *
 * It changes how the summary READS: `total` pins at this value once the buffer
 * fills, so it is a WINDOW SIZE, not a lifetime count, and a rising `stale`
 * against it means the recent failure RATE is rising.
 */
const SN_CF_PROBE_LOG_CAP = 20;

/** Option holding the last few probe outcomes, for the Cloudflare tab. */
const SN_CF_PROBE_LOG_OPT = 'sn_cf_purge_probe_log';

/**
 * The comparison algorithm that produced a verdict.
 *
 * A verdict counts only when the current comparison made it. Bump this whenever
 * snt_cf_normalize_render() changes what it compares, and every older verdict
 * stops counting; its row stays in the log.
 *
 * 1 = whole-document comparison. Its rows carry no stamp, so an unstamped row
 *     reads as 1. A caching plugin can add a script to one of the two renders
 *     only, so this comparison could call a fresh page stale.
 * 2 = <main>-region comparison, comments and whitespace stripped.
 *
 * @since 11.30.3
 */
const SN_CF_PROBE_ALGO = 2;

/**
 * Reduce a rendered page to something comparable across two fetches.
 *
 * Two fetches of the SAME page differ in ways that are not staleness: nonces,
 * CSRF tokens, cache-buster query strings in asset URLs, and the probe's own
 * marker. Strip those, and whitespace: what remains differs only
 * when the markup genuinely differs.
 *
 * Deliberately NOT a content extractor: this compares two renders of one URL
 * against each other, never a render against the signed record. The ledger
 * remains the only thing that judges content against provenance; this only
 * answers "is the cached copy the same page the origin is serving now?".
 *
 * @param string $html Raw response body.
 * @return string Normalized digest source.
 */
function snt_cf_normalize_render( $html ) {
	$html = (string) $html;

	// COMPARE THE CONTENT REGION, NOT THE DOCUMENT. A caching plugin can inject a
	// script on the cache-busted request and not on the cached one, which makes
	// two whole documents differ on every URL. <main> is the region both paths
	// render identically: measured byte-equal on /about/, / and /resume/ on
	// 2026-08-19, after the normalization below. With no <main> the whole document
	// is compared, so a theme without that element never silently reads fresh.
	if ( preg_match( '#<main\b[^>]*>(.*)</main>#is', $html, $main ) ) {
		$html = $main[1];
	}

	// Minification strips HTML comments, so a comment is not evidence of drift.
	// Done BEFORE the volatile patterns so a token inside a comment cannot
	// survive as a difference.
	$html = preg_replace( '/<!--.*?-->/s', '', $html );
	// Volatile per-request tokens. Filterable because another plugin can add its
	// own, and a false "stale" verdict costs a needless purge.
	$patterns = apply_filters( 'sn_cf_probe_volatile_patterns', array(
		'/name="[a-z_\-]*nonce[a-z_\-]*"\s+value="[^"]*"/i',
		'/"nonce"\s*:\s*"[^"]*"/i',
		'/\bnonce=[A-Za-z0-9]+/',
		'/[?&]ver=[^"\'&\s]*/',
		// A random value per probe, raw, HTML-escaped or URL-encoded.
		'/(?:[?&]|&amp;|&#038;|%3F|%26)sn-cache-probe(?:=|%3D)[^"\'&\s<]*/i',
	) );
	foreach ( $patterns as $pattern ) {
		$html = preg_replace( $pattern, '', $html );
	}
	// Whitespace is REMOVED, not collapsed. The cached copy is minified and the
	// cache-busted copy is not, so `><` and `> <` must compare equal; collapsing
	// runs to a single space leaves that difference intact. Measured 122,960 vs
	// 132,288 bytes on /about/, about 9KB of inter-tag whitespace.
	//
	// The cost: this also ignores whitespace inside <pre> and <textarea>, so a
	// change that is ONLY whitespace in preformatted text reads as fresh. That is
	// the right trade against needless purges and against parsing the page to
	// compare it structurally.
	return preg_replace( '/\s+/u', '', $html );
}

/**
 * Is the cached render different from what the origin serves right now?
 *
 * Returns null, not false, when either body is unusable. Unknown must never
 * pass as fresh. The caller escalates on true only, so null does nothing.
 *
 * @param string|null $bare_html  Body from the public URL.
 * @param string|null $fresh_html Body from the cache-busted URL.
 * @return bool|null True when the cached copy is stale.
 */
function snt_cf_probe_is_stale( $bare_html, $fresh_html ) {
	if ( ! is_string( $bare_html ) || ! is_string( $fresh_html ) ) {
		return null;
	}
	if ( '' === trim( $bare_html ) || '' === trim( $fresh_html ) ) {
		return null;
	}
	return snt_cf_normalize_render( $bare_html ) !== snt_cf_normalize_render( $fresh_html );
}

/**
 * Whether the post-save probe still runs, and when it last ran.
 *
 * A theme that tags every page alike, and not each note, purges that one tag on
 * a save and schedules no probe, so the log is then history. Every surface that
 * shows its counts says so; the counts stay.
 *
 * @param array|null $log The probe log (test seam); null reads the option.
 * @return array{retired:bool,last_run:int}
 */
function snt_cf_probe_status( $log = null ) {
	$log  = is_array( $log ) ? $log : get_option( SN_CF_PROBE_LOG_OPT, array() );
	$last = 0;
	foreach ( (array) $log as $row ) {
		// The post-save path only: a manual zone-purge check is not one of its runs.
		if ( ! is_array( $row ) || 'manual_zone_purge' === (string) ( $row['source'] ?? '' ) ) {
			continue;
		}
		$last = max( $last, (int) ( $row['time'] ?? 0 ) );
	}
	return array(
		// A theme that tags single notes gets the probe after a note's own purge;
		// only a theme that tags every page alike retires it.
		'retired'  => function_exists( 'sn_cf_tagged' ) && sn_cf_tagged() && ! ( function_exists( 'sn_cf_note_tags_supported' ) && sn_cf_note_tags_supported() ),
		'last_run' => $last,
	);
}

/**
 * The sentence that says the probe no longer runs, or '' while it does.
 *
 * @param array|null $log The probe log (test seam).
 * @return string
 */
function snt_cf_probe_retired_note( $log = null ) {
	$st = snt_cf_probe_status( $log );
	if ( ! $st['retired'] ) {
		return '';
	}
	$note = sprintf(
		/* translators: %s: date of the last probe */
		__( 'Probe last run %s. This theme version tags every page alike and not each note, so every save purges the whole cache tag and no probe runs after it; the post-save rows are history from before that. A theme that tags each note brings the probe back.', 'signal-and-noise-tools' ),
		$st['last_run'] > 0 ? gmdate( 'M j', $st['last_run'] ) : __( 'never', 'signal-and-noise-tools' )
	);
	// Manual rows are a different writer: a check right after a manual zone purge,
	// which can race propagation. Said apart.
	$log    = is_array( $log ) ? $log : get_option( SN_CF_PROBE_LOG_OPT, array() );
	$manual = count( array_filter( (array) $log, static fn( $r ) => is_array( $r ) && 'manual_zone_purge' === (string) ( $r['source'] ?? '' ) ) );
	if ( $manual > 0 ) {
		$note .= ' ' . sprintf(
			/* translators: %d: manual rows */
			_n( '%d row is a check run right after a manual purge, not the post-save path.', '%d rows are checks run right after a manual purge, not the post-save path.', $manual, 'signal-and-noise-tools' ),
			$manual
		);
	}
	return $note;
}

/**
 * Append one probe outcome to the bounded log the admin tab reads.
 *
 * @param array $entry Outcome record.
 * @return void
 */
function snt_cf_probe_record( array $entry ) {
	// Stamp WHAT MEASURED IT: an unstamped row reads as algorithm 1 and does not
	// count.
	$entry['algo'] = SN_CF_PROBE_ALGO;

	$log = get_option( SN_CF_PROBE_LOG_OPT, array() );
	if ( ! is_array( $log ) ) {
		$log = array();
	}
	array_unshift( $log, $entry );
	update_option( SN_CF_PROBE_LOG_OPT, array_slice( $log, 0, SN_CF_PROBE_LOG_CAP ), false );
}

/**
 * The one human sentence describing the last purge verdict.
 *
 * SINGLE PRODUCER: every surface that shows the verdict reads these words, so no
 * two can describe the same row differently.
 *
 * @param string $last      fresh|stale|pending|unknown.
 * @param int    $last_time Unix time of the verdict.
 * @param int    $now       Unix time now.
 * @return string
 */
function snt_cf_freshness_phrase( $last, $last_time, $now ) {
	$last_time = (int) $last_time;
	$now       = (int) $now;
	if ( $last_time <= 0 || $last_time > $now ) {
		// No usable timestamp: say that, rather than inventing an age. A future
		// stamp is a broken clock, not a fresh purge.
		return __( 'no timing recorded', 'signal-and-noise-tools' );
	}
	$ago = human_time_diff( $last_time, $now );

	if ( 'stale' === (string) $last ) {
		/* translators: %s: human-readable age of the verdict, e.g. "4 mins" */
		return sprintf( __( 'last verdict %s ago', 'signal-and-noise-tools' ), $ago );
	}
	if ( 'fresh' === (string) $last ) {
		/* translators: %s: human-readable age of the verdict, e.g. "4 mins" */
		return sprintf( __( 'verified %s ago', 'signal-and-noise-tools' ), $ago );
	}
	if ( 'pending' === (string) $last ) {
		// Says what IS known: a purge happened, and when.
		/* translators: %s: human-readable age of the purge, e.g. "4 mins" */
		return sprintf( __( 'purged %s ago, verifying', 'signal-and-noise-tools' ), $ago );
	}
	// 'unknown' is not 'fresh'. Something ran and could not read an answer.
	/* translators: %s: human-readable age of the verdict, e.g. "4 mins" */
	return sprintf( __( 'unread %s ago', 'signal-and-noise-tools' ), $ago );
}

/**
 * The headline noun phrase, from one place for the same reason.
 *
 * @param string $last fresh|stale|pending|unknown.
 * @return string
 */
function snt_cf_freshness_headline( $last ) {
	if ( 'stale' === (string) $last ) {
		return __( 'Edge served a stale render', 'signal-and-noise-tools' );
	}
	if ( 'fresh' === (string) $last ) {
		return __( 'Edge fresh', 'signal-and-noise-tools' );
	}
	if ( 'pending' === (string) $last ) {
		return __( 'Purge dispatched, verifying', 'signal-and-noise-tools' );
	}
	return __( 'Last verdict unrecognised', 'signal-and-noise-tools' );
}

/**
 * Summarize the last purge and the post-save probes for a glance surface.
 *
 * NULL means nothing is known, and that is NOT the same as all-fresh. An
 * unreadable probe records nothing (an outage is a gap in evidence, not a
 * verdict), so an empty log only means there is no verdict to show.
 *
 * @since 11.29.0
 * @return array{last:string,last_time:int,headline:string,phrase:string,total:int,stale:int,escalated:int}|null
 */
function snt_cf_freshness_summary() {
	// ── "LAST PURGE" READS THE AUTHORITATIVE RECORD, NOT A COPY ──────────
	//
	// A diagnostic must not move because you operated the thing it measures, so a
	// manual purge never writes to the probe log. The last purge comes from
	// sn_last_purge_report, which carries time, resolved and epoch, and which the
	// theme's deferred verify corrects in place once propagation has finished.
	$report    = get_option( 'sn_last_purge_report', array() );
	$last      = 'unknown';
	$last_time = 0;
	if ( is_array( $report ) && array_key_exists( 'resolved', $report ) ) {
		$last = empty( $report['resolved'] ) ? 'stale' : 'fresh';
		// verified_at when the deferred verify has run, else the purge time.
		$last_time = (int) ( $report['verified_at'] ?? ( $report['time'] ?? 0 ) );
	} elseif ( is_array( $report ) && ! empty( $report['time'] ) ) {
		// PENDING. The theme writes `resolved` only on a VERIFIED purge. An auto
		// purge (what a plugin or theme update fires) writes a report without it,
		// and its deferred cron verify fills it about 75 seconds later. A purge
		// happened, its time is known and a verify is scheduled, so this is a
		// KNOWN state. `unknown` means no report at all, or one with no usable
		// time.
		$last      = 'pending';
		$last_time = (int) $report['time'];
	}

	// ── THE TALLY IS POST-SAVE PROBES ONLY ───────────────────────────────
	//
	// Filtered at READ time, because the log can hold rows from a manual check.
	$log     = get_option( SN_CF_PROBE_LOG_OPT, array() );
	$current = array();
	if ( is_array( $log ) ) {
		foreach ( $log as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			// An entry with no `algo` came from the whole-document comparison: it
			// must not count in the numerator or the denominator.
			if ( (int) ( $entry['algo'] ?? 1 ) < SN_CF_PROBE_ALGO ) {
				continue;
			}
			if ( 'manual_zone_purge' === ( $entry['source'] ?? '' ) ) {
				continue;
			}
			$current[] = $entry;
		}
	}

	// Nothing known from either source is NOT a clean edge, it is an absence of
	// evidence: null, and the surface says no verdict is recorded yet.
	if ( 'unknown' === $last && empty( $current ) ) {
		return null;
	}

	$stale     = 0;
	$escalated = 0;
	foreach ( $current as $entry ) {
		if ( 'stale' === ( $entry['result'] ?? '' ) ) {
			++$stale;
			if ( ! empty( $entry['escalated'] ) ) {
				++$escalated;
			}
		}
	}

	return array(
		// Anything we do not recognize is `unknown`, never silently `fresh`.
		'last'      => in_array( $last, array( 'fresh', 'stale', 'pending' ), true ) ? $last : 'unknown',
		'last_time' => $last_time,
		// Carried IN the summary so every renderer gets the same words. See
		// snt_cf_freshness_phrase().
		'headline'  => snt_cf_freshness_headline( $last ),
		'phrase'    => snt_cf_freshness_phrase( $last, $last_time, time() ),
		// These describe POST-SAVE probes. Pressing Purge cannot move them.
		'total'     => count( $current ),
		'stale'     => $stale,
		'escalated' => $escalated,
	);
}
