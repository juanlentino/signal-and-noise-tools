<?php
/**
 * The beacon bot-signals readout's nightly store (inc/analytics-bot-signals.php
 * computes it) and its reader, signal-noise/bot-signals, read through
 * sn-status{bot_signals}. Remote twin signal-noise/remote-bot-signals
 * (inc/abilities-remote-set.php) reads the same schema function below.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read AE and store the readout. Stores only on a real read: a failed query
 * keeps the last good reading. Runs with the nightly rollup.
 *
 * @param float|string $started microtime( true ) when the job began; anything else (the hook's empty argument) is now.
 * @return bool
 */
function sn_bot_signals_refresh( $started = null ) {
	$started = is_float( $started ) ? $started : microtime( true );
	if ( ! function_exists( 'sn_analytics_query' ) ) {
		return false;
	}
	// Analytics 2.0: across the clean day each generation is read for its side.
	// A visitor-day lives on one side, so the rows join; the split day's
	// signal count comes from both and is merged into one day.
	$from = sn_analytics_trailing_from( SNT_BOT_SIGNAL_READOUT_DAYS );
	$now  = gmdate( 'Y-m-d H:i:s', sn_analytics_clock() );
	$sets = sn_analytics_stitched_rows( static fn( $s, $r ) => sn_bot_signals_sql( SNT_BOT_SIGNAL_READOUT_DAYS, $s, $r ), $from, $now );
	$dset = null === $sets ? null : sn_analytics_stitched_rows( static fn( $s, $r ) => sn_bot_signals_days_sql( SNT_BOT_SIGNAL_READOUT_DAYS, $s, $r ), $from, $now );
	if ( null === $sets || null === $dset ) {
		return false;
	}
	$rows = array_merge( ...$sets );
	$days = sn_bot_signals_days_merge( $dset );
	$readout = sn_bot_signals_readout( $rows, $days );
	// Truncated means a half reached its LIMIT, not that two halves add up past it.
	$readout['truncated'] = array() !== array_filter( $sets, static fn( $set ) => count( $set ) >= SNT_BOT_SIGNAL_LIMIT );
	update_option( SNT_BOT_SIGNAL_OPTION, $readout + array( 'measured_at' => time() ), false );
	// The per-day store keeps its own 14-day read and merge.
	sn_bot_signals_by_day_refresh( sn_analytics_trailing_from( SNT_BOT_SIGNAL_DAYS ), $now );
	// Then the older days of the AE window, once, so the strict reading covers
	// them, in what is left of the tick (review on #2419: the reads above can
	// take their own timeouts first).
	sn_bot_signals_by_day_backfill( SNT_BOT_SIGNAL_TICK_BUDGET - ( microtime( true ) - $started ) );
	return true;
}

/**
 * The same score per UTC day, so get-analytics-summary can say how many of a
 * range's human visitor-days scored likely automated (2026.10.1).
 * Best-effort and separate from the readout: a failed, capped or empty read
 * keeps the stored days, and the capped and empty cases are logged.
 *
 * @param string $from Stitch day (the read's first day less one day of slack).
 * @param string $now  The read's last instant, UTC.
 * @return void
 */
function sn_bot_signals_by_day_refresh( $from, $now ) {
	$bset = sn_analytics_stitched_rows( static fn( $s, $r ) => sn_bot_signals_by_day_sql( SNT_BOT_SIGNAL_DAYS, $s, $r, '', true ), $from, $now );
	if ( null === $bset ) {
		return;
	}
	if ( array() !== array_filter( $bset, static fn( $set ) => count( $set ) >= SNT_BOT_SIGNAL_LIMIT ) ) {
		error_log( '[sn-analytics] bot signals by day: the read reached its row limit; the stored days are kept' );
		return;
	}
	$fresh = sn_bot_signals_by_day( array_merge( ...$bset ) );
	if ( array() === $fresh ) {
		error_log( '[sn-analytics] bot signals by day: the read returned no day; the stored days are kept' );
		return;
	}
	// The merge replaces from the SQL's own first day (now less SNT_BOT_SIGNAL_DAYS),
	// not the stitch day: replacing from the stitch day deleted a day nightly
	// that no read covers again, so the store never passed 15 days.
	$first  = gmdate( 'Y-m-d', sn_analytics_clock() - SNT_BOT_SIGNAL_DAYS * 86400 );
	$stored = get_option( SNT_BOT_SIGNAL_BY_DAY_OPTION, array() );
	update_option( SNT_BOT_SIGNAL_BY_DAY_OPTION, sn_bot_signals_by_day_merge( is_array( $stored ) ? $stored : array(), $fresh, $first ), false );
}
/**
 * Write the per-day reading (the strict removals with it) for the days of the
 * AE window the nightly 14-day read does not cover, so the first night after
 * install measures every day Analytics Engine still holds (2026-11-11). Walks
 * back in chunks of SNT_BOT_SIGNAL_BY_DAY_CHUNK days from a cursor, inside a
 * time budget; a chunk that fails or reaches the row cap stops the walk where
 * it is and the next night resumes there, as the nightly read keeps its stored
 * days on the same faults. Only the days a chunk returns are replaced: a day
 * no read covers keeps its shape, so a day stored before strict rule v1 stays
 * unmeasured. Done once the cursor reaches the window's first day.
 *
 * A chunk starts only with SNT_BOT_SIGNAL_BY_DAY_MIN_LEFT seconds of the
 * budget in hand, so the walk never runs past it by a chunk's own reads.
 *
 * @param float $budget Seconds left of the nightly tick.
 * @return void
 */
function sn_bot_signals_by_day_backfill( $budget = SNT_BOT_SIGNAL_TICK_BUDGET ) {
	$clock  = sn_analytics_clock();
	$floor  = gmdate( 'Y-m-d', $clock - SNT_BOT_SIGNAL_READOUT_DAYS * 86400 ); // the readout's own window
	$cursor = (string) get_option( SNT_BOT_SIGNAL_BY_DAY_BACKFILL_OPTION, '' );
	$cursor = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $cursor ) ? $cursor : gmdate( 'Y-m-d', $clock - SNT_BOT_SIGNAL_DAYS * 86400 );
	$start  = microtime( true );
	while ( $cursor > $floor && (float) $budget - ( microtime( true ) - $start ) >= SNT_BOT_SIGNAL_BY_DAY_MIN_LEFT ) {
		$from = max( $floor, gmdate( 'Y-m-d', (int) strtotime( $cursor . ' 00:00:00 UTC' ) - SNT_BOT_SIGNAL_BY_DAY_CHUNK * 86400 ) );
		$span = $from . '|' . $cursor;
		$sets = sn_analytics_stitched_rows( static fn( $s, $r ) => sn_bot_signals_by_day_sql( SNT_BOT_SIGNAL_READOUT_DAYS, $s, $r, $span, true ), $from, $cursor . ' 00:00:00' );
		if ( null === $sets ) {
			return;
		}
		if ( array() !== array_filter( $sets, static fn( $set ) => count( $set ) >= SNT_BOT_SIGNAL_LIMIT ) ) {
			error_log( '[sn-analytics] bot signals backfill: the chunk ' . $span . ' reached its row limit; it is retried next night' );
			return;
		}
		$fresh  = array_filter( sn_bot_signals_by_day( array_merge( ...$sets ) ), static fn( $day ) => $day >= $from && $day < $cursor, ARRAY_FILTER_USE_KEY );
		$stored = get_option( SNT_BOT_SIGNAL_BY_DAY_OPTION, array() );
		$out    = array_merge( is_array( $stored ) ? $stored : array(), $fresh );
		ksort( $out );
		update_option( SNT_BOT_SIGNAL_BY_DAY_OPTION, array_slice( $out, -SNT_BOT_SIGNAL_BY_DAY_KEEP, null, true ), false );
		$cursor = $from;
		update_option( SNT_BOT_SIGNAL_BY_DAY_BACKFILL_OPTION, $cursor, false );
	}
}
if ( defined( 'SN_ANALYTICS_ROLLUP_DAILY_HOOK' ) ) {
	add_action( SN_ANALYTICS_ROLLUP_DAILY_HOOK, 'sn_bot_signals_refresh', 20 );
}

/**
 * The stored readout, or null when nothing has been measured.
 *
 * @return array|null
 */
function sn_bot_signals_stored() {
	$v = function_exists( 'get_option' ) ? get_option( SNT_BOT_SIGNAL_OPTION, null ) : null;
	return is_array( $v ) && isset( $v['cohorts'] ) ? $v : null;
}

/**
 * Execute callback. Never queries AE: the nightly rollup stores the reading.
 *
 * @return array
 */
function snt_ability_bot_signals() {
	$r = function_exists( 'sn_bot_signals_stored' ) ? sn_bot_signals_stored() : null;
	return is_array( $r ) ? array( 'measured' => true ) + $r : array( 'measured' => false );
}

/**
 * The payload's keys and types, shared by the admin registration and its
 * remote twin so the pair is byte-identical by construction. It hashes into
 * SN_REMOTE_CONTRACT_VERSION: change it and the contract moves.
 *
 * @return array
 */
function snt_bot_signals_output_schema() {
	$int = array( 'type' => 'integer' );
	return array(
		'type'       => 'object',
		'properties' => array(
			'measured'     => array( 'type' => 'boolean' ),
			'window_days'  => $int,
			'visitor_days' => $int,
			'truncated'    => array( 'type' => 'boolean' ),
			'days_present' => $int,
			'human'        => array( 'type' => 'object', 'properties' => array( 'visitor_days' => $int, 'likely_automated' => $int ) ),
			'cohorts'      => array( 'type' => 'object' ),
			'weights'      => array( 'type' => 'object' ),
			'threshold'    => $int,
			'subtracted'   => array( 'type' => 'boolean' ),
			'measured_at'  => $int,
		),
	);
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/bot-signals', array(
		'label'               => 'Beacon Bot Signals',
		'description'         => 'Observe-only readout of the beacon bot signals over the last 90 days (since the signals began on 2026-09-29, up to the Analytics Engine retention), per visitor-day that carried them: human.visitor_days (presumed human, not flagged) and human.likely_automated (score = sum of weights of fired bits >= threshold; NOT subtracted from any count), and per cohort (relay, intent, stored_bot, over_cap, hosting) n, fired and rate (percent of that cohort\'s visitor-days) for each signal: webdriver, no_input, ua_mismatch, headless, tz_mismatch. days_present counts UTC days carrying any signal row; truncated means the visitor-day list hit its row limit. measured:false means nothing has been stored yet. Read-only; stored nightly. Read it through sn-status{bot_signals}.',
		'category'            => 'analytics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_bot_signals',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => snt_bot_signals_output_schema(),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => false, 'type' => 'tool' ), // absorbed: read via sn-status{bot_signals}.
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
		),
	) );
} );
