<?php
/**
 * Test: a stored list is read back as it was saved.
 *
 * sn_setting() lays the stored settings over the defaults and joins lists by
 * position, so a default list with entries fills the places a shorter saved list
 * leaves free. A list therefore ships empty, and its reader decides what empty
 * means: for the north star, every page group (snt_nsm_config()).
 *
 * @since plugin 2026.12.20
 */

if ( PHP_SAPI !== 'cli' ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );
$GLOBALS['__options'] = array();
function get_option( $name, $default = false ) { return $GLOBALS['__options'][ $name ] ?? $default; }
function update_option( $name, $value ) { $GLOBALS['__options'][ $name ] = $value; return true; }
function get_bloginfo( $what ) { return ''; }
function add_action() {}
function __( $text ) { return $text; }
require __DIR__ . '/../inc/settings.php';
require __DIR__ . '/../inc/north-star.php';

$pass = 0;
$fail = 0;
function ok( $cond, $label ) {
	global $pass, $fail;
	$cond ? $pass++ : $fail++;
	echo ( $cond ? 'PASS: ' : 'FAIL: ' ) . $label . "\n";
}

/** Dot paths of every default that is a list with entries. */
function filled_lists( array $tree, $prefix = '' ) {
	$found = array();
	foreach ( $tree as $key => $value ) {
		if ( ! is_array( $value ) || array() === $value ) {
			continue;
		}
		$found = array_merge( $found, array_is_list( $value ) ? array( $prefix . $key ) : filled_lists( $value, $prefix . $key . '.' ) );
	}
	return $found;
}
ok( array( 'a.b' ) === filled_lists( array( 'a' => array( 'b' => array( 1 ), 'c' => array(), 'd' => 'x' ) ) ), 'the walk finds a list with entries' );
$filled = filled_lists( sn_settings_defaults() );
ok( array() === $filled, 'no default is a list with entries' . ( $filled ? ': ' . implode( ', ', $filled ) : '' ) );

$groups = array_keys( snt_nsm_sections() );
ok( $groups === snt_nsm_config()['sections'], 'with nothing stored, every page group counts' );
$wrong = array();
for ( $bits = 1; $bits < 2 ** count( $groups ); $bits++ ) {
	$chosen = array_values( array_filter( $groups, static fn( $i ) => $bits & ( 1 << $i ), ARRAY_FILTER_USE_KEY ) );
	sn_setting_update( 'north_star', array( 'sections' => $chosen, 'scroll' => 50, 'dwell_s' => 30 ) );
	if ( $chosen !== snt_nsm_config()['sections'] ) {
		$wrong[] = implode( '+', $chosen );
	}
}
ok( array() === $wrong, 'each of the ' . ( $bits - 1 ) . ' selections of page groups is read back as saved' . ( $wrong ? ', not: ' . implode( ' | ', $wrong ) : '' ) );

echo "\n--- $pass passed, $fail failed ---\n";
exit( $fail > 0 ? 1 : 0 );
