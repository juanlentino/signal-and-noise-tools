<?php
/**
 * Signal & Noise Tools: the notes in Spanish, one that was edited by hand after
 * its English one changed.
 *
 * Only the texts whose English changed are asked about, in one request
 * (note-es-translate-still.php), and only one that no longer says it is
 * written. Every other text stays as it is, and so does the mark of the
 * engine's own text, so the note still counts as edited by hand.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Spanish body in pieces, and what has to be asked for it.
 *
 * @param string   $en_body English body, as its page shows it.
 * @param string   $es_body Spanish one.
 * @param string[] $made_of Marks of the English that the Spanish says; none, and every text is asked about.
 * @param array    $more    From sn_note_es_more(), or [] when it was not kept.
 * @param bool     $looked  As in sn_note_es_pairs().
 * @param array    $words   From sn_note_es_gone_words().
 * @return array{pieces:array,ask:array<string,array{en:array,es:?string,sure:bool,was:string,had:?string,said:bool,turned?:bool}>,unsure:bool,look:array,stay:array<int,string>}|WP_Error look: as in sn_note_es_answers(); stay: English block => its mark of before, for one in it, '?' when that is not known.
 */
function sn_note_es_plan( string $en_body, string $es_body, array $made_of, array $more = array(), bool $looked = false, array $words = array() ) {
	$en = sn_note_es_parts( $en_body );
	$es = sn_note_es_parts( $es_body );
	if ( is_wp_error( $en ) || is_wp_error( $es ) ) {
		return is_wp_error( $en ) ? $en : $es;
	}
	$marks = array_merge( ...array_column( $en, 'marks' ) );
	$all   = $words + array_combine( $marks, array_column( array_merge( ...array_column( $en, 'values' ) ), 'text' ) ); // One that stood twice may have changed once.
	$pairs = sn_note_es_pairs( $en, $es, $made_of, $looked, $all );
	if ( null === $pairs ) {
		return sn_note_es_no_pair( sn_note_es_in_the_way( $en, $es, $made_of ) );
	}
	$own = array(); // Each block of its own stays behind the one it stood behind.
	$at  = -1;
	foreach ( $es as $j => $part ) {
		if ( in_array( $j, $pairs['own'], true ) ) {
			$own[ $at ][] = array( 'html' => $part['html'], 'texts' => array() );
		} elseif ( in_array( $j, $pairs['of'], true ) ) {
			$at = $j;
		}
	}
	$pieces = $own[-1] ?? array();
	$ask    = sn_note_es_gone( $pairs['gone'], $es, $all );
	if ( null === $ask ) {
		return sn_note_es_no_pair();
	}
	$look   = array();
	$stay   = array();
	$frames = $more['frames'] ?? array(); // By Spanish block, when its blocks are those of that English.
	$frames = count( $frames ) === count( $pairs['made'] ) ? array_combine( $pairs['made'], $frames ) : array();
	$was    = sn_note_es_was( $marks, $made_of, $all );
	$often  = static fn( $mark, $among ) => count( array_keys( $among, $mark, true ) );
	$nth    = 0;
	foreach ( $en as $i => $part ) {
		$j     = $pairs['of'][ $i ];
		$run   = $pairs['run'][ $i ] ?? array();
		$had   = $frames[ $j ?? -1 ] ?? '';
		$is    = sn_note_es_frame( $part );
		$its   = null === $j ? $is : sn_note_es_frame( $es[ $j ] );
		$stays = ! in_array( $is, array( $had, $its ), true ) && $its !== $had; // Both have another drawing, or it is not known whose is new.
		$at    = $run ? sn_note_es_inside( $part, $es[ $j ], $run, $stays, $looked ) : array();
		$texts = array();
		$grew  = $pairs['grown'][ $i ] ?? null;
		if ( null !== $grew && isset( $frames[ $grew ] ) && sn_note_es_frame( $es[ $grew ] ) !== $frames[ $grew ] ) {
			return sn_note_es_no_pair(); // A person set that table or list in another way.
		}
		foreach ( $part['values'] as $v => $value ) {
			$mark = $part['marks'][ $v ];
			$said = $run ? $at[ $v ][2] : ( null === $j ? in_array( $mark, $made_of, true ) : $often( $mark, $marks ) <= $often( $mark, $made_of ) );
			$held = $more || null === $j ? $more['tags'][ $mark ] ?? '' : sn_note_es_tags_mark( $es[ $j ]['values'][ $at[ $v ][0] ?? $v ]['text'] ); // When it is not known what they were, those of the Spanish tell.
			$tags = ( ! $more && null === $j ) || sn_note_es_tags_mark( $value['text'] ) === $held; // A link can change and the words not.
			$turn = $said && $tags && isset( $more['places'][ $mark ] ) && sn_note_es_places_mark( $value['text'] ) !== $more['places'][ $mark ]; // Or go to other words.
			$new  = ! $said || ! $tags || $turn;
			$text = null === $j ? $pairs['known'][ $mark ][0] ?? null : $es[ $j ]['values'][ $at[ $v ][0] ?? $v ]['text'];
			if ( null === $j && isset( $pairs['known'][ $mark ][1] ) ) {
				array_shift( $pairs['known'][ $mark ] ); // The same English text again takes the next Spanish one.
			}
			$back = null === $text ? $more['left'][ $mark . sn_note_es_tags_mark( $value['text'] ) ] ?? null : null; // It left once, and is here again.
			if ( null === $back && ( $new || null === $text ) ) {
				$from           = $run[ $at[ $v ][1] ?? -1 ] ?? null;
				$then           = $run ? ( $from === $mark ? '' : $all[ $from ] ?? '' ) : $was[ $nth ] ?? '';
				$from           = $from ?? ( '' === $then ? $mark : sn_note_es_mark( sn_note_es_plain( $then ) ) );
				$ask[ "$i.$v" ] = array( 'en' => $value, 'es' => $text, 'sure' => ! in_array( $i, $pairs['doubt'], true ), 'was' => $then, 'had' => $more && in_array( $from, $made_of, true ) ? $more['tags'][ $from ] ?? '' : null, 'said' => $said, 'turned' => $turn );
			}
			++$nth;
			$texts[ "$i.$v" ] = $text ?? $back;
		}
		$frame = null === $j || array_diff( $part['rest'], $made_of ) ? $part : $es[ $j ]; // New code or another picture comes with the English block.
		if ( '' !== $had ) { // And so does all that is not a word, but where a person changed that in the Spanish.
			$frame = $is !== $had && $its === $had ? $part : $es[ $j ];
		}
		if ( $stays && ( '' !== $had || ! $more || ( $part['marks'] !== $run && ! array_diff( $part['marks'], $run ) ) ) ) { // When only this one is not known, its texts in another order say that it changed.
			$stay[ $i ] = '' === $had ? '?' : $had; // What it was is not known, and that is kept too.
			/* translators: %s: the first Spanish text of the block, or its type. */
			$look[ "$i." ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( __( 'The drawing, the picture or the settings of this block changed in English, and the Spanish one has its own: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $es[ $j ]['values'][0]['text'] ?? $es[ $j ]['name'] ) ) );
		}
		$as_is    = null !== $j && array_column( $es[ $j ]['values'], 'text' ) === array_values( $texts );
		$pieces[] = array( 'html' => $frame['html'], 'texts' => $frame === $part || ! $as_is || array_intersect_key( $texts, $ask ) ? $texts : array(), 'new' => null === $j );
		$pieces   = array_merge( $pieces, null === $j ? array() : ( $own[ $j ] ?? array() ) );
	}
	return array( 'pieces' => $pieces, 'ask' => $ask, 'unsure' => ! empty( $pairs['unsure'] ), 'look' => $look, 'stay' => $stay );
}

/**
 * Bring it in line.
 *
 * @param WP_Post  $en     English one, as it was read: its body holds only what its page showed.
 * @param string   $hash   Its hash at that moment.
 * @param string[] $hidden Marks of what it hid at that moment.
 * @param string[] $fields Its title, summary and search texts.
 * @param int      $es_id  Its Spanish one.
 * @return int|WP_Error
 */
function sn_note_es_catch_up( WP_Post $en, string $hash, array $hidden, array $fields, int $es_id ) {
	$es   = get_post( $es_id );
	$was  = sn_note_es_hash( $es_id );
	$more = (array) ( get_post_meta( $es_id, SN_NOTE_ES_SOURCE_MORE, true ) ?: array() ); // Empty when it is not known what they were.
	$old  = (array) ( get_post_meta( $es_id, SN_NOTE_ES_SOURCE_TEXTS, true ) ?: array() );
	$seen = $hash === get_post_meta( $es_id, SN_NOTE_ES_LOOKED, true );
	if ( sn_note_es_is_closed( $es ) ) {
		return new WP_Error( 'sn_note_es_closed', __( 'The Spanish one is a draft, is private or has a password, so its text is not sent to be checked. Once it is published without one, it is checked.', 'signal-and-noise-tools' ) );
	}
	$no = sn_note_es_certain( $en->post_content ) ?? sn_note_es_certain( $es->post_content ); // Each block may be certain by itself.
	if ( $no ) {
		return $no;
	}
	$plan = sn_note_es_plan( $en->post_content, $es->post_content, $old, $more, $seen, sn_note_es_gone_words( $en->ID, $old, sn_note_es_marks( $en->post_content ) ?? array() ) );
	if ( ! is_wp_error( $plan ) && $plan['unsure'] && array_intersect( $old, $hidden ) ) {
		$plan = sn_note_es_no_pair(); // One of the terms that seem its own may be the one that English hides now.
	}
	$has  = array( 'title' => $es->post_title, 'excerpt' => $es->post_excerpt, 'seo_title' => sn_post_settings_get_seo_title( $es_id ), 'description' => sn_post_settings_get_description( $es_id ) );
	$ask  = array();
	foreach ( $fields as $name => $text ) {
		$before = trim( (string) ( $more['fields'][ $name ] ?? '' ) );
		if ( trim( $text ) !== $before ) {
			$ask[ $name ] = array( 'en' => array( 'text' => esc_html( $text ), 'kind' => 'plain', 'is' => $name ), 'es' => '' === $has[ $name ] ? null : esc_html( $has[ $name ] ), 'sure' => isset( $more['fields'][ $name ] ), 'was' => esc_html( $before ), 'had' => '' );
		}
	}
	$open = sn_note_es_marks( sn_scheduled_visible_content( $es->post_content, true ) ) ?? array();
	$shut = static fn( $one ) => null !== $one['es'] && ! in_array( sn_note_es_mark( sn_note_es_plain( $one['es'] ) ), $open, true ); // What the Spanish page does not show is not sent either.
	$left = is_wp_error( $plan ) ? array() : array_filter( $plan['ask'], static fn( $one ) => isset( $one['gone'] ) );
	$mute = array_filter( $left, static fn( $one ) => $shut( $one ) || in_array( sn_note_es_mark( sn_note_es_plain( $one['en']['text'] ) ), $hidden, true ) );
	$plan = in_array( false, array_column( $mute, 'sure' ), true ) ? sn_note_es_no_pair() : $plan; // It may not be sent, and its words do not tell.
	$look = is_wp_error( $plan ) ? array() : $plan['look'];
	foreach ( is_wp_error( $plan ) ? array() : array_diff_key( $plan['ask'], $mute ) as $key => $one ) {
		if ( $shut( $one ) ) {
			/* translators: %s: the Spanish text. */
			$look[ $key ] = array( 'n' => count( $look ) + 1, 'reason' => sprintf( __( 'It is hidden on the Spanish page, so it was not checked against the English, which changed: %s', 'signal-and-noise-tools' ), sn_note_es_plain( $one['es'] ) ) );
			continue;
		}
		$ask[ $key ] = array( 'was' => in_array( sn_note_es_mark( sn_note_es_plain( $one['was'] ) ), $hidden, true ) ? '' : $one['was'] ) + $one; // Nor what the English hides now.
	}
	$got = is_wp_error( $plan ) ? $plan : sn_note_es_answers( $ask, $look, $seen );
	if ( is_wp_error( $got ) ) {
		if ( 'sn_note_es_place' === $got->get_error_code() ) {
			update_post_meta( $es_id, SN_NOTE_ES_LOOKED, 'not placed ' . $hash ); // Until a person saves it: sn_note_es_try_again().
		}
		return $got;
	}
	$body = '';
	foreach ( $plan['pieces'] as $piece ) {
		$html = $piece['texts'] ? sn_note_es_put( $piece['html'], array_values( array_replace( $piece['texts'], array_intersect_key( $got, $piece['texts'] ) ) ) ) : $piece['html'];
		if ( is_wp_error( $html ) ) {
			return $html;
		}
		$body .= ( $piece['new'] ?? false ) && '' !== $body && ! str_ends_with( $body, "\n" ) ? "\n\n" . $html : $html;
	}
	$new = array_map( static fn( $t ) => sanitize_text_field( sn_note_es_decode( $t ) ), array_diff_assoc( array_intersect_key( $got, $has ), array_map( 'esc_html', $has ) ) ) + $has; // One that says the same stays as it is stored.
	$its  = static fn( $html ) => sn_note_es_mark( sn_note_es_plain( (string) $html ) );
	$said = array(); // The Spanish of each text that was asked about, as a mark.
	$tags = array(); // Those that the English had where hers does not follow yet: the next pass sees that too.
	foreach ( $ask + $plan['ask'] as $key => $one ) {
		$mark = $its( $got[ $key ] ?? $one['es'] );
		if ( empty( $one['said'] ) ) {
			$said[] = $mark;
		}
		if ( isset( $look[ $key ]['had'] ) ) {
			$tags[ $its( $one['en']['text'] ) ] = $look[ $key ]['had'];
		} elseif ( isset( $look[ $key ] ) ) {
			$look[ $key ]['es'] = $mark;
		}
	}
	$no  = sn_note_es_may_store( $en, $hidden, sn_note_es_marks( $en->post_content ) ?? array(), $es_id, sn_note_es_look_again( $en->ID ) );
	if ( $no ) {
		return $no;
	}
	if ( sn_note_es_hash( $es_id ) !== $was ) {
		return new WP_Error( 'sn_note_es_turned', __( 'The Spanish was edited meanwhile, so it is compared again.', 'signal-and-noise-tools' ) );
	}
	if ( sn_note_es_hash_of( array( $new['title'], $new['excerpt'], $new['seo_title'], $new['description'], $body ) ) !== $was ) {
		$no = sn_note_es_brings( array( $body, ...array_values( $new ) ), array( $en->post_content, $es->post_content, ...array_values( $fields ), ...array_values( $has ), ...array_values( $more['left'] ?? array() ) ) );
		if ( $no ) {
			return $no;
		}
		$id = sn_note_es_save( array( 'ID' => $es_id, 'post_title' => $new['title'], 'post_excerpt' => $new['excerpt'], 'post_content' => $body, 'meta_input' => array( '_sn_seo_title' => $new['seo_title'], '_sn_meta_description' => $new['description'] ) ) );
		if ( is_wp_error( $id ) || ! $id ) {
			return is_wp_error( $id ) ? $id : new WP_Error( 'sn_note_es_save', __( 'WordPress did not save the Spanish version.', 'signal-and-noise-tools' ) );
		}
	}
	sn_note_es_says( $es_id, $en, $hash, $hidden, array_diff_key( $fields, array_diff_key( $look, array_diff_assoc( $new, $has ) ) ), array( 'frames' => $plan['stay'], 'tags' => $tags ), array_column( $left, 'hers', 'gone' ) + ( $more['left'] ?? array() ) ); // A title or a summary that stayed as it was and is to be looked at stays unknown, so the next pass asks about it again.
	// What was there to look at before is there until a person saves the Spanish, or its text is gone, rewritten or asked about again.
	$often = static fn( $mark, $among ) => count( array_keys( $among, $mark, true ) );
	$marks = array_merge( sn_note_es_marks( $body ) ?? array(), array_map( static fn( $text ) => $its( esc_html( $text ) ), array_values( $new ) ) );
	$list  = array_filter( (array) ( get_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED, true ) ?: array() ), static fn( $one ) => $often( $one['es'] ?? '', $marks ) > $often( $one['es'] ?? '', $said ) );
	$list  = array_values( array_column( array_merge( $list, array_values( $look ) ), null, 'reason' ) ); // Each of them once.
	update_post_meta( $es_id, SN_NOTE_ES_UNAPPLIED, wp_slash( array_map( static fn( $one, $n ) => array( 'n' => $n + 1 ) + $one, $list, array_keys( $list ) ) ) );
	return $es_id;
}
