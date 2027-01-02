<?php
/**
 * Signal & Noise Tools: the Spanish of the sentences that are stored, not
 * written in code, and that a visitor reads in Spanish: a roadmap line the
 * owner changed, the description of a tag. The files of languages/es/ go first
 * (sn_es_catalog()); what they lack is translated by the queue of the notes,
 * after the notes and the Pages, with the same request, checks and two
 * readings, and is kept here.
 *
 * Reading never writes and never asks for a translation: only the queue does.
 *
 * Loaded by inc/note-es-translate.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_TEXT_ES_OPT   = 'sn_text_es_store'; // md5 of the English => { en, es, where, state, reason, at, tries }. state: '' | alone | done | failed.
const SN_TEXT_ES_BATCH = 60;                 // Sentences in one pass.

/** @return array<string,array> What is kept. */
function sn_text_es_store(): array {
	$rows = get_option( SN_TEXT_ES_OPT, array() );
	return is_array( $rows ) ? $rows : array();
}

/** The stored Spanish of a sentence, or ''. */
function sn_text_es_stored( string $en ): string {
	return (string) ( sn_text_es_store()[ md5( $en ) ]['es'] ?? '' );
}

/**
 * The sentences a visitor reads now that no file has, each with what is kept
 * of it.
 *
 * ponytail: the list is made anew each time, on an admin page or in a
 * five-minute round with nothing booked and in each pass; keep it in a
 * transient if it ever shows in a profile.
 *
 * @return array<string,array> In the order they are read.
 */
function sn_text_es_rows(): array {
	if ( ! sn_lang_pages_ready() || ! function_exists( 'sn_es_catalog' ) ) {
		return array();
	}
	$files = sn_es_catalog();
	$store = sn_text_es_store();
	$out   = array();
	foreach ( (array) apply_filters( 'sn_text_es_sources', array() ) as $row ) {
		$en = is_array( $row ) && is_string( $row['en'] ?? null ) ? $row['en'] : '';
		if ( '' === (string) ( $files[ $en ] ?? '' ) && sn_note_es_has_words( esc_html( $en ) ) ) {
			$out[ md5( $en ) ] = ( $store[ md5( $en ) ] ?? array() ) + array( 'en' => $en, 'es' => '', 'where' => (string) ( $row['where'] ?? '' ), 'state' => '', 'reason' => '', 'at' => 0, 'tries' => 0 );
		}
	}
	return $out;
}

/** Those the queue has to translate. */
function sn_text_es_left(): array {
	return array_filter( sn_text_es_rows(), static fn( $row ) => ! in_array( $row['state'], array( 'done', 'failed' ), true ) );
}

/** The figures of the card, with the names of the notes' (sn_note_es_count()). */
function sn_text_es_facts(): array {
	$left   = sn_text_es_left();
	$failed = array_values( array_filter( sn_text_es_rows(), static fn( $row ) => 'failed' === $row['state'] ) );
	$all    = implode( ' ', array_column( array_merge( array_values( $left ), $failed ), 'en' ) );
	return array(
		'queued'   => count( $left ),
		'pending'  => count( $left ) + count( $failed ),
		'estimate' => '' === $all ? 0.0 : sn_note_es_cost( $all ),
		'failed'   => array_map( static fn( $row ) => array( 'id' => 0, 'title' => mb_substr( $row['en'], 0, 80 ), 'reason' => $row['reason'], 'at' => (int) $row['at'] ), $failed ),
	);
}

/** Start: those that failed are asked for once more. */
function sn_text_es_retry(): void {
	$store = sn_text_es_store();
	$again = array_map( static fn( $row ) => 'failed' === ( $row['state'] ?? '' ) ? array( 'state' => '', 'tries' => 0 ) + $row : $row, $store );
	if ( $again !== $store ) {
		update_option( SN_TEXT_ES_OPT, $again, false );
	}
}

/**
 * One pass: every sentence left in one go, or a single one that has to be
 * asked by itself.
 *
 * @param int $user_id Who pressed Start.
 */
function sn_text_es_work( int $user_id ): void {
	$left  = sn_text_es_left();
	$fresh = array_filter( $left, static fn( $row ) => 'alone' !== $row['state'] );
	$rows  = array_values( array_slice( $fresh ? $fresh : $left, 0, $fresh ? SN_TEXT_ES_BATCH : 1 ) );
	if ( ! $rows ) {
		return;
	}
	$read = sn_note_es_as(
		$user_id,
		static function () use ( $rows ) {
			$values = array_map( static fn( $row ) => array( 'text' => esc_html( $row['en'] ), 'kind' => 'plain' ), $rows );
			$texts  = sn_note_es_texts( $values );
			$read   = is_wp_error( $texts ) ? $texts : sn_note_es_review( $values, $texts );
			return is_wp_error( $read ) ? $read : ( sn_note_es_brings( array_map( 'sn_text_es_words', $read['texts'] ), array_column( $rows, 'en' ) ) ?? $read );
		}
	);
	sn_text_es_settle( $rows, $read );
}

/** A text of an answer as the words that are stored. */
function sn_text_es_words( string $text ): string {
	return sanitize_textarea_field( sn_note_es_decode( $text ) );
}

/**
 * The outcome of a pass, by what is stored and read when the answer is here. A
 * batch with one bad sentence is asked one by one; a sentence that fails by
 * itself is marked, and shown in English.
 *
 * @param array[]        $rows The sentences sent.
 * @param array|WP_Error $read From sn_note_es_review().
 */
function sn_text_es_settle( array $rows, $read ): void {
	wp_cache_delete( SN_TEXT_ES_OPT, 'options' );
	$no    = is_wp_error( $read ) ? $read : null;
	$own   = $no && in_array( $no->get_error_code(), SN_NOTE_ES_ITS_OWN, true );
	$now   = sn_text_es_rows();
	$store = sn_text_es_store();
	$state = '';
	foreach ( $rows as $i => $row ) {
		$tries = $row['tries'] + ( $no && ! sn_note_es_is_about_the_site( $no ) ? 1 : 0 );
		$state = $own || $tries >= SN_NOTE_ES_TRIES ? 'alone' : $row['state'];
		$state = 1 === count( $rows ) && ( $own || $tries >= 4 * SN_NOTE_ES_TRIES ) ? 'failed' : $state;
		$new   = $no ? array( 'state' => $state, 'reason' => sn_note_es_reason( $no ), 'tries' => $tries ) : array( 'es' => sn_text_es_words( $read['texts'][ $i ] ), 'state' => 'done', 'reason' => '', 'tries' => 0 );
		$store[ md5( $row['en'] ) ] = $new + array( 'at' => time() ) + $row;
	}
	update_option( SN_TEXT_ES_OPT, array_intersect_key( $store, $now ), false ); // One that nobody reads any more is dropped.
	if ( $no && function_exists( 'snt_cron_report_failure' ) ) {
		snt_cron_report_failure( sn_note_es_reason( $no ) ); // As for a note: a run that stored nothing is a failed one.
	}
	if ( $no && ! $own && 'failed' !== $state ) {
		sn_note_es_hold( $no );
		return;
	}
	sn_note_es_queue_set( array( 'reason' => '', 'resume_at' => 0, 'fails' => 0 ) );
	if ( ! $no ) {
		sn_seo_record_render_change(); // No post says which pages show a sentence, so every page is sent again.
		if ( function_exists( 'sn_cf_purge_tag' ) ) {
			sn_cf_purge_tag();
		}
	}
}
