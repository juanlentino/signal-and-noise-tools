<?php
/**
 * tools/wp-boot/router.php: the local rig's php -S router serves a static file
 * from the docroot and from the plugin's and the theme's symlink targets, and
 * hands everything else (dot paths, files outside those roots) to WordPress.
 * Builds a throwaway docroot whose plugin and theme are symlinks, as
 * tools/wp-boot/setup.sh makes them, and runs the router once per request in a
 * child PHP process. Run: php tests/wp-boot-router.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  PASS: $m\n"; } else { $fail++; echo "  FAIL: $m\n"; } }

$tmp = sys_get_temp_dir() . '/snt-router-' . getmypid();
foreach ( array( 'root/wp-content/plugins', 'root/wp-content/themes', 'plugin/assets', 'theme/assets', 'theme/.git', 'outside' ) as $d ) {
	mkdir( "$tmp/$d", 0700, true );
}
file_put_contents( "$tmp/root/index.php", '<?php echo "WP";' );
file_put_contents( "$tmp/root/core.css", 'a{}' );
file_put_contents( "$tmp/plugin/assets/p.js", '1' );
file_put_contents( "$tmp/theme/assets/t.css", 'a{}' );
file_put_contents( "$tmp/theme/.git/config", 'x' );
file_put_contents( "$tmp/outside/o.css", 'a{}' );
symlink( "$tmp/plugin", "$tmp/root/wp-content/plugins/signal-and-noise-tools" );
symlink( "$tmp/theme", "$tmp/root/wp-content/themes/signal-and-noise" );
symlink( "$tmp/outside", "$tmp/root/wp-content/themes/other" );

$router = dirname( __DIR__ ) . '/tools/wp-boot/router.php';
$ask    = function ( $uri ) use ( $tmp, $router ) {
	$code = '$_SERVER["DOCUMENT_ROOT"]=' . var_export( "$tmp/root", true ) . ';$_SERVER["REQUEST_URI"]=' . var_export( $uri, true )
		. ';$r=include ' . var_export( $router, true ) . ';echo false===$r?"STATIC":"";';
	return trim( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' -r ' . escapeshellarg( $code ) . ' 2>&1' ) );
};

echo "wp-boot router\n";
ok( 'STATIC' === $ask( '/core.css' ), 'a docroot file is served as itself' );
ok( 'STATIC' === $ask( '/wp-content/plugins/signal-and-noise-tools/assets/p.js' ), 'a plugin asset behind the symlink is served as itself' );
ok( 'STATIC' === $ask( '/wp-content/themes/signal-and-noise/assets/t.css?ver=1' ), 'a theme asset behind the symlink is served as itself' );
ok( 'WP' === $ask( '/wp-content/themes/signal-and-noise/.git/config' ), 'a dot path under the theme goes to WordPress, never served' );
ok( 'WP' === $ask( '/wp-content/themes/other/o.css' ), 'a symlink to anywhere else is not an allowed root' );
ok( 'WP' === $ask( '/notes/a-note/' ), 'a path with no file goes to WordPress' );

shell_exec( 'rm -rf ' . escapeshellarg( $tmp ) );
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
