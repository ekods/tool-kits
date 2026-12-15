<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/wp-stub-fixture.php';
define('TK_GITHUB_REPO', 'example/tool-kits');
define('TK_PATH', dirname(__DIR__) . '/');
define('TK_VERSION', '2.9.1');
define('WP_PLUGIN_DIR', sys_get_temp_dir());
$wp_version = '6.6';
function plugin_basename($file) { return 'tool-kits/tool-kits.php'; }
function wp_safe_remote_get($url, $args) { return $GLOBALS['fixture_release']; }
function wp_remote_retrieve_body($response) { return json_encode($response); }
require TK_PATH . 'includes/github-update-check.php';
$file = tempnam(sys_get_temp_dir(), 'tk-check-');
function test_archive($php, $wp, $path = 'tool-kits/includes/helpers.php') {
    global $file;
    $archive = new ZipArchive();
    $archive->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $archive->addFromString('tool-kits/tool-kits.php', "<?php\n/**\n * Plugin Name: Tool Kits\n * Version: 2.8.4\n * Requires PHP: $php\n * Requires at least: $wp\n */");
    $archive->addFromString($path, '<?php');
    $archive->close();
    return 'sha256:' . hash_file('sha256', $file);
}
try {
    $digest = test_archive('7.4', '5.8');
    check(tk_release_check_archive($file, '2.8.4', $digest) === true, 'Compatible ZIP');
    check(is_wp_error(tk_release_check_archive($file, '2.8.4', 'sha256:' . str_repeat('0', 64))), 'Digest mismatch');
    check(is_wp_error(tk_release_check_archive($file, '2.8.3', $digest)), 'Version mismatch');
    $extra = array('plugin' => 'tool-kits/tool-kits.php', 'action' => 'update');
    $url = tk_release_package_url('2.8.4');
    $fixture_release = array('tag_name' => 'v2.8.4', 'assets' => array(array('name' => 'tool-kits.zip', 'digest' => $digest, 'browser_download_url' => $url)));
    check(is_wp_error(tk_release_preflight($file, $url, null, $extra)), 'Unconfirmed downgrade');
    update_option('tk_previous_version', '2.8.4');
    $GLOBALS['tk_rollback_target'] = tk_release_previous_version();
    check(tk_release_preflight($file, $url, null, $extra) === $file, 'Confirmed rollback verifies the previous package');
    check(is_wp_error(tk_release_preflight($file, 'https://other.test/tool-kits.zip', null, $extra)), 'Foreign package');
    check(tk_release_preflight(false, '', null, array('plugin' => 'unrelated')) === false, 'Unrelated update');
    foreach (array(array('99', '5.8'), array('7.4', '99'), array('7.4', '5.8', 'other/plugin.php')) as $params) {
        check(is_wp_error(tk_release_check_archive($file, '2.8.4', test_archive(...$params))), 'Incompatible or invalid archive');
    }
    update_option('tk_previous_version', '2.10.0');
    check(tk_release_previous_version() === '', 'Rollback only allows older versions');
} finally {
    unlink($file);
}
wp_stub_done('updater checks and previous-version package selection without touching WordPress');
