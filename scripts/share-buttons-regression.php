<?php
// Real module with WordPress conditionals stubbed; no live site.
define('ABSPATH', '/tmp/'); define('TK_URL', 'https://example.test/');
$selected = array('post', 'ruang_pamer'); $hooks = array(); $styles = array();
$base = array('type' => 'post', 'loop' => true, 'id' => 7, 'queried' => 7, 'embed' => false, 'password' => false, 'excerpt' => false);
$state = $base;
function tk_get_option($key, $default = null) {
    if ($key === 'share_services') { return $GLOBALS['services'] ?? $default; }
    return $key === 'share_post_types' ? $GLOBALS['selected'] : $default;
}
function add_action($hook, $callback, ...$args) { $GLOBALS['hooks'][$hook] = $callback; }
function add_filter($hook, $callback, ...$args) { add_action($hook, $callback); }
function get_post_types($args, $format) {
    $types = array();
    foreach (array('post', 'page', 'attachment', 'ruang_pamer', 'hidden') as $name) { $types[$name] = (object) array('name' => $name); }
    return $types;
}
function is_post_type_viewable($type) { return $type->name !== 'hidden'; }
// WordPress treats an empty list as "any post type"; the module must not reach that case.
function is_singular($types) { return !$types || in_array($GLOBALS['state']['type'], $types, true); }
function in_the_loop() { return $GLOBALS['state']['loop']; }
function get_the_ID() { return $GLOBALS['state']['id']; }
function get_queried_object_id() { return $GLOBALS['state']['queried']; }
function is_embed() { return $GLOBALS['state']['embed']; }
function post_password_required() { return $GLOBALS['state']['password']; }
function doing_filter($hook) { return $GLOBALS['state']['excerpt']; }
function get_permalink() { return 'https://example.test/a/?x=1&y=2'; }
function get_the_title() { return 'Seni &amp; "Rupa" <em>50%</em>'; }
function wp_strip_all_tags($value) { return strip_tags($value); }
function esc_html($value) { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url($value) { return esc_html($value); }
function __($value, $domain) { return $value; }
function tk_asset_version($path) { return '1'; }
function wp_enqueue_style($handle, ...$args) { $GLOBALS['styles'][] = $handle; }
function wp_enqueue_script($handle, ...$args) { $GLOBALS['styles'][] = $handle . '-js'; }
function share_check($ok, $message) { if (!$ok) { throw new RuntimeException($message); } }
require dirname(__DIR__) . '/includes/share-buttons.php';

share_check(array_keys(tk_share_post_types()) === array('post', 'page', 'ruang_pamer'), 'Attachments or non-viewable types are offered');
$selected = array(); tk_share_init();
share_check(!$hooks, 'Hooks registered with nothing selected');
$selected = array('post', 'ruang_pamer'); $services = array(); tk_share_init();
share_check(!$hooks, 'Hooks registered with every service off');
$services = null; tk_share_init();
share_check($hooks === array('wp_enqueue_scripts' => 'tk_share_enqueue', 'the_content' => 'tk_share_append'), 'Hooks missing');

foreach (array('post', 'ruang_pamer') as $type) {
    $state = array('type' => $type) + $base;
    $html = tk_share_append('<p>Body</p>');
    share_check(strpos($html, '<p>Body</p><nav class="tk-share"') === 0 && substr_count($html, '<li>') === 6, 'Buttons missing after content: ' . $type);
}
share_check(strpos($html, 'u=https%3A%2F%2Fexample.test%2Fa%2F%3Fx%3D1%26y%3D2"') !== false, 'URL is not encoded');
share_check(strpos($html, 'text=Seni%20%26%20%22Rupa%22%2050%25') !== false, 'Title is not decoded, stripped and encoded');
share_check(substr_count($html, 'aria-label="') === 7 && strpos($html, '<a class="tk-share-x"') !== false, 'Icon-only links need a name and brand class');
share_check(substr_count($html, 'target="_blank" rel="nofollow noopener noreferrer"') === 5, 'Web links must work without the popup script; email must not open a window');
tk_share_enqueue(); share_check($styles === array('tk-share-buttons', 'tk-share-buttons-js'), 'Stylesheet or popup script missing');

foreach (array('type' => 'page', 'loop' => false, 'id' => 8, 'embed' => true, 'password' => true, 'excerpt' => true) as $key => $value) {
    $state = array($key => $value) + $base;
    share_check(tk_share_append('Body') === 'Body', 'Buttons shown for ' . $key);
}
$state = array('type' => 'page') + $base; $styles = array(); tk_share_enqueue();
share_check(!$styles, 'Stylesheet loaded on an unselected type');
preg_match_all('/<a class="tk-share-([a-z]+)"[^>]*data-tk-popup/', $html, $popup);
share_check($popup[1] === array('facebook', 'x', 'linkedin'), 'Only login or form services may open a popup');
$services = array('telegram', 'bogus', 'whatsapp');
$html = tk_share_html('https://example.test/', 'A');
share_check(substr_count($html, '<li>') === 2 && strpos($html, 'tk-share-whatsapp') < strpos($html, 'tk-share-telegram') && strpos($html, 'bogus') === false, 'Selected services are not respected');
echo "PASS: share buttons follow the selected post types and only the viewed entry\n";
