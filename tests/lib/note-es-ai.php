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
		do_action( 'wp_ai_client_after_generate_result', new SNT_Test_AI_Event() );
		return is_wp_error( $text ) ? $text : wp_kses_post( $text );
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
	$GLOBALS['w']['checked'][] = array( 'prompt' => $prompt, 'system' => $system, 'feature' => $feature, 'schema' => $schema, 'options' => is_callable( $options ) ? $options( $models ) : $options, 'user' => get_current_user_id() );
	if ( ! str_contains( $prompt, '<en>' ) ) { // The reading of the Spanish alone.
		return ( $GLOBALS['w']['spanish_only'] ?? null ) ? ( $GLOBALS['w']['spanish_only'] )( $prompt ) : '{"corrections":[]}';
	}
	return $GLOBALS['w']['check'] ? ( $GLOBALS['w']['check'] )( $prompt ) : '{"corrections":[]}';
}
require SNT_PATH . 'inc/ai-link-suggest.php'; // snt_ai_parse_verdict_json(), which reads the second reading's answer.
eval( 'namespace WordPress\\AiClient\\Providers\\Models\\DTO; class ModelConfig { public $o; public function setCustomOptions( $o ) { $this->o = $o; } }' );

/** A model that behaves: every value comes back with its tags, in "Spanish". */
function snt_test_spanish( $content ) {
	return preg_replace_callback( '~(<p data-n="\d+"[^>]*>)(.*?)(</p>)~s', static function ( $m ) {
		$out = '';
		foreach ( wp_html_split( $m[2] ) as $k => $t ) { $out .= $k % 2 || ! preg_match( '/\p{L}/u', $t ) ? $t : preg_replace( '/([a-z])(?=[^a-z&;]|$)/u', '$1o', $t ); }
		return $m[1] . $out . $m[3];
	}, $content );
}
$GLOBALS['w']['answer'] = 'snt_test_spanish';
