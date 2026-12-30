<?php
/**
 * Signal & Noise — admin POST handlers: music service credentials and sync.
 *
 * Each handler is fn( array $post ): string returning a ?sn_flash=… code, and
 * sn_admin_post_handlers() in inc/admin-post-handler.php reaches it BY NAME.
 *
 * Actions served: music_save, music_sync
 *
 * @package SignalNoiseTools
 * @since 12.21.2
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * v4.13.0 (Music Identity, T6): save ONE masked, constant-lockable credential.
 *
 * Shared by the Spotify client id + secret. Mirrors the cf_save per-field
 * pattern (locked fields skip; 'clear' deletes) BUT fixes the masked-skip check:
 * the obscured value is "••••" + last 4 chars, so the placeholder is detected
 * with 0 === strpos($v, '••••'), NOT substr($v, 0, 4) (a bullet is 3 bytes, so
 * substr cuts mid-character and the comparison never matches — which would
 * persist the literal placeholder). Returns the running $changed flag, OR'd with
 * whether THIS field actually changed (update_option returns false when the
 * value is identical, so an unedited save reports music_unchanged).
 *
 * @param array  $post    Raw $_POST.
 * @param string $field   POST field name.
 * @param string $opt     Option key.
 * @param string $const   wp-config constant name that locks this field.
 * @param bool   $changed Running changed flag.
 * @return bool Updated changed flag.
 */

/**
 * v4.13.0 (Music Identity, T6): save the Connections → Discography credentials.
 *
 * Spotify client id + secret (masked, non-autoloaded, constant-lockable via
 * SN_SPOTIFY_CLIENT_ID / SN_SPOTIFY_CLIENT_SECRET) + the Muso profile id (not
 * secret — it's in the public Muso URL — but still constant-lockable via
 * SN_MUSO_PROFILE_ID). No Muso credential exists: the data source is the
 * unauthenticated public endpoint. Drops the cached Spotify token on any change
 * so the next sync re-authenticates.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_music_save( $post ) {
	// v4.14.0: featured-release URL — validate BEFORE any write so a bad paste
	// errors cleanly instead of partially saving the other fields.
	$raw_featured    = isset( $post['sn_music_featured'] ) ? trim( (string) wp_unslash( $post['sn_music_featured'] ) ) : '';
	$featured_parsed = null;
	if ( '' !== $raw_featured && 'clear' !== $raw_featured ) {
		$featured_parsed = sn_music_featured_parse( $raw_featured );
		if ( ! $featured_parsed ) {
			return 'music_featured_invalid';
		}
	}

	$changed = false;
	// 15.3.1: the Spotify client id and secret are saved on the keyring, not here.

	// Muso profile id — plain (no mask), constant-lockable.
	if ( ! ( defined( 'SN_MUSO_PROFILE_ID' ) && SN_MUSO_PROFILE_ID ) ) {
		$pid = isset( $post['sn_muso_profile'] ) ? sanitize_text_field( wp_unslash( $post['sn_muso_profile'] ) ) : '';
		if ( 'clear' === $pid ) {
			delete_option( SN_MUSO_PROFILE_OPT );
			$changed = true;
		} elseif ( '' !== $pid && update_option( SN_MUSO_PROFILE_OPT, $pid, false ) ) {
			$changed = true;
		}
	}

	// Featured release — apply (validated above).
	$featured_changed = false;
	if ( defined( 'SN_MUSIC_FEATURED_OPT' ) ) {
		$featured_changed = 'clear' === $raw_featured
			? delete_option( SN_MUSIC_FEATURED_OPT )
			: is_array( $featured_parsed ) && update_option( SN_MUSIC_FEATURED_OPT, $featured_parsed, false );
		$changed          = $changed || $featured_changed;
	}

	// The release-notes box (inc/discography-notes.php) posts here too; it
	// acts only when its own marker is present.
	$notes_changed = function_exists( 'sn_discography_notes_save' ) && sn_discography_notes_save( $post );
	// The player on /music shows the release: refresh the cached pages. Changed notes have just done it.
	if ( $featured_changed && ! $notes_changed ) {
		sn_cf_purge_tag( 'discography' );
	}

	if ( $changed ) {
		sn_spotify_invalidate_token(); // creds changed → force re-auth next sync.
	}
	return ( $changed || $notes_changed ) ? 'music_saved' : 'music_unchanged';
}

/**
 * v4.13.0 (Music Identity, T6): run a discography sync on demand ("Sync now").
 * Routes through the central orchestrator; a false return means the source
 * failed and the last-good store was preserved (page never blanks). A sync that
 * ran while Spotify failed for some releases has its own code.
 *
 * @param array $post Raw $_POST.
 * @return string Flash code.
 */
function sn_handle_music_sync( $post ) {
	if ( ! sn_discography_run_sync() ) {
		return 'music_sync_failed';
	}
	return '' === sn_discography_get()['last_error'] ? 'music_synced' : 'music_synced_no_spotify';
}
