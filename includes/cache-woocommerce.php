<?php
if (!defined('ABSPATH')) { exit; }

function tk_page_cache_woocommerce_paths(string $text): array {
    $paths = array();
    foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
        $path = rawurldecode(trim($line));
        if ($path === '' || $path[0] !== '/' || strpos($path, '//') !== false
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[?\x23*%\\\\\x00-\x20\x7f]~', $path)) {
            continue;
        }
        $paths[rtrim($path, '/') ?: '/'] = true;
    }
    return array_keys($paths);
}

function tk_page_cache_woocommerce_preserved_paths(): array {
    if (!function_exists('wc_get_product')) { return array(); }
    return tk_page_cache_woocommerce_paths((string) tk_get_option('page_cache_woocommerce_independent_paths', ''));
}

function tk_page_cache_woocommerce_request_is_preserved(): bool {
    $path = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? ''), 2)[0];
    if ($path === '') { return false; }
    $path = rtrim(rawurldecode($path), '/') ?: '/';
    return in_array($path, tk_page_cache_woocommerce_preserved_paths(), true);
}

function tk_page_cache_woocommerce_can_preserve(): bool {
    return tk_page_cache_woocommerce_request_is_preserved() && function_exists('is_woocommerce') && !is_woocommerce();
}

function tk_page_cache_woocommerce_render_hooks(): void {
    add_action('woocommerce_product_query', 'tk_page_cache_woocommerce_mark_dependent', 10, 0);
    add_action('pre_get_posts', 'tk_page_cache_woocommerce_product_query');
    add_action('the_post', 'tk_page_cache_woocommerce_render_post');
    add_filter('render_block', 'tk_page_cache_woocommerce_render_block', 10, 2);
    add_filter('get_post_metadata', 'tk_page_cache_woocommerce_read_meta', 10, 3);
    add_filter('woocommerce_shortcode_products_query', 'tk_page_cache_woocommerce_dependent_value');
    add_filter('woocommerce_product_get_stock_status', 'tk_page_cache_woocommerce_dependent_value');
    add_filter('woocommerce_product_get_stock_quantity', 'tk_page_cache_woocommerce_dependent_value');
    add_filter('woocommerce_product_variation_get_stock_status', 'tk_page_cache_woocommerce_dependent_value');
    add_filter('woocommerce_product_variation_get_stock_quantity', 'tk_page_cache_woocommerce_dependent_value');
}

function tk_page_cache_woocommerce_mark_dependent(): void {
    if (isset($GLOBALS['tk_page_cache_writer'])) {
        $GLOBALS['tk_page_cache_writer']['woocommerce_independent'] = false;
    }
}

function tk_page_cache_woocommerce_dependent_value($value) {
    tk_page_cache_woocommerce_mark_dependent();
    return $value;
}

function tk_page_cache_woocommerce_product_query($query): void {
    if (!empty($GLOBALS['tk_page_cache_writer']['woocommerce_independent'])
        && array_intersect((array) $query->get('post_type'), array('product', 'product_variation'))) {
        tk_page_cache_woocommerce_mark_dependent();
    }
}

function tk_page_cache_woocommerce_render_post($post): void {
    if (in_array($post->post_type ?? '', array('product', 'product_variation'), true)) {
        tk_page_cache_woocommerce_mark_dependent();
    }
}

function tk_page_cache_woocommerce_render_block($html, array $block) {
    if (strpos((string) ($block['blockName'] ?? ''), 'woocommerce/') === 0) {
        tk_page_cache_woocommerce_mark_dependent();
    }
    return $html;
}

function tk_page_cache_woocommerce_read_meta($value, $post_id, $key) {
    if (in_array($key, array('_stock', '_stock_status', 'total_sales'), true)) {
        tk_page_cache_woocommerce_mark_dependent();
    }
    return $value;
}

function tk_page_cache_woocommerce_queue_purge(): void {
    tk_page_cache_queue_purge(false, (bool) tk_page_cache_woocommerce_preserved_paths());
}
