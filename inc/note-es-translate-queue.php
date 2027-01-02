<?php
/**
 * Signal & Noise Tools: the notes in Spanish, one at a time.
 *
 * Nothing starts by itself: a person presses Start, and from then on wp-cron
 * takes one queued note every five minutes and asks as that person. A provider
 * that refuses, a spent budget, a rate limit or a feature that is off holds
 * the queue with its reason, and it tries again later, waiting longer each
 * time. A note that fails on its own is marked with the reason and the queue
 * goes on. The event exists only while there is work.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/mcp/mcp-rw-lock.php';
require_once __DIR__ . '/note-es-translate-state.php';

const SN_NOTE_ES_HOOK  = 'sn_note_es_tick';
const SN_NOTE_ES_QUEUE = 'sn_note_es_queue';
const SN_NOTE_ES_LOCK  = 'sn_note_es_lock';
const SN_NOTE_ES_TTL   = 5400; // Seconds. Longer than one note can take: its requests, its retries and its two readings at SN_NOTE_ES_WAIT each.
const SN_NOTE_ES_TRIES = 3;

/** Nothing failed: the note keeps its place, and the queue goes on. */
const SN_NOTE_ES_WAITS = array( 'sn_note_es_turned', 'sn_note_es_parent', 'sn_note_es_open' );

/** Answers about the note, not about the provider or the site. */
const SN_NOTE_ES_ITS_OWN = array( 'sn_note_es_unreadable', 'sn_note_es_shape', 'sn_note_es_english', 'sn_note_es_review', 'sn_note_es_count', 'sn_note_es_save', 'sn_note_es_address', 'sn_note_es_place', 'sn_note_es_closed', 'no_results', 'snt_ai_empty_response', 'content_not_provided', 'content_too_short' );

/** @return array{state:string,user:int,reason:string,resume_at:int,fails:int,done:int} state: '' (never started) | on | stopped. */
function sn_note_es_queue(): array {
	$q = get_option( SN_NOTE_ES_QUEUE, array() );
	return ( is_array( $q ) ? $q : array() ) + array( 'state' => '', 'user' => 0, 'reason' => '', 'resume_at' => 0, 'fails' => 0, 'done' => 0 );
}

/**
 * Change some fields of the queue as it is stored now. Who runs it and whether
 * it runs is for Start and Stop to say: a pass never names `state` or `user`.
 */
function sn_note_es_queue_set( array $change ): void {
	sn_mcp_rw_alone( SN_NOTE_ES_QUEUE, 'options', static fn() => update_option( SN_NOTE_ES_QUEUE, $change + sn_note_es_queue(), false ) );
}

/** Is there work, and may it run? The event exists exactly then. A Page that is held is no work. */
function sn_note_es_due(): bool {
	if ( 'on' !== sn_note_es_queue()['state'] ) {
		return false;
	}
	foreach ( sn_note_es_ids( 'queued' ) as $id ) {
		if ( ! sn_note_es_is_held( $id ) ) {
			return true;
		}
	}
	return sn_note_es_ids( 'working' ) || sn_text_es_left();
}

/** Keep the event equal to that. */
function sn_note_es_arm(): void {
	$next = wp_next_scheduled( SN_NOTE_ES_HOOK );
	$due  = sn_note_es_due();
	if ( $due && ! $next ) {
		$first = time() + MINUTE_IN_SECONDS;
		if ( function_exists( 'snt_cron_record_first_round' ) ) {
			snt_cron_record_first_round( SN_NOTE_ES_HOOK, $first ); // The last run may be from hours ago: cron health counts from here.
		}
		wp_schedule_event( $first, 'sn_five_minutes', SN_NOTE_ES_HOOK );
	} elseif ( ! $due && $next ) {
		wp_clear_scheduled_hook( SN_NOTE_ES_HOOK );
	}
}

/**
 * Book the event again when there is work and it is gone: another request can
 * store the list of events as it was before. One that is there needs no look
 * at the notes: its own pass takes it off when there is nothing left.
 */
function sn_note_es_rearm(): void {
	if ( ! wp_next_scheduled( SN_NOTE_ES_HOOK ) ) {
		sn_note_es_arm();
	}
}
add_action( 'admin_init', 'sn_note_es_rearm' );
add_action( 'sn_schedule_reconcile', 'sn_note_es_rearm' ); // SN_SCHEDULE_RECONCILE_HOOK (inc/schedule-engine.php): every five minutes, with nobody on an admin page.

/** A place in the queue, with what it waits for when its parent has no Spanish Page. */
function sn_note_es_give_place( int $en_id ): void {
	$no_parent = sn_note_es_no_parent( $en_id );
	sn_note_es_set_state( $en_id, 'queued', $no_parent ? array( 'reason' => sn_note_es_reason( $no_parent ) ) : array() );
}

/** Put one note in the queue. */
function sn_note_es_queue_note( int $en_id ): void {
	sn_note_es_give_place( $en_id );
	sn_note_es_arm();
}

/**
 * Start, go on after a Stop, or try again now during a hold.
 *
 * @return string started | running | nothing | theme | off.
 */
function sn_note_es_start(): string {
	$q = sn_note_es_queue();
	if ( ! sn_note_es_ready() ) {
		return 'theme';
	}
	if ( sn_note_es_off() ) {
		return 'off';
	}
	if ( 'on' === $q['state'] && '' === $q['reason'] && sn_note_es_due() ) {
		sn_note_es_rearm();
		return 'running';
	}
	$pending = array_merge( sn_note_es_pending(), sn_note_es_pending( 'page' ) );
	foreach ( $pending as $id ) {
		if ( 'working' !== sn_note_es_state( $id )['state'] ) {
			sn_note_es_give_place( $id );
		}
	}
	sn_text_es_retry();
	sn_note_es_queue_set( array( 'state' => 'on', 'user' => get_current_user_id(), 'reason' => '', 'resume_at' => 0, 'fails' => 0 ) );
	sn_note_es_arm();
	return sn_note_es_due() ? 'started' : 'nothing';
}

/** Stop. The notes keep their place. */
function sn_note_es_stop(): void {
	sn_note_es_queue_set( array( 'state' => 'stopped', 'reason' => '', 'resume_at' => 0 ) );
	sn_note_es_arm();
}

/** One pass of the event: at most one note or Page; with none left, the stored sentences. */
function sn_note_es_tick(): void {
	$q = sn_note_es_queue();
	if ( 'on' !== $q['state'] ) {
		sn_note_es_arm(); // A stopped queue has no event.
		return;
	}
	if ( $q['resume_at'] > time() ) {
		if ( function_exists( 'snt_cron_report_failure' ) ) {
			snt_cron_report_failure( $q['reason'] ); // a run that waits did not translate: the job history says why.
		}
		return;
	}
	$ours = time();
	// Looked at and taken with nobody in between. One older than its time belongs to a request that stopped half way.
	if ( ! sn_mcp_rw_alone( SN_NOTE_ES_LOCK, 'options', static fn( $held ) => $held && (int) get_option( SN_NOTE_ES_LOCK, 0 ) <= $ours - SN_NOTE_ES_TTL && update_option( SN_NOTE_ES_LOCK, $ours, false ) ) ) {
		return;
	}
	try {
		foreach ( sn_note_es_ids( 'working' ) as $id ) { // With the lock in hand, nobody is working on these.
			$s = sn_note_es_state( $id );
			/* translators: %d: number of times. */
			$s['tries'] < SN_NOTE_ES_TRIES ? sn_note_es_set_state( $id, 'queued', $s ) : sn_note_es_set_state( $id, 'failed', array( 'reason' => sprintf( __( 'The server stopped half way %d times.', 'signal-and-noise-tools' ), $s['tries'] ), 'hash' => sn_note_es_hash( $id ) ) );
		}
		$taken = false;
		foreach ( sn_note_es_ids( 'queued' ) as $id ) {
			$waits = sn_note_es_no_parent( $id ) ?? sn_note_es_open( sn_note_es_any( $id ) );
			if ( $waits ) { // For its parent, or for the editor to be closed, and the next one is taken.
				$s = sn_note_es_state( $id );
				if ( sn_note_es_reason( $waits ) !== $s['reason'] ) {
					sn_note_es_set_state( $id, 'queued', array( 'reason' => sn_note_es_reason( $waits ) ) + $s );
				}
				continue;
			}
			$taken = true;
			sn_note_es_work( $id, $q['user'] );
			break;
		}
		if ( ! $taken ) {
			sn_text_es_work( $q['user'] );
		}
	} finally {
		wp_cache_delete( SN_NOTE_ES_LOCK, 'options' );
		if ( (int) get_option( SN_NOTE_ES_LOCK, 0 ) === $ours ) { // Else another pass took it over.
			delete_option( SN_NOTE_ES_LOCK );
		}
		sn_note_es_arm();
	}
}
add_action( SN_NOTE_ES_HOOK, 'sn_note_es_tick', 10, 0 );
