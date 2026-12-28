<?php
/**
 * Signal & Noise Tools: local deploy history.
 *
 * Records installs of the SN theme and plugin on this site, then merges those
 * records with the GitHub Actions workflow runs so "Recent deploys" shows what
 * landed here, not just what CI ran: an update through wp-admin fires no
 * workflow. Merged rows are newest first, deduped by (repo, ref).
 *
 * Storage: option `sn_deploy_history` (autoload=no) holds at most
 * SNT_DEPLOY_HISTORY_MAX_ROWS records, newest first. Each record has the row
 * shape of snt_gh_recent_runs_merged(), so the renderer needs no per-source
 * branching; `html_url` is empty because there is no run to link.
 *
 * @package SignalNoiseTools
 * @since 4.1.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_DEPLOY_HISTORY_OPTION   = 'sn_deploy_history';
const SNT_DEPLOY_HISTORY_MAX_ROWS = 20;

// { plugin: version, theme: version }, as last seen. Autoloaded, so the admin_init
// version check compares in memory with no DB read; the history option itself
// stays autoload=no.
const SNT_DEPLOY_HISTORY_SENTINEL_OPTION = 'sn_deploy_history_current_versions';

// The page-cache purge after a version change runs in this single cron event, so
// the first admin view after an update does not wait for the whole purge chain.
const SNT_DEPLOY_HISTORY_PURGE_HOOK = 'sn_deploy_history_purge_rollover';

/**
 * Map of SN package handles to their (repo, upgrader id) pairs. The repos match
 * SNT_DEPLOY_REPOS in inc/admin-tab-dashboard.php, which is what the merge and
 * the renderer key on.
 *
 * Theme + plugin ONLY. The Cloudflare workers on Deploy Status
 * (snt_deploy_workers_registry()) never install via the WP upgrader, so they
 * have no history rows here.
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
 * Called from the two updater hooks and the admin_init version check below.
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

	// The snt_gh_recent_runs_merged() row shape. What differs from a GHA run:
	//   - `id` is a synthetic timestamp+rand (positive int; no collision with GHA run IDs in practice)
	//   - `html_url` is empty (no run to link)
	//   - `trigger` = 'wp_admin' (vs 'workflow_dispatch' / 'push' for GHA runs)
	//   - `duration_s` = null (not measured)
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
	return $at > 0 && snt_purge_ran_recently( 'update', $now - $at, $now );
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
	$gha_runs = snt_gh_recent_runs_merged( $repos, $limit * 2 );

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
 * Admin-init version check: records an install the updater's hook did not see.
 *
 * That hook runs in the request that installs, with the code of the version
 * being replaced, and records only what WordPress's updater names. An upload, a
 * copy or a rollback is not recorded there. So every admin page load compares
 * the running plugin and theme versions with the sentinel, and a changed version
 * that is not the package's newest row (snt_deploy_history_is_newest()) is
 * recorded here.
 *
 * Cost: the sentinel is autoloaded and the compare is string equality, so the
 * database is written only on an actual version change. Users without
 * `manage_options` are skipped.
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
	$theme = wp_get_theme();
	// The active theme's version counts only when it IS 'signal-and-noise';
	// another theme's version must not be attributed to the SN repo.
	if ( $theme && method_exists( $theme, 'get_stylesheet' ) && 'signal-and-noise' === $theme->get_stylesheet() ) {
		$current_theme = (string) $theme->get( 'Version' );
	}

	if ( '' === $current_plugin && '' === $current_theme ) {
		return;
	}

	$sentinel = get_option( SNT_DEPLOY_HISTORY_SENTINEL_OPTION, array() );
	if ( ! is_array( $sentinel ) ) {
		$sentinel = array();
	}

	$dirty = false;
	// Whether every change seen here came through WordPress's updater (its own
	// hook recorded the version during the install). A version found only now is a
	// deploy that bypassed the updater, and its rollover must run.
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

		// On a version change, roll over the HTML page caches: they hold inlined
		// critical CSS. The listener is the theme's (template-maintenance.php).
		// The purge itself runs in cron, not here: see
		// SNT_DEPLOY_HISTORY_PURGE_HOOK.
		//
		// An update through WordPress already purged (the theme's update purge,
		// inside the update request), so a second purge would only empty the
		// caches again. The rollover is for deploys that bypass the updater.
		$update_purged = $via_updater && snt_deploy_history_update_purged();
		// A plugin-only change whose release says it changes nothing public needs
		// no rollover either (the theme's update purge skips it for the same
		// reason). A theme change always rolls over, and so does a jump past a
		// public release or a rollback.
		if ( ! $theme_changed && snt_release_skips_purge( $prior_plugin, $current_plugin ) ) {
			$update_purged = true;
		}
		if ( ! $update_purged && has_filter( 'sn_purge_all_caches_result' ) ) {
			$already_scheduled = (bool) wp_next_scheduled( SNT_DEPLOY_HISTORY_PURGE_HOOK );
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
	if ( '' === $file || ! is_readable( $file ) ) {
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
 * The version-change rollover purge, on SNT_DEPLOY_HISTORY_PURGE_HOOK.
 * template_overrides stays false to preserve Site Editor DB overrides (as the
 * dashboard "Purge All Caches" does).
 */
function snt_deploy_history_purge_rollover_run() {
	// Checked again here, not only when queued: a delayed cron can run this after
	// the update purge it was meant to stand in for. A deploy that bypassed the
	// updater always runs: no update purge saw its files.
	$bypassed = (bool) get_option( 'snt_rollover_bypassed_updater', false );
	delete_option( 'snt_rollover_bypassed_updater' );
	if ( ! $bypassed && snt_deploy_history_update_purged() ) {
		return;
	}
	if ( has_filter( 'sn_purge_all_caches_result' ) ) {
		// Page caches only, like the update purge; never the object cache.
		(int) apply_filters( 'sn_purge_all_caches_result', 0, array( 'template_overrides' => false, 'object_cache' => false, 'trigger' => 'rollover' ) );
	}
}
add_action( SNT_DEPLOY_HISTORY_PURGE_HOOK, 'snt_deploy_history_purge_rollover_run' );
