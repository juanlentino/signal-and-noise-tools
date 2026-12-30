<?php
/**
 * Regression test (#1225): the audit-log unique-IP transient set never
 * reset at a day flip.
 *
 * snt_audit_increment_counter_impl() refreshed the transient's 25h TTL on
 * every new IP seen, so under steady daily traffic the set never expired —
 * a returning IP from yesterday matched today's "already seen" check and
 * was undercounted as unique, and the transient grew without bound.
 *
 * Fix: the transient is now shaped { day, ips }, reset whenever the stored
 * day no longer matches today — independent of the TTL.
 *
 * The set has a daily limit; a day that turned an address away says its count
 * is a floor. An IPv6 address counts by its /64 network.
 *
 * Also pins the #1225 label-wording fix: the hero cards read "since site
 * midnight", not a rolling 24h window, so they must say "today", not "24h".
 *
 * @since plugin (fix for #1225)
 */

if ( PHP_SAPI !== 'cli' && ! defined( 'WP_CLI' ) ) {
	http_response_code( 404 );
	exit;
}
define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );

$pass = 0;
$fail = 0;
function check( $condition, $label ) {
	global $pass, $fail;
	if ( $condition ) { ++$pass; echo "PASS: $label\n"; }
	else { ++$fail; echo "FAIL: $label\n"; }
}

$GLOBALS['__options']    = array();
$GLOBALS['__transients'] = array();
$GLOBALS['__today']      = '2026-06-10';

function get_option( $key, $default = false ) { return $GLOBALS['__options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['__options'][ $key ] = $value; return true; }
function get_transient( $key ) { $GLOBALS['__set_reads'] = ( $GLOBALS['__set_reads'] ?? 0 ) + 1; return $GLOBALS['__transients'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['__transients'][ $key ] = $value; return true; }
function wp_salt( $type ) { return 'fixture-salt'; }
function wp_date( $format ) { return $GLOBALS['__today']; }
function wp_unslash( $v ) { return $v; }
function sn_setting( $path, $default = null ) { return $default; }
function number_format_i18n( $n ) { return number_format( $n ); }
function esc_html( $s ) { return $s; }
function esc_attr( $s ) { return $s; }
function __( $s, $d = null ) { return $s; }
function wp_privacy_anonymize_ip( $ip ) { return inet_ntop( inet_pton( $ip ) & inet_pton( 'ffff:ffff:ffff:ffff::' ) ); } // core's /64 for a plain IPv6 address
function add_action( $hook, $cb = null, $p = 10, $a = 1 ) {}
function wp_next_scheduled( $hook ) { return true; } // no-op: prune cron already "scheduled"
function wp_schedule_event( $ts, $recur, $hook ) {}

require __DIR__ . '/lib/audit-counts-db.php';
$GLOBALS['wpdb'] = new Audit_Counts_DB();
require __DIR__ . '/../inc/audit-log.php';
/** A day's counts, however long ago it was. */
function day_bucket( $day ) { return snt_audit_count_days()[ $day ] ?? array(); }
require __DIR__ . '/../inc/audit-log-admin.php';

// ── Day 1: two distinct IPs, one repeated ──────────────────────────────
snt_audit_increment_counter_impl( 'login_failed', '1.1.1.1' );
snt_audit_increment_counter_impl( 'login_failed', '2.2.2.2' );
snt_audit_increment_counter_impl( 'login_failed', '1.1.1.1' ); // repeat, not unique

check( 2 === (int) ( day_bucket( '2026-06-10' )['unique_ips_count'] ?? 0 ), 'day 1: two distinct IPs counted once each' );

// ── Day flip: same IP returns on day 2 — must count as unique again ────
$GLOBALS['__today'] = '2026-06-11';
snt_audit_increment_counter_impl( 'login_failed', '1.1.1.1' );

check( 1 === (int) ( day_bucket( '2026-06-11' )['unique_ips_count'] ?? 0 ), 'day 2: a returning IP from day 1 is counted as unique again (set reset on day flip)' );
check( 2 === (int) ( day_bucket( '2026-06-10' )['unique_ips_count'] ?? 0 ), 'day 1 total is untouched by the day-2 write' );

$set = get_transient( SN_AUDIT_TRANSIENT_IPS );
check( is_array( $set ) && '2026-06-11' === ( $set['day'] ?? null ), 'the transient itself is stamped with the current day' );
check( 1 === count( $set['ips'] ?? array() ), 'the transient ip set holds only day-2 entries, not an accumulation across days' );

// ── The set has a daily limit, and a day that went past it says so ─────
$GLOBALS['__today'] = '2026-06-12';
for ( $i = 0; $i < 2000; $i++ ) { snt_audit_increment_counter_impl( 'wp_login_404', '198.18.' . intdiv( $i, 256 ) . '.' . $i % 256 ); }
snt_audit_increment_counter_impl( 'wp_login_404', '198.18.0.0' );
$row = snt_audit_get_counters_impl( 1 )[0];
check( 2000 === $row['unique_ips_count'] && false === ( $row['unique_ips_floor'] ?? null ), 'two thousand addresses, one of them twice: an exact count' );
for ( $i = 0; $i < 50; $i++ ) { snt_audit_increment_counter_impl( 'wp_login_404', '198.51.100.' . $i ); }
$row = snt_audit_get_counters_impl( 1 )[0];
check( 2000 === $row['unique_ips_count'] && true === ( $row['unique_ips_floor'] ?? null ), 'fifty more: the count stays at the limit and is marked as a floor' );
check( 2000 === count( get_transient( SN_AUDIT_TRANSIENT_IPS )['ips'] ), 'the set holds two thousand entries, not more' );
check( 2051 === $row['wp_login_404'], 'every request is still counted' );
$GLOBALS['__set_reads'] = 0;
snt_audit_increment_counter_impl( 'wp_login_404', '198.51.100.99' );
check( 0 === $GLOBALS['__set_reads'], 'a day marked as a floor does not read the set again' );
$summary = snt_audit_get_summary_impl();
check( 2000 === $summary['unique_attackers_24h'] && true === ( $summary['unique_ips_floor'] ?? null ), 'the summary carries the same count and mark' );
check( '2,000+' === array_column( snt_audit_log_glance_cards( $summary ), 'value', 'label' )['Unique IPs (today)'], 'the card reads 2,000+' );
ob_start();
snt_audit_log_render_counter_table( array( $row, array( 'unique_ips_count' => 7 ) + array_fill_keys( array_keys( $row ), 0 ) ) );
$table = ob_get_clean();
check( false !== strpos( $table, '<td>2000+</td>' ) && false !== strpos( $table, '<td>7</td>' ), 'the timeline marks that day and no other' );
$GLOBALS['__today'] = '2026-06-13';
snt_audit_increment_counter_impl( 'wp_login_404', '198.51.100.99' );
$row = snt_audit_get_counters_impl( 1 )[0];
check( 1 === $row['unique_ips_count'] && false === ( $row['unique_ips_floor'] ?? null ) && ! empty( day_bucket( '2026-06-12' )['unique_ips_floor'] ), 'the next day starts an exact count, and the day before keeps its mark' );

// ── An IPv6 address counts by its /64; everything else counts as itself ─
$GLOBALS['__today'] = '2026-06-14';
for ( $i = 1; $i <= 300; $i++ ) { snt_audit_increment_counter_impl( 'login_failed', '2001:db8:1:2:' . dechex( $i ) . '::1' ); }
check( 1 === (int) ( day_bucket( '2026-06-14' )['unique_ips_count'] ?? 0 ), 'three hundred addresses of one /64 are one' );
snt_audit_increment_counter_impl( 'login_failed', '2001:db8:1:3::1' );
check( 2 === (int) ( day_bucket( '2026-06-14' )['unique_ips_count'] ?? 0 ), 'the next /64 is another' );
snt_audit_increment_counter_impl( 'login_failed', '::ffff:198.51.100.7' );
snt_audit_increment_counter_impl( 'login_failed', '::ffff:198.51.100.8' );
snt_audit_increment_counter_impl( 'login_failed', '1:2:3' );
check( 5 === (int) ( day_bucket( '2026-06-14' )['unique_ips_count'] ?? 0 ), 'IPv4 addresses in IPv6 form stay apart, and a value that is no address counts as itself' );

// ── Label wording: hero cards say "today", not a rolling "24h" ─────────
$summary = array(
	'last_24h'             => array( 'all_total' => 3, 'failed_total' => 3, 'recon_total' => 0 ),
	'last_7d_vs_prior'     => array( 'current' => 3, 'prior' => 0, 'pct_delta' => 0 ),
	'unique_attackers_24h' => 2,
	'guard'                  => array( 'state' => 'ok', 'locked_out' => 0, 'throttled' => 0, 'account_throttled' => 0 ),
);
$cards  = snt_audit_log_glance_cards( $summary );
$labels = array_column( $cards, 'label' );
check( in_array( 'Today', $labels, true ), 'the volume card is labeled "Today" (since-midnight, not rolling 24h)' );
check( in_array( 'Unique IPs (today)', $labels, true ), 'the unique-IPs card is labeled "Unique IPs (today)"' );
check( ! in_array( 'Last 24h', $labels, true ) && ! in_array( 'Unique IPs (24h)', $labels, true ), 'no card claims a rolling 24h window' );

echo "\nResult: $pass passed, $fail failed.\n";
exit( $fail > 0 ? 1 : 0 );
