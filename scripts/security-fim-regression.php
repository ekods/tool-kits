<?php
define('ABSPATH', __DIR__ . '/');
$wp_version = 'fixture'; $saved = array(); $request_args = array();
function tk_require_admin_post($action) {}
function get_locale() { return 'en_US'; }
function wp_remote_get($url, $args) {
    $GLOBALS['request_args'] = $args;
    return array('body' => json_encode(array('checksums' => array(
        'wp-includes/missing-core-file.php' => 'synthetic',
        'wp-content/themes/missing-theme/style.css' => 'synthetic',
        'readme.html' => 'synthetic',
        '.' => 'synthetic',
        'security-fim-regression.php' => md5_file(__FILE__),
    ))));
}
function is_wp_error($value) { return false; }
function wp_remote_retrieve_response_code($value) { return 200; }
function wp_remote_retrieve_body($value) { return $value['body']; }
function tk_get_option($key, $default = null) { return $key === 'license_ssl_verify' ? 0 : ($GLOBALS['saved'][$key] ?? $default); }
function tk_update_option($key, $value) { $GLOBALS['saved'][$key] = $value; }
function admin_url($path) { return '/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_safe_redirect($url) { throw new LogicException($url); }
require dirname(__DIR__) . '/includes/security-fim.php';
try { tk_fim_scan_handler(); } catch (LogicException $response) {}
$expected = array('wp-includes/missing-core-file.php (missing)', '. (unreadable)');
if (($saved['tk_fim_last_scan_result'] ?? null) !== $expected) { throw new RuntimeException('Missing or unreadable core files must be reported; optional distributions may be absent'); }
if (($request_args['sslverify'] ?? null) !== true) { throw new RuntimeException('Checksum TLS must not depend on a license setting'); }

// Extra code files in core folders are reported; other files and shipped files are not.
$root = sys_get_temp_dir() . '/tk-core-fim-' . bin2hex(random_bytes(6));
mkdir($root . '/wp-admin/css', 0700, true); mkdir($root . '/wp-includes', 0700, true);
foreach (array('wp-admin/index.php', 'wp-admin/css/shell.php', 'wp-admin/error_log', 'wp-includes/x.pht') as $file) { file_put_contents($root . '/' . $file, 'x'); }
symlink($root . '/wp-admin', $root . '/wp-includes/loop');
$code = 'define("ABSPATH", ' . var_export($root . '/', true) . '); require ' . var_export(dirname(__DIR__) . '/includes/security-fim.php', true) . '; echo json_encode(tk_fim_core_unexpected_files(array("wp-admin/index.php" => "x")));';
$found = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code)), true);
foreach (array('wp-includes/loop', 'wp-includes/x.pht', 'wp-admin/error_log', 'wp-admin/css/shell.php', 'wp-admin/index.php') as $file) { unlink($root . '/' . $file); }
rmdir($root . '/wp-admin/css'); rmdir($root . '/wp-admin'); rmdir($root . '/wp-includes'); rmdir($root);
if ($found !== array('wp-admin/css/shell.php', 'wp-includes/loop', 'wp-includes/x.pht')) { throw new RuntimeException('Unexpected core code files not reported: ' . json_encode($found)); }

// The daily run alerts once per distinct result and keeps quiet when the checksum API fails.
$mails = array(); $wp_options = array(); $saved['monitoring_alert_email'] = 'ops@example.test';
function get_option($key, $default = false) { return $GLOBALS['wp_options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['wp_options'][$key] = $value; }
function delete_option($key) { unset($GLOBALS['wp_options'][$key]); }
function wp_mail($to, $subject, $body) { $GLOBALS['mails'][] = $body; return true; }
tk_fim_core_cron_run(); tk_fim_core_cron_run();
if (count($mails) !== 1 || strpos($mails[0], 'missing-core-file.php') === false) { throw new RuntimeException('Core alert must be sent once per result'); }
$saved['fim_plugins_enabled'] = 0; $wp_options = array(); tk_fim_core_cron_run();
if (count($mails) !== 1) { throw new RuntimeException('Disabled daily scan still ran'); }
echo "PASS: core integrity reports missing/unreadable files, permits absent optional bundles, and verifies TLS\n";
