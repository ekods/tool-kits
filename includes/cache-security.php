<?php
if (!defined('ABSPATH')) { exit; }

/** Scan exactly the nonce-free HTML about to be published. Never fetch linked resources. */
function tk_page_cache_inspect(string $html): ?array {
    try {
        require_once __DIR__ . '/html-injection-engine.php';
        if (!class_exists('DOMDocument')) { return array('incomplete', 'dom_unavailable'); }
        if (strlen($html) > TK_HTML_Injection_Engine::MAX_BYTES) { return array('incomplete', 'size_limit'); }
        $scan = TK_HTML_Injection_Engine::scan($html, home_url('/'), array(), 0, false, null, true);
        if ($scan['findings']) { return array('injection', $scan['findings'][0]['rule']); }
        if ($scan['limited']) { return array('incomplete', 'scan_limit'); }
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
function tk_page_cache_record_event(string $type, string $rule): void {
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
    $event = array('time' => $now, 'file' => $file, 'path' => $path, 'rule' => $rule,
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
function tk_page_cache_report(string $type, string $rule): void {
    try { tk_page_cache_record_event($type, $rule); }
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

function tk_page_cache_security_status(): void {
    $messages = array(
        'removed' => array('Cache entry removed. The original page and alert history are unchanged.', 'success'),
        'missing' => array('No cache file remains for this alert.', 'info'),
        'unsafe' => array('The cache path could not be verified. Nothing was removed.', 'error'),
        'busy' => array('Could not lock the cache entry. Try again after the page finishes rendering.', 'warning'),
        'changed' => array('The cache entry changed. Review the current file before removing it.', 'warning'),
        'failed' => array('Could not remove the entire cache entry. Check the cache directory permissions.', 'error'),
    );
    $result = $_GET['tk_file'] ?? '';
    if (is_string($result) && isset($messages[$result])) { tk_notice(...$messages[$result]); }
    echo '<p class="description">Page Cache checks HTML before saving it and verifies the checksum on reads. Pages over 512 KiB or with incomplete scans bypass caching. The original WordPress response is unchanged.</p>';
    foreach (tk_page_cache_event_labels() as $type => $label) {
        $event = get_option('tk_page_cache_event_' . $type, array());
        if (empty($event['time'])) { continue; }
        echo '<p><strong>' . esc_html($label) . '</strong><br>'
            . esc_html(gmdate('Y-m-d H:i:s', $event['time']) . ' UTC · ' . $event['rule'])
            . '<br><code>' . esc_html($event['path']) . '</code> · <code>' . esc_html($event['file']) . '</code></p>';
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
