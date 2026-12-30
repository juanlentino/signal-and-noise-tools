<?php
/**
 * Signal & Noise Tools: the sentences code prints, in Spanish.
 *
 * A shortcode writes its sentences in English through __(). Their Spanish is in
 * languages/es/<surface>.l10n.php, core's own translation files, and core gives
 * it: the files are loaded only while a Spanish public page is drawn and are
 * unloaded at its end. A feed, REST, cron, wp-admin and every English page
 * never load them.
 *
 * One rule goes with it. What is stored, cached, mailed or used as a key is
 * made inside sn_lang_in_english(); Spanish exists only at print.
 *
 * The parts files: spanish-text-forms.php (figures and dates) and
 * spanish-text-lookup.php (a sentence that comes from a stored setting).
 * docs/BILINGUAL.md, "Sentences that code prints", is the write-up.
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const SN_ES_DOMAIN = 'signal-and-noise-tools';

require_once __DIR__ . '/spanish-text-forms.php';
require_once __DIR__ . '/spanish-text-lookup.php';

/**
 * Are sentences, figures and dates printed in Spanish at this moment?
 *
 * @param bool|null $set For this file only: the new state.
 * @return bool
 */
function sn_es_drawing( $set = null ) {
	static $on = false;
	if ( null !== $set ) {
		$on = (bool) $set;
	}
	return $on;
}

/**
 * Load the files, when the page being drawn is a Spanish one. No locale is
 * named to core: a third argument would file the sentences under a language the
 * site does not run in.
 */
function sn_es_load() {
	if ( is_admin() || is_feed() || is_robots() || is_trackback() || 'es' !== sn_lang_current() ) {
		return;
	}
	foreach ( sn_es_files() as $file ) {
		load_textdomain( SN_ES_DOMAIN, $file );
	}
	sn_es_drawing( true );
}

/** Unload them when the page is drawn: what runs after it is in English. */
function sn_es_unload() {
	if ( sn_es_drawing() ) {
		unload_textdomain( SN_ES_DOMAIN );
		sn_es_drawing( false );
	}
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'template_redirect', 'sn_es_load', -10 ); // The routes that print their own document answer at 0.
	add_action( 'shutdown', 'sn_es_unload', 0 );
}

/**
 * Run $fn with the original words, figures and dates, and return its value.
 * For everything that outlives the page: a cache, an option, a mail, a key.
 *
 * @param callable $fn What to run.
 * @return mixed
 */
function sn_lang_in_english( callable $fn ) {
	if ( ! sn_es_drawing() ) {
		return $fn();
	}
	$text = static fn( $translated, $original ) => $original;
	$many = static fn( $translated, $one, $more, $n ) => 1 === (int) $n ? $one : $more;
	add_filter( 'gettext_' . SN_ES_DOMAIN, $text, 999, 2 );
	add_filter( 'gettext_with_context_' . SN_ES_DOMAIN, $text, 999, 2 );
	add_filter( 'ngettext_' . SN_ES_DOMAIN, $many, 999, 4 );
	sn_es_drawing( false );
	try {
		return $fn();
	} finally {
		sn_es_drawing( true );
		remove_filter( 'gettext_' . SN_ES_DOMAIN, $text, 999 );
		remove_filter( 'gettext_with_context_' . SN_ES_DOMAIN, $text, 999 );
		remove_filter( 'ngettext_' . SN_ES_DOMAIN, $many, 999 );
	}
}
