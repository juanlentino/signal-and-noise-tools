<?php
/**
 * Test helper: the posts table as the résumé's PDF checks read it, on SQLite.
 *
 * `pages` answers the top-level pages the suite has, each as array( slug,
 * status, password ). `down` is the error a read fails with ('' for a server
 * that is gone and leaves none), or null while the database answers. The table
 * always holds a post, an attachment and a subpage under the same names.
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$GLOBALS['wpdb'] = new class() {
	public $posts      = 'wp_posts';
	public $last_error = '';
	public $down       = null;
	public $pages      = null;
	public function prepare( $sql, $slug ) { return str_replace( '%s', "'$slug'", $sql ); }
	public function get_var( $sql ) {
		$this->last_error = (string) $this->down;
		if ( null !== $this->down ) { return null; }
		$db = new PDO( 'sqlite::memory:' );
		$db->exec( 'CREATE TABLE wp_posts ( post_name TEXT, post_type TEXT, post_parent INT, post_status TEXT, post_password TEXT )' );
		$add = $db->prepare( 'INSERT INTO wp_posts VALUES ( ?, ?, ?, ?, ? )' );
		foreach ( array( 'resume', 'cv' ) as $slug ) {
			foreach ( array( array( 'post', 0 ), array( 'attachment', 0 ), array( 'page', 5 ) ) as $other ) { $add->execute( array( $slug, $other[0], $other[1], 'publish', '' ) ); }
		}
		foreach ( ( $this->pages )() as $p ) { $add->execute( array( $p[0], 'page', 0, $p[1], $p[2] ) ); }
		return $db->query( $sql )->fetchColumn();
	}
};
