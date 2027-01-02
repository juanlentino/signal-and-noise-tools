<?php
/**
 * Standalone test: one note in Spanish from end to end. Both halves run for
 * real: the type, its pair and what readers, search engines, the edge cache
 * and IndexNow are told (inc/note-es*.php), and the translation that writes it
 * and follows the English note (inc/note-es-translate*.php). The edits by an
 * agent go through sn-apply itself.
 *
 * Played here: WordPress's tables, the AI plugin's ability, the two readings,
 * and the sending to the edge cache and to IndexNow.
 *
 * Run: php tests/note-es-joined.php (SNT_WP_HTML_API points at core's html-api)
 */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
function sn_cf_is_configured() { return true; }
function sn_cf_note_tags_supported() { return true; }
function sn_cf_purge_note( $id, $post, array $also = array() ) { $GLOBALS['cleared'][] = array( 'notes', $id, ...array_values( $also ) ); }
function sn_cf_purge_post_copies( $id, $post ) { $GLOBALS['cleared'][] = array( 'every page' ); }
function sn_cf_purge_urls( $urls ) { $GLOBALS['cleared'][] = array( 'urls', ...$urls ); }
function get_queried_object_id() { return $GLOBALS['viewed']; }
function is_tag() { return false; }
function is_singular( $types = '' ) { return ! $types || in_array( get_post_type( $GLOBALS['viewed'] ), (array) $types, true ); }
function is_404() { return false; }
function post_type_exists( $t ) { return true; }
function get_post_type_object( $t ) { return (object) array( 'public' => true ); }
require __DIR__ . '/lib/note-es-world.php';
require __DIR__ . '/lib/note-es-ai.php';
require __DIR__ . '/../inc/note-es-translate.php';
foreach ( array( 'corpus-inspect', 'block-fingerprint-engine', 'block-migrations-apply', 'pattern-adoption-apply', 'ai-drift-phrase-suggest', 'emdash-scan', 'ai-link-suggest', 'sn-validate-checks', 'sn-validate-checks-media', 'abilities-update-post-surfaces', 'ai-alt-text-suggest', 'corpus-integrity-scan', 'abilities-dismiss', 'provenance-change-class', 'mcp/mcp-rw-audit', 'abilities-sn-apply' ) as $f ) { require_once SNT_PATH . "inc/$f.php"; } // As tests/lib/sn-apply-door.php loads it.
add_filter( 'sn_apply_granted_modes', static fn() => array( 'revision', 'publish' ) );
$w = &$GLOBALS['w'];
$w['caps'][1] = true; wp_set_current_user( 1 );
$w['set']['indexnow.enabled'] = true; update_option( 'sn_indexnow_key', str_repeat( 'a', 32 ) );

$text = static fn( $words ) => "<!-- wp:paragraph -->\n<p>$words</p>\n<!-- /wp:paragraph -->";
$set  = static fn( $id, $row ) => wp_update_post( wp_slash( array( 'ID' => $id ) + $row ) );
$tick = static function () { new_request(); wp_set_current_user( 0 ); sn_note_es_tick(); new_request(); wp_set_current_user( 1 ); };
$word = static fn( $id ) => trim( wp_strip_all_tags( get_post( $id )->post_content ) );
/** What a step cleared at the edge, and the addresses IndexNow got. */
$did  = static function ( $step ) use ( &$w ) {
	$GLOBALS['cleared'] = $w['once'] = array();
	$step();
	$sent = array_filter( $w['once'], static fn( $e ) => SN_INDEXNOW_CRON_HOOK === $e[0] );
	return array( 'cleared' => $GLOBALS['cleared'], 'sent' => array_merge( ...array_map( static fn( $e ) => $e[1][0], array_values( $sent ) ), ...array( array() ) ) );
};
/** What the page of a note says: where the switch leads, hreflang, and whether search engines may keep it (meta tag, header and lists agree). */
$page = static function ( $id ) {
	$GLOBALS['viewed'] = $id;
	$may  = array( ! in_array( 'noindex', apply_filters( 'sn_seo_robots_directives', array() ), true ), ! isset( apply_filters( 'wp_headers', array() )['X-Robots-Tag'] ), sn_post_is_indexable( get_post( $id ) ) );
	ob_start(); do_action( 'wp_head' );
	return array( 'switch' => sn_lang_pair_urls(), 'hreflang' => substr_count( ob_get_clean(), 'hreflang=' ), 'may' => 1 === count( array_unique( $may ) ) ? $may[0] : 'they differ' );
};
$pair = array( 'en' => 'https://example.test/notes/tides/', 'es' => 'https://example.test/notas/theo-tideso/' );

// Scheduled and translated: it waits, and nobody can see it.
sn_note_es_start();
$en = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'future', 'post_title' => 'The tides', 'post_name' => 'tides', 'post_excerpt' => 'Short.', 'post_content' => $text( 'The first tide of the year comes in.' ), 'post_date' => '2099-01-01 10:00:00', 'post_date_gmt' => '2099-01-01 10:00:00' ) ) );
$out = $did( $tick );
$es  = sn_note_es_any( $en );
ok( $es && 'draft' === get_post_status( $es ) && 0 === sn_note_es_for( $en ) && $en === sn_note_es_original( $es ) && $en === sn_lang_en_counterpart( $es ), 'scheduled: the Spanish note is a draft, paired with its original' );
ok( 'Theo firsto tideo ofo theo yearo comeso ino.' === $word( $es ) && 1 === count( $w['asked'] ), 'its text is the translation, asked for once' );
ok( array( 'cleared' => array(), 'sent' => array() ) === $out, 'nothing is cleared and nobody is told' );
ok( array() === $did( static function () use ( $en ) { update_post_meta( $en, '_sn_noindex', '1' ); delete_post_meta( $en, '_sn_noindex' ); } )['cleared'], 'nor when the English one is unlisted meanwhile' );

// Published: both at once, the switch works, search engines may list both.
$w['posts'][ $en ]['post_date_gmt'] = $w['posts'][ $en ]['post_date'] = '2026-01-02 10:00:00'; new_request();
$out = $did( static function () use ( $set, $en ) { wp_set_current_user( 0 ); $set( $en, array( 'post_status' => 'publish' ) ); wp_set_current_user( 1 ); } );
ok( $es === sn_note_es_for( $en ) && $es === sn_lang_es_counterpart( $en ) && '2026-01-02 10:00:00' === get_post( $es )->post_date, 'published: the Spanish note is out in the same request, with the same date' );
ok( $pair === $page( $en )['switch'] && $pair === $page( $es )['switch'], 'the switch leads both ways' );
ok( true === $page( $es )['may'] && 3 === $page( $es )['hreflang'] && 3 === $page( $en )['hreflang'] && true === $page( $en )['may'], 'it may be indexed from that moment, in the tag, the header and the lists, and both pages name the other' );
ok( array( array( 'every page' ) ) === array_values( array_filter( $out['cleared'], static fn( $c ) => 'every page' === $c[0] ) ) && array( $pair['es'], 'https://example.test/notas/' ) === array_values( preg_grep( '~/notas/~', $out['sent'] ) ), 'every page is cleared once, since the Spanish lists show it now; IndexNow gets it with its list' );

// Unlisted: the Spanish one follows it, and comes back with it.
$both = static fn( $out ) => in_array( array( 'notes', $es, $en ), $out['cleared'], true ) && in_array( array( 'urls', $pair['es'], $pair['en'] ), $out['cleared'], true ) && 0 < (int) get_post_meta( $es, '_sn_head_touched', true );
delete_post_meta( $es, '_sn_head_touched' );
ok( $both( $did( static fn() => update_post_meta( $en, '_sn_noindex', '1' ) ) ), 'unlisted by that row alone: the pages of both are cleared, and both send a new date' ); new_request();
ok( false === $page( $es )['may'] && false === sn_post_is_indexable( get_post( $en ) ) && 0 === $page( $es )['hreflang'] && 0 === $page( $en )['hreflang'], 'the English one is unlisted: noindex in the tag, the header and the lists of the Spanish one, and no hreflang on either' );
delete_post_meta( $es, '_sn_head_touched' );
ok( $both( $did( static fn() => delete_post_meta( $en, '_sn_noindex' ) ) ), 'listed again by it: the same' ); new_request();
ok( true === $page( $es )['may'] && 3 === $page( $en )['hreflang'], 'listed again: so is the Spanish one' );

// The English changes: the old translation stays up until the new one is there.
$out = $did( static fn() => $set( $en, array( 'post_content' => $text( 'The second tide of the year comes in.' ) ) ) );
ok( 'queued' === sn_note_es_state( $en )['state'] && str_contains( $word( $es ), 'firsto' ) && $es === sn_note_es_for( $en ) && true === $page( $es )['may'], 'the English changed: queued, and the Spanish note stays as it was' );
ok( in_array( array( 'urls', $pair['es'] ), $out['cleared'], true ), 'the Spanish page, which names the English one, is cleared with it' );
$out = $did( $tick );
ok( str_contains( $word( $es ), 'secondo' ) && 'publish' === get_post_status( $es ) && true === $page( $es )['may'] && 3 === $page( $en )['hreflang'], 'translated again: the new text is out, and search engines may list it as before' );
ok( in_array( $pair['es'], $out['sent'], true ) && $out['cleared'], 'its pages are cleared, and IndexNow hears of the new text' );

// Edited by hand: from here on only what changed in English is checked, and the edit stays.
$set( $es, array( 'post_content' => $text( 'La segunda marea del año entra despacio.' ) ) );
ok( sn_note_es_hand_edited( $es ) && 'hand' === sn_note_es_act( $en, true )['code'] && true === $page( $es )['may'], 'edited by hand: known as such, still listed' );
$asked = count( $w['asked'] ); $checked = count( $w['checked'] );
$set( $en, array( 'post_content' => $text( 'The third tide of the year comes in.' ) ) );
ok( '1' === get_post_meta( $es, '_sn_es_stale', true ) && 'queued' === sn_note_es_state( $en )['state'] && $es === sn_note_es_for( $en ) && true === $page( $es )['may'], 'the English changed again: it is marked out of date and queued, and stays out and listed' );
$tick();
ok( 'La segunda marea del año entra despacio.' === $word( $es ) && $asked === count( $w['asked'] ) && 1 === count( $w['checked'] ) - $checked, 'checked once and it still says the same: the edit stays, and nothing is translated' );
ok( '' === get_post_meta( $es, '_sn_es_stale', true ) && 'done' === sn_note_es_state( $en )['state'] && sn_note_es_hand_edited( $es ) && $es === sn_note_es_for( $en ) && true === $page( $es )['may'], 'it is in line, still edited by hand, and stays out and listed' );

// The same through sn-apply, an agent's way in.
$mine = wp_insert_post( wp_slash( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'The boats', 'post_name' => 'boats', 'post_content' => $text( 'The boats leave the harbor before dawn.' ), 'post_date' => '2026-01-03 10:00:00', 'post_date_gmt' => '2026-01-03 10:00:00' ) ) );
$tick();
$its  = sn_note_es_for( $mine );
$said = snt_ability_sn_apply( array( 'target' => array( 'post_id' => $its ), 'change' => array( 'type' => 'sentence_replace', 'fingerprint' => snt_corpus_content_hash( get_post( $its )->post_content ), 'payload' => array( 'phrase' => $word( $its ), 'replacement' => 'Los barcos salen del puerto antes del amanecer.' ) ), 'mode' => 'publish', 'dry_run' => false ) );
ok( ! is_wp_error( $said ) && true === $said['applied'] && 'Los barcos salen del puerto antes del amanecer.' === $word( $its ), 'sn-apply writes to a published Spanish note' );
$set( $mine, array( 'post_content' => $text( 'The boats leave the harbor at noon.' ) ) ); $tick();
ok( sn_note_es_hand_edited( $its ) && 'Los barcos salen del puerto antes del amanecer.' === $word( $its ) && 'done' === sn_note_es_state( $mine )['state'] && '' === get_post_meta( $its, '_sn_es_stale', true ), 'what it wrote counts as an edit by hand: the check says that it says the same, and it outlives a change in the English' );
$gone = snt_ability_sn_apply( array( 'target' => array( 'post_id' => $its ), 'change' => array( 'type' => 'delete_draft', 'payload' => array() ), 'mode' => 'publish', 'dry_run' => false ) );
ok( ( is_wp_error( $gone ) || empty( $gone['applied'] ) ) && $its === sn_note_es_for( $mine ), 'and it deletes no Spanish note' );

// Thrown away, and back.
$out = $did( static fn() => wp_trash_post( $en ) );
ok( 'trash' === get_post_status( $es ) && 0 === sn_note_es_any( $en ) && array() === $page( $en )['switch'], 'the English note goes to the Trash: the Spanish one too, and there is no pair' );
ok( in_array( $pair['es'], array_merge( ...$out['cleared'] ), true ) && in_array( $pair['es'], $out['sent'], true ), 'the address it had is cleared, and search engines hear that it is gone' );
wp_untrash_post( $en ); $set( $en, array( 'post_status' => 'publish' ) );
ok( $es === sn_note_es_for( $en ) && 'La segunda marea del año entra despacio.' === $word( $es ) && $pair === $page( $es )['switch'], 'back from the Trash and published: the same Spanish note, with the edit' );

// Translated from the start: the edited one goes to the Trash, a new one is made, and the old one may come back beside it.
wp_trash_post( $es );
ok( 0 === sn_note_es_for( $en ) && 'queued' === sn_note_es_act( $en )['code'], 'the edited note in the Trash: its original can be translated again' );
$tick();
$new = sn_note_es_for( $en );
ok( $new && $new !== $es && str_contains( $word( $new ), 'thirdo' ) && $pair === $page( $new )['switch'], 'a new Spanish note is out, at the same address' );
wp_untrash_post( $es );
ok( 'draft' === get_post_status( $es ) && $new === sn_note_es_for( $en ) && $new === sn_note_es_any( $en ), 'the old one back from the Trash is a draft: the one that is out stays its Spanish note' );
wp_trash_post( $en );
ok( 'trash' === get_post_status( $new ), 'and leaves the site with it' );
wp_untrash_post( $en ); $set( $en, array( 'post_status' => 'publish' ) );
ok( $new === sn_note_es_for( $en ) && 'draft' === get_post_status( $es ), 'and comes back with it; the old one stays a draft' );
done();
