<?php
/**
 * Signal & Noise Tools: seed the Spanish storefront pages, once each. The
 * first five are DRAFTS with empty bodies. A draft shows no toggle and no
 * hreflang; the owner writes the Spanish copy and publishes each page when it
 * is ready. Until its body is written, a published Spanish page shows the
 * English body.
 *
 * The two contact pages come written (inc/seed-content/contacto*.html) and
 * published: the Spanish menu and the service pages lead there.
 *
 * The list of notes, /notas/, is published too, with its description and no
 * body: the theme draws it. It joins the map when the installed theme says it
 * can (add_theme_support( 'sn-notes-in-spanish' )), so the plugin and the
 * theme can be updated in either order.
 *
 * A slug already taken (by any page, or by an entry in the redirect map) is
 * skipped, never overwritten; the skips are kept in the flag option.
 *
 * Loaded by inc/bilingual.php. See that file's header for the model.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_LANG_SEED_OPT  = 'sn_spanish_pages_seeded_v1';
const SN_LANG_SEED_LOCK = 'sn_spanish_pages_seed_lock';

/**
 * Spanish path => [ Spanish title, English page path ('' = the front page),
 * and for a page that is published: its text's file ('' = the theme draws it)
 * and its description ].
 *
 * @return array<string,array{0:string,1:string,2?:string,3?:string}>
 */
function sn_lang_seed_map() {
	$map = array(
		'inicio'    => array( 'Inicio', '' ),
		'sobre-mi'  => array( 'Sobre mí', 'about' ),
		'musica'    => array( 'Música', 'music' ),
		'servicios' => array( 'Servicios', 'services' ),
		'cv'        => array( 'Curriculum vitae', 'resume' ), // 2026-10-15: the owner's call, "CV" as Argentines say it.
		'contacto'  => array( 'Contacto', 'contact', 'contacto.html', 'Contacto para consultas sobre la investigación de procedencia, prensa, charlas, reservas de estudio en Panacea, Buenos Aires, producción a distancia y contratación.' ),
		'contacto/personal' => array( 'Mensajes personales', 'contact/personal', 'contacto-personal.html', 'Por qué los mensajes que piden llamadas, reuniones o favores reciben un no, y qué canales de la página de contacto reciben una respuesta real.' ),
	);
	if ( current_theme_supports( 'sn-notes-in-spanish' ) ) {
		$map['notas'] = array( 'Notas', 'notes', '', 'Notas de trabajo sobre música, IA y la infraestructura que hay detrás. Escribo cuando hay algo que vale la pena contar.' );
	}
	return $map;
}

/**
 * One page as wp_insert_post() takes it: an empty draft, or, when it has a
 * description, a published page. A written page shows the English page's own
 * form, so its text names no form number.
 *
 * @param string $path Spanish path.
 * @param array  $spec One sn_lang_seed_map() row.
 * @param int    $en   English page id.
 * @return array|string The row, or why it cannot be made.
 */
function sn_lang_seed_row( $path, $spec, $en ) {
	$row = array(
		'post_type'    => 'page',
		'post_status'  => 'draft',
		'post_title'   => $spec[0],
		'post_name'    => basename( $path ),
		'post_content' => '',
		'meta_input'   => array( SN_LANG_PAIR_META => $en ),
	);
	if ( basename( $path ) !== $path ) {
		$row['post_parent'] = (int) ( get_page_by_path( dirname( $path ) )->ID ?? 0 );
		if ( $row['post_parent'] < 1 ) {
			return 'no parent page';
		}
	}
	if ( empty( $spec[3] ) ) {
		return $row;
	}
	$body = '' === $spec[2] ? '' : trim( (string) file_get_contents( __DIR__ . '/seed-content/' . $spec[2] ) );
	if ( false !== strpos( $body, '[contact_form]' ) ) {
		if ( ! preg_match( '/\[allterrain_form [^\]]*\]/', (string) get_post_field( 'post_content', $en ), $form ) ) {
			return 'no form on the English page';
		}
		$body = str_replace( '[contact_form]', $form[0], $body );
	}
	$row['post_status']  = 'publish';
	$row['post_content'] = $body;
	$row['post_excerpt'] = $spec[3];
	$row['meta_input']['_sn_meta_description'] = $spec[3];
	$template = (string) get_post_meta( $en, '_wp_page_template', true );
	if ( '' !== $template ) {
		$row['meta_input']['_wp_page_template'] = $template;
	}
	return $row + array( 'comment_status' => 'closed', 'ping_status' => 'closed' );
}

/**
 * /contacto/ shows the availability line, which has had an English text only.
 * Fill its Spanish field while it is empty and the English is the text this
 * translates; any other English is left for the owner to put in Spanish.
 */
function sn_lang_seed_availability() {
	$settings = get_option( SN_SETTINGS_OPTION, array() );
	if ( ! is_array( $settings ) || 'Available for any type of work' !== trim( (string) ( $settings['identity']['availability'] ?? '' ) ) || ! empty( $settings['identity']['availability_es'] ) ) {
		return;
	}
	$settings['identity']['availability_es'] = 'Disponible para todo tipo de trabajo';
	update_option( SN_SETTINGS_OPTION, $settings );
}

add_action( 'admin_init', 'sn_lang_seed_pages' );

/**
 * Create the Spanish drafts not yet handled. SN_LANG_SEED_OPT records every
 * slug created or skipped, so a slug added to the map later (cv, 2026-10-15)
 * is seeded on the next admin load and the others are never retried.
 */
function sn_lang_seed_pages() {
	$prev = get_option( SN_LANG_SEED_OPT );
	$prev = is_array( $prev ) ? $prev : array();
	$done = array_keys( (array) ( $prev['created'] ?? array() ) + (array) ( $prev['skipped'] ?? array() ) );
	$todo = array_diff( array_keys( sn_lang_seed_map() ), $done );
	if ( ! $todo || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	// A lock first: two admin requests at once (heartbeat beside a page load)
	// must not both insert. add_option() is false when the row already exists;
	// a lock older than ten minutes is a crashed run and is taken over.
	$lock = (int) get_option( SN_LANG_SEED_LOCK, 0 );
	if ( $lock ) {
		if ( $lock > time() - 600 ) {
			return;
		}
		delete_option( SN_LANG_SEED_LOCK );
	}
	if ( ! add_option( SN_LANG_SEED_LOCK, time(), '', false ) ) {
		return;
	}
	$result = array(
		'created' => (array) ( $prev['created'] ?? array() ),
		'skipped' => (array) ( $prev['skipped'] ?? array() ),
	);
	foreach ( array_intersect_key( sn_lang_seed_map(), array_flip( $todo ) ) as $slug => $spec ) {
		$en = '' === $spec[1] ? (int) get_option( 'page_on_front' ) : (int) ( get_page_by_path( $spec[1] )->ID ?? 0 );
		if ( $en < 1 ) {
			$result['skipped'][ $slug ] = 'no English page';
			continue;
		}
		$taken = get_page_by_path( $slug, OBJECT, array( 'page', 'post' ) );
		if ( $taken ) {
			$result['skipped'][ $slug ] = (int) get_post_meta( $taken->ID, SN_LANG_PAIR_META, true ) === $en ? 'already paired' : 'slug taken';
			continue;
		}
		if ( sn_redirect_target( '/' . $slug ) ) {
			$result['skipped'][ $slug ] = 'redirect exists';
			continue;
		}
		$row = sn_lang_seed_row( $slug, $spec, $en );
		if ( is_string( $row ) ) {
			$result['skipped'][ $slug ] = $row;
			continue;
		}
		$id = wp_insert_post( wp_slash( $row ), true );
		if ( is_wp_error( $id ) ) {
			$result['skipped'][ $slug ] = $id->get_error_message();
			continue;
		}
		$result['created'][ $slug ] = (int) $id;
	}
	if ( in_array( 'contacto', $todo, true ) && isset( $result['created']['contacto'] ) ) {
		sn_lang_seed_availability();
	}
	update_option( SN_LANG_SEED_OPT, $result + array( 'at' => time() ), false );
	delete_option( SN_LANG_SEED_LOCK );
}
