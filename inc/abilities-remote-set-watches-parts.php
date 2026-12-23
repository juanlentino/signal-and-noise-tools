<?php
/**
 * Signal & Noise Tools: the remote set, the watches twin (contract 38).
 *
 * Owner, 2026-12-02 ("do the remote-door change too"): an agent on the remote
 * door reads which watches are due, so a session away from the owner's
 * machine can investigate one with the other remote reads. Read-only like the
 * rest of the door: it stores no finding and changes no watch.
 *
 * NOT byte-identical to signal-noise/watches, on purpose. The remote door is
 * reachable beyond the owner's machine (the claude.ai connector, cloud
 * sessions), so the notes of the account-security watches stay off it. Three
 * more are withheld by name (SNT_REMOTE_WATCH_WITHHELD_IDS, a reason each):
 * file_integrity, whose note names modified files, guard_routes, the login
 * guard's routes, and ipv6_build_ranges, a login guard reading. An agent may
 * still act on those three on the local door. So a row whose remedy is `owner`
 * (inc/watch-remedies.php) or whose id is on that list leaves with its note
 * replaced by SNT_REMOTE_WATCH_WITHHELD, `read`, `why` and `key` empty,
 * `finding` null and `withheld` true. The key goes too: it is a short hash of
 * the note, so a reader could test guesses of the note against it, and nothing
 * remote uses it for a watch only the owner acts on. Its id, label and remedy
 * still say a watch is due.
 * Every other row passes through as the local read gives it. Pending rows
 * carry id, label, remedy, date_only and due only.
 *
 * The file header of inc/abilities-remote-set.php carries the isolation rules
 * every twin follows; it loads this file by require_once.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SNT_REMOTE_WATCH_WITHHELD = 'Withheld on the remote door: read it in WordPress admin.';

/** Watches withheld by name, whatever their remedy: id => the reason. */
const SNT_REMOTE_WATCH_WITHHELD_IDS = array(
	'file_integrity'    => 'Its note names the files that differ from wordpress.org.',
	'guard_routes'      => 'It is about the routes that guard the login address.',
	'ipv6_build_ranges' => 'Its note is a login guard reading, and those stay on the local door.',
);

/** Permission callback: its own slug as a LITERAL, like every twin's. @return bool */
function snt_ability_perm_remote_watches() {
	return sn_remote_analytics_allows( 'signal-noise/remote-watches' );
}

/**
 * The local watches answer as the remote door serves it. PURE. A row's remedy
 * is read from the map again here, never trusted from the row, so a row that
 * arrives without one cannot pass an owner watch through.
 *
 * @param array|WP_Error $local snt_ability_watches().
 * @return array|WP_Error
 */
function snt_remote_watches_shape( $local ) {
	if ( ! is_array( $local ) ) {
		return $local;
	}
	$ripe = array();
	foreach ( (array) ( $local['ripe'] ?? array() ) as $r ) {
		$id     = (string) ( $r['id'] ?? '' );
		$remedy = snt_watch_remedy( $id );
		// A watch nobody classified is withheld too: unknown reads diagnose, and diagnose passes through.
		$held   = 'owner' === $remedy || isset( SNT_REMOTE_WATCH_WITHHELD_IDS[ $id ] ) || ! isset( SNT_WATCH_REMEDIES[ $id ] );
		$ripe[] = array(
			'id'        => $id,
			'label'     => (string) ( $r['label'] ?? '' ),
			'remedy'    => $remedy,
			'key'       => $held ? '' : (string) ( $r['key'] ?? '' ),
			'date_only' => ! empty( $r['date_only'] ),
			'due'       => (string) ( $r['due'] ?? '' ),
			'note'      => $held ? SNT_REMOTE_WATCH_WITHHELD : (string) ( $r['note'] ?? '' ),
			'read'      => $held ? '' : (string) ( $r['read'] ?? '' ),
			'why'       => $held ? '' : (string) ( $r['why'] ?? '' ),
			'finding'   => $held || ! is_array( $r['finding'] ?? null ) ? null : $r['finding'],
			'withheld'  => $held,
		);
	}
	$pending = array();
	foreach ( (array) ( $local['pending'] ?? array() ) as $p ) {
		$id        = (string) ( $p['id'] ?? '' );
		$pending[] = array(
			'id'        => $id,
			'label'     => (string) ( $p['label'] ?? '' ),
			'remedy'    => snt_watch_remedy( $id ),
			'date_only' => ! empty( $p['date_only'] ),
			'due'       => (string) ( $p['due'] ?? '' ),
		);
	}
	return array( 'ripe' => $ripe, 'pending' => $pending, 'counts' => (array) ( $local['counts'] ?? array() ) );
}

/**
 * Execute callback for `signal-noise/remote-watches`.
 *
 * @param array|null $input Unused; the twin takes no arguments.
 * @return array|WP_Error
 */
function snt_ability_remote_watches( $input = null ) {
	unset( $input );
	if ( ! function_exists( 'snt_ability_watches' ) || ! function_exists( 'snt_watch_remedy' ) ) {
		return new WP_Error( 'snt_watches_unavailable', 'Watch registry not loaded.', array( 'status' => 500 ) );
	}
	return snt_remote_watches_shape( snt_ability_watches( null ) );
}

add_action( 'wp_abilities_api_init', function () {
	if ( ! function_exists( 'wp_register_ability' ) ) {
		return;
	}
	$s   = array( 'type' => 'string' );
	$b   = array( 'type' => 'boolean' );
	$row = array( 'id' => $s, 'label' => $s, 'remedy' => array( 'type' => 'string', 'enum' => array( 'code', 'diagnose', 'owner' ) ) );
	wp_register_ability( 'signal-noise/remote-watches', array(
		'label'               => 'Watches due (remote)',
		'description'         => 'Remote-scoped read of signal-noise/watches: the decisions deferred to a later date or a later state, and which have come due. '
			. 'NOT byte-identical to the local read, on purpose. `ripe` rows carry id, label, remedy (code: a repository change; diagnose: investigate and report; owner: the owner acts in WordPress admin), '
			. 'key (stable for one ripe state), date_only, due, note (the evidence), read (where to look), why (what acting means), finding (a stored AI finding {text, recommend, at} or null) and withheld. '
			. 'Withheld: for an owner watch (application passwords, two-factor, public username, login address), and for file_integrity and guard_routes whatever their remedy, note is a fixed sentence, read, why and key are empty, finding is null and withheld is true, '
			. 'because the remote door is reachable beyond the owner\'s machine; say that it is due and that it is read in WordPress admin. '
			. '`pending` rows carry id, label, remedy, date_only and due. An empty ripe list is the normal state, not an error. A date_only watch ripened because a date passed and nothing was measured. '
			. 'Evaluated on each call, stores nothing, changes no watch. Read-only. Reachable only by a principal holding the sn_read_remote_analytics capability, and only while the remote door is explicitly enabled.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_remote_watches',
		'execute_callback'    => 'snt_ability_remote_watches',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'ripe'    => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => $row + array(
							'key'       => $s,
							'date_only' => $b,
							'due'       => $s,
							'note'      => $s,
							'read'      => $s,
							'why'       => $s,
							'finding'   => array( 'type' => array( 'object', 'null' ), 'properties' => array( 'text' => $s, 'recommend' => $s, 'at' => $s ) ),
							'withheld'  => $b,
						),
					),
				),
				'pending' => array( 'type' => 'array', 'items' => array( 'type' => 'object', 'properties' => $row + array( 'date_only' => $b, 'due' => $s ) ) ),
				'counts'  => array( 'type' => 'object', 'properties' => array( 'ripe' => array( 'type' => 'integer' ), 'pending' => array( 'type' => 'integer' ), 'total' => array( 'type' => 'integer' ) ) ),
			),
		),
		'meta'                => array(
			'show_in_rest' => false, // the surface, not a setting: see inc/abilities-remote-set.php.
			'mcp'          => array( 'public' => false, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ),
		),
	) );
} );
