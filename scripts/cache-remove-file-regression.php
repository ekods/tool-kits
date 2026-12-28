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
function removal_request(): array {
    $html = removal_form();
    check(strpos($html, 'data-confirm=') !== false && strpos($html, '>Remove File</button>') !== false, 'Missing confirmation');
    preg_match_all('/name="([^"]+)" value="([^"]*)"/', $html, $fields);
    return array_combine($fields[1], $fields[2]);
}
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
    wp_stub_done('single cache file removal, access control, stale forms and site isolation');
} finally {
    foreach (array($path, $meta, $dir . '/.writer-aa', $other, $outside) as $item) {
        if (is_file($item) || is_link($item)) { unlink($item); }
    }
    foreach (array($dir, dirname($dir), tk_cache_dir(), dirname(tk_cache_dir()), WP_CONTENT_DIR) as $folder) { rmdir($folder); }
}
