<?php
/**
 * Signal & Noise — the colophon shortcode ([sn_colophon]).
 *
 * Moves the colophon's content out of the theme template and into the CMS
 * (owner decision 2026-07-30): the page body carries [sn_colophon], the
 * theme stays frozen, and future edits are plugin releases or page edits.
 * Content mirrors the previously published colophon verbatim — including
 * the hosting and AI-assistance lines, which are ALREADY the owner's public
 * copy (they are deliberate here; the maturity-family leak contract does
 * not apply to the colophon's own published facts) — plus one new line
 * closing the loop to /maturity/ (resolved from the page per the
 * never-hardcode-paths rule).
 *
 * The version footer reads live values (wp_get_theme + SNT_VERSION), both
 * already public on the old colophon. Returns, never echoes; everything
 * escaped at build; no stylesheet — semantic markup inherits the theme's
 * typography exactly as the template-rendered version did.
 *
 * Since the Automattic dev-diary link (2026-08-15) this page is also an
 * arrival point for developers expecting the plugin, so the spec sheet now
 * resolves its own references: the Tooling bullet links the plugin repo, an
 * Interop bullet links OpenStation, and the version numbers link each
 * package's changelog (the GitHub releases pages are deliberately draft-only,
 * so the CHANGELOG blobs are the public record). External URLs route through
 * the `sn_colophon_urls` filter seam. A closing line linking /notes shipped
 * in 11.10.0 and was dropped in 11.10.1: /notes is the provenance research,
 * not build rationale — the maturity index (Trust bullet) already carries
 * the "why".
 *
 * 2026-10-06: rewritten for a reader who is not a developer. Ten rows in
 * three groups (Made with, On the page, Kept honest), each the fact plus one
 * clause on what it means; H2 group headings under the page's H1; labels
 * end in a colon. The rows are also the single source for the theme's
 * humans.txt (sn_colophon_plain_facts()). The header line links the theme's
 * and the plugin's changelog, each by name.
 *
 * @package SignalNoiseTools @since 10.13.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/spanish-text.php'; // sn_lang_in_english().

/**
 * The colophon rows: slug => [label, plain text]. One source for every place
 * that states these facts: the page renders them with links on the phrases
 * in sn_colophon_links(), and humans.txt (theme) reads them as plain text
 * through sn_colophon_plain_facts(). Filterable (`sn_colophon_items`).
 *
 * 2026-10-06 rewrite for a reader who is not a developer: every row is the
 * fact, then one clause on what it means. Records states only what the
 * provenance code does (inc/provenance-core.php: SHA-256 over the normalized
 * text, a new version with its parent on each edit; inc/provenance-webhook.php:
 * the Worker signs with the site's Ed25519 key and anchors in Bitcoin through
 * OpenTimestamps; inc/provenance-verify.php: the /verify route).
 *
 * The slugs `build`, `tooling` and `trust` are the pre-rewrite keys, kept so
 * existing `sn_colophon_items` callbacks still reach their rows; only the
 * labels changed (Code, Companion plugin, Systems). Codex on #1932.
 *
 * @return array<string,array{0:string,1:string}>
 */
function sn_colophon_items() {
	$items = array(
		'platform'   => array( __( 'Platform', 'signal-and-noise-tools' ), __( 'WordPress with Full Site Editing, so the theme\'s templates, headers and footers are assembled from WordPress\'s own blocks, with no page builder on top.', 'signal-and-noise-tools' ) ),
		'build'      => array( __( 'Code', 'signal-and-noise-tools' ), __( 'hand-written PHP for the server, plain JavaScript for the browser, and a theme.json file of design settings, with no build step.', 'signal-and-noise-tools' ) ),
		'hosting'    => array( __( 'Hosting', 'signal-and-noise-tools' ), __( 'a managed server behind Cloudflare, which keeps copies of each page in data centers around the world, so a page can be served from a copy near you.', 'signal-and-noise-tools' ) ),
		'tooling'    => array( __( 'Companion plugin', 'signal-and-noise-tools' ), __( 'Signal & Noise Tools adds what the theme leaves out, such as search and social previews, cookie-free visitor counts, the signed records described below, and checks for broken links and missing image descriptions.', 'signal-and-noise-tools' ) ),
		'type'       => array( __( 'Type', 'signal-and-noise-tools' ), sn_colophon_type_text() ),
		'appearance' => array( __( 'Appearance', 'signal-and-noise-tools' ), __( 'light by default, with a dark version that follows your device\'s setting; the toggle overrides that and remembers your choice on this device.', 'signal-and-noise-tools' ) ),
		'records'    => array( __( 'Records', 'signal-and-noise-tools' ), __( 'each note I publish gets a fingerprint (SHA-256) of a record holding its text, title, date and version, a digital signature from the site\'s key (Ed25519) and a timestamp written into Bitcoin (OpenTimestamps); when the text changes after a version is signed, a new signed version is added and the earlier ones are kept, so anyone can check that a note is unchanged and when it was published at Verify a Note.', 'signal-and-noise-tools' ) ),
		'trust'      => array( __( 'Systems', 'signal-and-noise-tools' ), __( 'every system documented at the maturity index, where each system has a page explaining what it does.', 'signal-and-noise-tools' ) ),
		'ai'         => array( __( 'AI', 'signal-and-noise-tools' ), __( 'engineered with Claude (Anthropic) as a pair programmer, meaning an AI that helps write the site\'s code.', 'signal-and-noise-tools' ) ),
		'interop'    => array( __( 'Interop', 'signal-and-noise-tools' ), __( 'the site\'s admin runs inside OpenStation, a WordPress plugin that turns it into a desktop; Daniel López Sánchez, one of its maintainers, contributed to the integration.', 'signal-and-noise-tools' ) ),
	);
	return apply_filters( 'sn_colophon_items', $items );
}

/**
 * The Type row: the names of the theme's heading and body fonts, as the
 * theme resolves them (sn_theme_served_fonts(): theme.json and the look in
 * use). Without them, the two names of the site today.
 * A font with no file of its own comes from the reader's computer, so the
 * sentence then ends before the part on where the files are served from.
 *
 * @return string
 */
function sn_colophon_type_text() {
	$fonts = function_exists( 'sn_theme_served_fonts' ) ? sn_theme_served_fonts() : array();
	$names = array( $fonts['heading']['name'] ?? 'Bebas Neue', $fonts['body']['name'] ?? 'DM Mono' );
	if ( isset( $fonts['heading'], $fonts['body'] ) && ( empty( $fonts['heading']['fontFace'] ) || empty( $fonts['body']['fontFace'] ) ) ) {
		/* translators: 1: name of the heading font, 2: name of the body font. */
		return vsprintf( __( '%1$s for headings, buttons and navigation, and %2$s for body text and captions.', 'signal-and-noise-tools' ), $names );
	}
	/* translators: 1: name of the heading font, 2: name of the body font. */
	return vsprintf( __( '%1$s for headings, buttons and navigation, and %2$s for body text and captions, both served from this site rather than a font service, so the fonts load from no one else\'s servers.', 'signal-and-noise-tools' ), $names );
}

/**
 * The three groups, in order: slug => [heading, row slugs]. A row in no
 * group (added through the items seam) renders after the last group.
 *
 * @return array<string,array{0:string,1:string[]}>
 */
function sn_colophon_groups() {
	return array(
		'made'   => array( __( 'Made with', 'signal-and-noise-tools' ), array( 'platform', 'build', 'hosting', 'tooling' ) ),
		'page'   => array( __( 'On the page', 'signal-and-noise-tools' ), array( 'type', 'appearance' ) ),
		'honest' => array( __( 'Kept honest', 'signal-and-noise-tools' ), array( 'records', 'trust', 'ai', 'interop' ) ),
	);
}

/**
 * The colophon's facts as plain text, label => text, for text/plain readers
 * (the theme's humans.txt). Same words as the page, no markup.
 *
 * @return array<string,string>
 */
function sn_colophon_plain_facts() {
	$out = array();
	foreach ( sn_lang_in_english( 'sn_colophon_items' ) as $slug => $item ) { // one file for the site, in English.
		$out[ (string) ( $item[0] ?? $slug ) ] = sn_colophon_strip( (string) ( $item[1] ?? '' ) );
	}
	return $out;
}

/**
 * strip_tags, through WordPress's own when it is loaded.
 *
 * @param string $s Text.
 * @return string
 */
function sn_colophon_strip( $s ) {
	return function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $s ) : strip_tags( $s );
}

/**
 * The colophon's external URLs: slug → URL. Filterable (`sn_colophon_urls`),
 * mirroring the items seam, so no destination is inlined at the point of
 * render and any of them can be retargeted without a code edit. A URL
 * filtered to '' degrades that reference to plain text, never a dead link.
 *
 * @return array<string,string>
 */
function sn_colophon_urls() {
	$urls = array(
		'plugin_repo'      => 'https://github.com/juanlentino/signal-and-noise-tools',
		'plugin_changelog' => 'https://github.com/juanlentino/signal-and-noise-tools/blob/main/CHANGELOG.md',
		'theme_changelog'  => 'https://github.com/juanlentino/signal-and-noise/blob/main/CHANGELOG.md',
		'openstation'      => 'https://openstation.me/',
		'credit_daniel'  => 'https://github.com/AllTerrainDeveloper',
		'theme_repo'       => 'https://github.com/juanlentino/signal-and-noise',
	);
	// A callback returning the pre-rewrite map (no theme_repo, no credit link)
	// must not raise a notice or emit href="": absent keys read as '' and
	// degrade to plain text (Codex on #1932).
	return array_merge( array_fill_keys( array_keys( $urls ), '' ), (array) apply_filters( 'sn_colophon_urls', $urls ) );
}

/**
 * A version number as an external changelog link — or plain text when the
 * URL has been filtered away, keeping the stamp's output identical minus
 * the anchor.
 *
 * @param string $text Escapable label, e.g. 'v11.9.0'.
 * @param string $url  Changelog URL ('' → unlinked text).
 * @return string
 */
function sn_colophon_version_link( $text, $url ) {
	if ( '' === $url ) {
		return esc_html( $text );
	}
	return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
}

/**
 * Resolve the maturity index URL from the page itself ('' when absent).
 *
 * @return string
 */
function sn_colophon_maturity_url() {
	return sn_maturity_index_resolve_url( 'maturity' );
}

/**
 * Which phrases in each row are links: slug => list of [phrase, url,
 * external, hidden suffix]. A link whose url is '' renders as plain text,
 * never a dead link. A phrase is translated like its row, which must hold it
 * word for word; a name is itself in both.
 *
 * @return array<string,array<int,array{0:string,1:string,2:bool,3:string}>>
 */
function sn_colophon_links() {
	$urls = sn_colophon_urls();
	// /workflow is how the AI credit works in practice; linked only while it is
	// published (the module withdraws it to draft when nothing public is left).
	// By full path: a child page elsewhere with the same slug is not /workflow.
	$wf_page      = get_page_by_path( 'workflow' );
	$workflow_url = $wf_page && 'publish' === ( $wf_page->post_status ?? '' ) ? (string) get_permalink( $wf_page ) : '';
	return array(
		'tooling' => array( array( 'Signal & Noise Tools', $urls['plugin_repo'], true, '' ) ),
		'records' => array( array( __( 'Verify a Note', 'signal-and-noise-tools' ), home_url( '/verify' ), false, '' ) ),
		'trust'   => array( array( __( 'maturity index', 'signal-and-noise-tools' ), sn_colophon_maturity_url(), false, '' ) ),
		// Screen-reader-only context for link lists. A suffix, never an aria-label:
		// the accessible name must start with the visible words (WCAG 2.5.3).
		'ai'      => array( array( __( 'pair programmer', 'signal-and-noise-tools' ), $workflow_url, false, __( ': how I work with AI', 'signal-and-noise-tools' ) ) ),
		// Owner 2026-10-06: credit the OpenStation maintainer who contributed
		// to the plugin's OpenStation integration (#751; the folder it built was
		// retired by OpenStation 1.1.6, so the credit names the integration, not
		// the folder). One of several maintainers.
		'interop' => array( array( 'OpenStation', $urls['openstation'], true, '' ), array( 'Daniel López Sánchez', $urls['credit_daniel'], true, '' ) ),
	);
}

/**
 * Said to a screen reader, not shown: a link that opens a new tab says so.
 * Hidden text after the visible words, never an aria-label (WCAG 2.5.3).
 *
 * @return string
 */
function sn_colophon_new_tab_note() {
	return '<span class="screen-reader-text">' . esc_html__( ' (opens in a new tab)', 'signal-and-noise-tools' ) . '</span>';
}

/**
 * One row's text, escaped, with each of its phrases linked when it has a URL.
 *
 * @param string $text  Plain text.
 * @param array  $links List of [phrase, url, external, hidden suffix].
 * @return string
 */
function sn_colophon_row_html( $text, $links ) {
	$safe = esc_html( $text );
	foreach ( (array) $links as $link ) {
		$safe = sn_colophon_link_phrase( $safe, (array) $link );
	}
	return $safe;
}

/**
 * Link the first plain-text occurrence of one phrase in escaped row HTML.
 *
 * @param string $safe Escaped row HTML.
 * @param array  $link [phrase, url, external, hidden suffix].
 * @return string
 */
function sn_colophon_link_phrase( $safe, $link ) {
	if ( '' === (string) ( $link[1] ?? '' ) ) {
		return $safe;
	}
	$phrase = esc_html( (string) $link[0] );
	$at     = strpos( $safe, $phrase );
	if ( false === $at ) {
		return $safe; // A filtered row without the phrase stays plain text.
	}
	$a = '<a href="' . esc_url( (string) $link[1] ) . '"' . ( ! empty( $link[2] ) ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>'
		. $phrase . ( '' !== (string) $link[3] ? '<span class="screen-reader-text">' . esc_html( (string) $link[3] ) . '</span>' : '' )
		. ( ! empty( $link[2] ) ? sn_colophon_new_tab_note() : '' ) . '</a>';
	return substr( $safe, 0, $at ) . $a . substr( $safe, $at + strlen( $phrase ) );
}

/**
 * [sn_colophon], the how-this-is-built page body. Returns, never echoes.
 *
 * @param array|string $atts Unused; present for the shortcode signature.
 * @return string
 */
function sn_colophon_shortcode( $atts = array() ) {
	$urls  = sn_colophon_urls();
	$items = sn_colophon_items();
	$links = sn_colophon_links();
	$repo  = '' !== $urls['theme_repo']
		? '<a href="' . esc_url( $urls['theme_repo'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'public on GitHub', 'signal-and-noise-tools' ) . sn_colophon_new_tab_note() . '</a>'
		: esc_html__( 'public on GitHub', 'signal-and-noise-tools' );
	if ( function_exists( 'sn_colophon_enqueue' ) ) {
		sn_colophon_enqueue(); // Already in the head when the page carries the shortcode; a no-op then.
	}
	$out = '<div class="sn-colophon"><div class="sn-colophon-head">'
		// One translatable sentence; the link is a placeholder so a translator
		// can move it (Codex on #1932).
		. '<p>' . sprintf(
			/* translators: %s: the words "public on GitHub", linked to the source. */
			esc_html__( 'I designed and built this site, and I maintain it. The theme and the plugin that run it are %s, so anyone can read how a page here is made.', 'signal-and-noise-tools' ),
			$repo
		) . '</p>' . sn_colophon_versions_html( $urls ) . '</div>';

	$row = static function ( $slug ) use ( $items, $links ) {
		$item = $items[ $slug ];
		return '<li class="sn-colophon-item--' . esc_attr( $slug ) . '"><strong>' . esc_html( (string) ( $item[0] ?? $slug ) ) . ':</strong> '
			. sn_colophon_row_html( (string) ( $item[1] ?? '' ), $links[ $slug ] ?? array() )
			. ( 'records' === $slug && function_exists( 'sn_colophon_record_html' ) ? sn_colophon_record_html() : '' ) . '</li>';
	};
	$placed = array();
	foreach ( sn_colophon_groups() as $gslug => $group ) {
		$rows = '';
		foreach ( $group[1] as $slug ) {
			if ( isset( $items[ $slug ] ) ) {
				$rows    .= $row( $slug );
				$placed[] = $slug;
			}
		}
		if ( '' === $rows ) {
			continue;
		}
		// A band per group (assets/colophon-front.css): heading left, rows in a
		// grid right. The theme's H2 is 6rem; the stylesheet sets the
		// section-heading scale (as on /resume).
		$out .= '<section class="sn-colophon-group sn-colophon-group--' . esc_attr( $gslug ) . '">'
			. '<h2 id="sn-colophon-' . esc_attr( $gslug ) . '">' . esc_html( $group[0] ) . '</h2>'
			. '<ul class="sn-colophon-items">' . $rows . '</ul></section>';
	}
	// A row added through the items seam that no group names: after the last group.
	$extra = '';
	foreach ( array_keys( $items ) as $slug ) {
		if ( ! in_array( $slug, $placed, true ) ) {
			$extra .= $row( $slug );
		}
	}
	if ( '' !== $extra ) {
		$out .= '<ul class="sn-colophon-items">' . $extra . '</ul>';
	}

	return $out . '</div>';
}
add_shortcode( 'sn_colophon', 'sn_colophon_shortcode' );

/**
 * The theme's and the plugin's changelog, each a link named for its package.
 * Shown in the colophon's header (2026-10-06), so it is seen without
 * scrolling. A changelog whose URL is filtered away leaves the line.
 *
 * @param array $urls sn_colophon_urls().
 * @return string '' when neither URL is set.
 */
function sn_colophon_versions_html( $urls ) {
	$stamp = array();
	if ( '' !== (string) ( $urls['theme_changelog'] ?? '' ) ) {
		$stamp[] = sn_colophon_version_link( __( 'Theme changelog', 'signal-and-noise-tools' ), $urls['theme_changelog'] );
	}
	if ( '' !== (string) ( $urls['plugin_changelog'] ?? '' ) ) {
		$stamp[] = sn_colophon_version_link( __( 'plugin changelog', 'signal-and-noise-tools' ), $urls['plugin_changelog'] );
	}
	return array() !== $stamp ? '<p class="sn-colophon-versions">' . implode( ' · ', $stamp ) . '</p>' : '';
}

