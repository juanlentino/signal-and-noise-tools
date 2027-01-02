<?php
/**
 * Which files know the post type of the notes in Spanish. A count of notes, a
 * health scan, a list of related notes, a feed or a map of the site asks for
 * 'post' by name, so it holds the English notes only. Two things keep that true
 * and both are read here from the sources: nothing asks for every type, and a
 * file that names the new type is on this list, with its reason.
 *
 * Run: php tests/note-es-scope.php
 */
if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) { http_response_code( 404 ); exit; }

$pass = 0; $fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "  ok  - $m\n"; } else { $fail++; echo "  FAIL - $m\n"; } }

const NAMES_IT = array(
	'inc/admin-post-actions/indexnow.php'      => 'sent while its English one is listed',
	'inc/analytics-rows-fetch.php'             => 'the owner sees visits by address',
	'inc/bilingual-routes.php'                 => 'the addresses under the list, and its feed',
	'inc/bilingual.php'                        => 'language and pairing',
	'inc/citations-endpoint.php'               => 'no reply inbox on a Spanish note',
	'inc/cloudflare-purge-record.php'          => 'cleared by its own tag',
	'inc/health-check-search-titles.php'       => 'the length of its search title',
	'inc/indexable.php'                        => 'indexable while its English one is; the sitemap and IndexNow read its list',
	'inc/indexnow.php'                         => 'sent while its English one is listed',
	'inc/og-card-generator-hooks-parts.php'    => 'its card',
	'inc/og-card-generator-resolve-parts.php'  => 'its card is in Spanish',
	'inc/post-settings.php'                    => 'its search title and description',
	'inc/public-stats-paths.php'               => 'named in public while its English one is listed',
	'inc/public-stats.php'                     => 'named in public while its English one is listed',
	'inc/reading-time.php'                     => 'its reading time',
	'inc/rest-hardening-policy.php'            => 'no body for an anonymous reader of REST',
	'inc/seo-meta-parts.php'                   => 'its title tag',
	'inc/seo-og-parts.php'                     => 'an article',
	'inc/seo-schema-pages-parts.php'           => 'its Article',
	'inc/sitemap.php'                          => 'listed while its English one is',
);

$root   = dirname( __DIR__ );
$naming = array();
$every  = array();
$read   = 0;
foreach ( array( 'inc', 'apps' ) as $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( "$root/$dir", FilesystemIterator::SKIP_DOTS ) ) as $file ) {
		if ( 'php' !== $file->getExtension() ) { continue; }
		$read++;
		$code = '';
		foreach ( token_get_all( (string) file_get_contents( $file->getPathname() ) ) as $t ) { // the code, without its comments.
			$code .= is_array( $t ) ? ( in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : $t[1] ) : $t;
		}
		$path = substr( $file->getPathname(), strlen( $root ) + 1 );
		if ( preg_match( '/sn_note_es\b|SN_NOTE_ES_TYPE|SN_INDEXABLE_TYPES/', $code ) && false === strpos( basename( $path ), 'note-es' ) ) { $naming[] = $path; }
		if ( preg_match( '/\bget_post_types\s*\(|[\'"]post_type[\'"]\s*(=>|\]\s*=)\s*[\'"]any[\'"]/', $code ) ) { $every[] = $path; }
	}
}
sort( $naming );

ok( $read > 500, "$read files read" );
ok( array() === $every, 'none asks for every post type ' . implode( ', ', $every ) );
ok( array() === array_diff( $naming, array_keys( NAMES_IT ) ), 'a file that names the type is on the list ' . implode( ', ', array_diff( $naming, array_keys( NAMES_IT ) ) ) );
ok( array() === array_diff( array_keys( NAMES_IT ), $naming ), 'and every file on the list names it ' . implode( ', ', array_diff( array_keys( NAMES_IT ), $naming ) ) );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
