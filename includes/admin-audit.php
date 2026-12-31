<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Read-only inventory of accounts that can manage the site. A flag asks for a review; it does not mean the
 * account is malicious. Nothing here changes an account.
 */
const TK_ADMIN_AUDIT_OPTION = 'tk_admin_audit_reviewed';
const TK_ADMIN_AUDIT_LIMIT = 200;

function tk_admin_audit_init(): void {
    add_action('admin_post_tk_admin_audit_review', 'tk_admin_audit_review_handler');
}

/** Everyone with manage_options, through any role or a direct capability, plus network super admins. */
function tk_admin_audit_users(): array {
    global $wpdb;
    $roles = array();
    foreach (wp_roles()->roles as $slug => $role) {
        if (!empty($role['capabilities']['manage_options'])) { $roles[] = (string) $slug; }
    }
    $users = array();
    $queries = array(array('meta_query' => array(array('key' => $wpdb->get_blog_prefix() . 'capabilities', 'value' => '"manage_options"', 'compare' => 'LIKE'))));
    if (!empty($roles)) { $queries[] = array('role__in' => $roles); }
    foreach ($queries as $query) {
        foreach (get_users($query + array('number' => TK_ADMIN_AUDIT_LIMIT + 1, 'orderby' => 'ID')) as $user) { $users[(int) $user->ID] = $user; }
    }
    if (is_multisite()) {
        foreach (get_super_admins() as $login) {
            $user = get_user_by('login', $login);
            if ($user) { $users[(int) $user->ID] = $user; }
        }
    }
    $users = array_filter($users, function ($user) { return user_can($user, 'manage_options'); });
    ksort($users);
    return $users;
}

/** Changes when the login, email address or roles change, so an earlier review no longer applies. */
function tk_admin_audit_fingerprint($user): string {
    $roles = array_values((array) $user->roles);
    sort($roles);
    return hash('sha256', (string) wp_json_encode(array((int) $user->ID, $user->user_login, $user->user_email, $roles)));
}

/** Last recorded login per user id; null when logins are not recorded. */
function tk_admin_audit_last_logins(array $ids): ?array {
    global $wpdb;
    if (empty($ids) || !tk_get_option('login_log_enabled', 1) || (string) get_option('tk_login_log_schema_version', '') === '') { return null; }
    $in = implode(',', array_fill(0, count($ids), '%d'));
    $rows = $wpdb->get_results($wpdb->prepare('SELECT user_id, MAX(time) AS last_login FROM ' . tk_login_log_table() . " WHERE status = 'success' AND user_id IN ($in) GROUP BY user_id", ...$ids), ARRAY_A);
    return is_array($rows) ? array_column($rows, 'last_login', 'user_id') : null;
}

function tk_admin_audit_run(): array {
    $users = tk_admin_audit_users();
    $truncated = count($users) > TK_ADMIN_AUDIT_LIMIT;
    $users = array_slice($users, 0, TK_ADMIN_AUDIT_LIMIT, true);
    $logins = tk_admin_audit_last_logins(array_keys($users));
    $days = max(7, (int) tk_get_option('security_events_retention_days', 90));
    $reviewed = get_option(TK_ADMIN_AUDIT_OPTION, array());
    $reviewed = is_array($reviewed) ? $reviewed : array();
    $common = tk_login_security_bad_usernames();
    $rows = array();
    foreach ($users as $id => $user) {
        $fingerprint = tk_admin_audit_fingerprint($user);
        $two_factor = !tk_otp_user_requires_otp($user) ? 'Off' : (tk_totp_config($id) ? 'Authenticator app' : 'Email code');
        $passwords = class_exists('WP_Application_Passwords') ? WP_Application_Passwords::get_user_application_passwords($id) : array();
        $used = array_filter(array_column($passwords, 'last_used'));
        $registered = (int) strtotime($user->user_registered . ' UTC');
        $flags = array();
        if (!isset($reviewed[$id])) { $flags[] = 'Not reviewed yet.'; }
        elseif (($reviewed[$id]['fingerprint'] ?? '') !== $fingerprint) { $flags[] = 'Login, email or role changed since the last review.'; }
        if ($registered > time() - 30 * DAY_IN_SECONDS) { $flags[] = 'Created in the last 30 days.'; }
        if (!in_array('administrator', (array) $user->roles, true)) { $flags[] = 'Can manage the site without the Administrator role.'; }
        if (in_array(strtolower($user->user_login), $common, true)) { $flags[] = 'Uses a username that attackers commonly try.'; }
        if ($two_factor === 'Off') { $flags[] = 'No second login step.'; }
        if ($logins !== null && empty($logins[$id]) && $registered < time() - $days * DAY_IN_SECONDS) { $flags[] = sprintf('No login recorded in the last %d days or since login recording began.', $days); }
        if (!empty($passwords)) { $flags[] = 'Has application passwords, which skip the second login step.'; }
        $rows[$id] = array(
            'login' => $user->user_login, 'roles' => array_values((array) $user->roles), 'registered' => $registered,
            'last_login' => $logins === null ? null : (int) strtotime(($logins[$id] ?? '') !== '' ? $logins[$id] . ' UTC' : '1970-01-01 UTC'),
            'two_factor' => $two_factor, 'passwords' => count($passwords), 'password_used' => empty($used) ? 0 : (int) max($used),
            'sessions' => count(WP_Session_Tokens::get_instance($id)->get_all()),
            'fingerprint' => $fingerprint, 'flags' => $flags,
        );
    }
    return array('rows' => $rows, 'truncated' => $truncated);
}

/** Marks only the accounts shown on the submitted page, in the state they were shown. */
function tk_admin_audit_review_handler(): void {
    tk_require_admin_post('tk_admin_audit_review');
    tk_require_site_admin();
    $posted = isset($_POST['accounts']) && is_array($_POST['accounts']) ? wp_unslash($_POST['accounts']) : array();
    $selected = isset($_POST['selected']) && is_array($_POST['selected']) ? array_map('intval', $_POST['selected']) : array();
    $users = tk_admin_audit_users();
    $previous = get_option(TK_ADMIN_AUDIT_OPTION, array());
    $reviewed = array_intersect_key(is_array($previous) ? $previous : array(), $users);
    $marked = array();
    foreach ($selected as $id) {
        if (isset($users[$id]) && is_string($posted[$id] ?? null) && hash_equals(tk_admin_audit_fingerprint($users[$id]), $posted[$id])) {
            $reviewed[$id] = array('fingerprint' => $posted[$id], 'by' => get_current_user_id(), 'time' => time());
            $marked[] = $id;
        }
    }
    update_option(TK_ADMIN_AUDIT_OPTION, $reviewed, false);
    if (!empty($marked)) { tk_toolkits_audit_log('admin_review', array('user_ids' => array_slice($marked, 0, 50), 'count' => count($marked))); }
    $status = empty($marked) || count($marked) !== count($selected) ? 'partial' : 'ok';
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-monitoring', 'tk_admin_review' => $status), admin_url('admin.php')) . '#administrators');
    exit;
}

function tk_admin_audit_render(): void {
    $audit = tk_admin_audit_run();
    $date = function (int $time) { return date_i18n('Y-m-d H:i', $time); };
    ?>
    <h2><?php esc_html_e('Administrator Audit', 'tool-kits'); ?></h2>
    <p><?php esc_html_e('Every account that can manage this site. A note asks you to check the account; it does not mean the account is malicious. Mark an account as reviewed when you know who uses it.', 'tool-kits'); ?></p>
    <?php if ($audit['truncated']) : ?><p><strong><?php echo esc_html(sprintf(__('Only the first %d accounts are shown.', 'tool-kits'), TK_ADMIN_AUDIT_LIMIT)); ?></strong></p><?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php tk_nonce_field('tk_admin_audit_review'); ?>
        <input type="hidden" name="action" value="tk_admin_audit_review">
        <div class="tk-table-scroll">
            <table class="widefat striped">
                <thead><tr><th><?php esc_html_e('Reviewed', 'tool-kits'); ?></th><th><?php esc_html_e('Account', 'tool-kits'); ?></th><th><?php esc_html_e('Last login', 'tool-kits'); ?></th><th><?php esc_html_e('Second step', 'tool-kits'); ?></th><th><?php esc_html_e('Application passwords', 'tool-kits'); ?></th><th><?php esc_html_e('Active sessions', 'tool-kits'); ?></th><th><?php esc_html_e('Check', 'tool-kits'); ?></th></tr></thead>
                <tbody>
                <?php foreach ($audit['rows'] as $id => $row) : ?>
                    <tr>
                        <td><input type="hidden" name="accounts[<?php echo (int) $id; ?>]" value="<?php echo esc_attr($row['fingerprint']); ?>">
                            <input type="checkbox" name="selected[]" value="<?php echo (int) $id; ?>" aria-label="<?php echo esc_attr(sprintf(__('Mark %s as reviewed', 'tool-kits'), $row['login'])); ?>"></td>
                        <td><a href="<?php echo esc_url(admin_url('user-edit.php?user_id=' . (int) $id)); ?>"><strong><?php echo esc_html($row['login']); ?></strong></a><br><span class="description"><?php echo esc_html(($row['roles'] ? implode(', ', $row['roles']) : __('No role', 'tool-kits')) . ' · ' . sprintf(__('created %s', 'tool-kits'), $date($row['registered']))); ?></span></td>
                        <td><?php echo esc_html($row['last_login'] === null ? __('Not recorded', 'tool-kits') : ($row['last_login'] > 0 ? $date($row['last_login']) . ' UTC' : __('None recorded', 'tool-kits'))); ?></td>
                        <td><?php echo esc_html($row['two_factor']); ?></td>
                        <td><?php echo esc_html($row['passwords'] ? $row['passwords'] . ' · ' . ($row['password_used'] ? sprintf(__('last used %s UTC', 'tool-kits'), $date($row['password_used'])) : __('never used', 'tool-kits')) : '0'); ?></td>
                        <td><?php echo (int) $row['sessions']; ?></td>
                        <td><?php if (empty($row['flags'])) : ?><span class="tk-badge tk-on"><?php esc_html_e('Nothing to check', 'tool-kits'); ?></span><?php else : ?><ul style="margin:0;"><?php foreach ($row['flags'] as $flag) : ?><li><?php echo esc_html($flag); ?></li><?php endforeach; ?></ul><?php endif; ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p><button class="button button-primary"><?php esc_html_e('Mark Selected as Reviewed', 'tool-kits'); ?></button></p>
    </form>
    <?php
}
