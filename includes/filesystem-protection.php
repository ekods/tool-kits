<?php
if (!defined('ABSPATH')) { exit; }

/**
 * What this server allows for protecting files, the manual lock/recovery guide, and the wp-config.php permission
 * switch. Apart from that switch nothing here changes a permission: there is no recursive PHP lock.
 */
const TK_FS_WPCONFIG_OPTION = 'tk_wpconfig_original_mode';

function tk_fs_protection_init(): void {
    add_action('admin_post_tk_set_wpconfig_readonly', 'tk_set_wpconfig_readonly');
    add_action('admin_post_tk_set_wpconfig_writable', 'tk_set_wpconfig_writable');
}

function tk_set_wpconfig_readonly() {
    if (!tk_is_admin_user()) wp_die('Forbidden');
    tk_check_nonce('tk_set_wpconfig_readonly');
    $path = tk_hardening_wp_config_path();
    if ($path === '' || !file_exists($path)) {
        wp_redirect(admin_url('admin.php?page=tool-kits-monitoring&tk_wpconfig=missing#actions'));
        exit;
    }
    $ok = tk_fs_wpconfig_lock($path);
    tk_toolkits_audit_log('wpconfig_readonly', array('ok' => $ok));
    $status = $ok ? 'ok' : 'fail';
    wp_redirect(admin_url('admin.php?page=tool-kits-monitoring&tk_wpconfig=' . $status . '#actions'));
    exit;
}

function tk_set_wpconfig_writable() {
    if (!tk_is_admin_user()) wp_die('Forbidden');
    tk_check_nonce('tk_set_wpconfig_writable');
    $path = tk_hardening_wp_config_path();
    if ($path === '' || !file_exists($path)) {
        wp_redirect(admin_url('admin.php?page=tool-kits-monitoring&tk_wpconfig=missing#actions'));
        exit;
    }
    $ok = tk_fs_wpconfig_restore($path);
    tk_toolkits_audit_log('wpconfig_restore', array('ok' => $ok));
    $status = $ok ? 'writable' : 'fail';
    wp_redirect(admin_url('admin.php?page=tool-kits-monitoring&tk_wpconfig=' . $status . '#actions'));
    exit;
}

/** Removes write access and keeps existing read access, so a private file never becomes readable by more accounts. */
function tk_fs_wpconfig_lock(string $path): bool {
    clearstatcache();
    $stat = @stat($path);
    if (!is_array($stat)) { return false; }
    $mode = $stat['mode'] & 0777;
    // Already read-only: the recorded original must not be replaced by the locked mode.
    if ($mode & 0222) {
        update_option(TK_FS_WPCONFIG_OPTION, array('mode' => $mode, 'device' => $stat['dev'], 'inode' => $stat['ino']), false);
    }
    return @chmod($path, $mode & 0440);
}

/** Restores the recorded mode. For another file or without a record, only the owner's write access is added. */
function tk_fs_wpconfig_restore(string $path): bool {
    clearstatcache();
    $stat = @stat($path);
    if (!is_array($stat)) { return false; }
    $saved = get_option(TK_FS_WPCONFIG_OPTION, array());
    $known = is_array($saved) && isset($saved['mode'], $saved['device'], $saved['inode']) && $saved['device'] === $stat['dev'] && $saved['inode'] === $stat['ino'];
    $mode = $known ? (int) $saved['mode'] & 0775 : ($stat['mode'] & 0777) | 0200; // Never writable by everyone.
    if (!@chmod($path, $mode)) { return false; }
    delete_option(TK_FS_WPCONFIG_OPTION);
    return true;
}

/** Facts PHP can establish itself. Hosting access (SSH, File Manager) cannot be detected and is never guessed. */
function tk_fs_environment(): array {
    $unix = DIRECTORY_SEPARATOR === '/';
    $root = rtrim(str_replace('\\', '/', ABSPATH), '/');
    $outside = array();
    foreach (array('wp-content' => WP_CONTENT_DIR, 'plugins' => WP_PLUGIN_DIR, 'mu-plugins' => WPMU_PLUGIN_DIR, 'themes' => (string) get_theme_root(), 'languages' => WP_LANG_DIR, 'wp-config.php' => tk_hardening_wp_config_path()) as $label => $path) {
        if ($path !== '' && strpos(str_replace('\\', '/', $path), $root . '/') !== 0) { $outside[] = $label; }
    }
    $uid = $unix && function_exists('posix_geteuid') ? posix_geteuid() : null;
    $owner = $unix ? @fileowner(ABSPATH . 'wp-includes/version.php') : false;
    $same = $uid === null || $owner === false ? null : $uid === $owner;
    return array(
        array(__('Operating system', 'tool-kits'), PHP_OS_FAMILY, $unix ? '' : __('Unix permission modes do not apply. Use the permissions of your hosting panel.', 'tool-kits')),
        array(__('PHP interface', 'tool-kits'), PHP_SAPI, ''),
        array(__('PHP account', 'tool-kits'), tk_fs_audit_account($uid, 'user'), ''),
        array(__('PHP owns WordPress files', 'tool-kits'), $same === null ? 'UNKNOWN' : ($same ? __('Yes', 'tool-kits') : __('No', 'tool-kits')),
            $same ? __('Read-only modes stop accidental changes, but code running as PHP can undo them.', 'tool-kits') : ''),
        array('chmod()', function_exists('chmod') ? __('Available', 'tool-kits') : __('Disabled', 'tool-kits'), function_exists('chmod') ? __('This does not prove that every file can be changed.', 'tool-kits') : ''),
        array('open_basedir', (string) ini_get('open_basedir') !== '' ? __('Restricted', 'tool-kits') : __('Not set', 'tool-kits'), (string) ini_get('open_basedir') !== '' ? __('Parent folders may be reported as UNKNOWN.', 'tool-kits') : ''),
        array(__('Multisite', 'tool-kits'), is_multisite() ? __('Yes', 'tool-kits') : __('No', 'tool-kits'), is_multisite() ? __('A change affects every site in the network.', 'tool-kits') : ''),
        array(__('Outside the WordPress folder', 'tool-kits'), $outside ? implode(', ', $outside) : __('None', 'tool-kits'), $outside ? __('Handle these locations separately.', 'tool-kits') : ''),
        array(__('SSH and File Manager', 'tool-kits'), 'UNKNOWN', __('Cannot be detected from PHP. Ask your hosting provider.', 'tool-kits')),
    );
}

function tk_fs_protection_render(): void {
    $guides = array(
        __('Lock files manually (File Manager, SFTP or FTPS)', 'tool-kits') => array(
            __('Make a backup, run the audit above and save the modes it lists; you restore them later. It lists only the main paths, so also note the usual file and folder mode inside each folder, and any exceptions. Copy the recovery steps below as well: they are needed when wp-admin does not open.', 'tool-kits'),
            __('Use SFTP or FTPS if your hosting offers it; plain FTP sends the password unencrypted.', 'tool-kits'),
            __('Work on one folder at a time: wp-admin, wp-includes, and the plugins, themes, mu-plugins and languages folders in wp-content. Never apply a mode recursively to the whole website folder.', 'tool-kits'),
            __('In each folder, first set files only to 444, then folders only to 555. Leave files that need to be executable unchanged.', 'tool-kits'),
            __('Set wp-config.php to 400 if PHP owns it, or 440 if PHP reads it through its group. Open the website directly afterwards.', 'tool-kits'),
            __('Leave uploads, cache, upgrade, logs and backup folders unchanged. Some plugins also write in their own folder.', 'tool-kits'),
            __('Check the website, wp-admin, an upload and a form, then run the audit again. Updates from the dashboard fail until you restore write access.', 'tool-kits'),
        ),
        __('Recovery when the website or wp-admin does not open', 'tool-kits') => array(
            __('Open the hosting File Manager, SFTP or FTPS. WordPress is not needed.', 'tool-kits'),
            __('Restore parent folders first, then the folders and files inside them, using the modes you saved.', 'tool-kits'),
            __('Make sure PHP can read wp-config.php and that it is not writable by everyone. Never use 777.', 'tool-kits'),
            __('Without saved modes, ask the provider for its standard. 755 for folders and 644 for files is common, but it is a fallback, not your original state, and wp-config.php should stay stricter.', 'tool-kits'),
            __('Do not change uploads or cache in bulk. If access still fails, contact the hosting provider.', 'tool-kits'),
        ),
    );
    ?>
    <div class="tk-card" style="margin-bottom:24px;">
        <h3><?php esc_html_e('Server Environment', 'tool-kits'); ?></h3>
        <div class="tk-table-scroll">
            <table class="widefat striped"><tbody>
            <?php foreach (tk_fs_environment() as $row) : ?>
                <tr><th scope="row"><?php echo esc_html($row[0]); ?></th><td><?php echo esc_html($row[1]); ?></td><td><?php echo esc_html($row[2]); ?></td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <h3 style="margin-top:24px;"><?php esc_html_e('Lock and Recovery Guide', 'tool-kits'); ?></h3>
        <p class="description"><?php esc_html_e('Tool Kits does not lock folders itself: PHP could undo such a lock, and an interrupted run could take the website offline.', 'tool-kits'); ?></p>
        <?php foreach ($guides as $title => $steps) : ?>
            <details style="margin-top:12px;"><summary><strong><?php echo esc_html($title); ?></strong></summary>
                <ol><?php foreach ($steps as $step) : ?><li><?php echo esc_html($step); ?></li><?php endforeach; ?></ol>
            </details>
        <?php endforeach; ?>
    </div>
    <?php
}
