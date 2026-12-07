<?php
// Shared in-memory WordPress stubs for stub-based regression scripts (TEST_PLAN.md, phase 0).
// No network, no database. Define a function before requiring this file to override its stub.
//
// State lives in $GLOBALS['wp_stub']: options, transients (+ transient_ttl in seconds), cron, hooks, writes (option name per update_option call),
// user (logged_in, admin, caps, optional id and roles), doing (ajax, cron), is_admin (true for wp-admin and admin-post requests). wp_die() throws WpStubDie and wp_safe_redirect()/wp_redirect() throw
// WpStubRedirect, so a handler that ends in exit can be asserted with wp_stub_catch(). $wpdb is a WpStubDb.

if (!defined('ABSPATH')) {
    define('ABSPATH', sys_get_temp_dir() . '/tk-wp-stub-' . getmypid() . '/');
}
if (!defined('HOUR_IN_SECONDS')) { define('HOUR_IN_SECONDS', 3600); }
if (!defined('DAY_IN_SECONDS')) { define('DAY_IN_SECONDS', 86400); }
if (!defined('MINUTE_IN_SECONDS')) { define('MINUTE_IN_SECONDS', 60); }

set_error_handler(static function ($level, $message, $file = '', $line = 0) {
    if (!(error_reporting() & $level)) {
        return false;
    }
    throw new RuntimeException('PHP warning: ' . $message . ' in ' . $file . ':' . $line);
});

class WpStubDie extends RuntimeException {
    public $status;
    public function __construct($message = '', $status = 0) { parent::__construct((string) $message); $this->status = (int) $status; }
}
class WpStubRedirect extends RuntimeException {
    public $location;
    public function __construct($location) { parent::__construct('Redirect to ' . $location); $this->location = (string) $location; }
}

/**
 * Programmable $wpdb: every query is logged in $queries and answered by $answer(method, sql), which defaults to
 * "every table exists, no rows". insert/update/delete are recorded in $inserts/$updates/$deletes per table.
 */
class WpStubDb {
    public $prefix = 'wp_';
    public $users = 'wp_users';
    public $usermeta = 'wp_usermeta';
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $comments = 'wp_comments';
    public $links = 'wp_links';
    public $options = 'wp_options';
    public $queries = array();
    public $inserts = array();
    public $updates = array();
    public $deletes = array();
    public $insert_id = 0;
    public $last_error = '';
    public $answer;
    public function __construct() {
        $this->answer = static function (string $method, string $sql) {
            return $method === 'get_var' && preg_match("/^SHOW TABLES LIKE '([^']*)'/", $sql, $m) ? $m[1] : null;
        };
    }
    public function prepare($sql, ...$args) {
        $args = isset($args[0]) && is_array($args[0]) ? $args[0] : $args;
        return preg_replace_callback('/%[sdf]/', static function ($m) use (&$args) {
            $value = array_shift($args);
            return $m[0] === '%s' ? "'" . addslashes((string) $value) . "'" : ($m[0] === '%d' ? (string) (int) $value : (string) (float) $value);
        }, $sql);
    }
    public function esc_like($text) { return addcslashes((string) $text, '_%\\'); }
    public function get_charset_collate() { return 'DEFAULT CHARSET=utf8mb4'; }
    private function run(string $method, string $sql) { $this->queries[] = $sql; return ($this->answer)($method, $sql); }
    public function get_var($sql) { return $this->run('get_var', (string) $sql); }
    public function get_row($sql, $output = OBJECT) { return $this->run('get_row', (string) $sql); }
    public function get_col($sql) { return (array) $this->run('get_col', (string) $sql); }
    public function get_results($sql, $output = OBJECT) { return (array) $this->run('get_results', (string) $sql); }
    public function query($sql) { $result = $this->run('query', (string) $sql); return $result === null ? 0 : $result; }
    public function insert($table, $data, $format = null) { $this->inserts[$table][] = $data; $this->insert_id++; return 1; }
    public function update($table, $data, $where, $format = null, $where_format = null) { $this->updates[$table][] = array($data, $where); return 1; }
    public function delete($table, $where, $where_format = null) { $this->deletes[$table][] = $where; return 1; }
}
if (!class_exists('WP_Error')) {
    class WP_Error {
        public $errors = array();
        public function __construct($code = '', $message = '', $data = '') { if ($code !== '') { $this->errors[$code][] = $message; } }
        public function get_error_codes() { return array_keys($this->errors); }
        public function get_error_code() { $codes = $this->get_error_codes(); return $codes ? $codes[0] : ''; }
        public function get_error_message($code = '') { $code = $code ?: $this->get_error_code(); return $this->errors[$code][0] ?? ''; }
        public function add($code, $message, $data = '') { $this->errors[$code][] = $message; }
    }
}
if (!defined('OBJECT')) { define('OBJECT', 'OBJECT'); }
if (!defined('ARRAY_A')) { define('ARRAY_A', 'ARRAY_A'); }
$GLOBALS['wpdb'] = new WpStubDb();

$GLOBALS['wp_stub'] = array(
    'options' => array(),
    'transients' => array(),
    'transient_ttl' => array(),
    'hooks' => array(),
    'writes' => array(),
    'status' => 0,
    'user' => array('logged_in' => true, 'admin' => true, 'caps' => array()),
    'is_admin' => false,
    'cron' => array(),
    'doing' => array('ajax' => false, 'cron' => false),
    'checks' => 0,
);

/** Fails the script with $message unless $condition holds. */
function check($condition, string $message): void {
    $GLOBALS['wp_stub']['checks']++;
    if (!$condition) {
        throw new RuntimeException('FAIL: ' . $message);
    }
}

/** Runs $callback and returns the WpStubDie/WpStubRedirect it threw, or null when it returned normally. */
function wp_stub_catch(callable $callback) {
    try {
        $callback();
        return null;
    } catch (WpStubDie $die) {
        return $die;
    } catch (WpStubRedirect $redirect) {
        return $redirect;
    }
}

/** Starts a fresh simulated request: superglobals replaced, response status and per-request caches cleared. */
function wp_stub_request(array $server = array(), array $get = array(), array $post = array()): void {
    $_SERVER = $server + array('REQUEST_METHOD' => $post ? 'POST' : 'GET', 'REQUEST_URI' => '/', 'REMOTE_ADDR' => '203.0.113.50', 'SERVER_ADDR' => '198.51.100.10');
    $_GET = $get;
    $_POST = $post;
    $_REQUEST = $post + $get;
    $GLOBALS['wp_stub']['status'] = 0;
    $GLOBALS['wp_stub']['hooks'] = array();
    $GLOBALS['wp_stub']['writes'] = array();
    if (function_exists('tk_options_cache_invalidate')) {
        tk_options_cache_invalidate();
    }
}

function wp_stub_has_hook(string $hook, $callback = null): bool {
    foreach ($GLOBALS['wp_stub']['hooks'][$hook] ?? array() as $registered) {
        if ($callback === null || $registered['callback'] === $callback) {
            return true;
        }
    }
    return false;
}

function wp_stub_done(string $summary): void {
    echo 'PASS (' . $GLOBALS['wp_stub']['checks'] . ' checks): ' . $summary . "\n";
}

$wp_stub_functions = array(
    // Options and transients.
    'get_option' => static function ($key, $default = false) { return array_key_exists($key, $GLOBALS['wp_stub']['options']) ? $GLOBALS['wp_stub']['options'][$key] : $default; },
    'update_option' => static function ($key, $value, $autoload = null) { $GLOBALS['wp_stub']['options'][$key] = $value; $GLOBALS['wp_stub']['writes'][] = $key; if (function_exists('tk_clear_request_options_cache')) { tk_clear_request_options_cache($key); } return true; },
    'add_option' => static function ($key, $value = '', $deprecated = '', $autoload = null) { if (array_key_exists($key, $GLOBALS['wp_stub']['options'])) { return false; } return update_option($key, $value); },
    'delete_option' => static function ($key) { unset($GLOBALS['wp_stub']['options'][$key]); if (function_exists('tk_clear_request_options_cache')) { tk_clear_request_options_cache($key); } return true; },
    'get_transient' => static function ($key) { return $GLOBALS['wp_stub']['transients'][$key] ?? false; },
    'set_transient' => static function ($key, $value, $expiration = 0) { $GLOBALS['wp_stub']['transients'][$key] = $value; $GLOBALS['wp_stub']['transient_ttl'][$key] = (int) $expiration; return true; },
    'delete_transient' => static function ($key) { unset($GLOBALS['wp_stub']['transients'][$key], $GLOBALS['wp_stub']['transient_ttl'][$key]); return true; },
    'is_wp_error' => static function ($thing) { return $thing instanceof WP_Error; },
    'get_current_blog_id' => static function () { return 1; },
    // Hooks: recorded, never run.
    'add_action' => static function ($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['wp_stub']['hooks'][$hook][] = array('callback' => $callback, 'priority' => $priority); return true; },
    'add_filter' => static function ($hook, $callback, $priority = 10, $args = 1) { $GLOBALS['wp_stub']['hooks'][$hook][] = array('callback' => $callback, 'priority' => $priority); return true; },
    'remove_action' => static function (...$args) { return true; },
    'remove_filter' => static function (...$args) { return true; },
    'has_action' => static function ($hook, $callback = false) { return wp_stub_has_hook($hook, $callback === false ? null : $callback); },
    'has_filter' => static function ($hook, $callback = false) { return wp_stub_has_hook($hook, $callback === false ? null : $callback); },
    'do_action' => static function (...$args) {},
    'apply_filters' => static function ($hook, $value, ...$args) { return $value; },
    'did_action' => static function ($hook) { return 0; },
    // Responses.
    'wp_die' => static function ($message = '', $title = '', $args = array()) { $status = is_array($args) ? (int) ($args['response'] ?? 0) : 0; throw new WpStubDie(is_scalar($message) ? $message : 'wp_die', $status ?: $GLOBALS['wp_stub']['status']); },
    'wp_safe_redirect' => static function ($location, $status = 302) { throw new WpStubRedirect($location); },
    'wp_redirect' => static function ($location, $status = 302) { throw new WpStubRedirect($location); },
    'status_header' => static function ($code) { $GLOBALS['wp_stub']['status'] = (int) $code; },
    'nocache_headers' => static function () {},
    // WP-Cron: hook => array('timestamp', 'recurrence').
    'wp_next_scheduled' => static function ($hook, $args = array()) { return $GLOBALS['wp_stub']['cron'][$hook]['timestamp'] ?? false; },
    'wp_schedule_event' => static function ($timestamp, $recurrence, $hook, $args = array()) { $GLOBALS['wp_stub']['cron'][$hook] = array('timestamp' => (int) $timestamp, 'recurrence' => $recurrence); return true; },
    'wp_schedule_single_event' => static function ($timestamp, $hook, $args = array()) { $GLOBALS['wp_stub']['cron'][$hook] = array('timestamp' => (int) $timestamp, 'recurrence' => false); return true; },
    'wp_unschedule_event' => static function ($timestamp, $hook, $args = array()) { unset($GLOBALS['wp_stub']['cron'][$hook]); return true; },
    'wp_clear_scheduled_hook' => static function ($hook, $args = array()) { unset($GLOBALS['wp_stub']['cron'][$hook]); return 1; },
    // Users and nonces.
    'is_user_logged_in' => static function () { return (bool) $GLOBALS['wp_stub']['user']['logged_in']; },
    'current_user_can' => static function ($cap, ...$args) { $user = $GLOBALS['wp_stub']['user']; return $user['admin'] || !empty($user['caps'][$cap]); },
    'get_current_user_id' => static function () { $user = $GLOBALS['wp_stub']['user']; return $user['logged_in'] ? (int) ($user['id'] ?? 1) : 0; },
    'wp_get_current_user' => static function () { $user = $GLOBALS['wp_stub']['user']; return (object) array('ID' => $user['logged_in'] ? (int) ($user['id'] ?? 1) : 0, 'user_login' => $user['logged_in'] ? 'admin' : '', 'roles' => $user['roles'] ?? ($user['admin'] ? array('administrator') : array('subscriber'))); },
    'is_admin' => static function () { return (bool) $GLOBALS['wp_stub']['is_admin']; },
    'is_multisite' => static function () { return false; },
    'wp_verify_nonce' => static function ($nonce, $action = -1) { return $nonce === 'nonce-' . $action ? 1 : false; },
    'wp_create_nonce' => static function ($action = -1) { return 'nonce-' . $action; },
    // Sanitizing and URLs.
    'wp_unslash' => static function ($value) { return $value; },
    'sanitize_key' => static function ($key) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); },
    'sanitize_text_field' => static function ($text) { return trim(preg_replace('/[\r\n\t ]+/', ' ', strip_tags((string) $text))); },
    'absint' => static function ($value) { return abs((int) $value); },
    'esc_html' => static function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES); },
    'esc_attr' => static function ($text) { return htmlspecialchars((string) $text, ENT_QUOTES); },
    'esc_url' => static function ($url) { return (string) $url; },
    '__' => static function ($text, $domain = 'default') { return $text; },
    'wp_parse_url' => static function ($url, $component = -1) { return parse_url($url, $component); },
    'home_url' => static function ($path = '') { return 'https://site.example/' . ltrim((string) $path, '/'); },
    'site_url' => static function ($path = '') { return 'https://site.example/' . ltrim((string) $path, '/'); },
    'admin_url' => static function ($path = '') { return 'https://site.example/wp-admin/' . ltrim((string) $path, '/'); },
    'add_query_arg' => static function ($args, $url = '') { return $url . (strpos($url, '?') === false ? '?' : '&') . http_build_query($args); },
    'remove_query_arg' => static function ($key, $url = '') { return $url; },
    'trailingslashit' => static function ($value) { return rtrim((string) $value, '/\\') . '/'; },
    'wp_generate_password' => static function ($length = 12, $special = true, $extra = false) { return substr(bin2hex(random_bytes($length)), 0, $length); },
    'current_time' => static function ($type, $gmt = 0) { return $type === 'mysql' ? gmdate('Y-m-d H:i:s') : time(); },
    'wp_doing_ajax' => static function () { return (bool) $GLOBALS['wp_stub']['doing']['ajax']; },
    'wp_doing_cron' => static function () { return (bool) $GLOBALS['wp_stub']['doing']['cron']; },
    'esc_html__' => static function ($text, $domain = 'default') { return htmlspecialchars((string) $text, ENT_QUOTES); },
    'wp_get_upload_dir' => static function () { return array('basedir' => ABSPATH . 'wp-content/uploads', 'baseurl' => 'https://site.example/wp-content/uploads'); },
);
foreach ($wp_stub_functions as $wp_stub_name => $wp_stub_callback) {
    if (!function_exists($wp_stub_name)) {
        $GLOBALS['wp_stub_callbacks'][$wp_stub_name] = $wp_stub_callback;
        eval('function ' . $wp_stub_name . '(...$args) { return $GLOBALS[\'wp_stub_callbacks\'][' . var_export($wp_stub_name, true) . '](...$args); }');
    }
}
unset($wp_stub_functions, $wp_stub_name, $wp_stub_callback);
