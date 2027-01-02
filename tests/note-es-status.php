<?php
/**
 * Standalone test: what an agent on this computer can read about the notes in
 * Spanish (inc/abilities-spanish-notes-status.php): the list with its totals
 * and money, the Spanish side of an sn-posts row, the language pairs of
 * sn-site-facts and the spanish_notes section of sn-status.
 *
 * Run: php tests/note-es-status.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
$GLOBALS['abilities'] = array();
function wp_register_ability( $n, $a ) { $GLOBALS['abilities'][ $n ] = $a; }
function snt_ability_perm_manage_options() { return current_user_can( 'manage_options' ); }
function snt_ability_perm_read_corpus() { return true; }
function snt_ai_spend_this_month_by_feature() { return array( 'note_es_translate' => 1.0, 'note_es_check' => 0.5, 'note_es_still' => 0.25, 'insights' => 9.0 ); }
function snt_ai_estimate_cost( $model, $in, $out ) { return empty( $GLOBALS['unpriced'] ) ? ( $in * 3 + $out * 15 ) / 1e6 : 0.0; }
function get_permalink( $id ) { return 'https://example.test/' . ( 'sn_note_es' === get_post_type( $id ) ? 'notas' : ( 'page' === get_post_type( $id ) ? 'p' : 'notes' ) ) . '/' . get_post( $id )->post_name . '/'; }
function wp_get_word_count_type() { return 'words'; }
function wp_get_post_terms( $id, $tax, $args = array() ) { return array(); }
function post_type_exists( $t ) { return in_array( $t, array( 'post', 'page', 'sn_note_es' ), true ); }
function get_post_type_object( $t ) { return (object) array( 'public' => true ); }
require __DIR__ . '/../inc/word-count.php';
require __DIR__ . '/../inc/corpus-inspect.php';
require __DIR__ . '/../inc/abilities-sn-posts.php';
require __DIR__ . '/../inc/abilities-sn-site-facts.php';
require __DIR__ . '/../inc/abilities-sn-status.php';
require __DIR__ . '/../inc/note-es-translate.php';
do_action( 'wp_abilities_api_init' );
$w = &$GLOBALS['w'];
$w['caps'][1] = true; wp_set_current_user( 1 );
$note = static fn( $name, $status = 'publish', $type = 'post' ) => wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => $status, 'post_title' => "Note $name", 'post_name' => $name, 'post_content' => "<!-- wp:paragraph -->\n<p>The tide of $name comes in.</p>\n<!-- /wp:paragraph -->", 'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 10:00:00' ) ) );
$a = $note( 'a' ); $b = $note( 'b' );

$ab = $GLOBALS['abilities']['signal-noise/spanish-notes-status'] ?? null;
ok( is_array( $ab ) && 'snt_ability_perm_manage_options' === $ab['permission_callback'] && array( 'manage_options' ) === $ab['required_capabilities'] && true === $ab['meta']['annotations']['readonly'] && false === $ab['input_schema']['additionalProperties'], 'the read ability asks for manage_options, is read-only and takes no input' );
$read = $ab['execute_callback'];
$s    = $read();
ok( 2 === $s['totals']['notes'] && 2 === $s['totals']['left'] && 0 === $s['totals']['published'] && 'not_started' === $s['queue']['state'], 'before the first Start: two notes left, the queue not started' );
ok( 1.75 === $s['ai']['spanish_notes_usd'] && 0.0 === $s['ai']['monthly_limit_usd'] && $s['ai']['estimate_left_usd'] > 0 && str_contains( $s['ai']['estimate_is'], 'estimate' ) && false === $s['ai']['limit_stops_it'], 'the money: the month, this feature, no limit, and an estimate that is called one' );

// The limit.
$left = $s['ai']['estimate_left_usd'];
$w['budget'] = 5.0; $w['month'] = 5.0 - $left / 2;
$s = $read();
ok( 5.0 === $s['ai']['monthly_limit_usd'] && true === $s['ai']['limit_stops_it'], 'a limit nearer than the estimate stops the run before the end' );
$run = $GLOBALS['abilities']['signal-noise/spanish-notes']['execute_callback'];
$dry = $run( array( 'do' => 'start' ) );
ok( str_contains( $dry['what'], 'limit' ) && str_contains( $dry['what'], 'before the end' ) && '' === sn_note_es_queue()['state'], 'and a dry start says it, and starts nothing' );
ok( str_contains( sn_note_es_card_cost( sn_note_es_facts() ), 'before the end' ), 'and so does the card' );
$w['month'] = 0.0;
ok( false === $read()['ai']['limit_stops_it'] && ! str_contains( $run( array( 'do' => 'start' ) )['what'], 'before the end' ), 'room for all of it: not a word' );
$GLOBALS['unpriced'] = true;
$s = $read();
ok( null === $s['ai']['estimate_left_usd'] && null === $s['ai']['limit_stops_it'] && str_contains( $run( array( 'do' => 'start' ) )['what'], 'no price' ), 'a model without a price: unknown, never zero' );
$w['month'] = 5.0;
ok( true === $read()['ai']['limit_stops_it'], 'with the limit already reached there is nothing to estimate: it stops' );
unset( $GLOBALS['unpriced'] ); $w['budget'] = 0.0; $w['month'] = 0.0;

ok( is_wp_error( $run( array( 'do' => 'status' ) ) ) && ! in_array( 'status', $GLOBALS['abilities']['signal-noise/spanish-notes']['input_schema']['properties']['do']['enum'], true ), 'the write ability has no read half of its own' );

// The list.
sn_note_es_start(); sn_note_es_tick();
$s   = $read();
$row = array_column( $s['notes'], null, 'id' );
$did = 'done' === $row[ $a ]['state'] ? $a : $b;
$not = $did === $a ? $b : $a;
ok( array( 'id', 'title', 'state', 'reason', 'spanish_id', 'spanish_url', 'published', 'corrections', 'out_of_date', 'edited_by_hand', 'to_look_at' ) === array_keys( $row[ $did ] ) && str_contains( $row[ $did ]['spanish_url'], '/notas/' ), 'per note: state, reason, address, corrections, out of date, what to look at' );
ok( ! isset( $s['totals']['read'], $s['totals']['pages']['read'] ) && ! array_key_exists( 'read', $s['totals'] ), 'and no figure of what was read' );
ok( array() === $row[ $did ]['to_look_at'] && array() === $row[ $not ]['to_look_at'], 'nothing to look at: an empty list, with a Spanish one or without' );
update_post_meta( sn_note_es_any( $did ), '_sn_es_unapplied', array( array( 'n' => 3, 'reason' => 'It broke a link' ), array( 'n' => 5, 'reason' => 'Left in English' ) ) );
ok( array( 'It broke a link', 'Left in English' ) === array_column( $read()['notes'], 'to_look_at', 'id' )[ $did ], 'what a check found and did not change, one line for each' );
ok( 1 === $s['totals']['published'] && 1 === $s['totals']['queued'] && 'on' === $s['queue']['state'], 'the totals and the queue' );
sn_note_es_hold( new WP_Error( 'x', 'The key was refused' ) );
ok( 'The key was refused' === $read()['queue']['reason'] && str_contains( $read()['queue']['in_words'], 'The key was refused' ), 'why it is on hold' );

// sn-posts.
$es    = sn_note_es_for( $did );
$posts = static fn( $ids, $fields = null ) => array_column( snt_ability_sn_posts( array( 'scope' => array( 'kind' => 'post_ids', 'post_ids' => $ids ) ) + ( $fields ? array( 'fields' => $fields ) : array() ) )['posts'], null, 'post_id' );
$r     = $posts( array( $did, $not, $es ) );
preg_match( '~carries spanish \{([^}]+)\}~', (string) ( $GLOBALS['abilities']['signal-noise/sn-posts']['description'] ?? '' ), $said );
ok( array_keys( snt_spanish_note_side( $did ) ) === explode( ', ', $said[1] ?? '' ), 'sn-posts: its description names the keys of that part, and no others' );
ok( array( 'post_id' => $es, 'url' => get_permalink( $es ), 'state' => 'done', 'out_of_date' => false ) === $r[ $did ]['spanish'] && null === $r[ $did ]['original'], 'sn-posts: an English note carries its Spanish one' );
ok( array( 'post_id' => 0, 'url' => '', 'state' => 'queued', 'out_of_date' => false ) === $r[ $not ]['spanish'], 'one that waits says so' );
ok( array( 'post_id' => $did, 'url' => get_permalink( $did ) ) === $r[ $es ]['original'] && null === $r[ $es ]['spanish'], 'a Spanish note carries its original' );
ok( array( 'post_id', 'spanish' ) === array_keys( $posts( array( $did ), array( 'spanish' ) )[ $did ] ), 'and both can be asked for by name' );
$page = $note( 'about', 'publish', 'page' );
ok( null === $posts( array( $page ) )[ $page ]['spanish'], 'a page has neither here' );

// sn-site-facts: the pairs.
$sobre = $note( 'sobre', 'publish', 'page' ); $draft = $note( 'borrador', 'draft', 'page' );
update_post_meta( $sobre, SN_LANG_PAIR_META, $page ); update_post_meta( $draft, SN_LANG_PAIR_META, $page );
$pairs = snt_ability_sn_site_facts( array( 'facts' => array( 'language_pairs' ) ) )['facts']['language_pairs'];
ok( array( 'type' => 'page', 'en' => array( 'post_id' => $page, 'url' => get_permalink( $page ) ), 'es' => array( 'post_id' => $sobre, 'url' => get_permalink( $sobre ) ) ) === $pairs['pairs'][0] && 'note' === $pairs['pairs'][1]['type'] && 2 === $pairs['count'], 'sn-site-facts: the published pairs, pages first, then notes; a draft is no pair' );

// sn-status, and the doors.
ok( 'signal-noise/spanish-notes-status' === snt_sn_status_map()['spanish_notes'], 'sn-status reads it as spanish_notes' );
function sn_mcp_is_enabled() { return true; }
require __DIR__ . '/../inc/mcp/mcp-capabilities.php';
require __DIR__ . '/../inc/mcp/mcp-remote-guard.php';
$name = 'signal-noise/spanish-notes';
ok( in_array( "$name-status", sn_mcp_allowlist(), true ) && ! in_array( $name, sn_mcp_allowlist(), true ) && in_array( $name, sn_mcp_rw_allowlist(), true ) && ! in_array( "$name-status", sn_mcp_rw_allowlist(), true ), 'the reading is on the local read door, the acting on the local write door' );
ok( ! preg_grep( '/spanish/', sn_mcp_remote_slugs() ), 'the remote door offers neither' );
done();
