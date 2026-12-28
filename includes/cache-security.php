<?php
if (!defined('ABSPATH')) { exit; }

/** Scan exactly the nonce-free HTML about to be published. Never fetch linked resources. */
function tk_page_cache_inspect(string $html, array &$details = array()): ?array {
    $details = array();
    try {
        require_once __DIR__ . '/html-injection-engine.php';
        if (!class_exists('DOMDocument')) { return array('incomplete', 'dom_unavailable'); }
        if (strlen($html) > TK_HTML_Injection_Engine::MAX_BYTES) { return array('incomplete', 'size_limit'); }
        $scan = TK_HTML_Injection_Engine::scan($html, home_url('/'), array(), 0, false, null, true);
        if ($scan['findings']) {
            $details = $scan['findings'][0];
            return array('injection', $details['rule']);
        }
        if ($scan['limited']) { return array('incomplete', 'scan_limit'); }
        if (!empty($scan['wordpress_emoji'])) { $details['wordpress_emoji'] = true; }
        return null;
    } catch (Throwable $error) {
        return array('incomplete', 'scan_failed');
    }
}

function tk_page_cache_event_labels(): array {
    return array(
        'injection' => 'Possible HTML injection, cache write skipped',
        'integrity' => 'Cache integrity check failed, stored page rejected',
        'incomplete' => 'HTML scan incomplete, cache write skipped',
    );
}

/** Keep the request path local. Do not persist query values, HTML, cookies or request headers. */
function tk_page_cache_record_event(string $type, string $rule, array $details = array()): void {
    $label = tk_page_cache_event_labels()[$type];
    $now = time();
    $key = 'tk_page_cache_event_' . $type;
    $last = get_option($key, array());
    $file = tk_page_cache_key() . '.html';
    $path = substr(explode('?', (string) $_SERVER['REQUEST_URI'], 2)[0], 0, 500);
    $recent = (int) ($last['reported'] ?? 0) > $now - 600;
    // A large template can affect thousands of URLs. Sample operational failures
    // once per interval and cap distinct security records during a site-wide incident.
    $seen = $recent ? ($last['seen'] ?? array()) : array();
    $identity = $file . ':' . $rule;
    if (isset($seen[$identity]) || count($seen) >= ($type === 'incomplete' ? 1 : 50)) { return; }
    $seen[$identity] = true;
    $event = array('time' => $now, 'file' => $file, 'path' => $path, 'rule' => $rule, 'details' => $details,
        'reported' => $recent ? $last['reported'] : $now, 'seen' => $seen);
    update_option($key, $event, false);
    tk_security_events_record(array(
        'event_type' => 'cache_' . $type, 'category' => 'page_cache', 'user_agent' => '',
        'request_uri' => $path, 'reason' => $label . ' (' . $rule . ') ' . $file,
    ));
    // A scan budget or a missing extension is operational information, not an infection.
    if ($recent || $type === 'incomplete') { return; }
    if (tk_heartbeat_enabled() && !wp_next_scheduled('tk_cache_security_heartbeat')) {
        wp_schedule_single_event($now + 10, 'tk_cache_security_heartbeat');
    }
    tk_security_alert_send('[Tool Kits] ' . $label, implode("\n", array(
        'Site: ' . home_url('/'), 'Time: ' . gmdate('Y-m-d H:i:s', $now) . ' UTC',
        'Rule: ' . $rule, 'Cache file: ' . $file,
        'Review the URL in Tool Kits > Cache > Page Cache and check the original page.',
    )));
}

/** Public requests must still finish normally if WordPress logging or scheduling fails. */
function tk_page_cache_report(string $type, string $rule, array $details = array()): void {
    try { tk_page_cache_record_event($type, $rule, $details); }
    catch (Throwable $error) { error_log('Tool Kits page cache: could not record ' . $type . ' (' . $rule . ')'); }
}

function tk_page_cache_security_summary(): array {
    $summary = array();
    foreach (tk_page_cache_event_labels() as $type => $label) {
        $event = get_option('tk_page_cache_event_' . $type, array());
        if (!empty($event['time'])) { $summary[$type . '_at'] = (int) $event['time']; }
    }
    return $summary;
}

/** Resolve only the name recorded by the scanner, inside this site's page cache. */
function tk_page_cache_event_file(array $event): array {
    $file = $event['file'] ?? '';
    $unsafe = array('status' => 'unsafe');
    if (!is_string($file) || !preg_match('/^[a-f0-9]{32}\.html$/D', $file)) { return $unsafe; }
    $dir = tk_page_cache_dir();
    $root = realpath(WP_CONTENT_DIR);
    if (!$root) { return $unsafe; }
    if (!is_dir($dir)) { return array('status' => 'missing'); }
    $suffix = substr($dir, strlen(rtrim(WP_CONTENT_DIR, '/\\')));
    $expected = $root . str_replace('/', DIRECTORY_SEPARATOR, $suffix);
    if (realpath($dir) !== $expected) { return $unsafe; }
    $path = $dir . '/' . $file;
    $parts = array();
    foreach (array($path, $path . '.meta.json') as $part) {
        if (is_link($part)) { return $unsafe; }
        if (!file_exists($part)) { continue; }
        if (!is_file($part)) { return $unsafe; }
        $stat = @lstat($part);
        if (!$stat) { return $unsafe; }
        $parts[basename($part)] = array($stat['ino'], $stat['mtime'], $stat['size']);
    }
    if (!$parts) { return array('status' => 'missing'); }
    // A new render may have replaced this pair since the admin opened the tab.
    $snapshot = hash('sha256', serialize(array($event['time'], $parts)));
    return array('status' => 'ready', 'path' => $path, 'snapshot' => $snapshot, 'html' => isset($parts[$file]));
}

function tk_page_cache_remove_event_file(string $type, string $snapshot): string {
    if (!isset(tk_page_cache_event_labels()[$type])) { return 'unsafe'; }
    $event = get_option('tk_page_cache_event_' . $type, array());
    if (empty($event['time'])) { return 'changed'; }
    $target = tk_page_cache_event_file($event);
    if ($target['status'] !== 'ready') { return $target['status']; }
    $lock = tk_page_cache_writer_lock($target['path']);
    if (!$lock) { return 'busy'; }
    try {
        clearstatcache(true);
        $current = tk_page_cache_event_file($event);
        if ($current['status'] !== 'ready') { return $current['status']; }
        if (!hash_equals($current['snapshot'], $snapshot)) { return 'changed'; }
        tk_page_cache_discard($current['path']);
        clearstatcache(true);
        return tk_page_cache_event_file($event)['status'] === 'missing' ? 'removed' : 'failed';
    } finally {
        fclose($lock);
    }
}

function tk_cache_remove_file(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('POST required.', '', array('response' => 405)); }
    $type = is_string($_POST['event_type'] ?? null) ? $_POST['event_type'] : '';
    $snapshot = is_string($_POST['snapshot'] ?? null) ? $_POST['snapshot'] : '';
    tk_require_admin_post('tk_cache_remove_file_' . $type . '_' . $snapshot);
    $result = tk_page_cache_remove_event_file($type, $snapshot);
    wp_safe_redirect(tk_admin_url('tool-kits-cache') . '&tk_file=' . $result . '#page');
    exit;
}

function tk_page_cache_alert_id(array $event): string {
    return hash('sha256', serialize(array($event['time'], $event['file'], $event['rule'], $event['path'])));
}

/** Only revisit a public path on this installation. Never accept a URL supplied by the form. */
function tk_page_cache_review_url(string $path): string {
    $home = home_url('/');
    $base = (string) wp_parse_url($home, PHP_URL_PATH);
    $decoded = rawurldecode($path);
    if ($path === '' || $path[0] !== '/' || strlen($path) >= 500 || strpos($path, $base) !== 0
        || preg_match('~[?#\\\\\x00-\x20\x7f%]|//|(?:^|/)\.{1,2}(?:/|$)|(?:^|/)(?:wp-admin|wp-json|wp-includes|wp-content)(?:/|$)|\.php(?:/|$)~i', $decoded)
        || tk_cache_is_dynamic_path(substr($decoded, strlen(rawurldecode($base))))) { return ''; }
    return rtrim($home, '/') . '/' . ltrim(substr($path, strlen($base)), '/');
}

function tk_page_cache_rescan(string $path): array {
    $url = tk_page_cache_review_url($path);
    if (!$url) { return array('incomplete', 'invalid_path', array()); }
    require_once __DIR__ . '/html-injection-engine.php';
    // An unrecognized query key bypasses both Tool Kits cache readers.
    $response = wp_safe_remote_get($url . '?tk_cache_review=' . time(), array(
        'redirection' => 0, 'timeout' => 10, 'sslverify' => true, 'cookies' => array(),
        'limit_response_size' => TK_HTML_Injection_Engine::MAX_BYTES + 1,
        'headers' => array('Accept' => 'text/html', 'Cache-Control' => 'no-cache'),
    ));
    if (is_wp_error($response)) { return array('incomplete', 'request_failed', array()); }
    $status = (int) wp_remote_retrieve_response_code($response);
    if ($status !== 200) { return array('incomplete', 'http_' . $status, array()); }
    $html = (string) wp_remote_retrieve_body($response);
    if (strlen($html) > TK_HTML_Injection_Engine::MAX_BYTES) { return array('incomplete', 'size_limit', array()); }
    if (!preg_match('~^text/html(?:\s*;|$)~i', (string) wp_remote_retrieve_header($response, 'content-type'))
        || stripos($html, '</html>') === false) { return array('incomplete', 'not_complete_html', array()); }
    $html = TK_Page_Cache_Runtime::html_nonce($html);
    if (preg_last_error() !== PREG_NO_ERROR) { return array('incomplete', 'nonce_processing_failed', array()); }
    $details = array();
    $problem = tk_page_cache_inspect($html, $details);
    return array($problem[0] ?? 'passed', $problem[1] ?? '', $details);
}

function tk_cache_review_alert(): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { wp_die('POST required.', '', array('response' => 405)); }
    $type = $_POST['event_type'] ?? '';
    $operation = $_POST['review'] ?? '';
    $id = $_POST['alert_id'] ?? '';
    if (!is_string($type) || !isset(tk_page_cache_event_labels()[$type]) || !is_string($id)
        || !in_array($operation, array('clear', 'rescan'), true)) { wp_die('Invalid alert.'); }
    tk_require_admin_post('tk_cache_review_' . $operation . '_' . $type . '_' . $id);
    $event = get_option('tk_page_cache_event_' . $type, array());
    $result = 'changed';
    if (!empty($event['time']) && hash_equals(tk_page_cache_alert_id($event), $id)) {
        if ($operation === 'clear') {
            // Keep the event for monitoring and throttling. A later event has its own identity.
            update_option('tk_page_cache_dismissed_' . $type, $id, false);
            $result = get_option('tk_page_cache_dismissed_' . $type) === $id ? 'cleared' : 'clear_failed';
        } else {
            $report = tk_page_cache_rescan($event['path']);
            $report['time'] = time();
            $key = 'tk_cache_review_' . get_current_user_id() . '_' . $id;
            set_transient($key, $report, 10 * MINUTE_IN_SECONDS);
            $result = get_transient($key) === $report ? 'reviewed' : 'review_failed';
        }
    }
    wp_safe_redirect(tk_admin_url('tool-kits-cache') . '&tk_file=' . $result . '#page');
    exit;
}

function tk_page_cache_detail_text(array $details): string {
    if (!empty($details['wordpress_emoji'])) { return 'Verified the WordPress emoji loader and local script URL.'; }
    if (empty($details['line'])) { return ''; }
    $text = sprintf('HTML line %d · %s · %s', $details['line'], $details['element'], $details['severity']);
    if (!empty($details['indicators'])) { $text .= ' · ' . implode(', ', $details['indicators']); }
    return $text;
}

function tk_page_cache_review_controls(string $type, array $event, string $id): void {
    $report = get_transient('tk_cache_review_' . get_current_user_id() . '_' . $id);
    if ($report) {
        $message = $report[0] === 'passed' ? 'No blocking HTML pattern found.' :
            ($report[0] === 'injection' ? 'Cache write would be blocked. ' : 'Rescan incomplete. ') . $report[1];
        echo '<p role="status"><strong>URL rescan · ' . esc_html(gmdate('Y-m-d H:i:s', $report['time'])) . ' UTC</strong><br>'
            . esc_html(trim($message . ' ' . tk_page_cache_detail_text($report[2]))) . '</p>';
    }
    $detail = tk_page_cache_detail_text($event['details'] ?? array());
    ?>
    <details style="margin-bottom:10px">
        <summary style="cursor:pointer"><strong>View Details</strong></summary>
        <p><?php echo esc_html($detail ?: 'No HTML location was saved for this event. Rescan the URL to check the current response.'); ?></p>
        <?php if ($event['rule'] === 'cookie_outbound') : ?>
            <p>A script combines access to browser storage or form data with a network operation. This alert alone cannot confirm that data was sent.</p>
        <?php endif; ?>
        <p class="description">Rescan checks the current public HTML without cookies or the original query string. It does not execute scripts or check the old file.</p>
    </details>
    <?php foreach (array('rescan' => 'Rescan URL', 'clear' => 'Clear Alert') as $op => $caption) : ?>
        <form method="post" style="display:inline-block;margin:0 6px 8px 0" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"
            <?php if ($op === 'clear') : ?>data-confirm="Clear this alert from Page Cache for all administrators? Files and security history will be kept."<?php endif; ?>>
            <?php wp_nonce_field('tk_cache_review_' . $op . '_' . $type . '_' . $id, '_tk_nonce', false); ?>
            <input type="hidden" name="action" value="tk_cache_review_alert">
            <input type="hidden" name="event_type" value="<?php echo esc_attr($type); ?>">
            <input type="hidden" name="alert_id" value="<?php echo esc_attr($id); ?>">
            <input type="hidden" name="review" value="<?php echo esc_attr($op); ?>">
            <button type="submit" class="button button-secondary button-small"<?php if ($op === 'rescan' && !tk_page_cache_review_url($event['path'])) { echo ' disabled'; } ?>><?php echo esc_html($caption); ?></button>
        </form>
    <?php endforeach;
}

function tk_page_cache_security_status(): void {
    $messages = array(
        'removed' => array('Cache entry removed. The original page and alert history are unchanged.', 'success'),
        'missing' => array('No cache file remains for this alert.', 'info'),
        'unsafe' => array('The cache path could not be verified. Nothing was removed.', 'error'),
        'busy' => array('Could not lock the cache entry. Try again after the page finishes rendering.', 'warning'),
        'changed' => array('The cache entry changed. Review the current file before removing it.', 'warning'),
        'failed' => array('Could not remove the entire cache entry. Check the cache directory permissions.', 'error'),
        'cleared' => array('Alert cleared from Page Cache. Files and security history are unchanged.', 'success'),
        'clear_failed' => array('Could not clear the alert. Please retry.', 'error'),
        'review_failed' => array('Could not save the rescan result. Check the timestamp before retrying.', 'error'),
    );
    $result = $_GET['tk_file'] ?? '';
    if (is_string($result) && isset($messages[$result])) { tk_notice(...$messages[$result]); }
    echo '<p class="description">Page Cache checks HTML before saving it and verifies the checksum on reads. Pages over 512 KiB or with incomplete scans bypass caching. The original WordPress response is unchanged.</p>';
    foreach (tk_page_cache_event_labels() as $type => $label) {
        $event = get_option('tk_page_cache_event_' . $type, array());
        if (empty($event['time'])) { continue; }
        $id = tk_page_cache_alert_id($event);
        if (get_option('tk_page_cache_dismissed_' . $type) === $id) { continue; }
        echo '<p><strong>' . esc_html($label) . '</strong><br>'
            . esc_html(gmdate('Y-m-d H:i:s', $event['time']) . ' UTC · ' . $event['rule'])
            . '<br><code>' . esc_html($event['path']) . '</code> · <code>' . esc_html($event['file']) . '</code></p>';
        tk_page_cache_review_controls($type, $event, $id);
        $target = tk_page_cache_event_file($event);
        if ($target['status'] !== 'ready') {
            $reason = $target['status'] === 'missing' ? 'No cache file on disk. This alert is kept for review.' : 'Cache path could not be verified.';
            echo '<p class="description"><button type="button" class="button button-small" disabled>Remove File</button> ' . esc_html($reason) . '</p>';
            continue;
        }
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" data-confirm="Remove the current cache entry for <?php echo esc_attr($event['file']); ?>? The original WordPress page and alert history will be kept.">
            <?php wp_nonce_field('tk_cache_remove_file_' . $type . '_' . $target['snapshot'], '_tk_nonce', false); ?>
            <input type="hidden" name="action" value="tk_cache_remove_file">
            <input type="hidden" name="event_type" value="<?php echo esc_attr($type); ?>">
            <input type="hidden" name="snapshot" value="<?php echo esc_attr($target['snapshot']); ?>">
            <button type="submit" class="button button-secondary button-small">Remove File</button>
            <span class="description"><?php echo $target['html'] ? 'Removes only the current cached copy and its metadata.' : 'Only the cache metadata remains.'; ?></span>
        </form>
        <?php
    }
}
