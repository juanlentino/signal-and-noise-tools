<?php
/**
 * Signal & Noise Tools — `signal-noise/cloudflare-status`: the Cloudflare
 * monitor's stored record on the read door, as the `cloudflare` section of
 * sn-status. Never fetches; reads what inc/cloudflare-monitor.php stored.
 *
 * @package SignalNoiseTools
 * @since 14.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/edge-errors-agent-paths.php'; // errors_5xx: each path as the site's own address, or cleaned.

/**
 * The posture record as sn-status carries it: each read's facts, or null.
 * The WAF reads (2026-10-18) are booleans, counts and actions only.
 *
 * @param array<string,mixed> $posture The stored posture record.
 * @return array<string,mixed>
 */
function snt_ability_cloudflare_status_posture( array $posture ) {
	$out = array( 'fetched_at' => (int) ( $posture['fetched_at'] ?? 0 ) );
	foreach ( array( 'settings', 'dnssec', 'rules', 'ratelimit', 'leaked' ) as $what ) {
		$out[ $what ] = $posture[ $what ] ?? null;
	}
	return $out;
}

/**
 * The days of the 5xx window on which each edge reading was not read, in the
 * words Traffic & edge uses.
 *
 * @param array<string,mixed>|null $errors The errors_5xx reading, for its window.
 * @return array<string,string>|null Reading => sentence, '' when every day was read; null without the rollup.
 */
function snt_ability_cloudflare_status_not_read( $errors ) {
	if ( ! is_array( $errors ) || ! function_exists( 'sn_edge_not_read' ) ) {
		return null;
	}
	$out = array();
	foreach ( array( 'totals', 'threats', 'locations', 'doors', 'errors' ) as $reading ) {
		$out[ $reading ] = sn_edge_not_read( $reading, (string) $errors['from'], (string) $errors['to'] );
	}
	return $out;
}

/**
 * @param mixed $input Unused.
 * @return array<string,mixed>
 */
function snt_ability_cloudflare_status( $input = null ) {
	unset( $input );
	// 17.8.1 (#1002): the edge rollup's 5xx rows, independent of the monitor record.
	$errors = function_exists( 'sn_edge_errors_reading' ) ? snt_edge_errors_for_agents( sn_edge_errors_reading( 7 ) ) : null;
	$unread = snt_ability_cloudflare_status_not_read( $errors );
	$record = sn_cf_monitor_read();
	if ( ! is_array( $record ) ) {
		return array( 'state' => 'never_run', 'fetched_at' => null, 'configured' => null, 'token' => null, 'zone' => null, 'firewall' => null, 'workers' => null, 'posture' => null, 'errors_5xx' => $errors, 'not_read' => $unread );
	}
	// 15.4.0: the posture record rides along; null when it has never been read.
	$posture = function_exists( 'sn_cf_posture_read' ) ? sn_cf_posture_read() : null;
	return array(
		'state'      => empty( $record['configured'] ) ? 'unconfigured' : 'recorded',
		'fetched_at' => (int) $record['fetched_at'],
		'configured' => (bool) $record['configured'],
		'token'      => $record['token'],
		'zone'       => $record['zone'],
		'firewall'   => $record['firewall'],
		'workers'    => $record['workers'] ?? null,
		'posture'    => is_array( $posture ) ? snt_ability_cloudflare_status_posture( $posture ) : null,
		'errors_5xx' => $errors,
		'not_read'   => $unread,
	);
}

add_action( 'wp_abilities_api_init', function () {
	wp_register_ability( 'signal-noise/cloudflare-status', array(
		'label'               => 'Cloudflare Status',
		'description'         => 'The Cloudflare monitor\'s last stored reading: the API token\'s status and expiry (GET /user/tokens/verify), the zone\'s last seven days from GraphQL httpRequests1dGroups (requests, cached share, bytes, threats, 4xx/5xx), and the firewall\'s last 24 hours from the raw firewallEventsAdaptive dataset, grouped locally (`dataset: raw`; events by action, top rules). READ `needs_permission: true` AS A GAP, never as zero: the zone reading and the firewall reading both need Zone › Analytics › Read on an active token; when only the firewall one is refused, the permission is there and `error` carries the API\'s own reason. `state: never_run` means the daily monitor has not stored anything yet. Cloudflare publishes no rate-limit headers, which is why this reading exists instead of a quota row. Since 15.4.0 `posture` carries the daily REST reads of what the edge is SET TO: zone settings (SSL mode, min TLS, Always Use HTTPS, Development Mode and readings), DNSSEC status, and the custom WAF rules by name, action and enabled; each read says `needs_permission` with the scope it lacks (Zone Settings Read, DNS Read, Zone WAF Read). Since 2026-10-18 `posture` also reads, on Zone WAF Read: `ratelimit` (count, enabled, action, has_expression; the expression itself is never read out) and `leaked` (leaked credentials detection; `enabled: null` is unknown, never off). A refused one says `needs_permission` and reads unavailable, never off or zero. Since 17.8.1 `errors_5xx` names the last seven days of 5xx by path and by responder, from the daily edge rollup. Since 2026-10-19 `workers` reads the account\'s Workers over the last day from GraphQL workersInvocationsAdaptive, one entry per script: requests, errors, error_share (percent), subrequests, cpu_p50_ms and cpu_p99_ms (from the status with the most requests; quantiles do not add), and requests by status. Shown, not judged: no Worker\'s configured CPU limit is known here. `needs_permission: true` with `scope` means the token lacks Account › Account Analytics › Read: a gap, never zero; null on a record stored before. Read-only; never fetches, never purges.',
		'category'            => 'diagnostics',
		'permission_callback' => 'snt_ability_perm_manage_options',
		'required_capabilities' => array( 'manage_options' ),
		'execute_callback'    => 'snt_ability_cloudflare_status',
		'input_schema'        => array( 'type' => 'object', 'default' => array(), 'properties' => array(), 'additionalProperties' => false ),
		'output_schema'       => array(
			'type'       => 'object',
			'properties' => array(
				'state'      => array( 'type' => 'string', 'enum' => array( 'never_run', 'unconfigured', 'recorded' ) ),
				'fetched_at' => array( 'type' => array( 'integer', 'null' ) ),
				'configured' => array( 'type' => array( 'boolean', 'null' ) ),
				'token'      => array( 'type' => array( 'object', 'null' ), 'description' => 'verified, status (active|expired|disabled|invalid|unreachable|changed; `changed` is a token saved after the last reading whose verify could not reach Cloudflare: no reading, not a fault), expires_on, not_before, error.' ),
				'zone'       => array( 'type' => array( 'object', 'null' ), 'description' => 'available, needs_permission, error, days[], totals{requests,cached,bytes,cached_bytes,threats,status_4xx,status_5xx,cache_share}.' ),
				'firewall'   => array( 'type' => array( 'object', 'null' ), 'description' => 'available, needs_permission, error, events, by_action{}, top_rules[], dataset (raw), truncated.' ),
				'workers'    => array( 'type' => array( 'object', 'null' ), 'description' => 'available, needs_permission, scope, error, scripts[{script, requests, errors, error_share, subrequests, cpu_p50_ms, cpu_p99_ms, status{}}]; null on a record stored before 2026-10-19.' ),
				'posture'    => array( 'type' => array( 'object', 'null' ), 'description' => 'fetched_at; settings{available,needs_permission,error,values{id:value}}; dnssec{available,needs_permission,error,status}; rules{available,needs_permission,error,rules[{id,description,action,enabled,expression}]}; since 2026-10-18 ratelimit{available,needs_permission,error,count,enabled,action,has_expression}; leaked{available,needs_permission,error,enabled}; each null on a record stored before.' ),
				'errors_5xx' => array( 'type' => array( 'object', 'null' ), 'description' => 'Since 17.8.1, from the daily edge rollup (not the monitor): the last 7 days of 5xx on the site\'s own hosts (juanlentino.com and www; since 2026-11-08 other hosts on the zone are left out), counted as visitors asked since 2026-11-09 (a Worker\'s own request for a visitor\'s is who asked only), from, to, honest_from (17.9.1: sampled rows before this day were counted twice over; blank when no such day is stored), total, paths[{value,requests}] (which URLs failed) and sources[{value,label,requests}] (who answered: `edge=503 origin=503` is the origin failing, `origin=-` is Cloudflare or a Worker answering by itself). Since the break-alert change, paths_by_day[{day, stored, paths[{path, edge, origin, cache, asker, requests}]}]: each day\'s top five failing paths with who asked (visitor, worker, other, unrecorded); `stored: false, paths: null` is a day recorded before who-asked was stored, not a clean day. Local only: the remote edge-errors twin keeps its week. Since 2026-10-19, probes{total, paths}: 5xx on direct requests to core library files (.php under /wp-includes/ or /wp-admin/includes/) and, since 2026-11-08, any .php under /wp-content/themes/, scanners rather than the site failing, left out of total, paths and each day\'s total. Since 2026-11-06, when{rows[{at, asker, edge, colo, path, requests}], more, query{at, day, error, capped}}: each error\'s minute in UTC and Cloudflare colo, newest first, up to 100; more means older rows exist past that; no IP address is stored. query null means no run has stored an outcome, a non-empty error means that day was not read, and capped means the day reached the limit of 100 groups: an empty rows is none of those, only a read day with no errors. Days before this was stored have no rows. Local only.' ),
				'not_read'   => array( 'type' => array( 'object', 'null' ), 'description' => 'Which of the last 7 days (the errors_5xx window) Cloudflare did not answer for, per reading of the daily edge rollup: totals, threats, locations, doors, errors. Each is a sentence with the day and the reason, or empty when every day was read. A day named here is a gap, never zero. Days stored before 2026-12-29 have no reason to name, except errors. Null when the edge rollup is not loaded.' ),
			),
		),
		'meta'                => array(
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true, 'type' => 'tool' ),
			'annotations'  => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true, 'openWorldHint' => false ),
		),
	) );
} );
