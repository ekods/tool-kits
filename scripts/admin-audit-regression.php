<?php
// No WordPress, database or network. Accounts that can manage the site, their review state and warning reasons.
error_reporting(E_ALL);
set_error_handler(function ($level, $message) { if (error_reporting() & $level) { throw new RuntimeException($message); } return false; });
define('ABSPATH', __DIR__ . '/'); define('DAY_IN_SECONDS', 86400); define('ARRAY_A', 'ARRAY_A');
$options = array('tk_login_log_schema_version' => '3'); $tk = array(); $guarded = array(); $audit_log = array(); $checks = 0; $queries = array();
function check_audit($ok, $message) { if (!$ok) { throw new RuntimeException($message); } $GLOBALS['checks']++; }
class WP_User { public $ID; public $user_login; public $user_email; public $user_registered; public $roles; public $can;
    function __construct($id, $login, $roles, $age, $can = true) { $this->ID = $id; $this->user_login = $login; $this->user_email = $login . '@example.test'; $this->roles = $roles; $this->user_registered = gmdate('Y-m-d H:i:s', time() - $age * 86400); $this->can = $can; } }
class WP_Session_Tokens { static function get_instance($id) { return new self(); } function get_all() { return array(1, 2); } }
class WP_Application_Passwords { static function get_user_application_passwords($id) { return $id === 1 ? array(array('last_used' => 1700000000), array('last_used' => null)) : array(); } }
class FixtureDb { function get_blog_prefix() { return 'wp_'; } function prepare($sql, ...$args) { return $sql . json_encode($args); } function get_results($sql, $type) { $GLOBALS['queries'][] = $sql; return array(array('user_id' => '1', 'last_login' => '2026-01-02 03:04:05')); } }
$wpdb = new FixtureDb();
$people = array(1 => new WP_User(1, 'admin', array('administrator'), 400), 2 => new WP_User(2, 'new<b>', array('administrator'), 2), 3 => new WP_User(3, 'manager', array('shop_boss'), 400), 4 => new WP_User(4, 'direct', array('subscriber'), 400), 5 => new WP_User(5, 'denied', array('subscriber'), 400, false));
function wp_roles() { return (object) array('roles' => array('administrator' => array('capabilities' => array('manage_options' => true)), 'shop_boss' => array('capabilities' => array('manage_options' => true)), 'subscriber' => array('capabilities' => array('manage_options' => false)))); }
function get_users($query) { return array_values(array_filter($GLOBALS['people'], function ($user) use ($query) { return isset($query['role__in']) ? (bool) array_intersect($query['role__in'], $user->roles) : in_array($user->ID, array(4, 5), true); })); }
function user_can($user, $capability) { return $user->can; }
function is_multisite() { return false; }
function tk_login_log_table() { return 'wp_tk_login_log'; }
function tk_login_security_bad_usernames() { return array('admin'); }
function tk_otp_user_requires_otp($user) { return $user->ID < 3; }
function tk_totp_config($id) { return $id === 1 ? array('cipher' => 'SECRET') : array(); }
function wp_json_encode($value) { return json_encode($value); }
function wp_unslash($value) { return $value; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function tk_get_option($key, $default = null) { return $GLOBALS['tk'][$key] ?? $default; }
function tk_require_admin_post($action) { $GLOBALS['guarded'][] = $action; }
function tk_require_site_admin() { $GLOBALS['guarded'][] = 'site_admin'; }
function tk_toolkits_audit_log($action, $detail = array()) { $GLOBALS['audit_log'][] = $detail; }
function get_current_user_id() { return 1; }
function admin_url($path) { return '/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_safe_redirect($url) { throw new LogicException($url); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function esc_html_e($value, $domain) { echo esc_html($value); }
function __($value, $domain) { return $value; }
function date_i18n($format, $time) { return gmdate($format, $time); }
function tk_nonce_field($action) {}
require dirname(__DIR__) . '/includes/admin-audit.php';
function has_flag(array $row, string $text): bool { return strpos(implode('|', $row['flags']), $text) !== false; }

$rows = tk_admin_audit_run()['rows'];
check_audit(array_keys($rows) === array(1, 2, 3, 4), 'Custom roles or direct capabilities were missed, or a denied account was listed');
check_audit($rows[1]['two_factor'] === 'Authenticator app' && $rows[2]['two_factor'] === 'Email code' && $rows[3]['two_factor'] === 'Off' && has_flag($rows[3], 'No second login step'), 'Second login step is wrong');
check_audit(gmdate('Y-m-d H:i:s', $rows[1]['last_login']) === '2026-01-02 03:04:05' && $rows[2]['last_login'] === 0 && count($queries) === 1, 'Last login is wrong or queried per account');
check_audit(has_flag($rows[1], 'commonly try') && $rows[1]['passwords'] === 2 && $rows[1]['password_used'] === 1700000000 && has_flag($rows[1], 'application passwords'), 'Username or application passwords were not flagged');
check_audit(has_flag($rows[2], 'Created in the last') && !has_flag($rows[2], 'No login recorded') && has_flag($rows[3], 'No login recorded'), 'Account age checks are wrong');
check_audit(has_flag($rows[3], 'without the Administrator role') && !has_flag($rows[1], 'without the Administrator role'), 'Custom management role was not flagged');

// Only selected accounts are reviewed, in the state that was displayed.
$_POST = array('accounts' => array(1 => $rows[1]['fingerprint'], 2 => $rows[2]['fingerprint'], 3 => $rows[3]['fingerprint']), 'selected' => array('1', '2', '99'));
$people[2]->user_email = 'taken-over@example.test';
try { tk_admin_audit_review_handler(); } catch (LogicException $redirect) {}
check_audit($guarded === array('tk_admin_audit_review', 'site_admin') && strpos($redirect->getMessage(), 'tk_admin_review=partial') !== false, 'Review must be authorized and report skipped accounts');
check_audit(array_keys($options[TK_ADMIN_AUDIT_OPTION]) === array(1) && $audit_log[0]['user_ids'] === array(1), 'A changed, unselected or unknown account was reviewed');
check_audit(!has_flag(tk_admin_audit_run()['rows'][1], 'review'), 'A reviewed account is still marked');
$people[1]->user_email = 'other@example.test';
check_audit(has_flag(tk_admin_audit_run()['rows'][1], 'changed since the last review'), 'A changed email address did not reopen the review');
$tk['login_log_enabled'] = 0;
$rows = tk_admin_audit_run()['rows'];
check_audit($rows[1]['last_login'] === null && !has_flag($rows[3], 'No login recorded'), 'Missing login records were treated as inactivity');
ob_start(); tk_admin_audit_render(); $html = ob_get_clean();
check_audit(strpos($html, 'new<b>') === false && strpos($html, 'Not recorded') !== false && strpos($html, 'SECRET') === false && strpos($html, '@example.test') === false, 'Output is not escaped or exposes private data');
echo 'PASS: ' . $checks . " administrator inventory, second step, login, application password, review state and escaping checks\n";
