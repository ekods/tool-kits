<?php
if (!defined('ABSPATH')) exit;

// Only the published ZIP for the exact version recorded by this installation is eligible.
function tk_release_package_url(string $version): string {
    return 'https://github.com/' . TK_GITHUB_REPO . '/releases/download/v' . $version . '/tool-kits.zip';
}

function tk_release_previous_version(): string {
    $version = (string) get_option('tk_previous_version', '');
    return preg_match('/^\d+\.\d+\.\d+$/D', $version) && version_compare($version, TK_VERSION, '<') ? $version : '';
}

function tk_release_check_archive(string $file, string $version, string $digest) {
    global $wp_version;
    if (!class_exists('ZipArchive')) return new WP_Error('tk_zip', 'Enable PHP ZipArchive for verified updates.');
    if (!preg_match('/^sha256:[a-f0-9]{64}$/D', $digest) || !hash_equals($digest, 'sha256:' . hash_file('sha256', $file))) {
        return new WP_Error('tk_checksum', 'Release checksum missing or incorrect. No files changed.');
    }
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) return new WP_Error('tk_archive', 'Cannot open the Tool Kits ZIP.');
    try {
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $path = $stat['name'] ?? '';
            if (strpos($path, 'tool-kits/') !== 0 || strpos($path, '\\') !== false || in_array('..', explode('/', $path), true)) {
                return new WP_Error('tk_structure', 'Unexpected path inside the ZIP.');
            }
            $bytes += $stat['size'];
        }
        $space = function_exists('disk_free_space') ? @disk_free_space(WP_PLUGIN_DIR) : false;
        if ($space !== false && $space < 2 * $bytes) return new WP_Error('tk_space', 'Insufficient disk space for the update and temporary backup.');
        $main = $zip->getFromName('tool-kits/tool-kits.php', 8192);
        if (!$main || $zip->locateName('tool-kits/includes/helpers.php') === false
            || !preg_match('/^\s*\*?\s*Plugin Name:\s*Tool Kits\s*$/mi', $main)
            || !preg_match('/^\s*\*?\s*Version:\s*([\d.]+)\s*$/mi', $main, $match) || $match[1] !== $version) {
            return new WP_Error('tk_identity', 'Plugin name, version or required files do not match the release.');
        }
        preg_match('/Requires PHP:\s*([\d.]+)/i', $main, $php);
        preg_match('/Requires at least:\s*([\d.]+)/i', $main, $wp);
        if (version_compare(PHP_VERSION, $php[1] ?? '7.4', '<') || version_compare($wp_version, $wp[1] ?? '5.8', '<')) {
            return new WP_Error('tk_compatibility', 'The package requires a newer PHP or WordPress version.');
        }
        return true;
    } finally {
        $zip->close();
    }
}

function tk_release_preflight($reply, $package, $upgrader, $extra) {
    if (!is_array($extra) || ($extra['plugin'] ?? '') !== plugin_basename(TK_PATH . 'tool-kits.php')
        || ($extra['action'] ?? '') !== 'update' || is_wp_error($reply)) return $reply;
    if (!tk_github_updater_enabled() || !is_string($package)
        || !preg_match('~/v(\d+\.\d+\.\d+)/tool-kits\.zip$~D', $package, $match)
        || $package !== tk_release_package_url($match[1])) {
        return new WP_Error('tk_origin', 'Expected an official Tool Kits release package.');
    }
    $version = $match[1];
    if (version_compare($version, TK_VERSION, '<=') && ($GLOBALS['tk_rollback_target'] ?? '') !== $version) {
        return new WP_Error('tk_downgrade', 'Use the confirmed rollback action to restore a previous release.');
    }
    $headers = array('Accept' => 'application/vnd.github+json', 'User-Agent' => 'Tool Kits Updater');
    $token = tk_github_auth_token();
    if ($token !== '') $headers['Authorization'] = 'Bearer ' . $token;
    $response = wp_safe_remote_get('https://api.github.com/repos/' . TK_GITHUB_REPO . '/releases/tags/v' . $version,
        array('headers' => $headers, 'timeout' => 20, 'redirection' => 0));
    if (is_wp_error($response)) return $response;
    $release = json_decode(wp_remote_retrieve_body($response), true);
    $digest = '';
    if (($release['tag_name'] ?? '') === 'v' . $version && empty($release['draft']) && empty($release['prerelease'])) {
        foreach ($release['assets'] ?? array() as $asset) {
            if (($asset['browser_download_url'] ?? '') === $package && ($asset['name'] ?? '') === 'tool-kits.zip') {
                $digest = (string) ($asset['digest'] ?? '');
            }
        }
    }
    if (!$digest) return new WP_Error('tk_unverified', 'GitHub could not confirm the release or its SHA-256 digest.');
    $file = $reply === false ? download_url($package, 90) : $reply;
    if (is_wp_error($file)) return $file;
    if (!is_string($file) || !is_file($file)) return new WP_Error('tk_download', 'No downloaded package available.');
    $result = tk_release_check_archive($file, $version, $digest);
    if (is_wp_error($result)) {
        if ($reply === false) wp_delete_file($file);
        return $result;
    }
    return $file;
}

function tk_release_rollback_form(): void {
    $previous = tk_release_previous_version();
    if (!$previous || !current_user_can('update_plugins') || !tk_toolkits_can_manage() || !tk_github_updater_enabled()) return;
    ?>
    <div class="notice notice-warning"><details style="margin:12px 0"><summary>Tool Kits · Restore version <?php echo esc_html($previous); ?></summary>
    <p>Restore plugin files from the previous published GitHub release. Database changes are kept. Back up the site first. Older releases may lack security fixes or authenticator support.</p>
    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <?php wp_nonce_field('tk_rollback_' . $previous); ?>
        <input type="hidden" name="action" value="tk_release_rollback">
        <label><input type="checkbox" name="confirm" value="1" required> I have a backup and understand the risks</label>
        <button class="button">Restore previous version</button>
    </form></details></div>
    <?php
}

function tk_release_rollback(): void {
    global $wp_version;
    $previous = tk_release_previous_version();
    if (!$previous || !current_user_can('update_plugins') || !tk_toolkits_can_manage() || !tk_github_updater_enabled()
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_POST['confirm'] ?? '') !== '1') wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('tk_rollback_' . $previous);
    if (version_compare($wp_version, '6.3', '<')) wp_die('Rollback requires WordPress 6.3 or later for temporary backup support.');
    require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
    require_once ABSPATH . 'wp-admin/includes/file.php';
    $plugin = plugin_basename(TK_PATH . 'tool-kits.php');
    $upgrader = new WP_Upgrader(new Automatic_Upgrader_Skin());
    $upgrader->init();
    $GLOBALS['tk_rollback_target'] = $previous;
    try {
        $result = $upgrader->run(array(
            'package' => tk_release_package_url($previous), 'destination' => WP_PLUGIN_DIR,
            'clear_destination' => true, 'clear_working' => true,
            'hook_extra' => array('plugin' => $plugin, 'type' => 'plugin', 'action' => 'update',
                'temp_backup' => array('slug' => dirname($plugin), 'src' => WP_PLUGIN_DIR, 'dir' => 'plugins')),
        ));
    } finally {
        unset($GLOBALS['tk_rollback_target']);
    }
    if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()));
    if (!$result) wp_die('Rollback could not be completed. Check filesystem permissions.');
    delete_option('tk_previous_version');
    wp_clean_plugins_cache(true);
    wp_safe_redirect(self_admin_url('plugins.php'));
    exit;
}
