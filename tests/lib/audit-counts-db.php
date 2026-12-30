<?php
/**
 * A database for the audit log's counts: the one statement that raises a count,
 * the prefix read, and nothing else. Rows live in the options array of the test
 * ($GLOBALS[ $store ]), so get_option() sees them too.
 */
trait Audit_Counts_Table {
	public $options    = 'wp_options';
	public $last_error = '';
	public $store      = '__options';
	public $sql        = array();
	public function esc_like( $s ) { return addcslashes( $s, '_%\\' ); }
	public function prepare( $sql, ...$args ) { return vsprintf( str_replace( '%s', "'%s'", $sql ), $args ); }
	/** Rows affected, as MySQL gives them (1 inserted, 2 raised); null for any other statement. */
	public function count_query( $sql ) {
		if ( ! preg_match( "/^INSERT INTO wp_options \(option_name, option_value, autoload\) VALUES \('([^']{1,191})', '1', 'off'\) ON DUPLICATE KEY UPDATE option_value = CAST\( option_value AS UNSIGNED \) \+ 1$/", $sql, $m ) ) {
			return null;
		}
		$this->sql[] = $sql;
		if ( isset( $GLOBALS['__overlap'] ) ) { $other = $GLOBALS['__overlap']; unset( $GLOBALS['__overlap'] ); $other(); } // another request, landing first
		$had                                = isset( $GLOBALS[ $this->store ][ $m[1] ] );
		$GLOBALS[ $this->store ][ $m[1] ] = (string) ( (int) ( $GLOBALS[ $this->store ][ $m[1] ] ?? 0 ) + 1 );
		return $had ? 2 : 1;
	}
	public function get_results( $sql, $output = 'OBJECT' ) {
		if ( ! preg_match( "/^SELECT option_name, option_value FROM wp_options WHERE option_name LIKE '([^']+)%'$/", $sql, $m ) ) { return array(); }
		$rows = array();
		foreach ( $GLOBALS[ $this->store ] ?? array() as $name => $value ) {
			if ( str_starts_with( $name, stripslashes( $m[1] ) ) ) { $rows[] = (object) array( 'option_name' => $name, 'option_value' => (string) $value ); }
		}
		return $rows;
	}
}
class Audit_Counts_DB {
	use Audit_Counts_Table;
	public function query( $sql ) { return $this->count_query( $sql ) ?? 0; }
	public function get_var( $sql = null ) { return null; }
}
