<?php
// Temporary files only. Themes, mu-plugins, drop-ins and languages are compared with approved hashes; scans never approve.
error_reporting(E_ALL);
set_error_handler(function ($level, $message) { if (error_reporting() & $level) { throw new RuntimeException($message); } return false; });
$base = realpath(sys_get_temp_dir()) . '/tk-code-baseline-' . bin2hex(random_bytes(6));
define('ABSPATH', $base . '/'); define('WP_CONTENT_DIR', $base . '/wp-content'); define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins'); define('WP_LANG_DIR', WP_CONTENT_DIR . '/languages');
$options = array(); $tk = array('monitoring_alert_email' => 'ops@example.test'); $mails = array(); $guarded = array(); $audit = array(); $versions = array('shop' => '1.0'); $checks = 0;
class FixtureTheme { private $name; function __construct($name) { $this->name = $name; } function exists() { return isset($GLOBALS['versions'][$this->name]); } function get($key) { return $this->exists() ? ($key === 'Version' ? $GLOBALS['versions'][$this->name] : ucfirst($this->name)) : false; } }
function check_code($ok, $message) { if (!$ok) { throw new RuntimeException($message); } $GLOBALS['checks']++; }
function wp_get_theme($name, $root) { return new FixtureTheme($name); }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function untrailingslashit($path) { return rtrim($path, '/'); }
function wp_json_encode($value) { return json_encode($value); }
function wp_unslash($value) { return $value; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function tk_get_option($key, $default = null) { return $GLOBALS['tk'][$key] ?? $default; }
function tk_require_admin_post($action) { $GLOBALS['guarded'][] = $action; }
function tk_require_site_admin() { $GLOBALS['guarded'][] = 'site_admin'; }
function tk_toolkits_audit_log($action, $detail = array()) { $GLOBALS['audit'][] = $action; }
function get_current_user_id() { return 7; }
function get_userdata($id) { return (object) array('user_login' => 'owner'); }
function wp_mail($to, $subject, $body) { $GLOBALS['mails'][] = $body; return true; }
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
require dirname(__DIR__) . '/includes/security-fim.php';
require dirname(__DIR__) . '/includes/code-baseline.php';
function put_code(string $rel, string $contents): void { $path = WP_CONTENT_DIR . '/' . $rel; if (!is_dir(dirname($path))) { mkdir(dirname($path), 0700, true); } file_put_contents($path, $contents); }
function groups(): array { return tk_code_scan()['groups']; }
function approve_all(): void {
    $_POST = array('groups' => array(), 'selected' => array());
    foreach ($GLOBALS['options'][TK_CODE_REPORT_OPTION]['groups'] as $id => $row) { if (!empty($row['fingerprint'])) { $_POST['groups'][$id] = $row['fingerprint']; $_POST['selected'][] = $id; } }
    try { tk_code_approve_handler(); } catch (LogicException $redirect) {}
}
function cleanup_code(string $directory): void { foreach (scandir($directory) as $name) { if ($name === '.' || $name === '..') { continue; } $path = $directory . '/' . $name; if (is_dir($path) && !is_link($path)) { cleanup_code($path); } else { chmod(is_link($path) ? $directory : $path, 0700); unlink($path); } } rmdir($directory); }
try {
    put_code('themes/index.php', 'x'); put_code('themes/shop/functions.php', 'one'); put_code('themes/shop/style.css', 'css'); put_code('themes/shop/inc/a.php', 'a');
    put_code('themes/<b>drop/shell.php', 'x'); put_code('object-cache.php', 'cache'); put_code('languages/id.l10n.php', 'x'); put_code('plugins/other/x.php', 'x');
    symlink($base, WP_CONTENT_DIR . '/themes/shop/link');
    $groups = groups();
    check_code(array_keys($groups) === array('theme:<b>drop', 'theme:shop', 'theme-files', 'content-files'), 'Wrong groups: ' . json_encode(array_keys($groups)));
    check_code(array_unique(array_column($groups, 'status')) === array('NOT_APPROVED') && !isset($options[TK_CODE_BASELINE_OPTION]), 'A first scan must not approve or pass anything');
    check_code($groups['theme:shop']['files'] === 3 && $groups['content-files']['files'] === 1, 'Style, plugin or linked files were counted');
    tk_code_cron_run(); check_code($mails === array(), 'Unapproved code must not raise alerts');

    // A file changed between review and approval: only the reviewed hashes are approved.
    put_code('themes/shop/functions.php', 'injected');
    approve_all();
    check_code(in_array('site_admin', $guarded, true) && $audit === array('code_baseline_approve'), 'Approval must require a site administrator and be logged');
    $groups = groups();
    check_code($groups['theme:shop']['status'] === 'CHANGED' && $groups['theme:shop']['changed'] === array('functions.php') && $groups['content-files']['status'] === 'OK' && $groups['content-files']['approved_by'] === 7, 'A change made before the approval was silently accepted');
    put_code('themes/shop/functions.php', 'one');
    check_code(groups()['theme:shop']['status'] === 'OK', 'Approved files must match');

    // New, changed and missing files, one alert per change set.
    put_code('themes/shop/new.php', 'x'); put_code('themes/shop/functions.php', 'two'); unlink(WP_CONTENT_DIR . '/themes/shop/inc/a.php'); put_code('mu-plugins/loader.php', 'x');
    $row = groups()['theme:shop'];
    check_code($row['added'] === array('new.php') && $row['changed'] === array('functions.php') && $row['missing'] === array('inc/a.php'), 'File differences are wrong');
    tk_code_cron_run(); tk_code_cron_run();
    check_code(count($mails) === 1 && strpos($mails[0], 'new.php') !== false && strpos($mails[0], 'loader.php') === false, 'Alerts must be sent once and only for approved groups');
    check_code(!tk_code_approve('theme:shop', 'stale') && !tk_code_approve('theme:missing', ''), 'A stale approval was accepted');
    ob_start(); tk_code_render(); $html = ob_get_clean();
    check_code(strpos($html, '<b>drop') === false && strpos($html, 'new.php') !== false && strpos($html, 'by owner') !== false, 'Report is incomplete or a folder name is not escaped');

    // An update needs a new approval, even when WordPress performed it.
    approve_all(); $versions['shop'] = '2.0';
    $row = groups()['theme:shop'];
    check_code($row['status'] === 'CHANGED' && strpos($row['note'], 'from 1.0 to 2.0') !== false, 'A new version was accepted without approval');
    approve_all(); check_code(groups()['theme:shop']['status'] === 'OK', 'An approved update must match');

    // Unreadable files and time limits are never reported as a match.
    if (!function_exists('posix_geteuid') || posix_geteuid() !== 0) {
        chmod(WP_CONTENT_DIR . '/themes/shop/new.php', 0000);
        $row = groups()['theme:shop'];
        check_code($row['status'] === 'INCOMPLETE' && empty($row['fingerprint']) && $row['missing'] === array(), 'An unreadable file passed, was called missing or could be approved');
        chmod(WP_CONTENT_DIR . '/themes/shop/new.php', 0600);
    }
    $row = tk_code_scan(-1)['groups']['theme:shop'];
    check_code($row['status'] === 'INCOMPLETE' && empty($row['fingerprint']), 'A scan that ran out of time was reported as complete');

    // Removed theme.
    cleanup_code(WP_CONTENT_DIR . '/themes/shop');
    check_code(groups()['theme:shop']['removed'] === true, 'A removed theme was not reported');
    approve_all(); check_code(!isset(groups()['theme:shop']) && !isset($options[TK_CODE_BASELINE_OPTION]['theme:shop']), 'Approving a removal must drop its reference');
    $tk['fim_plugins_enabled'] = 0; $options[TK_CODE_REPORT_OPTION]['time'] = 1; tk_code_cron_run();
    check_code($options[TK_CODE_REPORT_OPTION]['time'] === 1, 'Disabled schedule still scanned');
    echo 'PASS: ' . $checks . " code baseline approval, race, difference, update, incomplete scan, alert and escaping checks\n";
} finally { if (is_dir($base)) { cleanup_code($base); } }
