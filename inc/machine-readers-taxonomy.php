<?php
/**
 * The vendor/purpose axes of the machine-readership sensor.
 *
 * The Worker's `sn-rights-signals` taxonomy adds two independent dimensions
 * beside the `family` field. This file mirrors the closed halves of that
 * contract and normalizes the open half.
 *
 * RULE 1, load-bearing: `family` is FROZEN. Nothing here changes what an
 * existing family value means or which requests it counts. A published number
 * (77 AI-training reads, 30d to 31 July 2026) depends on the old definition.
 * The only addition to the family enum is `unclassified-machine`, which carries
 * rows the Worker's frozen classifier would otherwise DROP ENTIRELY, so no
 * existing value's population moves and any query filtering the original 18
 * families returns the same rows.
 *
 * @package Signal_and_Noise_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The closed purpose vocabulary, mirrored from machine-reader-taxonomy.json.
 * Extend BOTH or neither, the same rule the family and surface enums carry,
 * and tests/machine-readers-docs.php fails when code and docs drift.
 *
 * @return string[]
 */
function snt_mr_valid_purposes() {
	return array(
		'train', 'search', 'retrieval', 'user', 'archive', 'ops',
		'seo', 'feed', 'social', 'security', 'dev', 'ads', 'unknown',
	);
}

/**
 * Vendor is an OPEN field: new organizations appear without a plugin release,
 * so it cannot be an allowlist without silently discarding real data. It is
 * therefore the one attacker-influenced string on this surface, and is
 * constrained by SHAPE instead: lowercase alphanumerics, dot and hyphen, capped
 * at 32 characters. Nothing that survives can carry markup, quotes, whitespace
 * or control bytes, so it cannot become an injection even before the render
 * lane escapes it, which it also does.
 *
 * @param mixed $vendor Raw value from the sensor response.
 * @return string Safe vendor slug, or '' when nothing survives.
 */
function snt_mr_normalize_vendor( $vendor ) {
	if ( ! is_string( $vendor ) ) {
		return '';
	}
	return substr( preg_replace( '/[^a-z0-9.-]/', '', strtolower( $vendor ) ), 0, 32 );
}

/**
 * Second sanitization pass on a sampled unknown user-agent (RULE 2).
 *
 * The Worker already applies a strict allowlist before storing. This repeats it
 * rather than trusting it: the plugin treats its own Worker as untrusted input
 * everywhere else on this path (see the SSRF gate and the enum coercion in
 * snt_mr_normalize_rows), and a sampled UA is the single highest-value string
 * on the surface for anyone trying to reach an admin page.
 *
 * @param mixed $ua Raw value from the sensor response.
 * @return string Safe to render (still escaped at output), or ''.
 */
function snt_mr_normalize_ua_sample( $ua ) {
	if ( ! is_string( $ua ) ) {
		return '';
	}
	$clean = preg_replace( '/[^A-Za-z0-9._\/+ -]/', ' ', $ua );
	$clean = trim( preg_replace( '/\s+/', ' ', $clean ) );
	return substr( $clean, 0, 96 );
}

/**
 * The product names of a sampled user agent, for an answer an agent reads: the
 * words with a version ("FooBot/1.2") or a crawler's name ("Barbot"), the last
 * four of them, since the client's own comes last. A sample that is one short
 * name ("curl") is that name. A name joins three words at most ("Go-http-client",
 * "OAI-SearchBot"): a capital, a digit or a sign starts the next one. A sample with
 * a longer name, or with no product name, is "(invalid)". PURE.
 *
 * @param string $ua From snt_mr_normalize_ua_sample().
 * @return string
 */
function snt_mr_ua_products( $ua ) {
	$words = explode( ' ', (string) $ua );
	$names = 1 === count( $words ) && preg_match( '#^[A-Za-z][\w.+-]{0,31}(/\d[\w.]{0,15})?$#D', $words[0] )
		? $words
		: preg_grep( '#^([A-Za-z][\w.+-]{0,31}/\d[\w.]{0,15}|[A-Za-z][\w.-]{0,24}(bot|crawler|spider))$#iD', $words );
	foreach ( $names as $name ) {
		if ( preg_match_all( '/[A-Z]?[a-z]+|[A-Z]+(?![a-z\d])/', $name ) > 3 ) { // the E of a build like 20E252 is no word.
			return '(invalid)';
		}
	}
	return $names ? implode( ' ', array_slice( $names, -4 ) ) : '(invalid)';
}

/**
 * Normalize the Web Bot Auth signature state to a bounded vocabulary.
 *
 * NOT-MEASURED IS NOT UNSIGNED, and this is the whole point of the function.
 * Rows written before Worker v1.19.0 carry no value, and an older Worker sends
 * no column at all. Folding either into 'unsigned' would inflate the
 * did-not-sign population with every historical row and make adoption read
 * worse than it is.
 *
 * An unrecognized value reads as 'other' rather than being dressed up as a
 * state this plugin knows. If the Worker grows a fifth state, this surfaces
 * that it did instead of silently mislabeling it.
 *
 * @since 12.24.0
 * @param mixed $value Raw column value from the Worker's aggregate read.
 * @return string One of: unmeasured, unsigned, valid, invalid, unknown-key, other.
 */
function snt_mr_normalize_signed_agent( $value ) {
	$value = strtolower( trim( (string) $value ) );
	if ( '' === $value ) {
		return 'unmeasured';
	}
	// The accepted set includes this function's OWN outputs, which makes it
	// idempotent. snt_mr_fetch() normalizes before returning, so a caller that
	// normalizes a fetched row runs the value through twice; without 'unmeasured'
	// and 'other' here, the second pass would turn 'unmeasured' into 'other' and
	// report history as an unrecognized state.
	return in_array( $value, array( 'unsigned', 'valid', 'invalid', 'unknown-key', 'unmeasured', 'other' ), true )
		? $value
		: 'other';
}

/**
 * Normalize the additive taxonomy fields on one sensor row.
 *
 * Same fail-into-the-enum discipline as the original normalizer: an
 * unrecognized purpose becomes 'unknown' rather than reaching the page, and the
 * booleans are read as the Worker writes them ('1'/'0' strings), so a field an
 * older Worker does not send reads false.
 *
 * @param array $row Raw row from the sensor.
 * @return array<string,mixed> vendor, agent, purpose, taxonomy_version, training_corpus_source, first_party, ua_sample, markdown_requested, signed_agent, verified_bot, network, owner_identity, owner_agent, cf_verified, vendor_verified, home_network, resume_format.
 */
function snt_mr_normalize_taxonomy_fields( $row ) {
	$purposes = snt_mr_valid_purposes();
	$purpose  = is_string( $row['purpose'] ?? null ) ? $row['purpose'] : '';
	$version  = is_string( $row['taxonomy_version'] ?? null ) ? $row['taxonomy_version'] : '';

	return array(
		'vendor'                 => snt_mr_normalize_vendor( $row['vendor'] ?? null ),
		// The taxonomy entry id, so the page can name the exact agent
		// (openai-gptbot) instead of leaving the reader to infer it from
		// vendor+purpose. Same shape constraint as vendor: it is an open field.
		'agent'                  => substr( preg_replace( '/[^a-z0-9.\-]/', '', strtolower( (string) ( $row['agent'] ?? '' ) ) ), 0, 48 ),
		'purpose'                => in_array( $purpose, $purposes, true ) ? $purpose : 'unknown',
		'taxonomy_version'       => substr( preg_replace( '/[^0-9.]/', '', $version ), 0, 12 ),
		'training_corpus_source' => '1' === (string) ( $row['training_corpus_source'] ?? '' ),
		'first_party'            => '1' === (string) ( $row['first_party'] ?? '' ),
		'ua_sample'              => snt_mr_normalize_ua_sample( $row['user_agent'] ?? ( $row['ua_sample'] ?? null ) ),
		// Did this reader ask for markdown? Worker v1.18.0's blob10. Same contract
		// as the two booleans above: an older Worker sends no such column, the
		// value lands on false, and the readout says "nobody asked".
		'markdown_requested'     => '1' === (string) ( $row['markdown_requested'] ?? '' ),
		// Did this reader PROVE who it is? Worker v1.19.0's blob11, exposed by
		// v1.20.0's read query. Several states, not a boolean: 'invalid' and
		// 'unknown-key' are the populations that would matter first if
		// verification ever became a gate, and a boolean erases both.
		'signed_agent'           => snt_mr_normalize_signed_agent( $row['signed_agent'] ?? null ),
		// Cloudflare's verified-bot category, Worker v1.27.0's blob12
		// (a zone Transform Rule sets it, so the client cannot). An open label
		// ("Search Engine Crawler"); '' is not verified OR not measured (rows
		// before v1.27.0), so it is never read as a claim either way.
		'verified_bot'           => substr( preg_replace( '/[^A-Za-z0-9 &()\/\-]/', '', trim( (string) ( $row['verified_bot'] ?? '' ) ) ), 0, 64 ),
		// Worker v1.28.0's blob13: the network owner (cf.asOrganization). Set by
		// whoever owns the IP block, so untrusted: letters, digits and plain
		// punctuation only, capped. '' is not measured (rows before v1.28.0).
		'network'                => mb_substr( trim( (string) preg_replace( '/[^\p{L}\p{N} .,&()\/\-_]/u', '', (string) ( $row['network'] ?? '' ) ) ), 0, 128 ),
		// Traffic Lanes: blob14 and blob15 as the owner
		// identity and agent codes. null is "not measured" (an older Worker, or
		// a row written before the sensor stamped them), never code 0.
		'owner_identity'         => snt_mr_normalize_code( $row['owner_identity'] ?? null ),
		'owner_agent'            => snt_mr_normalize_code( $row['owner_agent'] ?? null ),
		// rights-signals taxonomy 1.5.0: Cloudflare verifies this agent when
		// genuine (stamped from the taxonomy at read time). Absent (an older
		// Worker) reads false, and false never reclassifies a hit.
		'cf_verified'            => true === ( $row['cf_verified'] ?? null ) || '1' === (string) ( $row['cf_verified'] ?? '' ),
		// rights-signals taxonomy 1.6.0, THREE states each: '1', '0', or ''
		// (not measured, absent, or anything else). '0' and '' must not collapse:
		// only a measured '0' may reclassify a hit. vendor_verified is blob16
		// (client IP in the vendor's published ranges); home_network is
		// stamped at read time from the taxonomy's home_networks.
		'vendor_verified'        => snt_mr_normalize_tristate( $row['vendor_verified'] ?? null ),
		'home_network'           => snt_mr_normalize_tristate( $row['home_network'] ?? null ),
		// blob17, which résumé format a read took. '' is
		// not a résumé read, or a row from before the column existed.
		'resume_format'          => in_array( $row['resume_format'] ?? null, array( 'html', 'md', 'json', 'vcf', 'pdf', 'twin' ), true ) ? $row['resume_format'] : '',
	);
}

/**
 * '1', '0' or '' (not measured) from a sensor flag. PURE.
 *
 * @param mixed $v Raw value.
 * @return string
 */
function snt_mr_normalize_tristate( $v ) {
	$v = is_int( $v ) || is_bool( $v ) ? (string) (int) $v : ( is_string( $v ) ? trim( $v ) : '' );
	return in_array( $v, array( '1', '0' ), true ) ? $v : '';
}

/**
 * A small decimal code from the sensor: an int for a digit string, null for
 * an absent field or ''. PURE.
 *
 * @param mixed $v Raw value.
 * @return int|null
 */
function snt_mr_normalize_code( $v ) {
	$v = is_int( $v ) ? (string) $v : ( is_string( $v ) ? $v : '' );
	return 1 === preg_match( '/^\d{1,3}$/', $v ) ? (int) $v : null;
}

/**
 * Normalize rows from the RULE 3 rights-detail view.
 *
 * A different shape from the aggregate, so it needs its own normalizer:
 * snt_mr_normalize_rows() builds a fixed family/surface/day/hits array and
 * would silently discard path, user_agent and observed_at.
 *
 * This is the ONE place where a full, un-allowlisted User-Agent reaches
 * WordPress. It is stripped of control characters and hard-capped here, and the
 * renderer escapes every field at the sink. Path is capped too: the rights
 * surfaces are a closed set of short fixed URLs, so a long path is a malformed
 * row rather than a real one.
 *
 * @param mixed $data Decoded `data` member.
 * @return array<int,array{observed_at:string,path:string,user_agent:string,accept:string,vendor:string,purpose:string,family:string,hits:int}>
 */
function snt_mr_normalize_rights_rows( $data ) {
	if ( ! is_array( $data ) ) {
		return array();
	}
	$families = snt_mr_valid_families();
	$purposes = snt_mr_valid_purposes();
	// mb_-safe: the UA/path/accept caps are character caps, and a byte-based
	// substr() could split a multibyte character.
	$clip = static function ( $v, $cap ) {
		return mb_substr( preg_replace( '/[\x00-\x1f\x7f]/', ' ', (string) $v ), 0, $cap );
	};

	$rows = array();
	foreach ( $data as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$family  = is_string( $row['family'] ?? null ) ? $row['family'] : '';
		$purpose = is_string( $row['purpose'] ?? null ) ? $row['purpose'] : '';
		$rows[]  = array(
			// ISO-8601 shape only; anything else becomes '' rather than reaching the page.
			'observed_at' => $clip( preg_replace( '/[^0-9TZ:.\-]/', '', (string) ( $row['observed_at'] ?? '' ) ), 32 ),
			'path'        => $clip( $row['path'] ?? '', 128 ),
			'user_agent'  => $clip( $row['user_agent'] ?? '', 512 ),
			'accept'      => $clip( $row['accept'] ?? '', 256 ),
			'vendor'      => snt_mr_normalize_vendor( $row['vendor'] ?? null ),
			'purpose'     => in_array( $purpose, $purposes, true ) ? $purpose : 'unknown',
			'family'      => in_array( $family, $families, true ) ? $family : 'other-bot',
			'hits'        => is_numeric( $row['hits'] ?? null ) ? max( 0, (int) $row['hits'] ) : 0,
		);
	}
	return $rows;
}

/**
 * Does this response predate the taxonomy? Distinguishes "an older Worker is
 * deployed" from "every read this window happened to be unclassified".
 *
 * @param array $rows Normalized rows.
 * @return bool True when NO row carries a taxonomy version.
 */
function snt_mr_taxonomy_absent( $rows ) {
	foreach ( (array) $rows as $r ) {
		if ( '' !== (string) ( $r['taxonomy_version'] ?? '' ) ) {
			return false;
		}
	}
	return true;
}

/**
 * The four `signed_agent` states that constitute a MEASUREMENT.
 *
 * Named once, here, beside the normalizer that produces them. 'unmeasured' and
 * 'other' are deliberately absent: the first is silence and the second is a
 * state this plugin does not know, and neither is evidence about an agent.
 *
 * @since 13.43.0
 * @return array<int,string>
 */
function snt_mr_measured_signed_states() {
	return array( 'valid', 'invalid', 'unknown-key', 'unsigned' );
}

/**
 * Fold `signed_agent` against the dimensions it shares a row with.
 *
 * WHY. `valid / measured` alone cannot say whether the verified reads come from
 * one agent or fifteen, which is what decides whether a license handshake is an
 * ecosystem surface or a bilateral arrangement. `by_surface` exists for a second
 * reason: verified hits on `agent-discovery` can be the same agents fetching an
 * endpoint that is new in the window (as /webmcp/bridge.js was on 2026-08-28),
 * which is not the finding "more agents adopted signatures".
 *
 * NULL, NOT ZEROS. An all-unmeasured window returns null: a zeroed block would
 * assert a measurement that was never taken, and no consumer could separate it
 * from a measured zero. Measured-with-none-verified is the DIFFERENT answer, and
 * it returns a real block whose leaderboards are empty arrays.
 *
 * Reads `signed_agent` as it stands on the row: snt_mr_fetch() has already
 * normalized it.
 *
 * @since 13.43.0
 * @param array $rows Normalized aggregate rows.
 * @return array{measured:int,valid:int,invalid:int,unknown_key:int,unsigned:int,by_agent:array,by_surface:array}|null
 */
function snt_mr_identity_breakdown( $rows ) {
	$states = snt_mr_measured_signed_states();
	$out    = array(
		'measured'    => 0,
		'valid'       => 0,
		'invalid'     => 0,
		'unknown_key' => 0,
		'unsigned'    => 0,
		'by_agent'    => array(),
		'by_surface'  => array(),
	);
	$agents   = array();
	$surfaces = array();

	foreach ( (array) $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$state = (string) ( $row['signed_agent'] ?? '' );
		if ( ! in_array( $state, $states, true ) ) {
			continue;
		}
		$hits              = max( 0, (int) ( $row['hits'] ?? 0 ) );
		$out['measured']  += $hits;
		// The payload key drops the hyphen the wire format uses; every other
		// state is already a legal identifier.
		$key         = 'unknown-key' === $state ? 'unknown_key' : $state;
		$out[ $key ] += $hits;

		// ONLY verified hits reach the leaderboards. An agent that FAILED
		// verification listed beside one that passed would read as proof of the
		// opposite of what it is.
		if ( 'valid' !== $state ) {
			continue;
		}
		$agent   = (string) ( $row['agent'] ?? '' );
		$surface = (string) ( $row['surface'] ?? '' );
		$agent   = '' === $agent ? '(unnamed)' : $agent;
		$surface = '' === $surface ? '(unnamed)' : $surface;

		$agents[ $agent ]     = ( $agents[ $agent ] ?? 0 ) + $hits;
		$surfaces[ $surface ] = ( $surfaces[ $surface ] ?? 0 ) + $hits;
	}

	if ( 0 === $out['measured'] ) {
		return null;
	}

	arsort( $agents );
	arsort( $surfaces );
	foreach ( $agents as $name => $hits ) {
		$out['by_agent'][] = array(
			'agent' => (string) $name,
			'hits'  => (int) $hits,
		);
	}
	foreach ( $surfaces as $name => $hits ) {
		$out['by_surface'][] = array(
			'surface' => (string) $name,
			'hits'    => (int) $hits,
		);
	}
	return $out;
}
