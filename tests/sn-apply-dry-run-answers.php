<?php
/**
 * Tests: a dry run says what the write would say.
 *
 * Each call is made twice, as a dry run and then as a write. Both give the same
 * refusal, or the dry run is clean and the write stores the text it showed.
 * Markup that replaces a block (block_migration, pattern_adoption) is read as
 * it was sent, so what a write may not add is refused by name there too.
 * Fields, alt text, cron hooks, tags and dismissals are asked of the write's
 * own rule, with its code, its status and its sentence.
 *
 * Run: SNT_WP_HTML_API=<wp>/wp-includes/html-api php tests/sn-apply-dry-run-answers.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { ++$pass; echo "PASS: $m\n"; } else { ++$fail; echo "FAIL: $m\n"; } }
require __DIR__ . '/lib/sn-apply-door.php';

$p    = static fn( $text ) => "<!-- wp:paragraph -->\n<p>$text</p>\n<!-- /wp:paragraph -->";
$h    = static fn( $level, $text = 'A heading' ) => "<!-- wp:heading {\"level\":$level} -->\n<h$level class=\"wp-block-heading\">$text</h$level>\n<!-- /wp:heading -->";
$body = $p( 'Reach for &mdash; the studio, and a good long line at the end.' ) . "\n\n" . $h( 4 ) . "\n\n" . $p( 'See <a href="https://site.example/n21/">the linked note</a> for more of it.' );
$at   = static fn( $phrase ) => snt_ai_drift_fingerprint( $body, $phrase, snt_ai_drift_locate_in_raw( $body, $phrase, '' ) );
$head = snt_block_fp_fingerprint( parse_blocks( $body )[2], 7, '0/2' );
snt_door_post( 21, $p( 'Another note.' ) );

/** One change, dry and then real: what each answered, what the post holds after, and whether everything stored is as it was, the call log aside. */
$stored_dry = array();
$both = static function ( $type, array $payload, $fingerprint, $content = null, $target = 7, $mode = 'publish' ) use ( $body, &$stored_dry ) {
	snt_door_post( 7, $content ?? $body );
	$GLOBALS['booked'] = array();
	$held = static fn() => array( $GLOBALS['db']['posts'], $GLOBALS['db']['meta'], array_diff_key( $GLOBALS['db']['options'], array( SN_MCP_RW_AUDIT_OPTION => 1 ) ), $GLOBALS['booked'], $GLOBALS['transients'] ?? array() );
	$had  = $held();
	$dry  = snt_door( $type, $target, $payload, $fingerprint, true, $mode );
	if ( $had !== $held() ) { $stored_dry[] = $type; }
	$now  = snt_door( $type, $target, $payload, $fingerprint, false, $mode );
	return array( $dry, $now, $GLOBALS['db']['posts'][7]['post_content'], $had === $held() );
};
$dash = static fn( $new ) => array( 'emdash_replace', array( 'phrase' => ' &mdash; ', 'position' => 0, 'replacement' => $new ), $at( ' &mdash; ' ) );
$word = static fn( $new ) => array( 'drift_replace', array( 'phrase' => 'good long line', 'position' => 0, 'replacement' => $new ), $at( 'good long line' ) );
$link = static fn( $anchor, $url ) => array( 'link_insert', array( 'anchor' => $anchor, 'context_snippet' => '', 'target_url' => $url, 'target_post_id' => 21 ), $at( $anchor ) );
$move = static fn( $markup, $kind = 'heading-hierarchy-skip' ) => array( 'block_migration', array( 'replacement_markup' => $markup ) + ( null === $kind ? array() : array( 'migration_type' => $kind ) ), $head );
$take = static fn( $markup, $kind = 'pull-quote' ) => array( 'pattern_adoption', array( 'replacement_markup' => $markup, 'pattern_type' => $kind ), $head );
$book = static fn( $hook ) => array( 'schedule_cron_event', array( 'hook' => $hook ), null, null, array( 'scope' => 'cron' ) );
$says = static fn( array $fields, $mode = 'publish' ) => array( 'surfaces', $fields, null, null, 7, $mode );
$alt  = static fn( $text, $mode = 'publish' ) => array( 'alt_text', array( 'text' => $text ), null, null, array( 'attachment_id' => 30 ), $mode );
$GLOBALS['handlers'] = array( 'sn_health_scan_daily' => true, 'wp_version_check' => true );
$GLOBALS['terms']    = array( 'gear' => (object) array( 'term_id' => 5 ), 'Gear' => (object) array( 'term_id' => 5 ), 'tools' => (object) array( 'term_id' => 6 ) );
snt_door_post( 30, '', array( 'ID' => 30, 'post_type' => 'attachment', 'post_status' => 'inherit' ) );

echo "Group: what is written is what was shown\n";
foreach ( array(
	'a dash replaced with ": "'            => array( $dash( ': ' ), 'Reach for: the studio' ),
	'a phrase with space at its two ends'  => array( $word( '  fine long line ' ), 'a fine long line at the end' ),
	'a link'                               => array( $link( 'good long line', 'https://site.example/n21/' ), 'a <a href="https://site.example/n21/">good long line</a> at' ),
	'a heading one level up'               => array( $move( $h( 3 ) ), '<h3 class="wp-block-heading">A heading</h3>' ),
	'a heading that becomes another block' => array( $take( $p( 'A heading' ) ), "</p>\n<!-- /wp:paragraph -->\n\n" . $p( 'A heading' ) ),
) as $what => list( $call, $words ) ) {
	list( $dry, $now, $stored ) = $both( ...$call );
	ok( 'ok' === $dry['code'] && $now['applied'] && $dry['after'] === $stored && str_contains( $stored, $words ), "$what: the dry run is clean, and the write stores the text it showed" );
}

foreach ( array(
	'a hook of our own with a handler'                    => array( $book( 'sn_health_scan_daily' ), static fn() => isset( $GLOBALS['booked']['sn_health_scan_daily'] ) ),
	'an excerpt that fits once its tags are gone'         => array( $says( array( 'excerpt' => '<b>' . str_repeat( 'x', 1000 ) . '</b>' ) ), static fn() => str_repeat( 'x', 1000 ) === $GLOBALS['db']['posts'][7]['post_excerpt'] ),
	'an alt text with space at its two ends'              => array( $alt( ' A red bicycle against a brick wall ' ), static fn() => 'A red bicycle against a brick wall' === ( $GLOBALS['db']['meta'][30]['_wp_attachment_image_alt'] ?? '' ) ),
	'a longer excerpt, set aside as a revision'           => array( $says( array( 'excerpt' => str_repeat( 'x', 1001 ) ), 'revision' ), static fn() => 'An excerpt.' === $GLOBALS['db']['posts'][7]['post_excerpt'] ),
	'an alt text of white space, set aside for a review'  => array( $alt( '  ', 'revision' ), static fn() => 1 === count( preg_grep( '/^snt_sn_apply_staged_meta_30_/', array_keys( $GLOBALS['db']['options'] ) ) ) ),
) as $what => list( $call, $wrote ) ) {
	list( $dry, $now, , $kept ) = $both( ...$call );
	ok( 'ok' === $dry['code'] && $now['applied'] && ! $kept && $wrote(), "$what: the dry run is clean, and the write goes through" );
}

echo "\nGroup: what the write refuses, the dry run refuses\n";
$long = str_repeat( 'long ', 400 );
foreach ( array(
	'a dash replaced with white space only' => array( $dash( '  ' ), 'snt_ai_replacement_invalid' ),
	'a dash replaced with nothing'          => array( $dash( '' ), 'snt_ai_replacement_invalid' ),
	'a dash replaced with a tag'            => array( $dash( ' <em>x</em> ' ), 'snt_ai_replacement_invalid' ),
	'a dash replaced with a long text'      => array( $dash( $long ), 'snt_ai_replacement_invalid' ),
	'a phrase replaced with nothing'        => array( $word( '  ' ), 'snt_ai_replacement_invalid' ),
	'a phrase replaced with a tag'          => array( $word( 'fine <em>long</em> line' ), 'snt_ai_replacement_invalid' ),
	'a phrase replaced with a long text'    => array( $word( $long ), 'snt_ai_replacement_invalid' ),
	'a link inside a link'                  => array( $link( 'the linked note', 'https://site.example/n21/' ), 'snt_ai_link_already_linked' ),
	'words that are no block'               => array( $move( '<h3>A heading</h3>' ), 'snt_block_migration_invalid_markup' ),
	'no markup'                             => array( $move( '' ), 'snt_block_migration_invalid_markup' ),
	'two blocks for one'                    => array( $move( $h( 3 ) . "\n\n" . $h( 3 ) ), 'snt_block_migration_invalid_markup' ),
	'an unknown kind of migration'          => array( $move( $h( 3 ), 'nonsense' ), 'snt_block_migration_invalid_type' ),
	'no kind of migration'                  => array( $move( $h( 3 ), null ), 'snt_block_migration_invalid_type' ),
	'words that are no pattern'             => array( $take( 'words' ), 'snt_pattern_adoption_invalid_pattern_type' ),
	'an unknown pattern'                    => array( $take( $h( 3 ), 'nonsense' ), 'snt_pattern_adoption_invalid_pattern_type' ),
	'a hook of another plugin'              => array( $book( 'wp_version_check' ), 'snt_cron_not_sn_owned' ),
	'a hook without a handler'              => array( $book( 'sn_analytics_rollup' ), 'snt_cron_no_handler' ),
	'an excerpt past its length'            => array( $says( array( 'excerpt' => str_repeat( 'x', 1001 ) ) ), 'snt_surfaces_too_long' ),
	'a meta description past its length'    => array( $says( array( 'meta_description' => str_repeat( 'x', 301 ) ) ), 'snt_surfaces_too_long' ),
	'a card title past its length'          => array( $says( array( 'og_card_title' => str_repeat( 'x', 151 ) ) ), 'snt_surfaces_too_long' ),
	'an SEO title past its length'          => array( $says( array( 'seo_title' => str_repeat( 'x', 151 ) ) ), 'snt_surfaces_too_long' ),
	'a focus keyword past its length'       => array( $says( array( 'focus_keyword' => str_repeat( 'x', 81 ) ) ), 'snt_surfaces_too_long' ),
	'no field that can be written'          => array( $says( array( 'color' => 'red' ) ), 'snt_surfaces_nothing_to_write' ),
	'an alt text of white space'            => array( $alt( " \n " ), 'snt_ai_alt_empty' ),
	'an alt text past its length'           => array( $alt( str_repeat( 'x', SNT_AI_ALT_APPLY_MAX_LENGTH + 1 ) ), 'snt_ai_alt_too_long' ),
	'a finding of an unknown kind'          => array( array( 'dismiss', array( 'surface' => 'corpus-integrity', 'block_fingerprint' => 'abc', 'candidate_type' => 'nonsense' ), null ), 'snt_corpus_integrity_invalid_check' ),
	'an unknown tag'                        => array( array( 'merge_tags', array( 'from_slugs' => array( 'gear', 'no-such-tag' ), 'into_slug' => 'gear-notes' ), null, null, array( 'scope' => 'tags' ) ), 'snt_sn_apply_validation_failed' ),
	'one tag in two spellings'              => array( array( 'merge_tags', array( 'from_slugs' => array( 'tools', 'Gear' ), 'into_slug' => 'gear' ), null, null, array( 'scope' => 'tags' ) ), 'sn_tag_into_in_from' ),
	'a tag without a name'                  => array( array( 'merge_tags', array( 'from_slugs' => array( '' ), 'into_slug' => 'gear' ), null, null, array( 'scope' => 'tags' ) ), 'snt_sn_apply_validation_failed' ),
) as $what => list( $call, $code ) ) {
	list( $dry, $now, , $kept ) = $both( ...$call );
	ok( $code === $now['code'] && in_array( $now['status'], array( 400, 422 ), true ) && $kept, "$what: the write refuses ($code)" );
	ok( array( $now['code'], $now['status'], $now['told'] ) === array( $dry['code'], $dry['status'], $dry['told'] ) && '' !== trim( $dry['told'], ' |' ), '...and the dry run gives the same answer, with the reason' );
	ok( true === ( $dry['gates']['fingerprint']['passed'] ?? null ) && false === ( $dry['gates']['validation']['passed'] ?? null ), '...as a problem of the text, not of the fingerprint' );
}

$dry = snt_door( 'merge_tags', array( 'scope' => 'tags' ), array( 'from_slugs' => array( 'tools' ), 'into_slug' => 'Gear' ), null, true );
ok( 'ok' === $dry['code'], 'two tags the site knows: the dry run of their merge is clean' );
list( $dry ) = $both( ...$says( array( 'color' => 'red' ) ) );
ok( array( 'write' ) === $dry['gates']['validation']['checks'] && null === $dry['gates']['validation']['skipped'], 'the answer lists the write among the checks when it is the write that refuses' );
$GLOBALS['transients'] = array( 'snt_surfaces_writes_7' => SNT_SURFACES_THROTTLE_MAX );
list( $dry, $now, , $kept ) = $both( ...$says( array( 'excerpt' => 'One more excerpt, long enough to pass every check of its length.' ) ) );
ok( array( 'snt_surfaces_throttled', 429 ) === array( $now['code'], $now['status'] ) && $kept && array( $now['code'], $now['status'], $now['told'] ) === array( $dry['code'], $dry['status'], $dry['told'] ), 'a post at its limit of writes: the dry run says so too' );
$GLOBALS['transients'] = array();

echo "\nGroup: markup for a block, read as it was sent\n";
foreach ( array(
	'<script>go()</script>'                                 => '<script',
	'<img src="/a.png" onerror="go()">'                     => 'onerror=',
	'<iframe src="https://e.example/"></iframe>'            => '<iframe',
	'<form action="https://e.example/"><input></form>'      => '<form',
	'<a href="javascript:go()">x</a>'                       => 'javascript:',
	'<span style="position:fixed">x</span>'                 => 'position',
	'[allterrain_form id="1"]'                              => 'the [allterrain_form] shortcode',
) as $extra => $name ) {
	foreach ( array( 'block_migration' => $move( $h( 3, "A heading $extra" ) ), 'pattern_adoption' => $take( $p( "A heading $extra" ) ) ) as $type => $call ) {
		list( $dry, $now, $stored ) = $both( ...$call );
		ok( $body === $stored && 422 === $now['status'] && str_contains( $now['told'], $name ), "$type: $name is refused by name, and nothing is stored" );
		ok( array( $now['code'], $now['told'] ) === array( $dry['code'], $dry['told'] ), '...in the dry run too' );
	}
}
list( $dry, $now ) = $both( ...$take( $p( 'A heading' ) . '<script>go()</script>' ) );
ok( 422 === $dry['status'] && 422 === $now['status'] && str_contains( $now['told'], '<script' ), 'so is what stands after the block' );
$own = str_replace( $h( 4 ), $h( 4, 'A <span style="position:relative">heading</span>' ), $body );
$fp  = snt_block_fp_fingerprint( parse_blocks( $own )[2], 7, '0/2' );
list( $dry, $now ) = $both( 'block_migration', array( 'replacement_markup' => $h( 3, 'A <span style="position:relative">heading</span>' ), 'migration_type' => 'heading-hierarchy-skip' ), $fp, $own );
ok( 'ok' === $dry['code'] && $now['applied'], 'what the block already held is not new: it goes in' );
ok( array() === $stored_dry, 'no dry run stores anything, and none counts toward a limit of writes' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
