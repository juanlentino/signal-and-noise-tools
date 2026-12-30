<?php
/**
 * Content > Notes in Spanish: how many notes have a Spanish one, how many the
 * owner has read, what failed and why, what the month cost, and the queue's
 * start and stop. The figures and the words are the classic card's
 * (inc/note-es-translate-facts.php, inc/note-es-admin-card.php).
 *
 * @package SignalNoiseTools
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The notes that failed, each with its reason and its editor.
 *
 * @param array $failed From sn_note_es_facts().
 * @return string
 */
function spanish_failed_html( array $failed ) {
	if ( array() === $failed ) {
		return '';
	}
	$rows = array();
	foreach ( $failed as $one ) {
		$rows[] = array(
			'_key'   => $one['id'],
			'note'   => array( 'html' => \snt_kit_door( $one['title'], \admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ), 'text' => $one['title'] ),
			'reason' => $one['reason'],
			'when'   => \wp_date( 'M j, H:i', $one['at'] ),
		);
	}
	$columns = array(
		array( 'key' => 'note', 'label' => __( 'Note', 'signal-and-noise-tools' ) ),
		array( 'key' => 'reason', 'label' => __( 'Reason', 'signal-and-noise-tools' ) ),
		array( 'key' => 'when', 'label' => __( 'When', 'signal-and-noise-tools' ) ),
	);
	return \snt_kit_section( __( 'Failed', 'signal-and-noise-tools' ), \snt_kit_table( $columns, $rows ) );
}

/**
 * The leaf.
 *
 * @param array<string,mixed> $ctx tab, sub, state, os.
 * @return string
 */
function paint_content_spanish( array $ctx ) {
	unset( $ctx );
	$f       = \sn_note_es_facts();
	$waits   = '' !== $f['queue']['reason'] || ! $f['ready'];
	$cost    = \sn_note_es_card_cost( $f );
	$buttons = '';
	foreach ( \sn_note_es_buttons( $f ) as $b ) {
		$buttons .= \snt_kit_action_button( $b[1], $b[0] );
	}
	$inner = \snt_kit_notice( $waits ? 'warn' : 'info', \snt_kit_esc( \sn_note_es_status_line( $f ) ) )
		. \snt_kit_kv( \sn_note_es_card_rows( $f ) )
		. ( '' !== $buttons && '' !== $cost ? '<p class="snt-hint">' . \snt_kit_esc( $cost ) . '</p>' : '' )
		. '<os-cluster gap="8">' . $buttons . \snt_kit_door( __( 'Open the list of notes in Spanish', 'signal-and-noise-tools' ), \sn_note_es_list_url() ) . '</os-cluster>';
	return \snt_kit_section( __( 'Notes in Spanish', 'signal-and-noise-tools' ), $inner, \sn_note_es_card_intro() ) . spanish_failed_html( $f['failed'] );
}

add_filter(
	'snt_os_dashboard_painters',
	static function ( array $painters ) {
		$painters['content/spanish'] = __NAMESPACE__ . '\\paint_content_spanish';
		return $painters;
	}
);
