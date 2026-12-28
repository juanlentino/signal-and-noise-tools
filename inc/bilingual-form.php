<?php
/**
 * Signal & Noise Tools: the contact form in Spanish on a Spanish page.
 *
 * It is the same form as on the English page, with the same fields, choice
 * values, spam checks and mail: only the words a visitor reads change, as the
 * page is drawn. Nothing Spanish is stored, and an entry and its mail read as
 * they do from /contact/.
 *
 * The browser sends the form to a REST route, which has no page to read the
 * language from, so the Spanish form carries one hidden field that says "es".
 * It chooses the language of the reply and nothing else.
 *
 * The words are in inc/bilingual-form-strings.php. Loaded by inc/bilingual.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/bilingual-form-strings.php';

const SN_LANG_FORM_FIELD = 'sn_form_lang';

/**
 * The form's definition with the words a visitor reads in Spanish. Values,
 * ids, rules and mail are untouched. Pure.
 *
 * @param array $schema A form schema (AllTerrain Forms).
 * @return array
 */
function sn_lang_form_schema( $schema ) {
	$es = sn_lang_form_owner_strings();
	$t  = static fn( $text ) => is_string( $text ) ? ( $es[ trim( $text ) ] ?? $text ) : $text;
	foreach ( (array) ( $schema['fields'] ?? array() ) as $i => $field ) {
		foreach ( array( 'label', 'placeholder', 'hint', 'content' ) as $key ) {
			if ( isset( $field[ $key ] ) ) {
				$schema['fields'][ $i ][ $key ] = $t( $field[ $key ] );
			}
		}
		foreach ( (array) ( $field['choices'] ?? array() ) as $c => $choice ) {
			$schema['fields'][ $i ]['choices'][ $c ]['label'] = $t( $choice['label'] ?? '' );
		}
	}
	if ( isset( $schema['settings']['submitLabel'] ) ) {
		$schema['settings']['submitLabel'] = $t( $schema['settings']['submitLabel'] );
	}
	return $schema;
}

/**
 * The forms plugin's own words, through WordPress's translation filters for
 * its text domain, the way a language pack would answer.
 */
function sn_lang_form_speak_spanish() {
	add_filter( 'gettext_allterrain-forms', 'sn_lang_form_gettext', 10, 2 );
	add_filter( 'ngettext_allterrain-forms', 'sn_lang_form_ngettext', 10, 4 );
	add_filter( 'alltfo_confirmation', 'sn_lang_form_confirmation' );
}

/**
 * @param string $translation What would be printed.
 * @param string $text        The English source.
 * @return string
 */
function sn_lang_form_gettext( $translation, $text ) {
	return sn_lang_form_plugin_strings()[ $text ] ?? $translation;
}

/**
 * @param string $translation What would be printed.
 * @param string $single      English, one.
 * @param string $plural      English, many.
 * @param int    $number      How many.
 * @return string
 */
function sn_lang_form_ngettext( $translation, $single, $plural, $number ) {
	return sn_lang_form_gettext( $translation, 1 === (int) $number ? $single : $plural );
}

/**
 * What a visitor sees after sending: the message in Spanish, or the Spanish
 * page when the form sends the visitor on to one.
 *
 * @param array $resolved { type, message, url, success }.
 * @return array
 */
function sn_lang_form_confirmation( $resolved ) {
	$resolved = (array) $resolved;
	$message  = trim( (string) ( $resolved['message'] ?? '' ) );
	if ( isset( sn_lang_form_owner_strings()[ $message ] ) ) {
		$resolved['message'] = sn_lang_form_owner_strings()[ $message ];
	}
	$target = empty( $resolved['url'] ) ? null : sn_lang_link_target( $resolved['url'] );
	if ( $target ) {
		$resolved['url'] = $target['url'];
	}
	return $resolved;
}

/**
 * A form sent from a Spanish page, on the plugin's REST route: answer in
 * Spanish. Runs before the route's own checks, so an expired form says so in
 * Spanish too.
 *
 * @param mixed           $response Untouched.
 * @param array           $handler  Unused.
 * @param WP_REST_Request $request  The request.
 * @return mixed
 */
function sn_lang_form_rest( $response, $handler, $request ) {
	if ( defined( 'ALLTFO_REST_NAMESPACE' ) && 0 === strpos( (string) $request->get_route(), '/' . ALLTFO_REST_NAMESPACE . '/' ) && 'es' === $request->get_param( SN_LANG_FORM_FIELD ) ) {
		sn_lang_form_speak_spanish();
	}
	return $response;
}
add_filter( 'rest_request_before_callbacks', 'sn_lang_form_rest', 10, 3 );

/**
 * A Spanish page: the plugin's words, before it handles a form sent without
 * JavaScript (it does that on `wp` at 10).
 */
function sn_lang_form_page() {
	if ( 'es' === sn_lang_current() ) {
		sn_lang_form_speak_spanish();
	}
}
add_action( 'wp', 'sn_lang_form_page', 5 );

/**
 * A Spanish page about to be drawn: the form's own words, the hidden field
 * and the words the browser uses. Not earlier: a form sent without JavaScript
 * has been stored and mailed by now, in the form's own words.
 */
function sn_lang_form_draw() {
	if ( 'es' !== sn_lang_current() || ! function_exists( 'alltfo_client_strings' ) ) {
		return;
	}
	add_filter( 'alltfo_normalize_schema', 'sn_lang_form_schema' );
	add_filter( 'alltfo_rendered_form', 'sn_lang_form_mark' );
	$words = array_intersect( (array) alltfo_client_strings(), sn_lang_form_plugin_strings() );
	wp_add_inline_script( 'allterrain-forms-config', 'Object.assign( window.allTerrainForms.i18n, ' . wp_json_encode( $words, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ) . ' );' );
}
add_action( 'wp_before_include_template', 'sn_lang_form_draw' );

/**
 * Add the hidden language field to a drawn form.
 *
 * @param string $html The form.
 * @return string
 */
function sn_lang_form_mark( $html ) {
	return str_replace( '</form>', '<input type="hidden" name="' . SN_LANG_FORM_FIELD . '" value="es"></form>', (string) $html );
}
