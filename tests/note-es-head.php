<?php
/**
 * What the head of a Spanish note says, and of the English note it translates:
 * robots, hreflang, title, Open Graph and the Article (inc/note-es-seo.php,
 * inc/seo-*.php), and the robots header, which its Markdown copy carries.
 * Published drives the switch; read drives what search engines are told.
 *
 * Run: php tests/note-es-head.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }
require __DIR__ . '/lib/note-es-site.php';
function doing_action( $h ) { return true; }
function get_bloginfo( $k ) { return 'Site'; }
function get_query_var( $k ) { return ''; }
function get_post_time( $f, $g, $p ) { return '2026-10-01T10:00:00+00:00'; }
function get_post_modified_time( $f, $g, $p ) { return '2026-12-29T10:00:00+00:00'; }
function get_post_thumbnail_id( $p ) { return 0; }
function wp_get_post_terms( $id, $tax, $a ) { return 'post' === get_post_type( $id ) ? array( 'Term' ) : array(); }
function strip_shortcodes( $s ) { return $s; }
function snt_word_count( $s ) { return 3; }
function sn_get_reading_time( $p ) { return 5; }
function wp_json_encode( $v, $f = 0 ) { return json_encode( $v, $f ); }
function get_post_ancestors( $p ) { return array(); }
function is_wp_error( $v ) { return false; }
function wp_get_document_title() { return 'x'; }
function parse_blocks( $s ) { return array(); }
function has_blocks( $s ) { return false; }
require __DIR__ . '/../inc/post-settings.php';
require __DIR__ . '/../inc/bilingual.php';
require __DIR__ . '/../inc/seo-meta-parts.php';
require __DIR__ . '/../inc/seo-head-parts.php';
require __DIR__ . '/../inc/seo-og-parts.php';
require __DIR__ . '/../inc/seo-schema.php';
note_es_site();
put( 24, 'sn_note_es', 'publish', 'huerfana', array( '_sn_es_read' => '1' ) );
foreach ( array( 10, 20, 21 ) as $id ) { $GLOBALS['site'][ $id ]->post_excerpt = "Resumen $id"; }

/** The head of one post, its robots map, and its Article node. */
function head( $id ) {
	$GLOBALS['q'] = $id;
	ob_start();
	do_action( 'wp_head' );
	$html = ob_get_clean();
	preg_match( '~<script type="application/ld\+json"[^>]*>(.*?)</script>~s', $html, $m );
	$graph   = json_decode( $m[1] ?? '', true )['@graph'] ?? array();
	$article = array_values( array_filter( $graph, static fn( $n ) => 'Article' === $n['@type'] ) )[0] ?? null;
	return array( $html, apply_filters( 'wp_robots', array() ), $article, $graph );
}

echo "Group: a note the owner has not read\n";
[ $html, $robots ] = head( 21 );
ok( true === ( $robots['noindex'] ?? null ) && true === ( $robots['follow'] ?? null ), 'noindex, follow' );
ok( false === strpos( $html, 'hreflang' ), 'no hreflang' );
$headers = static function ( $id ) { $GLOBALS['q'] = $id; return apply_filters( 'wp_headers', array( 'ETag' => '"x"' ) ); };
ok( array( 'ETag' => '"x"', 'X-Robots-Tag' => 'noindex, follow' ) === $headers( 21 ), 'the same in a header, for the copies that have no meta tag, beside core\'s own' );
[ $html, $robots ] = head( 11 );
ok( ! isset( $robots['noindex'] ) && false === strpos( $html, 'hreflang' ), 'its original stays indexable, and names no Spanish version' );

echo "\nGroup: a note the owner has read\n";
[ $es, $robots, $article, $graph ] = head( 20 );
ok( ! isset( $robots['noindex'] ), 'indexable' );
ok( array() === array_filter( array( 20, 10, 11, 4 ), static fn( $id ) => array( 'ETag' => '"x"' ) !== $headers( $id ) ), 'no robots header on it, on an English note (its Spanish one read or not) or on /notas/' );
meta( 21, '_sn_es_read', '1' );
ok( array( 'ETag' => '"x"' ) === $headers( 21 ) && ! isset( head( 21 )[1]['noindex'] ), 'marked as read, a note loses the header and the meta tag together' );
meta( 21, '_sn_es_read', '' );
$GLOBALS['is404'] = true;
ok( array( 'ETag' => '"x"' ) === $headers( 21 ), 'an address that is not found has no note to speak for' );
$GLOBALS['is404'] = false;
$alternates = '<link rel="alternate" hreflang="en" href="https://x.test/notes/read-one/">' . "\n" . '<link rel="alternate" hreflang="es" href="https://x.test/notas/leida/">';
ok( false !== strpos( $es, $alternates ), 'hreflang names both' );
[ $en, , $original ] = head( 10 );
ok( false !== strpos( $en, $alternates ), 'and so does its original' );
ok( false !== strpos( $es, 'property="og:type" content="article"' ) && false !== strpos( $es, 'property="og:locale" content="es_AR"' ) && false !== strpos( $es, 'article:published_time' ), 'Open Graph: an article, in es_AR, with its date' );
ok( false !== strpos( $es, 'property="og:title" content="Leida"' ), 'the title alone, as on every note' );
ok( false !== strpos( $es, '<meta name="description" content="Resumen 20">' ), 'its own description' );

echo "\nGroup: the Article\n";
ok( 'es-AR' === ( $article['inLanguage'] ?? '' ) && 'en-US' === ( $original['inLanguage'] ?? '' ), 'each in its language' );
ok( array( '@type' => 'Article', '@id' => 'https://x.test/notes/read-one/#article', 'url' => 'https://x.test/notes/read-one/' ) === ( $article['translationOfWork'] ?? null ) && $original['@id'] === $article['translationOfWork']['@id'], 'it names the English note it translates, by the @id that note\'s own page prints' );
ok( ! isset( $original['translationOfWork'] ) && $article['author'] === $original['author'], 'the original translates nothing; one author' );
ok( ! array_intersect( array( 'identifier', 'sameAs' ), array_keys( $article ) ) && false === strpos( $es, 'ClaimReview' ) && false === strpos( $es, 'verification-manifest' ), 'no record, no DOI, no claim review' );
ok( array( 'es-AR' ) === array_values( array_unique( array_column( array_filter( $graph, static fn( $n ) => 'WebPage' === $n['@type'] ), 'inLanguage' ) ) ), 'the page node is in Spanish too' );
[ , , $orphan ] = head( 24 );
ok( 'es-AR' === $orphan['inLanguage'] && ! isset( $orphan['translationOfWork'] ), 'without its original it names none' );
$GLOBALS['site'][10]->post_status = 'draft'; $GLOBALS['changed']++;
[ $es, , $article ] = head( 20 );
ok( ! isset( $article['translationOfWork'] ) && false === strpos( $es, 'hreflang' ), 'nor one that is not published' );

echo "\nGroup: feeds\n";
$query = static function ( $feed, $type ) {
	$q = new class( $feed, $type ) {
		public $set = array(); private $feed; private $type;
		public function __construct( $feed, $type ) { $this->feed = $feed; $this->type = $type; }
		public function is_feed() { return $this->feed; }
		public function get( $k ) { return 'post_type' === $k ? $this->type : ''; }
		public function set( $k, $v ) { $this->set[ $k ] = $v; }
	};
	do_action( 'pre_get_posts', $q );
	return $q->set;
};
ok( array( 'post__in' => array( 0 ) ) === $query( true, 'sn_note_es' ) && array( 'post__in' => array( 0 ) ) === $query( true, array( 'post', 'sn_note_es' ) ), 'a feed asked for the Spanish notes is empty' );
ok( array() === $query( true, '' ) && array() === $query( true, 'post' ) && array() === $query( false, 'sn_note_es' ), 'the site\'s feeds and the Spanish note itself are untouched' );

echo "\nGroup: a search over REST\n";
$found = static fn( $asked, $types ) => apply_filters( 'rest_post_search_query', array( 'post_type' => $types, 's' => 'x' ), array( 'subtype' => $asked ) );
ok( array( 'post_type' => array( 'post', 'page' ), 's' => 'x' ) === $found( array( 'any' ), array( 'post', 'sn_note_es', 'page' ) ), 'one over every type leaves the Spanish notes out, as the search of the site does' );
ok( array( 'sn_note_es' ) === $found( array( 'sn_note_es' ), array( 'sn_note_es' ) )['post_type'] && array( 'post' ) === $found( array( 'post' ), array( 'post' ) )['post_type'], 'one that names its type gets that type' );

done();
