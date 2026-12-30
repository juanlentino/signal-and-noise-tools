<?php
/**
 * Signal & Noise Tools: the notes in Spanish on core's own list: three
 * columns, two row actions and the same three things in the bulk menu. The
 * rules are in inc/note-es-translate-actions.php.
 *
 * A row action changes something, so it is a button of a POST form (printed in
 * the footer, since the list is a form of its own). The bulk menu is core's,
 * with core's nonce.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/note-es-admin-panel.php';
require_once __DIR__ . '/note-es-admin-pages.php';

const SN_NOTE_ES_LISTS = array( 'edit-sn_note_es', 'edit-page' ); // The screens with buttons in their rows.

add_filter( 'manage_sn_note_es_posts_columns', static function ( $columns ) {
	$ours = array( 'sn_original' => __( 'Original', 'signal-and-noise-tools' ), 'sn_state' => __( 'State', 'signal-and-noise-tools' ), 'sn_read' => __( 'Read', 'signal-and-noise-tools' ) );
	$date = array_intersect_key( $columns, array( 'date' => 1 ) );
	return array_diff_key( $columns, $date ) + $ours + $date;
} );

add_action( 'manage_sn_note_es_posts_custom_column', static function ( $column, $id ) {
	if ( 'sn_original' === $column ) {
		echo sn_note_es_original_link( (int) $id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped there.
	} elseif ( 'sn_state' === $column ) {
		echo esc_html( sn_note_es_state_words( (int) $id ) );
	} elseif ( 'sn_read' === $column ) {
		echo esc_html( sn_note_es_is_read( (int) $id ) ? __( 'Yes', 'signal-and-noise-tools' ) : __( 'No', 'signal-and-noise-tools' ) );
	}
}, 10, 2 );

/** A link to the English note's editor. */
function sn_note_es_original_link( int $es_id ): string {
	$en = sn_note_es_original( $es_id );
	return $en ? '<a href="' . esc_url( (string) get_edit_post_link( $en ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $en ) ) ) . '</a>' : esc_html__( 'None', 'signal-and-noise-tools' );
}

/**
 * Where a Spanish note or Page stands, in words.
 *
 * @param int $es_id It, or 0 while there is none.
 * @param int $en_id Its English one, to ask before it is made.
 */
function sn_note_es_state_words( int $es_id, int $en_id = 0 ): string {
	$s = sn_note_es_state( $en_id ? $en_id : sn_lang_en_counterpart( $es_id ) );
	if ( $es_id && '1' === (string) get_post_meta( $es_id, SN_NOTE_ES_STALE, true ) ) {
		return __( 'Out of date: the English changed, and this one was edited by hand', 'signal-and-noise-tools' );
	}
	if ( 'failed' === $s['state'] ) {
		/* translators: %s: the reason. */
		return sprintf( __( 'Failed: %s', 'signal-and-noise-tools' ), $s['reason'] );
	}
	if ( 'queued' === $s['state'] ) {
		/* translators: %s: the reason. */
		return '' === $s['reason'] ? __( 'In the queue', 'signal-and-noise-tools' ) : sprintf( __( 'In the queue. It waits: %s', 'signal-and-noise-tools' ), $s['reason'] );
	}
	if ( 'working' === $s['state'] ) {
		return __( 'Being translated', 'signal-and-noise-tools' );
	}
	if ( ! $es_id ) {
		return __( 'Not made yet', 'signal-and-noise-tools' );
	}
	return sn_note_es_hand_edited( $es_id ) ? __( 'Edited by hand', 'signal-and-noise-tools' ) : __( 'Up to date', 'signal-and-noise-tools' );
}

/** May this person do this to this Spanish note? A new translation spends money. */
function sn_note_es_may( string $do, int $es_id ): bool {
	return current_user_can( 'edit_post', $es_id ) && ( 'again' !== $do || current_user_can( 'manage_options' ) );
}

/** The buttons of a row, in the list of notes in Spanish and in the list of Pages. */
function sn_note_es_row_actions( $actions, $post ) {
	if ( ! sn_note_es_is_ours( (int) $post->ID ) ) {
		return $actions;
	}
	$read   = sn_note_es_is_read( $post->ID );
	$labels = array( 'again' => __( 'Translate again', 'signal-and-noise-tools' ) );
	if ( 'trash' !== $post->post_status ) {
		$labels += $read ? array( 'unread' => __( 'Mark as unread', 'signal-and-noise-tools' ) ) : array( 'read' => __( 'Mark as read', 'signal-and-noise-tools' ) );
	}
	foreach ( $labels as $do => $label ) {
		if ( sn_note_es_may( $do, $post->ID ) ) {
			$actions[ 'again' === $do ? 'sn_again' : 'sn_read' ] = '<button type="submit" class="button-link" form="sn-note-es-row" name="sn_note_es" value="' . esc_attr( $do . ':' . $post->ID ) . '" aria-label="' . esc_attr( $label . ': ' . wp_strip_all_tags( $post->post_title ) ) . '">' . esc_html( $label ) . '</button>';
		}
	}
	return $actions;
}
add_filter( 'post_row_actions', 'sn_note_es_row_actions', 10, 2 );

add_action( 'admin_footer-edit.php', static function () {
	if ( ! in_array( get_current_screen()->id, SN_NOTE_ES_LISTS, true ) ) {
		return;
	}
	echo '<form id="sn-note-es-row" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sn_note_es_row" />';
	wp_nonce_field( 'sn_note_es_row' );
	echo '</form>';
} );

add_action( 'admin_post_sn_note_es_row', static function () {
	check_admin_referer( 'sn_note_es_row' );
	$asked = isset( $_POST['sn_note_es'] ) && is_string( $_POST['sn_note_es'] ) ? sanitize_text_field( wp_unslash( $_POST['sn_note_es'] ) ) : '';
	if ( ! preg_match( '/^(again|read|unread):(\d+)$/', $asked, $m ) || ! sn_note_es_is_ours( (int) $m[2] ) || ! sn_lang_en_counterpart( (int) $m[2] ) ) {
		wp_die( esc_html__( 'This does not name a translated note or page.', 'signal-and-noise-tools' ), 400 );
	}
	if ( ! sn_note_es_may( $m[1], (int) $m[2] ) ) {
		wp_die( esc_html__( 'You do not have permission to do that.', 'signal-and-noise-tools' ), 403 );
	}
	$back = wp_get_referer();
	wp_safe_redirect( sn_note_es_result_url( $back ? $back : admin_url( 'edit.php?post_type=' . get_post_type( (int) $m[2] ) ), array( sn_note_es_act( $m[1], sn_lang_en_counterpart( (int) $m[2] ) )['code'] ) ) );
	exit;
} );

add_filter( 'bulk_actions-edit-sn_note_es', static function ( $actions ) {
	return $actions + array( 'sn_note_es_again' => __( 'Translate again', 'signal-and-noise-tools' ), 'sn_note_es_read' => __( 'Mark as read', 'signal-and-noise-tools' ), 'sn_note_es_unread' => __( 'Mark as unread', 'signal-and-noise-tools' ) );
} );

add_filter( 'handle_bulk_actions-edit-sn_note_es', static function ( $url, $action, $ids ) {
	if ( ! preg_match( '/^sn_note_es_(again|read|unread)$/', (string) $action, $m ) ) {
		return $url;
	}
	$codes = array();
	foreach ( array_map( 'intval', (array) $ids ) as $id ) {
		$codes[] = sn_note_es_may( $m[1], $id ) ? sn_note_es_act( $m[1], sn_note_es_original( $id ) )['code'] : 'none';
	}
	return sn_note_es_result_url( $url, $codes );
}, 10, 3 );

/** The list's address with the outcome: code:how many, for each. */
function sn_note_es_result_url( string $url, array $codes ): string {
	$parts = array();
	foreach ( array_count_values( $codes ) as $code => $n ) {
		$parts[] = $code . ':' . $n;
	}
	return add_query_arg( 'sn_note_es_result', implode( ',', $parts ), remove_query_arg( 'sn_note_es_result', $url ) );
}

add_action( 'admin_notices', static function () {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Codes from a redirect; only known ones become words, nothing is written.
	$result = isset( $_GET['sn_note_es_result'] ) && is_string( $_GET['sn_note_es_result'] ) ? sanitize_text_field( wp_unslash( $_GET['sn_note_es_result'] ) ) : '';
	if ( '' === $result || ! in_array( get_current_screen()->id, SN_NOTE_ES_LISTS, true ) ) {
		return;
	}
	preg_match_all( '/(?<=^|,)([a-z_]+):(\d+)(?=,|$)/', $result, $m, PREG_SET_ORDER );
	$lines = array();
	$tone  = 'success';
	foreach ( $m as $one ) {
		if ( '' !== sn_note_es_act_words( $one[1] ) ) {
			$lines[] = esc_html( sn_note_es_act_words( $one[1] ) . ' (' . number_format_i18n( (int) $one[2] ) . ')' );
			$tone    = in_array( $one[1], array( 'queued', 'read', 'unread' ), true ) ? $tone : 'warning';
		}
	}
	if ( $lines ) {
		wp_admin_notice( implode( '<br>', $lines ), array( 'type' => $tone, 'dismissible' => true ) );
	}
} );
