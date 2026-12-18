<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * GitHub-based updater to surface releases for Tool Kits.
 */

require_once __DIR__ . '/safe-update.php';

function tk_github_update_init(): void {
    add_filter('upgrader_pre_download', 'tk_release_preflight', PHP_INT_MAX, 4);
    add_action('pre_current_active_plugins', 'tk_release_rollback_form');
    add_action('admin_post_tk_release_rollback', 'tk_release_rollback');
    add_filter('pre_set_site_transient_update_plugins', 'tk_github_plugin_update_check', 20);
    add_filter('site_transient_update_plugins', 'tk_github_plugin_update_check', 20);
    add_filter('plugins_api', 'tk_github_plugin_api', 20, 3);
    add_filter('upgrader_package_options', 'tk_github_upgrader_package_options', 10);
    add_filter('upgrader_source_selection', 'tk_github_upgrader_source_selection', 10, 4);
    add_filter('upgrader_pre_install', 'tk_github_upgrader_pre_install', 10, 2);
    add_filter('upgrader_post_install', 'tk_github_upgrader_post_install', 10, 3);
    add_action('upgrader_process_complete', 'tk_github_upgrader_process_complete', 10, 2);

    add_action('admin_post_tk_github_check_now', 'tk_github_check_now_handler');
    add_action('admin_post_tk_github_clear_status', 'tk_github_clear_status_handler');
    add_filter('plugin_action_links_' . plugin_basename(TK_PATH . 'tool-kits.php'), 'tk_github_plugin_action_links');
    add_action('admin_notices', 'tk_github_check_now_notice');
    add_filter('auto_update_plugin', 'tk_github_allow_auto_update', 9999, 2);
    add_action('load-plugins.php', 'tk_github_load_plugins_page');
}

$GLOBALS['tk_github_updating_this_plugin'] = false;

function tk_github_updater_enabled(): bool {
    return !defined('TK_GITHUB_UPDATER_ENABLED') || TK_GITHUB_UPDATER_ENABLED === true;
}

function tk_github_can_check_remote(): bool {
    if (!tk_github_updater_enabled()) {
        return false;
    }
    // WordPress's twice-daily update check runs in cron; fetching there lets background auto-updates find a new
    // release (the 1-hour release cache alone is usually expired by then). Visitors never wait on it.
    if (wp_doing_cron()) {
        return true;
    }
    return current_user_can('update_plugins') && !wp_doing_ajax()
        && (!empty($GLOBALS['tk_github_manual_check']) || (is_admin() && ($GLOBALS['pagenow'] ?? '') === 'plugins.php'));
}

function tk_github_load_plugins_page(): void {
    if (!tk_github_can_check_remote()) { return; }
    $state = get_site_transient('update_plugins');
    if (is_object($state)) {
        set_site_transient('update_plugins', tk_github_plugin_update_check($state));
    }
}

function tk_github_allow_auto_update($update, $item) {
    if (!tk_github_updater_enabled() && is_object($item)
        && ($item->plugin ?? '') === plugin_basename(TK_PATH . 'tool-kits.php')) {
        return false;
    }
    return $update;
}

function tk_github_plugin_update_check($transient) {
    if (!tk_github_updater_enabled()) {
        if (is_object($transient)) {
            $plugin_file = plugin_basename(TK_PATH . 'tool-kits.php');
            unset($transient->response[$plugin_file]);
        }
        return $transient;
    }
    // Cron (background auto-updates) and other screens reuse the cached release;
    // only the remote fetch is limited to the Plugins page.
    if (!tk_github_can_check_remote() && !is_array(get_transient('tk_github_latest_release'))) {
        return $transient;
    }
    if (!is_object($transient)) {
        $transient = new stdClass();
    }

    if (empty($transient->checked) || !is_array($transient->checked)) {
        return $transient;
    }

    $plugin_file = plugin_basename(TK_PATH . 'tool-kits.php');
    if (!isset($transient->checked[$plugin_file])) {
        return $transient;
    }

    $current_version = defined('TK_VERSION') ? (string) TK_VERSION : '';

    if ($current_version === '') {
        tk_github_log('Current plugin version is empty.');
        return $transient;
    }

    $release = tk_github_fetch_latest_release();
    if (is_wp_error($release)) {
        tk_github_log('Update check failed: ' . $release->get_error_message());
        return $transient;
    }

    $latest_version = tk_github_normalize_version($release['tag_name'] ?? '');
    if ($latest_version === '') {
        tk_github_log('Latest version from GitHub release is empty.');
        return $transient;
    }

    if (!version_compare($latest_version, $current_version, '>')) {
        if (isset($transient->response[$plugin_file])) {
            unset($transient->response[$plugin_file]);
        }
        return $transient;
    }

    $package = tk_github_resolve_package_url($release);
    tk_log('[GitHub Updater] Resolved package URL: ' . $package);

    if ($package === '') {
        tk_github_log('Package URL could not be resolved.');
        return $transient;
    }

    $update = new stdClass();
    $update->slug = TK_SLUG;
    $update->plugin = $plugin_file;
    $update->new_version = $latest_version;
    $update->url = defined('TK_GITHUB_REPO_URL') ? TK_GITHUB_REPO_URL : '';
    $update->package = $package;
    $update->tested = '6.6';
    $update->requires = '5.8';
    $update->requires_php = '7.4';

    $transient->response[$plugin_file] = $update;

    return $transient;
}

function tk_github_plugin_api($res, $action, $args) {
    if ($action !== 'plugin_information' || empty($args->slug) || $args->slug !== 'tool-kits') {
        return $res;
    }

    $release = tk_github_fetch_latest_release();
    if (is_wp_error($release)) {
        tk_github_log('Plugin API fetch failed: ' . $release->get_error_message());
        return $res;
    }

    $version = tk_github_normalize_version($release['tag_name'] ?? '');
    $download_link = tk_github_resolve_package_url($release);
    $changelog = wp_kses_post(wpautop((string) ($release['body'] ?? 'No changelog provided.')));

    $info = new stdClass();
    $info->name = 'Tool Kits';
    $info->slug = 'tool-kits';
    $info->version = $version;
    $info->author = '<a href="' . esc_url(TK_GITHUB_REPO_URL) . '">Tool Kits</a>';
    $info->homepage = TK_GITHUB_REPO_URL;
    $info->requires = '5.8';
    $info->tested = '6.6';
    $info->requires_php = '7.4';
    $info->last_updated = !empty($release['published_at']) ? gmdate('Y-m-d', strtotime($release['published_at'])) : '';
    $info->download_link = $download_link;
    $info->sections = array(
        'description'  => '<p>Fetches the latest Tool Kits release from GitHub.</p>',
        'installation' => '<p>Install and update Tool Kits directly from GitHub Releases.</p>',
        'changelog'    => $changelog,
    );
    $info->banners = array();
    $info->icons = array();

    return $info;
}

function tk_github_fetch_latest_release() {
    if (!tk_github_updater_enabled()) {
        return new WP_Error('tk_github_updater_disabled', 'Tool Kits GitHub updater is temporarily disabled. Install updates manually while diagnosing server errors.');
    }
    $cache_key = 'tk_github_latest_release';
    $cached = get_transient($cache_key);
    if ($cached !== false && is_array($cached)) {
        return $cached;
    }
    if (!tk_github_can_check_remote()) {
        return new WP_Error('tk_github_check_deferred', 'GitHub checks run only on the Plugins page.');
    }
    if (get_transient('tk_github_check_cooldown')) {
        return new WP_Error('tk_github_check_cooldown', 'GitHub check recently attempted. Retry after five minutes.');
    }

    if (!defined('TK_GITHUB_REPO') || !TK_GITHUB_REPO) {
        return new WP_Error('tk_github_repo_missing', 'GitHub repository constant is not defined.');
    }
    // Back off after failures even when no release could be cached.
    set_transient('tk_github_check_cooldown', 1, 5 * MINUTE_IN_SECONDS);

    $headers = array(
        'User-Agent' => 'Tool Kits Updater',
        'Accept'     => 'application/vnd.github+json',
    );

    $token = tk_github_auth_token();
    if ($token !== '') {
        $headers['Authorization'] = 'Bearer ' . $token;
    }

    $args = array(
        'timeout' => 20,
        'headers' => $headers,
    );

    $url = 'https://api.github.com/repos/' . TK_GITHUB_REPO . '/releases/latest';
    $response = wp_remote_get($url, $args);

    if (is_wp_error($response)) {
        tk_github_log('GitHub latest release request error: ' . $response->get_error_message());
        return $response;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $release = null;

    if ($code === 200) {
        $body = wp_remote_retrieve_body($response);
        $parsed = json_decode($body, true);

        if (json_last_error() === JSON_ERROR_NONE && is_array($parsed) && !empty($parsed['tag_name'])) {
            if (empty($parsed['draft']) && empty($parsed['prerelease'])) {
                $release = $parsed;
            }
        }
    } else {
        tk_github_log('GitHub latest release HTTP ' . $code . '. Trying fallback releases endpoint.');
    }

    if (!is_array($release)) {
        $fallback_url = 'https://api.github.com/repos/' . TK_GITHUB_REPO . '/releases?per_page=10';
        $fallback = wp_remote_get($fallback_url, $args);

        if (is_wp_error($fallback)) {
            tk_github_log('GitHub releases fallback request error: ' . $fallback->get_error_message());
            return $fallback;
        }

        $fallback_code = (int) wp_remote_retrieve_response_code($fallback);
        if ($fallback_code !== 200) {
            tk_github_log('GitHub releases fallback HTTP ' . $fallback_code);
            return new WP_Error('tk_github_http', 'GitHub API returned HTTP ' . $fallback_code);
        }

        $fallback_body = wp_remote_retrieve_body($fallback);
        $releases = json_decode($fallback_body, true);

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($releases)) {
            return new WP_Error('tk_github_parse', 'Invalid GitHub releases response.');
        }

        foreach ($releases as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (!empty($item['draft']) || !empty($item['prerelease'])) {
                continue;
            }
            if (!empty($item['tag_name'])) {
                $release = $item;
                break;
            }
        }
    }

    if (!is_array($release) || empty($release['tag_name'])) {
        return new WP_Error('tk_github_empty', 'No published stable release with a valid tag_name was found.');
    }

    set_transient($cache_key, $release, HOUR_IN_SECONDS);

    return $release;
}

function tk_github_auth_token(): string {
    if (defined('TK_GITHUB_TOKEN')) {
        return trim((string) TK_GITHUB_TOKEN);
    }

    return '';
}

function tk_github_normalize_version($tag) {
    $version = trim((string) $tag);

    if ($version !== '' && ($version[0] === 'v' || $version[0] === 'V')) {
        $version = substr($version, 1);
    }

    return trim($version);
}

function tk_github_resolve_package_url(array $release) {
    if (empty($release['assets']) || !is_array($release['assets'])) {
        tk_github_log('No release assets found on GitHub release.');
        return '';
    }

    foreach ($release['assets'] as $asset) {
        $asset_name = strtolower((string) ($asset['name'] ?? ''));
        $download_url = (string) ($asset['browser_download_url'] ?? '');

        if ($download_url !== '' && $asset_name === 'tool-kits.zip') {
            tk_log('[GitHub Updater] Using exact release asset: ' . $asset_name);
            return $download_url;
        }
    }

    tk_github_log('Exact asset tool-kits.zip not found.');
    return '';
}

function tk_github_is_target_upgrade(array $hook_extra): bool {
    $plugin_file = plugin_basename(TK_PATH . 'tool-kits.php');

    if (!empty($hook_extra['plugin']) && $hook_extra['plugin'] === $plugin_file) {
        return true;
    }

    if (!empty($hook_extra['plugins']) && is_array($hook_extra['plugins']) && in_array($plugin_file, $hook_extra['plugins'], true)) {
        return true;
    }

    return false;
}

function tk_github_upgrader_package_options(array $options): array {
    $hook_extra = isset($options['hook_extra']) && is_array($options['hook_extra']) ? $options['hook_extra'] : array();

    if (!tk_github_is_target_upgrade($hook_extra)) {
        return $options;
    }

    $options['clear_destination'] = true;
    $options['abort_if_destination_exists'] = false;

    return $options;
}

function tk_github_store_status(string $status, string $message, array $context = array()): void {
    $payload = array(
        'status'    => $status,
        'message'   => $message,
        'context'   => $context,
        'timestamp' => time(),
    );

    $ttl = in_array($status, array('completed', 'installed'), true) ? 5 * MINUTE_IN_SECONDS : DAY_IN_SECONDS;
    set_transient('tk_github_updater_status', $payload, $ttl);
    if (in_array($status, array('completed', 'installed'), true)) {
        delete_option('tk_github_updater_status');
    } else {
        update_option('tk_github_updater_status', $payload, false);
    }
}

function tk_github_get_stored_status() {
    $status = get_transient('tk_github_updater_status');
    if ($status === false) {
        $status = get_option('tk_github_updater_status');
    }

    return is_array($status) ? $status : array();
}

function tk_github_clear_stored_status(): void {
    delete_transient('tk_github_updater_status');
    delete_option('tk_github_updater_status');
}

function tk_github_get_diagnostics(): array {
    $release = get_transient('tk_github_latest_release');
    $package = '';
    $asset_name = '';
    $published_at = '';
    $tag_name = '';
    $release_url = '';
    $cached = false;

    if (is_array($release)) {
        $cached = true;
        $package = tk_github_resolve_package_url($release);
        $published_at = (string) ($release['published_at'] ?? '');
        $tag_name = (string) ($release['tag_name'] ?? '');
        $release_url = (string) ($release['html_url'] ?? '');

        if (!empty($release['assets']) && is_array($release['assets'])) {
            foreach ($release['assets'] as $asset) {
                $download_url = (string) ($asset['browser_download_url'] ?? '');
                if ($download_url !== '' && $download_url === $package) {
                    $asset_name = (string) ($asset['name'] ?? '');
                    break;
                }
            }
        }
    }

    $current_version = defined('TK_VERSION') ? (string) TK_VERSION : '';
    $normalized_tag = tk_github_normalize_version($tag_name);
    $update_available = $normalized_tag !== '' && $current_version !== '' ? version_compare($normalized_tag, $current_version, '>') : false;
    $package_valid = $package !== '' && $asset_name === 'tool-kits.zip';
    $release_age_hours = null;

    if ($published_at !== '') {
        $published_ts = strtotime($published_at);
        if ($published_ts !== false) {
            $release_age_hours = max(0, (int) floor((time() - $published_ts) / HOUR_IN_SECONDS));
        }
    }

    $checks = array(
        array(
            'label'   => 'Release cache is available',
            'status'  => $cached ? 'ok' : 'warn',
            'detail'  => $cached ? 'A cached GitHub release payload is available.' : 'No cached GitHub release payload found. Refresh the release cache first.',
        ),
        array(
            'label'   => 'Latest tag resolves to a version',
            'status'  => $normalized_tag !== '' ? 'ok' : 'warn',
            'detail'  => $normalized_tag !== '' ? 'Resolved latest version: ' . $normalized_tag : 'No valid tag/version could be resolved from the cached release.',
        ),
        array(
            'label'   => 'Release package is exact asset',
            'status'  => $package_valid ? 'ok' : 'warn',
            'detail'  => $package_valid ? 'Updater resolved the exact asset tool-kits.zip.' : 'Updater did not resolve the exact tool-kits.zip asset. Old installs may fail to update.',
        ),
        array(
            'label'   => 'Update availability',
            'status'  => $update_available ? 'warn' : 'ok',
            'detail'  => $update_available ? 'A newer version is available than the installed version.' : 'Installed version is up to date or release information is incomplete.',
        ),
    );

    return array(
        'current_version' => $current_version,
        'repo'            => defined('TK_GITHUB_REPO') ? (string) TK_GITHUB_REPO : '',
        'tag_name'        => $tag_name,
        'normalized_tag'  => $normalized_tag,
        'release_url'     => $release_url,
        'published_at'    => $published_at,
        'release_age_hours' => $release_age_hours,
        'package_url'     => $package,
        'asset_name'      => $asset_name,
        'package_valid'   => $package_valid,
        'update_available' => $update_available,
        'release_cached'  => $cached,
        'checks'          => $checks,
        'status'          => tk_github_get_stored_status(),
    );
}

function tk_github_upgrader_source_selection($source, $remote_source, $upgrader, $hook_extra) {
    if (is_wp_error($source) || !is_array($hook_extra) || !tk_github_is_target_upgrade($hook_extra)) {
        return $source;
    }

    if (empty($source) || !is_string($source) || !is_dir($source)) {
        return $source;
    }

    $direct_plugin_file = trailingslashit($source) . 'tool-kits.php';
    if (is_file($direct_plugin_file)) {
        return tk_github_normalize_source_directory($source, $remote_source);
    }

    $nested_source = trailingslashit($source) . 'tool-kits';
    $nested_plugin_file = trailingslashit($nested_source) . 'tool-kits.php';
    if (is_dir($nested_source) && is_file($nested_plugin_file)) {
        return $nested_source;
    }

    tk_github_store_status('failed', 'Plugin update package does not contain tool-kits/tool-kits.php.', array(
        'source' => $source,
    ));

    return new WP_Error(
        'tk_github_updater_bad_package_root',
        __('Plugin update package does not contain tool-kits/tool-kits.php.', 'tool-kits')
    );
}

function tk_github_normalize_source_directory(string $source, string $remote_source) {
    // Keep the installed folder name (e.g. tool-kits-main); renaming would install a
    // second copy beside the running one and activating it fatals on redeclaration.
    $expected = trailingslashit($remote_source) . dirname(plugin_basename(TK_PATH . 'tool-kits.php'));
    if (untrailingslashit($source) === untrailingslashit($expected)) {
        return $source;
    }

    global $wp_filesystem;
    if (!$wp_filesystem && function_exists('WP_Filesystem')) {
        WP_Filesystem();
    }

    if (!$wp_filesystem) {
        return $source;
    }

    if ($wp_filesystem->is_dir($expected)) {
        $wp_filesystem->delete($expected, true);
    }

    if (!$wp_filesystem->move($source, $expected, true)) {
        return new WP_Error(
            'tk_github_updater_bad_package',
            __('Plugin update package could not be prepared for installation.', 'tool-kits')
        );
    }

    return $expected;
}

function tk_github_upgrader_pre_install($response, $hook_extra) {
    if (!is_array($hook_extra) || !tk_github_is_target_upgrade($hook_extra)) {
        return $response;
    }

    $GLOBALS['tk_github_updating_this_plugin'] = true;
    tk_github_store_status('running', 'Installing plugin update package.');
    tk_github_clear_maintenance_file();

    if (function_exists('register_shutdown_function')) {
        register_shutdown_function('tk_github_cleanup_after_shutdown');
    }

    return $response;
}

function tk_github_upgrader_post_install($response, $hook_extra, $result) {
    if (!is_array($hook_extra) || !tk_github_is_target_upgrade($hook_extra)) {
        return $response;
    }

    tk_github_clear_maintenance_file();
    $GLOBALS['tk_github_updating_this_plugin'] = false;

    if (is_wp_error($result)) {
        tk_github_store_status('failed', $result->get_error_message(), array(
            'error_code' => $result->get_error_code(),
        ));
        return $response;
    }

    if (!is_array($result) || empty($result['destination']) || !is_string($result['destination'])) {
        return $response;
    }

    $plugin_file = plugin_basename(TK_PATH . 'tool-kits.php');
    $folder = dirname($plugin_file);
    $expected_destination = trailingslashit(WP_PLUGIN_DIR) . $folder;
    if (untrailingslashit($result['destination']) !== untrailingslashit($expected_destination)) {
        tk_github_log('Unexpected plugin destination after install: ' . $result['destination']);
    }

    if (!empty($result['destination_name']) && $result['destination_name'] !== $folder) {
        tk_github_log('Unexpected destination_name after install: ' . $result['destination_name']);
    }

    tk_github_store_status('installed', 'Plugin update installed.', array(
        'destination'      => $result['destination'],
        'destination_name' => (string) ($result['destination_name'] ?? ''),
    ));

    $active_plugin = plugin_basename($expected_destination . '/tool-kits.php');
    if (is_plugin_active($plugin_file) && !is_plugin_active($active_plugin) && file_exists($expected_destination . '/tool-kits.php')) {
        activate_plugin($active_plugin);
    }

    delete_transient('tk_github_latest_release');
    delete_site_transient('update_plugins');

    return $response;
}

function tk_github_upgrader_process_complete($upgrader, $hook_extra): void {
    if (empty($hook_extra['type']) || $hook_extra['type'] !== 'plugin') {
        return;
    }

    if (empty($hook_extra['action']) || $hook_extra['action'] !== 'update') {
        return;
    }

    if (!tk_github_is_target_upgrade($hook_extra)) {
        return;
    }

    tk_github_clear_maintenance_file();
    $GLOBALS['tk_github_updating_this_plugin'] = false;
    tk_github_store_status('completed', 'Plugin update process completed successfully.');
    delete_transient('tk_github_latest_release');
    delete_site_transient('update_plugins');
}

function tk_github_cleanup_after_shutdown(): void {
    if (empty($GLOBALS['tk_github_updating_this_plugin'])) {
        return;
    }

    tk_github_clear_maintenance_file();
    $GLOBALS['tk_github_updating_this_plugin'] = false;
}

function tk_github_clear_maintenance_file(): void {
    $maintenance_file = trailingslashit(ABSPATH) . '.maintenance';

    if (file_exists($maintenance_file) && is_writable($maintenance_file)) {
        @unlink($maintenance_file);
        clearstatcache(false, $maintenance_file);
    }

    if (!file_exists($maintenance_file)) {
        return;
    }

    global $wp_filesystem;
    if (!$wp_filesystem && function_exists('WP_Filesystem')) {
        WP_Filesystem();
    }

    if ($wp_filesystem && $wp_filesystem->exists($maintenance_file)) {
        $wp_filesystem->delete($maintenance_file, false);
    }
}

function tk_github_log(string $message): void {
    error_log('[Tool Kits][GitHub Updater] ' . $message);

    if (function_exists('tk_log')) {
        tk_log('[GitHub Updater] ' . $message);
    }
}

function tk_github_plugin_action_links(array $links): array {
    if (!tk_github_updater_enabled()) {
        $links[] = '<span>GitHub Updater paused</span>';
        return $links;
    }
    $url = wp_nonce_url(
        admin_url('admin-post.php?action=tk_github_check_now'),
        'tk_github_check_now'
    );

    $links[] = '<a href="' . esc_url($url) . '">' . esc_html__('Check Updates Now', 'tool-kits') . '</a>';

    return $links;
}

function tk_github_check_now_handler(): void {
    if (!current_user_can('update_plugins')) {
        wp_die('Forbidden');
    }

    check_admin_referer('tk_github_check_now');

    if (!tk_github_updater_enabled() || get_transient('tk_github_check_cooldown')) {
        wp_die('Updater unavailable or recently checked. Retry after five minutes.');
    }
    $GLOBALS['tk_github_manual_check'] = true;

    delete_transient('tk_github_latest_release');
    delete_site_transient('update_plugins');
    tk_github_clear_stored_status();

    wp_clean_plugins_cache(true);
    wp_update_plugins();

    $redirect = add_query_arg(
        array(
            'tk_update_checked' => '1',
        ),
        admin_url('plugins.php')
    );

    wp_safe_redirect($redirect);
    exit;
}

function tk_github_clear_status_handler(): void {
    if (!current_user_can('update_plugins')) {
        wp_die('Forbidden');
    }

    check_admin_referer('tk_github_clear_status');

    tk_github_clear_stored_status();

    $redirect = add_query_arg(
        array(
            'page'                    => 'tool-kits-diagnostics',
            'tk_github_status_cleared' => '1',
        ),
        admin_url('admin.php')
    );

    wp_safe_redirect($redirect);
    exit;
}

function tk_github_check_now_notice(): void {
    if (!is_admin()) {
        return;
    }

    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen || $screen->id !== 'plugins') {
        return;
    }

    $status = get_transient('tk_github_updater_status');
    if ($status === false) {
        $status = get_option('tk_github_updater_status');
    }

    if (!is_array($status) || empty($status['status']) || empty($status['message'])) {
        return;
    }

    $class = 'notice-info';
    if ($status['status'] === 'failed') {
        $class = 'notice-error';
    } elseif ($status['status'] === 'completed' || $status['status'] === 'installed') {
        $class = 'notice-success';
    }

    $context = '';
    if (!empty($status['context']) && is_array($status['context'])) {
        $pairs = array();
        foreach ($status['context'] as $key => $value) {
            if (is_scalar($value) && $value !== '') {
                $pairs[] = $key . '=' . (string) $value;
            }
        }
        if (!empty($pairs)) {
            $context = '<br><small><code>' . esc_html(implode(' | ', $pairs)) . '</code></small>';
        }
    }

    if ($status['status'] === 'completed' || $status['status'] === 'installed') {
        tk_github_clear_stored_status();
    }

    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p><strong>Tool Kits updater:</strong> ' . esc_html((string) $status['message']) . $context . '</p></div>';
}
