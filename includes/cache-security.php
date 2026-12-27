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

function tk_page_cache_security_status(): void {
    echo '<p class="description">Page Cache checks HTML before saving it and verifies the checksum on reads. Pages over 512 KiB or with incomplete scans bypass caching. The original WordPress response is unchanged.</p>';
    foreach (tk_page_cache_event_labels() as $type => $label) {
        $event = get_option('tk_page_cache_event_' . $type, array());
        if (empty($event['time'])) { continue; }
        echo '<p><strong>' . esc_html($label) . '</strong><br>'
            . esc_html(gmdate('Y-m-d H:i:s', $event['time']) . ' UTC · ' . $event['rule'])
            . '<br><code>' . esc_html($event['path']) . '</code> · <code>' . esc_html($event['file']) . '</code></p>';
    }
}
