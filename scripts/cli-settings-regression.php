<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', '/tmp/tk-no-wordpress/');
define('WP_CLI', true);
define('TK_VERSION', '9.9.9');

class TK_Test_Halt extends Exception {}
class WP_CLI {
    public static $commands = array();
    public static $log = array();
    public static function add_command($name, $class) { self::$commands[$name] = $class; }
    public static function error($message) { self::$log[] = array('error', $message); throw new TK_Test_Halt($message, 1); }
    public static function warning($message) { self::$log[] = array('warning', $message); }
    public static function success($message) { self::$log[] = array('success', $message); }
    public static function log($message) { self::$log[] = array('log', $message); }
    public static function line($message) { self::$log[] = array('line', $message); }
    public static function halt($code) { throw new TK_Test_Halt('halt', $code); }
}
eval('namespace WP_CLI\Utils;
function format_items($format, $items, $fields) { \WP_CLI::$log[] = array("items", $format, $items, $fields); }
function get_flag_value($assoc_args, $flag, $default = null) { return $assoc_args[$flag] ?? $default; }');

$GLOBALS['wp_options'] = array();
$GLOBALS['audit'] = array();
$GLOBALS['unfiltered'] = false; // WP-CLI runs without a user unless --user is given.
function add_action(...$args) {}
function add_filter(...$args) {}
function get_option($name, $default = false) { return $GLOBALS['wp_options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) { $GLOBALS['wp_options'][$name] = $value; $GLOBALS['writes'] = ($GLOBALS['writes'] ?? 0) + 1; return true; }
function tk_get_options() { $opts = get_option('tk_options', array()); return is_array($opts) ? $opts : array(); }
function tk_get_option($key, $default = null) { $opts = tk_get_options(); return array_key_exists($key, $opts) ? $opts[$key] : $default; }
function tk_is_report_option($key) { return $key === 'vulnerability_scan_report'; }
function current_user_can($cap) { return $cap === 'unfiltered_html' && $GLOBALS['unfiltered']; }
function tk_toolkits_audit_log($event, $context) { $GLOBALS['audit'][] = array($event, $context); }
function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
function home_url($path = '/') { return 'https://site.test' . $path; }

require dirname(__DIR__) . '/includes/general.php';
require dirname(__DIR__) . '/includes/cli.php';

function verify($ok, $message) { if (!$ok) throw new RuntimeException('FAIL: ' . $message); }
function run(string $method, array $args = array(), array $assoc = array()): int {
    WP_CLI::$log = array();
    $command = new TK_CLI_Settings_Command();
    try { $command->$method($args, $assoc); } catch (TK_Test_Halt $halt) { return $halt->getCode(); }
    return 0;
}
function logged(string $type): array { return array_values(array_filter(WP_CLI::$log, function ($entry) use ($type) { return $entry[0] === $type; })); }

verify((WP_CLI::$commands['toolkits settings'] ?? '') === 'TK_CLI_Settings_Command', 'Settings commands not registered');

$site = array(
    'captcha_enabled' => 1,
    'hide_login_slug' => 'staff-x',
    'smtp_password' => 's3cret',
    'firewall_ip_blocklist' => "192.0.2.1\n198.51.100.0/24",
    'toolkits_owner_only_enabled' => 1,
    'toolkits_owner_user_id' => 7,
    'toolkits_ip_allowlist' => '192.0.2.10',
    'toolkits_allowed_roles' => array('administrator'),
    'toolkits_lock_enabled' => 1,
);
$GLOBALS['wp_options']['tk_options'] = $site;

// export to stdout, then to a file
verify(run('export') === 0, 'export to stdout failed');
$payload = json_decode(logged('line')[0][1], true);
verify($payload['type'] === 'tool-kits-settings' && $payload['version'] === '9.9.9' && $payload['options'] === $site, 'Export must carry every setting unmasked, as the admin export does');
verify(count(logged('success')) === 0, 'Nothing but the JSON may go to standard output');
$dir = sys_get_temp_dir() . '/tk-cli-settings-' . getmypid();
@mkdir($dir);
$file = $dir . '/settings.json';
verify(run('export', array($file)) === 0, 'export to file failed');
verify(json_decode(file_get_contents($file), true)['options'] === $site, 'Exported file differs');
verify((fileperms($file) & 0777) === 0600, 'Exported file must be readable only by its owner');
verify(strpos(logged('success')[0][1], '9 settings exported') === 0, 'Export summary wrong');
verify(end($GLOBALS['audit'])[0] === 'settings_export', 'Export must be audit logged');
verify(run('export', array($dir . '/missing/x.json')) === 1, 'An unwritable path must be an error');

// round trip: importing the same file changes nothing and writes nothing
$GLOBALS['writes'] = 0;
verify(run('import', array($file)) === 0 && $GLOBALS['writes'] === 0 && strpos(logged('success')[0][1], 'nothing to import') !== false, 'Re-importing an unchanged export must be a no-op');

// merge, with dry run first
$head = '<script>gtm()</script>';
$incoming = array('options' => array(
    'captcha_enabled' => 0,
    'new_feature' => 1,
    'google_tag_manager_head' => $head,
    'toolkits_owner_only_enabled' => 0,
    'toolkits_ip_allowlist' => '',
    'toolkits_allowed_roles' => array('editor'),
    'toolkits_owner_user_id' => 2,
    'toolkits_lock_enabled' => 0,
    'vulnerability_scan_report' => array('x'),
    'Bad-Key' => 1,
));
file_put_contents($file, json_encode($incoming));
verify(run('import', array($file), array('dry-run' => true)) === 0 && $GLOBALS['writes'] === 0, 'Dry run must not save');
$changes = array_column(logged('items')[0][2], 'change', 'setting');
verify($changes === array('captcha_enabled' => 'changed', 'new_feature' => 'added', 'google_tag_manager_head' => 'added'), 'Dry run list wrong: ' . json_encode($changes));
verify(strpos(logged('success')[0][1], 'Dry run: 3 setting(s) would change') === 0, 'Dry run summary wrong');

verify(run('import', array($file)) === 0, 'merge import failed');
$now = $GLOBALS['wp_options']['tk_options'];
verify($now['captcha_enabled'] === 0 && $now['new_feature'] === 1 && $now['smtp_password'] === 's3cret' && $now['hide_login_slug'] === 'staff-x', 'Merge must change the file keys and keep the rest');
verify($now['google_tag_manager_head'] === $head, 'The shell operator may import script snippets without a WordPress user');
foreach (array('toolkits_owner_only_enabled', 'toolkits_owner_user_id', 'toolkits_ip_allowlist', 'toolkits_allowed_roles', 'toolkits_lock_enabled') as $key) {
    verify($now[$key] === $site[$key], 'Access control must never be imported: ' . $key);
}
verify(!isset($now['vulnerability_scan_report']) && !isset($now['Bad-Key']), 'Report options and invalid keys must be skipped');
verify(end($GLOBALS['audit']) === array('settings_import', array('mode' => 'merge', 'keys' => 3, 'user' => 'wp-cli')), 'Import must be audit logged');
verify(strpos(logged('success')[0][1], '3 setting(s) changed (merge)') === 0, 'Import summary wrong');

// replace: other settings go back to defaults, access control stays
$GLOBALS['wp_options']['tk_options'] = $site;
file_put_contents($file, json_encode(array('tk_options' => array('captcha_enabled' => 1, 'new_feature' => 1, 'toolkits_owner_only_enabled' => 0))));
verify(run('import', array($file), array('replace' => true, 'dry-run' => true)) === 0, 'replace dry run failed');
$changes = array_column(logged('items')[0][2], 'change', 'setting');
verify($changes === array('new_feature' => 'added', 'hide_login_slug' => 'reset to default', 'smtp_password' => 'reset to default', 'firewall_ip_blocklist' => 'reset to default'), 'Replace dry run list wrong: ' . json_encode($changes));
verify(run('import', array($file), array('replace' => true)) === 0, 'replace import failed');
$now = $GLOBALS['wp_options']['tk_options'];
$expected_keys = array('captcha_enabled', 'new_feature', 'toolkits_owner_only_enabled', 'toolkits_owner_user_id', 'toolkits_ip_allowlist', 'toolkits_allowed_roles', 'toolkits_lock_enabled');
$actual_keys = array_keys($now);
sort($actual_keys);
sort($expected_keys);
verify($actual_keys === $expected_keys, 'Replace must keep only file keys and access control: ' . json_encode(array_keys($now)));
verify($now['toolkits_owner_only_enabled'] === 1 && $now['toolkits_ip_allowlist'] === '192.0.2.10', 'Replace must not turn access control off');

// the admin import path shares the same rules
$GLOBALS['wp_options']['tk_options'] = $site;
$plan = tk_general_settings_import_prepare(array('options' => array('captcha_enabled' => 0, 'google_tag_manager_head' => $head)), true);
verify($plan['ok'] && $plan['keys'] === 1 && !isset($plan['next']['google_tag_manager_head']), 'Admin import without unfiltered_html must skip script snippets');
verify($plan['next']['toolkits_owner_only_enabled'] === 1 && $plan['next']['toolkits_owner_user_id'] === 7, 'Admin replace import must keep access control');

// bad input
file_put_contents($file, '{not json');
verify(run('import', array($file)) === 1 && logged('error')[0][1] === 'Invalid JSON file.', 'Invalid JSON must be an error');
file_put_contents($file, json_encode(array('options' => array('toolkits_lock_enabled' => 0))));
verify(run('import', array($file)) === 1 && logged('error')[0][1] === 'No valid Tool Kits settings found.', 'A file with only protected keys must be an error');
verify(run('import', array($dir . '/nope.json')) === 1, 'A missing file must be an error');

unlink($file);
rmdir($dir);
echo "PASS: WP-CLI settings export/import: stdout and private file export, no-op round trip, dry run, merge, replace keeping access control, shared admin rules\n";
