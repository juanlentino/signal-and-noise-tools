<?php
/**
 * Standalone test: the address of a Spanish title, and the step that brings the
 * stored notes and Pages up to date (inc/note-es-mend.php): each row is done
 * once, a run that ends halfway is finished by the next admin page, and two
 * admin pages at once do what one does.
 *
 * Run: php tests/note-es-mend.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
require __DIR__ . '/lib/note-es-moves.php';
$w = &$GLOBALS['w'];

echo "Group: the address of a title\n";
ok( 'crecio-un-3-3-por-ciento' === sn_note_es_slug( 'Crecio un 3,3 por ciento' ), 'a decimal comma becomes a dash: 3-3' );
ok( 'de-1-544-80-a-2-5' === sn_note_es_slug( 'De 1 544,80 a 2,5' ), 'each one in the title' );
ok( 'uno-dos-y-tres' === sn_note_es_slug( 'Uno, dos y tres' ) && 'en-2025-3-de-cada-10' === sn_note_es_slug( 'En 2025, 3 de cada 10' ), 'a comma of the sentence is only a comma' );
ok( 'nada-cambia' === sn_note_es_slug( 'Nada cambia' ), 'a title without figures gives the address core gives' );

echo "\nGroup: the stored notes\n";
$fresh();
$comma = $at( 'notas/crecio-un-33-por-ciento', array( 'title' => 'Crecio un 3,3 por ciento' ) );
$draft = $at( 'notas/bajo-un-15-por-ciento', array( 'title' => 'Bajo un 1,5 por ciento', 'status' => 'draft' ) );
$own   = $at( 'notas/la-suba', array( 'title' => 'Subio un 2,2 por ciento' ) );
$plain = $at( 'notas/uno-dos-y-tres', array( 'title' => 'Uno, dos y tres' ) );
$busy  = $at( 'notas/cae-un-44-por-ciento', array( 'title' => 'Cae un 4,4 por ciento' ) ); $at( 'notas/cae-un-4-4-por-ciento' );
$call  = $at( 'llamada', array( 'english' => 'call', 'title' => 'Llamada' ) );
$rows  = array( 'llamada' => array( 'address' => 'llamada', 'title' => array( 'Llamada', 'Reservá una llamada' ) ) );
another_request( 'sn_note_es_mend', 2 );
ok( 'crecio-un-33-por-ciento' === $name( $comma ) && ! isset( $w['opt'][ SN_LANG_SEED_OPT ] ), 'a person who cannot publish starts nothing' );
$admin();
ok( 'crecio-un-3-3-por-ciento' === $name( $comma ) && 'publish' === get_post_status( $comma ) && snt_test_leads( 'notas/crecio-un-33-por-ciento', $comma ), 'the address of a figure with a comma has its dash, the note stays published, and the address it had leads to it' );
ok( 'bajo-un-1-5-por-ciento' === $name( $draft ) && 'draft' === get_post_status( $draft ), 'a draft too' );
ok( 'la-suba' === $name( $own ) && 'uno-dos-y-tres' === $name( $plain ), 'an address you chose, and one without a figure, stay' );
ok( 'cae-un-44-por-ciento' === $name( $busy ) && array( 'notas/cae-un-4-4-por-ciento' => 'slug taken' ) === $why(), 'when another note has the new address nothing moves, and the reason is written down' );
ok( 'Reservá una llamada' === $title( $call ) && 'llamada' === $name( $call ) && ! sn_note_es_hand_edited( $call ), 'a row of the table is done in the same run' );

echo "\nGroup: once\n";
wp_update_post( array( 'ID' => $comma, 'post_name' => 'crecio-un-33-por-ciento' ) ); wp_update_post( array( 'ID' => $call, 'post_title' => 'Llamada' ) );
$before = $w['opt']; $asked = $w['queries']; $admin();
ok( 'crecio-un-33-por-ciento' === $name( $comma ) && 'Llamada' === $title( $call ) && $before === $w['opt'], 'an address and a title put back by hand stay' );
ok( $asked === $w['queries'], 'and an admin page with nothing to do asks the database nothing about the notes' );
$rows['notas/uno-dos-y-tres'] = array( 'address' => 'notas/tres' );
$admin();
ok( 'tres' === $name( $plain ) && 'crecio-un-33-por-ciento' === $name( $comma ) && 'Llamada' === $title( $call ), 'a row added to the table later is done, and only that one' );
$rows['llamada'] = array( 'address' => 'llamada', 'title' => array( 'Llamada', 'Reservá quince minutos' ) );
$admin();
ok( 'Reservá quince minutos' === $title( $call ) && 'llamada' === $name( $call ) && sn_note_es_hand_edited( $call ) && 'crecio-un-33-por-ciento' === $name( $comma ), 'a row whose words change later is done, and only that one; a text that was yours is still yours' );
$before = $w['opt']; $asked = $w['queries']; $admin();
ok( $before === $w['opt'] && $asked === $w['queries'], 'and once' );

echo "\nGroup: a run that ends halfway\n";
$site = static function () use ( $fresh, $at, &$rows ) {
	$fresh();
	$ids = array( $at( 'notas/uno', array( 'title' => 'Uno' ) ), $at( 'notas/sube-un-33', array( 'title' => 'Sube un 3,3' ) ), $at( 'arriba', array( 'english' => 'above', 'title' => 'Arriba' ) ), $at( 'arriba/abajo', array( 'english' => 'above/below', 'title' => 'Abajo' ) ) );
	$rows = array( 'notas/uno' => array( 'address' => 'notas/dos', 'title' => array( 'Uno', 'Dos' ) ), 'arriba' => array( 'address' => 'cima', 'title' => array( 'Arriba', 'Cima' ) ), 'arriba/abajo' => array( 'address' => 'cima/base', 'title' => array( 'Abajo', 'Base' ) ) );
	return $ids;
};
$right = static function ( array $ids ) use ( $name, $title, $why ) {
	$old = array( 'notas/uno', 'notas/sube-un-33', 'arriba', 'arriba/abajo' );
	return array( 'dos', 'sube-un-3-3', 'cima', 'cima/base' ) === array_map( $name, $ids ) && array( 'Dos', 'Sube un 3,3', 'Cima', 'Base' ) === array_map( $title, $ids )
		&& ! array_filter( $ids, 'sn_note_es_hand_edited' ) && ! array_filter( array_map( 'snt_test_leads', $old, $ids ), static fn( $leads ) => ! $leads ) && array() === $why();
};
$ids = $site(); $admin();
ok( $right( $ids ), 'a whole run: four new addresses, three new titles, every old address leads on, and no text counts as edited by hand' );
$cut = array( '', 0 ); // A hook, and the call of it where the request ends: what comes after it never runs.
foreach ( array( 'transition_post_status', 'post_updated', 'wp_after_insert_post' ) as $hook ) {
	add_action( $hook, static function () use ( $hook, &$cut ) { if ( $hook === $cut[0] && 0 === --$cut[1] ) { Fiber::suspend(); } }, 1 );
	$bad = array();
	foreach ( range( 1, 4 ) as $nth ) {
		$ids = $site(); $cut = array( $hook, $nth ); $run = new Fiber( $admin ); $run->start(); $ended = $run->isSuspended(); unset( $run );
		$cut = array( '', 0 ); $marked = isset( $w['opt'][ SN_LANG_SEED_OPT ]['mended'] );
		$admin();
		if ( ! $ended || $marked || ! $right( $ids ) || ! isset( $w['opt'][ SN_LANG_SEED_OPT ]['mended'] ) ) { $bad[] = $nth; }
	}
	ok( array() === $bad, "ended at $hook of any of the four saves: it is not written down as done, and the next admin page finishes it " . implode( ', ', $bad ) );
}

echo "\nGroup: a save that fails\n";
$ids = $site(); $stop = true;
add_action( 'post_updated', static function ( $id ) use ( &$stop, &$ids ) { if ( $stop && $id === $ids[0] ) { throw new Error( 'a hook failed' ); } }, 1 );
$admin(); $stop = false;
ok( array( 'notas/dos' => 'a hook failed' ) === $why() && 'Base' === $title( $ids[3] ) && isset( $w['opt'][ SN_LANG_SEED_OPT ]['mended'] ), 'its reason is written down, the other rows are done, and the admin page opens' );
ok( 'dos' === $name( $ids[0] ) && snt_test_leads( 'notas/uno', $ids[0] ), 'what was saved before the failure keeps its old address working' );

echo "\nGroup: two admin pages at once\n";
$ids = $site(); $once = true;
add_action( 'post_updated', static function () use ( &$once ) { if ( $once ) { $once = false; another_request( 'sn_note_es_mend' ); } }, 1 );
$admin();
ok( ! $once && $right( $ids ), 'a second one that runs whole inside the first changes nothing of what it does' );
define( 'DB_NAME', 'x' );
class wpdb { // phpcs:ignore
	public $prefix = 'wp_', $answer = '0';
	public function prepare( $sql, ...$more ) { return $sql; }
	public function get_var( $sql ) { return str_contains( $sql, 'GET_LOCK' ) ? $this->answer : '1'; }
}
$ids = $site(); $GLOBALS['wpdb'] = new wpdb(); $admin();
ok( 'uno' === $name( $ids[0] ) && ! isset( $w['opt'][ SN_LANG_SEED_OPT ] ), 'one that finds the other at work does nothing, and writes nothing down' );
$GLOBALS['wpdb']->answer = '1'; $admin();
ok( $right( $ids ), 'and the next one does it, if it is still to do' );
done();
