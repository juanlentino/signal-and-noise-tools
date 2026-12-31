<?php
/**
 * Signal & Noise Tools: the notes in Spanish, their addresses, and the step that
 * brings the stored ones up to date, once, on an admin page after an update.
 *
 * An address comes from the Spanish title. A figure said the Spanish way keeps
 * its two parts: the decimal comma becomes a dash, as core does with the point
 * of "3.3".
 *
 * Loaded by inc/note-es-translate.php.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/note-es-rename-table.php';
require_once __DIR__ . '/note-es-rename.php';

/** The address of a Spanish title: "3,3 por ciento" is 3-3-por-ciento. */
function sn_note_es_slug( string $title ): string {
	return sanitize_title( (string) preg_replace( '/(?<=\d),(?=\d)/', '-', $title ) );
}

/**
 * The notes with a decimal comma in the title, as rows of sn_note_es_renames():
 * the address core makes of it => the one of sn_note_es_slug(). A note at an
 * address that a person chose is at neither.
 */
function sn_note_es_comma_rows(): array {
	$rows = array();
	foreach ( sn_note_es_map( array( 'publish', 'future', 'draft' ) ) as $id ) {
		$title = (string) get_post( $id )->post_title;
		if ( sn_note_es_slug( $title ) !== sanitize_title( $title ) ) {
			$rows[ SN_NOTE_ES_SLUG . '/' . sanitize_title( $title ) ] = array( 'address' => SN_NOTE_ES_SLUG . '/' . sn_note_es_slug( $title ) );
		}
	}
	return $rows;
}

/**
 * The rows still to do, or null with nothing left. The seed's option holds what
 * was done: `renamed`, each old address with its row as it was then, and
 * `mended`, the time of the first run, which looks at the commas too.
 */
function sn_note_es_mend_left(): ?array {
	$kept = (array) get_option( SN_LANG_SEED_OPT, array() );
	$done = (array) ( $kept['renamed'] ?? array() );
	$rows = array_filter( sn_note_es_renames(), static fn( $row, $old ) => ( $done[ $old ] ?? null ) !== $row, ARRAY_FILTER_USE_BOTH );
	return $rows || ! isset( $kept['mended'] ) ? $rows : null;
}

/**
 * Do what is left. One admin page at a time, and it is written down as done at
 * the end: a page that ends halfway leaves the rest to the next one.
 */
function sn_note_es_mend(): void {
	if ( null === sn_note_es_mend_left() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	sn_mcp_rw_alone(
		SN_LANG_SEED_OPT,
		'options',
		static function ( $free ) {
			$rows = $free ? sn_note_es_mend_left() : null;
			if ( null === $rows ) {
				return; // Another admin page has it in hand, or has just done it.
			}
			$rows += isset( ( (array) get_option( SN_LANG_SEED_OPT, array() ) )['mended'] ) ? array() : sn_note_es_comma_rows();
			uksort( $rows, static fn( $a, $b ) => substr_count( $b, '/' ) <=> substr_count( $a, '/' ) ); // What is below another goes first, while its old address is whole.
			$why = array();
			sn_cf_purge_together(
				static function () use ( $rows, &$why ) {
					foreach ( $rows as $old => $row ) {
						try {
							$why[ $old ] = sn_note_es_rename( $old, $row );
						} catch ( Throwable $e ) { // A hook of the save failed. The admin page opens all the same.
							$why[ $old ] = $e->getMessage();
							sn_note_es_old_address( $old, basename( $row['address'] ) );
						}
					}
				}
			);
			sn_note_es_mended( $rows, $why );
		}
	);
}
add_action( 'admin_init', 'sn_note_es_mend', 20 );

/**
 * Write down what was done, beside what the seed made and what it could not: a
 * reason goes with those of the seed, and a Page of the seed keeps its place in
 * its list under the new address.
 *
 * @param array $rows Old address => its row.
 * @param array $why  Old address => '' or a reason.
 */
function sn_note_es_mended( array $rows, array $why ): void {
	wp_cache_delete( SN_LANG_SEED_OPT, 'options' );
	$kept = (array) get_option( SN_LANG_SEED_OPT, array() );
	foreach ( $rows as $old => $row ) {
		$new = $row['address'];
		if ( '' !== $why[ $old ] ) {
			$kept['skipped'][ $new ] = $why[ $old ];
		} elseif ( $new !== $old && isset( $kept['created'][ $old ] ) ) {
			$kept['created'][ $new ] = $kept['created'][ $old ];
			unset( $kept['created'][ $old ], $kept['skipped'][ $new ] );
		}
		$kept['renamed'][ $old ] = $row;
	}
	update_option( SN_LANG_SEED_OPT, $kept + array( 'mended' => time() ), false );
}

/**
 * What a row did not do, for the card and the read tool: a note or Page that is
 * still at the address the row found it at, or has the title it had, and why. It
 * is not here once a person changed that by hand. No time is kept.
 *
 * @return array<int,array{id:int,title:string,reason:string,at:int}>
 */
function sn_note_es_not_renamed(): array {
	$kept = (array) get_option( SN_LANG_SEED_OPT, array() );
	$why  = array_filter( (array) ( $kept['skipped'] ?? array() ) );
	$out  = array();
	foreach ( $why ? sn_note_es_renames() + sn_note_es_comma_rows() : array() as $old => $row ) {
		$new = $row['address'];
		$es  = isset( $why[ $new ] ) && ( $kept['renamed'][ $old ] ?? null ) === $row ? sn_note_es_at( $old ) : null;
		if ( ! $es || ( $new === $old && ( $row['title'][0] ?? null ) !== $es->post_title ) ) {
			continue;
		}
		$reason = $new === $old
			/* translators: %s: the reason. */
			? sprintf( __( 'It did not get its new title: %s', 'signal-and-noise-tools' ), $why[ $new ] )
			/* translators: 1: an address, 2: the reason. */
			: sprintf( __( 'It did not move to %1$s: %2$s', 'signal-and-noise-tools' ), "/$new/", $why[ $new ] );
		$out[] = array( 'id' => $es->ID, 'title' => $es->post_title, 'reason' => $reason, 'at' => 0 );
	}
	return $out;
}
