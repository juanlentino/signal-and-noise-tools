<?php
/**
 * inc/entity-fields.php: the post-settings meta and the Spanish pair meta as
 * read-only fields in core 7.2's Entity Fields API.
 *
 * Run: php tests/entity-fields.php
 */

if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
define( 'ABSPATH', '/' );
$pass = 0;
$fail = 0;
function ok( $c, $m ) { global $pass, $fail; if ( $c ) { $pass++; echo "PASS: $m\n"; } else { $fail++; echo "FAIL: $m\n"; } }
$GLOBALS['__actions'] = array();
function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['__actions'][ $h ][] = $cb; }
function __( $s, $d = null ) { return $s; }
$GLOBALS['__meta'] = array();
function registered_meta_key_exists( $object_type, $key, $subtype = '' ) { return 'post' === $object_type && in_array( $key, $GLOBALS['__meta'][ $subtype ] ?? array(), true ); }
$GLOBALS['__registered'] = array();

require __DIR__ . '/../inc/entity-fields.php';

echo "\n-- the map matches the registered meta, key for key --\n";
$map = snt_entity_field_map();
$src = file_get_contents( __DIR__ . '/../inc/post-settings.php' );
preg_match_all( "/'(_sn_[a-z_]+)'/", substr( $src, (int) strpos( $src, 'function sn_post_settings_register_meta' ), (int) strpos( $src, 'function sn_post_settings_sanitize_focus_keyword' ) - (int) strpos( $src, 'function sn_post_settings_register_meta' ) ), $m );
$registered = array_values( array_unique( $m[1] ) );
preg_match( "/const SN_LANG_PAIR_META = '(_sn_[a-z_]+)'/", (string) file_get_contents( __DIR__ . '/../inc/bilingual.php' ), $pair );
$registered[] = $pair[1] ?? 'MISSING';
sort( $registered );
$mapped = array_keys( $map );
sort( $mapped );
ok( count( $registered ) >= 15, 'the scan found the registrations (' . count( $registered ) . ' keys): a scan that found nothing would pass anything' );
ok( $registered === $mapped, 'every registered key has a field and every field is a registered key' . ( $registered === $mapped ? '' : ' (diff: ' . implode( ',', array_merge( array_diff( $registered, $mapped ), array_diff( $mapped, $registered ) ) ) . ')' ) );

echo "\n-- a field --\n";
$GLOBALS['__meta'] = array( 'post' => array( '_sn_noindex', '_sn_seo_title', '_sn_canonical_url' ), 'page' => array( '_sn_noindex', '_sn_en_counterpart' ) );
$post = snt_entity_fields_for( 'post' );
ok( 3 === count( $post ), 'only the keys registered for that post type become fields' );
$by = array();
foreach ( $post as $f ) { $by[ $f['id'] ] = $f; }
ok( isset( $by['meta._sn_noindex'] ), 'the id is meta.<key>: DataViews reads a dotted id as a path into the record, so no script module is needed' );
ok( 'boolean' === $by['meta._sn_noindex']['type'] && 'text' === $by['meta._sn_seo_title']['type'] && 'url' === $by['meta._sn_canonical_url']['type'], 'types are core\'s own: boolean, text, url' );
foreach ( $post as $f ) {
	ok( true === $f['readOnly'] && false === $f['enableSorting'] && false === $f['filterBy'], $f['id'] . ' is read-only, not sortable and not filterable: the REST API cannot sort or filter by this meta, and editing stays in the existing panel' );
	ok( array( 'id', 'type', 'label', 'readOnly', 'enableSorting', 'filterBy' ) === array_keys( $f ) && '' !== $f['label'], $f['id'] . ' is plain data with a label' );
}
$page = snt_entity_fields_for( 'page' );
ok( array( 'meta._sn_noindex', 'meta._sn_en_counterpart' ) === array_column( $page, 'id' ) && 'integer' === $page[1]['type'], 'the Spanish pair meta is a page field, an integer' );
ok( array() === snt_entity_fields_for( 'attachment' ), 'a post type with none of the meta: no fields' );

echo "\n-- registration --\n";
ok( in_array( 'snt_entity_fields_register', $GLOBALS['__actions']['wp_entity_fields_api_init'] ?? array(), true ), 'hooked on wp_entity_fields_api_init, the only place core accepts a registration' );
snt_entity_fields_register();
ok( array() === $GLOBALS['__registered'], 'a WordPress without the Entity Fields API: nothing is called' );
eval( 'function wp_register_entity_fields( $origin, $kind, $name, $fields, $module = null ) { $GLOBALS["__registered"][] = compact( "origin", "kind", "name", "fields", "module" ); return array_column( $fields, "id" ); }' );
snt_entity_fields_register();
ok( 2 === count( $GLOBALS['__registered'] ), 'post and page each get one call' );
$r = $GLOBALS['__registered'][0];
ok( 'signal-and-noise-tools' === $r['origin'] && 'postType' === $r['kind'] && 'post' === $r['name'] && null === $r['module'], 'origin is the plugin slug, kind postType, and no script module' );
$own = (string) file_get_contents( __DIR__ . '/../inc/entity-fields.php' );
ok( false === strpos( $own, 'wp_update_entity_fields(' ) && false === strpos( $own, 'wp_unregister_entity_fields(' ) && false === strpos( $own, 'get_entity_view_config' ), 'core\'s own fields and default views are not changed, removed or reordered' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
