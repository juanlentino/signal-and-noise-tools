<?php
/**
 * Signal & Noise Tools: Notes provenance, WordPress ↔ Worker glue.
 *
 * Dispatches a signed webhook per commit, receives ed25519-verified
 * confirmations, and reconciles missed callbacks. No signing key lives here;
 * WordPress only verifies (public key) and shares the outbound HMAC secret.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/provenance-signed-headers.php';

const SN_PROV_CONFIRM_HOOK      = 'sn_prov_reconcile';
const SN_PROV_CONFIRM_TS_WINDOW = 600; // seconds a signed confirm ts may be off from now.

/**
 * Prefer a wp-config constant; fall back to an option. FOR SECRETS.
 *
 * wp-config.php is harder to tamper with than the database, so a secret should
 * take the constant first. That argument does NOT hold for values we publish:
 * see sn_prov_public_config() below.
 */
function sn_prov_config( $const, $option ) {
	if ( defined( $const ) ) {
		return (string) constant( $const );
	}
	return (string) get_option( $option, '' );
}

/**
 * Prefer a USABLE option; fall back to the wp-config constant. FOR PUBLIC
 * VALUES: the signing key's public half, its id, its introduction date.
 *
 * WHY THE PRECEDENCE IS INVERTED HERE. Constant-first would make these
 * unwritable by the plugin: a rotation could not take effect until a human
 * edited wp-config.php, and deleting the line there resolves the key to '' and
 * 404s the site's published identity.
 *
 * The trade is deliberate and narrow. Constants beat options because the
 * database is easier to tamper with; that protects SECRETS. These are not
 * secrets (they are served at /.well-known/ for anyone to read), and a
 * substituted public key fails LOUDLY: every existing signature stops verifying
 * and the ledger's key-pin check reds because the two independent sources
 * disagree. Tampering with a secret is silent.
 *
 * THE CONSTANT REMAINS THE FLOOR. An option only supersedes it when the option
 * is itself usable, which the optional $is_usable callback decides. A blank or
 * corrupt row must never take a published value to nothing.
 *
 * @param string        $const     Constant name.
 * @param string        $option    Option name.
 * @param callable|null $is_usable Optional predicate the option must satisfy to win.
 * @return string
 */
function sn_prov_public_config( $const, $option, $is_usable = null ) {
	$value = trim( (string) get_option( $option, '' ) );
	if ( '' !== $value && ( null === $is_usable || call_user_func( $is_usable, $value ) ) ) {
		return $value;
	}
	return defined( $const ) ? (string) constant( $const ) : '';
}

/**
 * Is this base64 a real 32-byte Ed25519 public key?
 *
 * The gate on whether a stored key may supersede the configured one. Length is
 * checked, not merely decodability: a 31-byte value decodes cleanly and would
 * be published as a key that can never verify anything.
 *
 * @param string $b64
 * @return bool
 */
function sn_prov_is_ed25519_public_key( $b64 ) {
	$raw = base64_decode( trim( (string) $b64 ), true );
	return false !== $raw && 32 === strlen( $raw );
}

function sn_prov_worker_url() {
	return sn_prov_config( 'SN_PROV_WORKER_URL', 'sn_prov_worker_url' );
}
function sn_prov_hmac_secret() {
	// The keyring fills an empty value (the site secret, when switched).
	return (string) apply_filters( 'sn_prov_hmac_secret', sn_prov_config( 'SN_PROV_HMAC_SECRET', 'sn_prov_hmac_secret' ) );
}
function sn_prov_pubkey_b64() {
	return sn_prov_public_config( 'SN_PROV_PUBKEY_B64', 'sn_prov_pubkey_b64', 'sn_prov_is_ed25519_public_key' );
}

/**
 * Shared outbound gate for every provenance probe + dispatcher.
 *
 * Mirrors the sibling worker-version probe (inc/worker-version.php): an outbound
 * URL must be https, pass core URL validation, and resolve to a PUBLIC host. The
 * shared resolve-then-range-check also catches encoded IPs, which a literal
 * string match misses. Fails CLOSED on an empty/malformed/internal URL.
 * Callers still pass 'redirection' => 0 on the request itself: this gate only
 * sees the first hop, so redirection=0 is what stops a validated host bouncing to
 * an internal one. sn_ssrf_host_blocked() is function_exists-guarded because
 * ssrf-guard.php loads after this module; at call time (a save or a cron
 * event, long after every require) it is always present.
 *
 * @since 9.21.1
 * @param string $url Outbound URL (Worker endpoint or ledger raw URL).
 * @return bool True when the URL is safe to request.
 */
function sn_prov_url_allowed( $url ) {
	$url = (string) $url;
	if ( '' === $url ) {
		return false;
	}
	$host = (string) wp_parse_url( $url, PHP_URL_HOST );
	if ( ! wp_http_validate_url( $url )
		|| 'https' !== wp_parse_url( $url, PHP_URL_SCHEME )
		|| ( function_exists( 'sn_ssrf_host_blocked' ) && sn_ssrf_host_blocked( $host ) )
	) {
		return false;
	}
	return true;
}

/**
 * POST an HMAC-signed webhook to the Worker for a new commit, then record the
 * returned signature + pending status on the chain entry. Silent on transport
 * failure: the reconcile cron catches up.
 *
 * @param int    $post_id
 * @param array  $commit
 * @param string $canonical The exact bytes that were hashed.
 */
function sn_prov_dispatch( $post_id, $commit, $canonical ) {
	$url    = sn_prov_worker_url();
	$secret = sn_prov_hmac_secret();
	if ( '' === $url || '' === $secret ) {
		return;
	}
	if ( ! sn_prov_url_allowed( $url ) ) {
		return; // outbound gate — never POST to a non-https / internal host.
	}
	// The Worker builds the ledger path from `kind` (Worker v1.10.0 and later; an
	// older one refuses the key it does not know). An absent kind means 'note'
	// there, so it is always sent.
	//
	// '' IS NOT 'note'. sn_prov_subject_kind() returns '' for "this is not a
	// provenance subject": an unopted page, a post outside the notes category, a
	// $post that would not load. The ledger is append-only and Bitcoin-anchored: a
	// record filed under the wrong root cannot be moved back, and a page can never
	// earn a row in the notes index. The Worker refuses an unrecognized kind for
	// that reason, and a default here would defeat its refusal.
	// sn_prov_reconcile_post() re-dispatches stored unanchored commits, so a
	// subject can stop resolving between its record and this send.
	//
	// So: refuse. A missed dispatch is recoverable (the sweep retries, and this
	// commit stays unanchored); a misfiled anchored record is not.
	//
	// Asked of the database at this moment: is the post still public, and is this
	// version still the one its chain holds?
	sn_prov_read_again( $post_id );
	$post = get_post( $post_id );
	if ( ! sn_post_text_is_public( $post ) || ! in_array( $commit['content_hash'], array_column( sn_prov_get_chain( $post_id ), 'content_hash' ), true ) ) {
		return;
	}
	$kind = (string) sn_prov_subject_kind( $post );
	if ( '' === $kind ) {
		// Recorded, not silent. A refusal that leaves no trace is indistinguishable
		// from a dispatch that never had a reason to run, and the reconcile sweep
		// would retry it forever with nothing to read.
		sn_prov_update_commit( (int) $post_id, (int) $commit['version'], array(
			'dispatch_refused'        => time(),
			'dispatch_refused_reason' => 'subject-kind-unresolved',
		), $commit['content_hash'] );
		return;
	}
	$body = wp_json_encode( array(
		'canonical'    => $canonical,
		'content_hash' => $commit['content_hash'],
		'note_uid'     => sn_prov_note_uid( $post_id ),
		'version'      => (int) $commit['version'],
		'kind'         => $kind,
	) );
	// Mark BEFORE the POST, not after. A request whose response is lost still
	// reached the Worker, which may already have signed and published this
	// version, so a later save must never supersede it: it would rewrite a version
	// the ledger has published under the same number with a different hash. Marking
	// first costs at most a spare version; marking last risks contradicting a
	// public record.
	sn_prov_update_commit( (int) $post_id, (int) $commit['version'], array(
		'dispatch_attempted' => time(),
	), $commit['content_hash'] );
	$response = wp_remote_post( $url, array(
		'timeout'     => 15,
		'redirection' => 0,
		'headers'     => sn_prov_signed_headers( $body, $secret ),
		'body'        => $body,
	) );
	if ( is_wp_error( $response ) ) {
		return;
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	if ( $code < 200 || $code >= 300 ) {
		return;
	}
	$out = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( ! is_array( $out ) ) {
		return;
	}
	sn_prov_update_commit( (int) $post_id, (int) $commit['version'], array(
		'status'      => isset( $out['ots_status'] ) ? (string) $out['ots_status'] : 'pending',
		'signature'   => (string) ( $out['signature'] ?? '' ),
		'pubkey_id'   => (string) ( $out['pubkey_id'] ?? '' ),
		'ledger_path' => (string) ( $out['ledger_path'] ?? '' ),
	), $commit['content_hash'] );
}

const SN_PROV_DISPATCH_ASYNC_HOOK = 'sn_prov_dispatch_async';

/**
 * On a fresh commit, enqueue the Worker dispatch instead of POSTing synchronously
 * inside the editor save. sn_prov_record() has already persisted the commit as
 * 'unanchored' before firing sn_prov_committed, so a single-event cron
 * re-dispatches it through the SAME reconcile path the hourly sweep uses. That
 * keeps a slow/unreachable Worker (a 15s POST timeout) off the save's critical
 * path. The hourly sn_prov_reconcile is the backstop. Registered for one arg:
 * the async event re-reads the chain, so it needs only the post id.
 *
 * @since 9.21.1
 * @param int $post_id
 */
function sn_prov_enqueue_dispatch( $post_id ) {
	$post_id = (int) $post_id;
	$args    = array( $post_id );

	// DEBOUNCE, not dedupe: each save pushes the dispatch out again, so an editing
	// pass signs once when it goes quiet. Without that, saves minutes apart would
	// each become a version, permanent and public. The point is one version per
	// editing pass, not fewer versions: a revision tomorrow is still a new one.
	$existing = wp_next_scheduled( SN_PROV_DISPATCH_ASYNC_HOOK, $args );
	if ( $existing ) {
		wp_unschedule_event( $existing, SN_PROV_DISPATCH_ASYNC_HOOK, $args );
	}
	$settle = sn_prov_settle_seconds();
	wp_schedule_single_event( time() + $settle, SN_PROV_DISPATCH_ASYNC_HOOK, $args );
}

/**
 * Is a settle-window dispatch still pending for this post?
 *
 * The supersede gate's "still private" signal. Lives here because the hook
 * constant does.
 *
 * @param int $post_id
 * @return bool
 */
function sn_prov_dispatch_pending( $post_id ) {
	return (bool) wp_next_scheduled( SN_PROV_DISPATCH_ASYNC_HOOK, array( (int) $post_id ) );
}
add_action( 'sn_prov_committed', 'sn_prov_enqueue_dispatch', 10, 1 );
add_action( SN_PROV_DISPATCH_ASYNC_HOOK, 'sn_prov_reconcile_post', 10, 1 );

require_once __DIR__ . '/provenance-schedule.php'; // the record follows a Scheduled block.

/**
 * Trigger the Worker's on-demand upgrade sweep (POST /sweep): the hourly cron's
 * work, run now. HMAC-signed with the SAME secret as sn_prov_dispatch() (the body
 * is signed, so no new secret), letting the admin flip Bitcoin-confirmed proofs
 * immediately from the Provenance panel instead of waiting for the top of the
 * hour. Returns a normalized result: [ ok, checked, upgraded, still_pending ] on
 * success, or [ ok => false, error ] on failure.
 *
 * @return array
 */
function sn_prov_run_sweep() {
	$url    = sn_prov_worker_url();
	$secret = sn_prov_hmac_secret();
	if ( '' === $url || '' === $secret ) {
		return array( 'ok' => false, 'error' => 'unconfigured' );
	}
	$endpoint = untrailingslashit( $url ) . '/sweep';
	if ( ! sn_prov_url_allowed( $endpoint ) ) {
		return array( 'ok' => false, 'error' => 'blocked' );
	}
	$body     = wp_json_encode( array( 'action' => 'sweep' ) );
	$response = wp_remote_post( $endpoint, array(
		'timeout'     => 20,
		'redirection' => 0,
		'headers'     => sn_prov_signed_headers( $body, $secret ),
		'body'        => $body,
	) );
	if ( is_wp_error( $response ) ) {
		return array( 'ok' => false, 'error' => 'network' );
	}
	$code = (int) wp_remote_retrieve_response_code( $response );
	$out  = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( $code < 200 || $code >= 300 || ! is_array( $out ) || empty( $out['ok'] ) ) {
		return array( 'ok' => false, 'error' => 'worker', 'code' => $code );
	}
	return array(
		'ok'            => true,
		'checked'       => (int) ( $out['checked'] ?? 0 ),
		'upgraded'      => (int) ( $out['upgraded'] ?? 0 ),
		'still_pending' => (int) ( $out['stillPending'] ?? 0 ),
	);
}

/**
 * The deployed Worker's semver, or '' when the Worker URL is unset or the
 * Worker cannot be read. This is the Deploy status probe and its cache, which
 * cron keeps warm. A view that finds the cache cold makes the request itself,
 * and that read can date a deploy as any probe can (inc/deploy-workers-seen.php).
 *
 * Deliberately NOT folded into sn_prov_admin_system_status(): that view-model is
 * also read by the dashboard glance card, which must stay query-only (no outbound
 * HTTP on every admin page load). This is called only from the Provenance panel.
 *
 * @return string
 */
function sn_prov_worker_version() {
	return (string) snt_deploy_worker_live_probe( 'sn-provenance', snt_deploy_workers_registry()['sn-provenance'] ?? array() )['live'];
}

/**
 * Merge fields into the chain entry matching $version. Returns true if found.
 * Read again first: the answer took a while, and another request may have
 * recorded a version since.
 *
 * The transaction a version waits in and its count describe one moment, so
 * they are replaced together. A confirmation drops what was stored of both:
 * another calendar's transaction, in another block, may be the one that
 * confirmed the version.
 *
 * The page prints the status, the block and the count, so a change in one of
 * them refreshes that page (inc/cloudflare-purge-record.php): the status now,
 * a step in the count with the edge's next check. What only the dispatch reads
 * (attempted, refused) refreshes nothing.
 *
 * @param int    $post_id
 * @param int    $version
 * @param array  $fields
 * @param string $content_hash The version's hash: an answer about another text under the same number is not its answer.
 * @return bool
 */
function sn_prov_update_commit( $post_id, $version, array $fields, $content_hash ) {
	sn_prov_read_again( $post_id );
	$chain = sn_prov_get_chain( $post_id );
	foreach ( $chain as $i => $entry ) {
		if ( (int) ( $entry['version'] ?? 0 ) === (int) $version && $content_hash === ( $entry['content_hash'] ?? null ) ) {
			$was        = $entry;
			$waiting_in = array( 'bitcoin_txid' => 1, 'confirmations' => 1 );
			if ( 'confirmed' === ( $fields['status'] ?? '' ) || array_intersect_key( $fields, $waiting_in ) ) {
				$entry = array_diff_key( $entry, $waiting_in );
			}
			$chain[ $i ] = array_merge( $entry, $fields );
			sn_prov_put_chain( $post_id, $chain );
			$moved = array_filter( array( 'status', 'bitcoin_block', 'bitcoin_txid', 'confirmations' ), static fn( $k ) => ( $was[ $k ] ?? null ) !== ( $chain[ $i ][ $k ] ?? null ) );
			if ( $moved && function_exists( 'sn_cf_refresh_record' ) ) {
				sn_cf_refresh_record( $post_id, 'provenance', in_array( 'status', $moved, true ) );
			}
			return true;
		}
	}
	return false;
}

add_action( 'rest_api_init', 'sn_prov_register_confirm_route' );

function sn_prov_register_confirm_route() {
	register_rest_route( 'sn-prov/v1', '/confirm', array(
		'methods'             => 'POST',
		'callback'            => 'sn_prov_confirm_handler',
		'permission_callback' => 'sn_prov_confirm_permission',
	) );
}

/**
 * Verify the Worker's Ed25519 signature (header X-SN-Ed25519, base64) over the
 * raw body, using the published public key. WP holds no signing secret.
 *
 * @param WP_REST_Request $request
 * @return true|WP_Error
 */
function sn_prov_confirm_permission( $request ) {
	$pub_b64 = sn_prov_pubkey_b64();
	if ( '' === $pub_b64 ) {
		return new WP_Error( 'sn_prov_no_key', 'No public key configured.', array( 'status' => 500 ) );
	}
	$pk  = base64_decode( $pub_b64, true );
	$sig = base64_decode( (string) $request->get_header( 'x_sn_ed25519' ), true );
	$msg = $request->get_body();

	if ( false === $pk || false === $sig
		|| SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES !== strlen( $pk )
		|| SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig ) ) {
		return new WP_Error( 'sn_prov_bad_sig', 'Malformed signature.', array( 'status' => 401 ) );
	}
	if ( ! sodium_crypto_sign_verify_detached( $sig, $msg, $pk ) ) {
		return new WP_Error( 'sn_prov_bad_sig', 'Invalid signature.', array( 'status' => 403 ) );
	}
	return true;
}

/**
 * Resolve a note_uid to its post ID via the provenance UID meta.
 *
 * @param string $uid
 * @return int 0 if not found.
 */
function sn_prov_post_by_uid( $uid ) {
	$ids = get_posts( array(
		// ONE uuid namespace across subject types: the ledger path carries the
		// kind, so this resolver must span them all or a signed page's confirm
		// callback would find nothing to attach itself to.
		'post_type'   => sn_prov_subject_post_types(),
		'post_status' => 'publish',
		'numberposts' => 1,
		'fields'      => 'ids',
		'meta_key'    => SN_PROV_UID_META,
		'meta_value'  => (string) $uid,
	) );
	return $ids ? (int) $ids[0] : 0;
}

/**
 * Apply a confirmation payload to the matching commit. Returns false when it
 * wrote nothing: the note or version is unknown, the hash is another one, or
 * the status is refused.
 *
 * @param string $uid
 * @param int    $version
 * @param array  $data  {content_hash, status, bitcoin_block?, block_time?, bitcoin_txid?, confirmations?}
 * @return bool
 */
function sn_prov_apply_confirmation( $uid, $version, array $data ) {
	$post_id = sn_prov_post_by_uid( $uid );
	if ( ! $post_id ) {
		return false;
	}

	// Integrity belt: a confirm must never flip an entry whose hash doesn't
	// match what's already on the chain: resolve + compare before mutating.
	$current = '';
	foreach ( sn_prov_get_chain( $post_id ) as $entry ) {
		if ( (int) ( $entry['version'] ?? 0 ) !== (int) $version ) {
			continue;
		}
		$current = (string) ( $entry['status'] ?? '' );
		// content_hash is REQUIRED, not optional. A genuine callback always
		// carries it (sweep.mjs), and a signed ledger payload, which is public,
		// must not pass for one.
		if ( ! isset( $data['content_hash'] ) || ( $entry['content_hash'] ?? null ) !== $data['content_hash'] ) {
			return false;
		}
		break;
	}

	// Whitelist status: never store an arbitrary caller-supplied string.
	// An absent status is refused, never read as 'confirmed': genuine callbacks
	// always send one.
	$allowed_statuses = array( 'pending', 'confirmed', 'unanchored', 'genesis' );
	$status           = (string) ( $data['status'] ?? '' );
	if ( ! in_array( $status, $allowed_statuses, true ) ) {
		return false;
	}
	// Monotonic: a Bitcoin confirmation is final, so a confirmed commit never
	// moves back. An earlier `pending` confirm sent again must not un-verify a
	// note.
	if ( 'confirmed' === $current && 'confirmed' !== $status ) {
		return false;
	}
	$fields = array( 'status' => $status );
	if ( isset( $data['bitcoin_block'] ) ) {
		$fields['bitcoin_block'] = (int) $data['bitcoin_block'];
	}
	if ( isset( $data['block_time'] ) ) {
		$fields['block_time'] = (string) $data['block_time'];
	}
	// Pending-anchor progress: the Worker reports the in-flight Bitcoin tx id and
	// its confirmation count (0..6) so a still-pending Note links to mempool.space
	// and shows a live N/6 count. Validate the txid shape; never store junk.
	if ( isset( $data['bitcoin_txid'] ) && preg_match( '/^[0-9a-f]{64}$/i', (string) $data['bitcoin_txid'] ) ) {
		$fields['bitcoin_txid'] = strtolower( (string) $data['bitcoin_txid'] );
	}
	if ( isset( $data['confirmations'] ) ) {
		$fields['confirmations'] = max( 0, (int) $data['confirmations'] );
	}
	$written = sn_prov_update_commit( $post_id, (int) $version, $fields, $data['content_hash'] ?? null );
	if ( $written && 'confirmed' === $status ) {
		/**
		 * Fires when a commit's anchor is Bitcoin-confirmed. The
		 * Zenodo deposit hooks this: a record is minted only once the proof
		 * it files is final.
		 *
		 * @param int   $post_id
		 * @param int   $version
		 * @param array $fields  What the confirmation wrote (status, block, txid).
		 */
		do_action( 'sn_prov_confirmed', (int) $post_id, (int) $version, $fields );
	}
	return $written;
}

/**
 * Is the confirm's optional `ts` fresh? The body is what the Ed25519 signature
 * covers, so a `ts` inside it is signed. A Worker that sends none is accepted
 * (older Workers predate it); one that sends a `ts` older than 10 minutes, or
 * more than 10 minutes ahead, or unreadable, is refused as a replay. Accepts
 * unix seconds, unix milliseconds or an ISO 8601 string. PURE but for time().
 *
 * @param array $data Decoded confirm body.
 * @return bool
 */
function sn_prov_confirm_ts_fresh( array $data ) {
	if ( ! array_key_exists( 'ts', $data ) ) {
		return true;
	}
	$ts = $data['ts'];
	if ( is_int( $ts ) || is_float( $ts ) || ( is_string( $ts ) && ctype_digit( $ts ) ) ) {
		$at = (int) $ts;
		$at = $at > 100000000000 ? intdiv( $at, 1000 ) : $at; // milliseconds
	} else {
		$at = is_string( $ts ) ? strtotime( $ts ) : false;
	}
	if ( false === $at || $at <= 0 ) {
		return false;
	}
	return abs( time() - $at ) <= SN_PROV_CONFIRM_TS_WINDOW;
}

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response|WP_Error
 */
function sn_prov_confirm_handler( $request ) {
	$data = json_decode( $request->get_body(), true );
	if ( ! is_array( $data ) || empty( $data['note_uid'] ) ) {
		return new WP_Error( 'sn_prov_bad_payload', 'Malformed payload.', array( 'status' => 400 ) );
	}
	if ( ! sn_prov_confirm_ts_fresh( $data ) ) {
		return new WP_Error( 'sn_prov_stale', 'Confirmation timestamp is outside the accepted window.', array( 'status' => 403 ) );
	}
	// Genesis is a sentinel, not a Note post: apply its confirmation to the
	// persisted genesis option directly. Routing it through
	// sn_prov_apply_confirmation() (which resolves a post by uid) would drop it,
	// leaving the option stuck 'pending' forever.
	if ( 'genesis' === (string) $data['note_uid'] ) {
		$ok = sn_prov_apply_genesis_confirmation( $data );
		return new WP_REST_Response( array( 'ok' => $ok ), $ok ? 200 : 404 );
	}
	$ok = sn_prov_apply_confirmation( (string) $data['note_uid'], (int) ( $data['version'] ?? 0 ), $data );
	return new WP_REST_Response( array( 'ok' => $ok ), $ok ? 200 : 404 );
}

/**
 * Re-dispatch any 'unanchored' commits for a post (dropped webhook recovery).
 * Uses the stored canonical payload so re-dispatch is byte-identical.
 *
 * @param int $post_id
 */
function sn_prov_reconcile_post( $post_id ) {
	// The recording gate, asked again: every sender (the settle event, both
	// sweeps, the owner's retry) comes through here, and sn_prov_dispatch() asks
	// once more before each send.
	sn_prov_read_again( $post_id );
	$post = get_post( $post_id );
	if ( ! sn_post_text_is_public( $post ) ) {
		if ( $post ) { // a row the database did not answer says nothing about the post: its version waits for the next sweep.
			sn_prov_drop_unsent( $post_id ); // nothing left waiting for a post that is not public.
		}
		return false;
	}
	// A Scheduled block opened or closed since the last record: record what the
	// page says now, in place of anything still unsent.
	if ( sn_prov_schedule_moved( $post ) ) {
		sn_prov_drop_unsent( $post_id );
		sn_prov_record( $post, sn_prov_author( $post ) );
	}

	foreach ( sn_prov_get_chain( $post_id ) as $commit ) {
		$status = (string) ( $commit['status'] ?? '' );
		if ( 'pending' === $status ) {
			sn_prov_reconcile_pending( $post_id, $commit );
			continue;
		}
		if ( 'unanchored' !== $status ) {
			continue;
		}
		$canonical = isset( $commit['payload'] ) ? sn_prov_canonical_json( (array) $commit['payload'] ) : '';
		sn_prov_dispatch( $post_id, $commit, $canonical );
	}
}

/**
 * A `pending` commit: ask the LEDGER, the authoritative record.
 *
 * `pending` means the Worker accepted the dispatch and the OpenTimestamps
 * proof was in flight. The Worker's hourly sweep flips the ledger record to
 * confirmed and posts a signed confirm callback here. If that callback is lost
 * or refused, the Worker drops its pending row (a definitive rejection would
 * reject identically every hour), so only this read can heal the row.
 *
 * If the record says confirmed with a matching hash, apply it through the SAME
 * gate the callback uses (sn_prov_apply_confirmation: hash must match, status
 * allowlisted). Anything else (404, outage, a record still pending, a hash that
 * differs) changes nothing: absence of evidence is not a confirmation. A pending
 * commit costs one GET per reconcile pass and pending commits are rare, so no
 * age gate.
 *
 * @since 14.4.2
 * @param int                 $post_id
 * @param array<string,mixed> $commit  The pending chain entry.
 * @return bool True when the commit was confirmed from the ledger.
 */
function sn_prov_reconcile_pending( $post_id, array $commit ) {
	$version = (int) ( $commit['version'] ?? 0 );
	$uid     = (string) sn_prov_note_uid( $post_id );
	$kind    = (string) sn_prov_subject_kind( get_post( $post_id ) );
	$dir     = (string) sn_prov_ledger_dir( $kind );
	if ( $version < 1 || '' === $uid || '' === $dir ) {
		return false;
	}
	$url    = sn_prov_integrity_ledger_base() . $dir . '/' . rawurlencode( $uid ) . '/v' . $version . '.json';
	$ledger = sn_prov_integrity_fetch_json( $url, 'sn_prov_integrity_http_fetch' );
	$record = is_array( $ledger['json'] ?? null ) ? $ledger['json'] : null;
	if ( null === $record || 'confirmed' !== (string) ( $record['ots']['status'] ?? '' ) ) {
		return false;
	}
	$data = array(
		'content_hash' => (string) preg_replace( '/^sha256:/', '', (string) ( $record['content_hash'] ?? '' ) ),
		'status'       => 'confirmed',
	);
	if ( isset( $record['ots']['bitcoin_block'] ) ) {
		$data['bitcoin_block'] = (int) $record['ots']['bitcoin_block'];
	}
	return (bool) sn_prov_apply_confirmation( $uid, $version, $data );
}

/**
 * Cron sweep: reconcile every published subject that has a ledger id, except
 * one whose newest version is still in its settle window.
 */
function sn_prov_reconcile_sweep() {
	$page       = 1;
	$batch_size = 50;
	do {
		$ids = get_posts( array(
			// The same span as the UID resolver: a sweep that walked only posts
			// would leave a signed page unanchored forever.
			'post_type'      => sn_prov_subject_post_types(),
			'post_status'    => 'publish',
			'posts_per_page' => $batch_size,
			'paged'          => $page,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'meta_key'       => SN_PROV_UID_META,
		) );
		foreach ( $ids as $id ) {
			if ( ! sn_prov_is_settling( (int) $id ) ) { // a version still in its window is left to its own event.
				sn_prov_reconcile_post( (int) $id );
			}
		}
		++$page;
	} while ( count( $ids ) === $batch_size );
}
add_action( SN_PROV_CONFIRM_HOOK, 'sn_prov_reconcile_sweep' );

add_action( 'init', 'sn_prov_schedule_reconcile' );
function sn_prov_schedule_reconcile() {
	if ( ! wp_next_scheduled( SN_PROV_CONFIRM_HOOK ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', SN_PROV_CONFIRM_HOOK );
	}
}
