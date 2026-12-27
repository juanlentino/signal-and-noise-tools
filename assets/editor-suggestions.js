/**
 * Signal & Noise Tools: "Suggest keywords" and "Suggest links" in the editor.
 *
 * Two actions on window.sntPostSettingsActions, painted by the Signal & Noise
 * document panel (assets/post-settings-panel.js): keywords under the Focus
 * keyword field, links as a row of their own. Each brings its own component,
 * because it shows a list to choose from instead of writing one value.
 *
 * Each press runs one read-only ability (keyword-candidates, link-candidates)
 * that ranks what the site has stored. No AI is called. Both read the SAVED
 * text of the post. A chosen keyword goes into the field and is stored with
 * the post; a link is copied, and the text is never changed from here.
 *
 * No JSX (classic script, as assets/post-settings-panel.js).
 */
( function( wp ) {
	'use strict';
	if ( ! wp || ! wp.element || ! wp.components || ! wp.data || ! wp.i18n || ! wp.htmlEntities || ! window.sntAbilityRun ) {
		return;
	}
	var el = wp.element.createElement;
	var C = wp.components;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;
	var decode = wp.htmlEntities.decodeEntities;
	var LIST = { listStyle: 'none', margin: '0 0 12px', padding: 0 };

	// The button, its live region and the list. `kind` holds the ability, the
	// words and how the list is drawn; `say` changes the live region.
	function Suggest( kind, props ) {
		var state = wp.element.useState( { busy: false, note: '', list: [] } );
		var s = state[ 0 ];
		var set = state[ 1 ];
		function click() {
			var editor = wp.data.select( 'core/editor' );
			if ( ! props.postId || editor.isEditedPostNew() ) {
				set( { busy: false, note: __( 'Save the post first. Suggestions read the saved text.', 'signal-and-noise-tools' ), list: [] } );
				return;
			}
			set( { busy: true, note: __( 'Looking for suggestions…', 'signal-and-noise-tools' ), list: [] } );
			window.sntAbilityRun( kind.ability, { post_id: props.postId } ).then( function( res ) {
				var list = res && res.candidates;
				if ( ! Array.isArray( list ) ) {
					throw {}; // No list is a failed read, not an empty answer.
				}
				set( { busy: false, note: list.length ? kind.found( list.length ) : kind.empty( editor ), list: list } );
			} ).catch( function( err ) {
				var note = 'snt_ml_not_built' === ( err && err.code )
					? __( 'The list of related notes is not ready yet. It is built after a note is published, and once a day.', 'signal-and-noise-tools' )
					: __( 'Could not get suggestions.', 'signal-and-noise-tools' ) + ' ' + ( ( err && err.message ) || '' );
				set( { busy: false, note: note, list: [] } );
			} );
		}
		function say( note ) {
			set( { busy: false, note: note, list: s.list } );
		}
		return el( 'div', { className: 'snt-suggestions' },
			el( 'div', { style: { display: 'flex', alignItems: 'center', gap: '8px', margin: '4px 0 8px' } },
				el( 'span', { role: 'status', style: { flex: 1, fontSize: '12px', color: '#646970' } }, s.note ),
				el( C.Button, { variant: 'secondary', size: 'compact', isBusy: s.busy, disabled: s.busy, accessibleWhenDisabled: true, onClick: click }, props.action.label )
			),
			s.list.length ? kind.draw( s.list, say, props ) : null
		);
	}

	var KEYWORDS = {
		ability: 'keyword-candidates',
		found: function( n ) {
			/* translators: %d: number of suggested keywords. */
			return sprintf( _n( '%d suggestion from the saved text. Choose it to fill the field.', '%d suggestions from the saved text. Choose one to fill the field.', n, 'signal-and-noise-tools' ), n );
		},
		empty: function() {
			return __( 'The saved text has no words to suggest.', 'signal-and-noise-tools' );
		},
		draw: function( list, say, props ) {
			return el( 'ul', { role: 'list', 'aria-label': __( 'Suggested keywords', 'signal-and-noise-tools' ), style: Object.assign( { display: 'flex', flexWrap: 'wrap', gap: '4px' }, LIST ) }, list.map( function( c ) {
				return el( 'li', { key: c.term, style: { margin: 0 } }, el( C.Button, { variant: 'secondary', size: 'small', onClick: function() {
					props.apply( c.term );
					/* translators: %s: the chosen keyword. */
					say( sprintf( __( '“%s” is in the field. Save the post to keep it.', 'signal-and-noise-tools' ), c.term ) );
				} }, c.term ) );
			} ) );
		}
	};

	// One suggested note: its name, the reason, and a button that copies its address.
	function LinkRow( props ) {
		var c = props.link;
		var title = decode( c.title || '' ) || c.url;
		function copy() {
			( navigator.clipboard ? navigator.clipboard.writeText( c.url ) : Promise.reject() ).then( function() {
				/* translators: %s: title of a note. */
				props.say( sprintf( __( 'Copied the link to “%s”.', 'signal-and-noise-tools' ), title ) );
			}, function() {
				props.say( __( 'The browser did not allow the copy. Open the link and copy its address.', 'signal-and-noise-tools' ) );
			} );
		}
		var tags = ( c.shared_tags || [] ).map( decode ).join( ', ' );
		var why = tags
			/* translators: 1: tag names, 2: a number from 0 to 1. */
			? sprintf( __( 'Shared tags: %1$s. Score %2$s.', 'signal-and-noise-tools' ), tags, c.score.toFixed( 2 ) )
			/* translators: %s: a number from 0 to 1. */
			: sprintf( __( 'Similar in text or links. Score %s.', 'signal-and-noise-tools' ), c.score.toFixed( 2 ) );
		return el( 'li', { style: { display: 'flex', alignItems: 'center', gap: '8px', margin: 0, padding: '6px 0' } },
			el( 'div', { style: { flex: 1, minWidth: 0, overflowWrap: 'anywhere' } },
				el( C.ExternalLink, { href: c.url }, title ),
				el( 'div', { style: { fontSize: '12px', color: '#646970' } }, why )
			),
			/* translators: %s: title of a note. */
			el( C.Button, { variant: 'secondary', size: 'small', onClick: copy, 'aria-label': sprintf( __( 'Copy link: %s', 'signal-and-noise-tools' ), title ) }, __( 'Copy link', 'signal-and-noise-tools' ) )
		);
	}

	var LINKS = {
		ability: 'link-candidates',
		found: function( n ) {
			/* translators: %d: number of suggested notes. */
			return sprintf( _n( '%d related note without a link in the saved text.', '%d related notes without a link in the saved text.', n, 'signal-and-noise-tools' ), n );
		},
		// The index holds published notes without a password, so any other post gets
		// an empty answer that says nothing about its links.
		empty: function( editor ) {
			return 'publish' === editor.getCurrentPostAttribute( 'status' ) && ! editor.getCurrentPostAttribute( 'password' )
				? __( 'No links to add. The related notes are already linked, no other note is close to this one, or this note is not in the list of related notes yet.', 'signal-and-noise-tools' )
				: __( 'Links are suggested only for published notes without a password.', 'signal-and-noise-tools' );
		},
		draw: function( list, say ) {
			return el( 'ul', { role: 'list', 'aria-label': __( 'Suggested links', 'signal-and-noise-tools' ), style: LIST }, list.map( function( c ) {
				return el( LinkRow, { key: c.url, link: c, say: say } );
			} ) );
		}
	};

	window.sntPostSettingsActions = window.sntPostSettingsActions || [];
	window.sntPostSettingsActions.push( {
		id: 'suggest-keywords',
		field: '_sn_focus_keyword',
		label: __( 'Suggest keywords', 'signal-and-noise-tools' ),
		component: function( props ) { return Suggest( KEYWORDS, props ); }
	}, {
		id: 'suggest-links',
		title: __( 'Links to related notes', 'signal-and-noise-tools' ),
		help: __( 'For published notes. A higher score means a closer note. Copy a link, select words in the text and paste it there.', 'signal-and-noise-tools' ),
		label: __( 'Suggest links', 'signal-and-noise-tools' ),
		component: function( props ) { return Suggest( LINKS, props ); }
	} );
} )( window.wp );
