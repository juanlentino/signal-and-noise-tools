<?php
/**
 * Signal & Noise — ML artifact layer (corpus build + related-index reader).
 *
 * The stage between the pure kernel (inc/ml-kernel.php) and its consumers:
 * walks the published corpus, scores every post pair with the kernel, and
 * stores each post's top matches in post meta so read paths never compute.
 * Implements `snt_ml_related_for_post()` to the ARTIFACT CONTRACT pinned in
 * inc/ml-pipelines.php: list of {post_id,score} rows / [] = real "nothing
 * related" ANSWER / null ONLY when artifacts were never built — zero and
 * null are different answers (the realtime-zero-vs-null rule).
 *
 * Rebuild triggers: any transition into or out of 'publish' for posts
 * (coalesced through a deduped single event, so a burst of edits builds
 * once) plus a daily recurring backstop. The single-event and recurring
 * hooks are DELIBERATELY separate — sharing one hook would leave
 * wp_next_scheduled() permanently truthy for the single events (the
 * inc/analytics-rollup.php lesson).
 *
 * The relatedness weight blend is filterable HERE (`snt_ml_related_weights`)
 * — the kernel takes weights as a plain argument and stays pure.
 *
 * @package SignalNoiseTools
 * @since 10.15.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/public-text.php'; // sn_post_text_is_public(), sn_scheduled_visible_content().
require_once __DIR__ . '/html-hrefs.php'; // sn_html_a_hrefs(): link targets, read by core's HTML parser.

const SNT_ML_RELATED_META       = '_snt_ml_related';
const SNT_ML_CORPUS_META_OPT    = 'snt_ml_corpus_meta';
const SNT_ML_SEARCH_OPT         = 'snt_ml_search_index'; // v14.0.0: tf maps + idf for notes search (autoload=no).
const SNT_ML_REBUILD_HOOK       = 'snt_ml_rebuild';        // Daily recurring backstop.
const SNT_ML_REBUILD_ASYNC_HOOK = 'snt_ml_rebuild_async';  // Coalesced publish-burst single event.
const SNT_ML_TOP_N              = 10;
const SNT_ML_TOPICS_OPT         = 'snt_ml_topics';  // v10.21.0: corpus-wide topic partition (autoload=no).
const SNT_ML_TOPIC_THRESHOLD    = 0.35;             // Cosine floor for topic membership — looser than cousins' 0.6 by design.

if ( ! function_exists( 'snt_ml_extract_note_links' ) ) {
	/**
	 * Outbound internal /notes/ links from raw post_content, as slugs.
	 *
	 * Accepts absolute (home_url-prefixed) and site-relative hrefs; query
	 * strings and fragments are shed. External hosts and non-/notes/ internal
	 * paths carry no graph signal and are dropped. The hrefs are those of real
	 * <a> elements, read by core's HTML parser (sn_html_a_hrefs).
	 *
	 * @param string $content Raw post_content.
	 * @return string[] Deduped slug list (order of first appearance).
	 */
	function snt_ml_extract_note_links( $content ) {
		$hrefs = sn_html_a_hrefs( $content );
		if ( ! $hrefs ) {
			return array();
		}
		$home  = untrailingslashit( home_url() );
		$slugs = array();
		foreach ( $hrefs as $href ) {
			$href = trim( $href );
			if ( '' !== $home && 0 === strpos( $href, $home ) ) {
				$href = substr( $href, strlen( $home ) );
			}
			if ( preg_match( '#^/notes/([^/?\#]+)#', $href, $mm ) ) {
				$slugs[] = $mm[1];
			}
		}
		return array_values( array_unique( $slugs ) );
	}
}

if ( ! function_exists( 'snt_ml_build_corpus' ) ) {
	/**
	 * Full corpus build: tokenize every published post, score all pairs with
	 * the kernel, store each post's top SNT_ML_TOP_N matches in
	 * SNT_ML_RELATED_META, and stamp SNT_ML_CORPUS_META_OPT.
	 *
	 * Never silent: an EMPTY corpus is an ANSWER (ok:true, posts:0) and still
	 * stamps the option — "built over nothing" is a different state from
	 * "never built", and the reader depends on that distinction.
	 *
	 * @return array{ok:bool,posts:int,pairs:int,built_at:int}
	 */
	function snt_ml_build_corpus() {
		// What this build stores is read on public pages, so it reads only what
		// is public: no post with a password, no closed Scheduled block.
		$posts    = array_filter( snt_corpus_fetch_posts( 'publish', 'post' ), 'sn_post_text_is_public' );
		$built_at = time();

		$docs    = array();
		$profile = array();
		$stamp   = array();
		foreach ( $posts as $post ) {
			$id           = (int) $post->ID;
			$content      = sn_scheduled_visible_content( $post->post_content ?? '' );
			$docs[ $id ]  = snt_ml_tokenize( $content );
			$profile[ $id ] = array(
				'slug'      => (string) ( $post->post_name ?? '' ),
				'tags'      => snt_corpus_term_names( $id, 'post_tag' ),
				'links_out' => snt_ml_extract_note_links( $content ),
			);
			$stamp[ $id ] = $id . ':' . (string) ( $post->post_modified ?? '' );
		}

		$stats   = snt_ml_corpus_stats( $docs );
		$vectors = array();
		foreach ( $docs as $id => $tokens ) {
			$vectors[ $id ] = snt_ml_tfidf_vector( $tokens, $stats );
		}

		/**
		 * Filters the relatedness weight blend (kernel defaults shown).
		 *
		 * @param array $weights { lexical, tags, direct_link, co_link }.
		 */
		$weights = apply_filters( 'snt_ml_related_weights', array(
			'lexical'     => 0.55,
			'tags'        => 0.25,
			'direct_link' => 0.15,
			'co_link'     => 0.05,
		) );

		$ids     = array_keys( $docs );
		$n       = count( $ids );
		$related = array_fill_keys( $ids, array() );
		$pairs   = 0;

		/**
		 * v11.26.0: the LEXICAL term may come from semantic embeddings instead of
		 * TF-IDF. Only that term — the tag and link graph signals are independent
		 * evidence and keep their weights.
		 *
		 * ALL-OR-NOTHING, decided once here and never per pair. Embedding cosine
		 * and TF-IDF cosine have different distributions, so a ranking that mixed
		 * them would be meaningless while every individual number still looked
		 * plausible. If any vector is missing, the whole build stays lexical.
		 *
		 * CENTRED, per the 2026-08-19 measurement: raw cosine put one note in
		 * 23 of 33 results (hub share 69.7%) because a corpus restating one
		 * argument shares a large common component. Centring removes it and
		 * takes hub share to 30.3% while keeping the semantic pairs TF-IDF
		 * cannot see.
		 */
		$embed_vectors = array();
		// function_exists on sn_setting too: this build runs in lean contexts
		// (and its own suite) with no settings layer loaded, and the honest
		// default when the toggle cannot be READ is the deterministic path.
		$use_embed     = ( ! function_exists( 'sn_setting' ) || 'embeddings' === (string) sn_setting( 'ml.related_source', 'embeddings' ) )
			&& function_exists( 'snt_ml_embedding_for_post' )
			&& function_exists( 'snt_ml_embed_configured' )
			&& snt_ml_embed_configured();
		if ( $use_embed ) {
			foreach ( $ids as $id ) {
				$vec = snt_ml_embedding_for_post( (int) $id, snt_corpus_content_hash( sn_scheduled_visible_content( get_post_field( 'post_content', (int) $id ) ) ) );
				if ( is_wp_error( $vec ) || ! is_array( $vec ) || ! $vec ) {
					// One failure disqualifies the whole pass rather than
					// producing a half-embedded ranking.
					$use_embed = false;
					$embed_vectors = array();
					break;
				}
				$embed_vectors[ (int) $id ] = $vec;
			}
		}
		if ( $use_embed && function_exists( 'snt_ml_vec_center_all' ) ) {
			$embed_vectors = snt_ml_vec_center_all( $embed_vectors );
		}
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				$a = $ids[ $i ];
				$b = $ids[ $j ];
				$lexical = ( $use_embed && isset( $embed_vectors[ $a ], $embed_vectors[ $b ] ) )
					? snt_ml_vec_cosine( $embed_vectors[ $a ], $embed_vectors[ $b ] )
					: snt_ml_cosine( $vectors[ $a ], $vectors[ $b ] );
				// Centred cosine is signed; a negative similarity is "less alike
				// than average", which the blend must read as zero rather than as
				// a penalty that could drag a well-linked pair below zero.
				$score = snt_ml_related_score(
					max( 0.0, (float) $lexical ),
					snt_ml_graph_signals( $profile[ $a ], $profile[ $b ] ),
					$weights
				);
				$score = round( $score, 4 );
				$pairs++;
				if ( $score <= 0 ) {
					continue; // Zero signal is not relatedness: never stored, so [] stays a REAL answer.
				}
				$related[ $a ][] = array( 'post_id' => $b, 'score' => $score );
				$related[ $b ][] = array( 'post_id' => $a, 'score' => $score );
			}
		}

		foreach ( $related as $id => $rows ) {
			usort( $rows, static function ( $x, $y ) {
				if ( $x['score'] === $y['score'] ) {
					return $x['post_id'] <=> $y['post_id']; // Deterministic ties.
				}
				return $y['score'] <=> $x['score'];
			} );
			update_post_meta( $id, SNT_ML_RELATED_META, array_slice( $rows, 0, SNT_ML_TOP_N ) );
		}

		// Stamp WHICH lexical source built this artifact. Without it a reader
		// cannot tell an embeddings build from a fallback one, and "why did
		// related change" has no answer.
		$GLOBALS['snt_ml_last_lexical_source'] = $use_embed ? 'embeddings' : 'tfidf';

		// v10.21.0: topic clusters ride the same pass — the vectors are already
		// in memory, so the partition costs one extra upper-triangle walk.
		// Stored as its own corpus-wide option (the SNT_ML_CORPUS_META_OPT
		// idiom): clusters of {members, label}, deterministic, singletons excluded.
		$topic_rows = array();
		foreach ( snt_ml_topic_clusters( $vectors, SNT_ML_TOPIC_THRESHOLD ) as $members ) {
			$topic_rows[] = array(
				'members' => $members,
				'label'   => snt_ml_cluster_label( $vectors, $members ),
				// v11.3.0 (R4 4B), ADDITIVE: the reading chain — the ordering
				// the partition never stored. Rides the same pass because the
				// vectors are already in memory; consumers that read only
				// members/label are untouched (the additive-key rule).
				'path'    => snt_ml_cluster_path( $vectors, $members ),
			);
		}
		update_option( SNT_ML_TOPICS_OPT, array(
			'built_at'  => $built_at,
			'threshold' => SNT_ML_TOPIC_THRESHOLD,
			'clusters'  => $topic_rows,
			// v11.3.1, ADDITIVE: which plugin version WROTE this artifact.
			// Measured live on the v11.3.0 install: the install itself
			// triggered a rebuild ~3s after the files changed, old code ran,
			// and the artifact came out pre-upgrade-shaped — then sat stale
			// until the daily backstop. The stamp lets a shape mismatch heal
			// itself (snt_ml_stale_shape_check below) instead of by luck.
			'built_by'  => defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '',
		), false );

		sort( $stamp );
		update_option( SNT_ML_CORPUS_META_OPT, array(
			'fingerprint' => md5( implode( '|', $stamp ) ),
			'built_at'    => $built_at,
			'posts'       => $n,
			// ADDITIVE: the lexical source this build used, stored so the AI
			// screen can say what readers see (the request global lasts one request).
			'source'      => $use_embed ? 'embeddings' : 'tfidf',
		), false );

		// v14.0.0: the SEARCH INDEX. The related rows above are per-post and
		// the topics option is per-cluster; neither holds what a ranking needs —
		// the term frequencies and the corpus idf. Written beside them, from the
		// same $docs/$stats, stamped with the same built_at so the reader can
		// refuse a half-updated pair. Term-frequency maps, not token lists: the
		// map is what BM25 consumes and it is a fraction of the size.
		$search_docs = array();
		foreach ( $docs as $id => $tokens ) {
			$search_docs[ (int) $id ] = array(
				'tf'  => array_count_values( $tokens ),
				'len' => count( $tokens ),
			);
		}
		update_option( SNT_ML_SEARCH_OPT, array(
			'built_at' => $built_at,
			'built_by' => defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '',
			'stats'    => array(
				'idf'        => isset( $stats['idf'] ) ? $stats['idf'] : array(),
				'avg_length' => isset( $stats['avg_length'] ) ? (float) $stats['avg_length'] : 0.0,
			),
			'docs'     => $search_docs,
		), false );

		return array(
			'ok'       => true,
			'posts'    => $n,
			'pairs'    => $pairs,
			'clusters' => count( $topic_rows ),
			'built_at' => $built_at,
		);
	}
}

if ( ! function_exists( 'snt_ml_related_for_post' ) ) {
	/**
	 * Related-index reader — implements the ARTIFACT CONTRACT in
	 * inc/ml-pipelines.php verbatim: score-descending {post_id,score} rows,
	 * never $post_id itself, [] = real "nothing related", null = not built.
	 *
	 * Rows are re-gated on publish status at READ time: a post unpublished
	 * since the last build must vanish from every list immediately, not at
	 * the next rebuild. A post with no meta under a stamped corpus (published
	 * seconds ago, rebuild still queued) reads as [] — absence of a row is
	 * not absence of the index.
	 *
	 * @param int $post_id Post being read.
	 * @param int $limit   Max rows (clamped 1..SNT_ML_TOP_N).
	 * @return array|null List of {post_id:int,score:float}, or null when unbuilt.
	 */
	function snt_ml_related_for_post( $post_id, $limit ) {
		$meta = get_option( SNT_ML_CORPUS_META_OPT, false );
		if ( ! is_array( $meta ) || ! isset( $meta['built_at'] ) ) {
			return null; // Never built — distinct from every empty answer below.
		}
		$post_id = (int) $post_id;
		$limit   = max( 1, min( SNT_ML_TOP_N, (int) $limit ) );

		$rows = sn_post_text_is_public( get_post( $post_id ) ) ? get_post_meta( $post_id, SNT_ML_RELATED_META, true ) : null;
		if ( ! is_array( $rows ) ) {
			return array(); // Post not in the index: an empty ANSWER, not "not built".
		}

		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['post_id'], $row['score'] ) ) {
				continue; // Malformed row: skip, never fabricate.
			}
			$rid = (int) $row['post_id'];
			if ( $rid <= 0 || $rid === $post_id || ! sn_post_text_is_public( get_post( $rid ) ) ) {
				continue;
			}
			$out[] = array(
				'post_id' => $rid,
				'score'   => (float) $row['score'],
			);
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}
}

if ( ! function_exists( 'snt_ml_search_index' ) ) {
	/**
	 * The search index, or null when there is nothing trustworthy to rank
	 * with: never built, malformed, or built_at disagreeing with the corpus
	 * meta (a rebuild that wrote one option and died before the other). Null
	 * is "do not rank", which the caller turns into today's search.
	 *
	 * @since 14.0.0
	 * @return array{built_at:int,stats:array{idf:array<string,float>,avg_length:float},docs:array<int,array{tf:array<string,int>,len:int}>}|null
	 */
	function snt_ml_search_index() {
		$index = get_option( SNT_ML_SEARCH_OPT, false );
		$meta  = get_option( SNT_ML_CORPUS_META_OPT, false );
		if ( ! is_array( $index ) || ! is_array( $meta )
			|| ! isset( $index['built_at'], $index['docs'], $index['stats'], $meta['built_at'] )
			|| ! is_array( $index['docs'] ) || ! is_array( $index['stats'] )
			|| (int) $index['built_at'] !== (int) $meta['built_at'] ) {
			return null;
		}
		return $index;
	}
}

if ( ! function_exists( 'snt_ml_topics_get' ) ) {
	/**
	 * Read the stored topic partition (v10.21.0).
	 *
	 * NULL when the topics artifact was never built (unknown — never a
	 * fabricated empty list); the clusters array otherwise, [] being a REAL
	 * clusterless answer. Same honest-envelope contract as
	 * snt_ml_related_for_post().
	 *
	 * @return array<int,array{members:array<int,int>,label:string}>|null
	 */
	function snt_ml_topics_get() {
		$stored = get_option( SNT_ML_TOPICS_OPT );
		if ( ! is_array( $stored ) || ! isset( $stored['clusters'] ) || ! is_array( $stored['clusters'] ) ) {
			return null;
		}
		return $stored['clusters'];
	}
}

if ( ! function_exists( 'snt_ml_schedule_rebuild' ) ) {
	/**
	 * Coalesced rebuild: one deduped single event absorbs a publish burst
	 * (34 posts build in milliseconds, but one build per burst beats five).
	 */
	function snt_ml_schedule_rebuild() {
		if ( ! wp_next_scheduled( SNT_ML_REBUILD_ASYNC_HOOK ) ) {
			wp_schedule_single_event( time() + 30, SNT_ML_REBUILD_ASYNC_HOOK );
		}
	}
}

if ( ! function_exists( 'snt_ml_stale_shape_check' ) ) {
	/**
	 * Self-heal for artifacts written by a DIFFERENT plugin version.
	 *
	 * The option outlives the code that wrote it — and the reverse race is
	 * real too: measured 2026-08-14, the v11.3.0 install triggered a rebuild
	 * ~3 seconds after the files were replaced, the old code produced a
	 * pre-path artifact, and every consumer honestly reported "not built"
	 * until the daily backstop. A version mismatch now schedules the same
	 * coalesced rebuild every other trigger uses (+30s, so the rebuilding
	 * request is a fresh process on the new files, not the racing one).
	 *
	 * Never-built stays never-built: an absent option means the corpus has
	 * not earned an artifact yet, and the daily backstop owns that case.
	 *
	 * @return void
	 */
	function snt_ml_stale_shape_check() {
		$stored = get_option( SNT_ML_TOPICS_OPT );
		if ( ! is_array( $stored ) || ! isset( $stored['built_at'] ) ) {
			return;
		}
		$built_by = (string) ( $stored['built_by'] ?? '' );
		$current  = defined( 'SNT_VERSION' ) ? (string) SNT_VERSION : '';
		if ( $built_by !== $current ) {
			snt_ml_schedule_rebuild();
		}
	}
}
add_action( 'init', 'snt_ml_stale_shape_check' );

if ( ! function_exists( 'snt_ml_on_transition' ) ) {
	/**
	 * Corpus-membership changes only: a transition INTO or OUT OF 'publish'
	 * for posts. publish→publish (a plain edit of a live post) also rebuilds
	 * — its body/tags/links feed the scores. draft→draft churn never does.
	 *
	 * @param string $new_status New status.
	 * @param string $old_status Old status.
	 * @param object $post       WP_Post.
	 */
	function snt_ml_on_transition( $new_status, $old_status, $post ) {
		if ( 'post' !== (string) ( $post->post_type ?? '' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post->ID ) || wp_is_post_autosave( $post->ID ) ) {
			return;
		}
		if ( 'publish' !== $new_status && 'publish' !== $old_status ) {
			return; // Neither side published: the corpus is untouched.
		}
		snt_ml_schedule_rebuild();
	}
}
add_action( 'transition_post_status', 'snt_ml_on_transition', 10, 3 );
add_action( 'sn_schedule_fire', 'snt_ml_schedule_rebuild', 20 ); // SN_SCHEDULE_FIRE_HOOK: a Scheduled block opened or closed.

if ( ! function_exists( 'snt_ml_schedule_daily' ) ) {
	/**
	 * Daily recurring backstop (idempotent via wp_next_scheduled; hooked on
	 * init so it registers on front-end and WP-CLI requests too — the
	 * inc/analytics-rollup.php idiom).
	 */
	function snt_ml_schedule_daily() {
		if ( ! wp_next_scheduled( SNT_ML_REBUILD_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', SNT_ML_REBUILD_HOOK );
		}
	}
}
add_action( 'init', 'snt_ml_schedule_daily' );
add_action( SNT_ML_REBUILD_HOOK, 'snt_ml_build_corpus' );
add_action( SNT_ML_REBUILD_ASYNC_HOOK, 'snt_ml_build_corpus' );
