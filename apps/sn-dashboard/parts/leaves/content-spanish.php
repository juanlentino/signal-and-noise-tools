<?php
/**
 * Content > Notes in Spanish: how many notes have a Spanish one, the Pages one
 * by one, what failed and why, what the month cost, and the queue's start and
 * stop. The figures and the words are the classic card's
 * (inc/note-es-translate-facts.php, inc/note-es-admin-card.php).
 *
 * @package SignalNoiseTools
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * What failed, each with its reason and its editor; one that did not get its new
 * address or title too, with no time.
 *
 * @param array $failed From sn_note_es_facts().
 * @return string
 */
function spanish_failed_html( array $failed ) {
	if ( array() === $failed ) {
		return '';
	}
	$rows = array();
	foreach ( $failed as $i => $one ) {
		$rows[] = array(
			'_key'   => $one['id'] ? $one['id'] : 'text-' . $i,
			'note'   => $one['id'] ? array( 'html' => \snt_kit_door( $one['title'], \admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ), 'text' => $one['title'] ) : $one['title'], // A sentence has no editor of its own.
			'reason' => $one['reason'],
			'when'   => $one['at'] ? \wp_date( 'M j, H:i', $one['at'] ) : '',
		);
	}
	$columns = array(
		array( 'key' => 'note', 'label' => __( 'Text', 'signal-and-noise-tools' ) ),
		array( 'key' => 'reason', 'label' => __( 'Reason', 'signal-and-noise-tools' ) ),
		array( 'key' => 'when', 'label' => __( 'When', 'signal-and-noise-tools' ) ),
	);
	return \snt_kit_section( __( 'Failed', 'signal-and-noise-tools' ), \snt_kit_table( $columns, $rows ) );
}

/**
 * Those with a text to look at, each as the way to its Spanish editor.
 *
 * @param array $look From sn_note_es_card_look().
 * @return string
 */
function spanish_look_html( array $look ) {
	$items = array_map( static fn( $one ) => '<li>' . \snt_kit_door( $one['title'], \admin_url( 'post.php?post=' . $one['id'] . '&action=edit' ) ) . '</li>', $look );
	return array() === $items ? '' : \snt_kit_section( __( 'With a text to look at', 'signal-and-noise-tools' ), '<ul class="snt-plain">' . implode( '', $items ) . '</ul>' );
}

/**
 * The Pages, each with its address and where it stands.
 *
 * @param array $rows From sn_note_es_facts().
 * @return string
 */
function spanish_pages_html( array $rows ) {
	if ( array() === $rows ) {
		return '';
	}
	$cells = array();
	foreach ( $rows as $row ) {
		$path    = (string) \wp_parse_url( $row['url'], PHP_URL_PATH );
		$cells[] = array(
			'_key'    => $row['id'],
			'page'    => $row['title'],
			'spanish' => '' === $row['url'] ? __( 'None', 'signal-and-noise-tools' ) : array( 'html' => \snt_kit_door( $path, $row['url'] ), 'text' => $path ),
			'state'   => $row['state'],
		);
	}
	$columns = array(
		array( 'key' => 'page', 'label' => __( 'Page', 'signal-and-noise-tools' ) ),
		array( 'key' => 'spanish', 'label' => __( 'Spanish page', 'signal-and-noise-tools' ) ),
		array( 'key' => 'state', 'label' => __( 'State', 'signal-and-noise-tools' ) ),
	);
	$door = '<os-cluster gap="8">' . \snt_kit_door( __( 'Open the list of translated pages', 'signal-and-noise-tools' ), \sn_note_es_pages_url() ) . '</os-cluster>';
	return \snt_kit_section( __( 'Pages in Spanish', 'signal-and-noise-tools' ), \snt_kit_table( $columns, $cells ) . $door, \sn_note_es_card_pages_intro() );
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
	return \snt_kit_section( __( 'Notes in Spanish', 'signal-and-noise-tools' ), $inner, \sn_note_es_card_intro() )
		. spanish_pages_html( $f['pages']['rows'] ?? array() )
		. spanish_look_html( \sn_note_es_card_look( $f ) )
		. spanish_failed_html( array_merge( $f['failed'], $f['pages']['failed'] ?? array(), $f['texts']['failed'] ?? array(), $f['moves'] ?? array() ) );
}

add_filter(
	'snt_os_dashboard_painters',
	static function ( array $painters ) {
		$painters['content/spanish'] = __NAMESPACE__ . '\\paint_content_spanish';
		return $painters;
	}
);
