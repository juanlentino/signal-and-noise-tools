<?php
/**
 * Native window leaf: Tools → Citations (apps/sn-dashboard/parts/leaves/tools-citations.php).
 *
 * A pure readout leaf — no forms, no sn_action. The oracle is the classic leaf
 * (inc/citations-admin.php, `sn_admin_render_citations_section()`): the same
 * glance hero (one card per tier, every tier printed even at zero), the same
 * three-way summary sentence, the same inbox address, the same folded legend,
 * and the same up-to-100-row claims table, painted from the kit instead of
 * wp-admin markup.
 *
 * Run: php tests/os-leaf-tools-citations.php
 */
require_once __DIR__ . '/lib/os-leaf-harness.php';

// ── A minimal $wpdb stand-in: get_results() answers either the counts query
// or the claims query by sniffing the SQL, and honors the claims query's LIMIT;
// get_var() answers the never-checked count.
class SNT_Citations_Test_WPDB {
	public $prefix = 'wp_';
	public $counts_rows = array();
	public $claim_rows  = array();
	public $never       = 0;

	public function get_results( $sql ) {
		if ( false !== strpos( $sql, 'GROUP BY tier' ) ) {
			return $this->counts_rows;
		}
		if ( false !== strpos( $sql, 'ORDER BY first_seen_gmt' ) ) {
			return array_slice( $this->claim_rows, 0, (int) substr( $sql, strpos( $sql, 'LIMIT ' ) + 6 ) );
		}
		return array();
	}

	public function prepare( $sql, ...$args ) {
		return vsprintf( $sql, $args );
	}

	public function get_var( $sql ) {
		if ( false !== strpos( $sql, 'IS NULL' ) ) {
			return $this->never;
		}
		return 0;
	}
}

/** @param string $tier @param int $n @return object */
function snt_cit_test_count_row( $tier, $n ) {
	return (object) array( 'tier' => $tier, 'n' => $n );
}

/**
 * @param array<string,mixed> $fields
 * @return object
 */
function snt_cit_test_claim_row( array $fields ) {
	$defaults = array(
		'tier'             => 'verified',
		'source_url'       => 'https://example.org/post',
		'source_title'     => '',
		'target_url'       => 'https://example.test/notes/hello',
		'target_post_id'   => 0,
		'first_seen_gmt'   => '2026-09-01 00:00:00',
		'last_checked_gmt' => '2026-09-02 00:00:00',
		'last_status'      => 200,
	);
	return (object) array_merge( $defaults, $fields );
}

$GLOBALS['__titles'] = array();
if ( ! function_exists( 'get_the_title' ) ) {
	function get_the_title( $post_id = 0 ) { return $GLOBALS['__titles'][ (int) $post_id ] ?? ''; }
}
if ( ! function_exists( 'rest_url' ) ) {
	function rest_url( $path = '' ) { return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
}

global $wpdb;
$wpdb = new SNT_Citations_Test_WPDB();

require SNT_PATH . 'inc/citations-core.php';
require SNT_PATH . 'inc/citations-store.php';
require SNT_PATH . 'inc/citations-endpoint.php';
require SNT_PATH . 'inc/admin-glance.php';
require SNT_PATH . 'inc/citations-admin.php';
require SNT_PATH . 'apps/sn-dashboard/parts/leaves/tools-citations.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }

ok( isset( \SignalNoise\OpenStationHost\Dashboard\painters()['tools/citations'] ), 'the painter is registered under tools/citations' );

// ── State 1: empty — no counts, no rows.
$wpdb->counts_rows = array();
$wpdb->claim_rows  = array();
$wpdb->never       = 0;
$classic = snt_leaf_classic_html( 'sn_admin_render_citations_section' );
$kit     = snt_leaf_paint( 'tools', 'citations' );
ok( '' !== $kit, 'the kit leaf paints' );
ok( snt_leaf_names( $classic ) === snt_leaf_names( $kit ) && array() === snt_leaf_names( $kit ), 'no field names in either (a readout leaf): ' . implode( ',', snt_leaf_names( $kit ) ) );
ok( snt_leaf_actions( $classic ) === snt_leaf_actions( $kit ) && array() === snt_leaf_actions( $kit ), 'no sn_action in either' );
ok( array() === snt_leaf_classic_markers( $kit ), 'no wp-admin markup: ' . implode( ',', snt_leaf_classic_markers( $kit ) ) );
ok( false !== strpos( $classic, 'No citations recorded' ) && false !== strpos( $kit, 'No citations recorded' ), 'empty state: both say "No citations recorded"' );
ok( false !== strpos( $kit, 'Nothing to list.' ), 'empty state: the no-rows sentence is printed' );
$rule = static fn( $html ) => preg_match( '/A webmention is a claim.*added this rule\./s', html_entity_decode( $html, ENT_QUOTES ), $m ) ? $m[0] : '';
ok( $rule( $classic ) === $rule( $kit ) && false !== strpos( $rule( $kit ), 'When the inbox is full, a new claim takes the place of the one checked longest ago whose page could not be read or, when there is none, of the one that has waited longest for its first check; a claim keeps its place for the hour after it came in or was checked.' ), 'both say in the same words when a claim leaves, and what a full inbox does' );
foreach ( SN_CIT_TIERS as $tier ) {
	ok( false !== strpos( $kit, '<os-stat value="0" label="' . $tier . '"' ), "empty state: the $tier glance card reads 0" );
}
ok( array() === snt_leaf_folds( $kit ) && false !== strpos( $kit, 'heading="What the tiers mean"' ), 'empty state: no fold, and the tier key is still painted' );

// ── State 2: a rich fixture — mixed tiers, a never-checked row, a cited post,
// a bare URL with no title, an HTTP failure (0), and exactly 100 rows (the cap notice).
$wpdb->counts_rows = array(
	snt_cit_test_count_row( 'verified', 3 ),
	snt_cit_test_count_row( 'unattributed', 1 ),
	snt_cit_test_count_row( 'asserted', 2 ),
	snt_cit_test_count_row( 'unverified', 4 ),
);
$wpdb->never = 2;
$GLOBALS['__titles'][ 77 ] = 'Two kinds of provenance';
$rows = array(
	snt_cit_test_claim_row( array(
		'tier'             => 'verified',
		'source_url'       => 'https://blog.example/2026/post',
		'source_title'     => 'A Blog Post',
		'target_url'       => 'https://example.test/notes/prov',
		'target_post_id'   => 77,
		'first_seen_gmt'   => '2026-08-01 00:00:00',
		'last_checked_gmt' => '2026-09-01 00:00:00',
		'last_status'      => 200,
	) ),
	snt_cit_test_claim_row( array(
		'tier'             => 'asserted',
		'source_url'       => 'https://gone.example/x',
		'source_title'     => '',
		'target_url'       => 'https://example.test/notes/prov',
		'target_post_id'   => 77,
		'first_seen_gmt'   => '2026-07-01 00:00:00',
		'last_checked_gmt' => '2026-09-02 00:00:00',
		'last_status'      => 404,
	) ),
	snt_cit_test_claim_row( array(
		'tier'             => 'unverified',
		'source_url'       => 'https://unreachable.example/y',
		'source_title'     => '',
		'target_url'       => 'https://example.test/notes/other',
		'target_post_id'   => 0,
		'first_seen_gmt'   => '2026-09-03 00:00:00',
		'last_checked_gmt' => null,
		'last_status'      => 0,
	) ),
);
foreach ( $rows as $i => $r ) {
	$r->id = $i + 1; // 1 verified, 2 asserted, 3 unverified; the fillers carry no id.
}
for ( $i = count( $rows ); $i < 100; $i++ ) {
	$rows[] = snt_cit_test_claim_row( array( 'source_url' => 'https://filler.example/' . $i ) );
}
$wpdb->claim_rows = $rows;

$classic = snt_leaf_classic_html( 'sn_admin_render_citations_section' );
$kit     = snt_leaf_paint( 'tools', 'citations' );

ok( snt_leaf_names( $classic ) === snt_leaf_names( $kit ) && array( 'approved', 'claim' ) === snt_leaf_names( $kit ), 'rich fixture: two fields in both, the claim and the owner\'s choice to show it: ' . implode( ',', snt_leaf_names( $classic ) ) . ' / ' . implode( ',', snt_leaf_names( $kit ) ) );
ok( snt_leaf_actions( $classic ) === snt_leaf_actions( $kit ) && array( 'citation_approval', 'citation_forget' ) === snt_leaf_actions( $kit ), 'rich fixture: two actions in both, citation_approval and citation_forget: ' . implode( ',', snt_leaf_actions( $classic ) ) . ' / ' . implode( ',', snt_leaf_actions( $kit ) ) );
ok( false !== strpos( $classic, 'aria-describedby="sn-cit-forget-hint"' ) && false !== strpos( $classic, 'id="sn-cit-forget-hint"' ) && 1 === preg_match( '/<os-select[^>]*name="claim"[^>]*>|name="claim"[^>]*hint=/s', $kit ) && false !== strpos( $kit, 'Only asserted and unverified claims can be forgotten.' ), 'the forget hint is tied to its select on both forms (aria-describedby; the kit field\'s own hint)' );
foreach ( array( 'classic' => $classic, 'kit' => $kit ) as $which => $html ) {
	ok( false !== strpos( $html, 'gone.example/x, cites /notes/prov (asserted)' ) && false !== strpos( $html, 'unreachable.example/y, cites /notes/other (unverified)' ) && false === strpos( $html, 'blog.example/2026/post, cites' ), "$which: the form offers the two claims shown to nobody and never the verified one" );
}
// 2026-10-12: nothing is preselected and the field is required on both: the
// newest forgettable claim was preselected and the confirm cannot name it.
ok( 1 === preg_match( '/<os-field-row[^>]*label="Forget a claim"[^>]*required[^>]*>\s*<os-select[^>]*value=""[^>]*placeholder="Choose a claim"/', $kit ), 'kit: the forget picker starts empty on "Choose a claim" and is required' );
// 2026-10-12 live check: `required` on the row alone enforced nothing. os-form
// validates `[name][required]` hosts, and os-field-row (OpenStation 1.1.13)
// mirrors `required` only onto a light-DOM input/select/[os-field-control],
// which <os-select> is not. The control itself carries it, for every type.
ok( 1 === preg_match( '/<os-select name="claim"[^>]*\brequired\b[^>]*>/', $kit ), 'kit: the os-select itself carries required, the attribute os-form validates' );
ok( 1 === preg_match( '/<os-text-field[^>]*\brequired\b/', \snt_kit_field( 'text', 'x', 'X', '', array( 'required' => true ) ) ) && 0 === preg_match( '/<os-text-field[^>]*\brequired\b/', \snt_kit_field( 'text', 'x', 'X' ) ), 'snt_kit_field: any control asked to be required carries it, and only then' );
ok( 1 === preg_match( '/<select name="claim" required[^>]*>\s*<option value="" disabled selected>Choose a claim<\/option>/', $classic ), 'classic: the same, a disabled empty first option on a required select' );
ok( array() === snt_leaf_classic_markers( $kit ), 'rich fixture: no wp-admin markup: ' . implode( ',', snt_leaf_classic_markers( $kit ) ) );

ok( false !== strpos( $kit, '<os-stat value="3" label="verified"' ), 'rich fixture: verified glance card reads 3' );
ok( false !== strpos( $kit, '<os-stat value="1" label="unattributed"' ), 'rich fixture: unattributed glance card reads 1' );
ok( false !== strpos( $kit, '<os-stat value="2" label="asserted"' ) && false !== strpos( $kit, 'evidence gone' ), 'rich fixture: asserted glance card reads 2 and carries the "evidence gone" note' );
ok( false !== strpos( $kit, '<os-stat value="4" label="unverified"' ) && false !== strpos( $kit, '2 never checked' ), 'rich fixture: unverified glance card reads 4 and carries the "2 never checked" note' );

ok( false !== strpos( $kit, '10 claims: 3 verified' ), 'rich fixture: the summary sentence states the total and per-tier breakdown' );
ok( false !== strpos( $kit, '2 have never been checked' ), 'rich fixture: the summary sentence states the never-checked count' );
ok( false !== strpos( $kit, 'https://example.test/wp-json/signal-noise/v1/webmention' ), 'rich fixture: the public inbox URL is printed' );
// 2026-10-11 (owner rule, no folds): the legend is reference material, open,
// a facts list in its own small section right under the tiles it keys.
ok( array() === snt_leaf_folds( $kit ), 'rich fixture: no fold: ' . implode( ',', snt_leaf_folds( $kit ) ) );
$cit_key   = strpos( $kit, '<os-section heading="What the tiers mean" stack><os-facts class="snt-kv">' );
$cit_tiles = strrpos( $kit, '<os-stat ' );
$cit_main  = strpos( $kit, '<os-section heading="Citations"' );
ok( false !== $cit_key && false !== $cit_tiles && false !== $cit_main && $cit_tiles < $cit_key && $cit_key < $cit_main, 'rich fixture: the tier key is an open facts section between the tiles and the claims' );
foreach ( SN_CIT_TIERS as $tier ) {
	ok( false !== strpos( $kit, '<os-fact label="' . $tier . '"><span class="snt-kv__v">' . sn_cit_tier_sentence( $tier ) . '</span></os-fact>' ), "rich fixture: the key states $tier's sentence against its tier" );
}

ok( false !== strpos( $kit, 'A Blog Post (blog.example)' ) || ( false !== strpos( $kit, 'A Blog Post' ) && false !== strpos( $kit, 'blog.example' ) ), 'rich fixture: a titled source carries its host' );
ok( false !== strpos( $kit, 'Two kinds of provenance' ) && false !== strpos( $kit, '/notes/prov' ), 'rich fixture: a cited post carries its title and path' );
ok( false !== strpos( $kit, 'gone.example' ), 'rich fixture: a source with no title falls back to its host' );
ok( false !== strpos( $kit, '/notes/other' ), 'rich fixture: an uncited target falls back to its bare path' );
// 17.9.0 (#1624): an os-table again; HTTP is a plain cell in its data.
$cit_table = snt_leaf_tables( $kit )[0] ?? array( 'columns' => array(), 'data' => array() );
$cit_http  = array_column( $cit_table['data'], 'http' );
ok( in_array( '404', $cit_http, true ), 'rich fixture: the 404 status is printed in the HTTP field' );
ok( in_array( 'No response', $cit_http, true ) && ! in_array( '0', $cit_http, true ) && ! in_array( '—', $cit_http, true ), 'rich fixture: the zero-status row says "No response" in words, not "0" or a dash a screen reader skips' );
ok( array( 'Tier', 'Source', 'Cites', 'First seen', 'Last checked', 'HTTP', 'On the note' ) === array_column( $cit_table['columns'], 'label' ) && false === strpos( $kit, '<os-card compact' ) && false !== strpos( $kit, ' stack-on-phone' ), '#1624: the classic table\'s seven columns as one os-table, not a card per claim; stacks on a phone' );
// Owner approval: the verified row (id 1) waits; both surfaces say so in words
// and offer the same choice. The native button sits under the table, as on
// Your devices: a whole os-form is not a slot-cell control.
$cit_states = array_column( $cit_table['data'], 'note' );
ok( 'Waiting for you' === ( $cit_states[0] ?? '' ) && 'Not shown' === ( $cit_states[1] ?? '' ) && 'Not shown' === ( $cit_states[2] ?? '' ), 'kit: each row states in words whether it is on the note' );
ok( 1 === substr_count( $kit, 'value="sn_citation_approval"' ) && 1 === substr_count( $classic, 'value="sn_citation_approval"' ), 'one approval form on each surface: only the row with an id and a public tier has a choice' );
ok( false !== strpos( $kit, 'submit-label="Show on the note: blog.example/2026/post"' ) && 1 === preg_match( '/<os-form[^>]*snt-form--inline[^>]*>(?:(?!<\/os-form>).)*name="claim" value="1"(?:(?!<\/os-form>).)*name="approved" value="1"/s', $kit ), 'kit: the Show button names its source and posts the claim and the choice' );
ok( false !== strpos( $classic, 'aria-label="Show on the note: blog.example/2026/post">Show on the note</button>' ), 'classic: the same button in the row, named with its source' );
ok( false !== strpos( $kit, 'appears under its note after you choose' ) && false !== strpos( $classic, 'appears under its note after you choose' ), 'both intros say a citation appears after the owner chooses to show it' );
ok( false !== strpos( $kit, 'The newest 100 claims are listed' ), 'rich fixture: exactly 100 rows triggers the cap notice' );
// 2026-10-11, never a silent cap: when the tiers count more claims than the
// 100 listed, the cut is counted out loud.
$cit_saved_counts   = $wpdb->counts_rows;
$wpdb->counts_rows  = array( snt_cit_test_count_row( 'verified', 60 ), snt_cit_test_count_row( 'unattributed', 17 ), snt_cit_test_count_row( 'asserted', 40 ), snt_cit_test_count_row( 'unverified', 20 ) );
$kit137             = snt_leaf_paint( 'tools', 'citations' );
ok( false !== strpos( $kit137, '+37 older claims are not listed; the newest 100 are.' ) && false === strpos( $kit137, 'The newest 100 claims are listed' ), '137 claims, 100 listed: the "+37 more" line counts the cut' );
$cl137 = snt_leaf_classic_html( 'sn_admin_render_citations_section' );
ok( false !== strpos( $cl137, '+37 older claims are not listed; the newest 100 are.' ) && false === strpos( $cl137, 'The newest 100 claims are listed' ), '2026-10-12: the classic page counts the same cut in the same words' );
// 2026-10-12: one heading, open on both surfaces (classic was a closed fold, "What the four tiers mean").
ok( false !== strpos( $cl137, '<h3>What the tiers mean</h3>' ) && false === strpos( $cl137, '<details' ) && false === strpos( $cl137, 'four tiers' ) && false === strpos( $cl137, '</strong> —' ), 'classic: the tier key is open under the kit\'s heading, with no em dash' );
$wpdb->counts_rows  = $cit_saved_counts;

// ── Links: every href the classic table offers survives in the kit output
// (os-card + os-link, not a table cell, but the same URLs must be reachable).
preg_match_all( '/href="([^"]+)"/', $classic, $classic_hrefs );
$missing_hrefs = array();
foreach ( array_unique( $classic_hrefs[1] ) as $href ) {
	if ( false === strpos( $kit, $href ) ) {
		$missing_hrefs[] = $href;
	}
}
ok( array() === $missing_hrefs, 'rich fixture: every link the classic table offers survives: missing ' . implode( ',', $missing_hrefs ) );
ok(
	false !== strpos( $kit, 'https://blog.example/2026/post' ) && false !== strpos( $kit, 'https://example.test/notes/prov' ),
	'rich fixture: the source and cited-page URLs are reachable (clickable), not just their host/path text'
);

// ── Escaping: a hostile source title never reaches the markup raw.
$wpdb->claim_rows = array(
	snt_cit_test_claim_row( array( 'source_title' => '"><script>x</script>' ) ),
);
$kit = snt_leaf_paint( 'tools', 'citations' );
ok( false === strpos( $kit, '<script>x</script>' ) && false !== strpos( $kit, 'script' ), 'a hostile source title is escaped (raw <script> never appears)' );
ok( false === strpos( $kit, '<script>' ) && array() === snt_leaf_folds( $kit ), 'no literal <script> tag reaches the markup, and nothing folds' );

// ── Live-shaped preview: a dozen claims across the four tiers.
$wpdb->counts_rows = array(
	snt_cit_test_count_row( 'verified', 5 ),
	snt_cit_test_count_row( 'unattributed', 2 ),
	snt_cit_test_count_row( 'asserted', 3 ),
	snt_cit_test_count_row( 'unverified', 2 ),
);
$wpdb->never       = 1;
$wpdb->claim_rows  = array();
foreach ( array( 'verified', 'verified', 'unverified', 'asserted', 'verified', 'unattributed', 'asserted', 'verified', 'unattributed', 'asserted', 'verified', 'unverified' ) as $i => $tier ) {
	$wpdb->claim_rows[] = snt_cit_test_claim_row( array( 'id' => $i + 1, 'tier' => $tier, 'source_url' => 'https://site' . $i . '.example/post-' . $i, 'source_title' => 'Post ' . $i, 'target_post_id' => 77, 'last_status' => 'unverified' === $tier ? 0 : 200 ) );
}
$kitL = snt_leaf_paint( 'tools', 'citations' );
ok( array() === snt_leaf_folds( $kitL ) && false !== strpos( $kitL, '12 claims: 5 verified' ) && 12 === count( snt_leaf_tables( $kitL )[0]['data'] ?? array() ), 'live-shaped: twelve claims, the key open, no fold' );
snt_leaf_preview( 'tools-citations', $kitL );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
