<?php
/**
 * The two workspace templates split every Signal & Noise card across two
 * desks: each card registered in inc/desktop-mode-widgets.php lands on
 * exactly one desk, so a card added later and left off both fails here.
 *
 * Run: php tests/desktop-mode-workspaces.php
 */

define( 'ABSPATH', __DIR__ );
$GLOBALS['snt_filters'] = array();
function __( $s ) { return $s; }
function add_filter( $hook, $cb ) { $GLOBALS['snt_filters'][ $hook ] = $cb; }
require dirname( __DIR__ ) . '/inc/desktop-mode-workspaces.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

$cb = $GLOBALS['snt_filters']['openstation_workspace_presets'] ?? null;
ok( is_callable( $cb ), 'hooked on openstation_workspace_presets' );
$shipped = array( array( 'id' => 'publishing' ) );
$out     = $cb( $shipped );
ok( 3 === count( $out ) && 'publishing' === $out[0]['id'], 'keeps the shipped templates and adds two' );

$by_id = array_column( $out, null, 'id' );
ok( isset( $by_id['sn-publishing'], $by_id['sn-operations'] ), 'sn-publishing and sn-operations' );

preg_match_all( "#snt_os_register_widget\(\s*'([^']+)'#", file_get_contents( dirname( __DIR__ ) . '/inc/desktop-mode-widgets.php' ), $m );
$registered = $m[1];
ok( count( $registered ) >= 6, 'read the registered S&N cards (' . count( $registered ) . ')' );
$placed = array_merge( $by_id['sn-publishing']['widgets'], $by_id['sn-operations']['widgets'] );
foreach ( $registered as $id ) {
	ok( 1 === count( array_keys( $placed, $id, true ) ), "$id is on exactly one desk" );
}
ok( count( $placed ) === count( array_unique( $placed ) ), 'no card on both desks' );
foreach ( $by_id as $p ) {
	if ( 0 === strpos( $p['id'], 'sn-' ) ) {
		ok( $p['order'] > 30, $p['id'] . ': listed after the shipped templates (10, 20, 30)' );
		ok( array() === $p['apps'] && array() === $p['windows'] && 'free' === $p['layout'], $p['id'] . ': all apps, no windows, free layout' );
	}
}

echo "\n$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
