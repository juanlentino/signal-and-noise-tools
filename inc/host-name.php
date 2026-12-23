<?php
/**
 * Signal & Noise Tools: one spelling of a host name.
 *
 * A host is compared, looked up and pinned by its name, and one host has many
 * spellings: EXAMPLE.com, example.com. and example.com are the same machine.
 * Everything that compares or stores one reads it through these two.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The host in lower case, without the final dot. Pure.
 *
 * @param string|null $host Host as wp_parse_url() returns it.
 * @return string '' for no host.
 */
function sn_host_name( $host ) {
	return rtrim( strtolower( (string) $host ), '.' );
}

/**
 * Whether two hosts are the same site: the same name, with or without a leading
 * www. Scheme and port are not part of the question. Pure.
 *
 * @param string|null $a
 * @param string|null $b
 * @return bool False when either is empty.
 */
function sn_host_same_site( $a, $b ) {
	$bare = static fn( $host ) => (string) preg_replace( '/^www\./', '', sn_host_name( $host ) );
	return '' !== $bare( $a ) && $bare( $a ) === $bare( $b );
}
