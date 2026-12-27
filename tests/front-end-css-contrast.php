<?php
/**
 * Tests: front-end text clears AA on the surface it actually sits on, in EVERY
 * palette the theme serves.
 *
 * WHY THIS EXISTS. tests/front-end-css-inverts.php closes the LITERAL class —
 * a hardcoded colour cannot invert, by construction. It says so itself that it
 * cannot see the next class up: a token used in the wrong ROLE. The theme's
 * "ink as chrome" bug is the canonical case — an INK token used to mean "a
 * surface that contrasts with the page", which then inverts twice and vanishes.
 * That passes a literal sweep cleanly, because every value involved is a token.
 *
 * The theme caught its instance (the command palette, v12.0.3) with a
 * SCREENSHOT, not a test. This ports the fix it then wrote: resolve each token
 * per scheme and compute the REAL contrast of ink against its surface, so the
 * finding is mechanical instead of dependent on someone looking at that screen
 * in that mode.
 *
 * WHAT THIS CANNOT SEE, stated plainly:
 *   - Non-text contrast is covered ONLY where the colour comes from a
 *     plugin-owned `--sn-*` token. Those tokens exist because the value
 *     carries meaning, so a border drawn from one is informational by
 *     construction. A border drawn from the theme's neutral palette
 *     (`concrete` hairlines, `rust` rules) is chrome and is NOT checked —
 *     WCAG 1.4.11 exempts decoration, and blanket-enforcing 3:1 on every
 *     hairline would assert a standard that does not apply to it.
 *     THE GAP THAT LEAVES: a border that uses a PALETTE token to carry
 *     meaning is informational and invisible to this. Icons are not checked
 *     at all.
 *   - Surfaces declared in a DIFFERENT rule from the ink. A selector cannot
 *     tell you what it is sitting on, so anything not declaring its own
 *     background is assumed to sit on the page ground (`void`) unless it is
 *     named in $on_surface below. A wrong entry there is a wrong answer here.
 *   - Opacity, blend modes, gradients, images behind text.
 *   - Whether the rule is reachable at all. Dead CSS is checked and passes.
 *
 * @since 12.3.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
echo "front-end text clears AA on its real surface, in every served palette\n\n";

/**
 * The theme's palettes, PINNED. Three of them, keyed by palette IDENTITY the
 * way sn_health_theme_palettes() keys them: `root` and `high-contrast` are
 * light-scheme VARIATIONS, `dark` is a scheme that overrides whichever
 * variation is active. They are orthogonal axes, so all three must clear.
 *
 * This is a cross-repo copy and therefore skew debt. sn_fecc_drift_check()
 * below reconciles it against a sibling theme checkout when one exists, and
 * says out loud when it could not.
 */
$palettes = array(
	'root'          => array( 'void' => '#ffffff', 'asphalt' => '#f5f5f5', 'concrete' => '#d9d9d9', 'rust' => '#666666', 'bone' => '#000000', 'blood' => '#e00404', 'signal' => '#ff4c47' ),
	'high-contrast' => array( 'void' => '#ffffff', 'asphalt' => '#e0e0e0', 'concrete' => '#9e9e9e', 'rust' => '#333333', 'bone' => '#000000', 'blood' => '#e00404', 'signal' => '#ff4c47' ),
	'dark'          => array( 'void' => '#0a0a0a', 'asphalt' => '#171717', 'concrete' => '#383838', 'rust' => '#9e9e9e', 'bone' => '#ffffff', 'blood' => '#ff4c47', 'signal' => '#ff6b66' ),
);

/**
 * Selectors whose ink does NOT sit on the page ground, and every ground it can
 * sit on. Checked against ALL of them: an element that appears on two surfaces
 * must clear AA on both.
 *
 * THIS IS A LIST, AND A LIST IS THE FAILURE MODE — everything unlisted goes
 * silently unchecked. It is unavoidable here: whether one element sits inside
 * another is a fact about the HTML, and a stylesheet cannot answer it. What IS
 * mechanical is COVERAGE, asserted below: every non-`void` background declared
 * in a front-end stylesheet must be named in $tinted_surfaces with a note about
 * what draws on it. A new tinted surface fails the suite until someone says.
 */
$on_surface = array(
	// Both of these draw --sn-signal-ink INSIDE a board row, so they sit on the
	// page ground normally and on the row-hover tint while hovered. Listed with
	// BOTH grounds: an element that appears on two surfaces must clear AA on
	// each, not on whichever was thought of first.
	// The second ground is named by the SELECTOR THAT PAINTS IT, not by a colour.
	// A hardcoded colour here is a second copy of a fact the stylesheet already
	// states, and copies drift: the first version of this map said `asphalt`,
	// and reverting the CSS to `concrete` left the map still claiming asphalt,
	// so the suite reported green through the exact defect it was written for.
	// Resolved from the rule at run time, a CSS change moves the measurement.
	'.sn-maturity-roadmap-badge__n'           => array( 'var(--wp--preset--color--void)', array( 'from' => '.sn-maturity-roadmap-board tbody tr:hover' ) ),
	'.sn-maturity-roadmap-fold summary:hover' => array( 'var(--wp--preset--color--void)', array( 'from' => '.sn-maturity-roadmap-board tbody tr:hover' ) ),
);

/**
 * Every non-`void` background a front-end stylesheet paints, and what sits on
 * it. The suite fails if a stylesheet declares one that is not named here.
 */
$tinted_surfaces = array(
	// The row-hover tint. Its ink is mapped in $on_surface above.
	'assets/maturity-roadmap-front.css :: .sn-maturity-roadmap-board tbody tr:hover'
		=> 'row hover; the badge number and fold summary draw on it — both mapped in $on_surface',
	// A 0-height bar that grows on hover/focus. Decorative, and NOTHING draws
	// text on it: it has no children.
	'assets/maturity-roadmap-front.css :: .sn-maturity-roadmap-legend__cell::after'
		=> 'decorative signal bar, height 0 until hover; a pseudo-element with no text on it',
	// The filled glyph. It declares its own background AND its own ink
	// (--sn-signal-ink-on), so the ink pass already measures the real pair.
	'assets/maturity-roadmap-front.css :: .sn-maturity-roadmap-fold summary:hover .sn-maturity-roadmap-fold__glyph'
		=> 'declares its own background and its own ink; measured directly by the ink pass',
	// The colophon's Kept honest band, inverted in every palette: it declares
	// its own background (bone) AND its own ink (void), so the ink pass measures
	// the text pair (mutation-checked 2026-10-06: a rust ink on the band goes
	// red). Also on it, NOT measured here (the stylesheet names them through
	// its own custom properties): concrete captions and tile labels, 14.6:1
	// light and 11.6:1 dark by hand, rust row rules (non-text), the Verify chip painted void with
	// bone ink (the page pair, inverted).
	'assets/colophon-front.css :: .sn-colophon-group--honest'
		=> 'declares its own background and its own ink; captions in concrete, rules in rust, the chip the page pair inverted',
);

// ── colour maths (WCAG 2.x relative luminance) ─────────────────────────────
function sn_fecc_rgb( $v ) {
	$v = trim( strtolower( $v ) );
	if ( preg_match( '/^#([0-9a-f]{3})$/', $v, $m ) ) {
		$v = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
	}
	if ( preg_match( '/^#([0-9a-f]{6})$/', $v, $m ) ) {
		return array( hexdec( substr( $m[1], 0, 2 ) ), hexdec( substr( $m[1], 2, 2 ) ), hexdec( substr( $m[1], 4, 2 ) ) );
	}
	if ( preg_match( '/^rgba?\(\s*([0-9]+)[,\s]+([0-9]+)[,\s]+([0-9]+)/', $v, $m ) ) {
		return array( (int) $m[1], (int) $m[2], (int) $m[3] );
	}
	return null;
}
function sn_fecc_lum( $rgb ) {
	$c = array();
	foreach ( $rgb as $ch ) {
		$s   = $ch / 255;
		$c[] = ( $s <= 0.03928 ) ? $s / 12.92 : pow( ( $s + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function sn_fecc_ratio( $a, $b ) {
	$ra = sn_fecc_rgb( $a ); $rb = sn_fecc_rgb( $b );
	if ( null === $ra || null === $rb ) { return null; }
	$l1 = sn_fecc_lum( $ra ); $l2 = sn_fecc_lum( $rb );
	if ( $l1 < $l2 ) { $t = $l1; $l1 = $l2; $l2 = $t; }
	return ( $l1 + 0.05 ) / ( $l2 + 0.05 );
}

/**
 * Resolve a CSS value to a literal for one token map.
 *
 * A var() reference resolves to the token's value when the map defines it and
 * to the FALLBACK when it does not — which is exactly what a browser does, and
 * is why the fallback is not dead code on a site running an older theme.
 */
function sn_fecc_resolve( $value, $tokens, $depth = 0 ) {
	$value = trim( $value );
	if ( $depth > 6 ) { return null; }
	if ( preg_match( '/^var\(\s*(--[a-zA-Z0-9-]+)\s*(?:,\s*(.*))?\)$/s', $value, $m ) ) {
		$name = $m[1];
		$slug = preg_replace( '/^--wp--preset--color--/', '', $name );
		if ( isset( $tokens[ $slug ] ) ) { return sn_fecc_resolve( $tokens[ $slug ], $tokens, $depth + 1 ); }
		if ( isset( $tokens[ $name ] ) ) { return sn_fecc_resolve( $tokens[ $name ], $tokens, $depth + 1 ); }
		return isset( $m[2] ) && '' !== trim( $m[2] ) ? sn_fecc_resolve( $m[2], $tokens, $depth + 1 ) : null;
	}
	return sn_fecc_rgb( $value ) ? $value : null;
}

/** Flatten a stylesheet to [ selector, body ] pairs, descending into at-rules. */
function sn_fecc_rules( $css ) {
	$css   = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
	$out   = array();
	$n     = strlen( $css );
	$i     = 0;
	$start = 0;
	while ( $i < $n ) {
		if ( '{' === $css[ $i ] ) {
			$sel   = trim( substr( $css, $start, $i - $start ) );
			$depth = 0;
			for ( $j = $i; $j < $n; $j++ ) {
				if ( '{' === $css[ $j ] ) { ++$depth; }
				if ( '}' === $css[ $j ] ) { --$depth; if ( 0 === $depth ) { break; } }
			}
			$body = substr( $css, $i + 1, $j - $i - 1 );
			if ( '' !== $sel && '@' === $sel[0] ) {
				// An at-rule wraps rules; recurse so @media is not a blind spot.
				// The CONDITION is carried onto each inner selector: dropping it
				// makes a `prefers-color-scheme: dark` block indistinguishable
				// from a light one, which is how this file first mis-read its
				// own fixture.
				foreach ( sn_fecc_rules( $body ) as $inner ) {
					$out[] = array( $sel . ' ' . $inner[0], $inner[1] );
				}
			} else {
				$out[] = array( $sel, $body );
			}
			$i     = $j + 1;
			$start = $i;
			continue;
		}
		++$i;
	}
	return $out;
}

/** slug => value for one declaration body. */
function sn_fecc_decls( $body ) {
	$out = array();
	foreach ( explode( ';', (string) $body ) as $d ) {
		$at = strpos( $d, ':' );
		if ( false === $at ) { continue; }
		$prop = trim( substr( $d, 0, $at ) );
		// A var() value contains its own colons only inside parens; property
		// names never do, so the FIRST colon is always the separator.
		$out[ strtolower( $prop ) ] = trim( substr( $d, $at + 1 ) );
	}
	return $out;
}


/**
 * The alpha channel of a colour value; 1.0 when it has none.
 *
 * The ink pass ignores alpha, which is honest for it — text here is opaque.
 * A BORDER is where alpha actually lives in this codebase, and ignoring it
 * there would score `rgba(18,112,58,.45)` as if it were the solid colour:
 * 6.17:1 instead of the 2.05:1 a reader meets. That is not a rounding error,
 * it is the difference between passing and failing.
 */
function sn_fecc_alpha( $value ) {
	if ( preg_match( '/^rgba\(\s*[0-9]+[,\s]+[0-9]+[,\s]+[0-9]+[,\s\/]+([0-9.]+)\s*\)$/i', trim( (string) $value ), $m ) ) {
		return (float) $m[1];
	}
	return 1.0;
}

/**
 * Composite a possibly-translucent colour over a solid ground.
 *
 * Simple source-over: c = a*fg + (1-a)*bg. That is what the browser paints
 * when the ground is opaque, which it is here — every surface resolves to a
 * palette literal.
 *
 * @return string|null An `rgb(r, g, b)` literal, or null if either side is unreadable.
 */
function sn_fecc_over( $value, $surface ) {
	$fg = sn_fecc_rgb( $value );
	$bg = sn_fecc_rgb( $surface );
	if ( null === $fg || null === $bg ) {
		return null;
	}
	$a   = sn_fecc_alpha( $value );
	$out = array();
	foreach ( array( 0, 1, 2 ) as $i ) {
		$out[] = (int) round( $a * $fg[ $i ] + ( 1 - $a ) * $bg[ $i ] );
	}
	return 'rgb(' . implode( ', ', $out ) . ')';
}

/**
 * The background a named selector paints, read from the stylesheet itself.
 *
 * This is what makes an $on_surface entry a REFERENCE rather than a copy. The
 * entry names the rule that paints the ground; the value comes from that rule.
 * Change the CSS and the measurement moves with it.
 */
function sn_fecc_bg_of_selector( array $rules, $selector ) {
	foreach ( $rules as $rule ) {
		if ( trim( $rule[0] ) !== $selector ) { continue; }
		$d  = sn_fecc_decls( $rule[1] );
		$bg = $d['background-color'] ?? ( $d['background'] ?? '' );
		if ( '' !== $bg ) { return $bg; }
	}
	return null;
}

/**
 * What surface does this rule's content sit on?
 *
 * ONE implementation, used by both passes. Two copies of this rule drifting
 * apart is the failure this whole file exists to catch, so it does not get two.
 */
function sn_fecc_surface_of( array $decls, $sel, array $on_surface ) {
	$surface = $decls['background-color'] ?? ( $decls['background'] ?? '' );
	if ( '' !== $surface && ( false !== strpos( $surface, 'var(' ) || null !== sn_fecc_rgb( $surface ) ) ) {
		return $surface;
	}
	// May be an ARRAY: an element that appears on more than one ground must
	// clear AA on every one of them, not on whichever was thought of first.
	// Nothing usable declared here: it sits on whatever its ancestor painted.
	// The page ground is `void` unless the selector is named otherwise.
	return $on_surface[ $sel ] ?? 'var(--wp--preset--color--void)';
}

/**
 * Informational borders below the 3:1 non-text minimum, per palette.
 *
 * SCOPE IS DERIVED, NOT LISTED. A border is checked when its colour resolves
 * through a plugin-owned `--sn-*` token, because those tokens exist to carry
 * meaning — the tier edges ARE the tier's shape. A border drawn from the
 * theme's neutral palette is chrome and is skipped; WCAG 1.4.11 exempts
 * decoration, and a blanket rule would red every hairline in the codebase
 * against a standard that does not apply to it.
 *
 * A LIST would have been the easy version and the wrong one: everything
 * unlisted goes silently unchecked, and the next informational border added
 * would not be caught. A rule about WHERE THE COLOUR COMES FROM catches it.
 */
function sn_fecc_audit_nontext( $file, $palettes, $on_surface, $allow ) {
	$root  = dirname( __DIR__ ) . '/';
	$css   = (string) file_get_contents( $file );
	$rules = sn_fecc_rules( $css );
	$rel   = ( 0 === strpos( $file, $root ) ) ? substr( $file, strlen( $root ) ) : $file;
	$bad   = array();
	$local = sn_fecc_local_tokens( $rules );

	$props = array( 'border-color', 'outline-color', 'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color' );
	$skip  = array( 'currentcolor', 'inherit', 'transparent', 'unset', 'initial', 'revert', 'none' );

	foreach ( $rules as $rule ) {
		list( $sel, $body ) = $rule;
		if ( false !== strpos( $sel, ':root' ) ) { continue; }
		$decls = sn_fecc_decls( $body );

		// A BORDER IS PAINTED OVER THE ELEMENT'S OWN BACKGROUND. `background-clip`
		// defaults to `border-box`, so the element's fill extends UNDER the
		// border; a translucent edge composites over that fill, not over the
		// page. Same surface rule as the ink pass, therefore — and it is the
		// same helper, so the two cannot drift.
		//
		// v12.5.0 shipped the opposite rule (always the page ground) and got
		// the right numbers by luck: `.sn-prov-chip` pins its own background to
		// `void`, which IS the page ground, so the two models coincided.
		// Confirmed in a live DOM read on 2026-08-20 (`fillEqualsPage: true`).
		// Put a chip on any other surface and the old rule measured a backdrop
		// the border is not drawn on. tests/fixtures/fecc-probe.css carries the
		// case that tells the two models apart.
		$surface = sn_fecc_surface_of( $decls, $sel, $on_surface );

		foreach ( $props as $prop ) {
			$edge = $decls[ $prop ] ?? '';
			if ( '' === $edge || in_array( strtolower( $edge ), $skip, true ) ) { continue; }
			// Only plugin-owned tokens are informational by construction.
			if ( false === strpos( $edge, 'var(--sn-' ) ) { continue; }

			foreach ( $palettes as $id => $tokens ) {
				$scheme = ( 'dark' === $id ) ? 'dark' : 'light';
				$map    = array_merge( $tokens, $local['light'], 'dark' === $scheme ? $local['dark'] : array() );
				$a      = sn_fecc_resolve( $edge, $map );
				$b      = sn_fecc_resolve( $surface, $map );
				if ( null === $a || null === $b ) { continue; }
				// AN EDGE THE SAME COLOUR AS ITS OWN FILL IS NOT A BOUNDARY.
				// It is fill: there is no visible edge to contrast with
				// anything, and it self-compares at exactly 1.00:1 forever.
				// The roadmap glyph does this deliberately (background and
				// border-color both --sn-signal-ink) to draw a solid chip.
				// Derived from the values, not a named exemption — a list
				// would silently cover the next one too.
				if ( strtolower( trim( $a ) ) === strtolower( trim( $b ) ) ) { continue; }

				// Composite FIRST. A translucent edge scored opaque reports a
				// ratio no reader will ever meet.
				$over = sn_fecc_over( $a, $b );
				$r    = ( null === $over ) ? null : sn_fecc_ratio( $over, $b );
				if ( null === $r || $r >= 3.0 ) { continue; }
				$key = $rel . ' :: ' . $sel . ' :: ' . $prop;
				if ( isset( $allow[ $key ] ) ) { continue; }
				$bad[] = sprintf( '%s [%s] %s over %s = %.2f:1 (non-text needs 3.0)', $key, $id, $a, $b, $r );
			}
		}
	}
	return $bad;
}

/** Tokens a stylesheet declares itself, per scheme. */
function sn_fecc_local_tokens( array $rules ) {
	$local = array( 'light' => array(), 'dark' => array() );
	foreach ( $rules as $rule ) {
		list( $sel, $body ) = $rule;
		$is_dark = ( false !== strpos( $sel, 'data-theme="dark"' ) ) || ( false !== strpos( $sel, 'prefers-color-scheme' ) );
		if ( false === strpos( $sel, ':root' ) && ! $is_dark ) { continue; }
		foreach ( sn_fecc_decls( $body ) as $prop => $val ) {
			if ( 0 === strpos( $prop, '--' ) ) {
				$local[ $is_dark ? 'dark' : 'light' ][ $prop ] = $val;
			}
		}
	}
	return $local;
}

// ── the pin must not drift from the theme it copies ────────────────────────
// A cross-repo copy that nobody reconciles is how a guard starts measuring a
// palette the site stopped serving. When a sibling theme checkout is present
// this compares against the real source; when it is not, it SAYS SO rather
// than passing quietly, because an unchecked pin and a correct pin look
// identical from inside this file.
echo "Group: the pinned palettes match the theme\n";
$theme_root = dirname( dirname( __DIR__ ) ) . '/signal-and-noise';
$checked    = 0;
if ( is_dir( $theme_root ) ) {
	foreach ( array( 'root' => '/theme.json', 'high-contrast' => '/styles/high-contrast.json' ) as $id => $rel ) {
		$json = json_decode( (string) @file_get_contents( $theme_root . $rel ), true );
		$live = array();
		foreach ( (array) ( $json['settings']['color']['palette'] ?? array() ) as $entry ) {
			$live[ (string) ( $entry['slug'] ?? '' ) ] = strtolower( (string) ( $entry['color'] ?? '' ) );
		}
		if ( $live ) {
			++$checked;
			ok( $live === $palettes[ $id ], "pinned `$id` palette matches $rel" );
		}
	}
	// The dark colors stand in theme.json, or in critical.css when theme.json has none.
	$json = json_decode( (string) @file_get_contents( $theme_root . '/theme.json' ), true );
	$live = (array) ( $json['settings']['custom']['color']['dark'] ?? array() );
	if ( ! $live && preg_match( '/:root\[data-theme="dark"\]\s*\{(.*?)\}/s', (string) @file_get_contents( $theme_root . '/assets/css/critical.css' ), $m ) ) {
		foreach ( sn_fecc_decls( $m[1] ) as $prop => $val ) { $live[ str_replace( '--wp--preset--color--', '', $prop ) ] = $val; }
	}
	$live = array_map( 'strtolower', array_intersect_key( $live, $palettes['dark'] ) );
	ok( $live == $palettes['dark'], 'pinned `dark` palette matches the theme (' . count( $live ) . ' dark colors read)' );
}
if ( 0 === $checked ) {
	echo "SKIP: no sibling theme checkout at $theme_root — the pinned palettes were NOT reconciled this run.\n";
	echo "      They are still what the contrast maths below uses, so a pass here means \"correct GIVEN the pin\".\n";
}
ok( 3 === count( $palettes ), 'three palettes are pinned — root and high-contrast are light VARIATIONS, dark is a SCHEME over either' );

// ── the sweep ──────────────────────────────────────────────────────────────
// Ink whose surface this file cannot know, named with the reason. An entry here
// is a claim that the pair was checked by a human; it is not a way to silence a
// finding.
$allow = array();

$skip_ink = array( 'currentcolor', 'inherit', 'transparent', 'unset', 'initial', 'revert' );

/**
 * @return array<int,string> Human-readable failures for one stylesheet.
 */
function sn_fecc_audit( $file, $palettes, $on_surface, $allow, $skip_ink ) {
	$css   = (string) file_get_contents( $file );
	$rules = sn_fecc_rules( $css );
	$root  = dirname( __DIR__ ) . '/';
	$rel   = ( 0 === strpos( $file, $root ) ) ? substr( $file, strlen( $root ) ) : $file;
	$bad   = array();

	// Tokens the stylesheet defines ITSELF, per scheme. A plugin-owned token
	// is resolved from the file under test rather than from the pin, so a
	// stylesheet that carries its own dark override is measured with it.
	$local = sn_fecc_local_tokens( $rules );

	foreach ( $rules as $rule ) {
		list( $sel, $body ) = $rule;
		if ( false !== strpos( $sel, ':root' ) ) { continue; }
		$decls = sn_fecc_decls( $body );
		$ink   = $decls['color'] ?? '';
		if ( '' === $ink || in_array( strtolower( $ink ), $skip_ink, true ) ) { continue; }

		$surfaces = sn_fecc_surface_of( $decls, $sel, $on_surface );

		foreach ( (array) $surfaces as $surface ) {
		if ( is_array( $surface ) && isset( $surface['from'] ) ) {
			$surface = sn_fecc_bg_of_selector( $rules, $surface['from'] );
			// A reference to a rule that no longer exists is a BROKEN MAP, not
			// an absent surface: fail loudly rather than silently checking one
			// ground fewer.
			if ( null === $surface ) {
				$bad[] = $rel . ' :: ' . $sel . ' :: $on_surface names a rule that paints nothing';
				continue;
			}
		}
		foreach ( $palettes as $id => $tokens ) {
			$scheme = ( 'dark' === $id ) ? 'dark' : 'light';
			$map    = array_merge( $tokens, $local['light'], 'dark' === $scheme ? $local['dark'] : array() );
			$a      = sn_fecc_resolve( $ink, $map );
			$b      = sn_fecc_resolve( $surface, $map );
			if ( null === $a || null === $b ) { continue; }
			$r = sn_fecc_ratio( $a, $b );
			if ( null === $r || $r >= 4.5 ) { continue; }
			$key = $rel . ' :: ' . $sel;
			if ( isset( $allow[ $key ] ) ) { continue; }
			$bad[] = sprintf( '%s [%s] %s on %s = %.2f:1', $key, $id, $a, $b, $r );
		}
		}
	}
	return $bad;
}

// ── coverage: no tinted surface may appear without a declared account ──────
echo "\nGroup: every non-void surface a stylesheet paints is accounted for\n";
$declared_tints = array();
foreach ( glob( dirname( __DIR__ ) . '/assets/*front*.css' ) as $file ) {
	$rel = 'assets/' . basename( $file );
	foreach ( sn_fecc_rules( (string) file_get_contents( $file ) ) as $rule ) {
		list( $sel, $body ) = $rule;
		if ( false !== strpos( $sel, ':root' ) ) { continue; }
		$decls = sn_fecc_decls( $body );
		$bg    = $decls['background-color'] ?? ( $decls['background'] ?? '' );
		if ( '' === $bg || false === strpos( $bg, 'var(' ) ) { continue; }
		$lit = sn_fecc_resolve( $bg, $palettes['root'] );
		// `void` is the page ground; anything else is a TINT, and something may
		// be drawing ink on it that this file would otherwise score against the
		// page.
		if ( null === $lit || strtolower( $lit ) === strtolower( $palettes['root']['void'] ) ) { continue; }
		$declared_tints[ $rel . ' :: ' . $sel ] = $bg;
	}
}
foreach ( $declared_tints as $where => $bg ) {
	if ( ! isset( $tinted_surfaces[ $where ] ) ) {
		echo "  -> UNACCOUNTED tinted surface: $where paints $bg\n";
	}
}
$unaccounted = array_diff_key( $declared_tints, $tinted_surfaces );
ok( empty( $unaccounted ), sprintf( 'every tinted surface is named in $tinted_surfaces (%d unaccounted)', count( $unaccounted ) ) );
ok( ! empty( $declared_tints ) || 0 === count( $tinted_surfaces ), 'the scan finds tinted surfaces when they exist (guard against a vacuous pass)' );

echo "\nGroup: every front-end ink/surface pair clears AA (4.5:1) in all three palettes\n";
$files = glob( dirname( __DIR__ ) . '/assets/*front*.css' );
ok( count( $files ) > 5, 'the sweep finds the front-end stylesheets (guard: a glob matching nothing would pass vacuously)' );

$findings = array();
foreach ( $files as $file ) {
	$findings = array_merge( $findings, sn_fecc_audit( $file, $palettes, $on_surface, $allow, $skip_ink ) );
}
foreach ( $findings as $f ) { echo "  -> $f\n"; }
ok( empty( $findings ), sprintf( 'no front-end text falls below AA on its surface (%d finding(s))', count( $findings ) ) );

// ── a fallback must be a FALLBACK, not the value ───────────────────────────
// The literal sweep exempts `var(--x, #lit)` because a fallback literal is the
// point of a fallback. That exemption is only sound if `--x` is DEFINED
// somewhere: a reference to a token nothing declares renders the literal every
// time, on every site, in every scheme. It is a hardcoded colour wearing a
// var() costume, and it passes the literal guard by construction.
//
// Found by this file on 2026-08-20: `--sn-signal-ink` was referenced four
// times across two stylesheets and declared nowhere in EITHER repo.
echo "\nGroup: every --sn-* token referenced is also defined\n";
$defined = array();
$referenced = array();
foreach ( $files as $file ) {
	$css = (string) preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $file ) );
	foreach ( sn_fecc_rules( $css ) as $rule ) {
		foreach ( sn_fecc_decls( $rule[1] ) as $prop => $val ) {
			if ( 0 === strpos( $prop, '--sn-' ) ) {
				$defined[ $prop ][ 'assets/' . basename( $file ) . ' :: ' . $rule[0] ] = $val;
			}
		}
	}
	if ( preg_match_all( '/var\(\s*(--sn-[a-zA-Z0-9-]+)/', $css, $m ) ) {
		foreach ( $m[1] as $name ) { $referenced[ $name ][] = 'assets/' . basename( $file ); }
	}
}
$undefined = array_diff( array_keys( $referenced ), array_keys( $defined ) );
foreach ( $undefined as $name ) {
	echo '  -> ' . $name . ' referenced in ' . implode( ', ', array_unique( $referenced[ $name ] ) ) . ' but declared nowhere' . "\n";
}
ok( empty( $undefined ), 'no front-end stylesheet references a --sn-* token that nothing defines (' . count( $undefined ) . ' undefined)' );

// The same token declared in two files must AGREE, per scheme. Plain CSS gives
// two stylesheets no way to share a declaration, so the identity is asserted
// rather than hoped for — the theme learned this with its two dark blocks.
$drifted = array();
foreach ( $defined as $name => $sites ) {
	foreach ( array( 'dark' => true, 'light' => false ) as $scheme => $want_dark ) {
		$vals = array();
		foreach ( $sites as $where => $val ) {
			$is_dark = ( false !== strpos( $where, 'data-theme="dark"' ) ) || ( false !== strpos( $where, 'prefers-color-scheme' ) );
			if ( $is_dark === $want_dark ) { $vals[ strtolower( $val ) ] = $where; }
		}
		if ( count( $vals ) > 1 ) { $drifted[] = "$name ($scheme): " . implode( ' | ', array_keys( $vals ) ); }
	}
}
foreach ( $drifted as $d ) { echo "  -> $d\n"; }
ok( empty( $drifted ), 'a --sn-* token declared in more than one stylesheet has the SAME value in each, per scheme' );

// A plugin-owned colour token whose light value is a LITERAL must also be
// declared for dark. Without that rule the exemption this file grants to token
// DEFINITIONS (see tests/front-end-css-inverts.php) would be a way to launder
// any hardcoded colour: declare it once at :root, reference it everywhere, and
// the literal sweep goes quiet while nothing inverts.
//
// A token whose light value is itself a var() to an inverting palette token
// needs no dark twin — it already inverts through the thing it points at.
function sn_fecc_needs_dark( $defined ) {
	$out = array();
	foreach ( $defined as $name => $sites ) {
		$light_literal = false;
		$has_dark      = false;
		foreach ( $sites as $where => $val ) {
			$is_dark = ( false !== strpos( $where, 'data-theme="dark"' ) ) || ( false !== strpos( $where, 'prefers-color-scheme' ) );
			if ( $is_dark ) { $has_dark = true; continue; }
			if ( null !== sn_fecc_rgb( trim( $val ) ) ) { $light_literal = true; }
		}
		if ( $light_literal && ! $has_dark ) { $out[] = $name; }
	}
	return $out;
}
echo "\nGroup: a literal-valued token is declared for BOTH schemes\n";
$no_dark = sn_fecc_needs_dark( $defined );
foreach ( $no_dark as $n ) { echo "  -> $n has a literal light value and no dark declaration\n"; }
ok( empty( $no_dark ), 'every literal-valued --sn-* token has a dark declaration too (' . count( $no_dark ) . ' without)' );
ok( array( '--sn-fake' ) === sn_fecc_needs_dark( array( '--sn-fake' => array( ':root' => '#123456' ) ) ),
	'NEGATIVE CONTROL: a literal token with no dark twin IS caught (the check above is not vacuous)' );
ok( array() === sn_fecc_needs_dark( array( '--sn-fake' => array( ':root' => '#123456', ':root[data-theme="dark"]' => '#abcdef' ) ) ),
	'and one WITH a dark twin is not' );
ok( array() === sn_fecc_needs_dark( array( '--sn-fake' => array( ':root' => 'var(--wp--preset--color--blood,#e00404)' ) ) ),
	'and a token pointing at an inverting palette token needs no dark twin' );

// ── non-text contrast (3:1) for informational borders ──────────────────────
// WCAG 2.2 1.4.11 asks 3:1 of "visual information required to identify UI
// components and states". The provenance tier EDGES are exactly that: the
// chip's border is the tier's shape, and until now it was verified at no
// threshold at all — shipped in v12.3.0 alongside inks that were measured.
echo "\nGroup: informational borders clear 3:1, composited over their surface\n";

$nt = array();
foreach ( $files as $file ) {
	$nt = array_merge( $nt, sn_fecc_audit_nontext( $file, $palettes, $on_surface, $allow ) );
}
foreach ( $nt as $f ) { echo "  -> $f\n"; }
ok( empty( $nt ), sprintf( 'no informational border falls below 3:1 on its surface (%d finding(s))', count( $nt ) ) );

// Controls for the alpha maths, driven on hand-computable values.
ok( 0.45 === sn_fecc_alpha( 'rgba(18,112,58,.45)' ), 'alpha is read from an rgba() value' );
ok( 1.0 === sn_fecc_alpha( '#12703a' ), 'and an opaque literal reports alpha 1.0' );
ok( 'rgb(255, 128, 128)' === sn_fecc_over( 'rgba(255,0,0,0.5)', '#ffffff' ), 'NEGATIVE CONTROL: 50% red over white composites to rgb(255,128,128) — hand-computable' );
ok( 'rgb(255, 0, 0)' === sn_fecc_over( '#ff0000', '#ffffff' ), 'an opaque colour composites to itself' );
$naive = sn_fecc_ratio( 'rgba(18,112,58,.45)', '#ffffff' );
$real  = sn_fecc_ratio( sn_fecc_over( 'rgba(18,112,58,.45)', '#ffffff' ), '#ffffff' );
ok( $naive > 6.0 && $real < 2.5, sprintf( 'IGNORING ALPHA WOULD LIE: the same edge scores %.2f:1 opaque vs %.2f:1 composited', $naive, $real ) );
ok( $real < 3.0, 'NEGATIVE CONTROL: the edge value as SHIPPED in v12.3.0 (alpha .45) IS below 3:1' );
// A border is measured against the fill it is PAINTED OVER, not the page.
// This fixture rule clears 12.63:1 against the page ground and 1.66:1 against
// its own dark fill, so it tells the two models apart: the old rule passed it,
// the correct one fails it. Light palettes only — `bone` inverts to #ffffff in
// dark, where the same edge genuinely clears.
$edge_probe = sn_fecc_audit_nontext( __DIR__ . '/fixtures/fecc-probe.css', $palettes, $on_surface, $allow );
ok( 2 === count( $edge_probe ), 'a border is judged against the element\'s OWN fill, not the page — the discriminating fixture fires in both light palettes (' . count( $edge_probe ) . ' finding(s))' );
ok( 0 === count( preg_grep( '/\[dark\]/', $edge_probe ) ), 'and NOT in dark, where that same edge clears against the inverted fill — so the fixture is measuring the fill, not merely failing everywhere' );
ok( 2 === count( preg_grep( '/over #000000/', $edge_probe ) ), 'both findings name the FILL (#000000) as the surface, not the page ground' );

// The degenerate case is skipped by a rule derived from the values: an edge
// identical to its own fill is not a boundary. The roadmap glyph does this
// deliberately, and it would otherwise self-compare at 1.00:1 forever.
$glyph = sn_fecc_audit_nontext( dirname( __DIR__ ) . '/assets/maturity-roadmap-front.css', $palettes, $on_surface, $allow );
ok( array() === $glyph, 'an edge the same colour as its own fill is skipped as fill, not reported (' . count( $glyph ) . ' finding(s) on the roadmap sheet)' );

// The $on_surface indirection must RESOLVE, not merely parse. A hardcoded
// colour there passed every test while being wrong: reverting the CSS left the
// map still asserting the old ground, and the suite reported green through the
// exact defect it was written for. These drive the real resolver.
echo "\nGroup: a mapped surface is READ FROM THE CSS, not copied into the map\n";
$rm_rules = sn_fecc_rules( (string) file_get_contents( dirname( __DIR__ ) . '/assets/maturity-roadmap-front.css' ) );
$row_bg   = sn_fecc_bg_of_selector( $rm_rules, '.sn-maturity-roadmap-board tbody tr:hover' );
ok( null !== $row_bg && false !== strpos( $row_bg, 'asphalt' ), 'the row-hover ground resolves from the stylesheet (' . var_export( $row_bg, true ) . ')' );
ok( null === sn_fecc_bg_of_selector( $rm_rules, '.sn-does-not-exist' ), 'a selector that paints nothing resolves to NULL, which the audit reports as a broken map rather than skipping' );
$hc = $palettes['high-contrast'];
ok( sn_fecc_ratio( '#b00303', $hc['concrete'] ) < 3.0, 'NEGATIVE CONTROL: the reported live defect — signal-ink on `concrete` in HIGH CONTRAST — is ' . sprintf( '%.2f:1', sn_fecc_ratio( '#b00303', $hc['concrete'] ) ) . ', far below AA' );
ok( sn_fecc_ratio( '#b00303', $hc['asphalt'] ) >= 4.5, 'and on `asphalt`, the surface token, it clears at ' . sprintf( '%.2f:1', sn_fecc_ratio( '#b00303', $hc['asphalt'] ) ) );

// ── negative controls ──────────────────────────────────────────────────────
// The instrument must be able to emit a POSITIVE. Each control drives the real
// resolver and the real maths, not a fixture of what they are assumed to say.
echo "\nGroup: negative controls\n";
$dark = $palettes['dark'];
$lite = $palettes['root'];
ok( abs( sn_fecc_ratio( '#12703a', '#ffffff' ) - 6.17 ) < 0.01, 'the maths agrees with the published figure for #12703a on white (6.17:1)' );
ok( sn_fecc_ratio( '#12703a', '#0a0a0a' ) < 4.5, 'NEGATIVE CONTROL: the reported defect — verified-green on dark void — IS below AA' );
ok( '#0a0a0a' === sn_fecc_resolve( 'var(--wp--preset--color--void)', $dark ), 'a token resolves to its DARK value when the dark map is used' );
ok( '#ffffff' === sn_fecc_resolve( 'var(--wp--preset--color--void)', $lite ), 'and to its light value under a light palette' );
ok( '#123456' === sn_fecc_resolve( 'var(--sn-not-a-token,#123456)', $dark ), 'an unknown token falls back exactly as a browser would' );
ok( '#ff4c47' === sn_fecc_resolve( 'var(--wp--preset--color--blood,#e00404)', $dark ), 'and a KNOWN token beats its fallback — the fallback is not what ships' );
$ruleset = sn_fecc_rules( '@media (min-width:40em){.a{color:red}}.b{color:blue}' );
ok( 2 === count( $ruleset ), 'the parser descends into @media — an at-rule is not a blind spot' );
$probe = sn_fecc_audit( __DIR__ . '/fixtures/fecc-probe.css', $palettes, $on_surface, $allow, $skip_ink );
ok( 3 === count( $probe ), 'NEGATIVE CONTROL: a planted role error (ink token used as a surface) IS caught — once per palette, ' . count( $probe ) . ' finding(s)' );
ok( 1 === count( preg_grep( '/\[dark\]/', $probe ) ) && 1 === count( preg_grep( '/\[high-contrast\]/', $probe ) ),
	'and the planted error is reported in EVERY palette, not just the first — a per-palette count of one proves the loop is not short-circuiting' );
$probe_media = sn_fecc_rules( '@media (prefers-color-scheme: dark){:root:not([data-theme="light"]){--x:#fff}}' );
ok( false !== strpos( $probe_media[0][0], 'prefers-color-scheme' ), 'an at-rule CONDITION survives the descent — a dark media block is not read as a light one' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
