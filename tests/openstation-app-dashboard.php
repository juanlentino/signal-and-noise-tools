<?php
/**
 * The S&N Dashboard native window (apps/sn-dashboard): the definition and the frame.
 *
 * What v13.104.0 shipped painted the classic page's wp-admin markup inside a
 * framework window with the tab in state; the owner's verdict on live was
 * "nothing was ported, I've even lost the tabs". This suite pins the rebuild:
 * the framework's tabs from the registry, one session per tab, the kit frame
 * around every leaf, and -- the port-complete guard -- a kit painter for EVERY
 * leaf of every tab, so the classic scaffold cannot ship.
 *
 * Run: php tests/openstation-app-dashboard.php
 */

// The framework stubs the app file needs.
namespace OpenStation {
	class App {
		public $id; public $title; public $icon; public $placement; public $caps = array(); public $state = array();
		public $actions = array(); public $view; public $mount; public $buttons = array(); public $tabs = array(); public $size = array(); public $min = array();
		public static function define( $id ) { $a = new self(); $a->id = $id; return $a; }
		public function title( $t ) { $this->title = $t; return $this; }
		public function icon( $i ) { $this->icon = $i; return $this; }
		public function size( $w, $h ) { $this->size = array( $w, $h ); return $this; }
		public function min_size( $w, $h ) { $this->min = array( $w, $h ); return $this; }
		public function placement( $p ) { $this->placement = $p; return $this; }
		public function capabilities( ...$c ) { $this->caps = $c; return $this; }
		public function state( array $d ) { $this->state = $d; return $this; }
		public function title_bar_button( $id, array $a ) { $this->buttons[ $id ] = $a; return $this; }
		public function window_action( $id, array $a ) { return $this; }
		public function tab( $v, array $a = array() ) { $this->tabs[ $v ] = $a; return $this; }
		public function mount( callable $cb ) { $this->mount = $cb; return $this; }
		public function action( $n, callable $cb ) { $this->actions[ $n ] = $cb; return $this; }
		public function view( callable $cb ) { $this->view = $cb; return $this; }
	}
}
namespace OpenStation\App {
	class State {
		private $v;
		public function __construct( array $defaults, array $in = array() ) { $this->v = array_merge( $defaults, $in ); }
		public function get( $k ) { return $this->v[ $k ] ?? null; }
		public function set( $k, $x ) { if ( array_key_exists( $k, $this->v ) ) { $this->v[ $k ] = $x; } return $this; }
		public function all() { return $this->v; }
	}
	class Os {
		public $view = ''; public $params = array(); public $toasts = array(); public $badges = array(); public $opened = array(); public $refresh = 0;
		public function param( $k, $f = null ) { return $this->params[ $k ] ?? $f; }
		public function toast( $m ) { $this->toasts[] = $m; return $this; }
		public function badge( $n ) { $this->badges[] = $n; return $this; }
		public function open_url( $u, $t = '', $i = '' ) { $this->opened[] = $u; return $this; }
		public function refresh_menu() { $this->refresh++; return $this; }
	}
}
namespace {
	defined( 'SNT_VERSION' ) || define( 'SNT_VERSION', '2026.10.7' );
	defined( 'SNT_URL' ) || define( 'SNT_URL', 'https://example.test/wp-content/plugins/signal-and-noise-tools/' );
	// The capability gate, switchable: the harness's own stub answers true
	// forever, and a pin that cannot set it false cannot watch a guard refuse.
	$GLOBALS['__can'] = true;
	if ( ! function_exists( 'current_user_can' ) ) { function current_user_can( $cap ) { return (bool) $GLOBALS['__can']; } }
	require_once __DIR__ . '/lib/os-leaf-harness.php';
	require_once dirname( __DIR__ ) . '/inc/admin-tabs.php';
	// The host seam the app requires, stubbed to the pieces the definition touches.
	if ( ! function_exists( 'snt_os_host_resolve_sub' ) ) { function snt_os_host_resolve_sub( $tab, $sub ) { return (string) $sub; } }
	if ( ! function_exists( 'snt_os_host_params' ) ) { function snt_os_host_params( array $in ) { $out = array(); foreach ( $in as $k => $v ) { if ( 0 === strpos( (string) $k, 'sn_' ) ) { $out[ $k ] = $v; } } return $out; } }
	if ( ! function_exists( 'snt_os_host_expand' ) ) { function snt_os_host_expand( array $a ) { return $a; } }
	if ( ! function_exists( 'snt_os_host_is_admin_url' ) ) { function snt_os_host_is_admin_url( $u ) { return 0 === strpos( (string) $u, 'https://example.test/wp-admin/' ); } }
	if ( ! function_exists( 'snt_os_host_notice' ) ) { function snt_os_host_notice( $flash ) { return '' === $flash ? null : array( 'success', 'Saved: ' . $flash ); } }
	if ( ! function_exists( 'snt_os_host_toast_text' ) ) { function snt_os_host_toast_text( $n ) { return strip_tags( (string) $n[1] ); } }
	$GLOBALS['__replays'] = array();
	if ( ! function_exists( 'snt_os_host_replay' ) ) {
		function snt_os_host_replay( array $values, $page, array $get = array(), $pipeline = '' ) {
			$GLOBALS['__replays'][] = compact( 'values', 'page', 'get', 'pipeline' );
			return array( 'ok' => true, 'flash' => 'purged', 'target' => array( 'tab' => $get['tab'], 'sub' => $get['sub'], 'anchor' => '' ), 'reason' => '', 'detail' => '', 'pipeline' => 'shared', 'params' => array(), 'post' => array() );
		}
	}
	// inc/openstation-host.php is not loaded (it drags the capture); the app file requires it, so satisfy the require with the loaded frame.
	$GLOBALS['__snt_host_stub'] = true;
	set_include_path( get_include_path() );
	$app_file = SNT_PATH . 'apps/sn-dashboard/sn-dashboard.os.php';
	$src      = (string) file_get_contents( $app_file );
	$src      = str_replace( "require_once dirname( __DIR__, 2 ) . '/inc/openstation-host.php';", "require_once dirname( __DIR__, 2 ) . '/inc/openstation-host-assets.php';", $src );
	$src      = str_replace( "require_once __DIR__ . '/parts/nav.php';", '', $src );
	$src      = str_replace( "require_once __DIR__ . '/parts/frame.php';", '', $src );
	$src      = str_replace( 'require_once $sn_dashboard_leaf_file;', 'require_once $sn_dashboard_leaf_file; // painters', $src );
	$src      = str_replace( '<?php', '', $src );
	$tmp      = tempnam( sys_get_temp_dir(), 'snt-app-' ) . '.php';
	file_put_contents( $tmp, '<?php ' . str_replace( '__DIR__', "'" . dirname( $app_file ) . "'", $src ) );
	$app = require $tmp;
	unlink( $tmp );

	$pass = 0; $fail = 0;
	function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

	echo "Group 1: the window\n";
	ok( 'sn-dashboard' === $app->id && 'S&N Home' === $app->title && SNT_URL . 'assets/icons/sn-home.svg?ver=' . SNT_VERSION === $app->icon && 'dock' === $app->placement, 'the stable id keeps placement while the native surface is named S&N Home' );
	ok( array( 'sub', 'anchor', 'flash', 'notice', 'noticed', 'params', 'post', 'filter', 'saved', 'answered', 'landed' ) === array_keys( $app->state ) && '' === $app->state['noticed'] && '' === $app->state['filter'] && false === $app->state['saved'] && '' === $app->state['answered'] && '' === $app->state['landed'], 'state has NO tab: the tab is the session (the framework`s), only the leaf, the anchor, the last write and the leaf it belongs to, a leaf`s text filter (#1604, written by os-bind through the built-in set) and the params last read (2026-10-12) are state' );
	ok( array( 'go', 'post', 'door', 'refresh', 'reopen', 'poll', 'cron_run', 'cron_unschedule' ) === array_keys( $app->actions ), 'eight actions: go, post, door, refresh, reopen, poll, cron_run, cron_unschedule (#1604)' );
	$tabs = array();
	foreach ( sn_admin_top_tabs() as $t ) { if ( 'dashboard' !== $t['tab'] ) { $tabs[ $t['tab'] ] = $t['label']; } }
	ok( array_keys( $tabs ) === array_keys( $app->tabs ) && array_values( $tabs ) === array_column( $app->tabs, 'label' ), 'the framework`s tabs are the registry`s eight tabs after Dashboard, in order, with the registry`s labels: ' . implode( ', ', array_keys( $app->tabs ) ) );
	$positions = array_column( $app->tabs, 'position' ); $sorted = $positions; sort( $sorted );
	ok( $positions === $sorted && count( array_unique( $positions ) ) === 8 && ! in_array( false, array_map( 'is_callable', array_column( $app->tabs, 'view' ) ), true ), 'each tab has a view callable and an ascending, distinct position' );
	ok( is_callable( $app->view ), 'the main view is the Dashboard tab' );
	$args = snt_os_host_window_args( array( 'styles' => array(), 'scripts' => array() ), 'sn-dashboard' );
	ok( 'Dashboard' === ( $args['main_tab_label'] ?? null ), 'the first tab is labelled Dashboard through the window args, not the window title' );
	ok( in_array( 'snt-os-app', $args['styles'], true ) && in_array( 'snt-sn-dashboard-app', $args['styles'], true ) && in_array( 'snt-os-kit', $args['scripts'], true ) && ! in_array( 'snt-os-host', $args['styles'], true ), 'the window carries the shared app sheet, its own sheet and the companion script -- and NOT the light-canvas sheet' );

	echo "\nGroup 2: the frame\n";
	$os = new \OpenStation\App\Os();
	ok( 'dashboard' === \SignalNoise\OpenStationHost\Dashboard\current_tab( $os ), 'no view names the Dashboard tab' );
	$os->view = 'main';
	ok( 'dashboard' === \SignalNoise\OpenStationHost\Dashboard\current_tab( $os ), 'main IS the Dashboard tab' );
	$os->view = 'monitoring';
	ok( 'monitoring' === \SignalNoise\OpenStationHost\Dashboard\current_tab( $os ), 'a tab slug is itself' );
	ok( array( 'performance', 'redirects', 'broken-links' ) === array_keys( \SignalNoise\OpenStationHost\Dashboard\leaves_for( 'site' ) ), 'a tab`s leaves come from the registry in its order' );
	ok( array() === \SignalNoise\OpenStationHost\Dashboard\leaves_for( 'dashboard' ), 'the Dashboard tab has no leaves' );
	$st = new \OpenStation\App\State( $app->state, array( 'sub' => 'redirects' ) );
	ok( 'redirects' === \SignalNoise\OpenStationHost\Dashboard\active_sub( 'site', $st ), 'the state`s sub is the active leaf when the tab has it' );
	$st = new \OpenStation\App\State( $app->state, array( 'sub' => 'health' ) );
	ok( 'performance' === \SignalNoise\OpenStationHost\Dashboard\active_sub( 'site', $st ), 'a sub from another tab falls back to the tab`s first leaf (Performance, since Identity & SEO left for Settings > General)' );
	$st = new \OpenStation\App\State( $app->state, array( 'sub' => 'identity-and-seo' ) );
	ok( 'performance' === \SignalNoise\OpenStationHost\Dashboard\active_sub( 'site', $st ), 'a Site session still holding the leaf that left falls back the same way, never a blank' );
	ok( '' === \SignalNoise\OpenStationHost\Dashboard\active_sub( 'dashboard', $st ), 'a landing tab has no sub' );
	$view = \SignalNoise\OpenStationHost\Dashboard\tab_view( 'dashboard' );
	ob_start();
	call_user_func( $view, $st, $os );
	$html = (string) ob_get_clean();
	ok( 0 === strpos( $html, '<div class="snt-app" data-os-app="sn-dashboard" data-snt-tab="dashboard" data-snt-layout="dashboard"' )
		&& false !== strpos( $html, '<os-app-frame contained><div class="snt-leaf" data-snt-leaf="">' ),
		'the frame is the kit\'s os-app-frame around one leaf, contained on Home because the rail and the main own their scrolling (#1617)' );
	$css = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/sn-dashboard.css' );
	ok( false !== strpos( $css, 'height: 100%' ) && false === strpos( $css, '.snt-dashboard-body' )
		&& 1 === preg_match( '/os-app-frame::part\( content \)\s*\{[^}]*scrollbar-gutter: stable/', $css ),
		'the frame\'s content part, not the whole document, owns the scroll; no .snt-dashboard-body selector remains' );
	ok( false !== strpos( $css, '.snt-leaf os-section' ) && false !== strpos( $css, 'margin-block-end: 0' )
		&& false !== strpos( $css, '@container snt-dashboard' ),
		'the Dashboard cancels the settings-section margin collision and reflows from its window container' );
	ok( false !== strpos( $css, '.snt-home-heading' ) && false !== strpos( $css, 'data-os-mode="mobile"' )
		&& false !== strpos( $css, 'font-size: 16px' ) && false !== strpos( $css, 'safe-area-inset-bottom' ),
		'S&N Home has an orientation hook and its mobile PWA form and safe-area foundation' );
	ok( array( 'sn_action' => 'full_reset', '_wpnonce' => 'n1' ) === \SignalNoise\OpenStationHost\Dashboard\posted_values( array( 'action' => 'full_reset', 'nonce' => 'n1' ) ), 'a one-click button`s action + nonce become the two fields the classic form carried' );
	ok( array( 'sn_action' => 'x', 'login_slug' => 'y' ) === \SignalNoise\OpenStationHost\Dashboard\posted_values( array( 'values' => array( 'sn_action' => 'x', 'login_slug' => 'y' ) ) ), 'an os-form`s values pass through' );
	ok( array( 'action' => 'sn_prov_runsweep', '_wpnonce' => 'n' ) === \SignalNoise\OpenStationHost\Dashboard\posted_values( array( 'action' => 'sn_prov_runsweep', 'nonce' => 'n', 'pipeline' => 'admin-post' ) ), '#1614: a button that declares the admin-post pipeline names its field `action`, the name the host`s admin-post routing reads' );

	echo "\nGroup 3: the actions on a tab session\n";
	$os = new \OpenStation\App\Os(); $os->view = 'site';
	$st = new \OpenStation\App\State( $app->state, array( 'filter' => 'sweep' ) );
	$app->actions['go']( $st, $os, array( 'sub' => 'redirects', 'anchor' => 'sn-sec-x', 'sn_page' => '2' ) );
	ok( 'redirects' === $st->get( 'sub' ) && 'sn-sec-x' === $st->get( 'anchor' ) && array( 'sn_page' => '2' ) === $st->get( 'params' ) && null === $st->get( 'notice' ), 'go sets the leaf, the anchor and the sn_* params on this tab`s session and drops the notice' );
	ok( '' === $st->get( 'filter' ), 'go clears the leaf filter: a filter typed on one leaf never hides rows on the next (#1604)' );
	$app->actions['post']( $st, $os, array( 'action' => 'cf_monitor_refresh', 'nonce' => 'n1' ) );
	$replay = end( $GLOBALS['__replays'] );
	ok( array( 'sn_action' => 'cf_monitor_refresh', '_wpnonce' => 'n1' ) === $replay['values'] && 'site' === $replay['get']['tab'] && 'redirects' === $replay['get']['sub'], 'a one-click write replays through the shared pipeline with THIS tab and leaf as the page query' );
	ok( array( 'success', 'Saved: purged' ) === $st->get( 'notice' ) && 1 === count( $os->toasts ) && 1 === $os->refresh, 'the flash becomes the notice and a toast, and the menu refreshes' );
	$os2 = new \OpenStation\App\Os(); $os2->view = 'security';
	$app->actions['door']( $st, $os2, array( 'url' => 'https://example.test/wp-admin/update-core.php' ) );
	$app->actions['door']( $st, $os2, array( 'url' => 'https://evil.test/x' ) );
	ok( array( 'https://example.test/wp-admin/update-core.php' ) === $os2->opened, 'a door opens an admin URL and refuses anything else' );
	$os3 = new \OpenStation\App\Os(); $os3->view = 'monitoring'; $os3->params = array( 'tab' => 'monitoring', 'sub' => 'health', 'anchor' => 'sn-sec-y' );
	$st3 = new \OpenStation\App\State( $app->state );
	$app->actions['reopen']( $st3, $os3, array() );
	ok( 'health' === $st3->get( 'sub' ) && 'sn-sec-y' === $st3->get( 'anchor' ), 'reopen reads the leaf and the anchor (an element id, as given) from the window params on this tab' );

	echo "\nGroup 3b: the poll tick is a no-op on state (#1607)\n";
	// os-poll (App Framework, Experimental at OpenStation 1.1.10) dispatches its
	// action every N ms while the element is painted. A tick on `refresh` would
	// drop the notice and the flash every 30 s, and the Webhooks leaf keys its
	// show-once secret off the `wh_added_` flash; so the tick is `poll`, which
	// only re-reads the badge. Measured here: set every state key a user action
	// writes, dispatch poll, read them back unchanged; then refresh still clears.
	$os4 = new \OpenStation\App\Os(); $os4->view = 'connections';
	$st4 = new \OpenStation\App\State( $app->state, array( 'sub' => 'webhooks', 'anchor' => 'sn-sec-w', 'flash' => 'wh_added_x', 'notice' => array( 'success', 'Saved' ), 'params' => array( 'sn_prov_swept' => 'ok', 'sn_watch' => '1' ), 'post' => array( 'a' => '1' ) ) );
	$before = $st4->all();
	// Guarded so a missing action reads as a red pin, not a dead suite; the
	// guard rides every assertion below so nothing passes vacuously.
	$polled = isset( $app->actions['poll'] );
	if ( $polled ) { $app->actions['poll']( $st4, $os4, array() ); }
	ok( $polled && $before === $st4->all(), 'poll leaves sub, anchor, flash, notice, params and post exactly as the last user action left them: the wh_added_ flash (the show-once secret), the notice, the sn_* params all survive the tick' );
	ok( $polled && array( 0 ) === $os4->badges && array() === $os4->toasts && 0 === $os4->refresh && array() === $os4->opened, 'a tick re-reads the badge and does nothing else: no toast, no menu refresh, no door' );
	$app->actions['refresh']( $st4, $os4, array() );
	ok( null === $st4->get( 'notice' ) && '' === $st4->get( 'flash' ) && array( 'sn_prov_swept' => 'ok', 'sn_watch' => '1' ) === $st4->get( 'params' ), '...while the declared refresh still drops the notice and the flash (and keeps params), which is why the poll cannot ride it' );
	// 2026.10.4 audit (batch 4): Refresh on Home re-reads the north star (its
	// reading caches an hour); on any other tab it leaves that cache alone.
	if ( ! defined( 'SNT_NSM_CACHE_KEY' ) ) { define( 'SNT_NSM_CACHE_KEY', 'snt_nsm_reading' ); }
	$GLOBALS['__deleted'] = array();
	if ( ! function_exists( 'delete_transient' ) ) { function delete_transient( $k ) { $GLOBALS['__deleted'][] = $k; return true; } }
	$app->actions['refresh']( $st4, $os4, array() );
	$on_other = $GLOBALS['__deleted'];
	$os5 = new \OpenStation\App\Os(); $os5->view = '';
	$app->actions['refresh']( new \OpenStation\App\State( $app->state ), $os5, array() );
	ok( array() === $on_other && in_array( 'snt_nsm_reading', $GLOBALS['__deleted'], true ), 'Refresh on Home drops the cached north star reading, so the repaint reads it fresh; Refresh elsewhere keeps it' );
	$src_app = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/sn-dashboard.os.php' );
	ok( false !== strpos( $src_app, "'poll'," ) && false !== strpos( $src_app, 'os-poll' ) && false !== strpos( $src_app, 'Experimental' ), 'the poll action names the os-poll seam and its Experimental status in the app file' );
	$src_kit = (string) file_get_contents( SNT_PATH . 'inc/openstation-kit-triggers.php' );
	ok( '<span os-action="poll" os-poll="30000" hidden></span>' === snt_kit_poll(), 'snt_kit_poll() paints the hidden poll trigger on the poll action at 30 s' );
	ok( '<span os-action="poll" os-poll="250" hidden></span>' === snt_kit_poll( 'poll', 10 ), '...and floors the interval at the runtime\'s 250 ms, below which readPolls() drops the element' );
	ok( false !== strpos( $src_kit, 'Experimental' ) && false !== strpos( $src_kit, 'readPolls()' ), 'the helper names the seam\'s status and the runtime function that reads it' );

	echo "\nGroup 3c: the Cron leaf's controls run the registered abilities (#1604)\n";
	// The real inc/abilities-cron.php registers through wp_register_ability();
	// the harness's add_action() records the init callback, fired here. The
	// abilities' execute callbacks are the real ones, so the SN-owned refusal
	// the toast carries is the ability's own sentence, which proves the handler
	// routes through wp_get_ability() and never do_action()s the hook itself.
	if ( ! class_exists( 'WP_Error' ) ) {
		class WP_Error { public $code; public $message; public $data;
			public function __construct( $c = '', $m = '', $d = array() ) { $this->code = $c; $this->message = $m; $this->data = $d; }
			public function get_error_code() { return $this->code; }
			public function get_error_message() { return $this->message; }
		}
	}
	if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $v ) { return $v instanceof WP_Error; } }
	$GLOBALS['__ab'] = array();
	if ( ! function_exists( 'wp_register_ability' ) ) { function wp_register_ability( $slug, $args ) { $GLOBALS['__ab'][ $slug ] = $args; return true; } }
	if ( ! function_exists( 'snt_cron_is_sn_owned' ) ) { function snt_cron_is_sn_owned( $h ) { return 0 === strpos( (string) $h, 'sn_' ); } }
	$GLOBALS['__ran'] = array(); $GLOBALS['__cleared'] = array();
	if ( ! function_exists( 'snt_cron_run_event_impl' ) ) { function snt_cron_run_event_impl( $hook, $args ) { $GLOBALS['__ran'][] = array( $hook, $args ); return array( 'success' => true, 'elapsed_ms' => 1.0 ); } }
	if ( ! function_exists( 'snt_cron_unschedule_event_impl' ) ) { function snt_cron_unschedule_event_impl( $hook, $args, $signature = '' ) { $GLOBALS['__cleared'][] = array( $hook, $args, $signature ); return array( 'success' => true, 'hook' => $hook, 'args' => $args, 'cleared' => $GLOBALS['__clears'] ?? 2 ); } }
	require_once SNT_PATH . 'inc/abilities-permission-helpers.php';
	require_once SNT_PATH . 'inc/abilities-cron.php';
	foreach ( (array) ( $GLOBALS['__actions']['wp_abilities_api_init'] ?? array() ) as $cb ) { $cb(); }
	$GLOBALS['__perm_asked'] = 0;
	class SNT_Test_Ability {
		private $a;
		public function __construct( array $a ) { $this->a = $a; }
		// Core 7.2: the caller prepares first. This one refuses a marked hook, as a schema would.
		public function prepare_input( $in ) { $GLOBALS['__order'][] = 'prepare'; return '__schema_refused__' === ( $in['hook'] ?? '' ) ? new WP_Error( 'ability_invalid_input', 'Ability has invalid input.' ) : $in; }
		public function check_permissions( $in ) { $GLOBALS['__order'][] = 'permission'; $GLOBALS['__perm_asked']++; return call_user_func( $this->a['permission_callback'], $in ); }
		public function execute( $in ) { return call_user_func( $this->a['execute_callback'], $in ); }
	}
	$GLOBALS['__got'] = array();
	if ( ! function_exists( 'wp_get_ability' ) ) { function wp_get_ability( $slug ) { $GLOBALS['__got'][] = $slug; return isset( $GLOBALS['__ab'][ $slug ] ) ? new SNT_Test_Ability( $GLOBALS['__ab'][ $slug ] ) : null; } }
	ok( isset( $GLOBALS['__ab']['signal-noise/run-cron-event'], $GLOBALS['__ab']['signal-noise/unschedule-cron-event'] ), 'VACUITY: both cron abilities registered through the real file' );
	// Guarded as Group 3b is: a missing action reads as red pins, not a dead suite.
	$has_cron = isset( $app->actions['cron_run'], $app->actions['cron_unschedule'] );
	$os5 = new \OpenStation\App\Os(); $os5->view = 'connections';
	$st5 = new \OpenStation\App\State( $app->state, array( 'sub' => 'cron', 'params' => array( 'sn_watch' => '1' ), 'flash' => 'keep', 'notice' => array( 'success', 'Saved' ) ) );
	$before5 = $st5->all();
	if ( $has_cron ) { $app->actions['cron_run']( $st5, $os5, array( 'hook' => 'sn_cache_sweep', 'args' => '[]' ) ); }
	ok( $has_cron && array( 'signal-noise/run-cron-event' ) === $GLOBALS['__got'] && array() === $GLOBALS['__ran'], 'cron_run resolves the registered run-cron-event ability, and an SN-owned hook never reaches the impl' );
	ok( $has_cron && 1 === count( $os5->toasts ) && false !== strpos( (string) end( $os5->toasts ), 'SN-owned hooks are not dispatchable via this ability' ), 'the toast is the ability`s own SN-owned refusal, in its words: ' . json_encode( $os5->toasts ) );
	if ( $has_cron ) { $app->actions['cron_run']( $st5, $os5, array( 'hook' => 'other_plugin_cron', 'args' => '{"foo":"bar"}' ) ); }
	ok( $has_cron && array( array( 'other_plugin_cron', array( 'foo' => 'bar' ) ) ) === $GLOBALS['__ran'] && 'Dispatched other_plugin_cron.' === end( $os5->toasts ), 'a foreign hook runs through the impl with its os-arg-args JSON decoded back to the scheduled signature, and the toast says so' );
	if ( $has_cron ) { $app->actions['cron_unschedule']( $st5, $os5, array( 'hook' => 'some_orphan_hook', 'args_signature' => 'a_row_signature' ) ); }
	ok( $has_cron && array( array( 'some_orphan_hook', array(), 'a_row_signature' ) ) === $GLOBALS['__cleared'] && 'Unscheduled 2 events on some_orphan_hook.' === end( $os5->toasts ), 'cron_unschedule clears through the impl by the row`s signature and toasts the count' );
	ok( $has_cron && array( 'signal-noise/run-cron-event', 'signal-noise/run-cron-event', 'signal-noise/unschedule-cron-event' ) === $GLOBALS['__got'], 'each press resolves its own registered ability, never do_action() on the hook' );
	ok( $has_cron && $before5 === $st5->all(), 'neither control touches state: sub, params (sn_watch), flash and notice survive, so a poll tick between presses changes nothing' );
	if ( $has_cron ) { $app->actions['cron_run']( $st5, $os5, array( 'hook' => '' ) ); }
	ok( $has_cron && 'Missing or empty hook name.' === end( $os5->toasts ) && 1 === count( $GLOBALS['__ran'] ), 'an empty hook is refused by the ability`s own validation, in its words, and nothing runs' );
	// The two gates, each watched failing. check_permissions() is asked once
	// per resolved ability (four dispatches above, four asks); a dispatch by an
	// account without manage_options is refused by may_manage() before any
	// ability is resolved, so the resolved list and the impl log stay as they
	// were. Deleting either guard in the app file turns one of these red.
	ok( $has_cron && 4 === $GLOBALS['__perm_asked'] && 4 === count( $GLOBALS['__got'] ), 'every resolved ability was asked check_permissions() once, not trusted from the menu (' . $GLOBALS['__perm_asked'] . ' asks for ' . count( $GLOBALS['__got'] ) . ' resolutions)' );
	// Core 7.2's order (prepare, then permission, then execute): input the ability
	// refuses reaches neither its permission callback nor its impl.
	ok( $has_cron && array( 'prepare', 'permission', 'prepare', 'permission', 'prepare', 'permission', 'prepare', 'permission' ) === ( $GLOBALS['__order'] ?? array() ), 'each dispatch prepared its input before it asked for permission' );
	if ( $has_cron ) { $app->actions['cron_run']( $st5, $os5, array( 'hook' => '__schema_refused__', 'args' => '[]' ) ); }
	ok( $has_cron && 'Ability has invalid input.' === end( $os5->toasts ) && 4 === $GLOBALS['__perm_asked'] && 1 === count( $GLOBALS['__ran'] ), 'refused input is toasted in the ability`s own words; no permission callback is asked and nothing runs' );
	$GLOBALS['__can'] = false;
	$got_before = $GLOBALS['__got']; $ran_before = $GLOBALS['__ran']; $cleared_before = $GLOBALS['__cleared'];
	if ( $has_cron ) { $app->actions['cron_run']( $st5, $os5, array( 'hook' => 'other_plugin_cron', 'args' => '[]' ) ); }
	if ( $has_cron ) { $app->actions['cron_unschedule']( $st5, $os5, array( 'hook' => 'some_orphan_hook', 'args' => '[]' ) ); }
	$GLOBALS['__can'] = true;
	ok( $has_cron && 'Nothing was saved: your account is not allowed to change these settings.' === end( $os5->toasts ) && 'Nothing was saved: your account is not allowed to change these settings.' === $os5->toasts[ count( $os5->toasts ) - 2 ], 'an account without manage_options is refused on both controls with the capability sentence' );
	ok( $has_cron && $got_before === $GLOBALS['__got'] && $ran_before === $GLOBALS['__ran'] && $cleared_before === $GLOBALS['__cleared'] && 4 === $GLOBALS['__perm_asked'], '...before any ability is resolved: may_manage() closes first, so nothing was looked up, asked or run' );
	// A row painted before its button carried a signature still names its event by the args it shows.
	if ( $has_cron ) { $app->actions['cron_unschedule']( $st5, $os5, array( 'hook' => 'some_orphan_hook', 'args' => '["a"]' ) ); }
	ok( $has_cron && array( 'some_orphan_hook', array( 'a' ), '' ) === end( $GLOBALS['__cleared'] ), 'cron_unschedule without a signature sends the args, never an empty list in their place' );
	$GLOBALS['__clears'] = 0;
	if ( $has_cron ) { $app->actions['cron_unschedule']( $st5, $os5, array( 'hook' => 'some_orphan_hook', 'args_signature' => 'gone' ) ); }
	ok( $has_cron && 'Nothing was removed: the schedule no longer holds that event on some_orphan_hook.' === end( $os5->toasts ), 'nothing cleared: the toast says that nothing was removed: ' . end( $os5->toasts ) );

	echo "\nGroup 4: PORT COMPLETE -- every leaf has a kit painter\n";
	foreach ( (array) glob( SNT_PATH . 'apps/sn-dashboard/parts/leaves/*.php' ) as $leaf_file ) { require_once $leaf_file; }
	$painters = \SignalNoise\OpenStationHost\Dashboard\painters();
	ok( isset( $painters['dashboard/'] ), 'the Dashboard tab is painted' );
	$missing = array();
	$count   = 0;
	foreach ( sn_admin_top_tabs() as $t ) {
		foreach ( array_keys( (array) ( $t['sub_tabs'] ?? array() ) ) as $slug ) {
			++$count;
			if ( ! isset( $painters[ $t['tab'] . '/' . $slug ] ) ) { $missing[] = $t['tab'] . '/' . $slug; }
		}
	}
	ok( $count >= 33, "VACUITY: the registry has $count static leaves to paint (plus the two spliced ones)" );
	ok( array() === $missing, 'every registry leaf has a painter -- the classic scaffold cannot ship' . ( $missing ? ' -- MISSING ' . count( $missing ) . ': ' . implode( ', ', $missing ) : '' ) );
	$spliced = array( 'monitoring/search-console', 'monitoring/machine-readers' );
	$spliced_missing = array_diff( $spliced, array_keys( $painters ) );
	ok( array() === $spliced_missing, 'the two spliced leaves (Search Console, Machine Readers) have painters too' . ( $spliced_missing ? ' -- MISSING: ' . implode( ', ', $spliced_missing ) : '' ) );

	// Settings has seven panes (General, Notifications and reports, Security,
	// AI, Front end, Accounts and connections, Analytics). Painted through the
	// frame (the tab's own view, not the painter alone): the first pane lands
	// without being named, and it is General since 2026-11 (it was
	// Notifications and reports); the leaf bar offers all seven (it hid while
	// the tab had one leaf; the classic strip shows from two the same way),
	// and a save's notice paints on top of the pane.
	if ( ! function_exists( 'sn_setting' ) ) { function sn_setting( $path, $default = null ) { return $default; } }
	if ( ! function_exists( 'sn_settings_identity_core' ) ) { function sn_settings_identity_core( $k ) { return ''; } }
	if ( ! function_exists( 'sn_settings_identity_override' ) ) { function sn_settings_identity_override( $k ) { return ''; } }
	$seven = array( 'general' => 'General', 'notifications' => 'Notifications and reports', 'security' => 'Security', 'ai' => 'AI', 'front-end' => 'Front end', 'accounts' => 'Accounts and connections', 'analytics' => 'Analytics' );
	$bar   = '';
	foreach ( $seven as $slug => $label ) { $bar .= '<os-segment value="' . $slug . '">' . $label . '</os-segment>'; }
	$os = new \OpenStation\App\Os(); $os->view = 'settings';
	$st = new \OpenStation\App\State( $app->state, array( 'notice' => array( 'success', 'Identity settings saved.' ) ) );
	ob_start();
	call_user_func( $app->tabs['settings']['view'], $st, $os );
	$settings_html = (string) ob_get_clean();
	ok( 0 === strpos( $settings_html, '<div class="snt-app" data-os-app="sn-dashboard" data-snt-tab="settings"' ) && false !== strpos( $settings_html, '<div class="snt-leaf" data-snt-leaf="general">' ) && false !== strpos( $settings_html, 'name="identity_person_name"' ) && false === strpos( $settings_html, 'data-snt-leaf="notifications"' ) && false === strpos( $settings_html, 'Section not found' ),
		'the settings tab, unnamed, paints its first pane, general, through the frame' );
	ok( false !== strpos( $settings_html, 'slot="toolbar"' ) && 1 === preg_match( '#<os-segmented[^>]*value="general"[^>]*>(?:(?!</os-segmented>).)*' . preg_quote( $bar, '#' ) . '</os-segmented>#s', $settings_html ) && $seven === \SignalNoise\OpenStationHost\Dashboard\leaves_for( 'settings' ),
		'   ...with the leaf bar: seven panes, in the registry\'s order, the first one active' );
	ok( strpos( $settings_html, 'Identity settings saved.' ) < strpos( $settings_html, 'data-snt-leaf="general"' ) && false !== strpos( $settings_html, 'Identity settings saved.' ),
		'   ...and the saved notice sits on top of the pane' );
	// The pane that was first is still reached by name, its notice on top.
	$st = new \OpenStation\App\State( $app->state, array( 'sub' => 'notifications', 'notice' => array( 'success', 'Morning brief and alert settings saved.' ) ) );
	ob_start();
	call_user_func( $app->tabs['settings']['view'], $st, $os );
	$settings_html = (string) ob_get_clean();
	ok( false !== strpos( $settings_html, '<div class="snt-leaf" data-snt-leaf="notifications">' ) && 1 === preg_match( '#<os-segmented[^>]*value="notifications"#', $settings_html ) && false !== strpos( $settings_html, 'Morning brief and alert settings saved.' ) && strpos( $settings_html, 'Morning brief and alert settings saved.' ) < strpos( $settings_html, 'data-snt-leaf="notifications"' ),
		'Notifications and reports, named, paints with its notice on top: second in the bar now, same pane' );

	echo "\nGroup 5: S&N Home UI & unescaped HTML\n";
	require_once SNT_PATH . 'inc/openstation-kit-triggers.php';
	$pulse = \SignalNoise\OpenStationHost\Dashboard\Leaves\pulse_item_html(
		'Active Cache Engine',
		'dashicons-performance',
		'Cloudflare Edge',
		'Operational',
		'admin.php?page=sn-theme-options&tab=site&sub=performance',
		'dashboard'
	);
	ok( false === strpos( $pulse, '&lt;span' ), 'pulse item does not escape HTML tags into entities' );
	ok( false !== strpos( $pulse, '<div class="snt-home__metric-label">' ), 'pulse item contains proper metric label markup' );
	ok( false !== strpos( $pulse, 'class="snt-home__metric snt-go"' ), 'cross-tab pulse item has snt-go class' );
	ok( false !== strpos( $pulse, 'data-snt-tab="site"' ), 'cross-tab pulse item targets tab site' );
	ok( false !== strpos( $pulse, 'data-snt-sub="performance"' ), 'cross-tab pulse item targets sub performance' );

	$in_tab_pulse = \SignalNoise\OpenStationHost\Dashboard\Leaves\pulse_item_html(
		'Tools',
		'dashicons-admin-tools',
		'Reports',
		'',
		'admin.php?page=sn-theme-options&tab=dashboard&sub=tools',
		'dashboard'
	);
	ok( false !== strpos( $in_tab_pulse, 'os-action="go"' ), 'same-tab pulse item has os-action="go"' );
	ok( false === strpos( $in_tab_pulse, '&lt;span' ), 'same-tab pulse item preserves unescaped span' );


	$btn = snt_kit_button( '<b>Click</b>', 'run', array( 'raw' => true ) );
	ok( false !== strpos( $btn, '<b>Click</b>' ), 'snt_kit_button with raw => true does not escape HTML' );
	$btn_esc = snt_kit_button( '<b>Click</b>', 'run' );
	ok( false !== strpos( $btn_esc, '&lt;b&gt;Click&lt;/b&gt;' ), 'snt_kit_button without raw escapes HTML by default' );

	echo "\nGroup 6: Two-column settings leaves\n";
	// #1622: the two-up is the kit grid with an os-stack per column; the hatch keys on os-grid.
	ok( false === strpos( $css, '.snt-2up' ) && false !== strpos( (string) file_get_contents( SNT_PATH . 'assets/os-app.css' ), 'os-grid[min-item-width]' ), 'sn-dashboard.css carries no .snt-2up grid; os-app.css caps the kit grid' );
	ok( false !== strpos( $css, '.snt-leaf:has( os-grid )' ), 'sn-dashboard.css uncaps .snt-leaf max-width for os-grid' );

	$analytics_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-analytics.php' );
	// 2026-10-16 (owner: "a mess. Design, design, design."): one Pipeline status
	// card, then one kit grid of cards (Your devices | Setup | North star).
	ok( false === strpos( $analytics_src, 'snt_kit_stack' ) && 1 === substr_count( $analytics_src, '\\snt_kit_grid( array( analytics_owner_devices_html(), analytics_setup_html(' ), 'monitoring/analytics source paints one row of cards, no two-up columns' );
	ok( false !== strpos( $analytics_src, 'return analytics_status_html( $worker, $salt )' ) && strpos( $analytics_src, 'analytics_status_html(' ) < strpos( $analytics_src, 'analytics_setup_html(' ), 'monitoring/analytics leads with the Pipeline card' );



	$shared_css = (string) file_get_contents( SNT_PATH . 'assets/os-app.css' );
	ok( false === strpos( $shared_css, '.snt-stats' ) && false !== strpos( $shared_css, '--os-ui-stat-padding' ), 'assets/os-app.css carries no .snt-stats grid; the stat tile is styled through its tokens' );

	$mr_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-machine-readers.php' );
	// Configuration only since the evidence-basis arc: hero (the status line
	// and the links to the S&N Analytics views), the Site Health row, then the
	// Setup card (worker readout and settings, folds) beside the monthly rights
	// evidence. No readings. 2026-10-16 leaf anatomy: the only folds are the
	// Setup card's, through snt_kit_setup_card().
	ok( false !== strpos( $mr_src, '. machine_readers_health_row_html()' ) && false !== strpos( $mr_src, '. \\snt_kit_grid( array( machine_readers_setup_html( $d ), machine_readers_rights_evidence_html() ) );' ), 'monitoring/machine-readers paints hero, health row, then Setup beside rights evidence' );
	$mr_setup_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-machine-readers-setup.php' );
	ok( false === strpos( $mr_src . (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-machine-readers-parts.php' ) . $mr_setup_src, 'os-disclosure' ) && false !== strpos( $mr_setup_src, '\\snt_kit_setup_card(' ), 'monitoring/machine-readers folds only through the Setup card' );
	ok( false === strpos( $mr_src, "'os-card'" ), 'monitoring/machine-readers keeps no redundant card wrappers' );

	$mr_parts_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-machine-readers-parts.php' );
	ok( false !== strpos( $mr_parts_src, '\\snt_kit_status_line(' ), 'machine-readers-parts paints the sensor pills as the kit status line' );

	$models_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/ai-models-budget.php' );
	// 17.4.1 (#1573): rows of comparable height, the tags_pair idiom, no 2up.
	ok( false === strpos( $models_src, 'snt_kit_stack' ) && false !== strpos( $models_src, "snt_kit_grid( array( \\snt_kit_tag( 'os-card', array(), \$left ), \\snt_kit_tag( 'os-card', array(), \$right ) ) )" ), 'ai/models-budget renders paired rows of os-card cells, not two-up columns' );

	$insights_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-insights.php' );
	ok( false !== strpos( $insights_src, 'snt_kit_grid( array( $left, $right ) )' ) && false === strpos( $insights_src, 'snt_kit_stack' ), 'monitoring/insights paints paired rows, not a two-up column pair (#1573)' );

	$gsc_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/monitoring-search-console.php' );
	// Live check 2026-10-12: the boxes share ONE row (the readout, then Property over Sync as one cell; the form left for Settings in 2026-11), still no two-up columns.
	ok( false !== strpos( $gsc_src, '\\snt_kit_grid( array( $cred, ' ) && false === strpos( $gsc_src, 'snt_kit_stack' ), 'monitoring/search-console lays its boxes on one row (17.4.1, #1573), no two-up columns' );

	ok( false !== strpos( $css, '.snt-leaf os-row' ) && false !== strpos( $css, 'flex-direction: column' ), 'sn-dashboard.css collapses os-row under responsive containers' );

	if ( isset( $painters['connections/cloudflare'] ) ) {
		$cf_html = call_user_func( $painters['connections/cloudflare'], array( 'tab' => 'connections', 'sub' => 'cloudflare' ) );
		// 17.4.1 (#1573): boxes on paired rows of comparable height, not two stacked columns.
		// 2026-10-16: a Setup fold stacks its own content (snt_kit_fold()), so the
		// check is for a column stack as a grid cell, the two-up shape.
		ok( false !== strpos( $cf_html, snt_leaf_row() ) && 0 === preg_match( '/<os-grid[^>]*><os-stack|<\/os-stack><os-stack/', $cf_html ), 'connections/cloudflare renders its boxes on a paired row, no two-up columns' );
	}

	// #1217: two of the pulse tile links on S&N Home pointed at doors that do
	// not exist -- Visits used the removed sn_view=sessions slug (the slug
	// stayed 'visits' by design, see inc/analytics-admin.php), and Provenance
	// anchors pointed at tab=connections when the leaf lives under tab=tools.
	// 2026.10.4: the pulse lives in dashboard-pulse.php, required by dashboard.php.
	$dashboard_src = (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/dashboard.php' ) . (string) file_get_contents( SNT_PATH . 'apps/sn-dashboard/parts/leaves/dashboard-pulse.php' );
	ok( false !== strpos( $dashboard_src, 'sn_view=visits&sn_range=7d' ), 'the Visits pulse tile links the live sn_view=visits slug, not the removed sn_view=sessions' );
	ok( false === strpos( $dashboard_src, 'sn_view=sessions' ), '...and sn_view=sessions does not linger anywhere in the leaf' );
	// Home arrangement: the Trust & Operations tiles (plugin version, anchors,
	// health) left Home; the Systems wall and the Anchors widget carry them.
	ok( false === strpos( $dashboard_src, "'Provenance anchors'" ) && false === strpos( $dashboard_src, "'Trust & Operations'" ), 'Home no longer repeats the Trust & Operations tiles the Systems wall and the widgets already show' );
	ok( false === strpos( $dashboard_src, 'tab=connections&sub=provenance' ), '...and tab=connections&sub=provenance does not linger anywhere in the leaf' );

	echo "\nResult: $pass passed, $fail failed.\n";
	exit( $fail > 0 ? 1 : 0 );
}


