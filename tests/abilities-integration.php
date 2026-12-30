<?php
/**
 * AI-invocation integration tests for plugin abilities (v3.7.4+).
 *
 * Exercises wp_get_ability( $slug )->execute( $args ) — the full Abilities
 * API dispatch surface that real AI callers hit (WP AI Client, desktop-mode
 * Command Palette, abilities REST controller).
 *
 * For each of the abilities the plugin registers (count grows over minors;
 * was 17 at v3.7.x, +4 at v4.0.0, +1 at v4.0.2, +2 at v4.1.0), we verify:
 *   - registration is reachable via wp_get_ability()
 *   - permission_callback gates correctly (manage_options vs edit_post)
 *   - input_schema's `required` is enforced before the callback fires
 *   - input_schema's enums are enforced
 *   - happy-path execute_callback returns a schema-conformant payload
 *   - destructive ops are idempotent (second invocation == same shape)
 *
 * Mocking strategy:
 *   - Stub WP_Ability + wp_get_ability locally so we don't depend on
 *     WP 7.0 being installed.
 *   - Stub the impl functions (snt_cron_get_events_impl, snt_ai_excerpt_impl,
 *     etc.) at function-existence level so the SUT's `function_exists()`
 *     guards route through to a known fixture return value.
 *   - The SUT registers its abilities via two anonymous add_action()
 *     closures. We replace add_action() with a capturing stub so we can
 *     invoke those closures after the SUT loads.
 *
 * @since plugin v3.7.5
 */

// SECURITY: Prevent web access. This file is a test fixture, not a runtime
// module. Direct HTTP GET to this path would either bootstrap WordPress
// (contracts-smoke.php) or leak internal structure (all others). Allow only
// CLI / WP-CLI invocations.
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
    http_response_code( 404 );
    exit;
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

// ─── add_action capturing stub (BEFORE the SUT loads) ────────────────
$GLOBALS['__test_actions'] = array();
if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__test_actions'][ $tag ][] = $callback;
		return true;
	}
}

// ─── WP function stubs ───────────────────────────────────────────────
$GLOBALS['__test_filters'] = array();
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__test_filters'][ $tag ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'has_filter' ) ) {
	function has_filter( $tag ) {
		return ! empty( $GLOBALS['__test_filters'][ $tag ] );
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		$args = func_get_args();
		array_shift( $args );
		if ( ! isset( $GLOBALS['__test_filters'][ $tag ] ) ) {
			return $value;
		}
		foreach ( $GLOBALS['__test_filters'][ $tag ] as $cb ) {
			$value   = call_user_func_array( $cb, $args );
			$args[0] = $value;
		}
		return $value;
	}
}
if ( ! function_exists( '__' ) ) { function __( $s, $d = null ) { return $s; } }
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
}
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $p ) {
		if ( is_object( $p ) && isset( $p->post_title ) ) { return $p->post_title; }
		return '';
	}
}
if ( ! function_exists( 'human_time_diff' ) ) {
	function human_time_diff( $from, $to ) { return '5 minutes'; }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $s ) { return $s; }
}

// ─── Capability stub ────────────────────────────────────────────────
$GLOBALS['__test_user_caps']     = array(
	'read'           => true,
	'edit_posts'     => true,
	'manage_options' => true,
);
$GLOBALS['__test_edit_post_ok'] = true;
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $cap = '', $object_id = null ) {
		if ( 'edit_post' === $cap ) {
			return ! empty( $GLOBALS['__test_edit_post_ok'] );
		}
		if ( 'delete_post' === $cap ) {
			return ! isset( $GLOBALS['__test_delete_post_ok'] ) || ! empty( $GLOBALS['__test_delete_post_ok'] );
		}
		return ! empty( $GLOBALS['__test_user_caps'][ $cap ] );
	}
}

// ─── WP_Error + is_wp_error ─────────────────────────────────────────
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;
		public function __construct( $c = '', $m = '', $d = array() ) {
			$this->code    = $c;
			$this->message = $m;
			$this->data    = $d;
		}
		public function get_error_code()    { return $this->code; }
		public function get_error_message() { return $this->message; }
		public function get_error_data()    { return $this->data; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
}

if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', '3.7.4' ); }

// ─── Posts stub ─────────────────────────────────────────────────────
$GLOBALS['__test_posts'] = array(
	200 => (object) array(
		'ID'           => 200,
		'post_title'   => 'Provenance is the substrate',
		'post_content' => 'A short post on provenance and fingerprinting.',
		'post_type'    => 'post',
		'post_status'  => 'publish',
	),
);
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		$id = (int) $id;
		return isset( $GLOBALS['__test_posts'][ $id ] ) ? $GLOBALS['__test_posts'][ $id ] : null;
	}
}
$GLOBALS['__test_template_overrides'] = array(
	(object) array( 'ID' => 501, 'post_type' => 'wp_template',      'post_name' => 'index' ),
	(object) array( 'ID' => 502, 'post_type' => 'wp_template_part', 'post_name' => 'header' ),
);
if ( ! function_exists( 'get_posts' ) ) {
	function get_posts( $args ) {
		return $GLOBALS['__test_template_overrides'];
	}
}

// ─── Stub each impl that the abilities delegate to ───────────────────

if ( ! function_exists( 'snt_deploy_status_for' ) ) {
	function snt_deploy_status_for( $package ) {
		return array(
			'current' => 'theme' === $package ? '9.1.2' : '3.7.4',
			'latest'  => 'theme' === $package ? '9.1.2' : '3.7.4',
			'state'   => 'ok',
		);
	}
}
// Additive workers key on get-deploy-status. Models the real
// snt_deploy_workers_status() list shape (id/label/live/latest/state/repo).
if ( ! function_exists( 'snt_deploy_workers_status' ) ) {
	function snt_deploy_workers_status( $opts = array() ) {
		return array(
			array( 'id' => 'sn-analytics', 'label' => 'Analytics', 'live' => '1.0.0', 'latest' => '1.0.0', 'state' => 'ok', 'repo' => 'juanlentino/signal-and-noise-analytics-worker' ),
			array( 'id' => 'sn-provenance', 'label' => 'Provenance edge', 'live' => 'unprobeable', 'latest' => '1.0.0', 'state' => 'unknown', 'repo' => 'juanlentino/sn-provenance-worker' ),
			array( 'id' => 'sn-login-guard', 'label' => 'Login guard', 'live' => '1.0.0', 'latest' => '1.1.0', 'state' => 'behind', 'repo' => 'juanlentino/signal-and-noise-login-guard-worker' ),
			array( 'id' => 'sn-remote-mcp', 'label' => 'Remote MCP', 'live' => '', 'latest' => '0.3.0', 'state' => 'unknown', 'repo' => 'juanlentino/sn-remote-mcp-worker' ),
			array( 'id' => 'sn-rights-signals', 'label' => 'Rights signals', 'live' => '1.0.0', 'latest' => '1.0.0', 'state' => 'ok', 'repo' => 'juanlentino/sn-rights-signals-worker' ),
		);
	}
}
// v6.55.0: get-deploy-status folds in last_deploy so the desktop-mode status
// widget keeps that line after migrating off /cmd/status. Stub returns one run;
// human_time_diff stub → '5 minutes'. v9.63.3: last_deploy reads the MERGED
// deploy feed (snt_deploy_history_merged); this harness does NOT define that
// helper, so it exercises the degraded GHA-only fallback — the merged path is
// covered by tests/deploy-status-merged-feed.php against the REAL module.
if ( ! function_exists( 'snt_gh_recent_runs_merged' ) ) {
	function snt_gh_recent_runs_merged( array $repos, $count = 5 ) {
		return array( array( 'created_at' => '2026-06-30T12:00:00Z' ) );
	}
}
$GLOBALS['__test_og_card_ok'] = true;
if ( ! function_exists( 'sn_generate_og_card' ) ) {
	function sn_generate_og_card( $post_id ) { return ! empty( $GLOBALS['__test_og_card_ok'] ); }
	function sn_og_card_allowed_for_post( $post ) { return 'publish' === $post->post_status; }
	function sn_og_card_failure_message( $post ) { return 'No card was made.'; }
}
if ( ! function_exists( 'sn_og_image_url_for_post' ) ) {
	function sn_og_image_url_for_post( $post ) {
		$id = is_object( $post ) ? $post->ID : 0;
		return 'https://juanlentino.com/wp-content/uploads/sn-og/post-' . $id . '.png';
	}
}
if ( ! function_exists( 'snt_cmd_impl_force_check' ) ) {
	function snt_cmd_impl_force_check() {
		return array( 'ok' => true, 'message' => 'Update transients cleared.' );
	}
}
if ( ! function_exists( 'snt_cmd_impl_full_reset' ) ) {
	function snt_cmd_impl_full_reset() {
		return array( 'ok' => true, 'message' => 'Full reset complete.', 'data' => array( 'count' => 2 ) );
	}
}
if ( ! function_exists( 'snt_cmd_impl_rss_stats' ) ) {
	function snt_cmd_impl_rss_stats() {
		return array(
			'ok' => true,
			'data' => array(
				'last_request'          => '2026-05-24 10:00:00',
				'last_request_relative' => '5 minutes ago',
				'windows' => array(
					'1'  => array( 'total' => 12,   'uniques' => 4 ),
					'7'  => array( 'total' => 84,   'uniques' => 15 ),
					'30' => array( 'total' => 360,  'uniques' => 42 ),
				),
			),
		);
	}
}
if ( ! function_exists( 'snt_ai_meta_desc_impl' ) ) {
	function snt_ai_meta_desc_impl( $post_id ) {
		return array(
			'ok'          => true,
			'description' => 'Generated meta description sitting comfortably in the 140-160 char SEO window for indexability.',
			'length'      => 102,
		);
	}
}
if ( ! function_exists( 'snt_ai_og_card_title_impl' ) ) {
	function snt_ai_og_card_title_impl( $post_id ) {
		return array(
			'ok'               => true,
			'title'            => 'A punchy OG card title for social sharing',
			'length'           => 40,
			'card_regenerated' => true,
			'card_url'         => 'https://juanlentino.com/wp-content/uploads/sn-og/post-' . (int) $post_id . '.png',
		);
	}
}
if ( ! function_exists( 'snt_ai_excerpt_impl' ) ) {
	function snt_ai_excerpt_impl( $post_id ) {
		return array(
			'ok'      => true,
			'excerpt' => 'A short excerpt covering the post in two declarative sentences.',
			'length'  => 63,
			'words'   => 11,
		);
	}
}

// ─── v4.0.0 — 4 new health suggest/apply impl stubs ──────────────
if ( ! function_exists( 'snt_ai_alt_suggest_impl' ) ) {
	function snt_ai_alt_suggest_impl( $attachment_id ) {
		if ( 9999 === (int) $attachment_id ) {
			return new WP_Error( 'snt_ai_not_attachment', 'Not an attachment.', array( 'status' => 422 ) );
		}
		return array(
			'ok'            => true,
			'suggestion'    => 'Stub: a descriptive alt for attachment ' . (int) $attachment_id,
			'attachment_id' => (int) $attachment_id,
			'thumbnail_url' => 'https://example.com/wp-content/uploads/thumb-' . (int) $attachment_id . '.jpg',
			'filename'      => 'thumb-' . (int) $attachment_id . '.jpg',
		);
	}
}
if ( ! function_exists( 'snt_ai_alt_apply_impl' ) ) {
	function snt_ai_alt_apply_impl( $attachment_id, $alt_text ) {
		if ( '' === trim( (string) $alt_text ) ) {
			return new WP_Error( 'snt_ai_alt_empty', 'Empty alt.', array( 'status' => 422 ) );
		}
		return array(
			'ok'            => true,
			'attachment_id' => (int) $attachment_id,
			'written_alt'   => (string) $alt_text,
		);
	}
}
if ( ! function_exists( 'snt_ai_drift_suggest_impl' ) ) {
	function snt_ai_drift_suggest_impl( $post_id, $phrase, $position, $context_snippet ) {
		return array(
			'ok'          => true,
			'suggestion'  => 'in early 2025',
			'fingerprint' => md5( $phrase . '|' . $context_snippet ),
			'post_id'     => (int) $post_id,
			'position'    => (int) $position,
		);
	}
}
if ( ! function_exists( 'snt_ai_drift_apply_impl' ) ) {
	// v4.1.1: signature gained $context_snippet (6th param) to support raw-position
	// resolution at apply time. Default empty string keeps pre-4.1.1 callers compatible.
	function snt_ai_drift_apply_impl( $post_id, $phrase, $position, $replacement, $fingerprint, $context_snippet = '' ) {
		if ( 'badfingerprint' === $fingerprint ) {
			return new WP_Error( 'snt_ai_apply_conflict', 'Fingerprint mismatch.', array( 'status' => 409 ) );
		}
		return array(
			'ok'       => true,
			'post_id'  => (int) $post_id,
			'replaced' => (string) $phrase,
			'with'     => (string) $replacement,
		);
	}
}
if ( ! function_exists( 'snt_ai_alt_inline_suggest_impl' ) ) {
	function snt_ai_alt_inline_suggest_impl( $post_id, $image_src ) {
		if ( 'broken' === $image_src ) {
			return new WP_Error( 'snt_ai_img_not_found', 'Img not in post_content.', array( 'status' => 422 ) );
		}
		return array(
			'ok'         => true,
			'suggestion' => 'Stub: inline-img alt for ' . (string) $image_src,
			'post_id'    => (int) $post_id,
			'image_src'  => (string) $image_src,
		);
	}
}
// ─── v4.1.0 — orphan suggest/apply impl stubs ────────────────────
if ( ! function_exists( 'snt_ai_orphan_suggest_impl' ) ) {
	function snt_ai_orphan_suggest_impl( $attachment_id ) {
		$id = (int) $attachment_id;
		if ( 9999 === $id ) {
			return new WP_Error( 'snt_ai_not_attachment', 'Not an attachment.', array( 'status' => 422 ) );
		}
		// Test fixtures: 1234 → delete, 1235 → keep, 1236 → unsure (parse fallback simulation).
		$verdict = 'delete';
		$reason  = 'Filename suggests one-off screenshot; no parent post.';
		if ( 1235 === $id ) { $verdict = 'keep';   $reason = 'Filename suggests site asset (hero-banner).'; }
		if ( 1236 === $id ) { $verdict = 'unsure'; $reason = 'AI response could not be parsed; review manually'; }
		return array(
			'ok'            => true,
			'verdict'       => $verdict,
			'reason'        => $reason,
			'attachment_id' => $id,
			'thumbnail_url' => 'https://example.com/wp-content/uploads/thumb-' . $id . '.jpg',
			'filename'      => 'thumb-' . $id . '.jpg',
		);
	}
}
if ( ! function_exists( 'snt_ai_orphan_apply_impl' ) ) {
	function snt_ai_orphan_apply_impl( $attachment_id ) {
		$id = (int) $attachment_id;
		if ( 9999 === $id ) {
			return new WP_Error( 'snt_ai_not_attachment', 'Attachment not found or already deleted.', array( 'status' => 422 ) );
		}
		return array(
			'ok'            => true,
			'attachment_id' => $id,
			'deleted'       => true,
		);
	}
}
$GLOBALS['__test_cron_events_call_count'] = 0;
if ( ! function_exists( 'snt_cron_get_events_impl' ) ) {
	function snt_cron_get_events_impl( $sn_only = false ) {
		$GLOBALS['__test_cron_events_call_count']++;
		$events = array(
			array(
				'hook'           => 'sn_analytics_rollup',
				'args_signature' => md5( serialize( array() ) ),
				'next_run_ts'    => 1900000000,
				'schedule'       => 'hourly',
				'interval_s'     => 3600,
				'args'           => array(),
				'last_fired_ts'  => 1899996400,
				'has_handler'    => true,
				'is_sn_owned'    => true,
			),
			array(
				'hook'           => 'wp_version_check',
				'args_signature' => md5( serialize( array() ) ),
				'next_run_ts'    => 1900003600,
				'schedule'       => 'twicedaily',
				'interval_s'     => 43200,
				'args'           => array(),
				'last_fired_ts'  => 1899960000,
				'has_handler'    => true,
				'is_sn_owned'    => false,
			),
		);
		if ( $sn_only ) {
			return array_values( array_filter( $events, function( $e ) { return ! empty( $e['is_sn_owned'] ); } ) );
		}
		return $events;
	}
}
if ( ! function_exists( 'snt_cron_get_event_impl' ) ) {
	function snt_cron_get_event_impl( $hook, $args_signature ) {
		if ( 'sn_analytics_rollup' === $hook ) {
			return array(
				'hook'           => 'sn_analytics_rollup',
				'args_signature' => $args_signature,
				'next_run_ts'    => 1900000000,
				'schedule'       => 'hourly',
				'interval_s'     => 3600,
				'args'           => array(),
				'last_fired_ts'  => 1899996400,
				'has_handler'    => true,
				'is_sn_owned'    => true,
			);
		}
		return null;
	}
}
if ( ! function_exists( 'snt_cron_history_for_hook' ) ) {
	function snt_cron_history_for_hook( $hook, $limit = 10 ) {
		return array(
			array(
				'id'             => 1,
				'hook'           => $hook,
				'args_signature' => md5( serialize( array() ) ),
				'fired_at'       => '2026-05-24 10:00:00',
				'fired_at_ts'    => 1900000000,
				'elapsed_ms'     => 132,
				'success'        => true,
				'error_message'  => null,
			),
		);
	}
}
if ( ! function_exists( 'snt_cron_unschedule_event_impl' ) ) {
	function snt_cron_unschedule_event_impl( $hook, $args = array(), $signature = '' ) {
		$GLOBALS['__unschedule_called_with'] = array( $hook, $args, $signature );
		if ( in_array( $hook, array( 'sn_analytics_rollup', 'snt_rss_prune', 'snt_deploy_webhook' ), true ) ) {
			return new WP_Error( 'sn_owned', 'Refusing to unschedule an SN-owned hook.', array( 'status' => 400 ) );
		}
		return array(
			'success' => true,
			'hook'    => $hook,
			'args'    => $args,
			'cleared' => 1,
		);
	}
}
if ( ! function_exists( 'snt_insights_run_scan' ) ) {
	function snt_insights_run_scan( $force = false ) {
		return array(
			'scanned_at'      => 1900000000,
			'elapsed_ms'      => 1240,
			'recommendations' => array(
				array(
					'id'            => 'q-1',
					'question'      => 'An unexplored question worth developing?',
					'adjacent_note' => 'the adjacent note',
					'why_uncovered' => 'not addressed by existing notes',
					'wall_check'    => 'research side, no product',
					'target'        => null,
				),
			),
		);
	}
}
if ( ! function_exists( 'snt_insights_last_error' ) ) {
	function snt_insights_last_error() { return $GLOBALS['__insights_err'] ?? null; }
}
if ( ! function_exists( 'snt_insights_last_scan' ) ) {
	function snt_insights_last_scan() {
		return ! empty( $GLOBALS['__insights_none'] ) ? null : array(
			'scanned_at'      => 1900000000,
			'elapsed_ms'      => 1240,
			'recommendations' => array(),
		);
	}
}

// Theme-side filters that purge-all-caches + clear-template-overrides delegate to.
add_filter( 'sn_purge_all_caches_result', function( $value, $opts ) {
	return ! empty( $opts['template_overrides'] ) ? 2 : 0;
}, 10, 2 );
add_filter( 'sn_clear_template_overrides_result', function( $value ) {
	return 2;
} );

// ─── Abilities API stubs ────────────────────────────────────────────
$GLOBALS['__test_registered_categories'] = array( 'content' => array() ); // WordPress registers this one itself.
$GLOBALS['__test_registered_abilities']  = array();

if ( ! function_exists( 'wp_register_ability_category' ) ) {
	function wp_register_ability_category( $slug, $args ) {
		$GLOBALS['__test_registered_categories'][ $slug ] = $args;
		return true;
	}
}
if ( ! function_exists( 'wp_has_ability_category' ) ) {
	function wp_has_ability_category( $slug ) {
		return isset( $GLOBALS['__test_registered_categories'][ $slug ] );
	}
}
// v6.9.0 doing_it_wrong recorder: real WP_Abilities_Registry::register()
// fires this and silently bails wp_register_ability() when an ability
// cites a category that was never registered — the exact symptom Query
// Monitor caught firing on every live request for signal-noise/get-analytics-*.
$GLOBALS['__test_doing_it_wrong'] = array();
if ( ! function_exists( '_doing_it_wrong' ) ) {
	function _doing_it_wrong( $function_name, $message, $version ) {
		$GLOBALS['__test_doing_it_wrong'][] = array(
			'function' => $function_name,
			'message'  => $message,
			'version'  => $version,
		);
	}
}
if ( ! function_exists( 'wp_register_ability' ) ) {
	function wp_register_ability( $name, $args ) {
		$category = (string) ( $args['category'] ?? '' );
		if ( '' !== $category && ! wp_has_ability_category( $category ) ) {
			_doing_it_wrong(
				'WP_Abilities_Registry::register',
				"Ability category \"{$category}\" is not registered. Please register the ability category before assigning it to ability \"{$name}\".",
				'6.9.0'
			);
			return null;
		}
		$GLOBALS['__test_registered_abilities'][ $name ] = $args;
		return true;
	}
}

if ( ! class_exists( 'WP_Ability' ) ) {
	class WP_Ability {
		public $name;
		public $config;
		public function __construct( $name, $config ) {
			$this->name   = $name;
			$this->config = $config;
		}
		// v4.10.0: additive getters mirroring the real WP_Ability accessors
		// (WordPress/abilities-api class-wp-ability.php) — get_meta() always
		// merges 'annotations' over the readonly/destructive/idempotent =>
		// null defaults, matching the real registry surface.
		public function get_name() { return (string) $this->name; }
		public function get_label() { return (string) ( $this->config['label'] ?? '' ); }
		public function get_description() { return (string) ( $this->config['description'] ?? '' ); }
		public function get_category() { return (string) ( $this->config['category'] ?? '' ); }
		public function get_meta() {
			$meta = isset( $this->config['meta'] ) && is_array( $this->config['meta'] ) ? $this->config['meta'] : array();
			$default_annotations = array(
				'readonly'    => null,
				'destructive' => null,
				'idempotent'  => null,
			);
			$meta['annotations'] = array_merge(
				$default_annotations,
				isset( $meta['annotations'] ) && is_array( $meta['annotations'] ) ? $meta['annotations'] : array()
			);
			if ( ! isset( $meta['show_in_rest'] ) ) {
				$meta['show_in_rest'] = false;
			}
			return $meta;
		}
		public function execute( $input = null ) {
			if ( isset( $this->config['permission_callback'] ) ) {
				$allowed = call_user_func( $this->config['permission_callback'], $input );
				if ( is_wp_error( $allowed ) ) { return $allowed; }
				if ( ! $allowed ) {
					// Mirror the REAL WP_Ability::execute() permission-denial contract
					// (code 'ability_invalid_permissions', no 'status' data), not the
					// REST layer's 'ability_invalid_permissions'/403 (which these direct ->execute()
					// calls never hit). Verified vs WordPress/abilities-api trunk.
					return new WP_Error( 'ability_invalid_permissions', 'Ability does not have necessary permission.' );
				}
			}
			if ( isset( $this->config['input_schema']['required'] ) ) {
				foreach ( (array) $this->config['input_schema']['required'] as $required_key ) {
					if ( ! is_array( $input ) || ! isset( $input[ $required_key ] ) ) {
						// Real WP_Ability::validate_input() wraps rest_validate_value_from_schema
						// failures in code 'ability_invalid_input' (NOT 'ability_invalid_input').
						return new WP_Error( 'ability_invalid_input', "Ability has invalid input. Reason: Missing required: $required_key" );
					}
				}
			}
			if ( isset( $this->config['input_schema']['properties'] ) && is_array( $input ) ) {
				foreach ( $this->config['input_schema']['properties'] as $key => $schema ) {
					if ( isset( $schema['enum'] ) && isset( $input[ $key ] ) ) {
						if ( ! in_array( $input[ $key ], $schema['enum'], true ) ) {
							return new WP_Error( 'ability_invalid_input', "Ability has invalid input. Reason: Invalid enum for $key" );
						}
					}
				}
			}
			return call_user_func( $this->config['execute_callback'], $input );
		}
	}
}
if ( ! function_exists( 'wp_get_ability' ) ) {
	function wp_get_ability( $name ) {
		if ( ! isset( $GLOBALS['__test_registered_abilities'][ $name ] ) ) {
			return null;
		}
		return new WP_Ability( $name, $GLOBALS['__test_registered_abilities'][ $name ] );
	}
}
// v4.10.0: global registry accessor — mirrors WordPress/abilities-api
// wp_get_abilities() which returns a name => WP_Ability map (the underlying
// registry's $registered_abilities, keyed by name).
if ( ! function_exists( 'wp_get_abilities' ) ) {
	function wp_get_abilities() {
		$out = array();
		foreach ( $GLOBALS['__test_registered_abilities'] as $name => $config ) {
			$out[ $name ] = new WP_Ability( $name, $config );
		}
		return $out;
	}
}

// ─── Load the SUT ───────────────────────────────────────────────────
require_once __DIR__ . '/../inc/abilities-registration.php';
// inc/abilities-analytics.php is required directly from
// signal-and-noise-tools.php (not through the orchestrator above) — pulled
// in here too so the category-completeness pins below cover its 2
// abilities, exactly mirroring the real bootstrap's require order.
require_once __DIR__ . '/../inc/abilities-analytics.php';

// Now invoke the captured add_action closures in order: categories first,
// then abilities (the SUT relies on that ordering).
if ( isset( $GLOBALS['__test_actions']['wp_abilities_api_categories_init'] ) ) {
	foreach ( $GLOBALS['__test_actions']['wp_abilities_api_categories_init'] as $cb ) {
		call_user_func( $cb );
	}
}
if ( isset( $GLOBALS['__test_actions']['wp_abilities_api_init'] ) ) {
	foreach ( $GLOBALS['__test_actions']['wp_abilities_api_init'] as $cb ) {
		call_user_func( $cb );
	}
}

// ─── Harness ─────────────────────────────────────────────────────────
$pass = 0; $fail = 0;
function ap_eq( $expected, $actual, $msg ) {
	global $pass, $fail;
	if ( $expected === $actual ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n    Expected: " . var_export( $expected, true ) . "\n    Actual:   " . var_export( $actual, true ) . "\n"; }
}
function ap_true( $cond, $msg ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  PASS: $msg\n"; }
	else { $fail++; echo "  FAIL: $msg\n"; }
}
function ap_reset_caps() {
	$GLOBALS['__test_user_caps'] = array(
		'read'           => true,
		'edit_posts'     => true,
		'manage_options' => true,
	);
	$GLOBALS['__test_edit_post_ok'] = true;
}

// ════════════════════════════════════════════════════════════════════
// Category: wp_get_ability() dispatch fundamentals
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: dispatch via wp_get_ability()\n";

ap_true( null === wp_get_ability( 'signal-noise/does-not-exist' ), 'wp_get_ability returns null for unknown slug' );

$expected_abilities = array(
	// Original 4 (v2.0.4).
	'signal-noise/purge-all-caches',
	'signal-noise/regenerate-og-card',
	'signal-noise/get-deploy-status',
	'signal-noise/clear-template-overrides',
	// v2.5.0 additions (5 remaining — force-check-updates + full-reset
	// removed v8.0.0 with the deprecation ladder).
	'signal-noise/list-template-overrides',
	'signal-noise/get-rss-stats',
	'signal-noise/ai-generate-meta-description',
	'signal-noise/ai-generate-og-card-title',
	'signal-noise/ai-generate-excerpt',
	// v3.0+ Cron Dashboard (get-cron-event removed v8.0.0 — its semantics
	// live on list-cron-events' hook/args_signature filters).
	'signal-noise/list-cron-events',
	'signal-noise/get-cron-history',
	'signal-noise/unschedule-cron-event',
	// v3.6+ Insights (2).
	'signal-noise/run-insights-scan',
	'signal-noise/get-insights',
);
foreach ( $expected_abilities as $slug ) {
	ap_true( null !== wp_get_ability( $slug ), "ability registered: $slug" );
}
ap_eq( 14, count( $expected_abilities ), 'expecting 14 abilities in the v8.0.0 baseline' );

// v6.36.0: merge-tags ability (registration + config; the merge engine itself is
// unit-tested in tests/tag-consolidation.php).
echo "\nCategory: merge-tags ability (registration + config)\n";
$mt = $GLOBALS['__test_registered_abilities']['signal-noise/merge-tags'] ?? null;
ap_true( is_array( $mt ), 'merge-tags: registered' );
ap_true( ( $mt['input_schema']['required'] ?? array() ) === array( 'from_slugs', 'into_slug' ), 'merge-tags: schema requires from_slugs + into_slug' );
ap_eq( 'snt_ability_perm_manage_options', $mt['permission_callback'] ?? '', 'merge-tags: gated on manage_options' );
ap_true( ( $mt['meta']['annotations']['idempotent'] ?? null ) === false && ( $mt['meta']['annotations']['destructive'] ?? null ) === true, 'merge-tags: non-idempotent + destructive' );

// v6.37.0: suggest-tags + prune-unused-tags abilities. 16.9.2: suggest-tags is
// gone; its only source (the tag-fit pass's proposed tags) was retired, and an
// ability that always answers an empty list is a lie with a schema.
echo "\nCategory: tag-hygiene abilities (registration + config)\n";
ap_true( ! isset( $GLOBALS['__test_registered_abilities']['signal-noise/suggest-tags'] ), 'suggest-tags: not registered since 16.9.2 (the pass proposes no tags)' );
$pu = $GLOBALS['__test_registered_abilities']['signal-noise/prune-unused-tags'] ?? null;
ap_true( is_array( $pu ), 'prune-unused-tags: registered' );
ap_eq( 'snt_ability_perm_manage_options', $pu['permission_callback'] ?? '', 'prune-unused-tags: manage_options' );
ap_true( ( $pu['meta']['annotations']['destructive'] ?? null ) === true, 'prune-unused-tags: destructive' );

// ════════════════════════════════════════════════════════════════════
// Category: read/diagnostics abilities — happy path via execute()
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: read/diagnostics abilities — happy path\n";

ap_reset_caps();

// get-deploy-status
$out = wp_get_ability( 'signal-noise/get-deploy-status' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['theme'], $out['plugin'] ), 'get-deploy-status: theme + plugin keys present' );
ap_eq( 'ok', $out['theme']['state'], 'get-deploy-status: theme state ok' );
ap_eq( '3.7.4', $out['plugin']['current'], 'get-deploy-status: plugin current SNT_VERSION' );
ap_true( is_array( $out ) && array_key_exists( 'last_deploy', $out ), 'get-deploy-status: last_deploy key present (v6.55.0 enrichment)' );
ap_eq( '5 minutes ago', $out['last_deploy'], 'get-deploy-status: last_deploy falls back to the GHA run when snt_deploy_history_merged is absent (v9.63.3 degraded path)' );
ap_true( array_key_exists( 'last_gha_run', $out ), 'get-deploy-status: last_gha_run key present (v9.63.3 additive field)' );
ap_eq( '5 minutes ago', $out['last_gha_run'], 'get-deploy-status: last_gha_run carries the GHA-only reading' );
// Additive workers key — theme/plugin/last_* shape above must stay byte-stable.
ap_true( array_key_exists( 'workers', $out ) && is_array( $out['workers'] ), 'get-deploy-status: workers key present (additive)' );
ap_eq( 5, count( $out['workers'] ), 'get-deploy-status: workers lists five rows' );
$worker_ids = array_map( function ( $w ) { return is_array( $w ) ? ( $w['id'] ?? '' ) : ''; }, $out['workers'] );
ap_eq(
	array( 'sn-analytics', 'sn-provenance', 'sn-login-guard', 'sn-remote-mcp', 'sn-rights-signals' ),
	$worker_ids,
	'get-deploy-status: workers ids match the five owned edge workers'
);
// Unprobeable honesty rides through the ability envelope.
$prov = null;
foreach ( $out['workers'] as $w ) {
	if ( is_array( $w ) && 'sn-provenance' === ( $w['id'] ?? '' ) ) {
		$prov = $w;
		break;
	}
}
ap_true( is_array( $prov ) && 'unprobeable' === ( $prov['live'] ?? '' ), 'get-deploy-status: unprobeable worker reports live "unprobeable"' );
ap_eq( 'unknown', $prov['state'] ?? '', 'get-deploy-status: unprobeable worker state is unknown' );
ap_true( str_contains( $GLOBALS['__test_registered_abilities']['signal-noise/get-deploy-status']['description'], 'a worker whose version could not be read stays in the list' ), 'get-deploy-status: its description says that in plain words' );
// theme/plugin keys still the same shape morning-brief reads.
ap_true( isset( $out['theme']['current'], $out['theme']['latest'], $out['theme']['state'] ), 'get-deploy-status: theme keys byte-stable (current/latest/state)' );
ap_true( isset( $out['plugin']['current'], $out['plugin']['latest'], $out['plugin']['state'] ), 'get-deploy-status: plugin keys byte-stable (current/latest/state)' );

// list-template-overrides
$out = wp_get_ability( 'signal-noise/list-template-overrides' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['ok'], $out['count'], $out['items'] ), 'list-template-overrides: required keys present' );
ap_eq( 2, $out['count'], 'list-template-overrides: 2 fixture rows' );
ap_eq( 'wp_template', $out['items'][0]['post_type'], 'list-template-overrides: first item type' );

// get-rss-stats
$out = wp_get_ability( 'signal-noise/get-rss-stats' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['ok'], $out['data'] ), 'get-rss-stats: required keys present' );
ap_eq( 12, $out['data']['windows']['1']['total'], 'get-rss-stats: 24h total' );
ap_true( array_key_exists( 'counts_304_since', $out['data'] ), 'get-rss-stats: the local payload says since when 304s are counted (null until the first count)' );

// list-cron-events (no input)
$out = wp_get_ability( 'signal-noise/list-cron-events' )->execute( array() );
ap_true( is_array( $out ) && count( $out ) === 2, 'list-cron-events: returns 2 events without filter' );
ap_eq( 'sn_analytics_rollup', $out[0]['hook'], 'list-cron-events: first hook' );

// list-cron-events with sn_only=true
$out = wp_get_ability( 'signal-noise/list-cron-events' )->execute( array( 'sn_only' => true ) );
ap_eq( 1, count( $out ), 'list-cron-events: sn_only=true filters to 1' );
ap_eq( true, $out[0]['is_sn_owned'], 'list-cron-events: filtered event is_sn_owned' );

// list-cron-events hook+args_signature filters (the removed get-cron-event's
// whole job, driven through the real registry execute path)
$out = wp_get_ability( 'signal-noise/list-cron-events' )->execute( array(
	'hook'           => 'sn_analytics_rollup',
	'args_signature' => md5( serialize( array() ) ),
) );
ap_true( is_array( $out ) && 1 === count( $out ), 'list-cron-events: hook+args_signature narrows to one event (get-cron-event semantics)' );
ap_eq( 'sn_analytics_rollup', $out[0]['hook'], 'list-cron-events: filtered hook echoed' );

// unknown hook filter → empty array (not an error, not null)
$out = wp_get_ability( 'signal-noise/list-cron-events' )->execute( array(
	'hook'           => 'snx_never_scheduled_hook',
	'args_signature' => md5( serialize( array() ) ),
) );
ap_true( is_array( $out ) && 0 === count( $out ), 'list-cron-events: unknown hook filter returns empty array' );

// get-cron-history
$out = wp_get_ability( 'signal-noise/get-cron-history' )->execute( array( 'hook' => 'sn_analytics_rollup' ) );
ap_true( is_array( $out ) && count( $out ) === 1, 'get-cron-history: 1 history row' );
ap_eq( true, $out[0]['success'], 'get-cron-history: success=true' );

// run-insights-scan
$out = wp_get_ability( 'signal-noise/run-insights-scan' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['scanned_at'], $out['recommendations'] ), 'run-insights-scan: required keys' );
ap_eq( 1, count( $out['recommendations'] ), 'run-insights-scan: 1 recommendation' );

// get-insights
$out = wp_get_ability( 'signal-noise/get-insights' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['scanned_at'] ) && ! isset( $out['last_error'] ), 'get-insights: required keys' );
$GLOBALS['__insights_err'] = array( 'code' => 'x', 'message' => 'Out of credit.', 'raw' => 'reply', 'budget' => null, 'at' => 1900000100 );
$out = wp_get_ability( 'signal-noise/get-insights' )->execute( array() );
ap_true( isset( $out['scanned_at'] ) && array( 'code' => 'x', 'message' => 'Out of credit.', 'at' => 1900000100 ) === ( $out['last_error'] ?? null ), 'get-insights: a later scan that did not finish is beside the kept one, with its reason and time' );
$GLOBALS['__insights_none'] = true;
$out = wp_get_ability( 'signal-noise/get-insights' )->execute( array() );
ap_true( is_array( $out ) && null === $out['scanned_at'] && array() === $out['recommendations'] && 'Out of credit.' === ( $out['last_error']['message'] ?? '' ), 'get-insights: with no scan kept the reason is still there' );
$GLOBALS['__insights_err'] = null;
ap_true( null === wp_get_ability( 'signal-noise/get-insights' )->execute( array() ), 'get-insights: null when nothing is kept and nothing failed' );
$GLOBALS['__insights_none'] = false;

// ════════════════════════════════════════════════════════════════════
// Category: read/diagnostics — capability denial (no manage_options)
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: read/diagnostics — capability denial\n";

$GLOBALS['__test_user_caps'] = array( 'read' => true ); // subscriber-like

$denied_diagnostics = array(
	'signal-noise/get-deploy-status',
	'signal-noise/list-template-overrides',
	'signal-noise/get-rss-stats',
	'signal-noise/list-cron-events',
	'signal-noise/get-cron-history',
	'signal-noise/run-insights-scan',
	'signal-noise/get-insights',
);
foreach ( $denied_diagnostics as $slug ) {
	$args = 'signal-noise/get-cron-history' === $slug ? array( 'hook' => 'x' ) : array();
	$res  = wp_get_ability( $slug )->execute( $args );
	ap_true( is_wp_error( $res ), "$slug: subscriber denied" );
	ap_eq( 'ability_invalid_permissions', $res->get_error_code(), "$slug: permission-denial code" );
}

ap_reset_caps();

// ════════════════════════════════════════════════════════════════════
// Category: read/diagnostics — required + enum validation
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: read/diagnostics — required + enum validation\n";

// get-cron-history: missing hook
$res = wp_get_ability( 'signal-noise/get-cron-history' )->execute( array() );
ap_true( is_wp_error( $res ), 'get-cron-history: missing hook → WP_Error' );

// ════════════════════════════════════════════════════════════════════
// Category: destructive ops — capability gating + idempotency
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: destructive ops — capability gating + idempotency\n";

ap_reset_caps();

// purge-all-caches: delegates through filter. This harness defines no
// sn_cf_is_configured (CF module absent), so the v10.4.1 fail-loud contract
// applies: the CF leg cannot run → ok=false + cloudflare.status=not_configured
// (the pre-v10.4.1 blanket ok=true here was the 2026-07-29 stale-edge lie).
$out1 = wp_get_ability( 'signal-noise/purge-all-caches' )->execute( array() );
ap_true( is_array( $out1 ) && isset( $out1['ok'], $out1['message'], $out1['count'], $out1['cloudflare'] ), 'purge-all-caches: required keys' );
ap_eq( false, $out1['ok'], 'purge-all-caches: ok=false when the CF leg cannot run (fail-loud, v10.4.1)' );
ap_eq( 'not_configured', $out1['cloudflare']['status'], 'purge-all-caches: cloudflare.status=not_configured without the CF module' );
ap_eq( 0, $out1['count'], 'purge-all-caches: count=0 without include_template_overrides' );

// Idempotency: second call → same shape, same outcome
$out2 = wp_get_ability( 'signal-noise/purge-all-caches' )->execute( array() );
ap_eq( $out1, $out2, 'purge-all-caches: idempotent (second call identical)' );

// purge-all-caches with include_template_overrides=true → count from filter
$out3 = wp_get_ability( 'signal-noise/purge-all-caches' )->execute( array( 'include_template_overrides' => true ) );
ap_eq( 2, $out3['count'], 'purge-all-caches: include_template_overrides triggers filter count' );

// clear-template-overrides
$out = wp_get_ability( 'signal-noise/clear-template-overrides' )->execute( array() );
ap_true( is_array( $out ) && isset( $out['ok'], $out['count'], $out['message'] ), 'clear-template-overrides: required keys' );
ap_eq( 2, $out['count'], 'clear-template-overrides: 2 cleared per filter' );

// Capability denial — destructive ops all gated by manage_options.
$GLOBALS['__test_user_caps'] = array( 'read' => true );

$denied_destructive = array(
	'signal-noise/purge-all-caches',
	'signal-noise/clear-template-overrides',
);
foreach ( $denied_destructive as $slug ) {
	$res = wp_get_ability( $slug )->execute( array() );
	ap_true( is_wp_error( $res ), "$slug: subscriber denied" );
	ap_eq( 'ability_invalid_permissions', $res->get_error_code(), "$slug: permission-denial code" );
}

ap_reset_caps();

// unschedule-cron-event — happy path (non-SN hook)
$out = wp_get_ability( 'signal-noise/unschedule-cron-event' )->execute( array(
	'hook' => 'wp_version_check',
	'args' => array(),
) );
ap_true( is_array( $out ) && isset( $out['success'], $out['cleared'] ), 'unschedule-cron-event: required keys' );
ap_eq( true, $out['success'], 'unschedule-cron-event: success=true for non-SN hook' );

// unschedule-cron-event, by the signature list-cron-events gives
wp_get_ability( 'signal-noise/unschedule-cron-event' )->execute( array( 'hook' => 'wp_version_check', 'args_signature' => '40cd750bba9870f18aada2478b24840a' ) );
ap_eq( array( 'wp_version_check', array(), '40cd750bba9870f18aada2478b24840a' ), $GLOBALS['__unschedule_called_with'], 'unschedule-cron-event: args_signature reaches the impl' );

$out = wp_get_ability( 'signal-noise/unschedule-cron-event' )->execute( array( 'hook' => 'wp_version_check', 'args' => array( 'Read this aloud' ) ) );
ap_eq( array( array( 'Read this aloud' ), array(), 1 ), array( $GLOBALS['__unschedule_called_with'][1], $out['args'], $out['cleared'] ), 'unschedule-cron-event: the args reach the impl, and the answer shows them as list-cron-events does' );

// unschedule-cron-event — refuses SN-owned hook
$res = wp_get_ability( 'signal-noise/unschedule-cron-event' )->execute( array(
	'hook' => 'sn_analytics_rollup',
	'args' => array(),
) );
ap_true( is_wp_error( $res ), 'unschedule-cron-event: refuses SN-owned hook' );
ap_eq( 'sn_owned', $res->get_error_code(), 'unschedule-cron-event: sn_owned code' );

// unschedule-cron-event — missing hook
$res = wp_get_ability( 'signal-noise/unschedule-cron-event' )->execute( array() );
ap_true( is_wp_error( $res ), 'unschedule-cron-event: missing hook → WP_Error' );

// ════════════════════════════════════════════════════════════════════
// Category: regenerate-og-card — edit_post permission_callback
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: regenerate-og-card (edit_post gating)\n";

ap_reset_caps();

// Missing required post_id
$res = wp_get_ability( 'signal-noise/regenerate-og-card' )->execute( array() );
ap_true( is_wp_error( $res ), 'regenerate-og-card: missing post_id → WP_Error' );
ap_eq( 'ability_invalid_input', $res->get_error_code(), 'regenerate-og-card: invalid-input' );

// edit_post denied
$GLOBALS['__test_edit_post_ok'] = false;
$res = wp_get_ability( 'signal-noise/regenerate-og-card' )->execute( array( 'post_id' => 200 ) );
ap_true( is_wp_error( $res ), 'regenerate-og-card: edit_post denied → WP_Error' );
ap_eq( 'ability_invalid_permissions', $res->get_error_code(), 'regenerate-og-card: permission-denial' );

// Happy path (edit_post allowed)
$GLOBALS['__test_edit_post_ok'] = true;
$GLOBALS['__test_og_card_ok']   = true;
$out = wp_get_ability( 'signal-noise/regenerate-og-card' )->execute( array( 'post_id' => 200 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['image_url'], $out['message'] ), 'regenerate-og-card: required keys' );
ap_eq( true, $out['ok'], 'regenerate-og-card: ok=true' );
ap_true( false !== strpos( $out['image_url'], 'post-200.png' ), 'regenerate-og-card: image_url contains post id' );

// Non-existent post → snt_post_not_found from the SUT callback
$res = wp_get_ability( 'signal-noise/regenerate-og-card' )->execute( array( 'post_id' => 99999 ) );
ap_true( is_wp_error( $res ), 'regenerate-og-card: missing post → WP_Error' );
ap_eq( 'snt_post_not_found', $res->get_error_code(), 'regenerate-og-card: snt_post_not_found code' );

// OG card generator returns false → snt_og_failed
$GLOBALS['__test_og_card_ok'] = false;
$res = wp_get_ability( 'signal-noise/regenerate-og-card' )->execute( array( 'post_id' => 200 ) );
ap_true( is_wp_error( $res ), 'regenerate-og-card: failed generation → WP_Error' );
ap_eq( 'snt_og_failed', $res->get_error_code(), 'regenerate-og-card: snt_og_failed code' );
$GLOBALS['__test_og_card_ok'] = true;

// ════════════════════════════════════════════════════════════════════
// Category: generative AI abilities — happy path + gating
// ════════════════════════════════════════════════════════════════════

echo "\nCategory: generative AI abilities — happy path + gating\n";

ap_reset_caps();

// ai-generate-meta-description happy path
$out = wp_get_ability( 'signal-noise/ai-generate-meta-description' )->execute( array( 'post_id' => 200 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['description'], $out['length'] ), 'ai-generate-meta-description: required keys' );
ap_eq( true, $out['ok'], 'ai-generate-meta-description: ok=true' );

// ai-generate-og-card-title happy path
$out = wp_get_ability( 'signal-noise/ai-generate-og-card-title' )->execute( array( 'post_id' => 200 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['title'], $out['card_regenerated'] ), 'ai-generate-og-card-title: required keys' );
ap_eq( true, $out['card_regenerated'], 'ai-generate-og-card-title: card_regenerated=true' );

// ai-generate-excerpt happy path
$out = wp_get_ability( 'signal-noise/ai-generate-excerpt' )->execute( array( 'post_id' => 200 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['excerpt'], $out['words'] ), 'ai-generate-excerpt: required keys' );

// Generative AI: edit_post denied
$GLOBALS['__test_edit_post_ok'] = false;
$denied_ai = array(
	'signal-noise/ai-generate-meta-description',
	'signal-noise/ai-generate-og-card-title',
	'signal-noise/ai-generate-excerpt',
);
foreach ( $denied_ai as $slug ) {
	$res = wp_get_ability( $slug )->execute( array( 'post_id' => 200 ) );
	ap_true( is_wp_error( $res ), "$slug: edit_post denied" );
	ap_eq( 'ability_invalid_permissions', $res->get_error_code(), "$slug: permission-denial code" );
}
$GLOBALS['__test_edit_post_ok'] = true;

// Generative AI: missing post_id
foreach ( $denied_ai as $slug ) {
	$res = wp_get_ability( $slug )->execute( array() );
	ap_true( is_wp_error( $res ), "$slug: missing post_id → WP_Error" );
	ap_eq( 'ability_invalid_input', $res->get_error_code(), "$slug: invalid-input code" );
}

/* ════════════════════════════════════════════════════════════════════
 * v4.0.0 — AI health suggest+apply abilities (4 abilities, 16 asserts)
 * ════════════════════════════════════════════════════════════════════ */

ap_reset_caps();

// ── ai-alt-suggest — happy path ─────────────────────────────────────
$out = wp_get_ability( 'signal-noise/ai-alt-suggest' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['suggestion'], $out['attachment_id'] ), 'ai-alt-suggest: required keys' );
ap_eq( true, $out['ok'], 'ai-alt-suggest: ok=true' );
ap_eq( 1234, $out['attachment_id'], 'ai-alt-suggest: attachment_id echo' );
ap_true( isset( $out['thumbnail_url'] ), 'ai-alt-suggest: thumbnail_url key present' );
ap_eq( 'https://example.com/wp-content/uploads/thumb-1234.jpg', $out['thumbnail_url'], 'ai-alt-suggest: thumbnail_url value matches stub' );
ap_true( isset( $out['filename'] ), 'ai-alt-suggest: filename key present' );

// ── ai-alt-suggest — edit_post denied ───────────────────────────────
$GLOBALS['__test_edit_post_ok'] = false;
$res = wp_get_ability( 'signal-noise/ai-alt-suggest' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_wp_error( $res ), 'ai-alt-suggest: edit_post denied → WP_Error' );
ap_eq( 'ability_invalid_permissions', $res->get_error_code(), 'ai-alt-suggest: permission-denial code' );
$GLOBALS['__test_edit_post_ok'] = true;

// ── ai-alt-apply — happy path ───────────────────────────────────────
$out = wp_get_ability( 'signal-noise/ai-alt-apply' )->execute( array( 'attachment_id' => 1234, 'alt_text' => 'A red barn at dusk.' ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['attachment_id'], $out['written_alt'] ), 'ai-alt-apply: required keys' );
ap_eq( 'A red barn at dusk.', $out['written_alt'], 'ai-alt-apply: written_alt echo' );

// ── ai-alt-apply — missing alt_text → schema validation ─────────────
$res = wp_get_ability( 'signal-noise/ai-alt-apply' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_wp_error( $res ), 'ai-alt-apply: missing alt_text → WP_Error' );
ap_eq( 'ability_invalid_input', $res->get_error_code(), 'ai-alt-apply: invalid-input code' );

// ── ai-drift-suggest — happy path ───────────────────────────────────
$drift_input = array(
	'post_id'         => 200,
	'phrase'          => 'recently',
	'position'        => 145,
	'context_snippet' => 'we recently shipped a new feature that',
);
$out = wp_get_ability( 'signal-noise/ai-drift-suggest' )->execute( $drift_input );
ap_true( is_array( $out ) && isset( $out['ok'], $out['suggestion'], $out['fingerprint'] ), 'ai-drift-suggest: required keys' );
ap_eq( 32, strlen( $out['fingerprint'] ), 'ai-drift-suggest: fingerprint is md5 (32 hex chars)' );

// ── ai-drift-suggest — missing required field ───────────────────────
$res = wp_get_ability( 'signal-noise/ai-drift-suggest' )->execute( array( 'post_id' => 200 ) );
ap_true( is_wp_error( $res ), 'ai-drift-suggest: missing phrase → WP_Error' );
ap_eq( 'ability_invalid_input', $res->get_error_code(), 'ai-drift-suggest: invalid-input code' );

// ── ai-drift-apply — happy path ─────────────────────────────────────
// v4.1.1: context_snippet is now required (used by the impl to resolve raw
// post_content position via the locator). Test fixture forwards it unchanged.
$apply_input = array(
	'post_id'         => 200,
	'phrase'          => 'recently',
	'position'        => 145,
	'replacement'     => 'in early 2025',
	'fingerprint'     => 'goodfingerprint000000000000000000',
	'context_snippet' => 'we recently shipped a new feature that',
);
$out = wp_get_ability( 'signal-noise/ai-drift-apply' )->execute( $apply_input );
ap_true( is_array( $out ) && isset( $out['ok'], $out['replaced'], $out['with'] ), 'ai-drift-apply: required keys' );
ap_eq( 'in early 2025', $out['with'], 'ai-drift-apply: with echo' );

// ── ai-drift-apply — fingerprint conflict ───────────────────────────
$conflict_input = array_merge( $apply_input, array( 'fingerprint' => 'badfingerprint' ) );
$res = wp_get_ability( 'signal-noise/ai-drift-apply' )->execute( $conflict_input );
ap_true( is_wp_error( $res ), 'ai-drift-apply: fingerprint mismatch → WP_Error' );
ap_eq( 'snt_ai_apply_conflict', $res->get_error_code(), 'ai-drift-apply: snt_ai_apply_conflict code' );

// ── ai-drift-apply — missing context_snippet → schema validation (v4.1.1) ──
$missing_ctx_input = $apply_input;
unset( $missing_ctx_input['context_snippet'] );
$res = wp_get_ability( 'signal-noise/ai-drift-apply' )->execute( $missing_ctx_input );
ap_true( is_wp_error( $res ), 'ai-drift-apply: missing context_snippet → WP_Error' );
ap_eq( 'ability_invalid_input', $res->get_error_code(), 'ai-drift-apply: invalid-input code (v4.1.1 schema)' );

// ── ai-alt-inline-suggest — happy path ──────────────────────────────
$inline_input = array(
	'post_id'   => 200,
	'image_src' => 'https://example.com/wp-content/uploads/2026/05/foo.png',
);
$out = wp_get_ability( 'signal-noise/ai-alt-inline-suggest' )->execute( $inline_input );
ap_true( is_array( $out ) && isset( $out['ok'], $out['suggestion'], $out['post_id'], $out['image_src'] ), 'ai-alt-inline-suggest: required keys' );
ap_eq( true, $out['ok'], 'ai-alt-inline-suggest: ok=true' );

// ── ai-alt-inline-suggest — edit_post denied ────────────────────────
$GLOBALS['__test_edit_post_ok'] = false;
$res = wp_get_ability( 'signal-noise/ai-alt-inline-suggest' )->execute( $inline_input );
ap_true( is_wp_error( $res ), 'ai-alt-inline-suggest: edit_post denied → WP_Error' );
ap_eq( 'ability_invalid_permissions', $res->get_error_code(), 'ai-alt-inline-suggest: permission-denial code' );
$GLOBALS['__test_edit_post_ok'] = true;

// ── ai-alt-inline-suggest — missing required field ──────────────────
$res = wp_get_ability( 'signal-noise/ai-alt-inline-suggest' )->execute( array( 'post_id' => 200 ) );
ap_true( is_wp_error( $res ), 'ai-alt-inline-suggest: missing image_src → WP_Error' );
ap_eq( 'ability_invalid_input', $res->get_error_code(), 'ai-alt-inline-suggest: invalid-input code' );

// ── ai-alt-inline-suggest — img not in post ─────────────────────────
$res = wp_get_ability( 'signal-noise/ai-alt-inline-suggest' )->execute( array(
	'post_id'   => 200,
	'image_src' => 'broken',
) );
ap_true( is_wp_error( $res ), 'ai-alt-inline-suggest: img not in post → WP_Error' );
ap_eq( 'snt_ai_img_not_found', $res->get_error_code(), 'ai-alt-inline-suggest: snt_ai_img_not_found code' );

ap_reset_caps();

/* ════════════════════════════════════════════════════════════════════
 * v4.1.0 — AI orphan suggest+apply abilities (2 abilities)
 * ════════════════════════════════════════════════════════════════════ */

ap_reset_caps();

// ── ai-orphan-suggest — happy path (verdict=delete) ────────────────
$out = wp_get_ability( 'signal-noise/ai-orphan-suggest' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['verdict'], $out['reason'], $out['attachment_id'], $out['thumbnail_url'], $out['filename'] ), 'ai-orphan-suggest: required keys' );
ap_eq( true, $out['ok'], 'ai-orphan-suggest: ok=true' );
ap_eq( 'delete', $out['verdict'], 'ai-orphan-suggest: verdict=delete for attachment 1234' );
ap_eq( 1234, $out['attachment_id'], 'ai-orphan-suggest: attachment_id echo' );
ap_eq( 'https://example.com/wp-content/uploads/thumb-1234.jpg', $out['thumbnail_url'], 'ai-orphan-suggest: thumbnail_url matches stub' );

// ── ai-orphan-suggest — happy path (verdict=keep) ──────────────────
$out = wp_get_ability( 'signal-noise/ai-orphan-suggest' )->execute( array( 'attachment_id' => 1235 ) );
ap_eq( 'keep', $out['verdict'], 'ai-orphan-suggest: verdict=keep for attachment 1235' );
ap_true( isset( $out['reason'] ) && '' !== $out['reason'], 'ai-orphan-suggest: reason non-empty for keep verdict' );

// ── ai-orphan-suggest — malformed JSON → unsure fallback ───────────
$out = wp_get_ability( 'signal-noise/ai-orphan-suggest' )->execute( array( 'attachment_id' => 1236 ) );
ap_eq( 'unsure', $out['verdict'], 'ai-orphan-suggest: malformed JSON → verdict=unsure' );
ap_true( false !== strpos( $out['reason'], 'parsed' ), 'ai-orphan-suggest: unsure reason mentions parse fallback' );

// ── ai-orphan-suggest — non-image attachment → WP_Error ────────────
$res = wp_get_ability( 'signal-noise/ai-orphan-suggest' )->execute( array( 'attachment_id' => 9999 ) );
ap_true( is_wp_error( $res ), 'ai-orphan-suggest: non-image → WP_Error' );
ap_eq( 'snt_ai_not_attachment', $res->get_error_code(), 'ai-orphan-suggest: snt_ai_not_attachment code' );

// ── ai-orphan-apply — happy path ───────────────────────────────────
$out = wp_get_ability( 'signal-noise/ai-orphan-apply' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_array( $out ) && isset( $out['ok'], $out['attachment_id'], $out['deleted'] ), 'ai-orphan-apply: required keys' );
ap_eq( true, $out['ok'], 'ai-orphan-apply: ok=true' );
ap_eq( true, $out['deleted'], 'ai-orphan-apply: deleted=true' );
ap_eq( 1234, $out['attachment_id'], 'ai-orphan-apply: attachment_id echo' );

// ── ai-orphan-apply — delete_post denied ───────────────────────────
$GLOBALS['__test_delete_post_ok'] = false;
$res = wp_get_ability( 'signal-noise/ai-orphan-apply' )->execute( array( 'attachment_id' => 1234 ) );
ap_true( is_wp_error( $res ), 'ai-orphan-apply: delete_post denied → WP_Error' );
ap_eq( 'ability_invalid_permissions', $res->get_error_code(), 'ai-orphan-apply: permission-denial code' );
$GLOBALS['__test_delete_post_ok'] = true;

// ── ai-orphan-apply — vanished mid-flight (attachment_id 9999) ─────
$res = wp_get_ability( 'signal-noise/ai-orphan-apply' )->execute( array( 'attachment_id' => 9999 ) );
ap_true( is_wp_error( $res ), 'ai-orphan-apply: vanished → WP_Error' );
ap_eq( 'snt_ai_not_attachment', $res->get_error_code(), 'ai-orphan-apply: snt_ai_not_attachment code' );

/* ════════════════════════════════════════════════════════════════════
 * v4.3.0 — pattern-adoption Suggest+Apply abilities (2 abilities)
 *
 * The wp_register_ability stub in this file stores entries as
 *   $GLOBALS['__test_registered_abilities'][ $slug ] = $args
 * (the slug is the KEY, the config is the VALUE directly — no nested
 * 'slug' / 'args' keys). Shape-check assertions reflect that.
 * ════════════════════════════════════════════════════════════════════ */

echo "\nv4.3.0: pattern-adoption abilities registration\n";

$registered_slugs = array_keys( $GLOBALS['__test_registered_abilities'] );
ap_true( in_array( 'signal-noise/pattern-adoption-suggest', $registered_slugs, true ), 'v4.3.0: pattern-adoption-suggest ability registered' );
ap_true( in_array( 'signal-noise/pattern-adoption-apply',   $registered_slugs, true ), 'v4.3.0: pattern-adoption-apply ability registered' );

// Shape check on suggest
$suggest_ability = $GLOBALS['__test_registered_abilities']['signal-noise/pattern-adoption-suggest'] ?? null;
ap_true( is_array( $suggest_ability ), 'v4.3.0: pattern-adoption-suggest entry retrievable' );
ap_eq( 'ai-generation', $suggest_ability['category'], 'v4.3.0: pattern-adoption-suggest category = ai-generation' );
ap_true( isset( $suggest_ability['input_schema']['properties']['post_id'] ), 'v4.3.0: pattern-adoption-suggest input has post_id' );
ap_true( isset( $suggest_ability['input_schema']['properties']['block_fingerprint'] ), 'v4.3.0: pattern-adoption-suggest input has block_fingerprint' );
ap_true( isset( $suggest_ability['input_schema']['properties']['pattern_type'] ), 'v4.3.0: pattern-adoption-suggest input has pattern_type' );
ap_true( isset( $suggest_ability['output_schema']['properties']['suggestion_markup'] ), 'v4.3.0: pattern-adoption-suggest output has suggestion_markup' );

// Shape check on apply
$apply_ability = $GLOBALS['__test_registered_abilities']['signal-noise/pattern-adoption-apply'] ?? null;
ap_true( is_array( $apply_ability ), 'v4.3.0: pattern-adoption-apply entry retrievable' );
ap_eq( 'ai-generation', $apply_ability['category'], 'v4.3.0: pattern-adoption-apply category = ai-generation' );
ap_true( isset( $apply_ability['input_schema']['properties']['replacement_markup'] ), 'v4.3.0: pattern-adoption-apply input has replacement_markup' );

// ─── v4.6.0 NEW ABILITIES ─────────────────────────────────────────────
echo "\n[v4.6.0] new abilities (run-cron-event, pattern-adoption-scan; Plausible × 3 removed in v6.0.0; pattern-adoption-dismiss unified into dismiss-candidate, removed v8.0.0):\n";

$v460_new = array(
	'signal-noise/run-cron-event',
	'signal-noise/pattern-adoption-scan',
);

foreach ( $v460_new as $slug ) {
	ap_true( null !== wp_get_ability( $slug ), "v4.6.0: ability registered: $slug" );
}

// v4.10.0's list-abilities meta-ability was removed in v8.0.0 (deprecated
// 7.7.0) — the core catalogue endpoint GET /wp-abilities/v1/abilities is the
// replacement, so there is no plugin-side catalogue behavior left to test.
// tests/abilities-removals-v8.php guards the absence.

// ─── Category completeness + ordering (WP 6.9.0 doing_it_wrong fix) ───
echo "\nCategory: ability-category completeness + ordering (WP 6.9.0 doing_it_wrong guard)\n";

// Every category cited by every ability this suite registered (across the
// orchestrator's files + abilities-analytics.php, loaded above) must have
// been registered on wp_abilities_api_categories_init — the wp_register_ability()
// stub above bails (like the real registry) and records a _doing_it_wrong
// if not. This is the general regression guard: it fails RED for ANY
// category the plugin cites but never registers, not just 'analytics'.
ap_eq( array(), $GLOBALS['__test_doing_it_wrong'], 'zero _doing_it_wrong calls across every ability registered (every cited category was registered first)' );

$cited_categories = array();
foreach ( $GLOBALS['__test_registered_abilities'] as $config ) {
	$cat = (string) ( $config['category'] ?? '' );
	if ( '' !== $cat ) {
		$cited_categories[ $cat ] = true;
	}
}
$missing_categories = array_values( array_diff( array_keys( $cited_categories ), array_keys( $GLOBALS['__test_registered_categories'] ) ) );
ap_eq( array(), $missing_categories, 'every cited category exists in the registered-categories set' );

// The specific regression: both analytics abilities registered (they would
// have silently failed to — returning null, no _doing_it_wrong swallowed —
// if 'analytics' were still missing from inc/abilities-categories.php).
ap_true( isset( $GLOBALS['__test_registered_abilities']['signal-noise/get-analytics-summary'] ), 'get-analytics-summary registered (analytics category present)' );
ap_true( isset( $GLOBALS['__test_registered_abilities']['signal-noise/get-analytics-events'] ), 'get-analytics-events registered (analytics category present)' );
ap_eq( 'analytics', $GLOBALS['__test_registered_abilities']['signal-noise/get-analytics-summary']['category'] ?? null, 'get-analytics-summary cites the analytics category' );
ap_eq( 'analytics', $GLOBALS['__test_registered_abilities']['signal-noise/get-analytics-events']['category'] ?? null, 'get-analytics-events cites the analytics category' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
