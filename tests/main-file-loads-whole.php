<?php
/**
 * The plugin loads whole, or it shows a notice and loads nothing.
 *
 * Every check in signal-and-noise-tools.php that can stop the plugin stands
 * before the first require. From that require on the main file is a flat list:
 * each module is required without a condition and nothing returns, so code that
 * runs after loading may call any function those modules declare.
 *
 * tests/core-floor-guard.php runs the one check that stops the plugin.
 *
 * Run: php tests/main-file-loads-whole.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

/**
 * What the main file does from its first require on, read from its tokens.
 *
 * @param string $src PHP source.
 * @return array{requires:int, other:string[]} The unconditional requires, and every other statement.
 */
function snt_test_require_chain( $src ) {
	$out  = array( 'requires' => 0, 'other' => array() );
	$stmt = '';
	$line = 0;
	foreach ( PhpToken::tokenize( $src ) as $t ) {
		if ( $t->isIgnorable() ) { continue; }
		if ( '' === $stmt ) { $line = $t->line; }
		$stmt .= $t->text;
		// Braces end a statement too, so what stands inside a condition is read on its own.
		if ( ! in_array( $t->text, array( ';', '{', '}' ), true ) ) { continue; }
		if ( 1 === preg_match( '/^require_once(SNT_PATH|__DIR__)\.\'[^\']+\.php\';$/', $stmt ) ) {
			$out['requires']++;
		} elseif ( $out['requires'] > 0 ) {
			$out['other'][] = "line $line: $stmt";
		}
		$stmt = '';
	}
	return $out;
}

echo "The main file\n";
$chain = snt_test_require_chain( (string) file_get_contents( dirname( __DIR__ ) . '/signal-and-noise-tools.php' ) );
ok( $chain['requires'] > 500, "the walk found the modules ({$chain['requires']})" );
$allowed = "register_deactivation_hook(__FILE__,'sn_cron_deactivate');";
$other   = array_values( array_filter( $chain['other'], static fn( $s ) => $allowed !== substr( $s, strpos( $s, ': ' ) + 2 ) ) );
ok( array() === $other, 'after the first require there is no condition, no return and no loop, only requires' . ( $other ? ': ' . implode( ' | ', $other ) : '' ) );

echo "The walk sees what it looks for\n";
$one = "<?php\nrequire_once SNT_PATH . 'inc/a.php';\n";
foreach ( array(
	'a return inside a condition'    => "if ( file_exists( \$f ) ) {\n\tadd_action( 'admin_notices', 'n' );\n\treturn;\n}\n",
	'a return with no braces'        => "if ( file_exists( \$f ) ) return;\n",
	'a require inside a condition'   => "if ( is_admin() ) {\n\trequire_once SNT_PATH . 'inc/b.php';\n}\n",
	'a require behind an operator'   => "is_admin() && require_once SNT_PATH . 'inc/b.php';\n",
	'an exit'                        => "exit;\n",
) as $what => $tail ) {
	ok( array() !== snt_test_require_chain( $one . $tail )['other'], $what );
}
ok( array( 'requires' => 2, 'other' => array() ) === snt_test_require_chain( $one . "// note\nrequire_once __DIR__ . '/inc/b.php'; // why\n" ), 'two plain requires with notes are nothing but requires' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
