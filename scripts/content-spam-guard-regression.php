<?php
// Content Spam Guard: scoring (promotional keywords hold, crackdown news does not), hidden links, external links,
// the publish filter holding to Pending, approval surviving re-saves but not new signals, and origin/hold records.
$GLOBALS['post_meta'] = array();
$GLOBALS['posts'] = array();
function wp_strip_all_tags($text) { return trim(strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\1>@si', '', (string) $text))); }
function is_post_type_viewable($type) { return in_array($type, array('post', 'page'), true); }
function get_post_meta($id, $key, $single = false) { return $GLOBALS['post_meta'][$id][$key] ?? ''; }
function update_post_meta($id, $key, $value) { $GLOBALS['post_meta'][$id][$key] = $value; return true; }
function get_post($id) { return $GLOBALS['posts'][$id] ?? null; }
function wp_slash($value) { return $value; }
// Stand-in for kses: removes event handlers and javascript: URLs, as wp_kses_post does.
function wp_kses_post($html) { return preg_replace(array('/\son[a-z]+\s*=\s*"[^"]*"/i', '/href="javascript:[^"]*"/i'), array('', 'href=""'), $html); }
function get_userdata($id) { return $id === 1 ? (object) array('ID' => 1, 'user_login' => 'admin') : false; }
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/content-spam-guard.php';

function analyze(string $title, string $content = '', string $slug = ''): array { return tk_content_spam_analyze($title, $content, $slug); }

check(analyze('Link Slot Gacor Hari Ini Maxwin')['spam'], 'Promotional title was not flagged');
check(analyze('Berita', '', 'daftar-slot88-terbaru')['spam'], 'Keyword in slug was not flagged');
check(!analyze('Polisi Tangkap Bandar Togel dan Pemain Judi Online di Bandar Lampung', '<p>Situs judi online diblokir.</p>')['spam'], 'Crackdown news was flagged');
check(!analyze('Harga slotted spoon', '<p>Product review.</p>')['spam'], 'Keyword matched inside a longer word');
$one = analyze('Resep', '<p>Coba viagra</p>');
check(!$one['spam'] && $one['signals'] === array('content:viagra'), 'One content keyword alone must only score 2');
check(analyze('Resep', '<p>slot gacor dan rtp live serta maxwin</p>')['spam'], 'Three content keywords were not flagged');
$hidden = analyze('Tentang kami', '<p>Halo</p><div style="display:none"><a href="https://spam.example/">x</a></div>');
check($hidden['spam'] && in_array('hidden_links', $hidden['signals'], true), 'Hidden link block was not flagged');
check(!analyze('Tentang kami', '<div style="display:none">menu</div><a href="/x">x</a>')['spam'], 'Hidden block without a link was flagged');
$links = str_repeat('<a href="https://other.example/a">a</a>', 10) . str_repeat('<a href="https://www.site.example/b">b</a>', 20);
check(analyze('Daftar', $links)['signals'] === array('many_external_links'), 'External links were miscounted');
check(analyze('Daftar', str_repeat('<a href="https://site.example/b">b</a>', 30))['signals'] === array(), 'Own-domain links counted as external');

$GLOBALS['wp_stub']['options']['tk_options'] = array('content_spam_keywords' => "Kata Rahasia\n\n");
tk_options_cache_invalidate();
check(tk_content_spam_keywords() === array('kata rahasia'), 'Custom keywords were not normalized');
check(analyze('Ada kata rahasia di sini')['spam'], 'Custom keyword was not used');
$GLOBALS['wp_stub']['options']['tk_options'] = array();
tk_options_cache_invalidate();

$spam = array('post_status' => 'publish', 'post_type' => 'post', 'post_title' => 'Slot Gacor Maxwin', 'post_content' => '<p>daftar</p>', 'post_name' => 'slot-gacor', 'post_excerpt' => '', 'post_author' => 1);
$held = tk_content_spam_guard_filter($spam, array('ID' => 0));
check($held['post_status'] === 'pending' && !empty($GLOBALS['tk_content_spam_held']), 'Spam publish was not held');
unset($GLOBALS['tk_content_spam_held']);
check(tk_content_spam_guard_filter(array('post_status' => 'draft') + $spam, array())['post_status'] === 'draft', 'Drafts must not be touched');
check(tk_content_spam_guard_filter(array('post_type' => 'nav_menu_item') + $spam, array())['post_status'] === 'publish', 'Non-public types must not be touched');
$clean = array('post_title' => 'Rapat warga', 'post_name' => 'rapat-warga', 'post_content' => '<p>Agenda</p>') + $spam;
check(tk_content_spam_guard_filter($clean, array())['post_status'] === 'publish', 'Clean post was held');
check(tk_content_spam_guard_filter(array('post_author' => 4242) + $clean, array())['post_status'] === 'draft', 'Clean post by a missing author was not sent to Draft');
check($GLOBALS['tk_content_spam_held']['signals'] === array('unknown_author'), 'Missing author signal not recorded');
unset($GLOBALS['tk_content_spam_held']);
check(tk_content_spam_guard_filter(array('post_author' => 0) + $clean, array())['post_status'] === 'draft', 'Clean post with author 0 was not sent to Draft');
unset($GLOBALS['tk_content_spam_held']);
check(!in_array('unknown_author', analyze('Rapat warga')['signals'], true), 'Author must only be checked when given');
check(empty($GLOBALS['tk_content_spam_original']), 'Clean injected content must not be rewritten');

// Injected post with code: Draft, executable code removed, text and original kept.
$code = '<p>Halo</p><script>document.location="https://evil.example"</script><iframe src="https://evil.example"></iframe><?php system($_GET[1]); ?><a href="javascript:alert(1)" onclick="x()">klik</a>';
$injected = tk_content_spam_guard_filter(array('post_author' => 4242, 'post_title' => 'Info <script>alert(1)</script>', 'post_content' => $code) + $clean, array());
check($injected['post_status'] === 'draft', 'Injected post with code was not sent to Draft');
check(in_array('script_code', $GLOBALS['tk_content_spam_held']['signals'], true), 'Script signal missing');
foreach (array('<script', '<iframe', '<?php', 'system(', 'onclick', 'javascript:') as $needle) {
    check(stripos($injected['post_content'] . $injected['post_title'], $needle) === false, 'Code left in injected post: ' . $needle);
}
check(strpos($injected['post_content'], '<p>Halo</p>') !== false && strpos($injected['post_content'], 'klik') !== false, 'Readable text was removed');
check($GLOBALS['tk_content_spam_original']['content'] === $code, 'Original content was not kept as evidence');
$GLOBALS['posts'][11] = (object) array('ID' => 11, 'post_type' => 'post', 'post_title' => 'Info', 'post_author' => 4242);
tk_content_spam_guard_after_insert(11, $GLOBALS['posts'][11], false);
check($GLOBALS['post_meta'][11]['_tk_content_spam_original']['content'] === $code, 'Original was not saved on the post');
check($GLOBALS['post_meta'][11]['_tk_content_spam_hold']['status'] === 'draft' && $GLOBALS['post_meta'][11]['_tk_content_spam_hold']['cleaned'], 'Hold record misses draft/cleaned');
check(empty($GLOBALS['tk_content_spam_original']), 'Original must be consumed after insert');

// A real author's embed is reported, never stripped.
$embed = '<blockquote class="twitter-tweet">t</blockquote><script async src="https://platform.twitter.com/widgets.js"></script>';
check(tk_content_spam_guard_filter(array('post_content' => $embed) + $clean, array())['post_content'] === $embed, 'A real author\'s embed was changed');

// SQL is reported; ordinary prose is not.
check(in_array('sql_payload', analyze('x', "<p>1' UNION SELECT user_pass FROM wp_users</p>")['signals'], true), 'UNION SELECT not reported');
check(in_array('sql_payload', analyze('x', 'DROP TABLE wp_posts;')['signals'], true), 'DROP TABLE not reported');
check(!in_array('sql_payload', analyze('Pilih', '<p>Please select one from the list and insert into the box.</p>')['signals'], true), 'Prose reported as SQL');

$result = tk_content_spam_analyze($spam['post_title'], $spam['post_content'], $spam['post_name'], '', 1);
$GLOBALS['post_meta'][7]['_tk_content_spam_approved'] = tk_content_spam_signature($result['signals']);
check(tk_content_spam_guard_filter($spam, array('ID' => 7))['post_status'] === 'publish', 'Approved post was held again');
check(tk_content_spam_guard_filter(array('post_content' => '<p>bocoran rtp</p>') + $spam, array('ID' => 7))['post_status'] === 'pending', 'Approval must not cover new signals');
unset($GLOBALS['tk_content_spam_held']);

$GLOBALS['posts'][9] = (object) array('ID' => 9, 'post_type' => 'post', 'post_title' => 'Slot Gacor', 'post_author' => 0);
$GLOBALS['tk_content_spam_held'] = $result;
wp_stub_request(array('REQUEST_URI' => '/wp-content/uploads/x.php', 'REMOTE_ADDR' => '203.0.113.7'));
tk_content_spam_guard_after_insert(9, $GLOBALS['posts'][9], false);
$origin = $GLOBALS['post_meta'][9]['_tk_content_spam_origin'];
check($origin['channel'] === 'frontend' && $origin['uri'] === '/wp-content/uploads/x.php', 'Origin was not recorded');
check($GLOBALS['post_meta'][9]['_tk_content_spam_hold']['source'] === 'publish blocked' && empty($GLOBALS['tk_content_spam_held']), 'Hold was not recorded');
tk_content_spam_guard_after_insert(9, $GLOBALS['posts'][9], true);
check($GLOBALS['post_meta'][9]['_tk_content_spam_origin'] === $origin, 'An update overwrote the creation origin');

wp_stub_done('PASS: content spam scoring, missing-author Draft with code removal, script/SQL reporting, publish hold, approval signature, origin and hold records');
