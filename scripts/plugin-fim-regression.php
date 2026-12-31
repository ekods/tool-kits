<?php
define('ABSPATH', '/tmp/');
define('HOUR_IN_SECONDS', 3600);
$root = sys_get_temp_dir() . '/tk-plugin-fim-' . getmypid();
define('WP_PLUGIN_DIR', $root);
define('TK_PATH', $root . '/tool-kits/');
require dirname(__DIR__) . '/includes/security-fim.php';

function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function put(string $rel, string $content) {
    $path = WP_PLUGIN_DIR . '/' . $rel;
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
    file_put_contents($path, $content);
}
function rrmdir(string $dir) {
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
        $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($dir);
}
register_shutdown_function('rrmdir', $root);

$GLOBALS['options'] = array();
$GLOBALS['tk'] = array('monitoring_alert_email' => 'ops@example.test');
$GLOBALS['mails'] = array();
$GLOBALS['requests'] = array();
$GLOBALS['offline'] = false;
$GLOBALS['releases'] = array();
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $GLOBALS['options'][$key] = $value; return true; }
function delete_option($key) { unset($GLOBALS['options'][$key]); return true; }
function tk_get_option($key, $default = null) { return $GLOBALS['tk'][$key] ?? $default; }
function tk_update_option($key, $value) { $GLOBALS['tk'][$key] = $value; }
function wp_mail($to, $subject, $body) { $GLOBALS['mails'][] = array($to, $subject, $body); return true; }
function plugin_basename($file) { return 'tool-kits/tool-kits.php'; }
function get_plugins() { return $GLOBALS['plugins']; }
function is_wp_error($value) { return $value === 'error'; }
function wp_remote_get($url, $args) {
    $GLOBALS['requests'][] = $url;
    if ($GLOBALS['offline']) return 'error';
    $key = substr($url, strlen(TK_FIM_PLUGINS_CHECKSUM_API), -5);
    return isset($GLOBALS['releases'][$key])
        ? array('code' => 200, 'body' => json_encode(array('files' => $GLOBALS['releases'][$key])))
        : array('code' => 404, 'body' => '');
}
function wp_remote_retrieve_response_code($response) { return $response['code']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function tk_require_admin_post($action) { $GLOBALS['guarded'][] = $action; }
function tk_require_site_admin() { $GLOBALS['guarded'][] = 'site_admin'; }
function admin_url($path) { return '/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_safe_redirect($url) { throw new LogicException($url); }
function tk_toolkits_audit_log($action, $detail = array()) { $GLOBALS['audit'][] = $action; }
function release(string $key, array $files) {
    $list = array();
    foreach ($files as $rel => $content) $list[$rel] = array('md5' => md5($content), 'sha256' => hash('sha256', $content));
    $GLOBALS['releases'][$key] = $list;
}
function rows() { return $GLOBALS['options'][TK_FIM_PLUGINS_REPORT_OPTION]['plugins']; }

put('official/official.php', "<?php // official 1.0");
put('official/readme.txt', 'readme');
put('official/assets/app.js', 'app();');
release('official/1.0', array('official.php' => "<?php // official 1.0", 'readme.txt' => 'readme', 'assets/app.js' => 'app();'));
put('custom/custom.php', "<?php // custom");
put('custom/data.json', '{}');
put('lookalike/lookalike.php', "<?php // mine");
put('lookalike/lib.php', "<?php // mine too");
release('lookalike/2.0', array('lookalike.php' => 'other', 'lib.php' => 'other'));
put('single.php', "<?php // single");
put('tool-kits/tool-kits.php', "<?php // self");
$GLOBALS['plugins'] = array(
    'official/official.php' => array('Name' => 'Official', 'Version' => '1.0'),
    'custom/custom.php' => array('Name' => 'Custom', 'Version' => '1.0'),
    'lookalike/lookalike.php' => array('Name' => 'Lookalike', 'Version' => '2.0'),
    'single.php' => array('Name' => 'Single', 'Version' => '1.0'),
    'tool-kits/tool-kits.php' => array('Name' => 'Tool Kits', 'Version' => '9'),
);

$report = tk_fim_plugins_run();
$rows = rows();
verify($report['issues'] === 0, 'A fresh install must be clean');
verify($rows['official/official.php']['mode'] === 'official', 'WordPress.org plugin not verified against its release');
verify($rows['custom/custom.php']['mode'] === 'new' && $rows['single.php']['mode'] === 'new', 'Custom plugins must get a snapshot');
verify($rows['lookalike/lookalike.php']['mode'] === 'new', 'A custom plugin sharing a WordPress.org slug must not be compared with that release');
verify(!isset($rows['tool-kits/tool-kits.php']), 'Tool Kits itself is covered by tamper detection');
verify(!in_array(TK_FIM_PLUGINS_CHECKSUM_API . 'single.php/1.0.json', $GLOBALS['requests'], true) && count($GLOBALS['requests']) === 3, 'Single-file plugins have no WordPress.org checksums');

$GLOBALS['requests'] = array();
put('official/official.php', "<?php // official 1.0 + backdoor");
put('official/evil.php', "<?php eval(\$_POST['x']);");
put('official/favicon_1a2b.ico', "<?php // hidden");
unlink(WP_PLUGIN_DIR . '/official/readme.txt');
put('custom/custom.php', "<?php // custom changed");
put('custom/cache.json', '{"a":1}');
put('custom/inc/shell.php', "<?php // shell");
put('custom/data.json', '{"changed":1}');
$report = tk_fim_plugins_run();
$rows = rows();
verify($GLOBALS['requests'] === array(), 'Checksums must be downloaded once per release');
verify($rows['official/official.php']['changed'] === array('official.php'), 'Modified release file not reported');
verify($rows['official/official.php']['added'] === array('evil.php', 'favicon_1a2b.ico'), 'Added code files not reported');
verify($rows['official/official.php']['missing'] === array('readme.txt'), 'Missing release file not reported');
verify($rows['custom/custom.php']['changed'] === array('custom.php') && $rows['custom/custom.php']['added'] === array('inc/shell.php'), 'Snapshot changes not reported, or data files reported');
verify($report['issues'] === 6, 'Issue total wrong');

tk_fim_plugins_cron_run();
tk_fim_plugins_cron_run();
verify(count($GLOBALS['mails']) === 1, 'An unchanged finding set must be emailed once');
verify(strpos($GLOBALS['mails'][0][2], 'evil.php') !== false && strpos($GLOBALS['mails'][0][2], 'Official 1.0 (compared with the WordPress.org release)') !== false, 'Alert lacks details');

try { tk_fim_plugins_accept_handler(); } catch (LogicException $redirect) {}
verify(in_array('site_admin', $GLOBALS['guarded'], true), 'Accepting changes must require a site administrator');
verify(tk_fim_plugins_run()['issues'] === 0, 'Accepted files must become the reference');
verify(rows()['official/official.php']['mode'] === 'local', 'An accepted WordPress.org plugin keeps the accepted snapshot');
tk_fim_plugins_cron_run();
verify(count($GLOBALS['mails']) === 1, 'A clean scan sends nothing');

// Automatic snapshots stay unapproved until an administrator approves them.
verify(rows()['custom/custom.php']['approved'] === true && rows()['single.php']['approved'] === false, 'Accepted plugins must be approved, automatic snapshots must not');
try { tk_fim_plugins_approve_handler(); } catch (LogicException $redirect) {}
verify(rows()['single.php']['approved'] === true && tk_fim_plugins_run() && rows()['single.php']['approved'] === true, 'Snapshot approval was not kept');
verify($GLOBALS['audit'] === array('plugin_baseline_accept', 'plugin_baseline_approve'), 'Approvals must be logged');

// Update through WordPress: the next scan verifies the new release.
put('official/official.php', "<?php // official 1.1");
@unlink(WP_PLUGIN_DIR . '/official/evil.php');
@unlink(WP_PLUGIN_DIR . '/official/favicon_1a2b.ico');
put('official/readme.txt', 'readme');
release('official/1.1', array('official.php' => "<?php // official 1.1", 'readme.txt' => 'readme', 'assets/app.js' => 'app();'));
$GLOBALS['plugins']['official/official.php']['Version'] = '1.1';
tk_fim_plugins_forget_updated(null, array('type' => 'plugin', 'action' => 'update', 'plugins' => array('official/official.php')));
$report = tk_fim_plugins_run();
verify(rows()['official/official.php']['mode'] === 'official' && $report['issues'] === 0, 'Updated plugin not re-verified against the new release');

// A version change without the updater is reported against the old snapshot.
put('custom/custom.php', "<?php // custom 2.0 from FTP");
$GLOBALS['plugins']['custom/custom.php']['Version'] = '2.0';
$rows = (tk_fim_plugins_run() ? rows() : array());
verify(strpos($rows['custom/custom.php']['note'], 'from 1.0 to 2.0 outside the WordPress updater') !== false && $rows['custom/custom.php']['changed'] === array('custom.php'), 'Out-of-band version change hidden');

// A failed lookup is not treated as clean and keeps the old reference.
$GLOBALS['offline'] = true;
put('newcomer/newcomer.php', "<?php // new");
$GLOBALS['plugins']['newcomer/newcomer.php'] = array('Name' => 'Newcomer', 'Version' => '1.0');
tk_fim_plugins_forget_updated(null, array('type' => 'plugin', 'action' => 'update', 'plugin' => 'lookalike/lookalike.php'));
tk_fim_plugins_run();
$rows = rows();
verify($rows['newcomer/newcomer.php']['mode'] === 'unchecked' && $rows['lookalike/lookalike.php']['mode'] === 'unchecked', 'Failed lookups must be reported as unchecked');
verify(isset($GLOBALS['options'][TK_FIM_PLUGINS_BASELINE_OPTION]['custom/custom.php']), 'Existing references must survive an offline scan');
$GLOBALS['offline'] = false;

// Removed plugins drop their reference; a disabled schedule does nothing.
unset($GLOBALS['plugins']['single.php']);
tk_fim_plugins_run();
verify(!isset($GLOBALS['options'][TK_FIM_PLUGINS_BASELINE_OPTION]['single.php']), 'Removed plugin reference kept');
$GLOBALS['tk']['fim_plugins_enabled'] = 0;
$before = $GLOBALS['options'][TK_FIM_PLUGINS_REPORT_OPTION]['time'];
$GLOBALS['options'][TK_FIM_PLUGINS_REPORT_OPTION]['time'] = 1;
tk_fim_plugins_cron_run();
verify($GLOBALS['options'][TK_FIM_PLUGINS_REPORT_OPTION]['time'] === 1, 'Disabled schedule still scanned');

echo "PASS: plugin FIM against WordPress.org releases and snapshots, added/changed/missing files, lookalike slugs, one alert per change set, accept, updates, out-of-band versions, offline lookups and disable\n";
