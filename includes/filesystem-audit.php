<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Read-only filesystem audit: mode, owner, effective writability, writable parents and symlinks of the paths
 * WordPress uses. It never writes, probes or changes permissions, and never opens a file. Symlinks are listed, not followed.
 */
const TK_FS_AUDIT_OPTION = 'tk_fs_audit_report';
const TK_FS_AUDIT_MAX_ENTRIES = 50000;
const TK_FS_AUDIT_SECONDS = 10;
const TK_FS_AUDIT_LIST_LIMIT = 50;

function tk_fs_audit_init(): void {
    add_action('admin_post_tk_fs_audit', 'tk_fs_audit_handler');
}

function tk_fs_audit_handler(): void {
    tk_require_admin_post('tk_fs_audit');
    update_option(TK_FS_AUDIT_OPTION, tk_fs_audit_run(), false);
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-monitoring', 'tk_fs_audit' => 'done'), admin_url('admin.php')) . '#filesystem');
    exit;
}

/** Path shown in the report: relative to WordPress, or only the name when it lives outside. */
function tk_fs_audit_label(string $path): string {
    $path = rtrim(str_replace('\\', '/', $path), '/');
    $root = rtrim(str_replace('\\', '/', ABSPATH), '/');
    if ($path === $root) { return '/'; }
    return strpos($path, $root . '/') === 0 ? substr($path, strlen($root) + 1) : '(outside root) ' . basename($path);
}

/** Paths WordPress uses on this site. 'writable' marks folders that must accept uploads or temporary files. */
function tk_fs_audit_targets(): array {
    $root = rtrim(ABSPATH, '/\\');
    $content = rtrim(WP_CONTENT_DIR, '/\\');
    $uploads = wp_upload_dir(null, false);
    $targets = array(
        $root => array('type' => 'code'),
        $root . '/wp-admin' => array('type' => 'code', 'walk' => true),
        $root . '/wp-includes' => array('type' => 'code', 'walk' => true),
        $root . '/.htaccess' => array('type' => 'code'),
        $root . '/.user.ini' => array('type' => 'code'),
        $content => array('type' => 'code'),
        rtrim(WP_PLUGIN_DIR, '/\\') => array('type' => 'code', 'walk' => true),
        rtrim(WPMU_PLUGIN_DIR, '/\\') => array('type' => 'code', 'walk' => true),
        rtrim((string) get_theme_root(), '/\\') => array('type' => 'code', 'walk' => true),
        rtrim(WP_LANG_DIR, '/\\') => array('type' => 'code', 'walk' => true),
        $content . '/cache' => array('type' => 'writable'),
        $content . '/upgrade' => array('type' => 'writable'),
    );
    if (!empty($uploads['basedir'])) {
        $targets[rtrim((string) $uploads['basedir'], '/\\')] = array('type' => 'writable', 'walk' => true);
    }
    foreach (array('advanced-cache.php', 'object-cache.php', 'db.php', 'maintenance.php', 'sunrise.php') as $dropin) {
        if (file_exists($content . '/' . $dropin)) { $targets[$content . '/' . $dropin] = array('type' => 'code'); }
    }
    $config = tk_hardening_wp_config_path();
    if ($config !== '') { $targets[$config] = array('type' => 'secret'); }
    return $targets;
}

/** Facts about one path. null means the server did not reveal the value. */
function tk_fs_audit_inspect(string $path): array {
    $facts = array('exists' => false, 'link' => is_link($path), 'mode' => null, 'owner' => null, 'group' => null, 'writable' => false, 'parent_writable' => null);
    $stat = @lstat($path);
    if (!is_array($stat)) { return $facts; }
    $facts['exists'] = true;
    if (DIRECTORY_SEPARATOR === '/') { // Windows reports placeholder modes and owners.
        $facts['mode'] = $stat['mode'] & 07777;
        $facts['owner'] = (int) $stat['uid'];
        $facts['group'] = (int) $stat['gid'];
    }
    $facts['writable'] = is_writable($path);
    $parent = dirname($path);
    $facts['parent_writable'] = @is_dir($parent) ? is_writable($parent) : null;
    return $facts;
}

/**
 * Verdict for one path. $runtime is the uid PHP runs as, or null when unknown. A read-only mode is not reported
 * as protection while PHP owns the path, because the owner can change the mode back.
 */
function tk_fs_audit_evaluate(array $facts, string $type, ?int $runtime): array {
    if (!$facts['exists']) {
        return array('NOT_APPLICABLE', 'INFO', 'Not present on this site.');
    }
    if ($facts['link']) {
        return array('UNKNOWN', 'INFO', 'Symbolic link. Its target was not audited.');
    }
    if ((int) $facts['mode'] & 0002) {
        return array('FAIL', 'HIGH', 'Writable by every account on the server.');
    }
    if ($type === 'writable') {
        return $facts['writable']
            ? array('PASS', 'INFO', 'Writable by PHP, as expected. PHP execution here must be blocked by the web server.')
            : array('WARNING', 'LOW', 'Not writable by PHP. Uploads, cache or updates may fail.');
    }
    if ($type === 'secret' && ((int) $facts['mode'] & 0004)) {
        return array('WARNING', 'MEDIUM', 'Contains credentials and is readable by every account on the server.' . ($facts['writable'] ? ' PHP can also change it.' : ''));
    }
    if ($facts['writable']) {
        return array('WARNING', 'MEDIUM', 'PHP can change it. Dashboard updates need this, but injected code could use it too.');
    }
    if ($runtime !== null && $facts['owner'] === $runtime) {
        return array('WARNING', 'LOW', 'Read-only now, but PHP owns it and can make it writable again.');
    }
    if ($facts['parent_writable'] === true) {
        return array('WARNING', 'MEDIUM', 'Read-only, but PHP can write to the parent folder and may be able to replace it.');
    }
    if ($runtime === null || $facts['parent_writable'] === null) {
        return array('UNKNOWN', 'INFO', 'Not writable by PHP, but ' . ($runtime === null ? 'the PHP account' : 'the parent folder') . ' could not be checked.');
    }
    return array('PASS', 'INFO', 'PHP cannot write to it and does not own it.');
}

function tk_fs_audit_account(?int $id, string $kind): string {
    if ($id === null) { return 'unknown'; }
    $lookup = $kind === 'group' ? 'posix_getgrgid' : 'posix_getpwuid';
    $entry = function_exists($lookup) ? @$lookup($id) : false;
    return is_array($entry) && isset($entry['name']) ? $entry['name'] . ' (' . $id . ')' : (string) $id;
}

/**
 * Finds world-writable entries and symlinks below the given folders, within an entry and time budget. 'roots' holds
 * per folder what PHP can write or owns, the folder itself included; a folder that was not finished is not complete.
 */
function tk_fs_audit_walk(array $roots, int $max_entries = TK_FS_AUDIT_MAX_ENTRIES, float $seconds = TK_FS_AUDIT_SECONDS, ?int $runtime = null): array {
    $result = array('checked' => 0, 'unreadable' => 0, 'complete' => true, 'world_writable' => array(), 'world_writable_count' => 0, 'links' => array(), 'links_count' => 0, 'roots' => array());
    $deadline = microtime(true) + $seconds;
    $seen = array();
    foreach (array_values($roots) as $root) {
        $stack = array($root);
        $top = @lstat($root);
        $count = array('entries' => 1, 'writable' => (int) is_writable($root), 'owned' => (int) ($runtime !== null && is_array($top) && $top['uid'] === $runtime), 'links' => 0, 'unreadable' => 0, 'complete' => false);
        $result['roots'][$root] = $count;
        while (!empty($stack)) {
            $directory = array_pop($stack);
            if (isset($seen[$directory])) { continue; }
            $seen[$directory] = true;
            $handle = @opendir($directory);
            if ($handle === false) { $result['unreadable']++; $count['unreadable']++; continue; }
            while (($name = readdir($handle)) !== false) {
                if ($name === '.' || $name === '..') { continue; }
                if ($result['checked'] >= $max_entries || microtime(true) > $deadline) {
                    $result['complete'] = false;
                    $result['roots'][$root] = $count;
                    closedir($handle);
                    return $result;
                }
                $result['checked']++;
                $path = $directory . '/' . $name;
                $stat = @lstat($path);
                if (!is_array($stat)) { $result['unreadable']++; $count['unreadable']++; continue; }
                $kind = '';
                if (($stat['mode'] & 0170000) === 0120000) {
                    $kind = 'links';
                    $count['links']++;
                } else {
                    $count['entries']++;
                    if (is_writable($path)) { $count['writable']++; }
                    if ($runtime !== null && $stat['uid'] === $runtime) { $count['owned']++; }
                    if (DIRECTORY_SEPARATOR === '/' && ($stat['mode'] & 0002)) { $kind = 'world_writable'; }
                    if (($stat['mode'] & 0170000) === 0040000) { $stack[] = $path; }
                }
                if ($kind !== '') {
                    $result[$kind . '_count']++;
                    if (count($result[$kind]) < TK_FS_AUDIT_LIST_LIMIT) { $result[$kind][] = tk_fs_audit_label($path); }
                }
            }
            closedir($handle);
        }
        $count['complete'] = true;
        $result['roots'][$root] = $count;
    }
    return $result;
}

/** Whether PHP controls a folder above the path and could therefore replace it: writable, owned, unknown or safe. */
function tk_fs_audit_parents(string $path, ?int $runtime): string {
    $state = 'safe';
    while (($parent = dirname($path)) !== $path) {
        $path = $parent;
        $stat = @stat($path);
        if (!is_array($stat)) { $state = 'unknown'; continue; }
        if (is_writable($path)) { return 'writable'; }
        if ($runtime === null) { $state = 'unknown'; } elseif ($stat['uid'] === $runtime) { $state = 'owned'; }
    }
    return $state;
}

/**
 * Protection of one component, separate from the audit verdicts. OWNERSHIP_ISOLATED needs proof for every file and
 * every parent folder; a read-only mode alone is never more than PERMISSION_HARDENED.
 */
function tk_fs_audit_component(array $count, string $parents, ?int $runtime): array {
    if ($count['writable'] > 0) {
        return $count['writable'] < $count['entries']
            ? array('PARTIAL', sprintf('PHP can write to %d of %d checked files and folders.', $count['writable'], $count['entries']))
            : array('WRITABLE', 'PHP can write to everything that was checked.');
    }
    if (!$count['complete'] || $count['unreadable'] > 0) {
        return array('UNKNOWN', 'Nothing writable was found, but not every file could be checked.');
    }
    if ($parents === 'writable') {
        return array('PARTIAL', 'Read-only, but PHP can write to a parent folder and may be able to replace it.');
    }
    if ($runtime !== null && ($count['owned'] > 0 || $parents === 'owned')) {
        return array('PERMISSION_HARDENED', 'Read-only, but PHP owns files or a parent folder and can undo it.');
    }
    if ($runtime === null || $parents !== 'safe' || $count['links'] > 0) {
        return array('PERMISSION_HARDENED', 'Read-only. Separate ownership could not be proven' . ($count['links'] > 0 ? ' because of symbolic links.' : '.'));
    }
    return array('OWNERSHIP_ISOLATED', 'PHP cannot write to it and owns neither the files nor a parent folder.');
}

function tk_fs_audit_run(): array {
    clearstatcache();
    $runtime = function_exists('posix_geteuid') ? posix_geteuid() : null;
    $rows = array();
    $walk = array();
    $code = array();
    foreach (tk_fs_audit_targets() as $path => $target) {
        $facts = tk_fs_audit_inspect((string) $path);
        list($status, $severity, $detail) = tk_fs_audit_evaluate($facts, $target['type'], $runtime);
        $rows[] = array(
            'path' => tk_fs_audit_label((string) $path),
            'mode' => $facts['mode'] === null ? '' : sprintf('%04o', $facts['mode']),
            'owner' => $facts['exists'] ? tk_fs_audit_account($facts['owner'], 'user') : '',
            'group' => $facts['exists'] ? tk_fs_audit_account($facts['group'], 'group') : '',
            'status' => $status, 'severity' => $severity, 'detail' => $detail,
        );
        if (!empty($target['walk']) && $facts['exists'] && !$facts['link']) { $walk[] = (string) $path; }
        if ($target['type'] === 'secret' || (!empty($target['walk']) && $target['type'] === 'code')) { $code[(string) $path] = $facts; }
    }
    $walked = tk_fs_audit_walk($walk, TK_FS_AUDIT_MAX_ENTRIES, TK_FS_AUDIT_SECONDS, $runtime);
    $components = array();
    foreach ($code as $path => $facts) {
        if (!$facts['exists']) { continue; }
        if ($facts['link']) {
            $verdict = array('UNKNOWN', 'Symbolic link. Its target was not audited.');
        } else {
            $count = is_dir($path) ? ($walked['roots'][$path] ?? array('entries' => 1, 'writable' => (int) $facts['writable'], 'owned' => 0, 'links' => 0, 'unreadable' => 0, 'complete' => false))
                : array('entries' => 1, 'writable' => (int) $facts['writable'], 'owned' => (int) ($runtime !== null && $facts['owner'] === $runtime), 'links' => 0, 'unreadable' => 0, 'complete' => true);
            $verdict = tk_fs_audit_component($count, tk_fs_audit_parents($path, $runtime), $runtime);
        }
        $components[] = array('path' => tk_fs_audit_label($path), 'state' => $verdict[0], 'detail' => $verdict[1]);
    }
    unset($walked['roots']); // Full server paths are not stored.
    return array('time' => time(), 'runtime' => tk_fs_audit_account($runtime, 'user'), 'rows' => $rows, 'components' => $components, 'walk' => $walked);
}

function tk_fs_audit_render(): void {
    $report = get_option(TK_FS_AUDIT_OPTION, array());
    $badges = array('PASS' => 'tk-on', 'WARNING' => 'tk-warn', 'FAIL' => 'tk-warn');
    ?>
    <div class="tk-card" style="margin-bottom:24px;">
        <h3><?php esc_html_e('Permission and Ownership Audit', 'tool-kits'); ?></h3>
        <p class="description"><?php esc_html_e('Checks who can change WordPress files. Nothing is modified. Warnings are normal on hosting where plugins are updated from the dashboard; UNKNOWN means it could not be verified, not that it is safe. Access lists (ACL) are not checked.', 'tool-kits'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:12px 0;">
            <?php tk_nonce_field('tk_fs_audit'); ?>
            <input type="hidden" name="action" value="tk_fs_audit">
            <button class="button button-primary"><?php esc_html_e('Run Permission Audit', 'tool-kits'); ?></button>
        </form>
        <?php if (!is_array($report) || empty($report['rows'])) : ?>
            <p><em><?php esc_html_e('No audit has been run yet.', 'tool-kits'); ?></em></p>
        <?php else : $walk = $report['walk']; ?>
            <p><strong><?php esc_html_e('Last audit:', 'tool-kits'); ?></strong> <?php echo esc_html(date_i18n('Y-m-d H:i:s', (int) $report['time'])); ?> · <strong><?php esc_html_e('PHP runs as:', 'tool-kits'); ?></strong> <code><?php echo esc_html($report['runtime']); ?></code></p>
            <?php if (!empty($report['components'])) : ?>
                <h4><?php esc_html_e('Protection per Component', 'tool-kits'); ?></h4>
                <div class="tk-table-scroll">
                    <table class="widefat striped">
                        <thead><tr><th><?php esc_html_e('Component', 'tool-kits'); ?></th><th><?php esc_html_e('State', 'tool-kits'); ?></th><th><?php esc_html_e('Details', 'tool-kits'); ?></th></tr></thead>
                        <tbody>
                        <?php foreach ($report['components'] as $row) : ?>
                            <tr>
                                <td><code><?php echo esc_html($row['path']); ?></code></td>
                                <td><span class="tk-badge <?php echo esc_attr($row['state'] === 'OWNERSHIP_ISOLATED' ? 'tk-on' : (in_array($row['state'], array('WRITABLE', 'PARTIAL'), true) ? 'tk-warn' : '')); ?>"><?php echo esc_html(str_replace('_', ' ', $row['state'])); ?></span></td>
                                <td><?php echo esc_html($row['detail']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="description"><?php esc_html_e('Uploads, cache and other folders WordPress must write to are not part of this table.', 'tool-kits'); ?></p>
                <h4><?php esc_html_e('Permissions per Path', 'tool-kits'); ?></h4>
            <?php endif; ?>
            <div class="tk-table-scroll">
                <table class="widefat striped">
                    <thead><tr><th><?php esc_html_e('Path', 'tool-kits'); ?></th><th><?php esc_html_e('Mode', 'tool-kits'); ?></th><th><?php esc_html_e('Owner / group', 'tool-kits'); ?></th><th><?php esc_html_e('Status', 'tool-kits'); ?></th><th><?php esc_html_e('Severity', 'tool-kits'); ?></th><th><?php esc_html_e('Details', 'tool-kits'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach ($report['rows'] as $row) : ?>
                        <tr>
                            <td><code><?php echo esc_html($row['path']); ?></code></td>
                            <td><?php echo esc_html($row['mode'] !== '' ? $row['mode'] : '-'); ?></td>
                            <td><?php echo esc_html($row['owner'] !== '' ? $row['owner'] . ' / ' . $row['group'] : '-'); ?></td>
                            <td><span class="tk-badge <?php echo esc_attr($badges[$row['status']] ?? ''); ?>"><?php echo esc_html(str_replace('_', ' ', $row['status'])); ?></span></td>
                            <td><?php echo esc_html($row['severity']); ?></td>
                            <td><?php echo esc_html($row['detail']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <p style="margin-top:16px;">
                <?php echo esc_html(sprintf(__('%1$d files and folders checked inside code and upload folders: %2$d writable by everyone, %3$d symbolic links, %4$d unreadable.', 'tool-kits'), (int) $walk['checked'], (int) $walk['world_writable_count'], (int) $walk['links_count'], (int) $walk['unreadable'])); ?>
                <?php if (empty($walk['complete'])) : ?><strong><?php esc_html_e('The limit was reached, so the remaining files were not checked.', 'tool-kits'); ?></strong><?php endif; ?>
            </p>
            <?php foreach (array('world_writable' => __('Writable by everyone', 'tool-kits'), 'links' => __('Symbolic links', 'tool-kits')) as $kind => $title) : if (empty($walk[$kind])) { continue; } ?>
                <details><summary><?php echo esc_html($title . ' (' . count($walk[$kind]) . ' / ' . (int) $walk[$kind . '_count'] . ')'); ?></summary>
                    <ul><?php foreach ($walk[$kind] as $path) : ?><li><code><?php echo esc_html($path); ?></code></li><?php endforeach; ?></ul>
                </details>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
}
