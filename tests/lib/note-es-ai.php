<?php
/**
 * The AI side of the suites of the notes in Spanish. NOT a suite.
 *
 * The AI plugin's ability is played in its own order: its length floor, its
 * instruction filter, its builder filter, core's event with the usage, and
 * core's kses over the answer. $GLOBALS['w']['answer'] is the model: a callable
 * that gets the content and returns text or a WP_Error.
 */
class WP_AI_Client_Prompt_Builder {
	public $got = array();
	public function __call( $m, $a ) { $this->got[ $m ] = $a; return $this; }
}
class SNT_Test_AI_Event { public function getResult() { return new class() { public function toText() { return 'x'; } }; } }
class SNT_Test_Ability {
	public function execute( $input ) {
		$w = &$GLOBALS['w'];
		if ( ! current_user_can( 'edit_posts' ) ) { return new WP_Error( 'ability_invalid_permissions', 'no permission' ); }
		if ( strlen( $input['content'] ) < apply_filters( 'wpai_min_content_length', 250, 'content-translation' ) ) { return new WP_Error( 'content_too_short', 'too short' ); }
		$ask = array( 'input' => $input, 'effort' => apply_filters( 'snt_insights_anthropic_effort', 'low' ), 'timeout' => apply_filters( 'wp_ai_client_default_request_timeout', 30 ), 'instruction' => apply_filters( 'wpai_content_translation_system_instruction', 'KEEP THE TAGS.', array() ), 'builder' => apply_filters( 'wpai_content_translation_prompt_builder', new WP_AI_Client_Prompt_Builder(), '', 'Spanish' ), 'depth' => snt_ai_own_call_depth(), 'user' => get_current_user_id() );
		$w['asked'][] = $ask;
		$text = ( $w['answer'] )( $input['content'], count( $w['asked'] ) );
		if ( is_wp_error( $text ) ) { return $text; }
		do_action( 'wp_ai_client_after_generate_result', new SNT_Test_AI_Event() ); // Core's, for an answer.
		return wp_kses_post( $text );
	}
}
function wp_has_ability( $n ) { return 'ai/content-translation' === $n && $GLOBALS['w']['ability']; }
function wp_get_ability( $n ) { return new SNT_Test_Ability(); }

const SN_AI_DEFAULT_MODEL  = 'default-model';
const SN_AI_FALLBACK_MODEL = 'fallback-model';
function snt_insights_budget_options( $list ) { return array( 'custom_options' => array( 'effort' => apply_filters( 'snt_insights_anthropic_effort', 'low' ) ), 'max_tokens' => 8192, 'timeout' => 180 ); }
function snt_ai_own_call_depth( $d = 0 ) { static $n = 0; $n += $d; return $n; }
function snt_ai_spend_this_month() { return $GLOBALS['w']['month']; }
function snt_ai_record_usage( $feature, $model, $result ) { $GLOBALS['w']['usage'][] = array( $feature, $model ); }
function snt_ai_generate_with_constraints( $prompt, $system, $max = 256, $feature = '', $img = '', $mime = '', $options = array(), $schema = array(), &$structured = null ) {
	$models = array( 'm' );
	$GLOBALS['w']['checked'][] = array( 'prompt' => $prompt, 'system' => $system, 'feature' => $feature, 'model' => apply_filters( 'snt_ai_model_preference', SN_AI_DEFAULT_MODEL, $prompt, $system, $feature ), 'schema' => $schema, 'options' => is_callable( $options ) ? $options( $models ) : $options, 'user' => get_current_user_id() );
	$none = static fn() => '{"corrections":[]}';
	$who  = isset( $schema['properties']['items'] ) ? ( $GLOBALS['w']['still'] ?? 'snt_test_same' ) // The check of one edited by hand.
		: ( str_contains( $prompt, '<en>' ) ? ( $GLOBALS['w']['check'] ?: $none ) : ( $GLOBALS['w']['spanish_only'] ?? $none ) ); // The reading beside the English, or of the Spanish alone.
	$text = $who( $prompt );
	if ( ! is_wp_error( $text ) ) { do_action( 'wp_ai_client_after_generate_result', new SNT_Test_AI_Event() ); } // Core's, for an answer.
	return $text;
}
require SNT_PATH . 'inc/ai-link-suggest.php'; // snt_ai_parse_verdict_json(), which reads the second reading's answer.
eval( 'namespace WordPress\\AiClient\\Providers\\Models\\DTO; class ModelConfig { public $o; public function setCustomOptions( $o ) { $this->o = $o; } }' );

/** Every item says the same, but those named: n => its new text, or a verdict. One that says otherwise names a fact, unless its verdict brings its own `differs`. */
function snt_test_same( $prompt, array $not = array() ) {
	preg_match_all( '~<item n="(\d+)"~', $prompt, $m );
	return wp_json_encode( array( 'items' => array_map( static fn( $n ) => ( is_array( $not[ $n ] ?? null ) ? $not[ $n ] : array() ) + array( 'n' => (int) $n, 'differs' => isset( $not[ $n ] ) ? 'a fact / otro' : '', 'is' => isset( $not[ $n ] ) ? 'changed' : 'same', 'text' => $not[ $n ] ?? '' ), $m[1] ) ) );
}

/** A model that behaves: every value comes back with its tags, in "Spanish". */
function snt_test_spanish( $content ) {
	return preg_replace_callback( '~(<p data-n="\d+"[^>]*>)(.*?)(</p>)~s', static function ( $m ) {
		$out = '';
		foreach ( wp_html_split( $m[2] ) as $k => $t ) { $out .= $k % 2 || ! preg_match( '/\p{L}/u', $t ) ? $t : preg_replace( '/([a-z])(?=[^a-z&;]|$)/u', '$1o', $t ); }
		return $m[1] . $out . $m[3];
	}, $content );
}
$GLOBALS['w']['answer'] = 'snt_test_spanish';
