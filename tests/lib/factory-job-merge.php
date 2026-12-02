<?php
/**
 * Part of tests/factory-job.php: `job merge`, the one place the factory
 * merges (owner, 2026-12-02: a job opened for a ripe watch may merge itself).
 * Driven live against the stand-in gh. It merges only a watch-born job, only
 * the commit `job ready` announced, never a public or security surface, never
 * a diff that touches the factory's own rules, and never with --admin.
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
if ( ! $live_ok ) { ok( false, 'the stand-in gh is first on PATH (the merge part did not run)' ); return; }

$watch = array( 'labels' => array( array( 'name' => 'factory' ), array( 'name' => 'factory:watch' ) ), 'author' => array( 'login' => 'juanlentino' ) );
/** Walk a live job to ready with one real changed file, and announce it. */
$to_ready = function ( $id, array $issue, $file = 'inc/change.php', $surfaces = 'admin' ) use ( $root, $GITHUB, $origin ) {
	issue( $issue ); walk( $id, $surfaces, 'build', 'live' );
	@mkdir( dirname( wt_of( $id ) . "/$file" ), 0777, true ); file_put_contents( wt_of( $id ) . "/$file", "<?php // $id\n" );
	git( wt_of( $id ), 'add -A' ); git( wt_of( $id ), 'commit -q -m change' ); $sha = head_of( $id );
	putj( $id, 'round-1/build.md', "STATUS: READY\n" ); live( 'advance', $id, 'gate' );
	putj( $id, 'round-1/checks.md', "PASS $sha\n" ); live( 'advance', $id, 'review' );
	putj( $id, 'round-1/review.md', "VERDICT: PASS $sha\n" . ( preg_match( '/security|data/', $surfaces ) ? "SECURITY: PASS $sha\n" : '' ) ); live( 'advance', $id, 'ready' );
	return $sha;
};
$pr = function ( $sha, array $over = array(), array $files = array( 'inc/change.php' ) ) {
	stub( 'pr.json', $over + array( 'number' => 9, 'state' => 'OPEN', 'isDraft' => false, 'headRefOid' => $sha, 'mergeStateStatus' => 'CLEAN', 'changedFiles' => count( $files ) ) );
	// GitHub's own list, as `gh api .../files` prints it: one object a line, a rename with its old name.
	stub( 'files.jsonl', implode( "\n", array_map( function ( $p ) { return json_encode( ( is_array( $p ) ? $p : array( 'f' => $p ) ) + array( 'p' => '', 's' => 'modified' ) ); }, $files ) ) . "\n" );
};
$merged = function () { return false !== strpos( calls(), 'pr merge' ); };
stub( 'checks.rc', '0' );

// Who may: only a job whose issue the owner opened and labeled for a watch.
$sha = $to_ready( '261', array() ); git( $root, 'remote set-url origin ' . escapeshellarg( $GITHUB ) );
$pr( $sha ); live( 'ready', '261' ); file_put_contents( "$tmp/bin/calls.log", '' );
list( $c, $o ) = live( 'merge', '261' );
ok( 0 !== $c && false !== strpos( $o, 'not opened for a watch' ) && ! $merged(), 'a job that was not opened for a watch is never merged: the owner merges it' );
git( $root, 'remote set-url origin ' . escapeshellarg( $origin ) );
$sha = $to_ready( '262', array( 'author' => array( 'login' => 'stranger' ) ) + $watch );
ok( empty( state( '262' )['watch'] ), 'the watch label on an issue someone else opened does not make a watch job' );

$sha = $to_ready( '263', $watch );
ok( true === ( state( '263' )['watch'] ?? null ), 'the owner\'s issue with the watch label makes a watch job' );
git( $root, 'remote set-url origin ' . escapeshellarg( $GITHUB ) ); $pr( $sha ); file_put_contents( "$tmp/bin/calls.log", '' );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 !== $c && false !== strpos( $o, 'job ready' ) && ! $merged(), 'merge is refused before `job ready` announced this commit' );
live( 'ready', '263' ); file_put_contents( "$tmp/bin/calls.log", '' );

// What GitHub must say, each read again at merge time.
$bad = array(
	'not OPEN'              => array( array( 'state' => 'CLOSED' ), null ),
	"GitHub's head"         => array( array( 'headRefOid' => str_repeat( '0', 40 ) ), null ),
	'a draft'               => array( array( 'isDraft' => true ), null ),
	'not CLEAN'             => array( array( 'mergeStateStatus' => 'BLOCKED' ), null ),
	'every changed file'    => array( array( 'changedFiles' => 2 ), null ),
	'tools/factory/job'     => array( array(), array( 'inc/change.php', 'tools/factory/job' ) ),
	'.github/workflows/ci.yml' => array( array(), array( 'inc/change.php', '.github/workflows/ci.yml' ) ),
	'inc/mcp/mcp-rw-guard.php' => array( array(), array( 'inc/change.php', 'inc/mcp/mcp-rw-guard.php' ) ),
	'inc/watch-remedies.php' => array( array(), array( 'inc/change.php', 'inc/watch-remedies.php' ) ),
	'tests/run.sh'           => array( array(), array( 'inc/change.php', 'tests/run.sh' ) ),
	'signal-and-noise-tools.php' => array( array(), array( 'inc/change.php', 'signal-and-noise-tools.php' ) ),
	'Tools/Factory/job'      => array( array(), array( 'inc/change.php', 'Tools/Factory/job' ) ), // another case is the same file on the owner's disk
	'tools/factory/gate'     => array( array(), array( 'inc/change.php', array( 'f' => 'docs/moved.md', 'p' => 'tools/factory/gate' ) ) ), // a rename out of a protected path
	'inc/alerts-watch.php'   => array( array(), array( 'inc/change.php', 'inc/alerts-watch.php' ) ), // any file that defines a watch
	'tests/resume-one.php'   => array( array(), array( 'inc/change.php', array( 'f' => 'tests/resume-one.php', 's' => 'modified' ) ) ), // an existing test may not be weakened
	'tests/old.php'          => array( array(), array( 'inc/change.php', array( 'f' => 'tests/old.php', 's' => 'removed' ) ) ),
	'tests/was.php'          => array( array(), array( 'inc/change.php', array( 'f' => 'inc/now.php', 'p' => 'tests/was.php', 's' => 'renamed' ) ) ),
);
foreach ( $bad as $says => $case ) {
	$pr( $sha, $case[0], $case[1] ?? array( 'inc/change.php' ) );
	list( $c, $o ) = live( 'merge', '263' );
	ok( 0 !== $c && false !== strpos( $o, $says ) && ! $merged() && 'ready' === state( '263' )['stage'], "merge refuses: $says" );
}
$pr( $sha ); stub( 'checks.rc', '1' );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 !== $c && false !== strpos( $o, 'not all green' ) && ! $merged(), 'merge refuses while the checks are not all green' );
stub( 'checks.rc', '0' ); issue( array( 'labels' => array( array( 'name' => 'factory' ) ) ) + $watch );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 !== $c && false !== strpos( $o, 'factory:watch' ) && ! $merged(), 'merge refuses once the watch label is gone from the issue: removing it is the owner\'s stop' );
issue( array( 'state' => 'CLOSED' ) + $watch );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 !== $c && ! $merged(), 'merge refuses a closed issue' );
issue( array( 'author' => array( 'login' => 'stranger' ) ) + $watch );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 !== $c && false !== strpos( $o, 'opened by' ) && ! $merged(), 'merge reads the author again: the flag in job.json is not enough on an issue someone else opened' );
issue( $watch ); $pr( $sha, array(), array( 'inc/change.php', array( 'f' => 'tests/new-thing.php', 's' => 'added' ) ) );
list( $c, $o ) = live( 'merge', '263' );
ok( 0 === $c && false !== strpos( calls(), "pr merge 9 --squash --match-head-commit $sha" ) && false === strpos( calls(), '--admin' ) && 'merged' === state( '263' )['stage'], 'a watch job, announced, clean, green, outside the protected paths and adding a test merges exactly the reviewed commit, by number' );
ok( 1 === substr_count( calls(), 'issue comment 263' ), 'and says so on the issue, once' );
ok( 0 !== live( 'merge', '263' )[0] && 1 === substr_count( calls(), 'pr merge' ), 'a merged job is not merged twice' );
git( $root, 'remote set-url origin ' . escapeshellarg( $origin ) );

// The flag alone is nothing: a stranger's issue with job.json edited by hand.
$sha = $to_ready( '264', array( 'author' => array( 'login' => 'stranger' ) ) + $watch ); set_state( '264', array( 'watch' => true ) );
git( $root, 'remote set-url origin ' . escapeshellarg( $GITHUB ) ); $pr( $sha ); live( 'ready', '264' ); file_put_contents( "$tmp/bin/calls.log", '' );
list( $c, $o ) = live( 'merge', '264' );
ok( 0 !== $c && false !== strpos( $o, 'opened by' ) && ! $merged(), 'a job.json edited to watch on a stranger\'s issue is refused at merge' );
git( $root, 'remote set-url origin ' . escapeshellarg( $origin ) );

// A surface the owner keeps.
$sha = $to_ready( '265', $watch, 'inc/change.php', 'security' ); git( $root, 'remote set-url origin ' . escapeshellarg( $GITHUB ) );
$pr( $sha ); live( 'ready', '265' ); file_put_contents( "$tmp/bin/calls.log", '' );
list( $c, $o ) = live( 'merge', '265' );
ok( 0 !== $c && false !== strpos( $o, 'security' ) && ! $merged(), 'a job whose intake names security is the owner\'s to merge' );
// A commit after the announcement was neither gated nor reviewed.
$sha = $to_ready( '266', $watch ); $pr( $sha ); live( 'ready', '266' ); $new = commit_in( '266', 'late' ); $pr( $new, array(), array( 'inc/change.php' ) ); file_put_contents( "$tmp/bin/calls.log", '' );
list( $c, $o ) = live( 'merge', '266' );
ok( 0 !== $c && ! $merged(), 'a commit made after the review is never merged' );
git( $root, 'remote set-url origin ' . escapeshellarg( $origin ) );
walk( '267' );
ok( 0 !== job( 'merge', '267' )[0], 'a dry run never merges' );
