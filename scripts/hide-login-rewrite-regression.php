<?php
// Hide Login gaps not covered by hide-login, hide-login-defaults and hide-login-routing: the rewrite rules written
// when the slug changes or the feature is toggled, session invalidation on change, and the wp-login.php globals
// when the slug is served without a server rewrite.
define('ABSPATH', sys_get_temp_dir() . '/tk-hide-login-' . getmypid() . '/');

/** Mirrors WP_Rewrite::add_rule(): targets other than index.php are "external" and kept in $non_wp_rules. */
class WP_Rewrite {
    public $index = 'index.php';
    public $non_wp_rules = array();
    public $extra_rules_top = array();
    public $extra_rules = array();
    public $flushed = array();
    public function add_rule($regex, $query, $after = 'bottom') {
        $index = strpos($query, '?') === false ? strlen($query) : strpos($query, '?');
        if (substr($query, 0, $index) !== $this->index) {
            $this->non_wp_rules[$regex] = $query;
        } elseif ($after === 'bottom') {
            $this->extra_rules[$regex] = $query;
        } else {
            $this->extra_rules_top[$regex] = $query;
        }
    }
}
class WP_Session_Tokens {
    public static $destroyed = 0;
    public static function destroy_all_for_all_users() { self::$destroyed++; }
}
class LoginServed extends RuntimeException {}
$GLOBALS['wp_rewrite'] = new WP_Rewrite();
function add_rewrite_rule($regex, $query, $after = 'bottom') { $GLOBALS['wp_rewrite']->add_rule($regex, $query, $after); }
/** flush_rewrite_rules() regenerates .htaccess from the registered rules; record what it would write. */
function flush_rewrite_rules($hard = true) { $GLOBALS['wp_rewrite']->flushed[] = $GLOBALS['wp_rewrite']->non_wp_rules + $GLOBALS['wp_rewrite']->extra_rules_top; }
function wp_clear_auth_cookie() {}
function sanitize_title($title) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $title)), '-'); }
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/security-hide-login.php';

function hide_settings(array $settings): void {
    $GLOBALS['wp_stub']['options'] = array('tk_options' => $settings);
    $GLOBALS['wp_rewrite'] = new WP_Rewrite();
    WP_Session_Tokens::$destroyed = 0;
}

/** A normal request: init registers the current slug's rule. */
function init_request(): void {
    wp_stub_request();
    tk_hide_login_rewrite();
}

function save_hide_login(array $fields): string {
    $GLOBALS['wp_stub']['is_admin'] = true;
    $GLOBALS['wp_stub']['user'] = array('logged_in' => true, 'admin' => true, 'caps' => array());
    wp_stub_request(array('REQUEST_METHOD' => 'POST'), array(), $fields + array('action' => 'tk_hide_login_save', '_wpnonce' => 'nonce-tk_hide_login_save'));
    $redirect = wp_stub_catch('tk_hide_login_save');
    check($redirect instanceof WpStubRedirect, 'Saving Hide Login must redirect');
    return $redirect instanceof WpStubRedirect ? $redirect->location : '';
}

function written_rules(): array { $flushed = $GLOBALS['wp_rewrite']->flushed; return $flushed ? end($flushed) : array(); }
function rule(string $slug): string { return "^{$slug}/?$"; }

// 1. Init registers the slug as a rule to wp-login.php only while enabled.
hide_settings(array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door'));
init_request();
check(($GLOBALS['wp_rewrite']->non_wp_rules[rule('staff-door')] ?? '') === 'wp-login.php', 'Init must route the slug to wp-login.php');
hide_settings(array('hide_login_enabled' => 0, 'hide_login_slug' => 'staff-door'));
init_request();
check($GLOBALS['wp_rewrite']->non_wp_rules === array(), 'Init must not add a rule while Hide Login is off');

// 2. Changing the slug writes the new rule and drops the old one.
hide_settings(array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door'));
init_request();
$location = save_hide_login(array('enabled' => '1', 'slug' => 'New Door!'));
check(strpos($location, 'https://site.example/new-door/?redirect_to=') === 0, 'A slug change logs the admin out, so the save must send them to the new login URL');
check(tk_get_option('hide_login_slug') === 'new-door', 'The slug must be sanitized on save');
check(isset(written_rules()[rule('new-door')]), 'The flushed rules must contain the new slug');
check(!isset(written_rules()[rule('staff-door')]), 'The flushed rules must not keep the old slug');
check(WP_Session_Tokens::$destroyed === 1, 'Changing the slug must log everyone out');

// 3. Turning Hide Login off and on.
hide_settings(array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door'));
init_request();
$location = save_hide_login(array('slug' => 'staff-door'));
check(strpos($location, 'https://site.example/wp-login.php?redirect_to=') === 0, 'Turning Hide Login off must send the admin to wp-login.php');
check(written_rules() === array() && tk_get_option('hide_login_enabled') === 0, 'Turning Hide Login off must remove the slug rule');
check(WP_Session_Tokens::$destroyed === 1, 'Turning Hide Login off must log everyone out');
hide_settings(array('hide_login_enabled' => 0, 'hide_login_slug' => 'staff-door'));
init_request();
save_hide_login(array('enabled' => '1', 'slug' => 'staff-door'));
check(isset(written_rules()[rule('staff-door')]) && count(written_rules()) === 1, 'Turning Hide Login on must write the slug rule');

// 4. Saving without changes keeps sessions.
hide_settings(array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door'));
init_request();
$location = save_hide_login(array('enabled' => '1', 'slug' => 'staff-door'));
check(strpos($location, 'https://site.example/wp-admin/admin.php?') === 0, 'Saving unchanged settings must return to the settings page');
check(WP_Session_Tokens::$destroyed === 0 && isset(written_rules()[rule('staff-door')]), 'Saving unchanged settings must keep sessions and the rule');
save_hide_login(array('enabled' => '1', 'slug' => 'staff-door', 'login_username_first' => 'always'));
check(tk_get_option('login_username_first') === 'always' && WP_Session_Tokens::$destroyed === 0, 'Changing only the username step must keep sessions');
save_hide_login(array('enabled' => '1', 'slug' => 'staff-door', 'login_username_first' => 'unexpected'));
check(tk_get_option('login_username_first') === 'always', 'Invalid username mode must not replace an existing setting');
$GLOBALS['wp_stub']['user']['admin'] = false;
wp_stub_request(array('REQUEST_METHOD' => 'POST'), array(), array('enabled' => '1', 'slug' => 'stolen', '_wpnonce' => 'nonce-tk_hide_login_save'));
$GLOBALS['wp_stub']['is_admin'] = false;
check(wp_stub_catch('tk_hide_login_save') instanceof WpStubDie && tk_get_option('hide_login_slug') === 'staff-door', 'A non-administrator must not change the slug');

// 5. Without a server rewrite the slug is served by including wp-login.php; its variables must be globals.
@mkdir(ABSPATH, 0700, true);
file_put_contents(ABSPATH . 'wp-login.php', '<?php $action = "login"; $error = "fixture-error"; $user_login = "fixture-user"; $interim_login = false; throw new LoginServed("served");');
hide_settings(array('hide_login_enabled' => 1, 'hide_login_slug' => 'staff-door'));
wp_stub_request(array('REQUEST_URI' => '/staff-door/?redirect_to=x'));
$served = false;
try { tk_hide_login_block(); } catch (LoginServed $e) { $served = true; }
check($served && $GLOBALS['wp_stub']['status'] === 200, 'The slug must be served by wp-login.php with status 200');
check(($GLOBALS['error'] ?? null) === 'fixture-error' && ($GLOBALS['user_login'] ?? null) === 'fixture-user' && ($GLOBALS['action'] ?? null) === 'login' && array_key_exists('interim_login', $GLOBALS), 'wp-login.php variables must be globals for login_header()/login_footer()');
wp_stub_request(array('REQUEST_URI' => '/admissions/'));
check(wp_stub_catch('tk_hide_login_block') === null, '/admissions must not be treated as the admin area');
unlink(ABSPATH . 'wp-login.php');
@rmdir(ABSPATH);

wp_stub_done('slug rule written on init only while enabled, slug change replaces the rule, toggle on/off, sessions reset only on change, non-admin refused, wp-login globals when served without rewrite');
