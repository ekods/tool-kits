<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Weekly summary: blocked traffic, logins, waiting updates and the latest scan results, sent once a week through the
 * alert channels (email, webhook, Telegram).
 */

const TK_WEEKLY_SUMMARY_HOOK = 'tk_weekly_summary_cron';
const TK_WEEKLY_SUMMARY_LAST_OPTION = 'tk_weekly_summary_last_sent';

function tk_weekly_summary_init(): void {
    add_action(TK_WEEKLY_SUMMARY_HOOK, 'tk_weekly_summary_cron_run');
    add_action('admin_init', 'tk_weekly_summary_sync_schedule');
}

function tk_weekly_summary_enabled(): bool {
    return (int) tk_get_option('weekly_summary_enabled', 0) === 1;
}

/** Next Monday 08:00 in the site's timezone. */
function tk_weekly_summary_next_run(int $now): int {
    $next = (new DateTimeImmutable('@' . $now))->setTimezone(wp_timezone())->modify('next monday')->setTime(8, 0);
    return $next->getTimestamp();
}

function tk_weekly_summary_sync_schedule(): void {
    $scheduled = wp_next_scheduled(TK_WEEKLY_SUMMARY_HOOK);
    if (tk_weekly_summary_enabled()) {
        if (!$scheduled) {
            wp_schedule_event(tk_weekly_summary_next_run(time()), 'weekly', TK_WEEKLY_SUMMARY_HOOK);
        }
    } elseif ($scheduled) {
        wp_clear_scheduled_hook(TK_WEEKLY_SUMMARY_HOOK);
    }
}

function tk_weekly_summary_cron_run(): void {
    if (!tk_weekly_summary_enabled() || !tk_security_alert_enabled()) {
        return;
    }
    // WP-Cron can run a late event twice; one summary per week is enough.
    if (time() - (int) get_option(TK_WEEKLY_SUMMARY_LAST_OPTION, 0) < 6 * DAY_IN_SECONDS) {
        return;
    }
    update_option(TK_WEEKLY_SUMMARY_LAST_OPTION, time(), false);
    $summary = tk_weekly_summary_build(time());
    tk_security_alert_send($summary['subject'], $summary['message']);
}

function tk_weekly_summary_event_counts(int $since): array {
    $counts = array('blocked' => 0, 'categories' => array(), 'logins' => 0, 'top_ips' => array(), 'recorded' => false);
    if (!tk_security_events_table_exists()) {
        return $counts;
    }
    global $wpdb;
    $table = tk_security_events_table();
    $from = gmdate('Y-m-d H:i:s', $since);
    $rows = $wpdb->get_results($wpdb->prepare("SELECT event_type, category, COUNT(*) AS total FROM {$table} WHERE time >= %s GROUP BY event_type, category", $from), ARRAY_A);
    foreach ((array) $rows as $row) {
        $counts['recorded'] = true;
        if ($row['event_type'] === 'login') {
            $counts['logins'] += (int) $row['total'];
            continue;
        }
        $counts['blocked'] += (int) $row['total'];
        $category = (string) $row['category'];
        $counts['categories'][$category] = ($counts['categories'][$category] ?? 0) + (int) $row['total'];
    }
    if ($counts['blocked'] > 0) {
        $counts['top_ips'] = (array) $wpdb->get_results($wpdb->prepare("SELECT ip, MAX(country) AS country, COUNT(*) AS total FROM {$table} WHERE time >= %s AND event_type <> 'login' AND ip <> '' GROUP BY ip ORDER BY total DESC LIMIT 5", $from), ARRAY_A);
    }
    arsort($counts['categories']);
    return $counts;
}

/** Updates WordPress already knows about; no network request. */
function tk_weekly_summary_updates(): array {
    $updates = array('core' => '', 'plugins' => array(), 'themes' => array());
    $core = get_site_transient('update_core');
    foreach ((array) ($core->updates ?? array()) as $offer) {
        if (($offer->response ?? '') === 'upgrade') {
            $updates['core'] = (string) ($offer->current ?? '');
            break;
        }
    }
    $plugins = get_site_transient('update_plugins');
    if (!empty($plugins->response)) {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $installed = get_plugins();
        foreach ((array) $plugins->response as $file => $offer) {
            $name = (string) ($installed[$file]['Name'] ?? $file);
            $updates['plugins'][] = $name . ' ' . (string) ($installed[$file]['Version'] ?? '?') . ' -> ' . (string) ($offer->new_version ?? '?');
        }
    }
    $themes = get_site_transient('update_themes');
    foreach ((array) ($themes->response ?? array()) as $stylesheet => $offer) {
        $theme = wp_get_theme((string) $stylesheet);
        $updates['themes'][] = ($theme->exists() ? (string) $theme->get('Name') : (string) $stylesheet) . ' ' . ($theme->exists() ? (string) $theme->get('Version') : '?') . ' -> ' . (string) ($offer['new_version'] ?? '?');
    }
    return $updates;
}

function tk_weekly_summary_list(array $items, int $limit = 10): string {
    $lines = array_map(function ($item) { return '  - ' . $item; }, array_slice($items, 0, $limit));
    if (count($items) > $limit) {
        $lines[] = sprintf('  - and %d more', count($items) - $limit);
    }
    return implode("\n", $lines);
}

function tk_weekly_summary_age(int $time, int $now): string {
    $days = (int) floor(max(0, $now - $time) / DAY_IN_SECONDS);
    return $days === 0 ? 'today' : ($days === 1 ? '1 day ago' : $days . ' days ago');
}

/** @return array{subject: string, message: string} */
function tk_weekly_summary_build(int $now): array {
    $since = $now - 7 * DAY_IN_SECONDS;
    $site = (string) get_bloginfo('name');
    $attention = array();
    $sections = array();

    $events = tk_weekly_summary_event_counts($since);
    $labels = array('brute_force' => 'login attacks', 'login_check' => 'login checks', 'auto_block' => 'auto-blocked IPs', 'blocklist' => 'IP blocklist', 'complex' => 'firewall and scanners');
    $lines = array();
    if (!$events['recorded']) {
        $lines[] = '- No security events were recorded.';
    } else {
        $parts = array();
        foreach ($events['categories'] as $category => $total) {
            $parts[] = ($labels[$category] ?? $category) . ' ' . $total;
        }
        $lines[] = '- Blocked requests: ' . $events['blocked'] . ($parts ? ' (' . implode(', ', $parts) . ')' : '');
        $lines[] = '- Successful logins: ' . $events['logins'];
        if ($events['top_ips']) {
            $lines[] = '- Most blocked IPs:';
            $lines[] = tk_weekly_summary_list(array_map(function ($row) {
                return $row['ip'] . ': ' . (int) $row['total'] . ($row['country'] !== '' && $row['country'] !== null ? ' (' . $row['country'] . ')' : '');
            }, $events['top_ips']));
        }
    }
    $lines[] = '- IPs on the login block list now: ' . count(tk_rate_limit_blocked_ips());
    $sections[] = "Security, last 7 days\n" . implode("\n", $lines);

    $updates = tk_weekly_summary_updates();
    $lines = array();
    if ($updates['core'] !== '') {
        $lines[] = '- WordPress ' . get_bloginfo('version') . ' -> ' . $updates['core'];
        $attention[] = 'WordPress update ' . $updates['core'] . ' is available.';
    }
    if ($updates['plugins']) {
        $lines[] = '- Plugins (' . count($updates['plugins']) . "):\n" . tk_weekly_summary_list($updates['plugins']);
    }
    if ($updates['themes']) {
        $lines[] = '- Themes (' . count($updates['themes']) . "):\n" . tk_weekly_summary_list($updates['themes']);
    }
    $sections[] = "Updates waiting\n" . ($lines ? implode("\n", $lines) : '- None. Everything is up to date.');

    $lines = array();
    $report = tk_get_option('vulnerability_scan_report', array());
    if (!is_array($report) || empty($report['time'])) {
        $lines[] = '- Vulnerability scan: never run. Run it under Tool Kits > Vulnerability Scanner.';
    } else {
        $summary = (array) ($report['summary'] ?? array());
        $urgent = array();
        foreach ((array) ($report['findings'] ?? array()) as $finding) {
            if (in_array($finding['severity'] ?? '', array('critical', 'high'), true)) {
                $urgent[] = strtoupper((string) $finding['severity']) . ' ' . (string) ($finding['component'] ?? '') . ': ' . (string) ($finding['issue'] ?? '');
            }
        }
        $line = '- Vulnerability scan, ' . tk_weekly_summary_age((int) $report['time'], $now) . ': ';
        $parts = array();
        foreach (array('critical', 'high', 'medium', 'low') as $severity) {
            $parts[] = $severity . ' ' . (int) ($summary[$severity] ?? 0);
        }
        $lines[] = $line . implode(', ', $parts);
        if ($urgent) {
            $lines[] = tk_weekly_summary_list($urgent, 5);
            $attention[] = count($urgent) . ' critical or high vulnerability finding(s).';
        }
        if ($now - (int) $report['time'] > 7 * DAY_IN_SECONDS) {
            $lines[] = '  Run a new scan for current results.';
        }
    }
    if (!tk_get_option('fim_plugins_enabled', 1)) {
        $lines[] = '- Plugin file integrity: off.';
    } else {
        $fim = get_option('tk_fim_plugins_report', array());
        if (!is_array($fim) || empty($fim['time'])) {
            $lines[] = '- Plugin file integrity: not checked yet.';
        } else {
            $issues = (int) ($fim['issues'] ?? 0);
            $lines[] = '- Plugin file integrity, ' . tk_weekly_summary_age((int) $fim['time'], $now) . ': ' . ($issues > 0 ? $issues . ' file issue(s). Review them under Tool Kits > Monitoring > Integrity.' : 'no changes.');
            if ($issues > 0) {
                $attention[] = $issues . ' plugin file issue(s).';
            }
        }
    }
    $sections[] = "Scans\n" . implode("\n", $lines);

    $tz = wp_timezone();
    $period = (new DateTimeImmutable('@' . $since))->setTimezone($tz)->format('Y-m-d') . ' to ' . (new DateTimeImmutable('@' . $now))->setTimezone($tz)->format('Y-m-d');
    $head = 'Site: ' . $site . ' (' . home_url('/') . ")\nPeriod: " . $period;
    if ($attention) {
        $head .= "\n\nNeeds attention\n" . tk_weekly_summary_list($attention);
    }
    $message = $head . "\n\n" . implode("\n\n", $sections) . "\n\nTurn this summary off under Tool Kits > Access & License > Alerts.";

    return array(
        'subject' => sprintf('[%s] Tool Kits weekly summary%s', $site, $attention ? ': needs attention' : ''),
        'message' => $message,
    );
}
