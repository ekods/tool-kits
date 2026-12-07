<?php
// Client IP: tk_ip_in_ranges CIDR matching (v4/v6, malformed prefixes match nothing) and the tk_get_ip edge cases
// that request-trust does not cover: malformed headers, fully trusted chains, TK_TRUSTED_PROXIES, the tk_client_ip filter.
$GLOBALS['ip_filters'] = array();
function apply_filters($hook, $value, ...$args) {
    return isset($GLOBALS['ip_filters'][$hook]) ? $GLOBALS['ip_filters'][$hook]($value, ...$args) : $value;
}
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';

function client_ip(array $server): string {
    wp_stub_request($server);
    $_SERVER = $server;
    return tk_get_ip();
}

// 1. tk_ip_in_ranges: CIDR boundaries, exact addresses, notation and address families.
$matches = array(
    array('10.1.2.3', '10.0.0.0/8', true),
    array('11.0.0.0', '10.0.0.0/8', false),
    array('203.0.113.7', '203.0.113.7', true),
    array('203.0.113.8', '203.0.113.7', false),
    array('203.0.113.7', '203.0.113.7/32', true),
    array('104.31.255.255', '104.16.0.0/12', true),
    array('104.32.0.0', '104.16.0.0/12', false),
    array('172.31.255.255', '172.16.0.0/12', true),
    array('192.0.2.199', '192.0.2.192/29', true),
    array('192.0.2.200', '192.0.2.192/29', false),
    array('192.0.2.191', '192.0.2.192/29', false),
    array('8.8.8.8', '0.0.0.0/0', true),
    array('2001:db8::1', '2001:db8::/32', true),
    array('2001:db9::1', '2001:db8::/32', false),
    array('2001:0db8:0000:0000:0000:0000:0000:0001', '2001:db8::1', true),
    array('2001:db8::1', '2001:0DB8:0:0::1/128', true),
    array('2a06:98c7:ffff::1', '2a06:98c0::/29', true),
    array('2a06:98c8::1', '2a06:98c0::/29', false),
    array('::1', '::/0', true),
    array('10.0.0.1', '::/0', false),
    array('2001:db8::1', '0.0.0.0/0', false),
    array('10.0.0.1', ' 10.0.0.0/8 ', true),
);
foreach ($matches as list($ip, $range, $expected)) {
    check(tk_ip_in_ranges($ip, array($range)) === $expected, "$ip " . ($expected ? 'must' : 'must not') . " match '$range'");
}

// Malformed prefixes used to cast to /0 and match every address.
foreach (array('10.0.0.0/', '10.0.0.0/abc', '10.0.0.0/-1', '10.0.0.0/33', '10.0.0.0/ 8', '10.0.0.0/8/8', '10.0.0.0/1e1', '2001:db8::/129', '/8', 'not-an-ip/8', '') as $range) {
    check(!tk_ip_in_ranges('10.1.2.3', array($range)) && !tk_ip_in_ranges('2001:db8::1', array($range)), "Malformed range '$range' must match nothing");
}
check(tk_ip_in_ranges('10.1.2.3', array('10.0.0.0/abc', '', '10.0.0.0/8')), 'A malformed entry must not stop later ranges from matching');
foreach (array('', 'abc', '10.0.0.256', '10.1.2.3 ', '10.1.2.3/8') as $ip) {
    check(!tk_ip_in_ranges($ip, array('0.0.0.0/0', '::/0')), "Invalid address '$ip' must match nothing");
}

// 2. tk_get_ip: malformed input never yields an invalid address.
check(client_ip(array()) === '0.0.0.0', 'A missing REMOTE_ADDR must give 0.0.0.0');
check(client_ip(array('REMOTE_ADDR' => 'unknown')) === '0.0.0.0', 'An invalid REMOTE_ADDR must give 0.0.0.0');
check(client_ip(array('REMOTE_ADDR' => ' 203.0.113.9 ')) === '203.0.113.9', 'REMOTE_ADDR must be trimmed');
check(client_ip(array('REMOTE_ADDR' => '172.68.10.5', 'HTTP_CF_CONNECTING_IP' => 'garbage')) === '172.68.10.5', 'An invalid CF-Connecting-IP must fall back to the edge address');
check(client_ip(array('REMOTE_ADDR' => '172.68.10.5', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7')) === '172.68.10.5', 'A Cloudflare edge without CF-Connecting-IP must not be trusted for X-Forwarded-For');
check(client_ip(array('REMOTE_ADDR' => '10.0.0.2', 'HTTP_CF_CONNECTING_IP' => '1.2.3.4', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7')) === '198.51.100.7', 'CF-Connecting-IP must be ignored when the peer is not a Cloudflare edge');

// 3. Trusted proxy chains.
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7, 172.68.10.5, 10.0.0.9')) === '198.51.100.7', 'Cloudflare and private hops in the chain must be skipped');
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '10.0.0.8, 10.0.0.9')) === '10.0.0.8', 'A fully trusted chain must give its left-most hop');
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, garbage, 10.0.0.9')) === '10.0.0.9', 'A malformed hop must stop the walk so earlier client-supplied hops are not used');
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => 'garbage')) === '127.0.0.1', 'A malformed X-Forwarded-For must fall back to the peer');
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '', 'HTTP_X_REAL_IP' => 'garbage')) === '127.0.0.1', 'A malformed X-Real-IP must fall back to the peer');
check(client_ip(array('REMOTE_ADDR' => 'fd00::5', 'HTTP_X_FORWARDED_FOR' => '2001:db8::7')) === '2001:db8::7', 'A private IPv6 proxy (fc00::/7) must be trusted');
check(client_ip(array('REMOTE_ADDR' => '198.51.100.20', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4')) === '198.51.100.20', 'A public proxy must not be trusted before TK_TRUSTED_PROXIES lists it');

define('TK_TRUSTED_PROXIES', '198.51.100.16/28, 2001:db8:ffff::/48 junk/abc');
check(client_ip(array('REMOTE_ADDR' => '198.51.100.20', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.9')) === '203.0.113.9', 'A proxy listed in TK_TRUSTED_PROXIES must be trusted');
check(client_ip(array('REMOTE_ADDR' => '198.51.100.20', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9, 198.51.100.17')) === '203.0.113.9', 'Hops listed in TK_TRUSTED_PROXIES must be skipped');
check(client_ip(array('REMOTE_ADDR' => '2001:db8:ffff::2', 'HTTP_X_REAL_IP' => '203.0.113.9')) === '203.0.113.9', 'IPv6 entries in TK_TRUSTED_PROXIES must be trusted');
check(client_ip(array('REMOTE_ADDR' => '198.51.100.40', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4')) === '198.51.100.40', 'An address outside TK_TRUSTED_PROXIES must stay untrusted');

// 4. The tk_client_ip filter may override the result, but never with an invalid address.
$GLOBALS['ip_filters']['tk_client_ip'] = static function ($ip, $remote) { return $remote === '203.0.113.9' ? '198.51.100.99' : 'not-an-ip'; };
check(client_ip(array('REMOTE_ADDR' => '203.0.113.9')) === '198.51.100.99', 'tk_client_ip must be able to override the address');
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7')) === '127.0.0.1', 'An invalid tk_client_ip result must fall back to the peer');
unset($GLOBALS['ip_filters']['tk_client_ip']);
$GLOBALS['ip_filters']['tk_trusted_proxies'] = static function ($ranges) { return array(); };
check(client_ip(array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7')) === '127.0.0.1', 'tk_trusted_proxies returning no ranges must stop trusting local proxies');

wp_stub_done('CIDR v4/v6 matching, malformed ranges and addresses match nothing, malformed headers, trusted chains, TK_TRUSTED_PROXIES, tk_client_ip and tk_trusted_proxies filters');
