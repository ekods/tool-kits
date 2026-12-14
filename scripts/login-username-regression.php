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
function wp_salt($context) { return 'fixture-' . $context; }
function sanitize_user($login) { return trim(strip_tags($login)); }
function sanitize_title($value) { return strtolower($value); }
function determine_locale() { return 'id_ID'; }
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
if (($argv[1] ?? '') === '--assets') {
    echo json_encode(compact('config', 'style', 'script'));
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
check(check_login(' editor ')->getMessage() === '{"valid":true}', 'Expected only a boolean for a valid username');
check(check_login('editor@example.test', array('HTTP_ORIGIN' => 'null'))->getMessage() === '{"valid":true}', 'Email login with no-referrer');
foreach (array('missing', '  ', array('editor'), str_repeat('a', 255)) as $login) {
    check(check_login($login)->getMessage() === '{"valid":false}', 'Invalid identifier must stay at the first step');
}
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
check(check_login('editor')->getMessage() === '{"valid":true}', 'Explicit opt-in on the default URL');
check(check_login('editor')->status === 200 && check_login('editor')->status === 429, 'Mandatory ceiling on username checks');
check(!tk_login_identifier_valid("editor\0") && !tk_login_identifier_valid('<b>editor</b>'), 'No silent conversion of malformed values');
check(tk_login_identifier_valid("O'Brien"), 'Legitimate punctuation is allowed');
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
$options['login_username_first'] = 'off';
$options['hide_login_enabled'] = 1;
$server['REQUEST_URI'] = '/staff-door/';
check(check_login('editor')->status === 403, 'Off must disable the check even on the private route');
wp_stub_done('login route, browser-bound nonce, origin, identifiers, IP and account limits, opt-in');
