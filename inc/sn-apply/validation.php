<?php
/**
 * Signal & Noise Tools — sn_apply gates 1 (fingerprint) and 2 (server-side
 * validation). MCP consolidation session 6b.
 *
 * Part of the per-change-type executor layer (inc/sn-apply/executors.php
 * holds target resolution, the mode-support matrix, and the write dispatch;
 * inc/abilities-sn-apply.php orchestrates all four gates in order).
 *
 * @package SignalNoiseTools
 * @since 10.40.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The rest of the module lives in three parts files, loaded in this order.
require_once __DIR__ . '/validation-fingerprint-parts.php';
require_once __DIR__ . '/validation-gate2-types-parts.php';
require_once __DIR__ . '/validation-gate2-parts.php';
