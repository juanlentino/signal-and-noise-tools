<?php
/**
 * Standalone test: code on a Spanish page. The text of a Code block is the
 * original's, so it is stored as it is and says lang="en" when it is printed,
 * on a Spanish note and on a Page the engine translated. In a Custom HTML block
 * the mark is stored. Code inside a sentence goes with its sentence.
 *
 * Run: php tests/page-es-code.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/page-es-site.php';
function get_the_ID() { return $GLOBALS['shown']; }
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
/** A post's blocks as core prints them: each through the filter of its name. */
$print = static function ( $id ) {
	$GLOBALS['shown'] = $id;
	return implode( '', array_map( static fn( $b ) => null === $b['blockName'] ? $b['innerHTML'] : apply_filters( "render_block_{$b['blockName']}", $b['innerHTML'], $b, null ), parse_blocks( get_post( $id )->post_content ) ) );
};
$code = static fn( $pre ) => "<!-- wp:code -->\n$pre\n<!-- /wp:code -->";
$body = $p( 'Run it.' ) . "\n\n" . $code( '<pre class="wp-block-code"><code>keep this sample</code></pre>' );
$en   = $page( 'accessibility', $body );
$note = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'A note', 'post_name' => 'a-note', 'post_content' => $body, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
sn_note_es_start(); $tick(); $tick();

echo "Group: a Code block\n";
foreach ( array( 'a page' => sn_note_es_any( $en ), 'a note' => sn_note_es_any( $note ) ) as $what => $es ) {
	ok( $es && str_contains( get_post( $es )->post_content, $code( '<pre class="wp-block-code"><code>keep this sample</code></pre>' ) ), "$what: stored as the editor writes it, with its text" );
	ok( str_contains( $print( $es ), '<pre lang="en" class="wp-block-code"><code>keep this sample</code></pre>' ), "$what: printed with lang=\"en\"" );
	ok( str_contains( $print( $es ), '<p>Runo ito.</p>' ), "$what: and nothing else changes" );
}
ok( ! str_contains( $print( $en ), 'lang=' ) && ! str_contains( $print( $note ), 'lang=' ), 'an English one says nothing: its page is in English' );
$music = $page( 'music', $p( 'Songs.' ) );
$own   = $page( 'musica', $code( '<pre class="wp-block-code"><code>mi ejemplo</code></pre>' ), array( 'meta_input' => array( '_sn_en_counterpart' => $music ) ) );
ok( ! str_contains( $print( $own ), 'lang=' ), 'nor one on a page the owner wrote' );
$save( sn_note_es_any( $en ), array( 'post_content' => $code( '<pre class="wp-block-code" lang="de"><code>Beispiel</code></pre>' ) ) );
ok( str_contains( $print( sn_note_es_any( $en ) ), 'lang="de"' ), 'a language that is there stays' );
$html = $page( 'call', "<!-- wp:html -->\n<p>Run <kbd>Enter key</kbd>.</p>\n<!-- /wp:html -->\n\n" . $p( 'Type <code>sample</code> here.' ) );
sn_note_es_queue_note( $html ); $tick();
$es = get_post( sn_note_es_any( $html ) )->post_content;
ok( str_contains( $es, '<p>Runo <kbd lang="en">Enter key</kbd>.</p>' ), 'in a Custom HTML block: its text and its mark are stored' );
ok( str_contains( serialize( $w['asked'] ), 'Type <code>sample</code> here.' ) && ! str_contains( $es, '<code lang' ), 'in a sentence: sent with it, and with no mark' );
ok( '' === apply_filters( 'render_block_core/code', '', array(), null ), 'a hidden one prints nothing' );
done();
