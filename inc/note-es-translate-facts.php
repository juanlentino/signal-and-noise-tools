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

/** @return array<string,mixed> The figures, each counted now. */
function sn_note_es_facts(): array {
	$out = array( 'total' => 0, 'translated' => 0, 'waiting' => 0, 'read' => 0, 'stale' => 0, 'failed' => array(), 'queued' => 0, 'queue' => sn_note_es_queue(), 'ready' => sn_note_es_ready() );
	$notes = array_filter( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) ), 'sn_note_es_translatable' );
	_prime_post_caches( array_filter( array_map( static fn( $p ) => sn_note_es_any( $p->ID ), $notes ) ), false, false ); // Their Spanish ones in one read; the map has their rows.
	foreach ( $notes as $post ) {
		++$out['total'];
		$es    = sn_note_es_any( $post->ID );
		$state = sn_note_es_state( $post->ID );
		if ( $es ) {
			++$out[ 'publish' === get_post_status( $es ) ? 'translated' : 'waiting' ];
			$out['read']  += (int) sn_note_es_is_read( $es );
			$out['stale'] += (int) ( '1' === (string) get_post_meta( $es, SN_NOTE_ES_STALE, true ) );
		}
		$out['queued'] += (int) in_array( $state['state'], array( 'queued', 'working' ), true );
		if ( 'failed' === $state['state'] ) {
			$out['failed'][] = array( 'id' => (int) $post->ID, 'title' => (string) $post->post_title, 'reason' => (string) $state['reason'], 'at' => (int) $state['at'] );
		}
	}
	$pending         = sn_note_es_pending();
	$spend           = snt_ai_spend_this_month_by_feature();
	$out['pending']  = count( $pending );
	$out['estimate'] = sn_note_es_estimate( $pending );
	$out['month']    = snt_ai_spend_this_month();
	$out['limit']    = (float) sn_setting( 'theme.ai_monthly_budget', 0 );
	$out['spend']    = (float) ( $spend['note_es_translate'] ?? 0 ) + (float) ( $spend['note_es_check'] ?? 0 );
	return $out;
}

/**
 * What these notes would cost, roughly: the three requests, from the length of the
 * English text and the price of the model in use. 0 when it has no price here.
 *
 * ponytail: 3.5 characters a token, half as much again for the Spanish, 3500
 * tokens of instructions and 4000 of thinking are round figures; the month's
 * spend beside it is the measured one.
 *
 * @param int[] $ids English notes.
 * @return float US dollars.
 */
function sn_note_es_estimate( array $ids ): float {
	$cost  = 0.0;
	$model = sn_note_es_models()[0];
	foreach ( $ids as $id ) {
		$text  = strlen( wp_strip_all_tags( (string) get_post( $id )->post_content ) ) / 3.5;
		$cost += snt_ai_estimate_cost( $model, (int) ( 3500 + 5 * $text ), (int) ( 4000 + 2 * $text ) );
	}
	return $cost;
}

/** Would the monthly AI limit stop the run before the end? Null when that is not known. */
function sn_note_es_limit_stops_it( array $f ): ?bool {
	if ( $f['limit'] <= 0 || ! $f['pending'] ) {
		return false;
	}
	if ( $f['month'] >= $f['limit'] ) {
		return true;
	}
	return $f['estimate'] > 0 ? $f['month'] + $f['estimate'] > $f['limit'] : null;
}

/** Where the queue stands, in one sentence or two. */
function sn_note_es_status_line( array $f ): string {
	$q = $f['queue'];
	/* translators: %s: how many notes. */
	$wait = sprintf( _n( '%s note is waiting', '%s notes are waiting', $f['queued'], 'signal-and-noise-tools' ), number_format_i18n( $f['queued'] ) );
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
	if ( '' !== $q['reason'] && $f['queued'] ) {
		/* translators: 1: the reason, 2: "3 notes are waiting", 3: a time. */
		return sprintf( __( 'On hold: %1$s %2$s; it tries again by itself at %3$s.', 'signal-and-noise-tools' ), rtrim( $q['reason'], '.' ) . '.', $wait, wp_date( 'H:i', $q['resume_at'] ) );
	}
	if ( $f['queued'] ) {
		/* translators: %s: "3 notes are waiting". */
		return sprintf( __( 'Running. %s, about one every five minutes.', 'signal-and-noise-tools' ), $wait );
	}
	$failed = count( $f['failed'] );
	$stands = __( 'Up to date.', 'signal-and-noise-tools' );
	if ( $failed ) {
		/* translators: %s: how many notes. */
		$stands = sprintf( _n( '%s note could not be translated.', '%s notes could not be translated.', $failed, 'signal-and-noise-tools' ), number_format_i18n( $failed ) );
	} elseif ( $f['pending'] ) {
		/* translators: %s: how many notes. */
		$stands = sprintf( _n( '%s note has no Spanish version.', '%s notes have no Spanish version.', $f['pending'], 'signal-and-noise-tools' ), number_format_i18n( $f['pending'] ) );
	}
	return $stands . ' ' . __( 'A new note, or one that changes, is taken by itself.', 'signal-and-noise-tools' );
}

/** The buttons that make sense now: { action, label }. */
function sn_note_es_buttons( array $f ): array {
	$q     = $f['queue'];
	$start = static fn( $label ) => array( 'note_es_start', $label );
	$stop  = array( 'note_es_stop', __( 'Stop', 'signal-and-noise-tools' ) );
	if ( ! $f['ready'] ) {
		return array();
	}
	if ( 'on' === $q['state'] && $f['queued'] ) {
		return '' === $q['reason'] ? array( $stop ) : array( $start( __( 'Try now', 'signal-and-noise-tools' ) ), $stop );
	}
	if ( ! $f['pending'] ) {
		return array();
	}
	$label = count( $f['failed'] ) === $f['pending']
		/* translators: %s: how many notes. */
		? _n( 'Try %s note again', 'Try %s notes again', $f['pending'], 'signal-and-noise-tools' )
		/* translators: %s: how many notes. */
		: _n( 'Translate %s note', 'Translate %s notes', $f['pending'], 'signal-and-noise-tools' );
	return array( $start( sprintf( $label, number_format_i18n( $f['pending'] ) ) ) );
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
