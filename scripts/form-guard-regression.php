<?php
// Form Guard: which POSTs count as public forms (server callbacks, wp-admin and cron are skipped), suspicious user
// agents, the per-IP/per-context rate limit, blocked IPs, randomized frontend submissions, and the comment checks
// (honeypot, signed render timestamp with no write per render, moderator replies).
// request-trust covers the REST/Store API/wc-ajax/CF7 scope cases.
$GLOBALS['heartbeat_recheck'] = false;
function tk_heartbeat_recheck_is_authenticated_request() { return $GLOBALS['heartbeat_recheck']; }
function wp_salt($scheme = 'auth') { return 'test-salt-' . $scheme; }
function is_email($email) { return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false; }
function rest_get_url_prefix() { return 'wp-json'; }
$GLOBALS['captcha'] = array('present' => true, 'valid' => true);
function tk_captcha_validate_request() { return $GLOBALS['captcha']; }
function tk_captcha_render_markup() { return '<div class="tk-captcha"></div>'; }
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-rate-limit.php';
require dirname(__DIR__) . '/includes/antispam-contact.php';
require dirname(__DIR__) . '/includes/security-form-guard.php';

const BROWSER = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

function guard_settings(array $settings = array()): void {
    $GLOBALS['wp_stub']['options'] = array('tk_options' => $settings);
    $GLOBALS['wp_stub']['transients'] = array();
    $GLOBALS['wp_stub']['transient_ttl'] = array();
    $GLOBALS['wp_stub']['user'] = array('logged_in' => false, 'admin' => false, 'caps' => array());
    $GLOBALS['wp_stub']['is_admin'] = false;
    $GLOBALS['wp_stub']['doing'] = array('ajax' => false, 'cron' => false);
}

function form_post(string $uri, array $post, array $server = array(), array $get = array()): void {
    wp_stub_request($server + array('REQUEST_METHOD' => 'POST', 'REQUEST_URI' => $uri, 'HTTP_USER_AGENT' => BROWSER, 'REMOTE_ADDR' => '203.0.113.9'), $get, $post);
}

/** Runs the init guard for one request; returns the HTTP status it ended with (0 = request passed). */
function guard_status(string $uri = '/contact/', array $post = array('your-name' => 'Jane Doe'), array $server = array(), array $get = array()): int {
    form_post($uri, $post, $server, $get);
    $result = wp_stub_catch('tk_form_guard_bootstrap');
    return $result instanceof WpStubDie ? $result->status : 0;
}

function comment_status(array $post): int {
    form_post('/wp-comments-post.php', $post + array('comment_post_ID' => '5', 'comment' => 'Nice article, thank you.'));
    $result = wp_stub_catch(static function () { tk_form_guard_validate_comment(array('comment_content' => 'x')); });
    return $result instanceof WpStubDie ? $result->status : 0;
}

// 1. Which POSTs are public form posts.
guard_settings();
$scope = array(
    array('/contact/', array(), array('REQUEST_METHOD' => 'GET'), false, 'GET requests'),
    array('/contact/', array(), array(), true, 'Frontend form POSTs'),
    array('/wp-login.php', array(), array(), true, 'Login POSTs'),
    array('/?wc-api=WC_Gateway_Paypal', array('wc-api' => 'WC_Gateway_Paypal'), array('HTTP_USER_AGENT' => 'PayPal IPN ( https://www.paypal.com/ipn )'), false, 'Payment gateway callbacks (?wc-api=)'),
    array('/wp-cron.php?doing_wp_cron=1.2', array(), array('HTTP_USER_AGENT' => 'WordPress/6.6; https://site.example'), false, 'The WP-Cron loopback'),
    array('/blog/wp-cron.php', array(), array(), false, 'WP-Cron in a subdirectory install'),
);
foreach ($scope as list($uri, $get, $server, $expected, $label)) {
    form_post($uri, array('a' => 'b'), $server, $get);
    check(tk_form_guard_is_public_post() === $expected, "$label must " . ($expected ? '' : 'not ') . 'be treated as public form posts');
}
form_post('/wp-admin/post.php', array('post_title' => 'x'));
$GLOBALS['wp_stub']['is_admin'] = true;
$GLOBALS['wp_stub']['user']['logged_in'] = true;
check(!tk_form_guard_is_public_post(), 'Logged-in wp-admin form posts must be skipped');
$GLOBALS['wp_stub']['user']['logged_in'] = false;
check(tk_form_guard_is_public_post(), 'Anonymous wp-admin posts must stay guarded');
$GLOBALS['wp_stub']['doing']['ajax'] = true;
$GLOBALS['wp_stub']['user']['logged_in'] = true;
check(!tk_form_guard_is_public_post(), 'Logged-in admin-ajax requests must not count as public form posts');
guard_settings();
$GLOBALS['heartbeat_recheck'] = true;
form_post('/wp-json/tool-kits/v1/recheck', array());
check(!tk_form_guard_is_public_post(), 'Authenticated heartbeat recheck callbacks must be skipped');
$GLOBALS['heartbeat_recheck'] = false;
form_post('/wp-comments-post.php', array('comment_post_ID' => '1', 'comment' => 'x'));
check(tk_form_guard_request_context() === 'comment' && tk_form_guard_is_public_post(), 'Comment POSTs must be guarded as comments');

// 2. User agents.
guard_settings();
check(guard_status() === 0, 'A normal browser POST must pass');
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => '')) === 403, 'An empty user agent must be blocked');
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'curl/8.4.0')) === 403 && guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'Python-Requests/2.31')) === 403, 'Scripted clients must be blocked, case-insensitively');
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'curl/8.4.0', 'REQUEST_METHOD' => 'GET')) === 0, 'GET requests from scripted clients must not be blocked');
guard_settings(array('form_guard_block_empty_ua' => 0, 'form_guard_blocked_user_agents' => "  \nEvilBot"));
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => '')) === 0, 'Empty user agents must pass when that check is off');
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'curl/8.4.0')) === 0 && guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'evilbot/1')) === 403, 'A custom user-agent list must replace the default one');
guard_settings();
$GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => true, 'caps' => array());
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => 'curl/8.4.0')) === 0, 'Administrators must never be blocked');
guard_settings(array('form_guard_enabled' => 0));
check(guard_status('/contact/', array('a' => 'b'), array('HTTP_USER_AGENT' => '')) === 0, 'A disabled Form Guard must do nothing');

// 3. Rate limit per IP and context.
guard_settings(array('form_guard_post_max_attempts' => 3, 'form_guard_post_window_minutes' => 7));
check(guard_status() === 0 && guard_status() === 0 && guard_status() === 0, 'POSTs up to the limit must pass');
check(guard_status() === 429, 'The POST after the limit must get 429');
check(guard_status('/wp-login.php', array('log' => 'a', 'pwd' => 'b')) === 0, 'Each context must have its own counter');
check(guard_status('/contact/', array('a' => 'b'), array('REMOTE_ADDR' => '203.0.113.10')) === 0, 'Each IP must have its own counter');
form_post('/contact/', array());
check($GLOBALS['wp_stub']['transient_ttl'][tk_form_guard_post_rate_key('frontend')] === 7 * 60, 'The counter must expire with the configured window');
guard_settings(array('rate_limit_enabled' => 1));
update_option('tk_rate_limit_blocked_ips', array('203.0.113.9' => time()));
check(guard_status() === 429, 'An IP blocked by the login protection must be refused on public forms');
guard_settings(array('rate_limit_enabled' => 0));
update_option('tk_rate_limit_blocked_ips', array('203.0.113.9' => time()));
check(guard_status() === 0, 'The block list must only apply while the rate limiter is on');

// 4. Randomized frontend submissions.
$random = array('your-name' => 'XkqZpTrvLmWbQd', 'your-message' => 'PqXzRtLmVbNwKjHsDfGh');
$human = array('your-name' => 'Jane Doe', 'your-message' => 'Hello, I would like a quote for 20 units.');
check(tk_antispam_detect_random_submission_reason($random) !== '' && tk_antispam_detect_random_submission_reason($human) === '', 'Sanity: the sample values must be classified as random and human');
guard_settings();
check(guard_status('/contact/', $random) === 403, 'A randomized frontend submission must be blocked');
check(guard_status('/contact/', $human) === 0, 'A normal frontend submission must pass');
check(guard_status('/contact/', $random + array('_wpnonce' => 'x')) === 403 && guard_status('/contact/', array('_wp_http_referer' => 'XkqZpTrvLmWbQd') + $human) === 0, 'WordPress internal fields must not be scored');
check(guard_status('/wp-login.php', array('log' => 'XkqZpTrvLmWbQd', 'pwd' => 'PqXzRtLmVbNwKjHsDfGh')) === 0, 'Login POSTs must not be scored as random submissions');

// 5. Comments: render writes nothing, honeypot, signed timestamp, moderator replies, CAPTCHA.
guard_settings();
$GLOBALS['wp_stub']['writes'] = array();
ob_start();
tk_form_guard_render_comment_fields();
$html = ob_get_clean();
check(preg_match('/name="tk_comment_ts" value="([^"]+)"/', $html, $match) === 1 && strpos($html, 'name="tk_comment_hp"') !== false, 'The comment form must get the honeypot and a timestamp');
check($GLOBALS['wp_stub']['writes'] === array() && $GLOBALS['wp_stub']['transients'] === array(), 'Rendering the comment form must not write to the database');
check(tk_antispam_form_ts_verify($match[1], 'comment') === (int) explode('.', $match[1])[0] && tk_antispam_form_ts_verify($match[1], 'cf7') === 0, 'The timestamp must be signed for the comment scope only');
$old = (time() - 30) . '.' . hash_hmac('sha256', 'comment|' . (time() - 30), wp_salt('nonce'));
check(comment_status(array('tk_comment_ts' => $match[1])) === 403, 'A comment sent right after the form was rendered must be blocked');
check(comment_status(array('tk_comment_ts' => $old)) === 0, 'A comment sent 30 seconds after rendering must pass');
check(comment_status(array('tk_comment_ts' => $old, 'tk_comment_hp' => 'http://spam.example')) === 403, 'A filled honeypot must be blocked');
$forged_recent = time() . '.' . hash_hmac('sha256', 'comment|' . (time() - 30), wp_salt('nonce'));
check(tk_antispam_form_ts_verify($forged_recent, 'comment') === 0, 'A timestamp whose signature does not match must not verify');
guard_settings(array('form_guard_comment_min_seconds' => 0));
check(comment_status(array('tk_comment_ts' => $match[1])) === 0, 'A minimum of 0 seconds must allow instant comments');
guard_settings(array('captcha_enabled' => 1, 'captcha_on_comments' => 1));
$GLOBALS['captcha'] = array('present' => false, 'valid' => false);
check(comment_status(array('tk_comment_ts' => $old)) === 403, 'A missing comment CAPTCHA must be blocked');
$GLOBALS['captcha'] = array('present' => true, 'valid' => false);
check(comment_status(array('tk_comment_ts' => $old)) === 403, 'A wrong comment CAPTCHA must be blocked');
$GLOBALS['captcha'] = array('present' => true, 'valid' => true);
check(comment_status(array('tk_comment_ts' => $old)) === 0, 'A solved comment CAPTCHA must pass');
$GLOBALS['captcha'] = array('present' => false, 'valid' => false);
$GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => false, 'caps' => array('moderate_comments' => true));
check(comment_status(array('tk_comment_hp' => 'x')) === 0, 'Moderator replies from the dashboard must skip the comment checks');
$GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => false, 'caps' => array());
check(comment_status(array()) === 403, 'Logged-in non-moderators must still pass the comment checks');
define('REST_REQUEST', true);
check(comment_status(array()) === 0, 'Authenticated REST comments must skip the form-only checks');
$GLOBALS['wp_stub']['user']['logged_in'] = false;
check(comment_status(array('tk_comment_hp' => 'x')) === 403, 'Anonymous REST comments must stay guarded');

wp_stub_done('public-post scope (gateway callbacks, cron, wp-admin, heartbeat), user-agent rules, per-IP/context rate limit, blocked IPs, random submissions, comment honeypot/signed timestamp/CAPTCHA, moderator and REST replies');
