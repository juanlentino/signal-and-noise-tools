<?php
/**
 * Signal & Noise Tools: the notes in Spanish, the request.
 *
 * The WordPress AI plugin translates: its ability `ai/content-translation` is
 * run with the numbered values of a note. The site's voice, the owner's choice
 * of model and a wait fit for cron go in through that plugin's own filters,
 * around our calls only. No post is named, so nothing can write to the English
 * note.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_NOTE_ES_ABILITY = 'ai/content-translation';
const SN_NOTE_ES_CEILING = 16000; // Tokens of an answer, thinking included.
const SN_NOTE_ES_WAIT    = 180;   // Seconds.

/** The model preference of the plugin's other AI features, as a list. */
function sn_note_es_models() {
	return array_values( array_unique( array_filter( array( (string) apply_filters( 'snt_ai_model_preference', SN_AI_DEFAULT_MODEL, '', '', 'note_es_translate' ), SN_AI_FALLBACK_MODEL ) ) ) );
}

/** Why no text can be translated now, or null: the ability is not there. */
function sn_note_es_off(): ?WP_Error {
	return function_exists( 'wp_has_ability' ) && wp_has_ability( SN_NOTE_ES_ABILITY ) ? null : new WP_Error( 'sn_note_es_off', __( 'Content Translation is off in the AI plugin.', 'signal-and-noise-tools' ) );
}

/**
 * One request to the ability.
 *
 * @param string $content Numbered paragraphs.
 * @return string|WP_Error
 */
function sn_note_es_ask( $content ) {
	$off = sn_note_es_off();
	if ( $off ) {
		return $off;
	}
	$budget = (float) sn_setting( 'theme.ai_monthly_budget', 0 );
	if ( $budget > 0 && snt_ai_spend_this_month() >= $budget ) {
		return new WP_Error( 'snt_ai_over_budget', __( 'Monthly AI budget reached. Raise it in S&N Home, Settings › AI, or wait for next month.', 'signal-and-noise-tools' ), array( 'status' => 402 ) );
	}
	$models = sn_note_es_models();
	$ours   = array(
		array( 'wpai_min_content_length', static fn() => 1 ),
		array( 'snt_insights_anthropic_effort', static fn() => 'medium' ), // Prose needs more thought than the short answers of the other features.
		array( 'wp_ai_client_default_request_timeout', static fn( $s ) => max( (float) $s, SN_NOTE_ES_WAIT ) ),
		array( 'wpai_content_translation_system_instruction', static fn( $text ) => $text . "\n\n" . sn_note_es_voice() ),
		array( 'wpai_content_translation_prompt_builder', static fn( $builder ) => sn_note_es_builder( $builder, $models ) ),
		array( 'wp_ai_client_after_generate_result', static function ( $event ) use ( $models ) {
			snt_ai_record_usage( 'note_es_translate', $models[0], is_object( $event ) && is_callable( array( $event, 'getResult' ) ) ? $event->getResult() : null );
		} ),
	);
	foreach ( $ours as $f ) {
		add_filter( $f[0], $f[1], 100 );
	}
	snt_ai_own_call_depth( 1 ); // Priced by the listener above, so the recorder of other calls stands down.
	try {
		return wp_get_ability( SN_NOTE_ES_ABILITY )->execute( array( 'content' => $content, 'target_language' => 'es-es' ) );
	} catch ( Throwable $e ) {
		return new WP_Error( 'sn_note_es_crash', $e->getMessage() );
	} finally {
		snt_ai_own_call_depth( -1 );
		foreach ( $ours as $f ) {
			remove_filter( $f[0], $f[1], 100 );
		}
	}
}

/** The owner's model with room to think, set as snt_ai_generate_with_constraints() does. */
function sn_note_es_builder( $builder, array $models ) {
	$builder = $builder->using_model_preference( ...$models )->using_max_tokens( SN_NOTE_ES_CEILING );
	$custom  = snt_insights_budget_options( $models )['custom_options'] ?? array();
	$class   = 'WordPress\\AiClient\\Providers\\Models\\DTO\\ModelConfig';
	if ( $custom && class_exists( $class ) ) {
		$config = new $class();
		$config->setCustomOptions( $custom );
		$builder = $builder->using_model_config( $config );
	}
	return $builder;
}
