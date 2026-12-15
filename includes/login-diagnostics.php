<?php
if (!defined('ABSPATH')) exit;

// The only fields persisted in the trace are fixed stage names and outcomes.
function tk_login_step(string $stage, string $state): void {
    $GLOBALS['tk_login_steps'][$stage] = $state;
}

function tk_login_record_denial(string $reason, int $status): void {
    if (!tk_get_option('login_log_enabled', 1)) return;
    tk_login_step($reason, 'blocked');
    // Aggregate identical early denials per IP and minute to bound write volume.
    $key = 'tk_deny_' . md5(tk_get_ip() . '|' . $reason);
    if (get_transient($key)) return;
    set_transient($key, 1, MINUTE_IN_SECONDS);
    tk_login_log_insert('', 0, 'failed', 'http_' . $status . '_' . $reason);
}

function tk_login_update_trace(): void {
    global $wpdb;
    $id = (int) ($GLOBALS['tk_login_success_row'] ?? 0);
    if ($id && get_option('tk_login_log_schema_version') === '3') {
        $wpdb->update(tk_login_log_table(), array('checks' => wp_json_encode($GLOBALS['tk_login_steps'] ?? array())), array('id' => $id));
    }
}

function tk_login_diagnostics_redirect($url, $requested, $user) {
    if (!tk_login_security_is_login_post()) return $url;
    if (is_wp_error($user)) {
        // Core can report test_cookie after wp_login has already fired.
        if (in_array('test_cookie', $user->get_error_codes(), true)) {
            tk_login_step('cookies', 'failed');
            if (!empty($GLOBALS['tk_login_success_row'])) {
                global $wpdb;
                $wpdb->update(tk_login_log_table(), array('status' => 'failed', 'reason' => 'test_cookie'), array('id' => $GLOBALS['tk_login_success_row']));
                tk_login_update_trace();
            } else {
                tk_login_log_insert('', 0, 'failed', 'test_cookie');
            }
        }
    } elseif ($user instanceof WP_User) {
        tk_login_step('redirect', 'pending');
        tk_login_update_trace();
    }
    return $url;
}

function tk_login_observe_redirect($url) {
    if (!empty($GLOBALS['tk_login_success_row']) && $url) {
        $path = wp_parse_url($url, PHP_URL_PATH);
        tk_login_step('redirect', is_string($path) && preg_match('~/wp-admin(?:/|$)~', $path) ? 'admin redirect' : 'other redirect');
        tk_login_update_trace();
    }
    return $url;
}

function tk_login_summary(): array {
    global $wpdb;
    $summary = array('blocked_ips' => count(tk_rate_limit_blocked_ips()));
    if (!tk_get_option('login_log_enabled', 1)) return $summary;
    $since = gmdate('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
    $row = $wpdb->get_row($wpdb->prepare(
        "SELECT COUNT(*) AS failed, SUM(reason IN ('tk_rate_limited','tk_auto_blocked_ip','tk_rate_limited_blocked','http_429_password_limit','http_429_ip_lock','http_429_username_limit','http_429_form_guard')) AS restricted
         FROM " . tk_login_log_table() . " WHERE status = 'failed' AND time >= %s", $since
    ));
    if ($row) {
        $summary['failed_24h'] = (int) $row->failed;
        $summary['restricted_24h'] = (int) $row->restricted;
    }
    return $summary;
}

function tk_render_login_diagnostics(): void {
    if (!current_user_can('manage_options') || !tk_toolkits_can_manage()) return;
    global $wpdb;
    $enabled = tk_get_option('login_log_enabled', 1);
    $rows = $enabled && get_option('tk_login_log_schema_version') === '3'
        ? $wpdb->get_results('SELECT time, status, reason, checks FROM ' . tk_login_log_table() . ' ORDER BY id DESC LIMIT 30') : array();
    $labels = array('username' => 'Username', 'origin' => 'Origin', 'cookies' => 'Test cookie', 'captcha' => 'CAPTCHA',
        'ip' => 'IP', 'account' => 'Account limit', 'auth' => 'Authentication', 'otp' => 'OTP', 'redirect' => 'Redirect');
    ?>
    <div class="wrap tk-wrap">
        <?php tk_render_header_branding(); tk_render_page_hero('Login Diagnostics', 'Latest 30 login events. A dash indicates an unobserved step. A redirect does not confirm that the page loaded.', 'dashicons-shield'); ?>
        <div class="tk-card">
            <p>Early blocks of the same type from one IP are grouped for one minute. <a href="<?php echo esc_url(tk_admin_url('tool-kits-security-login-log')); ?>">Open Login Log</a></p>
            <?php if (!$rows) : ?><p><?php echo $enabled ? 'No recent diagnostics. New attempts will appear here after the log schema is ready.' : 'Login activity logging is off.'; ?></p>
            <?php else : ?>
            <div class="tk-table-scroll"><table class="widefat striped">
                <thead><tr><th>UTC</th><th>Result</th><?php foreach ($labels as $label) echo '<th>' . esc_html($label) . '</th>'; ?></tr></thead>
                <tbody><?php foreach ($rows as $row) :
                    $steps = json_decode((string) $row->checks, true);
                    echo '<tr><td>' . esc_html($row->time) . '</td><td>' . esc_html($row->reason ?: $row->status) . '</td>';
                    foreach ($labels as $key => $label) echo '<td>' . esc_html($steps[$key] ?? '—') . '</td>';
                    echo '</tr>';
                endforeach; ?></tbody>
            </table></div>
            <?php endif; ?>
        </div>
    </div>
    <?php
}
