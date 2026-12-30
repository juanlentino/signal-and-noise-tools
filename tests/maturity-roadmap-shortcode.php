<?php
/**
 * Tests for inc/maturity-roadmap-shortcode.php — [sn_maturity_roadmap],
 * the HUB-WIDE roadmap BOARD (family rows × done/planned/considering
 * columns). Mirrors the maturity-sibling fixture, PLUS the family's
 * SECURITY CONTRACT sweep: the rendered page must never leak option
 * names, endpoint paths, tool/change-type slugs, or meta keys.
 * Run: php tests/maturity-roadmap-shortcode.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
if ( ! defined( 'SNT_PATH' ) ) { define( 'SNT_PATH', dirname( __DIR__ ) . '/' ); }
if ( ! defined( 'SNT_VERSION' ) ) { define( 'SNT_VERSION', 'test' ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function __( $s, $d = null ) { return (string) $s; }
function _n( $one, $many, $n, $d = null ) { return 1 === $n ? $one : $many; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr__( $s, $d = null ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
$GLOBALS['__shortcodes'] = array();
function add_shortcode( $tag, $cb ) { $GLOBALS['__shortcodes'][ $tag ] = $cb; }
function shortcode_atts( $defaults, $atts, $shortcode = '' ) {
	$atts = (array) $atts;
	$out  = array();
	foreach ( $defaults as $k => $v ) {
		$out[ $k ] = array_key_exists( $k, $atts ) ? $atts[ $k ] : $v;
	}
	return $out;
}
$GLOBALS['__filters'] = array();
function add_filter( $tag, $cb ) { $GLOBALS['__filters'][ $tag ] = $cb; }
function remove_all_filters( $tag ) { unset( $GLOBALS['__filters'][ $tag ] ); }
function apply_filters( $tag, $value ) {
	return isset( $GLOBALS['__filters'][ $tag ] ) ? call_user_func( $GLOBALS['__filters'][ $tag ], $value ) : $value;
}
$GLOBALS['__enq'] = array();
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false, $media = 'all' ) {
	$GLOBALS['__enq'][] = array( $handle, (string) $src );
	return true;
}
$GLOBALS['__options'] = array();
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['__options'] ) ? $GLOBALS['__options'][ $k ] : $d; }
function update_option( $k, $v, $a = null ) { $GLOBALS['__options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['__options'][ $k ] ); return true; }
function wp_json_encode( $d, $opts = 0 ) { return json_encode( $d, $opts ); }
function plugins_url( $path = '', $plugin = '' ) {
	return 'https://example.com/wp-content/plugins/snt/' . ltrim( (string) $path, '/' );
}

require __DIR__ . '/../inc/maturity-roadmap-merge.php'; // sn_maturity_roadmap_effective_board() now reads through the three-way merge
require __DIR__ . '/../inc/maturity-roadmap-shortcode.php';
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

echo "[sn_maturity_roadmap] — the hub-wide roadmap BOARD\n\n";

// Registration + statuses whitelist.
ok( isset( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] ), 'shortcode registered' );
ok( array( 'done', 'planned', 'considering', 'later' ) === SN_MATURITY_ROADMAP_STATUSES, 'exactly the four roadmap statuses, in walk order (v10.73.0 adds later)' );

// Default render: wide wrapper, board table, status header badges, stylesheet.
$html = call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] );
ok( false !== strpos( $html, '<div class="sn-maturity-roadmap sn-maturity-roadmap--wide alignfull">' ), 'renders the WIDE wrapper riding alignfull — the constrained layout\'s own exemption, so the width is real (a margin breakout measured 760px live)' );
ok( false !== strpos( $html, '<table class="sn-maturity-roadmap-board" id="sn-maturity-roadmap-board">' ), 'renders the board table (with the legend\'s anchor id)' );
foreach ( array( 'done', 'planned', 'considering' ) as $status ) {
	ok( false !== strpos( $html, 'sn-maturity-roadmap-badge--' . $status ), "the '$status' column header carries its badge" );
	ok( false !== strpos( $html, 'sn-maturity-roadmap-board__cell--' . $status ), "cells carry the '$status' class" );
}
ok( ! empty( $GLOBALS['__enq'] ) && 'sn-maturity-roadmap-front' === $GLOBALS['__enq'][0][0], 'enqueues its own front stylesheet' );

// HUB-WIDE coverage: every family is a board row.
$families = array( 'Analytics', 'Proof of origin', 'AI', 'Machine learning', 'Machine readability', 'Accessibility', 'Operations' );
foreach ( $families as $family ) {
	ok( false !== strpos( $html, '>' . $family . '</td>' ), "the '$family' family has a board row" );
}
ok( 7 === substr_count( $html, 'sn-maturity-roadmap-board__family"' ), 'exactly seven family rows' );
ok( 28 === substr_count( $html, 'sn-maturity-roadmap-board__cell ' ), 'exactly 7×4 status cells (v10.73.0: the later column)' );

// Empty cells render the honest em-dash (ops planned, and a11y
// considering — emptied when both its ideas graduated to planned) — a
// family with no future tense is information, not a gap. v10.71.1:
// machine-readability planned is no longer empty; the live-read row
// landed there when the static floor was resynced to the override.
// 2026-08-12: ZERO empty cells — the last one (Accessibility considering)
// took the embeds decline. A full board is the current truth, not a rule;
// this pin moves whenever a cell honestly empties again.
// 2026-08-14: ONE empty cell again — ML considering emptied when both R4 rows
// (drift, reading paths) graduated to done in the v11.2.0/v11.3.0 pair. An
// honestly empty cell beats a padded one; this pin moves whenever a cell
// honestly empties or fills.
// 2026-10-16: Analytics planned emptied when both of its rows graduated to done,
// then refilled the same day (quiet week up from considering, plus a new row).
// 2026-12-21: Operations planned emptied; its two rows left the public board.
ok( 1 === substr_count( $html, 'sn-maturity-roadmap-board__empty' ), 'one empty cell on this board: Operations planned' );

// v10.63.0 "fold the future": the legend trio + counts + folds.
$counts = sn_maturity_roadmap_counts( sn_maturity_roadmap_effective_board() );
ok( false !== strpos( $html, 'sn-maturity-roadmap-legend' ), 'the count-trio legend renders above the board' );
foreach ( array( 'done', 'planned', 'considering' ) as $status ) {
	ok( false !== strpos( $html, 'sn-maturity-roadmap-legend__cell--' . $status ), "the legend has a '$status' cell" );
	ok( false !== strpos( $html, '<span class="sn-maturity-roadmap-legend__stat">' . $counts[ $status ] . '</span>' ), "the legend's '$status' stat carries the computed count ({$counts[$status]})" );
}
ok( false !== strpos( $html, 'id="sn-maturity-roadmap-board"' ), 'the board carries the id the legend anchors to' );
ok( false !== strpos( $html, 'sn-maturity-roadmap-badge__n' ), 'header badges carry their counts' );
// Done NEVER folds — the record is the page's argument; the future tenses
// fold per cell, summaries carrying their counts. 7 families × up to 2
// future cells, minus the 2 empties = 12 folds on the static board.
ok( false === strpos( $html, 'cell--done" data-label="Done"><details' ), 'a done cell never folds' );
ok( 20 === substr_count( $html, '<details class="sn-maturity-roadmap-fold">' ), 'every populated future cell folds (20 on this board: 6 planned + 7 considering + 7 later)' );

// v10.71.1: no sentence may appear in two columns of the same family.
// The static floor had the agent threat model in BOTH 'done' and
// 'considering' — the row graduated, was retired from the override, and
// was left standing here, so the floor proposed as an idea the thing it
// claimed as shipped one column to the left. An item moves; it is never
// copied. Checked on the RAW board, not the render, so the message can
// name the offender.
$dupes = array();
foreach ( sn_maturity_roadmap_static_board() as $family => $columns ) {
	$seen = array();
	foreach ( SN_MATURITY_ROADMAP_STATUSES as $status ) {
		foreach ( ( $columns[ $status ] ?? array() ) as $item ) {
			if ( isset( $seen[ $item ] ) ) {
				$dupes[] = $family . ': "' . substr( $item, 0, 60 ) . '…" in both ' . $seen[ $item ] . ' and ' . $status;
			}
			$seen[ $item ] = $status;
		}
	}
}
ok( array() === $dupes, 'no item sits in two columns of one family — a row moves, it is never copied' . ( $dupes ? ' — FOUND: ' . implode( '; ', $dupes ) : '' ) );

/* ── 2026-09-08: the exact-match dedupe above catches a COPY. It does not catch a
 * REWORDED copy, and that is the failure that actually happens: two Machine
 * readability rows sat in `considering` restating shipped `done` rows in thinner
 * words, and a promotion in the same session left its old wording behind in
 * `later`. All three passed the assertion above. This pins the TITLE CLAUSE —
 * everything before the first colon or comma — because that is the part a
 * reworded duplicate keeps. ── */
$titles = array();
foreach ( sn_maturity_roadmap_static_board() as $family => $cols ) {
	$seen = array();
	foreach ( $cols as $status => $items ) {
		foreach ( $items as $item ) {
			$clause = strtolower( trim( preg_split( '/[:,]/', $item, 2 )[0] ) );
			if ( strlen( $clause ) < 20 ) { continue; }
			foreach ( $seen as $prev_clause => $prev_status ) {
				if ( $clause === $prev_clause || 0 === strpos( $clause, $prev_clause ) || 0 === strpos( $prev_clause, $clause ) ) {
					$titles[] = "$family: $prev_status vs $status — \"$clause\"";
				}
			}
			$seen[ $clause ] = $status;
		}
	}
}
ok( array() === $titles, 'no REWORDED duplicate either — a shared title clause across two columns of one family is a row that was copied instead of moved' . ( $titles ? ' — FOUND: ' . implode( '; ', $titles ) : '' ) );

// v10.73.1: the legend's grid tracks the status count — a hardcoded track
// count orphans the newest column onto its own row (shipped broken in
// v10.73.0, owner-caught on the live page). Pin the CSS to the constant so
// adding a fifth status REDS this line instead of the live page.
$css = (string) file_get_contents( __DIR__ . '/../assets/maturity-roadmap-front.css' );
ok( false !== strpos( $css, 'grid-template-columns:repeat(' . count( SN_MATURITY_ROADMAP_STATUSES ) . ',1fr)' ),
	'the legend grid declares one track per status (' . count( SN_MATURITY_ROADMAP_STATUSES ) . ')' );
ok( false === strpos( $css, 'grid-template-columns:repeat(3,1fr)' ), 'no stale three-track legend grid survives' );
// The four columns, their edge and the shadow need 978px of window at 16px text and 1075px at 20px
// (measured with the static board). Below that the rows stack; above it the columns stay.
$board_rows = strpos( $css, '.sn-maturity-roadmap-board thead{display:none}' );
$stack_at   = substr( $css, 0, (int) $board_rows );
$stack_at   = substr( $stack_at, (int) strrpos( $stack_at, '@media' ) );
ok( 1 === preg_match( '/^@media \(max-width:820px\),\(max-width:calc\((\d+)px \+ ([\d.]+)rem\)\)\{/', $stack_at, $stack ), 'the board stacks by the size of the text, and at 820px where calc() is not read' );
ok( 978 === (int) round( (float) ( $stack[1] ?? 0 ) + 16 * (float) ( $stack[2] ?? 0 ) ) && 1075 === (int) round( (float) ( $stack[1] ?? 0 ) + 20 * (float) ( $stack[2] ?? 0 ) ), 'the board stacks up to 978px at 16px text and up to 1075px at 20px' );
ok( false !== strpos( $html, '3 considering</summary>' ), "a fold summary carries its item count" );
ok( substr_count( $html, 'sn-maturity-roadmap-fold__glyph' ) === substr_count( $html, '<details class="sn-maturity-roadmap-fold">' ), 'every fold has its glyph, aria-hidden decoration only' );

// Load-bearing copy: gates named on plans, nevers restated inline.
ok( false !== strpos( $html, 'no new collection' ), 'the public-stats-page plan names its gate' );
ok( false !== strpos( $html, 'once that runner is stable' ), 'the agents migration names its gate' );
// 2026-08-12: the row promoted considering -> planned and was reworded to name
// its gate; the CLAIM this pin protects (the profiling never stated inline)
// survives in the new phrasing, so the pin follows the claim, not the old words.
ok( false !== strpos( $html, 'never profiling a reader' ), 'the traffic-rhythm row restates the profiling never inline' );
// 2026-08-28: the staged-edit row RETIRED from the hub (done ceiling; the
// spend row took its slot). Its claim already stands as the AI maturity
// page's first principle, so the pin follows the claim to that page — and
// the board pin INVERTS: the retired row must be in NO column, the
// threat-model precedent's floor discipline.
ok( false === strpos( $html, 'sentence-scale change' ), 'the retired staged-edit row is in NO board column (its claim lives on the AI maturity page)' );
ok( false !== strpos( (string) file_get_contents( __DIR__ . '/../inc/ai-maturity-page.php' ), 'staged revision a person accepts' ), 'the staged-edit CLAIM survives as the AI maturity page\'s principle (source pin; that file\'s own suite drives the render)' );
ok( false !== strpos( $html, 'itemized by feature' ), 'the spend row stands in done, itemized-by-feature phrasing' );
ok( false !== strpos( $html, 'never inside, the platform-reported' ), 'the spend row keeps the estimated-vs-platform honesty clause inline' );
ok( false !== strpos( $html, 'minimum-age cooldown' ), 'the dependency-provenance row stands in done with the cooldown clause' );
ok( false !== strpos( $html, 'reviewed, per-version exception' ), 'and carries the reviewed-exception discipline as fact' );
ok( false === strpos( $html, 'mailed daily' ), 'the retired morning-brief row is in NO board column (its halves live on the ops page: Narrate layer + tenth principle)' );

// SECURITY CONTRACT: no option names, endpoint paths, tool/change-type
// slugs, or meta keys on the public page — the family's leak-proof sweep.
foreach ( array( 'sn_mcp', 'snt_', '_sn_', 'wp-json', 'sn_apply', 'sn-apply', 'sentence_replace', 'restore_revision', 'openstation', 'desktop_mode', 'MCP' ) as $token ) {
	ok( false === strpos( $html, $token ), "leak sweep: '$token' never reaches the page" );
}

// Filter seam: the board is owner-editable; unknown statuses never
// render; content is escaped at build, family labels included.
add_filter( 'sn_maturity_roadmap_board', function ( $board ) {
	return array(
		'Family <b>x</b>' => array(
			'done'  => array( 'Custom <script>alert(1)</script> item' ),
			'bogus' => array( 'Never rendered' ),
		),
	);
} );
$html2 = call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] );
ok( false !== strpos( $html2, 'Custom &lt;script&gt;' ) && false === strpos( $html2, '<script>' ), 'filtered items render escaped — markup never survives' );
ok( false !== strpos( $html2, 'Family &lt;b&gt;' ), 'the family label is escaped too' );
ok( false === strpos( $html2, 'Never rendered' ) && false === strpos( $html2, 'bogus' ), 'a status outside the whitelist never renders' );
ok( 3 === substr_count( $html2, 'sn-maturity-roadmap-board__empty' ), 'the statuses the filter omitted render as honest empty cells, not collapsed cells (3 of 4 omitted, v10.73.0)' );
ok( 3 === substr_count( $html2, '<span class="sn-maturity-roadmap-board__empty">none</span>' ) && false === strpos( $html2, 'roadmap-board__empty" aria-label' ), 'an empty cell says none in words (an em dash with a hidden label until 2026-10-12)' );
remove_all_filters( 'sn_maturity_roadmap_board' );

/* ── Board-as-data: the option override (written only by sn_apply's
 * 'roadmap_board' change type) replaces the static board when VALID,
 * falls back silently when not, and the filter seam still applies on
 * top. The fingerprint binds to the pre-filter effective board. ── */
echo "\nBoard-as-data: option override + fallback + fingerprint\n";

$static_html = call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] );
$static_fp   = sn_maturity_roadmap_board_fingerprint( sn_maturity_roadmap_effective_board() );

// A VALID override replaces the static board wholesale.
$override = array(
	'Analytics' => array( 'done' => array( 'An override sentence the static board never contained' ), 'planned' => array(), 'considering' => array() ),
	'AI'        => array( 'done' => array(), 'planned' => array( 'Another override-only sentence' ), 'considering' => array() ),
);
update_option( SN_MATURITY_ROADMAP_OPTION, $override );
$html3 = call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] );
ok( false !== strpos( $html3, 'An override sentence the static board never contained' ), 'a valid override renders its own copy' );
ok( 2 === substr_count( $html3, 'sn-maturity-roadmap-board__family"' ), 'the override replaces the board WHOLESALE (two families render, not seven)' );
ok( false === strpos( $html3, 'cookieless measurement' ), 'static copy does not bleed through a valid override' );
ok( sn_maturity_roadmap_board_fingerprint( sn_maturity_roadmap_effective_board() ) !== $static_fp, 'the fingerprint moves when the effective board moves' );

// An INVALID override (unknown status) falls back to the static board.
update_option( SN_MATURITY_ROADMAP_OPTION, array( 'Analytics' => array( 'bogus' => array( 'x' ) ) ) );
ok( $static_html === call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] ), 'an invalid override is IGNORED wholesale — render byte-identical to static' );

// Markup and banned internal tokens are validation problems (the write
// gate's rejection list), so an override carrying them can never render.
ok( array() !== sn_maturity_roadmap_board_problems( array( 'F' => array( 'done' => array( 'has <b>markup</b>' ) ) ) ), 'markup in an item is a validation problem' );
ok( array() !== sn_maturity_roadmap_board_problems( array( 'F' => array( 'done' => array( 'mentions snt_ internals' ) ) ) ), 'a banned internal token in an item is a validation problem' );
ok( array() !== sn_maturity_roadmap_board_problems( array() ), 'an empty board is a validation problem (fallback, never a blank page)' );
ok( array() === sn_maturity_roadmap_board_problems( sn_maturity_roadmap_static_board() ), 'the static board itself passes the validator (parity: what ships is what the gate would accept)' );

/* ── v10.76.0: the 'done' column's own ceiling.
 *
 * 'done' is the only column that grows monotonically, and since v10.63.0
 * ("fold the future") it is the one left OPEN while the future tenses fold.
 * Left on the generic 12-item ceiling it walks into a wall whose failure is
 * WHOLESALE: the first family to overflow fails gate 2, and because the
 * roadmap write replaces the entire board, that blocks EVERY board edit —
 * including the one that would fix it. On the read side the same validator
 * guards sn_maturity_roadmap_effective_report(), so an over-cap board is not
 * served and the public page reverts to the static floor.
 *
 * So 'done' gets a tighter, purpose-named ceiling, a refusal that names the
 * fix (the door's standing rule), and a CI canary that reds one row BEFORE
 * the wall rather than discovering it through a refused write on a live page. */
echo "\nThe done-column ceiling\n";

ok( defined( 'SN_MATURITY_ROADMAP_MAX_DONE' ), 'the done column has its own named ceiling' );
ok( SN_MATURITY_ROADMAP_MAX_DONE < SN_MATURITY_ROADMAP_MAX_ITEMS, 'the done ceiling is TIGHTER than the generic item ceiling — it exists to force graduation early, not to be generous' );

$mk_done = function ( $n ) {
	$rows = array();
	for ( $i = 1; $i <= $n; $i++ ) { $rows[] = "a shipped row number $i"; }
	return array( 'F' => array( 'done' => $rows ) );
};
ok( array() === sn_maturity_roadmap_board_problems( $mk_done( SN_MATURITY_ROADMAP_MAX_DONE ) ), 'a done column exactly at the ceiling validates' );

$over_problems = sn_maturity_roadmap_board_problems( $mk_done( SN_MATURITY_ROADMAP_MAX_DONE + 1 ) );
ok( array() !== $over_problems, 'one row over the done ceiling is a validation problem' );
ok( false !== stripos( implode( ' ', $over_problems ), 'graduate' ), 'the done-ceiling refusal NAMES THE FIX (graduate a row onto its family maturity page)' );

// The ceiling is done-only: the same count in a future column is fine.
ok( array() === sn_maturity_roadmap_board_problems( array( 'F' => array( 'planned' => $mk_done( SN_MATURITY_ROADMAP_MAX_DONE + 1 )['F']['done'] ) ) ), 'the tighter ceiling applies to done ALONE — a future column still rides the generic item ceiling' );

// CANARY: the shipped board must stay a row below the ceiling.
$max_done = 0;
$fullest  = '';
foreach ( sn_maturity_roadmap_static_board() as $family => $columns ) {
	if ( count( $columns['done'] ?? array() ) > $max_done ) {
		$max_done = count( $columns['done'] );
		$fullest  = $family;
	}
}
// 2026-10-16: relaxed from MAX_DONE - 1 to MAX_DONE. The owner-approved door write
// put Analytics and AI done AT the ceiling, and the floor must equal the live board,
// so the one-row headroom cannot hold. The next done row in either family needs a
// graduation first; the validator refuses a sixth.
ok( $max_done <= SN_MATURITY_ROADMAP_MAX_DONE,
	"CANARY: the fullest done column is '$fullest' at $max_done, ceiling is " . SN_MATURITY_ROADMAP_MAX_DONE . ' — graduate a done row onto its family maturity page before adding another' );

/* ── v10.76.0: the static DR floor resynced to the live override. These
 * three rows ARE the drift the sync closed; pinned by substance so the
 * floor cannot silently fall behind the board again. The floor matters
 * precisely when the override is gone or invalid — an unpinned floor is a
 * disaster-recovery path that recovers to something wrong. ── */
$floor = sn_maturity_roadmap_static_board();
ok( false !== strpos( implode( ' | ', $floor['Operations']['done'] ), 'Spend watched like uptime' ), 'DR floor: the spend-watch row sits in Operations DONE (it graduated on the live board)' );
ok( false === strpos( implode( ' | ', $floor['Operations']['planned'] ), 'Spend watched like uptime' ), 'DR floor: and no stale copy of it survives in Operations PLANNED — a row moves, it is never copied' );
// The row moved PLANNED -> CONSIDERING on 2026-08-11: §8.8 of the agent-surface
// threat model declined the edge broker. The pin moves with it rather than being
// deleted — the floor still has to say where the row IS, and a decision that
// leaves no assertion behind is a decision the next session cannot see.
// SUPERSEDED 2026-08-12 — the decline is REVERSED, so these pins move rather
// than being deleted. The three assertions above used to read: not-planned,
// sits-in-considering, names-DECLINED. All three are now false BY DECISION, not
// by regression. The replacements below assert the new position and, more
// importantly, the gate — because "planned" on this board is a promise, and a
// promise without its gate is the thing the considering column exists to avoid.
// Kept as a comment rather than dropped silently: a reversal that leaves no
// trace is exactly what the original pin's own comment warned about.
ok( false === strpos( implode( ' | ', $floor['AI']['considering'] ), 'Reach the read door' ), 'DR floor: the old declined phrasing is gone from considering' );
// The give-back row moved PLANNED -> DONE on 2026-08-11. Its gate (an explicit
// operator map) and its purpose clause both shipped in v10.91.0; only the literal
// RATIO was declined, because crawls are requests and referred visits are
// visitor-days. Graduating it is the honest column — leaving a shipped surface in
// 'planned' is exactly the drift v10.71.1 had to resync four rows to undo. The
// decline rides INSIDE the graduated sentence so the board records the shape the
// answer took, not merely that an answer exists.
ok( false === strpos( implode( ' | ', $floor['Analytics']['planned'] ), 'send a reader back' ), 'DR floor: the give-back row is NO LONGER promised as planned' );
// 2026-10-16 (third door write): the give-back row GRADUATED off the board onto the
// Analytics maturity page as a principle of its own. The "not a ratio" guard moved
// with it: tests/analytics-maturity-page.php pins the decline on that page now.
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'Which machines send a reader back' ), 'DR floor: the give-back row is in NO Analytics column — graduated onto the Analytics maturity page 2026-10-16, removal from the hub, not demotion within it' );
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'Give-back ratio per crawler' ), 'DR floor: no stale "Give-back ratio per crawler" phrasing survives in ANY Analytics column' );

// The rights-read row moved PLANNED -> DONE on 2026-08-12. Its gate ("served
// from state the site already holds, so a reader's page never waits on a sensor
// call") is delivered by construction: inc/machine-readers-rights-reads.php
// reads a snapshot record it is HANDED — the only input is an array — and the
// count is live on /maturity/machine-readability/. The graduated sentence keeps
// the two claims that make the number honest: no sensor call on a reader's
// path, and never-measured renders as unmeasured rather than as a zero.
ok( false === strpos( implode( ' | ', $floor['Machine readability']['planned'] ), 'rights-read count' ), 'DR floor: the rights-read row is NO LONGER promised as planned' );
ok( false !== strpos( implode( ' | ', $floor['Machine readability']['done'] ), 'The rights-read count published on the machine-readability page itself' ), 'DR floor: it sits in Machine readability DONE (the count shipped in v10.91.0)' );
ok( false !== strpos( implode( ' | ', $floor['Machine readability']['done'] ), 'renders as unmeasured, never as zero' ), 'DR floor: and the row NAMES the three-valued contract, so a broken sensor can never be read back as a flattering zero' );
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Machine readability'] ) ) ), 'read from the crawler ledger at render' ), 'DR floor: no stale "read from the crawler ledger at render" phrasing survives in ANY Machine readability column' );

// 2026-11-02: the resume row lands DONE as the family's fifth, at the ceiling.
$mr_done = $floor['Machine readability']['done'];
ok( in_array( 'The résumé served as two versions at two addresses, each under its own title, with machine copies (Markdown and JSON Resume) that name both versions; each version marks what only it holds, and no version, human or machine, carries a phone number', $mr_done, true ), 'DR floor: the resume row sits in Machine readability DONE, word for word' );
ok( 5 === count( $mr_done ) && count( $mr_done ) <= SN_MATURITY_ROADMAP_MAX_DONE, 'DR floor: Machine readability DONE holds five rows, within the ceiling' );
ok( 0 === strpos( $mr_done[0], 'The rights-read count' ) && 0 === strpos( $mr_done[1], 'Provenance pointers' ) && 0 === strpos( $mr_done[2], 'An in-page tool surface' ) && 0 === strpos( $mr_done[3], 'Google\'s account cross-examined' ), 'PIN: the four earlier DONE rows keep their order and openings' );
ok( false === strpos( $mr_done[4], '/' ) && false === strpos( $mr_done[4], '—' ), 'the resume row names no address path and carries no em dash' );

// Traffic rhythm flags promoted CONSIDERING -> PLANNED on 2026-08-12 (owner
// call, R4 prep: the ML pair stays held, this row promotes). A planned row
// names its gate, so the promoted sentence carries one — read from the rollups
// already kept, deterministic, never profiling a reader — where the
// considering copy committed to nothing.
ok( false === strpos( implode( ' | ', $floor['Analytics']['considering'] ), 'Traffic rhythm flags' ), 'DR floor: the rhythm-flags row is NO LONGER a considering idea' );
// 2026-08-12 evening: promoted in the morning, BUILT and GRADUATED by night
// (v10.94.0 verified live: the envelope carries views_skipped, the surface
// answered). A done row states what acts; the gate clause survives inside it.
ok( false !== strpos( implode( ' | ', $floor['Analytics']['done'] ), 'Traffic rhythm flags: the cadence watch now reads views' ), 'DR floor: the rhythm-flags row sits in Analytics DONE, stating what acts' );
ok( false === strpos( implode( ' | ', $floor['Analytics']['planned'] ), 'Traffic rhythm flags' ), 'DR floor: and no stale planned copy of it survives — a row moves, it is never copied' );
ok( false !== strpos( implode( ' | ', $floor['Analytics']['done'] ), 'read from the rollups already kept' ) && false !== strpos( implode( ' | ', $floor['Analytics']['done'] ), 'never profiling a reader' ), 'DR floor: the graduated row still carries its gate clauses — the promise it was built against rides inside the claim' );
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'without ever profiling a reader' ), 'DR floor: no stale considering-era phrasing survives in ANY Analytics column' );

// The founding measurement row RETIRED to the family maturity page when the
// done-column ceiling bound (rhythm's graduation would have made 5 of 5 and
// tripped the canary). Retirement is removal from the HUB only — the
// Analytics family page states the whole pipeline — so the floor must show
// the row in NO column at all, not merely out of done.
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'First-party, cookieless measurement at the edge' ), 'DR floor: the retired founding row appears in NO Analytics column — it lives on the family page now' );

// SECOND Analytics retirement, 2026-08-12 (owner call). The done column sat at
// 4 — the canary wall — so the planned digest row could not graduate without
// tripping it. The public stats page retires: it is the oldest and most settled
// of the four, and unlike an internal invariant it is SELF-EVIDENCING — /stats/
// is a live public page a reader can simply visit, so removing the board row
// conceals nothing. Same shape as the founding row: absent from EVERY column,
// not merely moved out of done.
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'A public stats page' ), 'DR floor: the retired stats-page row appears in NO Analytics column' );

// R3 §3D REOPENED 2026-08-12 (owner: "I want to have the MCP on my phone").
// The row sat in AI 'considering' worded as DECLINED — and the reopening
// condition it named ("a real task needing an agent to read the CORPUS from a
// phone") is not the one that fired: the owner wants ANALYTICS from a phone,
// which is a different asset and a different risk. A public board row that
// states a decision the owner has reversed is worse than a stale row; it is a
// wrong one.
$ai_all = implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['AI'] ) ) );
ok( false === strpos( $ai_all, 'DECLINED' ), 'DR floor: no AI row still records the phone door as declined' );
ok( false === strpos( $ai_all, 'the asset is unpublished drafts' ), 'DR floor: and the old decline reasoning survives in no column' );
// 2026-08-14 GRADUATED planned -> done: the door shipped and is phone-proven.
// The three preconditions stay pinned, and they FOLLOW THE CLAIM into done
// rather than staying with the column — they were the reason this was a legal
// planned row, and they are now facts about a shipped door. Retargeting them
// is the point: a pin that guards a sentence must move when the sentence does,
// or it silently stops guarding anything while still reading green.
$ai_done = implode( ' | ', $floor['AI']['done'] );
ok( false !== strpos( $ai_done, 'phone' ), 'DR floor: the phone-door row is DONE (shipped v11.0.0-v11.1.0, phone-proven)' );
ok( false === strpos( implode( ' | ', $floor['AI']['planned'] ), 'phone' ), 'DR floor: and it is GONE from planned — a row in two columns is the drift this floor exists to catch' );
ok( in_array( 'The site\'s numbers can be read from a phone, read-only.', $floor['AI']['done'], true ), 'DR floor: the phone row is one sentence, word for word' );
ok( in_array( 'Agent access is authenticated, allowlisted, logged and rate limited.', $floor['AI']['done'], true ), 'DR floor: so is the agent access row' );
ok( in_array( 'Login defense is measured, and the numbers are the owner\'s.', $floor['Operations']['done'], true ), 'DR floor: and the login defense row' );
ok( array() === $floor['Operations']['planned'], 'DR floor: Operations planned is empty' );
// THE RETIREMENT, pinned as its own claim. Promoting the phone door would have
// put AI done at 5 and red the wall canary above, so the threat-model row
// retired onto the AI maturity page. Retirement is removal from the HUB, so
// pin it in NO column — "not in done" alone would pass while the row sat in
// considering, which is the failure mode of a half-finished retirement.
$ai_all_post = implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['AI'] ) ) );
ok( false === strpos( $ai_all_post, 'threat model' ), 'DR floor: the threat-model row is in NO column — retirement is removal from the hub, not demotion within it' );
ok( SN_MATURITY_ROADMAP_MAX_DONE === count( $floor['AI']['done'] ), 'DR floor: AI done is AT the ceiling since 2026-10-16 — the refusals row took the last slot; the next AI done row needs a graduation first' );
ok( false === strpos( implode( ' | ', $floor['AI']['considering'] ), 'The refusals, counted' ) && 1 === count( array_filter( $floor['AI']['done'], static fn( $r ) => false !== strpos( $r, 'The refusals, counted' ) ) ), 'DR floor: the refusals row is GONE from considering and present ONCE in done — moved, not copied (2026-10-16)' );
ok( false === strpos( implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) ), 'aggregate numbers published for readers' ), 'DR floor: and no fragment of its sentence survives anywhere in the family' );
// The POINT of the retirement, stated as its own claim. The wall canary above
// (max_done <= MAX_DONE - 1) already reds at 5, and Analytics sat at 4 — legal,
// but with no room for the planned digest row to land. This pins the headroom
// that retirement bought: at MAX_DONE - 2, the digest row can graduate to 4 and
// still clear the canary. A future row quietly re-filling the slot reds HERE,
// with the reason attached, rather than surfacing later as a refused write.
// The three-release arc of this one slot, kept as one comment because the
// number alone reads like churn: v13.18.0 SPENT the headroom (the folded
// Search Console row put Analytics done at 4); v13.19.0 BOUGHT IT BACK by
// graduating the AI-referral row onto /maturity/analytics/; v13.20.0 spent it
// again — deliberately, on the digest row it was bought for. So the column is
// back AT the canary limit, and the next Analytics graduation needs another
// retirement first. That is the ceiling working, not drift: the slot was
// created for a named row and went to that row.
// 2026-10-16: the two Search Console rows graduated planned -> done, and the
// digest row (the oldest) graduated OUT onto /maturity/analytics/ as its
// principle, which left that page with the digest in December 2026. Net +1: the
// column now sits AT the ceiling.
ok( SN_MATURITY_ROADMAP_MAX_DONE === count( $floor['Analytics']['done'] ), 'DR floor: Analytics done is AT the ceiling since 2026-10-16 — two rows in, the digest row graduated out' );
$analytics_all = implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Analytics'] ) ) );
ok( false === strpos( $analytics_all, 'AI attention in the weekly digest' ), 'DR floor: the digest row is in NO Analytics column: it left the board 2026-10-16' );
foreach ( array( 'The questions search asked', 'Coverage history kept' ) as $sc_row ) {
	ok( 0 === count( array_filter( $floor['Analytics']['planned'], static fn( $r ) => 0 === strpos( $r, $sc_row ) ) ) && 1 === count( array_filter( $floor['Analytics']['done'], static fn( $r ) => 0 === strpos( $r, $sc_row ) ) ), "DR floor: '$sc_row' is GONE from planned and present ONCE in done — moved, not copied (2026-10-16)" );
}
ok( false === strpos( implode( ' | ', $floor['Analytics']['considering'] ) . implode( ' | ', $floor['Analytics']['planned'] ), 'A quiet week explained' ) && 1 === count( array_filter( $floor['Analytics']['done'], static fn( $r ) => 0 === strpos( $r, 'A quiet week explained' ) ) ), 'DR floor: the quiet-week row is in NEITHER future column and present ONCE in done — shipped in 2026.10.24, moved, not copied (2026-10-16, third write)' );
ok( false === strpos( $analytics_all, 'AI-referred humans as a channel' ), 'DR floor: the AI-referral row is in NO Analytics column — graduation is removal from the hub, not demotion within it' );
ok( false === strpos( $analytics_all, 'lumping them hides the shift' ), 'DR floor: and no fragment of its sentence survives anywhere in the family' );

// Charts that speak graduated the same night (v10.93.1 verified live:
// 5 calendar rows x 7 columns, 30 day cells on the bare URL).
ok( false !== strpos( implode( ' | ', $floor['Accessibility']['done'] ), 'ships with its voice built in' ), 'DR floor: the charts row sits in Accessibility DONE' );
ok( false === strpos( implode( ' | ', $floor['Accessibility']['planned'] ), 'Charts that speak' ), 'DR floor: and no stale planned copy of it survives' );

// The embeds row DECLINED 2026-08-12 (owner call): the facade was built,
// shipped (theme v11.8.0), tried live, and reverted the same day (v11.8.1).
// The read-door pattern: the decline and its reopening condition ride
// inside the sentence, in considering — the board goes on record about the
// shape the answer took rather than going quiet. Motion-that-asks-first
// took the freed planned slot (its gate was already in its own sentence).
ok( false === strpos( implode( ' | ', $floor['Accessibility']['planned'] ), 'third-party embeds' ), 'DR floor: the embeds row is NO LONGER promised as planned' );
ok( false !== strpos( implode( ' | ', $floor['Accessibility']['considering'] ), 'DECLINED in practice' ), 'DR floor: the decline sits in considering and NAMES the decision' );
ok( false !== strpos( implode( ' | ', $floor['Accessibility']['considering'] ), 'Reopens only if an embed ever lands in a note body' ), 'DR floor: and its reopening condition rides inside the sentence' );
// v13.18.0: motion SHIPPED, so the pin follows it from planned into done
// rather than being deleted — the floor still has to say where the row IS.
ok( false === strpos( implode( ' | ', $floor['Accessibility']['planned'] ), 'Motion that asks first' ), 'DR floor: motion-that-asks-first is GONE from planned — it shipped and graduated' );
ok( false !== strpos( implode( ' | ', $floor['Accessibility']['done'] ), 'Motion that asks first' ), 'DR floor: and it sits in Accessibility DONE, stating what acts' );
ok( false === strpos( implode( ' | ', $floor['Accessibility']['later'] ), 'Motion that asks first' ), 'DR floor: and no stale later copy of it survives — a row moves, it is never copied' );

// SUPERSEDED v13.18.0. These pins used to assert that the DELIVERED
// (per-palette) half of the contrast audit sat in done while the planned row
// owned the undelivered computed-styles half. BOTH halves have since moved,
// and the pins move with them rather than being deleted: the per-palette row
// graduated onto /maturity/a11y-maturity/ as the tenth principle back in
// v13.8.2 — through the board door, so the static floor only caught up when
// the override folded — and the computed-styles half SHIPPED into done. A pin
// that guards a sentence must follow it, or it stops guarding while still
// reading green.
$a11y_all = implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Accessibility'] ) ) );
ok( false === strpos( $a11y_all, 'three palettes the site actually serves' ), 'DR floor: the per-palette contrast row is in NO Accessibility column — it graduated onto the a11y page (v13.8.2), and graduation is removal from the hub' );
ok( false !== strpos( implode( ' | ', $floor['Accessibility']['done'] ), 'COMPUTED styles' ), 'DR floor: the computed-styles half SHIPPED and sits in done — the half a stylesheet read could never answer' );
ok( false === strpos( implode( ' | ', $floor['Accessibility']['planned'] ), 'COMPUTED styles' ), 'DR floor: and no stale planned copy of it survives — a row moves, it is never copied' );
ok( false === strpos( $a11y_all, 'Alt-text coverage extended' ), 'DR floor: the alt-COVERAGE row is in NO column — it lives on the a11y page as the eleventh principle' );
ok( false === strpos( $a11y_all, 'Alt-text quality' ), 'DR floor: and the alt-QUALITY row likewise, as the twelfth — the pair moved together by owner call' );
ok( false === strpos( implode( ' | ', $floor['Accessibility']['done'] ), 'fingerprint-safe' ), 'DR floor: the structural-scan row is GONE from done - it graduated onto the a11y page, and a row moves, it is never copied' );
ok( 3 === count( $floor['Accessibility']['done'] ), 'DR floor: Accessibility done is at THREE — the alt-text pair graduated together (owner call: coverage and quality are one story), buying two slots where the ceiling demanded one' );

// The founding Machine learning row RETIRED to /maturity/machine-learning/
// (v14.0.0) when the search row's move planned -> done would have made 5 of
// 5 and tripped the wall canary, same shape as the Analytics and AI
// retirements above. Retirement is removal from the HUB only — the family
// maturity page's Corpus/Model/Compute layers already state it — so the
// floor must show the row in NO column at all, not merely out of done.
$ml_all = implode( ' | ', call_user_func_array( 'array_merge', array_values( $floor['Machine learning'] ) ) );
ok( false === strpos( $ml_all, 'A deterministic layer' ), 'DR floor: the retired founding row appears in NO Machine learning column — it lives on the family page now' );
ok( SN_MATURITY_ROADMAP_MAX_DONE - 1 === count( $floor['Machine learning']['done'] ), 'DR floor: Machine learning done is back AT the wall-canary limit — the headroom the retirement bought went to the search row, as intended' );
ok( false === strpos( implode( ' | ', $floor['Machine learning']['planned'] ), 'Search served by the kernel' ) && 1 === count( array_filter( $floor['Machine learning']['done'], static fn( $r ) => false !== strpos( $r, 'Search served by the kernel' ) ) ), 'DR floor: the search row is GONE from planned and present ONCE in done — moved, not copied (explicit, not left to the generic cross-column guard)' );
ok( false !== strpos( implode( ' | ', $floor['Machine learning']['done'] ), 'Search served by the kernel' ), 'DR floor: the search row is DONE, stating what acts (v14.0.0) — ranked by the same BM25 arithmetic that picks related notes' );

// delete_option returns the page to code-canonical.
delete_option( SN_MATURITY_ROADMAP_OPTION );
ok( $static_html === call_user_func( $GLOBALS['__shortcodes']['sn_maturity_roadmap'] ), 'deleting the override returns the render to code-canonical, byte-identical' );
ok( sn_maturity_roadmap_board_fingerprint( sn_maturity_roadmap_effective_board() ) === $static_fp, 'and the fingerprint returns with it' );

echo "\nGroup: heading level (#1040)\n";
$rh = function_exists( 'sn_maturity_roadmap_html' ) ? sn_maturity_roadmap_html() : '';
ok( '' !== $rh, 'the roadmap renders under the test stubs' );
ok( false !== strpos( $rh, '<h2>Roadmap</h2>' ), 'a11y: the board heading is an H2 -- the shortcode sits directly under the page H1' );
ok( false === strpos( $rh, '<h3' ), 'a11y: no H3 anywhere in the board' );

echo "\nGroup: static floor pinned to the live board (2026-10-16 sync)\n";
// The live override was read back after the 2026-10-16 door write and hashed as
// md5( json_encode( board ) ). The static floor must hash the same, so the floor
// cannot drift from the live page silently. A deliberate board move updates this
// pin in the same PR as the door write, after re-reading the live board.
// 2026-11-02: re-pinned for the resume DONE row, added in code only. The
// three-way merge carries a code-changed cell the option did not touch to the
// live page, so no door write accompanies it.
ok( '0b96cfb666c4956a0658f54f4691c828' === md5( json_encode( sn_maturity_roadmap_static_board() ) ), 'static floor pinned byte for byte (md5 of json_encode); last moved 2026-12-21 for the shorter rows' );
ok( false === strpos( json_encode( sn_maturity_roadmap_static_board() ), 'AI attention in the weekly digest' ), 'the graduated AI-attention row is off the board' );

echo "\nGroup: #1227 — length caps are mb_-safe (characters, not bytes)\n";
// A multibyte-heavy label/item can be well under the character cap while
// exceeding it in bytes; strlen() would wrongly reject it.
$mb_label_ok = str_repeat( 'Ω', 80 ); // exactly 80 chars, 160 bytes.
$board_ok    = array( $mb_label_ok => array( 'done' => array( str_repeat( 'Ω', 400 ) ) ) );
ok( array() === sn_maturity_roadmap_board_problems( $board_ok ), 'an 80-CHAR multibyte label + 400-CHAR multibyte item are accepted, not rejected on byte length' );

$mb_label_over = str_repeat( 'Ω', 81 ); // 81 chars: genuinely over the cap.
$board_over    = array( $mb_label_over => array( 'done' => array( 'fine' ) ) );
ok( count( sn_maturity_roadmap_board_problems( $board_over ) ) > 0, 'an 81-CHAR label is still correctly rejected' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
