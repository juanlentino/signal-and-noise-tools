<?php
/**
 * Tests: /verify/ takes its design from the theme's names.
 *
 * WordPress gives the values, inc/provenance-verify-look.php passes on the names
 * that assets/css/prov-verify.css reads, and each read there has its own fallback.
 *
 * Run: php tests/prov-verify-look.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

define( 'ABSPATH', __DIR__ . '/' );
define( 'SNT_PATH', dirname( __DIR__ ) . '/' );
require SNT_PATH . 'inc/provenance-verify-look.php';
ok( '' === sn_prov_verify_look(), 'without WordPress\'s design functions the page gets no names and keeps its own values' );

$GLOBALS['sheet'] = '';
if ( ! function_exists( 'wp_get_global_stylesheet' ) ) { // In a block, so it exists only from here on.
	function wp_get_global_stylesheet( $types = array() ) { return array( 'variables' ) === $types ? $GLOBALS['sheet'] : ''; }
}

$today = array(
	'--wp--preset--color--void'               => '#ffffff',
	'--wp--preset--color--asphalt'            => '#e0e0e0',
	'--wp--preset--color--concrete'           => '#9e9e9e',
	'--wp--preset--color--rust'               => '#333333',
	'--wp--preset--color--bone'               => '#000000',
	'--wp--preset--color--blood'              => '#e00404',
	'--wp--preset--color--signal'             => '#ff4c47',
	'--wp--preset--font-family--heading'      => "'Bebas Neue', Impact, sans-serif",
	'--wp--preset--font-family--body'         => "'DM Mono', 'Courier New', monospace",
	'--wp--custom--color--dark--void'         => '#0a0a0a',
	'--wp--custom--color--dark--asphalt'      => '#171717',
	'--wp--custom--color--dark--concrete'     => '#383838',
	'--wp--custom--color--dark--rust'         => '#9e9e9e',
	'--wp--custom--color--dark--bone'         => '#ffffff',
	'--wp--custom--color--dark--blood'        => '#ff4c47',
	'--wp--custom--line--thin'                => '1px',
	'--wp--custom--line--medium'              => '2px',
	'--wp--custom--line--thick'               => '3px',
	'--wp--custom--text-case--label'          => 'uppercase',
	'--wp--custom--text-case--heading'        => 'uppercase',
	'--wp--custom--font-weight--heading'      => '400',
	'--wp--custom--font-size--row-title'      => 'clamp(1.35rem, 2.2vw, 1.75rem)',
);
// The names the page gets when the look differs from today's in $change.
$look = static function ( $change = array(), $after = '' ) use ( $today ) {
	$out = ':root{';
	foreach ( array_merge( $today, $change ) as $name => $value ) { $out .= "$name: $value;"; }
	$GLOBALS['sheet'] = $out . '}.wp-block-button{--wp--preset--dimension--25: 25%;' . $after . '}';
	preg_match_all( '/(--[\w-]+):([^;}]+)/', sn_prov_verify_look(), $m );
	return array_combine( $m[1], $m[2] );
};
$dark  = static function ( $names ) { return array_values( preg_grep( '/dark/', array_keys( $names ) ) ); };
$shade = static function ( $names ) { $s = array_values( preg_grep( '/^--sn-look-/', array_keys( $names ) ) ); sort( $s ); return $s; };

echo "\nGroup: today's look\n";
$n = $look();
ok( '#e00404' === ( $n['--wp--preset--color--blood'] ?? '' ) && '3px' === ( $n['--wp--custom--line--thick'] ?? '' ) && "'Bebas Neue', Impact, sans-serif" === ( $n['--wp--preset--font-family--heading'] ?? '' ), 'accent, line and heading font come from WordPress' );
ok( ! isset( $n['--wp--custom--font-size--row-title'] ) && ! isset( $n['--wp--preset--color--signal'] ), 'a name the stylesheet does not read is not printed' );
ok( array() === $dark( $n ), 'the theme\'s dark colors of today are left out: the page keeps the dark colors it was drawn with' );
ok( array() === $shade( $n ), 'and its own shades stay as drawn' );
$GLOBALS['sheet'] = '';
ok( '' === sn_prov_verify_look(), 'a theme that gives no names changes nothing' );

echo "\nGroup: a changed look\n";
$n = $look( array( '--wp--custom--color--dark--blood' => '#66ccff' ) );
ok( array( '--wp--custom--color--dark--blood' ) === $dark( $n ) && '#66ccff' === $n['--wp--custom--color--dark--blood'], 'a new dark accent arrives, and no other dark color with it' );
$n = $look( array( '--wp--preset--color--blood' => '#0055aa' ) );
ok( '#0055aa' === $n['--wp--preset--color--blood'] && array( '--sn-look-added', '--sn-look-signal-ink' ) === $shade( $n ), 'a new light accent moves the two shades made of it' );
$n = $look( array( '--wp--preset--color--void' => '#fff8e7' ) );
ok( array( '--sn-look-concrete-ink', '--sn-look-paper', '--sn-look-rule' ) === $shade( $n ), 'a new light ground moves the shades between ground and text' );
$n = $look( array( '--wp--custom--color--dark--void' => '#001122' ) );
ok( array( '--sn-look-dark-concrete-ink', '--sn-look-dark-paper', '--sn-look-dark-rule' ) === $shade( $n ), 'and so does a new dark ground, on the dark side only' );
$n = $look( array( '--wp--custom--color--dark--void' => '#0A0A0A' ) );
ok( array() === $dark( $n ), 'the same color in capitals is no change' );
$n = $look( array( '--wp--preset--color--void' => '#FFF', '--wp--preset--color--bone' => '#000' ) );
ok( array() === $shade( $n ), 'nor is the same color in its short form' );
$n = $look( array( '--wp--custom--line--thick' => 'var(--wp--custom--line--wide)', '--wp--custom--line--wide' => '6px' ) );
ok( '6px' === ( $n['--wp--custom--line--wide'] ?? '' ), 'a name that a value points at comes along' );
$n = $look( array( '--wp--custom--line--thin' => 'var(--wp--custom--line--thin)' ) );
ok( isset( $n['--wp--custom--line--thin'] ), 'a value that points at itself does not hang the page' );
$n = $look( array(), '--wp--preset--color--blood: #00ff00;' );
ok( '#e00404' === $n['--wp--preset--color--blood'], 'the values of one block do not reach the page' );
$look( array( '--wp--custom--line--thin' => '1px</style><b>' ) );
ok( false === strpos( sn_prov_verify_look(), '<' ), 'nothing in a value can close the style element' );

echo "\nGroup: the stylesheet\n";
$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( SNT_PATH . 'assets/css/prov-verify.css' ) );
preg_match_all( '/var\(\s*(--(?:wp|sn-look)-[\w-]+)\s*([,)])/', $css, $reads, PREG_SET_ORDER );
ok( count( $reads ) > 100, 'it reads the theme\'s names (' . count( $reads ) . ' places)' );
ok( array() === array_filter( $reads, static function ( $r ) { return ',' !== $r[2]; } ), 'every such read carries today\'s value as the fallback' );
$light = (string) strstr( (string) strstr( $css, ':root{' ), '}', true );
foreach ( array( 'void' => 'void', 'asphalt' => 'asphalt', 'concrete' => 'concrete', 'rust' => 'rust', 'bone' => 'bone', 'blood' => 'blood', 'on-blood' => 'void', 'accent-on-paper' => 'blood' ) as $own => $name ) {
	ok( false !== strpos( $light, "--$own:var(--wp--preset--color--$name," ), "in light, --$own is the theme's $name" );
}
$dark_reads = array_unique( preg_grep( '/^--wp--custom--color--dark--/', array_column( $reads, 1 ) ) );
ok( 6 === count( $dark_reads ) && array() === array_diff( $dark_reads, array_keys( SN_PROV_VERIFY_DRAWN ) ), 'each dark name it reads has the color of today in SN_PROV_VERIFY_DRAWN' );
$typed = array();
foreach ( explode( '}', $css ) as $rule ) {
	if ( preg_match( '/border[\w-]*:[^;]*\b\dpx/', (string) preg_replace( '/var\([^()]*\)/', '', $rule ) ) ) { $typed[] = trim( substr( $rule, (int) strrpos( substr( $rule, 0, (int) strrpos( $rule, '{' ) ), '{' ), 200 ), "{ \n\t" ); }
}
$typed = array_filter( $typed, static function ( $r ) { return ! preg_match( '/verdict\[data-level|sn-verify-retraction\{|check-state/', $r ); } );
ok( array() === $typed, 'every line that marks no state has the theme\'s thickness' . ( $typed ? ': ' . implode( ' | ', $typed ) : '' ) );
ok( 0 === preg_match( '/text-transform:uppercase/', $css ), 'letter case comes from the theme' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
