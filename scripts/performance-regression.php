<?php
error_reporting(E_ALL);
set_error_handler(function($level, $message) { if (error_reporting() & $level) { throw new RuntimeException($message); } return false; });
require __DIR__ . '/performance-core-fixture.php';
require __DIR__ . '/license-test-fixture.php';
// Content changes below are made by an editor (cache purge checks who wrote post meta).
if (!function_exists('wp_doing_cron')) { function wp_doing_cron() { return false; } }
if (!function_exists('did_action')) { function did_action($hook) { return 1; } }
if (!function_exists('current_user_can')) { function current_user_can($cap) { return true; } }
if (!function_exists('get_post_status_object')) {
    function get_post_status_object($status) { return (object) array('public' => $status === 'publish'); }
}
if (!function_exists('wp_schedule_event')) {
    function wp_schedule_event($timestamp, $recurrence, $hook) { $GLOBALS['scheduled'][$hook] = $timestamp; return true; }
}
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/cache.php';
require dirname(__DIR__) . '/includes/asset-optimization.php';
require dirname(__DIR__) . '/includes/lazy-load.php';
require dirname(__DIR__) . '/includes/security-hardening.php';
require dirname(__DIR__) . '/includes/security-alerts.php';
require dirname(__DIR__) . '/includes/security-login-log.php';
$checks = 0;
function check_perf($ok, $message) {
    if (!$ok) { throw new RuntimeException($message); }
    $GLOBALS['checks']++;
}
$base = array('license_status' => 'valid', 'license_key' => 'fixture', 'license_site_url' => home_url(), 'toolkits_install_id' => 'fixture', 'license_last_checked' => time(), 'page_cache_enabled' => 1);
tk_perf_seed($base);
$base['license_receipt'] = tk_test_license_receipt($base);
update_option('tk_options', $base, false);
check_perf(tk_license_validate()['status'] === 'valid', 'Signed license must validate');
$reads = 0;
tk_options_cache_invalidate();
for ($i = 0; $i < 100; $i++) { tk_get_option('license_key'); }
check_perf($reads === 1, 'Repeated options should deserialize once');
$copy = tk_get_options(); $copy['license_key'] = 'local edit';
check_perf(tk_get_option('license_key') === 'fixture', 'Caller must not mutate cached array');
$seen = '';
add_action('update_option_tk_options', function() { $GLOBALS['seen'] = tk_get_option('test'); }, 10, 0);
$changed = $base; $changed['test'] = 'new';
update_option('tk_options', $changed, false);
check_perf($seen === 'new' && tk_get_option('test') === 'new', 'Dynamic callbacks see fresh config');
$wpdb->fail = true;
$failed = $changed; $failed['test'] = 'failed';
check_perf(!update_option('tk_options', $failed, false) && tk_get_option('test') === 'new', 'Failed writes preserve actual config');
$wpdb->fail = false;
add_filter('pre_update_option_tk_options', function($value) { $value['test'] = 'filtered'; return $value; });
update_option('tk_options', $failed, false);
check_perf(tk_get_option('test') === 'filtered', 'Sanitized config is read from WordPress');
remove_all_filters('pre_update_option_tk_options');
delete_option('tk_options');
check_perf(tk_get_options() === array(), 'Deleted options invalidate');
add_option('tk_options', $base, '', false);
check_perf(tk_get_option('license_key') === 'fixture', 'Added options invalidate a cached miss');
switch_to_blog(2);
tk_perf_seed(array('test' => 'second', 'page_cache_enabled' => 1), 2);
check_perf(tk_get_option('test') === 'second', 'Multisite config is isolated');
restore_current_blog();
tk_perf_seed($base);
check_perf(tk_get_option('license_key') === 'fixture', 'Restored blog reads its own config');
$tampered = $base; $tampered['license_receipt']['signature'] = 'bad';
update_option('tk_options', $tampered, false);
check_perf(!tk_license_features_enabled(), 'Tampering immediately disables features');
update_option('tk_options', $base, false);
$mismatch = $base; $mismatch['license_site_url'] = 'https://another.test';
update_option('tk_options', $mismatch, false);
$mismatch['license_receipt'] = tk_test_license_receipt($mismatch);
update_option('tk_options', $mismatch, false);
check_perf(!tk_license_features_enabled(), 'Valid signature cannot bypass site match');
update_option('tk_options', $base, false);

// Derived metadata/config reports may be excluded; source content remains dirty.
add_filter('tk_page_cache_ignored_post_meta_keys', function($keys) { $keys[] = '_fixture_stats'; return $keys; });
tk_page_cache_purge_on_meta_change(1, 1, '_fixture_stats', 1);
check_perf(empty($tk_page_cache_pending_blogs), 'Derived metadata filter is honored');
tk_page_cache_purge_on_updated_option('tk_options', $base, $base + array('monitoring_404_log' => array('one')));
check_perf(empty($tk_page_cache_pending_blogs), 'Telemetry does not purge pages');
tk_page_cache_purge_on_meta_change(1, 1, '_tk_geo_faq_items', array('new'));
tk_page_cache_purge_once();
function seed_perf_cache_entry(string $dir, string $html): void {
    wp_mkdir_p($dir);
    file_put_contents($dir . '/.generation', 'previous');
    file_put_contents($dir . '/fixture.html', $html);
    file_put_contents($dir . '/fixture.html.meta.json', json_encode(array(
        'format' => TK_Page_Cache_Runtime::FORMAT, 'generation' => 'previous', 'sha256' => hash('sha256', $html), 'headers' => array(),
    )));
}
$first_dir = tk_page_cache_dir();
seed_perf_cache_entry($first_dir, 'one');
switch_to_blog(2);
tk_page_cache_purge_once();
$second_dir = tk_page_cache_dir();
seed_perf_cache_entry($second_dir, 'two');
restore_current_blog();
check_perf(count($tk_page_cache_pending_blogs) === 2 && $first_dir !== $second_dir, 'Purge coalesces separately per blog');
foreach (array($first_dir, $second_dir) as $dir) {
    check_perf(TK_Page_Cache_Runtime::read($dir . '/fixture.html', 0) !== null, 'Valid cache entry is readable before invalidation');
}
tk_page_cache_flush_pending();
foreach (array($first_dir, $second_dir) as $dir) {
    check_perf(file_exists($dir . '/fixture.html') && TK_Page_Cache_Runtime::read($dir . '/fixture.html', 0) === null, 'Automatic purge invalidates cache without deleting files');
}
check_perf($blog === 1, 'Automatic purge restores blog context');
check_perf(tk_page_cache_purge()['deleted'] === 1 && !file_exists($first_dir . '/fixture.html'), 'Explicit purge still removes files');
seed_perf_cache_entry($first_dir, 'public');
tk_page_cache_purge_once();
tk_page_cache_purge_on_post_status_change('private', 'publish');
tk_page_cache_purge_once();
tk_page_cache_flush_pending();
check_perf(!file_exists($first_dir . '/fixture.html'), 'Unpublishing forces physical deletion even when a generation change was already queued');

$_SERVER = array('HTTP_HOST' => 'example.test', 'REQUEST_URI' => '/', 'REQUEST_METHOD' => 'GET');
$_GET = $_COOKIE = array();
http_response_code(200);
check_perf(tk_page_cache_acquire_writer(), 'First writer obtains lock');
$path = tk_page_cache_path();
$lock = fopen(tk_page_cache_dir() . '/.writer-' . substr(tk_page_cache_key(), 0, 2), 'c');
check_perf(!flock($lock, LOCK_EX | LOCK_NB), 'Concurrent writer is excluded');
fclose($lock);
tk_page_cache_purge();
tk_page_cache_callback('<html>stale</html>');
check_perf(!file_exists($path), 'Purge during rendering prevents stale publication');
check_perf(tk_page_cache_acquire_writer(), 'Lock releases after callback');
tk_page_cache_callback('<html>fresh</html>');
check_perf(file_get_contents($path) === '<html>fresh</html>', 'Fresh response publishes atomically');
tk_page_cache_acquire_writer();
tk_page_cache_callback('partial', PHP_OUTPUT_HANDLER_FLUSH);
tk_page_cache_callback('tail', PHP_OUTPUT_HANDLER_FINAL);
check_perf(file_get_contents($path) === '<html>fresh</html>', 'Flushed partial output is never cached');
function cache_worker_output() {
    $process = proc_open(array(PHP_BINARY, __DIR__ . '/performance-cache-worker.php', WP_CONTENT_DIR), array(1 => array('pipe', 'w'), 2 => array('pipe', 'w')), $pipes);
    $out = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    if (proc_close($process) !== 0 || $error !== '') { throw new RuntimeException('Worker failed: ' . $error); }
    return $out;
}
check_perf(cache_worker_output() === '<html>fresh</html>', 'A separate worker serves a fresh cache hit');
tk_page_cache_acquire_writer();
touch($path, time() - 3610);
check_perf(cache_worker_output() === '<html>fresh</html>', 'Contending worker serves expired cache during the 30-second stale window');
touch($path, time() - 3640);
check_perf(cache_worker_output() === 'MISS', 'Stale cache is never served beyond the grace window');
tk_page_cache_release_writer();

$src = 'https://example.test/theme/app.js?ver=custom';
check_perf(tk_assets_theme_asset_version($src) === $src && tk_remove_wp_version_strings($src) === $src, 'Explicit theme version survives all filters');
wp_mkdir_p(get_stylesheet_directory());
file_put_contents(get_stylesheet_directory() . '/app.js', 'asset');
check_perf(strpos(tk_assets_theme_asset_version('https://example.test/theme/app.js'), '?ver=') !== false, 'Unversioned theme gets stat version');
tk_update_option('assets_theme_version_enabled', 0);
$before_queries = $wpdb->queries;
check_perf(tk_assets_theme_asset_version('https://example.test/theme/app.js') === 'https://example.test/theme/app.js' && $before_queries === $wpdb->queries, 'Disabled fallback performs no transient queries');
$wp_scripts = (object) array('registered' => array('explicit' => (object) array('ver' => '6.9')));
check_perf(tk_remove_wp_ver_css_js('https://example.test/app.js?ver=6.9', 'explicit') === 'https://example.test/app.js?ver=6.9', 'Explicit version equal to core version survives');
$input = '<img src="image.jpg" loading = lazy fetchpriority="low" decoding="sync" width=640 height=480 srcset="a.jpg 640w" sizes="100vw">';
tk_update_option('lazy_load_enabled', 1);
check_perf(tk_lazy_html_buffer($input) === $input, 'HTML lazy loading preserves explicit loading/priority');
$output = tk_assets_perf_buffer('<html><head></head><body>' . $input . '</body></html>');
foreach (array('loading = lazy', 'fetchpriority="low"', 'decoding="sync"', 'srcset="a.jpg 640w"', 'sizes="100vw"') as $attribute) {
    check_perf(strpos($output, $attribute) !== false, 'Image attribute preserved: ' . $attribute);
}
$attrs = array('loading' => 'lazy', 'fetchpriority' => 'low', 'decoding' => 'sync', 'srcset' => 'a.jpg 640w', 'sizes' => '100vw');
check_perf(tk_lazy_image_attributes($attrs, null, null) === $attrs, 'Attachment attributes preserved');
$plain = tk_assets_apply_image_hints('<img src="x.jpg" width=10 height=20>', true, true);
check_perf(strpos($plain, 'loading="eager"') !== false && strpos($plain, 'aspect-ratio: 10 / 20') !== false, 'Unspecified image still gets optimizations');
check_perf(tk_login_log_location_for_ip('8.8.8.8') === 'Unknown' && $http === 0, 'Login logging never waits for geolocation HTTP');
$wpdb->cleanup_rows = 1000;
tk_security_events_cleanup();
check_perf(isset($scheduled['tk_security_events_cleanup_batch']), 'Bounded retention schedules continuation');
unset($scheduled['tk_security_events_cleanup_batch']);
$wpdb->cleanup_rows = 10;
tk_security_events_cleanup();
check_perf(!isset($scheduled['tk_security_events_cleanup_batch']), 'Cleanup stops scheduling when the backlog is drained');
function rocket_clean_domain() { $GLOBALS['external_purges'] = ($GLOBALS['external_purges'] ?? 0) + 1; }
$purge_result = tk_server_cache_purge_layers();
check_perf(tk_server_cache_purge_layers() === $purge_result && $external_purges === 1, 'External purges coalesce within each blog request');
switch_to_blog(2);
tk_server_cache_purge_layers();
restore_current_blog();
check_perf($external_purges === 2, 'Another blog receives its own external purge');
tk_cache_init();
foreach (array('comment_post', 'edit_comment', 'deleted_comment', 'set_object_terms', 'updated_term_meta') as $hook) {
    check_perf(has_action($hook) !== false, 'Source content invalidation hook exists: ' . $hook);
}

if (!function_exists('wc_get_product')) { function wc_get_product($id) { return null; } }
function is_woocommerce() { return strpos($_SERVER['REQUEST_URI'], '/product/') === 0 || $_SERVER['REQUEST_URI'] === '/shop/'; }
function get_post_type($id) { return array(10 => 'product', 11 => 'product_variation', 12 => 'shop_order')[$id] ?? 'page'; }
function cache_woocommerce_fixture(string $uri, ?callable $render = null): string {
    $_SERVER['REQUEST_URI'] = $uri;
    check_perf(tk_page_cache_acquire_writer(), 'WooCommerce fixture obtained the writer lock');
    if ($render) { $render(); }
    tk_page_cache_callback('<html>fixture</html>');
    $path = tk_page_cache_path();
    check_perf(TK_Page_Cache_Runtime::read($path, 0) !== null, 'WooCommerce fixture initially readable');
    return $path;
}

check_perf(tk_page_cache_woocommerce_paths("/about/\n/about\n/shop/*\n/foo?bar\n//bad\n/a/%2e%2e/b\n/\n/a%5Cb") === array('/about', '/'),
    'Only exact safe local paths can opt in');
$woocommerce_options = $base + array('page_cache_woocommerce_independent_paths' => "/about\n/shop\n/product/p\n/promo\n/listing\n/widget\n/static\n/raw-stock");
update_option('tk_options', $woocommerce_options, false);
$_SERVER['REQUEST_URI'] = '/about/';
tk_cache_init();
tk_page_cache_flush_pending();
$about = cache_woocommerce_fixture('/about/?utm_source=test');
$shop = cache_woocommerce_fixture('/shop/');
$product = cache_woocommerce_fixture('/product/p/');
$block = cache_woocommerce_fixture('/promo/', function () {
    apply_filters('render_block', '', array('blockName' => 'woocommerce/product-collection'));
});
$listing = cache_woocommerce_fixture('/listing/', function () {
    apply_filters('woocommerce_shortcode_products_query', array());
});
$widget = cache_woocommerce_fixture('/widget/', function () {
    do_action('the_post', (object) array('post_type' => 'product_variation'));
});
$raw_stock = cache_woocommerce_fixture('/raw-stock/', function () {
    check_perf(apply_filters('get_post_metadata', null, 10, '_stock') === null, 'Stock tracker leaves the value unchanged');
});
$legacy = cache_woocommerce_fixture('/unverified/');
$legacy_meta_path = $legacy . '.meta.json';
$legacy_meta = json_decode(file_get_contents($legacy_meta_path), true);
unset($legacy_meta['woocommerce_generation'], $legacy_meta['woocommerce_independent']);
file_put_contents($legacy_meta_path, json_encode($legacy_meta));

// The product data store calls clean_post_cache before the stock hook. Visibility and order writes can follow.
do_action('clean_post_cache', 10, (object) array('post_type' => 'product'));
do_action('set_object_terms', 10, array(), array(), 'product_visibility');
do_action('deleted_term_relationships', 10, array(), 'product_visibility');
do_action('save_post', 12, (object) array('post_type' => 'shop_order', 'post_password' => 'internal-order-key'));
do_action('save_post', 13, (object) array('post_type' => 'shop_order_placehold'));
do_action('woocommerce_variation_set_stock_status', 11, 'outofstock', null);
do_action('woocommerce_product_set_stock', null);
check_perf(($tk_page_cache_pending_blogs[1] ?? null) === 'woocommerce', 'WooCommerce hooks coalesced without queuing a site-wide purge');
tk_page_cache_flush_pending();
check_perf(TK_Page_Cache_Runtime::read($about, 0) !== null, 'Verified independent page survives the WooCommerce update sequence');
foreach (array($shop, $product, $block, $listing, $widget, $raw_stock, $legacy) as $path) {
    check_perf(TK_Page_Cache_Runtime::read($path, 0) === null, 'WooCommerce or unclassified HTML was invalidated');
}

$_SERVER['REQUEST_URI'] = '/stock-in-flight/';
check_perf(tk_page_cache_acquire_writer(), 'Old WooCommerce renderer obtained the writer lock');
do_action('woocommerce_product_set_stock', null);
tk_page_cache_flush_pending();
tk_page_cache_callback('<html>old stock</html>');
check_perf(!file_exists(tk_page_cache_path()), 'Stock invalidation prevents stale publication by an in-flight writer');

$_SERVER['REQUEST_URI'] = '/static/';
check_perf(tk_page_cache_acquire_writer(), 'Independent renderer obtained the writer lock');
do_action('woocommerce_product_set_stock_status', 10, 'instock', null);
tk_page_cache_flush_pending();
tk_page_cache_callback('<html>independent</html>');
check_perf(TK_Page_Cache_Runtime::read(tk_page_cache_path(), 0) !== null, 'Independent renderer can publish after stock invalidation');

do_action('save_post', 25, (object) array('post_type' => 'page'));
do_action('woocommerce_product_set_stock', null);
tk_page_cache_flush_pending();
check_perf(TK_Page_Cache_Runtime::read($about, 0) === null, 'A general purge takes priority over a later WooCommerce update');
$about = cache_woocommerce_fixture('/about/');
do_action('woocommerce_product_set_stock', null);
update_option('tk_options', $base, false);
tk_page_cache_flush_pending();
check_perf(TK_Page_Cache_Runtime::read($about, 0) === null, 'Changing the verified path list clears previously retained cache entries');
$about = cache_woocommerce_fixture('/about/');
do_action('woocommerce_product_set_stock', null);
check_perf(($tk_page_cache_pending_blogs[1] ?? null) === false, 'Blank settings retain site-wide WooCommerce invalidation');
tk_page_cache_flush_pending();
check_perf(TK_Page_Cache_Runtime::read($about, 0) === null, 'Blank settings invalidate unclassified pages on a stock change');
echo "PASS: {$checks} real WordPress Option/Hook API checks, simulated multisite, licenses, purge/locking, assets, image attributes and bounded cleanup\n";
