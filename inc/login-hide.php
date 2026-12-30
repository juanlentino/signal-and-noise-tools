<?php
/**
 * Signal & Noise Tools: custom login URL.
 *
 * Moves the login form from /wp-login.php to a custom slug. Direct visits to
 * /wp-login.php return 404, and so do unauthenticated /wp-admin requests. The
 * login URL in password-reset emails, logout links, etc. follows through filter
 * rewrites of site_url() / wp_redirect() output.
 *
 * Configuration via wp-config.php constants:
 *   SN_LOGIN_SLUG: custom login slug, ahead of the saved setting
 *   SN_LOGIN_BYPASS: set true to disable this module entirely (emergency
 *                    unlock if you ever lock yourself out)
 *
 * Defensive pre-flight: if `wps-hide-login` OR `rename-wp-login` is active,
 * this module stands down to avoid conflicting URL filters.
 *
 * ---
 *
 * Routing approach, the same one the `wps-hide-login` plugin uses:
 * `plugins_loaded` priority 2 inspects `$_SERVER['REQUEST_URI']`. If the path
 * matches the custom slug, we set `$pagenow = 'wp-login.php'` directly; no
 * rewrite rule is needed. The `wp_loaded` handler then either `require_once`s
 * ABSPATH . 'wp-login.php' (for the custom-slug match) or 404s direct
 * /wp-login.php and unauthenticated /wp-admin requests. Nothing here depends on
 * the rewrite engine: not on the rewrite_rules option, .htaccess directives,
 * Nginx routing, a CDN edge cache or a deferred flush. Do not move the slug to
 * add_rewrite_rule().
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Emergency bypass: restore default /wp-login.php behavior.
if ( defined( 'SN_LOGIN_BYPASS' ) && SN_LOGIN_BYPASS ) {
	return;
}

// Pre-flight: bail if wps-hide-login is GENUINELY active to avoid conflicts.
// "Genuinely" means BOTH active in the WP options table AND the plugin file
// exists on disk. WP's is_plugin_active() is a pure option lookup
// (wp-admin/includes/plugin.php) and never checks the filesystem. A plugin
// deleted by removing its file, not through WP's Deactivate flow, stays in
// active_plugins as an orphan forever; without the file check this module would
// bail every time and never serve the slug.
$wps_basename = 'wps-hide-login/wps-hide-login.php';
$wps_file     = WP_PLUGIN_DIR . '/' . $wps_basename;
if ( is_plugin_active( $wps_basename ) && file_exists( $wps_file ) ) {
	add_action( 'admin_notices', function() {
		wp_admin_notice( '<strong>Signal &amp; Noise Tools:</strong> the built-in custom login URL module is dormant because <code>wps-hide-login</code> is still active. Deactivate that plugin to switch over.', array( 'type' => 'info' ) );
	} );
	return;
}
unset( $wps_basename, $wps_file );

// Same pre-flight for `rename-wp-login` (the other widely-deployed plugin in
// this category). If both are running, URL filter behavior is undefined.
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
 * Is this the OpenStation shell, the URL its installed PWA launches into?
 *
 * OpenStation's web-app manifest, served publicly at
 * `/openstation/manifest.webmanifest`, declares:
 *
 *     start_url : /wp-admin/admin.php?page=openstation
 *     scope     : /wp-admin/
 *
 * The start_url points straight at the landing URL so `scope` can stay narrow at
 * `/wp-admin/` (a scope of `/` makes Chrome capture every front-end link into
 * the app). An installed app opens it with a lapsed session routinely, because a
 * phone's address changes between cellular and wifi.
 *
 * The manifest is served UNAUTHENTICATED, because the browser fetches it before
 * login, and it names this exact URL in plain text, so the path is public.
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
	// Inert unless OpenStation is actually installed: without it there is no
	// shell to reach.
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
 * the saved setting, for emergency unlocks and per-environment overrides.
 * Otherwise the `login.slug` setting.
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
function sn_login_filter_url( $url ) {
	if ( '/wp-login.php' !== wp_parse_url( (string) $url, PHP_URL_PATH ) ) {
		return $url;
	}
	$end = strcspn( $url, '?#' ); // Where the path ends.
	return substr( $url, 0, $end - strlen( 'wp-login.php' ) ) . sn_login_get_slug() . substr( $url, $end );
}

/**
 * The same for the address a request prints or mails to the site's own people.
 * What is drawn for a visitor who is not signed in keeps core's own address.
 *
 * @param string $url A URL from site_url() or network_site_url().
 * @return string
 */
function sn_login_filter_site_url( $url ) {
	$visitor = did_action( 'wp_loaded' ) && empty( $GLOBALS['sn_login_serve_form'] ) && ! ( defined( 'WP_CLI' ) && WP_CLI ) && ! wp_doing_cron() && ! is_user_logged_in();
	return $visitor ? $url : sn_login_filter_url( $url );
}
add_filter( 'site_url', 'sn_login_filter_site_url' );
add_filter( 'network_site_url', 'sn_login_filter_site_url' );
add_filter( 'recovery_mode_begin_url', 'sn_login_filter_url' ); // Mailed to the site's admin, whoever made the request.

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
 * in. Every redirect to wp-login.php is rewritten to the masked slug above, so
 * any code path that sends a stranger "to the login" (core's auth_redirect() on
 * /wp-admin/customize.php, the OpenStation launch URLs) would name it. Requests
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
 * it false. With is_admin() true, core skips the block stylesheets and the
 * header's navigation collapses into its overlay menu at desktop width. Only
 * for a request that is about to 404 and exit.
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
 * `include ''` throws a ValueError, which would be a 500 where a 404 belongs.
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
 * filter above rewrites that URL to the custom slug. Unhooked for a visitor who
 * is not signed in, those paths fall through to the theme's 404 like
 * /wp-login.php. Core registers it at priority 1000, so this runs just before
 * it.
 *
 * Strangers only: a signed-in user has core's /admin and /dashboard shortcuts;
 * /login is a 404 for everyone (the guard above). Fails closed: no login state
 * means the redirect is removed.
 */
function sn_login_scope_admin_locations() {
	if ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) {
		return;
	}
	remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
}
add_action( 'template_redirect', 'sn_login_scope_admin_locations', 999 );

/**
 * Resolve the request PATH for the login-hide checks.
 *
 * Collapses a leading `//` (network-path) form first: wp_parse_url treats
 * `//wp-admin/x` as host=`wp-admin`, path=`/x`, while the webserver resolves it
 * to /wp-admin after its own slash-merge. ltrim+single-slash is idempotent for
 * the normal single-slash paths, so this only affects the `//` form.
 *
 * @since 4.14.4
 * @param string $request_uri Raw (unslashed) REQUEST_URI.
 * @return string Normalized, percent-decoded path (may be '' if unparseable).
 */
function sn_login_request_path( $request_uri ) {
	$request_uri = '/' . ltrim( (string) $request_uri, '/' );
	$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
	// Decode once, as the web server does before it maps a path to a file, so an
	// encoded spelling of a path reads as that path. Then merge the slashes a
	// decoded %2F may have made. The path is decoded after parsing, so an encoded
	// ? or # never moves the query.
	if ( '' === $path ) {
		return '';
	}
	$path = (string) preg_replace( '#/{2,}#', '/', rawurldecode( $path ) );
	// Then resolve . and .. segments, as the server does, so a path is judged by
	// where it ends up and not by the segments it passes through. A .. never
	// climbs above the root, so /../wp-login.php is /wp-login.php and 404s.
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
 * Reads the PATH, never the query string, and anchors each needle to its real
 * path SHAPE: a needle that is a non-terminal path segment under /wp-admin
 * (`/wp-admin/feed`, `/wp-admin/<x>/admin-ajax.php`) is not allowlisted. Nothing
 * under /wp-admin except admin-ajax/async-upload is a real public endpoint, so
 * everything else there falls through to the decoy 404. Real endpoints match in
 * subdirectory installs and in the `//` form too. Shared by the plugins_loaded
 * intercept and the wp_loaded handler so the two allowlists can't drift.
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

	// Anything else under /wp-admin is never a real public endpoint: fall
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
 * Anchors on the normalized PATH with a segment boundary: an exact `/wp-admin`
 * or a `/wp-admin/` segment, so `//wp-admin/...` (network-path form) matches and
 * `/wp-administrator` does not. Shares sn_login_request_path() with the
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

/**
 * Decide whether the current request should be routed to the wp-login.php
 * include path (custom slug match), or to the 404 path (direct wp-login.php
 * access).
 *
 * Runs at priority 2 so it executes BEFORE WP's rewrite engine parses the URL:
 * the routing decision lives entirely at the PHP layer, independent of
 * `rewrite_rules`, `.htaccess`, and CDN behavior.
 *
 * Sets one of two flags in $GLOBALS (read by the wp_loaded handler):
 *   - 'sn_login_serve_form': request matches our custom slug; include
 *     wp-login.php
 *   - 'sn_login_block_wp_login': the request names or runs one of core's
 *     sign-in scripts; 404 it
 *   - neither: request is unrelated; pass through unchanged
 *
 * Allowlisted endpoints (admin-ajax.php, async-upload.php, wp-cron.php,
 * /wp-json/, /feed) pass through with no state set, once the request is
 * known not to run one of core's sign-in scripts.
 */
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
 * wp_robots noindex META tag: an HTTP header is also honored by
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
 * the Security → Audit log tab's attacker-attempt visualizations. The
 * IP is passed through `snt_audit_increment_counter_impl()` which
 * hashes it ephemerally: no raw or hashed IPs are stored long-term
 * (per inc/audit-log.php docblock).
 */
function sn_login_handle_request() {
	// Branch 1: serve the login form for custom-slug matches.
	if ( ! empty( $GLOBALS['sn_login_serve_form'] ) ) {
		// Defense-in-depth: emit an HTTP-layer noindex header before
		// wp-login.php produces output. headers_sent() is a safety net:
		// wp_loaded runs before any login output on this path.
		if ( ! headers_sent() ) {
			foreach ( sn_login_serve_form_headers() as $sn_login_header ) {
				header( $sn_login_header, true );
			}
		}

		// WHY THESE GLOBALS ARE DECLARED. `require` executes the required file in
		// the CALLER'S scope. Because this require lives inside a function, every
		// file-scope assignment in wp-login.php (`$action`, `$error`,
		// `$interim_login`) would be a LOCAL of this function. Core's own
		// login_header() does `global $error, $interim_login, $action;`
		// (wp-login.php's documented @global contract for the login screen) and
		// would see NOTHING: the body class loses its action suffix
		// (`login-action-login`), the `login_body_class` filter gets a null action,
		// and core cannot see `$interim_login`, the flag that drives the
		// expired-session re-auth modal.
		//
		// The declaration also defines `$error`, so core's `Undefined variable
		// $error` notice does not appear; that is a side effect, NOT the reason.
		// Core's sibling notice for `$user_login` on a plain GET is its own (the
		// variable is assigned only behind a reset-password cookie or a POSTed
		// `log` field), and it warns identically on stock WordPress. The remedy for
		// notices reaching a browser is display_errors OFF in production: a server
		// setting, not this file's business.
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
		if ( ! $own ) {
			snt_audit_increment_counter_impl( 'wp_login_404', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null );
		}
		sn_login_send_404();
	}

	// Branch 3: 404 unauthenticated /wp-admin requests.
	if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
		return;
	}
	$request_uri = (string) wp_unslash( $_SERVER['REQUEST_URI'] );

	// Re-apply the same allowlist that plugins_loaded uses. plugins_loaded sets no
	// GLOBALS for an allowlisted path that names none of core's sign-in scripts,
	// so Branch 1+2 fall through to here. Without this guard,
	// /wp-admin/admin-ajax.php (and async-upload, wp-cron, /wp-json/, /feed) would
	// get 404-ed for unauthenticated requests even though they must remain
	// publicly reachable (e.g. wp_ajax_nopriv_* handlers, REST API, feed readers).
	// The shared helper matches the PATH only.
	if ( sn_login_request_is_allowlisted( $request_uri ) ) {
		return;
	}

	// The OpenStation PWA's launch URL asks for a redirect to login. The redirect
	// runs through the wp_redirect filters above, so for a visitor who is not
	// signed in sn_login_guard_redirect() counts it and answers 404.
	//
	// The redirect target is RECONSTRUCTED with admin_url(), never reflected from
	// the request, so nothing a caller sends can steer where this sends them.
	if ( ! is_user_logged_in() && sn_login_request_is_openstation_shell( $request_uri ) ) {
		wp_safe_redirect( wp_login_url( admin_url( 'admin.php?page=openstation' ) ), 302 );
		exit;
	}

	if ( sn_login_request_targets_wp_admin( $request_uri ) && ! is_user_logged_in() ) {
		snt_audit_increment_counter_impl( 'wp_admin_unauth_404', isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : null );
		sn_login_send_404();
	}
}
add_action( 'wp_loaded', 'sn_login_handle_request' );

require_once __DIR__ . '/login-postpass.php'; // The post password form's public address.
require_once __DIR__ . '/login-confirmaction.php'; // The link that confirms a personal-data request.
