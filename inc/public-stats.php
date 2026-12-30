<?php
/**
 * Signal & Noise Tools — [sn_public_stats], the public stats page.
 *
 * The roadmap's Analytics planned row made real: "the site's aggregate
 * numbers published for readers, reusing the existing rollups read-only —
 * no new collection." This module READS sn_analytics_class_totals() and
 * sn_analytics_daily_range() (inc/analytics-rollup.php) over the last 30
 * COMPLETE UTC days (ending yesterday — today is a partial day and would
 * undercount; the read layer's UTC-"today" lesson applied) and renders:
 *
 *   - three stat tiles: human views, site-wide sessions, automated views
 *     filtered (suspect + bot classes, shown so the human numbers are
 *     believable rather than merely flattering);
 *   - the most-read pages (top human paths aggregated across the window,
 *     admin/login paths dropped by the same predicate ingestion uses);
 *   - a method note: first-party, cookieless, aggregates only.
 *
 * Zero and null are different answers (the family invariant): an empty
 * rollup window renders "not measured yet", NEVER a wall of zeros. The
 * assembled payload is transient-cached for an hour; the sentinel for
 * "assembled, found nothing" is a marker array so a cache hit on
 * no-data is distinguishable from a cache miss.
 *
 * Brutalist register on the theme's color tokens, so dark mode follows the
 * theme; sections 3 and 4 live in inc/public-stats-sections.php;
 * stylesheet enqueued at shortcode render only.
 *
 * @package SignalNoiseTools
 * @since 10.65.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/asset-ver.php'; // snt_asset_ver(): the file timestamp for `ver`.

// _v2: the payload gained the 'daily' series (charts that speak). The key
// carries the shape version so an hour-old pre-series payload can never be
// served into a render that expects the series (the narration _v2 pattern).
const SN_PUBLIC_STATS_CACHE_KEY = 'sn_public_stats_v7'; // v7: one payload in English, a country as its code; words are made at print.
const SN_PUBLIC_STATS_CACHE_TTL = HOUR_IN_SECONDS;
const SN_PUBLIC_STATS_DAYS      = 30;
const SN_PUBLIC_STATS_TOP_N     = 8;

require_once __DIR__ . '/public-stats-words.php'; // labels, country names and percents, in the page's language.
require_once __DIR__ . '/public-stats-sections.php';
require_once __DIR__ . '/public-stats-machines.php'; // Humans and machines: readers, AI training claimed against proof.
require_once __DIR__ . '/public-stats-live.php'; // the live strip, filled client-side
require_once __DIR__ . '/public-stats-paths.php'; // the pages Most read may name.
require_once __DIR__ . '/public-stats-days.php'; // the days that were not read: out of the totals, a gap in the series.

/**
 * The window: the last 30 COMPLETE UTC days, ending yesterday.
 *
 * @return array{0:string,1:string} [from, to], YYYY-MM-DD inclusive.
 */
function sn_public_stats_window() {
	$now  = time();
	$to   = gmdate( 'Y-m-d', $now - DAY_IN_SECONDS );
	$from = gmdate( 'Y-m-d', $now - ( SN_PUBLIC_STATS_DAYS * DAY_IN_SECONDS ) );
	return array( $from, $to );
}

/**
 * Assemble the public payload from rollup reads — PURE, so the honesty
 * rules are testable without a database. Returns null when the window
 * holds no measurements at all: never-measured is not zero.
 *
 * @param array<string,array{views:int,visits:int}> $class_totals sn_analytics_class_totals() shape.
 * @param array<int,array<string,mixed>>            $human_rows   sn_analytics_daily_range() shape (class 'human').
 * @param array{0:string,1:string}|null             $window       [from, to] YYYY-MM-DD; null derives the live window.
 * @param int|null                                  $pv_visits    Site-wide sessions over the window (sn_public_stats_sessions_total());
 *                                                                null when not measured, and the tile is left out.
 * @param array<string,string>                      $own          Address => the page's own path (sn_public_stats_own_paths()): only these are named.
 *                                                                Any other path is whatever a visitor asked for, and a coded link can hold a name.
 * @param string[]                                  $not_read     Days of the window that were not read in full (sn_analytics_days_not_read()):
 *                                                                null in the series, and their rows are left out. $class_totals come without them.
 * @return array{views:int,visits:int,automated_views:int,top:array<string,int>,days:int,views_days:int,daily:array<string,int|null>}|null
 */
function sn_public_stats_assemble( $class_totals, $human_rows, $window = null, $pv_visits = null, array $own = array(), array $not_read = array() ) {
	$class_totals = is_array( $class_totals ) ? $class_totals : array();
	$human_rows   = is_array( $human_rows ) ? $human_rows : array();
	if ( array() === $class_totals && array() === $human_rows ) {
		return null;
	}

	$human     = isset( $class_totals['human'] ) ? $class_totals['human'] : array( 'views' => 0, 'visits' => 0 );
	$automated = 0;
	foreach ( array( 'suspect', 'bot' ) as $class ) {
		$automated += isset( $class_totals[ $class ]['views'] ) ? (int) $class_totals[ $class ]['views'] : 0;
	}

	// Charts that speak: the daily series is zero-filled across EVERY day of
	// the window first, then rows land on their day. Inside a MEASURED window
	// a day with no rows is a real zero — the exact inverse of the module's
	// never-measured-is-not-zero rule one level up, and both are honest for
	// the same reason: the record says which question was actually asked.
	// A day the rollup could not read is null: a gap, never a zero.
	if ( ! is_array( $window ) || 2 !== count( $window ) ) {
		$window = sn_public_stats_window();
	}
	$daily  = array();
	$cursor = strtotime( (string) $window[0] . ' UTC' );
	$end    = strtotime( (string) $window[1] . ' UTC' );
	while ( false !== $cursor && false !== $end && $cursor <= $end ) {
		$day           = gmdate( 'Y-m-d', $cursor );
		$daily[ $day ] = in_array( $day, $not_read, true ) ? null : 0;
		$cursor       += DAY_IN_SECONDS;
	}
	$views_days = count( sn_public_stats_read_days( $daily ) );
	if ( 0 === $views_days && array() !== $daily ) {
		return null;
	}

	$by_path = array();
	foreach ( $human_rows as $row ) {
		$path = isset( $row['path'] ) ? (string) $row['path'] : '';
		if ( '' === $path || sn_analytics_is_excluded_path( $path ) ) {
			continue;
		}
		// The series and the top list share one population: the same rows,
		// after the same exclusion. A day outside the window cannot enter —
		// the zero-filled keys ARE the window, so a stray row has no slot.
		$day = isset( $row['day'] ) ? (string) $row['day'] : '';
		if ( in_array( $day, $not_read, true ) ) {
			continue;
		}
		if ( array_key_exists( $day, $daily ) ) {
			$daily[ $day ] += (int) ( $row['views'] ?? 0 );
		}
		// Every view counts in the series; only the site's own pages are named.
		// Paths are stored as requested, so one page arrives as several rows
		// ("/notes" and "/notes/", another letter case, the address before a
		// rename): they rank as one, under the page's own path.
		$at = $own[ strtolower( sn_analytics_canonical_path( $path ) ) ] ?? null;
		if ( null === $at ) {
			continue;
		}
		$at             = '/' === $at ? '/' : $at . '/';
		$by_path[ $at ] = ( $by_path[ $at ] ?? 0 ) + (int) ( $row['views'] ?? 0 );
	}
	arsort( $by_path );

	return array(
		'views'           => (int) ( $human['views'] ?? 0 ),
		// Site-wide sessions from the session rollup: a reader who opens several
		// pages in one sitting counts once. The rollup's plain `visits` counted
		// feed- and beacon-only reader-days, and pageview_visits is summed per
		// path, so a reader opening two pages counted twice.
		'visits'          => null === $pv_visits ? null : (int) $pv_visits,
		'automated_views' => $automated,
		'top'             => array_slice( $by_path, 0, SN_PUBLIC_STATS_TOP_N, true ),
		'days'            => SN_PUBLIC_STATS_DAYS,
		'views_days'      => $views_days,
		'daily'           => $daily,
	);
}

/**
 * A day label for public prose and the twin table: "Aug 3". date_i18n when
 * WordPress provides it; the fixture-safe gmdate form otherwise.
 *
 * @param string $day YYYY-MM-DD.
 * @return string
 */
function sn_public_stats_day_label( $day ) {
	$ts = strtotime( (string) $day . ' UTC' );
	if ( false === $ts ) {
		return (string) $day;
	}
	return function_exists( 'date_i18n' ) ? date_i18n( 'M j', $ts ) : gmdate( 'M j', $ts );
}

/**
 * The one-paragraph rhythm summary — PURE and deterministic, computed from
 * the series alone. This is the half of "charts that speak" a screen reader
 * hears first; the twin table is the other half. No model is ever consulted:
 * a public reader surface states facts the code can defend, in a sentence
 * that renders identically for every reader on every run.
 *
 * Ties resolve to the EARLIEST day (both busiest and quietest) so two runs
 * over unchanged data agree to the byte. An all-zero series returns '' — the
 * tiles already state the totals, and a rhythm section narrating silence
 * would be filler wearing accessibility clothes.
 *
 * The busiest day is shared with the red bar and the red calendar cell, so
 * all three name the same day.
 *
 * @param array<string,int> $daily Date => views, in window order.
 * @return string|null The busiest day, or null when every day is zero.
 */
function sn_public_stats_busiest_day( $daily ) {
	$best = null;
	$top  = 0;
	foreach ( (array) $daily as $day => $views ) {
		if ( (int) $views > $top ) {
			$best = (string) $day;
			$top  = (int) $views;
		}
	}
	return $best;
}

/**
 * The rhythm sentence, over the days that were read. See the block above for
 * the tie rule. The halves are compared only when every day was read: with a
 * day missing they no longer hold the same number of days.
 *
 * @param array<string,int|null> $daily Date => views, in window order; null when not read.
 * @return string Plain text; the render escapes at its sink.
 */
function sn_public_stats_rhythm_sentence( $daily ) {
	$all   = is_array( $daily ) ? count( $daily ) : 0;
	$daily = is_array( $daily ) ? array_map( 'intval', sn_public_stats_read_days( $daily ) ) : array();
	$total = array_sum( $daily );
	if ( array() === $daily || $total <= 0 ) {
		return '';
	}

	$busiest_day  = sn_public_stats_busiest_day( $daily );
	$busiest_v    = (int) $daily[ $busiest_day ];
	$quietest_day = null;
	$quietest_v   = PHP_INT_MAX;
	foreach ( $daily as $day => $views ) {
		if ( $views < $quietest_v ) {
			$quietest_day = $day;
			$quietest_v   = $views;
		}
	}

	$line = sprintf(
		/* translators: 1: total views. 2: number of days. 3: busiest day (e.g. "Aug 3"). 4: its views. 5: quietest day. 6: its views. */
		__( 'Across these %2$d days, readers viewed pages %1$s times. The busiest day was %3$s with %4$s views; the quietest was %5$s with %6$s.', 'signal-and-noise-tools' ),
		number_format_i18n( $total ),
		count( $daily ),
		sn_public_stats_day_label( (string) $busiest_day ),
		number_format_i18n( $busiest_v ),
		sn_public_stats_day_label( (string) $quietest_day ),
		number_format_i18n( $quietest_v )
	);
	if ( count( $daily ) < $all ) {
		return $line;
	}
	$half   = (int) floor( count( $daily ) / 2 );
	$values = array_values( $daily );
	return $line . ' ' . sprintf(
		/* translators: 1: first-half views. 2: second-half views. */
		__( 'The first half of the window carried %1$s views, the second half %2$s.', 'signal-and-noise-tools' ),
		number_format_i18n( array_sum( array_slice( $values, 0, $half ) ) ),
		number_format_i18n( array_sum( array_slice( $values, $half ) ) )
	);
}

/**
 * The rhythm section: prose + decorative SVG bars + the table twin. Returns
 * '' when the series is absent (a stale pre-series payload) or all-zero (the
 * tiles already carry the number; a chart of silence is noise).
 *
 * The SVG is aria-hidden BECAUSE the section speaks twice without it: the
 * paragraph states the shape, the details-folded table IS the chart, row for
 * row, navigable by a screen reader's own table commands. The picture is the
 * garnish, never the meal.
 *
 * @param array $data The assembled payload.
 * @return string
 */
function sn_public_stats_rhythm_html( $data ) {
	$daily = isset( $data['daily'] ) && is_array( $data['daily'] ) ? $data['daily'] : array();
	$sent  = sn_public_stats_rhythm_sentence( $daily );
	if ( '' === $sent ) {
		return '';
	}

	$max  = max( $daily );
	$n    = count( $daily );
	$peak = sn_public_stats_busiest_day( $daily );

		// H2: the shortcode sits directly under the page's H1 post title (#1040).
	// The wrapper lays the chart full width and the calendar beside the
	// sentence on a wide page; source order (sentence, chart, calendar) is
	// the reading order everywhere, and the chart is aria-hidden.
	$out  = '<h2>' . esc_html__( 'Reading rhythm', 'signal-and-noise-tools' ) . '</h2><div class="sn-public-stats__rhythm">';
	$out .= '<p class="sn-public-stats__rhythm-summary">' . esc_html( $sent ) . '</p>';

	// One bar per day, integer geometry. A non-zero day never rounds to
	// nothing: the floor of 1 unit keeps a 1-view day visible. A day that was
	// not read has no bar: its slot stays empty.
	$bar_w  = 8;
	$gap    = 2;
	$chart_h = 56;
	$width  = $n * ( $bar_w + $gap ) - $gap;
	$out   .= '<svg class="sn-public-stats__chart" viewBox="0 0 ' . (int) $width . ' ' . (int) $chart_h . '" preserveAspectRatio="none" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg">';
	$x      = 0;
	foreach ( $daily as $day => $views ) {
		if ( null === $views ) {
			$x += $bar_w + $gap;
			continue;
		}
		$h    = $max > 0 ? (int) round( $views / $max * $chart_h ) : 0;
		$h    = ( $views > 0 && $h < 1 ) ? 1 : $h;
		$out .= '<rect' . ( $peak === (string) $day ? ' class="sn-public-stats__peak"' : '' ) . ' x="' . (int) $x . '" y="' . (int) ( $chart_h - $h ) . '" width="' . (int) $bar_w . '" height="' . (int) $h . '"/>';
		$x   += $bar_w + $gap;
	}
	$out .= '</svg>';

	// The twin is CALENDAR-shaped: weeks as rows (Monday-start, UTC),
	// weekdays as columns. Owner call after the first live render — a 30-row
	// single column read as a wall. This shape is also the better screen
	// reader experience: table navigation announces every cell with its week
	// (row header) and weekday (column header). Slots outside the window get
	// an explicit cell so the grid stays rectangular (a missing cell would
	// silently shift every announcement after it one column left): "before
	// the window" before it starts, "not yet" after its last day (2026-10-12,
	// owner's yes to both; it was an em dash).
	$days_keys = array_keys( $daily );
	// Owner call: the calendar is visible, not folded. The wrapper scrolls on
	// its own at narrow widths so the page never scrolls sideways; it takes
	// focus so a keyboard can scroll it too.
	$out .= '<div class="sn-public-stats__twin" role="region" tabindex="0" aria-labelledby="sn-public-stats-calendar">';
	$out .= '<table><caption id="sn-public-stats-calendar">' . esc_html( sprintf(
		/* translators: 1: first day of the window (e.g. "Jul 13"). 2: last day (e.g. "Aug 11"). */
		__( 'Daily presumed human pageviews, %1$s to %2$s', 'signal-and-noise-tools' ),
		sn_public_stats_day_label( (string) $days_keys[0] ),
		sn_public_stats_day_label( (string) $days_keys[ $n - 1 ] )
	) ) . '</caption>';
	$weekdays = array(
		__( 'Mon', 'signal-and-noise-tools' ),
		__( 'Tue', 'signal-and-noise-tools' ),
		__( 'Wed', 'signal-and-noise-tools' ),
		__( 'Thu', 'signal-and-noise-tools' ),
		__( 'Fri', 'signal-and-noise-tools' ),
		__( 'Sat', 'signal-and-noise-tools' ),
		__( 'Sun', 'signal-and-noise-tools' ),
	);
	$out .= '<thead><tr><th scope="col">' . esc_html__( 'Week', 'signal-and-noise-tools' ) . '</th>';
	foreach ( $weekdays as $wd ) {
		$out .= '<th scope="col">' . esc_html( $wd ) . '</th>';
	}
	$out .= '</tr></thead><tbody>';

	$first_ts = strtotime( (string) $days_keys[0] . ' UTC' );
	$last_ts  = strtotime( (string) $days_keys[ $n - 1 ] . ' UTC' );
	$monday   = $first_ts - ( ( (int) gmdate( 'N', $first_ts ) - 1 ) * DAY_IN_SECONDS );
	for ( $week = $monday; $week <= $last_ts; $week += 7 * DAY_IN_SECONDS ) {
		$out .= '<tr><th scope="row">' . esc_html( sprintf(
			/* translators: %s: the Monday of the week (e.g. "Jul 14"). */
			__( 'Week of %s', 'signal-and-noise-tools' ),
			sn_public_stats_day_label( gmdate( 'Y-m-d', $week ) )
		) ) . '</th>';
		for ( $d = 0; $d < 7; $d++ ) {
			$date = gmdate( 'Y-m-d', $week + $d * DAY_IN_SECONDS );
			if ( array_key_exists( $date, $daily ) && null === $daily[ $date ] ) {
				$out .= '<td class="sn-public-stats__twin-out">' . esc_html__( 'Not read', 'signal-and-noise-tools' ) . '</td>';
			} elseif ( array_key_exists( $date, $daily ) ) {
				$out .= '<td class="sn-public-stats__twin-day' . ( $peak === $date ? ' sn-public-stats__peak' : '' ) . '">' . esc_html( number_format_i18n( (int) $daily[ $date ] ) ) . '</td>';
			} else {
				$out .= '<td class="sn-public-stats__twin-out">' . ( $date > (string) $days_keys[ $n - 1 ] ? esc_html__( 'not yet', 'signal-and-noise-tools' ) : esc_html__( 'before the window', 'signal-and-noise-tools' ) ) . '</td>';
			}
		}
		$out .= '</tr>';
	}
	return $out . '</tbody></table></div></div>';
}

/**
 * Read + assemble + cache. The no-data sentinel array('none' => true)
 * keeps a cached "nothing measured" distinguishable from a cache miss —
 * array_key_exists territory, never ?? (the zero-vs-null lesson). The payload
 * serves the page in both languages, so it is assembled in English.
 *
 * @return array|null Assembled payload, or null when nothing is measured.
 */
function sn_public_stats_data() {
	$cached = get_transient( SN_PUBLIC_STATS_CACHE_KEY );
	if ( is_array( $cached ) ) {
		return array_key_exists( 'none', $cached ) ? null : $cached;
	}
	$assembled = sn_lang_in_english( 'sn_public_stats_read' );
	set_transient( SN_PUBLIC_STATS_CACHE_KEY, null === $assembled ? array( 'none' => true ) : $assembled, SN_PUBLIC_STATS_CACHE_TTL );
	return $assembled;
}

/**
 * Read the stores and assemble the payload of the window.
 *
 * @return array|null
 */
function sn_public_stats_read() {
	list( $from, $to ) = sn_public_stats_window();
	$coverage  = sn_public_stats_session_coverage( sn_session_rollup_read( $from, $to, 'human' ), $from, $to );
	$sessions  = null === $coverage ? null : $coverage['rows'];
	$not_read  = sn_analytics_days_not_read( $from, $to );
	$assembled = sn_public_stats_assemble(
		sn_public_stats_class_totals( $from, $to, $not_read ),
		sn_analytics_daily_range( $from, $to, 'human' ),
		array( $from, $to ),
		sn_public_stats_sessions_total( $sessions ),
		sn_public_stats_own_paths(),
		$not_read
	);
	if ( null !== $assembled ) {
		$assembled['visits_days'] = null === $coverage ? null : $coverage['days'];
		// The shared readers fold a failed query into an empty list; the
		// database's own error is checked straight after, as SN Reading does.
		$dist = (array) sn_analytics_distribution( 'scroll', $from, $to, 'human' );
		if ( snt_desktop_db_failed() ) {
			$dist = array();
		}
		$assembled['sources']   = sn_public_stats_fold( sn_analytics_top_sources( $from, $to, 'human', SN_PUBLIC_STATS_READ_CAP ), 'sn_public_stats_source_label', $assembled['views'] );
		$assembled['countries'] = sn_public_stats_fold( sn_analytics_top_dimension( 'country', $from, $to, 'human', SN_PUBLIC_STATS_READ_CAP ), 'sn_public_stats_country_label', $assembled['views'] );
		$assembled['reading']   = sn_public_stats_reading_rows( sn_analytics_range_totals( $from, $to, 'human' ), $dist, $sessions, function_exists( 'sn_analytics_reads_figure' ) ? sn_analytics_reads_figure( $from, $to, 'human' ) : null );
		$assembled['machines']  = sn_public_stats_machines_stored( get_option( SN_PUBLIC_STATS_MACHINES_OPT ), $from, $to );
		$assembled['likely_automated'] = sn_analytics_likely_automated( $from, $to, 'human' );
	}
	return $assembled;
}

/**
 * A path's public label: the published page's own title when the path
 * resolves to one, the path itself for another of the site's own paths. '' for
 * any other path, for one that reads as a link code, and for a post that is not
 * publicly viewable (a draft, a private or a protected post) or is hidden from
 * search, so the caller drops the row.
 *
 * @param string $path Site-relative path from the rollup row.
 * @return string
 */
function sn_public_stats_path_label( $path ) {
	$path = (string) $path;
	if ( '/' === $path ) {
		return __( 'Home', 'signal-and-noise-tools' );
	}
	if ( '' !== sn_link_code_from_path( $path ) || ! isset( snt_arows_real_paths()[ sn_analytics_canonical_path( $path ) ] ) ) {
		return '';
	}
	$post_id = url_to_postid( home_url( $path ) );
	if ( $post_id > 0 ) {
		// A draft, private or protected post must never surface on /stats:
		// neither its title nor its path, which carries the slug. '' tells
		// the render to drop the row.
		if ( ! is_post_publicly_viewable( $post_id ) ) {
			return '';
		}
		// Core counts a password-protected post as publicly viewable; this
		// page does not (2026-10-25), nor one the owner hides from search, nor
		// a translation not yet read.
		if ( '' !== (string) get_post_field( 'post_password', $post_id ) || '1' === (string) get_post_meta( $post_id, '_sn_noindex', true ) || ( function_exists( 'sn_note_es_is_unread' ) ? sn_note_es_is_unread( $post_id ) : 'sn_note_es' === get_post_type( $post_id ) && ! sn_note_es_is_read( $post_id ) ) ) {
			return '';
		}
		$title = (string) get_the_title( $post_id );
		if ( '' !== $title ) {
			return $title;
		}
	}
	// The posts page (/notes/) is not resolved by url_to_postid(), so it
	// read as a raw path in Most read (live audit P2-7).
	$posts_page = (int) get_option( 'page_for_posts' );
	if ( $posts_page > 0 && rtrim( (string) wp_parse_url( (string) get_permalink( $posts_page ), PHP_URL_PATH ), '/' ) === rtrim( $path, '/' ) ) {
		$title = (string) get_the_title( $posts_page );
		if ( '' !== $title ) {
			return $title;
		}
	}
	return $path;
}

/**
 * Render the stats block. Escaped HTML throughout; numbers via
 * number_format_i18n so thousands read like prose.
 *
 * @return string
 */
function sn_public_stats_html() {
	$data = sn_public_stats_data();

	$out = '<div class="sn-public-stats">' . ( function_exists( 'sn_analytics_live_attrs' ) ? sn_public_stats_live_html() : '' );

	if ( null === $data ) {
		// Never-measured is an answer, not an error — and never a zero.
		$out .= '<p class="sn-public-stats__none">' . esc_html__( 'Not measured yet. These counters are honest: no data reads as unknown, never as zero.', 'signal-and-noise-tools' ) . '</p>' . sn_public_stats_method_html() . '</div>';
		return $out;
	}

	/* translators: %d: number of complete days in the measurement window. */
	$window_label = sprintf( esc_html__( 'Last %d days', 'signal-and-noise-tools' ), (int) $data['days'] );

	$tiles = array(
		array( $data['views'], __( 'Views', 'signal-and-noise-tools' ), __( 'presumed human pageviews (not flagged as automated)', 'signal-and-noise-tools' ) . sn_public_stats_coverage_note( $data, 'views_days' ), '' ),
		array( $data['visits'], __( 'Visits', 'signal-and-noise-tools' ), __( 'times a reader came to the site; reading several pages in one sitting counts once', 'signal-and-noise-tools' ) . sn_public_stats_coverage_note( $data ), '' ),
		array( $data['automated_views'], __( 'Automated', 'signal-and-noise-tools' ), __( 'crawler and bot views, filtered OUT of the numbers to the left', 'signal-and-noise-tools' ) . sn_public_stats_coverage_note( $data, 'views_days' ), ' sn-public-stats__tile--dim' ),
	);

	$out .= '<p class="sn-public-stats__window">' . $window_label . '</p><div class="sn-public-stats__tiles">';
	// A figure that was not measured is left out, never painted as 0.
	$tiles = array_values( array_filter( $tiles, static fn( $t ) => null !== $t[0] ) );
	foreach ( $tiles as $tile ) {
		$out .= '<div class="sn-public-stats__tile' . esc_attr( $tile[3] ) . '">'
			. '<span class="sn-public-stats__stat">' . esc_html( number_format_i18n( (int) $tile[0] ) ) . '</span>'
			. '<span class="sn-public-stats__label">' . esc_html( $tile[1] ) . '</span>'
			. '<span class="sn-public-stats__sub">' . esc_html( $tile[2] ) . '</span>'
			. '</div>';
	}
	$out .= '</div>';

	$out .= sn_public_stats_rhythm_html( $data );
	$out .= sn_public_stats_sections_html( $data );
	$out .= sn_public_stats_training_html( $data ); // 2026-10-11: AI training, claimed against proof, the page's width.

	if ( array() !== $data['top'] ) {
		$out .= '<h2>' . esc_html__( 'Most read', 'signal-and-noise-tools' ) . '</h2><ol class="sn-public-stats__top">';
		foreach ( $data['top'] as $path => $views ) {
			$label = sn_public_stats_path_label( (string) $path );
			if ( '' === $label ) {
				continue; // not a public URL: the row is dropped, never shown as a bare path.
			}
			$out .= '<li><a href="' . esc_url( home_url( (string) $path ) ) . '"' . sn_public_stats_link_lang( (string) $path ) . '>' . esc_html( $label ) . '</a>'
				. '<span class="sn-public-stats__views">' . esc_html( number_format_i18n( (int) $views ) ) . '</span></li>';
		}
		$out .= '</ol>';
	}

	$out .= sn_public_stats_method_html();

	return $out . '</div>';
}

/**
 * How /stats measures, in one paragraph. Its id is the target of the theme's
 * /stats hero link, "How it's measured" (2026-10-31), so it is printed on the
 * not-measured-yet page too.
 *
 * @return string
 */
function sn_public_stats_method_html() {
	return '<p class="sn-public-stats__method" id="sn-public-stats-method">' . esc_html__( 'First-party, cookieless measurement at the edge. Aggregates only: the site can see that a page was read, never who read it. No consent banner: the measurement sets no cookies on readers and uses no local storage.', 'signal-and-noise-tools' ) . '</p>';
}

/** Enqueue the front stylesheet; shortcode-render time only. */
function sn_public_stats_enqueue() {
	wp_enqueue_style(
		'sn-public-stats-front',
		plugins_url( 'assets/public-stats-front.css', SNT_PATH . 'signal-and-noise-tools.php' ),
		array(),
		snt_asset_ver( SNT_PATH . 'assets/public-stats-front.css' )
	);
}

/**
 * Load the stylesheet in the head on a page that carries the shortcode, so
 * the wide page track applies from the first paint (render-time enqueue
 * lands in the footer, after the title has painted at the narrow width).
 */
function sn_public_stats_enqueue_early() {
	$post = get_post();
	if ( is_singular() && $post && has_shortcode( (string) $post->post_content, 'sn_public_stats' ) ) {
		sn_public_stats_enqueue();
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'wp_enqueue_scripts', 'sn_public_stats_enqueue_early' );
}

/**
 * [sn_public_stats] — returns (never echoes), read-only over rollups.
 *
 * @param array|string $atts Shortcode attributes (unused; reserved).
 * @return string
 */
function sn_public_stats_shortcode( $atts = array() ) {
	sn_public_stats_enqueue();
	sn_public_stats_live_enqueue();
	return sn_public_stats_html() . sn_public_stats_live_config_tag();
}
add_shortcode( 'sn_public_stats', 'sn_public_stats_shortcode' );
