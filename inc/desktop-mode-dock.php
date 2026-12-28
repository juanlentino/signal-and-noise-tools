<?php
/**
 * Signal & Noise Tools: the dock placement, its badge, and the desktop icons.
 *
 * Suppression of the shell's automatic dock import, the update-count badge,
 * the two desktop icons, and snt_desktop_admin_url(), the slug resolver every
 * SN link goes through.
 *
 * The dock TILE is not here: apps/sn-dashboard/sn-dashboard.os.php registers it.
 * One id names one thing, so do not register it again.
 *
 * snt_desktop_admin_url() is called from the assets localize too; both files
 * load together from the loader, so the cross-module call is fine.
 *
 * @package SignalNoiseTools
 * @since 1.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One dock tile per surface.
 *
 * The shell imports every top-level admin menu as a dock tile (includes/core/
 * payload.php). S&N Dashboard (`sn-theme-options`) and S&N Analytics
 * (`sn-analytics`) are each a top-level menu AND an app that registers its own
 * tile, and the two tiles have different ids, so without this filter the dock
 * shows both and nothing errors.
 *
 * While the native window is on, the menu's tile is 'hidden' and the app's tile
 * stays. When the owner turns the native window off, the menu's tile goes on the
 * 'dock' and the app's ('app:<slug>' or '<slug>') is 'hidden'. The classic page
 * keeps every other door it has.
 *
 * The filter keys on the MENU SLUG, not the tile's id. Upstream call:
 *   apply_filters( 'openstation_dock_placement', 'dock', $menu_slug );
 */
add_filter( 'openstation_dock_placement', function( $placement, $menu_slug ) {
	// The Signal & Noise app ('signal-noise') has no branch here: its native window
	// is always on (snt_os_native_window_enabled()), so its tile always stays.
	if ( 'sn-dashboard' === $menu_slug || 'app:sn-dashboard' === $menu_slug ) {
		return function_exists( 'snt_os_native_window_enabled' ) && ! snt_os_native_window_enabled( 'dashboard' )
			? 'hidden'
			: $placement;
	}
	if ( 'sn-theme-options' === $menu_slug ) {
		return ( ! function_exists( 'snt_os_native_window_enabled' ) || snt_os_native_window_enabled( 'dashboard' ) )
			? 'hidden'
			: 'dock';
	}
	if ( 'app:sn-analytics' === $menu_slug ) {
		return function_exists( 'snt_os_native_window_enabled' ) && ! snt_os_native_window_enabled( 'analytics' )
			? 'hidden'
			: $placement;
	}
	if ( 'sn-analytics' === $menu_slug ) {
		return ( ! function_exists( 'snt_os_native_window_enabled' ) || snt_os_native_window_enabled( 'analytics' ) )
			? 'hidden'
			: 'dock';
	}
	return $placement;
}, 10, 2 );

/**
 * Keep every App Framework definition registered, but remove a disabled app's
 * launcher from the dock by changing only its per-request window placement.
 */
add_filter( 'openstation_app_window_args', function( $window_args, $app_id ) {
	$preference = array(
		'sn-dashboard' => 'dashboard',
		'sn-analytics' => 'analytics',
	);
	$app_id     = (string) $app_id;
	if ( isset( $preference[ $app_id ] ) && function_exists( 'snt_os_native_window_enabled' ) && ! snt_os_native_window_enabled( $preference[ $app_id ] ) ) {
		$window_args['placement'] = 'none';
	}
	return $window_args;
}, 10, 2 );

/**
 * Badge count for the dock: how many of theme and plugin have an update
 * available. 0 = no badge (the shell's convention).
 */
function snt_desktop_dock_badge() {
	$badge = 0;
	if ( 'available' === ( snt_deploy_status_for( 'theme' )['state']  ?? '' ) ) { $badge++; }
	if ( 'available' === ( snt_deploy_status_for( 'plugin' )['state'] ?? '' ) ) { $badge++; }
	return $badge;
}

/**
 * Resolve any SN admin page slug, current OR retired, to a URL that loads.
 *
 * Only the top tabs (inc/admin-menu.php) and S&N Analytics are registered pages.
 * Any other SN slug (sn-identity, sn-cron, sn-rss, …) has no page behind it, and
 * admin.php answers it with core's "Sorry, you are not allowed to access this
 * page." The legacy redirect cannot help, because it runs on the load hook of a
 * REGISTERED page. So never hardcode a slug: this goes through the same resolver
 * the redirect uses and always lands on the registered parent
 * (page=sn-theme-options&tab=…), following the tab data.
 *
 * @since 9.55.0
 * @param string $slug Any SN admin page slug, current or retired.
 * @param string $sub  Optional leaf, for a sub-tab the slug cannot express. A leaf
 *                     the resolver already found wins.
 * @return string An admin URL whose `page=` is always a registered page.
 */
function snt_desktop_admin_url( $slug, $sub = '' ) {
	// The analytics screen is its OWN top-level menu, not an SN tab, so the
	// resolver has no entry for it and would fall through to 'dashboard': a link
	// that loads perfectly and goes to the wrong place. The URL comes from the
	// accessor so it follows the page if it moves.
	if ( 'sn-analytics' === $slug ) {
		return snt_analytics_page_url();
	}

	// The tab data lives in a sibling module; a missing resolver must degrade to
	// the one slug that is always registered, never to a fatal.
	if ( ! function_exists( 'sn_admin_page_tab_for_slug' ) ) {
		return admin_url( 'admin.php?page=sn-theme-options' );
	}

	$tab  = sn_admin_page_tab_for_slug( $slug );
	// null = the tab is already canonical; otherwise it maps a legacy tab to its
	// current home (and may carry a sub-leaf or an anchor).
	$dest = sn_admin_canonical_destination( $tab );

	$url = admin_url( 'admin.php?page=sn-theme-options&tab=' . rawurlencode( $dest ? $dest['tab'] : $tab ) );
	if ( $dest && ! empty( $dest['sub'] ) ) {
		$url .= '&sub=' . rawurlencode( $dest['sub'] );
	}
	// Pass a leaf as $sub, never as a query string inside $slug: that matches no
	// slug, and the resolver falls through to 'dashboard'.
	if ( '' !== $sub && ! ( $dest && ! empty( $dest['sub'] ) ) ) {
		$url .= '&sub=' . rawurlencode( $sub );
	}
	// The anchor (a URL FRAGMENT) must be the LAST thing appended: anything after
	// the '#' never reaches the server as a query param.
	if ( $dest && ! empty( $dest['anchor'] ) ) {
		$url .= '#sn-sec-' . rawurlencode( $dest['anchor'] );
	}
	return $url;
}

/**
 * Desktop icons: S&N Home and SN Identity.
 */
add_action( 'init', function() {
	if ( ! snt_os_register_icon_available() ) {
		return;
	}

	// S&N Home is the native replacement for the classic S&N Dashboard. The icon
	// opens the HOST window (`window` is the shell's own icon target: the
	// framework registers an app's desktop_icon with it), not the classic page in
	// a chromeless frame. Keep the id: the icon's position and its attention badge
	// hang on it.
	$dashboard_icon = array(
		'title' => 'S&N Home',
		'icon'  => SNT_URL . 'assets/icons/sn-home.svg?ver=' . SNT_VERSION, // The window's own faders.
	);
	if ( ! function_exists( 'snt_os_native_window_enabled' ) || snt_os_native_window_enabled( 'dashboard' ) ) {
		$dashboard_icon['window'] = 'sn-dashboard';
	} else {
		$dashboard_icon['url'] = admin_url( 'admin.php?page=sn-theme-options' );
	}
	snt_os_register_icon( 'sn-icon-dashboard', $dashboard_icon );

	snt_os_register_icon( 'sn-icon-identity', array(
		'title' => 'SN Identity',
		'icon'  => 'dashicons-id',
		'url'   => snt_desktop_admin_url( 'sn-identity' ),
	) );
} );
