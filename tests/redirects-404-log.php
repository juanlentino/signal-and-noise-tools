<?php
/**
 * CLI fixture for inc/redirects-404-log.php — the front-end 404 capture log (B2).
 * Pure data layer: junk filter, aggregating record, cap, delete, clear.
 * Run: php tests/redirects-404-log.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$fails = 0; $passes = 0;
function ok( $c, $m ) { global $fails, $passes; if ( $c ) { echo "PASS: $m\n"; $passes++; } else { echo "FAIL: $m\n"; $fails++; } }

$GLOBALS['__opts']  = array();
$GLOBALS['__links'] = array(); // published posts: id => path.
function get_option( $k, $d = false ) { return $GLOBALS['__opts'][ $k ] ?? $d; }
function update_option( $k, $v ) { $GLOBALS['__opts'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__opts'][ $k ] ); return true; }
function home_url( $p = '' ) { return 'https://x.test' . $p; }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }

require __DIR__ . '/../inc/redirects-store.php'; // shared path normalizer
require __DIR__ . '/../inc/analytics-rows.php';   // the hostname rule the ability answers with
require __DIR__ . '/../inc/redirects-404-log.php';

// ── junk filter (bot-probe suppression) ──
ok( sn_404_should_capture( '/missing-article/' ) === true, 'filter: a real-looking content path is captured' );
ok( sn_404_should_capture( '/' ) === false, 'filter: the site root is never logged' );
ok( sn_404_should_capture( '/wp-login.php' ) === false, 'filter: wp-login probe suppressed' );
ok( sn_404_should_capture( '/xmlrpc.php' ) === false, 'filter: xmlrpc probe suppressed' );
ok( sn_404_should_capture( '/.env' ) === false, 'filter: .env probe suppressed' );
ok( sn_404_should_capture( '/vendor/phpunit/eval-stdin.php' ) === false, 'filter: vendor/phpunit RCE probe suppressed' );
ok( sn_404_should_capture( '/backup.sql' ) === false, 'filter: .sql extension probe suppressed' );
ok( sn_404_should_capture( '/.htaccess' ) === false, 'filter: .htaccess probe suppressed' );
ok( sn_404_should_capture( '/.DS_Store' ) === false, 'filter: .DS_Store probe suppressed (case-insensitive)' );
ok( sn_404_should_capture( '/wp-json/wp/v2/users' ) === false, 'filter: /wp-json REST probe suppressed' );

// ── v9.1.2: broadened junk filter ──
// CMS-location / backup / admin single-segment scanner guesses (exact match).
foreach ( array( '/wp', '/wordpress', '/backup', '/old', '/new', '/admin', '/administrator', '/login', '/phpmyadmin', '/db', '/config', '/setup', '/staging', '/test' ) as $guess ) {
	ok( sn_404_should_capture( $guess ) === false, "filter: scanner guess $guess suppressed" );
}
// Config-file probe whose extension the ext-strip didn't previously cover.
ok( sn_404_should_capture( '/web.config' ) === false, 'filter: /web.config (.config ext) suppressed' );
// Author-archive username enumeration.
ok( sn_404_should_capture( '/author/juanlentino' ) === false, 'filter: /author/<name> enumeration suppressed' );
ok( sn_404_should_capture( '/author/' ) === false, 'filter: /author/ prefix suppressed' );
foreach ( array( '/notes/author', '/notes/author/someone', '/notes/author/someone/feed', '/notes/author/someone/page/2' ) as $p ) {
	ok( sn_404_should_capture( $p ) === false, "filter: the author archive under the notes base ($p)" );
}
foreach ( array( '/notes/author-rights', '/notes/an-author', '/notes/x/author' ) as $p ) {
	ok( sn_404_should_capture( $p ) === true, "control: a note's own address is kept ($p)" );
}
// Browser/OS auto-requested assets: a missing one is not a human broken link.
ok( sn_404_should_capture( '/apple-touch-icon.png' ) === false, 'filter: apple-touch-icon auto-request suppressed' );
ok( sn_404_should_capture( '/apple-touch-icon-precomposed.png' ) === false, 'filter: apple-touch-icon-precomposed suppressed' );
ok( sn_404_should_capture( '/apple-touch-icon-120x120.png' ) === false, 'filter: sized apple-touch-icon suppressed' );
ok( sn_404_should_capture( '/favicon.ico' ) === false, 'filter: favicon.ico auto-request suppressed' );
ok( sn_404_should_capture( '/browserconfig.xml' ) === false, 'filter: browserconfig.xml auto-request suppressed' );

// ── CRITICAL false-positive guards: exact-match, NEVER substring ──
ok( sn_404_should_capture( '/news' ) === true, 'guard: /news is NOT suppressed by the /new guess (exact match)' );
ok( sn_404_should_capture( '/renew' ) === true, 'guard: /renew is NOT suppressed by /new' );
ok( sn_404_should_capture( '/older-posts' ) === true, 'guard: /older-posts is NOT suppressed by /old' );
ok( sn_404_should_capture( '/gold' ) === true, 'guard: /gold is NOT suppressed (no .old extension, not the /old guess)' );
ok( sn_404_should_capture( '/about-us' ) === true, 'guard: /about-us (the real broken link) is captured' );
ok( sn_404_should_capture( '/clients' ) === true, 'guard: /clients (content-shaped) is captured' );
ok( sn_404_should_capture( '/notes/deleted-hero.png' ) === true, 'guard: a real missing content image is still captured (only named auto-assets filtered)' );

// ── sn_404_log_actionable(): retroactively hides junk already in the store ──
$GLOBALS['__opts'] = array();
$__n = time();
$GLOBALS['__opts'][ SN_404_LOG_OPT ] = array(
	'/about-us'             => array( 'count' => 1, 'first_seen' => $__n, 'last_seen' => $__n, 'referer' => '' ),
	'/wp'                   => array( 'count' => 3, 'first_seen' => $__n, 'last_seen' => $__n, 'referer' => '' ),
	'/apple-touch-icon.png' => array( 'count' => 5, 'first_seen' => $__n, 'last_seen' => $__n, 'referer' => '' ),
	'/author/juanlentino'   => array( 'count' => 1, 'first_seen' => $__n, 'last_seen' => $__n, 'referer' => '' ),
);
$act = sn_404_log_actionable();
ok( isset( $act['/about-us'] ), 'actionable: keeps a real broken link' );
ok( ! isset( $act['/wp'], $act['/apple-touch-icon.png'], $act['/author/juanlentino'] ), 'actionable: hides junk already in the store (retroactive)' );
ok( count( $act ) === 1, 'actionable: only the real path survives' );
ok( count( sn_404_log_all() ) === 4, 'actionable: does NOT mutate the raw store on read' );

// ── self-prune: a new real record drops stale junk from the store on write ──
sn_404_log_record( '/genuinely-missing/', '' );
$raw = sn_404_log_all();
ok( isset( $raw['/about-us'], $raw['/genuinely-missing'] ), 'self-prune: real entries survive the write' );
ok( ! isset( $raw['/wp'], $raw['/apple-touch-icon.png'], $raw['/author/juanlentino'] ), 'self-prune: stale junk pruned on the next record write' );
$GLOBALS['__opts'] = array();

// ── record + aggregate ──
ok( sn_404_log_record( '/missing/', 'https://google.com/' ) === true, 'record: captures a real 404' );
$log = sn_404_log_all();
ok( isset( $log['/missing'] ), 'record: key is the normalized path' );
ok( $log['/missing']['count'] === 1, 'record: first hit count is 1' );
ok( $log['/missing']['referer'] === 'https://google.com/', 'record: stores referer' );

sn_404_log_record( '/missing', 'https://bing.com/' );
$log = sn_404_log_all();
ok( count( $log ) === 1, 'record: repeat hit aggregates (no duplicate key)' );
ok( $log['/missing']['count'] === 2, 'record: repeat hit increments count' );
ok( $log['/missing']['referer'] === 'https://bing.com/', 'record: latest referer wins' );

ok( sn_404_log_record( '/wp-login.php' ) === false, 'record: junk path is not logged' );
ok( count( sn_404_log_all() ) === 1, 'record: junk path did not grow the log' );

// ── delete one ──
sn_404_log_record( '/other', '' );
ok( sn_404_log_delete( '/other/' ) === true, 'delete: removes a single entry (normalized match)' );
ok( ! isset( sn_404_log_all()['/other'] ), 'delete: entry gone' );
ok( sn_404_log_delete( '/never' ) === false, 'delete: missing entry returns false' );

// ── clear all ──
ok( sn_404_log_clear() === true, 'clear: succeeds' );
ok( sn_404_log_all() === array(), 'clear: log is empty' );

// ── cap ──
$GLOBALS['__opts'] = array();
for ( $i = 0; $i < SN_404_LOG_MAX + 10; $i++ ) {
	sn_404_log_record( '/miss' . $i, '' );
}
$log = sn_404_log_all();
ok( count( $log ) === SN_404_LOG_MAX, 'cap: log is bounded at SN_404_LOG_MAX' );
ok( ! isset( $log['/miss0'] ), 'cap: FIFO drops the oldest distinct path' );

// ── v9.81.0: deterministic redirect-target suggestion (classical distance) ──
echo "\n";
$cands = array( '/notes/design-tokens', '/notes/pillar-essays', '/about', '/uses' );
ok( '/notes/design-tokens' === sn_404_suggest_target( '/notes/desing-tokens', $cands ),
	'suggest: a transposed slug resolves to the published slug (levenshtein rank)' );
ok( '/about' === sn_404_suggest_target( '/abuot', $cands ), 'suggest: a short typo\'d path resolves' );
ok( '' === sn_404_suggest_target( '/totally-unrelated-zzz', $cands ),
	'suggest: nothing clears the similarity floor -> empty (an empty box beats a wrong guess)' );
ok( '' === sn_404_suggest_target( '/notes/design-tokens', $cands ),
	'suggest: a path identical to a candidate suggests nothing (it would 404 the same)' );
ok( '' === sn_404_suggest_target( '/', $cands ), 'suggest: the root path suggests nothing' );
ok( '' === sn_404_suggest_target( '/x', array() ), 'suggest: an empty candidate set suggests nothing' );

// ── v9.81.0: the readonly get-404-log ability ──
$GLOBALS['__abilities'] = array();
$GLOBALS['__actions']   = array();
function wp_register_ability( $slug, $args ) { $GLOBALS['__abilities'][ $slug ] = $args; return true; }
function add_action( $tag, $cb = null ) { $GLOBALS['__actions'][ $tag ][] = $cb; return true; }
// Ability path: suggestion candidates come from here. A permalink asked for by id reads its post first, a whole post does not.
$GLOBALS['__reads'] = 0;
function get_posts( $args = array() ) { return 'ids' === ( $args['fields'] ?? '' ) ? array_keys( $GLOBALS['__links'] ) : array_map( static fn( $id ) => (object) array( 'ID' => $id ), array_keys( $GLOBALS['__links'] ) ); }
function get_permalink( $post ) { if ( ! is_object( $post ) ) { ++$GLOBALS['__reads']; } return 'https://x.test' . $GLOBALS['__links'][ is_object( $post ) ? $post->ID : $post ]; }

// Re-include registers the hook now that add_action exists (the first include
// ran before the stub, so the registrar call was skipped as undefined).
// Registration itself is exercised directly:
snt_abilities_404_log_register();
$ab = $GLOBALS['__abilities']['signal-noise/get-404-log'] ?? null;
ok( is_array( $ab ), 'ability: signal-noise/get-404-log registered (no bare REST route)' );
ok( 'object' === ( $ab['input_schema']['type'] ?? null ) && array() === ( $ab['input_schema']['default'] ?? null ),
	'ability: input schema is an object with a top-level default (bodyless GET law)' );
ok( true === ( $ab['meta']['annotations']['readonly'] ?? null ), 'ability: annotated readonly' );
ok( 'snt_ability_perm_manage_options' === ( $ab['permission_callback'] ?? '' ), 'ability: manage_options-gated' );

$GLOBALS['__opts'] = array();
sn_404_log_record( '/first-broken', 'https://ref.example/a' );
sn_404_log_record( '/second-broken', '' );
sn_404_log_record( '/second-broken', '' );
$res = snt_ability_get_404_log( null );
ok( 2 === ( $res['total'] ?? 0 ), 'ability: total counts the actionable log' );
ok( 2 === count( $res['entries'] ?? array() ), 'ability: entries returned' );
$paths = array_map( static function ( $r ) { return $r['path']; }, $res['entries'] );
ok( in_array( '/first-broken', $paths, true ) && in_array( '/second-broken', $paths, true ), 'ability: rows carry the broken paths' );
$row0 = $res['entries'][0];
ok( isset( $row0['count'], $row0['first_seen'], $row0['last_seen'], $row0['referer'], $row0['suggested'] ),
	'ability: each row carries count/first_seen/last_seen/referer/suggested' );

// Cap: never more than SN_404_LOG_ABILITY_MAX entries.
$GLOBALS['__opts'] = array();
for ( $i = 0; $i < SN_404_LOG_ABILITY_MAX + 20; $i++ ) { sn_404_log_record( '/cap-miss-' . $i, '' ); }
$res = snt_ability_get_404_log( null );
ok( SN_404_LOG_ABILITY_MAX === count( $res['entries'] ), 'ability: entries capped at SN_404_LOG_ABILITY_MAX' );
ok( $res['total'] >= SN_404_LOG_ABILITY_MAX, 'ability: total still reports the full actionable size' );


// ══════════════════════════════════════════════════════════════════════════
// v10.47.0 — the live-traffic gap.
//
// Every path below was pulled off juanlentino.com's REAL 404 log on
// 2026-08-05, where 200 of 200 slots were occupied and ~95% of them were
// scanner probes that sn_404_should_capture() waved through. That matters
// beyond tidiness: the log is a 200-entry FIFO, so probe traffic was
// EVICTING genuine broken links before the owner ever saw them.
//
// The old filter's extension list covered .php/.env/.sql/.bak but not .key,
// .pem, .zip, .gz or .xml, and had no rule at all for extensionless
// credential filenames, traversal markers, or appliance endpoints.
// ══════════════════════════════════════════════════════════════════════════
echo "\n-- v10.47.0: probes observed live that used to slip through --\n";

$live_probes = array(
	// Key / certificate material (no covered extension).
	'/server.key', '/myserver.key', '/privatekey.key', '/key.pem',
	'/etc/ssl/private/server.key',
	// Extensionless credential files.
	'/id_rsa', '/id_dsa',
	// Archives — a dump by another name.
	'/backup.zip', '/backup.tar.gz',
	// FTP client credential stores.
	'/filezilla.xml', '/sitemanager.xml',
	// Version-control metadata beyond .git/.svn.
	'/CVS/root',
	// Path traversal / process introspection.
	'/@fs/proc/self/environ',
	// Framework + appliance endpoints.
	'/actuator/heapdump', '/tika', '/server-status',
	// wp-config variants the substring list missed.
	'/wp-config-backup1.txt', '/wp-config.dump',
);
foreach ( $live_probes as $probe ) {
	ok( sn_404_should_capture( $probe ) === false, "filter: live probe $probe suppressed" );
}

// The filter must stay a scalpel. These are content-shaped and MUST survive —
// each one is a near-miss of the earlier over-broad patterns.
$must_survive = array(
	'/notes/my-ssh-key-workflow',   // 'ssh' as prose, not /.ssh
	'/notes/backup-strategies',     // 'backup' as a word, not /backup
	'/uses/keyboards',              // starts with 'key'
	'/notes/design-tokens',
	'/archive',                     // a plausible human path
	'/contact-us',
);
foreach ( $must_survive as $keep ) {
	ok( sn_404_should_capture( $keep ) === true, "filter: content path $keep still captured" );
}

// ── The classifier: what makes a 404 ACTIONABLE ──
// A redirect only makes sense for a path that resembles something real or that
// something on this site actually linked to. Reuses the shipped levenshtein
// suggester rather than adding a blocklist to maintain.
echo "\n-- v10.47.0: actionable classification --\n";
$candidates = array( '/notes/design-tokens', '/notes/provenance', '/about', '/uses' );

ok( true === sn_404_is_actionable( '/notes/desing-tokens', array( 'referer' => '' ), $candidates, 'x.test' ),
	'classify: a typo of a real path is actionable (suggester finds it)' );
ok( false === sn_404_is_actionable( '/graphql', array( 'referer' => '' ), $candidates, 'x.test' ),
	'classify: a path resembling nothing published is NOT actionable' );
// v10.48.0 — THE REFERER SIGNAL IS WITHDRAWN.
//
// v10.47.0 promoted any 404 carrying a SAME-SITE referer, reasoning that a real
// link on this site pointing at a dead path is worth fixing. Driving it live
// disproved that in one screen: 20 of 26 "actionable" rows had been promoted by
// referer, and every one was machine noise —
//
//     /phpinfo   /_profiler/phpinfo   /*
//     /comments/3135222639369717147
//     /notes/author/juanlentino/1292302496560214719
//
// A crawler walking the site sends a same-site referer BY DEFINITION, so the
// rule promoted everything a bot touched. The v10.47.0 comment correctly said an
// off-site referer is attacker-controlled, then failed to notice the header is
// client-controlled whatever host it names. Similarity alone already found every
// genuine broken link in that sample (/provenance/verify, /es/about,
// /contact-us), so the signal was contributing noise and nothing else.
ok( false === sn_404_is_actionable( '/graphql', array( 'referer' => 'https://x.test/notes/provenance' ), $candidates, 'x.test' ),
	'classify: a SAME-site referer no longer promotes (a crawler walking the site sends one by definition)' );
ok( false === sn_404_is_actionable( '/graphql', array( 'referer' => 'https://evil.example/scan' ), $candidates, 'x.test' ),
	'classify: an off-site referer does not promote either' );
ok( true === sn_404_is_actionable( '/provenance/verify', array( 'referer' => '' ), array( '/verify', '/about' ), 'x.test' ),
	'classify: a genuine broken link is still caught on SIMILARITY alone (/provenance/verify → /verify, the real one found live)' );

// ── Live shapes that reached the actionable list in v10.47.0 and must not ──
echo "\n-- v10.48.0: shapes observed promoted-in-error on live --\n";
foreach ( array( '/phpinfo', '/_profiler/phpinfo', '/_profiler/latest' ) as $probe ) {
	ok( sn_404_should_capture( $probe ) === false, "filter: $probe suppressed (a probe with no file extension to catch it)" );
}
// Real site paths with a long random numeric segment appended — crawler fuzzing.
// A bare run of 12+ digits is never a human-authored URL on this site.
foreach ( array(
	'/comments/3135222639369717147',
	'/notes/feed/7303705357382288316',
	'/notes/author/juanlentino/page/2/5647404611493882123',
) as $fuzz ) {
	ok( sn_404_should_capture( $fuzz ) === false, "filter: numeric-fuzz path $fuzz suppressed" );
}
// …but ordinary numbers in a URL stay welcome.
foreach ( array( '/notes/page/2', '/2026/08/my-post', '/notes/top-10-tools' ) as $keep_num ) {
	ok( sn_404_should_capture( $keep_num ) === true, "filter: legitimate numeric path $keep_num still captured" );
}

// ── Partition drives the admin: cards for signal, one collapsed row for noise ──
$log = array(
	'/notes/desing-tokens' => array( 'count' => 3, 'referer' => '' ),
	'/abou'                => array( 'count' => 1, 'referer' => '' ),
	'/graphql'             => array( 'count' => 9, 'referer' => '' ),
	'/tika'                => array( 'count' => 7, 'referer' => '' ),
);
$part = sn_404_log_partition( $log, $candidates, 'x.test' );
ok( 2 === count( $part['actionable'] ), 'partition: the two near-misses land in actionable' );
ok( 2 === count( $part['probes'] ), 'partition: the two unrecognizable paths land in probes' );
ok( isset( $part['actionable']['/notes/desing-tokens'] ), 'partition: keyed by path, entry preserved' );
ok( 16 === array_sum( array_column( $part['probes'], 'count' ) ), 'partition: probe hit counts are retained for the collapsed row' );

// ── Eviction must never drop signal to make room for noise ──
echo "\n-- v10.47.0: eviction prefers probes --\n";
$over = array();
for ( $i = 0; $i < SN_404_LOG_MAX + 10; $i++ ) { $over[ '/probe-' . $i ] = array( 'count' => 1, 'referer' => '' ); }
$over['/notes/desing-tokens'] = array( 'count' => 1, 'referer' => '' );  // the one real signal, added LAST
$kept = sn_404_log_evict( $over, $candidates, 'x.test' );
ok( count( $kept ) <= SN_404_LOG_MAX, 'evict: result respects the cap' );
ok( isset( $kept['/notes/desing-tokens'] ), 'evict: the actionable entry SURVIVES a flood of probes (the live bug — noise was evicting signal)' );


/* ════════════════════════════════════════════════════════════════════════
 * v13.109.7 — the suggester's noise floor, measured rather than guessed
 *
 * Live 404 log, 2026-09-10: 192 paths presented as actionable, 8 classified as
 * probes. EVERY wrong suggestion in it scored exactly 66.7% against a 65.0
 * floor. similar_text's percent is 2*matched/(len1+len2), and weak pairs land on
 * two thirds repeatedly, so the floor sat 1.7 points below where noise clusters.
 *
 * The harm was not hypothetical: /about.php7 -> /about was accepted, so a
 * scanner probe became a permanent 301 in site configuration.
 * ════════════════════════════════════════════════════════════════════════ */

echo "\n-- v13.109.7: the noise floor --\n";

// The four pairs observed live, with the percent each actually scores.
$sn_noise = array(
	array( 'account', 'about' ),
	array( 'metrics', 'services' ),
	array( 'falsifiability', 'accessibility' ),
	array( 'users.js', 'uses' ),
);
foreach ( $sn_noise as $pair ) {
	$pct = 0.0;
	similar_text( $pair[0], $pair[1], $pct );
	ok( round( $pct, 1 ) === 66.7, "noise pair scores 66.7% as measured live: {$pair[0]} vs {$pair[1]}" );
	ok( $pct < SN_404_SUGGEST_MIN_PCT, "...and is now BELOW the floor: {$pair[0]}" );
}
// The one good suggestion in the same log must survive.
$sn_good = 0.0;
similar_text( 'as-substrate.js', 'as-substrate', $sn_good );
ok( $sn_good >= SN_404_SUGGEST_MIN_PCT, 'the genuine typo suggestion still clears the floor (88.9%)' );
// Guard the guard: a floor at or below 66.7 would readmit every pair above.
ok( SN_404_SUGGEST_MIN_PCT > 66.7, 'the floor sits ABOVE the value weak matches cluster at' );

echo "\n-- v13.109.7: non-content paths are never logged as broken links --\n";

// Each of these was in the live log WITH a wrong suggestion attached.
$sn_reject = array(
	'/about.php7'                 => 'a scanner probe that was accepted into a permanent 301',
	'/apis/controllers/users.js'  => 'a .js path offered /about/uses',
	'/api/account'                => 'an infra namespace offered /about',
	'/_sn/login-guard/version'    => 'our own infra offered /contact/personal',
	'/metrics'                    => 'offered /services',
	'/graphql'                    => 'scanner staple',
);
foreach ( $sn_reject as $sn_path => $sn_why ) {
	ok( false === sn_404_should_capture( $sn_path ), "not captured ($sn_why): $sn_path" );
}

// NEGATIVE CONTROLS — the filter must not eat real broken links.
$sn_keep = array(
	'/notes/desing-tokens'   => 'a genuine typo of a published slug',
	'/tag/falsifiability'    => 'a real tag archive: still logged, just no longer mis-suggested',
	'/notes/hero.png'        => 'a linkable asset a human could have linked to',
	'/resume.pdf'            => 'a moved PDF',
	'/start-here'            => 'a real moved page',
);
foreach ( $sn_keep as $sn_path => $sn_why ) {
	ok( true === sn_404_should_capture( $sn_path ), "STILL captured ($sn_why): $sn_path" );
}


// ── v13.109.9: three classes observed on the LIVE log 2026-09-10, each sitting
// in the actionable list demanding its own redirect decision.
// sn_404_log_actionable() re-runs this filter on READ, so broadening it clears
// the existing log without mutating the stored option. ──
foreach ( array( '/es/music', '/es/contact', '/es/about', '/es/services', '/es/resume', '/es/privacy-policy', '/en/privacy-policy', '/nl/privacy-policy', '/pt-br/about', '/en-gb/contact', '/cv-ru/about' ) as $locale_probe ) {
	ok( ! sn_404_should_capture( $locale_probe ), "locale probe rejected: $locale_probe" );
}
foreach ( array( '/cv/Hera', '/cv/hera/x', '/r/Hera' ) as $own_link ) {
	ok( true === sn_404_should_capture( $own_link ), "a mistyped coded link is logged, /cv/ is the site's own: $own_link" );
}
foreach ( array( '/_next/static', '/_vercel/routes', '/_nuxt/entry.js', '/__webpack/hot' ) as $build_probe ) {
	ok( ! sn_404_should_capture( $build_probe ), "build-namespace probe rejected: $build_probe" );
}
foreach ( array( '/app/(group)/layout', '/(marketing)/page' ) as $paren_probe ) {
	ok( ! sn_404_should_capture( $paren_probe ), "route-group artefact rejected: $paren_probe" );
}

// ── THE CONTROLS THAT MATTER. Over-rejection swallows a real broken link, which
// is worse than the noise it removes. ──
foreach ( array(
	'/roadmap',                 // live, 7 hits
	'/tag/music-provenance',    // a real tag archive, 7 hits
	'/notes/tag/ai-detection',  // real, 4 hits
	'/notes/desing-tokens',     // a genuine typo of a published note
	'/es',                      // two letters but a SINGLE segment, not a locale prefix
	'/essays/on-provenance',    // starts with "es"; the segment is not two letters
	'/uses',                    // the real page /uSs was mangling
	'/notes/page/2',            // digits, under the 12-digit floor
	'/resume.pdf',              // a linkable extension
) as $real ) {
	ok( sn_404_should_capture( $real ), "STILL ACTIONABLE (negative control): $real" );
}

// ── What the ability answers: a cleaned path, the referring host ──
echo "\n-- the ability answers a cleaned path and the referring host --\n";
$GLOBALS['__links'] = array( 1 => '/notes/design-tokens/', 2 => '/about/' );
$GLOBALS['__opts']  = array( SN_404_LOG_OPT => array(
	'/notes/desing-tokens'             => array( 'count' => 3, 'first_seen' => 100, 'last_seen' => 900, 'referer' => 'https://www.Ref.example/some/page?with=words' ),
	'/Notes/Older-Post'                => array( 'count' => 2, 'first_seen' => 45, 'last_seen' => 850, 'referer' => '' ),
	'/notes/other words; also written' => array( 'count' => 2, 'first_seen' => 70, 'last_seen' => 800, 'referer' => '/a/relative/one' ),
	'/notes/some words, written here!' => array( 'count' => 5, 'first_seen' => 50, 'last_seen' => 700, 'referer' => 'https://second.example/' ),
	'/abuot/someone@mail'              => array( 'count' => 1, 'first_seen' => 55, 'last_seen' => 500, 'referer' => 'https://not a host/x' ),
	'/abuot'                           => array( 'count' => 4, 'first_seen' => 40, 'last_seen' => 400, 'referer' => 'https://x.test/notes/' ),
) );
$res  = snt_ability_get_404_log( null );
$rows = array_column( $res['entries'], null, 'path' );
ok( array( '/notes/desing-tokens', '/Notes/Older-Post', '/notes/{text}', '/abuot/{email}', '/abuot' ) === array_keys( $rows ), 'ability: the path is the cleaned one, latest first; an ordinary path reads as it is, letter case included' );
ok( array( 'path' => '/notes/{text}', 'count' => 7, 'first_seen' => 50, 'last_seen' => 800, 'referer' => 'second.example', 'suggested' => '' ) === ( $rows['/notes/{text}'] ?? null ), 'ability: paths that clean to one text are one row: hits added, first and last seen kept, the latest referrer there is' );
ok( array( 'ref.example', '', '(invalid)', 'x.test' ) === array_map( static fn( $p ) => $rows[ $p ]['referer'] ?? null, array( '/notes/desing-tokens', '/Notes/Older-Post', '/abuot/{email}', '/abuot' ) ), 'ability: the referrer is its hostname, empty when there is none' );
ok( '/notes/design-tokens' === $rows['/notes/desing-tokens']['suggested'] && '/about' === $rows['/abuot']['suggested'], 'ability: the suggestion is computed from the logged path' );
ok( 6 === $res['total'] && 17 === array_sum( array_column( $res['entries'], 'count' ) ), 'ability: total still counts the logged paths, and the hits add up to the log' );
$GLOBALS['__opts'] = array( SN_404_LOG_OPT => array() );
for ( $i = 0; $i < SN_404_LOG_ABILITY_MAX; $i++ ) { $GLOBALS['__opts'][ SN_404_LOG_OPT ][ $i ? "/kept-$i" : '/kept/as words, first' ] = array( 'count' => 1, 'first_seen' => 9, 'last_seen' => 900 - $i, 'referer' => '' ); }
$GLOBALS['__opts'][ SN_404_LOG_OPT ]['/past-the-cap'] = array( 'count' => 1, 'first_seen' => 9, 'last_seen' => 5, 'referer' => '' );
$GLOBALS['__opts'][ SN_404_LOG_OPT ]['/kept/as words, second'] = array( 'count' => 6, 'first_seen' => 3, 'last_seen' => 4, 'referer' => '' );
$res = snt_ability_get_404_log( null );
ok( SN_404_LOG_ABILITY_MAX === count( $res['entries'] ) && '/kept/{text}' === $res['entries'][0]['path'] && 7 === $res['entries'][0]['count'] && 3 === $res['entries'][0]['first_seen'] && ! in_array( '/past-the-cap', array_column( $res['entries'], 'path' ), true ), 'ability: past the row cap a path still adds to the row it belongs to, and opens none' );
$GLOBALS['__links'] = array();

// ── Bounds: ordinary lengths are kept ──
echo "\n-- the log keeps paths of ordinary length --\n";
$at = '/' . str_repeat( 'a', 299 );
ok( true === sn_404_should_capture( $at ) && false === sn_404_should_capture( $at . 'a' ), 'filter: a path of 300 bytes is kept, one of 301 is not' );
$GLOBALS['__opts'] = array( SN_404_LOG_OPT => array( $at . 'a' => array( 'count' => 1, 'first_seen' => 1, 'last_seen' => 1, 'referer' => '' ) ) );
ok( array() === sn_404_log_actionable(), 'actionable: a longer one already stored is not shown' );
sn_404_log_record( '/missing', 'https://ref.example/' . str_repeat( 'b', 5000 ) );
$log = sn_404_log_all();
ok( array( '/missing' ) === array_keys( $log ) && 300 === strlen( $log['/missing']['referer'] ) && 'ref.example' === wp_parse_url( $log['/missing']['referer'], PHP_URL_HOST ), 'record: the next write drops it, and a referrer is stored up to 300 characters, its host intact' );

// ── The similarity floor: the lengths alone can rule a pair out ──
echo "\n-- pairs that cannot reach the floor are not compared --\n";
$plain = static function ( $path, $cands ) { // the rule itself, every pair compared.
	$best = ''; $top = array( PHP_INT_MAX, 0.0 );
	foreach ( $cands as $c ) {
		similar_text( basename( $path ), basename( $c ), $pct );
		$lev = levenshtein( basename( $path ), basename( $c ) );
		if ( $pct >= SN_404_SUGGEST_MIN_PCT && ( $lev < $top[0] || ( $lev === $top[0] && $pct > $top[1] ) ) ) { $best = $c; $top = array( $lev, $pct ); }
	}
	return $best;
};
$same = true;
for ( $n = 1; $n <= 40; $n++ ) {
	for ( $m = 1; $m <= 40; $m++ ) {
		$pair = array( '/' . str_repeat( 'a', $n ), '/x/' . str_repeat( 'a', $m ) );
		$same = $same && $plain( $pair[0], array( $pair[1] ) ) === sn_404_suggest_target( $pair[0], array( $pair[1] ) );
	}
}
ok( $same && '/x/' . str_repeat( 'a', 16 ) === sn_404_suggest_target( '/' . str_repeat( 'a', 9 ), array( '/x/' . str_repeat( 'a', 16 ) ) ) && '' === sn_404_suggest_target( '/' . str_repeat( 'a', 9 ), array( '/x/' . str_repeat( 'a', 17 ) ) ), 'suggest: the answer is the same at every pair of lengths, 9 against 16 (72% at best) included' );
$long  = str_repeat( 'ab', 4000 );
$short = str_repeat( 'ab', 1000 );
$t     = hrtime( true ); similar_text( $long, $short ); $one = hrtime( true ) - $t;
$t     = hrtime( true ); sn_404_suggest_target( '/' . $long, array_fill( 0, 5, '/x/' . $short ) ); $five = hrtime( true ) - $t;
ok( $five < $one, 'suggest: five pairs whose lengths rule them out take less time than comparing one' );

// ── A full log compares a path with the published ones once ──
echo "\n-- a full log compares each path once --\n";
$GLOBALS['__links'] = array( 1 => '/notes/design-tokens/', 2 => '/about/', 3 => '/' );
$GLOBALS['__reads'] = 0;
ok( array( '/notes/design-tokens/', '/about/' ) === sn_404_published_paths() && 0 === $GLOBALS['__reads'], 'published paths: read as whole posts, so no permalink reads its post again' );
class Counted_Path { public static $asked = 0; public function __toString() { ++self::$asked; return '/notes/design-tokens'; } }
$over = array();
for ( $i = 0; $i < SN_404_LOG_MAX; $i++ ) { $over[ '/other-' . $i ] = array( 'count' => 1, 'referer' => '' ); }
$over['/notes/desing-tokens'] = array( 'count' => 1, 'referer' => '' );
$full  = sn_404_log_evict( $over, array( new Counted_Path() ) );
$first = Counted_Path::$asked; Counted_Path::$asked = 0;
$next  = sn_404_log_evict( $full + array( '/another-one' => array( 'count' => 1, 'referer' => '' ) ), array( new Counted_Path() ) );
ok( SN_404_LOG_MAX + 1 === $first && 1 === Counted_Path::$asked, 'evict: entries stored without an answer are compared once, and the next miss compares only its own path' );
ok( SN_404_LOG_MAX === count( $next ) && isset( $next['/notes/desing-tokens'], $next['/another-one'] ) && ! isset( $next['/other-0'], $next['/other-1'] ), 'evict: the near miss stays and the oldest of the others leaves' );
Counted_Path::$asked = 0;
$unread = sn_404_log_evict( $over, array() );
sn_404_log_evict( $unread + array( '/another-one' => array( 'count' => 1, 'referer' => '' ) ), array( new Counted_Path() ) );
ok( SN_404_LOG_MAX + 1 === Counted_Path::$asked, 'evict: with no published path to compare with, no answer is kept, and the next miss compares them all' );
$GLOBALS['__opts']  = array( SN_404_LOG_OPT => $next );
$GLOBALS['__links'] = array( 1 => '/notes/design-tokens/', 2 => '/notes/another-one-more/' ); // the second one was published since.
sn_404_log_record( '/another-one', '' );
sn_404_log_record( '/one-new-path', '' );
$log = sn_404_log_all();
ok( SN_404_LOG_MAX === count( $log ) && 2 === $log['/another-one']['count'], 'record: a full log stays at its cap' );
for ( $i = 0; $i < SN_404_LOG_MAX; $i++ ) { sn_404_log_record( '/flood-' . $i, '' ); }
$log = sn_404_log_all();
ok( isset( $log['/another-one'], $log['/notes/desing-tokens'] ) && ! isset( $log['/one-new-path'] ), 'record: a path asked for again is compared again, so one that is near a page published since then keeps its place' );

echo "\n$passes passed, $fails failed\n";
exit( $fails === 0 ? 0 : 1 );
