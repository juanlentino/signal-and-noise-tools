<?php
/**
 * Standalone fixture tests for inc/schedule-sync.php (the save_post sync layer).
 *
 * Task 5 of the scheduled-content subsystem: when a post is saved, mirror its
 * signal-noise/scheduled blocks into wp_sn_schedules and (re)arm the boundary
 * cron events. This test exercises the sync handler against:
 *   - the REAL engine accessors (sn_schedule_upsert / _get / _all /
 *     _delete_missing) over the SAME in-memory $wpdb row store the engine test
 *     uses, so the upsert idempotency + delete_missing WHERE contract is
 *     genuinely crossed (a wrong row shape / target_ref linkage FAILS a test,
 *     it does not pass on a canned return);
 *   - an INPUT-AWARE parse_blocks stub returning a controlled block tree in the
 *     real shape (blockName / attrs / innerBlocks), driven per-post via a global;
 *   - WP-Cron as core keeps it (lib/cron-store-stub.php), so the one event the
 *     site holds for its next boundary is asserted.
 *
 * Run: php tests/schedule-sync.php
 *
 * @since plugin v6.40.0
 */

// SECURITY: Prevent web access. Test fixture, not a runtime module. CLI / WP-CLI
// only, mirroring tests/schedule-engine.php.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}

define( 'ABSPATH', '/' );
// Skip the schedule-block init hooks if that file is ever pulled in transitively.
define( 'SN_SCHEDULE_BLOCK_TEST', true );
// Skip the sync save_post add_action at file load so requiring the module here
// does not register a live WP hook against our stubbed add_action.
define( 'SN_SCHEDULE_SYNC_TEST', true );

// wpdb output-type constants (WP defines these in wp-db.php).
if ( ! defined( 'OBJECT' ) )   { define( 'OBJECT', 'OBJECT' ); }
if ( ! defined( 'OBJECT_K' ) ) { define( 'OBJECT_K', 'OBJECT_K' ); }
if ( ! defined( 'ARRAY_A' ) )  { define( 'ARRAY_A', 'ARRAY_A' ); }
if ( ! defined( 'ARRAY_N' ) )  { define( 'ARRAY_N', 'ARRAY_N' ); }

// ─── WP function stubs ────────────────────────────────────────────────
// Engine-side stubs (mirror tests/schedule-engine.php).
if ( ! function_exists( 'add_action' ) )    { function add_action( $h, $c = null, $p = 10, $a = 1 ) { $GLOBALS['__test_actions'][ $h ][] = array( $c, $a ); } }
if ( ! function_exists( 'add_filter' ) )    { function add_filter( $h, $c = null, $p = 10, $a = 1 ) {} }
if ( ! function_exists( 'get_option' ) )    { function get_option( $k, $d = false ) { return $GLOBALS['__test_options'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = false ) { $GLOBALS['__test_options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'dbDelta' ) )       { function dbDelta( $sql ) { $GLOBALS['__test_dbdelta'][] = $sql; return array(); } }
if ( ! function_exists( '__' ) )            { function __( $t, $d = null ) { return $t; } }
if ( ! defined( 'MINUTE_IN_SECONDS' ) )     { define( 'MINUTE_IN_SECONDS', 60 ); }

// Sync-side stubs. All record-only or input-aware; values are driven by the
// globals the test sets per case so the same handler is exercised under
// guard-pass and guard-fail conditions without re-requiring the module.
if ( ! function_exists( 'wp_is_post_autosave' ) ) {
	function wp_is_post_autosave( $post_id ) { return ! empty( $GLOBALS['__test_is_autosave'] ); }
}
if ( ! function_exists( 'wp_is_post_revision' ) ) {
	function wp_is_post_revision( $post_id ) { return ! empty( $GLOBALS['__test_is_revision'] ); }
}
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap, ...$args ) {
		// Default-allow; a case sets __test_can = false to exercise the cap bail.
		return ! isset( $GLOBALS['__test_can'] ) || (bool) $GLOBALS['__test_can'];
	}
}
if ( ! function_exists( 'get_permalink' ) ) {
	function get_permalink( $post_id ) { return 'https://example.com/?p=' . (int) $post_id; }
}
function get_post_status( $id = null ) { return 'draft'; } // the enclosures of an opened block: tests/schedule-fire.php and tests/schedule-enclosures.php.
// Fallback fetch path: every test passes $post explicitly, so this is only a
// guard against an undefined-function fatal if a future one-arg call hits it.
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $post_id ) { return $GLOBALS['__test_posts'][ (int) $post_id ] ?? null; }
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $flags = 0, $depth = 512 ) { return json_encode( $data, $flags, $depth ); }
}
if ( ! function_exists( 'parse_blocks' ) ) {
	// INPUT-AWARE: keyed on the post_content string the handler passes in, so a
	// handler that fails to read $post->post_content (or reads the wrong field)
	// gets an empty tree and writes no rows: a real divergence, not a free pass.
	function parse_blocks( $content ) {
		return $GLOBALS['__test_blocks'][ $content ] ?? array();
	}
}
// UTC now: before every date below, unless a case moves it.
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type, $gmt = 0 ) { return $GLOBALS['__now']; }
}

require_once __DIR__ . '/lib/cron-store-stub.php';

$GLOBALS['__test_options']   = array();
$GLOBALS['__test_dbdelta']   = array();
$GLOBALS['__test_blocks']    = array();

/**
 * In-memory wpdb stub: the SAME genuine row store as tests/schedule-engine.php.
 * insert/update/get_row/get_results/get_var/query parse the engine's exact
 * query shapes, so the real accessors operate on real rows and a divergent
 * WHERE / row shape FAILS a test rather than passing on a canned value.
 */
class SS_Stub_wpdb {
	public $prefix     = 'wp_';
	public $posts      = 'wp_posts';
	public $deletes    = 0;
	public $last_error = '';
	public $insert_id  = 0;
	public $rows       = array();
	private $auto_id   = 1;

	public function get_charset_collate() {
		return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$i = 0;
		return preg_replace_callback(
			'/%[sdf]/',
			function ( $m ) use ( &$i, $args ) {
				$a = $args[ $i ] ?? '';
				++$i;
				switch ( $m[0] ) {
					case '%d':
						return (string) (int) $a;
					case '%f':
						return (string) (float) $a;
					default:
						return "'" . addslashes( (string) $a ) . "'";
				}
			},
			$query
		);
	}

	public function insert( $table, $row, $formats = null ) {
		if ( ! isset( $this->rows[ $table ] ) ) {
			$this->rows[ $table ] = array();
		}
		$id     = $this->auto_id++;
		$stored = array_merge( array( 'id' => $id ), $row );
		$this->rows[ $table ][] = $stored;
		$this->insert_id = $id;
		return 1;
	}

	public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
		if ( ! isset( $this->rows[ $table ] ) ) {
			return 0;
		}
		$n = 0;
		foreach ( $this->rows[ $table ] as &$r ) {
			$match = true;
			foreach ( $where as $col => $val ) {
				if ( ! isset( $r[ $col ] ) || (string) $r[ $col ] !== (string) $val ) {
					$match = false;
					break;
				}
			}
			if ( $match ) {
				foreach ( $data as $col => $val ) {
					$r[ $col ] = $val;
				}
				++$n;
			}
		}
		unset( $r );
		return $n;
	}

	public function get_row( $query, $output = OBJECT ) {
		$rows = $this->select_rows( $query );
		if ( empty( $rows ) ) {
			return null;
		}
		$row = $rows[0];
		return ARRAY_A === $output ? $row : (object) $row;
	}

	public function get_results( $query, $output = OBJECT ) {
		$rows = $this->select_rows( $query );
		if ( ARRAY_A === $output ) {
			return $rows;
		}
		return array_map( function ( $r ) { return (object) $r; }, $rows );
	}

	public function get_var( $query ) {
		$rows = $this->select_rows( $query );
		if ( empty( $rows ) ) {
			return null;
		}
		$first = $rows[0];
		return isset( $first['id'] ) ? $first['id'] : reset( $first );
	}

	private function select_rows( $query ) {
		if ( ! preg_match( '/FROM\s+(\S+)/i', $query, $tm ) ) {
			return array();
		}
		$table = $tm[1];
		$rows  = isset( $this->rows[ $table ] ) ? $this->rows[ $table ] : array();

		if ( preg_match( '/WHERE\s+id\s*=\s*(\d+)/i', $query, $im ) ) {
			$id   = (int) $im[1];
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $id ) {
				return (int) $r['id'] === $id;
			} ) );
		} elseif ( preg_match( "/WHERE\s+schedule_id\s*=\s*'([^']*)'\s+AND\s+target_ref\s*=\s*'([^']*)'/i", $query, $cm ) ) {
			// Composite upsert lookup: schedule_id AND target_ref. Matched before
			// the schedule_id-only branch so the same schedule_id on two posts
			// resolves to two distinct rows (the cross-post collision fix).
			$sid  = $cm[1];
			$ref  = $cm[2];
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $sid, $ref ) {
				return (string) $r['schedule_id'] === $sid
					&& (string) ( $r['target_ref'] ?? '' ) === $ref;
			} ) );
		} elseif ( preg_match( "/WHERE\s+schedule_id\s*=\s*'([^']*)'/i", $query, $sm ) ) {
			$sid  = $sm[1];
			$rows = array_values( array_filter( $rows, function ( $r ) use ( $sid ) {
				return (string) $r['schedule_id'] === $sid;
			} ) );
		}

		if ( preg_match( '/ORDER BY id ASC/i', $query ) ) {
			usort( $rows, function ( $a, $b ) { return (int) $a['id'] - (int) $b['id']; } );
		}
		if ( preg_match( '/LIMIT (\d+)/i', $query, $lm ) ) {
			$rows = array_slice( $rows, 0, (int) $lm[1] );
		}
		return $rows;
	}

	public function query( $query ) {
		++$this->deletes;
		// The sweep: fragment rows whose post has none of the statuses named.
		if ( preg_match( "/DELETE FROM (\S+)\s+WHERE target_type = 'fragment' AND CAST\( target_ref AS UNSIGNED \) NOT IN \( SELECT ID FROM wp_posts WHERE post_status IN \(([^)]*)\) \)/", $query, $m ) ) {
			preg_match_all( "/'([^']*)'/", $m[2], $in );
			$this->rows[ $m[1] ] = array_values( array_filter( $this->rows[ $m[1] ] ?? array(), static fn( $r ) => 'fragment' !== $r['target_type'] || in_array( $GLOBALS['__test_status'][ (int) $r['target_ref'] ] ?? '', $in[1], true ) ) );
			return 1;
		}
		if ( 0 !== strpos( $query, 'DELETE FROM' ) ) {
			return false;
		}
		if ( ! preg_match( '/DELETE FROM\s+(\S+)/i', $query, $tm ) ) {
			return false;
		}
		$table = $tm[1];
		if ( ! isset( $this->rows[ $table ] ) ) {
			return 0;
		}
		$before = count( $this->rows[ $table ] );

		if ( preg_match( '/WHERE\s+id\s*=\s*(\d+)/i', $query, $im ) ) {
			$id = (int) $im[1];
			$this->rows[ $table ] = array_values( array_filter( $this->rows[ $table ], function ( $r ) use ( $id ) {
				return (int) $r['id'] !== $id;
			} ) );
			return $before - count( $this->rows[ $table ] );
		}

		if ( preg_match( "/target_type = '([^']*)'\s+AND\s+target_ref = '([^']*)'/i", $query, $m ) ) {
			$type = $m[1];
			$ref  = $m[2];
			$keep = array();
			if ( preg_match( '/schedule_id NOT IN \(([^)]*)\)/i', $query, $km ) ) {
				preg_match_all( "/'([^']*)'/", $km[1], $qm );
				$keep = $qm[1];
			}
			$has_not_in = (bool) preg_match( '/NOT IN/i', $query );
			$this->rows[ $table ] = array_values( array_filter(
				$this->rows[ $table ],
				function ( $r ) use ( $type, $ref, $keep, $has_not_in ) {
					$is_target = (string) $r['target_type'] === $type
						&& (string) $r['target_ref'] === $ref;
					if ( ! $is_target ) {
						return true;
					}
					if ( ! $has_not_in ) {
						return false;
					}
					return in_array( (string) $r['schedule_id'], $keep, true );
				}
			) );
			return $before - count( $this->rows[ $table ] );
		}

		return 0;
	}
}

$GLOBALS['wpdb'] = new SS_Stub_wpdb();
// Pretend the install already ran so maybe_install short-circuits on require.
$GLOBALS['__test_options']['sn_schedules_db_version'] = '1';

require_once __DIR__ . '/../inc/schedule-engine.php';
require_once __DIR__ . '/../inc/schedule-sync.php';

// ─── Harness ──────────────────────────────────────────────────────────
$pass = 0;
$fail = 0;
function ok( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) {
		++$pass;
		echo "PASS: $msg\n";
	} else {
		++$fail;
		echo "FAIL: $msg\n";
	}
}

/**
 * Build a sn/scheduled block node in the real parse_blocks shape.
 */
function ss_block( $schedule_id, $from = '', $until = '', $inner = array() ) {
	return array(
		'blockName'   => 'signal-noise/scheduled',
		'attrs'       => array(
			'scheduleId' => $schedule_id,
			'from'       => $from,
			'until'      => $until,
		),
		'innerBlocks' => $inner,
		'innerHTML'   => '',
	);
}

/**
 * Build a generic (non-scheduled) wrapper block carrying inner blocks.
 */
function ss_wrap( $name, $inner ) {
	return array(
		'blockName'   => $name,
		'attrs'       => array(),
		'innerBlocks' => $inner,
		'innerHTML'   => '',
	);
}

/**
 * A minimal $post object: only the fields the handler reads (ID, post_content,
 * post_status). The handler is passed ($post_id, $post).
 */
function ss_post( $id, $content, $status = 'publish' ) {
	$GLOBALS['__test_status'][ $id ] = $status;
	return (object) array(
		'ID'           => $id,
		'post_content' => $content,
		'post_status'  => $status,
	);
}

/** Reset all per-case recorders + guard flags. */
function ss_reset() {
	$GLOBALS['__test_blocks']    = array();
	$GLOBALS['__cron_events']    = array();
	unset( $GLOBALS['__test_is_autosave'], $GLOBALS['__test_is_revision'], $GLOBALS['__test_can'] );
}

/** The events the site holds for its boundaries, as dates. */
function ss_events() {
	return array_map( static fn( $e ) => gmdate( 'Y-m-d H:i:s', $e['ts'] ) . ( array() === $e['args'] ? '' : ' with args' ), array_values( array_filter( $GLOBALS['__cron_events'], static fn( $e ) => 'sn_schedule_fire' === $e['hook'] ) ) );
}

/** Rows in the schedules table for a given post id (target_ref linkage). */
function ss_rows_for( $post_id ) {
	$out = array();
	foreach ( sn_schedule_all() as $r ) {
		if ( (string) $r['target_ref'] === (string) $post_id && 'fragment' === $r['target_type'] ) {
			$out[] = $r;
		}
	}
	return $out;
}

$table = $GLOBALS['wpdb']->prefix . 'sn_schedules';

echo "schedule-sync: save_post mirror + the next boundary's event\n\n";

// ─── Group: two blocks mirror into two rows ───────────────────────────
echo "Group: two scheduled blocks -> two rows\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$content = 'POST-100-CONTENT';
$GLOBALS['__test_blocks'][ $content ] = array(
	ss_block( 'uuid-a', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'uuid-b', '2026-09-01T12:30:00', '' ),
);
sn_schedule_sync_post( 100, ss_post( 100, $content ) );

$rows = ss_rows_for( 100 );
ok( count( $rows ) === 2, 'two blocks -> exactly two fragment rows for the post' );

$by_sid = array();
foreach ( $rows as $r ) {
	$by_sid[ $r['schedule_id'] ] = $r;
}
ok( isset( $by_sid['uuid-a'], $by_sid['uuid-b'] ), 'rows carry the right schedule_ids' );
ok( $by_sid['uuid-a']['target_ref'] === '100', 'target_ref is the post id as a string (delete_missing linkage)' );
ok( $by_sid['uuid-a']['target_type'] === 'fragment', 'target_type is fragment' );
ok( $by_sid['uuid-a']['action'] === 'reveal', 'action is reveal' );
ok( $by_sid['uuid-a']['status'] === 'queued', 'status is queued' );
ok( $by_sid['uuid-a']['starts_at'] === '2026-07-01 00:00:00', 'from normalized to MySQL UTC DATETIME' );
ok( $by_sid['uuid-a']['ends_at'] === '2026-08-01 00:00:00', 'until normalized to MySQL UTC DATETIME' );
ok( $by_sid['uuid-a']['purge_urls'] === wp_json_encode( array( get_permalink( 100 ) ) ), 'purge_urls is the JSON permalink array' );
ok( $by_sid['uuid-b']['starts_at'] === '2026-09-01 12:30:00', 'block with only from: starts_at set' );
ok( $by_sid['uuid-b']['ends_at'] === null, 'block with only from: ends_at is NULL' );

// Normalization sanity: the stored UTC string parses back to the same instant
// the gate would parse, proving sync + gate agree on the instant.
ok(
	strtotime( $by_sid['uuid-a']['starts_at'] . ' UTC' ) === strtotime( '2026-07-01T00:00:00 UTC' ),
	'normalized starts_at parses to the same UTC instant as the raw block value'
);

// ─── Group: a save after a boundary ───────────────────────────────────
echo "\nGroup: a save after a boundary has passed\n";
$GLOBALS['wpdb']->rows[ $table ] = array();
$windows = array(
	ss_block( 'open', '2026-07-01T00:00:00', '2026-09-01T00:00:00' ),
	ss_block( 'over', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'later', '2026-08-15T00:00:01', '' ),
	ss_block( 'until', '', '2026-09-01T00:00:00' ),
);
$GLOBALS['__now'] = strtotime( '2026-08-15 00:00:00 UTC' );
foreach ( array( 'the first save', 'the next one' ) as $n => $which ) {
	ss_reset();
	$GLOBALS['__test_blocks']['POST-150'] = $windows;
	sn_schedule_sync_post( 150, ss_post( 150, 'POST-150', 0 === $n ? 'publish' : 'private' ) );
	ok( array( 'open' => 'active', 'over' => 'done', 'later' => 'queued', 'until' => 'active' ) === array_column( ss_rows_for( 150 ), 'status', 'schedule_id' ), "$which records where each window is now" );
	ok( array( '2026-08-15 00:00:01' ) === ss_events(), 'and the site holds one event, for the next boundary still to come' );
}
sn_schedule_upsert( array( 'schedule_id' => 'open', 'target_ref' => '151', 'status' => 'error' ) ); // the same block, copied into another post.
sn_schedule_sync_post( 150, ss_post( 150, 'POST-150' ) );
ok( 'active' === array_column( ss_rows_for( 150 ), 'status', 'schedule_id' )['open'], 'a purge refused for another post says nothing about this one' );
foreach ( $GLOBALS['wpdb']->rows[ $table ] as $i => $row ) { $GLOBALS['wpdb']->rows[ $table ][ $i ]['status'] = 'error'; }
sn_schedule_sync_post( 150, ss_post( 150, 'POST-150' ) );
ok( array( 'open' => 'error', 'over' => 'error', 'later' => 'queued', 'until' => 'error' ) === array_column( ss_rows_for( 150 ), 'status', 'schedule_id' ), 'a boundary whose purge was refused stays on the list the tick tries again' );
$GLOBALS['wpdb']->rows[ $table ] = array_values( array_filter( $GLOBALS['wpdb']->rows[ $table ], static fn( $r ) => ! in_array( (string) $r['target_ref'], array( '150', '151' ), true ) ) );
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );

// ─── Group: a save between a boundary and the next check ──────────────
echo "\nGroup: a save between a boundary and the next check\n";
function sn_schedule_purge_memo_reset() {}
/** Cloudflare's answer to a boundary's purge. */
function sn_schedule_fire_purge( array $row ) { $GLOBALS['__purged'][] = $row['schedule_id']; return $GLOBALS['__edge']; }
$check = static function ( $edge, $minutes = 5 ) {
	$GLOBALS['__now']   += 60 * $minutes;
	$GLOBALS['__edge']   = $edge;
	$GLOBALS['__purged'] = array();
	sn_schedule_reconcile();
	return $GLOBALS['__purged'];
};
$save = static fn() => sn_schedule_sync_post( 160, ss_post( 160, 'POST-160' ) );
$GLOBALS['wpdb']->rows[ $table ]      = array();
$GLOBALS['__test_blocks']['POST-160'] = array(
	ss_block( 'opens', '2026-08-15T00:00:00', '2026-09-01T00:00:00' ),
	ss_block( 'closes', '2026-07-01T00:00:00', '2026-08-15T00:00:00' ),
	ss_block( 'both', '2026-08-15T00:00:00', '2026-08-15T00:01:00' ),
	ss_block( 'open', '2026-07-01T00:00:00', '2026-09-01T00:00:00' ),
	ss_block( 'over', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
);
$GLOBALS['__now'] = strtotime( '2026-08-14 12:00:00 UTC' );
$save();
$GLOBALS['__now'] = strtotime( '2026-08-15 00:02:00 UTC' );
$save();
ok( array( 'opens', 'closes', 'both' ) === $check( false, 2 ), 'the check purges for each boundary that passed, and for no other window' );
$save();
ok( array( 'opens', 'closes', 'both' ) === $check( true ), 'refused, each is tried again at the next check, whatever is saved between' );
$save();
ok( array() === $check( true ) && array( 'opens' => 'active', 'closes' => 'done', 'both' => 'done', 'open' => 'active', 'over' => 'done' ) === array_column( ss_rows_for( 160 ), 'status', 'schedule_id' ), 'purged, it is over: a later save has nothing to send again' );
$GLOBALS['__test_blocks']['POST-160'] = array( ss_block( 'closes', '2026-07-01T00:00:00', '2026-10-01T00:00:00' ), ss_block( 'opens', '2026-09-15T00:00:00', '' ) );
$save();
ok( array( 'opens' => 'queued', 'closes' => 'active' ) === array_column( ss_rows_for( 160 ), 'status', 'schedule_id' ), 'a window whose dates are moved starts again from where it is now' );
foreach ( array( 'for good' => '', 'until its end' => '2026-10-01T00:00:00' ) as $open => $until ) {
	foreach ( array( '2026-09-15T00:00:00', '' ) as $from ) {
		$GLOBALS['__test_blocks']['POST-160'] = array( ss_block( $open, $from, $until ) );
		$save();
	}
	ok( array( $open ) === $check( true ) && array() === $check( true ) && array( $open => 'active' ) === array_column( ss_rows_for( 160 ), 'status', 'schedule_id' ), "a block waiting for its start, saved with no start date, is open $open: the next check purges once and it is active" );
}
$GLOBALS['wpdb']->rows[ $table ] = array();
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );
sn_schedule_sync_post( 100, ss_post( 100, $content ) );

// ─── Group: idempotent re-save ────────────────────────────────────────
echo "\nGroup: idempotent re-save (same blocks)\n";
ss_reset();
$GLOBALS['__test_blocks'][ $content ] = array(
	ss_block( 'uuid-a', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'uuid-b', '2026-09-01T12:30:00', '' ),
);
sn_schedule_sync_post( 100, ss_post( 100, $content ) );
ok( count( ss_rows_for( 100 ) ) === 2, 're-saving the same two blocks still yields exactly two rows (no dupes)' );

// ─── Group: remove a block -> its row and its event go ────────────────
echo "\nGroup: remove a block -> its row and its event go\n";
ss_reset();
$GLOBALS['__test_blocks'][ $content ] = array(
	ss_block( 'uuid-a', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'uuid-b', '2026-09-01T12:30:00', '' ),
);
$GLOBALS['__now'] = strtotime( '2026-08-15 00:00:00 UTC' ); // uuid-b opens next.
sn_schedule_sync_post( 100, ss_post( 100, $content ) );
ok( array( '2026-09-01 12:30:00' ) === ss_events(), 'precondition: the next boundary is uuid-b\'s' );

$GLOBALS['__test_blocks'][ $content ] = array(
	ss_block( 'uuid-a', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
);
sn_schedule_sync_post( 100, ss_post( 100, $content ) );

$rows_after = ss_rows_for( 100 );
$sids_after = array_map( function ( $r ) { return $r['schedule_id']; }, $rows_after );
ok( count( $rows_after ) === 1, 'after removing uuid-b: one row remains' );
ok( in_array( 'uuid-a', $sids_after, true ) && ! in_array( 'uuid-b', $sids_after, true ), 'uuid-a kept, uuid-b swept by delete_missing' );

ok( array() === ss_events(), 'and its event is gone: nothing is left to come' );
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );

// ─── Group: nested scheduled block is found (recursive walk) ──────────
echo "\nGroup: nested scheduled block (recursive walk)\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$nested = 'POST-200-NESTED';
$GLOBALS['__test_blocks'][ $nested ] = array(
	ss_wrap( 'core/group', array(
		ss_wrap( 'core/columns', array(
			ss_block( 'deep-1', '2026-10-01T00:00:00', '' ),
		) ),
	) ),
	ss_block( 'top-1', '', '2026-11-01T00:00:00' ),
);
sn_schedule_sync_post( 200, ss_post( 200, $nested ) );
$rows200 = ss_rows_for( 200 );
$sids200 = array_map( function ( $r ) { return $r['schedule_id']; }, $rows200 );
sort( $sids200 );
ok( count( $rows200 ) === 2, 'nested + top-level scheduled blocks -> two rows' );
ok( $sids200 === array( 'deep-1', 'top-1' ), 'the deeply-nested block was found by the recursive walk' );

// ─── Group: empty scheduleId is skipped ───────────────────────────────
echo "\nGroup: empty scheduleId is skipped (no anonymous row)\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$mixed = 'POST-300-MIXED';
$GLOBALS['__test_blocks'][ $mixed ] = array(
	ss_block( '', '2026-07-01T00:00:00', '' ),         // uninitialized: skip
	ss_block( 'real-1', '2026-07-02T00:00:00', '' ),   // valid: keep
);
sn_schedule_sync_post( 300, ss_post( 300, $mixed ) );
$rows300 = ss_rows_for( 300 );
ok( count( $rows300 ) === 1, 'block with empty scheduleId produces no row' );
ok( $rows300[0]['schedule_id'] === 'real-1', 'only the initialized block is mirrored' );

// ─── Group: one event for the whole site ──────────────────────────────
echo "\nGroup: one event for the whole site, at the next boundary\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$GLOBALS['__test_blocks']['POST-400'] = array(
	ss_block( 'both', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'startonly', '2026-09-01T00:00:00', '' ),
);
$GLOBALS['__test_blocks']['POST-401'] = array( ss_block( 'sooner', '', '2026-06-20T00:00:00' ) );
// What the plugin armed before: two events for each block.
foreach ( array( array( 7, 'start' ), array( 7, 'end' ), array( 9 ) ) as $n => $args ) { wp_schedule_single_event( 1900000000 + 4000 * $n, 'sn_schedule_fire', $args ); }
wp_schedule_single_event( 1900000000, 'another_hook', array( 7 ) );
sn_schedule_sync_post( 400, ss_post( 400, 'POST-400' ) );
ok( array( '2026-07-01 00:00:00' ) === ss_events(), 'a save leaves one event, with no args, at the soonest boundary; those armed per block are gone' );
sn_schedule_sync_post( 401, ss_post( 401, 'POST-401' ) );
ok( array( '2026-06-20 00:00:00' ) === ss_events(), 'a sooner boundary on another post moves it' );
$held = $GLOBALS['__cron_events'];
sn_schedule_sync_post( 400, ss_post( 400, 'POST-400' ) );
ok( $held === $GLOBALS['__cron_events'] && 2 === count( $held ), 'a save that changes nothing leaves it, and never touches another hook' );
$GLOBALS['__now'] = strtotime( '2026-06-20 00:00:30 UTC' ); // the event is due and WP-Cron has not run it yet.
sn_schedule_sync_post( 400, ss_post( 400, 'POST-400' ) );
ok( array( '2026-06-20 00:00:00' ) === ss_events(), 'an event that is due stays for WP-Cron to run' );
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );
$listed = $GLOBALS['wpdb']->rows[ $table ];
$GLOBALS['wpdb']->rows[ $table ] = array(); // a read that failed returns no row, and leaves its reason.
$GLOBALS['wpdb']->last_error     = 'Lost connection';
sn_schedule_arm_next( $GLOBALS['__now'] );
ok( array( '2026-06-20 00:00:00' ) === ss_events(), 'and a list that could not be read changes no event' );
$GLOBALS['wpdb']->last_error     = '';
$GLOBALS['wpdb']->rows[ $table ] = $listed;
$deletes = $GLOBALS['wpdb']->deletes;
sn_schedule_sync_post( 402, ss_post( 402, 'no blocks' ) );
ok( 1 === $GLOBALS['wpdb']->deletes - $deletes && $held === $GLOBALS['__cron_events'], 'a post with no Scheduled block costs one query' );

// ─── Group: which posts, and how many blocks ──────────────────────────
echo "\nGroup: which posts are listed, and how many blocks\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$GLOBALS['__test_blocks']['POST-410'] = array( ss_block( 'x', '2026-07-01T00:00:00', '' ) );
foreach ( array( 'draft' => 0, 'pending' => 0, 'publish' => 1, 'trash' => 0, 'future' => 1, 'draft again' => 0, 'private' => 1, 'auto-draft' => 0 ) as $status => $n ) {
	sn_schedule_sync_post( 410, ss_post( 410, 'POST-410', str_replace( ' again', '', $status ) ) );
	ok( $n === count( ss_rows_for( 410 ) ) && $n === count( ss_events() ), ( $n ? 'listed: ' : 'not listed, and no event: ' ) . $status );
}
$many = static fn( $n, $name, $from = '2026-07-01T00:00:00' ) => array_map( static fn( $i ) => ss_block( "$name-$i", $from, '' ), range( 1, $n ) );
$GLOBALS['__test_blocks']['POST-411'] = array_merge( $many( 60, 'm' ), array( ss_block( 'm-1', '2026-07-02T00:00:00', '' ) ) );
sn_schedule_sync_post( 411, ss_post( 411, 'POST-411' ) );
ok( 50 === SN_SCHEDULE_MAX_PER_POST && array_map( static fn( $i ) => "m-$i", range( 1, 50 ) ) === array_column( ss_rows_for( 411 ), 'schedule_id' ), 'the first 50 blocks of a post are listed' );
ok( '2026-07-02 00:00:00' === ss_rows_for( 411 )[0]['starts_at'], 'an id used twice in a post is one row, with the dates of the last' );
$GLOBALS['wpdb']->rows[ $table ] = array();
foreach ( range( 1, 998 ) as $i ) { $GLOBALS['wpdb']->insert( $table, array( 'schedule_id' => "f-$i", 'target_type' => 'fragment', 'target_ref' => '5000', 'starts_at' => '2027-01-01 00:00:00', 'ends_at' => null, 'status' => 'queued' ) ); }
$GLOBALS['__test_blocks']['POST-412'] = $many( 5, 'n' );
sn_schedule_sync_post( 412, ss_post( 412, 'POST-412' ) );
ok( 1000 === SN_SCHEDULE_MAX_ROWS && 1000 === count( sn_schedule_all() ) && array( 'n-1', 'n-2' ) === array_column( ss_rows_for( 412 ), 'schedule_id' ), 'the list holds 1,000 blocks: two of five find room' );
$GLOBALS['__test_blocks']['POST-412'] = array_merge( $many( 1, 'o' ), $many( 1, 'n', '2026-07-09T00:00:00' ) );
sn_schedule_sync_post( 412, ss_post( 412, 'POST-412' ) );
ok( array( 'n-1' => '2026-07-09 00:00:00', 'o-1' => '2026-07-01 00:00:00' ) === array_column( ss_rows_for( 412 ), 'starts_at', 'schedule_id' ), 'a block already listed keeps its place and takes its new dates; one that left makes room' );

echo "\nGroup: the check every five minutes\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$GLOBALS['__test_status'] = array( 1 => 'publish', 2 => 'draft', 3 => 'future', 5 => 'trash', 6 => 'private' ); // post 4 is gone.
foreach ( range( 1, 6 ) as $i ) { sn_schedule_upsert( array( 'schedule_id' => "r-$i", 'target_ref' => (string) $i, 'starts_at' => "2026-07-0$i 00:00:00" ) ); }
sn_schedule_upsert( array( 'target_type' => 'page', 'target_ref' => '2', 'starts_at' => '2026-07-20 00:00:00' ) );
$GLOBALS['__now'] = strtotime( '2026-07-01 00:00:00 UTC' );
$GLOBALS['__edge'] = true;
sn_schedule_reconcile();
ok( array( '1', '3', '6', '2' ) === array_column( sn_schedule_all(), 'target_ref' ), 'takes the blocks of posts that are not published, scheduled or private off the list, and nothing else' );
ok( 'active' === ss_rows_for( 1 )[0]['status'] && array( '2026-07-03 00:00:00' ) === ss_events(), 'runs the boundary that is due and arms the next one' );
ok( array( array( 'sn_schedule_reconcile', 0 ) ) === $GLOBALS['__test_actions']['sn_schedule_fire'], 'and it is what the event runs, whatever args an older one carries' );
$GLOBALS['__now'] = strtotime( '2026-06-01 00:00:00 UTC' );

// ─── Group: guards (autosave / revision / missing-cap) ────────────────
echo "\nGroup: guards short-circuit (no rows, no events)\n";

// Autosave.
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();
$g = 'POST-500-GUARD';
$GLOBALS['__test_blocks'][ $g ] = array( ss_block( 'g-1', '2026-07-01T00:00:00', '' ) );
$GLOBALS['__test_is_autosave']  = true;
sn_schedule_sync_post( 500, ss_post( 500, $g ) );
ok( count( ss_rows_for( 500 ) ) === 0, 'autosave: no rows written' );
ok( array() === ss_events(), 'autosave: no events scheduled' );

// Revision.
ss_reset();
$GLOBALS['__test_blocks'][ $g ] = array( ss_block( 'g-1', '2026-07-01T00:00:00', '' ) );
$GLOBALS['__test_is_revision']  = true;
sn_schedule_sync_post( 500, ss_post( 500, $g ) );
ok( count( ss_rows_for( 500 ) ) === 0, 'revision: no rows written' );
ok( array() === ss_events(), 'revision: no events scheduled' );

// Missing capability.
ss_reset();
$GLOBALS['__test_blocks'][ $g ] = array( ss_block( 'g-1', '2026-07-01T00:00:00', '' ) );
$GLOBALS['__test_can']          = false;
sn_schedule_sync_post( 500, ss_post( 500, $g ) );
ok( count( ss_rows_for( 500 ) ) === 0, 'missing cap: no rows written' );
ok( array() === ss_events(), 'missing cap: no events scheduled' );

// auto-draft status bail (no sense mirroring an empty placeholder draft).
ss_reset();
$GLOBALS['__test_blocks'][ $g ] = array( ss_block( 'g-1', '2026-07-01T00:00:00', '' ) );
sn_schedule_sync_post( 500, ss_post( 500, $g, 'auto-draft' ) );
ok( count( ss_rows_for( 500 ) ) === 0, 'auto-draft status: no rows written' );

// trash status bail.
ss_reset();
$GLOBALS['__test_blocks'][ $g ] = array( ss_block( 'g-1', '2026-07-01T00:00:00', '' ) );
sn_schedule_sync_post( 500, ss_post( 500, $g, 'trash' ) );
ok( count( ss_rows_for( 500 ) ) === 0, 'trash status: no rows written' );

// ─── Group: cross-post scheduleId collision (composite-key regression) ─
// The headline regression guard. A Scheduled block COPIED into a second post
// carries the SAME scheduleId. Each post's save_post upsert must produce its
// OWN row (keyed on schedule_id + target_ref), so post A is NOT clobbered by
// post B's save: each row keeps its own target_ref + purge_urls (its surgical
// purge URL list).
echo "\nGroup: cross-post same-scheduleId collision -> two rows, no clobber\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();

// Post 600 saves a block with scheduleId 'dup'.
$content_a = 'POST-600-CONTENT';
$GLOBALS['__test_blocks'][ $content_a ] = array(
	ss_block( 'dup', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
);
sn_schedule_sync_post( 600, ss_post( 600, $content_a ) );

// Post 601 (a DIFFERENT post) saves a block with the SAME scheduleId 'dup'
// (the block was copied across). Its permalink differs, so its purge_urls
// differ too.
$content_b = 'POST-601-CONTENT';
$GLOBALS['__test_blocks'][ $content_b ] = array(
	ss_block( 'dup', '2026-09-01T00:00:00', '2026-10-01T00:00:00' ),
);
sn_schedule_sync_post( 601, ss_post( 601, $content_b ) );

$rows_a = ss_rows_for( 600 );
$rows_b = ss_rows_for( 601 );
ok( count( $rows_a ) === 1, 'collision: post 600 still has its own one row after post 601 saved' );
ok( count( $rows_b ) === 1, 'collision: post 601 has its own one row' );
ok( count( sn_schedule_all() ) === 2, 'collision: TWO distinct rows total for the shared scheduleId (one per post)' );

$row_a = $rows_a[0];
$row_b = $rows_b[0];
ok( (int) $row_a['id'] !== (int) $row_b['id'], 'collision: the two posts have DISTINCT row ids' );
ok( $row_a['target_ref'] === '600', 'collision: post 600 row keeps target_ref 600 (NOT clobbered to 601)' );
ok( $row_b['target_ref'] === '601', 'collision: post 601 row carries target_ref 601' );
ok( $row_a['purge_urls'] === wp_json_encode( array( get_permalink( 600 ) ) ), 'collision: post 600 keeps its OWN purge_urls (surgical purge intact)' );
ok( $row_b['purge_urls'] === wp_json_encode( array( get_permalink( 601 ) ) ), 'collision: post 601 carries its own purge_urls' );
// Post 600 retains its own window boundaries, not post 601's.
ok( $row_a['starts_at'] === '2026-07-01 00:00:00' && $row_a['ends_at'] === '2026-08-01 00:00:00', 'collision: post 600 keeps its own window boundaries' );

// ─── Group: orphan cleanup on permanent delete (before_delete_post) ───
// A permanently-deleted post must leave no schedule rows and no event for them.
echo "\nGroup: before_delete_post orphan cleanup\n";
ss_reset();
$GLOBALS['wpdb']->rows[ $table ] = array();

// Post 900 with N=3 fragment rows (two windowed, one boundary-less).
$content_d = 'POST-900-CONTENT';
$GLOBALS['__test_blocks'][ $content_d ] = array(
	ss_block( 'd-1', '2026-07-01T00:00:00', '2026-08-01T00:00:00' ),
	ss_block( 'd-2', '2026-09-01T00:00:00', '' ),
	ss_block( 'd-3', '', '2026-10-01T00:00:00' ),
);
sn_schedule_sync_post( 900, ss_post( 900, $content_d ) );

// An unrelated post 901 row that must survive the delete.
$content_e = 'POST-901-CONTENT';
$GLOBALS['__test_blocks'][ $content_e ] = array(
	ss_block( 'e-1', '2026-07-01T00:00:00', '' ),
);
sn_schedule_sync_post( 901, ss_post( 901, $content_e ) );

$rows_900 = ss_rows_for( 900 );
ok( count( $rows_900 ) === 3, 'orphan precondition: post 900 has 3 fragment rows' );
ok( array( '2026-07-01 00:00:00' ) === ss_events(), 'orphan precondition: the next boundary is armed' );

sn_schedule_before_delete_post( 900 );

// All 3 of post 900's rows are gone; post 901 survives.
ok( count( ss_rows_for( 900 ) ) === 0, 'orphan: all 3 fragment rows for the deleted post are gone' );
ok( count( ss_rows_for( 901 ) ) === 1, 'orphan: the unrelated post 901 row is untouched' );

ok( array( '2026-07-01 00:00:00' ) === ss_events(), 'orphan: the event stays for the post that is left' );
sn_schedule_before_delete_post( 901 );
ok( array() === ss_events(), 'orphan: with no block left there is no event' );

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
