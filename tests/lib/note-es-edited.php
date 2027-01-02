<?php
/**
 * A Spanish note that a person edited, and its English one, for the suites of
 * what follows when the English changes. NOT a suite.
 *
 * $make( name, English, Spanish ) translates the English and puts the Spanish
 * there by hand; $tick() is one pass of the queue; $fix( n, text ) is a model
 * that says one text changed and the others say the same.
 */
require __DIR__ . '/note-es-world.php';
require __DIR__ . '/note-es-ai.php';
require __DIR__ . '/../../inc/note-es-translate.php';
if ( ! function_exists( 'remove_accents' ) ) { function remove_accents( $s ) { return strtr( $s, array( 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n' ) ); } }
$w = &$GLOBALS['w']; $w['caps'] = array( 1 => true, 2 => true ); wp_set_current_user( 1 );
$p     = static fn( $t ) => "<!-- wp:paragraph -->\n<p>$t</p>\n<!-- /wp:paragraph -->\n\n";
$term  = static fn( $t ) => '<!-- wp:signal-noise/term {"term":"' . $t . '","definition":"Solo para quien lee en español."} /-->' . "\n\n";
$make  = static function ( $n, $en, $es ) use ( &$tick ) { $id = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => "Note $n", 'post_name' => $n, 'post_excerpt' => 'Short.', 'post_content' => $en, 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) ); sn_note_es_queue_note( $id ); $tick(); $s = sn_note_es_for( $id ); wp_update_post( wp_slash( array( 'ID' => $s, 'post_content' => $es ) ) ); return array( $id, $s ); };
$set   = static fn( $id, $body ) => wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $body ) ) );
$tick  = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$state = static fn( $id ) => sn_note_es_state( $id )['state'];
$stale = static fn( $es ) => '1' === (string) get_post_meta( $es, '_sn_es_stale', true );
$body  = static fn( $id ) => get_post( $id )->post_content;
$count = static fn() => count( $GLOBALS['w']['asked'] ?? array() ) + count( $GLOBALS['w']['checked'] ?? array() );
$fix   = static fn( $n, $t ) => static fn( $prompt ) => snt_test_same( $prompt, array( $n => $t ) );
$saves = 0; add_action( 'save_post_sn_note_es', static function () use ( &$saves ) { ++$saves; } );
sn_note_es_start();
$A = 'The sea is calm in the morning and the boats leave early for the open water.'; $B = 'The net costs ten coins. It holds for two winters if it is dried well.'; $C = 'Nobody sells the last fish of the day in this harbor.';
$a = 'El mar está quieto a la mañana y los botes salen temprano mar adentro, escrito a mano.'; $b = 'La red sale diez monedas. Aguanta dos inviernos si la secás bien, escrito a mano.'; $c = 'Nadie vende el último pescado del día en este puerto, escrito a mano.';
