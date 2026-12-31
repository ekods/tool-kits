<?php
if (!defined('ABSPATH')) { exit; }
/**
 * @var array $checks
 * @var string $server
 * @var array $server_rules
 * @var string $server_snippet
 * @var array $server_status
 * @var array $noncore_root
 * @var string $monitor_email
 * @var array $log_values
 * @var string $health_url
 * @var string $health_key
 * @var array $healthcheck
 * @var array $operations_health
 * @var array $connection_summary
 * @var bool $core_auto
 * @var string $wp_config_path
 */
?>
<div class="wrap tk-wrap">
    <?php tk_render_header_branding(); ?>
    <?php 
    $heartbeat_action = '
    <div class="tk-heading-actions">
        <form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="margin:0;">
            ' . wp_nonce_field('tk_heartbeat_manual', '_tk_nonce', true, false) . '
            <input type="hidden" name="action" value="tk_heartbeat_manual">
            <button class="button">' . __('Send Heartbeat Now', 'tool-kits') . '</button>
        </form>
    </div>';
    tk_render_page_hero(__('System Monitoring', 'tool-kits'), __('Real-time health tracking and security audits for your WordPress site.', 'tool-kits'), 'dashicons-visibility', $heartbeat_action); 
    ?>
    <div class="tk-card" style="margin:16px 0;">
        <h3>Collector heartbeat delivery</h3>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php tk_nonce_field('tk_heartbeat_settings'); ?>
            <input type="hidden" name="action" value="tk_heartbeat_settings">
            <label for="tk-heartbeat-interval">Automatic heartbeat interval</label>
            <select id="tk-heartbeat-interval" name="heartbeat_interval">
                <?php foreach (array(900 => '15 minutes', 3600 => '1 hour', 21600 => '6 hours', 86400 => '24 hours') as $seconds => $label) : ?>
                    <option value="<?php echo esc_attr($seconds); ?>" <?php selected(tk_heartbeat_interval(), $seconds); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
            <button class="button">Save interval</button>
        </form>
        <?php $retry = get_option('tk_jobs_heartbeat', array()); ?>
        <p class="description">Temporary connection errors are retried up to five times. Authentication and license errors require configuration changes.
            <?php if (!empty($retry['next'])) : ?>
                Next retry: <?php echo esc_html(wp_date('Y-m-d H:i:s T', (int) $retry['next'])); ?> (attempts so far: <?php echo (int) $retry['attempts']; ?>).
            <?php elseif (($retry['status'] ?? '') === 'stopped') : ?>
                Retry stopped after <?php echo (int) $retry['attempts']; ?> attempt(s); check connection diagnostics.
            <?php endif; ?>
            Delivery depends on WP-Cron or a configured server scheduler.
        </p>
    </div>
    <?php
    $notices = array(
        'tk_wpconfig' => array(
            'ok' => array(__('wp-config.php permissions updated.', 'tool-kits'), 'success'),
            'writable' => array(__('wp-config.php write access restored.', 'tool-kits'), 'success'),
            'fail' => array(__('Failed to update wp-config.php permissions. Please adjust manually.', 'tool-kits'), 'error'),
            'missing' => array(__('wp-config.php not found.', 'tool-kits'), 'warning'),
        ),
        'tk_heartbeat' => array(
            'ok' => array(__('Heartbeat sent.', 'tool-kits'), 'success'),
            'fail' => array(__('Heartbeat failed to send.', 'tool-kits') . ' ' . get_transient('tk_heartbeat_last_error'), 'error'),
        ),
        'tk_cache' => array(
            'ok' => array(__('Cache cleared.', 'tool-kits') . ' ' . get_transient('tk_cache_last_notice'), 'success'),
            'fail' => array(__('Cache clear failed.', 'tool-kits') . ' ' . get_transient('tk_cache_last_notice'), 'error'),
        ),
        'tk_admin_review' => array(
            'ok' => array(__('Selected accounts marked as reviewed.', 'tool-kits'), 'success'),
            'partial' => array(__('Some accounts were not marked: none was selected, or an account changed after the page was loaded.', 'tool-kits'), 'warning'),
        ),
        'tk_fs_audit' => array(
            'done' => array(__('Permission audit completed. Nothing was changed.', 'tool-kits'), 'success'),
        ),
        'tk_ds_store' => array(
            'ok' => array(__('.DS_Store/__MACOSX cleanup completed.', 'tool-kits') . ' ' . get_transient('tk_ds_store_last_notice'), 'success'),
            'fail' => array(__('.DS_Store/__MACOSX cleanup failed.', 'tool-kits') . ' ' . get_transient('tk_ds_store_last_notice'), 'error'),
        ),
    );

    foreach ($notices as $get_key => $states) {
        $status = isset($_GET[$get_key]) ? sanitize_key($_GET[$get_key]) : '';
        if (isset($states[$status])) {
            tk_notice($states[$status][0], $states[$status][1]);
        }
    }

    if (isset($_GET['tk_404_updated']) && $_GET['tk_404_updated'] === '1') tk_notice(__('404 monitor settings saved.', 'tool-kits'), 'success');
    if (isset($_GET['tk_404_cleared']) && $_GET['tk_404_cleared'] === '1') tk_notice(__('404 log cleared.', 'tool-kits'), 'success');
    if (isset($_GET['tk_health_updated']) && $_GET['tk_health_updated'] === '1') tk_notice(__('Healthcheck settings saved.', 'tool-kits'), 'success');
    if (isset($_GET['tk_cron_key_regenerated']) && $_GET['tk_cron_key_regenerated'] === '1') tk_notice(__('External cron key regenerated. Update the URL in your server cron or cron service.', 'tool-kits'), 'success');
    if (isset($_GET['tk_operations']) && sanitize_key((string) $_GET['tk_operations']) === 'refreshed') tk_notice(__('Background operations report refreshed.', 'tool-kits'), 'success');
    if (isset($_GET['tk_operations']) && sanitize_key((string) $_GET['tk_operations']) === 'repaired') tk_notice(__('Tool Kits background schedules repaired and rechecked.', 'tool-kits'), 'success');

    $image_report = tk_get_option('image_opt_compression_report', array());
    $image_report = is_array($image_report) ? $image_report : array();
    $image_cleanup_report = tk_get_option('image_opt_cleanup_report', array());
    $image_cleanup_report = is_array($image_cleanup_report) ? $image_cleanup_report : array();
    $geo_visibility_report = tk_get_option('geo_visibility_report', array());
    $geo_visibility_report = is_array($geo_visibility_report) ? $geo_visibility_report : array();
    $geo_ai_report = tk_get_option('geo_ai_access_report', array());
    $geo_ai_report = is_array($geo_ai_report) ? $geo_ai_report : array();
    $image_saved = (int) ($image_report['estimated_saved_bytes'] ?? 0);
    $image_missing = (int) ($image_report['missing_derivatives'] ?? 0);
    $image_score = empty($image_report) ? 0 : max(0, min(100, 100 - min(80, $image_missing * 3)));
    $geo_score = isset($geo_visibility_report['score']) ? (int) $geo_visibility_report['score'] : (int) ($geo_ai_report['score'] ?? 0);
    $monitor_health_score = 100;
    if (empty($connection_summary['collector_status']) || $connection_summary['collector_status'] !== 'configured') {
        $monitor_health_score -= 20;
    }
    if (!empty($healthcheck['cron']['disabled'])) {
        $monitor_health_score -= 25;
    }
    if (empty($monitor_email)) {
        $monitor_health_score -= 10;
    }
    $monitor_health_score = max(0, min(100, $monitor_health_score));
    ?>

    <div class="tk-grid tk-grid-3" style="gap:18px; margin-bottom:22px;">
        <div class="tk-card" style="min-height:150px; display:flex; flex-direction:column; justify-content:space-between;">
            <div>
                <h3 style="margin-top:0; display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-performance"></span> <?php _e('Performance & Images', 'tool-kits'); ?></h3>
                <p class="description"><?php echo empty($image_report) ? esc_html__('No compression report yet.', 'tool-kits') : esc_html(sprintf(__('Saved %s, %d missing optimized copies.', 'tool-kits'), size_format($image_saved), $image_missing)); ?></p>
                <?php if (!empty($image_cleanup_report)) : ?>
                    <p class="description"><?php echo esc_html(sprintf(__('Last cleanup removed %d files.', 'tool-kits'), (int) ($image_cleanup_report['removed'] ?? 0))); ?></p>
                <?php endif; ?>
            </div>
            <p style="margin:0;"><span class="tk-badge <?php echo $image_score >= 80 ? 'tk-on' : ($image_score >= 60 ? 'tk-warn' : ''); ?>"><?php echo esc_html((string) $image_score); ?>%</span> <a href="<?php echo esc_url(tk_admin_url('tool-kits-image-opt')); ?>"><?php _e('Open Image Optimizer', 'tool-kits'); ?></a></p>
        </div>
        <div class="tk-card" style="min-height:150px; display:flex; flex-direction:column; justify-content:space-between;">
            <div>
                <h3 style="margin-top:0; display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-search"></span> <?php _e('GEO / AI Visibility', 'tool-kits'); ?></h3>
                <p class="description"><?php echo !empty($geo_visibility_report) ? esc_html((string) ($geo_visibility_report['url'] ?? '')) : esc_html__('Run AI Visibility Score per URL from the GEO module.', 'tool-kits'); ?></p>
                <p class="description"><?php echo !empty($geo_ai_report) ? esc_html__('AI crawler accessibility review is available.', 'tool-kits') : esc_html__('AI crawler accessibility review has not been run yet.', 'tool-kits'); ?></p>
            </div>
            <p style="margin:0;"><span class="tk-badge <?php echo $geo_score >= 80 ? 'tk-on' : ($geo_score >= 60 ? 'tk-warn' : ''); ?>"><?php echo esc_html((string) $geo_score); ?>%</span> <a href="<?php echo esc_url(tk_admin_url('tool-kits-geo') . '#ai-visibility'); ?>"><?php _e('Open GEO', 'tool-kits'); ?></a></p>
        </div>
        <div class="tk-card" style="min-height:150px; display:flex; flex-direction:column; justify-content:space-between;">
            <div>
                <h3 style="margin-top:0; display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-heart"></span> <?php _e('Monitoring', 'tool-kits'); ?></h3>
                <p class="description"><?php echo $connection_summary['collector_status'] === 'configured' ? esc_html__('Collector connection configured.', 'tool-kits') : esc_html__('Collector connection is not configured.', 'tool-kits'); ?></p>
                <p class="description"><?php echo !empty($healthcheck['cron']['disabled']) ? esc_html__('WP-Cron is disabled.', 'tool-kits') : esc_html__('WP-Cron is available.', 'tool-kits'); ?></p>
            </div>
            <p style="margin:0;"><span class="tk-badge <?php echo $monitor_health_score >= 80 ? 'tk-on' : ($monitor_health_score >= 60 ? 'tk-warn' : ''); ?>"><?php echo esc_html((string) $monitor_health_score); ?>%</span> <a href="#health" onclick="document.querySelector('[data-panel=health]').click(); return false;"><?php _e('Open Healthcheck', 'tool-kits'); ?></a></p>
        </div>
    </div>

    <div class="tk-tabs" id="tk-monitoring-tabs" data-tk-tabs-managed="1">
        <div class="tk-tabs-nav">
            <button type="button" class="tk-tabs-nav-button is-active" data-panel="realtime"><?php _e('Realtime', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="overview"><?php _e('Security Overview', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="checks"><?php _e('Checks', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="actions"><?php _e('Actions', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="server"><?php _e('Server', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="filesystem"><?php _e('Filesystem', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="missing"><?php _e('404 Monitor', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="health"><?php _e('Healthcheck', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="operations"><?php _e('Background Jobs', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="integrity"><?php _e('Integrity', 'tool-kits'); ?></button>
            <button type="button" class="tk-tabs-nav-button" data-panel="administrators"><?php _e('Administrators', 'tool-kits'); ?></button>
        </div>
        <div class="tk-tabs-content" id="tk-monitoring-tabs-content">
            <!-- Panel: Overview -->
            <div class="tk-card tk-tab-panel" data-panel-id="overview">
                <div class="tk-grid tk-grid-3" style="gap:24px;">
                    <div class="tk-card" style="text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:30px 20px;">
                        <?php 
                        $active_hardening = tk_hardening_active_items();
                        $total_possible = 20; 
                        $score = count($active_hardening);
                        $percent = min(100, round(($score / $total_possible) * 100));
                        $score_color = $percent > 70 ? '#27ae60' : ($percent > 40 ? '#f39c12' : '#e74c3c');
                        $dash = round(2 * pi() * 45); 
                        $offset = $dash - ($dash * ($percent / 100));
                        ?>
                        <div style="position:relative; width:100px; height:100px; margin-bottom:20px;">
                            <svg viewBox="0 0 100 100" style="width:100px; height:100px; transform: rotate(-90deg);">
                                <circle cx="50" cy="50" r="45" fill="none" stroke="var(--tk-bg-soft)" stroke-width="8" />
                                <circle cx="50" cy="50" r="45" fill="none" stroke="<?php echo $score_color; ?>" stroke-width="8" stroke-dasharray="<?php echo $dash; ?>" stroke-dashoffset="<?php echo $offset; ?>" stroke-linecap="round" />
                            </svg>
                            <div style="position:absolute; top:50%; left:50%; transform:translate(-50%, -50%); font-size:20px; font-weight:800; color:var(--tk-text);">
                                <?php echo $percent; ?>%
                            </div>
                        </div>
                        <h3 style="margin:0 0 4px; font-size:16px;">Hardening Score</h3>
                        <p class="description" style="margin-bottom:16px;"><?php printf(__('%d features active', 'tool-kits'), $score); ?></p>
                        <a href="<?php echo esc_url(tk_admin_url(tk_hardening_page_slug())); ?>" class="button button-primary" style="width:100%; border-radius:8px;"><?php _e('Optimize Now', 'tool-kits'); ?></a>
                    </div>
                    
                    <div class="tk-card" style="text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:30px 20px;">
                        <div style="width:60px; height:60px; border-radius:50%; background:var(--tk-bg-soft); display:flex; align-items:center; justify-content:center; margin-bottom:20px; color:var(--tk-primary);">
                            <span class="dashicons dashicons-shield-alt" style="font-size:32px; width:32px; height:32px;"></span>
                        </div>
                        <?php 
                        $fim_last = (int) tk_get_option('tk_fim_last_scan_time', 0);
                        $fim_result = tk_get_option('tk_fim_last_scan_result', array());
                        $fim_status = __('Never Scanned', 'tool-kits');
                        $fim_badge = '';
                        if ($fim_last > 0) {
                            if (empty($fim_result)) {
                                $fim_status = __('Safe', 'tool-kits');
                                $fim_badge = 'tk-on';
                            } else {
                                $fim_status = sprintf(__('%d Altered', 'tool-kits'), count($fim_result));
                                $fim_badge = 'tk-warn';
                            }
                        }
                        ?>
                        <h3 style="margin:0 0 4px; font-size:16px;">File Integrity</h3>
                        <p class="description" style="margin-bottom:16px;"><?php echo $fim_last > 0 ? __('Last scan:', 'tool-kits') . ' ' . date_i18n('Y-m-d H:i', $fim_last) : __('Not scanned yet', 'tool-kits'); ?></p>
                        <div style="display:flex; gap:8px; width:100%;">
                            <span class="tk-badge <?php echo $fim_badge; ?>" style="flex:1; display:flex; align-items:center; justify-content:center;"><?php echo esc_html($fim_status); ?></span>
                            <button type="button" class="button" onclick="document.querySelector('[data-panel=integrity]').click();"><?php _e('Scan', 'tool-kits'); ?></button>
                        </div>
                    </div>

                    <div class="tk-card" style="text-align:center; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:30px 20px;">
                        <div style="width:60px; height:60px; border-radius:50%; background:var(--tk-bg-soft); display:flex; align-items:center; justify-content:center; margin-bottom:20px; color:#e74c3c;">
                            <span class="dashicons dashicons-warning" style="font-size:32px; width:32px; height:32px;"></span>
                        </div>
                        <?php 
                        $spam_log = tk_get_option('antispam_log', array());
                        $spam_count = count($spam_log);
                        ?>
                        <h3 style="margin:0 0 4px; font-size:16px;">Spam Blocked</h3>
                        <p class="description" style="margin-bottom:16px;"><?php printf(__('%d requests caught', 'tool-kits'), $spam_count); ?></p>
                        <a href="<?php echo esc_url(tk_admin_url('tool-kits-security-spam')); ?>" class="button" style="width:100%; border-radius:8px;"><?php _e('View Audit Logs', 'tool-kits'); ?></a>
                    </div>
                </div>
            </div>

            <!-- Panel: Checks -->
            <div class="tk-card tk-tab-panel" data-panel-id="checks">
                <h2><?php _e('Configuration Checks', 'tool-kits'); ?></h2>
                <p><?php _e('Quick scan for common misconfigurations that can expose sensitive files or data.', 'tool-kits'); ?></p>
                <table class="widefat striped">
                    <tbody>
                    <?php foreach ($checks as $check) :
                        $status = isset($check['status']) ? $check['status'] : 'unknown';
                        $badge_class = $status === 'ok' ? 'tk-on' : ($status === 'warn' ? 'tk-warn' : '');
                        $badge_label = $status === 'ok' ? __('OK', 'tool-kits') : ($status === 'warn' ? __('Warning', 'tool-kits') : __('Unknown', 'tool-kits'));
                        $action_label = isset($check['action_label']) ? (string) $check['action_label'] : '';
                        $action_url = isset($check['action_url']) ? (string) $check['action_url'] : '';
                    ?>
                        <tr>
                            <th><?php echo esc_html($check['label']); ?></th>
                            <td><span class="tk-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html($badge_label); ?></span></td>
                            <td><?php echo esc_html($check['detail']); ?></td>
                            <td>
                                <?php if ($action_label !== '' && $action_url !== '') : ?>
                                    <a href="<?php echo esc_url($action_url); ?>"><?php echo esc_html($action_label); ?></a>
                                <?php else : ?>
                                    -
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (function_exists('tk_operations_health_render_panel')) { tk_operations_health_render_panel(is_array($operations_health ?? null) ? $operations_health : array()); } ?>

            <div class="tk-card tk-tab-panel" data-panel-id="actions">
                <h2><?php _e('Quick Actions', 'tool-kits'); ?></h2>
                <p class="description"><?php _e('Perform critical maintenance and system adjustments instantly.', 'tool-kits'); ?></p>
                
                <div class="tk-grid tk-grid-3" style="gap:24px; margin-top:24px;">
                    <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:16px;">
                        <h4 style="margin:0 0 12px;"><?php _e('System Updates', 'tool-kits'); ?></h4>
                        <p class="description" style="margin-bottom:20px;"><?php _e('Toggle automatic WordPress core background updates.', 'tool-kits'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php tk_nonce_field('tk_toggle_core_updates'); ?>
                            <input type="hidden" name="action" value="tk_toggle_core_updates">
                            <button class="button button-hero <?php echo $core_auto ? '' : 'button-primary'; ?>" name="core_updates" value="<?php echo $core_auto ? '0' : '1'; ?>" style="width: 100%; border-radius:10px;">
                                <?php echo $core_auto ? __('Disable Core Updates', 'tool-kits') : __('Enable Core Updates', 'tool-kits'); ?>
                            </button>
                        </form>
                    </div>

                    <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:16px;">
                        <h4 style="margin:0 0 12px;"><?php _e('Cache Purge', 'tool-kits'); ?></h4>
                        <p class="description" style="margin-bottom:20px;"><?php _e('Flush all registered page and object caches immediately.', 'tool-kits'); ?></p>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <?php tk_nonce_field('tk_clear_cache'); ?>
                            <input type="hidden" name="action" value="tk_clear_cache">
                            <button class="button button-primary button-hero" style="width: 100%"><?php _e('Clear All Caches', 'tool-kits'); ?></button>
                        </form>
                    </div>

                    <?php if ($wp_config_path !== '') : ?>
                        <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:16px;">
                            <h4 style="margin:0 0 12px;"><?php _e('Wp-Config Guard', 'tool-kits'); ?></h4>
                            <p class="description" style="margin-bottom:20px;"><?php _e('Removes write access to wp-config.php. Restoring returns the mode it had before. If PHP owns the file, injected code can undo this.', 'tool-kits'); ?></p>
                            <?php if (is_writable($wp_config_path)) : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php tk_nonce_field('tk_set_wpconfig_readonly'); ?>
                                    <input type="hidden" name="action" value="tk_set_wpconfig_readonly">
                                    <button class="button button-primary button-hero" style="width: 100%"><?php _e('Set to Read-Only', 'tool-kits'); ?></button>
                                </form>
                            <?php else : ?>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <?php tk_nonce_field('tk_set_wpconfig_writable'); ?>
                                    <input type="hidden" name="action" value="tk_set_wpconfig_writable">
                                    <button class="button button-hero" style="width: 100%"><?php _e('Restore Write Access', 'tool-kits'); ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <?php if (function_exists('tk_hardening_wpconfig_recommendations')) : ?>
                    <h3 style="margin-top:32px;"><?php _e('wp-config Recommendations', 'tool-kits'); ?></h3>
                    <p class="description"><?php _e('Status of the wp-config.php constants that control file edits and updates. Tool Kits does not change wp-config.php; copy the lines you need.', 'tool-kits'); ?></p>
                    <table class="widefat striped" style="margin-top:12px;">
                        <thead>
                            <tr>
                                <th><?php _e('Constant', 'tool-kits'); ?></th>
                                <th><?php _e('Current', 'tool-kits'); ?></th>
                                <th><?php _e('Recommended', 'tool-kits'); ?></th>
                                <th><?php _e('Status', 'tool-kits'); ?></th>
                                <th><?php _e('Details', 'tool-kits'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach (tk_hardening_wpconfig_recommendations() as $rec) :
                            $rec_class = $rec['status'] === 'ok' ? 'tk-on' : ($rec['status'] === 'review' ? 'tk-warn' : '');
                            $rec_label = $rec['status'] === 'ok' ? __('OK', 'tool-kits') : ($rec['status'] === 'review' ? __('Review', 'tool-kits') : __('Optional', 'tool-kits'));
                        ?>
                            <tr>
                                <th><code><?php echo esc_html($rec['constant']); ?></code></th>
                                <td><code><?php echo esc_html($rec['current']); ?></code></td>
                                <td><?php echo esc_html($rec['recommended']); ?></td>
                                <td><span class="tk-badge <?php echo esc_attr($rec_class); ?>"><?php echo esc_html($rec_label); ?></span></td>
                                <td><?php echo esc_html($rec['detail']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <p style="margin-top:12px;"><?php _e('Recommended lines for wp-config.php, above "That\'s all, stop editing!":', 'tool-kits'); ?></p>
                    <pre style="background:var(--tk-bg-soft); padding:12px; border-radius:8px; overflow:auto;">define('DISALLOW_FILE_EDIT', true);
define('WP_AUTO_UPDATE_CORE', 'minor');
// On production. Replace existing WP_DEBUG lines instead of adding a second one:
define('WP_DEBUG', false);
define('WP_DEBUG_DISPLAY', false);
// Only if the site runs on HTTPS:
define('FORCE_SSL_ADMIN', true);
// Only if plugins and themes are updated over SSH or a deploy:
// define('DISALLOW_FILE_MODS', true);</pre>
                <?php endif; ?>
            </div>

            <!-- Panel: Server -->
            <div class="tk-card tk-tab-panel" data-panel-id="server">
                <h2><?php _e('Server Rules', 'tool-kits'); ?></h2>
                <p><strong><?php _e('Server detected:', 'tool-kits'); ?></strong> <?php echo esc_html(strtoupper($server)); ?></p>
                <p><strong><?php _e('Recommended snippet status:', 'tool-kits'); ?></strong>
                    <?php
                    $badge_class = $server_status['status'] === 'ok' ? 'tk-on' : ($server_status['status'] === 'warn' ? 'tk-warn' : '');
                    $badge_label = $server_status['status'] === 'ok' ? __('Applied', 'tool-kits') : ($server_status['status'] === 'warn' ? __('Not detected', 'tool-kits') : __('Unknown', 'tool-kits'));
                    ?>
                    <span class="tk-badge <?php echo esc_attr($badge_class); ?>"><?php echo esc_html($badge_label); ?></span>
                    <span class="description"><?php echo esc_html($server_status['detail']); ?></span>
                </p>
                <?php if (tk_get_option('hardening_server_aware_enabled', 1) && !empty($server_rules)) : ?>
                    <p><strong><?php _e('Server-aware rules', 'tool-kits'); ?></strong></p>
                    <ul class="tk-list">
                        <?php foreach ($server_rules as $rule) : ?>
                            <li>&#10003; <?php echo esc_html($rule); ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if (tk_get_option('hardening_server_aware_enabled', 1) && $server_snippet !== '') : ?>
                    <p><strong><?php _e('Recommended snippet', 'tool-kits'); ?></strong></p>
                    <pre style="background: #f1f5f9; padding: 15px; border-radius: 8px; font-size: 12px;"><?php echo esc_html($server_snippet); ?></pre>
                <?php endif; ?>
            </div>

            <!-- Panel: Filesystem -->
            <div class="tk-card tk-tab-panel" data-panel-id="filesystem">
                <?php if (function_exists('tk_fs_audit_render')) { tk_fs_audit_render(); } ?>
                <?php if (function_exists('tk_fs_protection_render')) { tk_fs_protection_render(); } ?>
                <?php 
                $largest_files = tk_monitoring_get_largest_files(10);
                $total_largest_size = 0;
                $absolute_largest = 0;
                foreach ($largest_files as $f) {
                    $total_largest_size += $f['size'];
                    if ($f['size'] > $absolute_largest) $absolute_largest = $f['size'];
                }
                ?>

                <div class="tk-rt-grid" style="margin-bottom:24px;">
                    <div class="tk-rt-card" style="padding:15px;">
                        <span class="dashicons dashicons-email-alt" style="font-size:20px;"></span>
                        <h4 style="font-size:10px;"><?php _e('Alert Email', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:14px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;" title="<?php echo esc_attr((string) $monitor_email); ?>">
                            <?php echo !empty($monitor_email) ? esc_html($monitor_email) : __('Not Set', 'tool-kits'); ?>
                        </div>
                    </div>
                    <div class="tk-rt-card" style="padding:15px;">
                        <span class="dashicons dashicons-cloud" style="font-size:20px;"></span>
                        <h4 style="font-size:10px;"><?php _e('Connection', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:16px;">
                            <?php echo $connection_summary['collector_status'] === 'configured' ? '<span style="color:#27ae60;">Active</span>' : '<span style="color:#94a3b8;">Missing</span>'; ?>
                        </div>
                    </div>
                    <div class="tk-rt-card" style="padding:15px;">
                        <span class="dashicons dashicons-database-export" style="font-size:20px;"></span>
                        <h4 style="font-size:10px;"><?php _e('Root Files Size', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:18px;"><?php echo size_format($total_largest_size); ?></div>
                    </div>
                </div>

                <div class="tk-responsive-grid" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap:20px;">
                    <div class="tk-card">
                        <h3 style="display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-media-archive"></span> <?php _e('Largest Files in Root', 'tool-kits'); ?></h3>
                        <?php if (empty($largest_files)) : ?>
                            <p><em><?php _e('No files detected or scan failed.', 'tool-kits'); ?></em></p>
                        <?php else : ?>
                            <div style="margin-top:15px;">
                                <?php foreach ($largest_files as $f) : 
                                    $p = $absolute_largest > 0 ? round(($f['size'] / $absolute_largest) * 100) : 0;
                                ?>
                                    <div style="margin-bottom:12px;">
                                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                                            <code style="overflow:hidden; text-overflow:ellipsis; white-space:nowrap; max-width:70%;"><?php echo esc_html($f['path']); ?></code>
                                            <span style="font-weight:600;"><?php echo size_format($f['size']); ?></span>
                                        </div>
                                        <div class="tk-progress"><div class="tk-progress-bar" style="width:<?php echo $p; ?>%; opacity:<?php echo 0.4 + ($p/200); ?>;"></div></div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="tk-card">
                        <h3 style="display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-admin-settings"></span> <?php _e('Settings & Tools', 'tool-kits'); ?></h3>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                            <?php tk_nonce_field('tk_monitoring_save'); ?>
                            <input type="hidden" name="action" value="tk_monitoring_save">
                            <label style="font-size:12px; color:var(--tk-muted);"><?php _e('Alert Email', 'tool-kits'); ?></label>
                            <div style="display:flex; gap:8px; margin-top:4px;">
                                <input style="flex-grow:1;" type="email" name="monitoring_email" value="<?php echo esc_attr((string) $monitor_email); ?>" placeholder="admin@example.com">
                                <button class="button button-primary" name="monitoring_action" value="save"><?php _e('Save', 'tool-kits'); ?></button>
                            </div>
                        </form>

                        <div style="background:var(--tk-bg-soft); padding:12px; border-radius:8px; border:1px solid var(--tk-border-soft); margin-bottom: 16px;">
                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                <?php tk_nonce_field('tk_remove_ds_store'); ?>
                                <input type="hidden" name="action" value="tk_remove_ds_store">
                                <button class="button button-secondary" style="width:100%"><?php _e('Remove .DS_Store & __MACOSX', 'tool-kits'); ?></button>
                            </form>
                        </div>
                    </div>
                </div>

                <?php if (!empty($noncore_root)) : ?>
                    <div class="tk-card" style="margin-top:20px;">
                        <h3 style="display:flex; align-items:center; gap:8px;"><span class="dashicons dashicons-warning"></span> <?php _e('Non-core Root Entries', 'tool-kits'); ?></h3>
                        <p class="description"><?php _e('Suspicious or extra files detected in WordPress root directory.', 'tool-kits'); ?></p>
                        <ul class="tk-list" style="columns: 2; -webkit-columns: 2; -moz-columns: 2; margin-top:10px;">
                            <?php foreach (array_slice($noncore_root, 0, 50) as $entry) : ?>
                                <li style="font-size:12px;"><code><?php echo esc_html($entry); ?></code></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Panel: Realtime -->
            <div class="tk-card tk-tab-panel is-active" data-panel-id="realtime">
                <div class="tk-rt-panel-header">
                    <h2><?php _e('Health Monitor Real-Time', 'tool-kits'); ?></h2>
                    <div id="tk-rt-pulse" class="tk-pulse" title="Live Heartbeat"></div>
                </div>
                <div class="tk-rt-status-row">
                    <p id="tk-rt-status" role="status"><?php _e('Loading metrics...', 'tool-kits'); ?></p>
                    <button type="button" class="button" id="tk-rt-retry" hidden><span class="dashicons dashicons-update" aria-hidden="true"></span> <?php _e('Retry', 'tool-kits'); ?></button>
                </div>

                <div class="tk-rt-grid">
                    <div class="tk-rt-card">
                        <span class="dashicons dashicons-dashboard"></span>
                        <h4><?php _e('CPU Load (1m)', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" id="tk-rt-cpu">-</div>
                        <div class="tk-progress"><div id="tk-rt-cpu-bar" class="tk-progress-bar" style="width:0%; transition: all 0.5s ease-in-out;"></div></div>
                    </div>
                    <div class="tk-rt-card">
                        <span class="dashicons dashicons-performance"></span>
                        <h4><?php _e('Load Time', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" id="tk-rt-load">-</div>
                    </div>
                    <div class="tk-rt-card">
                        <span class="dashicons dashicons-rest-api"></span>
                        <h4><?php _e('AJAX RTT', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" id="tk-rt-rtt">-</div>
                    </div>
                    <div class="tk-rt-card">
                        <span class="dashicons dashicons-database"></span>
                        <h4><?php _e('Memory', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" id="tk-rt-mem">-</div>
                        <div class="tk-progress"><div id="tk-rt-mem-bar" class="tk-progress-bar" style="width:0%; transition: all 0.5s ease-in-out;"></div></div>
                    </div>
                    <div class="tk-rt-card">
                        <span class="dashicons dashicons-warning"></span>
                        <h4><?php _e('Error Rate', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" id="tk-rt-errors">-</div>
                    </div>
                </div>
            </div>

            <!-- Panel: 404 Monitor -->
            <div class="tk-card tk-tab-panel" data-panel-id="missing">
                <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:16px;">
                    <h2 style="margin:0;"><?php _e('404 Monitor', 'tool-kits'); ?></h2>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:0;">
                        <?php tk_nonce_field('tk_404_monitoring_clear'); ?>
                        <input type="hidden" name="action" value="tk_404_monitoring_clear">
                        <button class="button button-secondary" data-confirm="Clear 404 log?"><?php _e('Clear Log', 'tool-kits'); ?></button>
                    </form>
                </div>
                <p class="description"><?php _e('Track missing URLs to fix broken links and spot suspicious scanning activity.', 'tool-kits'); ?></p>
                
                <?php 
                $total_hits = 0;
                $unique_paths = count($log_values);
                $top_path = '-';
                $max_hits = 0;
                foreach ($log_values as $entry) {
                    $hits = (int) $entry['count'];
                    $total_hits += $hits;
                    if ($hits > $max_hits) {
                        $max_hits = $hits;
                        $top_path = $entry['path'];
                    }
                }
                ?>

                <div class="tk-rt-grid" style="margin-bottom:20px;">
                    <div class="tk-rt-card" style="padding:15px;">
                        <span class="dashicons dashicons-chart-bar" style="font-size:20px;"></span>
                        <h4 style="font-size:10px;"><?php _e('Total Hits', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:18px;"><?php echo number_format($total_hits); ?></div>
                    </div>
                    <div class="tk-rt-card" style="padding:15px;">
                        <span class="dashicons dashicons-admin-links" style="font-size:20px;"></span>
                        <h4 style="font-size:10px;"><?php _e('Unique Paths', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:18px;"><?php echo number_format($unique_paths); ?></div>
                    </div>
                    <div class="tk-rt-card" style="padding:15px; grid-column: span 2;">
                        <span class="dashicons dashicons-warning" style="font-size:20px; color:#e74c3c;"></span>
                        <h4 style="font-size:10px;"><?php _e('Top Hotspot', 'tool-kits'); ?></h4>
                        <div class="tk-rt-value" style="font-size:14px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; margin-top:5px;" title="<?php echo esc_attr($top_path); ?>">
                            <code><?php echo esc_html($top_path); ?></code>
                        </div>
                    </div>
                </div>

                <?php if (empty($log_values)) : ?>
                    <p><em><?php _e('No 404 errors recorded yet.', 'tool-kits'); ?></em></p>
                <?php else : ?>
                    <div class="tk-table-scroll">
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th>Path</th>
                                    <th style="width:80px;">Hits</th>
                                    <th style="width:150px;">Last Hit</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_slice($log_values, 0, 50) as $entry) : 
                                    $is_high = (int) $entry['count'] > 10;
                                ?>
                                    <tr>
                                        <td><code><?php echo esc_html($entry['path']); ?></code></td>
                                        <td><span class="<?php echo $is_high ? 'tk-badge tk-adv' : ''; ?>"><?php echo (int) $entry['count']; ?></span></td>
                                        <td><small><?php echo date_i18n('Y-m-d H:i', (int) $entry['last']); ?></small></td>
                                        <td>
                                            <div class="tk-log-details">
                                                <table class="widefat striped tk-detail-table">
                                                    <?php if (!empty($entry['ref'])) : ?>
                                                        <tr>
                                                            <th scope="row">Referer:</th>
                                                            <td><?php echo esc_html($entry['ref']); ?></td>
                                                        </tr>
                                                    <?php endif; ?>
                                                    <?php if (!empty($entry['ua'])) : ?>
                                                        <tr>
                                                            <th scope="row">Agent:</th>
                                                            <td><?php echo esc_html($entry['ua']); ?></td>
                                                        </tr>
                                                    <?php endif; ?>
                                                    <?php if (empty($entry['ref']) && empty($entry['ua'])) : ?>
                                                        <tr><td>&mdash;</td></tr>
                                                    <?php endif; ?>
                                                </table>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Panel: Healthcheck -->
            <div class="tk-card tk-tab-panel" data-panel-id="health">
                <?php
                $health_enabled = (int) tk_get_option('monitoring_healthcheck_enabled', 0) === 1;
                $health_time = isset($healthcheck['time']) ? (int) $healthcheck['time'] : 0;
                $health_load = isset($healthcheck['server']['load']) && is_array($healthcheck['server']['load']) ? $healthcheck['server']['load'] : null;
                $health_disk_free = isset($healthcheck['server']['disk_free']) ? $healthcheck['server']['disk_free'] : null;
                $health_disk_total = isset($healthcheck['server']['disk_total']) ? $healthcheck['server']['disk_total'] : null;
                $health_cron_next = isset($healthcheck['cron']['next']) ? $healthcheck['cron']['next'] : null;
                $health_cron_disabled = !empty($healthcheck['cron']['disabled']);
                $health_disk_label = '-';
                if (is_numeric($health_disk_free) && is_numeric($health_disk_total) && (int) $health_disk_total > 0) {
                    $health_disk_used_pct = round((1 - ((int) $health_disk_free / (int) $health_disk_total)) * 100, 1);
                    $health_disk_label = size_format((int) $health_disk_free) . ' free / ' . size_format((int) $health_disk_total) . ' total (' . $health_disk_used_pct . '% used)';
                }
                ?>
                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:20px;">
                    <div>
                        <h2 style="margin:0 0 6px;"><?php _e('Healthcheck', 'tool-kits'); ?></h2>
                        <p class="description" style="margin:0;"><?php _e('Expose a protected JSON endpoint for uptime monitors and collector checks.', 'tool-kits'); ?></p>
                    </div>
                    <span class="tk-badge <?php echo $health_enabled ? 'tk-on' : ''; ?>"><?php echo $health_enabled ? esc_html__('Enabled', 'tool-kits') : esc_html__('Disabled', 'tool-kits'); ?></span>
                </div>

                <div class="tk-grid tk-grid-3" style="gap:20px; margin-bottom:22px;">
                    <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px;">
                        <h4 style="margin:0 0 8px;"><?php _e('Endpoint Status', 'tool-kits'); ?></h4>
                        <p style="margin:0; font-size:18px; font-weight:800; color:<?php echo $health_enabled && $health_key !== '' ? '#27ae60' : '#f39c12'; ?>;">
                            <?php echo $health_enabled && $health_key !== '' ? esc_html__('Ready', 'tool-kits') : esc_html__('Needs Setup', 'tool-kits'); ?>
                        </p>
                        <p class="description" style="margin:8px 0 0;"><?php echo $health_time > 0 ? esc_html(date_i18n('Y-m-d H:i:s', $health_time)) : esc_html__('No snapshot yet', 'tool-kits'); ?></p>
                    </div>
                    <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px;">
                        <h4 style="margin:0 0 8px;"><?php _e('Load Average', 'tool-kits'); ?></h4>
                        <p style="margin:0; font-size:18px; font-weight:800;">
                            <?php
                            echo is_array($health_load) && isset($health_load[0])
                                ? esc_html(implode(' / ', array_map(static function($value) { return number_format((float) $value, 2); }, array_slice($health_load, 0, 3))))
                                : esc_html__('Unavailable', 'tool-kits');
                            ?>
                        </p>
                        <p class="description" style="margin:8px 0 0;"><?php _e('1m / 5m / 15m', 'tool-kits'); ?></p>
                    </div>
                    <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px;">
                        <h4 style="margin:0 0 8px;"><?php _e('WP-Cron', 'tool-kits'); ?></h4>
                        <p style="margin:0; font-size:18px; font-weight:800; color:<?php echo $health_cron_disabled ? '#e74c3c' : 'inherit'; ?>;">
                            <?php echo $health_cron_disabled ? esc_html__('Disabled', 'tool-kits') : esc_html__('Enabled', 'tool-kits'); ?>
                        </p>
                        <p class="description" style="margin:8px 0 0;">
                            <?php echo is_numeric($health_cron_next) && (int) $health_cron_next > 0 ? esc_html__('Next:', 'tool-kits') . ' ' . esc_html(date_i18n('Y-m-d H:i', (int) $health_cron_next)) : esc_html__('Next run unavailable', 'tool-kits'); ?>
                        </p>
                    </div>
                </div>

                <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px; margin-bottom:22px;">
                    <h4 style="margin:0 0 12px;"><?php _e('Endpoint URL', 'tool-kits'); ?></h4>
                    <?php if ($health_key === '') : ?>
                        <p class="description" style="margin-top:0;"><?php _e('Set a secret key below before using the external healthcheck endpoint.', 'tool-kits'); ?></p>
                    <?php endif; ?>
                    <code style="display:block; padding:12px; background:#fff; border:1px solid var(--tk-border-soft); border-radius:8px; word-break:break-all;"><?php echo esc_html($health_url); ?></code>
                    <p class="description" style="margin-bottom:0;"><?php echo esc_html__('Disk:', 'tool-kits') . ' ' . esc_html($health_disk_label); ?></p>
                </div>

                <?php if (function_exists('tk_monitoring_external_cron_url')) : $tk_cron_url = tk_monitoring_external_cron_url(); ?>
                <div class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px; margin-bottom:22px;" id="external-cron">
                    <h4 style="margin:0 0 8px;"><?php _e('External Cron URL', 'tool-kits'); ?></h4>
                    <p class="description" style="margin-top:0;"><?php _e('Tool Kits blocks public requests to wp-cron.php. Point your server crontab or cron service at this URL so scheduled tasks (security alerts, heartbeat, scans) run on time. Keep it private: the key lets anyone trigger WP-Cron.', 'tool-kits'); ?></p>
                    <code style="display:block; padding:12px; background:#fff; border:1px solid var(--tk-border-soft); border-radius:8px; word-break:break-all;"><?php echo esc_html($tk_cron_url); ?></code>
                    <p style="margin:12px 0 6px; font-weight:600;"><?php _e('Example crontab line (every 5 minutes):', 'tool-kits'); ?></p>
                    <code style="display:block; padding:12px; background:#fff; border:1px solid var(--tk-border-soft); border-radius:8px; word-break:break-all;"><?php echo esc_html('*/5 * * * * curl -fsS "' . $tk_cron_url . '" >/dev/null 2>&1'); ?></code>
                    <p class="description"><?php _e('Once the external cron runs, you can add define( \'DISABLE_WP_CRON\', true ); to wp-config.php so visitors no longer trigger WP-Cron.', 'tool-kits'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin:0;" onsubmit="return window.confirm('<?php echo esc_js(__('Regenerate the key? The current URL stops working immediately.', 'tool-kits')); ?>');">
                        <?php tk_nonce_field('tk_wp_cron_key_regenerate'); ?>
                        <input type="hidden" name="action" value="tk_wp_cron_key_regenerate">
                        <button class="button"><?php _e('Regenerate key', 'tool-kits'); ?></button>
                    </form>
                </div>
                <?php endif; ?>

                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tk-card" style="background:var(--tk-bg-soft); border-radius:12px;">
                    <?php tk_nonce_field('tk_healthcheck_save'); ?>
                    <input type="hidden" name="action" value="tk_healthcheck_save">
                    <h4 style="margin:0 0 16px;"><?php _e('Healthcheck Settings', 'tool-kits'); ?></h4>
                    <label style="display:flex; align-items:center; gap:8px; margin-bottom:14px;">
                        <input type="checkbox" name="monitoring_healthcheck_enabled" value="1" <?php checked($health_enabled); ?>>
                        <span><?php _e('Enable public healthcheck endpoint with secret key protection', 'tool-kits'); ?></span>
                    </label>
                    <label style="display:block; margin-bottom:14px;">
                        <span style="display:block; font-weight:700; margin-bottom:6px;"><?php _e('Secret Key', 'tool-kits'); ?></span>
                        <input class="regular-text" type="text" name="monitoring_healthcheck_key" value="<?php echo esc_attr($health_key); ?>" placeholder="<?php esc_attr_e('Enter a strong random key', 'tool-kits'); ?>" style="width:100%; max-width:520px;">
                    </label>
                    <button class="button button-primary"><?php _e('Save Healthcheck Settings', 'tool-kits'); ?></button>
                </form>
            </div>

            <!-- Panel: Integrity -->
            <div class="tk-card tk-tab-panel" data-panel-id="integrity">
                <h2><?php _e('File Integrity Monitoring (FIM)', 'tool-kits'); ?></h2>
                <?php if (isset($_GET['tk_fim_msg'])) : ?>
                    <?php tk_notice(esc_html(sanitize_text_field(wp_unslash($_GET['tk_fim_msg']))), (isset($_GET['tk_fim_status']) && $_GET['tk_fim_status'] === 'fail') ? 'error' : 'success'); ?>
                <?php endif; ?>
                <p><?php _e('Compare local WordPress core files against official WordPress.org checksums, and find code files in wp-admin and wp-includes that are not part of WordPress.', 'tool-kits'); ?></p>
                
                <div style="display:flex; gap:10px; margin-bottom:20px;">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php tk_nonce_field('tk_fim_scan'); ?>
                        <input type="hidden" name="action" value="tk_fim_scan">
                        <button class="button button-primary"><?php _e('Scan Core Files Now', 'tool-kits'); ?></button>
                    </form>
                </div>
                
                <?php 
                $last_scan = (int) tk_get_option('tk_fim_last_scan_time', 0);
                if ($last_scan > 0) : 
                    $altered_files = tk_get_option('tk_fim_last_scan_result', array());
                ?>
                    <div style="background:var(--tk-bg-soft); padding:20px; border-radius:12px; border:1px solid var(--tk-border-soft);">
                        <p><strong><?php _e('Last Scan:', 'tool-kits'); ?></strong> <?php echo date_i18n('Y-m-d H:i:s', $last_scan); ?></p>
                        <?php if (empty($altered_files)) : ?>
                            <div class="tk-alert tk-alert-success">&#10003; <?php _e('Checked core files matched WordPress.org checksums, and no extra code files were found in wp-admin or wp-includes. Missing optional content bundles and distribution documentation are excluded.', 'tool-kits'); ?></div>
                        <?php else : ?>
                            <div class="tk-alert tk-alert-error">
                                <h3><?php printf(__('%d core integrity issues detected', 'tool-kits'), count($altered_files)); ?></h3>
                                <ul style="margin-top: 10px;">
                                    <?php foreach (array_slice($altered_files, 0, 20) as $file) : ?>
                                        <li><code><?php echo esc_html($file); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php
                $fim_plugins_report = get_option(TK_FIM_PLUGINS_REPORT_OPTION, array());
                $fim_plugins_rows = is_array($fim_plugins_report) && isset($fim_plugins_report['plugins']) && is_array($fim_plugins_report['plugins']) ? $fim_plugins_report['plugins'] : array();
                $fim_plugins_next = wp_next_scheduled('tk_fim_plugins_cron');
                $fim_mode_labels = array(
                    'official' => __('WordPress.org release', 'tool-kits'),
                    'local' => __('Saved snapshot', 'tool-kits'),
                    'new' => __('Snapshot created', 'tool-kits'),
                    'unchecked' => __('Not checked yet', 'tool-kits'),
                );
                ?>
                <h3 style="margin-top:28px;"><?php _e('Plugin Files', 'tool-kits'); ?></h3>
                <p><?php _e('Plugins from WordPress.org are compared with the checksums of their release. Other plugins are compared with a snapshot of their code files taken on their first scan. Changed, added and missing code files are reported; updates through WordPress are picked up automatically. A daily scan emails the Alert Email once per new set of changes.', 'tool-kits'); ?></p>

                <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center; margin-bottom:20px;">
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:flex; gap:10px; align-items:center;">
                        <?php tk_nonce_field('tk_fim_plugins_settings'); ?>
                        <input type="hidden" name="action" value="tk_fim_plugins_settings">
                        <label><input type="checkbox" name="fim_plugins_enabled" value="1" <?php checked((int) tk_get_option('fim_plugins_enabled', 1), 1); ?>> <?php _e('Scan core, plugin, theme and custom code files daily', 'tool-kits'); ?></label>
                        <button class="button"><?php _e('Save', 'tool-kits'); ?></button>
                    </form>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php tk_nonce_field('tk_fim_plugins_scan'); ?>
                        <input type="hidden" name="action" value="tk_fim_plugins_scan">
                        <button class="button button-primary"><?php _e('Scan Plugin Files Now', 'tool-kits'); ?></button>
                    </form>
                    <?php if (!empty($fim_plugins_report['issues'])) : ?>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm('<?php echo esc_js(__('Accept the current files of every plugin with findings as the new reference? Only do this after reviewing the changes.', 'tool-kits')); ?>');">
                            <?php tk_nonce_field('tk_fim_plugins_accept'); ?>
                            <input type="hidden" name="action" value="tk_fim_plugins_accept">
                            <button class="button"><?php _e('Accept Current Files', 'tool-kits'); ?></button>
                        </form>
                    <?php endif; ?>
                </div>
                <?php $fim_unapproved = count(array_filter($fim_plugins_rows, function ($row) { return in_array($row['mode'], array('local', 'new'), true) && empty($row['approved']); })); ?>
                <?php if ($fim_unapproved > 0) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-bottom:16px;">
                        <?php tk_nonce_field('tk_fim_plugins_approve'); ?>
                        <input type="hidden" name="action" value="tk_fim_plugins_approve">
                        <p><?php echo esc_html(sprintf(__('%d plugin(s) use a snapshot nobody approved. It detects later changes, but does not prove the files were clean when it was taken.', 'tool-kits'), $fim_unapproved)); ?></p>
                        <button class="button"><?php _e('Approve Snapshots Without Findings', 'tool-kits'); ?></button>
                    </form>
                <?php endif; ?>
                <?php if (!tk_get_option('monitoring_alert_email', '')) : ?>
                    <p class="description"><?php _e('No Alert Email is set, so the daily scan only updates this report.', 'tool-kits'); ?></p>
                <?php endif; ?>

                <?php if (!empty($fim_plugins_rows)) : ?>
                    <p><strong><?php _e('Last Scan:', 'tool-kits'); ?></strong> <?php echo esc_html(date_i18n('Y-m-d H:i:s', (int) $fim_plugins_report['time'])); ?>
                        <?php if ($fim_plugins_next) : ?> &middot; <strong><?php _e('Next:', 'tool-kits'); ?></strong> <?php echo esc_html(date_i18n('Y-m-d H:i:s', (int) $fim_plugins_next)); ?><?php endif; ?></p>
                    <div class="tk-table-scroll">
                        <table class="widefat striped">
                            <thead><tr><th><?php _e('Plugin', 'tool-kits'); ?></th><th><?php _e('Compared with', 'tool-kits'); ?></th><th><?php _e('Findings', 'tool-kits'); ?></th></tr></thead>
                            <tbody>
                            <?php foreach ($fim_plugins_rows as $fim_row) : ?>
                                <tr>
                                    <td><strong><?php echo esc_html((string) $fim_row['name']); ?></strong> <code><?php echo esc_html((string) $fim_row['version']); ?></code></td>
                                    <td><?php echo esc_html($fim_mode_labels[$fim_row['mode']] ?? (string) $fim_row['mode']); ?></td>
                                    <td>
                                        <?php if (!empty($fim_row['note'])) : ?><p><?php echo esc_html((string) $fim_row['note']); ?></p><?php endif; ?>
                                        <?php
                                        $fim_any = false;
                                        foreach (array('changed' => __('Changed', 'tool-kits'), 'added' => __('Added', 'tool-kits'), 'missing' => __('Missing', 'tool-kits')) as $fim_kind => $fim_label) :
                                            if (empty($fim_row[$fim_kind])) { continue; }
                                            $fim_any = true;
                                            $fim_more = (int) ($fim_row[$fim_kind . '_count'] ?? 0) - count($fim_row[$fim_kind]);
                                        ?>
                                            <p style="margin:0 0 6px;"><span class="tk-badge tk-warn"><?php echo esc_html($fim_label); ?></span>
                                            <?php foreach ($fim_row[$fim_kind] as $fim_file) : ?><br><code><?php echo esc_html((string) $fim_file); ?></code><?php endforeach; ?>
                                            <?php if ($fim_more > 0) : ?><br><?php echo esc_html(sprintf(__('... and %d more', 'tool-kits'), $fim_more)); ?><?php endif; ?></p>
                                        <?php endforeach; ?>
                                        <?php if (!$fim_any && empty($fim_row['note'])) : ?>
                                            <?php echo $fim_row['mode'] === 'unchecked' ? esc_html__('Could not reach WordPress.org; the next scan retries.', 'tool-kits') : (in_array($fim_row['mode'], array('local', 'new'), true) && empty($fim_row['approved']) ? '<span class="tk-badge">' . esc_html__('No changes, not approved', 'tool-kits') . '</span>' : '<span class="tk-badge tk-on">' . esc_html__('OK', 'tool-kits') . '</span>'); ?>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
                <?php if (function_exists('tk_code_render')) { tk_code_render(); } ?>
            </div>

            <!-- Panel: Administrators -->
            <div class="tk-card tk-tab-panel" data-panel-id="administrators">
                <?php if (function_exists('tk_admin_audit_render')) { tk_admin_audit_render(); } ?>
            </div>
        </div>
    </div>
    
</div>
