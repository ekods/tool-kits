<?php
define('ABSPATH', '/tmp/tk-no-wordpress/');
define('WP_CLI', true);

class TK_Test_Halt extends Exception {}
class WP_CLI {
    public static $commands = array();
    public static $log = array();
    public static function add_command($name, $class) { self::$commands[$name] = $class; }
    public static function error($message) { self::$log[] = array('error', $message); throw new TK_Test_Halt($message, 1); }
    public static function warning($message) { self::$log[] = array('warning', $message); }
    public static function success($message) { self::$log[] = array('success', $message); }
    public static function log($message) { self::$log[] = array('log', $message); }
    public static function halt($code) { throw new TK_Test_Halt('halt', $code); }
}
eval('namespace WP_CLI\Utils;
function format_items($format, $items, $fields) { \WP_CLI::$log[] = array("items", $format, $items, $fields); }
function get_flag_value($assoc_args, $flag, $default = null) { return $assoc_args[$flag] ?? $default; }');

$GLOBALS['tk'] = array();
$GLOBALS['transients'] = array();
$GLOBALS['blocked'] = array();
$GLOBALS['calls'] = array();
function tk_license_features_enabled() { return false; } // Recovery must work without a license.
function tk_get_option($key, $default = null) { return $GLOBALS['tk'][$key] ?? $default; }
function tk_update_option($key, $value) { $GLOBALS['tk'][$key] = $value; }
function tk_update_options(array $values) { foreach ($values as $key => $value) tk_update_option($key, $value); }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); return true; }
function home_url($path = '/') { return 'https://site.test' . $path; }
function tk_rate_limit_blocked_ips() { return $GLOBALS['blocked']; }
function tk_rate_limit_unblock_ips($ips) { foreach ($ips as $ip) unset($GLOBALS['blocked'][$ip]); }
function tk_firewall_parse_lines($value) { return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $value)))); }
function tk_ip_in_ranges(string $ip, array $ranges): bool {
    foreach ($ranges as $range) {
        if (strpos($range, '/') === false) { if (inet_pton($ip) === inet_pton($range)) return true; continue; }
        list($net, $bits) = explode('/', $range);
        if ((ip2long($ip) & ~((1 << (32 - (int) $bits)) - 1)) === ip2long($net)) return true;
    }
    return false;
}
function tk_toolkits_ip_allowlist() { return array_values(array_filter(preg_split('/[\s,]+/', (string) tk_get_option('toolkits_ip_allowlist', '')))); }
function tk_otp_enabled() { return (int) tk_get_option('otp_login_enabled', 0) === 1; }
function tk_otp_failure_key(int $id): string { return 'tk_otp_fail_' . $id; }
function tk_totp_config(int $id): array { return $GLOBALS['totp'][$id] ?? array(); }
function tk_totp_delete_user(int $id): void { $GLOBALS['calls'][] = 'totp_delete:' . $id; unset($GLOBALS['totp'][$id]); }
function tk_hide_login_slug() { return (string) tk_get_option('hide_login_slug', ''); }
function tk_hide_login_custom_url() { return home_url('/' . tk_hide_login_slug() . '/'); }
function tk_hide_login_flush_rewrite($enable = true) { $GLOBALS['calls'][] = 'flush:' . ($enable ? 'on' : 'off'); }
function get_userdata($id) { return $GLOBALS['users'][$id] ?? false; }
function get_user_by($field, $value) {
    foreach ($GLOBALS['users'] as $user) {
        if (($field === 'id' && $user->ID === $value) || ($field === 'login' && $user->user_login === $value) || ($field === 'email' && $user->user_email === $value)) return $user;
    }
    return false;
}
$GLOBALS['users'] = array(1 => (object) array('ID' => 1, 'user_login' => 'admin', 'user_email' => 'admin@site.test'), 7 => (object) array('ID' => 7, 'user_login' => 'owner', 'user_email' => 'owner@site.test'));
$GLOBALS['wp_rewrite'] = (object) array('non_wp_rules' => array('^staff-x/?$' => 'wp-login.php', 'other' => 'x'));

require dirname(__DIR__) . '/includes/cli.php';

function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function run(string $method, array $args = array(), array $assoc = array()): int {
    WP_CLI::$log = array();
    $command = new TK_CLI_Access_Command();
    try { $command->$method($args, $assoc); } catch (TK_Test_Halt $halt) { return $halt->getCode(); }
    return 0;
}
function logged(string $type): array { return array_values(array_filter(WP_CLI::$log, function ($entry) use ($type) { return $entry[0] === $type; })); }

verify((WP_CLI::$commands['toolkits access'] ?? '') === 'TK_CLI_Access_Command', 'Access commands not registered');

// unblock-ip
$v4 = '203.0.113.7';
$v6 = '2001:DB8:0:0::1';
$v6c = '2001:db8::1';
$GLOBALS['blocked'] = array($v4 => 1, $v6c => 1, '198.51.100.9' => 1);
foreach (array($v4, $v6c) as $ip) {
    foreach (array('tk_rl_', 'tk_rl_lock_', 'tk_rl_offense_', 'tk_404_scan_') as $prefix) $GLOBALS['transients'][$prefix . md5($ip)] = 1;
}
$GLOBALS['transients']['tk_rl_lock_' . md5('198.51.100.9')] = 1;
$GLOBALS['tk']['firewall_ip_blocklist'] = "203.0.113.0/24\n192.0.2.1";
verify(run('unblock_ip', array($v4, $v6)) === 0, 'unblock-ip failed');
verify(array_keys($GLOBALS['blocked']) === array('198.51.100.9'), 'IPs not removed from the blocked list, or another IP removed');
verify(array_keys($GLOBALS['transients']) === array('tk_rl_lock_' . md5('198.51.100.9')), 'Lockout, attempt, offense or scanner keys left, including for the canonical IPv6 form');
verify(count(logged('warning')) === 1 && strpos(logged('warning')[0][1], '203.0.113.0/24') !== false, 'A matching firewall blocklist rule must be reported');
verify(strpos(logged('success')[0][1], 'removed from the blocked list') !== false, 'Summary must say the IP was on the blocked list');
verify(run('unblock_ip', array('not-an-ip')) === 1, 'Invalid IPs must be rejected');

// hide-login
$GLOBALS['tk']['hide_login_enabled'] = 1;
$GLOBALS['tk']['hide_login_slug'] = 'staff-x';
verify(run('hide_login') === 0 && logged('log')[0][1] === 'Login URL: https://site.test/staff-x/' && $GLOBALS['tk']['hide_login_enabled'] === 1, 'Without --disable the login URL must only be shown');
verify(run('hide_login', array(), array('disable' => true)) === 0, 'hide-login --disable failed');
verify($GLOBALS['tk']['hide_login_enabled'] === 0 && in_array('flush:off', $GLOBALS['calls'], true), 'Hide Login not turned off or rewrite rules not flushed');
verify(!isset($GLOBALS['wp_rewrite']->non_wp_rules['^staff-x/?$']) && isset($GLOBALS['wp_rewrite']->non_wp_rules['other']), 'Custom login rewrite rule must be removed, others kept');
verify(run('hide_login') === 0 && strpos(logged('log')[0][1], 'wp-login.php') !== false, 'Status after disabling must show wp-login.php');

// reset
$GLOBALS['tk']['toolkits_owner_only_enabled'] = 1;
$GLOBALS['tk']['toolkits_owner_user_id'] = 7;
$GLOBALS['tk']['toolkits_ip_allowlist'] = "192.0.2.10\n192.0.2.11";
verify(run('reset') === 0, 'reset failed');
verify($GLOBALS['tk']['toolkits_owner_only_enabled'] === 0 && $GLOBALS['tk']['toolkits_ip_allowlist'] === '', 'Owner-only or IP allowlist not reset');
verify(strpos(logged('log')[0][1], 'owner-only on (owner user #7); IP allowlist: 192.0.2.10 192.0.2.11') !== false, 'Previous values must be printed for restoring');
verify($GLOBALS['tk']['toolkits_owner_user_id'] === 7, 'The owner must stay recorded');
verify(run('reset') === 0 && strpos(logged('success')[0][1], 'nothing to reset') !== false, 'A second reset must be a no-op');

// reset-2fa
$GLOBALS['totp'][1] = array('cipher' => 'x', 'recovery' => array('a'));
$GLOBALS['transients']['tk_otp_fail_1'] = array('count' => 99);
$GLOBALS['tk']['otp_login_enabled'] = 1;
verify(run('reset_2fa', array('admin@site.test')) === 0, 'reset-2fa by email failed');
verify(in_array('totp_delete:1', $GLOBALS['calls'], true) && !isset($GLOBALS['transients']['tk_otp_fail_1']), 'Authenticator app or OTP lockout not cleared');
verify(strpos(logged('success')[0][1], 'admin: authenticator app and recovery codes removed') === 0 && $GLOBALS['tk']['otp_login_enabled'] === 1, 'Email OTP must stay on without the flag');
verify(run('reset_2fa', array('7'), array('disable-email-otp' => true)) === 0 && $GLOBALS['tk']['otp_login_enabled'] === 0, '--disable-email-otp must turn email OTP off');
verify(strpos(logged('success')[0][1], 'owner: no authenticator app was set up') === 0, 'User lookup by ID failed');
verify(run('reset_2fa', array('nobody')) === 1, 'Unknown users must be an error');

// status
$GLOBALS['tk']['hide_login_enabled'] = 1;
$GLOBALS['tk']['toolkits_owner_only_enabled'] = 1;
$GLOBALS['tk']['toolkits_ip_allowlist'] = '192.0.2.10';
verify(run('status') === 0, 'status failed');
$rows = array_column(logged('items')[0][2], 'value', 'setting');
verify($rows['Hide Login'] === 'on: https://site.test/staff-x/' && $rows['Tool Kits owner-only'] === 'on: owner (#7)' && $rows['Tool Kits IP allowlist'] === '192.0.2.10' && $rows['Email OTP'] === 'off' && $rows['Blocked login IPs'] === '1', 'Status rows wrong: ' . json_encode($rows));

echo "PASS: WP-CLI access recovery without a license: status, unblock-ip incl. IPv6 forms and firewall notice, hide-login show/disable, owner-only/allowlist reset, reset-2fa\n";
