<?php
/**
 * Signal & Noise — AI bootstrap: the model price table and cost estimation.
 *
 * Split out of inc/ai-bootstrap.php in v12.21.4, which had grown to 1,054
 * lines. Nothing about behaviour changed.
 *
 * This layer has no registry and no dispatch map — other modules call these
 * functions DIRECTLY, so the public surface is the contract.
 * tests/ai-bootstrap-surface-coverage.php pins the layer's declaration count,
 * the SN_AI_* constants, the two load-time route registrations, and the single
 * admin_enqueue_scripts hook, so a symbol lost in a move is a build failure
 * rather than a silent behaviour change.
 *
 * Provides: snt_ai_model_price_table(), snt_ai_model_pricing(),
 * snt_ai_model_rate(), snt_ai_estimate_cost()
 *
 * @package SignalNoiseTools
 * @since 12.21.4
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-model list pricing (USD per 1M tokens) for estimating AI spend from the
 * token counts snt_ai_record_usage() already logs.
 *
 * Rates are Anthropic's published list prices
 * (https://platform.claude.com/docs/en/about-claude/pricing) — UPDATE this map
 * when Anthropic changes pricing. Keyed by model ID, matched against each
 * call's SERVED model (falling back to the requested preference). The estimate
 * is list-price based: it does NOT reflect prompt-cache or batch discounts, so
 * it is a close upper bound on real spend, not the billed figure. The WordPress
 * AI Request Logs (under Tools since AI plugin 1.5.0) and the provider Console hold the
 * authoritative per-request record.
 *
 * @return array<string, array{in: float, out: float}> Rates per 1M tokens.
 */
function snt_ai_model_price_table() {
	return array(
		// 21.0.0: the 5.x generation, from platform.claude.com/docs pricing
		// (read 2026-10-03). Opus 5.5 lists BELOW Opus 4.8.
		'claude-fable-5-1'  => array( 'in' => 10.0, 'out' => 50.0 ),
		'claude-opus-5-5'   => array( 'in' => 4.0, 'out' => 20.0 ),
		'claude-opus-5'     => array( 'in' => 5.0, 'out' => 25.0 ),
		'claude-sonnet-5-5' => array( 'in' => 2.0, 'out' => 10.0 ),
		'claude-opus-4-8'   => array( 'in' => 5.0, 'out' => 25.0 ),
		'claude-opus-4-7'   => array( 'in' => 5.0, 'out' => 25.0 ),
		'claude-opus-4-6'   => array( 'in' => 5.0, 'out' => 25.0 ),
		'claude-opus-4-5'   => array( 'in' => 5.0, 'out' => 25.0 ),
		// 21.0.0: Sonnet 5 lists at $2/$10. v6.52.0 held $3/$15 expecting the
		// introductory rate to end 2026-08-31; the pricing page read 2026-10-03
		// still lists $2/$10 as the base rate, so the estimate was over-counting.
		'claude-sonnet-5'   => array( 'in' => 2.0, 'out' => 10.0 ),
		'claude-sonnet-4-6' => array( 'in' => 3.0, 'out' => 15.0 ),
		'claude-sonnet-4-5' => array( 'in' => 3.0, 'out' => 15.0 ),
		'claude-haiku-4-5'  => array( 'in' => 1.0, 'out' => 5.0 ),
		// Read 2026-12-24. Haiku 5.5 costs five times this for prompts over
		// 100,000 tokens; the site's prompts stay far below that.
		'claude-haiku-5-5'  => array( 'in' => 0.10, 'out' => 0.50 ),
		'claude-sonnet-5-6' => array( 'in' => 2.0, 'out' => 10.0 ),
		'claude-opus-5-6'   => array( 'in' => 4.0, 'out' => 20.0 ),
		'claude-fable-5-2'  => array( 'in' => 8.0, 'out' => 40.0 ),
		'claude-fable-5'    => array( 'in' => 10.0, 'out' => 50.0 ),
		// v6.48.1: Google Gemini Flash rates (the v6.48.0 alt-text vision route
		// uses gemini-2.5-flash-lite by default; flash listed too for a re-pin via
		// the snt_ai_alt_text_model filter). Standard paid tier, text/image input
		// (audio input is dearer but SN never sends audio); per 1M tokens, from
		// Google's official pricing page (ai.google.dev/gemini-api/docs/pricing,
		// verified 2026-06-28). Image input is billed at the text/image input rate.
		'gemini-2.5-flash-lite' => array( 'in' => 0.10, 'out' => 0.40 ),
		'gemini-2.5-flash'      => array( 'in' => 0.30, 'out' => 2.50 ),
		// 21.0.0: the Gemini 3 family, standard paid tier, text/image input, from
		// ai.google.dev/gemini-api/docs/pricing (read 2026-10-03). This table
		// holds 3.8 Flash at its STANDARD rate; Google bills half of it
		// ($0.75/$3.75) through 2026-12-31, and the daily price read below
		// carries that billed rate while it is fresh.
		'gemini-3.1-flash-lite' => array( 'in' => 0.25, 'out' => 1.50 ),
		'gemini-3.5-flash-lite' => array( 'in' => 0.30, 'out' => 2.50 ),
		'gemini-3.8-flash'      => array( 'in' => 1.50, 'out' => 7.50 ),
	);
}

/**
 * The rates in force: the daily read while it is fresh, over the table.
 *
 * Filterable via `snt_ai_model_pricing` so a deployment can override or extend
 * rates without editing the plugin.
 *
 * @since 6.41.0
 * @return array<string, array{in: float, out: float}> Rates per 1M tokens.
 */
function snt_ai_model_pricing() {
	$rates = snt_ai_model_price_table();
	// 21.0.0: prices read daily from the public price list win over the table
	// above while they are fresh (inc/ai-model-prices.php); the table is the
	// seed and what is left when the read is stale or absent.
	if ( function_exists( 'sn_ai_prices_read' ) ) {
		$rates = sn_ai_prices_read() + $rates;
	}
	return apply_filters( 'snt_ai_model_pricing', $rates );
}

/**
 * The rate of one model: its own, else for a dated id ("...-20251001") that of
 * the same id without the date.
 *
 * @param string $model Model ID.
 * @param array  $rates The rates in force, from snt_ai_model_pricing().
 * @return array|null { in, out } per 1M tokens, or null when the model has no price.
 */
function snt_ai_model_rate( $model, $rates ) {
	return $rates[ $model ] ?? $rates[ preg_replace( '/-\d{8}$/', '', $model ) ] ?? null;
}

/**
 * Estimate the USD cost of one AI call from its token split + model.
 *
 * Returns 0.0 for a model that snt_ai_model_rate() has no rate for: an unpriced
 * model contributes no dollar estimate rather than a fabricated one. Callers
 * that need to disclose unpriced volume count those calls separately (see
 * snt_ai_usage_summary()'s `cost_unpriced_calls`), and the budget passes a
 * rate of its own for them (snt_ai_record_usage()).
 *
 * v10.70.0: optionally takes the TRUE token split observed at the HTTP layer.
 * Cached input does not bill at the input rate — reads bill at 0.1x and writes
 * at 1.25x — so pricing a flattened figure over-bills a cached span by up to
 * 10x. When $split is supplied it supersedes $prompt entirely; when it is null
 * the 3-arg behaviour is unchanged, which is what every caller got before and
 * what a caller still gets when no observation matched.
 *
 * @since 6.41.0
 * @param string     $model      Model ID (served model preferred).
 * @param int        $prompt     Prompt/input tokens (the DTO's flattened sum).
 * @param int        $completion Completion/output tokens.
 * @param array|null $split      Optional { in, cache_write, cache_read }.
 * @param array|null $unpriced   Optional { in, out }: the rate for a model without a price.
 * @return float USD cost (0.0 when the model is unpriced and no rate is given for that).
 */
function snt_ai_estimate_cost( $model, $prompt, $completion, $split = null, $unpriced = null ) {
	$rate = snt_ai_model_rate( (string) $model, snt_ai_model_pricing() );
	if ( ! isset( $rate['in'], $rate['out'] ) ) {
		$rate = $unpriced;
	}
	if ( ! isset( $rate['in'], $rate['out'] ) ) {
		return 0.0;
	}

	// Effective input units: fresh tokens at 1x, cache writes dearer, cache
	// reads an order of magnitude cheaper.
	$input_units = (int) $prompt;
	if ( is_array( $split ) && isset( $split['in'], $split['cache_write'], $split['cache_read'] ) ) {
		$input_units = (float) $split['in']
			+ (float) $split['cache_write'] * SN_AI_CACHE_WRITE_MULT
			+ (float) $split['cache_read'] * SN_AI_CACHE_READ_MULT;
	}

	return ( $input_units * (float) $rate['in']
		+ (int) $completion * (float) $rate['out'] ) / 1000000.0;
}
