<?php
/**
 * Signal & Noise Tools: `wp sn rights-evidence dry-run <YYYY-MM>`.
 *
 * Prints the canonical payloads a month would carry today, per family, from
 * live sensor and ledger reads. Posts nothing; the function it calls
 * (inc/rights-evidence-dry-run.php) cannot.
 *
 * @package SignalNoiseTools
 * @since 20.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
	WP_CLI::add_command(
		'sn rights-evidence dry-run',
		static function ( $args ) {
			$out = sn_rights_evidence_dry_run( (string) ( $args[0] ?? '' ) );
			foreach ( $out['payloads'] as $family => $canonical ) {
				WP_CLI::line( '# ' . $family );
				WP_CLI::line( (string) wp_json_encode( json_decode( $canonical ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			}
			if ( ! $out['ok'] ) {
				WP_CLI::error( $out['error'] );
			}
			WP_CLI::success( count( $out['payloads'] ) . ' families; nothing was posted.' );
		},
		array(
			'shortdesc' => 'Print the rights-evidence payloads a month would carry today. Posts nothing.',
			'synopsis'  => array(
				array( 'type' => 'positional', 'name' => 'month', 'description' => 'YYYY-MM' ),
			),
		)
	);
}
