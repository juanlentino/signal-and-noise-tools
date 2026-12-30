<?php
/**
 * Standalone test: what the webhooks say when an English Page goes to the
 * Trash. Core gives each Page there another slug, and so another path to its
 * children: a coded Page stays coded, and one event leaves for the pair.
 *
 * Run: php tests/page-es-webhooks.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
function wp_generate_password() { static $n = 0; return 'p' . ( ++$n ); }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/../inc/webhooks.php';
require __DIR__ . '/lib/page-es-site.php';
$w = &$GLOBALS['w'];
wp_set_current_user( 1 );
add_shortcode( 'sn_public_stats', '__return_empty_string' );
update_option( SN_WEBHOOKS_OPTION, array( array( 'id' => 'w', 'enabled' => true, 'url' => 'https://r.test/', 'events' => array_keys( sn_webhook_events() ) ) ) );
$sent = static function ( callable $do ) { $GLOBALS['w']['once'] = array(); new_request(); $do(); return array_values( array_map( static fn( $e ) => $e[1][1] . ' ' . $e[1][2], array_filter( $GLOBALS['w']['once'], static fn( $e ) => SN_WEBHOOK_DISPATCH_HOOK === $e[0] ) ) ); };
$kinds = static fn( ...$ids ) => array_map( static function ( $id ) { new_request(); return sn_lang_page_kind( $id ); }, $ids );

$stats = $page( 'stats', '[sn_public_stats]' );
$top   = $page( 'maturity', '[sn_public_stats]' );
$child = $page( 'maturity/roadmap', '[sn_public_stats]' );
new_request(); sn_lang_seed_pages(); new_request();
$es  = sn_note_es_any( $stats );
$es2 = sn_note_es_any( $child );
$up  = sn_note_es_any( $top );

echo "Group: a coded Page and its English one\n";
ok( $es && $es2 && $up && array( 'coded', 'coded', 'coded' ) === $kinds( $es, $es2, $up ), 'three coded pairs, one of them below another' );
$out = $sent( static fn() => wp_trash_post( $stats ) );
ok( 'stats__trashed' === get_post( $stats )->post_name && 'trash' === get_post_status( $es ) && 'estadisticas__trashed' === get_post( $es )->post_name, 'both are in the Trash, each with the slug core gives it there' );
ok( array( "post.deleted $stats" ) === $out, 'the webhooks announce the English one only: ' . implode( ', ', $out ) );
ok( array( 'coded', 'coded' ) === $kinds( $stats, $es ), 'the pair is still coded, from both sides' );
$out = $sent( static function () use ( $stats, $save ) { wp_untrash_post( $stats ); $save( $stats, array( 'post_status' => 'publish', 'post_name' => 'stats' ) ); } );
ok( array( "post.published $stats" ) === $out && 'publish' === get_post_status( $es ), 'and so it is when both are back: ' . implode( ', ', $out ) );

echo "\nGroup: below one that is in the Trash\n";
$out = $sent( static fn() => wp_trash_post( $top ) );
ok( array( "post.deleted $top" ) === $out && 'maturity__trashed/roadmap' === get_page_uri( $child ), 'the parent goes: ' . implode( ', ', $out ) );
ok( array( 'coded', 'coded' ) === $kinds( $child, $es2 ), 'the pair below it is still coded, from both sides' );
$out = $sent( static fn() => wp_trash_post( $child ) );
ok( 'trash' === get_post_status( $es2 ), 'when the English one goes too, it takes its Spanish one' );
ok( array( "post.deleted $child" ) === $out, 'and is announced once: ' . implode( ', ', $out ) );

echo "\nGroup: a Page the owner wrote in Spanish\n";
$music  = $page( 'music', 'x' );
$musica = $page( 'musica', 'y', array( 'meta_input' => array( '_sn_en_counterpart' => $music ) ) );
ok( array( "post.deleted $music" ) === $sent( static fn() => wp_trash_post( $music ) ) && 'publish' === get_post_status( $musica ), 'its English one leaves alone' );
ok( array( "post.deleted $musica" ) === $sent( static fn() => wp_trash_post( $musica ) ), 'and it is announced for itself' );
done();
