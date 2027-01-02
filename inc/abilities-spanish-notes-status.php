<?php
/**
 * Signal & Noise Tools: signal-noise/spanish-notes-status, the read half of
 * signal-noise/spanish-notes, for the notes and the Pages in Spanish, and what
 * the other read tools say about a note: both sides of an sn-posts row. The
 * figures are the card's (inc/note-es-translate-facts.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Totals, queue, money, every note and Page that has or can have a Spanish one, and the sentences with none. */
function snt_spanish_notes_status() {
	$f      = sn_note_es_facts();
	$cost   = sn_note_es_sum( $f, 'estimate' );
	$stays  = array_column( $f['moves'], 'reason', 'id' );
	$priced = $cost > 0 || ! sn_note_es_sum( $f, 'pending' );
	$count  = static fn( $c, $word, $draft ) => array( $word => $c['total'], 'published' => $c['translated'], $draft => $c['waiting'], 'out_of_date' => $c['stale'], 'failed' => count( $c['failed'] ), 'queued' => $c['queued'], 'left' => $c['pending'] );
	$posts  = array_filter( get_posts( array( 'post_type' => 'post', 'post_status' => array( 'publish', 'future' ), 'posts_per_page' => -1, 'no_found_rows' => true ) ), 'sn_note_es_translatable' );
	return array(
		'totals'  => $count( $f, 'notes', 'waiting_for_their_date' ) + array( 'pages' => $count( $f['pages'], 'pages', 'not_published' ) ),
		'queue'   => array( 'state' => $f['queue']['state'] ? $f['queue']['state'] : 'not_started', 'reason' => $f['queue']['reason'], 'resume_at' => (int) $f['queue']['resume_at'], 'in_words' => sn_note_es_status_line( $f ) ),
		'ai'      => array(
			'month_usd'         => round( $f['month'], 4 ),
			'monthly_limit_usd' => $f['limit'],
			'spanish_notes_usd' => round( $f['spend'], 4 ),
			'estimate_left_usd' => $priced ? round( $cost, 4 ) : null,
			'estimate_is'       => 'An estimate from the length of the texts left and the price of the model; null when the model has no price here. monthly_limit_usd 0 means no limit.',
			'limit_stops_it'    => sn_note_es_limit_stops_it( $f ),
		),
		'notes'   => array_values( array_map( static fn( $post ) => snt_spanish_status_row( $post, $stays ), $posts ) ),
		'pages'   => snt_spanish_pages_status( $stays ),
		'missing' => array_map( static fn( $row ) => $row + array( 'reason' => sn_text_es_store()[ md5( $row['en'] ) ]['reason'] ?? '' ), function_exists( 'sn_es_missing' ) ? sn_es_missing() : array() ),
	);
}

/**
 * One English note or Page and its Spanish one.
 *
 * @param WP_Post             $post  English note or Page.
 * @param array<int,string>   $stays Spanish id => why it did not get its new address or title.
 */
function snt_spanish_status_row( WP_Post $post, array $stays ): array {
	$es   = sn_note_es_any( $post->ID );
	$side = snt_spanish_note_side( $post->ID );
	return array(
		'id'             => (int) $post->ID,
		'title'          => (string) $post->post_title,
		'state'          => $side['state'] ?? 'none',
		'reason'         => implode( '; ', array_filter( array( (string) sn_note_es_state( $post->ID )['reason'], $stays[ $es ] ?? '' ) ) ),
		'spanish_id'     => $es,
		'spanish_url'    => $side['url'] ?? '',
		'published'      => $es && 'publish' === get_post_status( $es ),
		'corrections'    => $es ? (int) get_post_meta( $es, SN_NOTE_ES_CORRECTIONS, true ) : 0,
		'out_of_date'    => $side['out_of_date'] ?? false,
		'edited_by_hand' => sn_note_es_hand_edited( $es ),
		'to_look_at'     => sn_note_es_to_look_at( $es ),
	);
}

/**
 * The Pages, each with its kind. One that the owner wrote or that code prints
 * has no translation to wait for or to edit: it is there, or it is
 * not, with the reason the seed wrote down.
 *
 * @param array<int,string> $stays As in snt_spanish_status_row().
 */
function snt_spanish_pages_status( array $stays ): array {
	$paths   = sn_lang_pages();
	$skipped = (array) ( ( (array) get_option( SN_LANG_SEED_OPT, array() ) )['skipped'] ?? array() );
	$out     = array();
	foreach ( sn_note_es_all_pages() as $id ) {
		$kind = sn_lang_page_kind( $id );
		$row  = snt_spanish_status_row( get_post( $id ), $stays );
		if ( 'translated' !== $kind ) {
			$why = $row['spanish_id'] ? ( $stays[ $row['spanish_id'] ] ?? '' ) : (string) ( $skipped[ $paths[ get_page_uri( $id ) ]['path'] ?? '' ] ?? '' );
			$row = array_replace( $row, array( 'state' => $row['spanish_id'] ? 'done' : ( '' === $why ? 'none' : 'failed' ), 'reason' => $why, 'edited_by_hand' => false ) );
		}
		$out[] = array_slice( $row, 0, 2 ) + array( 'kind' => $kind ) + $row;
	}
	return $out;
}

/**
 * The Spanish side of an English note, or null with none made, waiting or failed.
 *
 * @param int $en_id English note.
 * @return array{post_id:int,url:string,state:string,out_of_date:bool}|null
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
				'label'                 => __( 'Notes and pages in Spanish: status', 'signal-and-noise-tools' ),
				'description'           => __( 'Where the notes and the pages in Spanish stand. totals, the pages apart under pages; queue (not_started, on or stopped, with the reason when it is on hold); ai (the month\'s AI spend, the monthly limit with 0 for none, what this feature spent, an estimate for the texts left, and whether the limit would stop the run before the end, null when that is not known); notes, one per published or scheduled English note: state (none, queued, working, done, failed), reason (why it failed or waits, and why a new address or title was not set), Spanish address, corrections (how many texts the two readings after the translation changed), out of date (its English changed; the queue brings it in line by itself, or state is failed and reason says what a person has to do), edited by hand, and to_look_at (what a check left for a person to look at, in words); pages, the same for each English page with a Spanish side, and its kind: translated by the engine, coded when code prints its words, written by the owner; missing, the stored sentences a visitor reads (roadmap lines, tag descriptions) with no Spanish yet, and why. Reads only; signal-noise/spanish-notes on the write door acts.', 'signal-and-noise-tools' ),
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
