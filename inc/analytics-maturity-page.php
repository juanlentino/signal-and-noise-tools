<?php
/**
 * Signal & Noise — the analytics-maturity explainer ([sn_analytics_maturity]).
 * The "how this works" case-study content (maturity I6, spec §11): the four-tier
 * model, per-tier engines, and the honesty principles — refreshed for the 2026-07
 * analytics-integrity arc (v9.63.0→v9.69.0) in v9.70.0. Drawn by
 * sn_maturity_page() (inc/maturity-page.php), without a coverage map.
 * STATIC by design — no live metrics, no per-person data — so the owner can
 * publish it on a public page as the portfolio artifact.
 * @package SignalNoiseTools @since 9.35.0
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/maturity-page.php'; // sn_maturity_page(): the markup and the stylesheet.

/**
 * The tier rows: slug → [label, question, engine]. The slugs mirror the shared
 * badge component's whitelist (snt_analytics_tier_badge). Every engine claim is
 * verifiable against the CHANGELOG.
 * @return array<string,array{0:string,1:string,2:string}>
 */
function sn_analytics_maturity_tiers() {
	return array(
		'descriptive'  => array( __( 'Descriptive', 'signal-and-noise-tools' ), __( 'What happened?', 'signal-and-noise-tools' ), __( 'SQL rollups over first-party, cookieless pageviews in a vocabulary that names its units: pageview-gated visits vs unique visitor-days, viewless days counted, per-view and per-visit engagement exact from a stated date, and durable session-quality and entry/exit history beyond the edge store\'s 90-day retention', 'signal-and-noise-tools' ) ),
		'diagnostic'   => array( __( 'Diagnostic', 'signal-and-noise-tools' ), __( 'Why did it happen?', 'signal-and-noise-tools' ), __( 'AI narration governed by two contracts - an input contract (the model receives defined counts plus the structural explanation, so the explained can never be narrated as an anomaly) and a voice contract (plain prose, no jargon) - with a deterministic template as the floor', 'signal-and-noise-tools' ) ),
		'predictive'   => array( __( 'Predictive', 'signal-and-noise-tools' ), __( 'What is likely next?', 'signal-and-noise-tools' ), __( 'Transparent statistics: robust median/MAD anomalies, Theil-Sen trends, backtested median and Holt forecasts, each used where it measures better', 'signal-and-noise-tools' ) ),
		'prescriptive' => array( __( 'Prescriptive', 'signal-and-noise-tools' ), __( 'What should we do?', 'signal-and-noise-tools' ), __( 'Rules-built action cards plus a landing surface that triages - threshold-gated attention flags (a percentage bar and an absolute floor, sentiment-aware: only changes that need a human) reorder the view; AI prioritizes and explains but can never invent an action', 'signal-and-noise-tools' ) ),
	);
}

/**
 * The honesty principles: the six that held since v9.35.0, the six the 2026-07
 * integrity arc earned, and a thirteenth graduated off the roadmap board (v13.19.0). Raw strings; escaped at the point of build.
 * @return string[]
 */
function sn_analytics_maturity_principles() {
	return array(
		__( 'Robust statistics (median/MAD, Theil-Sen) - a single wild day cannot fake a trend.', 'signal-and-noise-tools' ),
		__( 'Minimum-sample floors: below ~2 weeks of history, signals are suppressed, not guessed.', 'signal-and-noise-tools' ),
		__( 'The predictive baseline is anchored to the window end - changing the display range never changes the stats.', 'signal-and-noise-tools' ),
		__( 'Forecast confidence is measured, not asserted: a rolling backtest scores held-out interval coverage, and every forecast names its calibration.', 'signal-and-noise-tools' ),
		__( 'Every AI narration has a deterministic floor and a monthly budget cap; over budget, the floor renders.', 'signal-and-noise-tools' ),
		__( 'First-party and cookieless: aggregate counts only, never per-person data.', 'signal-and-noise-tools' ),
		__( 'Views can never undercount visits by construction; the impossible case trips a monitored alarm, never a silent clamp.', 'signal-and-noise-tools' ),
		__( 'A failed read renders "could not be read" - a failure never impersonates a quiet week.', 'signal-and-noise-tools' ),
		__( 'Zero, null, and absent are three different answers, end to end: a measured 0 is never conflated with "never measured" or "not asked".', 'signal-and-noise-tools' ),
		__( 'Every unit is named: sessions, visitor-days, and views are different units and never share a label.', 'signal-and-noise-tools' ),
		__( 'Visitor identity is forward-secret: each day\'s salt is deleted at rotation, so yesterday\'s visitors are unrecoverable, even by the operator.', 'signal-and-noise-tools' ),
		__( 'Even chart colors carry meaning honestly: a worsening metric is never painted green.', 'signal-and-noise-tools' ),
		// THE THIRTEENTH. Graduated off the hub roadmap board (v13.19.0) when the
		// Analytics done column hit the ceiling -- the first graduation onto THIS
		// page, the two earlier Analytics exits having been bare retirements onto
		// surfaces that already stated them. Phrased as an honesty claim, like its
		// siblings, rather than as a feature announcement: the board says what
		// shipped, this list says how the numbers behave.
		__( 'An AI-sent reader is a different signal from a search-sent reader, and the rollups keep them apart - counted as its own aggregate segment, because lumping them together hides the shift.', 'signal-and-noise-tools' ),
		// 2026-09-08: RECEIVED from the roadmap board's done column, which was at its
		// canary ceiling. The board row was not self-evidencing (the Search view is
		// wp-admin, not a page a reader can visit), so its claim lands here instead of
		// being deleted -- graduation off the hub is not deletion. Count pin moved
		// 13 -> 14 in tests/analytics-maturity-page.php in the same change.
		__( 'Search-side numbers are reported before the click: the queries, impressions and positions Google records, synced daily on their own schedule and read over a window that ends three days back, because Google is still counting.', 'signal-and-noise-tools' ),
		// 23.2.0: the live figures behave like the rest. Phrased as a fact about the
		// numbers. Count pin 14 -> 15 in tests/analytics-maturity-page.php.
		__( 'Right now is judged the same way: a live surge is the last 5-minute slot against the same time of day on at least four earlier days, by median and MAD; with less history the answer is "still learning", never a guess.', 'signal-and-noise-tools' ),
		// 2026-10-16: GRADUATED off the board's Analytics done column (the five-row cap).
		// Count pin 15 -> 16 in tests/analytics-maturity-page.php.
		__( 'AI attention in the weekly digest comes from the crawl ledger the site already holds, no new collection: which crawler families read the site, and how many reads landed on the published terms rather than the prose. The ledger\'s own thirty-day window is cited, never blended into the digest\'s week, and a window that measured nothing stays silent.', 'signal-and-noise-tools' ),
		// 2026-10-16: the give-back row GRADUATED off the board (the five-row cap), its
		// 'not a ratio' decline kept. Count pin 16 -> 17 in tests/analytics-maturity-page.php.
		__( 'Which machines send a reader back is stated per operator: the ledger\'s crawl counts beside that operator\'s referred human visits, a sentence each and not a ratio, because crawls are requests and visits are visitor-days. An operator that read the site hundreds of times and sent nobody back is the finding, so it is said in words, never left as a bare 0.', 'signal-and-noise-tools' ),
	);
}

/**
 * [sn_analytics_maturity format="full|table|principles|compact"], drawn by sn_maturity_page().
 *
 * @param array|string $atts Shortcode attributes (core passes '' when bare).
 * @return string
 */
function sn_analytics_maturity_shortcode( $atts = array() ) {
	return sn_maturity_page(
		'sn_analytics_maturity',
		$atts,
		'sn-maturity',
		array(
			'title'      => __( 'How this analytics stack works', 'signal-and-noise-tools' ),
			'intro'      => __( 'Four maturity tiers, each answering one question. Descriptive and predictive are deterministic (SQL + statistics); diagnostic and prescriptive narration is where the AI earns its seat - governed by explicit input and voice contracts, always with a deterministic fallback, so every surface renders with AI off.', 'signal-and-noise-tools' ),
			'column'     => __( 'Tier', 'signal-and-noise-tools' ),
			'rows'       => sn_analytics_maturity_tiers(),
			'principles' => sn_analytics_maturity_principles(),
			'compact'    => __( 'Four analytics maturity tiers - deterministic SQL and statistics at the base, contract-governed AI narration on top, honest by construction.', 'signal-and-noise-tools' ),
		)
	);
}
add_shortcode( 'sn_analytics_maturity', 'sn_analytics_maturity_shortcode' );
