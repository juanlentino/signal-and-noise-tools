<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the figures of the card. Both
 * twins (inc/note-es-admin-card.php and the leaf content/spanish) paint these.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @return array<string,mixed> The figures of the notes, each counted now; those of the Pages under `pages` and of the stored sentences under `texts`, with the same names; under `moves` those that did not get a new address or title. */
function sn_note_es_facts(): array {
	$notes = array_filter( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) ), 'sn_note_es_translatable' );
	$pages = sn_lang_pages_ready() ? array_map( 'get_post', sn_note_es_pages() ) : array();
	$spend = snt_ai_spend_this_month_by_feature();
	return sn_note_es_count( $notes, sn_note_es_pending() ) + array(
		'pages' => sn_note_es_count( $pages, sn_note_es_pending( 'page' ) ) + array( 'rows' => sn_note_es_page_rows( $pages ) ),
		'texts' => sn_text_es_facts(),
		'moves' => sn_note_es_not_renamed(),
		'queue' => sn_note_es_queue(),
		'ready' => sn_note_es_ready(),
		'month' => snt_ai_spend_this_month(),
		'limit' => (float) sn_setting( 'theme.ai_monthly_budget', 0 ),
		'spend' => (float) ( $spend['note_es_translate'] ?? 0 ) + (float) ( $spend['note_es_check'] ?? 0 ) + (float) ( $spend[ SN_NOTE_ES_STILL ] ?? 0 ),
	);
}

/**
 * Where these stand.
 *
 * @param WP_Post[] $posts   English notes, or English Pages.
 * @param int[]     $pending Those a Start would take.
 */
function sn_note_es_count( array $posts, array $pending ): array {
	$out = array( 'total' => count( $posts ), 'translated' => 0, 'waiting' => 0, 'stale' => 0, 'look' => 0, 'look_at' => array(), 'failed' => array(), 'queued' => 0, 'held' => 0, 'pending' => count( $pending ), 'estimate' => sn_note_es_estimate( $pending ) );
	_prime_post_caches( array_filter( array_map( static fn( $p ) => sn_note_es_any( $p->ID ), $posts ) ), false, false ); // Their Spanish ones in one read; the map has their rows.
	foreach ( $posts as $post ) {
		$es    = sn_note_es_any( $post->ID );
		$state = sn_note_es_state( $post->ID );
		if ( $es ) {
			++$out[ 'publish' === get_post_status( $es ) ? 'translated' : 'waiting' ];
			$out['stale'] += (int) ( '1' === (string) get_post_meta( $es, SN_NOTE_ES_STALE, true ) );
			if ( sn_note_es_to_look_at( $es ) && sn_note_es_hand_edited( $es ) ) {
				++$out['look'];
				$out['look_at'][] = array( 'id' => $es, 'title' => (string) get_post( $es )->post_title );
			}
		}
		if ( in_array( $state['state'], array( 'queued', 'working' ), true ) ) {
			++$out[ sn_note_es_is_held( $post->ID ) ? 'held' : 'queued' ];
		}
		if ( 'failed' === $state['state'] ) {
			$out['failed'][] = array( 'id' => sn_note_es_needs_person( $post->ID ) ? $es : (int) $post->ID, 'title' => (string) $post->post_title, 'reason' => (string) $state['reason'], 'at' => (int) $state['at'] ); // The one that its reason is about, so the link leads there.
		}
	}
	return $out;
}

/**
 * What these would cost, roughly: the three requests of a translation, or the
 * one of the check when a person edited the Spanish, from the length of the
 * English text and the price of the model in use. 0 when it has no price here.
 *
 * ponytail: 3.5 characters a token, half as much again for the Spanish, 3500
 * tokens of instructions and 4000 of thinking are round figures, and those of
 * the check are rounded from what it used on 79 notes and pages; the month's
 * spend beside it is the measured one.
 *
 * @param int[] $ids English notes or Pages.
 * @return float US dollars.
 */
function sn_note_es_estimate( array $ids ): float {
	return (float) array_sum( array_map( static fn( $id ) => sn_note_es_cost( sn_note_es_to_ask( $id ), sn_note_es_hand_edited( sn_note_es_any( $id ) ) ), $ids ) );
}

/** The English text that has to be sent: all of it, or what changed when its Spanish one was edited by hand. */
function sn_note_es_to_ask( int $id ): string {
	$body = sn_note_es_body( get_post( $id ) );
	$es   = sn_note_es_any( $id );
	$new  = static fn( $value ) => ! in_array( sn_note_es_mark( sn_note_es_plain( $value['text'] ) ), (array) get_post_meta( $es, SN_NOTE_ES_SOURCE_TEXTS, true ), true );
	$all  = $es && sn_note_es_hand_edited( $es ) ? sn_note_es_values( $body ) : null;
	return is_array( $all ) ? wp_strip_all_tags( implode( ' ', array_column( array_filter( $all, $new ), 'text' ) ) ) : wp_strip_all_tags( $body );
}

/** The same for one text; $check for what changed beside one edited by hand. */
function sn_note_es_cost( string $text, bool $check = false ): float {
	$size = strlen( $text ) / 3.5;
	return (float) ( $check
		? snt_ai_estimate_cost( SN_NOTE_ES_STILL_MODEL, (int) ( 1400 + 4 * $size ), (int) ( 100 + $size ) )
		: snt_ai_estimate_cost( sn_note_es_models()[0], (int) ( 3500 + 5 * $size ), (int) ( 4000 + 2 * $size ) ) );
}

/** One figure of the notes, the Pages and the sentences together: the queue and the money are the same for all. */
function sn_note_es_sum( array $f, string $figure ): float {
	return (float) $f[ $figure ] + (float) ( $f['pages'][ $figure ] ?? 0 ) + (float) ( $f['texts'][ $figure ] ?? 0 );
}

/** How many of each there are in a figure: "3 notes", "3 notes and 2 pages". */
function sn_note_es_how_many( array $f, string $figure ): string {
	$say   = array(
		/* translators: %s: how many notes. */
		array( (int) $f[ $figure ], static fn( $n ) => _n( '%s note', '%s notes', $n, 'signal-and-noise-tools' ) ),
		/* translators: %s: how many pages. */
		array( (int) ( $f['pages'][ $figure ] ?? 0 ), static fn( $n ) => _n( '%s page', '%s pages', $n, 'signal-and-noise-tools' ) ),
		/* translators: %s: how many sentences. */
		array( (int) ( $f['texts'][ $figure ] ?? 0 ), static fn( $n ) => _n( '%s sentence', '%s sentences', $n, 'signal-and-noise-tools' ) ),
	);
	$some  = array_filter( $say, static fn( $one ) => $one[0] > 0 );
	return wp_sprintf_l( '%l', array_map( static fn( $one ) => sprintf( $one[1]( $one[0] ), number_format_i18n( $one[0] ) ), $some ? array_values( $some ) : array( $say[0] ) ) );
}

/** The failed ones as a figure like the others: they are kept as a list, with their reasons. */
function sn_note_es_failed( array $f ): array {
	$count = static fn( $set ) => array( 'failed' => count( $set['failed'] ?? array() ) );
	return $count( $f ) + array( 'pages' => $count( $f['pages'] ?? array() ), 'texts' => $count( $f['texts'] ?? array() ) );
}

/** Would the monthly AI limit stop the run before the end? Null when that is not known. */
function sn_note_es_limit_stops_it( array $f ): ?bool {
	if ( $f['limit'] <= 0 || ! sn_note_es_sum( $f, 'pending' ) ) {
		return false;
	}
	if ( $f['month'] >= $f['limit'] ) {
		return true;
	}
	$cost = sn_note_es_sum( $f, 'estimate' );
	return $cost > 0 ? $f['month'] + $cost > $f['limit'] : null;
}

/** Where the queue stands, in one sentence or two. */
function sn_note_es_status_line( array $f ): string {
	$q      = $f['queue'];
	$queued = (int) sn_note_es_sum( $f, 'queued' );
	/* translators: %s: "3 notes", or "3 notes and 2 pages". */
	$wait = sprintf( _n( '%s is waiting', '%s are waiting', $queued, 'signal-and-noise-tools' ), sn_note_es_how_many( $f, 'queued' ) );
	$held = (int) ( $f['pages']['held'] ?? 0 );
	if ( $held && ! $queued ) {
		/* translators: %s: "2 pages". */
		$wait = sprintf( _n( '%s waits for the Spanish page above it', '%s wait for the Spanish page above them', $held, 'signal-and-noise-tools' ), sn_note_es_how_many( $f, 'held' ) );
	}
	if ( ! $f['ready'] ) {
		return __( 'The installed theme cannot show the notes in Spanish yet, so nothing is translated.', 'signal-and-noise-tools' );
	}
	if ( '' === $q['state'] ) {
		return __( 'Not started. Nothing is translated until you press Start.', 'signal-and-noise-tools' );
	}
	if ( 'stopped' === $q['state'] ) {
		/* translators: %s: "3 notes are waiting". */
		return sprintf( __( 'Stopped. %s.', 'signal-and-noise-tools' ), $wait );
	}
	if ( '' !== $q['reason'] && $queued ) {
		/* translators: 1: the reason, 2: "3 notes are waiting", 3: a time. */
		return sprintf( __( 'On hold: %1$s %2$s; it tries again by itself at %3$s.', 'signal-and-noise-tools' ), rtrim( $q['reason'], '.' ) . '.', $wait, wp_date( 'H:i', $q['resume_at'] ) );
	}
	if ( $queued ) {
		return sprintf(
			(int) ( $f['texts']['queued'] ?? 0 ) === $queued
				/* translators: %s: "3 sentences are waiting". */
				? __( 'Running. %s.', 'signal-and-noise-tools' ) // They go together, in one pass.
				/* translators: %s: "3 notes are waiting". */
				: __( 'Running. %s, about one every five minutes.', 'signal-and-noise-tools' ),
			$wait
		);
	}
	if ( $held ) {
		/* translators: %s: "2 pages wait for the Spanish page above them". */
		return sprintf( __( 'Nothing is running. %s.', 'signal-and-noise-tools' ), $wait );
	}
	$failed = sn_note_es_failed( $f );
	$stands = __( 'Up to date.', 'signal-and-noise-tools' );
	if ( sn_note_es_sum( $failed, 'failed' ) ) {
		/* translators: %s: "3 notes", or "3 notes and 2 pages". */
		$stands = sprintf( __( '%s could not be translated.', 'signal-and-noise-tools' ), sn_note_es_how_many( $failed, 'failed' ) );
	} elseif ( sn_note_es_sum( $f, 'pending' ) ) {
		/* translators: %s: "3 notes", or "3 notes and 2 pages". */
		$stands = sprintf( _n( '%s has no Spanish version.', '%s have no Spanish version.', (int) sn_note_es_sum( $f, 'pending' ), 'signal-and-noise-tools' ), sn_note_es_how_many( $f, 'pending' ) );
	}
	if ( sn_note_es_sum( $f, 'look' ) ) {
		/* translators: %s: "3 notes", or "3 notes and 2 pages". */
		$stands .= ' ' . sprintf( _n( '%s has a text for you to look at, named in the Translation box of its Spanish editor.', '%s have a text for you to look at, named in the Translation box of each Spanish editor.', (int) sn_note_es_sum( $f, 'look' ), 'signal-and-noise-tools' ), sn_note_es_how_many( $f, 'look' ) );
	}
	return $stands . ' ' . __( 'A new note, or a text that changes, is taken by itself.', 'signal-and-noise-tools' );
}

/** The buttons that make sense now: { action, label }. */
function sn_note_es_buttons( array $f ): array {
	$q     = $f['queue'];
	$start = static fn( $label ) => array( 'note_es_start', $label );
	$stop  = array( 'note_es_stop', __( 'Stop', 'signal-and-noise-tools' ) );
	if ( ! $f['ready'] ) {
		return array();
	}
	if ( 'on' === $q['state'] && sn_note_es_sum( $f, 'queued' ) ) {
		return '' === $q['reason'] ? array( $stop ) : array( $start( __( 'Try now', 'signal-and-noise-tools' ) ), $stop );
	}
	if ( ! sn_note_es_sum( $f, 'pending' ) ) {
		return array();
	}
	$label = sn_note_es_sum( sn_note_es_failed( $f ), 'failed' ) === sn_note_es_sum( $f, 'pending' )
		/* translators: %s: "3 notes", or "3 notes and 2 pages". */
		? __( 'Try %s again', 'signal-and-noise-tools' )
		/* translators: %s: "3 notes", or "3 notes and 2 pages". */
		: __( 'Translate %s', 'signal-and-noise-tools' );
	return array( $start( sprintf( $label, sn_note_es_how_many( $f, 'pending' ) ) ) );
}

/** The published pairs, English and Spanish: pages first, then notes. */
function sn_note_es_language_pairs(): array {
	$out  = array();
	$side = static fn( $id ) => array( 'post_id' => (int) $id, 'url' => (string) get_permalink( $id ) );
	foreach ( array( 'page' => 'page', SN_NOTE_ES_TYPE => 'note' ) as $type => $word ) {
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'posts_per_page' => -1, 'no_found_rows' => true, 'orderby' => 'ID', 'order' => 'ASC' ) ) as $post ) {
			$en = (int) get_post_meta( $post->ID, SN_LANG_PAIR_META, true );
			if ( $en && 'publish' === get_post_status( $en ) ) {
				$out[] = array( 'type' => $word, 'en' => $side( $en ), 'es' => $side( $post->ID ) );
			}
		}
	}
	return array( 'count' => count( $out ), 'pairs' => $out );
}
