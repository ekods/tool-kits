<?php
// Login protection: progressive lockouts, whitelist, the capped permanent block list, the 24-hour auto-lock that
// ignores retries rejected by a lock, bad-username and Origin/Referer guards, and the honey trap (locks on POST only).
require __DIR__ . '/wp-stub-fixture.php';
$GLOBALS['existing_users'] = array('admin');
function username_exists($username) { return in_array($username, $GLOBALS['existing_users'], true) ? 1 : false; }
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-rate-limit.php';
require dirname(__DIR__) . '/includes/security-login-log.php';

const VISITOR = '203.0.113.9';
$GLOBALS['failed_count'] = 0;
$wpdb->answer = static function (string $method, string $sql) {
    if ($method === 'get_var' && preg_match("/^SHOW TABLES LIKE '([^']*)'/", $sql, $m)) {
        return $m[1];
    }
    return $method === 'get_var' && strpos($sql, 'SELECT COUNT(*)') === 0 ? (string) $GLOBALS['failed_count'] : null;
};

function reset_state(array $settings): void {
    $GLOBALS['wp_stub']['options'] = array('tk_options' => $settings);
    $GLOBALS['wp_stub']['transients'] = array();
    $GLOBALS['wp_stub']['transient_ttl'] = array();
    $GLOBALS['wp_stub']['user']['logged_in'] = false;
    $GLOBALS['wpdb']->inserts = array();
    $GLOBALS['wpdb']->queries = array();
}

/** One login POST from $ip; $result is what WordPress core produced before Tool Kits ran. */
function login_post(string $ip = VISITOR, $result = null, array $server = array(), string $username = 'editor') {
    wp_stub_request($server + array('REMOTE_ADDR' => $ip, 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wp-login.php', 'HTTP_HOST' => 'site.example', 'HTTP_REFERER' => 'https://site.example/wp-login.php'), array(), array('log' => $username, 'pwd' => 'x'));
    $result = $result ?? new WP_Error('incorrect_password', 'Wrong password');
    foreach (array('tk_login_log_auto_block_authenticate', 'tk_login_security_guard_authenticate', 'tk_rate_limit_authenticate') as $filter) {
        if (is_wp_error($result) && strpos($result->get_error_code(), 'tk_') === 0) {
            break;
        }
        $result = $filter($result, $username, 'x');
    }
    return $result;
}

/** WordPress's wp_login_failed action for a failed login from $ip. */
function failed_login(string $code, string $ip = VISITOR): void {
    wp_stub_request(array('REMOTE_ADDR' => $ip, 'REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wp-login.php'), array(), array('log' => 'editor', 'pwd' => 'x'));
    tk_login_log_failed('editor', new WP_Error($code, ''));
}

function code($result): string { return is_wp_error($result) ? $result->get_error_code() : 'ok'; }
function lock_ttl(string $ip = VISITOR): int {
    $key = 'tk_rl_lock_' . md5($ip);
    return isset($GLOBALS['wp_stub']['transients'][$key]) ? $GLOBALS['wp_stub']['transient_ttl'][$key] : 0;
}
function unlock(string $ip = VISITOR): void { delete_transient('tk_rl_lock_' . md5($ip)); }
function events(string $category): array {
    return array_values(array_filter($GLOBALS['wpdb']->inserts['wp_tk_security_events'] ?? array(), static function ($e) use ($category) { return $e['category'] === $category; }));
}
$user = (object) array('ID' => 7);

// 1. Rate limiter: max attempts in the window, then a progressive lock.
reset_state(array('rate_limit_enabled' => 0, 'security_auto_block_enabled' => 0));
login_post(); login_post(); login_post(); login_post(); login_post();
check(lock_ttl() === 0, 'A disabled rate limiter must not lock');

reset_state(array('rate_limit_enabled' => 1, 'rate_limit_max_attempts' => 3, 'security_auto_block_enabled' => 0));
wp_stub_request(array('REMOTE_ADDR' => VISITOR), array(), array());
check(tk_rate_limit_authenticate(new WP_Error('x', 'y'), '', '') instanceof WP_Error && lock_ttl() === 0, 'Requests that are not login form POSTs must not count');
login_post(); login_post();
check(lock_ttl() === 0, 'Attempts below the maximum must not lock');
login_post();
check(lock_ttl() === 15 * 60, 'The first lock must use the first progressive step (15 minutes), got ' . lock_ttl());
check(code(login_post(VISITOR, $user)) === 'tk_rate_limited', 'A locked IP must be rejected even with the right password');
check(code(login_post('203.0.113.10', $user)) === 'ok', 'A lock must only affect its own IP');
check(count(events('brute_force')) === 1 && events('brute_force')[0]['reason'] === 'progressive_login_lockout', 'A lock must be recorded once as a security event');
foreach (array(60, 360, 1440, 1440) as $minutes) {
    unlock();
    login_post(); login_post(); login_post();
    check(lock_ttl() === $minutes * 60, "Repeat offences must escalate to $minutes minutes, got " . lock_ttl());
}

reset_state(array('rate_limit_enabled' => 1, 'rate_limit_max_attempts' => 2, 'rate_limit_progressive_enabled' => 0, 'rate_limit_lockout_minutes' => 45, 'security_auto_block_enabled' => 0));
login_post(); login_post();
check(lock_ttl() === 45 * 60, 'Without progressive lockout the fixed lockout duration must be used');
check(tk_rate_limit_parse_minutes_list('5, 0, abc,-3 99999') === array(5, 10080) && tk_rate_limit_parse_minutes_list(' ') === array(15, 60, 360, 1440) && tk_rate_limit_parse_minutes_list('0') === array(15, 60, 360, 1440), 'Lock steps must drop invalid values, cap at one week and fall back to the defaults');

// 2. Whitelist and the permanent block list.
reset_state(array('rate_limit_enabled' => 1, 'rate_limit_max_attempts' => 1, 'rate_limit_block_on_fail' => 1, 'rate_limit_whitelist' => "198.51.100.0/28\n2001:DB8::1, not-an-ip 10.0.0.0/abc\n10.0.0.0/-0 0.0.0.0/33", 'security_auto_block_enabled' => 0));
foreach (array('198.51.100.5', '198.51.100.15', '2001:db8:0::1') as $whitelisted) {
    login_post($whitelisted); login_post($whitelisted);
    wp_stub_request(array('REMOTE_ADDR' => $whitelisted));
    tk_rate_limit_lock_current_ip(60, 'test');
    check(lock_ttl($whitelisted) === 0 && !tk_rate_limit_is_blocked($whitelisted), "Whitelisted $whitelisted must never be locked or blocked");
}
check(!tk_rate_limit_is_whitelisted('198.51.100.16') && !tk_rate_limit_is_whitelisted('2001:db8::2') && !tk_rate_limit_is_whitelisted(''), 'Addresses outside the whitelist must not match');
check(tk_rate_limit_whitelist_ips() === array('198.51.100.0/28', '2001:DB8::1'), 'Invalid whitelist entries and malformed ranges must be ignored');
login_post();
check(tk_rate_limit_is_blocked(VISITOR) && code(login_post(VISITOR, $user)) === 'tk_rate_limited_blocked', 'Block-on-fail must block the IP until an administrator unblocks it');

$blocked = array();
for ($i = 1; $i <= 5000; $i++) { $blocked['10.0.' . intdiv($i, 256) . '.' . ($i % 256)] = 1000 + $i; }
update_option('tk_rate_limit_blocked_ips', $blocked);
tk_rate_limit_block_ip('192.0.2.77');
$blocked = tk_rate_limit_blocked_ips();
check(count($blocked) === 5000 && isset($blocked['192.0.2.77']) && !isset($blocked['10.0.0.1']) && isset($blocked['10.0.0.2']), 'The block list must stay at 5,000 entries and drop the oldest');

$GLOBALS['wp_stub']['user']['logged_in'] = true;
$GLOBALS['wp_stub']['is_admin'] = true;
update_option('tk_rate_limit_blocked_ips', array(VISITOR => 1, '203.0.113.10' => 2, '203.0.113.20' => 3, '2001:db8::5' => 4));
wp_stub_request(array('REMOTE_ADDR' => '198.51.100.1', 'REQUEST_METHOD' => 'POST'), array(), array('action' => 'tk_rate_limit_save', '_wpnonce' => 'nonce-tk_rate_limit_save',
    'enabled' => '1', 'window' => '10', 'max' => '5', 'lock' => '30', 'progressive_steps' => '10, x, 20', 'auto_block_threshold' => '1', 'auto_block_window' => '0', 'whitelist' => '203.0.113.8/29, junk 2001:DB8:0::5', 'honey_trap_paths' => "login/\n/Admin\n/"));
check(wp_stub_catch('tk_rate_limit_save') instanceof WpStubRedirect, 'Saving brute-force settings must redirect');
check(tk_rate_limit_blocked_ips() === array('203.0.113.20' => 3), 'Whitelisting an IP or range must unblock every blocked IP inside it, in any IPv6 notation');
check(tk_get_option('rate_limit_whitelist') === "203.0.113.8/29\n2001:DB8:0::5" && tk_get_option('rate_limit_progressive_steps') === '10, 20', 'Whitelist and lock steps must be normalized on save');
check(tk_get_option('security_auto_block_threshold') === 2 && tk_get_option('security_auto_block_window_minutes') === 1, 'Auto-block threshold and window must have safe minimums');
check(tk_get_option('rate_limit_honey_trap_paths') === "/login\n/admin", 'Honey-trap paths must be normalized and must never include /');
$GLOBALS['wp_stub']['is_admin'] = false;

// 3. Auto-lock: 24 hours after the threshold, retries rejected by a lock are not counted.
reset_state(array('security_auto_block_threshold' => 5, 'security_auto_block_window_minutes' => 10));
$GLOBALS['failed_count'] = 4;
failed_login('incorrect_password');
check(lock_ttl() === 0, 'Failures below the threshold must not lock');
$GLOBALS['failed_count'] = 5;
failed_login('incorrect_password');
check(lock_ttl() === DAY_IN_SECONDS, 'Reaching the threshold must lock the IP for 24 hours');
check(!tk_rate_limit_is_blocked(VISITOR), 'The auto-lock must not add the IP to the permanent block list');
check(count(events('auto_block')) === 1, 'The auto-lock must be recorded');
check(code(login_post(VISITOR, $user)) === 'tk_rate_limited', 'An auto-locked IP must be rejected even while the rate limiter is off');
$GLOBALS['wpdb']->queries = array();
$GLOBALS['failed_count'] = 50;
failed_login('tk_rate_limited');
check(count(events('auto_block')) === 1 && !preg_grep('/^SELECT COUNT/', $GLOBALS['wpdb']->queries), 'Retries rejected by an active lock must not be counted again');
$GLOBALS['wp_stub']['options']['tk_options']['rate_limit_whitelist'] = VISITOR;
unlock();
failed_login('incorrect_password');
check(lock_ttl() === 0, 'A whitelisted IP must not be auto-locked');
reset_state(array('security_auto_block_enabled' => 0));
$GLOBALS['failed_count'] = 50;
failed_login('incorrect_password');
check(lock_ttl() === 0, 'A disabled auto-block must not lock');

reset_state(array('security_auto_block_user_agents' => 'python-requests'));
check(code(login_post(VISITOR, null, array('HTTP_USER_AGENT' => 'Python-Requests/2.31'))) === 'tk_auto_blocked_user_agent' && tk_rate_limit_is_blocked(VISITOR), 'Blocked tool user agents must be blocked');

reset_state(array('rate_limit_enabled' => 1, 'rate_limit_max_attempts' => 1, 'security_auto_block_threshold' => 2));
$GLOBALS['failed_count'] = 20;
foreach (array('captcha_invalid', 'captcha_missing', 'test_cookie', 'tk_otp_send_failed', 'service_unavailable', 'tk_rate_limited') as $reason) {
    login_post(VISITOR, new WP_Error($reason, ''));
    failed_login($reason);
    check(!lock_ttl() && !get_transient(tk_rate_limit_key()), 'Non-credential event must not start an IP lock: ' . $reason);
}

// 4. Bad usernames and the Origin/Referer guard.
reset_state(array('security_auto_block_enabled' => 0));
check(code(login_post(VISITOR, null, array(), 'Root ')) === 'tk_blocked_bad_username' && lock_ttl() === 15 * 60, 'A non-existent bad username must get a progressive lock, not a permanent block');
check(!tk_rate_limit_is_blocked(VISITOR), 'A bad username must not block the IP permanently');
reset_state(array('security_auto_block_enabled' => 0));
check(code(login_post(VISITOR, $user, array(), 'admin')) === 'ok', 'A bad username that really exists must be allowed to log in');

$origins = array(
    array(array('HTTP_ORIGIN' => 'https://site.example'), 'ok', 'A same-site Origin'),
    array(array('HTTP_ORIGIN' => 'https://evil.example'), 'tk_blocked_login_origin', 'A foreign Origin'),
    array(array('HTTP_ORIGIN' => 'null', 'HTTP_REFERER' => 'https://site.example/wp-login.php'), 'ok', 'Origin: null with a same-site Referer'),
    array(array('HTTP_ORIGIN' => 'null', 'HTTP_REFERER' => 'https://evil.example/'), 'tk_blocked_login_origin', 'Origin: null with a foreign Referer'),
    array(array('HTTP_REFERER' => 'https://evil.example/'), 'tk_blocked_login_origin', 'A foreign Referer'),
    array(array('HTTP_REFERER' => '', 'HTTP_ORIGIN' => 'https://www.site.example:8443', 'HTTP_HOST' => 'www.site.example:8443'), 'ok', 'The request host (without port)'),
    array(array('HTTP_REFERER' => ''), 'ok', 'No Origin or Referer while headers are optional'),
);
foreach ($origins as list($server, $expected, $label)) {
    reset_state(array('security_auto_block_enabled' => 0));
    $result = code(login_post(VISITOR, $user, $server));
    check($result === $expected, "$label must give $expected, got $result");
    check(($expected === 'ok') === (lock_ttl() === 0), "$label must " . ($expected === 'ok' ? 'not lock' : 'lock') . ' the IP');
}
reset_state(array('security_auto_block_enabled' => 0, 'security_login_origin_require_header' => 1));
check(code(login_post(VISITOR, $user, array('HTTP_REFERER' => '', 'HTTP_ORIGIN' => 'null'))) === 'tk_blocked_login_origin', 'With headers required, Origin: null and no Referer must be blocked');
reset_state(array('security_auto_block_enabled' => 0, 'security_login_origin_guard_enabled' => 0));
check(code(login_post(VISITOR, $user, array('HTTP_ORIGIN' => 'https://evil.example'))) === 'ok', 'A disabled origin guard must allow foreign origins');

// 5. Honey trap: only with Hide Login, exact paths only, locks on POST only.
function honey(string $uri, string $method = 'GET') {
    wp_stub_request(array('REMOTE_ADDR' => VISITOR, 'REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri), array(), $method === 'POST' ? array('log' => 'a', 'pwd' => 'b') : array());
    return wp_stub_catch('tk_rate_limit_honey_trap_request');
}
reset_state(array('hide_login_enabled' => 0));
check(honey('/wp-login.php', 'POST') === null && lock_ttl() === 0, 'The honey trap must be off while Hide Login is off');
reset_state(array('hide_login_enabled' => 1));
$result = honey('/wp-login.php?redirect_to=x');
check($result instanceof WpStubRedirect && lock_ttl() === 0, 'A GET of a trap path must redirect without locking');
$result = honey('/WP-LOGIN.PHP', 'POST');
check($result instanceof WpStubRedirect && lock_ttl() === 15 * 60, 'A POST to a trap path must lock the IP');
check(events('brute_force')[0]['reason'] === 'login_honey_trap:/wp-login.php', 'The trap lock must record the path');
unlock();
foreach (array('/members/login', '/author/admin/', '/wp-admin/admin-ajax.php', '/wp-admin/admin-post.php', '/', '') as $uri) {
    check(honey($uri, 'POST') === null && lock_ttl() === 0, "'$uri' must not trigger the honey trap");
}
check(honey('/admin/', 'POST') instanceof WpStubRedirect, 'Trailing slashes must not bypass the trap');
unlock();
$GLOBALS['wp_stub']['user']['logged_in'] = true;
check(honey('/wp-login.php', 'POST') === null && lock_ttl() === 0, 'Logged-in users must not be trapped');
reset_state(array('hide_login_enabled' => 1, 'rate_limit_honey_trap_enabled' => 0));
check(honey('/wp-login.php', 'POST') === null, 'A disabled honey trap must do nothing');
reset_state(array('hide_login_enabled' => 1, 'rate_limit_whitelist' => VISITOR));
check(honey('/wp-login.php', 'POST') instanceof WpStubRedirect && lock_ttl() === 0, 'A whitelisted IP must be redirected but never locked');

wp_stub_done('progressive lockouts, whitelist, 5,000-entry block list, 24-hour auto-lock ignoring locked retries, bad usernames, Origin/Referer guard incl. Origin: null, honey trap locks on POST only');
