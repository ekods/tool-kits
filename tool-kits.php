<?php
/**
 * Plugin Name: Tool Kits
 * Description: Admin toolkit: DB migrate/export, DB cleanup, and security modules (hide login, captcha, antispam contact, rate limit, login log, hardening).
 * Version: 2.9.32
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * GitHub Plugin URI: https://github.com/ekods/tool-kits
 * Update URI: https://github.com/ekods/tool-kits
 * Author: Eko Dwi Saputro
 * License: GPLv2 or later
 * Text Domain: tool-kits
 */

if (!defined('ABSPATH')) { exit; }

define('TK_MINIMUM_PHP', '7.4');

if (version_compare(PHP_VERSION, TK_MINIMUM_PHP, '<')) {
    if (!function_exists('tk_php_version_warning')) {
        function tk_php_version_warning() {
            echo '<div class="notice notice-error"><p><strong>Tool Kits tidak dapat dijalankan.</strong> '
                . 'Plugin ini membutuhkan PHP ' . esc_html(TK_MINIMUM_PHP) . ' atau lebih baru. '
                . 'Server saat ini menggunakan PHP ' . esc_html(PHP_VERSION) . '. '
                . 'Silakan perbarui versi PHP melalui hosting sebelum mengaktifkan Tool Kits.</p></div>';
        }
    }

    add_action('admin_notices', 'tk_php_version_warning');
    add_action('network_admin_notices', 'tk_php_version_warning');

    return;
}

define('TK_VERSION', '2.9.32');
define('TK_PATH', plugin_dir_path(__FILE__));
define('TK_URL', plugin_dir_url(__FILE__));
define('TK_SLUG', 'tool-kits');
define('TK_GITHUB_REPO', 'ekods/tool-kits');
define('TK_GITHUB_REPO_URL', 'https://github.com/' . TK_GITHUB_REPO);

/**
 * Return a cache-busting version for local plugin assets.
 */
function tk_asset_version($relative_path) {
    $relative_path = ltrim((string) $relative_path, '/');
    $path = TK_PATH . $relative_path;

    if ($relative_path !== '' && file_exists($path)) {
        return (string) filemtime($path);
    }

    return TK_VERSION;
}

if (!defined('TK_HEARTBEAT_URL')) {
    define('TK_HEARTBEAT_URL', '');
}
if (!defined('TK_HEARTBEAT_AUTH_KEY')) {
    define('TK_HEARTBEAT_AUTH_KEY', '');
}

/**
 * Load translations after init so the textdomain is available to helpers and admin UI.
 */
function tk_load_textdomain() {
    load_plugin_textdomain('tool-kits', false, dirname(plugin_basename(__FILE__)) . '/languages');
}
add_action('init', 'tk_load_textdomain');
add_action('admin_init', 'tk_toolkits_guard', 0);
add_action('init', 'tk_license_refresh_schedule');
add_action('tk_license_refresh', 'tk_license_validate');

/**
 * Module Registry
 * Map of module file paths to their initialization function (or false if none).
 */
global $tk_modules;
$tk_modules = array(
    'helpers.php'               => false,
    'health-center.php'         => 'tk_health_center_init',
    'admin-menu.php'            => 'tk_admin_menu_features_init',
    'db-migrate.php'            => 'tk_db_migrate_init',
    'db-cleanup.php'            => 'tk_db_cleanup_init',
    'security-hide-login.php'   => 'tk_hide_login_init',
    'security-captcha.php'      => 'tk_captcha_init',
    'antispam-contact.php'      => 'tk_antispam_contact_init',
    'security-form-guard.php'   => 'tk_form_guard_init',
    'security-spam.php'         => false,
    'security-rate-limit.php'   => 'tk_rate_limit_init',
    'security-otp.php'          => 'tk_otp_init',
    'security-login-log.php'    => 'tk_login_log_init',
    'security-hardening.php'    => 'tk_hardening_init',
    'security-firewall.php'     => 'tk_firewall_init',
    'malware-scanner.php'       => 'tk_malware_scanner_init',
    'html-injection-scanner.php' => 'tk_html_scan_init',
    'content-spam-guard.php'    => 'tk_content_spam_guard_init',
    'content-spam-scanner.php'  => 'tk_content_spam_scanner_init',
    'vulnerability-scanner.php' => 'tk_vulnerability_scanner_init',
    'incident-response.php'     => 'tk_incident_response_init',
    'smtp.php'                  => 'tk_smtp_init',
    'monitoring-heartbeat.php'  => 'tk_heartbeat_init',
    'operations-health.php'     => 'tk_operations_health_init',
    'minify.php'                => 'tk_minify_init',
    'cache.php'                 => 'tk_cache_init',
    'object-cache.php'          => 'tk_object_cache_init',
    'webp.php'                  => 'tk_webp_init',
    'image-optimizer.php'       => 'tk_image_opt_init',
    'seo-optimization.php'      => 'tk_seo_opt_init',
    'seo-indexnow.php'          => 'tk_indexnow_init',
    'geo.php'                   => 'tk_geo_init',
    'external-authority.php'    => 'tk_authority_init',
    'monitoring-404-health.php' => 'tk_monitoring_404_health_init',
    'optimization.php'          => 'tk_optimization_init',
    'lazy-load.php'             => 'tk_lazy_load_init',
    'classic-editor.php'        => 'tk_classic_editor_init',
    'classic-widgets.php'       => 'tk_classic_widgets_init',
    'share-buttons.php'         => 'tk_share_init',
    'general.php'               => 'tk_general_init',
    'asset-optimization.php'    => 'tk_assets_opt_init',
    'cf7-assets.php'            => 'tk_cf7_assets_init',
    'cf7-database.php'          => 'tk_cf7_database_init',
    'upload-limits.php'         => 'tk_upload_limits_init',
    'theme-checker.php'         => false,
    'security-alerts.php'       => 'tk_security_alerts_init',
    'user-id-change.php'        => 'tk_user_id_change_init',
    'github-update-check.php'   => 'tk_github_update_init',
    'security-fim.php'          => 'tk_fim_init',
    'filesystem-audit.php'      => 'tk_fs_audit_init',
    'filesystem-protection.php' => 'tk_fs_protection_init',
    'code-baseline.php'         => 'tk_code_baseline_init',
    'admin-audit.php'           => 'tk_admin_audit_init',
    'weekly-summary.php'        => 'tk_weekly_summary_init',
    'analytics.php'             => 'tk_analytics_init',
    'cookie-consent.php'        => 'tk_cookie_consent_init',
    'dashboard-widget.php'      => 'tk_dashboard_widget_init',
    'admin-menu-cleaner.php'    => 'tk_admin_menu_cleaner_init',
    'role-management.php'       => 'tk_role_management_init',
    'plugin-shield.php'         => 'tk_plugin_shield_init',
);

/**
 * Modules that only register admin pages, admin-post/AJAX handlers or cron jobs. Public page views skip them;
 * nothing outside these files calls into them (scripts/runtime-load-regression.php guards that).
 */
$tk_admin_only_modules = array(
    'health-center.php', 'db-migrate.php', 'malware-scanner.php', 'html-injection-scanner.php', 'content-spam-scanner.php',
    'vulnerability-scanner.php', 'incident-response.php', 'theme-checker.php', 'security-fim.php', 'weekly-summary.php',
    'filesystem-audit.php', 'filesystem-protection.php', 'code-baseline.php', 'admin-audit.php', 'dashboard-widget.php', 'role-management.php', 'user-id-change.php', 'optimization.php',
);

/**
 * Whether this request may need admin-only modules: wp-admin (including admin-ajax/admin-post), cron, WP-CLI or REST.
 */
function tk_request_needs_admin_modules(): bool {
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    $rest_prefix = function_exists('rest_get_url_prefix') ? rest_get_url_prefix() : 'wp-json';
    $needs = is_admin()
        || (function_exists('wp_doing_cron') && wp_doing_cron())
        || isset($_GET['doing_wp_cron']) // ALTERNATE_WP_CRON runs events inside a front-end request.
        || (defined('WP_CLI') && WP_CLI)
        || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)
        || isset($_GET['rest_route'])
        || ($uri !== '' && strpos($uri, '/' . trim($rest_prefix, '/') . '/') !== false);
    return (bool) apply_filters('tk_load_admin_modules', $needs);
}

// These options are not autoloaded (or usually absent) and are read on every request; without an object cache each
// read is its own query. WordPress 6.4+ loads them, and remembers the absent ones, with a single query.
if (function_exists('wp_prime_option_caches')) {
    wp_prime_option_caches(array(
        'tk_options', 'tk_version', 'tk_security_events_schema_version', 'tk_login_log_schema_version',
        'tk_runtime_suspended', '_transient_tk_killswitch_triggered', '_transient_timeout_tk_killswitch_triggered',
    ));
}

$tk_load_admin_modules = tk_request_needs_admin_modules();
foreach ($tk_modules as $file => $init_func) {
    if (!$tk_load_admin_modules && in_array($file, $tk_admin_only_modules, true)) {
        unset($tk_modules[$file]);
        continue;
    }
    require_once TK_PATH . 'includes/' . $file;
}

if (defined('WP_CLI') && WP_CLI) {
    require_once TK_PATH . 'includes/cli.php';
}

// The verified loopback is a public request. Load only its probe, not the admin UI.
if (!$tk_load_admin_modules && isset($_SERVER['HTTP_X_TOOL_KITS_HEALTH_PROBE'])) {
    require_once TK_PATH . 'includes/health-center-probe.php';
}

/**
 * Activation / Deactivation
 */
function tk_activate() {
    if (!is_array(get_option('tk_options', null))) {
        tk_option_init_defaults();
    }
}
register_activation_hook(__FILE__, 'tk_activate');

function tk_deactivate() {
    $GLOBALS['tk_page_cache_early_deactivated'] = true;
    tk_page_cache_early_remove();
    tk_object_cache_remember_enabled();
    tk_object_cache_remove();
    tk_runtime_suspend();
    wp_clear_scheduled_hook('tk_license_refresh');
}
register_deactivation_hook(__FILE__, 'tk_deactivate');

function tk_runtime_suspend(): void {
    delete_option('tk_page_cache_early_state');
    tk_hide_login_flush_rewrite(false);
    tk_hardening_suspend_server_rules();
    tk_security_events_clear_maintenance();
    wp_clear_scheduled_hook('tk_monitoring_deferred_checks');
    wp_clear_scheduled_hook('tk_cache_security_heartbeat');
    wp_clear_scheduled_hook('tk_security_events_cleanup_batch');
    foreach (array('tk_page_cache_gc', 'tk_heartbeat_cron', 'tk_heartbeat_retry', 'tk_security_alert_dispatch', 'tk_security_alert_sweep', 'tk_monitoring_cron', 'tk_hardening_waf_cleanup', 'tk_malware_scheduled_scan', 'tk_content_spam_cron', 'tk_image_opt_queue_process', 'tk_indexnow_process_queue', 'tk_fim_plugins_cron', 'tk_weekly_summary_cron') as $hook) {
        wp_clear_scheduled_hook($hook);
    }
    update_option('tk_runtime_suspended', 1, true);
}

function tk_runtime_resume(): void {
    if (!tk_license_features_enabled()) { return; }
    tk_hide_login_flush_rewrite((bool) tk_get_option('hide_login_enabled', 0));
    tk_page_cache_purge();
    tk_operations_health_resume_queues();
    delete_option('tk_runtime_suspended');
}

/**
 * Uninstall cleanup
 */
function tk_uninstall() {
    require_once TK_PATH . 'includes/uninstall.php';
    tk_uninstall_run();
}
register_uninstall_hook(__FILE__, 'tk_uninstall');

/**
 * Initialize modules
 */
add_action('plugins_loaded', function() {
    global $tk_modules;
    tk_admin_menu_init();
    add_action('admin_notices', 'tk_license_admin_notice');
    add_action('updated_option', 'tk_runtime_option_changed', 20, 3);
    add_action('added_option', 'tk_runtime_option_changed', 20);
    add_action('deleted_option', 'tk_runtime_option_changed', 20);
    add_action('update_site_option_active_sitewide_plugins', 'tk_runtime_option_changed', 20);

    tk_toolkits_refresh_license_for_request();
    if (!tk_license_features_enabled()) {
        add_action('template_redirect', 'tk_license_frontend_notice_init');
        tk_runtime_suspend_unlicensed();
        // Database Tools stay usable before the license is activated.
        foreach (array('tk_db_migrate_init', 'tk_db_cleanup_init') as $init_func) {
            if (function_exists($init_func)) { $init_func(); }
        }
        return;
    }

    tk_object_cache_sync(true);
    tk_run_versioned_upgrades();
    tk_security_events_install_table();
    if (get_option('tk_runtime_suspended')) {
        add_action('wp_loaded', 'tk_runtime_resume');
    }
    tk_killswitch_init();
    add_action('admin_init', 'tk_debug_deprecated_init');
    add_action('init', 'tk_security_events_schedule_maintenance');
    add_action('tk_security_events_maintenance', 'tk_security_events_maintenance');
    add_action('tk_security_events_cleanup_batch', 'tk_security_events_cleanup');
    add_action('upgrader_process_complete', 'tk_tamper_reset_baseline_after_update', 10, 2);
    add_filter('wp_terms_checklist_args', 'tk_terms_checklist_keep_order', 10, 2);

    foreach ($tk_modules as $file => $init_func) {
        if ($init_func && function_exists($init_func)) {
            $init_func();
        }
    }
});

function tk_runtime_suspend_unlicensed(): void {
    // A request to a different host cannot pause a valid installation.
    if (tk_get_option('license_status') === 'valid' && tk_license_has_valid_signature()) { return; }

    tk_object_cache_sync(false);
    $suspended = (bool) get_option('tk_runtime_suspended');
    if (!$suspended || is_file(tk_page_cache_early_config_path())) {
        tk_page_cache_early_remove();
    }
    if (!$suspended) {
        if (did_action('wp_loaded')) {
            tk_runtime_suspend();
        } else {
            add_action('wp_loaded', 'tk_runtime_suspend');
        }
    }
}

function tk_runtime_option_changed($option, $old = null, $new = null): void {
    if ($option === 'active_plugins' || $option === 'active_sitewide_plugins') {
        if (!is_plugin_active(plugin_basename(__FILE__))) {
            if (empty($GLOBALS['tk_page_cache_early_deactivated'])) {
                tk_deactivate();
            }
            return;
        }
    }
    if (tk_page_cache_early_option_changed($option, $old, $new)) {
        if (tk_get_option('license_status') !== 'valid' || !tk_license_has_valid_signature()) {
            tk_object_cache_sync(false);
        }
        add_action('shutdown', 'tk_runtime_suspend_unlicensed', PHP_INT_MAX);
    }
}

/**
 * Load admin assets
 */
add_action('admin_enqueue_scripts', function($hook) {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    $is_toolkits_area = strpos($hook, 'tool-kits') !== false;
    $is_toolkits_menu = $screen && isset($screen->id) && strpos((string) $screen->id, 'tool-kits') !== false;
    if (($is_toolkits_area || $is_toolkits_menu || tk_license_features_enabled()) && tk_toolkits_can_manage()) {
        // The nested Tool Kits menu appears on every screen; the full stylesheet only where Tool Kits renders
        // its own UI: its pages, the dashboard widgets and the post editor meta boxes.
        wp_enqueue_style('tool-kits-admin-menu', TK_URL . 'assets/admin-menu.css', array(), tk_asset_version('assets/admin-menu.css'));
        if ($is_toolkits_area || $is_toolkits_menu || in_array($hook, array('index.php', 'post.php', 'post-new.php'), true)) {
            wp_enqueue_style('tool-kits-admin', TK_URL . 'assets/admin.css', array(), tk_asset_version('assets/admin.css'));
        }
    }
    if ($is_toolkits_area || $is_toolkits_menu) {
        wp_enqueue_style('tool-kits-overview', TK_URL . 'assets/overview.css', array('tool-kits-admin'), tk_asset_version('assets/overview.css'));
        wp_enqueue_style('tool-kits-admin-ui-v2', TK_URL . 'assets/tool-kits-admin-ui.css', array('tool-kits-overview'), tk_asset_version('assets/tool-kits-admin-ui.css'));
        wp_enqueue_script('tool-kits-admin-layout', TK_URL . 'assets/admin-layout.js', array(), tk_asset_version('assets/admin-layout.js'), true);
        if ($hook === 'tool-kits_page_tool-kits-image-opt') {
            wp_enqueue_script('tool-kits-image-optimizer', TK_URL . 'assets/image-optimizer.js', array(), tk_asset_version('assets/image-optimizer.js'), true);
        }
    }
    if ($hook === 'tool-kits_page_tool-kits-geo') {
        wp_enqueue_style('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css', array(), '4.1.0-rc.0');
        wp_enqueue_script('select2', 'https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js', array('jquery'), '4.1.0-rc.0', true);
    }
});
add_action('admin_footer', 'tk_toolkits_mask_fields_script');
add_action('admin_footer', 'tk_toolkits_confirm_actions_script');
add_action('admin_footer', 'tk_toolkits_nested_admin_menu_script');
add_action('admin_footer', 'tk_toolkits_persist_tabs_script');
