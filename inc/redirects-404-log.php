<?php
/**
 * Signal & Noise Tools — front-end 404 capture log (B2, v8.10.0).
 *
 * A capped, aggregating option (`sn_404_log`) of paths that hit a real front-end
 * 404, so the owner can spot broken inbound links and turn the worst offenders
 * into redirects (B1). Pure data layer — the template_redirect capture hook that
 * feeds it lives in inc/redirects-handler.php.
 *
 * Aggregating (path-keyed with a hit count), not append-only: a link a bot
 * hammers 10,000 times is ONE row with count 10000, not 10,000 rows. That bounds
 * both the option size and the signal. A junk filter keeps the exec/probe noise
 * (wp-login.php, /.env, vendor/phpunit RCE probes) out entirely.
 *
 *   '/broken-path' => array( 'count' => int, 'first_seen' => ts, 'last_seen' => ts, 'referer' => str )
 *
 * An entry also carries 'near' (bool) once a full log has compared its path with
 * the published ones: see sn_404_log_evict().
 *
 * @package SignalNoiseTools
 * @since 8.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/unmatched-paths-clean.php'; // The form of a missing page's path the ability answers with.

if ( ! defined( 'SN_404_LOG_OPT' ) ) {
	define( 'SN_404_LOG_OPT', 'sn_404_log' );
}
if ( ! defined( 'SN_404_LOG_MAX' ) ) {
	define( 'SN_404_LOG_MAX', 200 );
}
/** The longest path the log keeps, and the most it stores of a referring address. */
if ( ! defined( 'SN_404_TEXT_MAX' ) ) {
	define( 'SN_404_TEXT_MAX', 300 );
}

/**
 * Should this 404 path be logged? Filters out the site root, a path longer than
 * SN_404_TEXT_MAX, and the executable / config-file probes automated scanners
 * fire in bulk (they aren't broken links an owner can fix, and they'd swamp the
 * log). Everything content-shaped passes.
 *
 * @param string $path Request path (any form; normalized here).
 * @return bool True to capture, false to ignore.
 */
function sn_404_should_capture( $path ) {
	$path = sn_redirects_normalize_path( $path );
	if ( '/' === $path || strlen( $path ) > SN_404_TEXT_MAX ) {
		return false;
	}
	$lower = strtolower( $path );
	// Executable / config / dump extensions — never a legit content 404.
	//
	// v10.47.0: widened after a live audit found 200 of 200 log slots occupied and
	// ~95% of them probes this list waved through. The additions are the families
	// it had no rule for: key + certificate material (.key/.pem/.crt/…), archives
	// (a dump by another name), and heap/log dumps. NOT added: .xml — /license.xml
	// and the sitemaps are real surfaces here, and a genuine 404 on one is worth
	// seeing; the two .xml probes observed live are caught by filename below.
	if ( preg_match( '#\.(php|phtml|asp|aspx|jsp|cgi|env|git|sql|bak|old|ini|conf|config|sh|py|yml|yaml|json|lock|key|pem|crt|cer|p12|pfx|jks|asc|zip|gz|tgz|tar|rar|7z|dump|log|pwd|war|jar|sqlite|db3|swp|save|orig|rej)$#', $lower ) ) {
		return false;
	}
	// v10.47.0: extensionless credential + client-config filenames. Matched on the
	// BASENAME exactly, never as a substring, so /notes/my-ssh-key-workflow and
	// /uses/keyboards are untouched.
	$probe_files = array(
		'id_rsa', 'id_dsa', 'id_ecdsa', 'id_ed25519', 'known_hosts', 'authorized_keys',
		'.netrc', '.npmrc', '.pgpass', '.bash_history', 'credentials', 'heapdump',
		'filezilla.xml', 'sitemanager.xml', 'recentservers.xml',
	);
	if ( in_array( basename( $lower ), $probe_files, true ) ) {
		return false;
	}
	// Browser/OS auto-requested assets: a missing one is an agent default, not a
	// human-followable broken link (matched by name, so a real missing content
	// image like /notes/hero.png still surfaces).
	if ( preg_match( '#^/(apple-touch-icon[\w.-]*\.png|apple-touch-icon-precomposed\.png|favicon\.ico|browserconfig\.xml|apple-app-site-association)$#', $lower ) ) {
		return false;
	}
	// Author archives, at the root or under the notes base: inc/security-headers.php
	// answers them by rule, so one is never a link an owner fixes. Normalization
	// strips the trailing slash, so match the bare base as well as any name under it.
	if ( preg_match( '#^(?:/notes)?/author(?:/|$)#', $lower ) ) {
		return false;
	}
	// Substrings that mark an infra path or a known probe campaign.
	//
	// v10.47.0 additions, each observed live: 'wp-config' (the substring list had
	// wp-login and wp-admin but not the file that holds the DB password, so
	// /wp-config-backup1.txt and /wp-config.dump both logged); version-control
	// metadata beyond .git/.svn; process-introspection and path-traversal markers;
	// and the framework/appliance endpoints that make up most scanner sweeps.
	$probes = array(
		'wp-login', 'wp-admin', 'wp-config', 'xmlrpc', '/wp-json',
		'/.git', '/.env', '/.svn', '/.hg', '/.bzr', '/cvs/',
		'.htaccess', '.ds_store', '/vendor/', '/wp-includes/', '/wp-content/',
		'phpunit', 'eval-stdin', 'phpinfo', '/_profiler', '/cgi-bin/', '/.well-known/acme',
		// Traversal + process introspection.
		'/proc/', '@fs', '..', '%2e%2e',
		// Framework / appliance / monitoring endpoints.
		'/actuator', '/boaform', '/hnap', '/goform', 'server-status', 'server-info',
		'/solr', '/struts', '/telescope', '/jenkins', '/tika', '/druid',
	);
	foreach ( $probes as $needle ) {
		if ( false !== strpos( $lower, $needle ) ) {
			return false;
		}
	}
	// Single-segment scanner guesses (CMS location, admin panels, backup/dump dirs).
	// Matched EXACTLY — never as a substring — so a real path like /news, /renew, or
	// /database-design is never suppressed by /new or /db.
	$guesses = array(
		'/wp', '/wordpress', '/joomla', '/drupal', '/typo3', '/magento', '/cms', '/site',
		'/admin', '/administrator', '/login', '/signin', '/user', '/users', '/account',
		'/panel', '/dashboard', '/cpanel', '/phpmyadmin', '/pma', '/mysql', '/db', '/database', '/sql',
		'/backup', '/backups', '/bak', '/old', '/new', '/dump', '/config', '/configuration',
		'/setup', '/install', '/test', '/dev', '/staging', '/tmp', '/temp', '/shell', '/cmd', '/api',
		// v13.109.7, each observed live in the 404 log with a wrong suggestion
		// attached: /metrics was offered /services, /health and /status are the
		// same shape, /graphql and /debug are scanner staples.
		'/metrics', '/health', '/status', '/graphql', '/debug', '/actuator', '/console', '/swagger',
	);
	if ( in_array( $lower, $guesses, true ) ) {
		return false;
	}
	// v13.109.7: a path carrying a FILE EXTENSION this site never publishes is not
	// a broken link. Observed live: /about.php7 was suggested -> /about and the
	// suggestion was accepted, so a vulnerability-scanner probe is now a permanent
	// 301 in site configuration. /apis/controllers/users.js was offered /about/uses.
	// Content here is extensionless; the genuine exceptions (a real missing image,
	// a moved PDF) are handled by the allowlist below rather than by letting every
	// extension through.
	$ext = strtolower( (string) pathinfo( $lower, PATHINFO_EXTENSION ) );
	if ( '' !== $ext ) {
		// Assets a human could genuinely have linked to and that we may want to fix.
		$linkable = array( 'pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'txt', 'xml', 'ics' );
		if ( ! in_array( $ext, $linkable, true ) ) {
			return false;
		}
	}
	// Infrastructure namespaces. A 404 under these is worth knowing about, but it
	// is never answered by redirecting to a content page -- and the basename-only
	// matcher will happily offer one (/_sn/login-guard/version -> /contact/personal).
	// v13.109.9: `_next`, `_nuxt` and `_vercel` join them. Observed live on the
	// 404 log 2026-09-10 as /_next/static and /_vercel/routes -- a scanner
	// fingerprinting the stack, offered a redirect to a content page each.
	$infra_prefixes = array( '/api/', '/apis/', '/_sn/', '/v1/', '/v2/', '/graphql', '/rest/', '/oauth', '/.well-known/', '/_next/', '/_nuxt/', '/_vercel/', '/__' );
	foreach ( $infra_prefixes as $prefix ) {
		if ( 0 === strpos( $lower, $prefix ) ) {
			return false;
		}
	}
	// v13.109.9: a two-letter language prefix. This site publishes nothing
	// under one (its Spanish pages live at their own slugs, /musica/ and the
	// like, never under /es/: inc/bilingual.php), so /es/about is recon or a translation-plugin
	// scan, never a link an owner fixes. Observed live 2026-09-10: eight of the
	// twenty-five actionable rows were /es/, /en/ or /nl/ variants of real pages,
	// each demanding its own redirect decision.
	//
	// Anchored to a two-letter FIRST SEGMENT followed by more path, so a real
	// single-segment page keeps working: /es alone is not matched, and neither is
	// /essays/… -- the segment must be exactly two letters. A regional form
	// (/en-gb/, /pt-br/) is matched too. /cv/ is the site's own: a mistyped coded
	// link (inc/link-codes.php) is logged under it as it is under /r/.
	if ( preg_match( '#^/(?!cv/)[a-z]{2}(-[a-z]{2})?/.+#', $lower ) ) {
		return false;
	}

	// v13.109.9: a literal parenthesis. Next.js route groups serialise as
	// /app/(group)/layout, which a scanner replays verbatim; no URL this site
	// publishes contains one, and none is reachable by typing.
	if ( false !== strpos( $lower, '(' ) || false !== strpos( $lower, ')' ) ) {
		return false;
	}

	// v10.48.0: a path SEGMENT that is a bare run of 12+ digits. Observed live as
	// real site paths with a random 19-digit suffix bolted on —
	// /comments/3135222639369717147, /notes/feed/7303705357382288316 — which is
	// crawler fuzzing, not a URL anyone typed or linked. The floor is 12 so that
	// ordinary numbers in a URL (/notes/page/2, /2026/08/…, /top-10-tools) are
	// untouched; nothing this site publishes uses a 12-digit identifier.
	foreach ( explode( '/', $lower ) as $segment ) {
		if ( '' !== $segment && preg_match( '/^\d{12,}$/', $segment ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The 404 log filtered to actionable broken links only — the raw store minus any
 * entry the current sn_404_should_capture() rejects. This lets a broadened filter
 * retroactively hide junk logged under an older, narrower ruleset WITHOUT mutating
 * the stored option on read. The admin surface + its "N broken paths" count read
 * through this; the raw sn_404_log_all() stays the source of truth for writes.
 *
 * @return array<string,array{count:int,first_seen:int,last_seen:int,referer:string}>
 */
function sn_404_log_actionable() {
	$out = array();
	foreach ( sn_404_log_all() as $path => $entry ) {
		if ( sn_404_should_capture( $path ) ) {
			$out[ $path ] = $entry;
		}
	}
	return $out;
}

/**
 * The full 404 log, path-keyed.
 *
 * @return array<string,array{count:int,first_seen:int,last_seen:int,referer:string,near?:bool}>
 */
function sn_404_log_all() {
	$log = get_option( SN_404_LOG_OPT, array() );
	return is_array( $log ) ? $log : array();
}

/**
 * Record a 404 hit. Aggregates onto an existing path (bump count + last_seen +
 * latest referer) or inserts a new one; enforces the FIFO cap on distinct paths.
 * Junk paths (sn_404_should_capture) are silently ignored.
 *
 * @param string $uri     Request URI (may include a query string).
 * @param string $referer Referring URL, if any.
 * @return bool True if the hit was recorded, false if filtered out.
 */
function sn_404_log_record( $uri, $referer = '' ) {
	if ( ! sn_404_should_capture( $uri ) ) {
		return false;
	}
	$path    = sn_redirects_normalize_path( $uri );
	$referer = substr( trim( (string) $referer ), 0, SN_404_TEXT_MAX );
	$now     = time();
	$log     = sn_404_log_all();

	// Self-heal: drop any entry a since-broadened filter now rejects (logged under
	// an older, narrower ruleset). Free — we are already rewriting the option below.
	foreach ( array_keys( $log ) as $stale ) {
		if ( ! sn_404_should_capture( $stale ) ) {
			unset( $log[ $stale ] );
		}
	}

	if ( isset( $log[ $path ] ) ) {
		$log[ $path ]['count']     = (int) $log[ $path ]['count'] + 1;
		$log[ $path ]['last_seen'] = $now;
		unset( $log[ $path ]['near'] ); // Asked for again: compared again, with the pages published now.
		if ( '' !== $referer ) {
			$log[ $path ]['referer'] = $referer;
		}
	} else {
		$log[ $path ] = array(
			'count'      => 1,
			'first_seen' => $now,
			'last_seen'  => $now,
			'referer'    => $referer,
		);
	}
	// v10.47.0: cap by CLASS, not arrival order. A plain FIFO let a scanner sweep
	// evict genuine broken links before the owner saw them — the log was lossy in
	// exactly the entries it exists to surface. Guarded so the data layer keeps
	// working if the suggester module is ever loaded without the post layer.
	if ( count( $log ) > SN_404_LOG_MAX ) {
		$log = function_exists( 'sn_404_published_paths' )
			? sn_404_log_evict( $log, sn_404_published_paths(), (string) wp_parse_url( home_url(), PHP_URL_HOST ) )
			: array_slice( $log, -SN_404_LOG_MAX, null, true );
	}
	// Non-autoloaded: this log is read only in wp-admin and can hold 200 entries —
	// it has no business in the autoload bundle loaded on every front-end request.
	update_option( SN_404_LOG_OPT, $log, false );
	return true;
}

/**
 * Delete a single logged path (e.g. once the owner has added a redirect for it).
 *
 * @param string $path Path (any form; normalized here).
 * @return bool True if a matching entry existed and was removed.
 */
function sn_404_log_delete( $path ) {
	$path = sn_redirects_normalize_path( $path );
	$log  = sn_404_log_all();
	if ( ! isset( $log[ $path ] ) ) {
		return false;
	}
	unset( $log[ $path ] );
	update_option( SN_404_LOG_OPT, $log );
	return true;
}

/**
 * Clear the entire 404 log.
 *
 * @return bool
 */
function sn_404_log_clear() {
	return delete_option( SN_404_LOG_OPT );
}

// The similar_text percent floor a published slug must clear before it is
// offered as a redirect-target suggestion. Conservative: a weak match prefills
// nothing (an empty box beats a wrong guess the owner rubber-stamps).
//
// v13.109.7: 65.0 -> 72.0. Measured on the live log 2026-09-10, EVERY wrong
// suggestion scored exactly 66.7% -- `account`/`about`, `metrics`/`services`,
// `falsifiability`/`accessibility`, `users.js`/`uses`. similar_text's percent is
// 2*matched/(len1+len2), and weak pairs land on two thirds repeatedly, so the
// old floor sat 1.7 points BELOW the value noise clusters at. The one genuinely
// good suggestion in the same log scored 88.9% (`as-substrate.js` ->
// `as-substrate`), so 72 clears the noise without touching the signal.
//
// The floor is the second line of defence. The first is sn_404_should_capture(),
// which now refuses to log non-content paths at all -- a suggestion is only ever
// as good as the question it answers, and "what should /api/account redirect to?"
// has no right answer.
/**
 * Longest broken-path list either admin surface paints before folding to a count.
 *
 * A 404 log grows without bound. Measured live 2026-09-10: 20 paths, each
 * painted as a full form section, made a 9,101px leaf -- nine screens to reach
 * the Clear button. Busiest first, so the cap drops the tail nobody acts on,
 * and the true total is always printed separately: the cap must never be able
 * to make the log look smaller than it is.
 *
 * Defined HERE, not in either surface, because the classic renderer and the
 * OpenStation leaf are parity-tested against each other -- two copies of this
 * number would pass review and drift on the first edit.
 */
if ( ! defined( 'SN_404_LIST_CAP' ) ) {
	define( 'SN_404_LIST_CAP', 25 );
}

/**
 * Longest redirect-rule list either surface paints. Newest first, so the cap
 * drops the settled tail rather than the rules being worked on.
 */
if ( ! defined( 'SN_REDIRECT_LIST_CAP' ) ) {
	define( 'SN_REDIRECT_LIST_CAP', 50 );
}

if ( ! defined( 'SN_404_SUGGEST_MIN_PCT' ) ) {
	define( 'SN_404_SUGGEST_MIN_PCT', 72.0 );
}

/** Recent 404 rows the get-404-log ability returns at most. */
if ( ! defined( 'SN_404_LOG_ABILITY_MAX' ) ) {
	define( 'SN_404_LOG_ABILITY_MAX', 50 );
}

/**
 * Suggest a redirect target for a 404'd path from the published slug set,
 * using classical string distance only (levenshtein rank, similar_text floor
 * — no AI, fully deterministic). PURE: takes the candidate paths, returns the
 * best candidate path or '' when nothing clears the similarity floor. The
 * WRITE path is untouched — this only prefills the existing audited admin
 * form; the owner still reviews and submits.
 *
 * Comparison surface is the LAST path segment (the slug): '/notes/desing-tokens'
 * should suggest '/notes/design-tokens' even though the prefixes already match.
 *
 * @since 9.81.0
 * @param string   $path       The 404'd path (any form; normalized here).
 * @param string[] $candidates Published candidate paths (e.g. '/notes/design-tokens').
 * @return string Best candidate path, or '' when none clears the floor.
 */
function sn_404_suggest_target( $path, array $candidates ) {
	$path    = sn_redirects_normalize_path( $path );
	$needle  = strtolower( (string) basename( $path ) );
	if ( '' === $needle || '/' === $path ) {
		return '';
	}
	$best      = '';
	$best_pct  = 0.0;
	$best_lev  = PHP_INT_MAX;
	foreach ( $candidates as $candidate ) {
		$candidate = sn_redirects_normalize_path( (string) $candidate );
		if ( '' === $candidate || '/' === $candidate || $candidate === $path ) {
			continue;
		}
		$slug = strtolower( (string) basename( $candidate ) );
		if ( '' === $slug ) {
			continue;
		}
		// The percent below is 200 * shared / both lengths, and two slugs share at
		// most the shorter one: a pair that cannot reach the floor is not compared.
		if ( 200.0 * min( strlen( $needle ), strlen( $slug ) ) / ( strlen( $needle ) + strlen( $slug ) ) < SN_404_SUGGEST_MIN_PCT ) {
			continue;
		}
		$pct = 0.0;
		similar_text( $needle, $slug, $pct );
		if ( $pct < SN_404_SUGGEST_MIN_PCT ) {
			continue;
		}
		$lev = levenshtein( $needle, $slug );
		// Rank: smallest edit distance wins; similar_text percent breaks ties.
		if ( $lev < $best_lev || ( $lev === $best_lev && $pct > $best_pct ) ) {
			$best     = $candidate;
			$best_pct = $pct;
			$best_lev = $lev;
		}
	}
	return $best;
}

/**
 * Is this 404 worth an owner's attention? (v10.47.0)
 *
 * The junk filter above is a BLOCKLIST: cheap, runs on every write, and always
 * one campaign behind — the live audit that prompted this release found it
 * waving through /server.key, /id_rsa and /actuator/heapdump because nobody had
 * added those shapes yet. A blocklist can only ever describe probes someone has
 * already seen.
 *
 * This is the structural complement, and it inverts the question: rather than
 * asking "does this look hostile", it asks "could a redirect for this path even
 * make sense". A redirect is meaningful in exactly two cases:
 *
 *   1. The path resembles something published here — a typo, a renamed slug, a
 *      stale link. That is precisely what sn_404_suggest_target() already
 *      computes (levenshtein rank + a similar_text floor), so the classifier is
 *      the SHIPPED suggester, not a second heuristic to keep in sync.
 * v10.48.0 — THE REFERER SIGNAL WAS WITHDRAWN AFTER ONE RELEASE.
 *
 * v10.47.0 also promoted any 404 arriving with a SAME-site referer, on the
 * reasoning that a real page here pointing at a dead path is worth fixing. It
 * shipped, and driving it on live disproved it immediately: 20 of the 26
 * "actionable" rows had been promoted by referer, and every one was machine
 * noise — /phpinfo, /_profiler/phpinfo, and real paths with a random 19-digit
 * suffix appended (/comments/3135222639369717147).
 *
 * The error is worth naming precisely, because the original comment came close
 * enough to be misleading: it said an OFF-site referer is attacker-controlled
 * and must not count, which is true, and then missed that the header is
 * CLIENT-controlled whatever host it names. Worse, a crawler walking this site
 * sends a same-site referer by definition — so the rule promoted everything a
 * bot happened to touch. Meanwhile similarity alone had already found every
 * genuine broken link in the same sample (/provenance/verify → /verify,
 * /es/about, /contact-us). The signal added noise and nothing else.
 *
 * $entry and $home_host stay in the signature: the classifier is called from
 * three places, the arguments cost nothing, and keeping the seam open means a
 * future signal that IS trustworthy (server-side referer validation, say) has
 * somewhere to land without another round of call-site churn.
 *
 * PURE — takes its candidate set as an argument, so the whole classification is
 * testable without a WP bootstrap.
 *
 * @since 10.47.0 (referer signal withdrawn 10.48.0)
 * @param string   $path       The 404'd path.
 * @param array    $entry      Its log entry. Unused since 10.48.0.
 * @param string[] $candidates Published candidate paths.
 * @param string   $home_host  This site's host. Unused since 10.48.0.
 * @return bool
 */
function sn_404_is_actionable( $path, $entry, array $candidates, $home_host = '' ) {
	unset( $entry, $home_host );  // v10.48.0: referer withdrawn as a signal — see above.
	return '' !== sn_404_suggest_target( $path, $candidates );
}

/**
 * Split a 404 log into the entries worth deciding about and the rest. PURE.
 *
 * The admin renders `actionable` as the per-path cards it always did, and
 * collapses `probes` into a single row with a count and one bulk dismiss —
 * turning 200 individual editorial decisions about traffic no human generated
 * back into zero.
 *
 * @since 10.47.0
 * @param array    $log        Path-keyed log.
 * @param string[] $candidates Published candidate paths.
 * @param string   $home_host  This site's host.
 * @return array{actionable:array,probes:array}
 */
function sn_404_log_partition( array $log, array $candidates, $home_host = '' ) {
	$out = array( 'actionable' => array(), 'probes' => array() );
	foreach ( $log as $path => $entry ) {
		$bucket = sn_404_is_actionable( $path, (array) $entry, $candidates, $home_host ) ? 'actionable' : 'probes';
		$out[ $bucket ][ $path ] = $entry;
	}
	return $out;
}

/**
 * Enforce SN_404_LOG_MAX, dropping PROBES before anything actionable. PURE.
 *
 * The bug this fixes is the quiet one. The cap was a plain FIFO, so a scanner
 * sweep — hundreds of distinct paths in minutes — pushed genuine broken links
 * out of the log before the owner ever saw them. The log was not merely noisy,
 * it was lossy, and the loss was invisible because what got evicted was exactly
 * what the feature exists to show.
 *
 * Order within each class is preserved, so the FIFO behaviour the tests already
 * pin still holds among probes.
 *
 * The answer stays in the entry as 'near', so a full log compares a new path and
 * not the other 200 again. It is kept only when there were published paths to
 * compare with, and sn_404_log_record() drops it when the path is asked for again.
 * The admin list never reads it: sn_404_log_partition() compares afresh.
 *
 * @since 10.47.0
 * @param array    $log        Path-keyed log.
 * @param string[] $candidates Published candidate paths.
 * @param string   $home_host  This site's host.
 * @return array Capped log.
 */
function sn_404_log_evict( array $log, array $candidates, $home_host = '' ) {
	if ( count( $log ) <= SN_404_LOG_MAX ) {
		return $log;
	}
	$actionable = array();
	$probes     = array();
	foreach ( $log as $path => $entry ) {
		$entry = (array) $entry;
		$near  = $entry['near'] ?? sn_404_is_actionable( $path, $entry, $candidates, $home_host );
		if ( $candidates ) {
			$entry['near'] = $near;
		}
		if ( $near ) {
			$actionable[ $path ] = $entry;
		} else {
			$probes[ $path ] = $entry;
		}
	}

	// Actionable entries never lose their slot to a probe. If they alone exceed
	// the cap, fall back to FIFO among them — a real backlog is the owner's to
	// clear, and silently hiding part of it would repeat this same bug.
	if ( count( $actionable ) >= SN_404_LOG_MAX ) {
		return array_slice( $actionable, -SN_404_LOG_MAX, null, true );
	}
	$room = SN_404_LOG_MAX - count( $actionable );
	return $actionable + array_slice( $probes, -$room, null, true );
}

/**
 * Published post + page paths, the candidate set the 404 suggester ranks.
 * Bounded (one capped query) and derived from real permalinks so custom
 * structures survive.
 *
 * @since 9.81.0
 * @param int $limit Max candidates.
 * @return string[]
 */
function sn_404_published_paths( $limit = 200 ) {
	if ( ! function_exists( 'get_posts' ) ) {
		return array();
	}
	$posts = get_posts( // whole posts: a permalink then needs no query of its own.
		array(
			'post_type'              => array( 'post', 'page' ),
			'post_status'            => 'publish',
			'posts_per_page'         => max( 1, (int) $limit ),
			'no_found_rows'          => true,
			'update_post_meta_cache' => false,
			'update_post_term_cache' => false,
		)
	);
	$paths = array();
	foreach ( (array) $posts as $post ) {
		$p = (string) wp_parse_url( (string) get_permalink( $post ), PHP_URL_PATH );
		if ( '' !== $p && '/' !== $p ) {
			$paths[] = $p;
		}
	}
	return array_values( array_unique( $paths ) );
}

/**
 * Register the readonly get-404-log ability on the canonical registrar hook.
 *
 * @since 9.81.0
 */
function snt_abilities_404_log_register() {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}

	wp_register_ability( 'signal-noise/get-404-log', array(
		'label'               => 'Recent front-end 404 log',
		'description'         => 'Returns the recent actionable front-end 404 log (bot/probe noise filtered): each row carries the broken path, hit count, first/last seen timestamps, the latest referring host, and a deterministic redirect-target suggestion from published slugs when one clears the similarity floor. Read-only; redirects are still created through the audited admin form.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_get_404_log',
		'input_schema'        => array(
			// The top-level default: readonly ⇒ GET run-path ⇒ an omitted ?input=
			// delivers NULL, and a plain 'object' with no default rejects every such call.
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'total'   => array( 'type' => 'integer' ),
				'entries' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'path'       => array( 'type' => 'string' ),
							'count'      => array( 'type' => 'integer' ),
							'first_seen' => array( 'type' => 'integer' ),
							'last_seen'  => array( 'type' => 'integer' ),
							'referer'    => array( 'type' => 'string' ),
							'suggested'  => array( 'type' => 'string' ),
						),
					),
				),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array(
				'readonly'        => true,
				'destructive'     => false,
				'idempotent'      => true,
				'openWorldHint' => false,
			),
		),
	) );
}
add_action( 'wp_abilities_api_init', 'snt_abilities_404_log_register' );

/**
 * Ability execute callback: signal-noise/get-404-log. Read-only: the
 * actionable log (junk filtered), most-recently-seen first, capped, each row
 * carrying the deterministic slug suggestion.
 *
 * A path and a referrer are text a visitor sent, so the path is the cleaned one
 * (snt_unmatched_clean_path(), with the letter case it was asked for in, which a
 * redirect rule matches by) and the referrer is its hostname. Paths with the same
 * cleaned text are one row, their hits added.
 *
 * @since 9.81.0
 * @param array|null $input Unused.
 * @return array{total:int,entries:array[]}
 */
function snt_ability_get_404_log( $input = null ) {
	$log = sn_404_log_actionable();
	uasort(
		$log,
		static function ( $a, $b ) {
			return (int) ( $b['last_seen'] ?? 0 ) <=> (int) ( $a['last_seen'] ?? 0 );
		}
	);
	$candidates = sn_404_published_paths();
	$rows       = array();
	foreach ( $log as $path => $entry ) {
		$shown = snt_unmatched_clean_path( (string) $path );
		$shown = strtolower( (string) $path ) === $shown ? (string) $path : $shown;
		$first = (int) ( $entry['first_seen'] ?? 0 );
		$host  = (string) wp_parse_url( (string) ( $entry['referer'] ?? '' ), PHP_URL_HOST );
		$host  = '' === $host ? '' : snt_arows_host( $host );
		if ( isset( $rows[ $shown ] ) ) {
			$rows[ $shown ]['count']     += (int) ( $entry['count'] ?? 0 );
			$rows[ $shown ]['first_seen'] = min( $rows[ $shown ]['first_seen'], $first );
			$rows[ $shown ]['referer']    = '' === $rows[ $shown ]['referer'] ? $host : $rows[ $shown ]['referer'];
		} elseif ( count( $rows ) < SN_404_LOG_ABILITY_MAX ) {
			$rows[ $shown ] = array(
				'path'       => $shown,
				'count'      => (int) ( $entry['count'] ?? 0 ),
				'first_seen' => $first,
				'last_seen'  => (int) ( $entry['last_seen'] ?? 0 ),
				'referer'    => $host,
				'suggested'  => sn_404_suggest_target( (string) $path, $candidates ),
			);
		}
	}
	return array(
		'total'   => count( $log ),
		'entries' => array_values( $rows ),
	);
}
