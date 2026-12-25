<?php
/**
 * S&N Analytics — kit helpers the chrome painters share.
 *
 * Picks are `go` with `{ key, value }` (the frame's picked() rules). Tables
 * and histograms are the shell's `<os-table>` / `<os-histogram>`, the same
 * parts OpenStation's own Posts window uses.
 *
 * @package SignalNoiseTools
 * @since 13.106.0
 */

namespace SignalNoise\OpenStationHost\Analytics\Painters;

if ( ! defined( 'ABSPATH' ) ) {
	defined( 'OPENSTATION_STANDALONE' ) || exit;
}

/**
 * A control pick: range, class, compare, drill, event_prop, lg_range.
 *
 * @param string $label  Button text.
 * @param string $key    State key.
 * @param string $value  Pick.
 * @param bool   $active Whether this is the current value.
 * @return string
 */
function pick( $label, $key, $value, $active ) {
	return \snt_kit_button(
		(string) $label,
		'go',
		array(
			'variant' => $active ? 'primary' : 'secondary',
			'args'    => array(
				'key'   => (string) $key,
				'value' => (string) $value,
			),
		)
	);
}

/**
 * @param mixed $n Number.
 * @return string
 */
function num( $n ) {
	return function_exists( 'number_format_i18n' ) ? number_format_i18n( (int) $n ) : (string) (int) $n;
}
