<?php
/**
 * Signal & Noise Tools: the Search Console stats provider class. Loaded only
 * by snt_ai_stats_register_provider() (inc/ai-stats-provider.php), once the
 * Core AI plugin's interface exists. The rules live in snt_ai_stats_queries().
 *
 * @package SignalAndNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Search Console's stored queries, as the AI plugin's stats provider. */
final class SNT_AI_Stats_Provider implements \WordPress\AI\Stats\Stats_Provider_Interface {

	/** {@inheritDoc} */
	public function get_id(): string {
		return 'signal-noise-search-console';
	}

	/** Available when the stored window can answer for the default 30 days. */
	public function is_available(): bool {
		return array() !== $this->get_search_queries( array( 'limit' => 1 ) );
	}

	/** {@inheritDoc} */
	public function get_search_queries( array $args = array() ) {
		return snt_ai_stats_queries(
			function_exists( 'snt_gsc_data' ) ? snt_gsc_data() : null,
			(int) ( $args['limit'] ?? 50 ),
			(int) ( $args['days'] ?? 30 ),
			time()
		);
	}
}
