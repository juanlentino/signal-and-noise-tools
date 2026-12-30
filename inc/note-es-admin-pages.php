<?php
/**
 * Signal & Noise Tools: the Pages the engine translated, on core's own list of
 * Pages: the row buttons of the notes in Spanish (inc/note-es-admin.php), a
 * word beside the title of one nobody has read yet, and an address that shows
 * only these.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Core's list of Pages, with only the translated ones. */
function sn_note_es_pages_url(): string {
	return admin_url( 'edit.php?post_type=page&sn_es_made=1' );
}

add_filter( 'page_row_actions', 'sn_note_es_row_actions', 10, 2 );

add_filter( 'display_post_states', static function ( $states, $post ) {
	return 'page' === $post->post_type && sn_note_es_is_unread( (int) $post->ID ) ? $states + array( 'sn_es_unread' => __( 'Translation not read yet', 'signal-and-noise-tools' ) ) : $states;
}, 10, 2 );

add_filter( 'request', static function ( $vars ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which rows core's list shows; nothing is written.
	if ( 'edit.php' !== ( $GLOBALS['pagenow'] ?? '' ) || empty( $_GET['sn_es_made'] ) || 'page' !== ( $vars['post_type'] ?? '' ) ) {
		return $vars;
	}
	return $vars + array( 'meta_key' => SN_NOTE_ES_TEXT_HASH ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one admin list, some tens of Pages.
} );

/**
 * One row of the card for each Page the engine translates.
 *
 * @param WP_Post[] $pages English Pages.
 * @return array<int,array{id:int,title:string,url:string,state:string,read:bool}>
 */
function sn_note_es_page_rows( array $pages ): array {
	$rows = array();
	foreach ( $pages as $post ) {
		$es     = sn_note_es_any( $post->ID );
		$rows[] = array(
			'id'    => (int) $post->ID,
			'title' => (string) $post->post_title,
			'url'   => 'publish' === get_post_status( $es ) ? (string) get_permalink( $es ) : '',
			'state' => sn_note_es_state_words( $es, (int) $post->ID ),
			'read'  => $es && sn_note_es_is_read( $es ),
		);
	}
	return $rows;
}
