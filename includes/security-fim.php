<?php
if (!defined('ABSPATH')) { exit; }

function tk_fim_init() {
    add_action('admin_post_tk_fim_scan', 'tk_fim_scan_handler');
    add_action('admin_post_tk_fim_clear', 'tk_fim_clear_handler');
    add_action('admin_post_tk_fim_plugins_scan', 'tk_fim_plugins_scan_handler');
    add_action('admin_post_tk_fim_plugins_settings', 'tk_fim_plugins_settings_handler');
    add_action('admin_post_tk_fim_plugins_accept', 'tk_fim_plugins_accept_handler');
    add_action('admin_post_tk_fim_plugins_approve', 'tk_fim_plugins_approve_handler');
    add_action('tk_fim_plugins_cron', 'tk_fim_plugins_cron_run');
    add_action('tk_fim_plugins_cron', 'tk_fim_core_cron_run', 20);
    add_action('admin_init', 'tk_fim_plugins_sync_schedule');
    add_action('upgrader_process_complete', 'tk_fim_plugins_forget_updated', 10, 2);
}

function tk_fim_scan_handler() {
    tk_require_admin_post('tk_fim_scan');
    $result = tk_fim_core_scan();
    wp_safe_redirect(add_query_arg(array(
        'page' => 'tool-kits-monitoring',
        'tk_fim_status' => $result['ok'] ? 'ok' : 'fail',
        'tk_fim_msg' => $result['message'],
    ), admin_url('admin.php')) . '#integrity');
    exit;
}

// Compares core files with the WordPress.org checksums and saves the result for the Integrity tab.
function tk_fim_core_scan(): array {
    global $wp_version;
    $locale = get_locale();
    $api_url = 'https://api.wordpress.org/core/checksums/1.0/?version=' . $wp_version . '&locale=' . $locale;
    
    $response = wp_remote_get($api_url, array('sslverify' => true, 'timeout' => 15));
    
    if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
        return array('ok' => false, 'files' => array(), 'message' => 'Failed to reach WordPress.org checksums API. ' . (is_wp_error($response) ? $response->get_error_message() : ''));
    }
    
    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);
    
    if (empty($data['checksums']) || !is_array($data['checksums'])) {
        return array('ok' => false, 'files' => array(), 'message' => 'Invalid checksum data received.');
    }
    
    $checksums = $data['checksums'];
    $altered_files = array();
    
    foreach ($checksums as $file => $expected_hash) {
        $file_path = ABSPATH . $file;
        if (!file_exists($file_path)) {
            // Content bundles and distribution documentation may be intentionally removed.
            if (strpos($file, 'wp-content/') !== 0 && !in_array($file, array('readme.html', 'license.txt', 'wp-config-sample.php'), true)) {
                $altered_files[] = $file . ' (missing)';
            }
            continue;
        }
        if (!is_file($file_path) || !is_readable($file_path)) {
            $altered_files[] = $file . ' (unreadable)';
            continue;
        }
        
        $actual_hash = md5_file($file_path);
        if ($actual_hash !== $expected_hash) {
            $altered_files[] = $file;
        }
    }
    
    foreach (tk_fim_core_unexpected_files($checksums) as $file) {
        $altered_files[] = $file . ' (unexpected)';
    }

    tk_update_option('tk_fim_last_scan_result', $altered_files);
    tk_update_option('tk_fim_last_scan_time', time());
    
    return array('ok' => true, 'files' => $altered_files, 'message' => 'File integrity scan completed. ' . count($altered_files) . ' integrity issues found.');
}

// Code files and symlinks in wp-admin and wp-includes that WordPress does not ship: a common place to hide a web shell.
function tk_fim_core_unexpected_files(array $checksums): array {
    $unexpected = array();
    $root = rtrim(ABSPATH, '/\\');
    $stack = array('wp-admin', 'wp-includes');
    while (!empty($stack)) {
        $directory = array_pop($stack);
        $entries = is_dir($root . '/' . $directory) ? @scandir($root . '/' . $directory) : array();
        if (!is_array($entries)) {
            $unexpected[] = $directory . '/ (unreadable folder)';
            continue;
        }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $rel = $directory . '/' . $entry;
            if (!is_link($root . '/' . $rel) && is_dir($root . '/' . $rel)) {
                $stack[] = $rel;
            } elseif (!isset($checksums[$rel]) && (is_link($root . '/' . $rel) || tk_fim_is_code_file($rel))) {
                $unexpected[] = $rel;
            }
        }
    }
    sort($unexpected);
    return $unexpected;
}

// Runs with the daily plugin scan. A failed checksum download keeps the last result and sends nothing.
function tk_fim_core_cron_run(): void {
    if (!tk_get_option('fim_plugins_enabled', 1)) {
        return;
    }
    $result = tk_fim_core_scan();
    if (!$result['ok']) {
        return;
    }
    if (empty($result['files'])) {
        delete_option('tk_fim_core_alert_signature');
        return;
    }
    $email = tk_get_option('monitoring_alert_email', '');
    $signature = sha1(implode("\n", $result['files']));
    if (!is_string($email) || $email === '' || get_option('tk_fim_core_alert_signature', '') === $signature) {
        return;
    }
    $listed = array_slice($result['files'], 0, 50);
    $more = count($result['files']) - count($listed);
    wp_mail($email, 'Tool Kits: WordPress core integrity alert', "WordPress core files differ from the official release:\n\n- " . implode("\n- ", $listed)
        . ($more > 0 ? "\n- ... and {$more} more" : '') . "\n\nReview them under Tool Kits > Monitoring > Integrity. Reinstalling the same WordPress version restores changed and missing files; unexpected files must be reviewed separately.");
    update_option('tk_fim_core_alert_signature', $signature, false);
}

function tk_fim_clear_handler() {
    tk_require_admin_post('tk_fim_clear');
    
    tk_update_option('tk_fim_last_scan_result', array());
    tk_update_option('tk_fim_last_scan_time', 0);
    
    wp_safe_redirect(add_query_arg(array(
        'page' => 'tool-kits-monitoring',
        'tk_fim_status' => 'ok',
        'tk_fim_msg' => 'Scan results cleared.',
    ), admin_url('admin.php')) . '#integrity');
    exit;
}

function tk_fim_get_status() {
    return array(
        'last_scan' => (int) tk_get_option('tk_fim_last_scan_time', 0),
        'results'   => (array) tk_get_option('tk_fim_last_scan_result', array()),
    );
}

// Plugin file integrity. A plugin from WordPress.org is checked against the checksums of its
// release; any other plugin against a snapshot of its code files taken on its first scan.
// Both are kept per plugin and version, so the checksums are downloaded once per release.
const TK_FIM_PLUGINS_CHECKSUM_API = 'https://downloads.wordpress.org/plugin-checksums/';
const TK_FIM_PLUGINS_BASELINE_OPTION = 'tk_fim_plugin_baselines';
const TK_FIM_PLUGINS_REPORT_OPTION = 'tk_fim_plugins_report';
const TK_FIM_PLUGINS_SIGNATURE_OPTION = 'tk_fim_plugins_alert_signature';
const TK_FIM_PLUGINS_NETWORK_BUDGET = 20;
const TK_FIM_PLUGINS_LIST_LIMIT = 50;

function tk_fim_is_code_file(string $rel): bool {
    $name = strtolower(basename($rel));
    return $name === '.htaccess' || $name === '.user.ini'
        || (bool) preg_match('/\.(php\d?|phtml|pht|phps|phar|inc|m?js|cjs|html?|ico)$/', $name);
}

function tk_fim_plugin_files(string $file): array {
    $plugins_dir = rtrim(WP_PLUGIN_DIR, '/');
    if (strpos($file, '/') === false) {
        $path = $plugins_dir . '/' . $file;
        return is_file($path) ? array($file => $path) : array();
    }
    $root = $plugins_dir . '/' . dirname($file);
    $files = array();
    if (!is_dir($root)) {
        return $files;
    }
    $iterator = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        function ($item) {
            return !($item->isDir() && $item->getFilename() === '.git');
        }
    ));
    foreach ($iterator as $item) {
        if ($item->isFile()) {
            $path = $item->getPathname();
            $files[str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($root) + 1))] = $path;
        }
    }
    ksort($files);
    return $files;
}

// The release's md5 per file; false when WordPress.org has no checksums for it, null when the lookup failed.
function tk_fim_plugin_release_hashes(string $slug, string $version) {
    if ($slug === '' || $version === '' || !preg_match('/^[a-z0-9._-]+$/i', $slug . $version)) {
        return false;
    }
    $response = wp_remote_get(TK_FIM_PLUGINS_CHECKSUM_API . rawurlencode($slug) . '/' . rawurlencode($version) . '.json', array('timeout' => 10));
    if (is_wp_error($response)) {
        return null;
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    if ($code === 404) {
        return false;
    }
    $body = $code === 200 ? json_decode((string) wp_remote_retrieve_body($response), true) : null;
    if (!is_array($body) || !isset($body['files']) || !is_array($body['files'])) {
        return null;
    }
    $hashes = array();
    foreach ($body['files'] as $rel => $sums) {
        $md5 = is_array($sums) ? ($sums['md5'] ?? '') : '';
        if (is_string($rel) && $rel !== '' && (is_string($md5) || is_array($md5)) && !empty($md5)) {
            $hashes[$rel] = $md5;
        }
    }
    return empty($hashes) ? false : $hashes;
}

function tk_fim_plugin_snapshot(array $files): array {
    $hashes = array();
    foreach ($files as $rel => $path) {
        if (tk_fim_is_code_file($rel)) {
            $hash = @md5_file($path);
            if ($hash !== false) {
                $hashes[$rel] = $hash;
            }
        }
    }
    return $hashes;
}

function tk_fim_plugin_compare(array $hashes, array $files): array {
    $result = array('changed' => array(), 'added' => array(), 'missing' => array());
    foreach ($hashes as $rel => $expected) {
        if (!isset($files[$rel])) {
            $result['missing'][] = $rel;
            continue;
        }
        $actual = @md5_file($files[$rel]);
        if ($actual === false || !in_array($actual, (array) $expected, true)) {
            $result['changed'][] = $rel;
        }
    }
    foreach (array_keys($files) as $rel) {
        if (!isset($hashes[$rel]) && tk_fim_is_code_file((string) $rel)) {
            $result['added'][] = (string) $rel;
        }
    }
    return $result;
}

function tk_fim_plugins_run(): array {
    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $baselines = get_option(TK_FIM_PLUGINS_BASELINE_OPTION, array());
    $baselines = is_array($baselines) ? $baselines : array();
    $self = defined('TK_PATH') ? plugin_basename(TK_PATH . 'tool-kits.php') : '';
    $deadline = microtime(true) + TK_FIM_PLUGINS_NETWORK_BUDGET;
    $report = array('time' => time(), 'plugins' => array(), 'issues' => 0);
    $kept = array();

    foreach (get_plugins() as $file => $data) {
        if ($file === $self) {
            continue; // Tool Kits' own files are covered by tamper detection.
        }
        $version = (string) ($data['Version'] ?? '');
        $files = tk_fim_plugin_files($file);
        $entry = $baselines[$file] ?? null;
        if (!is_array($entry) || !isset($entry['version'], $entry['source']) || !is_array($entry['hashes'] ?? null)) {
            $entry = null;
        }
        $row = array('name' => (string) ($data['Name'] ?? $file), 'version' => $version, 'mode' => '', 'note' => '');

        // A new version of a WordPress.org plugin is verified against its own release.
        if (is_array($entry) && $entry['version'] !== $version && $entry['source'] === 'official') {
            $entry = null;
        }
        if (is_array($entry) && $entry['version'] !== $version) {
            $row['note'] = sprintf('Version changed from %s to %s outside the WordPress updater.', $entry['version'], $version);
        }

        if (!is_array($entry)) {
            $slug = strpos($file, '/') !== false ? dirname($file) : '';
            $release = microtime(true) < $deadline ? tk_fim_plugin_release_hashes($slug, $version) : null;
            if ($release === null) {
                $row['mode'] = 'unchecked';
                $report['plugins'][$file] = $row;
                continue;
            }
            if (is_array($release)) {
                $diff = tk_fim_plugin_compare($release, $files);
                $present = count($release) - count($diff['missing']);
                // A custom plugin can share a folder name with a WordPress.org plugin.
                if ($present > 0 && ($present - count($diff['changed'])) * 2 >= $present) {
                    $entry = array('version' => $version, 'source' => 'official', 'hashes' => $release);
                }
            }
            if (!is_array($entry)) {
                $kept[$file] = array('version' => $version, 'source' => 'local', 'hashes' => tk_fim_plugin_snapshot($files));
                $row['mode'] = 'new';
                $report['plugins'][$file] = $row;
                continue;
            }
        }

        $kept[$file] = $entry;
        $row['mode'] = $entry['source'];
        $row['approved'] = !empty($entry['approved_at']);
        $diff = tk_fim_plugin_compare($entry['hashes'], $files);
        $issues = count($diff['changed']) + count($diff['added']) + count($diff['missing']);
        foreach ($diff as $kind => $list) {
            $row[$kind . '_count'] = count($list);
            $row[$kind] = array_slice($list, 0, TK_FIM_PLUGINS_LIST_LIMIT);
        }
        $report['issues'] += $issues;
        $report['plugins'][$file] = $row;
    }

    // Plugins that were not reached keep their snapshot; removed plugins drop theirs.
    foreach ($report['plugins'] as $file => $row) {
        if ($row['mode'] === 'unchecked' && isset($baselines[$file])) {
            $kept[$file] = $baselines[$file];
        }
    }
    update_option(TK_FIM_PLUGINS_BASELINE_OPTION, $kept, false);
    update_option(TK_FIM_PLUGINS_REPORT_OPTION, $report, false);
    return $report;
}

function tk_fim_plugins_report_lines(array $report): array {
    $lines = array();
    foreach ((array) ($report['plugins'] ?? array()) as $row) {
        $parts = array();
        foreach (array('changed' => 'Changed', 'added' => 'Added', 'missing' => 'Missing') as $kind => $label) {
            if (!empty($row[$kind])) {
                $more = (int) ($row[$kind . '_count'] ?? 0) - count($row[$kind]);
                $parts[] = $label . ":\n- " . implode("\n- ", $row[$kind]) . ($more > 0 ? "\n- ... and {$more} more" : '');
            }
        }
        if (!empty($parts)) {
            $head = $row['name'] . ' ' . $row['version'] . ($row['mode'] === 'official' ? ' (compared with the WordPress.org release)' : ' (compared with the saved snapshot)');
            $lines[] = $head . ($row['note'] !== '' ? "\n" . $row['note'] : '') . "\n" . implode("\n", $parts);
        }
    }
    return $lines;
}

function tk_fim_plugins_cron_run(): void {
    if (!tk_get_option('fim_plugins_enabled', 1)) {
        return;
    }
    $lines = tk_fim_plugins_report_lines(tk_fim_plugins_run());
    if (empty($lines)) {
        delete_option(TK_FIM_PLUGINS_SIGNATURE_OPTION);
        return;
    }
    $email = tk_get_option('monitoring_alert_email', '');
    $body = "Plugin files differ from their release or saved snapshot:\n\n" . implode("\n\n", $lines)
        . "\n\nReview the files. If the changes are expected, accept them under Tool Kits > Monitoring > Integrity.";
    // Alert once per distinct change set.
    $signature = sha1($body);
    if (!is_string($email) || $email === '' || get_option(TK_FIM_PLUGINS_SIGNATURE_OPTION, '') === $signature) {
        return;
    }
    wp_mail($email, 'Tool Kits: Plugin file integrity alert', $body);
    update_option(TK_FIM_PLUGINS_SIGNATURE_OPTION, $signature, false);
}

function tk_fim_plugins_sync_schedule(): void {
    $scheduled = wp_next_scheduled('tk_fim_plugins_cron');
    if (tk_get_option('fim_plugins_enabled', 1)) {
        if (!$scheduled) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'tk_fim_plugins_cron');
        }
    } elseif ($scheduled) {
        wp_clear_scheduled_hook('tk_fim_plugins_cron');
    }
}

// An update through WordPress replaces the files; the next scan checks the new version afresh.
function tk_fim_plugins_forget_updated($upgrader, $hook_extra): void {
    if (!is_array($hook_extra) || ($hook_extra['type'] ?? '') !== 'plugin') {
        return;
    }
    $plugins = isset($hook_extra['plugins']) && is_array($hook_extra['plugins']) ? $hook_extra['plugins'] : array();
    if (!empty($hook_extra['plugin'])) {
        $plugins[] = $hook_extra['plugin'];
    }
    // Zip-upload replacement reports action 'install' without naming the plugin.
    if (empty($plugins) && is_object($upgrader) && method_exists($upgrader, 'plugin_info')) {
        $plugins[] = $upgrader->plugin_info();
    }
    $baselines = get_option(TK_FIM_PLUGINS_BASELINE_OPTION, array());
    if (!is_array($baselines)) {
        return;
    }
    $before = count($baselines);
    foreach ($plugins as $plugin) {
        unset($baselines[(string) $plugin]);
    }
    if (count($baselines) !== $before) {
        update_option(TK_FIM_PLUGINS_BASELINE_OPTION, $baselines, false);
    }
}

function tk_fim_plugins_redirect(string $message, string $status = 'ok'): void {
    wp_safe_redirect(add_query_arg(array(
        'page' => 'tool-kits-monitoring',
        'tk_fim_status' => $status,
        'tk_fim_msg' => $message,
    ), admin_url('admin.php')) . '#integrity');
    exit;
}

function tk_fim_plugins_scan_handler(): void {
    tk_require_admin_post('tk_fim_plugins_scan');
    $report = tk_fim_plugins_run();
    $unchecked = count(array_filter($report['plugins'], function ($row) { return $row['mode'] === 'unchecked'; }));
    $message = sprintf('Plugin integrity scan completed. %d issue(s) found.', $report['issues']);
    if ($unchecked > 0) {
        $message .= sprintf(' %d plugin(s) could not be checked yet; scan again to continue.', $unchecked);
    }
    tk_fim_plugins_redirect($message);
}

function tk_fim_plugins_settings_handler(): void {
    tk_require_admin_post('tk_fim_plugins_settings');
    tk_update_option('fim_plugins_enabled', !empty($_POST['fim_plugins_enabled']) ? 1 : 0);
    tk_fim_plugins_sync_schedule();
    tk_fim_plugins_redirect('Plugin integrity schedule saved.');
}

// Accepting replaces the reference of every plugin with findings by a snapshot of its current code files.
function tk_fim_plugins_accept_handler(): void {
    tk_require_admin_post('tk_fim_plugins_accept');
    tk_require_site_admin();
    tk_fim_plugins_accept();
    tk_toolkits_audit_log('plugin_baseline_accept');
    tk_fim_plugins_redirect('Current plugin files accepted as the new reference.');
}

function tk_fim_approval(): array {
    return array('approved_by' => function_exists('get_current_user_id') ? get_current_user_id() : 0, 'approved_at' => time());
}

// A snapshot is taken automatically on the first scan; approving records that an administrator trusts its source.
function tk_fim_plugins_approve_handler(): void {
    tk_require_admin_post('tk_fim_plugins_approve');
    tk_require_site_admin();
    $approved = tk_fim_plugins_approve();
    if ($approved > 0) {
        tk_toolkits_audit_log('plugin_baseline_approve', array('count' => $approved));
    }
    tk_fim_plugins_redirect(sprintf('%d plugin snapshot(s) approved. Plugins with findings were skipped.', $approved));
}

function tk_fim_plugins_approve(): int {
    $report = get_option(TK_FIM_PLUGINS_REPORT_OPTION, array());
    $baselines = get_option(TK_FIM_PLUGINS_BASELINE_OPTION, array());
    $approved = 0;
    foreach ((array) ($report['plugins'] ?? array()) as $file => $row) {
        $local = isset($baselines[$file]) && $baselines[$file]['source'] === 'local' && in_array($row['mode'], array('local', 'new'), true);
        if (!$local || !empty($baselines[$file]['approved_at']) || !empty($row['changed']) || !empty($row['added']) || !empty($row['missing']) || !empty($row['note'])) {
            continue;
        }
        $baselines[$file] = $baselines[$file] + tk_fim_approval();
        $report['plugins'][$file]['approved'] = true;
        $approved++;
    }
    if ($approved > 0) {
        update_option(TK_FIM_PLUGINS_BASELINE_OPTION, $baselines, false);
        update_option(TK_FIM_PLUGINS_REPORT_OPTION, $report, false);
    }
    return $approved;
}

function tk_fim_plugins_accept(): array {
    $report = get_option(TK_FIM_PLUGINS_REPORT_OPTION, array());
    $baselines = get_option(TK_FIM_PLUGINS_BASELINE_OPTION, array());
    $baselines = is_array($baselines) ? $baselines : array();
    foreach ((array) ($report['plugins'] ?? array()) as $file => $row) {
        if (!empty($row['changed']) || !empty($row['added']) || !empty($row['missing']) || !empty($row['note'])) {
            $baselines[$file] = array('version' => (string) $row['version'], 'source' => 'local', 'hashes' => tk_fim_plugin_snapshot(tk_fim_plugin_files((string) $file))) + tk_fim_approval();
        }
    }
    update_option(TK_FIM_PLUGINS_BASELINE_OPTION, $baselines, false);
    delete_option(TK_FIM_PLUGINS_SIGNATURE_OPTION);
    return tk_fim_plugins_run();
}
