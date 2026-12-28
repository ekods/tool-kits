<?php
if (!defined('ABSPATH')) exit;

function tk_hide_login_init() {
    add_action('init', 'tk_hide_login_prepare_request', -1);
    add_action('login_init', 'tk_hide_login_prepare_request', -1);
    add_action('init', 'tk_hide_login_rewrite');
    add_action('login_init', 'tk_hide_login_block_login');
    add_action('login_init', 'tk_login_protect_password', 20);
    add_filter('woocommerce_process_login_errors', 'tk_login_protect_woocommerce');
    add_action('login_form_login', 'tk_login_prepare_browser');
    add_action('login_enqueue_scripts', 'tk_login_username_assets');
    add_action('login_form_tk_check_username', 'tk_login_check_username');
    add_action('admin_head', 'tk_login_admin_transition_guard');
    add_action('admin_init', 'tk_hide_login_block_admin', 1);
    // wp-admin/admin.php calls auth_redirect() before admin_init, which would redirect to the secret slug.
    add_action('init', 'tk_hide_login_block_admin_early', 0);
    // Serve login before page-cache, minify and image buffers process theme HTML.
    add_action('template_redirect', 'tk_hide_login_block', -10);
    add_action('admin_post_tk_hide_login_save', 'tk_hide_login_save');
    add_filter('login_url', 'tk_hide_login_filter_login_url', 10, 3);
    add_filter('logout_url', 'tk_hide_login_filter_logout_url', 10, 2);
    add_filter('lostpassword_url', 'tk_hide_login_filter_lostpassword_url', 10, 2);
    add_filter('register_url', 'tk_hide_login_filter_register_url', 10, 1);
    add_filter('site_url', 'tk_hide_login_filter_site_url', 10, 4);
    add_filter('network_site_url', 'tk_hide_login_filter_network_site_url', 10, 3);
    add_action('login_head', 'tk_hide_login_referrer_meta', 0);
}

/** WordPress opts the admin into cross-document transitions, but the login page does not participate. */
function tk_login_admin_transition_guard(): void {
    if (!wp_style_is('wp-view-transitions-admin') || (!tk_get_option('hide_login_enabled')
        && tk_get_option('login_username_first', 'hidden') !== 'always')) {
        return;
    }

    // Check the admin boundary without embedding the private login URL in dashboard HTML.
    tk_csp_print_inline_script(<<<'JS'
window.addEventListener('pageswap', function (event) {
    const transition = event.viewTransition;
    const destination = event.activation?.entry?.url;
    if (!transition || !destination) return;
    const target = new URL(destination);
    if (target.origin !== location.origin || /\/wp-admin(?:\/|$)/.test(target.pathname)) return;

    // skipTransition rejects this transition's ready promise by design.
    transition.ready.catch(function (error) {
        if (error.name !== 'AbortError') throw error;
    });
    transition.skipTransition();
});
JS
    );
}

function tk_login_username_first_enabled(): bool {
    $mode = tk_get_option('login_username_first', 'hidden');
    $path = (string) wp_parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (tk_get_option('hide_login_enabled')) {
        return $mode !== 'off' && tk_hide_login_is_slug_path($path);
    }
    return $mode === 'always' && tk_hide_login_is_wp_login_path($path);
}

// Logged-out WordPress nonces normally share user ID 0. Scope this action to
// the same random, HTTP-only browser cookie already used by Tool Kits CAPTCHA.
function tk_login_prepare_browser(): void {
    if (tk_login_username_first_enabled()) {
        tk_captcha_browser_cookie();
    }
}

function tk_login_username_nonce_action(): string {
    $browser = $_COOKIE['tk_captcha_browser'] ?? '';
    if (!is_string($browser) || !preg_match('/^[a-f0-9]{64}$/D', $browser)) {
        return '';
    }
    return 'tk_check_username:' . hash_hmac('sha256', $browser, wp_salt('nonce'));
}

function tk_login_identifier_valid($login): bool {
    return is_string($login) && strlen($login) <= 254 && trim($login) !== ''
        && !preg_match('/[\x00-\x1f\x7f]/', $login) && sanitize_user($login) === trim($login);
}

function tk_login_source_blocked(): bool {
    $ip = tk_get_ip();
    return !tk_rate_limit_is_whitelisted($ip)
        && (tk_rate_limit_is_blocked($ip) || get_transient(tk_rate_limit_lock_key()));
}

/** Protect native password submissions before WordPress starts authentication, even without JS. */
function tk_login_protect_password(): void {
    if (!isset($_POST['pwd']) || !tk_login_username_first_enabled()) {
        return;
    }
    $valid = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && tk_login_identifier_valid(tk_post('log'))
        && is_string($_POST['pwd']) && strlen($_POST['pwd']) <= 4096;
    $origin = tk_login_security_origin_allowed() && ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') !== 'cross-site';
    tk_login_step('origin', $origin ? 'passed' : 'failed');
    tk_login_step('username', !$valid ? 'invalid input' : (tk_login_retry_username() !== '' ? 'confirmed' : 'direct'));
    if (defined('TEST_COOKIE') && isset($_POST['testcookie'])) tk_login_step('cookies', empty($_COOKIE[TEST_COOKIE]) ? 'missing' : 'present');
    if (!$valid || !$origin) {
        tk_login_record_denial($valid ? 'origin' : 'input', 403);
        wp_die(__('Login failed.', 'tool-kits'), '', array('response' => 403, 'back_link' => true));
    }
    $blocked = tk_login_source_blocked();
    if ($blocked || !tk_login_take_attempt('password', tk_get_ip(), 8, $slot)) {
        tk_login_step('ip', $blocked ? 'blocked' : 'limited');
        tk_login_record_denial($blocked ? 'ip_lock' : 'password_limit', 429);
        wp_die(__('Too many attempts. Please try again later.', 'tool-kits'), '', array('response' => 429, 'back_link' => true));
    }
    tk_login_step('ip', 'passed');
    $GLOBALS['tk_password_slots'] = array('ip' => $slot);
    // Release only this request's reservations once core accepts the password.
    // CAPTCHA and OTP work independently, after the password step.
    add_filter('authenticate', 'tk_login_finish_password', 25);
    // Core resolves both email and username to the same WP_User before checking its password.
    add_filter('wp_authenticate_user', 'tk_login_limit_account', PHP_INT_MAX);
}

/**
 * WooCommerce's My Account and checkout login call wp_signon() without wp-login.php, so give them the same
 * mandatory ceiling. The IP bucket is shared with wp-login.php, so switching forms gains no attempts.
 */
function tk_login_protect_woocommerce($errors) {
    if (!is_wp_error($errors) || $errors->get_error_code()) {
        return $errors;
    }
    if (tk_login_source_blocked() || !tk_login_take_attempt('password', tk_get_ip(), 8, $slot)) {
        tk_login_record_denial('woocommerce_password_limit', 429);
        $errors->add('tk_rate_limited', __('Too many attempts. Please try again later.', 'tool-kits'));
        return $errors;
    }
    $GLOBALS['tk_password_slots'] = array('ip' => $slot);
    add_filter('authenticate', 'tk_login_finish_password', 25);
    add_filter('wp_authenticate_user', 'tk_login_limit_account', PHP_INT_MAX);
    // WooCommerce prints core's messages, which say whether the account exists. After the rate limiter (30) and CAPTCHA (40).
    if ((int) tk_get_option('security_login_error_obfuscation_enabled', 1) === 1) {
        add_filter('authenticate', 'tk_login_woocommerce_generic_error', 99);
    }
    return $errors;
}

function tk_login_woocommerce_generic_error($user) {
    remove_filter('authenticate', 'tk_login_woocommerce_generic_error', 99);
    if (is_wp_error($user) && tk_login_credential_error((string) $user->get_error_code())) {
        return new WP_Error('authentication_failed', __('Incorrect username or password.', 'tool-kits'));
    }
    return $user;
}

function tk_login_limit_account($user) {
    if (!$user instanceof WP_User) return $user;
    if (!tk_login_take_attempt('account', (string) $user->ID, 5, $slot)) {
        tk_login_step('account', 'limited');
        return new WP_Error('tk_rate_limited', __('Login failed.', 'tool-kits'));
    }
    tk_login_step('account', 'passed');
    $GLOBALS['tk_password_slots'][$user->ID] = $slot;
    return $user;
}

function tk_login_finish_password($user) {
    $slots = $GLOBALS['tk_password_slots'] ?? array();
    unset($GLOBALS['tk_password_slots']);
    remove_filter('wp_authenticate_user', 'tk_login_limit_account', PHP_INT_MAX);
    remove_filter('authenticate', 'tk_login_finish_password', 25);
    if ($user instanceof WP_User && isset($slots[$user->ID])) {
        tk_login_step('auth', 'passed');
        delete_option($slots[$user->ID]);
        if (isset($slots['ip'])) delete_option($slots['ip']);
    }
    return $user;
}

// This nonce only restores the password step after an unsuccessful native POST.
// It never authorizes a login or replaces any of the password checks.
function tk_login_retry_action(string $login): string {
    return tk_login_username_nonce_action() . ':retry:' . hash('sha256', trim($login));
}

function tk_login_retry_username(): string {
    $login = tk_post('log');
    $proof = tk_post('tk_login_retry');
    if (!isset($_POST['pwd']) || !tk_login_identifier_valid($login) || !is_string($proof)
        || $proof === '' || tk_login_username_nonce_action() === '') {
        return '';
    }
    return wp_verify_nonce($proof, tk_login_retry_action($login)) ? trim($login) : '';
}

function tk_login_username_assets(): void {
    global $action;
    if ($action !== 'login' || !tk_login_username_first_enabled()) {
        return;
    }

    // Core's delayed autofocus can clear a password already filled on retry.
    add_filter('enable_login_autofocus', '__return_false');
    $retry = tk_login_retry_username();
    // Load in the head so the password is hidden before the form is painted.
    wp_enqueue_script('tk-login-username', TK_URL . 'assets/js/login-username.js', array(), tk_asset_version('assets/js/login-username.js'), false);
    $indonesian = substr(determine_locale(), 0, 2) === 'id';
    wp_localize_script('tk-login-username', 'tkLoginUsername', array(
        'nonce' => wp_create_nonce(tk_login_username_nonce_action()),
        'retryLogin' => $retry,
        'retryProof' => $retry !== '' ? wp_create_nonce(tk_login_retry_action($retry)) : '',
        'showPassword' => __('Show password'),
        'hidePassword' => __('Hide password'),
        'next' => $indonesian ? 'Lanjutkan' : __('Continue', 'tool-kits'),
        'checking' => $indonesian ? 'Memeriksa…' : __('Checking…', 'tool-kits'),
        'invalid' => $indonesian ? 'Periksa kembali username atau email Anda.' : __('Check your username or email address and try again.', 'tool-kits'),
        'limited' => $indonesian ? 'Terlalu banyak percobaan. Coba lagi nanti.' : __('Too many attempts. Please try again later.', 'tool-kits'),
        'error' => $indonesian ? 'Gagal memeriksa akun. Muat ulang halaman dan coba lagi.' : __('Could not check your account. Reload the page and try again.', 'tool-kits'),
    ));
    tk_csp_print_inline_style('
        .tk-username-step #loginform .user-pass-wrap,
        .tk-username-step #loginform .tk-captcha-field,
        .tk-username-step #loginform .forgetmenot { display: none !important; }
        #loginform .tk-username-error:not(:empty) { margin: 0 0 16px; padding-inline-start: 10px; border-inline-start: 4px solid #d63638; }
    ');
}

/** Only check the identifier. WordPress handles the subsequent password POST normally. */
function tk_login_check_username(): void {
    $nonce = $_SERVER['HTTP_X_TK_LOGIN_NONCE'] ?? '';
    $action = tk_login_username_nonce_action();
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !tk_login_username_first_enabled()
        || ($_POST['action'] ?? '') !== 'tk_check_username' || isset($_POST['pwd'])
        || ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin') !== 'same-origin'
        || $action === '' || !is_string($nonce) || !wp_verify_nonce($nonce, $action)
        || !tk_login_security_origin_allowed()) {
        tk_login_record_denial('username_request', 403);
        wp_send_json_error(null, 403);
    }

    if (tk_login_source_blocked() || tk_form_guard_rate_limit_exceeded('login_username')
        || !tk_login_take_attempt('username', tk_get_ip(), 8)) {
        tk_login_record_denial('username_limit', 429);
        wp_send_json_error(null, 429);
    }

    $login = tk_post('log');
    $login = tk_login_identifier_valid($login) ? trim($login) : '';
    // Every well-formed identifier proceeds to the password step, so this endpoint cannot list accounts.
    // An unknown account then fails with the same generic error as a wrong password.
    $result = array('valid' => $login !== '');
    if ($login !== '') {
        $result['retryProof'] = wp_create_nonce(tk_login_retry_action($login));
    }
    wp_send_json_success($result);
}

// When login requires an origin header, no-referrer can make a same-origin
// form POST send Origin: null. strict-origin still omits the private path and query.
function tk_hide_login_referrer_policy(): string {
    return (int) tk_get_option('security_login_origin_require_header', 0) === 1
        ? 'strict-origin' : 'no-referrer';
}

function tk_hide_login_admin_paths(): array {
    $base = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
    // WordPress core may live in a different directory from the public site.
    return array($base . '/admin', $base . '/wp-admin', rtrim((string) wp_parse_url(admin_url(), PHP_URL_PATH), '/'));
}

function tk_hide_login_prepare_request(): void {
    if (!tk_get_option('hide_login_enabled')) return;
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $private_login = tk_hide_login_is_slug_path($path);
    if (!is_user_logged_in()) {
        // Core's /login and /login.php shorthand redirects otherwise disclose the custom slug.
        remove_action('template_redirect', 'wp_redirect_admin_locations', 1000);
        // Handle visits before the /admin honey trap and core auth_redirect(). Keep POST lockouts intact.
        if (!$private_login && in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true)
            && in_array(basename($path), array('admin', 'wp-admin'), true)
            && in_array(rtrim($path, '/'), tk_hide_login_admin_paths(), true)) {
            tk_hide_login_deny_direct_request('direct_wp_admin_blocked', true);
        }
    }
    if (!$private_login) return;
    if (!defined('DONOTCACHEPAGE')) { define('DONOTCACHEPAGE', true); }
    if (!headers_sent()) {
        nocache_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: ' . tk_hide_login_referrer_policy());
    }
}

function tk_hide_login_referrer_meta(): void {
    if (!tk_get_option('hide_login_enabled')) return;
    remove_action('login_head', 'wp_strict_cross_origin_referrer');
    echo '<meta name="referrer" content="' . tk_hide_login_referrer_policy() . '" />' . "\n";
}

function tk_hide_login_private_context(): bool {
    $path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    return tk_hide_login_is_slug_path($path)
        || (is_user_logged_in() && (current_user_can('manage_options') || current_user_can('edit_posts')));
}

function tk_hide_login_public_customer_request($url): bool {
    return tk_get_option('hide_login_enabled') && !tk_hide_login_private_context()
        && tk_hide_login_url_has_wp_login($url)
        && function_exists('wc_get_page_id') && function_exists('wc_get_page_permalink')
        && wc_get_page_id('myaccount') > 0;
}

function tk_hide_login_slug() {
    return tk_sanitize_slug(tk_get_option('hide_login_slug', 'secure-login'));
}

function tk_hide_login_slug_path() {
    $slug = tk_hide_login_slug();
    if ($slug === '') {
        return array();
    }
    $paths = array('/' . trim($slug, '/') . '/');
    $base = wp_parse_url(home_url('/'), PHP_URL_PATH);
    if (!empty($base) && $base !== '/') {
        $paths[] = rtrim($base, '/') . '/' . trim($slug, '/') . '/';
    }
    return array_values(array_unique($paths));
}

function tk_hide_login_normalize_path($path) {
    if ($path === '') {
        return '';
    }
    return rtrim($path, '/') . '/';
}

function tk_hide_login_is_slug_path($path) {
    $paths = tk_hide_login_slug_path();
    if (empty($paths)) {
        return false;
    }
    $normalized = tk_hide_login_normalize_path($path);
    return in_array($normalized, $paths, true);
}

function tk_hide_login_is_wp_login_path($path) {
    if ($path === '') {
        return false;
    }
    $normalized = strtolower((string) $path);
    return basename($normalized) === 'wp-login.php';
}

/**
 * The password form of protected posts posts to wp-login.php?action=postpass. It only sets the post-password cookie,
 * so it may pass without revealing the private login slug in public HTML.
 */
function tk_hide_login_is_postpass_request(): bool {
    return isset($_SERVER['REQUEST_METHOD']) && strtoupper((string) $_SERVER['REQUEST_METHOD']) === 'POST'
        && isset($_GET['action']) && $_GET['action'] === 'postpass';
}

function tk_hide_login_custom_url() {
    $slug = tk_hide_login_slug();
    if ($slug === '') {
        return home_url('/wp-login.php');
    }
    return home_url('/' . trim($slug, '/') . '/');
}

function tk_hide_login_swap_url_base($url) {
    if (!tk_get_option('hide_login_enabled') || !tk_hide_login_private_context() || !tk_hide_login_url_has_wp_login($url)) {
        return $url;
    }
    $custom = tk_hide_login_custom_url();
    $target_parts = wp_parse_url($custom);
    $parts = wp_parse_url($url);
    if (empty($target_parts) || empty($parts)) {
        return $url;
    }

    $new = $target_parts['scheme'] . '://' . $target_parts['host'];
    if (!empty($target_parts['port'])) {
        $new .= ':' . $target_parts['port'];
    }
    $new .= $target_parts['path'] ?? '/';
    if (!empty($parts['query'])) {
        $new .= '?' . $parts['query'];
    }
    if (!empty($parts['fragment'])) {
        $new .= '#' . $parts['fragment'];
    }
    return $new;
}

function tk_hide_login_url_has_wp_login($url) {
    $path = wp_parse_url((string) $url, PHP_URL_PATH);
    return is_string($path) && tk_hide_login_is_wp_login_path($path);
}

function tk_hide_login_filter_login_url($login_url, $redirect, $force_reauth) {
    if (tk_hide_login_public_customer_request($login_url)) {
        return wc_get_page_permalink('myaccount');
    }
    return tk_hide_login_swap_url_base($login_url);
}

function tk_hide_login_filter_logout_url($logout_url, $redirect) {
    if (tk_hide_login_public_customer_request($logout_url) && function_exists('wc_get_account_endpoint_url')
        && get_option('woocommerce_logout_endpoint', 'customer-logout') !== '') {
        return wc_get_account_endpoint_url('customer-logout');
    }
    return tk_hide_login_swap_url_base($logout_url);
}

function tk_hide_login_filter_lostpassword_url($lostpassword_url, $redirect) {
    if (tk_hide_login_public_customer_request($lostpassword_url) && function_exists('wc_lostpassword_url')) {
        return wc_lostpassword_url($lostpassword_url);
    }
    return tk_hide_login_swap_url_base($lostpassword_url);
}

function tk_hide_login_filter_register_url($register_url) {
    return tk_hide_login_filter_login_url($register_url, '', false);
}

function tk_hide_login_filter_site_url($url, $path = '', $scheme = null, $blog_id = null) {
    if (!tk_get_option('hide_login_enabled')) {
        return $url;
    }
    if (!tk_hide_login_url_has_wp_login($url)) {
        return $url;
    }
    return tk_hide_login_swap_url_base($url);
}

function tk_hide_login_filter_network_site_url($url, $path = '', $scheme = null) {
    return tk_hide_login_filter_site_url($url, $path, $scheme, null);
}

function tk_hide_login_rewrite() {
    if (!tk_get_option('hide_login_enabled')) return;

    $slug = tk_hide_login_slug();
    add_rewrite_rule("^{$slug}/?$", 'wp-login.php', 'top');
}

function tk_hide_login_block() {
    if (!tk_get_option('hide_login_enabled')) return;

    $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($path === '') {
        return;
    }
    $path = strtok($path, '?');
    if (tk_hide_login_is_slug_path($path)) {
        // Without the server rewrite (e.g. nginx) WordPress has already answered this URL as a 404, and
        // wp-login.php, required inside a function, would keep its top-level variables local although
        // login_header() and login_footer() read them as globals.
        global $error, $interim_login, $action, $user_login;
        status_header(200);
        require_once ABSPATH . 'wp-login.php';
        exit;
    }

    if (tk_hide_login_is_wp_login_path($path)) {
        if (empty(tk_hide_login_slug_path()) || tk_hide_login_is_postpass_request()) {
            return;
        }
        tk_hide_login_deny_direct_request();
    }

    // Whole path segments only: a prefix match also sent pages such as /admissions to the home page.
    $is_admin_area = preg_match('#^/(wp-admin|admin)(/|$)#', $path) === 1;
    if (!$is_admin_area) {
        return;
    }
    if (is_user_logged_in()) {
        return;
    }
    if (strpos($path, '/wp-admin/admin-ajax.php') === 0 || strpos($path, '/wp-admin/admin-post.php') === 0) {
        return;
    }
    tk_hide_login_deny_direct_request('direct_wp_admin_blocked');
}

function tk_hide_login_block_login() {
    if (!tk_get_option('hide_login_enabled')) return;
    $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($path === '') {
        return;
    }
    $path = strtok($path, '?');
    if (tk_hide_login_is_slug_path($path) || tk_hide_login_is_postpass_request()) {
        return;
    }
    // WooCommerce may fall back to the signed core logout URL when its logout endpoint is disabled.
    if (is_user_logged_in() && ($_REQUEST['action'] ?? '') === 'logout'
        && isset($_REQUEST['_wpnonce']) && is_string($_REQUEST['_wpnonce'])
        && wp_verify_nonce(wp_unslash($_REQUEST['_wpnonce']), 'log-out')) {
        return;
    }
    tk_hide_login_deny_direct_request();
}

function tk_hide_login_deny_direct_request(string $reason = 'direct_wp_login_blocked', bool $redirect_home = false) {
    if (function_exists('tk_security_events_record')) {
        tk_security_events_record(array(
            'event_type' => 'blocked',
            'category' => 'brute_force',
            'ip' => function_exists('tk_get_ip') ? tk_get_ip() : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '',
            'reason' => $reason,
            'request_method' => isset($_SERVER['REQUEST_METHOD']) ? (string) $_SERVER['REQUEST_METHOD'] : '',
            'request_uri' => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
            'username' => isset($_POST['log']) ? (string) wp_unslash($_POST['log']) : '',
        ));
    }
    if (!headers_sent()) {
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        if ($redirect_home && wp_safe_redirect(home_url('/'), 302)) {
            exit;
        }
        header('Content-Type: text/plain; charset=UTF-8');
    }
    status_header(404);
    echo 'Not found.';
    exit;
}

function tk_hide_login_block_admin() {
    if (!tk_get_option('hide_login_enabled')) return;
    if (is_user_logged_in()) {
        return;
    }
    $path = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    if ($path === '') {
        return;
    }
    $path = strtok($path, '?');
    if (in_array(basename((string) $path), array('admin-ajax.php', 'admin-post.php'), true)) {
        return;
    }
    tk_hide_login_deny_direct_request('direct_wp_admin_blocked');
}

function tk_hide_login_block_admin_early() {
    if (is_admin() && !(function_exists('wp_doing_ajax') && wp_doing_ajax())) {
        tk_hide_login_block_admin();
    }
}

function tk_hide_login_flush_rewrite($enable = true) {
    $slug = tk_hide_login_slug();
    if ($slug !== '') {
        if ($enable) {
            add_rewrite_rule("^{$slug}/?$", 'wp-login.php', 'top');
        } else {
            global $wp_rewrite;
            unset($wp_rewrite->non_wp_rules["^{$slug}/?$"]);
        }
    }
    flush_rewrite_rules();
}

function tk_hide_login_save() {
    tk_require_admin_post('tk_hide_login_save');

    $old_enabled = (int) tk_get_option('hide_login_enabled', 0);
    $old_slug = tk_hide_login_slug();
    $new_enabled = !empty($_POST['enabled']) ? 1 : 0;
    $slug = isset($_POST['slug']) ? (string) wp_unslash($_POST['slug']) : '';
    $new_slug = tk_sanitize_slug($slug);

    $settings = array('hide_login_enabled' => $new_enabled, 'hide_login_slug' => $new_slug);
    $mode = tk_post('login_username_first');
    if (in_array($mode, array('hidden', 'always', 'off'), true)) {
        $settings['login_username_first'] = $mode;
    }
    tk_update_options($settings);

    // The rule registered on init still carries the previous slug; swap it before regenerating the rules.
    // add_rewrite_rule() keeps rules whose target is not index.php (here wp-login.php) in non_wp_rules.
    global $wp_rewrite;
    if ($old_slug !== '' && isset($wp_rewrite->non_wp_rules)) {
        unset($wp_rewrite->non_wp_rules["^{$old_slug}/?$"]);
    }
    tk_hide_login_flush_rewrite($new_enabled === 1);

    $settings_url = add_query_arg(array('page' => 'tool-kits-security-hide-login', 'tk_saved' => 1), admin_url('admin.php'));

    if ($old_enabled !== $new_enabled || $old_slug !== $new_slug) {
        tk_invalidate_all_user_sessions();
        // The current admin is logged out too, so send them straight to the login URL.
        $login_url = ($new_enabled === 1 && $new_slug !== '') ? tk_hide_login_custom_url() : home_url('/wp-login.php');
        wp_redirect(add_query_arg(array('redirect_to' => rawurlencode($settings_url)), $login_url));
        exit;
    }

    wp_redirect($settings_url);
    exit;
}

function tk_render_hide_login_page() {
    if (!tk_is_admin_user()) return;
    ?>
    <div class="wrap tk-wrap">
        <?php tk_render_header_branding(); ?>
        <?php tk_render_page_hero('Hide Login', 'Move the default WordPress login URL behind a custom slug.', 'dashicons-hidden'); ?>
        <?php if (isset($_GET['tk_saved']) && sanitize_key((string) $_GET['tk_saved']) === '1') : ?>
            <?php tk_notice('Settings saved.', 'success'); ?>
        <?php endif; ?>
        <?php tk_render_hide_login_panel(); ?>
    </div>
    <?php
}

function tk_render_hide_login_panel() {
    if (!tk_is_admin_user()) return;

    $enabled = (int) tk_get_option('hide_login_enabled', 0);
    $slug = tk_get_option('hide_login_slug', 'secure-login');
    $mode = tk_get_option('login_username_first', 'hidden');

    ?>
    <div class="tk-card">
        <h2>Hide Login</h2>
        <p>This module replaces the login URL with a custom slug and blocks direct hits to <code>wp-login.php</code>. Visitors who are signed out go to the homepage when they visit <code>/admin</code> or <code>/wp-admin</code>.</p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php tk_nonce_field('tk_hide_login_save'); ?>
            <input type="hidden" name="action" value="tk_hide_login_save">
            <input type="hidden" name="tk_tab" value="hide-login">
            <label><input type="checkbox" name="enabled" value="1" <?php checked(1, $enabled); ?>> Enable Hide Login</label>
            <p>
                <label for="tk-hide-login-slug"><strong>Custom slug</strong></label><br>
                <input id="tk-hide-login-slug" type="text" name="slug" value="<?php echo esc_attr($slug); ?>" class="regular-text" aria-describedby="tk-hide-login-help">
            </p>
            <p class="description" id="tk-hide-login-help">Use a long, unique slug and keep it private. Avoid common names such as secure-login. WooCommerce customer login remains on My Account.</p>
            <p class="description">Current login URL <code><?php echo esc_html($enabled ? tk_hide_login_custom_url() : site_url('wp-login.php')); ?></code></p>
            <p>
                <label for="tk-login-username-first"><strong>Check username before showing the password</strong></label><br>
                <select id="tk-login-username-first" name="login_username_first" aria-describedby="tk-login-username-help">
                    <option value="hidden" <?php selected($mode, 'hidden'); ?>>Custom login URL only</option>
                    <option value="always" <?php selected($mode, 'always'); ?>>Custom URL and wp-login.php</option>
                    <option value="off" <?php selected($mode, 'off'); ?>>Off</option>
                </select>
            </p>
            <p class="description" id="tk-login-username-help">Hide Login still blocks direct access to wp-login.php when enabled. Anyone with the login URL can tell whether a username or email is registered. The username step requires JavaScript.</p>
            <p class="description">When this step is enabled, each fixed 5-minute window allows up to 8 username checks and 8 password submissions per IP, with up to 5 password checks per account across IPs. Successful attempts count too. Password limits also apply without JavaScript. Other login protections can apply stricter limits.</p>
            <p><button class="button button-primary">Save</button></p>
        </form>
    </div>
    <?php
}
