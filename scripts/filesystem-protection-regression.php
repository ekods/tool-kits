<?php
// Temporary files only. The wp-config.php switch must restore the original mode and never widen access.
error_reporting(E_ALL);
set_error_handler(function ($level, $message) { if (error_reporting() & $level) { throw new RuntimeException($message); } return false; });
$base = realpath(sys_get_temp_dir()) . '/tk-fs-protection-' . bin2hex(random_bytes(6));
define('ABSPATH', $base . '/site/'); define('WP_CONTENT_DIR', $base . '/content'); define('WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins'); define('WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins'); define('WP_LANG_DIR', ABSPATH . 'languages');
$options = array(); $checks = 0; $multisite = false;
function check_protection($ok, $message) { if (!$ok) { throw new RuntimeException($message); } $GLOBALS['checks']++; }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function tk_hardening_wp_config_path() { return ABSPATH . 'wp-config.php'; }
function is_multisite() { return $GLOBALS['multisite']; }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; }
function delete_option($key) { unset($GLOBALS['options'][$key]); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_html_e($value, $domain) { echo esc_html($value); }
function __($value, $domain) { return $value; }
require dirname(__DIR__) . '/includes/filesystem-audit.php';
require dirname(__DIR__) . '/includes/filesystem-protection.php';
function mode_of(string $path): int { clearstatcache(); return fileperms($path) & 0777; }
$config = ABSPATH . 'wp-config.php';
try {
    mkdir(ABSPATH . 'wp-includes', 0700, true); file_put_contents(ABSPATH . 'wp-includes/version.php', 'x'); file_put_contents($config, 'SECRET-VALUE');
    foreach (array(array(0600, 0400, 0600), array(0640, 0440, 0640), array(0644, 0440, 0644), array(0666, 0440, 0664)) as list($original, $locked, $restored)) {
        chmod($config, $original);
        check_protection(tk_fs_wpconfig_lock($config) && mode_of($config) === $locked, sprintf('Locking %04o gave %04o', $original, mode_of($config)));
        check_protection(tk_fs_wpconfig_lock($config) && $options[TK_FS_WPCONFIG_OPTION]['mode'] === $original, 'A second lock replaced the original mode');
        check_protection(tk_fs_wpconfig_restore($config) && mode_of($config) === $restored && !isset($options[TK_FS_WPCONFIG_OPTION]), sprintf('Restoring %04o gave %04o', $original, mode_of($config)));
    }
    // No record, for example a file locked by an older version.
    chmod($config, 0400);
    check_protection(tk_fs_wpconfig_restore($config) && mode_of($config) === 0600, 'Without a record only owner write access may be added');
    // The file was replaced while locked: its old mode must not be applied to the new file.
    chmod($config, 0644); tk_fs_wpconfig_lock($config);
    file_put_contents($base . '/new', 'SECRET-VALUE'); chmod($base . '/new', 0400); rename($base . '/new', $config);
    check_protection(tk_fs_wpconfig_restore($config) && mode_of($config) === 0600, 'The recorded mode was applied to a different file');
    check_protection(!tk_fs_wpconfig_lock($base . '/missing') && !tk_fs_wpconfig_restore($base . '/missing'), 'A missing file must fail');

    $before = mode_of($config);
    $rows = array_column(tk_fs_environment(), null, 0);
    check_protection($rows['SSH and File Manager'][1] === 'UNKNOWN' && $rows['Outside the WordPress folder'][1] === 'wp-content, plugins, mu-plugins, themes', 'Hosting access was guessed or custom paths are wrong');
    check_protection($rows['PHP owns WordPress files'][1] === (function_exists('posix_geteuid') ? 'Yes' : 'UNKNOWN') && $rows['Multisite'][1] === 'No', 'Ownership or multisite is wrong');
    $multisite = true;
    ob_start(); tk_fs_protection_render(); $html = ob_get_clean();
    check_protection(strpos($html, 'every site in the network') !== false && strpos($html, 'Recovery when') !== false && strpos($html, '<form') === false, 'The guide is incomplete or offers an action');
    check_protection(strpos($html, $base) === false && strpos($html, 'SECRET-VALUE') === false && mode_of($config) === $before, 'The page exposes a server path or changed a mode');
    echo 'PASS: ' . $checks . " wp-config mode restore, replaced file, environment and guide checks\n";
} finally {
    if (is_dir($base)) { foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); } rmdir($base); }
}
