<?php
/**
 * Signal & Noise: one call at a time for a value that is read, changed and
 * stored whole.
 *
 * The write door keeps each of its logs in one option, and so do the purge
 * ledger, the owner device lists and the ledgers of AI costs. An edit stores
 * the whole text of a post. The citation inbox counts its claims before it
 * stores one. The queue of the notes in Spanish is one option that Stop and a
 * pass both write, and the step that renames them is done once.
 * Here a call waits for the one before it, then reads the stored value again.
 * The wait is the database's own named lock. It belongs to the connection, so
 * it ends with the request, however the request ends. A save in the editor
 * never asks for the lock of its post.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Run $step alone on one stored value: wait up to five seconds for its lock,
 * and take the value out of the cache, so the step reads what the database
 * holds. The step runs in any case and is told whether the lock is held. The
 * door's logs, the AI costs and the queue of the notes in Spanish are written
 * without it. An edit and the step that renames the notes in Spanish do not
 * write without it. The purge ledger, the device lists and the citation inbox
 * write only when the database gave the lock.
 *
 * @param string|int $key   The value's cache key: an option's name, a post's id.
 * @param string     $group Its cache group: 'options', 'posts' or 'sn_cit'.
 * @param callable   $step  Called once with two answers. The first is false when another call kept the lock past the wait, else true. The second is false also when the database did not answer.
 * @return mixed What $step returns.
 */
function sn_mcp_rw_alone( $key, $group, callable $step ) {
	global $wpdb;
	$answer = '1';
	$lock   = '';
	if ( $wpdb instanceof wpdb ) {
		$lock = 'snt_' . md5( DB_NAME . "|{$wpdb->prefix}|$group|$key" ); // a lock's name is shared by every site on the database server.
		// '0' is "still taken". No answer at all does not stop the step: it reads the stored value again.
		$answer = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', $lock, 5 ) );
	}
	$held = '0' !== $answer;
	try {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $key, $group );
		}
		return $step( $held, (bool) $answer );
	} finally {
		if ( $held && '' !== $lock ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) );
		}
	}
}

/**
 * One of these logs or lists as the database holds it, asked past every cache.
 *
 * A SELECT without an answer is not an empty log: query() returns false for
 * the one and 0 for the other. It is asked up to three times.
 *
 * @param string $option Its option name.
 * @return array|null The stored log, empty when there is none yet. Null without an answer: the log is then left as it is stored.
 */
function sn_mcp_rw_stored_log( $option ) {
	global $wpdb;
	if ( ! $wpdb instanceof wpdb ) {
		return (array) get_option( $option, array() );
	}
	for ( $try = 0; $try < 3; ++$try ) {
		$found = $wpdb->query( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $option ) );
		if ( 0 === $found ) {
			return array();
		}
		if ( $found ) {
			$log     = maybe_unserialize( $wpdb->last_result[0]->option_value );
			$missing = wp_cache_get( 'notoptions', 'options' );
			if ( isset( $missing[ $option ] ) ) {
				wp_cache_delete( 'notoptions', 'options' ); // it is stored after all, so core looks again.
			}
			return is_array( $log ) ? $log : array();
		}
	}
	return null;
}
