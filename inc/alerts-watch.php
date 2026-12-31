<?php
/**
 * Signal & Noise Tools: the alerts watch, the agent-readable twin of the alert
 * email. Reads the two options inc/alerts-cron.php writes; sends nothing.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/edge-errors-agent-paths.php'; // snt_edge_agent_path().

/**
 * Watch: ripe while an alert was mailed in the last 24 hours, or the last
 * evaluation fired and its mail did not leave. The agent-readable twin of
 * the email: what fired, when, and whether it was sent. A traffic spike that
 * was mailed stays quiet: the email and the app said it, and nothing needs fixing.
 * So does a cache refresh once a later one covered it (sn_cf_purge_failure()).
 *
 * @param array      $watch The watch row.
 * @param int        $now   Unix time.
 * @param array|null $state Test seam: {sent, last, cache}; without `cache` the failure still stands.
 * @return array{ripe:bool,note:string,key?:string}
 */
function snt_watch_ripe_alerts( $watch, $now, $state = null ) {
	unset( $watch );
	$state  = is_array( $state ) ? $state : array( 'sent' => get_option( SNT_ALERTS_SENT_OPT, array() ), 'last' => get_option( SNT_ALERTS_LAST_OPT, array() ), 'cache' => sn_cf_purge_failure() );
	$last   = (array) $state['last'];
	$mailed = array_keys( array_filter( (array) $state['sent'], static fn( $at ) => (int) $at > (int) $now - DAY_IN_SECONDS ) );
	$quiet  = array_key_exists( 'cache', $state ) && null === $state['cache'] ? '~^(spike|spike_site|cache)\|~' : '~^spike(_site)?\|~';
	$recent = array_values( array_filter( $mailed, static fn( $id ) => ! preg_match( $quiet, (string) $id ) ) );
	$when   = empty( $last['at'] ) ? 'never evaluated' : 'last evaluated ' . gmdate( 'Y-m-d H:i', (int) $last['at'] ) . ' UTC (' . (string) ( $last['state'] ?? '' ) . ')';
	// `key`: the state is what fired, never $when, which moves with every hourly evaluation (inc/watch-remedies.php).
	$key = static function ( array $ids ) {
		$ids = array_map( 'strval', $ids );
		sort( $ids );
		return implode( ',', $ids );
	};
	// The note's form of a key (kind|path|day). A path can come from outside the
	// site, so one of the site's own addresses prints as stored and any other path
	// cleaned; cache holds this plugin's own words there and prints as stored.
	$said = static function ( array $ids ) {
		$path = static fn( $m ) => $m[1] . rtrim( snt_edge_agent_path( $m[2] ), '/' ) . ( str_ends_with( $m[2], '/' ) ? '/' : '' ) . $m[3];
		return implode( ', ', array_map( static fn( $id ) => snt_alerts_clean( preg_replace_callback( '~^(?!cache\|)([^|]*\|)(.+)(\|[^|]*)$~Ds', $path, (string) $id ) ), $ids ) );
	};
	if ( 'read_failed' === ( $last['state'] ?? '' ) ) {
		return array( 'ripe' => true, 'note' => 'NOT evaluated, ' . (string) $last['error'] . '; ' . $when, 'key' => 'read_failed' );
	}
	if ( ! empty( $last['unread'] ) ) {
		// Unread is not clean: a break on that day could not have been seen.
		$days = array();
		foreach ( (array) $last['unread'] as $day => $why ) {
			$days[] = $day . ' ' . $why;
		}
		return array( 'ripe' => true, 'note' => '5xx NOT read for ' . implode( '; ', $days ) . ', so a break on that day cannot be seen; ' . $when, 'key' => 'unread:' . implode( ',', array_keys( (array) $last['unread'] ) ) );
	}
	if ( ! empty( $last['capped'] ) ) {
		$when .= '; the stored 5xx list was full on ' . implode( ', ', (array) $last['capped'] ) . ', so a quieter page may be missing from it';
	}
	if ( ! empty( $last['error'] ) && ! empty( $last['fired'] ) ) {
		return array( 'ripe' => true, 'note' => 'fired but NOT mailed (' . $last['error'] . '): ' . $said( (array) $last['fired'] ) . '; ' . $when, 'key' => 'unmailed:' . $key( (array) $last['fired'] ) );
	}
	if ( $recent ) {
		return array( 'ripe' => true, 'note' => 'mailed in the last 24 hours: ' . $said( array_slice( $recent, 0, 5 ) ) . '; ' . $when, 'key' => 'mailed:' . $key( $recent ) );
	}
	$only = array_filter( array( preg_grep( '~^spike~', $mailed ) ? 'a traffic spike' : '', preg_grep( '~^cache\|~', $mailed ) ? 'a cache refresh that has gone through since' : '' ) );
	return array( 'ripe' => false, 'note' => ( $only ? 'only ' . implode( ' and ', $only ) . ( isset( $only[0], $only[1] ) ? ' were mailed' : ' was mailed' ) : 'nothing mailed' ) . ' in the last 24 hours; ' . $when );
}
