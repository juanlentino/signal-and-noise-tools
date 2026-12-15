<?php
/**
 * Read-door ability for the reader-anomalies pipeline.
 *
 * @package Signal_And_Noise_Tools
 * @since   13.76.0
 */

defined( 'ABSPATH' ) || exit;

/** Execute callback. */
function snt_ability_reader_anomalies( $input ) {
	if ( ! function_exists( 'snt_ml_reader_anomalies' ) ) {
		return new WP_Error( 'snt_reader_anomalies_unavailable', 'The reader-anomalies pipeline is unavailable.', array( 'status' => 500 ) );
	}
	return snt_ml_reader_anomalies();
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	wp_register_ability( 'signal-noise/reader-anomalies', array(
		'label'               => 'Machine-reader volume and shape deviations',
		'description'         => 'Runs the analytics signal engine over the crawler ledger instead of over human traffic. Adds no statistics: the same median/MAD anomaly detector, Theil-Sen trajectory and forecaster the analytics maturity ladder already ships (a 14-day median, or a Holt trend where its backtest beats the median by 0.1 skill; an 80% band learned from its own misses), fed a DENSER series (69,833 machine requests in 30 days against roughly 130 human visits, measured 2026-09-02). Per eligible family: anomalies over the last 7 days against the 30-day baseline, PLUS a separate binary silence rule. The z detector is nominally two-sided but on this data its DOWN side is unreachable: these are counts bounded below by zero, so the most negative robust z obtainable is 0.6745 * median / MAD, and measured live 2026-09-02 a day of total silence scored |z| 0.74-2.30 against a 3.5 threshold for EVERY eligible family. No threshold fixes that (the ceiling for openai is 0.80), so silence is reported by its own rule: an eligible family — present on at least 20 of 30 days — recording zero hits on a day emits a `reader_silent` signal. Binary, kept separate from the z findings so a rule never masquerades as a statistic, a trajectory, and a forecast only where it EARNS one. The forecast is gated on skill = 1 - mae/mae_naive against a persistence baseline over the same backtest folds; skill <= 0 returns a forecast_withheld signal naming the score rather than a line nobody should act on. Eligibility is PRESENCE, not volume: a family needs hits on at least 20 of the 30 days. That floor is derived from the live distribution, which is bimodal with a nine-day gap (2, 9, 10, 11, 14 ... 23, 24, 31 x5), and admits 7 families carrying 97.4% of traffic. A volume floor would have been wrong: amazon-ai shows a median of 160 across 9 present days and has no series at all, only bursts. Every family row carries a `baseline` {median, mad} whether or not it deviated: without it the median exists only inside an anomaly signal, so a quiet family would report no norm and "is 400/day normal for this crawler?" would be unanswerable. `null` mad means the spread could not be computed; `0` means a genuinely rigid series — different claims, both preserved. Days are ZERO-FILLED across the window, because a day with no rows is a real zero and without the fill a crawler that stops simply yields a shorter series, making "went quiet" invisible. state "unavailable" with a reason means the sensor did not answer — never an empty findings list. Read-only; the frozen family enum is untouched and unclassified-machine is measured, never investigated (it is already named on the vendor/purpose axis). First-party reads (this site\'s own tools, the sensor\'s first_party flag) are left out of every series (first_party_excluded: true): on 2026-10-05 unclassified-machine flagged 13.1 sigma on the site\'s own ledger verifier, and uptime (the site\'s own monitor) no longer appears. Each family row carries by_verification: a verified and an unverified series (Cloudflare\'s verified-bot category, the rights evidence\'s since date) over the days the sensor recorded verification, each with total, days_present, baseline and signals, or `withheld` with the reason until it is present on 20 of them. co_movement[]: when three or more families deviate (an anomaly or a silence) on the same day, mostly on unverified reads, from the same network, that is ONE reader_co_movement signal naming the network and the day, basis claimed, and the per-family signals move inside it as members (counts.co_movements; counts.anomalies and counts.silences count what stays in the family rows).',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_reader_anomalies',
		'input_schema'        => array(
			'type'                 => 'object',
			'default'              => array(),
			'properties'           => array(),
			'additionalProperties' => false,
		),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ok'       => array( 'type' => 'boolean' ),
				'state'    => array( 'type' => 'string', 'enum' => array( 'ok', 'unavailable' ) ),
				'reason'   => array( 'type' => 'string' ),
				'window'   => array( 'type' => 'object' ),
				'floor'    => array( 'type' => 'object' ),
				'eligible' => array( 'type' => 'array' ),
				'excluded' => array( 'type' => 'object' ),
				'families' => array( 'type' => 'array' ),
				'counts'   => array( 'type' => 'object' ),
				'co_movement'          => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				'first_party_excluded' => array( 'type' => 'boolean' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), // readonly added v13.110.1: the description said it, the annotation did not, and two consumers (readOnlyHint, the rw run-route guard) key on the annotation.
		),
	) );
} );
