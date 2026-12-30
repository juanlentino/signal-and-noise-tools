<?php
/**
 * Standalone tests for the citation store + adjudicator (wpdb + transport spies).
 * @since plugin v11.27.0
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'SN_CIT_TEST', true );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) { define( 'HOUR_IN_SECONDS', 3600 ); }

if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); } }
if ( ! function_exists( '__' ) ) { function __( $t, $d = '' ) { return $t; } }
if ( ! function_exists( 'home_url' ) ) { function home_url( $p = '' ) { return 'https://juanlentino.com' . $p; } }
if ( ! function_exists( 'add_action' ) ) { function add_action() { return true; } }
function remove_action() { return true; }
if ( ! function_exists( 'wp_strip_all_tags' ) ) { function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $k, $d = false ) { return $GLOBALS['__options'][ $k ] ?? $d; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $k, $v, $a = null ) { $GLOBALS['__options'][ $k ] = $v; return true; } }
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $t ) { return ( $t instanceof WP_Error_Stub ); } }
class WP_Error_Stub {}

// ── the SSRF guard is stubbed so the suite never touches a resolver ──────────
$GLOBALS['__blocked'] = array( 'internal.local', '169.254.169.254' );
if ( ! function_exists( 'sn_ssrf_host_blocked' ) ) {
	function sn_ssrf_host_blocked( $h ) { return in_array( strtolower( (string) $h ), $GLOBALS['__blocked'], true ); }
}

// ── transport spy: a scripted map of url => [code, body, location] ───────────
$GLOBALS['__http']     = array();
$GLOBALS['__requests'] = array();
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['__requests'][] = array( $url, $args );
	if ( ! isset( $GLOBALS['__http'][ $url ] ) ) { return new WP_Error_Stub(); }
	return $GLOBALS['__http'][ $url ];
}
function wp_remote_retrieve_response_code( $r ) { return $r[0] ?? 0; }
function wp_remote_retrieve_body( $r ) { return $r[1] ?? ''; }
function wp_remote_retrieve_header( $r, $h ) { return ( 'location' === $h ) ? ( $r[2] ?? '' ) : ''; }

// ── wpdb spy ─────────────────────────────────────────────────────────────────
class Test_WPDB {
	public $prefix = 'wp_';
	public $inserts = array();
	public $updates = array();
	public $queries = array();
	public $rows    = array();
	public $var     = null;
	public $last_error = '';
	public function prepare( $sql, ...$a ) { return vsprintf( str_replace( array( '%s', '%d' ), array( "'%s'", '%d' ), $sql ), $a ); }
	public $insert_fails = false; // simulate a UNIQUE-key rejection (concurrent insert already landed).
	public function insert( $t, $r ) { $this->inserts[] = array( $t, $r ); return $this->insert_fails ? false : 1; }
	public function update( $t, $r, $w ) { $this->updates[] = array( $t, $r, $w ); return 1; }
	public $query_result = 0; // rows a write statement reports as changed.
	public function query( $s ) { $this->queries[] = $s; return $this->query_result; }
	public $count = null; // what SELECT COUNT(*) answers; null falls back to $var.
	public function get_var( $s ) { $this->queries[] = $s; return false !== stripos( $s, 'COUNT(*)' ) ? ( $this->count ?? $this->var ?? 0 ) : $this->var; }
	public function get_results( $s, $o = 'OBJECT' ) { $this->queries[] = $s; return $this->rows; }
	public function get_charset_collate() { return ''; }
	public $cols = array(); // what SHOW COLUMNS answers.
	public function get_col( $s ) { $this->queries[] = $s; return $this->cols; }

}
$GLOBALS['wpdb'] = new Test_WPDB();

require_once __DIR__ . '/lib/wp-html-api.php'; // core's real HTML API: the code under test reads markup through it.
require __DIR__ . '/../inc/citations-core.php';
require __DIR__ . '/../inc/citations-store.php';
require __DIR__ . '/../inc/citations-verify.php';

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
function reset_db() { $GLOBALS['wpdb']->inserts = array(); $GLOBALS['wpdb']->updates = array(); $GLOBALS['wpdb']->queries = array(); $GLOBALS['wpdb']->var = null; $GLOBALS['wpdb']->rows = array(); $GLOBALS['__requests'] = array(); }
echo "citation graph — store + adjudicator — v11.27.0\n\n";

// ── pair identity ───────────────────────────────────────────────────────────
$a = sn_cit_pair_hash( 'https://Example.com/a', 'https://juanlentino.com/notes/x/' );
$b = sn_cit_pair_hash( 'https://example.com/a/', 'https://juanlentino.com/notes/x' );
ok( $a === $b && '' !== $a, 'the same citation under different spellings is ONE pair' );
ok( sn_cit_pair_hash( 'https://example.com/a', 'https://juanlentino.com/notes/y/' ) !== $a, 'a different target is a different pair' );
ok( sn_cit_pair_hash( 'not-a-url', 'https://juanlentino.com/x' ) === '', 'an unusable source has no pair identity' );

// ── recording a claim ───────────────────────────────────────────────────────
reset_db();
ok( sn_cit_record( 'garbage', 'https://juanlentino.com/notes/x/' ) === 'invalid', 'an unusable claim is refused' );
ok( count( $GLOBALS['wpdb']->inserts ) === 0, 'a refused claim writes NOTHING' );

reset_db();
ok( sn_cit_record( 'https://example.com/post', 'https://juanlentino.com/notes/x/', 42 ) === 'created', 'a usable claim is recorded' );
list( $t, $row ) = $GLOBALS['wpdb']->inserts[0];
ok( $row['tier'] === 'unverified', 'a NEW claim lands as unverified — receiving is not confirming' );
ok( ! array_key_exists( 'last_checked_gmt', $row ), 'the insert leaves last_checked_gmt NULL: never measured is not measured-zero' );
ok( $row['target_post_id'] === 42, 'the resolved post id is stored' );
ok( $row['source_url'] === 'https://example.com/post', 'the stored source is the NORMALISED form' );

reset_db();
$GLOBALS['wpdb']->var = 7; // pretend the pair already exists
ok( sn_cit_record( 'https://example.com/post', 'https://juanlentino.com/notes/x/', 42 ) === 'exists', 'a re-ping does not duplicate' );
ok( count( $GLOBALS['wpdb']->inserts ) === 0, 'a re-ping inserts nothing' );

// ── #1226: concurrent duplicate insert must not report 'created' ───────────
// SELECT-then-INSERT is a TOCTOU race: the SELECT (var) sees nothing (no
// existing row YET), but a concurrent request wins the INSERT first and the
// UNIQUE key on pair_hash rejects THIS insert.
reset_db();
$GLOBALS['wpdb']->var          = null; // the SELECT found nothing
$GLOBALS['wpdb']->insert_fails = true;  // ...but the UNIQUE key rejects the insert
ok( sn_cit_record( 'https://example.com/race', 'https://juanlentino.com/notes/x/', 42 ) === 'exists', 'a race-losing insert reports "exists", never "created"' );
$GLOBALS['wpdb']->insert_fails = false;

// ── the unverified cap: a flood cannot grow the table without bound ────────
reset_db();
$GLOBALS['wpdb']->count = SN_CIT_UNVERIFIED_CAP;
ok( sn_cit_record( 'https://example.com/flood', 'https://juanlentino.com/notes/x/', 42 ) === 'capped', 'at the unverified cap, when no claim gives up its place, a NEW claim is refused as capped' );
ok( count( $GLOBALS['wpdb']->inserts ) === 0, '...and nothing is inserted' );
$GLOBALS['wpdb']->var = 7;
ok( sn_cit_record( 'https://example.com/post', 'https://juanlentino.com/notes/x/', 42 ) === 'exists', '...while a re-ping of a known pair still answers exists' );
reset_db();
$GLOBALS['wpdb']->count = SN_CIT_UNVERIFIED_CAP - 1;
ok( sn_cit_record( 'https://example.com/under', 'https://juanlentino.com/notes/x/', 42 ) === 'created', 'control: one under the cap is still recorded' );
ok( 2000 === SN_CIT_UNVERIFIED_CAP, 'the cap is 2000 unverified rows' );
$GLOBALS['wpdb']->count = null;

// ── verdicts ────────────────────────────────────────────────────────────────
reset_db();
ok( sn_cit_update_verdict( 1, 'not-a-tier' ) === false, 'an undeclared tier cannot be persisted' );
ok( count( $GLOBALS['wpdb']->updates ) === 0, 'a rejected tier writes nothing' );
reset_db();
sn_cit_update_verdict( 1, 'verified', 200, 'A title' );
list( $t2, $set, $where ) = $GLOBALS['wpdb']->updates[0];
ok( $set['tier'] === 'verified' && $where['id'] === 1, 'a declared tier is persisted against the row' );
ok( ! empty( $set['last_checked_gmt'] ), 'writing a verdict stamps the check time' );

// ── adjudication: the ladder end to end ─────────────────────────────────────
$target = 'https://juanlentino.com/notes/x';
$mkrow  = static function ( $src ) use ( $target ) { return (object) array( 'id' => 1, 'source_url' => $src, 'target_url' => $target ); };

reset_db();
$GLOBALS['__http'] = array( 'https://example.com/p' => array( 200, '<a href="https://juanlentino.com/notes/x/">cite</a><link rel="me" href="#">' ) );
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'verified', 'link present + identity on the page = verified' );

reset_db();
$GLOBALS['__http'] = array(
	'https://example.com/p'                       => array( 200, '<a href="https://juanlentino.com/notes/x/">cite</a>' ),
	'https://example.com/.well-known/did.json'    => array( 404, '' ),
);
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'unattributed', 'link present but no identity anywhere = unattributed' );

reset_db();
$GLOBALS['__http'] = array(
	'https://example.com/p'                    => array( 200, '<a href="https://juanlentino.com/notes/x/">cite</a>' ),
	'https://example.com/.well-known/did.json' => array( 200, '{"id":"did:web:example.com"}' ),
);
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'verified', 'an origin did.json supplies the identity the page lacked' );

reset_db();
$GLOBALS['__http'] = array( 'https://example.com/p' => array( 200, '<p>the link is gone</p>' ) );
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'asserted', 'fetched but the link is gone = asserted' );
ok( count( $GLOBALS['__requests'] ) === 1, 'an asserted row does NOT spend a request probing identity' );

reset_db();
$GLOBALS['__http'] = array(); // every fetch errors
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'unverified', 'an unreachable source is unverified, NEVER asserted' );

reset_db();
$GLOBALS['__http'] = array( 'https://example.com/p' => array( 500, '' ) );
ok( sn_cit_verify_row( $mkrow( 'https://example.com/p' ) ) === 'unverified', 'a 500 is a failed read, not a removed link' );

// ── redirects: followed by hand, re-guarded every hop ───────────────────────
reset_db();
$GLOBALS['__http'] = array(
	'https://example.com/old' => array( 301, '', 'https://example.com/new' ),
	'https://example.com/new' => array( 200, '<a href="https://juanlentino.com/notes/x/">c</a><link rel="me" href="#">' ),
);
ok( sn_cit_verify_row( $mkrow( 'https://example.com/old' ) ) === 'verified', 'a redirect to a page that still cites is verified' );
ok( $GLOBALS['__requests'][0][1]['redirection'] === 0, 'the transport is pinned to redirection => 0 — hops are ours to validate' );

reset_db();
$GLOBALS['__http'] = array(
	'https://example.com/old' => array( 301, '', 'https://internal.local/secret' ),
	'https://internal.local/secret' => array( 200, '<a href="https://juanlentino.com/notes/x/">c</a>' ),
);
ok( sn_cit_verify_row( $mkrow( 'https://example.com/old' ) ) === 'unverified', 'a redirect INTO a blocked host is refused, not followed' );
ok( count( $GLOBALS['__requests'] ) === 1, 'the blocked hop was never requested' );

reset_db();
$hops = array();
for ( $i = 0; $i < 8; $i++ ) { $hops[ "https://example.com/h$i" ] = array( 302, '', 'https://example.com/h' . ( $i + 1 ) ); }
$GLOBALS['__http'] = $hops;
ok( sn_cit_verify_row( $mkrow( 'https://example.com/h0' ) ) === 'unverified', 'a redirect loop terminates as unverified rather than spinning' );
ok( count( $GLOBALS['__requests'] ) <= SN_CIT_MAX_HOPS + 1, 'the hop cap is enforced (' . count( $GLOBALS['__requests'] ) . ' requests)' );

reset_db();
$GLOBALS['__http'] = array( 'https://example.com/old' => array( 301, '', '/relative' ) );
ok( sn_cit_verify_row( $mkrow( 'https://example.com/old' ) ) === 'unverified', 'a relative Location is not resolvable and is refused' );

// ── the source is never fetched when the guard blocks it outright ───────────
reset_db();
$GLOBALS['__http'] = array( 'https://internal.local/p' => array( 200, '<a href="https://juanlentino.com/notes/x/">c</a>' ) );
ok( sn_cit_verify_row( $mkrow( 'https://internal.local/p' ) ) === 'unverified', 'a blocked source host is never read' );
ok( count( $GLOBALS['__requests'] ) === 0, 'and no request left the site' );

// ── title extraction ────────────────────────────────────────────────────────
// The shared cases: text that only looks like a title.
$cases = ( require __DIR__ . '/lib/html-identity-title-cases.php' )['title'];
$want_title = array(
	'whitespace and newlines' => 'Hello World',
	'uppercase tag with attributes' => 'Upper & Lower',
	'markup written inside the title' => 'A <b>bold</b> claim', // The regex answered 'A bold claim': it stripped tags from what is text. Every surface escapes the stored title.
	'escaped markup in the title' => 'Using <template> in HTML',
	'a title inside a comment' => 'Real title', // The regex answered 'Old title': it read a comment.
	'a title inside a script' => 'Real title', // The regex answered 'Fake': it read a script as markup.
	'only an SVG title' => 'Icon', // Unchanged, and still not the document's title: the Tag Processor does not track the SVG namespace.
	'entities' => 'a — b c "d" \'e\'', // The regex path left &apos; undecoded (html_entity_decode's HTML 4 table).
	'multibyte text' => 'Señal y ruido: 日本語',
	'unclosed title' => '',
	'no title' => '',
	'empty input' => '',
);
ok( array_keys( $want_title ) === array_keys( $cases ), 'an answer is pinned for every shared title case' );
foreach ( $cases as $name => $html ) {
	$got = sn_cit_extract_title( $html );
	ok( $want_title[ $name ] === $got, "title: $name" . ( $want_title[ $name ] === $got ? '' : ' (got ' . json_encode( $got, JSON_UNESCAPED_UNICODE ) . ')' ) );
}

ok( sn_cit_extract_title( '<title>  Hello   World </title>' ) === 'Hello World', 'the title is trimmed and whitespace-collapsed' );
ok( sn_cit_extract_title( '<title>A &amp; B</title>' ) === 'A & B', 'entities are decoded' );
ok( sn_cit_extract_title( '<p>no title</p>' ) === '', 'a page with no title yields an empty string, not a guess' );

// ── counts name every tier explicitly ───────────────────────────────────────
reset_db();
$GLOBALS['wpdb']->rows = array( (object) array( 'tier' => 'verified', 'n' => 3 ) );
$GLOBALS['wpdb']->var  = 5;
$counts = sn_cit_counts();
foreach ( SN_CIT_TIERS as $tier ) { ok( array_key_exists( $tier, $counts ), "the readout names the $tier tier even at zero" ); }
ok( $counts['verified'] === 3 && $counts['asserted'] === 0, 'measured tiers carry their count; unmeasured ones read an explicit 0' );
ok( $counts['never_checked'] === 5, 'never_checked is reported SEPARATELY from any tier' );

// ── forgetting a claim shown to nobody ───────────────────────────────────────
$mk   = static fn( $id, $tier, $src ) => (object) array( 'id' => $id, 'tier' => $tier, 'source_url' => $src, 'target_url' => 'https://juanlentino.com/notes/x/' );
$list = sn_cit_forgettable( array( $mk( 1, 'verified', 'https://a.example/p' ), $mk( 2, 'unattributed', 'https://b.example/p' ), $mk( 3, 'asserted', 'https://example.com/test' ), $mk( 4, 'unverified', 'https://example.com/other' ), $mk( 0, 'asserted', 'https://noid.example/' ) ) );
ok( array( 3 => 'example.com/test, cites /notes/x/ (asserted)', 4 => 'example.com/other, cites /notes/x/ (unverified)' ) === $list, 'only the tiers shown to nobody are offered, and two pages of one host read apart' );
reset_db();
$GLOBALS['wpdb']->rows = array( $mk( 9, 'asserted', 'https://old.example/z' ) );
ok( array( 9 => 'old.example/z, cites /notes/x/ (asserted)' ) === sn_cit_forgettable_all() && false !== strpos( end( $GLOBALS['wpdb']->queries ), "WHERE tier IN ('asserted', 'unverified')" ) && false === strpos( end( $GLOBALS['wpdb']->queries ), 'LIMIT 100' ), 'the form has its own read of the forgettable tiers, not the 100 listed rows' );
reset_db();
sn_cit_forget( 3 );
ok( "DELETE FROM " . sn_cit_table() . " WHERE id = 3 AND tier IN ('asserted', 'unverified')" === end( $GLOBALS['wpdb']->queries ), 'the tier is in the DELETE itself, so a claim promoted a moment earlier is not removed' );
ok( false === sn_cit_forget( 3 ), 'no row deleted reads false' );
require __DIR__ . '/../inc/admin-post-actions/citations.php';
ok( 'citation_forget_none' === sn_handle_citation_forget( array( 'claim' => '3' ) ) && 'citation_forget_none' === sn_handle_citation_forget( array() ) && 'citation_forget_none' === sn_handle_citation_forget( array( 'claim' => 'x' ) ), 'the handler answers with its flash code; nothing deleted, no claim or a non-number removes nothing' );

// ── owner approval: a citation is public only after the owner says so ───────
echo "\nowner approval\n";
$has = function_exists( 'sn_cit_set_approved' );
$src = (string) file_get_contents( __DIR__ . '/../inc/citations-store.php' );
ok( 1 === preg_match( "/const SN_CIT_DB_VERSION\s+= '4';/", $src ), 'the schema version is 4, so the live table runs dbDelta and gains the columns' );
ok( false !== strpos( $src, "approved_tier VARCHAR(20) NOT NULL DEFAULT ''," ), 'the table has an approved_tier column, empty until the owner approves: it holds the tier the owner approved' );
ok( false !== strpos( $src, 'failed_checks SMALLINT UNSIGNED NULL DEFAULT NULL,' ), 'the table has a failed_checks column that is NULL for a row stored before it: not known, so the claim stays' );
ok( false !== strpos( $src, 'approved TINYINT(1) NOT NULL DEFAULT 0,' ), 'the table has an approved column that defaults to 0: a new row and an existing row both start hidden' );
reset_db();
sn_cit_record( 'https://example.com/new', 'https://juanlentino.com/notes/x/', 42 );
ok( ! array_key_exists( 'approved', $GLOBALS['wpdb']->inserts[0][1] ), 'a recorded claim does not set approved: the column default (0) stands' );
reset_db();
sn_cit_for_post( 42, true );
ok( "SELECT * FROM " . sn_cit_table() . " WHERE target_post_id = 42 AND tier IN ( 'verified', 'unattributed' ) AND approved = 1 AND approved_tier = tier ORDER BY first_seen_gmt DESC" === end( $GLOBALS['wpdb']->queries ), 'PINNED: the public query asks for a public tier AND approved = 1 AND approved_tier = tier, so a row is public only while its current tier is the tier the owner approved' );
sn_cit_for_post( 42, false );
ok( false === strpos( end( $GLOBALS['wpdb']->queries ), 'approved' ) && false === strpos( end( $GLOBALS['wpdb']->queries ), 'tier IN' ), 'the owner read still returns every row of the note' );
reset_db();
sn_cit_update_verdict( 1, 'asserted', 200, 'T' );
ok( array( 'tier', 'last_status', 'source_title', 'last_checked_gmt' ) === array_keys( $GLOBALS['wpdb']->updates[0][1] ), 'a verdict writes its four columns and neither approval column' );
reset_db();
ok( $has && false === sn_cit_set_approved( 0, true ) && false === sn_cit_set_approved( -3, false ) && array() === $GLOBALS['wpdb']->queries, 'set_approved refuses an id below 1 and runs no statement' );
reset_db();
$GLOBALS['wpdb']->query_result = 1;
ok( $has && true === sn_cit_set_approved( 7, true ) && "UPDATE " . sn_cit_table() . " SET approved = 1, approved_tier = tier WHERE id = 7 AND tier IN ('verified', 'unattributed')" === end( $GLOBALS['wpdb']->queries ), 'approving is ONE UPDATE that takes approved_tier from the tier column and carries the public tiers in its WHERE' );
ok( $has && true === sn_cit_set_approved( 7, false ) && "UPDATE " . sn_cit_table() . " SET approved = 0, approved_tier = '' WHERE id = 7" === end( $GLOBALS['wpdb']->queries ), 'hiding is allowed on any tier and clears the approved tier' );
$GLOBALS['wpdb']->query_result = 0;
ok( $has && false === sn_cit_set_approved( 7, true ), 'no row changed (a non-public tier, a missing row) reads false' );
ok( $has && 0 === preg_match( "/'approved(_tier)?'\s*=>/", $src ), 'no array-style write in the store names an approval column: set_approved is their only writer' );
reset_db();
$GLOBALS['wpdb']->var = 4;
$counts = sn_cit_counts();
ok( 4 === ( $counts['waiting'] ?? null ) && false !== strpos( end( $GLOBALS['wpdb']->queries ), "tier IN ('verified', 'unattributed') AND NOT ( approved = 1 AND approved_tier = tier )" ), 'waiting counts the public-tier citations not approved for their current tier' );

// The version is recorded only once the columns are really there, so a column
// add that did not land is tried again on the next request.
echo "\ninstall records the version only when the columns exist\n";
$GLOBALS['__dbdelta'] = 0;
function dbDelta( $sql ) { $GLOBALS['__dbdelta']++; return array(); }
$guarded = false !== strpos( $src, "function_exists( 'dbDelta' )" );
reset_db(); $GLOBALS['__options'] = array( SN_CIT_DB_VERSION_OPT => '1' );
$GLOBALS['wpdb']->cols = array( 'id', 'tier', 'approved' );
if ( $guarded ) { sn_cit_install(); }
ok( $guarded && 1 === $GLOBALS['__dbdelta'] && '1' === $GLOBALS['__options'][ SN_CIT_DB_VERSION_OPT ], 'approved_tier absent after dbDelta: the version is NOT recorded' );
if ( $guarded ) { sn_cit_maybe_install(); }
ok( $guarded && 2 === $GLOBALS['__dbdelta'], '...so the next request runs the install again' );
$GLOBALS['wpdb']->cols = array( 'id', 'tier', 'approved', 'approved_tier' );
if ( $guarded ) { sn_cit_maybe_install(); }
ok( $guarded && 3 === $GLOBALS['__dbdelta'] && '1' === $GLOBALS['__options'][ SN_CIT_DB_VERSION_OPT ], '...and the same while failed_checks is absent' );
$GLOBALS['wpdb']->cols[] = 'failed_checks';
if ( $guarded ) { sn_cit_maybe_install(); }
ok( $guarded && SN_CIT_DB_VERSION === $GLOBALS['__options'][ SN_CIT_DB_VERSION_OPT ] && false !== strpos( end( $GLOBALS['wpdb']->queries ), 'SHOW COLUMNS FROM ' . sn_cit_table() ), 'every column present: the version is recorded, read from SHOW COLUMNS' );
$n = $GLOBALS['__dbdelta']; $q = count( $GLOBALS['wpdb']->queries );
if ( $guarded ) { sn_cit_maybe_install(); }
ok( $guarded && $n === $GLOBALS['__dbdelta'] && $q === count( $GLOBALS['wpdb']->queries ), 'a current version costs init no query at all' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
