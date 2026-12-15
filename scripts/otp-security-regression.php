<?php
// Login OTP: who gets a challenge, the code is stored hashed, per-challenge and per-user failure limits (the per-user
// count survives resends and new challenges), resend cooldown, success resets the count, trusted-device cookies.
if (PHP_SAPI !== 'cli') { exit; }

class WP_User {
    public $ID; public $roles; public $user_login; public $user_email; public $user_pass;
    public function __construct(int $id, array $roles, string $email = 'owner@site.example') {
        $this->ID = $id; $this->roles = $roles; $this->user_login = 'user' . $id; $this->user_email = $email; $this->user_pass = '$P$hash-for-' . $id;
    }
}
class OtpFormRendered extends RuntimeException {
    public $error; public $terminal;
    public function __construct(string $error, bool $terminal) { parent::__construct('OTP form: ' . $error); $this->error = $error; $this->terminal = $terminal; }
}
$GLOBALS['otp'] = array('licensed' => true, 'mails' => array(), 'mail_ok' => true, 'auth_cookie' => null, 'users' => array(), 'form_error' => '', 'app_password' => 0);
function did_action($hook) { return $hook === 'application_password_did_authenticate' ? $GLOBALS['otp']['app_password'] : 0; }
function wp_mail($to, $subject, $message) { $GLOBALS['otp']['mails'][] = array('to' => $to, 'subject' => $subject, 'message' => $message); return $GLOBALS['otp']['mail_ok']; }
function wp_hash_password($password) { return 'hashed:' . hash('sha256', (string) $password); }
function wp_check_password($password, $hash, $user_id = '') { return hash_equals((string) $hash, wp_hash_password($password)); }
function get_user_by($field, $value) { return $GLOBALS['otp']['users'][(int) $value] ?? false; }
function wp_set_auth_cookie($user_id, $remember = false, $secure = '') { $GLOBALS['otp']['auth_cookie'] = array($user_id, $remember); }
function wp_set_current_user($id) {}
function is_ssl() { return true; }
function wp_salt($scheme = 'auth') { return 'test-salt'; }
function wp_get_current_user() { return $GLOBALS['admin']; }
function wp_get_session_token() { return 'fixture-session'; }
function check_admin_referer($action) { if (!wp_verify_nonce($_POST['_wpnonce'] ?? '', $action)) wp_die('Forbidden'); }
function wp_login_url() { return 'https://site.example/wp-login.php'; }
function login_header($title = '', $message = '', $wp_error = null) { $GLOBALS['otp']['form_error'] = $wp_error instanceof WP_Error ? $wp_error->get_error_message() : ''; }
function login_footer() { throw new OtpFormRendered($GLOBALS['otp']['form_error'], false); }
function wp_nonce_field($action) { echo '<input name="_wpnonce" value="nonce-' . $action . '">'; }
function esc_url_raw($url) { return (string) $url; }
function esc_html_e($text, $domain = 'default') { echo $text; }
function wp_specialchars_decode($text, $quotes = 0) { return (string) $text; }
function get_bloginfo($show = '') { return 'Example Site'; }
function sanitize_textarea_field($text) { return trim((string) $text); }
define('COOKIEPATH', '/');
require __DIR__ . '/wp-stub-fixture.php';

function tk_get_option($key, $default = null) { return $GLOBALS['wp_stub']['options']['tk_options'][$key] ?? $default; }
function tk_update_option($key, $value) { $GLOBALS['wp_stub']['options']['tk_options'][$key] = $value; }
function tk_update_options(array $values) { foreach ($values as $key => $value) { tk_update_option($key, $value); } }
function tk_license_features_enabled() { return $GLOBALS['otp']['licensed']; }
function tk_get_ip() { return '203.0.113.9'; }
function tk_post($key, $default = '') { return $_POST[$key] ?? $default; }
function tk_require_admin_post($action) { if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['_wpnonce'] ?? '', $action)) { wp_die('Forbidden'); } }
require dirname(__DIR__) . '/includes/security-otp.php';

/** Runs a step that may render the OTP form (which ends in exit) or redirect; the form's HTML is discarded. */
function form_result(callable $callback) {
    ob_start();
    try {
        $callback();
        return null;
    } catch (OtpFormRendered $form) {
        return $form;
    } catch (WpStubRedirect $redirect) {
        return $redirect;
    } finally {
        ob_end_clean();
    }
}

$admin = new WP_User(1, array('administrator'));
$editor = new WP_User(2, array('editor'));
$GLOBALS['otp']['users'] = array(1 => $admin, 2 => $editor);

function settings(array $settings = array()): void {
    $GLOBALS['wp_stub']['options']['tk_options'] = $settings + array('otp_login_enabled' => 1, 'otp_login_roles' => array('administrator'), 'otp_login_max_attempts' => 5, 'otp_login_expiry_minutes' => 5);
    $GLOBALS['wp_stub']['transients'] = array();
    $GLOBALS['wp_stub']['transient_ttl'] = array();
    $GLOBALS['otp']['mails'] = array();
    $GLOBALS['otp']['auth_cookie'] = null;
    $_COOKIE = array();
}

/** Password login of $user; returns the authenticate result or the redirect to the OTP form. */
function password_login(WP_User $user, array $post = array()) {
    wp_stub_request(array('REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wp-login.php'), array(), $post + array('log' => $user->user_login, 'pwd' => 'x'));
    return form_result(static function () use ($user, &$result) { $result = tk_otp_maybe_require_challenge($user, $user->user_login, 'x'); }) ?? $result;
}

function last_code(): string { preg_match('/\b(\d{6})\b/', end($GLOBALS['otp']['mails'])['message'], $m); return $m[1] ?? ''; }
function token_of($redirect): string { parse_str((string) parse_url($redirect->location, PHP_URL_QUERY), $query); return (string) ($query['tk_otp_token'] ?? ''); }
function fail_count(): int { return (int) (get_transient('tk_otp_fail_1')['count'] ?? 0); }
function challenge(string $token) { return get_transient('tk_otp_' . $token); }

/** Posts the OTP form. */
function submit_otp(string $token, array $post) {
    wp_stub_request(array('REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/wp-login.php?action=tk_otp'), array('tk_otp_token' => $token), $post + array('tk_otp_token' => $token, '_wpnonce' => 'nonce-tk_otp_' . $token));
    $result = form_result('tk_otp_login_form_handler');
    if ($result instanceof OtpFormRendered) {
        // A terminal form has no challenge left to submit to.
        $result->terminal = challenge($token) === false;
    }
    return $result;
}
function terminal($result): bool { return $result instanceof OtpFormRendered && $result->terminal; }
function verify(string $token, string $code) { return submit_otp($token, array('tk_otp_code' => $code)); }
function wrong_code(string $right): string { return $right === '000000' ? '111111' : '000000'; }

// 1. Who gets a challenge.
settings();
check(password_login($editor) === $editor, 'Roles without OTP must log in directly');
$GLOBALS['otp']['licensed'] = false;
check(password_login($admin) === $admin, 'Without a valid license OTP must be off');
$GLOBALS['otp']['licensed'] = true;
settings(array('otp_login_enabled' => 0));
check(password_login($admin) === $admin, 'Disabled OTP must not challenge');
settings(array('otp_login_roles' => array()));
check(password_login($admin) === $admin, 'An empty role list must not challenge anyone');
settings();
$error = new WP_Error('incorrect_password', 'x');
wp_stub_request(array('REQUEST_METHOD' => 'POST'), array(), array());
check(tk_otp_maybe_require_challenge($error, 'user1', 'x') === $error, 'A failed password must pass through unchanged');
$GLOBALS['wp_stub']['doing']['cron'] = true;
check(password_login($admin) === $admin, 'Cron requests must not be challenged');
$GLOBALS['wp_stub']['doing']['cron'] = false;
$GLOBALS['otp']['app_password'] = 1;
check(password_login($admin) === $admin, 'Application-password logins must not be challenged');
$GLOBALS['otp']['app_password'] = 0;
check(password_login($admin, array('tk_otp_skip' => '1', 'tk_otp_verified' => '1')) instanceof WpStubRedirect, 'No request parameter may skip the challenge');

// 2. The challenge: redirect to the form, code mailed, only its hash stored, expiry clamped.
settings(array('otp_login_expiry_minutes' => 99));
$redirect = password_login($admin, array('rememberme' => 'forever', 'redirect_to' => 'https://site.example/wp-admin/post.php'));
check($redirect instanceof WpStubRedirect && strpos($redirect->location, 'action=tk_otp') !== false, 'An administrator must be sent to the OTP form');
$token = token_of($redirect);
$code = last_code();
$challenge = challenge($token);
check(strlen($token) === 32 && preg_match('/^\d{6}$/', $code) === 1 && $GLOBALS['otp']['mails'][0]['to'] === 'owner@site.example', 'A 32-character token and a 6-digit code must be issued and mailed');
check(is_array($challenge) && !isset($challenge['code']) && strpos(serialize($challenge), $code) === false && $challenge['hash'] === wp_hash_password($code), 'Only the hash of the code may be stored');
check($GLOBALS['wp_stub']['transient_ttl']['tk_otp_' . $token] === 30 * 60, 'The challenge lifetime must be capped at 30 minutes');
$GLOBALS['otp']['mail_ok'] = false;
$result = password_login($admin);
check($result instanceof WP_Error && $result->get_error_code() === 'tk_otp_send_failed', 'A failed email must stop the login with an error');
check(count(array_filter(array_keys($GLOBALS['wp_stub']['transients']), static function ($k) { return strpos($k, 'tk_otp_') === 0 && strpos($k, 'tk_otp_fail_') !== 0; })) === 1, 'A challenge whose email failed must be deleted');
$GLOBALS['otp']['mail_ok'] = true;

// 3. Verification.
$result = submit_otp($token, array('tk_otp_code' => $code, '_wpnonce' => 'forged'));
check($result instanceof OtpFormRendered && strpos($result->error, 'Security check failed') !== false && (challenge($token)['attempts'] ?? -1) === 0 && fail_count() === 0, 'A wrong nonce must be rejected without counting an attempt');
$result = verify($token, wrong_code($code));
check($result instanceof OtpFormRendered && strpos($result->error, 'Attempts remaining: 4') !== false && !terminal($result), 'A wrong code must leave 4 attempts');
check((challenge($token)['attempts'] ?? -1) === 1 && fail_count() === 1, 'A wrong code must count for the challenge and the user');
$result = verify($token, substr($code, 0, 3) . ' ' . substr($code, 3));
check($result instanceof WpStubRedirect && $result->location === 'https://site.example/wp-admin/post.php', 'The right code (spaces ignored) must log in and go to redirect_to');
check($GLOBALS['otp']['auth_cookie'] === array(1, true), 'The auth cookie must be set for the user with "remember me"');
check(challenge($token) === false && get_transient('tk_otp_fail_1') === false, 'Success must consume the challenge and reset the failure count');
check(terminal(verify($token, $code)), 'A used challenge must not be accepted again');
check(terminal(verify('unknown-token', '123456')), 'An unknown token must end the flow');

// 4. Per-challenge limit.
settings(array('otp_login_max_attempts' => 3));
$token = token_of(password_login($admin));
$code = last_code();
verify($token, wrong_code($code)); verify($token, wrong_code($code));
$result = verify($token, wrong_code($code));
check(terminal($result) && strpos($result->error, 'Please login again') !== false, 'The last allowed wrong code must end the challenge');
check(challenge($token) === false, 'A challenge that hit its limit must be deleted');

// 5. Per-user limit across resends and new challenges (3 x max attempts within an hour).
settings(array('otp_login_max_attempts' => 5, 'otp_login_resend_cooldown' => 15));
$failures = 0;
while ($failures < 14) {
    $token = token_of(password_login($admin));
    for ($i = 0; $i < 4 && $failures < 14; $i++, $failures++) {
        verify($token, wrong_code(last_code()));
    }
    // Resend resets the per-challenge counter but not the per-user one.
    $challenge = challenge($token);
    if ($challenge !== false && $failures < 14) {
        $challenge['last_sent'] = time() - 60;
        set_transient('tk_otp_' . $token, $challenge, 300);
        $result = submit_otp($token, array('tk_otp_action' => 'resend'));
        check((challenge($token)['attempts'] ?? -1) === 0, 'Resend must reset the per-challenge counter');
        verify($token, wrong_code(last_code()));
        $failures++;
    }
}
check(fail_count() === 14 && !tk_otp_user_locked(1), '14 failures must not lock yet');
$token = token_of(password_login($admin));
$code = last_code();
$result = verify($token, wrong_code($code));
check(terminal($result) && tk_otp_user_locked(1), 'The 15th failure must lock the user, whatever the per-challenge count');
$result = password_login($admin);
check($result instanceof WP_Error && $result->get_error_code() === 'tk_otp_locked', 'A locked user must not get a new challenge');
$GLOBALS['wp_stub']['transients']['tk_otp_' . $token] = array('user_id' => 1, 'hash' => wp_hash_password($code), 'expires_at' => time() + 300, 'attempts' => 0, 'last_sent' => time() - 600, 'redirect_to' => '');
check(terminal(verify($token, $code)) && $GLOBALS['otp']['auth_cookie'] === null, 'A locked user must not log in even with the right code');
$GLOBALS['wp_stub']['transients']['tk_otp_' . $token] = array('user_id' => 1, 'hash' => wp_hash_password($code), 'expires_at' => time() + 300, 'attempts' => 0, 'last_sent' => time() - 600, 'redirect_to' => '');
$sent = count($GLOBALS['otp']['mails']);
check(terminal(submit_otp($token, array('tk_otp_action' => 'resend'))) && count($GLOBALS['otp']['mails']) === $sent, 'A locked user must not get a new code by resending');
check(password_login($editor) === $editor, 'A lock must only affect its own user');
$record = get_transient('tk_otp_fail_1') ?: array('count' => 0);
$record['expires_at'] = time() - 1;
set_transient('tk_otp_fail_1', $record, 1);
check(!tk_otp_user_locked(1) && password_login($admin) instanceof WpStubRedirect, 'The lock must end when its one-hour window ends');

// 6. Resend cooldown.
settings(array('otp_login_resend_cooldown' => 5));
$token = token_of(password_login($admin));
$old_code = last_code();
$result = submit_otp($token, array('tk_otp_action' => 'resend'));
check(strpos($result->error, 'Please wait') !== false && count($GLOBALS['otp']['mails']) === 1, 'Resending within the cooldown (minimum 15 seconds) must be refused');
$challenge = challenge($token);
$challenge['last_sent'] = time() - 16;
set_transient('tk_otp_' . $token, $challenge, 300);
submit_otp($token, array('tk_otp_action' => 'resend'));
$new_code = last_code();
check(count($GLOBALS['otp']['mails']) === 2, 'Resending after the cooldown must send a new code');
if ($new_code !== $old_code) {
    check(!(verify($token, $old_code) instanceof WpStubRedirect), 'The old code must stop working after a resend');
}
check(verify($token, $new_code) instanceof WpStubRedirect, 'The new code must work');

// 7. Trusted devices.
settings(array('otp_login_trusted_days' => 30));
$expires = time() + DAY_IN_SECONDS;
$_COOKIE['tk_otp_trusted_1'] = $expires . ':' . tk_otp_trusted_mac($admin, $expires);
check(password_login($admin) === $admin, 'A valid trusted-device cookie must skip the challenge');
$_COOKIE['tk_otp_trusted_1'] = ($expires + 999) . ':' . tk_otp_trusted_mac($admin, $expires);
check(password_login($admin) instanceof WpStubRedirect, 'A cookie with a changed expiry must be rejected');
$_COOKIE['tk_otp_trusted_1'] = (time() - 1) . ':' . tk_otp_trusted_mac($admin, time() - 1);
check(password_login($admin) instanceof WpStubRedirect, 'An expired cookie must be rejected');
$_COOKIE['tk_otp_trusted_1'] = $expires . ':' . tk_otp_trusted_mac($admin, $expires);
$admin->user_pass = '$P$new-password-hash';
check(password_login($admin) instanceof WpStubRedirect, 'Changing the password must invalidate trusted devices');
$_COOKIE['tk_otp_trusted_2'] = $expires . ':' . tk_otp_trusted_mac($editor, $expires);
check(password_login($admin) instanceof WpStubRedirect, 'Another user\'s cookie must not be accepted');
settings(array('otp_login_trusted_days' => 0));
$_COOKIE['tk_otp_trusted_1'] = $expires . ':' . tk_otp_trusted_mac($admin, $expires);
check(password_login($admin) instanceof WpStubRedirect, 'Trusted devices must be ignored while the feature is off');

// 8. Settings are clamped on save.
$GLOBALS['wp_stub']['is_admin'] = true;
wp_stub_request(array('REQUEST_METHOD' => 'POST'), array(), array('_wpnonce' => 'nonce-tk_otp_save', 'otp_login_enabled' => '1', 'otp_login_roles' => array('Administrator', 'editor', 'editor'),
    'otp_login_expiry_minutes' => '0', 'otp_login_max_attempts' => '50', 'otp_login_resend_cooldown' => '1', 'otp_login_trusted_days' => '9999'));
check(wp_stub_catch('tk_otp_save') instanceof WpStubRedirect, 'Saving OTP settings must redirect');
$saved = $GLOBALS['wp_stub']['options']['tk_options'];
check($saved['otp_login_roles'] === array('administrator', 'editor') && $saved['otp_login_expiry_minutes'] === 1 && $saved['otp_login_max_attempts'] === 10
    && $saved['otp_login_resend_cooldown'] === 15 && $saved['otp_login_trusted_days'] === 365, 'OTP settings must be clamped and roles de-duplicated');

// Authenticator enrollment, RFC 6238 vector (six-digit truncation), one-time use and recovery.
settings();
$secret = '12345678901234567890';
check(tk_totp_code($secret, 1) === '287082' && tk_totp_code($secret, 37037036) === '081804', 'RFC 6238 vectors');
check(tk_totp_base32($secret) === 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', 'Manual setup key');
$cipher = tk_totp_encrypt($secret, 1);
check(tk_totp_decrypt($cipher, 1) === $secret && tk_totp_decrypt($cipher, 2) === '', 'Secret must be bound to the owner');
$old = token_of(password_login($admin));
$codes = tk_totp_issue(1, $cipher);
check(count(array_unique($codes)) === 8 && strpos(serialize(tk_totp_config(1)), $codes[0]) === false, 'Eight one-time codes');
check(terminal(verify($old, last_code())), 'Pre-enrollment email challenge must expire');
$count = count($GLOBALS['otp']['mails']);
$app = token_of(password_login($admin));
check(!empty(challenge($app)['app']) && challenge($app)['hash'] === '', 'App challenge without email fallback');
submit_otp($app, array('tk_otp_action' => 'resend'));
check(count($GLOBALS['otp']['mails']) === $count, 'App login cannot request email');
$code = tk_totp_code($secret, intdiv(time(), 30));
check(verify($app, $code) instanceof WpStubRedirect, 'Valid app login');
check(!tk_totp_verify(1, $code), 'Reject replay of app code');
check(verify(token_of(password_login($admin)), $codes[0]) instanceof WpStubRedirect, 'Recovery login succeeds');
check(!tk_totp_verify(1, $codes[0]), 'Reject used recovery code');
$next = tk_totp_issue(1, $cipher);
check(!tk_totp_verify(1, $codes[1]) && tk_totp_verify(1, $next[1]), 'Rotation invalidates previous recovery set');
tk_totp_delete_user(1);
check(!tk_totp_config(1) && !tk_totp_verify(1, $next[2]), 'Disabling enrollment invalidates remaining codes');

// Exercise the enrollment form handler without a real session or email.
settings();
$GLOBALS['wp_stub']['user']['admin'] = true;
$admin->user_pass = wp_hash_password('fixture');
set_transient(tk_totp_setup_key(1), $cipher, 600);
$form = array('operation' => 'enable', 'tk_current_password' => 'fixture', 'tk_factor_token' => tk_totp_code($secret, intdiv(time(), 30)));
wp_stub_request(array(), array(), $form);
check(wp_stub_catch('tk_totp_manage') instanceof WpStubDie && !tk_totp_config(1), 'Setup needs a valid nonce');
$form['_wpnonce'] = wp_create_nonce('tk_totp_manage');
wp_stub_request(array(), array(), array('tk_current_password' => 'invalid') + $form);
check(wp_stub_catch('tk_totp_manage') instanceof WpStubDie && !tk_totp_config(1), 'Setup needs current password');
// Use a fresh setup key, separate from the replay test above.
$enroll = random_bytes(20);
set_transient(tk_totp_setup_key(1), tk_totp_encrypt($enroll, 1), 600);
$form['tk_factor_token'] = tk_totp_code($enroll, intdiv(time(), 30));
wp_stub_request(array(), array(), $form);
$issued = wp_stub_catch('tk_totp_manage');
check($issued instanceof WpStubDie && $issued->status === 200 && tk_totp_config(1), 'Confirmed enrollment');
preg_match_all('/[A-F0-9]{5}(?:-[A-F0-9]{5}){3}/', $issued->getMessage(), $matches);
check(count($matches[0]) === 8 && !get_transient(tk_totp_setup_key(1)), 'Recovery set displayed once and pending key cleared');
wp_stub_request(array(), array(), array('operation' => 'disable', 'tk_factor_token' => $matches[0][1]) + $form);
check(wp_stub_catch('tk_totp_manage')->status === 200 && !tk_totp_config(1), 'Return to email with recovery code and password');

// 9. API logins cannot complete the OTP form, and the kill switch turns OTP off.
settings();
define('REST_REQUEST', true);
$result = password_login($admin);
check($result instanceof WP_Error && $result->get_error_code() === 'tk_otp_required', 'REST logins with the account password must be refused');
define('TOOLKITS_DISABLE_OTP', true);
check(password_login($admin) === $admin, 'TOOLKITS_DISABLE_OTP must turn OTP off for recovery');

wp_stub_done('who is challenged, hashed codes, per-challenge and per-user limits across resends, lock window, resend cooldown, trusted-device cookies, settings clamps, REST refusal and kill switch');
