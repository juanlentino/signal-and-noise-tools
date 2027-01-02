<?php
/**
 * Signal & Noise Tools: the Pages in Spanish, what the engine does for a Page
 * and not for a note: its fixed address and title (bilingual-pages.php), the
 * first time, the search fields of /provenance/, which are settings, and the
 * date of a Scheduled block, which turns for both.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Does this English post take its Spanish side with it? A note does, and a Page
 * whose Spanish one is translated or coded. One that the owner wrote does not.
 *
 * @param mixed $post A post.
 * @return bool
 */
function sn_note_es_leads( $post ): bool {
	if ( ! $post instanceof WP_Post || 'page' !== $post->post_type ) {
		return $post instanceof WP_Post && 'post' === $post->post_type;
	}
	$is_spanish = sn_lang_en_counterpart( $post->ID ) || sn_lang_page_is_made( $post->ID );
	return ! $is_spanish && in_array( sn_lang_page_kind( $post->ID ), array( 'translated', 'coded' ), true );
}

/**
 * The English Pages that have or can have a Spanish one, in the order of the
 * map, then those that are not in it, or no longer.
 *
 * @return int[]
 */
function sn_note_es_all_pages(): array {
	$ids = array_map( static fn( $path ) => (int) ( get_page_by_path( $path )->ID ?? 0 ), array_keys( sn_lang_pages() ) );
	$ids = array_merge( $ids, array_keys( sn_note_es_map( array( 'publish', 'draft' ), 'page' ) ) );
	return array_values( array_filter( array_unique( $ids ), static fn( $id ) => $id && get_post( $id ) ) );
}

/** Those the engine translates, in the same order. @return int[] */
function sn_note_es_pages(): array {
	return array_values( array_filter( sn_note_es_all_pages(), static fn( $id ) => sn_note_es_translatable( get_post( $id ) ) ) );
}

/**
 * What the Spanish side has without a translation: the summary written before
 * the engine, for a note; the title of the map, for a Page. A Page that keeps
 * its English title keeps the English search title too.
 *
 * @param WP_Post $en English note or Page.
 * @return array<string,string> Field => plain text.
 */
function sn_note_es_given( WP_Post $en ): array {
	if ( 'page' !== $en->post_type ) {
		return array_filter( array( 'excerpt' => sn_note_es_known_excerpt( $en->post_name ) ) );
	}
	$title = (string) ( sn_lang_page_row( $en->ID, sn_note_es_any( $en->ID ) )['title'] ?? '' );
	return '=' === $title ? array( 'title' => (string) $en->post_title, 'seo_title' => sn_note_es_search_fields( $en )['seo_title'] ) : array_filter( array( 'title' => $title ) );
}

/**
 * The search title and description the English side ships. /provenance/ takes
 * them from the settings (sn_seo_meta_for_current_view()).
 *
 * @param WP_Post $en English note or Page.
 * @return array{seo_title:string,description:string}
 */
function sn_note_es_search_fields( WP_Post $en ): array {
	$settings = 'page' === $en->post_type && 'provenance' === $en->post_name;
	return array(
		'seo_title'   => $settings ? (string) sn_setting( 'seo_copy.provenance_title', '' ) : sn_post_settings_get_seo_title( $en->ID ),
		'description' => $settings ? (string) sn_setting( 'seo_copy.provenance_description', '' ) : sn_post_settings_get_description( $en->ID ),
	);
}

/**
 * Why a Page's Spanish one cannot be made now, or null: its address is taken,
 * or its parent is not there yet.
 *
 * @param WP_Post $en English note or Page with no Spanish one.
 * @return WP_Error|null
 */
function sn_note_es_no_place( WP_Post $en ): ?WP_Error {
	$path = 'page' === $en->post_type ? (string) ( sn_lang_page_row( $en->ID )['path'] ?? '' ) : '';
	$why  = '' === $path ? '' : sn_lang_address_refusal( $path, $en->ID );
	if ( 'no parent page' === $why ) {
		return new WP_Error( 'sn_note_es_parent', $why . ': /' . dirname( $path ) . '/' );
	}
	return '' === $why ? null : new WP_Error( 'sn_note_es_address', $why . ': /' . $path . '/' );
}

/**
 * A new Spanish side as wp_insert_post() takes it, but its text.
 *
 * @param WP_Post $en    English note or Page.
 * @param string  $title Its Spanish title.
 * @return array
 */
function sn_note_es_new_row( WP_Post $en, string $title ): array {
	$row = array(
		'post_type'      => SN_NOTE_ES_TYPE,
		'post_status'    => 'draft',
		'post_name'      => sn_note_es_slug( $title ),
		'post_author'    => (int) $en->post_author,
		'post_date'      => $en->post_date,
		'post_date_gmt'  => $en->post_date_gmt,
		'comment_status' => 'closed',
		'ping_status'    => 'closed',
	);
	if ( 'page' !== $en->post_type ) {
		return $row;
	}
	$path = sn_lang_page_row( $en->ID )['path'];
	return array( 'post_type' => 'page', 'post_name' => basename( $path ), 'post_parent' => sn_lang_parent_page( $path, $en->ID ) ) + $row;
}

/**
 * Once, on the first admin page with a theme that can show them: each Page to
 * translate goes to the queue, which runs only if the owner had started it, and
 * the notes translated so far get the marks of sn_note_es_remember().
 */
function sn_note_es_queue_pages(): void {
	$done = (array) get_option( SN_LANG_SEED_OPT, array() );
	if ( isset( $done['queued'] ) || ! sn_lang_pages_ready() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	update_option( SN_LANG_SEED_OPT, array( 'queued' => time() ) + $done, false );
	foreach ( sn_note_es_map( array( 'publish', 'future', 'draft' ) ) as $en_id => $es_id ) {
		sn_note_es_remember( $en_id, $es_id );
	}
	foreach ( sn_note_es_pending( 'page' ) as $id ) {
		sn_note_es_give_place( $id );
	}
	sn_note_es_arm();
}
add_action( 'admin_init', 'sn_note_es_queue_pages', 20 ); // After the seed.

/**
 * Those marked out of date before the queue could follow them take their place
 * in it. Once for all of them, when the ones in line get the marks they lack;
 * after that, with nothing in the queue, for any that is still marked and that
 * no pass has settled: an earlier version of the plugin leaves them so, and so
 * does a first time that stopped half way.
 */
function sn_note_es_queue_stale(): void {
	$done = (array) get_option( SN_LANG_SEED_OPT, array() );
	$once = ! isset( $done['stale'] );
	if ( ( ! $once && ( wp_next_scheduled( SN_NOTE_ES_HOOK ) || '' === sn_note_es_queue()['state'] ) ) || ! sn_note_es_ready() || ! current_user_can( 'publish_pages' ) ) {
		return;
	}
	$all = array( 'publish', 'future', 'draft' );
	if ( $once ) {
		foreach ( sn_note_es_map( $all ) + sn_note_es_map( $all, 'page' ) as $en_id => $es_id ) {
			sn_note_es_remember( $en_id, $es_id );
			sn_note_es_follow( $en_id );
		}
		wp_cache_delete( SN_LANG_SEED_OPT, 'options' ); // Read again: another step may have written in it meanwhile.
		update_option( SN_LANG_SEED_OPT, array( 'stale' => time() ) + (array) get_option( SN_LANG_SEED_OPT, array() ), false );
		return;
	}
	foreach ( get_posts( array( 'post_type' => array( SN_NOTE_ES_TYPE, 'page' ), 'post_status' => $all, 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'meta_key' => SN_NOTE_ES_STALE, 'meta_value' => '1' ) ) as $es_id ) { // phpcs:ignore WordPress.DB.SlowDBQuery -- admin only, with an empty queue; most often none.
		$en_id = sn_lang_en_counterpart( $es_id );
		if ( $en_id && ! in_array( sn_note_es_state( $en_id )['state'], array( 'queued', 'working', 'failed' ), true ) ) {
			sn_note_es_follow( $en_id );
		}
	}
}
add_action( 'admin_init', 'sn_note_es_queue_stale', 21 );

add_action(
	'update_option_sn_settings', // SN_SETTINGS_OPTION.
	static function ( $was, $is ) {
		$copy = static fn( $all ) => array_intersect_key( (array) ( is_array( $all ) ? ( $all['seo_copy'] ?? array() ) : array() ), array( 'provenance_title' => 1, 'provenance_description' => 1 ) );
		$page = $copy( $was ) !== $copy( $is ) ? get_page_by_path( 'provenance' ) : null;
		if ( $page ) {
			if ( function_exists( 'sn_setting_reset_cache' ) ) {
				sn_setting_reset_cache();
			}
			sn_note_es_follow( $page->ID );
		}
	},
	10,
	2
);

/**
 * A Scheduled block opened or closed: look at the English side again, and clear
 * the Spanish address, which has no row of its own.
 *
 * @param int $row_id The schedule's row; `target_ref` names the post that holds the block.
 */
function sn_note_es_on_window( $row_id ): void {
	$en = (int) ( sn_schedule_get( (int) $row_id )['target_ref'] ?? 0 );
	sn_note_es_follow( $en );
	$es = $en ? get_post( sn_note_es_any( $en ) ) : null;
	if ( $es && 'publish' === $es->post_status ) {
		sn_note_es_purge( $es );
	}
}
add_action( 'sn_schedule_fire', 'sn_note_es_on_window', 20 );
