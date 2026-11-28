<?php
/**
 * Signal & Noise Tools: two workspace templates, Publishing and Operations.
 *
 * One desk on a laptop screen holds every card edge to edge (six columns of
 * about 280 px fill a 16-inch MacBook Pro's 1728 points). The shell's
 * workspaces are its Spaces: each keeps its own widget column. These two
 * templates split the cards across two desks, so nothing is dropped. The
 * switcher lists them under "New from template".
 *
 * A template is read once, when a desk is made from it: changing a list here
 * does not reach a desk already made. Empty `apps` keeps every app on the
 * rails; no `windows` opens nothing; `free` keeps the cards where you drag
 * them. Ids the site does not register are skipped by the shell.
 * `order` 40 and 50 list them after the shell's own templates (10, 20, 30).
 *
 * Filter: `openstation_workspace_presets` (OpenStation 1.1.6+,
 * includes/workspaces.php).
 *
 * @package SignalNoiseTools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Publishing: what is going out and how it is read. */
const SNT_WORKSPACE_PUBLISHING_WIDGETS = array( 'sn-queue', 'sn-anchors', 'sn-reading', 'desktop-mode/post-stats', 'allterrain-forms/recent' );

/** Operations: is the site up, current and visited. */
const SNT_WORKSPACE_OPERATIONS_WIDGETS = array( 'clock', 'sn-health', 'sn-site-views', 'sn-deploy-status' );

/**
 * Add the two Signal & Noise desks to the template list.
 *
 * @param array[] $presets Templates so far.
 * @return array[]
 */
function snt_workspace_presets( $presets ) {
	$presets   = is_array( $presets ) ? $presets : array();
	$presets[] = array(
		'id'          => 'sn-publishing',
		'label'       => __( 'S&N Publishing', 'signal-and-noise-tools' ),
		'description' => __( 'The queue, provenance, reading, post stats and form submissions.', 'signal-and-noise-tools' ),
		'icon'        => 'dashicons-edit-page',
		'color'       => '#c8102e',
		'apps'        => array(),
		'widgets'     => SNT_WORKSPACE_PUBLISHING_WIDGETS,
		'windows'     => array(),
		'layout'      => 'free',
		'order'       => 40,
	);
	$presets[] = array(
		'id'          => 'sn-operations',
		'label'       => __( 'S&N Operations', 'signal-and-noise-tools' ),
		'description' => __( 'Systems, traffic, deploy status and the clock.', 'signal-and-noise-tools' ),
		'icon'        => 'dashicons-performance',
		'color'       => '#c8102e',
		'apps'        => array(),
		'widgets'     => SNT_WORKSPACE_OPERATIONS_WIDGETS,
		'windows'     => array(),
		'layout'      => 'free',
		'order'       => 50,
	);
	return $presets;
}
add_filter( 'openstation_workspace_presets', 'snt_workspace_presets' );
