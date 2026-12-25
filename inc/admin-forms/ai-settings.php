<?php
/**
 * Signal & Noise — AI models & budget (AI tab → Models & Budget sub-tab).
 *
 * 2026-11: the leaf is readings only. Its five settings (the two models, the
 * monthly budget, the Jev credit and its renewal day) are painted by
 * sn_admin_render_ai_models_form() (ai-models-form.php) on Settings > AI; what
 * stays here is the spend against the cap, the by-feature itemization, the
 * Copilot row and the Workers AI token's state. The history below is how the
 * settings got here.
 *
 * Extracted from inc/admin-forms/front-end.php in v10.46.0. Until then these
 * three settings were fields 8-10 of the Front-End render-knobs form, whose own
 * intro described its contents as "render knobs the companion theme reads via
 * filters". Two of them are not render knobs and the third is a hard cap on real
 * money — a monthly ceiling that pauses every AI feature in the plugin when it
 * is reached. Burying that in a form about reading speed and pagination was the
 * single clearest finding of the v10.45.0 admin IA audit.
 *
 * WHAT DID NOT MOVE: the `theme.` key namespace. `theme.ai_model`,
 * `theme.ai_alt_model` and `theme.ai_monthly_budget` keep their stored names —
 * renaming them would need a settings migration and would break the readers in
 * inc/analytics-render-settings.php and inc/ai-bootstrap/. The keys describe
 * where they were born, not where they are edited; only the editing surface
 * moved.
 *
 * SAVE PATH (of the form, wherever it is painted): sn_action=ai_settings_save →
 * sn_handle_ai_settings_save() (inc/admin-post-actions/theme-ai.php). Splitting
 * one form into two is normally the settings-subtree clobber trap, but
 * sn_handle_save_theme() writes with per-key sn_setting_update() rather than a
 * subtree write, so the two handlers cannot overwrite each other's keys. See
 * the note on sn_handle_ai_settings_save().
 *
 * Wide leaf (v10.47.0): sn_admin_render_section() emits a bare .sn-section, so
 * this leaf owns its own .sn-fieldset, the same contract as the Front-End form
 * it was extracted from, and the reason its rows can lay out across the full
 * content width.
 *
 * @package SignalNoiseTools
 * @since 10.46.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/settings-accounts-pointers.php'; // snt_settings_accounts_url(): the pane these boxes point at.

require_once dirname( __DIR__ ) . '/ai-model-catalog.php'; // the model defaults and lists (21.0.0).
require_once __DIR__ . '/ai-settings-parts.php'; // the embeddings sentence and the Copilot row both twins print (2026-10-12).
require_once __DIR__ . '/ai-models-form.php'; // the five settings, painted on Settings > AI (2026-11).

/**
 * Render the Models & Budget leaf: readings, and one line saying where its
 * settings went. Used as the sn_admin_render_section() callback for the AI
 * tab's 'models-budget' sub-tab. The name is the one the registry has had
 * since 10.46.0, when this painted the form.
 *
 * @since 10.46.0
 */
function sn_admin_render_ai_settings_form() {
	$budget = (float) sn_setting( 'theme.ai_monthly_budget', 0 );
	$spent  = function_exists( 'snt_ai_spend_this_month' ) ? (float) snt_ai_spend_this_month() : 0.0;

	// 2026-11: the five settings moved to Settings > AI (ai-models-form.php),
	// so no form wraps this leaf any more. A form here posting
	// ai_settings_save without its fields would remove the cap: the handler
	// writes the budget from `?? 0` on every save. The class stays on a div
	// for the field grid (assets/admin.css, .sn-ai-settings-form .sn-fieldset).
	echo '<div class="sn-ai-settings-form">';
	echo '<div class="sn-fieldset">';

	echo '<h2 class="sn-fieldset-h">' . esc_html__( 'Models &amp; budget', 'signal-and-noise-tools' ) . '</h2>';
	echo '<p class="sn-fieldset-intro">' . esc_html__( 'Which models this plugin calls, and the ceiling on what they may cost. Every AI feature here (drafts, insights, meta descriptions, alt text) draws on the same monthly budget. Copilot and agents run outside it.', 'signal-and-noise-tools' ) . '</p>';
	if ( function_exists( 'snt_settings_ai_moved_line' ) ) {
		snt_settings_ai_moved_line( 'models' );
	}
	echo '<p class="sn-field-helper">' . esc_html( sn_ai_models_status_line() . ' ' . sn_ai_prices_status_line() ) . '</p>';

	echo '<div class="sn-field">';
	if ( $budget > 0 ) {
		$pct_true  = (int) round( ( $spent / $budget ) * 100 );
		$pct_width = max( 0, min( 100, $pct_true ) );
		echo '<p class="sn-field-helper">' . sprintf(
			/* translators: 1: spend so far this month, 2: the configured budget, 3: percent of budget used. */
			esc_html__( 'Spent this month: $%1$s of $%2$s (%3$s%%).', 'signal-and-noise-tools' ),
			esc_html( number_format_i18n( $spent, 2 ) ),
			esc_html( number_format_i18n( $budget, 2 ) ),
			esc_html( number_format_i18n( $pct_true ) )
		) . '</p>';
		echo '<span class="sn-an-mirror-meter"><span style="width:' . esc_attr( (string) $pct_width ) . '%"></span></span>';
		if ( $spent >= $budget ) {
			echo '<p class="sn-field-helper"><strong>' . esc_html__( 'The cap is reached. The AI features of this plugin pause until the next calendar month, or until you raise the monthly budget in Settings › AI. Copilot, Agents and the AI plugin keep running; their spend is listed separately and not counted against the cap.', 'signal-and-noise-tools' ) . '</strong></p>';
		}
	} else {
		echo '<p class="sn-field-helper">' . sprintf(
			/* translators: %s: spend so far this month. */
			esc_html__( 'No cap set: AI features never pause on cost. Spent this month: $%s.', 'signal-and-noise-tools' ),
			esc_html( number_format_i18n( $spent, 2 ) )
		) . '</p>';
	}
	echo '</div>';

	// v13.21.0: the same estimated month, itemized by the feature label every
	// call carries (the "AI spend itemized by door" row). Same source as the
	// total above — the durable rollup, not the capped FIFO log — so the lines
	// sum to it. Absent entirely when the month holds nothing (the spend-watch
	// unconfigured-is-absent precedent). NOT in the Health spend section: that
	// surface's contract is platform-reported-never-estimated, and this figure
	// is estimated from tokens x list pricing like the total it breaks down.
	$by_feature = function_exists( 'snt_ai_spend_this_month_by_feature' )
		? snt_ai_spend_this_month_by_feature()
		: array();
	if ( array() !== $by_feature ) {
		echo '<div class="sn-field">';
		echo '<p class="sn-field-label">' . esc_html__( 'This month, by feature', 'signal-and-noise-tools' ) . '</p>';
		echo '<ul class="sn-ai-spend-by-feature">';
		foreach ( $by_feature as $feature_slug => $feature_cost ) {
			// Sub-cent features get four decimals: a real $0.004 rendered as
			// "$0.00" would print a measured spend as a zero.
			$decimals = $feature_cost < 0.01 ? 4 : 2;
			echo '<li><span>' . esc_html( $feature_slug ) . '</span><span>$' . esc_html( number_format_i18n( $feature_cost, $decimals ) ) . '</span></li>';
		}
		echo '</ul>';
		echo '</div>';
	}
	sn_admin_ai_copilot_row();

	// item 8: the Workers AI token for semantic embeddings. 15.3.1: a
	// keyring row (Settings › Accounts and connections); this form reads it and says so.
	echo '<div class="sn-field">';
	echo '<span class="sn-field-label">' . esc_html__( 'Workers AI token (semantic embeddings)', 'signal-and-noise-tools' ) . '</span>';
	$embed_token = function_exists( 'snt_ml_embed_token' ) ? snt_ml_embed_token() : '';
	echo '<p class="sn-field-helper">' . ( '' !== $embed_token ? '<span class="sn-pill sn-pill--ok">' . esc_html__( 'set', 'signal-and-noise-tools' ) . '</span>' : '<span class="sn-pill sn-pill--warn">' . esc_html__( 'not set', 'signal-and-noise-tools' ) . '</span>' ) . ' ' . esc_html__( 'Set under', 'signal-and-noise-tools' ) . ' <a href="' . esc_url( snt_settings_accounts_url() ) . '">Settings › Accounts and connections</a>.</p>';
	if ( function_exists( 'snt_ml_embed_configured' ) ) {
		$embed_text = sn_admin_ai_embed_sentence( snt_ml_embed_configured(), function_exists( 'snt_ml_embed_account_id' ) ? (string) snt_ml_embed_account_id() : '' );
		if ( snt_ml_embed_configured() ) {
			echo '<p class="sn-field-helper"><span class="sn-pill sn-pill--ok">' . esc_html__( 'Configured', 'signal-and-noise-tools' ) . '</span> ' . esc_html( $embed_text ) . '</p>';
		} else {
			echo '<p class="sn-field-helper"><strong>' . esc_html__( 'Semantic embeddings', 'signal-and-noise-tools' ) . ':</strong> ' . esc_html( $embed_text ) . ' <a href="' . esc_url( snt_settings_accounts_url() ) . '">' . esc_html__( 'Settings › Accounts and connections', 'signal-and-noise-tools' ) . '</a>.</p>';
		}
	}
	echo '</div>';

	echo '</div>'; // .sn-fieldset
	echo '</div>'; // .sn-ai-settings-form
}
