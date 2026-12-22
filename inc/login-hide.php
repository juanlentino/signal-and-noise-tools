<?php
/**
 * Signal & Noise Tools — Custom login URL.
 *
 * Renames /wp-login.php to a custom slug (default: /sn-login).
 * Direct visits to /wp-login.php return 404. Unauthenticated
 * /wp-admin requests also return 404. Login URL appears in
 * password-reset emails, logout links, etc. via filter rewrites
 * of site_url() / wp_redirect() output.
 *
 * Configuration via wp-config.php constants:
 *   SN_LOGIN_SLUG    — custom login slug (default 'sn-login')
 *   SN_LOGIN_BYPASS  — set true to disable this module entirely
 *                      (emergency unlock if you ever lock yourself out)
 *
 * Replaces the third-party `wps-hide-login` plugin. Now intentionally
 * mirrors its proven architecture (see Routing approach below).
 *
 * Defensive pre-flight: if `wps-hide-login` OR `rename-wp-login` is still
 * active, this module stands down to avoid conflicting URL filters.
 *
 * ---
 *
 * Routing approach (v4.2.1+): `plugins_loaded` priority 2 inspects
 * `$_SERVER['REQUEST_URI']`. If the path matches the custom slug, we set
 * `$pagenow = 'wp-login.php'` directly — no rewrite rule needed. The
 * `wp_loaded` handler then either `require_once`s ABSPATH . 'wp-login.php'
 * (for the custom-slug match) or 404s direct /wp-login.php and
 * unauthenticated /wp-admin requests. This is the proven wps-hide-login
 * approach (millions of installs) and is bulletproof against
 * rewrite-engine fragility: Cloudways/Nginx routing quirks, missing
 * .htaccess directives, CDN edge cache, WordPress's deferred-flush
 * failures, plugin conflicts wiping rewrite_rules option, etc.
 *
 * v1.5.0–v4.2.0 used `add_rewrite_rule` which depended on the
 * `rewrite_rules` option being populated and Apache routing through
 * `index.php`. v4.2.0 added a verify-before-trust self-heal to address
 * sentinel-desync symptoms, but the underlying architectural dependency
 * on the rewrite engine was the root cause of fragility. v4.2.1 removes
 * the rewrite-rule path entirely. The orphan `sn_login_rewrites_flushed`
 * option lingered in the DB for sites that ran v1.5.0–v4.2.0; v5.0.0 removes
 * it via the one-time sn_migrate_remove_orphan_options() migration
 * (inc/migrate-orphan-options.php).
 *
 * Added in v1.5.0 (Phase 8 absorption, 2026-05-16).
 * Refactored in v4.2.1 (2026-05-26) to the wps-hide-login intercept
 * pattern after the production /backend 404 incident.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Emergency bypass — restore default /wp-login.php behaviour.
if ( defined( 'SN_LOGIN_BYPASS' ) && SN_LOGIN_BYPASS ) {
	return;
}

// Pre-flight: bail if wps-hide-login is still GENUINELY active to avoid
// conflicts. "Genuinely" means BOTH active in the WP options table AND
// the plugin file exists on disk. WP's is_plugin_active() is a pure
// option lookup (wp-admin/includes/plugin.php) — it never checks the
// filesystem. If wps-hide-login was deleted by removing the file
// directly (instead of going through WP's Deactivate flow), the slug
// stays in active_plugins as an orphan forever, our check would bail
// every time, and this module would silently never serve the slug.
// Symptom (in the old architecture): /sn-login 404s indefinitely.
//
// v2.1.1 hardening (surfaced by a real login lockout in production):
// require both signals. If the file is gone, the ghost option entry is
// no longer authoritative — our module activates and serves the slug.
if ( ! function_exists( 'is_plugin_active' ) ) {
	include_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$wps_basename = 'wps-hide-login/wps-hide-login.php';
$wps_file     = WP_PLUGIN_DIR . '/' . $wps_basename;
if ( is_plugin_active( $wps_basename ) && file_exists( $wps_file ) ) {
	add_action( 'admin_notices', function() {
		wp_admin_notice( '<strong>Signal &amp; Noise Tools:</strong> the built-in custom login URL module is dormant because <code>wps-hide-login</code> is still active. Deactivate that plugin to switch over.', array( 'type' => 'info' ) );
	} );
	return;
}
unset( $wps_basename, $wps_file );

// v4.2.1: same pre-flight for `rename-wp-login` (the other widely-deployed
// plugin in this category). Matches the conflict-check that wps-hide-login
// itself does. If both are running, URL filter behavior is undefined.
$rwl_basename = 'rename-wp-login/rename-wp-login.php';
$rwl_file     = WP_PLUGIN_DIR . '/' . $rwl_basename;
if ( is_plugin_active( $rwl_basename ) && file_exists( $rwl_file ) ) {
	add_action( 'admin_notices', function() {
		wp_admin_notice( '<strong>Signal &amp; Noise Tools:</strong> the built-in custom login URL module is dormant because <code>rename-wp-login</code> is still active. Deactivate that plugin to switch over.', array( 'type' => 'info' ) );
	} );
	return;
}
unset( $rwl_basename, $rwl_file );

/**
 * Is this the OpenStation shell — the URL its installed PWA launches into?
 *
 * WHY THIS EXISTS (#1004). OpenStation's web-app manifest, served publicly at
 * `/openstation/manifest.webmanifest`, declares:
 *
 *     start_url : /wp-admin/admin.php?page=openstation
 *     scope     : /wp-admin/
 *
 * Its own `includes/pwa.php` explains the choice: pointing the PWA straight at
 * the landing URL is what lets `scope` stay narrow at `/wp-admin/` instead of
 * `/`, which they tried and rejected because the wider scope made Chrome
 * capture every front-end link into the app. That reasoning is sound, and it
 * assumes a stock WordPress where an unauthenticated `admin.php` REDIRECTS to
 * login via auth_redirect().
 *
 * This module does not redirect. It serves a decoy 404, deliberately. So on
 * this site the installed app launches into a URL that, by our own design, does
 * not exist — and a phone hits that routinely, because its address changes
 * between cellular and wifi and the session lapses. "The PWA logs out after a
 * while and lands on a 404" is that, seen from the outside.
 *
 * The 404 also hides nothing here: the manifest is served UNAUTHENTICATED — it
 * has to be, the browser fetches it before login — and it names this exact URL
 * in plain text. Anyone who reads it already knows the path. The decoy only
 * withholds it from someone who did not look.
 *
 * Matched on path AND query together, because the path alone is `admin.php`,
 * which must keep 404-ing. `sn_login_request_is_allowlisted()` cannot express
 * this: it matches the PATH only, by design.
 *
 * @since 13.96.2
 * @param string $request_uri Raw REQUEST_URI.
 * @return bool
 */
function sn_login_request_is_openstation_shell( $request_uri ) {
	// Inert unless OpenStation is actually installed. Without it there is no
	// shell to reach, and redirecting to a login that lands on a 404 anyway
	// would trade one dead end for a slower one.
	if ( ! function_exists( 'openstation_is_enabled' ) && ! function_exists( 'desktop_mode_is_enabled' ) ) {
		return false;
	}

	$path = sn_login_request_path( $request_uri );
	if ( ! str_ends_with( $path, '/wp-admin/admin.php' ) ) {
		return false;
	}

	$query = (string) wp_parse_url( (string) $request_uri, PHP_URL_QUERY );
	if ( '' === $query ) {
		return false;
	}
	$args = array();
	wp_parse_str( $query, $args );

	return isset( $args['page'] ) && 'openstation' === $args['page'];
}

/**
 * Get the configured custom login slug.
 *
 * Constant override (`SN_LOGIN_SLUG` in wp-config.php) takes priority over
 * the saved setting — used for emergency unlocks and per-environment
 * overrides. Otherwise falls back to the `login.slug` setting (default
 * 'sn-login').
 */
function sn_login_get_slug() {
	if ( defined( 'SN_LOGIN_SLUG' ) && SN_LOGIN_SLUG ) {
		return trim( (string) SN_LOGIN_SLUG, '/' );
	}
	$slug = sn_setting( 'login.slug', 'sn-login' );
	return $slug ? $slug : 'sn-login';
}

/**
 * Point core's sign-in address at the custom slug: a URL from site_url() or
 * network_site_url(), or a redirect on this site, whose path is exactly
 * /wp-login.php (password-reset emails, logout redirects, etc.). Its query and
 * fragment stay as they are, and so does a URL with any other path. The path is
 * read the way sn_login_redirect_reveals_door() reads it.
 */
function sn_login_filter_url( $url, $path = '' ) {
	if ( '/wp-login.php' !== wp_parse_url( (string) $url, PHP_URL_PATH ) ) {
		return $url;
	}
	$end = strcspn( $url, '?#' ); // Where the path ends.
	return substr( $url, 0, $end - strlen( 'wp-login.php' ) ) . sn_login_get_slug() . substr( $url, $end );
}
add_filter( 'site_url', 'sn_login_filter_url', 10, 2 );
add_filter( 'network_site_url', 'sn_login_filter_url', 10, 2 );

/**
 * The same for a redirect. One that names another host goes out as it came.
 *
 * @param string $location Redirect target, absolute or relative.
 * @return string
 */
function sn_login_filter_redirect( $location ) {
	$host = (string) wp_parse_url( (string) $location, PHP_URL_HOST );
	$ours = (string) wp_parse_url( site_url(), PHP_URL_HOST );
	return '' === $host || 0 === strcasecmp( $host, $ours ) ? sn_login_filter_url( $location ) : $location;
}
add_filter( 'wp_redirect', 'sn_login_filter_redirect' );

/**
 * Whether a redirect would hand the login door to a visitor who is not logged
 * in. Every redirect to wp-login.php is rewritten to the masked slug above,
 * so any code path that sends a stranger "to the login" gives the door away:
 * core's auth_redirect() on /wp-admin/customize.php and the OpenStation
 * launch URLs did, live, right after a slug change (2026-10-18). Requests
 * already at the door (logout, lost password, the rest of wp-login.php's own
 * flows) are left alone, and so is every logged-in user.
 *
 * @param string $location    Redirect target (absolute or relative).
 * @param string $request_uri Current REQUEST_URI.
 * @param string $slug        Login slug.
 * @param bool   $logged_in   Whether the visitor is logged in.
 * @return bool
 */
function sn_login_redirect_reveals_door( $location, $request_uri, $slug, $logged_in ) {
	if ( $logged_in ) {
		return false;
	}
	$door   = '/' . trim( (string) $slug, '/' );
	$target = untrailingslashit( (string) wp_parse_url( (string) $location, PHP_URL_PATH ) );
	if ( $target !== $door ) {
		return false;
	}
	return untrailingslashit( sn_login_request_path( (string) $request_uri ) ) !== $door;
}

/**
 * Make the rest of this request read as the front end, so a 404 rendered from
 * inside the admin bootstrap is the same page any dead link gets. is_admin()
 * asks the current screen first and WP_ADMIN only when there is none; at
 * wp_loaded no screen exists yet, so a stand-in that says "not admin" turns
 * it false. Without this, core skipped the block stylesheets and the header's
 * navigation collapsed into its overlay menu at desktop width (live
 * 2026-10-18). Only for a request that is about to 404 and exit.
 */
function sn_login_front_context() {
	$GLOBALS['current_screen'] = new class() { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- the request is ending in a front-end 404; nothing admin runs after it.
		public $id   = 'front';
		public $base = 'front';
		public function in_admin( $admin = null ) {
			return false;
		}
		public function is_block_editor() {
			return false;
		}
	};
	if ( isset( $GLOBALS['wp_query'] ) && is_object( $GLOBALS['wp_query'] ) && method_exists( $GLOBALS['wp_query'], 'set_404' ) ) {
		$GLOBALS['wp_query']->set_404();
	}
}

/**
 * A value only this site can make, new each day. The daily address check
 * (inc/login-door-leak-check.php) sends it, so the audit log and the security
 * digest count visitors only.
 *
 * @return string
 */
function sn_login_self_check_value() {
	return wp_hash( 'sn-login-self-check|' . gmdate( 'Ymd' ) );
}

/**
 * Answer 404 and stop: the theme's 404 template when WordPress can resolve
 * one, a bare page when it cannot. Inside the admin bootstrap (core's
 * auth_redirect() on customize.php) get_query_template( '404' ) is '', and
 * `include ''` threw a ValueError: a 500 where a 404 belonged (live
 * 2026-10-18).
 *
 * @return never
 */
function sn_login_send_404() {
	status_header( 404 );
	nocache_headers();
	sn_login_front_context();
	$tpl = function_exists( 'get_query_template' ) ? (string) get_query_template( '404' ) : '';
	if ( '' !== $tpl && is_readable( $tpl ) ) {
		include $tpl;
	} else {
		if ( ! headers_sent() ) {
			header( 'Content-Type: text/html; charset=utf-8' );
		}
		echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="robots" content="noindex"><title>Not Found</title><h1>Not Found</h1></html>';
	}
	exit;
}

/**
 * wp_redirect filter, after the slug rewrite: a redirect that would reveal
 * the door to a stranger answers with the theme's 404 instead, the same
 * answer /wp-login.php and /wp-admin/ give.
 *
 * @param string $location Redirect target.
 * @param int    $status   HTTP status.
 * @return string
 */
function sn_login_guard_redirect( $location, $status = 302 ) {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! function_exists( 'is_user_logged_in' ) ) {
		return $location;
	}
	$request_uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );
	// Core's /login shortcut is answered 404 for everyone, signed in or not: a
	// 302 to the door on a public path is one cache rule away from being
	// served to the next stranger. /admin and /dashboard lead to /wp-admin/,
	// which reveals nothing, so they stay core's for a signed-in user.
	$shortcut = 'login' === trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );
	if ( ! sn_login_redirect_reveals_door( (string) $location, $request_uri, sn_login_get_slug(), is_user_logged_in() && ! $shortcut ) ) {
		return $location;
	}
	if ( function_exists( 'snt_audit_increment_counter_impl' ) ) {
		snt_audit_increment_counter_impl( 'wp_admin_unauth_404', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null );
	}
	sn_login_send_404();
}
add_filter( 'wp_redirect', 'sn_login_guard_redirect', 99, 2 );

/**
 * Keep core from handing out the door. wp_redirect_admin_locations() sends
 * /login to wp_login_url() (and /admin, /dashboard to /wp-admin/), and the
 * filter above rewrites that URL to the custom slug, so GET /login answered
 * 302 /sn-login: anyone who typed /login was given the hidden URL (found live
 * 2026-10-17). Unhooked for a visitor who is not signed in, those paths fall
 * through to the theme's 404 like /wp-login.php. Core registers it at priority
 * 1000, so this runs just before it.
 *
 * 2026-11-10: strangers only. A signed-in user gets core's /admin and
 * /dashboard shortcuts back; /login stays a 404 for everyone (the guard above).
 * Fails closed: no login state means the redirect is removed.
 */
function sn_login_scope_admin_locations() {
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return;
	}
	remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'sn_login_scope_admin_locations', 999 );
}

/**
 * Decide whether the current request should be routed to the wp-login.php
 * include path (custom slug match), or to the 404 path (direct
 * wp-login.php access). Mirrors wps-hide-login's plugins_loaded handler
 * (WPS_Hide_Login::plugins_loaded at L351-384 of the reference impl).
 *
 * Runs at priority 2 so it executes BEFORE WP's rewrite engine parses
 * the URL — the routing decision lives entirely at the PHP layer,
 * independent of `rewrite_rules`, `.htaccess`, and CDN behavior.
 *
 * Returns one of three states via $GLOBALS (read by the wp_loaded
 * handler):
 *   - 'serve_form' — request matches our custom slug; include wp-login.php
 *   - 'block_wp_login': the request names or runs one of core's sign-in
 *     scripts; 404 it
 *   - (neither) — request is unrelated; pass through unchanged
 *
 * Allowlisted endpoints (admin-ajax.php, async-upload.php, wp-cron.php,
 * /wp-json/, /feed) pass through with no state set, once the request is
 * known not to run one of core's sign-in scripts.
 */
/**
 * Resolve the request PATH for the login-hide checks.
 *
 * v4.14.4: collapses a leading `//` (network-path) form first. wp_parse_url
 * treats `//wp-admin/x` as host=`wp-admin`, path=`/x`, so a request the
 * webserver still resolves to /wp-admin (after its own slash-merge) would dodge
 * the path-anchored checks below. ltrim+single-slash is idempotent for the
 * normal single-slash paths, so this only affects the `//`-smuggle case.
 *
 * @since 4.14.4
 * @param string $request_uri Raw (unslashed) REQUEST_URI.
 * @return string Normalized, percent-decoded path (may be '' if unparseable).
 */
function sn_login_request_path( $request_uri ) {
	$request_uri = '/' . ltrim( (string) $request_uri, '/' );
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	// 2026-10-25: decode once, as the web server does before it maps a path to
	// a file. /wp-login%2ephp and /%77p-login.php reached the real login form
	// past every check here (live: 200 with the form, while /wp-login.php
	// answered 404). Then merge the slashes a decoded %2F may have made. The
	// path is decoded after parsing, so an encoded ? or # never moves the query.
	if ( '' === $path ) {
		return '';
	}
	$path = (string) preg_replace( '#/{2,}#', '/', rawurldecode( $path ) );
	// Then resolve . and .. segments, as the server does: /wp-json/%2e%2e/wp-login.php
	// was allowlisted for its /wp-json/ and served the login form (live, review on
	// #2283). A .. never climbs above the root, so /../wp-login.php stays
	// /wp-login.php and still 404s.
	$out = array();
	foreach ( explode( '/', $path ) as $seg ) {
		if ( '..' === $seg ) {
			if ( count( $out ) > 1 ) {
				array_pop( $out );
			}
			continue;
		}
		if ( '.' !== $seg ) {
			$out[] = $seg;
		}
	}
	$path = implode( '/', $out );
	return '' === $path || '/' !== $path[0] ? '/' . $path : $path;
}

/**
 * True if the request targets an always-public endpoint the login-hide 404
 * layer must never touch (admin-ajax, async-upload, wp-cron, REST, feeds).
 *
 * v4.14.2 narrowed the match from the whole REQUEST_URI to the PATH, closing the
 * query-string smuggle (`/wp-admin/?x=/feed`). v4.14.4 anchors each needle to
 * its real path SHAPE instead of an anywhere-substring test: the previous
 * `strpos($path, $needle)` still allowlisted a needle appearing as a non-terminal
 * path segment under /wp-admin (`/wp-admin/feed`, `/wp-admin/<x>/admin-ajax.php`,
 * `/wp-admin/<x>/wp-json/<y>`), skipping the unauth-/wp-admin decoy-404. Nothing
 * under /wp-admin except admin-ajax/async-upload is a real public endpoint, so
 * everything else there now falls through to the decoy. Real endpoints —
 * including subdirectory installs and the `//` form of a genuine request — are
 * unchanged. Shared by the plugins_loaded intercept and the wp_loaded handler
 * so the two allowlists can't drift.
 *
 * @since 4.14.2
 * @param string $request_uri Raw (unslashed) REQUEST_URI.
 * @return bool
 */
function sn_login_request_is_allowlisted( $request_uri ) {
	$path = sn_login_request_path( $request_uri );
	if ( '' === $path ) {
		return false;
	}

	// The only genuinely-public endpoints UNDER /wp-admin/, matched as a trailing
	// path segment so a fake /wp-admin sub-path cannot smuggle the needle.
	if ( str_ends_with( $path, '/wp-admin/admin-ajax.php' )
		|| str_ends_with( $path, '/wp-admin/async-upload.php' ) ) {
		return true;
	}

	// Anything else under /wp-admin is never a real public endpoint — fall
	// through so the unauth-/wp-admin decoy-404 handles it.
	if ( '/wp-admin' === $path || str_starts_with( $path, '/wp-admin/' ) ) {
		return false;
	}

	// Public endpoints OUTSIDE /wp-admin: wp-cron, the REST API tree, feeds.
	if ( str_ends_with( $path, '/wp-cron.php' ) ) {
		return true;
	}
	if ( '/wp-json' === $path || false !== strpos( $path, '/wp-json/' ) ) {
		return true;
	}
	if ( '/feed' === $path || str_ends_with( $path, '/feed' ) || str_ends_with( $path, '/feed/' ) ) {
		return true;
	}
	return false;
}

/**
 * True if the request targets /wp-admin, for the unauthenticated decoy-404.
 *
 * v4.14.4: anchors on the //-normalized PATH with a segment boundary instead of
 * a raw `strpos($request_uri, '/wp-admin') === 0` on REQUEST_URI. The raw check
 * left two gaps: (1) `//wp-admin/...` (network-path form) put `/wp-admin` at
 * offset 1, so the decoy never fired even though the webserver still resolved it
 * to wp-admin — confirming the install is WordPress; (2) `/wp-administrator`
 * (and any `/wp-admin<x>` page) matched the bare prefix and got falsely 404-ed.
 * Parsing the normalized path and requiring an exact `/wp-admin` or a
 * `/wp-admin/` segment closes both. Shares sn_login_request_path() with the
 * allowlist so the two checks normalize identically.
 *
 * @since 4.14.4
 * @param string $request_uri Raw (unslashed) REQUEST_URI.
 * @return bool
 */
function sn_login_request_targets_wp_admin( $request_uri ) {
	$path = sn_login_request_path( $request_uri );
	return '/wp-admin' === $path || str_starts_with( $path, '/wp-admin/' );
}

/**
 * Whether a request names one of core's sign-in scripts in its path, or PHP is
 * running one. A match sends the request to the 404 path
 * (sn_login_handle_request()). The name matches as a whole path segment,
 * whatever path follows it; a query-string value never matches.
 * Case-insensitive.
 *
 * @param string $request_uri Raw (unslashed) REQUEST_URI.
 * @param string $script      SCRIPT_FILENAME of the request.
 * @return bool
 */
function sn_login_request_is_core_login_file( $request_uri, $script = '' ) {
	$path = strtolower( sn_login_request_path( $request_uri ) ) . '/';
	$file = strtolower( basename( (string) $script ) );
	foreach ( array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php' ) as $name ) {
		if ( $name === $file || str_contains( $path, '/' . $name . '/' ) ) {
			return true;
		}
	}
	return false;
}

function sn_login_intercept_request() {
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}

	$request_uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );

	// /wp-login.php direct access → flag for the 404 path in wp_loaded.
	// `is_admin()` is false during plugins_loaded for non-admin requests,
	// but we still gate to avoid touching legit admin-area wp-login calls
	// (none exist in core, but plugins might).
	//
	// Match a whole segment of the parsed path. A query-string value such as
	// redirect_to=wp-login.php never matches, so the custom address still
	// serves its form.
	$script = isset( $_SERVER['SCRIPT_FILENAME'] ) ? (string) wp_unslash( $_SERVER['SCRIPT_FILENAME'] ) : '';
	if ( sn_login_request_is_core_login_file( $request_uri, $script ) && ! is_admin() ) {
		$GLOBALS['sn_login_block_wp_login'] = true;
		return;
	}

	// Allowlisted endpoints pass through: wp_loaded never touches these requests.
	if ( sn_login_request_is_allowlisted( $request_uri ) ) {
		return;
	}

	// Custom slug → set $pagenow + flag so wp_loaded includes wp-login.php. The
	// path is compared as it was sent: the form has one address, at the site root,
	// with or without its last slash.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only compared, exactly as it was sent.
	$path = explode( '?', (string) $_SERVER['REQUEST_URI'], 2 )[0];
	$slug = sn_login_get_slug();

	if ( '/' . $slug === $path || '/' . $slug . '/' === $path ) {
		$GLOBALS['sn_login_serve_form'] = true;
		// Setting $pagenow tells WP core "this request is wp-login.php"
		// even though the actual URL doesn't reach the wp-login.php file.
		// Things downstream (theme code, wp-admin checks, conditional
		// tags) that inspect $pagenow see the canonical value.
		global $pagenow;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- intentional: this is the core mechanism (mirrored from wps-hide-login) that makes WP treat the custom-slug request as wp-login.php. See peer-impl note in this file's docblock.
		$pagenow = 'wp-login.php';
	}
}
add_action( 'plugins_loaded', 'sn_login_intercept_request', 2 );

/**
 * HTTP headers emitted on the custom-login serve-form path, before
 * wp-login.php is loaded. Pure (returns the list); the handler emits
 * them behind a headers_sent() guard. Defense-in-depth over WP core's
 * wp_robots noindex META tag — an HTTP header is also honored by
 * non-HTML-parsing crawlers and survives output filtering.
 *
 * @return string[]
 */
function sn_login_serve_form_headers() {
	return array( 'X-Robots-Tag: noindex, nofollow' );
}

/**
 * Respond per the routing decision made in plugins_loaded.
 *
 * Runs at default priority on wp_loaded, AFTER auth cookies have been
 * validated (so `is_user_logged_in()` is accurate for the /wp-admin
 * unauth check).
 *
 * Three branches:
 *   1. serve_form flag → `require_once ABSPATH . 'wp-login.php'` + die
 *   2. block_wp_login flag → audit-log counter + 404 + die
 *   3. /wp-admin path AND not logged in → audit-log counter + 404 + die
 *
 * The audit counters (`wp_login_404`, `wp_admin_unauth_404`) feed into
 * the Security → Audit log tab's attacker-attempt visualisations. The
 * IP is passed through `snt_audit_increment_counter_impl()` which
 * hashes it ephemerally — no raw or hashed IPs are stored long-term
 * (per inc/audit-log.php docblock).
 */
function sn_login_handle_request() {
	// Branch 1: serve the login form for custom-slug matches.
	if ( ! empty( $GLOBALS['sn_login_serve_form'] ) ) {
		// Defense-in-depth: emit an HTTP-layer noindex header before
		// wp-login.php produces output. headers_sent() is a safety net —
		// wp_loaded runs before any login output on this path.
		if ( ! headers_sent() ) {
			foreach ( sn_login_serve_form_headers() as $sn_login_header ) {
				header( $sn_login_header, true );
			}
		}

		// v13.28.1 — WHY THESE GLOBALS ARE DECLARED, and why it is not cosmetic.
		//
		// `require` executes the required file in the CALLER'S scope. Because
		// this require lives inside a function, every file-scope assignment in
		// wp-login.php — `$action`, `$error`, `$interim_login` — became a LOCAL
		// of this function instead of a global. Core's own login_header() then
		// does `global $error, $interim_login, $action;` (wp-login.php's
		// documented @global contract for the login screen) and sees NOTHING.
		//
		// MEASURED on the live site before this fix: the login page rendered
		// `<body class="login no-js login-action- wp-core-ui …">` — the action
		// suffix EMPTY, where stock WordPress renders `login-action-login`. The
		// `login_body_class` filter was likewise handed a null action, and
		// `$interim_login` was invisible to core, which is the flag that drives
		// the expired-session re-auth modal. That last one is behaviour, not
		// styling, which is why this is fixed rather than tolerated.
		//
		// Declaring them here makes wp-login.php's assignments write THROUGH to
		// the real globals (verified: with the declaration core sees
		// action=[login]; without it, UNSET). It also happens to silence core's
		// own `Undefined variable $error` notice, since a `global` declaration
		// defines the name in scope — but that is a side effect, NOT the reason.
		// Core's sibling `Undefined variable $user_login` notice at the same
		// spot is untouched and unfixable from here: it is core's own wart on a
		// plain GET (assigned only behind a reset-password cookie or a POSTed
		// `log` field), and it warns identically on stock WordPress. The real
		// remedy for notices reaching a browser is display_errors OFF in
		// production — a server setting, not this file's business.
		//
		// The list is exactly wp-login.php's documented @global set. Do not
		// widen it: `$user_login` and `$errors` are genuinely file-scope in
		// core, and promoting them would silence a real signal by lying about
		// their scope.
		global $error, $interim_login, $action; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring core's own documented globals, which the in-function require would otherwise strand as locals.

		require_once ABSPATH . 'wp-login.php';
		die;
	}

	// Branch 2: 404 direct /wp-login.php access.
	if ( ! empty( $GLOBALS['sn_login_block_wp_login'] ) ) {
		$own = hash_equals( sn_login_self_check_value(), isset( $_SERVER['HTTP_X_SN_SELF_CHECK'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SN_SELF_CHECK'] ) ) : '' );
		if ( ! $own && function_exists( 'snt_audit_increment_counter_impl' ) ) {
			snt_audit_increment_counter_impl( 'wp_login_404', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null );
		}
		sn_login_send_404();
	}

	// Branch 3: 404 unauthenticated /wp-admin requests.
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$request_uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );

	// v4.4.3 (Bug-B1): re-apply the same allowlist that plugins_loaded uses.
	// plugins_loaded sets no GLOBALS for an allowlisted path that names none of
	// core's sign-in scripts, so Branch 1+2 fall through to here. Without this guard, /wp-admin/admin-ajax.php
	// (and async-upload, wp-cron, /wp-json/, /feed) would get 404-ed for
	// unauthenticated requests even though they must remain publicly reachable
	// (e.g. wp_ajax_nopriv_* handlers, REST API, feed readers). Shared helper
	// (v4.14.2) matches the PATH only — see sn_login_request_is_allowlisted.
	if ( sn_login_request_is_allowlisted( $request_uri ) ) {
		return;
	}

	// The OpenStation PWA's launch URL redirects to login instead of 404-ing.
	// It is NOT counted as reconnaissance: an installed app opening its own
	// start_url is the opposite of a probe, and folding it into the recon
	// counters would inflate exactly the number the security digest reads.
	//
	// The redirect target is RECONSTRUCTED with admin_url(), never reflected
	// from the request, so nothing a caller sends can steer where this sends
	// them. wp_login_url() resolves to the custom slug through this file's own
	// site_url filter.
	if ( ! is_user_logged_in() && sn_login_request_is_openstation_shell( $request_uri ) ) {
		wp_safe_redirect( wp_login_url( admin_url( 'admin.php?page=openstation' ) ), 302 );
		exit;
	}

	if ( sn_login_request_targets_wp_admin( $request_uri ) && ! is_user_logged_in() ) {
		if ( function_exists( 'snt_audit_increment_counter_impl' ) ) {
			snt_audit_increment_counter_impl( 'wp_admin_unauth_404', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null );
		}
		sn_login_send_404();
	}
}
add_action( 'wp_loaded', 'sn_login_handle_request' );

require_once __DIR__ . '/login-postpass.php'; // The post password form's public address.
