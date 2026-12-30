<?php
// Static fixtures only. No JavaScript, live WordPress, or external requests.
if (PHP_SAPI !== 'cli') { exit; }
define('ABSPATH', __DIR__ . '/');
function home_url($path) { return 'https://site.example' . $path; }
require dirname(__DIR__) . '/includes/cache-security.php';

$checks = 0;
function check_inspection(string $body, ?array $expected): void {
    $result = tk_page_cache_inspect('<html><body>' . $body . '</body></html>');
    if ($result !== $expected) { throw new RuntimeException('Unexpected cache decision: ' . json_encode([$expected, $result])); }
    $GLOBALS['checks']++;
}
check_inspection('<a href="javascript:void(0)">Menu</a><script src="https://www.googletagmanager.com/gtag/js?id=G-ABC"></script>', null);
check_inspection('<script type="application/ld+json">{"description":"eval(location.hash)"}</script>', null);
check_inspection('<script>window.siteReady = true;</script><a href="/news/">News</a>', null);
$emoji_settings = '<script id="wp-emoji-settings" type="application/json">{"source":{"concatemoji":"https://site.example/wp-includes/js/wp-emoji-release.min.js"}}</script>';
check_inspection($emoji_settings . '<script type="module">const key="wpEmojiSettingsSupports"; fetch("/test?data="+document.cookie);</script>', ['injection', 'cookie_outbound']);
// Optional local replay against a WordPress installation. Never execute the supplied JavaScript.
if (getenv('TK_WP_EMOJI_LOADER')) {
    $loader = trim(file_get_contents(getenv('TK_WP_EMOJI_LOADER')));
    $loader = preg_replace('~^/\\*![^*]*\\*/\\s*~', '', $loader);
    $module = '<script type="module">' . $loader . '</script>';
    check_inspection($emoji_settings . $module, null);
    // Embed pages keep the generated banner and add a sourceURL comment.
    $wrap = function (string $js, string $after = '') { return '<script type="module">' . "\n/*! This file is auto-generated */\n" . $js . "\n//# sourceURL=https://site.example/wp-includes/js/wp-emoji-loader.min.js" . $after . "\n</script>"; };
    check_inspection($emoji_settings . $wrap($loader), null);
    foreach (array($wrap($loader . 'fetch("/x?"+document.cookie);'), $wrap($loader, "\nfetch('/x?'+document.cookie);"), $wrap($loader, "\u{2028}fetch('/x?'+document.cookie);")) as $modified) {
        check_inspection($emoji_settings . $modified, ['injection', 'cookie_outbound']);
    }
    foreach (array($emoji_settings . $emoji_settings, '', str_replace('site.example', 'other.invalid', $emoji_settings)) as $invalid) {
        check_inspection($invalid . $module, ['injection', 'cookie_outbound']);
    }
    check_inspection($emoji_settings . $module . '<script>fetch("/test?data="+document.cookie);</script>', ['injection', 'cookie_outbound']);
}
check_inspection('<img src="data:image/svg+xml,%3Csvg%2F%3E" alt="">', null);
check_inspection('<iframe src="data:image/svg+xml,%3Csvg%2F%3E"></iframe>', ['injection', 'active_data_url']);
check_inspection('<a href="javascript:void(0);showPanel()">Link</a>', ['injection', 'executable_url']);
check_inspection('<script>eval(location.hash)</script>', ['injection', 'dynamic_execution']);
check_inspection('<script>eval(atob("IA=="))</script>', ['injection', 'encoded_execution']);
check_inspection('<a hidden href="https://outside.invalid/">Hidden link</a>', ['injection', 'hidden_external_link']);
check_inspection('<iframe srcdoc="&lt;script&gt;eval(location.hash)&lt;/script&gt;"></iframe>', ['injection', 'dynamic_execution']);
check_inspection('<form action="https://outside.invalid/"><input type="password"></form>', ['injection', 'external_form']);
check_inspection(str_repeat('x', TK_HTML_Injection_Engine::MAX_BYTES), ['incomplete', 'size_limit']);
check_inspection(str_repeat('<br>', 15001), ['incomplete', 'scan_limit']);
echo "PASS: $checks cache security decisions\n";
