<?php
// Hardening core: recommended defaults are applied once (one tk_options write) and every option can be turned off;
// the save handler normalizes posted values; XML-RPC is blocked only while enabled; PHP's timezone stays UTC.
// The wp-cron.php gate has its own case (wp-cron-access).
require __DIR__ . '/wp-stub-fixture.php';
function wp_hash_password($password) { return 'hashed:' . hash('sha256', (string) $password); }
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-hardening.php';
require dirname(__DIR__) . '/includes/general.php';

const TK_SERVER = array('SERVER_SOFTWARE' => 'nginx');
const TK_DEFAULT_KEYS = array(
    'hardening_disable_file_editor', 'hardening_disable_xmlrpc', 'hardening_xmlrpc_block_methods',
    'hardening_disable_rest_user_enum', 'hardening_block_author_enumeration', 'hardening_reduce_wp_fingerprint',
    'hardening_remove_query_ver', 'hardening_disable_emojis', 'hardening_clean_wp_head', 'hardening_security_headers',
    'hardening_csp_lite_enabled', 'hardening_hsts_enabled', 'hardening_server_signature_hide',
    'hardening_server_aware_enabled', 'hardening_block_uploads_php',
);

function opts(): array { return $GLOBALS['wp_stub']['options']['tk_options'] ?? array(); }

function save_hardening(string $tab, array $fields): void {
    $GLOBALS['wp_stub']['is_admin'] = true;
    wp_stub_request(TK_SERVER + array('REQUEST_METHOD' => 'POST'), array(), $fields + array('action' => 'tk_hardening_save', 'tk_tab' => $tab, '_wpnonce' => 'nonce-tk_hardening_save'));
    $result = wp_stub_catch('tk_hardening_save');
    check($result instanceof WpStubRedirect && strpos($result->location, 'page=tool-kits-guard') !== false, "Saving the $tab tab must redirect back to the hardening page");
}

function xmlrpc_blocked(string $uri): bool {
    wp_stub_request(TK_SERVER + array('REQUEST_URI' => $uri));
    $result = wp_stub_catch('tk_hardening_block_xmlrpc_request');
    if ($result instanceof WpStubDie) {
        check($result->status === 403, "$uri must be rejected with 403");
        return true;
    }
    return false;
}

// 1. Recommended defaults: applied on the first request with a single tk_options write.
wp_stub_request(TK_SERVER);
tk_hardening_init();
check($GLOBALS['wp_stub']['writes'] === array('tk_options'), 'Recommended defaults must be written with one tk_options update, got ' . implode(', ', $GLOBALS['wp_stub']['writes']));
foreach (TK_DEFAULT_KEYS as $key) {
    check((int) (opts()[$key] ?? 0) === 1, "Recommended default $key must be enabled on first run");
}
check((int) (opts()['hardening_auto_applied'] ?? 0) === 1, 'The applied marker must be stored with the defaults');
check(wp_stub_has_hook('xmlrpc_enabled', '__return_false') && wp_stub_has_hook('init', 'tk_hardening_block_xmlrpc_request'), 'XML-RPC must be blocked by default');

wp_stub_request(TK_SERVER);
tk_hardening_init();
check($GLOBALS['wp_stub']['writes'] === array(), 'Later requests must not rewrite the defaults');
check(wp_stub_has_hook('wp_sitemaps_add_provider', 'tk_hardening_hide_users_sitemap'), 'The users sitemap must be hidden by default');
check(tk_hardening_hide_users_sitemap('users-provider', 'users') === false, 'The users sitemap provider must be removed');
check(tk_hardening_hide_users_sitemap('posts-provider', 'posts') === 'posts-provider' && tk_hardening_hide_users_sitemap('tax-provider', 'taxonomies') === 'tax-provider', 'Post and taxonomy sitemaps must be kept');

// 2. XML-RPC requests are rejected only on the xmlrpc.php endpoint.
check(xmlrpc_blocked('/xmlrpc.php'), '/xmlrpc.php must be blocked');
check(xmlrpc_blocked('/blog/xmlrpc.php?rsd'), 'xmlrpc.php in a subdirectory install must be blocked');
check(!xmlrpc_blocked('/xmlrpc.php.txt'), 'Other files must pass');
check(!xmlrpc_blocked('/about/'), 'Normal pages must pass');
check(!xmlrpc_blocked(''), 'An empty request URI must pass');

// 3. An administrator can turn every recommended option off, and it stays off on later requests.
$general_switches = array('hsts', 'hsts_preload', 'server_signature_hide', 'cookie_httponly_force', 'url_param_guard',
    'http_methods_filter', 'block_dangerous_methods', 'robots_txt_hardened', 'block_unwanted_files', 'mysql_exposure_check',
    'mysql_allow_public_host', 'server_aware', 'block_uploads_php', 'block_plugin_installs', 'browser_cache', 'pingbacks');
save_hardening('general', array('csp_mode' => 'off', 'tk_switches' => $general_switches));
save_hardening('xmlrpc', array());
foreach (TK_DEFAULT_KEYS as $key) {
    check((int) (opts()[$key] ?? 1) === 0, "$key must be saved as off");
}
for ($request = 0; $request < 2; $request++) {
    wp_stub_request(TK_SERVER);
    tk_hardening_init();
    foreach (TK_DEFAULT_KEYS as $key) {
        check((int) (opts()[$key] ?? 1) === 0, "$key must stay off after a later request (recommended defaults re-applied)");
    }
    check(!wp_stub_has_hook('xmlrpc_enabled') && !wp_stub_has_hook('init', 'tk_hardening_block_xmlrpc_request'), 'XML-RPC must not be blocked once turned off');
    check((int) (opts()['hardening_hide_users_sitemap'] ?? 1) === 0 && !wp_stub_has_hook('wp_sitemaps_add_provider'), 'The users sitemap must stay visible once turned off');
    check(!wp_stub_has_hook('send_headers', 'tk_security_headers') && !wp_stub_has_hook('init', 'tk_hardening_block_public_wp_cron_request'), 'Disabled modules must not register hooks');
}

// 4. With automatic defaults turned off, a fresh install keeps WordPress's own behaviour.
$GLOBALS['wp_stub']['options'] = array('tk_options' => array('hardening_auto_toggle' => 0));
wp_stub_request(TK_SERVER);
tk_hardening_init();
check(!isset(opts()['hardening_auto_applied']) && $GLOBALS['wp_stub']['writes'] === array(), 'hardening_auto_toggle = 0 must skip the recommended defaults');

// 5. The save handler normalizes posted values.
$GLOBALS['wp_stub']['options'] = array('tk_options' => array('hardening_auto_applied' => 1, 'hardening_hsts_enabled' => 1, 'hardening_disable_wp_cron' => 1));
save_hardening('general', array('file_editor' => 'on', 'csp_strict' => '1', 'csp_lite' => '1'));
check(opts()['hardening_disable_file_editor'] === 1, 'Checked boxes must be stored as 1');
check(opts()['hardening_csp_strict_enabled'] === 1 && opts()['hardening_csp_lite_enabled'] === 0, 'Legacy CSP flags must pick the strictest mode only');
check(opts()['hardening_hsts_enabled'] === 1, 'A switch that was not on the form must keep its value');
check(opts()['hardening_disable_wp_cron'] === 1, 'disable_wp_cron must keep its value when the field was not on the form');
save_hardening('general', array('csp_mode' => 'bogus', 'csp_balanced' => '1'));
check(opts()['hardening_csp_balanced_enabled'] === 1 && opts()['hardening_csp_strict_enabled'] === 0, 'An unknown csp_mode must fall back to the legacy flags');
save_hardening('general', array('csp_mode' => 'hardened'));
check(opts()['hardening_csp_hardened_enabled'] === 1 && opts()['hardening_csp_balanced_enabled'] === 0, 'Exactly one CSP mode must be enabled');
save_hardening('httpauth', array('httpauth_enabled' => '1', 'httpauth_user' => ' admin ', 'httpauth_pass' => 's3cret', 'httpauth_scope' => 'everything'));
check(opts()['hardening_httpauth_scope'] === 'both' && opts()['hardening_httpauth_user'] === 'admin', 'An unknown HTTP auth scope must become "both" and the user trimmed');
check(opts()['hardening_httpauth_pass'] === wp_hash_password('s3cret'), 'The HTTP auth password must be stored hashed');
save_hardening('httpauth', array('httpauth_enabled' => '1', 'httpauth_pass' => '', 'httpauth_scope' => 'admin'));
check(opts()['hardening_httpauth_pass'] === wp_hash_password('s3cret') && opts()['hardening_httpauth_scope'] === 'admin', 'An empty password field must keep the stored password');
save_hardening('waf', array('waf_log_to_file' => '0', 'waf_log_schedule' => 'weekly'));
check(opts()['hardening_waf_log_schedule'] === 'daily', 'An unknown WAF log schedule must become daily');
save_hardening('xmlrpc', array('xmlrpc_rate_limit_window' => '15abc', 'xmlrpc_rate_limit_max' => '5'));
check(opts()['hardening_xmlrpc_rate_limit_window_minutes'] === 15 && opts()['hardening_xmlrpc_rate_limit_max_attempts'] === 5, 'XML-RPC rate limits must be stored as integers');

$GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => false, 'caps' => array());
wp_stub_request(TK_SERVER + array('REQUEST_METHOD' => 'POST'), array(), array('tk_tab' => 'general', '_wpnonce' => 'nonce-tk_hardening_save'));
check(wp_stub_catch('tk_hardening_save') instanceof WpStubDie, 'A non-administrator must not save hardening settings');
$GLOBALS['wp_stub']['user']['admin'] = true;
wp_stub_request(TK_SERVER + array('REQUEST_METHOD' => 'POST'), array(), array('tk_tab' => 'general', '_wpnonce' => 'forged'));
check(wp_stub_catch('tk_hardening_save') instanceof WpStubDie, 'A wrong nonce must be rejected');

// 6. PHP's default timezone stays UTC; the legacy override is not applied and is retired on save.
date_default_timezone_set('UTC');
$GLOBALS['wp_stub']['options'] = array('tk_options' => array('hardening_auto_applied' => 1, 'tk_server_timezone' => 'Asia/Jakarta'));
wp_stub_request(TK_SERVER);
tk_hardening_init();
tk_general_init();
check(date_default_timezone_get() === 'UTC', 'A stored tk_server_timezone must not change PHP\'s default timezone, got ' . date_default_timezone_get());
wp_stub_request(TK_SERVER + array('REQUEST_METHOD' => 'POST'), array(), array('tk_general_section' => 'server-time', 'tk_server_timezone' => 'Asia/Jakarta', '_wpnonce' => 'nonce-tk_general_save'));
check(wp_stub_catch('tk_general_save') instanceof WpStubRedirect, 'Saving Server Time must redirect');
check(($GLOBALS['wp_stub']['options']['timezone_string'] ?? '') === 'Asia/Jakarta' && opts()['tk_server_timezone'] === '', 'Server Time must set timezone_string and clear the legacy override');
check(date_default_timezone_get() === 'UTC', 'Saving Server Time must not change PHP\'s default timezone');

// 7. Production lock: off by default, applied at runtime, and HTTPS is forced only when it is known to work.
if (!function_exists('is_ssl')) { function is_ssl() { return !empty($GLOBALS['fixture_ssl']); } }
if (!function_exists('force_ssl_admin')) { function force_ssl_admin($force = null) { $GLOBALS['fixture_forced_ssl'] = $force; } }
$lock = array('disallow_file_mods' => '1', 'disable_auto_updates' => '1', 'hide_debug_output' => '1', 'force_ssl_admin' => '1');
$GLOBALS['wp_stub']['options'] = array('siteurl' => 'https://example.test', 'tk_options' => array('hardening_auto_applied' => 1));
ini_set('display_errors', '1');
wp_stub_request(TK_SERVER);
tk_hardening_init();
check(!defined('DISALLOW_FILE_MODS') && !defined('AUTOMATIC_UPDATER_DISABLED') && ini_get('display_errors') === '1' && !isset($GLOBALS['fixture_forced_ssl']), 'The production lock must be off by default');
save_hardening('general', $lock);
check(opts()['hardening_force_ssl_admin'] === 0, 'HTTPS must not be forced when saved over HTTP');
$GLOBALS['fixture_ssl'] = true;
save_hardening('general', $lock);
check(opts()['hardening_force_ssl_admin'] === 1 && opts()['hardening_disallow_file_mods'] === 1, 'The production lock must be saved');
$GLOBALS['wp_stub']['options']['siteurl'] = 'http://example.test';
tk_hardening_apply_production_lock();
check(!isset($GLOBALS['fixture_forced_ssl']), 'HTTPS must not be forced on an http:// site address');
$GLOBALS['wp_stub']['options']['siteurl'] = 'https://example.test';
tk_hardening_apply_production_lock();
$hidden = ini_get('display_errors');
ini_set('display_errors', '1');
check(DISALLOW_FILE_MODS === true && AUTOMATIC_UPDATER_DISABLED === true && $hidden === '0' && $GLOBALS['fixture_forced_ssl'] === true, 'The production lock must be applied');
save_hardening('general', array('tk_switches' => array_keys($lock)));
check(opts()['hardening_disallow_file_mods'] === 0 && opts()['hardening_force_ssl_admin'] === 0, 'The production lock can be turned off again');

wp_stub_done('recommended defaults once with one write, all options can be turned off, save normalization and access checks, XML-RPC block, PHP timezone stays UTC');
