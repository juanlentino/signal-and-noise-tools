<?php
/**
 * The posts table the share-card suites ask: the rows in $GLOBALS['__posts'].
 * A read that fails answers false and leaves the rows of an earlier read in
 * last_result, as core's class can.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$GLOBALS['__reads'] = 0;
$GLOBALS['wpdb']    = new class() {
	public $posts       = 'wp_posts';
	public $last_result = array();
	public $down        = false;
	public function query( $sql ) {
		++$GLOBALS['__reads'];
		if ( $this->down ) { return false; }
		preg_match( '/^SELECT ID, post_status, post_password FROM wp_posts WHERE ID IN \(([\d,]+)\)$/', $sql, $m );
		$this->last_result = array_values( array_intersect_key( $GLOBALS['__posts'], array_flip( explode( ',', $m[1] ) ) ) );
		return count( $this->last_result );
	}
};
