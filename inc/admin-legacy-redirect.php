<?php
/**
 * Signal & Noise: legacy admin-URL compatibility.
 *
 * The legacy page registry (sn_admin_pages), the legacy-tab → canonical
 * (top tab + sub-tab + anchor) redirect map, slug → tab resolution, and the
 * 301 redirect performed before dispatch. Keeps every old ?page=sn-<slug> /
 * ?tab=<slug> deep link working.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy table of admin page slugs.
 *
 * The source of truth for the legacy URL shape only. The sidebar and the
 * dispatcher read sn_admin_top_tabs(); new code MUST use that for routing
 * decisions. Slugs must be unique: sn_admin_page_tab_for_slug() answers with
 * the first match.
 *
 * @internal Permanent legacy infrastructure (NOT pending removal): the POST page
 *           allowlist (sn_admin_post_allowed_pages()), the OpenStation link
 *           rewrite and the legacy URL redirect all read it.
 *           sn_admin_maybe_redirect_legacy() 301s ?page=sn-<slug> URLs to
 *           canonical tab URLs, for GET and HEAD only; a POST to a legacy URL
 *           is not redirected, so its body is never lost to a 301.
 */
function sn_admin_pages() {
	// 'sn-theme-options' is also the parent menu slug and the Dashboard tab's own.
	return array(
		array( 'slug' => 'sn-theme-options', 'tab' => 'dashboard',    'label' => 'Dashboard',     'title' => 'Signal & Noise — Dashboard',     'subtitle' => 'Status overview and maintenance actions for the theme + plugin pair.' ),
		array( 'slug' => 'sn-identity',      'tab' => 'identity',     'label' => 'Identity',      'title' => 'Signal & Noise — Identity',      'subtitle' => 'Site name, social profiles, Open Graph cards, and per-route SEO copy.' ),
		array( 'slug' => 'sn-login',         'tab' => 'login',        'label' => 'Login',         'title' => 'Signal & Noise — Login',         'subtitle' => 'Custom login URL and emergency unlock for the WordPress admin.' ),
		array( 'slug' => 'sn-cloudflare',    'tab' => 'cloudflare',   'label' => 'Cloudflare',    'title' => 'Signal & Noise — Cloudflare',    'subtitle' => 'API token and zone config for automatic edge-cache purges.' ),
		array( 'slug' => 'sn-rss',           'tab' => 'rss',          'label' => 'RSS',           'title' => 'Signal & Noise — RSS',           'subtitle' => 'RSS subscriber tracking and feed-request analytics.' ),
		array( 'slug' => 'sn-reading-time',  'tab' => 'content',      'label' => 'Reading Time',  'title' => 'Signal & Noise — Reading Time',  'subtitle' => 'Retired cleanup tool (v10.0.0) — old bookmarks land on the Content tab.' ),
		array( 'slug' => 'sn-cron',          'tab' => 'cron',         'label' => 'Cron',          'title' => 'Signal & Noise — Cron',          'subtitle' => 'Scheduled jobs — next run, recurrence, last fired, manual trigger.' ),
		array( 'slug' => 'sn-webhooks',      'tab' => 'webhooks',     'label' => 'Webhooks',      'title' => 'Signal & Noise — Webhooks',      'subtitle' => 'Personal automation — fire HMAC-signed POSTs to your own endpoints when posts publish.' ),
		array( 'slug' => 'sn-insights',      'tab' => 'insights',     'label' => 'Insights',      'title' => 'Signal & Noise — Insights',      'subtitle' => 'AI-synthesized recommendations from your analytics, publish history, and automation patterns.' ),
		array( 'slug' => 'sn-health',        'tab' => 'health',       'label' => 'Health',        'title' => 'Signal & Noise — Content Health','subtitle' => 'Detection scans — missing alt text, orphaned media, broken internal links, stale posts.' ),
		array( 'slug' => 'sn-links',         'tab' => 'links',        'label' => 'Links',         'title' => 'Signal & Noise — Links',         'subtitle' => 'External shortcuts — GitHub repos, release pages, Cloudflare, Cloudways.' ),
	);
}

/**
 * Map of legacy tab slugs (and equivalent page slugs) to their canonical
 * destinations: a top tab, a sub-tab and an anchor.
 *
 * Used by sn_admin_maybe_redirect_legacy() to 301 old URLs to canonical
 * `?tab=<top>&sub=<sub>#sn-sec-<anchor>` destinations.
 *
 * The dashboard slug maps to itself (already canonical): an explicit entry
 * so the absence-vs-present check is uniform.
 *
 * @since 3.8.0
 * @return array<string,array{tab:string,anchor:?string}>
 */
function sn_admin_legacy_redirect_map() {
	// `sub` names the canonical sub-tab. `anchor` is the inner section within
	// Settings > General for its 4 form sections (identity, social, open-graph,
	// seo-copy); every other entry has none. This map does not chain, so each
	// entry names the final home directly.
	return array(
		'dashboard'    => array( 'tab' => 'dashboard',  'sub' => null,                'anchor' => null ),
		'identity'     => array( 'tab' => 'settings',   'sub' => 'general',           'anchor' => 'identity' ),
		'social'       => array( 'tab' => 'settings',   'sub' => 'general',           'anchor' => 'social' ),
		'open-graph'   => array( 'tab' => 'settings',   'sub' => 'general',           'anchor' => 'open-graph' ),
		'seo-copy'     => array( 'tab' => 'settings',   'sub' => 'general',           'anchor' => 'seo-copy' ),
		'cloudflare'   => array( 'tab' => 'connections', 'sub' => 'cloudflare',        'anchor' => null ),
		'login'        => array( 'tab' => 'settings',    'sub' => 'security',          'anchor' => null ),
		'webhooks'     => array( 'tab' => 'connections', 'sub' => 'webhooks',          'anchor' => null ),
		'cron'         => array( 'tab' => 'connections', 'sub' => 'cron',              'anchor' => null ),
		'insights'     => array( 'tab' => 'monitoring',  'sub' => 'insights',          'anchor' => null ),
		'health'       => array( 'tab' => 'monitoring',  'sub' => 'health',            'anchor' => null ),
		'rss'          => array( 'tab' => 'monitoring',  'sub' => 'rss',               'anchor' => null ),
		'reading-time' => array( 'tab' => 'content',     'sub' => null,                'anchor' => null ),  // no such leaf: Content's default, no ghost sub
		'links'        => array( 'tab' => 'tools',       'sub' => 'links',             'anchor' => null ),
		'automation'   => array( 'tab' => 'connections', 'sub' => null,                'anchor' => null ),  // a retired top tab
	);
}

/**
 * Leaves whose PARENT tab changed. Keyed '<oldtab>/<oldsub>' → canonical new
 * { tab, sub }. The legacy redirect map handles FLAT slugs (?tab=cloudflare);
 * this handles tab + sub bookmarks (?tab=site&sub=cloudflare) whose parent tab
 * no longer owns the leaf. Consumed by sn_admin_canonical_destination().
 *
 * @since 6.18.0
 * @return array<string,array{tab:string,sub:string}>
 */
function sn_admin_subtab_moves() {
	return array(
		'site/cloudflare'     => array( 'tab' => 'connections', 'sub' => 'cloudflare' ),
		'automation/webhooks' => array( 'tab' => 'connections', 'sub' => 'webhooks' ),
		'automation/cron'     => array( 'tab' => 'connections', 'sub' => 'cron' ),
		'automation/indexnow' => array( 'tab' => 'connections', 'sub' => 'indexnow' ),
		'tools/reading-time'  => array( 'tab' => 'content', 'sub' => null ),           // no such leaf: Content's default

		// ── Leaves that changed parent tab. The resolver runs ONCE per request and
		// does not follow a second hop, so every entry names the FINAL home; one
		// left pointing at an intermediate home would open a tab that no longer
		// owns the leaf. ──
		'content/front-end'      => array( 'tab' => 'settings', 'sub' => 'front-end' ),
		'content/performance'    => array( 'tab' => 'site', 'sub' => 'performance' ),
		'connections/redirects'  => array( 'tab' => 'site', 'sub' => 'redirects' ),
		'content/music'          => array( 'tab' => 'connections', 'sub' => 'music' ),
		'content/rss'            => array( 'tab' => 'monitoring', 'sub' => 'rss' ),
		'tools/block-migrations' => array( 'tab' => 'content', 'sub' => 'block-migrations' ),
		'tools/mcp-connect'      => array( 'tab' => 'ai', 'sub' => 'mcp-connect' ),
		'tools/copilot-usage'    => array( 'tab' => 'ai', 'sub' => 'agent-tools' ), // Agent tools holds what Copilot Usage showed.
		'ai/copilot-usage'       => array( 'tab' => 'ai', 'sub' => 'agent-tools' ),
		'tools/performance'   => array( 'tab' => 'site', 'sub' => 'performance' ),
		'tools/front-end'     => array( 'tab' => 'settings', 'sub' => 'front-end' ),
		'monitoring/music'    => array( 'tab' => 'connections', 'sub' => 'music' ),

		// ── The leaves that moved to Settings whole. A leaf that gave Settings its
		// fields and kept its readings has no line: an entry would redirect the
		// leaf the field came from. ──
		'security/login'      => array( 'tab' => 'settings', 'sub' => 'security' ),
		'site/front-end'      => array( 'tab' => 'settings', 'sub' => 'front-end' ),
		'connections/credentials' => array( 'tab' => 'settings', 'sub' => 'accounts' ),
		'site/identity-and-seo'   => array( 'tab' => 'settings', 'sub' => 'general' ),
		// 'monitoring/rss' is deliberately ABSENT: RSS lives in monitoring, so an
		// entry here would bounce the leaf straight back out of its own tab.
	);
}

/**
 * Resolve where a requested (tab, sub) should canonically land. PURE: no side
 * effects (the GET 301 wrapper and the POST PRG both consume this so a moved
 * leaf lands identically either way).
 *
 * Precedence: (1) a leaf that changed parent tab; (2) a current top tab → null
 * (already canonical, caller passes through verbatim); (3) a legacy tab slug →
 * its mapped destination. Returns null when no redirect is needed.
 *
 * @since 6.18.0
 * @param string $requested_tab
 * @param string $requested_sub
 * @return array{tab:string,sub:?string,anchor:?string}|null
 */
function sn_admin_canonical_destination( $requested_tab, $requested_sub = '' ) {
	$top_tabs = array_column( sn_admin_top_tabs(), 'tab' );

	// 1. A leaf whose parent tab changed (tab + sub bookmark).
	if ( '' !== (string) $requested_sub ) {
		$moves = sn_admin_subtab_moves();
		$key   = $requested_tab . '/' . $requested_sub;
		if ( isset( $moves[ $key ] ) ) {
			return array( 'tab' => $moves[ $key ]['tab'], 'sub' => $moves[ $key ]['sub'], 'anchor' => null );
		}
	}

	// 2. Already a current top tab: no redirect; caller keeps tab + sub verbatim.
	if ( in_array( $requested_tab, $top_tabs, true ) ) {
		return null;
	}

	// 3. Legacy tab slug → mapped destination.
	$map = sn_admin_legacy_redirect_map();
	if ( isset( $map[ $requested_tab ] ) ) {
		return array(
			'tab'    => $map[ $requested_tab ]['tab'],
			'sub'    => $map[ $requested_tab ]['sub'],
			'anchor' => $map[ $requested_tab ]['anchor'],
		);
	}

	return null;
}

/**
 * The PRG (Post/Redirect/Get) target for a save posted from (requested_tab,
 * requested_sub). PURE: the GET 301 and this POST resolver share
 * sn_admin_canonical_destination() so a save lands on the same canonical sub-tab a
 * bookmark would. A moved leaf / legacy slug is rewritten; a current top tab passes
 * through with its sub preserved; an unknown tab falls back to dashboard. A
 * function of its own so the wiring is unit-testable (sn_handle_admin_post itself
 * ends in wp_safe_redirect()+exit and can't be driven by a fixture).
 *
 * @since 6.18.0
 * @param string $requested_tab
 * @param string $requested_sub
 * @return array{tab:string,sub:?string,anchor:?string}
 */
function sn_admin_post_redirect_target( $requested_tab, $requested_sub = '' ) {
	$dest = sn_admin_canonical_destination( $requested_tab, $requested_sub );
	if ( null !== $dest ) {
		return array(
			'tab'    => $dest['tab'],
			'sub'    => ! empty( $dest['sub'] ) ? $dest['sub'] : null,
			'anchor' => ! empty( $dest['anchor'] ) ? $dest['anchor'] : null,
		);
	}
	$top_tabs = array_column( sn_admin_top_tabs(), 'tab' );
	if ( in_array( $requested_tab, $top_tabs, true ) ) {
		return array( 'tab' => $requested_tab, 'sub' => ( '' !== (string) $requested_sub ? $requested_sub : null ), 'anchor' => null );
	}
	return array( 'tab' => 'dashboard', 'sub' => null, 'anchor' => null );
}

/**
 * If the current request has a legacy ?tab=<slug> OR is on a legacy
 * ?page=sn-<slug> URL whose tab is no longer top-level, 301-redirect
 * to the canonical destination + URL fragment.
 *
 * Runs on load-{$hook} for every registered S&N page (inc/admin-menu.php),
 * before any output: a redirect sent after admin-header.php has printed fails
 * and leaves an empty page. GET and HEAD only, so a POST body is never dropped
 * by a 301. wp_safe_redirect() keeps the fragment (wp_sanitize_redirect()
 * allows '#'), and the fragment is the part that scrolls the page to the right
 * sub-section.
 *
 * Same-host admin URLs are trusted; the redirect destination is always
 * constructed from a fixed allow-listed top-tab whitelist, never from
 * user input.
 *
 * @since 3.8.0
 */
function sn_admin_maybe_redirect_legacy() {
	$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
	if ( 'GET' !== $method && 'HEAD' !== $method ) {
		return;
	}

	// Source 1: explicit ?tab=<slug> (+ ?sub=<leaf> for moved-leaf bookmarks).
	$requested_tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : '';
	$requested_sub = isset( $_GET['sub'] ) ? sanitize_text_field( wp_unslash( $_GET['sub'] ) ) : '';

	// Source 2: derive the tab from ?page=sn-<slug> when ?tab= is absent.
	if ( ! $requested_tab && isset( $_GET['page'] ) ) {
		// sn_admin_page_tab_for_slug() maps legacy + retired page slugs to a tab name
		// (sn-automation → automation → connections via the redirect map).
		$requested_tab = sn_admin_page_tab_for_slug( sanitize_text_field( wp_unslash( $_GET['page'] ) ) );
	}

	if ( ! $requested_tab ) {
		return;  // No tab in URL; the dispatcher defaults to 'dashboard'.
	}

	// One resolver for GET 301 + POST PRG. null = already canonical.
	$dest = sn_admin_canonical_destination( $requested_tab, $requested_sub );
	if ( null === $dest ) {
		return;
	}

	$url = admin_url( 'admin.php?page=sn-theme-options&tab=' . rawurlencode( $dest['tab'] ) );
	if ( ! empty( $dest['sub'] ) ) {
		$url .= '&sub=' . rawurlencode( $dest['sub'] );
	}
	// Carry every other query arg through, so a handler's flash (?sn_rss_ok,
	// ?sn_flash, ?new_id) survives a redirect that lands on a legacy URL.
	// http_build_query() encodes each key and value; the host stays admin_url()'s.
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Re-encoded into a same-host admin URL, never output or stored.
	$extra = array_diff_key( (array) wp_unslash( $_GET ), array_flip( array( 'page', 'tab', 'sub' ) ) );
	if ( $extra ) {
		$url .= '&' . http_build_query( $extra, '', '&', PHP_QUERY_RFC3986 );
	}
	if ( ! empty( $dest['anchor'] ) ) {
		$url .= '#sn-sec-' . rawurlencode( $dest['anchor'] );
	}

	// wp_sanitize_redirect() keeps '#', so the fragment survives.
	wp_safe_redirect( $url, 301 );
	exit;
}

/**
 * Map an admin-page slug to a tab name. Used when $_GET['tab'] isn't present.
 *
 * Iterates sn_admin_top_tabs(), then sn_admin_pages() (the legacy slugs).
 * Legacy slugs return their legacy tab name (e.g., 'sn-login' → 'login'); the
 * redirect map in sn_admin_maybe_redirect_legacy() then 301s 'login' →
 * tab=settings&sub=security. Current slugs return their canonical top-tab name
 * (e.g., 'sn-site' → 'site'); no redirect needed.
 */
function sn_admin_page_tab_for_slug( $slug ) {
	foreach ( sn_admin_top_tabs() as $page ) {
		if ( $page['slug'] === $slug ) {
			return $page['tab'];
		}
	}
	foreach ( sn_admin_pages() as $page ) {
		if ( $page['slug'] === $slug ) {
			return $page['tab'];
		}
	}
	// Retired top-tab slugs resolve to their old tab name so the redirect map can
	// 301 them to the new home (sn-automation → automation → connections).
	$retired = array( 'sn-automation' => 'automation' );
	if ( isset( $retired[ $slug ] ) ) {
		return $retired[ $slug ];
	}
	return 'dashboard';
}
