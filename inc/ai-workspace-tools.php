<?php
/**
 * Signal & Noise Tools: a few read-only abilities declare themselves to the
 * Core AI plugin's AI Workspace.
 *
 * AI 1.6.0's Workspace offers its assistant an ability only when the ability
 * says two things about itself (includes/Experiments/AI_Workspace/
 * Tool_Policy.php): its annotations are exactly readonly true, destructive
 * false and open_world false, and it is exposed to the Workspace, on
 * `meta['ai-workspace']['public']` or, failing that, `meta.public`.
 *
 * Our abilities already say readonly and destructive, and spell the third
 * `openWorldHint` (the MCP word). This ONE filter, the shape of
 * sn_mcp_adapter_public_floor(), adds the spelling the AI plugin and the MCP Adapter read, `open_world`, and the
 * Workspace's own key for the short list in inc/ai-workspace-tools-data.php.
 *
 * TRANSLATE, NEVER ASSERT: `open_world` false is written only where the
 * ability's own registration already declares readonly true, destructive
 * false and openWorldHint false. The list cannot make an ability claim more
 * than it claims itself.
 *
 * `meta.public` is left alone on purpose: it means every public channel, and
 * the MCP adapter falls back to it. The Workspace key touches the Workspace
 * only. Our own MCP doors project three fixed annotation keys
 * (sn_mcp_ability_annotations()), so nothing on those doors changes.
 *
 * WHAT THIS DOES TODAY: it declares, and nothing more. AI 1.6.0 ships
 * declaration-based admission switched OFF (`wpai_workspace_tool_admission_
 * enabled`, temporary until WordPress/ai#354), and that switch is site-wide:
 * it admits every plugin's declared abilities, so it is the owner's to turn,
 * not this plugin's. Once it is on, what an admitted ability returns is sent
 * to the model provider, which is why the list is judged on output. The owner's removals in the Abilities Explorer and each
 * ability's own permission check apply after admission either way.
 *
 * The AI plugin absent: the registration is untouched.
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/ai-workspace-tools-data.php';

/**
 * @param mixed  $args Ability registration args.
 * @param string $name Ability name.
 * @return mixed
 */
function snt_ai_workspace_declare( $args, $name ) {
	if ( ! is_array( $args ) || ! array_key_exists( (string) $name, snt_ai_workspace_tools() )
		|| ! class_exists( 'WordPress\\AI\\Experiments\\AI_Workspace\\Tool_Policy' ) ) {
		return $args;
	}
	$said = $args['meta']['annotations'] ?? null;
	if ( ! is_array( $said )
		|| true !== ( $said['readonly'] ?? null )
		|| false !== ( $said['destructive'] ?? null )
		|| false !== ( $said['openWorldHint'] ?? null ) ) {
		return $args;
	}
	$args['meta']['annotations']['open_world'] = false;
	$args['meta']['ai-workspace']['public']    = true;
	return $args;
}
if ( function_exists( 'add_filter' ) ) {
	add_filter( 'wp_register_ability_args', 'snt_ai_workspace_declare', 10, 2 );
}
