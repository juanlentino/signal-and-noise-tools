<?php
/**
 * Native window leaf: Content → Now Page (apps/sn-dashboard/parts/leaves/content-now.php).
 *
 * The oracle is the classic leaf: the kit form must carry the same field
 * names (the stored cards AND the `__G__` template card the classic clones
 * client-side) and the same sn_action, in the configured and the empty
 * state, and none of wp-admin's markup. The round trip is pinned too: the
 * names the kit paints, expanded the way the window expands a form, feed
 * `sn_now_rows_to_text()` back into the very document that was read.
 *
 * Run: php tests/os-leaf-content-now.php
 */
require_once __DIR__ . '/lib/os-leaf-harness.php';

// The classic card's helpers (sn_rsm_input / sn_rsm_controls) live in the
// Resume leaf's form file; the data layer in inc/now-page.php; the serializer
// and the window's form expansion for the round-trip pin.
require SNT_PATH . 'inc/now-page.php';
require SNT_PATH . 'inc/admin-forms/resume-page.php';
require SNT_PATH . 'inc/admin-forms/now-page.php';
require SNT_PATH . 'inc/admin-post-actions/content.php';
require SNT_PATH . 'inc/openstation-host-pipelines.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/content-now.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

/** Count the section cards in a kit paint. */
function now_cards( $html ) { return substr_count( (string) $html, '<os-card' ); }
/** The kit's names less the second spare (`__H__`), which the classic has no twin of: its "+ Add section" adds rows client-side. */
function now_names_but_second_spare( $html ) { return array_values( array_filter( snt_leaf_names( $html ), static fn( $n ) => false === strpos( $n, '[__H__]' ) ) ); }

/** The values the window would post from a kit paint: every named field's painted value, entity-decoded. */
function now_posted_from( $html ) {
	preg_match_all( '/<(?:os-text-field|os-textarea|input)\b[^>]*\sname="([^"]+)"[^>]*\svalue="([^"]*)"/', (string) $html, $m, PREG_SET_ORDER );
	$values = array();
	foreach ( $m as $hit ) {
		$values[ html_entity_decode( $hit[1], ENT_QUOTES, 'UTF-8' ) ] = html_entity_decode( $hit[2], ENT_QUOTES, 'UTF-8' );
	}
	return $values;
}

/** The handler's own normalisation of posted now[groups] (sn_handle_now_save, inc/admin-post-actions/content.php). */
function now_groups_from( array $posted ) {
	$groups = array();
	foreach ( (array) ( $posted['now']['groups'] ?? array() ) as $k => $g ) {
		$g            = is_array( $g ) ? $g : array();
		$g['items']   = sn_content_items_normalize( $g['items'] ?? array() );
		$groups[ $k ] = $g;
	}
	return $groups;
}

ok( isset( \SignalNoise\OpenStationHost\Dashboard\painters()['content/now'] ), 'the painter is registered under content/now' );

// ── Configured state: two stored sections.
$raw = "## Building\n- Thing one\n- Thing two\n\n## Reading\n- A book about signals";
$GLOBALS['__options'][ SN_NOW_PAGE_OPTION ] = array( 'raw' => $raw, 'updated' => '2026-09-01' );
$classic = snt_leaf_classic_html( 'sn_admin_render_now_section' );
$kit     = snt_leaf_paint( 'content', 'now' );
ok( '' !== $kit, 'the kit leaf paints' );
ok( snt_leaf_names( $classic ) === now_names_but_second_spare( $kit ), 'field names match the classic form, the second spare aside: ' . implode( ',', snt_leaf_names( $kit ) ) . ' (classic: ' . implode( ',', snt_leaf_names( $classic ) ) . ')' );
ok( in_array( 'now[groups][__G__][label]', snt_leaf_names( $kit ), true ) && in_array( 'now[groups][1][items]', snt_leaf_names( $kit ), true ), 'the names cover both stored cards and the template card' );
ok( array( 'now_save' ) === snt_leaf_actions( $kit ) && snt_leaf_actions( $classic ) === snt_leaf_actions( $kit ), 'the one action is now_save, as on the classic leaf' );
ok( array() === snt_leaf_classic_markers( $kit ), 'no wp-admin markup survives: ' . implode( ',', snt_leaf_classic_markers( $kit ) ) );
ok( false !== strpos( $kit, '<os-form' ) && false !== strpos( $kit, 'os-action="post"' ) && false === strpos( $kit, 'os-arg-pipeline' ), 'the form is an os-form dispatching post through the admin-post pipeline (no pipeline declared: an action field is admin-post)' );
ok( false !== strpos( $kit, 'submit-label="Save now page"' ), 'the submit button reads "Save now page"' );
ok( false !== strpos( $kit, '<os-section heading="Now page"' ), 'the "Now page" heading is the section heading' );
ok( false !== strpos( $kit, 'editor for the live' ) && false !== strpos( $kit, 'os-action="door" os-arg-url="https://example.test/now"' ) && false === strpos( $kit, 'target="_blank"' ), 'the configured intro links the live /now page as a window (14.7.5: same origin is a door, never target=_blank)' );
ok( false !== strpos( $kit, 'Last saved: <os-code>2026-09-01</os-code>' ), 'the last-saved stamp is inline kit code' );
$clears = 'Removing every card clears the saved list here. The page keeps its current content until the next save.';
ok( false !== strpos( $kit, 'Incomplete cards are refused at save' ) && false !== strpos( $kit, $clears ) && false !== strpos( $classic, $clears ), 'both surfaces say that clearing the list leaves the page as it is' );
ok( false !== strpos( $kit, '<os-text-field name="now[groups][0][label]" type="text" value="Building" placeholder="Building"' ), 'card 0: the label is a kit text field carrying "Building"' );
ok( false !== strpos( $kit, '<os-textarea name="now[groups][0][items]" value="Thing one' . "\n" . 'Thing two" rows="5"' ), 'card 0: the items are a 5-row kit textarea, one item per line' );
ok( false !== strpos( $kit, 'value="Reading"' ) && false !== strpos( $kit, '<os-textarea name="now[groups][1][items]" value="A book about signals" rows="5"' ), 'card 1: label and items are painted' );
ok( false !== strpos( $kit, '<os-field-row label="Section label"' ) && false !== strpos( $kit, '<os-field-row label="Items: one per line"' ) && false !== strpos( $classic, '>Items: one per line</label>' ), 'both field labels read as the classic ones, with no em dash' );
ok( false !== strpos( $kit, 'placeholder="One line about what you are doing' . "\n" . 'Another line"' ), 'the two-line items placeholder survives' );
// 2026-10-12 audit: after an even count one spare stood alone across the
// window and only one section could be added per save; a second fills the row.
ok( 4 === now_cards( $kit ) && 2 === substr_count( $kit, snt_leaf_row() ), 'two stored cards plus two new ones, two to a row (no lone spare): ' . now_cards( $kit ) );
ok( false !== strpos( $kit, '<os-text-field name="now[groups][__H__][label]" type="text" value=""' ) && strpos( $kit, '[__G__][label]' ) < strpos( $kit, '[__H__][label]' ), 'the second new card is blank and follows the first' );
ok( false !== strpos( $kit, '<os-text-field name="now[groups][__G__][label]" type="text" value="" placeholder="Building"' ) && false !== strpos( $kit, '<os-textarea name="now[groups][__G__][items]" value="" rows="5"' ), 'the new card is empty under the template names' );
ok( false !== strpos( $kit, 'hint="New section: fill in a label' ), 'the new card explains itself where the "+ Add section" button was' );
ok( false !== strpos( $kit, 'To remove a section, clear its label and its items' ), 'the row controls\' replacement is explained' );
ok( false === strpos( $kit, 'sn-rsm-' ) && false === strpos( $kit, '<template' ) && false === strpos( $kit, 'data-rsm' ), 'no repeatable-row script hooks survive' );

// ── Round trip: the PAINTED fields (name + value, as the window would post
// them), expanded as the window expands a form, serialize back to the stored
// document; the blank new card is pruned.
$posted = snt_os_host_expand( now_posted_from( $kit ) );
ok( 'sn_now_save' === ( $posted['action'] ?? '' ) && 'nonce-sn_now_save' === ( $posted['_wpnonce'] ?? '' ), 'the painted form posts action=sn_now_save and the nonce minted for it' );
ok( isset( $posted['now']['groups']['0']['label'], $posted['now']['groups']['__G__']['items'], $posted['now']['groups']['__H__']['items'] ) && 4 === count( $posted['now']['groups'] ), 'the kit names expand to the now[groups] shape the handler reads, string keys included' );
ok( $raw === sn_now_rows_to_text( now_groups_from( $posted ) ), 'saving the painted cards unchanged reproduces the stored document (the blank new cards are pruned)' );
$two = $posted;
$two['now']['groups']['__G__'] = array( 'label' => 'Writing', 'items' => 'A third paper' );
$two['now']['groups']['__H__'] = array( 'label' => 'Listening', 'items' => 'A record' );
ok( $raw . "\n\n## Writing\n- A third paper\n\n## Listening\n- A record" === sn_now_rows_to_text( now_groups_from( $two ) ), 'both new cards filled: one save adds two sections, in order' );

// ── Escaping: a hostile label and a hostile stamp never reach the markup raw.
$GLOBALS['__options'][ SN_NOW_PAGE_OPTION ] = array( 'raw' => "## \"><script>x</script>\n- <img src=x onerror=1>", 'updated' => '<script>y</script>' );
$kit = snt_leaf_paint( 'content', 'now' );
ok( false === strpos( $kit, '<script>' ) && false === strpos( $kit, '<img' ) && false !== strpos( $kit, 'value="&quot;&gt;&lt;script&gt;x&lt;/script&gt;"' ) && false !== strpos( $kit, '<os-code>&lt;script&gt;y&lt;/script&gt;</os-code>' ), 'a hostile label, item and stamp are escaped' );
ok( array() === snt_leaf_classic_markers( $kit ), 'the hostile fixture carries no script tag' );

// ── Empty state: nothing stored.
unset( $GLOBALS['__options'][ SN_NOW_PAGE_OPTION ] );
$classic = snt_leaf_classic_html( 'sn_admin_render_now_section' );
$kit     = snt_leaf_paint( 'content', 'now' );
ok( snt_leaf_names( $classic ) === now_names_but_second_spare( $kit ), 'empty: field names match the classic form, the second spare aside: ' . implode( ',', snt_leaf_names( $kit ) ) );
ok( array( 'now_save' ) === snt_leaf_actions( $kit ), 'empty: the save is still offered' );
// The classic paints no card until + Add section is pressed, so it says so (2026-10-12 review).
ok( false !== strpos( $kit, 'Fill in a card and save to publish it.' ) && false !== strpos( $classic, 'Press + Add section, fill in the card, and save to publish it.' ) && false === strpos( $classic, 'Fill in a card' ) && false === strpos( $kit . $classic, 'below' ) && false === strpos( $kit, 'Last saved' ) && false === strpos( $kit, 'editor for the live' ), 'empty: the intro is the unpublished one, with no stamp and no positional word, on both surfaces' );
ok( 2 === now_cards( $kit ) && 1 === substr_count( $kit, snt_leaf_row() ) && false !== strpos( $kit, 'name="now[groups][__G__][label]"' ), 'empty: only the two new cards are painted, side by side' );
ok( '' === sn_now_rows_to_text( now_groups_from( snt_os_host_expand( now_posted_from( $kit ) ) ) ), 'empty: saving the untouched form serializes to nothing (the clear path), never a refusal' );

// ── Stored but unparseable (no header line): the classic falls to the empty intro.
$GLOBALS['__options'][ SN_NOW_PAGE_OPTION ] = array( 'raw' => 'just a line, no header', 'updated' => '2026-09-02' );
$classic = snt_leaf_classic_html( 'sn_admin_render_now_section' );
$kit     = snt_leaf_paint( 'content', 'now' );
ok( snt_leaf_names( $classic ) === now_names_but_second_spare( $kit ) && 2 === now_cards( $kit ) && false === strpos( $kit, '2026-09-02' ), 'unparseable: paints as empty, as the classic does' );


// ── The cards are SIBLINGS, so they pair. ──
// Each card is one independent section/group; nothing about card 2 depends on
// card 1. A stack is right for a sequence and wrong for a set. Measured live
// 2026-09-10 on Content -> Now Page: four cards stacked to 1,386px at 728px
// wide; paired, the leaf is 831px and each card is 826px -- shorter AND wider,
// because .snt-cols also trips the width-cap escape and releases the leaf.
// Three real sections plus the spare = four cards, so the pairing is actually
// exercised. The default fixture leaves only the spare card, and one card
// cannot demonstrate a pair.
$GLOBALS['__options'][ SN_NOW_PAGE_OPTION ] = array(
	'raw'     => "## Building\n- Signal & Noise\n\n## Reading\n- Suicidal Empathy\n\n## Writing\n- The third paper",
	'updated' => '2026-09-04',
);
$kit = snt_leaf_paint( 'content', 'now' );
$rows  = substr_count( $kit, snt_leaf_row() );
$cards = substr_count( $kit, '<os-card' );
ok( $rows > 0, 'the cards are painted in two-up rows -- ' . $rows . ' row(s) for ' . $cards . ' card(s)' );
ok( $rows === (int) ceil( $cards / 2 ), '...one row per PAIR, so an odd count leaves a half row rather than dropping a card' );
ok( $cards >= 2, 'sanity: there are cards to pair -- ' . $cards );

// Every card still reaches the markup: pairing must not drop the spare.
ok(
	substr_count( $kit, '<os-card' ) === substr_count( $kit, '</os-card>' ),
	'...and every card opened is closed, so the regroup did not truncate one'
);
echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
