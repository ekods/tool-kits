<?php
if (!defined('ABSPATH')) { exit; }

function tk_content_spam_scanner_init(): void {
    add_action('admin_menu', 'tk_content_spam_register_page', 22);
    add_action('admin_post_tk_content_spam_scan', 'tk_content_spam_scan_handler');
    add_action('admin_post_tk_content_spam_bulk', 'tk_content_spam_bulk_handler');
    add_action('admin_post_tk_content_spam_settings', 'tk_content_spam_settings_handler');
}

function tk_content_spam_register_page(): void {
    $license_limited = (string) tk_get_option('license_type', '') === 'local';
    if (!tk_toolkits_can_manage() || !tk_license_features_enabled() || $license_limited) {
        return;
    }
    add_submenu_page('tool-kits', 'Content Spam Scanner', 'Content Spam Scanner', 'manage_options', 'tool-kits-content-spam', 'tk_content_spam_render_page');
}

function tk_content_spam_scan_post_types(): array {
    return array_values(array_filter(get_post_types(array('public' => true)), 'tk_content_spam_post_type_checked'));
}

/** SQL narrows the table to keyword, hidden-markup and orphaned-author candidates; PHP then scores each one. */
function tk_content_spam_scan_run(): array {
    global $wpdb;
    $types = tk_content_spam_scan_post_types();
    if (!$types) { $types = array('post'); }
    $args = $types;
    $conditions = array('u.ID IS NULL');
    foreach (tk_content_spam_keywords() as $keyword) {
        $conditions[] = '(p.post_title LIKE %s OR p.post_content LIKE %s OR p.post_name LIKE %s)';
        $like = '%' . $wpdb->esc_like($keyword) . '%';
        array_push($args, $like, $like, '%' . $wpdb->esc_like(sanitize_title($keyword)) . '%');
    }
    foreach (array('display:none', 'display: none', 'visibility:hidden', 'visibility: hidden', 'font-size:0', 'font-size: 0') as $marker) {
        $conditions[] = 'p.post_content LIKE %s';
        $args[] = '%' . $wpdb->esc_like($marker) . '%';
    }
    $in = implode(',', array_fill(0, count($types), '%s'));
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN {$wpdb->users} u ON u.ID = p.post_author
         WHERE p.post_type IN ($in) AND p.post_status IN ('publish','future','pending','draft','private') AND (" . implode(' OR ', $conditions) . ')
         ORDER BY p.ID DESC LIMIT 1000',
        ...$args
    ));

    $since = (int) get_option('tk_content_spam_since', 0);
    $findings = array();
    $authors = array();
    foreach ((array) $ids as $id) {
        $post = get_post((int) $id);
        if (!$post) { continue; }
        $result = tk_content_spam_analyze_post($post);
        if (!$result['spam']) {
            continue;
        }
        $approved = tk_content_spam_is_approved((int) $post->ID, $result);
        $origin = get_post_meta((int) $post->ID, '_tk_content_spam_origin', true);
        if ($since > 0 && !is_array($origin) && strtotime($post->post_date_gmt . ' UTC') > $since) {
            $result['signals'][] = 'no_origin';
        }
        $authors[(int) $post->post_author] = true;
        $findings[] = array(
            'id' => (int) $post->ID,
            'title' => (string) $post->post_title,
            'type' => (string) $post->post_type,
            'status' => (string) $post->post_status,
            'date' => (string) $post->post_date,
            'author_id' => (int) $post->post_author,
            'score' => (int) $result['score'],
            'signals' => $result['signals'],
            'approved' => $approved,
            'origin' => is_array($origin) ? $origin : null,
        );
    }

    return array(
        'scanned_at' => time(),
        'candidates' => count((array) $ids),
        'findings' => $findings,
        'authors' => tk_content_spam_author_forensics(array_keys($authors)),
        'bursts' => tk_content_spam_bursts($types),
    );
}

/** Accounts that can publish, plus the authors of findings: the usual entry points for injected posts. */
function tk_content_spam_author_forensics(array $finding_author_ids): array {
    $publish_roles = array();
    foreach (wp_roles()->roles as $role => $details) {
        if (!empty($details['capabilities']['publish_posts'])) { $publish_roles[] = $role; }
    }
    $ids = $publish_roles ? get_users(array('role__in' => $publish_roles, 'fields' => 'ID', 'number' => 200)) : array();
    $ids = array_unique(array_map('intval', array_merge($ids, $finding_author_ids)));

    $rows = array();
    foreach ($ids as $id) {
        $user = get_userdata($id);
        if (!$user) {
            $rows[] = array('id' => $id, 'login' => '(deleted / missing)', 'roles' => '', 'registered' => '', 'app_passwords' => 0, 'last_login' => '', 'in_findings' => in_array($id, $finding_author_ids, true));
            continue;
        }
        $app = class_exists('WP_Application_Passwords') ? WP_Application_Passwords::get_user_application_passwords($id) : array();
        $rows[] = array(
            'id' => $id,
            'login' => $user->user_login,
            'roles' => implode(', ', (array) $user->roles),
            'registered' => (string) $user->user_registered,
            'app_passwords' => is_array($app) ? count($app) : 0,
            'last_login' => tk_content_spam_last_login($id),
            'in_findings' => in_array($id, $finding_author_ids, true),
        );
    }
    usort($rows, static function ($a, $b) { return ($b['in_findings'] <=> $a['in_findings']) ?: strcmp($b['registered'], $a['registered']); });
    return $rows;
}

function tk_content_spam_last_login(int $user_id): string {
    global $wpdb;
    if (!function_exists('tk_login_log_table')) { return ''; }
    $table = tk_login_log_table();
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) { return ''; }
    $row = $wpdb->get_row($wpdb->prepare("SELECT time, ip FROM `{$table}` WHERE user_id = %d AND status = 'success' ORDER BY id DESC LIMIT 1", $user_id), ARRAY_A);
    return $row ? $row['time'] . ' UTC from ' . $row['ip'] : '';
}

/** 20+ posts by one author within one hour in the last 30 days usually means automated injection (or a bulk import). */
function tk_content_spam_bursts(array $types): array {
    global $wpdb;
    $in = implode(',', array_fill(0, count($types), '%s'));
    $args = array_merge($types, array(gmdate('Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS)));
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT post_author, DATE_FORMAT(post_date_gmt, '%%Y-%%m-%%d %%H:00') AS hour, COUNT(*) AS total FROM {$wpdb->posts}
         WHERE post_type IN ($in) AND post_status NOT IN ('auto-draft','trash','inherit') AND post_date_gmt >= %s
         GROUP BY post_author, hour HAVING total >= 20 ORDER BY total DESC LIMIT 20",
        ...$args
    ), ARRAY_A);
    return is_array($rows) ? $rows : array();
}

function tk_content_spam_scan_handler(): void {
    tk_require_admin_post('tk_content_spam_scan');
    update_option('tk_content_spam_report', tk_content_spam_scan_run(), false);
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-content-spam', 'tk_scanned' => '1'), admin_url('admin.php')));
    exit;
}

function tk_content_spam_bulk_handler(): void {
    tk_require_admin_post('tk_content_spam_bulk');
    $action = sanitize_key((string) tk_post('bulk_action', ''));
    $ids = array_unique(array_filter(array_map('intval', (array) tk_post('post_ids', array()))));
    $done = 0;
    foreach ($ids as $id) {
        $post = get_post($id);
        if (!$post || !current_user_can('edit_post', $id)) { continue; }
        if ($action === 'trash') {
            if (current_user_can('delete_post', $id) && wp_trash_post($id)) { $done++; }
        } elseif ($action === 'hold') {
            if (in_array($post->post_status, array('publish', 'future'), true)) {
                wp_update_post(array('ID' => $id, 'post_status' => 'pending'));
                $result = tk_content_spam_analyze_post($post);
                tk_content_spam_record_hold($id, $result, 'manual');
                $done++;
            }
        } elseif ($action === 'approve') {
            $result = tk_content_spam_analyze_post($post);
            update_post_meta($id, '_tk_content_spam_approved', tk_content_spam_signature($result['signals']));
            $was_held = (bool) get_post_meta($id, '_tk_content_spam_hold', true);
            delete_post_meta($id, '_tk_content_spam_hold');
            if ($was_held && in_array($post->post_status, array('pending', 'draft'), true)) {
                wp_update_post(array('ID' => $id, 'post_status' => 'publish'));
            }
            $done++;
        }
    }

    $report = get_option('tk_content_spam_report', array());
    if (is_array($report) && !empty($report['findings']) && in_array($action, array('trash', 'approve', 'hold'), true)) {
        foreach ($report['findings'] as $index => $finding) {
            if (!in_array((int) $finding['id'], $ids, true)) { continue; }
            if ($action === 'trash') {
                unset($report['findings'][$index]);
            } else {
                $current = get_post((int) $finding['id']);
                $report['findings'][$index]['status'] = $current ? (string) $current->post_status : $finding['status'];
                $report['findings'][$index]['approved'] = $action === 'approve';
            }
        }
        $report['findings'] = array_values($report['findings']);
        update_option('tk_content_spam_report', $report, false);
    }
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-content-spam', 'tk_bulk' => $action, 'tk_done' => $done), admin_url('admin.php')));
    exit;
}

function tk_content_spam_settings_handler(): void {
    tk_require_admin_post('tk_content_spam_settings');
    $enabled = !empty($_POST['content_spam_guard_enabled']) ? 1 : 0;
    $keywords = sanitize_textarea_field((string) tk_post('content_spam_keywords', ''));
    tk_update_options(array(
        'content_spam_guard_enabled' => $enabled,
        'content_spam_keywords' => trim($keywords) !== '' ? $keywords : tk_content_spam_default_keywords(),
    ));
    if (!$enabled) {
        wp_clear_scheduled_hook('tk_content_spam_cron');
    }
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-content-spam', 'tk_saved' => '1'), admin_url('admin.php')));
    exit;
}

function tk_content_spam_held_posts(): array {
    return get_posts(array(
        'post_type' => 'any',
        'post_status' => array('pending', 'draft'),
        'meta_key' => '_tk_content_spam_hold',
        'numberposts' => 50,
        'orderby' => 'modified',
        'order' => 'DESC',
    ));
}

function tk_content_spam_render_page(): void {
    if (!current_user_can('manage_options') || !tk_toolkits_can_manage()) {
        return;
    }
    $report = get_option('tk_content_spam_report', array());
    $report = is_array($report) ? $report : array();
    $held = tk_content_spam_held_posts();
    $bulk_labels = array('trash' => 'moved to Trash', 'hold' => 'set to Pending', 'approve' => 'approved');
    ?>
    <div class="wrap tk-wrap">
        <?php tk_render_header_branding(); ?>
        <?php tk_render_page_hero('Content Spam Scanner', 'Find injected gambling/pharma spam posts, see which account and channel created them, and hold new ones in Pending before they go live.', 'dashicons-warning'); ?>
        <?php if (isset($_GET['tk_saved'])) { tk_notice('Content Spam Guard settings saved.', 'success'); } ?>
        <?php if (isset($_GET['tk_scanned'])) { tk_notice('Scan finished.', 'success'); } ?>
        <?php if (isset($_GET['tk_bulk'], $bulk_labels[$_GET['tk_bulk']])) { tk_notice(sprintf('%d post(s) %s.', (int) ($_GET['tk_done'] ?? 0), $bulk_labels[$_GET['tk_bulk']]), 'success'); } ?>

        <div class="notice notice-warning inline"><p><strong>Remove the entry point too.</strong> Spam posts come back if the cause stays: an unknown or compromised account, an application password, or a backdoor file. Check the accounts below, run the <a href="<?php echo esc_url(tk_admin_url('tool-kits-malware-scanner')); ?>">Malware Scanner</a>, then change passwords and salts.</p></div>

        <div class="tk-grid tk-grid-2" style="margin-bottom:24px;">
            <div class="tk-card">
                <h2>Guard</h2>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php tk_nonce_field('tk_content_spam_settings'); ?>
                    <input type="hidden" name="action" value="tk_content_spam_settings">
                    <?php tk_render_switch('content_spam_guard_enabled', 'Hold spam posts in Pending', 'Checks every publish (editor, REST API, XML-RPC, plugins) and re-checks recent posts hourly to catch direct database writes. Posts by an author account that does not exist go to Draft with scripts and code removed (original kept on the post). Held posts trigger a security alert.', (int) tk_get_option('content_spam_guard_enabled', 1)); ?>
                    <p>
                        <label for="tk-content-spam-keywords"><strong>Spam keywords</strong> (one per line)</label><br>
                        <textarea id="tk-content-spam-keywords" class="large-text code" rows="8" name="content_spam_keywords"><?php echo esc_textarea((string) tk_get_option('content_spam_keywords', tk_content_spam_default_keywords())); ?></textarea>
                        <span class="description">A keyword in the title or slug scores 5, in the content 2; hidden links 5; an author account that does not exist 5; 10+ external links 2. Posts scoring <?php echo (int) TK_CONTENT_SPAM_THRESHOLD; ?> or more are held. Use promotional phrases, not words a news article would use. Leave empty to restore the defaults.</span>
                    </p>
                    <?php submit_button('Save Settings', 'primary', 'submit', false); ?>
                </form>
            </div>
            <div class="tk-card">
                <h2>Scan Existing Content</h2>
                <p class="description">Checks posts, pages and other public content types (up to 1,000 candidates) for spam keywords, hidden links, missing authors and posts that bypassed WordPress.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php tk_nonce_field('tk_content_spam_scan'); ?>
                    <input type="hidden" name="action" value="tk_content_spam_scan">
                    <?php submit_button('Run Scan', 'primary', 'submit', false); ?>
                </form>
                <?php if (!empty($report['scanned_at'])) : ?>
                    <p>Last scan: <?php echo esc_html(wp_date('Y-m-d H:i', (int) $report['scanned_at'])); ?> — <?php echo (int) $report['candidates']; ?> candidates, <strong><?php echo count($report['findings']); ?> findings</strong>.</p>
                <?php endif; ?>
                <?php $cron_last = (int) get_option('tk_content_spam_cron_last', 0); ?>
                <p class="description">Hourly check: <?php echo $cron_last ? esc_html(wp_date('Y-m-d H:i', $cron_last)) : 'not run yet'; ?>.</p>
            </div>
        </div>

        <?php if (!empty($report['findings'])) : ?>
        <div class="tk-card" style="margin-bottom:24px;">
            <h2>Findings</h2>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php tk_nonce_field('tk_content_spam_bulk'); ?>
                <input type="hidden" name="action" value="tk_content_spam_bulk">
                <p>
                    <select name="bulk_action">
                        <option value="trash">Move to Trash</option>
                        <option value="hold">Set to Pending (hold)</option>
                        <option value="approve">Not spam (approve; republish if held)</option>
                    </select>
                    <button type="submit" class="button" data-confirm="Apply this action to the selected posts?">Apply to selected</button>
                </p>
                <table class="widefat striped">
                    <thead><tr>
                        <td class="check-column"><input type="checkbox" aria-label="Select all"></td>
                        <th>Post</th><th>Status</th><th>Author</th><th>Created via</th><th>Signals</th><th>Score</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($report['findings'] as $finding) : ?>
                        <?php $author = get_userdata((int) $finding['author_id']); ?>
                        <tr>
                            <th class="check-column"><input type="checkbox" class="tk-content-spam-id" name="post_ids[]" value="<?php echo (int) $finding['id']; ?>"></th>
                            <td>
                                <a href="<?php echo esc_url(admin_url('post.php?post=' . (int) $finding['id'] . '&action=edit')); ?>"><?php echo esc_html($finding['title'] !== '' ? $finding['title'] : '(no title)'); ?></a>
                                <br><span class="description">#<?php echo (int) $finding['id']; ?> · <?php echo esc_html($finding['type']); ?> · <?php echo esc_html($finding['date']); ?></span>
                            </td>
                            <td><?php echo esc_html($finding['status']); ?><?php echo !empty($finding['approved']) ? '<br><span class="description">approved</span>' : ''; ?></td>
                            <td><?php echo $author ? esc_html($author->user_login) : '<strong>missing (ID ' . (int) $finding['author_id'] . ')</strong>'; ?></td>
                            <td><?php echo esc_html(tk_content_spam_origin_text($finding['origin'])); ?></td>
                            <td><?php foreach ($finding['signals'] as $signal) { echo esc_html(tk_content_spam_signal_label($signal)) . '<br>'; } ?></td>
                            <td><?php echo (int) $finding['score']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </form>
        </div>
        <?php elseif (!empty($report['scanned_at'])) : ?>
            <div class="tk-card" style="margin-bottom:24px;"><p>No spam posts found in the last scan.</p></div>
        <?php endif; ?>

        <div class="tk-card" style="margin-bottom:24px;">
            <h2>Held by the Guard</h2>
            <?php if (!$held) : ?>
                <p>No posts are currently held.</p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th>Post</th><th>Held</th><th>Detected by</th><th>Request</th><th>Signals</th></tr></thead>
                    <tbody>
                    <?php foreach ($held as $post) : ?>
                        <?php $hold = get_post_meta($post->ID, '_tk_content_spam_hold', true); $hold = is_array($hold) ? $hold : array(); ?>
                        <tr>
                            <td><a href="<?php echo esc_url(admin_url('post.php?post=' . (int) $post->ID . '&action=edit')); ?>"><?php echo esc_html($post->post_title !== '' ? $post->post_title : '(no title)'); ?></a> <span class="description">#<?php echo (int) $post->ID; ?></span></td>
                            <td><?php echo !empty($hold['time']) ? esc_html(wp_date('Y-m-d H:i', (int) $hold['time'])) : ''; ?></td>
                            <td><?php echo esc_html((string) ($hold['source'] ?? '') . ' → ' . $post->post_status . (!empty($hold['cleaned']) ? ' (code removed, original saved)' : '')); ?></td>
                            <td><?php echo esc_html(tk_content_spam_origin_text($hold['by'] ?? null)); ?></td>
                            <td><?php foreach ((array) ($hold['signals'] ?? array()) as $signal) { echo esc_html(tk_content_spam_signal_label((string) $signal)) . '<br>'; } ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <p class="description">Run a scan to trash or approve held posts in bulk.</p>
            <?php endif; ?>
        </div>

        <?php if (!empty($report['scanned_at'])) : ?>
        <div class="tk-grid tk-grid-2">
            <div class="tk-card">
                <h2>Accounts That Can Publish</h2>
                <p class="description">Look for accounts you do not recognize, recent registrations, and application passwords nobody created on purpose.</p>
                <table class="widefat striped">
                    <thead><tr><th>User</th><th>Roles</th><th>Registered</th><th>App passwords</th><th>Last login</th></tr></thead>
                    <tbody>
                    <?php foreach ($report['authors'] as $row) : ?>
                        <tr>
                            <td><?php echo $row['in_findings'] ? '<strong>' . esc_html($row['login']) . '</strong> <span class="description">(has findings)</span>' : esc_html($row['login']); ?></td>
                            <td><?php echo esc_html($row['roles']); ?></td>
                            <td><?php echo esc_html($row['registered']); ?></td>
                            <td><?php echo (int) $row['app_passwords'] > 0 ? '<a href="' . esc_url(admin_url('user-edit.php?user_id=' . (int) $row['id'] . '#application-passwords-section')) . '">' . (int) $row['app_passwords'] . '</a>' : '0'; ?></td>
                            <td><?php echo esc_html($row['last_login'] !== '' ? $row['last_login'] : '—'); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="tk-card">
                <h2>Posting Bursts (last 30 days)</h2>
                <p class="description">20 or more posts by one author within an hour. Expected for bulk imports; otherwise a sign of automated injection.</p>
                <?php if (empty($report['bursts'])) : ?>
                    <p>None found.</p>
                <?php else : ?>
                    <table class="widefat striped">
                        <thead><tr><th>Author</th><th>Hour (UTC)</th><th>Posts</th></tr></thead>
                        <tbody>
                        <?php foreach ($report['bursts'] as $burst) : ?>
                            <?php $user = get_userdata((int) $burst['post_author']); ?>
                            <tr><td><?php echo esc_html($user ? $user->user_login : 'missing (ID ' . (int) $burst['post_author'] . ')'); ?></td><td><?php echo esc_html($burst['hour']); ?></td><td><?php echo (int) $burst['total']; ?></td></tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php
}

function tk_content_spam_origin_text($origin): string {
    if (!is_array($origin)) {
        return 'not recorded';
    }
    $user = !empty($origin['user_id']) ? get_userdata((int) $origin['user_id']) : false;
    return (string) $origin['channel'] . ' · ' . ($user ? $user->user_login : 'no user') . ' · ' . ((string) ($origin['ip'] ?? '') !== '' ? $origin['ip'] : 'IP unknown');
}
