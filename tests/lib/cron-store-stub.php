<?php
/**
 * WP-Cron as core keeps it, in $GLOBALS['__cron_events']: a list of
 * array( ts, hook, args ). A single event with the hook and args of one less
 * than ten minutes away is refused.
 */
$GLOBALS['__cron_events'] = array();
function wp_schedule_single_event( $ts, $hook, $args = array() ) {
	foreach ( $GLOBALS['__cron_events'] as $e ) {
		if ( $e['hook'] === $hook && $e['args'] === $args && abs( $e['ts'] - $ts ) <= 600 ) {
			return false;
		}
	}
	$GLOBALS['__cron_events'][] = array( 'ts' => $ts, 'hook' => $hook, 'args' => $args );
	return true;
}
function wp_next_scheduled( $hook, $args = array() ) {
	$at = array_column( array_filter( $GLOBALS['__cron_events'], static fn( $e ) => $e['hook'] === $hook && $e['args'] === $args ), 'ts' );
	return $at ? min( $at ) : false;
}
function wp_unschedule_hook( $hook ) {
	$before                   = count( $GLOBALS['__cron_events'] );
	$GLOBALS['__cron_events'] = array_values( array_filter( $GLOBALS['__cron_events'], static fn( $e ) => $e['hook'] !== $hook ) );
	return $before - count( $GLOBALS['__cron_events'] );
}
