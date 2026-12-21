<?php
/**
 * tools/cut-release.sh refuses a released section that gained a bullet after
 * its tag, and accepts one whose bullets were only reworded. A bullet is
 * known by its lead: its bold title, or its first 60 characters without one.
 * Runs the real script, --dry-run, in a scratch repository.
 */

$pass = 0;
$fail = 0;
function ok( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) {
		$pass++;
		echo "  PASS: $msg\n";
	} else {
		$fail++;
		echo "  FAIL: $msg\n";
	}
}

$src   = dirname( __DIR__ );
$plain = '- `tests/example-suite.php` (13): the setting is followed in both directions, and';
$tagged = array(
	'- **The first thing changed.** It did so for a reason stated at length here.',
	$plain . ' the stated limit is pinned.',
);

/**
 * Dry-run a cut where the released section holds $now and its tag held $tagged.
 *
 * @return array{0:int,1:string} Exit code and combined output.
 */
function cut_with( array $now ) {
	global $src, $tagged;
	$dir = sys_get_temp_dir() . '/snt-grown-' . bin2hex( random_bytes( 4 ) );
	mkdir( "$dir/tools/lib", 0777, true );
	mkdir( "$dir/docs/changelog", 0777, true );
	copy( "$src/tools/cut-release.sh", "$dir/tools/cut-release.sh" );
	copy( "$src/tools/lib/consolidate-changelog-sections.awk", "$dir/tools/lib/consolidate-changelog-sections.awk" );
	file_put_contents( "$dir/signal-and-noise-tools.php", "<?php\n/**\n * Plugin Name: test\n * Version: 2026.12.1\n */\n" );
	file_put_contents( "$dir/docs/changelog/v13.md", "# Archive\n\n## [1.0.0] - 2026-01-01 - old\n" );
	$log = static fn( array $b ) => "# Changelog\n\n## [Unreleased]\n\n### Fixed\n- **A new thing.** Body.\n\n## [2026.12.1] - 2026-12-01 - cut\n\n### Changed\n" . implode( "\n", $b ) . "\n";
	$git = 'git -c user.name=t -c user.email=t@t';
	$q   = static fn( $s ) => escapeshellarg( (string) $s );
	file_put_contents( "$dir/CHANGELOG.md", $log( $tagged ) );
	exec( 'cd ' . $q( $dir ) . " && git init -q && git add -A && $git commit -qm init && git tag v2026.12.1 2>&1" );
	file_put_contents( "$dir/CHANGELOG.md", $log( $now ) );
	exec( 'cd ' . $q( $dir ) . " && git add -A && $git commit -qm later --allow-empty && SN_CUT_YEAR=2026 SN_CUT_MONTH=12 bash tools/cut-release.sh release headline --dry-run 2>&1", $out, $code );
	exec( 'rm -rf ' . $q( $dir ) );
	return array( $code, implode( "\n", $out ) );
}

echo "cut-release: a released section that grew, and one that was reworded\n";

list( $code, $out ) = cut_with( $tagged );
ok( 0 === $code && false === strpos( $out, 'has grown' ), 'an unchanged released section cuts' );

list( $code, $out ) = cut_with( array( '- **The first thing changed.** A shorter body.', $plain . ' nothing more.' ) );
ok( 0 === $code && false === strpos( $out, 'has grown' ), 'reworded bodies under the same leads cut: ' . substr( $out, 0, 200 ) );

list( $code, $out ) = cut_with( array_merge( $tagged, array( '- **A bullet from an older branch.** It landed late.' ) ) );
ok( 0 !== $code && false !== strpos( $out, 'has grown' ), 'an added bullet is refused' );
ok( false !== strpos( $out, 'A bullet from an older branch.' ), 'and the refusal names it' );
ok( false === strpos( $out, 'The first thing changed.' ), 'and names no bullet that was there at the tag' );

list( $code, $out ) = cut_with( array( '- **A different title.** It did so for a reason stated at length here.', $tagged[1] ) );
ok( 0 !== $code && false !== strpos( $out, 'A different title.' ), 'a bullet under a new bold title is refused' );

list( $code, $out ) = cut_with( array( $tagged[0], '- `tests/another-suite.php` (2): a different plain bullet.' ) );
ok( 0 !== $code && false !== strpos( $out, 'tests/another-suite.php' ), 'a plain bullet with a new lead is refused' );

list( $code, $out ) = cut_with( array( $tagged[0] ) );
ok( 0 === $code && false === strpos( $out, 'has grown' ), 'a section that lost a bullet cuts' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail ? 1 : 0 );
