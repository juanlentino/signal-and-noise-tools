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
 * The Pages whose words code prints (bilingual-pages.php, kind `coded`) join it
 * the same way, when the theme says sn-pages-in-spanish: published, with the
 * English body, which is only a shortcode.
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
 * and for a page that is published: its text's file ('' = the theme draws it,
 * '=' = the English page's body) and its description ].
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
		'contacto'  => array( 'Contacto', 'contact', 'contacto.html', 'Contacto por la investigación sobre la Firma de Origen, prensa, charlas, reservas de estudio en Panacea, Buenos Aires, producción a distancia y contratación.' ),
		'contacto/personal' => array( 'Mensajes personales', 'contact/personal', 'contacto-personal.html', 'Por qué los mensajes que piden llamadas, reuniones o favores reciben un no, y qué canales de la página de contacto reciben una respuesta real.' ),
	);
	if ( current_theme_supports( 'sn-notes-in-spanish' ) ) {
		$map['notas'] = array( 'Notas', 'notes', '', 'Notas de trabajo sobre música, IA y la infraestructura que hay detrás. Escribo cuando hay algo que vale la pena contar.' );
	}
	foreach ( sn_lang_pages_ready() ? sn_lang_pages() : array() as $english => $page ) {
		if ( 'coded' === $page['kind'] ) {
			$map[ $page['path'] ] = array( $page['title'], $english, '=', $page['description'] );
		}
	}
	return $map;
}

/** The English page of a sn_lang_seed_map() row, by id, or 0. */
function sn_lang_seed_english( array $spec ): int {
	return '' === $spec[1] ? (int) get_option( 'page_on_front' ) : (int) ( get_page_by_path( $spec[1] )->ID ?? 0 );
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
		$row['post_parent'] = sn_lang_parent_page( $path, $en ); // sn_lang_address_refusal() saw it.
	}
	if ( empty( $spec[3] ) ) {
		return $row;
	}
	$coded = '=' === $spec[2];
	if ( $coded && ! sn_post_text_is_public( get_post( $en ) ) ) {
		return 'English page is not public';
	}
	if ( $coded && 'coded' !== sn_lang_page_kind( $en ) ) {
		return 'the engine translates it';
	}
	$body = $coded ? (string) get_post_field( 'post_content', $en ) : ( '' === $spec[2] ? '' : trim( (string) file_get_contents( __DIR__ . '/seed-content/' . $spec[2] ) ) );
	$body = $coded && sn_lang_has_own_text( $body ) ? '' : $body;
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
	if ( '' !== $template && ( ! $coded || 'page-' . basename( $spec[1] ) !== $template ) ) { // That one is the English slug's own; bilingual-render.php puts it second.
		$row['meta_input']['_wp_page_template'] = $template;
	}
	if ( $coded && get_post_meta( $en, '_sn_noindex', true ) ) {
		$row['meta_input']['_sn_noindex'] = '1';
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
	$map  = sn_lang_seed_map();
	$todo = array_diff( array_keys( $map ), $done );
	$todo = array_filter( $todo, static fn( $path ) => false === strpos( $path, '/' ) || in_array( dirname( $path ), $todo, true ) || sn_lang_parent_page( $path, sn_lang_seed_english( $map[ $path ] ) ) ); // A child waits for its parent, and writes nothing meanwhile.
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
	sn_cf_purge_together( static function () use ( $map, $todo, &$result ) {
		foreach ( array_intersect_key( $map, array_flip( $todo ) ) as $slug => $spec ) {
			$en = sn_lang_seed_english( $spec );
			if ( $en < 1 ) {
				$result['skipped'][ $slug ] = 'no English page';
				continue;
			}
			$why = sn_lang_address_refusal( $slug, $en );
			if ( 'no parent page' === $why ) {
				continue; // Not written down: the next admin page asks again.
			}
			$row = '' === $why ? sn_lang_seed_row( $slug, $spec, $en ) : $why;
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
	} );
	if ( in_array( 'contacto', $todo, true ) && isset( $result['created']['contacto'] ) ) {
		sn_lang_seed_availability();
	}
	update_option( SN_LANG_SEED_OPT, $result + array( 'at' => time() ) + $prev, false );
	delete_option( SN_LANG_SEED_LOCK );
}
