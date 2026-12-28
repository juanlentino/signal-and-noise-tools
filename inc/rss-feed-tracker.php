<?php
/**
 * RSS feed-request tracker — companion plugin module.
 *
 * Logs every non-bot RSS feed request to `wp_rss_feed_log` (the source of
 * truth for the widget + activity tab) and fires a first-party "RSS Feed
 * Request" custom event to the SN collector (the Cloudflare Worker's
 * `/_sn/px`) so feed traffic surfaces in Analytics → Events alongside the
 * rest of the first-party analytics. Renders a 30-day count widget on the WP
 * admin dashboard and a full settings/stats tab in the plugin's admin pages.
 *
 * The event keeps the name "RSS Feed Request" so it continues the series
 * imported from Plausible.
 *
 * The tracker survives theme switches as long as this plugin stays active.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_RSS_TRACKER_DB_VERSION_OPT = 'sn_rss_tracker_db_version';
const SN_RSS_TRACKER_DB_VERSION     = '1.0.0';
const SN_RSS_TRACKER_TABLE          = 'rss_feed_log';
const SN_RSS_TRACKER_SETTINGS_OPT   = 'sn_rss_tracker_settings';
const SN_RSS_TRACKER_CRON_HOOK      = 'sn_rss_tracker_daily_prune';
// The three writes. Each posts to admin-post.php as action `sn_rss_<op>`,
// with a nonce minted for that action alone (inc/rss-feed-tracker-form-parts.php).
const SN_RSS_TRACKER_ACTION_SAVE    = 'save_settings';
const SN_RSS_TRACKER_ACTION_PURGE   = 'purge_log';
const SN_RSS_TRACKER_ACTION_RESET   = 'reset_defaults';
const SN_RSS_TRACKER_304_SINCE_OPT  = 'sn_rss_tracker_304_since'; // UTC day the count began to include 304s.

// The rest of the module lives in 3 parts files, loaded in this order so
// every hook keeps its place.
require_once __DIR__ . '/rss-feed-tracker-setting.php'; // The option, declared to core with its sanitizer.
require_once __DIR__ . '/rss-feed-tracker-ceiling.php'; // How many requests one day keeps, and the line that says a day was full.
require_once __DIR__ . '/rss-feed-tracker-capture-parts.php';
require_once __DIR__ . '/rss-feed-tracker-form-parts.php';
require_once __DIR__ . '/rss-feed-tracker-render-parts.php';
