<?php
/**
 * Tests: the Now, Uses and Workflow forms from an agent on this computer.
 * signal-noise/content-form-status reads them and
 * signal-noise/content-form-apply changes the named parts through the forms'
 * own save. The text of a Workflow row without "Show on page" is in no answer,
 * and a save keeps those rows as they are.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/content-form-apply.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
if ( ! defined( 'ABSPATH' ) ) { define( 'ABSPATH', '/' ); }
define( 'OBJECT', 'OBJECT' );
define( 'SNT_TEST_WITH_BLOCKS_PHP', true );
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }

class WP_Error {
	private $c; private $m; private $d;
	public function __construct( $c = '', $m = '', $d = null ) { $this->c = $c; $this->m = $m; $this->d = $d; }
	public function get_error_code() { return $this->c; }
	public function get_error_message() { return $this->m; }
	public function get_error_data() { return $this->d; }
}
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function apply_filters( $t, $v ) { return $v; }
function add_filter() {}
function add_shortcode() {}
function do_action() {}
$GLOBALS['hooks'] = array();
function add_action( $h, $f ) { $GLOBALS['hooks'][ $h ][] = $f; }
function wp_register_ability( $name, $args ) { $GLOBALS['abilities'][ $name ] = $args; }
function __( $s, $d = null ) { return $s; }
// As core: what is handed to a post or an option write comes slashed or not, and that shows in what is stored.
function wp_slash( $v ) { return is_array( $v ) ? array_map( 'wp_slash', $v ) : ( is_string( $v ) ? addslashes( $v ) : $v ); }
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function sanitize_text_field( $s ) { return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8', false ); }
function esc_attr( $s ) { return esc_html( $s ); }
function esc_url( $s ) { return esc_html( $s ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function wp_strip_all_tags( $s ) { return trim( strip_tags( (string) $s ) ); }
function home_url( $p = '' ) { return 'https://site.example' . $p; }
function get_option( $k, $d = false ) { return $GLOBALS['opt'][ $k ] ?? $d; }
function update_option( $k, $v, $a = null ) { if ( ! empty( $GLOBALS['option_fails'] ) ) { return false; } $GLOBALS['opt'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['opt'][ $k ] ); return true; }
function get_page_by_path( $p, $o = OBJECT, $t = 'page' ) { return $GLOBALS['pages'][ $p ] ?? null; }
function get_post( $id ) { foreach ( $GLOBALS['pages'] as $p ) { if ( $p->ID === (int) $id ) { return $p; } } return null; }
function get_post_status( $id ) { return get_post( $id )->post_status ?? false; }
function get_permalink( $p ) { return home_url( '/' . array_search( is_object( $p ) ? $p : get_post( $p ), $GLOBALS['pages'], true ) . '/' ); }
function wp_update_post( $a, $e = false ) {
	if ( ! empty( $GLOBALS['page_fails'] ) ) { return 0; }
	$a = wp_unslash( $a );
	if ( ! empty( $GLOBALS['page_filtered'] ) ) { $a['post_content'] = str_replace( ' tabindex="0"', '', $a['post_content'] ); } // as kses for a user without unfiltered_html.
	foreach ( $a as $k => $v ) { get_post( $a['ID'] )->$k = $v; }
	$GLOBALS['written'][] = $a['ID'];
	return $a['ID'];
}
function wp_insert_post( $a, $e = false ) {
	$a    = wp_unslash( $a );
	$path = $a['post_name'];
	$GLOBALS['pages'][ $path ] = (object) ( array( 'ID' => 90 ) + $a );
	$GLOBALS['written'][] = 90;
	return 90;
}
function update_post_meta() { return true; }
function delete_post_meta() { return true; }
function sn_cf_purge_urls( $urls ) { $GLOBALS['purged'][] = $urls[0]; return true; }
/** The engine's sentence about the Spanish Page, as the forms get it. */
function sn_note_es_page_line( int $id ): array { return array( 'state' => 'done', 'text' => "The Spanish page is up to date. ($id)", 'url' => 'https://site.example/es/' ); }

require __DIR__ . '/lib/wp-core-blocks.php';
require __DIR__ . '/lib/wp-core-kses.php';
$root = dirname( __DIR__ );
foreach ( array( 'content-surfaces', 'sn-apply/plan-changes', 'generated-page-contract', 'now-page', 'uses-page', 'page-sync-engine', 'workflow-page', 'workflow-page-render', 'admin-post-actions/content', 'admin-post-actions/workflow', 'abilities-content-forms' ) as $file ) { require_once "$root/inc/$file.php"; }

const HIDDEN = '7f3a'; // Every row that stays off the page carries it, so it may be in no answer.
/** The three forms stored, and their Pages written from them. */
function fresh() {
	$GLOBALS['opt'] = array(
		'sn_now_page'      => array( 'raw' => "## Building\n- One thing\n- It's \\ \"two\"\n\n## Reading\n- A book", 'updated' => '2026-12-01' ),
		'sn_uses_page'     => array( 'raw' => "## Desk\n- Lamp | warm\n- Chair", 'updated' => '2026-12-02' ),
		'sn_workflow_page' => sn_workflow_normalize( array(
			'title'         => 'Workflow',
			'dek'           => 'How the work gets done.',
			'sample'        => array( 'label' => 'Sample', 'title' => 'A prompt', 'intro' => 'Read this.', 'body' => "\tone \\ tab\n  \"two\" & [gallery]\n", 'outcome' => '' ),
			'map_heading'   => 'The set',
			'map'           => array(
				array( 'title' => 'Hidden 7f3a \\ "a"', 'line' => 'line 7f3a' ),
				array( 'title' => 'Drafting', 'line' => 'First', 'show' => true ),
				array( 'title' => 'Hidden 7f3a b', 'line' => '', 'show' => false ),
				array( 'title' => 'Editing', 'line' => 'Second', 'show' => true ),
				array( 'title' => 'Hidden 7f3a c', 'line' => 'it\'s 7f3a', 'show' => 'true' ),
			),
			'rules_heading' => 'Rules',
			'rules'         => array( array( 'rule' => 'Read twice', 'explanation' => "Once.\nThen again." ) ),
			'proof_heading' => 'Proof',
			'proof'         => array(
				array( 'title' => 'Index', 'url' => '/maturity/', 'line' => 'A list', 'show' => true ),
				array( 'title' => 'Plain 7f3a', 'url' => 'http://site.example/7f3a', 'line' => '', 'show' => true ),
				array( 'title' => '', 'url' => '/7f3a/', 'line' => 'no title 7f3a', 'show' => true ),
				array( 'title' => 'Off 7f3a', 'url' => '/7f3a/', 'line' => '' ),
			),
		), false ),
	);
	$page = static fn( $id, $body ) => (object) array( 'ID' => $id, 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'A page', 'post_content' => $body, 'post_excerpt' => 'Words.', 'post_date_gmt' => '2026-01-01 10:00:00' );
	$GLOBALS['pages'] = array(
		'now'        => $page( 10, sn_now_build_body( sn_now_page_sections() ) ),
		'about/uses' => $page( 11, sn_uses_dossier_html( sn_uses_parse_groups( $GLOBALS['opt']['sn_uses_page']['raw'] ) ) ),
		'workflow'   => $page( 12, sn_workflow_page_html( sn_workflow_public_data() ) ),
	);
	$GLOBALS['written'] = $GLOBALS['purged'] = array();
	$GLOBALS['page_fails'] = $GLOBALS['page_filtered'] = $GLOBALS['option_fails'] = false;
}
/** One call of the write, with the fingerprint of now unless another is given. Every answer is kept for the search for hidden text. */
function change( $form, array $changes, $dry = false, $fingerprint = null ) {
	return $GLOBALS['said'][] = snt_content_form_apply( array( 'form' => $form, 'fingerprint' => $fingerprint ?? snt_content_form_fingerprint( $form ), 'changes' => $changes, 'dry_run' => $dry ) );
}
$state = static fn() => serialize( array( $GLOBALS['opt'], $GLOBALS['pages'] ) );
$rows  = static fn( $list ) => $GLOBALS['opt']['sn_workflow_page'][ $list ];
$off   = static fn( $list ) => array_values( array_filter( $rows( $list ), static fn( $r ) => str_contains( implode( ' ', $r ), HIDDEN ) ) );
fresh();

echo "Group: reading\n";
$all   = snt_content_form_status( array() );
$parts = array_map( static fn( $f ) => $f['parts'], $all['forms'] );
ok( array( 'now', 'uses', 'workflow' ) === array_keys( $all['forms'] ) && array( 'workflow' ) === array_keys( snt_content_form_status( array( 'form' => 'workflow' ) )['forms'] ), 'the three forms, or the one that is asked for' );
ok( array( 'groups' => array( array( 'label' => 'Building', 'items' => array( 'One thing', 'It\'s \\ "two"' ) ), array( 'label' => 'Reading', 'items' => array( 'A book' ) ) ) ) === $parts['now'], 'now: its sections with their items' );
ok( array( 'groups' => array( array( 'label' => 'Desk', 'items' => array( array( 'name' => 'Lamp', 'note' => 'warm' ), array( 'name' => 'Chair', 'note' => '' ) ) ) ) ) === $parts['uses'], 'uses: its groups with name and note' );
ok( array( array( 'title' => 'Drafting', 'line' => 'First' ), array( 'title' => 'Editing', 'line' => 'Second' ) ) === $parts['workflow']['map'] && array( array( 'title' => 'Index', 'url' => '/maturity/', 'line' => 'A list' ) ) === $parts['workflow']['proof'], 'workflow: only the rows that are on the page, a proof link as it is written in the form' );
ok( array( 'map' => 3, 'proof' => 3 ) === $all['forms']['workflow']['hidden_rows'] && ! isset( $all['forms']['now']['hidden_rows'] ), '...and how many are not: a shown proof row whose link or title keeps it off the page counts' );
$pub = sn_workflow_public_data();
ok( count( $pub['map'] ) === count( $parts['workflow']['map'] ) && count( $pub['proof'] ) === count( $parts['workflow']['proof'] ) && array_column( $pub['proof'], 'title' ) === array_column( $parts['workflow']['proof'], 'title' ), 'the rows are the ones sn_workflow_public_data() lets through' );
ok( "\tone \\ tab\n  \"two\" & [gallery]\n" === $parts['workflow']['sample']['body'], 'the sample body is given as it is stored' );
ok( array( 'id' => 11, 'status' => 'publish', 'url' => 'https://site.example/about/uses/', 'matches_form' => true ) === $all['forms']['uses']['page'] && array( 'state' => 'done', 'text' => 'The Spanish page is up to date. (11)', 'url' => 'https://site.example/es/' ) === $all['forms']['uses']['spanish'], 'the Page and the line about its Spanish one' );
ok( is_wp_error( snt_content_form_status( array( 'form' => 'resume' ) ) ), 'a form that is not one of the three is refused' );
$GLOBALS['said'][] = $all;
$one = snt_content_form_fingerprint( 'workflow' );
$GLOBALS['opt']['sn_workflow_page']['map'][0]['line'] .= ' more';
ok( $one !== snt_content_form_fingerprint( 'workflow' ) && 64 === strlen( $one ), 'the fingerprint covers the hidden rows' );
$GLOBALS['opt'] = array(); $GLOBALS['pages'] = array();
$none = snt_content_form_status( array() )['forms'];
ok( array( 'groups' => array() ) === $none['now']['parts'] && array( 'id' => 0, 'status' => '', 'url' => '', 'matches_form' => false ) === $none['now']['page'] && null === $none['now']['spanish'] && array( 'map' => 0, 'proof' => 0 ) === $none['workflow']['hidden_rows'] && 3 === count( array_unique( array_column( $none, 'fingerprint' ) ) ), 'nothing stored and no Page: empty parts, and each form still has its own fingerprint' );

echo "\nGroup: what was read can be sent back\n";
foreach ( $parts as $form => $read ) {
	fresh();
	$was = $state();
	foreach ( array( true, false ) as $dry ) {
		$r = change( $form, $read, $dry );
		ok( ! is_wp_error( $r ) && array() === $r['changed'] && $was === $state(), "$form: the same parts change nothing" . ( $dry ? ', dry run' : '' ) );
	}
}

echo "\nGroup: a change\n";
$edits = array(
	'now'      => array( array( 'groups' => array( array( 'label' => 'Building', 'items' => array( 'C:\\new "one"', '- it\'s ## fine' ) ) ) ), array( 'groups' ), 'now', 'C:\\new &quot;one&quot;' ),
	'uses'     => array( array( 'groups' => array( array( 'label' => 'Desk', 'items' => array( array( 'name' => 'Pen', 'note' => 'a | b' ), array( 'name' => 'Ink' ) ) ) ) ), array( 'groups' ), 'about/uses', 'Pen' ),
	'workflow' => array( array( 'title' => 'How I work', 'sample' => array( 'intro' => 'Read \\ this.' ), 'rules_heading' => 'Rules' ), array( 'title', 'sample.intro' ), 'workflow', 'Read \\ this.' ),
);
foreach ( $edits as $form => list( $send, $names, $path, $words ) ) {
	fresh();
	$was   = $state();
	$print = snt_content_form_fingerprint( $form );
	$dry   = change( $form, $send, true );
	ok( true === $dry['dry_run'] && $form === $dry['form'] && $names === $dry['changed'] && $print === $dry['fingerprint'] && $was === $state(), "$form: a dry run names the parts that would change and stores nothing" );
	ok( true === snt_content_form_apply( array( 'form' => $form, 'fingerprint' => $print, 'changes' => $send ) )['dry_run'], '...and it is a dry run unless told otherwise' );
	$now  = change( $form, $send, false, $print );
	$read = snt_content_form_status( array( 'form' => $form ) )['forms'][ $form ];
	ok( ! is_wp_error( $now ) && false === $now['dry_run'] && $names === $now['changed'] && $read['fingerprint'] === $now['fingerprint'] && $print !== $now['fingerprint'], "$form: the write says the same parts, and the fingerprint for the next one" );
	$want = $parts[ $form ];
	foreach ( $send as $part => $value ) { $want[ $part ] = 'sample' === $part ? array_replace( $want['sample'], $value ) : $value; }
	if ( 'uses' === $form ) { $want['groups'][0]['items'][1]['note'] = ''; }
	ok( $want === $read['parts'], '...the named parts hold what was sent, every other one what it held' );
	ok( str_contains( $GLOBALS['pages'][ $path ]->post_content, $words ) && true === $now['page']['matches_form'] && array( "https://site.example/$path" ) === $GLOBALS['purged'], '...the Page is written from the form and purged' );
	ok( 'done' === $now['spanish']['state'], '...and the answer has the line about the Spanish Page' );
	$r = change( $form, $send, false, $print );
	ok( is_wp_error( $r ) && 409 === $r->get_error_data()['status'] && 'snt_content_form_stale' === $r->get_error_code(), '...so the fingerprint from before is refused with a 409' );
}

echo "\nGroup: the rows that stay off the page\n";
foreach ( array(
	'another title'        => array( 'title' => 'How I work' ),
	'the rows in turn'     => array( 'map' => array_reverse( $parts['workflow']['map'] ) ),
	'one row fewer'        => array( 'map' => array( $parts['workflow']['map'][0] ), 'proof' => array() ),
	'one row more'         => array( 'map' => array_merge( $parts['workflow']['map'], array( array( 'title' => 'New', 'line' => 'Third' ) ) ), 'proof' => array( array( 'title' => 'One', 'url' => '/a/' ), array( 'title' => 'Two', 'url' => 'https://site.example/b/' ) ) ),
	'no row at all'        => array( 'map' => array() ),
) as $what => $send ) {
	fresh();
	$had = array( $off( 'map' ), $off( 'proof' ) );
	$dry = change( 'workflow', $send, true );
	$r   = change( 'workflow', $send );
	ok( ! is_wp_error( $r ) && 3 === count( $had[0] ) && 3 === count( $had[1] ) && $had === array( $off( 'map' ), $off( 'proof' ) ), "$what: every hidden row is stored as it was" );
	ok( ! str_contains( $GLOBALS['pages']['workflow']->post_content, HIDDEN ) && array_column( $send['map'] ?? $parts['workflow']['map'], 'title' ) === array_column( sn_workflow_public_data()['map'], 'title' ), '...and the page shows the rows that were sent, no others' );
}
fresh();
change( 'workflow', array( 'map' => array( array( 'title' => 'X', 'line' => '' ), array( 'title' => 'Y', 'line' => '' ), array( 'title' => 'Z', 'line' => '' ) ) ) );
ok( array( 'Hidden 7f3a \\ "a"', 'X', 'Hidden 7f3a b', 'Y', 'Hidden 7f3a c', 'Z' ) === array_column( $rows( 'map' ), 'title' ), 'each hidden row keeps its place among the others, and a new row goes last' );

echo "\nGroup: refused, in the dry run and in the write\n";
$timed = '<!-- wp:signal-noise/scheduled {"from":"2030-01-01T00:00"} --><p>Soon.</p><!-- /wp:signal-noise/scheduled -->';
$now_g = static fn( $label, ...$items ) => array( 'groups' => array( array( 'label' => $label, 'items' => $items ) ) );
foreach ( array(
	'no fingerprint'                               => array( 'now', $now_g( 'A', 'b' ), 'snt_content_form_input', 422, 'fingerprint', array( 'fingerprint' => '' ) ),
	'a form that is not one of the three'          => array( 'resume', array( 'title' => 'x' ), 'snt_content_form_input', 422, 'now, uses, workflow', array( 'fingerprint' => 'x' ) ),
	'no part named'                                => array( 'now', array(), 'snt_content_form_input', 422, 'changes' ),
	'a fingerprint of another form'                => array( 'now', $now_g( 'A', 'b' ), 'snt_content_form_stale', 409, 'content-form-status', array( 'fingerprint' => 'uses' ) ),
	'a part the form does not have'                => array( 'now', array( 'title' => 'x' ), 'snt_content_form_refused', 422, 'groups' ),
	'a part of the sample that is not one'         => array( 'workflow', array( 'sample' => array( 'color' => 'x' ) ), 'snt_content_form_refused', 422, 'label, title, intro, body, outcome' ),
	'a row with show, to hide it'                  => array( 'workflow', array( 'map' => array( array( 'title' => 'Drafting', 'line' => 'First', 'show' => false ) ) ), 'snt_content_form_refused', 422, 'title, line' ),
	'a row with show, to show it'                  => array( 'workflow', array( 'proof' => array( array( 'title' => 'x', 'url' => '/x/', 'show' => true ) ) ), 'snt_content_form_refused', 422, 'title, url, line' ),
	'a list that is one row'                       => array( 'workflow', array( 'map' => array( 'title' => 'x', 'line' => 'y' ) ), 'snt_content_form_refused', 422, 'a list' ),
	'a number for a text'                          => array( 'workflow', array( 'title' => 7 ), 'snt_content_form_refused', 422, 'text' ),
	'a text for the sample'                        => array( 'workflow', array( 'sample' => 'x' ), 'snt_content_form_refused', 422, 'sample' ),
	'an item that is not a text'                   => array( 'now', $now_g( 'A', array( 'b' ) ), 'snt_content_form_refused', 422, 'groups[0].items[0]' ),
	'a label with no items'                        => array( 'now', $now_g( 'A' ), 'snt_content_form_refused', 422, 'needs at least one item' ),
	'items with no label'                          => array( 'uses', $now_g( '', array( 'name' => 'x' ) ), 'snt_content_form_refused', 422, 'label' ),
	'a note with no name'                          => array( 'uses', $now_g( 'A', array( 'note' => 'x' ) ), 'snt_content_form_refused', 422, 'name' ),
	'a blank item'                                 => array( 'now', $now_g( 'A', 'b', '' ), 'snt_content_form_refused', 422, 'groups' ),
	'a tag'                                        => array( 'now', $now_g( 'A', 'b <em>c</em>' ), 'snt_content_form_refused', 422, 'groups' ),
	'an item of two lines'                         => array( 'now', $now_g( 'A', "b\nc" ), 'snt_content_form_refused', 422, 'groups' ),
	'a | in a name'                                => array( 'uses', $now_g( 'A', array( 'name' => 'b | c' ) ), 'snt_content_form_refused', 422, 'groups' ),
	'a tag in the dek'                             => array( 'workflow', array( 'dek' => 'b <em>c</em>' ), 'snt_content_form_refused', 422, 'dek' ),
	'a blank map row'                              => array( 'workflow', array( 'map' => array( array( 'title' => '', 'line' => '' ) ) ), 'snt_content_form_refused', 422, 'map' ),
	'a proof link that may not go public'          => array( 'workflow', array( 'proof' => array( array( 'title' => 'x', 'url' => 'http://site.example/' ) ) ), 'snt_content_form_refused', 422, 'https://' ),
	'a proof row with no title'                    => array( 'workflow', array( 'proof' => array( array( 'url' => '/x/' ) ) ), 'snt_content_form_refused', 422, 'proof' ),
	'a shortcode in an item'                       => array( 'now', $now_g( 'A', '[gallery ids="1"]' ), 'snt_sn_apply_active_content', 422, 'the [gallery] shortcode' ),
	'a shortcode in a note'                        => array( 'uses', $now_g( 'A', array( 'name' => 'b', 'note' => '[video src="https://e.example/v"]' ) ), 'snt_sn_apply_active_content', 422, 'the [video] shortcode' ),
	'an empty list, which would clear the form'    => array( 'now', array( 'groups' => array() ), 'snt_content_form_refused', 422, 'nothing to show' ),
	'all of Workflow emptied'                      => array( 'workflow', array( 'title' => '', 'dek' => '', 'sample' => array( 'label' => '', 'title' => '', 'intro' => '', 'body' => '' ), 'map' => array(), 'rules' => array(), 'proof' => array() ), 'snt_content_form_refused', 422, 'nothing to show' ),
	'a Page with a block that waits for its date'  => array( 'now', $now_g( 'A', 'b' ), 'snt_content_form_refused', 422, 'scheduled or hidden block', array( 'body' => $timed ) ),
	'a Page whose own date has come'               => array( 'now', $now_g( 'A', 'b' ), 'snt_sn_apply_schedule_overdue', 409, 'would publish it', array( 'due' => true ) ),
) as $what => $case ) {
	list( $form, $send, $code, $status, $says ) = $case;
	$with = $case[5] ?? array();
	foreach ( array( true, false ) as $dry ) {
		fresh();
		if ( isset( $with['body'] ) ) { $GLOBALS['pages'][ $form ]->post_content = $with['body']; }
		if ( isset( $with['due'] ) ) { $GLOBALS['pages'][ $form ]->post_status = 'future'; $GLOBALS['pages'][ $form ]->post_date_gmt = gmdate( 'Y-m-d H:i:s', time() - 300 ); }
		$was = $state();
		$fp  = $with['fingerprint'] ?? null;
		$r   = change( $form, $send, $dry, 'uses' === $fp ? snt_content_form_fingerprint( 'uses' ) : $fp );
		ok( is_wp_error( $r ) && $code === $r->get_error_code() && $status === $r->get_error_data()['status'] && str_contains( $r->get_error_message(), $says ) && $was === $state(), $what . ( $dry ? ', dry run' : ', write' ) . ( is_wp_error( $r ) ? '' : ' (it was taken)' ) );
	}
}
fresh();
$GLOBALS['opt']['sn_now_page']['raw'] .= "\n- [gallery]";
ok( ! is_wp_error( change( 'now', array( 'groups' => array_merge( snt_content_form_parts( 'now' )['groups'], $now_g( 'New', 'b' )['groups'] ) ) ) ), 'what the form already held, word for word, does not stop another change' );

echo "\nGroup: what did not go through is said\n";
fresh();
$GLOBALS['option_fails'] = true;
$was = $state();
foreach ( $edits as $form => list( $send ) ) {
	$r = change( $form, $send );
	ok( is_wp_error( $r ) && 'snt_content_form_not_saved' === $r->get_error_code() && 500 === $r->get_error_data()['status'] && $was === $state(), "$form: a form that could not be stored is an error" );
}
foreach ( $edits as $form => list( $send ) ) {
	fresh();
	$GLOBALS['page_fails'] = true;
	$r = change( $form, $send );
	ok( ! is_wp_error( $r ) && false === $r['page']['matches_form'] && str_contains( $r['message'], 'does not hold exactly' ) && snt_content_form_fingerprint( $form ) === $r['fingerprint'], "$form: a form that was stored while its Page was not says both" );
}
fresh();
$GLOBALS['page_filtered'] = true;
$r = change( 'workflow', array( 'dek' => 'Another way.' ) );
ok( str_contains( $GLOBALS['pages']['workflow']->post_content, 'Another way.' ) && false === $r['page']['matches_form'] && str_contains( $r['message'], 'does not hold exactly' ) && ! str_contains( $r['message'], 'not written' ), 'a Page that was written, and filtered on the way in, is not called one that was not' );
foreach ( $edits as $form => list( $send, , $path ) ) {
	fresh();
	$GLOBALS['pages'][ $path ]->post_content .= '<p>By hand.</p>';
	$seen = array( snt_content_form_status( array( 'form' => $form ) )['forms'][ $form ]['page']['matches_form'], change( $form, $send, true )['page']['matches_form'], change( $form, $send )['page']['matches_form'] );
	ok( array( false, false, true ) === $seen && ! str_contains( $GLOBALS['pages'][ $path ]->post_content, 'By hand.' ), "$form: a Page edited on its own is told apart by the read and the dry run, and the write makes it the form's again" );
}
fresh();
$GLOBALS['pages']['workflow']->post_status = 'draft';
$r = change( 'workflow', array( 'title' => 'How I work' ) );
ok( true === $r['page']['matches_form'] && 'draft' === $r['page']['status'], 'a Page the owner keeps as a draft is written and stays one' );
fresh();
$GLOBALS['opt'] = array(); $GLOBALS['pages'] = array();
$r = change( 'now', $now_g( 'A', 'b' ) );
ok( ! is_wp_error( $r ) && array( 90, 'publish' ) === array( $r['page']['id'], $r['page']['status'] ), 'the first save makes the Page, as the form does' );

echo "\nGroup: no answer holds the text of a hidden row\n";
$all_said = '';
foreach ( $GLOBALS['said'] as $r ) { $all_said .= is_wp_error( $r ) ? $r->get_error_message() . json_encode( $r->get_error_data() ) : json_encode( $r ); }
ok( count( $GLOBALS['said'] ) > 90 && ! str_contains( $all_said, HIDDEN ), count( $GLOBALS['said'] ) . ' answers read' );

echo "\nGroup: the two abilities\n";
foreach ( $GLOBALS['hooks']['wp_abilities_api_init'] as $go ) { $go(); }
$read  = $GLOBALS['abilities']['signal-noise/content-form-status'];
$write = $GLOBALS['abilities']['signal-noise/content-form-apply'];
foreach ( array( $read, $write ) as $a ) { ok( 'snt_ability_perm_manage_options' === $a['permission_callback'] && array( 'manage_options' ) === $a['required_capabilities'] && false === $a['input_schema']['additionalProperties'], $a['label'] . ': for an administrator, and no other input' ); }
ok( true === $read['meta']['annotations']['readonly'] && false === $write['meta']['annotations']['readonly'] && true === $write['input_schema']['properties']['dry_run']['default'] && array( 'form', 'fingerprint', 'changes' ) === $write['input_schema']['required'], 'one reads; the other writes, asks for the fingerprint and is a dry run by default' );
ok( SNT_KSES_IS_CORE, 'core is here, so the rule for agent writes runs' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
