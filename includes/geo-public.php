<?php
if (!defined('ABSPATH')) { exit; }

function tk_geo_public_init(): void {
    add_action('template_redirect', 'tk_geo_public_headers', -1);
    add_action('template_redirect', 'tk_geo_home_description_start', 1);
    add_action('wp_enqueue_scripts', 'tk_geo_home_faq_assets');
    add_action('wp_footer', 'tk_geo_home_faq', 5);
    add_filter('robots_txt', 'tk_geo_robots', PHP_INT_MAX, 2);
    add_filter('pll_rel_hreflang_attributes', 'tk_geo_language_default');
    add_filter('wpml_hreflangs_html', 'tk_geo_wpml_default');
    add_action('wp_head', 'tk_geo_manual_languages', 4);
}

function tk_geo_public_page(): bool {
    if (!tk_license_features_enabled() || is_admin() || wp_doing_ajax() || is_feed() || is_preview() || is_search() || is_404()
        || (defined('REST_REQUEST') && REST_REQUEST) || !in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true)
        || !get_option('blog_public') || !tk_seo_post_feature_enabled('geo')) { return false; }
    if (is_singular()) {
        $post = get_queried_object();
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type)) { return false; }
    } elseif (!is_front_page() && !is_home() && !is_archive()) { return false; }
    return !tk_cache_is_dynamic_path(rawurldecode(explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0]));
}

function tk_geo_markdown_enabled(): bool {
    return (int) tk_get_option('geo_markdown_enabled', (int) tk_get_option('geo_llms_enabled', 0)) === 1 && class_exists('DOMDocument');
}

function tk_geo_public_headers(): void {
    $markdown = tk_geo_markdown_enabled();
    $llms = tk_geo_llms_enabled();
    if ((!$markdown && !$llms) || headers_sent() || !tk_geo_public_page()) { return; }
    $links = array();
    if ($llms) { $links[] = '<' . esc_url_raw(home_url('/llms.txt')) . '>; rel="describedby"; type="text/plain"'; }
    if ($markdown) {
        // Advertise the same page, without putting tracking parameters into cached headers.
        $path = explode('?', (string) $_SERVER['REQUEST_URI'], 2)[0];
        $origin = wp_parse_url(home_url('/'));
        $url = $origin['scheme'] . '://' . $origin['host'] . (isset($origin['port']) ? ':' . $origin['port'] : '') . $path;
        if (is_singular() && !get_option('permalink_structure')) { $url = get_permalink(get_queried_object_id()); }
        $links[] = '<' . esc_url_raw($url) . '>; rel="alternate"; type="text/markdown"';
    }
    header('Link: ' . implode(', ', $links), false);
    if (!$markdown) { return; }
    $GLOBALS['tk_geo_vary_accept'] = true;
    header('Vary: Accept', false);
    if (!TK_Page_Cache_Runtime::prefers_markdown($_SERVER['HTTP_ACCEPT'] ?? '') || is_user_logged_in()
        || !empty($_SERVER['HTTP_AUTHORIZATION']) || isset($_SERVER['PHP_AUTH_USER']) || !empty($_SERVER['HTTP_RANGE'])
        || tk_cache_has_dynamic_cookie()) { return; }
    $GLOBALS['tk_geo_markdown_request'] = true;
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
        header('Content-Type: text/markdown; charset=UTF-8');
        return;
    }
    // Use the rendered response so shortcodes, membership rules and the current language still apply.
    $partial = false;
    ob_start(static function ($html, $phase) use (&$partial) {
        if (!($phase & PHP_OUTPUT_HANDLER_FINAL)) { $partial = true; return $html; }
        if ($partial || ($phase & PHP_OUTPUT_HANDLER_CLEAN) || headers_sent() || http_response_code() !== 200
            || stripos($html, '</html>') === false || strlen($html) > 4194304) { return $html; }
        foreach (headers_list() as $line) {
            if (preg_match('/^(?:Content-Disposition|Content-Encoding|Location):/i', $line)
                || (stripos($line, 'Content-Type:') === 0 && !preg_match('~^Content-Type:\s*text/html\b~i', $line))) { return $html; }
        }
        try {
            require_once __DIR__ . '/geo-markdown.php';
            $text = tk_geo_markdown_document($html);
        } catch (Throwable $error) { return $html; }
        if ($text === '') { return $html; }
        foreach (array('Content-Length', 'ETag', 'Last-Modified') as $name) { header_remove($name); }
        header('Content-Type: text/markdown; charset=UTF-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        return $text;
    });
}

function tk_geo_robots($text, $public): string {
    if (!$public || !tk_license_features_enabled()) { return $text; }
    if (tk_get_option('geo_content_signal_enabled', 0) && !preg_match('/^\h*Content-Signal\h*:/im', $text)) {
        $signal = 'Content-Signal: search=yes, ai-input=yes, ai-train=no';
        $text = preg_replace('/^(\h*User-agent\h*:\h*\*\h*(?:#[^\r\n]*)?)\r?$/im', "$1\n" . $signal, $text, 1, $count);
        if (!$count) { $text = rtrim($text) . "\n\nUser-agent: *\n" . $signal . "\n"; }
    }
    if (tk_get_option('seo_sitemap_enabled', 1)) {
        $url = esc_url_raw(tk_geo_sitemap_url());
        if ($url !== '' && !preg_match('~^\h*Sitemap\h*:\h*' . preg_quote($url, '~') . '\h*\r?$~im', $text)) {
            $text = rtrim($text) . "\nSitemap: " . $url . "\n";
        }
    }
    return $text;
}

/** Count URL or index entries. An HTTP 200 alone can also be a theme's HTML error page. */
function tk_geo_sitemap_entries(string $body): int {
    if (!class_exists('DOMDocument')) { return -1; }
    if (trim($body) === '' || stripos($body, '<!DOCTYPE') !== false) { return 0; }
    $doc = new DOMDocument();
    if (!$doc->loadXML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) { return 0; }
    $root = $doc->documentElement;
    $types = array('urlset' => 'url', 'sitemapindex' => 'sitemap');
    if (!$root || !isset($types[$root->localName]) || $root->namespaceURI !== 'http://www.sitemaps.org/schemas/sitemap/0.9') { return 0; }
    $xpath = new DOMXPath($doc);
    $xpath->registerNamespace('sm', $root->namespaceURI);
    $rows = $xpath->query('./sm:' . $types[$root->localName], $root);
    foreach ($rows as $row) {
        $url = trim($xpath->evaluate('string(sm:loc)', $row));
        if (!preg_match('~^https?://[^/\s]+(?:/\S*)?$~iD', $url)) { return 0; }
    }
    return $rows->length;
}

function tk_geo_public_checks(string $html, string $robots, array $schema): array {
    $description = tk_geo_extract_meta_content($html, 'description');
    $length = (int) preg_match_all('/./us', $description);
    $profiles = (int) ($schema['organization_profiles'] ?? 0);
    $faq = tk_geo_radar_has_type($schema, array('FAQPage', 'QAPage'));
    $signal = preg_match('/^\h*Content-Signal\h*:\h*[^\s#]/im', $robots);
    return array(
        array('name' => 'Homepage description', 'status' => $length >= 50 && $length <= 170 ? 'ok' : 'warn',
            'detail' => $length . ' characters. Use 50–170 in GEO Setup > Output or the homepage SEO editor.'),
        array('name' => 'Organization.sameAs', 'status' => $profiles >= 2 ? 'ok' : 'warn',
            'detail' => $profiles . ' distinct profile URLs. Add official profiles in GEO Setup > Output.'),
        array('name' => 'FAQPage / QAPage', 'status' => $faq ? 'ok' : 'warn',
            'detail' => $faq ? 'Found in homepage JSON-LD.' : 'If applicable, add visible questions for the homepage language in GEO Setup > FAQPage.'),
        array('name' => 'Content-Signal', 'status' => $signal ? 'ok' : 'warn',
            'detail' => $signal ? 'Found in robots.txt.' : 'Review your policy in GEO Setup > llms.txt. Check for a physical robots.txt or CDN rules.'),
    );
}

function tk_geo_home_description_start(): void {
    $description = (string) tk_get_option('geo_home_description', '');
    if ($description === '' || !is_front_page() || is_paged() || !tk_geo_public_page()
        || !tk_seo_tools_enabled() || !tk_seo_post_feature_enabled('seo') || !tk_get_option('seo_meta_desc_enabled', 1)) { return; }
    if (is_singular() && trim((string) get_post_meta(get_queried_object_id(), '_tk_seo_meta_description', true)) !== '') { return; }
    tk_seo_metadata_buffer('home', array('description' => $description), (bool) tk_get_option('seo_og_enabled', 1));
}

function tk_geo_home_faq_enabled(): bool {
    return tk_get_option('geo_home_faq', 0) && is_front_page() && !is_paged() && tk_geo_enabled() && tk_geo_public_page();
}

function tk_geo_home_faq_assets(): void {
    if (tk_geo_home_faq_enabled() && tk_geo_current_faq_items()) { tk_geo_enqueue_faq_styles(); }
}

function tk_geo_home_faq(): void {
    if (!empty($GLOBALS['tk_geo_faq_rendered']) || !tk_geo_home_faq_enabled()) { return; }
    echo tk_geo_faq_shortcode();
}

function tk_geo_language_default(array $links): array {
    if (isset($links['x-default']) || !tk_get_option('geo_hreflang_enabled', 0)) { return $links; }
    $default = tk_get_option('geo_default_language', 'id');
    $bases = array();
    foreach ($links as $code => $url) {
        if (is_string($url) && $url !== '') { $bases[strtolower(preg_split('/[-_]/', $code)[0])] = $url; }
    }
    if (isset($bases[$default]) && count(array_unique($bases)) >= 2) { $links['x-default'] = $bases[$default]; }
    return $links;
}

function tk_geo_wpml_default(string $html): string {
    if (!tk_get_option('geo_hreflang_enabled', 0) || !class_exists('DOMDocument')) { return $html; }
    $doc = new DOMDocument();
    if (!$doc->loadHTML('<html><head>' . $html . '</head></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) { return $html; }
    $links = array();
    foreach ($doc->getElementsByTagName('link') as $node) {
        if ($node->hasAttribute('hreflang')) { $links[strtolower($node->getAttribute('hreflang'))] = $node->getAttribute('href'); }
    }
    if (isset($links['x-default'])) { return $html; }
    $links = tk_geo_language_default($links);
    return !empty($links['x-default']) ? $html . '<link rel="alternate" hreflang="x-default" href="' . esc_url($links['x-default']) . '">' . "\n" : $html;
}

function tk_geo_manual_languages(): void {
    if (!tk_get_option('geo_hreflang_enabled', 0) || function_exists('pll_current_language') || defined('ICL_SITEPRESS_VERSION')
        || !tk_geo_public_page() || is_paged()) { return; }
    $path = untrailingslashit(explode('?', (string) $_SERVER['REQUEST_URI'], 2)[0]);
    foreach ((array) tk_get_option('geo_language_pairs', array()) as $pair) {
        $links = array('id' => home_url($pair[0]), 'en' => home_url($pair[1]));
        foreach ($links as $url) {
            if ($path !== untrailingslashit((string) wp_parse_url($url, PHP_URL_PATH))) { continue; }
            foreach (tk_geo_language_default($links) as $code => $href) {
                echo '<link rel="alternate" hreflang="' . esc_attr($code) . '" href="' . esc_url($href) . '">' . "\n";
            }
            return;
        }
    }
}

/** A manual list is optional. Refuse partial or conflicting translation pairs. */
function tk_geo_public_settings(array $input): array {
    $settings = array();
    foreach (array('geo_markdown_enabled', 'geo_content_signal_enabled', 'geo_home_faq', 'geo_hreflang_enabled') as $key) {
        $settings[$key] = !empty($input[$key]) ? 1 : 0;
    }
    $settings['geo_default_language'] = ($input['geo_default_language'] ?? '') === 'en' ? 'en' : 'id';
    $settings['geo_home_description'] = sanitize_text_field((string) ($input['geo_home_description'] ?? ''));
    if ($settings['geo_home_description'] !== '' && !preg_match('/^.{50,170}$/usD', $settings['geo_home_description'])) {
        throw new InvalidArgumentException('Use 50–170 characters for the homepage description or leave it blank.');
    }
    $profiles = array();
    foreach (preg_split('/\R/', (string) ($input['geo_official_profiles'] ?? '')) as $line) {
        $line = trim($line);
        if ($line === '') { continue; }
        $parts = wp_parse_url($line);
        if (!is_array($parts) || empty($parts['host']) || strtolower($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['pass']) || preg_match('/[\s<>"]/', $line) || !esc_url_raw($line)) {
            throw new InvalidArgumentException('Enter one complete HTTPS profile URL per line.');
        }
        $profiles[] = esc_url_raw($line);
    }
    $settings['geo_official_profiles'] = array_values(array_unique($profiles));
    $settings['geo_language_pairs'] = array();
    $seen = array();
    foreach (preg_split('/\R/', (string) ($input['geo_language_pairs'] ?? '')) as $line) {
        if (trim($line) === '') { continue; }
        $pair = array_map('trim', explode('|', $line));
        if (count($pair) !== 2) { throw new InvalidArgumentException('Enter each translation pair as /id/path/ | /en/path/.'); }
        foreach ($pair as $path) {
            $key = untrailingslashit($path);
            if (!preg_match('~^/(?!/)[^\s?#<>|\\\\]*$~uD', $path) || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $path) || isset($seen[$key])) {
                throw new InvalidArgumentException('Use unique site-relative translation paths without query strings or fragments.');
            }
            $seen[$key] = true;
        }
        $settings['geo_language_pairs'][] = $pair;
    }
    return $settings;
}
