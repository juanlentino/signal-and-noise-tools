<?php
/**
 * Signal & Noise — verifiable provenance: the human-facing /verify page.
 *
 * A standalone, noindex, client-side verifier. The page's job is limited to
 * emitting a static shell plus the config an in-browser script needs (every
 * endpoint as a data attribute — the JS hardcodes no URL); ALL cryptographic
 * and network verification happens in the reader's own browser
 * (assets/js/prov-verify.js). This file holds no keys and does no signing.
 * Flush-free virtual route (template_redirect priority 0; WP::handle_404() is
 * kept off this postless path by sn_prov_route_pre_handle_404()), same mechanism as
 * inc/provenance-did.php. Gated by SN_PROV_VERIFY_TEST for the standalone
 * test fixture, mirroring the SN_PROV_DID_TEST pattern.
 *
 * @package SignalNoiseTools
 * @since 9.73.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/asset-ver.php'; // snt_asset_ver(): the file timestamp for `ver`.

require_once __DIR__ . '/theme-init-script.php';
require_once __DIR__ . '/provenance-verify-look.php'; // The theme's design names for this page.
require_once __DIR__ . '/provenance-verify-words.php'; // The scripts' sentences and the link to the other language.
require_once __DIR__ . '/indexable.php'; // SN_PROV_VERIFY_PATH: this route and the indexable predicate read one path.

/**
 * Is this request for /verify, or for its Spanish address while that one is
 * served (sn_lang_route())? A trailing slash and a query string are both
 * accepted; a path merely prefixed with "verify" (or the unrelated
 * /provenance/verify Page) is not.
 *
 * @param string $uri
 * @return bool
 */
function sn_prov_verify_is_request( $uri ) {
	$path = strtok( (string) $uri, '?' );
	$path = '/' . trim( (string) $path, '/' );
	// Compare against home_url()'s own path so a subdirectory install
	// (REQUEST_URI "/blog/verify") matches the same /verify the chip links
	// point at via home_url( '/verify?…' ). Root installs reduce to '/verify'.
	$routes = array( SN_PROV_VERIFY_PATH );
	if ( function_exists( 'sn_lang_route' ) && 'verify' === sn_lang_route() ) {
		$routes[] = SN_PROV_VERIFY_PATH_ES;
	}
	foreach ( $routes as $route ) {
		$home_path = function_exists( 'wp_parse_url' )
			? (string) wp_parse_url( home_url( $route ), PHP_URL_PATH )
			: $route;
		if ( '/' . trim( $home_path, '/' ) === $path ) {
			return true;
		}
	}
	return false;
}

/**
 * Sanitize the ?note= param to a lowercase UUID shape, or '' if it isn't one.
 * A blank return means "no prefill" — it is never echoed as the raw input.
 *
 * @param string $raw
 * @return string
 */
/**
 * THE ONE producer of verification endpoints (v11.7.0, R5, §9.5 P-53).
 *
 * Extracted from the shell so the /verify page and the in-page verification
 * manifest (inc/provenance-machine-pointers.php) consume the SAME derivation
 * — one definition, structural parity, no drift between the two surfaces an
 * anonymous agent might follow. Every host here is pinned in reviewed code:
 * the site's own origin (rest_url/home_url), the fixed ledger raw host via
 * the same owner/repo filters sn_prov_ledger_note_url() uses, and the fixed
 * mempool explorer. Nothing is assembled from options, meta, or content.
 *
 * rest_url(), never a hand-built /wp-json/ prefix: a site with a customized
 * rest prefix (rest_url_prefix filter) serves REST somewhere else entirely,
 * and the hardcoded path dies silently there.
 *
 * @return array{credential_base:string,did_url:string,keys_url:string,owner:string,repo:string,ledger_base:string,mempool_base:string}
 */
function sn_prov_verify_endpoints() {
	$ns    = defined( 'SN_REST_NAMESPACE' ) ? SN_REST_NAMESPACE : 'signal-noise/v1';
	$owner = (string) apply_filters( 'sn_prov_ledger_owner', 'juanlentino' );
	$repo  = (string) apply_filters( 'sn_prov_ledger_repo', 'signal-and-noise-provenance' );
	return array(
		'credential_base' => rest_url( $ns . '/credential/' ),
		'did_url'         => home_url( '/.well-known/did.json' ),
		'keys_url'        => home_url( '/.well-known/provenance-keys.json' ),
		'owner'           => $owner,
		'repo'            => $repo,
		'ledger_base'     => "https://raw.githubusercontent.com/{$owner}/{$repo}/main/",
		'mempool_base'    => 'https://mempool.space/api/',
	);
}

function sn_prov_verify_sanitize_uid( $raw ) {
	$raw = strtolower( trim( (string) $raw ) );
	if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $raw ) ) {
		return '';
	}
	return $raw;
}

/**
 * Sanitize the ?v= param to a non-negative int. 0 means "unset/invalid" (the
 * page then verifies whichever version the credential endpoint resolves as
 * latest); a decimal string truncates, a negative or non-numeric value blanks.
 *
 * @param string $raw
 * @return int
 */
function sn_prov_verify_sanitize_version( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw || ! is_numeric( $raw ) ) {
		return 0;
	}
	$v = (int) $raw;
	return $v > 0 ? $v : 0;
}

/**
 * Build the enqueue-free asset URL for a file under this plugin, with the
 * file's modification time as a cache-buster query param: the same
 * plugins_url() + snt_asset_ver() mechanism used for the enqueued
 * provenance/maturity front-end styles, written inline because this
 * standalone route never runs through the normal wp_enqueue_scripts lifecycle.
 *
 * @param string $rel_path Path relative to the plugin root, e.g. 'assets/js/prov-verify.js'.
 * @return string
 */
function sn_prov_verify_asset_url( $rel_path ) {
	$url = plugins_url( $rel_path, SNT_PATH . 'signal-and-noise-tools.php' );
	return $url . '?ver=' . rawurlencode( snt_asset_ver( SNT_PATH . $rel_path ) );
}

/**
 * Emit the standalone verifier page (always 200 — even a malformed/absent
 * ?note=/?v= just renders a blank-prefilled page; there is nothing to 404).
 */
function sn_prov_verify_send() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only prefill of a public page, never a state change.
	$raw_note    = isset( $_GET['note'] ) ? sanitize_text_field( wp_unslash( $_GET['note'] ) ) : '';
	$raw_version = isset( $_GET['v'] ) ? sanitize_text_field( wp_unslash( $_GET['v'] ) ) : '';
	// v10.84.0: which ledger directory holds this subject's record. An ALLOWLIST,
	// never the raw value — it reaches the client and becomes part of a fetched
	// URL. Absent means 'note', which is what every link minted before v10.84.0
	// meant, so old links keep verifying unchanged.
	$raw_kind    = isset( $_GET['kind'] ) ? sanitize_text_field( wp_unslash( $_GET['kind'] ) ) : '';
	$kind        = in_array( $raw_kind, array( 'note', 'page' ), true ) ? $raw_kind : 'note';
	// phpcs:enable WordPress.Security.NonceVerification.Recommended
	$uid         = sn_prov_verify_sanitize_uid( $raw_note );
	$version     = sn_prov_verify_sanitize_version( $raw_version );

	$sn_v_ep         = sn_prov_verify_endpoints();
	$credential_base = $sn_v_ep['credential_base'];
	$did_url         = $sn_v_ep['did_url'];
	$keys_url        = $sn_v_ep['keys_url'];
	$owner           = $sn_v_ep['owner'];
	$repo            = $sn_v_ep['repo'];
	$ledger_base     = $sn_v_ep['ledger_base'];
	$mempool_base    = $sn_v_ep['mempool_base'];

	$css_url  = sn_prov_verify_asset_url( 'assets/css/prov-verify.css' );
	$core_url = sn_prov_verify_asset_url( 'assets/js/prov-verify-core.js' );
	$js_url   = sn_prov_verify_asset_url( 'assets/js/prov-verify.js' );
	$diff_url = sn_prov_verify_asset_url( 'assets/js/prov-verify-diff.js' );
	$tabs_url = sn_prov_verify_asset_url( 'assets/js/prov-verify-tabs.js' );

	// The site's own design: the theme's names, and the font files its look
	// names. A theme that gives none leaves the stylesheet's own values and the
	// fallback fonts (Impact, Courier New).
	$look  = sn_prov_verify_look();
	$faces = '';
	if ( function_exists( 'wp_print_font_faces' ) ) {
		ob_start();
		wp_print_font_faces();
		$faces = (string) ob_get_clean();
	}

	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	header( 'Cache-Control: public, max-age=300' ); // the same five minutes as did.json and the key mirror
	ob_start();
	?>
<!DOCTYPE html>
<?php // The site's own language (en-US), as every theme page says it; a bare
// "en" made this one route disagree. The fallback is for the test harness. ?>
<html <?php if ( function_exists( 'language_attributes' ) ) { language_attributes(); } else { echo 'lang="en-US"'; } ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<?php // 16.2.4: a description and a self-canonical. The page is noindex, but
// site scanners (Bing's, 2026-09-18) audit whatever they crawl and listed
// every ?note= variant as a page without a description, one row per note,
// a row more for every note the queue publishes. The canonical folds the
// variants into one URL for any reader that honors it; the description
// says what the page is. Neither changes the noindex. ?>
<meta name="description" content="<?php esc_attr_e( 'Verify a note from juanlentino.com: recompute its content hash, check the Ed25519 signature under the published key, and confirm the OpenTimestamps proof against the Bitcoin block. Client-side, no account.', 'signal-and-noise-tools' ); ?>">
<?php // 2026-10-22: with the trailing slash. The bare /verify 301s to /verify/, so the canonical named a redirect.
// Each language names its own address. ?>
<link rel="canonical" href="<?php echo esc_url( home_url( ( sn_es_drawing() ? SN_PROV_VERIFY_PATH_ES : SN_PROV_VERIFY_PATH ) . '/' ) ); ?>">
<?php // The &mdash; here is the site-wide DOCUMENT-TITLE separator, matching
// inc/seo.php's "Page Name — Site Name" format, not prose. Deliberately left
// by the em-dash sweep, the same exemption v10.48.2 applied across wp-admin.
// Changing it would make this one route's tab title disagree with every
// other page on the site. ?>
<title><?php esc_html_e( 'Verify a Note', 'signal-and-noise-tools' ); ?> &mdash; <?php echo esc_html( function_exists( 'get_bloginfo' ) ? get_bloginfo( 'name' ) : 'Signal & Noise' ); ?></title>
<?php // Replay the SITE'S dark-mode choice before first paint. /verify prints its
// own document and loads no theme CSS, so without this a reader who toggled dark
// on juanlentino.com gets flashed a white page here whenever their OS is light.
// Same origin, so the theme's own localStorage key is readable; the stylesheet
// falls back to prefers-color-scheme when nothing is stored. Inline and BEFORE
// the stylesheet on purpose: a deferred script would stamp the attribute after
// the first paint, which is the flash it exists to prevent. try/catch because
// localStorage throws outright in some privacy modes. ?>
<?php // 2026-10-20: the THEME's own theme-init bytes (inc/theme-init-script.php),
// so the strict CSP's existing hash covers this page too.
echo sn_theme_init_script() . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static script, key slug-filtered. ?>
<link rel="stylesheet" href="<?php echo esc_url( $css_url ); ?>">
<?php
// The two files the first screen needs, when the look still names them.
preg_match_all( "~url\('([^']+/(?:bebas-neue|dm-mono-300)-latin\.woff2)'\)~", $faces, $first );
foreach ( $first[1] as $font_url ) {
	echo '<link rel="preload" href="' . esc_url( $font_url ) . '" as="font" type="font/woff2" crossorigin>' . "\n";
}
echo $faces; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- printed by core's wp_print_font_faces().
if ( '' !== $look ) {
	echo '<style>' . $look . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS names and values without angle brackets, see sn_prov_verify_look().
}
?>
</head>
<body>
<?php // A standalone document gets none of the theme's chrome, so it carries the
// theme's skip link itself (styled to match in prov-verify.css). ?>
<a class="sn-verify-skip" href="#sn-verify-main"><?php esc_html_e( 'Skip to content', 'signal-and-noise-tools' ); ?></a>
<div class="sn-verify"
	data-credential-base="<?php echo esc_attr( $credential_base ); ?>"
	data-did-url="<?php echo esc_attr( $did_url ); ?>"
	data-keys-url="<?php echo esc_attr( $keys_url ); ?>"
	data-ledger-base="<?php echo esc_attr( $ledger_base ); ?>"
	data-mempool-base="<?php echo esc_attr( $mempool_base ); ?>"
	data-note="<?php echo esc_attr( $uid ); ?>"
	data-version="<?php echo esc_attr( (string) $version ); ?>"
	data-kind="<?php echo esc_attr( $kind ); ?>"
>
	<header class="sn-verify-head">
		<p class="sn-verify-kicker">Signal &amp; Noise</p>
		<h1><?php esc_html_e( 'Verify a Note', 'signal-and-noise-tools' ); ?></h1>
		<?php // v11.6.0 (R5, §9/P-51): the lede stops overclaiming. The old copy
		// said "nothing is taken on trust from this site" — while the CODE
		// running the checks came from this site, which is exactly the trust
		// the standalone verifier below exists to remove. The honest claim:
		// the checks run against public artifacts, and the page names its own
		// residual trust and the way out of it. ?>
		<p class="sn-verify-lede"><?php esc_html_e( 'Four checks run right here, in your browser, against the public ledger and the Bitcoin chain. One honest caveat: the code running them was served by this site. If that is the trust you came to question, the section at the end of this page shows how to run the same checks without it.', 'signal-and-noise-tools' ); ?></p>
	</header>
	<main id="sn-verify-main" tabindex="-1">

	<?php // The verdict band leads the page in the DOM, not only on screen: it is
	// hidden until a run starts, so an idle page opens on the form (the whole
	// job when there is no ?note=) and a running page opens on its answer.
	// Visual order and focus order stay identical in both modes — no CSS
	// `order` reshuffling to desynchronize them. ?>
	<section class="sn-verify-verdict" data-role="verdict" data-level="running" hidden aria-labelledby="sn-verify-verdict-word">
		<p class="sn-verify-verdict-kicker"><?php esc_html_e( 'Verdict', 'signal-and-noise-tools' ); ?></p>
		<p class="sn-verify-verdict-word" id="sn-verify-verdict-word" data-role="verdict-word"><?php esc_html_e( 'Checking', 'signal-and-noise-tools' ); ?></p>
		<p class="sn-verify-verdict-line" data-role="verdict-line"></p>
		<?php // A four-segment index of the docket below, mirroring each check's
		// state. aria-hidden: it is a redundant visual summary of four rows a
		// screen reader already reads in full, and the verdict line above it
		// already names every check that did not pass. ?>
		<ol class="sn-verify-tally" data-role="tally" aria-hidden="true">
			<li class="sn-verify-tally-seg" data-check="signature"></li>
			<li class="sn-verify-tally-seg" data-check="content-hash"></li>
			<li class="sn-verify-tally-seg" data-check="live-match"></li>
			<li class="sn-verify-tally-seg" data-check="anchor"></li>
		</ol>
		<p class="sn-verify-verdict-meta" data-role="verdict-meta"></p>
	</section>

	<?php // The withdrawal's REASONS. Hidden until a VERIFIED retraction is in
	// force; the verdict band alone says a record was withdrawn, which is the
	// alarm, not the explanation. A reader who is told "Retracted" and nothing
	// else has been given a worse position than before they asked.
	//
	// Rendered entirely by assets/js/prov-verify.js via textContent — the prose
	// arrives from the public ledger, and this page never assigns fetched text
	// into the DOM as markup. ?>
	<section class="sn-verify-retraction" data-role="retraction" hidden aria-labelledby="sn-verify-retraction-word">
		<p class="sn-verify-retraction-kicker"><?php esc_html_e( 'Withdrawn by the publisher', 'signal-and-noise-tools' ); ?></p>
		<p class="sn-verify-retraction-word" id="sn-verify-retraction-word"><?php esc_html_e( 'This record\'s publisher says it was wrong.', 'signal-and-noise-tools' ); ?></p>
		<p class="sn-verify-retraction-kept"><?php
		/* translators: 1: opens the emphasis on "not". 2: closes it. */
		printf( esc_html__( 'The record has %1$snot%2$s been deleted. It stays exactly where it was published — anyone who fetched, cited or compared against it can still find what was actually said. This withdrawal is published beside it, signed by the same key and anchored in the same chain.', 'signal-and-noise-tools' ), '<strong>', '</strong>' );
		?></p>
		<dl class="sn-verify-retraction-rows" data-role="retraction-rows"></dl>
		<p class="sn-verify-retraction-source" data-role="retraction-source"></p>
	</section>

	<form class="sn-verify-form" data-role="paste-form">
		<label for="sn-verify-input"><?php esc_html_e( 'Paste a Note URL, or a note id', 'signal-and-noise-tools' ); ?></label>
		<input id="sn-verify-input" name="note" type="text" autocomplete="off" spellcheck="false" placeholder="<?php esc_attr_e( 'https://…/a-note-slug or a note id', 'signal-and-noise-tools' ); ?>">
		<button type="submit"><?php esc_html_e( 'Verify', 'signal-and-noise-tools' ); ?></button>
	</form>

	<?php // Its own polite live region: every status message ("No public credential
	// exists…", "Could not reach…", "Done.") must reach screen readers — on the
	// error paths this line is the ONLY feedback a run produces. The verdict
	// announcements coalesce in a separate region, so no double-reads. ?>
	<p class="sn-verify-status-line" data-role="status-line" aria-live="polite"></p>

	<?php // Three panels, one nav, one at a time — not three stacked sections.
	// The verdict and the intake above are the page's constants; the checks,
	// the raw values and the diff tool are three DIFFERENT questions, and
	// stacking all three is what made this 2,400px of scroll in which the
	// answer occupied the first 15%.
	//
	// Authored as a real WAI-ARIA tablist (roving tabindex + arrow keys are
	// wired in assets/js/prov-verify-tabs.js). It degrades honestly: with no
	// tab script the nav is inert and all three panels stay visible, which is
	// the pre-v10.49.0 page — worse, never broken.
	//
	// A div, not a nav element: the tabs switch panels of this page and navigate
	// nowhere, so a navigation landmark misnamed them. The tablist carries the
	// name the landmark had. ?>
	<div class="sn-verify-nav">
		<div class="sn-verify-nav-list" data-role="tablist" role="tablist" aria-label="<?php esc_attr_e( 'Verification sections', 'signal-and-noise-tools' ); ?>">
			<button type="button" class="sn-verify-tab" role="tab" id="sn-tab-checks" aria-controls="sn-panel-checks" aria-selected="true" data-panel="checks">
				<span class="sn-verify-tab-label"><?php esc_html_e( 'The four checks', 'signal-and-noise-tools' ); ?></span>
				<span class="sn-verify-tab-badge" data-role="tab-badge" aria-hidden="true"></span>
			</button>
			<button type="button" class="sn-verify-tab" role="tab" id="sn-tab-walk" aria-controls="sn-panel-walk" aria-selected="false" data-panel="walk">
				<span class="sn-verify-tab-label"><?php esc_html_e( 'Proof walk', 'signal-and-noise-tools' ); ?></span>
			</button>
			<button type="button" class="sn-verify-tab" role="tab" id="sn-tab-compare" aria-controls="sn-panel-compare" aria-selected="false" data-panel="compare">
				<span class="sn-verify-tab-label"><?php esc_html_e( 'Compare versions', 'signal-and-noise-tools' ); ?></span>
			</button>
		</div>
	</div>

	<section class="sn-verify-docket" id="sn-panel-checks" role="tabpanel" aria-labelledby="sn-tab-checks" data-panel="checks" tabindex="0">
		<p class="sn-verify-sec-lede"><?php esc_html_e( 'Each one runs against a different witness: this site, the independent git ledger, and the Bitcoin chain. Any of them can contradict the others.', 'signal-and-noise-tools' ); ?></p>

	<ol class="sn-verify-checks" data-role="checks">
		<li class="sn-verify-check" data-check="signature">
			<span class="sn-verify-check-no" aria-hidden="true">01</span>
			<span class="sn-verify-check-name"><?php esc_html_e( 'Signature', 'signal-and-noise-tools' ); ?></span>
			<span class="sn-verify-check-state" data-role="state"><?php esc_html_e( 'pending', 'signal-and-noise-tools' ); ?></span>
			<p class="sn-verify-check-detail" data-role="detail"></p>
		</li>
		<li class="sn-verify-check" data-check="content-hash">
			<span class="sn-verify-check-no" aria-hidden="true">02</span>
			<span class="sn-verify-check-name"><?php esc_html_e( 'Content hash', 'signal-and-noise-tools' ); ?></span>
			<span class="sn-verify-check-state" data-role="state"><?php esc_html_e( 'pending', 'signal-and-noise-tools' ); ?></span>
			<p class="sn-verify-check-detail" data-role="detail"></p>
		</li>
		<li class="sn-verify-check" data-check="live-match">
			<span class="sn-verify-check-no" aria-hidden="true">03</span>
			<span class="sn-verify-check-name"><?php esc_html_e( 'Live match', 'signal-and-noise-tools' ); ?></span>
			<span class="sn-verify-check-state" data-role="state"><?php esc_html_e( 'pending', 'signal-and-noise-tools' ); ?></span>
			<p class="sn-verify-check-detail" data-role="detail"></p>
		</li>
		<li class="sn-verify-check" data-check="anchor">
			<span class="sn-verify-check-no" aria-hidden="true">04</span>
			<span class="sn-verify-check-name"><?php esc_html_e( 'Bitcoin anchor', 'signal-and-noise-tools' ); ?></span>
			<span class="sn-verify-check-state" data-role="state"><?php esc_html_e( 'pending', 'signal-and-noise-tools' ); ?></span>
			<p class="sn-verify-check-detail" data-role="detail"></p>
		</li>
	</ol>
	</section>

	<p class="sn-verify-live" data-role="announce" aria-live="polite"></p>

	<section class="sn-verify-facts" data-role="facts" hidden></section>

	<?php // Panel 2. NOTE: the walk's class attribute is exactly "sn-verify-walk"
	// — the page test pins /<section class="sn-verify-walk"[^>]*hidden/, and
	// its `hidden` means "the docket has not filled this yet", which is NOT
	// the same state as "this panel is not the selected tab". Keeping the two
	// meanings on two different elements is why the panel wraps the section
	// rather than being it: the tab script owns the wrapper's visibility, the
	// verifier owns the section's. ?>
	<div class="sn-verify-panel" id="sn-panel-walk" role="tabpanel" aria-labelledby="sn-tab-walk" data-panel="walk" tabindex="0" hidden>
		<p class="sn-verify-sec-lede"><?php esc_html_e( 'The chain of custody, value by value: the hash this Note’s signature covers, the independent ledger’s leaf, and the Bitcoin transaction and block that seal it. Each is labeled with where it was read from, so the independence of the three witnesses is visible, not asserted.', 'signal-and-noise-tools' ); ?></p>
		<section class="sn-verify-walk" data-role="walk" hidden>
			<ol class="sn-verify-walk-steps" data-role="walk-steps"></ol>
		</section>
		<?php // Shown until a run fills the walk — a selected tab must never be an
		// unexplained blank panel. The tab script hides it once steps land. ?>
		<p class="sn-verify-empty" data-role="walk-empty"><?php esc_html_e( 'Verify a Note above, and the four values it rests on appear here.', 'signal-and-noise-tools' ); ?></p>
	</div>

	<div class="sn-verify-panel sn-verify-compare" id="sn-panel-compare" data-role="compare" role="tabpanel" aria-labelledby="sn-tab-compare" data-panel="compare" tabindex="0" hidden>
		<p class="sn-verify-sec-lede"><?php esc_html_e( 'Every signed version stays on the chain. Pick two version numbers to see, word by word, what changed between them. Each side is labeled by its own anchor state.', 'signal-and-noise-tools' ); ?></p>
		<?php // Its OWN form class: .sn-verify-form is a one-label/one-input/
		// one-button bar, and pushing three labeled fields through that flex
		// row is what made this block wrap into orphaned labels. ?>
		<form class="sn-verify-cmp-form" data-role="compare-form">
			<p class="sn-verify-cmp-field sn-verify-cmp-field--wide">
				<label for="sn-compare-uid"><?php esc_html_e( 'Note id', 'signal-and-noise-tools' ); ?></label>
				<input id="sn-compare-uid" name="compare_uid" type="text" autocomplete="off" spellcheck="false" value="<?php echo esc_attr( $uid ); ?>">
			</p>
			<p class="sn-verify-cmp-field">
				<label for="sn-compare-a"><?php esc_html_e( 'From version', 'signal-and-noise-tools' ); ?></label>
				<input id="sn-compare-a" name="compare_a" type="number" min="1" step="1" value="1">
			</p>
			<p class="sn-verify-cmp-field">
				<label for="sn-compare-b"><?php esc_html_e( 'To version', 'signal-and-noise-tools' ); ?></label>
				<input id="sn-compare-b" name="compare_b" type="number" min="1" step="1" value="2">
			</p>
			<button type="submit"><?php esc_html_e( 'Compare', 'signal-and-noise-tools' ); ?></button>
		</form>
		<div class="sn-verify-compare-out" data-role="compare-out" aria-live="polite"></div>
	</div>

	<?php // v11.6.0 (R5): the standalone path — "don't trust the site's own
	// button" made literal, which is the board row's whole sentence. WORDING
	// IS GATED BY §9.5 P-54: this section says what the verifier IS (code in
	// the public ledger repo, readable before you run it) and what trusting
	// it means (you trust the code you cloned, not this site) — it does NOT
	// claim the verifier carries a verification of its own; that claim waits
	// on the software-provenance row. (The page suite pins the banned claim
	// phrases over this whole file, comments included — keep them out.) ?>
	<section class="sn-verify-standalone" aria-labelledby="sn-verify-standalone-h">
		<h2 id="sn-verify-standalone-h"><?php esc_html_e( 'Don’t trust this page either', 'signal-and-noise-tools' ); ?></h2>
		<p><?php esc_html_e( 'Every check above was run by JavaScript this site served — so the page can vouch for the ledger, but not for itself. The same checks exist as a small standalone program inside the public ledger repository. It needs Node 22 and nothing else: no packages, no this-site, no trust in the page you are reading.', 'signal-and-noise-tools' ); ?></p>
		<pre class="sn-verify-standalone-cmd"><code>git clone https://github.com/<?php echo esc_html( $owner . '/' . $repo ); ?>.git
cd <?php echo esc_html( $repo ) . "\n"; // PHP drops the line break after a closing tag. ?>
node verify.mjs<?php echo '' !== $uid ? ' ' . esc_html( $uid ) : ' &lt;note_uid&gt;'; ?></code></pre>
		<p><?php
		/* translators: %s: a link to the file VERIFY.md. */
		printf( esc_html__( 'What you are trusting then: the code in your clone, which you can read first — it is a few small files — and one public block-explorer lookup for the Bitcoin header. %s in the repository walks through every check it runs and every byte it recomputes.', 'signal-and-noise-tools' ), '<a href="' . esc_url( 'https://github.com/' . $owner . '/' . $repo . '/blob/main/VERIFY.md' ) . '" rel="noopener">VERIFY.md</a>' );
		?></p>
		<?php // v11.6.1 (R5): the software-provenance half. Wording still
		// bound by the P-54 absence pins: states what the attestation proves
		// and names its anchor — never a claim-shaped phrase. ?>
		<p><?php esc_html_e( 'Releases of the verifier are built in the repository’s public CI and published with a build attestation, so a downloaded copy can prove which commit built it. The attestation’s anchor is the code host itself — reading the code in your clone remains the trust floor. VERIFY.md’s “Verify the verifier” section shows the check and states plainly what it does and does not prove.', 'signal-and-noise-tools' ); ?></p>
	</section>

	</main>
	<footer class="sn-verify-foot">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>">juanlentino.com</a>
		<span aria-hidden="true">&middot;</span>
		<a href="<?php echo esc_url( 'https://github.com/' . $owner . '/' . $repo ); ?>" rel="noopener"><?php esc_html_e( 'Git ledger', 'signal-and-noise-tools' ); ?></a>
		<?php
		$other = sn_prov_verify_language_link( $uid, $version, $kind );
		if ( $other ) {
			// The class of the site's EN | ES switch: sn_lang_links_in_spanish() leaves its address as it is.
			printf( '<span aria-hidden="true">&middot;</span><a class="sn-lang-switch__seg" href="%1$s" hreflang="%2$s" lang="%2$s">%3$s</a>', esc_url( $other[0] ), esc_attr( $other[1] ), esc_html( $other[2] ) );
		}
		?>
	</footer>

	<p class="sn-verify-noscript"><noscript><?php esc_html_e( 'Verification runs in JavaScript, in your own browser. Enable it to run the checks. Nothing is sent anywhere by doing so.', 'signal-and-noise-tools' ); ?></noscript></p>
</div>
<?php // The pure decision core is a hard dependency of the page script — it
// MUST load first. This standalone route never runs the wp_enqueue_scripts
// lifecycle (the page exits at template_redirect), so the dependency is
// expressed the way this shell already expresses assets: emitted in order,
// both `defer` (deferred scripts execute in document order per spec — the
// same load-order guarantee WP's dependency graph would provide), both
// cache-busted via sn_prov_verify_asset_url()'s ?ver=<file timestamp> param. ?>
<?php echo sn_prov_verify_words_tag(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON without a tag character. ?>
<script src="<?php echo esc_url( $core_url ); ?>" defer></script>
<script src="<?php echo esc_url( $js_url ); ?>" defer></script>
<script src="<?php echo esc_url( $diff_url ); ?>" defer></script>
<?php // The tab nav is deliberately LAST and depends on nothing: it only hides
// panels the shell shipped visible, so if it never loads the page falls back
// to the old all-at-once scroll instead of to three unreachable panels. ?>
<script src="<?php echo esc_url( $tabs_url ); ?>" defer></script>
</body>
</html>
	<?php
	$html = (string) ob_get_clean();
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the document above, escaped where it is written.
	echo sn_es_drawing() && function_exists( 'sn_lang_links_in_spanish' ) ? sn_lang_links_in_spanish( $html ) : $html;
}

/**
 * template_redirect handler (priority 0). WP::handle_404() runs before this, in
 * WP::main(); sn_prov_route_pre_handle_404() (inc/provenance-did.php) is what
 * keeps it from sending a 404 for this postless path. Disabled under the test constant so the standalone fixture
 * can call sn_prov_verify_send() directly without wiring the WP hook system.
 */
function sn_prov_verify_maybe_serve() {
	$req = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
	if ( sn_prov_verify_is_request( $req ) ) {
		sn_prov_verify_send();
		exit;
	}
}

if ( ! defined( 'SN_PROV_VERIFY_TEST' ) || ! SN_PROV_VERIFY_TEST ) {
	add_action( 'template_redirect', 'sn_prov_verify_maybe_serve', 0 );
}
