<?php
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/wp-stub-fixture.php';
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/tk-cache-test-' . bin2hex(random_bytes(8)));
function is_multisite() { return true; }
function wp_nonce_field($action, $field, $referer) {
    echo '<input type="hidden" name="' . $field . '" value="' . wp_create_nonce($action) . '">';
}
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/cache.php';

function removal_form(): string {
    ob_start();
    tk_page_cache_security_status();
    return ob_get_clean();
}
function removal_request(string $operation = 'remove'): array {
    $html = removal_form();
    preg_match_all('~<form\b.*?</form>~s', $html, $forms);
    foreach ($forms[0] as $form) {
        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $form, $fields);
        $data = array_combine($fields[1], $fields[2]);
        if (($data['review'] ?? 'remove') !== $operation) { continue; }
        check($operation === 'rescan' || strpos($form, 'data-confirm=') !== false, 'Missing confirmation');
        return $data;
    }
    throw new RuntimeException('Missing action: ' . $operation);
}
function wp_safe_remote_get($url, $args) {
    $GLOBALS['request'] = array($url, $args);
    return $GLOBALS['response'];
}
function wp_remote_retrieve_response_code($response) { return $response['status']; }
function wp_remote_retrieve_header($response, $name) { return $response['mime']; }
function wp_remote_retrieve_body($response) { return $response['body']; }
function removal_redirect(string $status): void {
    $result = wp_stub_catch('tk_cache_remove_file');
    check($result instanceof WpStubRedirect && strpos($result->location, '&tk_file=' . $status . '#page') !== false, 'Expected ' . $status);
}
$dir = tk_page_cache_dir();
mkdir($dir, 0700, true);
$file = str_repeat('a', 32) . '.html';
$path = $dir . '/' . $file;
$meta = $path . '.meta.json';
$other = $dir . '/' . str_repeat('b', 32) . '.html';
$outside = dirname($dir) . '/' . $file;
$key = 'tk_page_cache_event_injection';
$event = array('file' => $file, 'time' => time(), 'path' => '/example/', 'rule' => 'cookie_outbound');
try {
    update_option($key, $event);
    file_put_contents($outside, 'other site');
    file_put_contents($other, 'other page');
    check(strpos(removal_form(), 'disabled>Remove File') !== false, 'Absent file should not be removable');
    file_put_contents($path, 'cached');
    file_put_contents($meta, '{}');
    $_POST = removal_request();
    $_SERVER['REQUEST_METHOD'] = 'GET';
    check(wp_stub_catch('tk_cache_remove_file') instanceof WpStubDie, 'GET accepted');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $GLOBALS['wp_stub']['user']['logged_in'] = false;
    check(wp_stub_catch('tk_cache_remove_file') instanceof WpStubDie, 'Unauthorized request');
    $GLOBALS['wp_stub']['user']['logged_in'] = true;
    $_POST['_tk_nonce'] = 'bad';
    check(wp_stub_catch('tk_cache_remove_file') instanceof WpStubDie && is_file($path), 'Nonce check');
    $_POST = removal_request();
    $lock = tk_page_cache_writer_lock($path);
    removal_redirect('busy');
    fclose($lock);
    file_put_contents($path, 'regenerated');
    removal_redirect('changed');
    check(is_file($path) && is_file($meta), 'New copy removed');
    $_POST = removal_request();
    $_POST['file'] = $other;
    removal_redirect('removed');
    check(!file_exists($path) && !file_exists($meta) && is_file($other) && is_file($outside), 'Removal scope');
    check(get_option($key) === $event, 'Alert history lost');
    removal_redirect('missing');
    file_put_contents($meta, '{}');
    $_POST = removal_request();
    removal_redirect('removed');
    check(!file_exists($meta), 'Orphaned metadata');
    update_option($key, array_merge($event, array('file' => '../' . $file)));
    removal_redirect('unsafe');
    update_option($key, $event);
    symlink($outside, $path);
    removal_redirect('unsafe');
    check(is_link($path) && file_get_contents($outside) === 'other site', 'Symlink followed');
    unlink($path);
    update_option($key, $event);
    check(strpos(removal_form(), 'View Details') !== false, 'Legacy event details missing');
    foreach (array('//other.test/', '/%2Fother.test/', '/wp-admin/', '/%2e%2e/x', '/wp-json/users', '/index.php', '/x?q=1', '/cart/', '/'.str_repeat('a',500)) as $bad) {
        check(tk_page_cache_rescan($bad)[1] === 'invalid_path' && !isset($request), 'Unexpected HTTP request');
    }
    $_POST = removal_request('rescan');
    $_POST['url'] = 'https://other.test';
    $_SERVER['REQUEST_METHOD'] = 'GET';
    check(wp_stub_catch('tk_cache_review_alert') instanceof WpStubDie, 'GET rescan accepted');
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $response = array('status' => 200, 'mime' => 'text/html', 'body' => '<html><script>fetch("/private?token=secret"+document.cookie)</script></html>');
    check(wp_stub_catch('tk_cache_review_alert') instanceof WpStubRedirect, 'Rescan failed');
    check(strpos($request[0], 'https://site.example/example/?tk_cache_review=') === 0 && !$request[1]['cookies'] && !$request[1]['redirection'], 'Untrusted rescan destination');
    check(strpos(removal_form(), 'Cache write would be blocked') !== false && strpos(removal_form(), 'document.cookie') !== false && strpos(serialize($GLOBALS['wp_stub']['transients']), 'secret') === false, 'Bad evidence or raw HTML persisted');
    $response['body'] = '<html><body>ok</body></html>';
    wp_stub_catch('tk_cache_review_alert');
    check(strpos(removal_form(), 'No blocking HTML pattern') !== false, 'Rescan not refreshed');
    $response['status'] = 302;
    check(tk_page_cache_rescan('/example/')[0] === 'incomplete', 'Redirect reported as clean');
    $response['status'] = 200;
    $response['body'] = '<html>partial';
    check(tk_page_cache_rescan('/example/')[0] === 'incomplete', 'Incomplete page reported as clean');
    $_POST['review'] = 'clear';
    check(wp_stub_catch('tk_cache_review_alert') instanceof WpStubDie, 'Rescan nonce allowed clear');
    $_POST = removal_request('clear');
    file_put_contents($path, 'keep');
    $GLOBALS['wp_stub']['user']['logged_in'] = false;
    check(wp_stub_catch('tk_cache_review_alert') instanceof WpStubDie, 'Unauthorized clear');
    $GLOBALS['wp_stub']['user']['logged_in'] = true;
    wp_stub_catch('tk_cache_review_alert');
    check(strpos(removal_form(), 'cookie_outbound') === false && get_option($key) === $event && is_file($path), 'Dismiss changed history or file');
    check(tk_page_cache_security_summary()['injection_at'] === $event['time'], 'Monitoring lost detection time');
    $event['time']++;
    update_option($key, $event);
    wp_stub_catch('tk_cache_review_alert');
    check(strpos(removal_form(), 'cookie_outbound') !== false, 'Old form hid later detection');
    wp_stub_done('single cache file removal, review actions, access control, stale forms and site isolation');
} finally {
    foreach (array($path, $meta, $dir . '/.writer-aa', $other, $outside) as $item) {
        if (is_file($item) || is_link($item)) { unlink($item); }
    }
    foreach (array($dir, dirname($dir), tk_cache_dir(), dirname(tk_cache_dir()), WP_CONTENT_DIR) as $folder) { rmdir($folder); }
}
