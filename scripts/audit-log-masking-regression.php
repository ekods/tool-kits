<?php
// Audit log masking: every Tool Kits option that holds a password, key, token, secret, webhook or access list is
// logged as *** through tk_update_option() and tk_update_options(), while ordinary settings keep their values.
// Also: who and what is logged (admin requests only, no plugin bookkeeping, no unchanged values) and the 200 cap.
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';

// Secret-holding options found in includes/ (tk_get_option/tk_update_option calls and option arrays).
const SECRET_KEYS = array(
    'hardening_httpauth_pass', 'heartbeat_auth_key', 'heartbeat_http_pass', 'indexnow_key', 'license_key',
    'monitoring_external_cron_key', 'monitoring_healthcheck_key', 'object_cache_password', 'ps_diag_api_key',
    'sitemap_bing_access_token', 'sitemap_google_access_token', 'smtp_password',
    'smtp_gmail_access_token', 'smtp_gmail_client_secret', 'smtp_gmail_refresh_token',
    'smtp_microsoft_access_token', 'smtp_microsoft_client_secret', 'smtp_microsoft_refresh_token',
    'toolkits_alert_telegram_token', 'toolkits_alert_webhook', 'toolkits_ip_allowlist', 'firewall_ip_allowlist',
);
// Settings whose names contain similar words but hold no secret: their changes must stay readable.
const PLAIN_KEYS = array(
    'hardening_httpauth_user', 'hardening_httpauth_scope', 'smtp_username', 'smtp_gmail_client_id', 'smtp_host',
    'antispam_block_keywords', 'fragment_cache_keys', 'cookie_consent_expiry', 'hardening_cors_allow_credentials',
    'firewall_ip_blocklist', 'rate_limit_max_attempts', 'hide_login_slug',
);

function audit_log(): array { return (array) get_option('tk_report_toolkits_audit_log', array()); }
function last_entry(): array { $log = audit_log(); return $log ? end($log) : array(); }
function reset_audit(): void {
    $GLOBALS['wp_stub']['options'] = array('tk_options' => array());
    $GLOBALS['wp_stub']['is_admin'] = true;
    $GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => true, 'caps' => array());
    wp_stub_request(array('REMOTE_ADDR' => '203.0.113.9'));
}
function secret_value(string $key): string { return 'S3cret-' . $key . '-value'; }

// 1. Single updates.
reset_audit();
foreach (SECRET_KEYS as $key) {
    tk_update_option($key, secret_value($key));
    $entry = last_entry();
    check($entry['action'] === 'option_update' && $entry['detail'] === array('key' => $key, 'from' => '***', 'to' => '***'), "$key must be logged as ***");
}
foreach (PLAIN_KEYS as $key) {
    tk_update_option($key, 'value-' . $key);
    $entry = last_entry();
    check($entry['detail'] === array('key' => $key, 'from' => 'NULL', 'to' => 'value-' . $key), "$key must be logged with its value");
}

// 2. Batch updates (most settings pages save through tk_update_options()).
reset_audit();
$batch = array();
foreach (SECRET_KEYS as $key) { $batch[$key] = secret_value($key) . '-batch'; }
tk_update_options($batch);
check(count(audit_log()) === count(SECRET_KEYS), 'Every key in a batch must be logged');
foreach (audit_log() as $entry) {
    check($entry['detail']['from'] === '***' && $entry['detail']['to'] === '***', $entry['detail']['key'] . ' must be masked in batch saves');
}
$serialized = serialize(get_option('tk_report_toolkits_audit_log'));
foreach (SECRET_KEYS as $key) {
    check(strpos($serialized, secret_value($key)) === false, "No value of $key may appear anywhere in the stored log");
}

// 3. Entry contents and what is skipped.
reset_audit();
tk_update_option('rate_limit_max_attempts', 5);
tk_update_option('rate_limit_max_attempts', 7);
$entry = last_entry();
check($entry['detail'] === array('key' => 'rate_limit_max_attempts', 'from' => '5', 'to' => '7') && $entry['user'] === 'admin' && $entry['ip'] === '203.0.113.9' && is_int($entry['time']), 'An entry must record the change, the user and the IP');
$before = count(audit_log());
tk_update_option('rate_limit_max_attempts', 7);
check(count(audit_log()) === $before, 'Unchanged values must not be logged');
tk_update_option('role_management_roles', array('support' => array('name' => 'Support')));
check(last_entry()['detail']['to'] === 'array', 'Non-scalar values must be logged by type only');
foreach (array('license_status', 'license_receipt', 'license_last_checked', 'heartbeat_last_sent') as $key) {
    tk_update_option($key, 'x-' . $key);
}
check(count(audit_log()) === $before + 1, 'License and heartbeat bookkeeping must not be logged');
$GLOBALS['wp_stub']['is_admin'] = false;
tk_update_option('rate_limit_max_attempts', 9);
check(count(audit_log()) === $before + 1, 'Front-end and cron writes must not be logged');
$GLOBALS['wp_stub']['is_admin'] = true;
$GLOBALS['wp_stub']['user']['logged_in'] = false;
tk_update_option('rate_limit_max_attempts', 10);
check(count(audit_log()) === $before + 1, 'Writes without a logged-in user must not be logged');

// 4. The log keeps the newest 200 entries.
reset_audit();
for ($i = 1; $i <= 205; $i++) { tk_update_option('rate_limit_max_attempts', $i); }
$log = audit_log();
check(count($log) === 200 && $log[199]['detail']['to'] === '205' && $log[0]['detail']['to'] === '6', 'The log must keep the newest 200 entries');

wp_stub_done(count(SECRET_KEYS) . ' secret options masked in single and batch saves, ' . count(PLAIN_KEYS) . ' look-alike settings readable, entry contents, skipped writes, 200-entry cap');
