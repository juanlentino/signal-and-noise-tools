<?php
/**
 * Signal & Noise Tools: signal-noise/spanish-notes, the notes and the Pages in
 * Spanish from an agent on this computer: start and stop the queue, translate again, mark
 * as read or unread. The buttons of the admin call the same functions. A dry
 * run unless dry_run is false. Its read half is a separate ability
 * (inc/abilities-spanish-notes-status.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Execute.
 *
 * @param array|null $input {do: string, ids?: int[], dry_run?: bool}.
 * @return array|WP_Error
 */
function snt_spanish_notes( $input = null ) {
	$input = is_array( $input ) ? $input : array();
	$do    = (string) ( $input['do'] ?? '' );
	$dry   = false !== ( $input['dry_run'] ?? true );
	$ids   = array_values( array_unique( array_map( 'intval', (array) ( $input['ids'] ?? array() ) ) ) );
	if ( in_array( $do, array( 'start', 'stop' ), true ) ) {
		return array( 'dry_run' => $dry ) + snt_spanish_notes_queue( $do, $dry );
	}
	if ( ! in_array( $do, array( 'again', 'read', 'unread' ), true ) || ! $ids ) {
		return new WP_Error( 'snt_spanish_notes_input', 'do is one of start, stop, again, read, unread; the last three need ids, a list of English note or page ids', array( 'status' => 422 ) );
	}
	$out = array();
	foreach ( $ids as $id ) {
		$r     = sn_note_es_act( $do, $id, $dry );
		$words = sn_note_es_act_words( $r['code'] );
		$out[] = array( 'id' => $id, 'done' => $r['done'] && ! $dry ) + ( $dry ? array( 'would' => $r['done'] ) : array() ) + array( 'what' => $dry && $r['done'] ? 'Dry run, nothing changed. It would say: ' . $words : $words );
	}
	return array( 'dry_run' => $dry, 'do' => $do, 'notes' => $out );
}

/** Start or stop the queue, or what would happen. */
function snt_spanish_notes_queue( $do, $dry ) {
	$f = sn_note_es_facts();
	if ( $dry ) {
		$what = 'start' === $do
			? trim( sprintf( 'It would queue %s. ', sn_note_es_how_many( $f, 'pending' ) ) . sn_note_es_card_cost( $f ) )
			: sprintf( 1.0 === sn_note_es_sum( $f, 'queued' ) ? 'It would stop the queue; %s would keep its place.' : 'It would stop the queue; %s would keep their place.', sn_note_es_how_many( $f, 'queued' ) );
		return array( 'done' => false, 'what' => 'Dry run, nothing changed. ' . $what );
	}
	if ( 'stop' === $do ) {
		$was = $f['queue']['state'];
		if ( 'on' === $was ) {
			sn_note_es_stop();
		}
		return array( 'done' => 'on' === $was, 'what' => 'on' === $was ? 'Stopped. What waits keeps its place.' : 'It was not running.' );
	}
	$r     = sn_note_es_start();
	$words = array(
		'started' => sprintf( 'Started: %s in the queue.', sn_note_es_how_many( sn_note_es_facts(), 'queued' ) ),
		'running' => 'It was already running.',
		'nothing' => 'Nothing to translate now. New notes and changed texts will be taken by themselves.',
		'theme'   => 'The installed theme cannot show the notes in Spanish yet.',
		'off'     => 'Content Translation is off in the AI plugin.',
	);
	return array( 'done' => 'started' === $r, 'what' => $words[ $r ] );
}

add_action(
	'wp_abilities_api_init',
	static function () {
		wp_register_ability(
			'signal-noise/spanish-notes',
			array(
				'label'                 => __( 'Notes and pages in Spanish', 'signal-and-noise-tools' ),
				'description'           => __( 'Acts on the notes and the pages in Spanish; signal-noise/spanish-notes-status reads them. do: start queues every note and every translated page without a Spanish one and runs the queue (it spends on the AI provider); stop halts it. again, read and unread take ids, a list of ENGLISH note or page ids. again on a page whose words code prints makes its Spanish page when it could not be made before. It is a dry run unless dry_run is false (a dry start says the estimated cost, and whether the monthly limit would stop the run before the end), and each id answers what was done or why not. A Spanish version edited by hand, or a page the owner wrote in Spanish, is never translated over.', 'signal-and-noise-tools' ),
				'category'              => 'content',
				'permission_callback'   => 'snt_ability_perm_manage_options',
				'required_capabilities' => array( 'manage_options' ),
				'execute_callback'      => 'snt_spanish_notes',
				'input_schema'          => array(
					'type'                 => 'object',
					'properties'           => array(
						'do'      => array( 'type' => 'string', 'enum' => array( 'start', 'stop', 'again', 'read', 'unread' ) ),
						'ids'     => array( 'type' => 'array', 'items' => array( 'type' => 'integer', 'minimum' => 1 ), 'maxItems' => 200 ),
						'dry_run' => array( 'type' => 'boolean', 'default' => true ),
					),
					'required'             => array( 'do' ),
					'additionalProperties' => false,
				),
				'output_schema'         => array( 'type' => 'object' ),
				'meta'                  => array(
					'show_in_rest' => true,
					'mcp'          => array( 'public' => true, 'type' => 'tool' ),
					'annotations'  => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
				),
			)
		);
	}
);
