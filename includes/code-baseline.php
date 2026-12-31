<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Integrity of code WordPress.org publishes no checksums for: themes, mu-plugins, files directly in wp-content
 * (drop-ins) and languages. Each group is compared with SHA-256 hashes an administrator approved. A scan never
 * approves anything, also after an update; it only stores what it saw so that exactly that can be approved.
 */
const TK_CODE_BASELINE_OPTION = 'tk_code_baseline';
const TK_CODE_REPORT_OPTION = 'tk_code_report';
const TK_CODE_SIGNATURE_OPTION = 'tk_code_alert_signature';
const TK_CODE_SECONDS = 20;
const TK_CODE_LIST_LIMIT = 50;

function tk_code_baseline_init(): void {
    add_action('admin_post_tk_code_scan', 'tk_code_scan_handler');
    add_action('admin_post_tk_code_approve', 'tk_code_approve_handler');
    add_action('tk_fim_plugins_cron', 'tk_code_cron_run', 30);
}

/** Group id => label, version, folder and whether subfolders belong to it. */
function tk_code_groups(): array {
    $groups = array();
    $roots = isset($GLOBALS['wp_theme_directories']) && is_array($GLOBALS['wp_theme_directories']) ? $GLOBALS['wp_theme_directories'] : array();
    $roots[] = get_theme_root();
    foreach (array_values(array_unique(array_map('untrailingslashit', $roots))) as $index => $root) {
        // Folders WordPress does not recognise as a theme are included: they are still reachable code.
        $prefix = 'theme' . ($index ? $index : '') . ':';
        foreach ((array) (is_dir($root) ? @scandir($root) : array()) as $name) {
            if ($name === false || $name === '.' || $name === '..' || !is_dir($root . '/' . $name)) { continue; }
            $theme = wp_get_theme($name, $root);
            $groups[$prefix . $name] = array('label' => 'Theme: ' . ($theme->exists() ? $theme->get('Name') : $name . ' (not a valid theme)'), 'version' => (string) $theme->get('Version'), 'path' => $root . '/' . $name, 'deep' => true);
        }
        $groups['theme-files' . ($index ? $index : '')] = array('label' => 'Files directly in the themes folder', 'version' => '', 'path' => $root, 'deep' => false);
    }
    $groups['mu-plugins'] = array('label' => 'Must-use plugins', 'version' => '', 'path' => untrailingslashit(WPMU_PLUGIN_DIR), 'deep' => true);
    $groups['content-files'] = array('label' => 'Drop-ins and files directly in wp-content', 'version' => '', 'path' => untrailingslashit(WP_CONTENT_DIR), 'deep' => false);
    $groups['languages'] = array('label' => 'Languages', 'version' => '', 'path' => untrailingslashit(WP_LANG_DIR), 'deep' => true);
    return $groups;
}

/** SHA-256 per code file. Symlinks are recorded by target and never followed. */
function tk_code_snapshot(string $id, array $group, float $deadline): array {
    $result = array('hashes' => array(), 'unreadable' => array(), 'complete' => true);
    if (!is_dir($group['path'])) { return $result; }
    $stack = array('');
    while (!empty($stack)) {
        $directory = array_pop($stack);
        $entries = @scandir($group['path'] . '/' . $directory);
        if (!is_array($entries)) { $result['unreadable'][] = $directory === '' ? '/' : $directory; continue; }
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') { continue; }
            if (microtime(true) > $deadline) { $result['complete'] = false; return $result; }
            $rel = $directory . $entry;
            $path = $group['path'] . '/' . $rel;
            if (is_link($path)) {
                if ($group['deep'] || !is_dir($path)) { $result['hashes'][$rel] = 'link:' . hash('sha256', (string) @readlink($path)); }
            } elseif (is_dir($path)) {
                if ($group['deep'] && $entry !== '.git' && $entry !== 'node_modules') { $stack[] = $rel . '/'; }
            } elseif (tk_fim_is_code_file($rel)) {
                // Translation updates regenerate these; the malware scanner still reads them.
                if ($id === 'languages' && substr($rel, -9) === '.l10n.php') { continue; }
                $hash = is_readable($path) ? @hash_file('sha256', $path) : false;
                if ($hash === false) { $result['unreadable'][] = $rel; } else { $result['hashes'][$rel] = $hash; }
            }
        }
    }
    ksort($result['hashes']);
    return $result;
}

function tk_code_fingerprint(array $row): string {
    return hash('sha256', (string) wp_json_encode(array($row['version'], !empty($row['removed']), $row['hashes'] ?? array())));
}

function tk_code_scan(float $seconds = TK_CODE_SECONDS): array {
    $baselines = get_option(TK_CODE_BASELINE_OPTION, array());
    $baselines = is_array($baselines) ? $baselines : array();
    $groups = tk_code_groups();
    $report = array('time' => time(), 'groups' => array());
    $deadline = microtime(true) + $seconds;
    foreach ($groups as $id => $group) {
        $id = (string) $id;
        $snapshot = tk_code_snapshot($id, $group, $deadline);
        $baseline = isset($baselines[$id]['hashes']) && is_array($baselines[$id]['hashes']) ? $baselines[$id] : null;
        if ($baseline === null && empty($snapshot['hashes']) && empty($snapshot['unreadable']) && $snapshot['complete']) { continue; }
        $row = array('label' => $group['label'], 'version' => $group['version'], 'files' => count($snapshot['hashes']), 'unreadable' => count($snapshot['unreadable']), 'note' => '');
        if (!$snapshot['complete']) {
            $report['groups'][$id] = $row + array('status' => 'INCOMPLETE', 'note' => '');
            $report['groups'][$id]['note'] = 'The time limit was reached before every file was checked.';
            continue;
        }
        if ($baseline === null) {
            $row['status'] = 'NOT_APPROVED';
        } else {
            $old = $baseline['hashes'];
            $diff = array('changed' => array(), 'added' => array(), 'missing' => array());
            foreach ($snapshot['hashes'] as $rel => $hash) {
                if (!isset($old[$rel])) { $diff['added'][] = (string) $rel; } elseif ($old[$rel] !== $hash) { $diff['changed'][] = (string) $rel; }
            }
            foreach (array_keys(array_diff_key($old, $snapshot['hashes'])) as $rel) {
                $hidden = array_filter($snapshot['unreadable'], function ($entry) use ($rel) { return $entry === (string) $rel || $entry === '/' || (substr($entry, -1) === '/' && strpos((string) $rel, $entry) === 0); });
                if (empty($hidden)) { $diff['missing'][] = (string) $rel; }
            }
            foreach ($diff as $kind => $list) {
                $row[$kind . '_count'] = count($list);
                $row[$kind] = array_slice($list, 0, TK_CODE_LIST_LIMIT);
            }
            if ((string) $baseline['version'] !== $group['version']) {
                $row['note'] = sprintf('Version changed from %s to %s since the approval.', $baseline['version'] !== '' ? $baseline['version'] : 'unknown', $group['version'] !== '' ? $group['version'] : 'unknown');
            }
            $row['status'] = array_filter($diff) || $row['note'] !== '' ? 'CHANGED' : 'OK';
            $row['approved_at'] = (int) ($baseline['approved_at'] ?? 0);
            $row['approved_by'] = (int) ($baseline['approved_by'] ?? 0);
        }
        if (!empty($snapshot['unreadable'])) {
            $row['note'] = trim($row['note'] . sprintf(' %d file(s) or folder(s) could not be read, so this group cannot be approved.', count($snapshot['unreadable'])));
            if ($row['status'] !== 'CHANGED') { $row['status'] = 'INCOMPLETE'; }
        } elseif ($row['status'] !== 'OK') {
            $row['hashes'] = $snapshot['hashes'];
            $row['fingerprint'] = tk_code_fingerprint($row);
        }
        $report['groups'][$id] = $row;
    }
    foreach (array_diff_key($baselines, $groups) as $id => $baseline) {
        $row = array('label' => (string) ($baseline['label'] ?? $id), 'version' => (string) ($baseline['version'] ?? ''), 'files' => 0, 'unreadable' => 0, 'status' => 'CHANGED', 'removed' => true, 'note' => 'This folder was removed since the approval.');
        $row['fingerprint'] = tk_code_fingerprint($row);
        $report['groups'][$id] = $row;
    }
    update_option(TK_CODE_REPORT_OPTION, $report, false);
    return $report;
}

/** Approves the files recorded by the last scan, provided that is still the report the administrator reviewed. */
function tk_code_approve(string $id, string $fingerprint): bool {
    $report = get_option(TK_CODE_REPORT_OPTION, array());
    $row = is_array($report) ? ($report['groups'][$id] ?? null) : null;
    if (!is_array($row) || empty($row['fingerprint']) || !hash_equals((string) $row['fingerprint'], $fingerprint)) { return false; }
    $baselines = get_option(TK_CODE_BASELINE_OPTION, array());
    $baselines = is_array($baselines) ? $baselines : array();
    if (!empty($row['removed'])) {
        unset($baselines[$id], $report['groups'][$id]);
    } else {
        $approval = array('approved_by' => get_current_user_id(), 'approved_at' => time());
        $baselines[$id] = array('label' => $row['label'], 'version' => $row['version'], 'hashes' => $row['hashes']) + $approval;
        $report['groups'][$id] = array('label' => $row['label'], 'version' => $row['version'], 'files' => $row['files'], 'unreadable' => 0, 'note' => '', 'status' => 'OK') + $approval;
    }
    update_option(TK_CODE_BASELINE_OPTION, $baselines, false);
    update_option(TK_CODE_REPORT_OPTION, $report, false);
    return true;
}

function tk_code_redirect(string $message, string $status = 'ok'): void {
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-monitoring', 'tk_fim_status' => $status, 'tk_fim_msg' => rawurlencode($message)), admin_url('admin.php')) . '#integrity');
    exit;
}

function tk_code_scan_handler(): void {
    tk_require_admin_post('tk_code_scan');
    $counts = array_count_values(array_column(tk_code_scan()['groups'], 'status'));
    tk_code_redirect(sprintf('Theme and custom code scan completed. Changed: %d, not approved: %d, incomplete: %d.', $counts['CHANGED'] ?? 0, $counts['NOT_APPROVED'] ?? 0, $counts['INCOMPLETE'] ?? 0));
}

function tk_code_approve_handler(): void {
    tk_require_admin_post('tk_code_approve');
    tk_require_site_admin();
    $posted = isset($_POST['groups']) && is_array($_POST['groups']) ? wp_unslash($_POST['groups']) : array();
    $selected = isset($_POST['selected']) && is_array($_POST['selected']) ? wp_unslash($_POST['selected']) : array();
    $approved = array();
    $stale = 0;
    foreach ($selected as $id) {
        if (!is_string($id)) { continue; }
        if (is_string($posted[$id] ?? null) && tk_code_approve($id, $posted[$id])) { $approved[] = $id; } else { $stale++; }
    }
    if (!empty($approved)) { tk_toolkits_audit_log('code_baseline_approve', array('groups' => array_slice($approved, 0, 50), 'count' => count($approved))); }
    if ($stale > 0) { tk_code_redirect(sprintf('%d group(s) approved. %d changed after this page was loaded; review the current report first.', count($approved), $stale), 'fail'); }
    tk_code_redirect(empty($approved) ? 'Select at least one group to approve.' : sprintf('%d group(s) approved as the reference.', count($approved)), empty($approved) ? 'fail' : 'ok');
}

/** Only groups with an approved baseline can raise an alert, once per distinct set of changes. */
function tk_code_cron_run(): void {
    if (!tk_get_option('fim_plugins_enabled', 1)) { return; }
    $lines = array();
    $state = array();
    foreach (tk_code_scan()['groups'] as $id => $row) {
        if ($row['status'] !== 'CHANGED') { continue; }
        $text = $row['label'] . ($row['version'] !== '' ? ' ' . $row['version'] : '') . ($row['note'] !== '' ? "\n" . $row['note'] : '');
        foreach (array('changed' => 'Changed', 'added' => 'Added', 'missing' => 'Missing') as $kind => $label) {
            if (!empty($row[$kind])) {
                $more = (int) $row[$kind . '_count'] - 10;
                $text .= "\n" . $label . ":\n- " . implode("\n- ", array_slice($row[$kind], 0, 10)) . ($more > 0 ? "\n- ... and {$more} more" : '');
            }
        }
        $lines[] = $text;
        $state[] = $id . ':' . ($row['fingerprint'] ?? $text);
    }
    if (empty($lines)) { delete_option(TK_CODE_SIGNATURE_OPTION); return; }
    $email = tk_get_option('monitoring_alert_email', '');
    $signature = sha1(implode("\n", $state));
    if (!is_string($email) || $email === '' || get_option(TK_CODE_SIGNATURE_OPTION, '') === $signature) { return; }
    wp_mail($email, 'Tool Kits: Theme and custom code integrity alert', "Files differ from the version an administrator approved:\n\n" . implode("\n\n", $lines)
        . "\n\nAn update also causes this. Review the files, then approve them under Tool Kits > Monitoring > Integrity.");
    update_option(TK_CODE_SIGNATURE_OPTION, $signature, false);
}

function tk_code_render(): void {
    $report = get_option(TK_CODE_REPORT_OPTION, array());
    $rows = is_array($report) && isset($report['groups']) && is_array($report['groups']) ? $report['groups'] : array();
    $labels = array('OK' => __('Matches approval', 'tool-kits'), 'CHANGED' => __('Changed', 'tool-kits'), 'NOT_APPROVED' => __('Not approved', 'tool-kits'), 'INCOMPLETE' => __('Not fully checked', 'tool-kits'));
    $pending = array_filter($rows, function ($row) { return !empty($row['fingerprint']); });
    ?>
    <h3 style="margin-top:28px;"><?php esc_html_e('Themes, Must-Use Plugins and Drop-ins', 'tool-kits'); ?></h3>
    <p><?php esc_html_e('WordPress.org has no checksums for these files, so they are compared with a version you approve. Approve only files from a source you trust: the first scan does not prove that they are clean. After an update, review and approve again.', 'tool-kits'); ?></p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
        <?php tk_nonce_field('tk_code_scan'); ?>
        <input type="hidden" name="action" value="tk_code_scan">
        <button class="button button-primary"><?php esc_html_e('Scan Themes and Custom Code', 'tool-kits'); ?></button>
    </form>
    <?php if (empty($rows)) { return; } ?>
    <p><strong><?php esc_html_e('Last Scan:', 'tool-kits'); ?></strong> <?php echo esc_html(date_i18n('Y-m-d H:i:s', (int) $report['time'])); ?></p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php tk_nonce_field('tk_code_approve'); ?>
        <input type="hidden" name="action" value="tk_code_approve">
        <div class="tk-table-scroll">
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Approve', 'tool-kits'); ?></th><th><?php esc_html_e('Code', 'tool-kits'); ?></th><th><?php esc_html_e('Status', 'tool-kits'); ?></th><th><?php esc_html_e('Findings', 'tool-kits'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $id => $row) : $name = $row['label']; ?>
                    <tr>
                        <td><?php if (!empty($row['fingerprint'])) : ?>
                            <input type="hidden" name="groups[<?php echo esc_attr((string) $id); ?>]" value="<?php echo esc_attr($row['fingerprint']); ?>">
                            <input type="checkbox" name="selected[]" value="<?php echo esc_attr((string) $id); ?>" aria-label="<?php echo esc_attr(sprintf(__('Approve %s', 'tool-kits'), $name)); ?>">
                        <?php else : ?>-<?php endif; ?></td>
                        <td><strong><?php echo esc_html($name); ?></strong> <?php if ($row['version'] !== '') : ?><code><?php echo esc_html($row['version']); ?></code><?php endif; ?><br><span class="description"><?php echo esc_html(sprintf(__('%d code files', 'tool-kits'), (int) $row['files'])); ?></span></td>
                        <td><span class="tk-badge <?php echo $row['status'] === 'OK' ? 'tk-on' : 'tk-warn'; ?>"><?php echo esc_html($labels[$row['status']] ?? $row['status']); ?></span>
                            <?php if (!empty($row['approved_at'])) : $user = get_userdata((int) $row['approved_by']); ?><br><span class="description"><?php echo esc_html(sprintf(__('Approved %1$s by %2$s', 'tool-kits'), date_i18n('Y-m-d H:i', (int) $row['approved_at']), $user ? $user->user_login : __('unknown', 'tool-kits'))); ?></span><?php endif; ?></td>
                        <td><?php if ($row['note'] !== '') : ?><p style="margin:0 0 6px;"><?php echo esc_html($row['note']); ?></p><?php endif; ?>
                            <?php foreach (array('changed' => __('Changed', 'tool-kits'), 'added' => __('Added', 'tool-kits'), 'missing' => __('Missing', 'tool-kits')) as $kind => $label) : if (empty($row[$kind])) { continue; } ?>
                                <details><summary><?php echo esc_html($label . ' (' . (int) $row[$kind . '_count'] . ')'); ?></summary><?php foreach ($row[$kind] as $file) : ?><code><?php echo esc_html($file); ?></code><br><?php endforeach; ?>
                                <?php if ((int) $row[$kind . '_count'] > count($row[$kind])) { echo esc_html(sprintf(__('... and %d more', 'tool-kits'), (int) $row[$kind . '_count'] - count($row[$kind]))); } ?></details>
                            <?php endforeach; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($pending)) : ?><p><button class="button"><?php esc_html_e('Approve Selected', 'tool-kits'); ?></button></p><?php endif; ?>
    </form>
    <?php
}
