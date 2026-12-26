<?php
/**
 * Signal & Noise Tools — sn_apply gates 1 (fingerprint) and 2 (server-side
 * validation). MCP consolidation session 6b.
 *
 * Split out of inc/sn-apply/executors.php purely for the 450-line file
 * budget — its parts files still belong to the same per-change-type
 * executor layer (inc/sn-apply/executors.php holds target resolution, the
 * mode-support matrix, and the write dispatch; inc/abilities-sn-apply.php
 * orchestrates all four gates in order).
 *
 * @package SignalNoiseTools
 * @since 10.40.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The rest of the module lives in three parts files (house line cap, 2026-10-14),
// loaded in the order it always ran.
require_once __DIR__ . '/validation-fingerprint-parts.php';
require_once __DIR__ . '/validation-gate2-types-parts.php';
require_once __DIR__ . '/validation-gate2-parts.php';
