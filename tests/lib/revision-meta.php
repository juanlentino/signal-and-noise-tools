<?php
/**
 * Core's metadata API for the suites that stage or restore a revision. Unlike
 * update_post_meta(), it acts on the revision it is given, never on its post.
 * $GLOBALS['__meta_refused'] makes the database refuse the write: true for
 * every one, or the key of a value for the writes that hold it.
 */
function get_metadata( $type, $id, $key = '', $single = false ) {
	return $GLOBALS['__post_meta'][ (int) $id ][ $key ] ?? ( $single ? '' : array() );
}
function update_metadata( $type, $id, $key, $value ) {
	// Core answers false for a value that is already stored, too.
	$refused = $GLOBALS['__meta_refused'] ?? false;
	if ( true === $refused || ( $refused && isset( $value[ $refused ] ) ) || ( $GLOBALS['__post_meta'][ (int) $id ][ $key ] ?? null ) === $value ) {
		return false;
	}
	$GLOBALS['__post_meta'][ (int) $id ][ $key ] = $value;
	return true;
}
