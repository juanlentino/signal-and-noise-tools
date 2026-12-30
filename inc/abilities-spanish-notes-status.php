<?php
/**
 * Signal & Noise Tools: signal-noise/spanish-notes-status, the read half of
 * signal-noise/spanish-notes, and what the other read tools say about the
 * notes in Spanish: both sides of an sn-posts row. The figures are the card's
 * (inc/note-es-translate-facts.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Totals, queue, money, and every note that has or can have a Spanish one. */
function snt_spanish_notes_status() {
	$f      = sn_note_es_facts();
	$priced = $f['estimate'] > 0 || ! $f['pending'];
	$notes  = array();
	foreach ( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) ) as $post ) {
		if ( ! sn_note_es_translatable( $post ) ) {
			continue;
		}
		$es      = sn_note_es_any( $post->ID );
		$side    = snt_spanish_note_side( $post->ID );
		$notes[] = array(
			'id'             => (int) $post->ID,
			'title'          => (string) $post->post_title,
			'state'          => $side['state'] ?? 'none',
			'reason'         => (string) sn_note_es_state( $post->ID )['reason'],
			'spanish_id'     => $es,
			'spanish_url'    => $side['url'] ?? '',
			'published'      => $es && 'publish' === get_post_status( $es ),
			'corrections'    => $es ? (int) get_post_meta( $es, SN_NOTE_ES_CORRECTIONS, true ) : 0,
			'read'           => $side['read'] ?? false,
			'out_of_date'    => $side['out_of_date'] ?? false,
			'edited_by_hand' => sn_note_es_hand_edited( $es ),
		);
	}
	return array(
		'totals' => array( 'notes' => $f['total'], 'published' => $f['translated'], 'waiting_for_their_date' => $f['waiting'], 'read' => $f['read'], 'out_of_date' => $f['stale'], 'failed' => count( $f['failed'] ), 'queued' => $f['queued'], 'left' => $f['pending'] ),
		'queue'  => array( 'state' => $f['queue']['state'] ? $f['queue']['state'] : 'not_started', 'reason' => $f['queue']['reason'], 'resume_at' => (int) $f['queue']['resume_at'], 'in_words' => sn_note_es_status_line( $f ) ),
		'ai'     => array(
			'month_usd'         => round( $f['month'], 4 ),
			'monthly_limit_usd' => $f['limit'],
			'spanish_notes_usd' => round( $f['spend'], 4 ),
			'estimate_left_usd' => $priced ? round( $f['estimate'], 4 ) : null,
			'estimate_is'       => 'An estimate from the length of the texts left and the price of the model; null when the model has no price here. monthly_limit_usd 0 means no limit.',
			'limit_stops_it'    => sn_note_es_limit_stops_it( $f ),
		),
		'notes'  => $notes,
	);
}

/**
 * The Spanish side of an English note, or null with none made, waiting or failed.
 *
 * @param int $en_id English note.
 * @return array{post_id:int,url:string,state:string,read:bool,out_of_date:bool}|null
 */
function snt_spanish_note_side( int $en_id ): ?array {
	$es    = sn_note_es_any( $en_id );
	$state = sn_note_es_state( $en_id )['state'];
	if ( ! $es && '' === $state ) {
		return null;
	}
	return array(
		'post_id'     => $es,
		'url'         => $es ? (string) get_permalink( $es ) : '',
		'state'       => '' === $state ? 'none' : $state,
		'read'        => $es && sn_note_es_is_read( $es ),
		'out_of_date' => $es && '1' === (string) get_post_meta( $es, SN_NOTE_ES_STALE, true ),
	);
}

/**
 * Both sides for an sn-posts row; null where it does not apply.
 *
 * @param int    $post_id Post.
 * @param string $type    Its type.
 * @return array{spanish:?array,original:?array}
 */
function snt_spanish_row_fields( int $post_id, string $type ): array {
	$en = sn_note_es_original( $post_id );
	return array(
		'spanish'  => 'post' === $type ? snt_spanish_note_side( $post_id ) : null,
		'original' => $en ? array( 'post_id' => $en, 'url' => (string) get_permalink( $en ) ) : null,
	);
}

add_action(
	'wp_abilities_api_init',
	static function () {
		wp_register_ability(
			'signal-noise/spanish-notes-status',
			array(
				'label'                 => __( 'Notes in Spanish: status', 'signal-and-noise-tools' ),
				'description'           => __( 'Where the notes in Spanish stand. totals; queue (not_started, on or stopped, with the reason when it is on hold); ai (the month\'s AI spend, the monthly limit with 0 for none, what this feature spent, an estimate for the notes left, and whether the limit would stop the run before the end, null when that is not known); notes, one per published or scheduled English note: state (none, queued, working, done, failed), reason, Spanish address, corrections (how many texts the two readings after the translation changed), read by the owner, out of date, edited by hand. Reads only; signal-noise/spanish-notes on the write door acts.', 'signal-and-noise-tools' ),
				'category'              => 'content',
				'permission_callback'   => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'      => 'snt_spanish_notes_status',
				'input_schema'          => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
				'output_schema'         => array( 'type' => 'object' ),
				'meta'                  => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
				),
			)
		);
	}
);
