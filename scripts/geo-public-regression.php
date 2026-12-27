<?php
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__ . '/seo-content-fixture.php';
require dirname(__DIR__) . '/includes/geo.php';
require dirname(__DIR__) . '/includes/cache.php';
require dirname(__DIR__) . '/includes/geo-markdown.php';
function untrailingslashit($path) { return rtrim($path, '/'); }
function is_404() { return false; }
function is_search() { return false; }
function is_paged() { return false; }
function get_queried_object() { return get_post(); }
function sanitize_email($email) { return $email; }
function is_email($email) { return false; }
function has_filter($name) { return false; }
function wp_get_document_title() { return 'About'; }
function esc_xml($s) { return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8'); }
function tk_asset_version($name) { return 'test'; }
function wp_enqueue_style(...$args) {}
function wpautop($s) { return '<p>' . $s . '</p>'; }
define('TK_URL', 'https://brandkraft.id/plugin/');
$checks = 0;
function check_public($condition, $why) {
    if (!$condition) { throw new RuntimeException($why); }
    $GLOBALS['checks']++;
}

$_SERVER['REQUEST_METHOD'] = 'GET';
$options += tk_geo_public_settings(array(
    'geo_hreflang_enabled' => 1, 'geo_content_signal_enabled' => 1, 'geo_home_faq' => 1,
    'geo_language_pairs' => '/tentang/ | /en/about/',
    'geo_home_description' => 'Panduan informasi dan kegiatan akademik dari program studi kami.',
    'geo_official_profiles' => "https://github.com/sample\nhttps://x.com/sample\nhttps://github.com/sample",
));
$options['blog_public'] = $options['geo_enabled'] = $options['geo_faq_enabled'] = 1;
$options['geo_faq_items'] = array(array('question' => 'Kapan dibuka?', 'answer' => 'Setiap Senin.'));
$post->post_status = 'publish';
$post->post_password = '';
$theme_options['themes_linkedin'] = 'https://linkedin.com/company/sample';
check_public(count(tk_seo_organization_data()['same_as']) === 3, 'Profile merge / deduplication');
check_public(count(tk_geo_generate_custom_jsonld()['@graph'][1]['sameAs']) === 2, 'Profiles missing from JSON-LD draft');
foreach (array(array('geo_official_profiles' => 'javascript:void(0)'), array('geo_language_pairs' => '/same/ | /same'),
    array('geo_home_description' => 'Too short'), array('geo_home_description' => str_repeat('a', 171))) as $bad) {
    try { tk_geo_public_settings($bad); throw new RuntimeException('Invalid field accepted'); }
    catch (InvalidArgumentException $expected) { $checks++; }
}
$robots = tk_geo_robots("User-agent: *\nDisallow: /private/\n", true);
check_public(strpos($robots, 'Content-Signal: search=yes, ai-input=yes, ai-train=no') !== false && strpos($robots, 'Disallow: /private/') !== false, 'robots policy');
check_public(strpos($robots, 'Sitemap: https://brandkraft.id/sitemap.xml') !== false && tk_geo_robots($robots, true) === $robots, 'Sitemap or duplicate directive');
check_public(tk_geo_robots('private', false) === 'private', 'Private robots modified');
$prior = tk_geo_robots("User-agent: *\nContent-Signal: ai-input=no\n", true);
check_public(substr_count($prior, 'Content-Signal:') === 1 && strpos($prior, 'ai-input=no') !== false, 'Existing policy overwritten');
$xml = tk_seo_build_sitemap_xml(array(array('loc' => 'https://brandkraft.id/?a=1&b=2', 'image' => 'https://brandkraft.id/image?a&b')));
$doc = new DOMDocument();
check_public($doc->loadXML($xml, LIBXML_NONET) && $doc->getElementsByTagName('loc')->item(0)->textContent === 'https://brandkraft.id/?a=1&b=2', 'Invalid XML');
foreach (array('/tentang/', '/en/about/', '/other/') as $path) {
    $_SERVER['REQUEST_URI'] = $path;
    ob_start(); tk_geo_manual_languages(); $tags = ob_get_clean();
    check_public($path === '/other/' ? $tags === '' : substr_count($tags, 'hreflang=') === 3 && strpos($tags, 'hreflang="x-default" href="https://brandkraft.id/tentang/"') !== false, 'Reciprocal links');
}
$tags = '<link rel="alternate" hreflang="id-ID" href="https://brandkraft.id/"><link rel="alternate" hreflang="en" href="https://brandkraft.id/en/">';
check_public(substr_count(tk_geo_wpml_default(tk_geo_wpml_default($tags)), 'x-default') === 1, 'WPML duplication');
check_public(tk_geo_language_default(array('id' => '/id/')) === array('id' => '/id/'), 'Invented translation');
$post->post_password = 'protected';
check_public(!tk_geo_public_page(), 'Protected post eligibility');
$post->post_password = '';
$state['front'] = true;
ob_start();
tk_geo_home_description_start();
echo '<html><head><meta name="description" content="Short"></head><body></body></html>';
ob_end_flush();
$rendered = ob_get_clean();
check_public(substr_count($rendered, 'name="description"') === 1 && strpos($rendered, $options['geo_home_description']) !== false, 'Homepage description missing or duplicated');
ob_start(); tk_geo_home_faq(); tk_geo_home_faq(); $faq = ob_get_clean();
check_public(substr_count($faq, '<details') === 1, 'Homepage FAQ duplication');
check_public(strpos($faq, 'Setiap Senin.') !== false && tk_geo_build_faq_schema()['mainEntity'][0]['acceptedAnswer']['text'] === 'Setiap Senin.', 'FAQ parity');
$md = tk_geo_markdown_document('<html><head><title>Example</title></head><body><main><p>Welcome <a href="/about/">here</a>.</p><script>secret()</script><form>private</form></main>' . $faq . '</body></html>');
check_public(strpos($md, '# Example') === 0 && strpos($md, '[here](/about/)') !== false && strpos($md, 'Setiap Senin.') !== false && !preg_match('/secret|private/', $md), 'Markdown content');
echo "PASS: $checks public GEO checks\n";
