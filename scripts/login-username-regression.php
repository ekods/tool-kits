<?php
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-hide-login.php';
require dirname(__DIR__) . '/includes/security-login-log.php';
require dirname(__DIR__) . '/includes/security-rate-limit.php';
require dirname(__DIR__) . '/includes/security-form-guard.php';
require dirname(__DIR__) . '/includes/security-captcha.php';
require dirname(__DIR__) . '/includes/antispam-contact.php';

define('TK_URL', '/plugin/');
class WP_User { public $ID = 42; }
function is_ssl() { return true; }
function wp_style_is($handle) { return $handle === 'wp-view-transitions-admin' && !empty($GLOBALS['admin_transitions']); }
function wp_salt($context) { return 'fixture-' . $context; }
function sanitize_user($login) { return trim(strip_tags($login)); }
function sanitize_title($value) { return strtolower($value); }
function determine_locale() { return 'id_ID'; }
function wp_json_encode($data) { return json_encode($data); }
function wp_strip_all_tags($html) { return strip_tags($html); }
function tk_asset_version($file) { return 'test'; }
function wp_enqueue_script($handle, $src, $deps, $ver, $footer) { $GLOBALS['script'] = $src; }
function wp_localize_script($handle, $name, $config) { $GLOBALS['config'] = $config; }
function username_exists($login) { return $login === 'editor' ? 42 : false; }
function email_exists($email) { return $email === 'editor@example.test' ? 42 : false; }
function is_email($value) { return filter_var($value, FILTER_VALIDATE_EMAIL); }
function wp_send_json_error($data, $code) { throw new WpStubDie('', $code); }
function wp_send_json_success($data) { throw new WpStubDie(json_encode($data), 200); }

$GLOBALS['wp_stub']['user'] = array('logged_in' => false, 'admin' => false, 'caps' => array());
$options = &$GLOBALS['wp_stub']['options']['tk_options'];
$options = array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door');
$server = array('REQUEST_URI' => '/staff-door/', 'HTTP_USER_AGENT' => 'Mozilla/5.0', 'HTTP_ORIGIN' => 'https://site.example');
wp_stub_request($server);
tk_hide_login_init();
tk_login_prepare_browser();
check(strlen($_COOKIE['tk_captcha_browser']) === 64, 'Browser cookie missing');
check(wp_stub_has_hook('login_init', 'tk_login_protect_password'), 'Password checks must run before native sign-on');
check(wp_stub_has_hook('login_form_tk_check_username', 'tk_login_check_username'), 'Check must run inside the login route');
foreach (array('lostpassword', 'register', 'rp', 'tk_otp', 'login') as $action) {
    ob_start();
    tk_login_username_assets();
    $style = ob_get_clean();
    check(isset($script) === ($action === 'login'), 'Unexpected asset scope for ' . $action);
}
check($config['next'] === 'Lanjutkan' && strpos($style, '.user-pass-wrap') !== false, 'Missing first step');
ob_start();
tk_login_admin_transition_guard();
check(ob_get_clean() === '', 'No transition script on WordPress without admin transitions');
$admin_transitions = true;
ob_start();
tk_login_admin_transition_guard();
$guard = ob_get_clean();
check(strpos($guard, 'pageswap') !== false && strpos($guard, 'staff-door') === false, 'Guard must keep the login slug private');
if (($argv[1] ?? '') === '--assets') {
    echo json_encode(compact('config', 'style', 'script', 'guard'));
    exit;
}

function check_login($login, array $headers = array(), ?string $nonce = null): WpStubDie {
    $headers['HTTP_X_TK_LOGIN_NONCE'] = $nonce ?? $GLOBALS['config']['nonce'];
    wp_stub_request($headers + $GLOBALS['server'], array(), array('action' => 'tk_check_username', 'log' => $login));
    return wp_stub_catch(static function () {
        tk_form_guard_bootstrap();
        tk_login_check_username();
    });
}

check(check_login('editor', array('REQUEST_METHOD' => 'GET'))->status === 403, 'GET refused');
check(check_login('editor', array(), 'expired')->status === 403, 'Nonce required');
$cookie = $_COOKIE['tk_captcha_browser'];
unset($_COOKIE['tk_captcha_browser']);
check(check_login('editor')->status === 403, 'Missing cookie refused');
$_COOKIE['tk_captcha_browser'] = str_repeat('a', 64);
check(check_login('editor')->status === 403, 'Nonce from another browser refused');
$_COOKIE['tk_captcha_browser'] = $cookie;
check(check_login('editor', array('HTTP_SEC_FETCH_SITE' => 'cross-site'))->status === 403, 'Cross-site lookup refused');
check(check_login('editor', array('HTTP_ORIGIN' => 'https://other.test'))->status === 403, 'Foreign origin refused');
check(check_login('editor', array('REQUEST_URI' => '/wp-login.php'))->status === 403, 'Hidden login cannot use public route');
check(tk_hide_login_referrer_policy() === 'no-referrer', 'Keep the default private policy');
$options['security_login_origin_require_header'] = 1;
tk_options_cache_invalidate();
check(tk_hide_login_referrer_policy() === 'strict-origin', 'Send only the origin when explicitly required');
wp_stub_request(array('HTTP_ORIGIN' => 'null', 'HTTP_REFERER' => '') + $server, array(), array('log' => 'editor', 'pwd' => 'fixture'));
check(wp_stub_catch('tk_login_protect_password')->status === 403, 'Missing origin must remain blocked in strict mode');
$options['security_login_origin_require_header'] = 0;
$result = json_decode(check_login(' editor ')->getMessage(), true);
check($result['valid'] && !empty($result['retryProof']), 'Verified browser can retry a password');
wp_stub_request($server, array(), array('log' => 'editor', 'pwd' => 'fixture', 'tk_login_retry' => $result['retryProof']));
check(tk_login_retry_username() === 'editor', 'Retry the same identifier');
function login_notice(WP_Error $errors): string {
    unset($GLOBALS['wp_stub']['hooks']['login_errors']);
    check(tk_login_security_form_notice($errors) === $errors, 'Display must not change the login result');
    $message = tk_login_security_obfuscate_errors($errors->get_error_message());
    foreach ($GLOBALS['wp_stub']['hooks']['login_errors'] ?? array() as $filter) {
        $message = $filter['callback']($message);
    }
    return $message;
}
$limited = new WP_Error('tk_rate_limited', 'Private account detail');
check(strpos(login_notice($limited), 'Too many login attempts') !== false, 'Verified retry can see a temporary limit');
foreach (array('captcha_missing' => 'CAPTCHA', 'captcha_invalid' => 'CAPTCHA', 'test_cookie' => 'cookies') as $code => $hint) {
    $notice = login_notice(new WP_Error($code, 'Private account detail'));
    check(strpos($notice, $hint) !== false && strpos($notice, 'Private') === false, 'Safe form hint for ' . $code);
}
foreach (array('incorrect_password', 'invalid_username', 'invalid_email', 'tk_otp_send_failed') as $code) {
    check(login_notice(new WP_Error($code, 'Private account detail')) === 'Login failed.', 'Keep credentials private for ' . $code);
}
$mixed = new WP_Error('captcha_invalid', 'Captcha error');
$mixed->add('incorrect_password', 'Private account detail');
check(login_notice($mixed) === 'Login failed.', 'Mixed errors must remain generic');
$_COOKIE['tk_captcha_browser'] = str_repeat('b', 64);
check(tk_login_retry_username() === '', 'Different browser must start over');
check(login_notice($limited) === 'Login failed.', 'Do not disclose the account limit to another browser');
$_COOKIE['tk_captcha_browser'] = $cookie;
$_POST['log'] = 'other';
check(tk_login_retry_username() === '', 'Changed username must start over');
check(login_notice($limited) === 'Login failed.', 'Do not disclose another account limit');
$_POST['log'] = 'editor';
$_POST['tk_login_retry'] = 'expired';
check(tk_login_retry_username() === '', 'Invalid retry nonce must start over');
check(json_decode(check_login('editor@example.test', array('HTTP_ORIGIN' => 'null'))->getMessage(), true)['valid'], 'Email login with no-referrer');
foreach (array('  ', array('editor'), str_repeat('a', 255)) as $login) {
    check(check_login($login)->getMessage() === '{"valid":false}', 'Invalid identifier must stay at the first step');
}
$unknown = json_decode(check_login('missing')->getMessage(), true);
check($unknown['valid'] === true && !empty($unknown['retryProof']), 'Unknown account must reach the password step like a registered one');
check(!get_transient(tk_form_guard_post_rate_key('login')) && !get_transient(tk_rate_limit_key()), 'Lookup consumed password attempts');
set_transient(tk_rate_limit_lock_key(), 1, 60);
check(check_login('editor')->status === 429, 'Login lock must apply');
delete_transient(tk_rate_limit_lock_key());
$options['form_guard_enabled'] = 0;
$options['form_guard_post_max_attempts'] = 6;
check(check_login('editor')->status === 429, 'Lookups must stay limited when Form Guard is off');
$options['form_guard_post_max_attempts'] = 20;
$options['hide_login_enabled'] = 0;
$server['REQUEST_URI'] = '/wp-login.php';
check(check_login('editor')->status === 403, 'Public login must be opt-in');
$options['login_username_first'] = 'always';
check(json_decode(check_login('editor')->getMessage(), true)['valid'], 'Explicit opt-in on the default URL');
check(check_login('editor')->status === 200 && check_login('editor')->status === 429, 'Mandatory ceiling on username checks');
check(!tk_login_identifier_valid("editor\0") && !tk_login_identifier_valid('<b>editor</b>'), 'No silent conversion of malformed values');
check(tk_login_identifier_valid("O'Brien"), 'Legitimate punctuation is allowed');
$accepted = new WP_User();
$accepted->ID = 101;
for ($i = 0; $i < 12; $i++) {
    wp_stub_request(array('REMOTE_ADDR' => '192.0.2.201') + $server, array(), array('log' => 'editor', 'pwd' => 'fixture'));
    tk_login_protect_password();
    check(tk_login_limit_account($accepted) === $accepted, 'Accepted passwords must not burn reservations');
    tk_login_finish_password($accepted);
}
$user = new WP_User();
for ($i = 0; $i < 6; $i++) {
    $ip = '192.0.2.' . (10 + $i);
    wp_stub_request(array('REMOTE_ADDR' => $ip) + $server, array(), array('log' => $i % 2 ? 'editor' : 'editor@example.test', 'pwd' => 'fixture'));
    tk_login_protect_password();
    check(wp_stub_has_hook('wp_authenticate_user', 'tk_login_limit_account'), 'Account guard missing');
    $result = tk_login_limit_account($user);
    check($i < 5 ? $result === $user : is_wp_error($result), 'Account limit must follow the ID across addresses');
}
$other = new WP_User();
$other->ID = 43;
check(tk_login_limit_account($other) === $other, 'Account limits must be independent');
wp_stub_request($server, array(), array('log' => 'editor', 'pwd' => array('invalid')));
check(wp_stub_catch('tk_login_protect_password')->status === 403, 'Malformed password refused');
wp_stub_request($server, array(), array('log' => 'editor', 'pwd' => 'fixture'));
set_transient(tk_rate_limit_lock_key(), 1, 60);
check(wp_stub_catch('tk_login_protect_password')->status === 429, 'Existing lock must apply to password POST');
delete_transient(tk_rate_limit_lock_key());
for ($i = 0; $i < 8; $i++) {
    check(wp_stub_catch('tk_login_protect_password') === null, 'Premature IP lock');
}
check(wp_stub_catch('tk_login_protect_password')->status === 429, 'Mandatory IP ceiling independent of username checks');
foreach ($wpdb->queries as $query) {
    check(strpos($query, 'editor') === false && strpos($query, 'fixture') === false, 'Login data in plugin SQL');
}
$logged = array_column($wpdb->inserts[tk_login_log_table()] ?? array(), 'reason');
check(in_array('http_403_origin', $logged, true) && in_array('http_429_password_limit', $logged, true), 'Early denials missing');
update_option('tk_login_log_schema_version', '3');
wp_stub_request(array('REQUEST_URI' => '/wp-login.php?tk_otp_token=private') + $server, array(), array('log' => 'editor', 'pwd' => 'not-stored'));
tk_login_step('captcha', 'passed');
tk_login_log_success('editor', $accepted);
tk_login_diagnostics_redirect('/wp-admin/', '', $accepted);
tk_login_observe_redirect('https://site.example/wp-admin/');
$updates = $wpdb->updates[tk_login_log_table()];
$steps = json_decode(end($updates)[0]['checks'], true);
check($steps['captcha'] === 'passed' && $steps['redirect'] === 'admin redirect', 'Observed login stages and redirect');
check(strpos(serialize($wpdb->inserts), 'not-stored') === false && strpos(serialize($wpdb->inserts), 'tk_otp_token=private') === false, 'No passwords or private query strings in login telemetry');
tk_login_diagnostics_redirect('', '', new WP_Error('test_cookie', ''));
$updates = $wpdb->updates[tk_login_log_table()];
check(json_decode(end($updates)[0]['checks'], true)['cookies'] === 'failed', 'Cookie failure after wp_login');
$wpdb->answer = static function ($method, $query) { return $method === 'get_row' ? (object) array('failed' => 6, 'restricted' => 2) : null; };
check(tk_login_summary() === array('blocked_ips' => 0, 'failed_24h' => 6, 'restricted_24h' => 2), 'Heartbeat carries only counts');
require_once dirname(__DIR__) . '/includes/health-center-engine.php';
check(count(tk_health_login_conflicts(array('captcha_on_login' => 1, 'otp_login_enabled' => 1), array())) === 2, 'OTP role and CAPTCHA conflict checks');
check(tk_health_login_conflicts(array(), array('REMOTE_ADDR' => '203.0.113.77', 'HTTP_X_FORWARDED_FOR' => '198.51.100.10')) !== array(), 'Untrusted proxy warning');
$options['login_username_first'] = 'off';
$options['hide_login_enabled'] = 1;
$server['REQUEST_URI'] = '/staff-door/';
check(check_login('editor')->status === 403, 'Off must disable the check even on the private route');
// WooCommerce login shares the mandatory IP ceiling and hides whether the account exists.
wp_stub_request(array('REMOTE_ADDR' => '192.0.2.250') + $server, array(), array('username' => 'editor', 'password' => 'fixture', 'woocommerce-login-nonce' => 'n'));
check(!tk_login_protect_woocommerce(new WP_Error())->get_error_code(), 'WooCommerce login refused below the limit');
check(tk_login_protect_woocommerce(new WP_Error('wc_error', 'x'))->get_error_code() === 'wc_error', 'WooCommerce errors must pass through untouched');
for ($i = 0; $i < 7; $i++) { tk_login_protect_woocommerce(new WP_Error()); }
check(tk_login_protect_woocommerce(new WP_Error())->get_error_code() === 'tk_rate_limited', 'WooCommerce login has no IP ceiling');
check(tk_login_woocommerce_generic_error(new WP_Error('invalid_username', 'The username editor is not registered'))->get_error_code() === 'authentication_failed', 'WooCommerce login reveals unknown accounts');
check(tk_login_woocommerce_generic_error(new WP_Error('tk_rate_limited', 'x'))->get_error_code() === 'tk_rate_limited', 'Non-credential errors must stay visible');
wp_stub_done('login route, browser-bound nonce, origin, identifiers, IP and account limits, opt-in');
