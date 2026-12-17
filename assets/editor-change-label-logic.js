/**
 * Signal & Noise Tools: the change-label step, pure decisions (2026-12-17).
 *
 * No DOM, no network, no wp.*: the panel (assets/editor-change-label.js)
 * consumes this file's one global, and Node requires the same file unmodified
 * (tests/editor-change-label-logic.cjs). The server decides whether a save is
 * held (inc/editor-change-label.php); nothing here compares text.
 */
( function ( factory ) {
	'use strict';
	var api = factory();
	if ( typeof window !== 'undefined' ) {
		window.sntChangeLabelLogic = api;
	}
	if ( typeof module !== 'undefined' && module.exports ) {
		module.exports = api;
	}
} )( function () {
	'use strict';

	var ASK = 'ask';
	var NONE = 'unclassified';
	var HOLD_CODE = 'sn_change_label_needed';

	/**
	 * What the editor sends with a save: the author's choice when one is
	 * waiting, otherwise a request to be asked. Autosaves and previews are
	 * left alone, and the edits object is never mutated.
	 */
	function tagEdits( edits, options, choice ) {
		if ( ! edits || 'object' !== typeof edits || ( options && ( options.isAutosave || options.isPreview ) ) ) {
			return edits;
		}
		var out = {};
		Object.keys( edits ).forEach( function ( k ) { out[ k ] = edits[ k ]; } );
		out.sn_change_label = 'string' === typeof choice && '' !== choice ? choice : ASK;
		return out;
	}

	/**
	 * Wrap a pre-save filter so a bug in it can never stop a save: core treats
	 * a throw from `editor.preSavePost` as "do not save". On any throw the
	 * edits pass through untouched and the save behaves as it did before.
	 */
	function failOpen( fn ) {
		return function ( edits, options ) {
			try {
				var out = fn( edits, options );
				return out && 'object' === typeof out ? out : edits;
			} catch ( e ) {
				return edits;
			}
		};
	}

	/** The server's hold, read from a failed request, or null for any other failure. */
	function holdFrom( err ) {
		if ( ! err || HOLD_CODE !== err.code || ! err.data || 'object' !== typeof err.data ) {
			return null;
		}
		var d = err.data;
		var list = function ( v ) { return Array.isArray( v ) ? v.map( String ) : []; };
		return {
			removed:      list( d.removed ),
			added:        list( d.added ),
			blocked:      list( d.blocked ),
			titleChanged: !! d.title_changed,
			labels:       d.labels && 'object' === typeof d.labels ? d.labels : {},
			style:        ( Array.isArray( d.style ) ? d.style : [] ).filter( function ( m ) { return m && m.label && m.count > 0; } ).map( styleLine ),
		};
	}

	/** One style mark as a line of text: "Em dash: 2" or "Spelling that is not American: 2 (colour, centre)". */
	function styleLine( m ) {
		return String( m.label ) + ': ' + String( m.count ) + ( m.detail ? ' (' + String( m.detail ) + ')' : '' );
	}

	/** The choices the panel offers: "No label" first, then every label this save may carry. */
	function choices( hold, noLabelText ) {
		var out = [ { value: NONE, label: noLabelText } ];
		Object.keys( hold.labels ).forEach( function ( value ) {
			if ( -1 === hold.blocked.indexOf( value ) ) {
				var text = String( hold.labels[ value ] );
				out.push( { value: value, label: text.charAt( 0 ).toUpperCase() + text.slice( 1 ) } );
			}
		} );
		return out;
	}

	return { ASK: ASK, NONE: NONE, HOLD_CODE: HOLD_CODE, tagEdits: tagEdits, failOpen: failOpen, holdFrom: holdFrom, choices: choices };
} );
