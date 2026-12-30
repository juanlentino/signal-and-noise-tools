<?php
/**
 * S&N Dashboard — Connections → Webhooks: the leaf's parts.
 *
 * Every piece the classic tab paints (inc/webhooks-admin.php), as kit
 * markup: the per-webhook editor (the `webhook_update` form, the
 * `webhook_delete` form with the same confirm, the reveal-once secret; the
 * delivery log is connections-webhooks-log.php), the `webhook_add` form, the `monitoring_save` form's token
 * fields (mirroring sn_uptime_status_token_field_html() and
 * sn_spend_watch_settings_fields_html(), which emit wp-admin markup), the
 * rail's status box and the payload reference.
 *
 * @package SignalNoiseTools
 * @since 13.106.0
 */

namespace SignalNoise\OpenStationHost\Dashboard\Leaves;

if ( ! defined( 'ABSPATH' ) ) {
	defined( 'OPENSTATION_STANDALONE' ) || exit;
}

/**
 * The webhook whose secret is shown once. The classic page reads
 * `$_GET['new_id']`, which inc/admin-page.php derives from the `wh_added_` /
 * `wh_rotated_` flash code; the window keeps that code in state.
 *
 * @param array<string,mixed> $ctx Leaf context.
 * @return string
 */
function webhooks_new_id( array $ctx ) {
	$state = $ctx['state'] ?? null;
	$flash = is_object( $state ) && method_exists( $state, 'get' ) ? (string) $state->get( 'flash' ) : '';
	foreach ( array( 'wh_added_', 'wh_rotated_' ) as $prefix ) {
		if ( 0 === strpos( $flash, $prefix ) ) {
			return sanitize_text_field( substr( $flash, strlen( $prefix ) ) );
		}
	}
	return '';
}

/**
 * Inline code inside prose (the classic `<code>`).
 *
 * @param string $text Code text.
 * @return string
 */
function webhooks_code( $text ) {
	return \snt_kit_code( $text, false );
}

/**
 * A native `<form>` for `webhook_update` / `webhook_add`: the `events[]`
 * group in this form (and, riding along, `name`, `url`, `enabled` and
 * `rotate_secret`) must be native inputs so a real `FormData` carries them: `<os-form>` collects its
 * values by name, later-wins, and reads every checkbox as a boolean
 * (os-form.ts `getValues()`/`_readField()`, OpenStation 1.1.6), which would
 * collapse four `events[]` boxes into one and turn `enabled`/`rotate_secret`
 * into booleans under a name FormData never sees. Same fix as
 * content-tags-parts.php's `tags_form()` for the same mechanic on another leaf.
 * The `.snt-submit` button and the native checkboxes paint on the shell's
 * tokens through assets/os-app.css (#1595).
 *
 * @param string               $sn_action Handler action.
 * @param array<string,string> $hidden    Extra hidden fields (e.g. webhook_id).
 * @param string               $inner     Painted fields.
 * @param string               $submit    Submit label.
 * @return string
 */
function webhooks_native_form( $sn_action, array $hidden, $inner, $submit ) {
	$fields = \snt_kit_field( 'hidden', 'action', '', \snt_kit_hook_action( $sn_action ) )
		. \snt_kit_field( 'hidden', '_wpnonce', '', \snt_kit_nonce( $sn_action ) );
	foreach ( $hidden as $name => $value ) {
		$fields .= \snt_kit_field( 'hidden', (string) $name, '', (string) $value );
	}
	return \snt_kit_tag(
		'form',
		array(
			// --stack: one control per row and the submit in its own action row
			// (live 2026-10-12: "Add webhook" sat jammed against the last
			// checkbox's label, inline after it).
			'class'     => 'snt-form snt-form--native snt-form--stack',
			'method'    => 'post',
			'os-action' => 'post',
		),
		$fields . $inner . \snt_kit_tag( 'button', array( 'type' => 'submit', 'class' => 'snt-submit' ), \snt_kit_esc( $submit ) )
	);
}

/**
 * A native text field in a labeled row, for webhooks_native_form(): FormData
 * reads the form's own inputs, and a kit field keeps its input in its shadow
 * root. The row's label is a span in the row, so the input names itself.
 *
 * @param string               $type  `text` or `url`.
 * @param string               $name  Field name.
 * @param string               $label Label.
 * @param string               $value Current value.
 * @param array<string,string> $opts  hint, placeholder.
 * @return string
 */
function webhooks_native_text( $type, $name, $label, $value, array $opts = array() ) {
	return \snt_kit_tag(
		'os-field-row',
		array( 'label' => (string) $label, 'hint' => $opts['hint'] ?? null ),
		\snt_kit_tag( 'input', array( 'type' => (string) $type, 'name' => (string) $name, 'value' => (string) $value, 'placeholder' => $opts['placeholder'] ?? null, 'aria-label' => (string) $label ) )
	);
}

/**
 * A native checkbox row: `<label><input type=checkbox …> text</label>`, the
 * shape `FormData` (and the classic `<label><input>…</label>`) both read.
 * No `.snt-list__label` class on the `<label>` itself — that token is
 * `overflow:hidden; text-overflow:ellipsis; white-space:nowrap`
 * (assets/os-app.css:69-77), which truncates the longer event sentences
 * ("post.unpublished. Unpublished (publish → draft/pending/private)") instead
 * of wrapping them the way the classic `.snt-checkbox-row` did. `.snt-list__row`
 * still wraps each event `<li>` for spacing.
 *
 * @param string $name       Field name (with its `[]` where repeated).
 * @param string $value      Value attribute.
 * @param bool   $checked    Checked state.
 * @param string $label_html Painted, already-escaped label HTML.
 * @return string
 */
function webhooks_native_checkbox( $name, $value, $checked, $label_html ) {
	return '<label>'
		. \snt_kit_tag( 'input', array( 'type' => 'checkbox', 'name' => (string) $name, 'value' => (string) $value, 'checked' => (bool) $checked ) )
		. ' ' . $label_html . '</label>';
}

/**
 * The four event checkboxes, as native `events[]` inputs, under one labeled
 * row — see webhooks_native_form() for why these cannot be kit checkboxes.
 *
 * @param string[] $selected Subscribed event keys.
 * @param string   $hint     Row hint.
 * @return string
 */
function webhooks_events_fields( array $selected, $hint ) {
	$boxes = '';
	foreach ( \sn_webhook_events() as $key => $label ) {
		$boxes .= '<li class="snt-list__row">' . webhooks_native_checkbox( 'events[]', $key, in_array( $key, $selected, true ), \snt_kit_esc( $key . '. ' . $label ) ) . '</li>';
	}
	return \snt_kit_tag(
		'os-field-row',
		array( 'label' => __( 'Events', 'signal-and-noise-tools' ), 'hint' => (string) $hint ),
		'<ul class="snt-list">' . $boxes . '</ul>'
	);
}

/**
 * The signing secret: shown once (copyable) for a new or rotated webhook,
 * masked with a rotate checkbox otherwise.
 *
 * @param array<string,mixed> $wh     Webhook entry.
 * @param bool                $is_new Whether the secret is revealed.
 * @return string
 */
function webhooks_secret_html( array $wh, $is_new ) {
	$label = __( 'Signing secret', 'signal-and-noise-tools' );
	if ( $is_new ) {
		return \snt_kit_static(
			$label,
			\snt_kit_tag( 'os-code', array( 'copy' => true ), \snt_kit_esc( (string) ( $wh['secret'] ?? '' ) ) ),
			'<b>' . \snt_kit_esc( __( 'Copy this now', 'signal-and-noise-tools' ) ) . '</b>' . \snt_kit_esc( __( ': it will not be shown again. Receivers compute ', 'signal-and-noise-tools' ) )
			. webhooks_code( 'HMAC_SHA256(secret, raw_body)' ) . \snt_kit_esc( __( ' and compare against the ', 'signal-and-noise-tools' ) ) . webhooks_code( 'X-SN-Signature' ) . \snt_kit_esc( __( ' header.', 'signal-and-noise-tools' ) )
		);
	}
	return \snt_kit_static(
		$label,
		webhooks_code( \sn_mask_secret( (string) ( $wh['secret'] ?? '' ) ) ),
		\snt_kit_esc( __( 'Last 4 chars shown. Tick "Rotate secret on save" and save to generate a new secret (invalidates the current one).', 'signal-and-noise-tools' ) )
	) . webhooks_native_checkbox( 'rotate_secret', '1', false, \snt_kit_esc( __( 'Rotate secret on save', 'signal-and-noise-tools' ) ) );
}

/**
 * The delete form: the classic's second submit button in the same form, as
 * its own form carrying the same confirm (question, title, label, danger) and
 * the id the handler reads.
 *
 * @param string $id Webhook id.
 * @return string
 */
function webhooks_delete_form( $id ) {
	return \snt_kit_form(
		'webhook_delete',
		'',
		array(
			'hidden'        => array( 'webhook_id' => $id ),
			'columns'       => '1',
			'submit'        => __( 'Delete', 'signal-and-noise-tools' ),
			'confirm'       => __( 'Pending retries will be dropped. This cannot be undone.', 'signal-and-noise-tools' ),
			'confirm_title' => __( 'Delete this webhook?', 'signal-and-noise-tools' ),
			'confirm_label' => __( 'Delete', 'signal-and-noise-tools' ),
			'danger'        => true,
		)
	);
}

/**
 * The Status card (2026-10-16): one status line (the webhooks configured,
 * how many enabled, each uptime token's source), then the status box while
 * it warns or its sentence as a hint while active, then How this works.
 *
 * @param int                            $total    Configured webhooks.
 * @param int                            $enabled  Enabled webhooks.
 * @param bool                           $watching Watching live.
 * @param array<int,array<string,mixed>> $tokens   sn_webhooks_uptime_box()['rows'].
 * @param string                         $how      The How this works fold.
 * @return string
 */
function webhooks_status_card_html( $total, $enabled, $watching, array $tokens, $how ) {
	$state = webhooks_status_parts( $total, $enabled, $watching );
	$chips = array( array( 'tone' => $state['kind'], 'label' => $state['pill'], 'title' => $state['body'] ), array( 'tone' => 'neutral', 'label' => $state['title'] ) );
	if ( $total > 0 ) {
		/* translators: 1: enabled webhooks, 2: disabled webhooks */
		$chips[] = array( 'tone' => 'neutral', 'label' => sprintf( __( '%1$d enabled, %2$d disabled', 'signal-and-noise-tools' ), $enabled, $total - $enabled ) );
	}
	foreach ( $tokens as $row ) {
		$chips[] = array( 'tone' => empty( $row['unset'] ) ? 'ok' : 'warn', 'label' => $row['label'] . ': ' . $row['value'] );
	}
	$under = 'ok' === $state['kind'] ? '<p class="snt-hint">' . \snt_kit_esc( $state['body'] ) . '</p>' : webhooks_status_html( $total, $enabled, $watching );
	return \snt_kit_section( __( 'Status', 'signal-and-noise-tools' ), \snt_kit_status_line( $chips ) . $under . $how );
}

/**
 * The Setup card: the uptime token's source and the payload reference,
 * each a fold whose closed line answers (snt_kit_setup_card()).
 *
 * @param array<int,array<string,mixed>> $folds Setup folds.
 * @return string
 */
function webhooks_setup_html( array $folds ) {
	return \snt_kit_setup_card( __( 'Setup', 'signal-and-noise-tools' ), $folds, __( 'Reference, set once; open one to read it.', 'signal-and-noise-tools' ) );
}

/**
 * The status box: how many webhooks, how many enabled, and a pill.
 *
 * @param int  $total    Configured webhooks.
 * @param int  $enabled  Enabled webhooks.
 * @param bool $watching Watching live (Add a webhook is hidden).
 * @return string
 */
function webhooks_status_html( $total, $enabled, $watching = false ) {
	$p = webhooks_status_parts( $total, $enabled, $watching );
	return \snt_kit_notice( $p['kind'], '<b>' . \snt_kit_esc( $p['title'] ) . '</b> ' . \snt_kit_badge( $p['kind'], $p['pill'] ) . '<br>' . \snt_kit_esc( $p['body'] ) );
}

/**
 * The status's words: its kind, title, sentence and pill.
 *
 * @param int  $total    Configured webhooks.
 * @param int  $enabled  Enabled webhooks.
 * @param bool $watching Watching live (Add a webhook is hidden).
 * @return array{kind:string,title:string,body:string,pill:string}
 */
function webhooks_status_parts( $total, $enabled, $watching = false ) {
	if ( $total > 0 ) {
		$kind  = $enabled > 0 ? 'ok' : 'warn';
		/* translators: %d configured webhooks */
		$title = sprintf( _n( '%d webhook configured', '%d webhooks configured', $total, 'signal-and-noise-tools' ), $total );
		/* translators: 1: enabled webhooks, 2: disabled webhooks */
		$body  = sprintf( __( '%1$d enabled, %2$d disabled. Deliveries fire on each webhook’s subscribed post/page events (published, updated, unpublished, deleted).', 'signal-and-noise-tools' ), $enabled, $total - $enabled );
		$pill  = $enabled > 0 ? __( 'Active', 'signal-and-noise-tools' ) : __( 'Inactive', 'signal-and-noise-tools' );
	} else {
		$kind  = 'warn';
		$title = __( 'No webhooks configured', 'signal-and-noise-tools' );
		// Watching hides Add a webhook, so the notice names the step before it.
		$body  = $watching
			? __( 'Stop watching, then add one under Add a webhook to start receiving signed post-publish notifications at your own endpoint.', 'signal-and-noise-tools' )
			: __( 'Add one under Add a webhook to start receiving signed post-publish notifications at your own endpoint.', 'signal-and-noise-tools' );
		$pill  = __( 'Inactive', 'signal-and-noise-tools' );
	}
	return array( 'kind' => $kind, 'title' => $title, 'body' => $body, 'pill' => $pill );
}
