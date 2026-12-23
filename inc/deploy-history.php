<?php
/**
 * Signal & Noise Tools — Local deploy history.
 *
 * Records WP-admin Updates installs of the SN theme + plugin into a custom
 * option, then merges those records with the GitHub Actions workflow runs
 * cache so the Dashboard "Recent deploys" panel reflects what *actually*
 * landed — not just what CI recorded.
 *
 * Background: pre-v1.10.1 the plugin auto-deployed on tag push, so every
 * release fired a GHA workflow run and the Dashboard's "Recent deploys"
 * list (sourced from the workflow-runs API) was accurate. v1.10.1 made
 * plugin deploys manual-dispatch only (security: bound the SSH key's
 * blast radius). Theme followed in v8.5.1. Since then, every release that
 * lands via wp-admin → Dashboard → Updates → "Update plugin/theme" is
 * INVISIBLE to the GHA-only "Recent deploys" panel. The user's dashboard
 * froze at the last auto-on-tag-push deploy (plugin v3.8.6) while real
 * usage continued through v3.9.x → v4.1.x.
 *
 * Fix (v4.1.4, audit follow-up): hook `upgrader_process_complete`, filter
 * to just SN packages, persist a compact record per install. The renderer
 * (inc/admin-tab-dashboard.php) merges these with GHA runs, sorted by
 * timestamp newest-first, deduped by (repo, ref). The `html_url` field is
 * empty for wp-admin installs — the dashboard renderer already handles
 * that branch (renders an empty `<span>` instead of the GitHub link).
 *
 * Schema: option `sn_deploy_history` (autoloaded=no — read only on the
 * SN admin page) holds at most 20 records, FIFO. Each record matches the
 * `$runs` shape from snt_gh_recent_runs_merged() exactly so the renderer
 * needs no per-source branching.
 *
 * @package SignalNoiseTools
 * @since 4.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_DEPLOY_HISTORY_OPTION   = 'sn_deploy_history';
const SNT_DEPLOY_HISTORY_MAX_ROWS = 20;

// v4.1.5: tiny autoloaded sentinel for the admin_init version-check fast
// path. Stores { plugin: 'X.Y.Z', theme: 'X.Y.Z' } so the version-check
// can short-circuit on every admin page load via in-memory comparison
// against the autoloaded alloptions cache — no DB read on the hot path.
// The history option itself stays autoload=no.
const SNT_DEPLOY_HISTORY_SENTINEL_OPTION = 'sn_deploy_history_current_versions';

// (render hardening FIX 2): the version-change page-cache rollover used to
// fire the full CDN/Varnish purge chain synchronously on admin_init — blocking
// the first admin view after every update on the whole chain. It now schedules
// this single event (deduped via wp_next_scheduled) so the purge runs in cron
// context instead; see snt_deploy_history_purge_rollover_run() below.
const SNT_DEPLOY_HISTORY_PURGE_HOOK = 'sn_deploy_history_purge_rollover';

/**
 * Map of SN package handles to their (repo, package-key) tuples.
 * Mirrors SNT_DEPLOY_REPOS from inc/admin-tab-dashboard.php so the
 * dashboard renderer's `snt_dashboard_short_repo()` logic works on
 * records from this module (the renderer strips the `-tools` suffix
 * for the "plugin" label).
 *
 * Intentionally theme + plugin ONLY. The five Cloudflare workers on
 * Deploy Status (inc/deploy-workers.php / snt_deploy_workers_registry)
 * never install via the WP upgrader, so they have no history rows here
 * and must not be added to this map just to "keep the mirror complete".
 *
 * Keys here are the wp-admin upgrader's identifier — plugin uses
 * the `{folder}/{file}.php` basename, theme uses the stylesheet slug.
 */
const SNT_DEPLOY_HISTORY_PACKAGES = array(
	'plugin' => array(
		'upgrader_id' => 'signal-and-noise-tools/signal-and-noise-tools.php',
		'repo'        => 'juanlentino/signal-and-noise-tools',
	),
	'theme'  => array(
		'upgrader_id' => 'signal-and-noise',
		'repo'        => 'juanlentino/signal-and-noise',
	),
);

/**
 * Record a single SN package install in the deploy history.
 *
 * Called from the `upgrader_process_complete` hook handler below;
 * exposed as a named function so future surfaces (e.g., REST install
 * endpoint, CLI command) can also write records.
 *
 * @param string $package_key 'plugin' or 'theme'
 * @param string $version     Resolved post-install version (e.g., '4.1.4')
 * @return bool true if written, false on validation failure.
 */
function snt_deploy_history_record( $package_key, $version ) {
	if ( ! isset( SNT_DEPLOY_HISTORY_PACKAGES[ $package_key ] ) ) {
		return false;
	}
	$version = trim( (string) $version );
	if ( '' === $version ) {
		return false;
	}

	$repo = SNT_DEPLOY_HISTORY_PACKAGES[ $package_key ]['repo'];

	// Match the snt_gh_recent_runs_merged() record shape so the
	// dashboard renderer doesn't need to know which source emitted
	// the row. Differences from a real GHA run:
	//   - `id` is a synthetic timestamp+rand (positive int; no collision with GHA run IDs in practice)
	//   - `html_url` is empty (renderer falls back to empty <span>)
	//   - `trigger` = 'wp_admin' (vs 'workflow_dispatch' / 'push' for GHA runs)
	//   - `duration_s` = null (instant from user perspective; not measured)
	$record = array(
		'id'         => (int) ( time() * 1000 + wp_rand( 0, 999 ) ),
		'status'     => 'completed',
		'conclusion' => 'success',
		'ref'        => 'v' . ltrim( $version, 'v' ),
		'trigger'    => 'wp_admin',
		'created_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
		'duration_s' => null,
		'html_url'   => '',
		'repo'       => $repo,
	);

	$history = get_option( SNT_DEPLOY_HISTORY_OPTION, array() );
	if ( ! is_array( $history ) ) {
		$history = array();
	}

	// Newest first. Cap at SNT_DEPLOY_HISTORY_MAX_ROWS rows.
	array_unshift( $history, $record );
	if ( count( $history ) > SNT_DEPLOY_HISTORY_MAX_ROWS ) {
		$history = array_slice( $history, 0, SNT_DEPLOY_HISTORY_MAX_ROWS );
	}

	update_option( SNT_DEPLOY_HISTORY_OPTION, $history, false );
	return true;
}

/**
 * Return the local install history, newest first.
 *
 * @param int|null $limit Max rows to return. Null = all.
 * @return array Records in `$runs` shape.
 */
function snt_deploy_history_get( $limit = null ) {
	$history = get_option( SNT_DEPLOY_HISTORY_OPTION, array() );
	if ( ! is_array( $history ) ) {
		return array();
	}
	if ( is_int( $limit ) && $limit > 0 && count( $history ) > $limit ) {
		$history = array_slice( $history, 0, $limit );
	}
	return $history;
}

/**
 * Whether the package's newest row is this version: its install is on record.
 * An older version put back is not, its row is further down.
 *
 * @param string $package_key 'plugin' or 'theme'.
 * @param string $version     Version, with or without a leading 'v'.
 * @return bool
 */
function snt_deploy_history_is_newest( $package_key, $version ) {
	$repo = SNT_DEPLOY_HISTORY_PACKAGES[ $package_key ]['repo'] ?? '';
	foreach ( snt_deploy_history_get() as $row ) {
		if ( $repo === ( $row['repo'] ?? '' ) ) {
			return 'v' . ltrim( (string) $version, 'v' ) === ( $row['ref'] ?? '' );
		}
	}
	return false;
}

/**
 * Whether an update purge has run since the newest install. The theme sends
 * one purge in an update request, once the new files are there; a package
 * that the same request installs after it still has a purge to come.
 *
 * @return bool
 */
function snt_deploy_history_update_purged() {
	$now = time();
	$at  = (int) strtotime( (string) ( snt_deploy_history_get( 1 )[0]['created_at'] ?? '' ) );
	return $at > 0 && function_exists( 'snt_purge_ran_recently' ) && snt_purge_ran_recently( 'update', $now - $at, $now );
}

/**
 * Merge GHA workflow runs with local wp-admin installs.
 *
 * Order: created_at DESC. Dedupe: if the same (repo, ref) appears in
 * both sources, prefer the GHA record (has html_url for click-through).
 * Wp-admin installs that don't have a GHA companion are kept as-is.
 *
 * @param array $repos Array of GitHub "owner/repo" strings to fetch from GHA.
 * @param int   $limit Total records to return after merge + dedupe.
 * @return array Records in `$runs` shape.
 */
function snt_deploy_history_merged( array $repos, $limit = 5 ) {
	$gha_runs = function_exists( 'snt_gh_recent_runs_merged' )
		? snt_gh_recent_runs_merged( $repos, $limit * 2 )
		: array();

	$local = snt_deploy_history_get();

	// Index GHA runs by (repo, ref) so we can dedupe.
	$seen = array();
	foreach ( $gha_runs as $run ) {
		$key = (string) ( $run['repo'] ?? '' ) . '|' . (string) ( $run['ref'] ?? '' );
		$seen[ $key ] = true;
	}

	$merged = $gha_runs;
	foreach ( $local as $row ) {
		$key = (string) ( $row['repo'] ?? '' ) . '|' . (string) ( $row['ref'] ?? '' );
		if ( isset( $seen[ $key ] ) ) {
			continue; // GHA wins.
		}
		$merged[] = $row;
		$seen[ $key ] = true;
	}

	// Sort by created_at DESC.
	usort( $merged, function( $a, $b ) {
		$ta = strtotime( (string) ( $a['created_at'] ?? '' ) );
		$tb = strtotime( (string) ( $b['created_at'] ?? '' ) );
		if ( $ta === $tb ) {
			return 0;
		}
		return ( $ta < $tb ) ? 1 : -1;
	} );

	if ( count( $merged ) > $limit ) {
		$merged = array_slice( $merged, 0, $limit );
	}
	return $merged;
}

/**
 * Hook handler: records an install of our plugin or theme as it happens. Any
 * other package is ignored.
 *
 * WordPress names the packages of an update as a list on the Updates screen
 * ('plugins', 'themes') and one at a time in the background ('plugin',
 * 'theme'). The version is read from the file that has just been written, so
 * a theme object this request built before the update does not answer for it.
 * No row when that is still the newest row's version, or when a single update
 * ended in an error: WordPress puts the old files back.
 *
 * @param WP_Upgrader $upgrader   The upgrader; its skin holds the result.
 * @param array       $hook_extra { action, type, plugins[], themes[], plugin, theme }
 */
function snt_deploy_history_on_upgrader_complete( $upgrader, $hook_extra ) {
	if ( ! is_array( $hook_extra ) || ! in_array( $hook_extra['action'] ?? '', array( 'update', 'install' ), true ) ) {
		return;
	}
	foreach ( SNT_DEPLOY_HISTORY_PACKAGES as $key => $package ) {
		$id     = $package['upgrader_id'];
		$listed = in_array( $id, (array) ( $hook_extra[ $key . 's' ] ?? array() ), true );
		$single = ( $hook_extra[ $key ] ?? '' ) === $id && ! is_wp_error( $upgrader->skin->result ?? null );
		if ( ( $hook_extra['type'] ?? '' ) !== $key || ( ! $listed && ! $single ) ) {
			continue;
		}
		$file    = 'plugin' === $key ? WP_PLUGIN_DIR . '/' . $id : get_theme_root( $id ) . '/' . $id . '/style.css';
		$version = is_readable( $file ) ? trim( (string) get_file_data( $file, array( 'version' => 'Version' ) )['version'] ) : '';
		if ( ! snt_deploy_history_is_newest( $key, $version ) ) {
			snt_deploy_history_record( $key, $version ); // refuses an empty version.
		}
	}
}
add_action( 'upgrader_process_complete', 'snt_deploy_history_on_upgrader_complete', 10, 2 );

/**
 * After a background run: when WordPress undid the plugin's update because of
 * a fatal error, the version it put back (the one that runs now) is an
 * install of its own.
 *
 * @param array $results Core's results, by type, one entry for each update.
 */
function snt_deploy_history_on_update_undone( $results ) {
	foreach ( (array) ( $results['plugin'] ?? array() ) as $update ) {
		if ( SNT_DEPLOY_HISTORY_PACKAGES['plugin']['upgrader_id'] === ( $update->item->plugin ?? '' ) && is_wp_error( $update->result ) && in_array( 'plugin_update_fatal_error_rollback_successful', $update->result->get_error_codes(), true ) ) {
			snt_deploy_history_record( 'plugin', SNT_VERSION );
		}
	}
}
add_action( 'automatic_updates_complete', 'snt_deploy_history_on_update_undone' );

/**
 * Admin-init version-check — self-heals the self-observation gap.
 *
 * The problem (v4.1.4): `upgrader_process_complete` fires in the SAME
 * PHP request as the install. When v4.1.3 was the on-disk version, its
 * code (which had no handler for this hook) is what's in memory during
 * the v4.1.4 install. So the v4.1.4 install can't be recorded by the
 * hook that v4.1.4 added — the handler doesn't exist in v4.1.3's
 * memory image. The install slips through.
 *
 * The fix (v4.1.5): on every admin page load, compare the in-memory
 * plugin + theme versions against a tiny autoloaded sentinel option.
 * If they differ (or sentinel is missing), check if the version is
 * already recorded — if not, record it now.
 *
 * Performance:
 *   - Sentinel option is autoload=true → loaded once per request into
 *     wp_load_alloptions cache. No DB read on the fast path.
 *   - Version compare is in-memory string equality.
 *   - DB write only on actual version change.
 *
 * Dedupe: the upgrader_process_complete hook records an install while it
 * happens, so a version that is the package's newest row already
 * (snt_deploy_history_is_newest()) gets no second one here.
 *
 * Capability check: only fires for users with `manage_options` — those
 * are the only users who see the dashboard anyway, so we don't burn
 * cycles on every subscriber visiting wp-admin.
 *
 * @since 4.1.5
 */
function snt_deploy_history_version_check() {
	static $checked = false;
	if ( $checked ) {
		return;
	}
	$checked = true;

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$current_plugin = defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '';

	$current_theme = '';
	if ( function_exists( 'wp_get_theme' ) ) {
		$theme = wp_get_theme();
		// Only treat the active theme as the SN theme if it actually IS
		// 'signal-and-noise' — protects against attributing a different
		// theme's version to the SN repo if the user has switched themes.
		if ( $theme && method_exists( $theme, 'get_stylesheet' ) && 'signal-and-noise' === $theme->get_stylesheet() ) {
			$current_theme = (string) $theme->get( 'Version' );
		}
	}

	if ( '' === $current_plugin && '' === $current_theme ) {
		return;
	}

	$sentinel = get_option( SNT_DEPLOY_HISTORY_SENTINEL_OPTION, array() );
	if ( ! is_array( $sentinel ) ) {
		$sentinel = array();
	}

	$dirty = false;
	// 20.7.0: whether every change seen here came through WordPress's updater
	// (its own hook recorded the version during the install, beside the
	// theme's update purge). A version found only now is a deploy that
	// bypassed the updater, and its rollover must run.
	$via_updater   = true;
	$theme_changed = false;
	$prior_plugin  = '';

	if ( '' !== $current_plugin ) {
		$seen_plugin = isset( $sentinel['plugin'] ) ? (string) $sentinel['plugin'] : '';
		if ( $seen_plugin !== $current_plugin ) {
			// The updater's hook records its updates, so a version that is not
			// the newest row came another way: an upload, a copy, a rollback.
			if ( ! snt_deploy_history_is_newest( 'plugin', $current_plugin ) ) {
				$via_updater = false;
				snt_deploy_history_record( 'plugin', $current_plugin );
			}
			$prior_plugin       = $seen_plugin;
			$sentinel['plugin'] = $current_plugin;
			$dirty = true;
		}
	}

	if ( '' !== $current_theme ) {
		$seen_theme = isset( $sentinel['theme'] ) ? (string) $sentinel['theme'] : '';
		if ( $seen_theme !== $current_theme ) {
			if ( ! snt_deploy_history_is_newest( 'theme', $current_theme ) ) {
				$via_updater = false;
				snt_deploy_history_record( 'theme', $current_theme );
			}
			$sentinel['theme'] = $current_theme;
			$dirty             = true;
			$theme_changed     = true;
		}
	}

	if ( $dirty ) {
		// autoload=true → small footprint, accessed per admin request.
		update_option( SNT_DEPLOY_HISTORY_SENTINEL_OPTION, $sentinel, true );

		// v4.8.1: on a real version change, roll over the HTML page caches
		// (they hold inlined critical CSS), theme gotcha #28. Breeze's cache was
		// one until 2026-10-13; now it is the Cloudflare edge. Listener lives in the
		// theme (template-maintenance.php); template_overrides=false preserves
		// Site Editor DB overrides (matches the dashboard "Purge All Caches").
		//
		// (render hardening FIX 2): that purge chain used to fire
		// SYNCHRONOUSLY, right here, on admin_init — the first admin view after
		// an update paid for the full CDN/Varnish purge inline. This admin_init
		// path now does only the cheap option write above; the purge itself
		// moves to snt_deploy_history_purge_rollover_run(), scheduled as a
		// single deduped event so it runs in cron context instead.
		// 20.7.0: an update through WordPress already purged (the theme's
		// update purge, inside the update request), so this second purge only
		// emptied caches again. It stays for deploys that bypass the updater.
		$update_purged = $via_updater && snt_deploy_history_update_purged();
		// Owner 2026-10-05 (option B): a plugin-only change whose release says
		// it changes nothing public needs no rollover either (the theme's update
		// purge skips it for the same reason). A theme change always rolls over,
		// and so does a jump past a public release or a rollback (Codex P1).
		if ( ! $theme_changed && snt_release_skips_purge( $prior_plugin, $current_plugin ) ) {
			$update_purged = true;
		}
		if ( ! $update_purged && has_filter( 'sn_purge_all_caches_result' ) && function_exists( 'wp_schedule_single_event' ) ) {
			$already_scheduled = function_exists( 'wp_next_scheduled' ) && wp_next_scheduled( SNT_DEPLOY_HISTORY_PURGE_HOOK );
			if ( ! $via_updater ) {
				update_option( 'snt_rollover_bypassed_updater', 1, false ); // The run must not skip.
			}
			if ( ! $already_scheduled ) {
				wp_schedule_single_event( time(), SNT_DEPLOY_HISTORY_PURGE_HOOK );
			}
		}
	}
}
add_action( 'admin_init', 'snt_deploy_history_version_check' );

/**
 * This release's `Front-End Change:` header, written by tools/cut-release.sh:
 * 'yes', 'no', or '' when absent (an older release). Anything but an explicit
 * 'no' purges.
 *
 * @param string|null $file Test seam: the plugin main file.
 * @return string
 */
function snt_release_front_end_change( $file = null ) {
	$file = null === $file ? ( defined( 'SNT_PATH' ) ? SNT_PATH . 'signal-and-noise-tools.php' : '' ) : (string) $file;
	if ( '' === $file || ! is_readable( $file ) || ! function_exists( 'get_file_data' ) ) {
		return '';
	}
	$h = get_file_data( $file, array( 'front_end' => 'Front-End Change' ) );
	$v = strtolower( trim( (string) ( $h['front_end'] ?? '' ) ) );
	return in_array( $v, array( 'yes', 'no' ), true ) ? $v : '';
}

/**
 * Whether moving the plugin from $from to $to changes nothing public.
 *
 * True only for a FORWARD update to a release that says "Front-End Change:
 * no", from a version at or after its "Front-End Baseline:" (the last
 * release that changed the public output). The "no" describes one step; the
 * baseline makes it hold across every release since, so an update that
 * jumps past a public release, a rollback, an unknown prior version or a
 * missing header all purge.
 *
 * @param string      $from The plugin version before the update ('' unknown).
 * @param string      $to   The plugin version now.
 * @param string|null $file Test seam: the plugin main file.
 * @return bool
 */
function snt_release_skips_purge( $from, $to, $file = null ) {
	$semver = '/^\d+\.\d+\.\d+$/';
	$from   = (string) $from;
	$to     = (string) $to;
	if ( 'no' !== snt_release_front_end_change( $file ) || ! preg_match( $semver, $from ) || ! preg_match( $semver, $to ) ) {
		return false;
	}
	$file = null === $file ? ( defined( 'SNT_PATH' ) ? SNT_PATH . 'signal-and-noise-tools.php' : '' ) : (string) $file;
	$h    = get_file_data( $file, array( 'base' => 'Front-End Baseline' ) );
	$base = trim( (string) ( $h['base'] ?? '' ) );
	return 1 === preg_match( $semver, $base ) && version_compare( $to, $from, '>' ) && version_compare( $from, $base, '>=' );
}

/**
 * Out-of-band handler for the version-change rollover purge — hooked to
 * SNT_DEPLOY_HISTORY_PURGE_HOOK (render hardening FIX 2). Runs the
 * SAME filter chain snt_deploy_history_version_check() used to fire inline;
 * template_overrides stays false to preserve Site Editor DB overrides
 * (matches the dashboard "Purge All Caches" semantics).
 */
function snt_deploy_history_purge_rollover_run() {
	// 20.7.0: checked again here, not only when queued: a delayed cron can
	// run this after the update purge it was meant to stand in for. A deploy
	// that bypassed the updater always runs: no update purge saw its files.
	$bypassed = (bool) get_option( 'snt_rollover_bypassed_updater', false );
	delete_option( 'snt_rollover_bypassed_updater' );
	if ( ! $bypassed && snt_deploy_history_update_purged() ) {
		return;
	}
	if ( has_filter( 'sn_purge_all_caches_result' ) ) {
		// 20.7.0: page caches only, like the update purge; never all of Redis.
		(int) apply_filters( 'sn_purge_all_caches_result', 0, array( 'template_overrides' => false, 'object_cache' => false, 'trigger' => 'rollover' ) );
	}
}
add_action( SNT_DEPLOY_HISTORY_PURGE_HOOK, 'snt_deploy_history_purge_rollover_run' );
