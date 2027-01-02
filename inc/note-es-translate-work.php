<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the work on one queued note and
 * what its outcome means for the note and for the queue.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Translate one note as the person who pressed Start, and settle its state.
 *
 * @param int $en_id   English note.
 * @param int $user_id That person.
 * @return void
 */
function sn_note_es_work( int $en_id, int $user_id ): void {
	$was  = array( 'hash' => sn_note_es_hash( $en_id ) ) + sn_note_es_state( $en_id );
	$paid = did_action( 'wp_ai_client_after_generate_result' ); // Core's, for each answer of a provider.
	sn_note_es_set_state( $en_id, 'working', array( 'tries' => $was['tries'] + 1, 'seen' => $was['seen'] ) );
	$result = sn_note_es_as( $user_id, static fn() => sn_note_es_translate( $en_id ) );
	sn_note_es_settle( $en_id, $was + array( 'paid' => did_action( 'wp_ai_client_after_generate_result' ) > $paid ), $result );
}

/**
 * Run as the person who pressed Start, if that person still may.
 *
 * @param int      $user_id That person.
 * @param callable $do      What to run.
 * @return mixed|WP_Error Its answer, or why there is none.
 */
function sn_note_es_as( int $user_id, callable $do ) {
	if ( function_exists( 'set_time_limit' ) ) {
		set_time_limit( SN_NOTE_ES_TTL ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- a cron request that waits on a provider.
	}
	$before = get_current_user_id();
	try {
		if ( user_can( $user_id, 'manage_options' ) ) {
			wp_set_current_user( $user_id );
			return $do();
		}
		return new WP_Error( 'sn_note_es_user', __( 'The person who pressed Start can no longer do this. Press Start again.', 'signal-and-noise-tools' ) );
	} catch ( Throwable $e ) {
		return new WP_Error( 'sn_note_es_crash', $e->getMessage() );
	} finally {
		wp_set_current_user( $before );
	}
}

/**
 * The outcome of one note, by what is stored when the answer is here.
 *
 * @param int          $en_id  English note.
 * @param array        $was    Its state before this pass, with the hash of the English that was sent, and `paid`: a provider answered in it.
 * @param int|WP_Error $result From sn_note_es_translate().
 * @return void
 */
function sn_note_es_settle( int $en_id, array $was, $result ): void {
	sn_note_es_look_again( $en_id );
	if ( ! get_post( $en_id ) ) {
		return;
	}
	$code = is_wp_error( $result ) ? (string) $result->get_error_code() : '';
	$q    = sn_note_es_queue();
	$goes = array( 'reason' => '', 'resume_at' => 0, 'fails' => 0 );
	if ( '' === $code ) {
		// The English may have changed while the answer was on its way.
		sn_note_es_set_state( $en_id, sn_note_es_hash( $en_id ) === (string) get_post_meta( $result, SN_NOTE_ES_SOURCE_HASH, true ) ? 'done' : 'queued' );
		sn_note_es_queue_set( array( 'done' => $q['done'] + 1 ) + $goes );
		sn_note_es_follow( $en_id ); // It may also have come out, or left the site, while its Spanish one was being saved.
		return;
	}
	if ( 'sn_note_es_hand' === $code ) {
		sn_note_es_set_state( $en_id, 'done' );
		sn_note_es_follow( $en_id ); // It is edited by hand now: only what changed is asked for.
		return;
	}
	if ( 'sn_note_es_source' === $code ) {
		sn_note_es_set_state( $en_id, '' ); // No longer a note with a Spanish side; it is queued when it is one again.
		return;
	}
	if ( in_array( $code, SN_NOTE_ES_WAITS, true ) ) {
		sn_note_es_set_state( $en_id, 'queued', array( 'tries' => $was['tries'], 'seen' => $was['seen'], 'reason' => sn_note_es_reason( $result ) ) );
		return;
	}
	if ( function_exists( 'snt_cron_report_failure' ) ) {
		snt_cron_report_failure( sn_note_es_reason( $result ) ); // no translation came out of this run: it is stored as failed.
	}
	$tries  = $was['tries'] + ( sn_note_es_is_about_the_site( $result ) && ! $was['paid'] ? 0 : 1 ); // A pass that cost something counts, whatever stopped it, so it ends.
	$silent = 'sn_note_es_silent' === $code; // The provider did answer: nothing says that the next one would fail too.
	// Refused time after time while other notes pass: it is this note. With none to compare it with, four times as many decide.
	if ( in_array( $code, SN_NOTE_ES_ITS_OWN, true ) || ( $tries >= SN_NOTE_ES_TRIES && ( $silent || $q['done'] > $was['seen'] ) ) || $tries >= 4 * SN_NOTE_ES_TRIES ) {
		$same = sn_note_es_hash( $en_id ) === $was['hash']; // A new text has not failed yet.
		sn_note_es_set_state( $en_id, $same ? 'failed' : 'queued', $same ? array( 'reason' => sn_note_es_reason( $result ), 'hash' => $was['hash'] ) : array() );
		sn_note_es_queue_set( $goes );
		return;
	}
	sn_note_es_set_state( $en_id, 'queued', array( 'tries' => $tries, 'seen' => $q['done'], 'reason' => sn_note_es_reason( $result ) ) );
	$silent ? sn_note_es_queue_set( $goes ) : sn_note_es_hold( $result );
}

/** Wait, with the reason: 15 minutes, twice as long each time, six hours at most. A stopped queue has nothing to wait for. */
function sn_note_es_hold( WP_Error $why ): void {
	$q = sn_note_es_queue();
	if ( 'on' !== $q['state'] ) {
		return;
	}
	$fails = $q['fails'] + 1;
	sn_note_es_queue_set( array( 'reason' => sn_note_es_reason( $why ), 'fails' => $fails, 'resume_at' => time() + (int) min( 6 * HOUR_IN_SECONDS, 15 * MINUTE_IN_SECONDS * 2 ** min( 10, $fails - 1 ) ) ) );
}

/** The words of an error; its code when it has none. */
function sn_note_es_reason( WP_Error $why ): string {
	$text = trim( wp_strip_all_tags( (string) $why->get_error_message() ) );
	return mb_substr( '' === $text ? (string) $why->get_error_code() : $text, 0, 300 );
}

/** Would any other note get the same answer now? The key, the budget, the rate, a switch. */
function sn_note_es_is_about_the_site( WP_Error $why ): bool {
	$data = $why->get_error_data();
	return in_array( $why->get_error_code(), array( 'sn_note_es_off', 'sn_note_es_user', 'sn_note_es_theme', 'snt_ai_over_budget', 'snt_ai_unavailable', 'insufficient_permissions', 'ability_invalid_permissions', 'unsupported_model' ), true )
		|| in_array( (int) ( is_array( $data ) ? ( $data['status'] ?? 0 ) : 0 ), array( 401, 402, 403, 429 ), true );
}
