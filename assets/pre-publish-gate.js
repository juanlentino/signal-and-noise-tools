/**
 * Signal & Noise Tools — pre-publish mistake gate (v4.11.0).
 *
 * Registers a PluginPrePublishPanel (from @wordpress/editor) that lists
 * *advisory* warnings about easy-to-miss mistakes before a post/page is
 * published. Advisory only — it never calls lockPostSaving, so the author
 * can publish regardless. 100% client-side; makes ZERO AI / network calls.
 *
 * Checks (computed reactively via wp.data.useSelect on core/editor):
 *   - noindex left ON          → post & page
 *   - empty SN meta description → post & page
 *   - zero tags                → post only
 *   - five tags or more        → post only (16.9.2; a nudge toward the tag
 *     descriptions, the line arrives from PHP as
 *     window.sntPrePublishGateConfig.tagCeiling, never a number here)
 *
 * No JSX (classic-script IIFE, matching assets/command-palette.js): every
 * node is built with wp.element.createElement.
 *
 * Verified against WordPress/gutenberg trunk (2026-06-07):
 *   - packages/editor/src/components/index.js exports PluginPrePublishPanel.
 *   - plugin-pre-publish-panel/index.js props: { children, title, initialOpen, ... }.
 *   - store/selectors.js: getCurrentPostType(); getEditedPostAttribute('meta')
 *     merges saved + edits; getEditedPostAttribute('tags') is an array of
 *     term ids (empty array when none).
 *
 * @since plugin v4.11.0
 */
( function() {
	'use strict';

	if ( typeof window === 'undefined' || ! window.wp ) {
		return;
	}
	var wp = window.wp;

	// Editor-only surface: bail cleanly outside the block editor (the script
	// is only enqueued on post.php / post-new.php, but guard anyway).
	if ( ! wp.plugins || ! wp.editor || ! wp.element || ! wp.data ) {
		return;
	}

	var el = wp.element.createElement;
	var __ = ( wp.i18n && wp.i18n.__ ) || function( s ) { return s; };
	var PluginPrePublishPanel = wp.editor.PluginPrePublishPanel;
	if ( ! PluginPrePublishPanel ) {
		return;
	}

	// Count <img> tags with no alt attribute in serialized content — the SAME
	// semantic as the server-side Content-Health extractor
	// (sn_health_extract_inline_imgs_without_alt, inc/health-check-missing-alt.php):
	// an alt= attribute of ANY value passes; only a missing attribute counts.
	// Covers plain images and gallery items alike (both serialize to <img>).
	function countImgsWithoutAlt( content ) {
		var count = 0;
		var matches = String( content || '' ).match( /<img\b[^>]*>/gi ) || [];
		matches.forEach( function( tag ) {
			if ( ! /\balt\s*=/i.test( tag ) ) {
				count++;
			}
		} );
		return count;
	}

	// A stored reading that does not parse is said: an empty list would read as "nothing found".
	var UNREADABLE = __( 'The stored Jev reading of this draft\u2019s argument could not be read. Save the draft again to have Jev read it.', 'signal-noise-tools' );
	var UNREADABLE_TELLS = __( 'The stored Jev reading of this draft\u2019s paragraphs could not be read. Save the draft again to have Jev read it.', 'signal-noise-tools' );

	// 16.4.0: the collision reading → warning strings. Pure; exported on the
	// gate's namespace for the test's sake.
	function collisionWarnings( raw ) {
		var out = [];
		if ( ! raw || 'string' !== typeof raw ) {
			return out;
		}
		var rec;
		try {
			rec = JSON.parse( raw );
		} catch ( e ) {
			return [ UNREADABLE ];
		}
		if ( ! rec || ! Array.isArray( rec.rows ) ) {
			return out;
		}
		// 16.4.1: the panel warns at 0.6. The server keeps 0.5 for the record's
		// count and the lane map; the first live map (44 notes, 19 pairs at 0.5)
		// read the 0.5..0.6 band as shared vocabulary, not a shared argument.
		rec.rows.forEach( function( r ) {
			if ( r && typeof r.noul === 'number' && r.noul >= 0.6 ) {
				out.push(
					__( 'Jev reads this draft as making the argument of', 'signal-noise-tools' ) +
					' \u201c' + String( r.title ) + '\u201d (' + r.noul.toFixed( 2 ) + '). ' +
					__( 'Notes are never edited after publication: if the lane is the same, merge or hold.', 'signal-noise-tools' )
				);
			}
		} );
		if ( rec.error ) {
			out.push( __( 'Jev could not read this draft on the last save:', 'signal-noise-tools' ) + ' ' + String( rec.error ) );
		}
		return out;
	}
	window.sntPrePublishGate = window.sntPrePublishGate || {};
	window.sntPrePublishGate.collisionWarnings = collisionWarnings;

	/**
	 * 16.7.0: the anti-tell pass. The server counted the regex tells and
	 * asked Jev about the ones that need a reading on the last save
	 * (inc/jev-tells.php); this panel only reads the stored JSON. One line
	 * per Jev row at or above the line, one line for the regex tells.
	 */
	var TELL_LABEL = {
		tricolon: 'a three-part list built for rhythm',
		anaphora: 'consecutive openings repeated for effect',
		symmetric: 'the "It is not X. It is Y." pair',
		closer: 'a closer that restates the thesis',
		em_dash: 'em dash',
		quietly: '"quietly" as an intensifier',
		not_just: '"not just X but Y"',
		hedge_cluster: 'a hedge cluster',
		uniform_rhythm: 'three same-length sentences in a row'
	};
	function tellWarnings( raw ) {
		var out = [];
		if ( ! raw || 'string' !== typeof raw ) {
			return out;
		}
		var rec;
		try {
			rec = JSON.parse( raw );
		} catch ( e ) {
			return [ UNREADABLE_TELLS ];
		}
		if ( ! rec ) {
			return out;
		}
		( Array.isArray( rec.rows ) ? rec.rows : [] ).forEach( function( r ) {
			if ( r && 'number' === typeof r.noul && r.noul >= 0.6 ) {
				out.push( 'Jev reads paragraph ' + r.p + ' as ' + ( TELL_LABEL[ r.tell ] || r.tell ) + ' (' + r.noul.toFixed( 2 ) + '): "' + String( r.excerpt || '' ) + '…"' );
			}
		} );
		var det = Array.isArray( rec.deterministic ) ? rec.deterministic : [];
		if ( det.length ) {
			out.push( 'Tells the playbook bans, counted: ' + det.map( function( d ) {
				return d.count + ' × ' + ( TELL_LABEL[ d.tell ] || d.tell );
			} ).join( ', ' ) + '. Notes are never edited after publication.' );
		}
		if ( rec.error && ! String( rec.error ).endsWith( 'no-key' ) ) {
			out.push( 'The anti-tell pass could not run on the last save: ' + String( rec.error ) );
		}
		return out;
	}
	window.sntPrePublishGate.tellWarnings = tellWarnings;

	// Compute the advisory warning strings from an editor-store selector.
	// Returns a (possibly empty) array of plain strings. Takes the selected
	// `core/editor` store object so the caller can subscribe via useSelect.
	function computeWarnings( editor ) {
		if ( ! editor ) {
			return [];
		}

		var postType = editor.getCurrentPostType();
		var meta = editor.getEditedPostAttribute( 'meta' ) || {};
		var warnings = [];

		// noindex left ON — applies to posts AND pages.
		if ( meta._sn_noindex ) {
			warnings.push( __( 'Search-engine indexing is turned OFF (noindex). This page won’t appear in search results.', 'signal-noise-tools' ) );
		}

		// Empty SN meta description — applies to posts AND pages.
		var metaDesc = meta._sn_meta_description;
		if ( ! metaDesc || ! String( metaDesc ).trim() ) {
			warnings.push( __( 'No meta description set. Search engines will guess one from the body.', 'signal-noise-tools' ) );
		}

		// Images (incl. gallery items) without alt — posts AND pages. wp.data
		// only: reads the edited serialized content; the regex mirrors the
		// server-side sn_health_extract_inline_imgs_without_alt semantics, so
		// the editor advisory and the Health scan can never disagree.
		var content = editor.getEditedPostAttribute( 'content' );
		if ( 'function' === typeof content ) {
			content = ''; // unsaved-block edge: content may be a serializer fn — skip, never call it here.
		}
		var missingAlt = countImgsWithoutAlt( content );
		if ( missingAlt > 0 ) {
			warnings.push(
				1 === missingAlt
					? __( '1 image has no alt text. Screen readers and search engines see nothing.', 'signal-noise-tools' )
					: missingAlt + ' ' + __( 'images have no alt text. Screen readers and search engines see nothing.', 'signal-noise-tools' )
			);
		}

		// Zero tags — posts only (pages aren’t tagged).
		if ( 'post' === postType ) {
			var tags = editor.getEditedPostAttribute( 'tags' );
			var tagCount = Array.isArray( tags ) ? tags.length : 0;
			if ( tagCount === 0 ) {
				warnings.push( __( 'No tags assigned. Tags help readers discover related posts.', 'signal-noise-tools' ) );
			}
			var cfg = window.sntPrePublishGateConfig || {};
			var ceiling = parseInt( cfg.tagCeiling, 10 );
			if ( ceiling > 0 && tagCount > ceiling ) {
				warnings.push( tagCount + ' ' + __( 'tags. Each one promises the note covers its description; drop any it only brushes.', 'signal-noise-tools' ) );
			}

			// Empty excerpt — posts only (the theme's cards + feeds lean on it).
			var excerpt = editor.getEditedPostAttribute( 'excerpt' );
			if ( ! excerpt || ! String( excerpt ).trim() ) {
				warnings.push( __( 'No excerpt set. Cards, feeds, and the .json twin fall back to a truncated body.', 'signal-noise-tools' ) );
			}

			// 16.4.0: the collision gate. The server asked Jev on the last save
			// (inc/jev-collision.php) and stored the reading as JSON meta; this
			// panel only reads it. A note over the line is a note this draft may
			// re-argue; the author decides. No meta = no key, or not saved yet.
			warnings = warnings.concat( collisionWarnings( meta._sn_jev_collision ) );
			// 16.7.0: the anti-tell pass, same contract.
			warnings = warnings.concat( tellWarnings( meta._sn_jev_tells ) );
		}

		return warnings;
	}

	function render() {
		// useSelect SUBSCRIBES this component to core/editor so the advisory
		// list recomputes as the author edits meta/tags. A bare wp.data.select()
		// would run ONCE at editor mount and go stale: PluginArea only re-renders
		// plugins on plugin-registry changes, never on store changes (verified
		// vs gutenberg trunk packages/plugins/.../plugin-area). render() is
		// mounted by PluginArea as a function component, so this hook is valid.
		var warnings = wp.data.useSelect( function( select ) {
			return computeWarnings( select( 'core/editor' ) );
		}, [] );

		var body;
		if ( warnings.length === 0 ) {
			body = el(
				'p',
				{ style: { margin: 0 } },
				__( 'No issues spotted. Looks good to publish.', 'signal-noise-tools' )
			);
		} else {
			body = el(
				'ul',
				{ style: { margin: 0, paddingLeft: '1.2em', listStyle: 'disc' } },
				warnings.map( function( text, i ) {
					return el( 'li', { key: i, style: { marginBottom: '0.4em' } }, text );
				} )
			);
		}

		return el(
			PluginPrePublishPanel,
			{
				title: __( 'Signal & Noise checks', 'signal-noise-tools' ),
				initialOpen: true,
			},
			body
		);
	}

	wp.plugins.registerPlugin( 'snt-pre-publish-gate', { render: render } );
} )();
