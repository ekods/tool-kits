<?php
define('ABSPATH', '/tmp/');
define('WP_CLI', true);

class TK_Test_Halt extends Exception {}
class WP_CLI {
    public static $commands = array();
    public static $log = array();
    public static function add_command($name, $class) { self::$commands[$name] = $class; }
    public static function error($message) { self::$log[] = array('error', $message); throw new TK_Test_Halt($message, 1); }
    public static function warning($message) { self::$log[] = array('warning', $message); }
    public static function success($message) { self::$log[] = array('success', $message); }
    public static function halt($code) { throw new TK_Test_Halt('halt', $code); }
}
eval('namespace WP_CLI\Utils;
function format_items($format, $items, $fields) { \WP_CLI::$log[] = array("items", $format, $items, $fields); }
function get_flag_value($assoc_args, $flag, $default = null) { return $assoc_args[$flag] ?? $default; }');

$GLOBALS['licensed'] = true;
$GLOBALS['tk'] = array();
function tk_license_features_enabled() { return $GLOBALS['licensed']; }
function tk_get_option($key, $default = null) { return $GLOBALS['tk'][$key] ?? $default; }
function tk_update_option($key, $value) { $GLOBALS['tk'][$key] = $value; }
function tk_vulnerability_severity_rank(string $severity): int {
    $ranks = array('info' => 0, 'low' => 1, 'medium' => 2, 'high' => 3, 'critical' => 4);
    return $ranks[$severity] ?? 0;
}
function tk_vulnerability_run_scan(bool $refresh = true): array {
    $GLOBALS['refresh'] = $refresh;
    return array('time' => 1, 'findings' => $GLOBALS['findings']);
}
function tk_fim_core_scan(): array { return $GLOBALS['core']; }
function tk_fim_plugins_run(): array { $GLOBALS['fim_calls'][] = 'run'; return $GLOBALS['plugins_report']; }
function tk_fim_plugins_accept(): array { $GLOBALS['fim_calls'][] = 'accept'; return array('issues' => 0, 'plugins' => array()); }

require dirname(__DIR__) . '/includes/cli.php';

function verify($ok, $message) { if (!$ok) throw new RuntimeException($message); }
function run(string $method, array $assoc = array()): int {
    WP_CLI::$log = array();
    $command = new TK_CLI_Command();
    try { $command->$method(array(), $assoc); } catch (TK_Test_Halt $halt) { return $halt->getCode(); }
    return 0;
}
function logged(string $type): array { return array_values(array_filter(WP_CLI::$log, function ($entry) use ($type) { return $entry[0] === $type; })); }

verify((WP_CLI::$commands['toolkits'] ?? '') === 'TK_CLI_Command', 'Command not registered');

$GLOBALS['findings'] = array(
    array('severity' => 'medium', 'component_type' => 'Plugin', 'component' => 'A', 'installed' => '1', 'available' => '2', 'issue' => 'x', 'recommendation' => 'r', 'reference' => 'https://x'),
    array('severity' => 'low', 'component_type' => 'Theme', 'component' => 'B', 'installed' => '1', 'available' => '', 'issue' => 'y', 'recommendation' => 'r'),
);
verify(run('vuln_scan') === 0 && $GLOBALS['refresh'] === true, 'Medium findings must pass the default high threshold; refresh is on by default');
verify(isset($GLOBALS['tk']['vulnerability_scan_report']['findings']), 'Scan report must be saved for the admin page');
verify(count(logged('success')) === 1, 'Table output ends with a summary');
verify(run('vuln_scan', array('fail-on' => 'medium', 'refresh' => false)) === 1 && $GLOBALS['refresh'] === false, '--fail-on=medium must fail; --no-refresh must be passed on');
verify(run('vuln_scan', array('fail-on' => 'none', 'format' => 'json')) === 0, '--fail-on=none never fails');
$items = logged('items')[0];
verify($items[1] === 'json' && in_array('reference', $items[3], true) && $items[2][0]['reference'] === 'https://x' && $items[2][1]['reference'] === '', 'JSON output must include recommendation and reference');
verify(logged('success') === array(), 'JSON output must not be followed by a success line');
$GLOBALS['findings'][] = array('severity' => 'critical', 'component' => 'C');
verify(run('vuln_scan') === 1 && strpos(logged('warning')[0][1], '1 finding(s) at or above high') !== false, 'A critical finding must fail the default threshold');

$GLOBALS['tk']['license_type'] = 'local';
verify(run('vuln_scan') === 1 && logged('error') !== array(), 'Local licenses do not include the Vulnerability Scanner');
unset($GLOBALS['tk']['license_type']);

$GLOBALS['core'] = array('ok' => true, 'files' => array(), 'message' => 'done');
verify(run('fim_core') === 0 && count(logged('success')) === 1, 'Clean core must succeed');
verify(run('fim_core', array('format' => 'json')) === 0 && logged('items')[0][2] === array() && logged('success') === array(), 'Clean core JSON must be an empty list');
$GLOBALS['core'] = array('ok' => true, 'files' => array('wp-login.php', 'wp-includes/x.php (missing)'), 'message' => 'done');
verify(run('fim_core') === 1 && count(logged('items')[0][2]) === 2, 'Altered core files must be listed and fail');
$GLOBALS['core'] = array('ok' => false, 'files' => array(), 'message' => 'Failed to reach WordPress.org checksums API.');
verify(run('fim_core') === 1 && logged('error')[0][1] === 'Failed to reach WordPress.org checksums API.', 'A failed lookup must be an error');

$row = function (string $mode, array $changed = array(), string $note = '') {
    return array('name' => 'P', 'version' => '1.0', 'mode' => $mode, 'note' => $note, 'changed' => $changed, 'changed_count' => count($changed), 'added' => array(), 'added_count' => 0, 'missing' => array(), 'missing_count' => 0);
};
$GLOBALS['plugins_report'] = array('issues' => 0, 'plugins' => array('a/a.php' => $row('official'), 'b/b.php' => $row('local')));
verify(run('fim_plugins') === 0 && logged('items') === array() && strpos(logged('success')[0][1], '2 plugin(s) checked') !== false, 'Clean plugins print only the summary');
verify(run('fim_plugins', array('all' => true)) === 0 && count(logged('items')[0][2]) === 2, '--all lists every plugin');
$GLOBALS['plugins_report'] = array('issues' => 1, 'plugins' => array('a/a.php' => $row('official', array('a.php')), 'b/b.php' => $row('local'), 'c/c.php' => $row('unchecked')));
verify(run('fim_plugins', array('format' => 'json')) === 1, 'Plugin findings must fail');
$items = logged('items')[0];
verify(count($items[2]) === 2 && $items[2][0]['plugin'] === 'a/a.php' && $items[2][0]['changed'] === 1 && $items[2][0]['changed_files'] === array('a.php') && $items[2][1]['compared_with'] === 'unchecked', 'JSON must list findings with files and unchecked plugins');
verify(count(logged('warning')) === 2, 'Unchecked plugins and findings must warn');
$GLOBALS['fim_calls'] = array();
verify(run('fim_plugins', array('accept' => true)) === 0 && $GLOBALS['fim_calls'] === array('accept'), '--accept must accept instead of only scanning');

$GLOBALS['licensed'] = false;
foreach (array('vuln_scan', 'fim_core', 'fim_plugins') as $method) {
    verify(run($method) === 1 && logged('error')[0][1] === 'Tool Kits license is not active.', $method . ' must require an active license');
}

echo "PASS: WP-CLI vuln-scan, fim-core and fim-plugins: exit codes, thresholds, formats, saved reports, accept and license checks\n";
