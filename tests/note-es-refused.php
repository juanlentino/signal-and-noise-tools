<?php
/**
 * Standalone test: a new address or title that a Spanish note or Page did not
 * get (inc/note-es-mend.php) is shown with its reason where the owner looks:
 * the card of the notes in Spanish and signal-noise/spanish-notes-status. It
 * goes when a person changes the address or the title by hand.
 *
 * Run: php tests/note-es-refused.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
$GLOBALS['abilities'] = array();
function wp_register_ability( $n, $a ) { $GLOBALS['abilities'][ $n ] = $a; }
function snt_ai_spend_this_month_by_feature() { return array(); }
function snt_ai_estimate_cost( $model, $in, $out ) { return 0.01; }
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/note-es-moves.php';
do_action( 'wp_abilities_api_init' );
$w     = &$GLOBALS['w'];
$read  = $GLOBALS['abilities']['signal-noise/spanish-notes-status']['execute_callback'];
$shown = static fn() => array_column( sn_note_es_facts()['moves'], 'reason', 'id' );
$told  = static function () use ( $read ) { $s = $read(); return array_filter( array_column( array_merge( $s['notes'], $s['pages'] ), 'reason', 'spanish_id' ) ); };
$card  = static function () { ob_start(); sn_note_es_card(); return html_entity_decode( ob_get_clean(), ENT_QUOTES, 'UTF-8' ); };

$fresh();
$w['pages'] = true;
$note   = $at( 'notas/uno', array( 'title' => 'Uno' ) );
$figure = $at( 'notas/crecio-un-33-por-ciento', array( 'title' => 'Crecio un 3,3 por ciento' ) );
$at( 'notas/dos', array( 'title' => 'Dos' ) );
$at( 'madurez', array( 'english' => 'maturity' ) );
$page   = $at( 'madurez/origen', array( 'english' => 'maturity/proof-of-origin', 'title' => 'Origen' ) );
$call   = $at( 'llamada', array( 'english' => 'call', 'title' => 'Llamada' ) );
delete_post_meta( $call, SN_NOTE_ES_TEXT_HASH ); // One the owner wrote.
$at( 'notas/tomada' );
$at( 'notas/crecio-un-3-3-por-ciento' );
$w['redirects'][] = '/madurez/firma-y-verificacion';
$w['opt'][ SN_LANG_SEED_OPT ] = array( 'skipped' => array( 'estadisticas' => 'no English page', 'llamada' => 'already paired' ) );
$rows  = array(
	'notas/uno'      => array( 'address' => 'notas/tomada', 'title' => array( 'Uno', 'Uno bis' ) ),
	'notas/dos'      => array( 'address' => 'notas/dos-bis' ),
	'madurez/origen' => array( 'address' => 'madurez/firma-y-verificacion', 'title' => array( 'Origen', 'Firma' ) ),
	'llamada'        => array( 'address' => 'llamada', 'title' => array( 'Llamada', 'Reservá una llamada' ) ),
);
$states = static fn() => array_column( array_merge( $read()['notes'], $read()['pages'] ), 'state', 'id' );
$was    = $states();
ok( array() === $shown() && array() === $told(), 'before the rows are done there is nothing to show, whatever the seed wrote down' );
$fails = static function ( $title ) { if ( 'Reservá una llamada' === $title ) { throw new RuntimeException( 'a hook failed' ); } return $title; };
add_filter( 'title_save_pre', $fails );
$admin();
remove_filter( 'title_save_pre', $fails );

$want = array(
	$note   => 'It did not move to /notas/tomada/: slug taken',
	$page   => 'It did not move to /madurez/firma-y-verificacion/: redirect exists',
	$call   => 'It did not get its new title: a hook failed',
	$figure => 'It did not move to /notas/crecio-un-3-3-por-ciento/: slug taken',
);
$f = sn_note_es_facts();
ok( $want == $shown(), 'the card has each one that did not move or get its title, with the reason, and no other' );
ok( array( 'Uno bis', 'Firma' ) === array_slice( array_column( $f['moves'], 'title' ), 0, 2 ), 'by the title it has now' );
ok( array() === $f['failed'] && array() === $f['pages']['failed'] && ! str_contains( sn_note_es_status_line( $f ), 'could not be translated' ) && array() === sn_note_es_buttons( $f ), 'none counts as a translation that failed: no sentence and no button about it' );
$html = $card();
ok( str_contains( $html, 'post=' . $note . '&action=edit">Uno bis</a>: It did not move to /notas/tomada/: slug taken</li>' ), 'the card names it, leads to its editor, and gives no time, because none is kept' );
ok( $want == $told(), 'the read tool has the same reasons, beside the note or Page' );
ok( $was === $states(), 'whose state stays what it was' );
sn_note_es_set_state( sn_lang_en_counterpart( $note ), 'failed', array( 'reason' => 'Cut' ) );
ok( 'Cut; ' . $want[ $note ] === $told()[ $note ], 'a translation that failed has both reasons' );
sn_note_es_set_state( sn_lang_en_counterpart( $note ), 'done' );

wp_update_post( array( 'ID' => $note, 'post_name' => 'otra-direccion' ) );
wp_update_post( array( 'ID' => $call, 'post_title' => 'Quince minutos' ) );
new_request();
unset( $want[ $note ], $want[ $call ] );
ok( $want == $shown() && $want == $told(), 'one whose address or title a person changed goes from both' );
done();
