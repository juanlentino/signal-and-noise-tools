<?php
/**
 * Standalone fixture tests for inc/ai-bootstrap.php.
 *
 * Locks in the v3.7.1 method_exists() guard removal and the v3.7.2
 * Sonnet model pinning so future regressions surface as test failures.
 *
 * Key dispatch insight: wp-ai-client's Prompt_Builder routes snake_case
 * methods (using_model_preference, using_system_instruction, etc.) via
 * PHP's __call magic. method_exists() returns false for __call-routed
 * methods; is_callable() returns true. v3.7.1 fixed an erroneous
 * method_exists guard that always returned false, unconditionally
 * disabling every SN AI feature since v2.5.0.
 *
 * Mock builder below mirrors that dispatch pattern (__call) so the
 * tests reproduce the real bug surface.
 *
 * @since plugin v3.7.3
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

// ─── WP stubs ─────────────────────────────────────────────────────────
if ( ! function_exists( 'add_action' ) ) { function add_action() {} }

// Filter map stub: tests register callbacks for specific filter tags
// via add_filter; apply_filters dispatches through them. Mirrors WP's
// behavior closely enough for the snt_ai_model_preference override test.
$GLOBALS['__test_filters'] = array();
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		$GLOBALS['__test_filters'][ $tag ][] = $callback;
		return true;
	}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		$args = func_get_args();
		array_shift( $args ); // drop $tag
		if ( ! isset( $GLOBALS['__test_filters'][ $tag ] ) ) {
			return $value;
		}
		foreach ( $GLOBALS['__test_filters'][ $tag ] as $cb ) {
			$value   = call_user_func_array( $cb, $args );
			$args[0] = $value; // chain through subsequent filters
		}
		return $value;
	}
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = null ) { return $s; }
}

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $c = '', $m = '', $data = array() ) {
		$this->code    = $c;
		$this->message = $m;
		$this->data    = $data;
	}
	public function get_error_code()    { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data()    { return $this->data; }
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $v ) { return $v instanceof WP_Error; }
}

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

// In-memory options store backing get_option/update_option for the v6.29.0
// usage-log assertions. Reset per block via fixture_reset().
$GLOBALS['__test_options'] = array();
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $name, $default = false ) {
		return $GLOBALS['__test_options'][ $name ] ?? $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $name, $value, $autoload = null ) {
		$GLOBALS['__test_options'][ $name ] = $value;
		return true;
	}
}

// ─── AI client mock ──────────────────────────────────────────────────
//
// Control flags + recorded state. Tests reset these between blocks so
// each scenario starts from a known fixture.
//
// __test_ai_builder_throws_on_construct — make TestAiBuilder::__construct() throw
// __test_ai_builder_throws_on_method    — method name (string) that throws when called via __call
// __test_ai_builder_supports_text       — bool returned by is_supported_for_text_generation()
// __test_ai_builder_generate_returns    — string|WP_Error returned by generate_text()
// __test_ai_builder_returns_non_object  — when true, wp_ai_client_prompt() returns null instead of a builder
// __test_ai_builder_recorded_calls      — array of [name => method, args => array] recorded by __call
$GLOBALS['__test_ai_builder_throws_on_construct'] = false;
$GLOBALS['__test_ai_builder_throws_on_method']   = null;
$GLOBALS['__test_ai_builder_supports_text']      = true;
$GLOBALS['__test_ai_builder_generate_returns']   = 'mock response';
$GLOBALS['__test_ai_builder_returns_non_object'] = false;
$GLOBALS['__test_ai_builder_recorded_calls']     = array();
// v6.39.2: count builder constructions so the memoization tests can assert
// that snt_ai_can_text_generate() rebuilds the wp_ai_client_prompt('check')
// builder (and re-runs the support check / error_log) at most ONCE per request.
$GLOBALS['__test_ai_builder_construct_count']     = 0;
// v6.29.0: TokenUsage the mock result reports via getTokenUsage().
$GLOBALS['__test_ai_result_usage'] = array(
	'prompt'     => 120,
	'completion' => 40,
	'total'      => 160,
);
// v6.39.2: the served model id the result reports via getModelMetadata()->getId().
// Defaults to the requested pin; tests set it to a DIFFERENT id to simulate the
// provider substituting a model (the case cost-attribution needs to survive).
$GLOBALS['__test_ai_served_model'] = 'claude-sonnet-4-6';

/**
 * Mock TokenUsage DTO — mirrors wp-ai-client's TokenUsage accessors
 * (getPromptTokens / getCompletionTokens / getTotalTokens) that
 * snt_ai_record_usage() reads. These are real PascalCase camel methods on
 * the live DTO (NOT __call-routed), so they are declared as real methods.
 */
class TestTokenUsage {
	private $p;
	private $c;
	private $t;
	public function __construct( $p, $c, $t ) {
		$this->p = (int) $p;
		$this->c = (int) $c;
		$this->t = (int) $t;
	}
	public function getPromptTokens()     { return $this->p; }
	public function getCompletionTokens() { return $this->c; }
	public function getTotalTokens()      { return $this->t; }
}

/**
 * Mock ModelMetadata DTO — mirrors php-ai-client's
 * Providers\Models\DTO\ModelMetadata::getId(): string (verified against
 * WordPress/php-ai-client trunk), the served-model accessor that
 * snt_ai_record_usage() reads for cost attribution under provider
 * model substitution.
 */
class TestModelMetadata {
	private $id;
	public function __construct( $id ) { $this->id = (string) $id; }
	public function getId() { return $this->id; }
}

/**
 * Mock GenerativeAiResult — what generate_text_result() returns. Carries the
 * body (toText), usage (getTokenUsage), and served-model (getModelMetadata),
 * the three accessors the wrapper reads.
 */
class TestAiResult {
	private $text;
	private $usage;
	private $served_model;
	public function __construct( $text, $usage, $served_model = '' ) {
		$this->text         = (string) $text;
		$this->usage        = $usage;
		$this->served_model = (string) $served_model;
	}
	public function toText() {
		// v7.1.2: the real wp-ai-client toText() THROWS a RuntimeException ("No
		// text content found in first candidate") when the model returns a result
		// whose first candidate has no text part, instead of returning ''. Model
		// that here so the wrapper's catch is exercised.
		if ( ! empty( $GLOBALS['__test_ai_result_totext_throws'] ) ) {
			throw new \RuntimeException( 'fixture: No text content found in first candidate' );
		}
		return $this->text;
	}
	public function getTokenUsage() { return $this->usage; }
	public function getModelMetadata() { return new TestModelMetadata( $this->served_model ); }
}

/**
 * Mock result that lacks getModelMetadata() — models an older SDK / a provider
 * that doesn't populate model metadata. snt_ai_record_usage() must degrade to
 * an empty served_model rather than fatal (is_callable guard).
 */
class TestAiResultNoModelMeta {
	private $usage;
	public function __construct( $usage ) { $this->usage = $usage; }
	public function getTokenUsage() { return $this->usage; }
}

/**
 * Mock builder that mirrors wp-ai-client's Prompt_Builder dispatch.
 *
 * Critical property: snake_case API methods (using_model_preference,
 * using_system_instruction, using_max_tokens, generate_text) are routed
 * via __call — NOT declared as real methods. This means:
 *   method_exists($builder, 'using_model_preference') === false
 *   is_callable( array($builder, 'using_model_preference') ) === true
 * Same asymmetry as the real wp-ai-client.
 *
 * is_supported_for_text_generation is also routed via __call (returns bool).
 */
class TestAiBuilder {
	public function __construct() {
		++$GLOBALS['__test_ai_builder_construct_count'];
		if ( ! empty( $GLOBALS['__test_ai_builder_throws_on_construct'] ) ) {
			throw new \RuntimeException( 'fixture: construct throws' );
		}
	}

	public function __call( $name, $args ) {
		// Optional per-method throw — lets tests assert Throwable handling at
		// any point in the fluent chain (e.g. generate_text fails).
		if ( $name === ( $GLOBALS['__test_ai_builder_throws_on_method'] ?? null ) ) {
			throw new \RuntimeException( 'fixture: ' . $name . ' throws' );
		}

		$GLOBALS['__test_ai_builder_recorded_calls'][] = array(
			'name' => $name,
			'args' => $args,
		);

		if ( 'is_supported_for_text_generation' === $name ) {
			return (bool) ( $GLOBALS['__test_ai_builder_supports_text'] ?? false );
		}
		if ( 'generate_text' === $name ) {
			return $GLOBALS['__test_ai_builder_generate_returns'] ?? '';
		}
		if ( 'generate_text_result' === $name ) {
			// v6.29.0: the wrapper now calls generate_text_result(). When the
			// fixture's generate_returns is a WP_Error, surface it (provider
			// error path → no result object → no usage). Otherwise wrap the
			// body + usage in a result object the wrapper reads.
			$ret = $GLOBALS['__test_ai_builder_generate_returns'] ?? '';
			if ( $ret instanceof WP_Error ) {
				return $ret;
			}
			$u     = $GLOBALS['__test_ai_result_usage'] ?? null;
			$usage = is_array( $u )
				? new TestTokenUsage( $u['prompt'] ?? 0, $u['completion'] ?? 0, $u['total'] ?? 0 )
				: null;
			return new TestAiResult( (string) $ret, $usage, (string) ( $GLOBALS['__test_ai_served_model'] ?? '' ) );
		}
		// Fluent chain — return self so using_*() calls compose.
		return $this;
	}
}

if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
	/**
	 * Test stub for wp_ai_client_prompt(). Returns either a fresh
	 * TestAiBuilder or null depending on the non_object flag.
	 *
	 * NOTE on simulating "wp_ai_client_prompt does not exist":
	 * PHP cannot undefine a function at runtime, so we cannot
	 * directly exercise the early-return in snt_ai_can_text_generate()
	 * (inc/ai-bootstrap/capability.php, the function_exists check). The closest equivalent failure mode
	 * is "builder construction throws", which the catch block in
	 * snt_ai_can_text_generate handles identically. Test 1 covers
	 * that path; Test 2 covers the parallel non-object branch.
	 */
	function wp_ai_client_prompt( $prompt = null ) {
		if ( ! empty( $GLOBALS['__test_ai_builder_returns_non_object'] ) ) {
			return null;
		}
		return new TestAiBuilder();
	}
}

// ─── Script-registration stubs (Test 31: snt-status dep regression) ──
// snt_register_status_script() calls wp_register_script()/plugins_url() with
// the SNT_PATH + SNT_VERSION constants; stub them so the registration runs
// outside WordPress. wp_register_script records into a global the test reads.
if ( ! defined( 'SNT_PATH' ) ) {
	define( 'SNT_PATH', '/tmp/snt/' );
}
if ( ! defined( 'SNT_VERSION' ) ) {
	define( 'SNT_VERSION', 'test' );
}
if ( ! function_exists( 'plugins_url' ) ) {
	function plugins_url( $path = '', $plugin = '' ) {
		return 'https://example.test/' . ltrim( (string) $path, '/' );
	}
}
$GLOBALS['__test_registered_scripts'] = array();
if ( ! function_exists( 'wp_register_script' ) ) {
	function wp_register_script( $handle, $src = '', $deps = array(), $ver = false, $in_footer = false ) {
		$GLOBALS['__test_registered_scripts'][ $handle ] = array(
			'src'       => $src,
			'deps'      => $deps,
			'ver'       => $ver,
			'in_footer' => $in_footer,
		);
		return true;
	}
}

require_once __DIR__ . '/../inc/ai-bootstrap.php';

// ─── Harness ──────────────────────────────────────────────────────────
$pass = 0;
$fail = 0;
function hc_eq( $e, $a, $msg ) {
	global $pass, $fail;
	if ( $e === $a ) {
		$pass++;
		echo "  PASS: $msg\n";
	} else {
		$fail++;
		echo "  FAIL: $msg\n    Expected: " . var_export( $e, true ) . "\n    Actual:   " . var_export( $a, true ) . "\n";
	}
}
function hc_true( $c, $msg ) {
	global $pass, $fail;
	if ( $c ) {
		$pass++;
		echo "  PASS: $msg\n";
	} else {
		$fail++;
		echo "  FAIL: $msg\n";
	}
}

/**
 * Reset all fixture state to a known baseline. Each test block calls
 * this first to avoid leakage between scenarios.
 */
function fixture_reset() {
	$GLOBALS['__test_ai_builder_throws_on_construct'] = false;
	$GLOBALS['__test_ai_builder_throws_on_method']   = null;
	$GLOBALS['__test_ai_builder_supports_text']      = true;
	$GLOBALS['__test_ai_builder_generate_returns']   = 'mock response';
	$GLOBALS['__test_ai_builder_returns_non_object'] = false;
	$GLOBALS['__test_ai_result_totext_throws']       = false;
	$GLOBALS['__test_ai_builder_recorded_calls']     = array();
	$GLOBALS['__test_ai_builder_construct_count']     = 0;
	$GLOBALS['__test_filters']                       = array();
	// v6.39.2: clear the request-static availability cache between blocks, or the
	// first block's memoized result would poison every later toggle of
	// __test_ai_builder_supports_text. function_exists guard lets the RED run
	// (before the reset helper is implemented) still complete + emit a summary.
	if ( function_exists( 'snt_ai_reset_availability_cache' ) ) {
		snt_ai_reset_availability_cache();
	}
	$GLOBALS['__test_ai_result_usage']               = array(
		'prompt'     => 120,
		'completion' => 40,
		'total'      => 160,
	);
	$GLOBALS['__test_ai_served_model'] = 'claude-sonnet-4-6';
	$GLOBALS['__test_options'] = array();
}

/**
 * Helper: did the recorded-calls array include a call to $method with
 * exactly $args (positional)? Used to assert the builder chain
 * recorded the right model preference / max-tokens value.
 */
function fixture_recorded_call_matches( $method, array $expected_args ) {
	foreach ( $GLOBALS['__test_ai_builder_recorded_calls'] as $call ) {
		if ( $call['name'] === $method && $call['args'] === $expected_args ) {
			return true;
		}
	}
	return false;
}

/**
 * Helper: what was the index of the first recorded call to $method?
 * Returns -1 if never called. Used to assert ordering — e.g.
 * using_model_preference must precede generate_text.
 */
function fixture_first_call_index( $method ) {
	foreach ( $GLOBALS['__test_ai_builder_recorded_calls'] as $i => $call ) {
		if ( $call['name'] === $method ) {
			return $i;
		}
	}
	return -1;
}

// ─── Sanity: mock has the right shape ────────────────────────────────
//
// Documents the v3.7.1 bug's root cause directly in the test: the same
// asymmetry between method_exists() and is_callable() that the production
// fix had to account for. If a future maintainer "fixes" the mock to
// declare real methods, these assertions will start mismatching the
// production wp-ai-client and the tests will lose their value as a
// regression guard — so we lock the invariant down here.
echo "\nSanity: mock builder mirrors wp-ai-client __call dispatch\n";
$probe = new TestAiBuilder();
hc_eq( false, method_exists( $probe, 'using_model_preference' ),
	'method_exists() returns false for __call-routed method (matches real wp-ai-client behavior — the v3.7.1 trap)' );
hc_eq( true, is_callable( array( $probe, 'using_model_preference' ) ),
	'is_callable() returns true for __call-routed method (the check that should have been used in production)' );
hc_eq( false, method_exists( $probe, 'is_supported_for_text_generation' ),
	'method_exists() returns false for is_supported_for_text_generation (this is exactly what the v3.7.1 bug hinged on)' );
hc_eq( true, is_callable( array( $probe, 'is_supported_for_text_generation' ) ),
	'is_callable() returns true for is_supported_for_text_generation' );

// ─── Test 1: wp_ai_client_prompt unavailable ─────────────────────────
//
// PHP cannot undefine a function at runtime, so we simulate "client
// unavailable" the only way that's safe in a single test process: by
// forcing the construct path to fail before the support check runs.
// In production, function_exists('wp_ai_client_prompt') === false
// hits the early return in snt_ai_can_text_generate()
// (inc/ai-bootstrap/capability.php). Here we cover the
// equivalent failure mode (any failure prior to support check returns
// false) via construct-throws — which exercises the same outward
// contract: "if you can't talk to the AI client, return false."
echo "\nTest 1: snt_ai_can_text_generate — client construction fails\n";
fixture_reset();
$GLOBALS['__test_ai_builder_throws_on_construct'] = true;
hc_eq( false, snt_ai_can_text_generate(),
	'returns false when wp_ai_client_prompt builder construction throws (covers function-missing path)' );
hc_eq( false, snt_ai_is_available(),
	'alias returns identical false' );

// ─── Test 2: builder returned is not an object ───────────────────────
echo "\nTest 2: snt_ai_can_text_generate — non-object return\n";
fixture_reset();
$GLOBALS['__test_ai_builder_returns_non_object'] = true;
hc_eq( false, snt_ai_can_text_generate(),
	'returns false when wp_ai_client_prompt returns null (not an object)' );
hc_eq( false, snt_ai_is_available(),
	'alias mirrors: non-object → false' );

// ─── Test 3: is_supported_for_text_generation returns true (v3.7.1 lock-in) ─
//
// THIS IS THE TEST THAT WOULD HAVE CAUGHT v3.7.1. With the buggy
// method_exists() guard in place, this scenario returned false even
// though the builder was perfectly capable. The fix removed the guard;
// now the function actually invokes the method via __call dispatch
// and gets the correct bool back.
echo "\nTest 3: snt_ai_can_text_generate — supported=true (v3.7.1 regression guard)\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = true;
hc_eq( true, snt_ai_can_text_generate(),
	'returns true when builder supports text generation (the v3.7.1 lock-in)' );
hc_eq( true, snt_ai_is_available(),
	'alias returns identical true' );
// Confirm we actually invoked the method (not just shortcut-returned).
hc_true( fixture_recorded_call_matches( 'is_supported_for_text_generation', array() ),
	'is_supported_for_text_generation was actually called via __call dispatch' );

// ─── Test 4: is_supported_for_text_generation returns false ──────────
echo "\nTest 4: snt_ai_can_text_generate — supported=false\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = false;
hc_eq( false, snt_ai_can_text_generate(),
	'returns false when builder explicitly reports no text support' );
hc_eq( false, snt_ai_is_available(),
	'alias returns identical false' );

// ─── Test 5: builder constructor throws Exception ────────────────────
echo "\nTest 5: snt_ai_can_text_generate — constructor throws Exception\n";
fixture_reset();
$GLOBALS['__test_ai_builder_throws_on_construct'] = true;
hc_eq( false, snt_ai_can_text_generate(),
	'constructor throwing → caught, returns false (no fatal)' );

// ─── Test 6: is_supported_for_text_generation throws Throwable ───────
echo "\nTest 6: snt_ai_can_text_generate — support check throws\n";
fixture_reset();
$GLOBALS['__test_ai_builder_throws_on_method'] = 'is_supported_for_text_generation';
hc_eq( false, snt_ai_can_text_generate(),
	'support check throwing Throwable → caught, returns false' );

// ─── Test 7: gate returns false → WP_Error 503 ───────────────────────
echo "\nTest 7: snt_ai_generate_with_constraints — gate returns false\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = false; // forces gate false
$result = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $result ), 'returns WP_Error when gate false' );
hc_eq( 'snt_ai_unavailable', $result->get_error_code(),
	'error code is snt_ai_unavailable' );
$data = $result->get_error_data();
hc_eq( 503, isset( $data['status'] ) ? $data['status'] : null,
	'error status is 503' );

// ─── Test 8: happy path — builder chain returns text ─────────────────
echo "\nTest 8: snt_ai_generate_with_constraints — happy path\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = '   trimmed output   ';
$result = snt_ai_generate_with_constraints( 'my prompt', 'be brief' );
hc_eq( 'trimmed output', $result,
	'returns trimmed string from generate_text' );

// ─── Test 9: builder returns WP_Error → passthrough ──────────────────
echo "\nTest 9: snt_ai_generate_with_constraints — builder returns WP_Error\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$inner_err = new WP_Error( 'provider_oops', 'rate limit', array( 'status' => 429 ) );
$GLOBALS['__test_ai_builder_generate_returns'] = $inner_err;
$result = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $result ), 'WP_Error from builder is returned as WP_Error' );
hc_eq( 'provider_oops', $result->get_error_code(),
	'inner WP_Error code is preserved (not re-wrapped)' );

// ─── Test 10: empty string → WP_Error 502 ────────────────────────────
echo "\nTest 10: snt_ai_generate_with_constraints — empty response\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = '   '; // trims to empty
$result = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $result ), 'whitespace-only response → WP_Error' );
hc_eq( 'snt_ai_empty_response', $result->get_error_code(),
	'error code is snt_ai_empty_response' );
$data = $result->get_error_data();
hc_eq( 502, isset( $data['status'] ) ? $data['status'] : null,
	'empty response error status is 502' );

// ─── Test 10b: toText() THROWS (no-text candidate) → graceful WP_Error ──
// v7.1.2 REGRESSION: the wp-ai-client's toText() throws RuntimeException ("No
// text content found in first candidate") when the model returns a result with
// no text part. That call was OUTSIDE the try/catch, so it fataled the whole
// request live (a site crash on the Insights scan + Weekly digest). It must now
// be caught and degrade to the same empty-response WP_Error, never a fatal.
echo "\nTest 10b: snt_ai_generate_with_constraints — toText() throws (no-text candidate)\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ignored, toText throws';
$GLOBALS['__test_ai_result_totext_throws']     = true;
$result = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $result ), 'toText() throwing → WP_Error (NOT an uncaught fatal)' );
hc_eq( 'snt_ai_empty_response', $result->get_error_code(),
	'no-text-candidate throw degrades to snt_ai_empty_response' );
$data = $result->get_error_data();
hc_eq( 502, isset( $data['status'] ) ? $data['status'] : null,
	'caught-throw error status is 502' );

// ─── Test 11: builder throws inside chain → WP_Error 500 ─────────────
echo "\nTest 11: snt_ai_generate_with_constraints — builder throws in chain\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']  = true;
$GLOBALS['__test_ai_builder_throws_on_method'] = 'generate_text_result';
$result = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $result ), 'Throwable in chain → WP_Error' );
hc_eq( 'snt_ai_runtime_error', $result->get_error_code(),
	'error code is snt_ai_runtime_error' );
$data = $result->get_error_data();
hc_eq( 500, isset( $data['status'] ) ? $data['status'] : null,
	'runtime error status is 500' );
hc_true( false !== strpos( $result->get_error_message(), 'fixture: generate_text_result throws' ),
	'error message embeds the underlying Throwable message' );

// ─── Test 12: Sonnet model preference IS applied (v3.7.2 lock-in) ────
//
// CRITICAL — protects against future regression where someone removes
// the model pin. Verifies that:
//   (a) the builder chain recorded a call to using_model_preference
//       with exactly ['claude-sonnet-5'] as the args — SN_AI_DEFAULT_MODEL and
//       SN_AI_FALLBACK_MODEL are both Sonnet 5 now, so array_unique collapses
//       the doubled id (v6.52.0 list build; fallback repinned off 4.6)
//   (b) that call happened BEFORE generate_text
// If either invariant breaks (someone removes the pin OR moves it
// after generate_text such that it no-ops), this test fails.
echo "\nTest 12: snt_ai_generate_with_constraints — Sonnet pin applied (v3.7.2 lock-in)\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'p', 's' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-sonnet-5-5', 'claude-sonnet-5' ) ),
	'builder chain recorded using_model_preference(claude-sonnet-5-5, claude-sonnet-5): the default, then the fallback one generation back (21.0.0)' );
$pref_idx = fixture_first_call_index( 'using_model_preference' );
$gen_idx  = fixture_first_call_index( 'generate_text_result' );
hc_true( $pref_idx >= 0, 'using_model_preference was called' );
hc_true( $gen_idx >= 0, 'generate_text_result was called' );
hc_true( $pref_idx < $gen_idx,
	'using_model_preference precedes generate_text_result (so the pin actually takes effect)' );

// ─── Test 13: snt_ai_model_preference filter override ────────────────
echo "\nTest 13: snt_ai_generate_with_constraints — model filter override\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
add_filter( 'snt_ai_model_preference', function () {
	return 'claude-haiku-4-5';
} );
snt_ai_generate_with_constraints( 'p', 's' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-haiku-4-5', 'claude-sonnet-5' ) ),
	'filter override propagates to builder (using_model_preference(claude-haiku-4-5, fallback))' );
hc_eq( false, fixture_recorded_call_matches( 'using_model_preference', array( 'claude-sonnet-5' ) ),
	'default pin list NOT recorded once filter overrides' );

// ─── Test 13b: pin == fallback dedupes to a single id (v6.52.0) ──────
//
// SN_AI_FALLBACK_MODEL is appended to the preference list, but if the
// resolved pin already equals it, array_unique collapses the doubled id so
// the builder sees a single 'claude-sonnet-5' (not [..-5, ..-5]).
echo "\nTest 13b: snt_ai_generate_with_constraints — pin equal to fallback dedupes\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
add_filter( 'snt_ai_model_preference', function () {
	return 'claude-sonnet-5'; // equals SN_AI_FALLBACK_MODEL
} );
snt_ai_generate_with_constraints( 'p', 's' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-sonnet-5' ) ),
	'pin == fallback → single deduped id (no doubled claude-sonnet-5)' );

// ─── Test 14: max_tokens clamping ────────────────────────────────────
echo "\nTest 14: snt_ai_generate_with_constraints — max_tokens clamped to [1, 4096]\n";

// Upper bound
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'p', 's', 99999 );
hc_true( fixture_recorded_call_matches( 'using_max_tokens', array( 4096 ) ),
	'max_tokens=99999 → clamped to 4096' );

// Lower bound (negative)
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'p', 's', -5 );
hc_true( fixture_recorded_call_matches( 'using_max_tokens', array( 1 ) ),
	'max_tokens=-5 → clamped to 1' );

// Lower bound (zero)
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'p', 's', 0 );
hc_true( fixture_recorded_call_matches( 'using_max_tokens', array( 1 ) ),
	'max_tokens=0 → clamped to 1' );

// In-range value passes through unchanged
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'p', 's', 256 );
hc_true( fixture_recorded_call_matches( 'using_max_tokens', array( 256 ) ),
	'max_tokens=256 (in range) → passes through unchanged' );

// ─── Test 15: system instruction is forwarded to builder ─────────────
echo "\nTest 15: snt_ai_generate_with_constraints — system instruction forwarded\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'ok';
snt_ai_generate_with_constraints( 'user prompt', 'be brief and factual', 128 );
hc_true( fixture_recorded_call_matches( 'using_system_instruction', array( 'be brief and factual' ) ),
	'using_system_instruction recorded with caller-provided string' );

// ─── Test 16: usage recorded on happy path (v6.29.0) ─────────────────
echo "\nTest 16: snt_ai_generate_with_constraints — records token usage\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'a body';
$GLOBALS['__test_ai_result_usage']             = array(
	'prompt'     => 1500,
	'completion' => 400,
	'total'      => 1900,
);
$out = snt_ai_generate_with_constraints( 'p', 's', 512, 'insights_narration' );
hc_eq( 'a body', $out, 'body still returned via toText()' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 1, count( $log ), 'one usage entry recorded' );
hc_eq( 1500, $log[0]['prompt'] ?? null, 'prompt tokens recorded' );
hc_eq( 400, $log[0]['completion'] ?? null, 'completion tokens recorded' );
hc_eq( 1900, $log[0]['total'] ?? null, 'total tokens recorded' );
hc_eq( 'insights_narration', $log[0]['feature'] ?? null, 'feature label recorded' );
hc_eq( 'claude-sonnet-5-5', $log[0]['model'] ?? null, 'requested model preference recorded' );

// ─── Test 17: feature label defaults to 'generic' ───────────────────
echo "\nTest 17: snt_ai_generate_with_constraints — feature defaults to 'generic'\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'x';
snt_ai_generate_with_constraints( 'p', 's' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 'generic', $log[0]['feature'] ?? null, 'untagged call logs as generic' );

// ─── Test 18: empty body still records usage (tokens were spent) ─────
echo "\nTest 18: snt_ai_generate_with_constraints — empty body still logs usage\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = '   '; // trims to empty → WP_Error 502
$res = snt_ai_generate_with_constraints( 'p', 's', 256, 'excerpt' );
hc_true( is_wp_error( $res ), 'empty body still returns WP_Error (unchanged)' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 1, count( $log ), 'usage recorded anyway — the call consumed prompt tokens' );

// ─── Test 19: provider WP_Error result → no usage recorded ──────────
echo "\nTest 19: snt_ai_generate_with_constraints — provider WP_Error logs no usage\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = new WP_Error( 'provider_oops', 'rate limit', array( 'status' => 429 ) );
$res = snt_ai_generate_with_constraints( 'p', 's' );
hc_true( is_wp_error( $res ), 'provider error propagates' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 0, count( $log ), 'no usage entry when there is no result object' );

// ─── Test 20: snt_ai_usage_summary aggregation + by_feature + window ──
echo "\nTest 20: snt_ai_usage_summary — aggregation, by_feature, day window\n";
fixture_reset();
$now = time();
$GLOBALS['__test_options'][ SN_AI_USAGE_LOG_OPT ] = array(
	array( 'ts' => $now - 100,                   'feature' => 'insights',           'model' => 'm', 'prompt' => 100, 'completion' => 50, 'total' => 150 ),
	array( 'ts' => $now - 200,                   'feature' => 'insights_narration', 'model' => 'm', 'prompt' => 200, 'completion' => 60, 'total' => 260 ),
	array( 'ts' => $now - 100 * DAY_IN_SECONDS,  'feature' => 'insights',           'model' => 'm', 'prompt' => 999, 'completion' => 99, 'total' => 1098 ), // outside 30d
);
$sum = snt_ai_usage_summary( 30 );
hc_eq( 2, $sum['calls'], 'only in-window calls counted (old 100-day entry excluded)' );
hc_eq( 410, $sum['total'], 'in-window totals summed (150 + 260)' );
hc_eq( 300, $sum['prompt'], 'in-window prompt summed (100 + 200)' );
hc_eq( 150, $sum['by_feature']['insights']['total'] ?? null, 'by_feature insights total (in-window only)' );
hc_eq( 260, $sum['by_feature']['insights_narration']['total'] ?? null, 'by_feature narration total' );
hc_eq( 1, $sum['by_feature']['insights']['calls'] ?? null, 'out-of-window insights entry excluded from by_feature' );

// ─── Test 21: usage log capped FIFO at SN_AI_USAGE_LOG_CAP ───────────
echo "\nTest 21: usage log capped at SN_AI_USAGE_LOG_CAP (FIFO)\n";
fixture_reset();
$big = array();
for ( $i = 0; $i < SN_AI_USAGE_LOG_CAP + 25; $i++ ) {
	$big[] = array( 'ts' => time(), 'feature' => 'f', 'model' => 'm', 'prompt' => 1, 'completion' => 1, 'total' => 2 );
}
$GLOBALS['__test_options'][ SN_AI_USAGE_LOG_OPT ] = $big;
$GLOBALS['__test_ai_builder_supports_text']    = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'one more';
snt_ai_generate_with_constraints( 'p', 's', 64, 'f' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( SN_AI_USAGE_LOG_CAP, count( $log ), 'log capped at SN_AI_USAGE_LOG_CAP after append' );

// ─── Test 22: availability is memoized within a request (v6.39.2 PERF) ─
//
// snt_ai_can_text_generate() runs on 15-23 admin call sites per page load.
// Pre-v6.39.2 each call rebuilt a wp_ai_client_prompt('check') builder and
// re-ran the support check. Memoizing collapses that to one build per request.
// We prove it by counting builder constructions across two calls.
echo "\nTest 22: snt_ai_can_text_generate memoizes within a request\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = true;
hc_eq( true, snt_ai_can_text_generate(), 'first call returns true' );
hc_eq( true, snt_ai_can_text_generate(), 'second call returns true (from cache)' );
hc_eq( 1, $GLOBALS['__test_ai_builder_construct_count'],
	'builder constructed exactly once across two calls (memoized, not re-derived)' );

// ─── Test 23: snt_ai_reset_availability_cache forces a fresh re-check ──
//
// The cache is request-static; only an explicit reset re-derives it. The
// test harness depends on this to toggle provider state between blocks.
echo "\nTest 23: snt_ai_reset_availability_cache re-derives the value\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = true;
hc_eq( true, snt_ai_can_text_generate(), 'cached true on first derive' );
$GLOBALS['__test_ai_builder_supports_text'] = false; // provider drops mid-request (only reachable in test)
hc_eq( true, snt_ai_can_text_generate(), 'still true — value is memoized, not re-derived' );
snt_ai_reset_availability_cache();
hc_eq( false, snt_ai_can_text_generate(), 'after reset, re-derives to false' );

// ─── Test 24: catch path runs once → error_log fires at most once ─────
//
// When the support check throws, the catch logs once and caches false.
// Subsequent calls return the cached false WITHOUT re-entering the try (so
// no error_log spam on a broken provider). construct_count is the proxy:
// one construction = one catch = at most one error_log.
echo "\nTest 24: broken-provider catch path runs once (no error_log spam)\n";
fixture_reset();
$GLOBALS['__test_ai_builder_throws_on_method'] = 'is_supported_for_text_generation';
hc_eq( false, snt_ai_can_text_generate(), 'support-check throw → false' );
hc_eq( false, snt_ai_can_text_generate(), 'second call still false (cached, no re-throw)' );
hc_eq( 1, $GLOBALS['__test_ai_builder_construct_count'],
	'builder constructed once → catch + error_log ran at most once per request' );

// ─── Test 25: served model recorded; requested pin preserved (v6.39.2) ─
//
// Cost attribution must survive a provider substituting a different model
// than the pinned preference. We record BOTH: 'model' (requested) stays the
// pin for backward-compat with snt_ai_usage_summary; 'served_model' carries
// what the provider actually billed (getModelMetadata()->getId()).
echo "\nTest 25: snt_ai_record_usage records served model under substitution\n";
fixture_reset();
$GLOBALS['__test_ai_builder_supports_text'] = true;
$GLOBALS['__test_ai_builder_generate_returns'] = 'body';
$GLOBALS['__test_ai_served_model'] = 'claude-haiku-4-5'; // provider served Haiku despite the Sonnet pin
snt_ai_generate_with_constraints( 'p', 's', 256, 'tag_suggest' );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 'claude-sonnet-5-5', $log[0]['model'] ?? null, 'requested model pin preserved in model field' );
hc_eq( 'claude-haiku-4-5', $log[0]['served_model'] ?? null, 'served model recorded from getModelMetadata()->getId()' );

// ─── Test 26: served-model accessor missing → degrades, no fatal ──────
echo "\nTest 26: snt_ai_record_usage degrades when getModelMetadata is absent\n";
fixture_reset();
$res_no_meta = new TestAiResultNoModelMeta( new TestTokenUsage( 10, 5, 15 ) );
snt_ai_record_usage( 'generic', 'claude-sonnet-4-6', $res_no_meta );
$log = get_option( SN_AI_USAGE_LOG_OPT, array() );
hc_eq( 1, count( $log ), 'usage still recorded when model metadata is unavailable' );
hc_eq( '', $log[0]['served_model'] ?? null, 'served_model degrades to empty string (is_callable guard)' );

// ─── Test 27: snt_ai_model_pricing — known rates + filterable ────────
echo "\nTest 27: snt_ai_model_pricing — list rates\n";
fixture_reset();
$pricing = snt_ai_model_pricing();
hc_true( isset( $pricing['claude-sonnet-4-6'] ), 'pricing map includes claude-sonnet-4-6' );
hc_eq( 3.0, $pricing['claude-sonnet-4-6']['in'] ?? null, 'sonnet-4-6 input rate is $3/MTok' );
hc_eq( 15.0, $pricing['claude-sonnet-4-6']['out'] ?? null, 'sonnet-4-6 output rate is $15/MTok' );
// v6.52.0: Claude Sonnet 5 priced at standard list ($3/$15 per MTok). The intro
// $2/$10 (through 2026-08-31) is a temporary discount; the readout is a durable
// list-price estimate, so we hold the standard rate.
hc_true( isset( $pricing['claude-sonnet-5'] ), 'pricing map includes claude-sonnet-5' );
hc_eq( 2.0, $pricing['claude-sonnet-5']['in'] ?? null, 'sonnet-5 input rate is $2/MTok (list, read 2026-10-03)' );
hc_eq( 10.0, $pricing['claude-sonnet-5']['out'] ?? null, 'sonnet-5 output rate is $10/MTok (list, read 2026-10-03)' );
hc_eq( 1.0, $pricing['claude-haiku-4-5']['in'] ?? null, 'haiku-4-5 input rate is $1/MTok' );
hc_eq( array( 'in' => 0.10, 'out' => 0.50 ), $pricing['claude-haiku-5-5'] ?? null, 'haiku-5-5 lists at $0.10 and $0.50/MTok (prompts up to 100,000 tokens, read 2026-12-24)' );
hc_eq( array( 4.0, 20.0, 2.0, 10.0, 8.0, 40.0 ), array( $pricing['claude-opus-5-6']['in'] ?? null, $pricing['claude-opus-5-6']['out'] ?? null, $pricing['claude-sonnet-5-6']['in'] ?? null, $pricing['claude-sonnet-5-6']['out'] ?? null, $pricing['claude-fable-5-2']['in'] ?? null, $pricing['claude-fable-5-2']['out'] ?? null ), 'opus-5-6, sonnet-5-6 and fable-5-2 are priced (list, read 2026-12-24)' );
// v6.48.1: Gemini Flash rates (the alt-text vision route's models).
hc_eq( 0.10, $pricing['gemini-2.5-flash-lite']['in'] ?? null, 'gemini-2.5-flash-lite input rate is $0.10/MTok' );
hc_eq( 0.40, $pricing['gemini-2.5-flash-lite']['out'] ?? null, 'gemini-2.5-flash-lite output rate is $0.40/MTok' );
hc_eq( 0.30, $pricing['gemini-2.5-flash']['in'] ?? null, 'gemini-2.5-flash input rate is $0.30/MTok' );
hc_eq( 2.50, $pricing['gemini-2.5-flash']['out'] ?? null, 'gemini-2.5-flash output rate is $2.50/MTok' );

// ─── Test 28: snt_ai_estimate_cost — token math + unknown model ──────
echo "\nTest 28: snt_ai_estimate_cost — per-call cost\n";
fixture_reset();
// sonnet: 1000*$3/M + 500*$15/M = (3000 + 7500)/1e6 = 0.0105
hc_true( abs( snt_ai_estimate_cost( 'claude-sonnet-4-6', 1000, 500 ) - 0.0105 ) < 1e-9, 'sonnet cost = $0.0105 for 1000 prompt + 500 completion' );
// haiku: 1000*$1/M + 1000*$5/M = (1000 + 5000)/1e6 = 0.006
hc_true( abs( snt_ai_estimate_cost( 'claude-haiku-4-5', 1000, 1000 ) - 0.006 ) < 1e-9, 'haiku cost = $0.006 for 1000 prompt + 1000 completion' );
// gemini-2.5-flash-lite: 1000*$0.10/M + 1000*$0.40/M = (100 + 400)/1e6 = 0.0005
hc_true( abs( snt_ai_estimate_cost( 'gemini-2.5-flash-lite', 1000, 1000 ) - 0.0005 ) < 1e-9, 'flash-lite cost = $0.0005 for 1000 prompt + 1000 completion' );
hc_eq( 0.0, snt_ai_estimate_cost( 'some-unknown-model', 1000, 500 ), 'unknown model returns $0.00 (no fabricated rate)' );

// ─── Test 29: snt_ai_usage_summary — cost accumulation, shape kept ───
echo "\nTest 29: snt_ai_usage_summary — adds cost, preserves contract\n";
fixture_reset();
$now = time();
update_option(
	SN_AI_USAGE_LOG_OPT,
	array(
		// served_model drives pricing (sonnet): 1000 + 500 = $0.0105
		array( 'ts' => $now - 100, 'feature' => 'insights', 'model' => 'claude-sonnet-4-6', 'served_model' => 'claude-sonnet-4-6', 'prompt' => 1000, 'completion' => 500, 'total' => 1500 ),
		// served_model EMPTY → falls back to `model` (haiku): 2000 + 1000 = $0.007
		array( 'ts' => $now - 50, 'feature' => 'meta', 'model' => 'claude-haiku-4-5', 'served_model' => '', 'prompt' => 2000, 'completion' => 1000, 'total' => 3000 ),
		// unknown served_model → unpriced (excluded from $, counted separately)
		array( 'ts' => $now - 25, 'feature' => 'meta', 'model' => 'mystery', 'served_model' => 'mystery', 'prompt' => 100, 'completion' => 50, 'total' => 150 ),
	)
);
$sum = snt_ai_usage_summary( 30 );
// Existing shape preserved: ['calls'] stays the call total.
hc_eq( 3, $sum['calls'] ?? null, 'calls unchanged' );
hc_eq( 3100, $sum['prompt'] ?? null, 'prompt tokens summed (1000+2000+100)' );
hc_eq( 1550, $sum['completion'] ?? null, 'completion tokens summed (500+1000+50)' );
hc_eq( 4650, $sum['total'] ?? null, 'total tokens summed' );
// NEW: cost = 0.0105 (sonnet served) + 0.007 (haiku via model fallback) = 0.0175
hc_true( abs( ( $sum['cost'] ?? -1 ) - 0.0175 ) < 1e-9, 'cost accumulates with served_model + model fallback = $0.0175' );
hc_eq( 1, $sum['cost_unpriced_calls'] ?? null, 'one unpriced (unknown-model) call flagged' );
hc_true( abs( ( $sum['by_feature']['insights']['cost'] ?? -1 ) - 0.0105 ) < 1e-9, 'per-feature cost recorded for insights' );
hc_eq( $now - 100, $sum['window_start'] ?? null, 'window_start = oldest counted entry timestamp' );

// ─── Test 30: cost respects the snt_ai_model_pricing filter ──────────
echo "\nTest 30: snt_ai_model_pricing filter override\n";
fixture_reset();
add_filter(
	'snt_ai_model_pricing',
	function ( $rates ) {
		$rates['claude-sonnet-4-6'] = array( 'in' => 10.0, 'out' => 10.0 );
		return $rates;
	}
);
// 1000*$10/M + 1000*$10/M = 0.02
hc_true( abs( snt_ai_estimate_cost( 'claude-sonnet-4-6', 1000, 1000 ) - 0.02 ) < 1e-9, 'filter override changes the applied rate' );

// ─── Test 31: snt-status registers UNCONDITIONALLY (dead-Suggest-button regression) ──
//
// Root cause of the "Health Suggest buttons do nothing" report (2026-06-28):
// assets/health-suggest-actions.js is enqueued UNCONDITIONALLY on the Health +
// Tools tabs (it also serves the non-AI pattern-adoption + block-migration Suggest
// buttons), and it hard-declares 'snt-status' in its deps array. WordPress'
// WP_Dependencies::all_deps() silently DROPS a script whose declared dep is not
// registered (the handle is never added to to_do → never printed) — killing every
// Suggest button with no console error. The pre-fix registration was gated on
// snt_ai_is_available(), so on any no-AI / broken-provider / WP<7.0 install the dep
// vanished and the whole script never loaded. Registration MUST be unconditional:
// registration != enqueue, so a registered-but-unenqueued handle is never output
// and there is no cost to always registering it. This test fails if the AI gate is
// ever reintroduced (AI is forced unavailable in the fixture below).
echo "\nTest 31: snt-status registers unconditionally (regardless of AI availability)\n";
fixture_reset();
$GLOBALS['__test_ai_builder_returns_non_object'] = true; // force snt_ai_is_available() === false
if ( function_exists( 'snt_ai_reset_availability_cache' ) ) {
	snt_ai_reset_availability_cache();
}
hc_eq( false, snt_ai_is_available(), 'precondition: AI is unavailable in this fixture' );
if ( ! function_exists( 'snt_register_status_script' ) ) {
	hc_true( false, 'snt_register_status_script() must exist as a named, directly-callable function' );
} else {
	$GLOBALS['__test_registered_scripts'] = array();
	snt_register_status_script();
	hc_true(
		isset( $GLOBALS['__test_registered_scripts']['snt-status'] ),
		'snt-status is registered even though AI is unavailable (no AI gate on registration)'
	);
	$reg = $GLOBALS['__test_registered_scripts']['snt-status'] ?? array();
	hc_eq( array(), $reg['deps'] ?? null, 'snt-status registered with an empty deps array' );
	hc_true( ! empty( $reg['in_footer'] ), 'snt-status registered to load in the footer' );
}

// ─── Test 32: vision image attach + alt-text → Gemini routing (v6.48.0) ──
//
// snt_ai_generate_with_constraints() gained an optional image (path+mime),
// attached via the builder's ->with_file() when readable; and $feature is now
// passed to the snt_ai_model_preference filter so 'alt-text' routes to a vision
// model. The TestAiBuilder __call records ->with_file() with no mock change (it
// returns $this for any fluent call). fixture_reset() clears the filter registry,
// so re-register the route via snt_ai_register_alt_text_model_route() each block.
echo "\nTest 32: vision image attach + alt-text → Gemini routing\n";

function ai_saw_with_file() {
	foreach ( $GLOBALS['__test_ai_builder_recorded_calls'] as $c ) {
		if ( 'with_file' === $c['name'] ) { return true; }
	}
	return false;
}

$vimg = sys_get_temp_dir() . '/snt_seam_' . getmypid() . '.jpg';
file_put_contents( $vimg, 'IMG-BYTES' );

// Vision path: readable image + feature 'alt-text'.
fixture_reset();
snt_ai_register_alt_text_model_route();
snt_ai_generate_with_constraints( 'p', 's', 80, 'alt-text', $vimg, 'image/jpeg' );
hc_true( fixture_recorded_call_matches( 'with_file', array( $vimg, 'image/jpeg' ) ),
	'vision path: builder recorded with_file(path, mime)' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'gemini-3.1-flash-lite', 'claude-sonnet-5' ) ),
	'feature alt-text routes using_model_preference → [gemini-3.1-flash-lite, fallback]' );

// v7.3.0: the alt-text route default follows theme.ai_alt_model when set. The
// suite has no sn_setting; define a store-backed stub here (later blocks read
// the pinned default because the key is unset again below).
$GLOBALS['__settings'] = array();
if ( ! function_exists( 'sn_setting' ) ) {
	function sn_setting( $key, $default = null ) { return $GLOBALS['__settings'][ $key ] ?? $default; }
}
fixture_reset();
snt_ai_register_alt_text_model_route();
$GLOBALS['__settings']['theme.ai_alt_model'] = 'gemini-2.5-flash';
snt_ai_generate_with_constraints( 'p', 's', 80, 'alt-text', $vimg, 'image/jpeg' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'gemini-2.5-flash', 'claude-sonnet-5' ) ),
	'v7.3.0: alt-text default follows theme.ai_alt_model' );
unset( $GLOBALS['__settings']['theme.ai_alt_model'] );
fixture_reset();
snt_ai_register_alt_text_model_route();
snt_ai_generate_with_constraints( 'p', 's', 80, 'alt-text', $vimg, 'image/jpeg' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'gemini-3.1-flash-lite', 'claude-sonnet-5' ) ),
	'v7.3.0: absent setting keeps the pinned default' );

// Text-only path: no image → ZERO with_file calls, default Sonnet model unchanged.
fixture_reset();
snt_ai_register_alt_text_model_route();
snt_ai_generate_with_constraints( 'p', 's', 80, 'generic' );
hc_eq( false, ai_saw_with_file(), 'text path: zero with_file calls (text-only path byte-identical)' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-sonnet-5-5', 'claude-sonnet-5' ) ),
	'feature generic stays on the default pin list [claude-sonnet-5-5, claude-sonnet-5]' );

// Unreadable image path: ignored (is_readable guard), still routes to Gemini.
fixture_reset();
snt_ai_register_alt_text_model_route();
snt_ai_generate_with_constraints( 'p', 's', 80, 'alt-text', '/no/such/img.jpg', 'image/jpeg' );
hc_eq( false, ai_saw_with_file(), 'unreadable image: no with_file attached (is_readable guard)' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'gemini-3.1-flash-lite', 'claude-sonnet-5' ) ),
	'alt-text still routes to Gemini even when the image is unreadable (degrades to text-only)' );

// snt_ai_alt_text_model filter re-pins the alt-text model with no release.
fixture_reset();
snt_ai_register_alt_text_model_route();
add_filter( 'snt_ai_alt_text_model', function () { return 'gemini-2.5-flash'; } );
snt_ai_generate_with_constraints( 'p', 's', 80, 'alt-text', $vimg, 'image/jpeg' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'gemini-2.5-flash', 'claude-sonnet-5' ) ),
	'snt_ai_alt_text_model filter re-pins the alt-text model ([gemini-2.5-flash, fallback])' );

@unlink( $vimg );

// ─── Test 33: economy-tier model routing for one-liner features (v9.26.0) ──
//
// Short prose one-liners (meta_desc, excerpt, og_title, drift_phrase) route to
// Haiku 5.5; reasoning + structured-JSON features stay on the default.
// Registered at priority 20: a HARD FLOOR over the owner dropdown.
// The harness clears filters on fixture_reset() and runs them in registration
// order, so re-register the route each block (and any dropdown filter BEFORE
// it), mirroring the alt-text route tests above.
echo "\nTest 33: economy-tier model routing (v9.26.0)\n";

// (a) each economy feature routes to Haiku (+ the Sonnet 5 fallback net).
foreach ( array( 'meta_desc', 'excerpt', 'og_title', 'drift_phrase' ) as $economy ) {
	fixture_reset();
	snt_ai_register_economy_model_route();
	snt_ai_generate_with_constraints( 'p', 's', 150, $economy );
	hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-haiku-5-5', 'claude-sonnet-5' ) ),
		"economy feature $economy routes to Haiku 5.5" );
}

// (b) a reasoning feature is NOT economy — stays on the default (deduped).
fixture_reset();
snt_ai_register_economy_model_route();
snt_ai_generate_with_constraints( 'p', 's', 2048, 'insights' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-sonnet-5-5', 'claude-sonnet-5' ) ),
	'reasoning feature insights stays on the default (Sonnet 5.5, then the fallback)' );

// (c) HARD FLOOR: even with the owner dropdown forcing Opus, the economy route
// wins for an economy feature (register the dropdown first → same order as the
// production priority 20 > 10).
fixture_reset();
add_filter( 'snt_ai_model_preference', function () { return 'claude-opus-4-8'; }, 10, 4 );
snt_ai_register_economy_model_route();
snt_ai_generate_with_constraints( 'p', 's', 60, 'og_title' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-haiku-5-5', 'claude-sonnet-5' ) ),
	'hard floor: economy feature stays Haiku even when the dropdown forces Opus' );
hc_eq( false, fixture_recorded_call_matches( 'using_model_preference', array( 'claude-opus-4-8', 'claude-sonnet-5' ) ),
	'hard floor: the Opus pin is NOT applied to an economy feature' );

// (d) ESCAPE HATCH: snt_ai_economy_model returning the inherited model opts a
// feature back onto the owner's choice.
fixture_reset();
add_filter( 'snt_ai_model_preference', function () { return 'claude-opus-4-8'; }, 10, 4 );
snt_ai_register_economy_model_route();
add_filter( 'snt_ai_economy_model', function ( $model, $feature, $inherited ) { return $inherited; }, 10, 3 );
snt_ai_generate_with_constraints( 'p', 's', 150, 'meta_desc' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-opus-4-8', 'claude-sonnet-5' ) ),
	'escape hatch: snt_ai_economy_model → inherited opts meta_desc back to the owner pick' );

// (e) the economy feature LIST is filterable (add/drop economy features).
fixture_reset();
add_filter( 'snt_ai_economy_features', function () { return array( 'insights' ); } );
snt_ai_register_economy_model_route();
snt_ai_generate_with_constraints( 'p', 's', 2048, 'insights' );
hc_true( fixture_recorded_call_matches( 'using_model_preference', array( 'claude-haiku-5-5', 'claude-sonnet-5' ) ),
	'snt_ai_economy_features filter can add a feature to the economy tier' );

// ─── Test 34: monthly AI spend cap (v9.26.0) ──
//
// A durable YYYY-MM rollup (immune to the FIFO log's 200-entry eviction) plus a
// hard gate in snt_ai_generate_with_constraints. Default budget 0 = off. The
// gate reads theme.ai_monthly_budget via the sn_setting stub defined in Test 32.
echo "\nTest 34: monthly AI spend cap (v9.26.0)\n";

// (a) rollup accounting: costs accumulate into this month's bucket.
update_option( SN_AI_SPEND_ROLLUP_OPT, array() );
snt_ai_add_month_spend( 0.02 );
snt_ai_add_month_spend( 0.03 );
hc_true( abs( snt_ai_spend_this_month() - 0.05 ) < 1e-9, 'rollup accumulates this month to $0.05' );
snt_ai_add_month_spend( 0 );
snt_ai_add_month_spend( -1.5 );
hc_true( abs( snt_ai_spend_this_month() - 0.05 ) < 1e-9, 'zero/negative cost is a no-op' );

// (b) the gate fires when this month's spend has reached the budget — BEFORE
// any model call (the builder is never constructed). fixture_reset() clears the
// option store (line 364), so seed the rollup AFTER it.
fixture_reset();
snt_ai_add_month_spend( 0.05 );
$GLOBALS['__settings']['theme.ai_monthly_budget'] = 0.05; // == seeded spend
$g = snt_ai_generate_with_constraints( 'p', 's', 100, 'insights' );
hc_true( is_wp_error( $g ) && 'snt_ai_over_budget' === $g->get_error_code(),
	'spend >= budget → snt_ai_over_budget WP_Error' );
hc_true( fixture_first_call_index( 'using_model_preference' ) < 0,
	'over-budget short-circuits before the generation builder chain runs' );

// (c) under budget → the gate does not fire; the call proceeds past it.
fixture_reset();
snt_ai_add_month_spend( 0.05 );
$GLOBALS['__settings']['theme.ai_monthly_budget'] = 1.00; // >> seeded $0.05
$g2 = snt_ai_generate_with_constraints( 'p', 's', 100, 'insights' );
hc_eq( false, is_wp_error( $g2 ) && 'snt_ai_over_budget' === $g2->get_error_code(),
	'spend < budget → the budget gate does not fire' );
hc_true( (int) $GLOBALS['__test_ai_builder_construct_count'] > 0,
	'under-budget: the call proceeds past the gate (builder constructed)' );

// (d) budget 0 (off) → no cap even with plenty of spend on the books.
fixture_reset();
snt_ai_add_month_spend( 10.0 );
$GLOBALS['__settings']['theme.ai_monthly_budget'] = 0;
$g3 = snt_ai_generate_with_constraints( 'p', 's', 100, 'insights' );
hc_eq( false, is_wp_error( $g3 ) && 'snt_ai_over_budget' === $g3->get_error_code(),
	'budget 0 = off: no cap even with spend recorded' );

// (e) rollup prunes to the retained window (SN_AI_SPEND_MONTHS buckets).
update_option( SN_AI_SPEND_ROLLUP_OPT, array() );
for ( $m = 1; $m <= SN_AI_SPEND_MONTHS + 3; $m++ ) {
	$roll = get_option( SN_AI_SPEND_ROLLUP_OPT, array() );
	$roll[ sprintf( '2020-%02d', $m ) ] = 0.01 * $m; // synthetic historical buckets
	update_option( SN_AI_SPEND_ROLLUP_OPT, $roll, false );
}
snt_ai_add_month_spend( 0.01 ); // current-month bucket → triggers the prune
$roll = get_option( SN_AI_SPEND_ROLLUP_OPT, array() );
hc_true( count( $roll ) <= SN_AI_SPEND_MONTHS, 'rollup prunes to SN_AI_SPEND_MONTHS buckets' );

unset( $GLOBALS['__settings']['theme.ai_monthly_budget'] );
update_option( SN_AI_SPEND_ROLLUP_OPT, array() );

// ─── v8.1.1: snt_ai_error_with_message — empty-message transport errors ───
// Live incident 2026-07-02: an SDK-wrapped WP_Error with an EMPTY message
// reached the Health-tab JS as "Unknown error." — undiagnosable from the UI.
// The seam guarantees every transport error carries a code-labeled message.
echo "\nGroup: v8.1.1 empty-message transport error guard\n";
$has_msg = new WP_Error( 'snt_x', 'real message', array( 'status' => 502 ) );
hc_true( snt_ai_error_with_message( $has_msg ) === $has_msg, 'error with a message passes through untouched' );
$empty_e  = new WP_Error( 'sdk_overloaded', '', array( 'status' => 529 ) );
$wrapped  = snt_ai_error_with_message( $empty_e );
hc_eq( 'sdk_overloaded', $wrapped->get_error_code(), 'empty-message wrap keeps the code' );
hc_true( '' !== trim( (string) $wrapped->get_error_message() ), 'empty-message wrap guarantees a message' );
hc_true( false !== strpos( (string) $wrapped->get_error_message(), 'sdk_overloaded' ), 'message names the code for diagnosability' );

// ─── v13.21.0: per-feature monthly spend rollup ("AI spend itemized by door") ───
echo "\nGroup: v13.21.0 per-feature spend rollup\n";

// (a) fold arithmetic: features accumulate independently, sorted highest first.
update_option( SN_AI_SPEND_FEATURE_OPT, array() );
snt_ai_add_month_feature_spend( 'insights', 0.02 );
snt_ai_add_month_feature_spend( 'drift_detect', 0.01 );
snt_ai_add_month_feature_spend( 'insights', 0.03 );
$by = snt_ai_spend_this_month_by_feature();
hc_true( abs( ( $by['insights'] ?? 0 ) - 0.05 ) < 1e-9, 'insights bucket accumulates to $0.05' );
hc_true( abs( ( $by['drift_detect'] ?? 0 ) - 0.01 ) < 1e-9, 'drift_detect bucket holds $0.01' );
hc_eq( 'insights', array_key_first( $by ), 'itemization sorts highest spend first' );

// (b) same guards as the total fold: zero/negative are no-ops; '' folds under
// the generate.php default label rather than creating an unlabeled bucket.
snt_ai_add_month_feature_spend( 'insights', 0 );
snt_ai_add_month_feature_spend( 'insights', -2 );
$by = snt_ai_spend_this_month_by_feature();
hc_true( abs( ( $by['insights'] ?? 0 ) - 0.05 ) < 1e-9, 'zero/negative cost is a no-op' );
snt_ai_add_month_feature_spend( '', 0.02 );
$by = snt_ai_spend_this_month_by_feature();
hc_true( abs( ( $by['generic'] ?? 0 ) - 0.02 ) < 1e-9, "'' folds under 'generic' (the generate default)" );

// (c) an empty month is ABSENCE (empty array), never a zero-filled shape — the
// renderer skips the whole section on it.
update_option( SN_AI_SPEND_FEATURE_OPT, array() );
hc_eq( array(), snt_ai_spend_this_month_by_feature(), 'empty month -> empty array, not zeros' );

// (d) prunes to the same SN_AI_SPEND_MONTHS window as the total rollup.
update_option( SN_AI_SPEND_FEATURE_OPT, array() );
for ( $m = 1; $m <= SN_AI_SPEND_MONTHS + 3; $m++ ) {
	$roll = get_option( SN_AI_SPEND_FEATURE_OPT, array() );
	$roll[ sprintf( '2020-%02d', $m ) ] = array( 'insights' => 0.01 ); // synthetic historical buckets
	update_option( SN_AI_SPEND_FEATURE_OPT, $roll, false );
}
snt_ai_add_month_feature_spend( 'insights', 0.01 ); // current-month bucket -> triggers the prune
$roll = get_option( SN_AI_SPEND_FEATURE_OPT, array() );
hc_true( count( $roll ) <= SN_AI_SPEND_MONTHS, 'feature rollup prunes to SN_AI_SPEND_MONTHS buckets' );

// (e) LOCKSTEP with the total, driven through the REAL producer: one generate
// call must land the identical figure in both rollups — that identity is the
// itemization's whole claim. fixture_reset() clears the option store and seeds
// usage 120/40 on the default (priced) model, so the cost is provably nonzero.
fixture_reset();
$g = snt_ai_generate_with_constraints( 'p', 's', 100, 'itemize_probe' );
hc_true( ! is_wp_error( $g ), 'probe generation succeeds' );
$total = snt_ai_spend_this_month();
$by    = snt_ai_spend_this_month_by_feature();
hc_true( $total > 0, 'the probe call recorded a nonzero total (non-vacuous)' );
hc_true( isset( $by['itemize_probe'] ) && abs( $by['itemize_probe'] - $total ) < 1e-9,
	'the feature bucket equals the total: itemization cannot drift from what it breaks down' );
update_option( SN_AI_SPEND_FEATURE_OPT, array() );
update_option( SN_AI_SPEND_ROLLUP_OPT, array() );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
