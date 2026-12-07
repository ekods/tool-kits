<?php
// Firewall: IP/CIDR rule matching, allowlist precedence over the IP and user-agent blocklists, the visitor IP behind
// proxies, per-IP log throttling with an unconditional 403, and the save handler's self-block guard.
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-firewall.php';

function firewall_settings(array $settings): void {
    $GLOBALS['wp_stub']['options']['tk_options'] = $settings + array('hardening_waf_enabled' => 1);
    $GLOBALS['wp_stub']['transients'] = array();
    $GLOBALS['wpdb']->inserts = array();
    delete_option('tk_firewall_event_log');
}

/** Runs the firewall for one request; returns the HTTP status it ended with (0 = request passed). */
function firewall_status(array $server): int {
    wp_stub_request($server + array('HTTP_USER_AGENT' => 'Mozilla/5.0'));
    $result = wp_stub_catch('tk_firewall_enforce_request_rules');
    check($result === null || ($result instanceof WpStubDie && $result->status === 403), 'A blocked request must end with 403');
    return $result === null ? 0 : $result->status;
}

function event_log(): array { return tk_firewall_event_log(); }
function db_events(): array { return $GLOBALS['wpdb']->inserts['wp_tk_security_events'] ?? array(); }

// 1. Rule matching.
$rules = array(
    array('203.0.113.7', '203.0.113.7', true),
    array('203.0.113.8', '203.0.113.7', false),
    array('203.0.113.7', ' 203.0.113.7 ', true),
    array('2001:db8::1', '2001:DB8:0:0::1', true),
    array('2001:db8::1', '2001:db8::2', false),
    array('10.20.30.40', '10.0.0.0/8', true),
    array('11.0.0.1', '10.0.0.0/8', false),
    array('104.31.255.255', '104.16.0.0/12', true),
    array('104.32.0.0', '104.16.0.0/12', false),
    array('2001:db8:abcd::1', '2001:db8::/32', true),
    array('2001:db9::1', '2001:db8::/32', false),
    array('8.8.8.8', '0.0.0.0/0', true),
    array('2001:db8::1', '0.0.0.0/0', false),
    array('10.0.0.1', '::/0', false),
    array('', '0.0.0.0/0', false),
    array('10.0.0.1', '', false),
);
foreach ($rules as list($ip, $rule, $expected)) {
    check(tk_firewall_ip_matches_rule($ip, $rule) === $expected, "'$ip' " . ($expected ? 'must' : 'must not') . " match rule '$rule'");
}
foreach (array('10.0.0.0/', '10.0.0.0/abc', '10.0.0.0/-1', '10.0.0.0/-0', '10.0.0.0/+8', '10.0.0.0/ 8', '0.0.0.0/-0', '10.0.0.0/33', '10.0.0.0/8.0', '10.0.0.0/0x8', '2001:db8::/129', 'junk/8', '/8') as $rule) {
    check(!tk_firewall_ip_matches_rule('10.1.2.3', $rule) && !tk_firewall_ip_matches_rule('2001:db8::1', $rule), "Malformed rule '$rule' must match nothing");
}
check(tk_firewall_parse_lines("203.0.113.7\r\n\r\n  10.0.0.0/8  \r203.0.113.7\n") === array('203.0.113.7', '10.0.0.0/8'), 'Rule lists must be trimmed, de-duplicated and accept any line ending');
check(tk_firewall_parse_lines(array('203.0.113.7')) === array(), 'A non-string rule list must give no rules');

// 2. Enforcement.
firewall_settings(array('hardening_waf_enabled' => 0, 'firewall_ip_blocklist' => '203.0.113.9'));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 0, 'The firewall must do nothing while disabled');

firewall_settings(array('firewall_ip_blocklist' => "203.0.113.9\n198.51.100.0/24\n2001:db8::/32", 'firewall_blocked_user_agents' => "BadBot\nsqlmap"));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 403, 'A blocked IP must get 403');
check(firewall_status(array('REMOTE_ADDR' => '198.51.100.77')) === 403, 'An IP inside a blocked CIDR must get 403');
check(firewall_status(array('REMOTE_ADDR' => '2001:0db8:0000::0005')) === 403, 'A blocked IPv6 range must match any notation');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.10')) === 0, 'Other IPs must pass');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.10', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; badbot/2.1)')) === 403, 'User-agent rules must match case-insensitively');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.11', 'HTTP_USER_AGENT' => 'sqlmap/1.7')) === 403, 'Every user-agent rule must be checked');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.12', 'HTTP_USER_AGENT' => '')) === 0, 'An empty user agent must not match');

// Behind proxies the rules apply to the visitor, not to the edge, and spoofed headers are ignored.
check(firewall_status(array('REMOTE_ADDR' => '172.68.10.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.9')) === 403, 'A blocked visitor behind Cloudflare must get 403');
check(firewall_status(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.5')) === 403, 'A blocked visitor behind a local proxy must get 403');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.20', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1')) === 0, 'A spoofed X-Forwarded-For must not change the checked IP');
firewall_settings(array('firewall_ip_blocklist' => '172.68.0.0/16'));
check(firewall_status(array('REMOTE_ADDR' => '172.68.10.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.30')) === 0, 'Blocking a Cloudflare range must not block the visitors behind it');

// WP-CLI, cron and AJAX requests are not filtered.
firewall_settings(array('firewall_ip_blocklist' => '203.0.113.9'));
$GLOBALS['wp_stub']['doing']['cron'] = true;
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 0, 'Cron requests must not be filtered');
$GLOBALS['wp_stub']['doing'] = array('ajax' => true, 'cron' => false);
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 0, 'AJAX requests must not be filtered');
$GLOBALS['wp_stub']['doing']['ajax'] = false;

// Allowlist precedence over both blocklists.
check(!defined('TK_FIREWALL_REQUEST_ALLOWLISTED'), 'Blocked and unlisted requests must not be marked as allowlisted');
firewall_settings(array('firewall_ip_allowlist' => "203.0.113.0/24\n2001:db8::1", 'firewall_ip_blocklist' => "203.0.113.9\n2001:db8::/32", 'firewall_blocked_user_agents' => 'BadBot'));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9', 'HTTP_USER_AGENT' => 'BadBot')) === 0, 'The allowlist must win over the IP and user-agent blocklists');
check(defined('TK_FIREWALL_REQUEST_ALLOWLISTED'), 'An allowlisted request must be marked for the other modules');
check(firewall_status(array('REMOTE_ADDR' => '2001:DB8::0001')) === 0, 'An allowlisted IPv6 address must win in any notation');
check(firewall_status(array('REMOTE_ADDR' => '2001:db8::2')) === 403, 'The rest of a blocked range must stay blocked');

// 3. Logging: first block per IP per minute is logged, every block still gets 403.
firewall_settings(array('firewall_ip_blocklist' => "203.0.113.9\n203.0.113.10", 'firewall_blocked_user_agents' => 'BadBot'));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9', 'REQUEST_URI' => '/wp-login.php', 'REQUEST_METHOD' => 'POST')) === 403, 'First blocked request');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 403 && firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 403, 'Repeated blocked requests must still get 403');
check(count(event_log()) === 1 && count(db_events()) === 1, 'A flood from one IP must be logged once per minute');
$event = event_log()[0];
check($event['ip'] === '203.0.113.9' && $event['reason'] === 'Blocked IP/CIDR rule' && $event['method'] === 'post' && $event['uri'] === '/wp-login.php', 'The log entry must record IP, reason, method and URI');
check(db_events()[0]['category'] === 'blocklist' && db_events()[0]['event_type'] === 'blocked', 'Blocklist hits must be recorded as blocklist security events');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.10')) === 403 && count(event_log()) === 2, 'A different IP must get its own entry');
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.11', 'HTTP_USER_AGENT' => 'BadBot')) === 403 && event_log()[0]['reason'] === 'Blocked user agent: BadBot', 'User-agent blocks must be logged with the matching rule');
$GLOBALS['wp_stub']['transients'] = array();
update_option('tk_firewall_event_log', array_fill(0, 200, array('ip' => '192.0.2.1')));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 403 && count(event_log()) === 200 && event_log()[0]['ip'] === '203.0.113.9', 'The log must keep the newest 200 entries');

firewall_settings(array('firewall_ip_blocklist' => '203.0.113.9', 'firewall_log_enabled' => 0));
check(firewall_status(array('REMOTE_ADDR' => '203.0.113.9')) === 403 && event_log() === array(), 'With the log disabled requests must still be blocked');

// 4. Saving: an administrator cannot lock themselves out.
function save_firewall(array $fields, array $server = array()) {
    $GLOBALS['wp_stub']['is_admin'] = true;
    wp_stub_request($server + array('REQUEST_METHOD' => 'POST', 'REMOTE_ADDR' => '203.0.113.50', 'HTTP_USER_AGENT' => 'Mozilla/5.0'), array(), $fields + array('action' => 'tk_firewall_save', '_wpnonce' => 'nonce-tk_firewall_save'));
    return wp_stub_catch('tk_firewall_save');
}
firewall_settings(array('firewall_ip_blocklist' => 'old'));
$result = save_firewall(array('firewall_enabled' => '1', 'firewall_ip_blocklist' => "203.0.113.0/24"));
check($result instanceof WpStubRedirect && strpos($result->location, 'tk_firewall_error=self_block') !== false, 'Blocking the administrator\'s own IP must be refused');
check(tk_get_option('firewall_ip_blocklist') === 'old', 'A refused save must not change the settings');
$result = save_firewall(array('firewall_blocked_user_agents' => 'mozilla'));
check($result instanceof WpStubRedirect && strpos($result->location, 'tk_firewall_error=self_agent') !== false, 'Blocking the administrator\'s own user agent must be refused');
$result = save_firewall(array('firewall_ip_blocklist' => '198.51.100.0/24'), array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.8'));
check($result instanceof WpStubRedirect && strpos($result->location, 'self_block') !== false, 'The self-block check must use the visitor IP behind a local proxy');
check(tk_get_option('firewall_ip_blocklist') === 'old', 'A refused save behind a proxy must not change the settings');

$result = save_firewall(array('firewall_enabled' => '1', 'firewall_ip_allowlist' => '203.0.113.50', 'firewall_ip_blocklist' => '203.0.113.0/24', 'firewall_blocked_user_agents' => 'Mozilla', 'waf_check_methods' => 'get, delete, OPTIONS', 'firewall_log_enabled' => '1'));
check($result instanceof WpStubRedirect && strpos($result->location, 'tk_saved=1') !== false, 'An allowlisted administrator must be able to save broad rules');
check(tk_get_option('hardening_waf_enabled') === 1 && tk_get_option('firewall_ip_blocklist') === '203.0.113.0/24' && tk_get_option('firewall_ip_allowlist') === '203.0.113.50', 'The rules must be saved');
check(tk_get_option('hardening_waf_check_methods') === 'GET, DELETE', 'Unknown HTTP methods must be dropped');
save_firewall(array('waf_check_methods' => 'OPTIONS, HEAD'));
check(tk_get_option('hardening_waf_check_methods') === 'GET, POST' && tk_get_option('hardening_waf_enabled') === 0, 'No valid methods must fall back to GET, POST; an unchecked switch must turn the firewall off');

$GLOBALS['wp_stub']['user']['admin'] = false;
check(save_firewall(array()) instanceof WpStubDie, 'A non-administrator must not save firewall rules');
$GLOBALS['wp_stub']['user']['admin'] = true;
check(save_firewall(array('_wpnonce' => 'forged')) instanceof WpStubDie, 'A wrong nonce must be rejected');

wp_stub_done('IP/CIDR matching, malformed rules, allowlist precedence, visitor IP behind proxies, cron/AJAX skip, throttled log with unconditional 403, self-block guard, save normalization and access checks');
