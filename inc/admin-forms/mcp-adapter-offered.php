<?php
/**
 * Signal & Noise: how many of this plugin's abilities the core MCP adapter's
 * default server would serve. One read-only number for the adapter card on
 * AI > MCP Clients and its OpenStation twin; it reads, and changes nothing.
 *
 * The adapter decides with McpAbilityExposure::is_public() (0.6.0+): an
 * explicit meta.mcp.public wins, else meta.public, and a malformed meta.mcp
 * is not offered. That rule is called when it is there. When it is not, or
 * it throws, the same meta keys are read here and the line says so.
 *
 * The word for this set is "offered", never "public": the adapter's default
 * transport asks for manage_options on this site (the floor in
 * inc/mcp/mcp-endpoint.php), so only a client that has already signed in as
 * an administrator reaches it.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * PURE: count our abilities the adapter's default server would serve.
 *
 * @param array         $abilities WP_Ability objects, as wp_get_abilities() returns them.
 * @param callable|null $rule      The adapter's rule (WP_Ability -> bool), or null to read the meta keys.
 * @return array{count:int,by:string} by is 'adapter' or 'meta': which rule counted.
 */
function sn_mcp_adapter_offered( array $abilities, $rule = null ) {
	$ours = array_filter(
		$abilities,
		static function ( $ability ) {
			return $ability instanceof \WP_Ability && 1 === preg_match( '#^signal-(and-)?noise/#', $ability->get_name() );
		}
	);
	$meta = static function ( \WP_Ability $ability ) {
		$all = (array) $ability->get_meta();
		$mcp = $all['mcp'] ?? array();
		if ( ! is_array( $mcp ) ) {
			return false;
		}
		return isset( $mcp['public'] ) ? (bool) $mcp['public'] : true === ( $all['public'] ?? false );
	};
	if ( is_callable( $rule ) ) {
		try {
			return array( 'count' => count( array_filter( $ours, $rule ) ), 'by' => 'adapter' );
		} catch ( \Throwable $e ) {
			// The adapter's rule changed shape: a number from the meta keys beats a broken admin page.
			unset( $e );
		}
	}
	return array( 'count' => count( array_filter( $ours, $meta ) ), 'by' => 'meta' );
}

/**
 * The line both twins print. Empty when there is no count (adapter absent).
 *
 * @param array|null $offered From sn_mcp_adapter_offered(), or null. by 'off': the adapter builds no default server.
 * @return string Plain text, unescaped.
 */
function sn_admin_mcp_adapter_offered_line( $offered ) {
	if ( ! is_array( $offered ) || ! isset( $offered['count'] ) ) {
		return '';
	}
	if ( 'off' === ( $offered['by'] ?? '' ) ) {
		return __( 'None of this plugin’s abilities are offered: the adapter’s default server is switched off on this site.', 'signal-and-noise-tools' );
	}
	$count = (int) $offered['count'];
	$what  = 0 === $count
		? __( 'None of this plugin’s abilities are offered by the adapter’s default server to MCP clients that have already signed in as an administrator', 'signal-and-noise-tools' )
		: sprintf(
			/* translators: %d: how many of this plugin's abilities the adapter's default server would serve. */
			_n(
				'%d of this plugin’s abilities is offered by the adapter’s default server to MCP clients that have already signed in as an administrator',
				'%d of this plugin’s abilities are offered by the adapter’s default server to MCP clients that have already signed in as an administrator',
				$count,
				'signal-and-noise-tools'
			),
			$count
		);
	$how   = 'adapter' === ( $offered['by'] ?? '' )
		? __( 'counted by the adapter’s own rule', 'signal-and-noise-tools' )
		: __( 'counted from the same meta keys, because the adapter’s rule could not be called', 'signal-and-noise-tools' );
	return $what . ' (' . $how . ').';
}
