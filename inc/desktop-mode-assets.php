<?php
/**
 * Signal & Noise Tools: the shell's script registrations and shared data global.
 *
 * Registers every sn-desktop-mode* handle on `init` priority 5 (registration
 * only: the shell enqueues by handle) and localizes window.snDesktopData on
 * admin_enqueue_scripts.
 *
 * THE HOOK IS LOAD-BEARING: the block comment below says why it is `init` and
 * not admin_enqueue_scripts:10. The loader, inc/desktop-mode-integration.php,
 * carries the notes that span the modules.
 *
 * @package SignalNoiseTools
 * @since 1.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * THE HOOK. Scripts register on `init` priority 5, widgets and commands on `init`
 * priority 6. The invariant is that a script handle is already registered when
 * the widget registration call fires; the 5/6 split keeps it with margin and is
 * not a shell-mandated contract.
 *
 * admin_enqueue_scripts:10 is too late. The shell builds its serverWidgets /
 * serverCommands / desktopIcons payload inside its enqueue_assets(), hooked there
 * at DEFAULT priority 10 (includes/render/assets.php), and reads the registries
 * EAGERLY (`$payload[$k] = $builder();`, includes/core/payload.php). WordPress
 * runs equal-priority callbacks in INSERTION order, and `active_plugins` is
 * sorted alphabetically, so the shell's callback runs BEFORE any priority-10
 * callback of ours and would read an empty registry.
 *
 * `init` also covers the chromeless / live-refresh path, which rebuilds the
 * same payload OUTSIDE admin_enqueue_scripts entirely. Server-sync there
 * UNREGISTERS any id missing from the refresh, so a late registry can also
 * remove live widgets.
 */
add_action( 'init', function() {
	// Registration only: never wp_enqueue_script() here. The shell enqueues what
	// it needs on shell pages at admin_enqueue_scripts:20, and server-sync
	// lazy-loads the rest by URL; enqueueing here would load them on every admin
	// page.
	if ( ! snt_os_active() ) {
		return;
	}

	// OpenStation rename compat: a tiny prelude that aliases
	// window.desktopModeWidgets ↔ window.openStationWidgets and
	// window.wp.desktop ↔ window.wp.os onto the SAME object. Every other
	// sn-desktop-mode* script names it as a dependency, which orders it first
	// only where WordPress's own enqueue pipeline delivers the script.
	//
	// The shell's lazy widget/command loader (server-sync.ts / command-sync)
	// injects a script's <script src="..."> by URL and never walks this
	// dependency graph, so a widget file or assets/desktop-mode.js can run BEFORE
	// this prelude. That is why each of those files also aliases both names
	// ITSELF. See assets/desktop-mode-os-compat.js and docs/openstation-compat.md.
	wp_register_script(
		'sn-desktop-mode-os-compat',
		plugins_url( 'assets/desktop-mode-os-compat.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		SNT_VERSION,
		true
	);

	// Focus-aware poll cadence the pollers share (full rate focused, 5 min
	// visible-but-unfocused). No dependencies; each widget runs without it.
	wp_register_script(
		'snt-poll-cadence',
		plugins_url( 'assets/snt-poll-cadence.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		SNT_VERSION,
		true
	);

	// One pulse for every widget: stamps that move when what a widget shows
	// changed, read every 20 s focused (inc/desktop-mode-live.php).
	wp_register_script(
		'snt-pulse',
		plugins_url( 'assets/snt-pulse.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'wp-api-fetch', 'snt-poll-cadence' ),
		SNT_VERSION,
		true
	);

	wp_register_script(
		'sn-desktop-mode',
		plugins_url( 'assets/desktop-mode.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'sn-desktop-mode-os-compat', 'wp-api-fetch', 'snt-ability-run' ),
		SNT_VERSION,
		true
	);

	wp_register_script(
		'sn-desktop-mode-widget',
		plugins_url( 'assets/desktop-mode-widget.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'sn-desktop-mode-os-compat', 'wp-api-fetch', 'snt-ability-run', 'snt-poll-cadence', 'snt-pulse' ),
		SNT_VERSION,
		true
	);

	// The cards' shared marks: share bars, their dots, two groups on one row.
	// Optional to every card that uses it (each draws plain rows without it).
	wp_register_script(
		'snt-card-kit',
		plugins_url( 'assets/desktop-mode-card-kit.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		SNT_VERSION,
		true
	);

	// SN Reading's group painter.
	wp_register_script(
		'sn-desktop-mode-widget-groups',
		plugins_url( 'assets/desktop-mode-widget-groups.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'sn-desktop-mode-os-compat', 'wp-api-fetch', 'sn-desktop-mode', 'snt-card-kit', 'snt-poll-cadence' ),
		SNT_VERSION,
		true
	);

	// SN Queue's calendar (the coming weeks, a dot per scheduled note). Optional to
	// the card, which falls back to its Then list.
	wp_register_script(
		'snt-queue-calendar',
		plugins_url( 'assets/desktop-mode-queue-calendar.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		SNT_VERSION,
		true
	);

	// SN Queue: reads the content-queue ability; its Planned button posts through
	// wp.apiFetch, which snt-pulse brings.
	wp_register_script(
		'sn-desktop-mode-widget-queue',
		plugins_url( 'assets/desktop-mode-widget-queue.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'sn-desktop-mode-os-compat', 'snt-ability-run', 'snt-poll-cadence', 'snt-pulse', 'snt-card-kit', 'snt-queue-calendar' ),
		SNT_VERSION,
		true
	);

	// SN Provenance. The anchors ride the abilities run-path (anchor-status read +
	// anchor-sweep action) and the machine readers the desktop/machine-readers
	// REST route (wp-api-fetch); sn-desktop-mode orders the snDesktopData global it
	// reads for the links.
	wp_register_script(
		'sn-desktop-mode-widget-anchors',
		plugins_url( 'assets/desktop-mode-widget-anchors.js', SNT_PATH . 'signal-and-noise-tools.php' ),
		array( 'sn-desktop-mode-os-compat', 'snt-ability-run', 'wp-api-fetch', 'sn-desktop-mode', 'snt-card-kit', 'snt-poll-cadence', 'snt-pulse' ),
		SNT_VERSION,
		true
	);

	// SN Traffic ('views') reads the site-views REST route through wp-api-fetch. SN
	// Systems ('health') reads the localized health and cron summaries and polls
	// the uptime-status ability, so it adds snt-ability-run.
	//
	// Both depend on 'sn-desktop-mode', which carries the window.snDesktopData
	// localize: sharing wp-api-fetch would not order them after it.
	foreach ( array( 'views', 'health' ) as $sn_widget ) {
		wp_register_script(
			'sn-desktop-mode-widget-' . $sn_widget,
			plugins_url( 'assets/desktop-mode-widget-' . $sn_widget . '.js', SNT_PATH . 'signal-and-noise-tools.php' ),
			'health' === $sn_widget
				? array( 'sn-desktop-mode-os-compat', 'wp-api-fetch', 'snt-ability-run', 'sn-desktop-mode', 'snt-poll-cadence', 'snt-card-kit' ) // Edge and Cache side by side
				: array( 'sn-desktop-mode-os-compat', 'wp-api-fetch', 'sn-desktop-mode', 'sn-live-now-admin', 'snt-poll-cadence', 'snt-card-kit' ), // SN Traffic polls every five minutes; its Reading now row is live
			SNT_VERSION,
			true
		);
	}
}, 5 );

/**
 * Localize the shared data global (admin only).
 *
 * On admin_enqueue_scripts, unlike registration: this is not a registry the shell
 * reads at :10, it is per-handle script data WordPress prints when the handle is
 * enqueued. It also reads deploy and health state, which has no business running
 * on front-end `init`.
 */
add_action( 'admin_enqueue_scripts', function() {
	if ( ! snt_os_active() ) {
		return;
	}

	// Shared data — every SN desktop script reads window.snDesktopData.
	// This hook fires on EVERY wp-admin screen, so it runs for any role that can
	// reach one. Everything here but the links and the REST namespace is owner
	// data: another role receives null, nothing is read for it, and the widgets
	// render their honest empty state.
	$sn_is_owner = current_user_can( 'manage_options' );
	$shared = array(
		'restNamespace' => 'signal-noise/v1',
		'theme'         => $sn_is_owner && function_exists( 'snt_deploy_status_for' ) ? snt_deploy_status_for( 'theme' ) : null,
		'plugin'        => $sn_is_owner && function_exists( 'snt_deploy_status_for' ) ? snt_deploy_status_for( 'plugin' ) : null,
		'cronSummary'   => $sn_is_owner && function_exists( 'snt_cron_summary_for_localize' ) ? snt_cron_summary_for_localize() : null,
		// The last alert the hourly run fired, for wp.os.notify. Owner only.
		'alertNotice'   => $sn_is_owner && function_exists( 'snt_alerts_notice_for_user' ) ? snt_alerts_notice_for_user() : null,
		'insightsSummary' => $sn_is_owner && function_exists( 'snt_insights_summary_for_localize' ) ? snt_insights_summary_for_localize() : null,
		// A single option read. Null (never a fabricated zero or a fake pass) when
		// no scan has run, so the widget renders "not scanned yet".
		//
		// NOT here, because this runs on every wp-admin page load: the views SERIES
		// (see the REST endpoint) and uptime, which is a Better Stack API call
		// behind a 90s transient. SN Systems reads uptime live through the
		// uptime-status ability.
		'healthSummary' => $sn_is_owner ? snt_health_summary_for_localize() : null,
		// The extra SN Systems and SN Provenance rows, local reads only, cached 5 min. Owner only.
		'statusExtra'   => $sn_is_owner ? snt_desktop_status_extra() : null,
		// Resolve every link: several of these slugs are not registered pages of their
		// own, and a hardcoded one would wp_die() with "Sorry, you are not allowed
		// to access this page." See snt_desktop_admin_url().
		'pages'         => array(
			'dashboard'    => snt_desktop_admin_url( 'sn-theme-options' ),
			'identity'     => snt_desktop_admin_url( 'sn-identity' ),
			'login'        => snt_desktop_admin_url( 'sn-login' ),
			'cloudflare'   => snt_desktop_admin_url( 'sn-cloudflare' ),
			'cron'         => snt_desktop_admin_url( 'sn-cron' ),
			'insights'     => snt_desktop_admin_url( 'sn-insights' ),
			'rss'          => snt_desktop_admin_url( 'sn-rss' ),
			'reading_time' => snt_desktop_admin_url( 'sn-reading-time' ),
			// Names its view, as every other link names its leaf: on a bare URL an
			// open S&N Analytics would stay on whatever view it showed.
			'analytics'    => snt_analytics_page_url( array( 'sn_view' => 'overview' ) ),
			// The machine readings live in S&N Analytics.
			'machine_readers' => function_exists( 'snt_mr_analytics_view_url' ) ? snt_mr_analytics_view_url( 'machine-readers' ) : snt_analytics_page_url( array( 'sn_view' => 'machine-readers' ) ),
			// Every "Open … →" lands on the LEAF where its reading lives. Uptime and
			// Deploy use 'dashboard', because that leaf paints those two readings.
			'health'          => snt_desktop_admin_url( 'sn-monitoring', 'health' ),
			'provenance'      => snt_desktop_admin_url( 'sn-tools', 'provenance' ),
			'scheduled'       => snt_desktop_admin_url( 'sn-connections', 'scheduled-content' ),
			// Where SN Systems' failing-credential line and SN Provenance's
			// failed-deposit line are fixed.
			'credentials'     => snt_desktop_admin_url( 'sn-settings', 'accounts' ), // the keyring is Settings > Accounts and connections
			'zenodo'          => snt_desktop_admin_url( 'sn-connections', 'zenodo' ),
		),
	);
	// Localize once, on one handle: every script reads the same global, and
	// localizing a second handle would print the whole payload again.
	wp_localize_script( 'sn-desktop-mode', 'snDesktopData', $shared );

	// ENQUEUE THE CARRIER, do not assume the shell will.
	//
	// wp_localize_script attaches data to a HANDLE, and WordPress prints that data
	// only when the handle is enqueued. The shell does not pull it in as a
	// dependency: openstation_resolve_script_payload() resolves only a handle's OWN
	// src and never walks dependencies, so server-sync injects one bare
	// <script src> per widget. Without this line every card fed by the localize
	// goes blank while the ones fed by an ability or REST keep working.
	//
	// Safe on any admin screen: assets/desktop-mode.js no-ops when neither
	// wp.desktop nor wp.os is present.
	wp_enqueue_script( 'sn-desktop-mode' );
	// Readable ink for the shell confirm dialogs S&N opens, with or without an S&N
	// window (assets/snt-confirm-ink.css).
	wp_enqueue_style( 'snt-confirm-ink', plugins_url( 'assets/snt-confirm-ink.css', SNT_PATH . 'signal-and-noise-tools.php' ), array(), SNT_VERSION );
	// S&N's link color, derived from the owner's accent pick, for the widget cards
	// and every S&N window (assets/snt-link.css).
	wp_enqueue_style( 'snt-link', plugins_url( 'assets/snt-link.css', SNT_PATH . 'signal-and-noise-tools.php' ), array(), SNT_VERSION );

	// An alert as a system notification while the app is open. It returns at once
	// in any document without wp.os.notify (a classic window).
	if ( $sn_is_owner ) {
		wp_enqueue_script( 'snt-alert-notify', plugins_url( 'assets/snt-alert-notify.js', SNT_PATH . 'signal-and-noise-tools.php' ), array( 'sn-desktop-mode', 'wp-api-fetch' ), SNT_VERSION, true );
	}
} );
