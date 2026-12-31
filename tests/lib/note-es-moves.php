<?php
/**
 * What keeps an old address working, over note-es-world.php, for the suites
 * that rename: core's check of a changed slug, for a note, and the plugin's
 * record of a renamed Page, whose own rules are in page-rename-redirects.php.
 * Both hear `post_updated`, as on the site. NOT a suite.
 */
function wp_check_for_changed_slugs( $id, $post, $before ) {
	if ( 'publish' === $post->post_status && 'page' !== $post->post_type && $post->post_name !== $before->post_name ) { update_post_meta( $id, '_wp_old_slug', $before->post_name ); }
}
function sn_page_rename_record( $id, $post, $before ) {
	if ( 'page' === $post->post_type && 'publish' === $post->post_status && 'publish' === $before->post_status && $post->post_name !== $before->post_name ) { $GLOBALS['w']['redirects'][] = '/' . get_page_uri( $before ); }
}
add_action( 'post_updated', 'wp_check_for_changed_slugs', 12, 3 );
add_action( 'post_updated', 'sn_page_rename_record', 10, 3 );

/** Does an address lead to the note or Page that had it? */
function snt_test_leads( string $old, int $id ): bool {
	return 'page' === get_post_type( $id ) ? in_array( "/$old", $GLOBALS['w']['redirects'], true ) : basename( $old ) === get_post_meta( $id, '_wp_old_slug', true );
}

$body = '<!-- wp:paragraph --><p>Texto.</p><!-- /wp:paragraph -->';
/** A Spanish note or Page at an address, beside its English one, as the engine wrote it. $more: 'title', 'status', 'excerpt', 'meta', 'english' (the English path of a Page). */
$at = static function ( string $path, array $more = array() ) use ( $body ) {
	static $n = 0;
	$note = str_starts_with( $path, 'notas/' ) && ! isset( $more['english'] );
	$up   = static fn( $p ) => str_contains( $p, '/' ) ? get_page_by_path( dirname( $p ) )->ID : 0;
	$make = static fn( $type, $slug, $title, $parent, $row = array() ) => wp_insert_post( wp_slash( $row + array( 'post_type' => $type, 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_parent' => $parent, 'post_content' => $body ) ) );
	$from = $more['english'] ?? 'note-' . ++$n;
	$en   = $make( $note ? 'post' : 'page', basename( $from ), "English $from", $note ? 0 : $up( $from ) );
	$es   = $make( $note ? 'sn_note_es' : 'page', basename( $path ), $more['title'] ?? 'Título', $note ? 0 : $up( $path ), array( 'post_status' => $more['status'] ?? 'publish', 'post_excerpt' => $more['excerpt'] ?? '', 'meta_input' => array( '_sn_en_counterpart' => $en, '_sn_es_text_hash' => 'writing' ) + ( $more['meta'] ?? array() ) ) );
	update_post_meta( $es, '_sn_es_text_hash', sn_note_es_hash( $es ) );
	return $es;
};
$name  = static fn( $id ) => get_page_uri( $id );
$title = static fn( $id ) => get_post( $id )->post_title;
$admin = static function () { new_request(); wp_set_current_user( 1 ); sn_note_es_mend(); new_request(); }; // One admin page.
$rows  = array(); // The rows of the table, for one group.
add_filter( 'sn_note_es_renames', static function () use ( &$rows ) { return $rows; } );
$fresh = static function () use ( &$rows ) { foreach ( array( 'posts', 'meta', 'opt', 'redirects' ) as $k ) { $GLOBALS['w'][ $k ] = array(); } $rows = array(); snt_test_changed(); new_request(); wp_set_current_user( 1 ); };
$why   = static fn() => $GLOBALS['w']['opt'][ SN_LANG_SEED_OPT ]['skipped'] ?? array();
