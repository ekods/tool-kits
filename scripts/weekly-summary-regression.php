<?php
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', '/tmp/tk-no-wordpress/');
define('DAY_IN_SECONDS', 86400);
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['tk'] = array('weekly_summary_enabled' => 1);
$GLOBALS['wp_options'] = array();
$GLOBALS['sent'] = array();
$GLOBALS['cron'] = array();
$GLOBALS['transients'] = array();
$GLOBALS['alerts_on'] = true;
$GLOBALS['table'] = true;
$GLOBALS['event_rows'] = array();
$GLOBALS['ip_rows'] = array();

function add_action(...$args) {}
function tk_get_option($key, $default = null) { return array_key_exists($key, $GLOBALS['tk']) ? $GLOBALS['tk'][$key] : $default; }
function get_option($name, $default = false) { return $GLOBALS['wp_options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) { $GLOBALS['wp_options'][$name] = $value; return true; }
function get_site_transient($name) { return $GLOBALS['transients'][$name] ?? false; }
function get_bloginfo($what) { return $what === 'version' ? '6.7' : 'Demo Site'; }
function home_url($path = '/') { return 'https://site.test' . $path; }
function wp_timezone() { return new DateTimeZone('Asia/Jakarta'); }
function tk_security_alert_enabled() { return $GLOBALS['alerts_on']; }
function tk_security_alert_send($subject, $message) { $GLOBALS['sent'][] = array($subject, $message); }
function tk_rate_limit_blocked_ips() { return array('203.0.113.7' => 1, '198.51.100.2' => 1); }
function tk_security_events_table_exists() { return $GLOBALS['table']; }
function tk_security_events_table() { return 'wp_tk_security_events'; }
function wp_next_scheduled($hook) { return $GLOBALS['cron'][$hook] ?? false; }
function wp_schedule_event($time, $recurrence, $hook) { $GLOBALS['cron'][$hook] = $time; $GLOBALS['recurrence'] = $recurrence; return true; }
function wp_clear_scheduled_hook($hook) { unset($GLOBALS['cron'][$hook]); }
function get_plugins() { return array('akismet/akismet.php' => array('Name' => 'Akismet', 'Version' => '5.0'), 'hello.php' => array('Name' => 'Hello Dolly', 'Version' => '1.6')); }
class TK_Test_Theme {
    public $name;
    public function __construct($name) { $this->name = $name; }
    public function exists() { return $this->name === 'twentytwenty'; }
    public function get($field) { return $field === 'Name' ? 'Twenty Twenty' : '2.0'; }
}
function wp_get_theme($stylesheet) { return new TK_Test_Theme($stylesheet); }
class TK_Test_DB {
    public $queries = array();
    public function prepare($sql, ...$args) { return vsprintf(str_replace('%s', "'%s'", $sql), $args); }
    public function get_results($sql, $output) {
        $this->queries[] = $sql;
        return strpos($sql, 'GROUP BY ip') !== false ? $GLOBALS['ip_rows'] : $GLOBALS['event_rows'];
    }
}
$GLOBALS['wpdb'] = new TK_Test_DB();

require dirname(__DIR__) . '/includes/weekly-summary.php';

$checks = 0;
function verify($ok, $message) { if (!$ok) throw new RuntimeException('FAIL: ' . $message); $GLOBALS['checks']++; }
function has($text, $needle) { return strpos($text, $needle) !== false; }

// Schedule: next Monday 08:00 site time, weekly; removed when turned off.
$wed = (new DateTimeImmutable('2026-12-23 10:00', wp_timezone()))->getTimestamp();
$next = tk_weekly_summary_next_run($wed);
verify((new DateTimeImmutable('@' . $next))->setTimezone(wp_timezone())->format('D Y-m-d H:i') === 'Mon 2026-12-28 08:00', 'First run must be the next Monday 08:00 site time');
tk_weekly_summary_sync_schedule();
verify(isset($GLOBALS['cron'][TK_WEEKLY_SUMMARY_HOOK]) && $GLOBALS['recurrence'] === 'weekly', 'Enabled summary must be scheduled weekly');
$GLOBALS['tk']['weekly_summary_enabled'] = 0;
tk_weekly_summary_sync_schedule();
verify(!isset($GLOBALS['cron'][TK_WEEKLY_SUMMARY_HOOK]), 'Disabled summary must be unscheduled');
verify((int) tk_get_option('weekly_summary_enabled', 0) === 0 && !tk_weekly_summary_enabled(), 'Off unless turned on');

// A quiet week.
$GLOBALS['tk']['weekly_summary_enabled'] = 1;
$now = $wed;
$quiet = tk_weekly_summary_build($now);
verify($quiet['subject'] === '[Demo Site] Tool Kits weekly summary', 'Quiet subject wrong: ' . $quiet['subject']);
verify(has($quiet['message'], "Period: 2026-12-16 to 2026-12-23"), 'Period must use the site timezone');
verify(!has($quiet['message'], 'Needs attention'), 'A quiet week needs no attention list');
verify(has($quiet['message'], '- No security events were recorded.') && has($quiet['message'], 'IPs on the login block list now: 2'), 'Empty event table lines wrong');
verify(has($quiet['message'], '- None. Everything is up to date.'), 'No updates line wrong');
verify(has($quiet['message'], 'Vulnerability scan: never run') && has($quiet['message'], 'Plugin file integrity: not checked yet.'), 'Missing scan lines wrong');
verify(has($GLOBALS['wpdb']->queries[0], "time >= '" . gmdate('Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS) . "'"), 'Events must be counted from 7 days ago, in UTC');
verify(count($GLOBALS['wpdb']->queries) === 1, 'Top IPs must not be queried when nothing was blocked');

// A busy week with findings.
$GLOBALS['event_rows'] = array(
    array('event_type' => 'blocked', 'category' => 'brute_force', 'total' => '120'),
    array('event_type' => 'blocked', 'category' => 'complex', 'total' => '30'),
    array('event_type' => 'blocked', 'category' => 'auto_block', 'total' => '2'),
    array('event_type' => 'login', 'category' => 'login_success', 'total' => '9'),
);
$GLOBALS['ip_rows'] = array(array('ip' => '203.0.113.7', 'country' => 'Indonesia', 'total' => '80'), array('ip' => '198.51.100.2', 'country' => null, 'total' => '5'));
$GLOBALS['transients'] = array(
    'update_core' => (object) array('updates' => array((object) array('response' => 'upgrade', 'current' => '6.7.1'))),
    'update_plugins' => (object) array('response' => array('akismet/akismet.php' => (object) array('new_version' => '5.3'), 'gone/gone.php' => (object) array('new_version' => '2.0'))),
    'update_themes' => (object) array('response' => array('twentytwenty' => array('new_version' => '2.8'))),
);
$GLOBALS['tk']['vulnerability_scan_report'] = array('time' => $now - 10 * DAY_IN_SECONDS, 'summary' => array('critical' => 1, 'high' => 0, 'medium' => 2, 'low' => 0),
    'findings' => array(array('severity' => 'critical', 'component' => 'Contact Form 7', 'issue' => '3 known vulnerability advisories'), array('severity' => 'medium', 'component' => 'x', 'issue' => 'y')));
$GLOBALS['wp_options']['tk_fim_plugins_report'] = array('time' => $now - 3600, 'issues' => 4);
$busy = tk_weekly_summary_build($now);
$m = $busy['message'];
verify($busy['subject'] === '[Demo Site] Tool Kits weekly summary: needs attention', 'Busy subject wrong');
verify(has($m, "Needs attention\n  - WordPress update 6.7.1 is available.\n  - 1 critical or high vulnerability finding(s).\n  - 4 plugin file issue(s)."), 'Attention list wrong: ' . $m);
verify(has($m, '- Blocked requests: 152 (login attacks 120, firewall and scanners 30, auto-blocked IPs 2)') && has($m, '- Successful logins: 9'), 'Event counts wrong');
verify(has($m, "  - 203.0.113.7: 80 (Indonesia)\n  - 198.51.100.2: 5\n"), 'Top IPs wrong');
verify(has($m, '- WordPress 6.7 -> 6.7.1') && has($m, "- Plugins (2):\n  - Akismet 5.0 -> 5.3\n  - gone/gone.php ? -> 2.0") && has($m, "- Themes (1):\n  - Twenty Twenty 2.0 -> 2.8"), 'Update lines wrong');
verify(has($m, '- Vulnerability scan, 10 days ago: critical 1, high 0, medium 2, low 0') && has($m, '  - CRITICAL Contact Form 7: 3 known vulnerability advisories') && has($m, 'Run a new scan'), 'Vulnerability lines wrong');
verify(!has($m, 'MEDIUM x'), 'Only critical and high findings are listed');
verify(has($m, 'Plugin file integrity, today: 4 file issue(s).'), 'FIM line wrong');
verify(strlen($busy['subject'] . "\n\n" . $m) < 4000, 'Summary must fit a Telegram message');
$GLOBALS['tk']['fim_plugins_enabled'] = 0;
verify(has(tk_weekly_summary_build($now)['message'], 'Plugin file integrity: off.'), 'FIM off line wrong');

// Long lists are cut.
verify(tk_weekly_summary_list(range(1, 12)) === implode("\n", array_map(function ($i) { return '  - ' . $i; }, range(1, 10))) . "\n  - and 2 more", 'Long lists must be cut at 10');

// Cron sends once a week, only when enabled and alerts are on.
$GLOBALS['sent'] = array();
tk_weekly_summary_cron_run();
verify(count($GLOBALS['sent']) === 1 && has($GLOBALS['sent'][0][0], 'weekly summary'), 'Cron must send the summary');
tk_weekly_summary_cron_run();
verify(count($GLOBALS['sent']) === 1, 'A repeated cron run within 6 days must not send again');
$GLOBALS['wp_options'][TK_WEEKLY_SUMMARY_LAST_OPTION] = time() - 7 * DAY_IN_SECONDS;
$GLOBALS['alerts_on'] = false;
tk_weekly_summary_cron_run();
verify(count($GLOBALS['sent']) === 1, 'Master alert toggle off must stop the summary');
$GLOBALS['alerts_on'] = true;
$GLOBALS['tk']['weekly_summary_enabled'] = 0;
tk_weekly_summary_cron_run();
verify(count($GLOBALS['sent']) === 1, 'A disabled summary must not send');
$GLOBALS['tk']['weekly_summary_enabled'] = 1;
tk_weekly_summary_cron_run();
verify(count($GLOBALS['sent']) === 2, 'The next week must send again');

// Missing table.
$GLOBALS['table'] = false;
verify(has(tk_weekly_summary_build($now)['message'], 'No security events were recorded.'), 'A missing event table must not fail');

// Wiring.
$root = dirname(__DIR__);
$main = file_get_contents($root . '/tool-kits.php');
verify(has($main, "'weekly-summary.php'        => 'tk_weekly_summary_init'") && has($main, "'security-fim.php', 'weekly-summary.php'") && has($main, "'tk_weekly_summary_cron')"), 'Module, admin-only list or suspend hook missing');
verify(has(file_get_contents($root . '/includes/helpers.php'), "'weekly_summary_enabled' => 0,") && has(file_get_contents($root . '/includes/uninstall.php'), "'tk_weekly_summary_'"), 'Default or uninstall prefix missing');
$menu = file_get_contents($root . '/includes/admin-menu.php');
verify(has($menu, "tk_update_option('weekly_summary_enabled', !empty(\$_POST['weekly_summary_enabled']) ? 1 : 0);") && has($menu, "\$_POST['tk_alert_test'] === 'summary' ? tk_weekly_summary_build(time())") && has($menu, 'value="summary">Save &amp; Send Weekly Summary Now'), 'Alerts tab wiring missing');

echo 'PASS: ' . $checks . " weekly summary checks: Monday 08:00 schedule, quiet and busy weeks, attention list, updates, scans, Telegram size, once-a-week cron\n";
