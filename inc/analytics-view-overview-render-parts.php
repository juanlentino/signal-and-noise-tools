<?php
/**
 * Signal & Noise Tools: Analytics Overview, the Overview view body, snt_analytics_render_view_overview(), one function that cannot split without editing it.
 *
 * Split from inc/analytics-view-overview.php (house line cap, 2026-10-14); a pure
 * move, no code changed. The file header there describes the module. Loaded
 * by require_once at the end of that file, in the order the code always ran.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render the Overview view body — dispatched from snt_analytics_render_dashboard()
 * under the SHARED header chrome. Layout (owner-approved): session quality
 * full-width → compact "Right now" → balanced bento (sources + campaigns left,
 * geography + devices right) → entry/exit pages paired.
 *
 * Every read below is a durable local table or a cron-warmed transient/option
 * — see the file header's load-cost contract. function_exists guards are
 * defence in depth for partial harnesses; production loads every module.
 *
 * v9.68.0 part 4: $range + $compare arrive from the dispatcher so the body can
 * (a) build doorway links that carry the window exactly as the tab strip does,
 * and (b) render change-vs-prior when the header's compare control is on. Both
 * default to the legacy landing ('7' / 'off') so every existing caller renders
 * byte-identically (test-pinned).
 *
 * @since 9.68.0
 * @param string     $from    Window start (Y-m-d).
 * @param string     $to      Window end (Y-m-d).
 * @param string     $class   Traffic class.
 * @param int|string $range   Active range token (doorway param carry).
 * @param string     $compare Compare mode: 'prev' | 'yoy' | 'off' (default).
 */
function snt_analytics_render_view_overview( $from, $to, $class, $range = '7', $compare = 'off' ) {
	// ── PART B frame: mode + prior window derive EXACTLY as the shared
	// Overview card's one comparison frame does (inc/analytics-header-region.php
	// v9.38.0 D2): the same sn_compare vocabulary, the same range=all gate, and
	// the SAME snt_analytics_compare_window() date math — never reimplemented.
	// The prior-window READS stay durable-table-only (the load-cost rule) and
	// ride the same guarded-read bracket as the current reads.
	$compare    = (string) $compare;
	$compare_on = ( 'off' !== $compare && 'all' !== (string) $range
		&& function_exists( 'snt_analytics_compare_window' )
		&& function_exists( 'sn_analytics_delta' ) );
	$cwin        = $compare_on ? snt_analytics_compare_window( $from, $to, $compare ) : array( '', '' );
	$basis_label = ( 'yoy' === $compare )
		? __( 'same period last year', 'signal-and-noise-tools' )
		: __( 'previous period', 'signal-and-noise-tools' );

	// ── PART C frame (v9.69.0): the attention window is ALWAYS the adjacent
	// prev window, whatever the compare control says — signals run on EVERY
	// render, compare Off included (the feature's point; the compare control
	// governs only the visible chips). range=all has no adjacent window (the
	// shared card's exact gate), so attention is off there — and so is "Right
	// now" always: an instantaneous reading has no prior period.
	$attn_on = ( 'all' !== (string) $range && function_exists( 'snt_analytics_compare_window' ) );
	$awin    = $attn_on ? snt_analytics_compare_window( $from, $to, 'prev' ) : array( '', '' );

	// ── Session quality reads: the header window (KPIs) + the 8-week trend
	// window anchored at $to + (attention) the prev window; in prev compare
	// mode the chips REUSE the attention read — one query serves both — while
	// yoy adds its own chip-basis read. The attention prior read runs whenever
	// the CURRENT read SUCCEEDED — [] included (review r1 F1: an empty window
	// is a real 0 and must be judged for total collapse); only a FAILED
	// current read (unknown — no real 0 to claim) skips it. Compare chips
	// still need visible rows ($sess_ok).
	$has_rollup = function_exists( 'sn_session_rollup_read' );
	$range_rows = $has_rollup ? sn_session_rollup_read( $from, $to, $class ) : false;
	$t8_from    = gmdate( 'Y-m-d', strtotime( $to . ' 00:00:00 UTC' ) - ( SN_OVERVIEW_TREND_WEEKS * 7 - 1 ) * DAY_IN_SECONDS );
	$trend_rows = $has_rollup ? sn_session_rollup_read( $t8_from, $to, $class ) : false;
	$sess_ok    = ( $has_rollup && is_array( $range_rows ) && array() !== $range_rows );
	$sig_sess   = ( $attn_on && $has_rollup && is_array( $range_rows ) ) ? sn_session_rollup_read( $awin[0], $awin[1], $class ) : false; // false = never attempted; null = the read FAILED.
	$prior_rows = false;
	if ( $compare_on && $sess_ok ) {
		$prior_rows = ( 'prev' === $compare && false !== $sig_sess )
			? $sig_sess
			: sn_session_rollup_read( $cwin[0], $cwin[1], $class );
	}
	$sq_signal = array( 'state' => 'none', 'fact' => '' );
	$sq_synth  = false;
	if ( false !== $sig_sess ) {
		$cur_kpis = snt_analytics_overview_session_kpis( $range_rows );
		// Track the synthesis (converged review, LOW): null KPIs can arrive from
		// rows-[] OR from zero-visit rows (the rollup writes a per-day row for
		// every class even at 0 sessions) — rows-non-empty ($sess_ok) alone
		// cannot tell the second shape from a healthy window, but the renderer
		// folds on BOTH (its own null-KPIs gate), so a collapse flag from either
		// must stay strip-only: no anchor to a folded panel.
		$sq_synth = ( null === $cur_kpis );
		if ( null === $cur_kpis ) {
			// An EMPTY current rollup window (the read succeeded — $sig_sess only
			// exists when $range_rows is an array) is an ANSWER: zero sessions,
			// not a missing surface. Synthesize the zero shape so the volume
			// signal can flag a TOTAL collapse (40 → 0 must out-flag 40 → 11,
			// review r1 F1). Every ratio stays un-judged: min(0, prior) can
			// never reach the session floor.
			$cur_kpis = array( 'sessions' => 0, 'bounce_pct' => 0.0, 'ppv' => 0.0, 'median_dur' => 0 );
		}
		$sq_signal = snt_analytics_attn_session_signal(
			$cur_kpis,
			is_array( $sig_sess ) ? snt_analytics_overview_session_kpis( $sig_sess ) : null,
			null === $sig_sess
		);
	}

	// ── The six tables, in canonical panel order. Each reads its current window
	// (top-N), then the attention prev window (depth SN_OVERVIEW_PRIOR_LIMIT, the
	// same guarded bracket), then the compare-chip basis (reused in prev mode; its
	// own read in yoy). Since v9.68.1 the accessors self-report a failed read as
	// null ([] = empty window) and snt_analytics_overview_read_guarded() resolves
	// that verdict. The attention prior read runs whenever the CURRENT read
	// succeeded, [] included (review r1 F1: an empty window is a real 0, judged
	// for total collapse); only a FAILED current read (unknown) skips it.
	// Entry + exit are read before render (v9.69.0: their signals join the same
	// roll-up) from the durable pageroles rollup, human-only (it carries no class
	// column; the header meta says so).
	// PART A doorways: sources/entry/exit all open the Content tab (one href,
	// built once); the other minis each open their own tab.
	// what: the rollup's name in a failed-read note. empty: the note for no rows
	// (the entry/exit table has its own). key: the field that names a row.
	$doorway_content = snt_analytics_overview_tab_doorway( 'content', __( 'Content', 'signal-and-noise-tools' ), $range, $class, $from, $to );
	$tables          = array(
		'sources'   => array(
			'title' => __( 'Top sources', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_sources' ) ? sn_analytics_top_sources( $win[0], $win[1], $class, $n ) : array(),
			'meta'  => $doorway_content,
			'what'  => __( 'The durable referrer rollup', 'signal-and-noise-tools' ),
			'empty' => __( 'No referrer rows in the durable rollup for this range yet.', 'signal-and-noise-tools' ),
		),
		'campaigns' => array(
			'title' => __( 'Campaigns (UTM)', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_utm_campaigns' ) ? sn_analytics_top_utm_campaigns( $win[0], $win[1], $class, $n ) : array(),
			'meta'  => snt_analytics_overview_tab_doorway( 'campaigns', __( 'Campaigns', 'signal-and-noise-tools' ), $range, $class, $from, $to ),
			'what'  => __( 'The durable UTM rollup', 'signal-and-noise-tools' ),
			'empty' => __( 'No UTM-tagged traffic in the durable rollup for this range yet.', 'signal-and-noise-tools' ),
		),
		'geography' => array(
			'title' => __( 'Geography', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_dimension' ) ? sn_analytics_top_dimension( 'country', $win[0], $win[1], $class, $n ) : array(),
			'meta'  => snt_analytics_overview_tab_doorway( 'geography', __( 'Geography', 'signal-and-noise-tools' ), $range, $class, $from, $to ),
			'what'  => __( 'The durable country rollup', 'signal-and-noise-tools' ),
			'empty' => __( 'No country rows in the durable rollup for this range yet.', 'signal-and-noise-tools' ),
		),
		'devices'   => array(
			'title' => __( 'Devices', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_dimension' ) ? sn_analytics_top_dimension( 'device', $win[0], $win[1], $class, $n ) : array(),
			'meta'  => snt_analytics_overview_tab_doorway( 'technology', __( 'Technology', 'signal-and-noise-tools' ), $range, $class, $from, $to ),
			'what'  => __( 'The durable device rollup', 'signal-and-noise-tools' ),
			'empty' => __( 'No device rows in the durable rollup for this range yet.', 'signal-and-noise-tools' ),
		),
		'entry'     => array(
			'title' => __( 'Entry pages', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_entry_pages' ) ? sn_analytics_top_entry_pages( $win[0], $win[1], $n ) : array(),
			'meta'  => __( 'human traffic · durable rollup', 'signal-and-noise-tools' ) . ' · ' . $doorway_content,
			'what'  => __( 'The durable entry-pages rollup', 'signal-and-noise-tools' ),
			'key'   => 'path',
			'top'   => 10,
		),
		'exit'      => array(
			'title' => __( 'Exit pages', 'signal-and-noise-tools' ),
			'read'  => static fn( $win, $n ) => function_exists( 'sn_analytics_top_exit_pages' ) ? sn_analytics_top_exit_pages( $win[0], $win[1], $n ) : array(),
			'meta'  => __( 'human traffic · nightly session bridge', 'signal-and-noise-tools' ) . ' · ' . $doorway_content,
			'what'  => __( 'The durable exit-pages rollup', 'signal-and-noise-tools' ),
			'key'   => 'path',
			'top'   => 10,
		),
	);
	foreach ( $tables as $slug => $t ) {
		$t   += array( 'key' => 'value', 'top' => 5 );
		$read = static fn( $win, $n ) => snt_analytics_overview_read_guarded( static fn() => $t['read']( $win, $n ) );
		$t   += $read( array( $from, $to ), $t['top'] ); // Adds rows and failed.

		$t['sig'] = ( $attn_on && ! $t['failed'] ) ? $read( $awin, SN_OVERVIEW_PRIOR_LIMIT ) : null;
		$prior    = null;
		if ( $compare_on && array() !== $t['rows'] ) {
			$prior = ( 'prev' === $compare && null !== $t['sig'] ) ? $t['sig'] : $read( $cwin, SN_OVERVIEW_PRIOR_LIMIT );
		}
		$cmp             = snt_analytics_overview_row_deltas( $t['rows'], $prior, $t['key'] );
		$t['opts']       = array( 'deltas' => $cmp['deltas'], 'prior_note' => snt_analytics_overview_prior_note_copy( $cmp['state'] ) );
		$tables[ $slug ] = $t;
	}

	// ── The attention roll-up, canonical panel order. 'unknown' (a FAILED
	// prior read) contributes nothing: no chip, no strip mention — and no
	// false "all calm" either; unknown renders as silence (see file header).
	// Review r1 F1: a flag from a FOLDED (empty-current) panel is STRIP-ONLY —
	// no panel surface exists to anchor, promote, or chip — marked by an empty
	// anchor. The prior depth cap rides into every table signal so absence
	// from a truncated read is bounded, never read as a real 0 (review r1 F4).
	$flags = array();
	if ( 'notable' === $sq_signal['state'] ) {
		$flags['quality'] = array( 'label' => __( 'Session quality', 'signal-and-noise-tools' ), 'anchor' => ( $sess_ok && ! $sq_synth ) ? 'sn-ov-quality' : '', 'fact' => $sq_signal['fact'] );
	}
	foreach ( $tables as $slug => $t ) {
		$signal = snt_analytics_attn_resolve_table( $t['rows'], $t['sig'], $t['key'], $t['top'], SN_OVERVIEW_PRIOR_LIMIT );
		if ( 'notable' === $signal['state'] ) {
			$flags[ $slug ] = array( 'label' => $t['title'], 'anchor' => array() !== $t['rows'] ? 'sn-ov-' . $slug : '', 'fact' => $signal['fact'] );
		}
	}
	$quality_anchored = isset( $flags['quality'] ) && '' !== $flags['quality']['anchor'];
	$entry_anchored   = isset( $flags['entry'] ) && '' !== $flags['entry']['anchor'];
	$exit_anchored    = isset( $flags['exit'] ) && '' !== $flags['exit']['anchor'];

	// ── The strip: one triage line at the very top of the body, in-page
	// anchor links to the flagged panels (anchor-less flags — folded panels,
	// total collapse — render as plain flags). No flags → no strip at all.
	if ( array() !== $flags ) {
		snt_analytics_attn_render_strip( array_values( $flags ) );
	}

	// ── Session quality: ALWAYS first, flagged or not — flagging only gains
	// it the chip + anchor, never a new position (and a folded panel gains
	// neither: its collapse flag lives in the strip alone).
	if ( $quality_anchored ) {
		echo '<div class="sn-an-attn-anchor" id="sn-ov-quality">';
	}
	snt_analytics_render_overview_session_quality( $range_rows, $trend_rows, $t8_from, $to, $prior_rows, array(
		'basis_label' => $basis_label,
		'doorway'     => snt_analytics_overview_tab_doorway( 'visits', __( 'Sessions', 'signal-and-noise-tools' ), $range, $class, $from, $to ),
		'attn_chip'   => $quality_anchored,
	) );
	if ( $quality_anchored ) {
		echo '</div>';
	}

	// ── Mini renderer, placed by the promotion geometry: promotion changes a
	// panel's position, never its content.
	$attn_meta   = static function ( $chip, $meta ) {
		return ( $chip ? snt_analytics_attn_chip() . ' · ' : '' ) . $meta;
	};
	$mini_render = static function ( $slug, $chip ) use ( $tables, $attn_meta ) {
		$t = $tables[ $slug ];
		snt_analytics_render_dim_table(
			$t['title'],
			$t['rows'],
			$t['failed'] ? snt_an_read_failed_copy( $t['what'] ) : $t['empty'],
			array(),
			'',
			$t['top'],
			array( 'header_meta' => $attn_meta( $chip, $t['meta'] ) ) + $t['opts']
		);
	};

	// ── Entry + exit as ONE placeable unit (they promote as a PAIR if either
	// flags — the owner-approved geometry). Same null-verdict resolution as
	// the bento: a failed read (accessor null) folds as "could not be read".
	$pair_render = static function () use ( $tables, $entry_anchored, $exit_anchored, $attn_meta ) {
		echo '<div class="sn-an-grid sn-an-overview-pair">';
		foreach ( array( 'entry' => $entry_anchored, 'exit' => $exit_anchored ) as $slug => $anchored ) {
			$t = $tables[ $slug ];
			if ( $t['failed'] ) {
				snt_an_note_empty( $t['title'], snt_an_read_failed_copy( $t['what'] ) );
				continue;
			}
			if ( $anchored ) {
				echo '<div class="sn-an-attn-anchor" id="sn-ov-' . esc_attr( $slug ) . '">';
			}
			snt_analytics_render_pageroles_table( $t['rows'], $slug, $attn_meta( $anchored, $t['meta'] ), $t['opts'] );
			if ( $anchored ) {
				echo '</div>';
			}
		}
		echo '</div>';
	};

	// ── Promotion (the approved AFTER geometry, generalized): flagged minis
	// leave the bento for FULL WIDTH directly beneath Session quality, in
	// canonical relative order; the entry/exit pair promotes as a unit.
	// Strip-only flags (empty anchor — folded panels) never promote: there is
	// no panel markup to move (review r1 F1).
	$mini_order = array( 'sources', 'campaigns', 'geography', 'devices' );
	foreach ( $mini_order as $slug ) {
		if ( isset( $flags[ $slug ] ) && '' !== $flags[ $slug ]['anchor'] ) {
			echo '<div class="sn-an-attn-anchor" id="sn-ov-' . esc_attr( $slug ) . '">';
			$mini_render( $slug, true );
			echo '</div>';
		}
	}
	$pair_promoted = ( $entry_anchored || $exit_anchored );
	if ( $pair_promoted ) {
		$pair_render();
	}

	// ── Right now: the cron-warmed transient pair (realtime is class-aware;
	// views-today is human-only by construction and its card says so). Never
	// promotes: instantaneous — it cannot be notable vs a prior period.
	snt_analytics_render_overview_rightnow(
		function_exists( 'sn_analytics_realtime_readers' ) ? sn_analytics_realtime_readers( $class ) : null,
		// Worker 2.2.0: an exact, fresh count first, else the weighted figure.
		function_exists( 'sn_analytics_exact_today' ) && null !== sn_analytics_exact_today() ? sn_analytics_exact_today()['views']
			: ( function_exists( 'sn_analytics_views_today' ) ? sn_analytics_views_today() : null ),
		$class
	);

	// ── The bento: the UNPROMOTED minis, re-packed into the standard two
	// columns (first half left, rest right). With all four unpromoted this is
	// byte-identical to the v9.68.1 layout — sources + campaigns left,
	// geography + devices right (the quiet-week shield). A strip-only flag
	// (folded panel) keeps its slot: it emits nothing here anyway, and
	// excluding it would silently shift the quiet panels' packing.
	$bento = array_values( array_filter( $mini_order, static function ( $slug ) use ( $flags ) {
		return ! isset( $flags[ $slug ] ) || '' === $flags[ $slug ]['anchor'];
	} ) );
	if ( array() !== $bento ) {
		$left  = array_slice( $bento, 0, (int) ceil( count( $bento ) / 2 ) );
		$right = array_slice( $bento, count( $left ) );
		echo '<div class="sn-an-overview-bento">';
		echo '<div class="sn-an-bento-col">';
		foreach ( $left as $slug ) {
			$mini_render( $slug, false );
		}
		echo '</div>';
		if ( array() !== $right ) {
			echo '<div class="sn-an-bento-col">';
			foreach ( $right as $slug ) {
				$mini_render( $slug, false );
			}
			echo '</div>';
		}
		echo '</div>';
	}

	// ── Entry + exit in their standard spot when neither flags.
	if ( ! $pair_promoted ) {
		$pair_render();
	}

	snt_an_flush_empty_fold();
}

