<?php
// Temporary files only. The audit must never change a mode, follow a symlink or call something safe that it cannot verify.
error_reporting(E_ALL);
set_error_handler(function ($level, $message) { if (error_reporting() & $level) { throw new RuntimeException($message); } return false; });
$base = realpath(sys_get_temp_dir()) . '/tk-fs-audit-' . bin2hex(random_bytes(6));
$root = $base . '/site';
define('ABSPATH', $root . '/');
define('WP_CONTENT_DIR', $base . '/content');
define('WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins');
define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins');
define('WP_LANG_DIR', WP_CONTENT_DIR . '/languages');
$options = array(); $checks = 0; $guarded = array();
function check_fs($ok, $message) { if (!$ok) { throw new RuntimeException($message); } $GLOBALS['checks']++; }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function wp_upload_dir($time = null, $create = true) { return array('basedir' => WP_CONTENT_DIR . '/uploads'); }
function tk_hardening_wp_config_path() { return dirname(rtrim(ABSPATH, '/')) . '/wp-config.php'; }
function tk_require_admin_post($action) { $GLOBALS['guarded'][] = $action; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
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
require dirname(__DIR__) . '/includes/filesystem-audit.php';

function modes(string $directory): array {
    $modes = array();
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
        $modes[$item->getPathname()] = lstat($item->getPathname())['mode'];
    }
    return $modes;
}
function cleanup(string $directory): void {
    chmod($directory, 0700);
    foreach (scandir($directory) as $name) {
        if ($name === '.' || $name === '..') { continue; }
        $path = $directory . '/' . $name;
        if (is_dir($path) && !is_link($path)) { cleanup($path); } else { unlink($path); }
    }
    rmdir($directory);
}

try {
    // Verdicts for accounts this test cannot create.
    $facts = array('exists' => true, 'link' => false, 'mode' => 0444, 'owner' => 1000, 'group' => 1000, 'writable' => false, 'parent_writable' => false);
    $status = function (array $change, string $type = 'code', $runtime = 33) use ($facts) { return tk_fs_audit_evaluate(array_merge($facts, $change), $type, $runtime)[0]; };
    check_fs($status(array()) === 'PASS', 'A file PHP can neither write nor own must pass');
    check_fs($status(array('owner' => 33)) === 'WARNING', 'Mode 444 owned by the PHP account must not count as isolation');
    check_fs($status(array('parent_writable' => true)) === 'WARNING', 'A writable parent folder must be reported');
    check_fs($status(array('parent_writable' => null)) === 'UNKNOWN' && $status(array(), 'code', null) === 'UNKNOWN', 'Unverifiable facts must be UNKNOWN, not PASS');
    check_fs($status(array('mode' => 0666, 'writable' => true), 'writable') === 'FAIL', 'World-writable uploads must fail');
    check_fs($status(array('mode' => 0755, 'writable' => true), 'writable') === 'PASS' && $status(array('mode' => 0555), 'writable') === 'WARNING', 'Uploads are expected to be writable');
    check_fs($status(array('mode' => 0444), 'secret') === 'WARNING' && $status(array('mode' => 0440), 'secret') === 'PASS', 'A world-readable wp-config.php must be reported');
    check_fs($status(array('exists' => false)) === 'NOT_APPLICABLE' && $status(array('link' => true)) === 'UNKNOWN', 'Missing paths and symlinks must not pass');

    // Protection state: isolation needs proof, a read-only mode is not enough.
    $count = array('entries' => 3, 'writable' => 0, 'owned' => 0, 'links' => 0, 'unreadable' => 0, 'complete' => true);
    $state = function (array $change, string $parents = 'safe', $runtime = 33) use ($count) { return tk_fs_audit_component(array_merge($count, $change), $parents, $runtime)[0]; };
    check_fs($state(array()) === 'OWNERSHIP_ISOLATED', 'Proven separate ownership was not recognised');
    check_fs($state(array('owned' => 1)) === 'PERMISSION_HARDENED' && $state(array(), 'owned') === 'PERMISSION_HARDENED', 'Files or parents owned by PHP must not be isolated');
    check_fs($state(array('links' => 1)) === 'PERMISSION_HARDENED' && $state(array(), 'unknown') === 'PERMISSION_HARDENED' && $state(array(), 'safe', null) === 'PERMISSION_HARDENED', 'Unproven ownership must not be isolated');
    check_fs($state(array('writable' => 3)) === 'WRITABLE' && $state(array('writable' => 1)) === 'PARTIAL' && $state(array(), 'writable') === 'PARTIAL', 'Writable components are wrong');
    check_fs($state(array('complete' => false)) === 'UNKNOWN' && $state(array('unreadable' => 1)) === 'UNKNOWN', 'An incomplete check must be UNKNOWN');

    foreach (array($root . '/wp-admin', $root . '/wp-includes', WP_PLUGIN_DIR . '/demo', get_theme_root(), WP_CONTENT_DIR . '/uploads', $base . '/private') as $directory) { mkdir($directory, 0755, true); }
    file_put_contents($base . '/wp-config.php', 'SECRET-VALUE'); chmod($base . '/wp-config.php', 0444);
    file_put_contents(WP_PLUGIN_DIR . "/demo/bad <b>\nname.php", 'x'); chmod(WP_PLUGIN_DIR . "/demo/bad <b>\nname.php", 0666);
    file_put_contents($base . '/private/outside.php', 'x'); chmod($base . '/private/outside.php', 0666);
    symlink($base . '/private', WP_PLUGIN_DIR . '/linked');
    symlink(WP_PLUGIN_DIR, WP_PLUGIN_DIR . '/demo/loop');
    $before = modes($base);
    try { tk_fs_audit_handler(); } catch (LogicException $redirect) {}
    check_fs($guarded === array('tk_fs_audit') && strpos($redirect->getMessage(), '#filesystem') !== false, 'The audit must check the nonce and capability');
    check_fs(modes($base) === $before, 'The audit changed a permission or file');
    $report = $options[TK_FS_AUDIT_OPTION];
    $rows = array_column($report['rows'], null, 'path');
    check_fs($rows['(outside root) wp-config.php']['mode'] === '0444' && $rows['(outside root) wp-config.php']['status'] === 'WARNING', 'wp-config.php in the parent folder was not audited');
    check_fs($rows['(outside root) mu-plugins']['status'] === 'NOT_APPLICABLE' && $rows['.user.ini']['status'] === 'NOT_APPLICABLE', 'Optional paths must not raise findings');
    check_fs($report['walk']['world_writable_count'] === 1 && $report['walk']['links_count'] === 2 && $report['walk']['complete'], 'World-writable files or links are wrong, or a symlink was followed');
    check_fs(strpos(json_encode($report), 'SECRET-VALUE') === false && strpos(json_encode($report), trim(json_encode($base), '"')) === false, 'The report exposes file contents or full server paths');
    $components = array_column($report['components'], 'state', 'path');
    check_fs($components['wp-admin'] === 'WRITABLE' && !in_array('OWNERSHIP_ISOLATED', $components, true) && !isset($components['(outside root) uploads'], $components['(outside root) mu-plugins']), 'Component states are wrong: ' . json_encode($components));
    $limited = tk_fs_audit_walk(array(WP_PLUGIN_DIR), 1);
    check_fs($limited['checked'] === 1 && $limited['complete'] === false, 'A limited walk must say that it is incomplete');
    ob_start(); tk_fs_audit_render(); $html = ob_get_clean();
    check_fs(strpos($html, 'bad <b>') === false && strpos($html, 'bad &lt;b&gt;') !== false && strpos($html, 'NOT APPLICABLE') !== false, 'File names must be escaped');
    $options = array();
    ob_start(); tk_fs_audit_render(); $html = ob_get_clean();
    check_fs(strpos($html, 'No audit has been run yet.') !== false, 'An empty report must render');
    echo 'PASS: ' . $checks . " filesystem audit verdict, parent config, symlink, coverage, read-only and escaping checks\n";
} finally { if (is_dir($base)) { cleanup($base); } }
