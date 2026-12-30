<?php
/**
 * What the suites of the Pages in Spanish share, over note-es-world.php and
 * note-es-ai.php. NOT a suite.
 */
$GLOBALS['w']['pages'] = true;
$p    = static fn( $words ) => "<!-- wp:paragraph -->\n<p>$words</p>\n<!-- /wp:paragraph -->";
$page = static function ( $path, $body = '', $more = array() ) {
	$up = '.' === dirname( $path ) ? null : get_page_by_path( dirname( $path ) );
	if ( '.' !== dirname( $path ) && ! $up ) { $up = get_post( wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => dirname( $path ), 'post_name' => dirname( $path ) ) ) ); }
	return wp_insert_post( wp_slash( $more + array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => ucfirst( basename( $path ) ), 'post_name' => basename( $path ), 'post_parent' => $up->ID ?? 0, 'post_content' => $body, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
};
$save  = static fn( $id, $row = array() ) => wp_update_post( wp_slash( array( 'ID' => $id ) + $row ) );
$state = static fn( $id ) => sn_note_es_state( $id )['state'];
$tick  = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$asked = static fn() => serialize( $GLOBALS['w']['asked'] ) . serialize( $GLOBALS['w']['checked'] ); // All that left the site.
$kept  = static fn( array $but ) => serialize( array( array_diff_key( $GLOBALS['w']['posts'], array_flip( $but ) ), $GLOBALS['w']['meta'], $GLOBALS['w']['opt'] ) ); // All that is stored, but the English Pages themselves.
