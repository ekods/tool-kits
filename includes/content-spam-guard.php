<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Content Spam Guard: holds posts that look like injected gambling/pharma spam in "pending" instead of publishing them,
 * records how each new post was created, and re-checks recent posts hourly to catch rows written straight to the database.
 * Loaded on every request because spam arrives through REST, XML-RPC, cron and front-end backdoors, not only wp-admin.
 */

const TK_CONTENT_SPAM_THRESHOLD = 5;

function tk_content_spam_guard_init(): void {
    if (!(int) tk_get_option('content_spam_guard_enabled', 1)) {
        return;
    }
    add_filter('wp_insert_post_data', 'tk_content_spam_guard_filter', 99, 2);
    add_action('wp_insert_post', 'tk_content_spam_guard_after_insert', 10, 3);
    add_action('tk_content_spam_cron', 'tk_content_spam_cron_run');
    add_action('init', 'tk_content_spam_schedule_cron');
}

function tk_content_spam_schedule_cron(): void {
    if (!wp_next_scheduled('tk_content_spam_cron')) {
        wp_schedule_event(time() + 300, 'hourly', 'tk_content_spam_cron');
    }
}

/** Promotional phrases only: news about gambling crackdowns ("judi online", "bandar togel") must not be held. */
function tk_content_spam_default_keywords(): string {
    return implode("\n", array(
        'slot gacor', 'gacor hari ini', 'link slot', 'agen slot', 'daftar slot', 'slot88', 'slot demo', 'maxwin',
        'rtp live', 'bocoran rtp', 'scatter hitam', 'mahjong ways', 'pragmatic play', 'toto macau', 'situs toto',
        'prediksi togel', 'bandar togel terpercaya', 'slot online terpercaya', 'judi online terpercaya',
        'casino online terpercaya', 'sbobet', 'link alternatif', 'deposit pulsa', 'depo 10k', 'viagra', 'cialis',
    ));
}

function tk_content_spam_keywords(): array {
    $raw = (string) tk_get_option('content_spam_keywords', tk_content_spam_default_keywords());
    $keywords = array();
    foreach (preg_split('/\R/', $raw) as $line) {
        $line = strtolower(trim($line));
        if ($line !== '') { $keywords[$line] = true; }
    }
    return array_keys($keywords);
}

/**
 * Scores one post. Signals are stable identifiers (no counts) so an approval survives edits that add no new signal.
 * Pass $author_id (0 included) to also flag an author account that does not exist: injected posts often carry one.
 */
function tk_content_spam_analyze(string $title, string $content, string $slug = '', string $excerpt = '', ?int $author_id = null): array {
    $content = substr($content, 0, 300000);
    $head = $title . ' ' . str_replace('-', ' ', rawurldecode($slug));
    $body = wp_strip_all_tags($content . ' ' . $excerpt);
    $score = 0;
    $signals = array();
    foreach (tk_content_spam_keywords() as $keyword) {
        $pattern = '/(?<![\p{L}\p{N}])' . preg_quote($keyword, '/') . '(?![\p{L}\p{N}])/iu';
        if (preg_match($pattern, $head)) {
            $signals[] = 'title:' . $keyword;
            $score += 5;
        } elseif (preg_match($pattern, $body)) {
            $signals[] = 'content:' . $keyword;
            $score += 2;
        }
    }
    if (tk_content_spam_has_hidden_links($content)) {
        $signals[] = 'hidden_links';
        $score += 5;
    }
    if (tk_content_spam_external_link_count($content) >= 10) {
        $signals[] = 'many_external_links';
        $score += 2;
    }
    // Reported, not scored: editors embed legitimate scripts (Twitter, Instagram) and write about SQL.
    if (tk_content_spam_has_code($title . ' ' . $content . ' ' . $excerpt)) {
        $signals[] = 'script_code';
    }
    if (tk_content_spam_has_sql($title . ' ' . $content . ' ' . $excerpt)) {
        $signals[] = 'sql_payload';
    }
    if ($author_id !== null && !get_userdata($author_id)) {
        $signals[] = 'unknown_author';
        $score += 5;
    }
    sort($signals);
    return array('score' => $score, 'signals' => $signals, 'spam' => $score >= TK_CONTENT_SPAM_THRESHOLD);
}

/** A link inside an element hidden with inline CSS, looked for up to that element's first closing tag. */
function tk_content_spam_has_hidden_links(string $content): bool {
    $hidden = '/<(div|span|p|section)\b[^>]*style\s*=\s*["\'][^"\']*(?:display\s*:\s*none|visibility\s*:\s*hidden|font-size\s*:\s*0(?:px)?\s*(?:;|["\'])|(?:left|top)\s*:\s*-\d{3,}px)[^>]*>/i';
    if (!preg_match_all($hidden, $content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
        return false;
    }
    foreach ($matches as $match) {
        $inner = substr($content, $match[0][1] + strlen($match[0][0]), 5000);
        $close = stripos($inner, '</' . $match[1][0] . '>');
        if (preg_match('/<a\s/i', $close === false ? $inner : substr($inner, 0, $close))) {
            return true;
        }
    }
    return false;
}

function tk_content_spam_has_code(string $html): bool {
    return (bool) preg_match('/<\s*(?:script|iframe|object|embed)\b|<\?(?:php|=)|<[a-z][^>]*\son[a-z]+\s*=|(?:href|src|action)\s*=\s*["\']?\s*(?:javascript|vbscript|data:text\/html)/i', $html);
}

function tk_content_spam_has_sql(string $text): bool {
    return (bool) preg_match('/\bunion\s+(?:all\s+)?select\b|\binsert\s+into\s+`?\w+`?\s*(?:\(|values\b|select\b)|\bdelete\s+from\s+`?\w+`?\s+where\b|\bdrop\s+(?:table|database)\b|\btruncate\s+table\b|\binformation_schema\b|\b(?:sleep|benchmark)\s*\(\s*\d|\bor\s+1\s*=\s*1\b/i', $text);
}

/**
 * For posts by an account that does not exist: drop executable markup (script/iframe blocks, PHP tags, event
 * handlers, javascript: URLs) and keep the readable text. Returns the cleaned, unslashed fields.
 */
function tk_content_spam_clean_fields(string $title, string $content, string $excerpt): array {
    $strip = static function (string $html): string {
        $html = (string) preg_replace('@<(script|style|iframe|object|embed|noscript)\b[^>]*>.*?</\1\s*>@is', '', $html);
        $html = (string) preg_replace('/<\?(?:php|=).*?(?:\?>|$)/is', '', $html);
        return wp_kses_post($html);
    };
    return array('title' => wp_strip_all_tags($title), 'content' => $strip($content), 'excerpt' => $strip($excerpt));
}

/** Posts injected under a missing account go to Draft; other spam waits in Pending for review. */
function tk_content_spam_hold_status(array $result): string {
    return in_array('unknown_author', $result['signals'], true) ? 'draft' : 'pending';
}

function tk_content_spam_external_link_count(string $content): int {
    if (!preg_match_all('/<a\s[^>]*href\s*=\s*["\']https?:\/\/([^\/"\'?#:]+)/i', $content, $matches)) {
        return 0;
    }
    $own = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
    $own = preg_replace('/^www\./', '', $own);
    $count = 0;
    foreach ($matches[1] as $host) {
        if (preg_replace('/^www\./', '', strtolower($host)) !== $own) { $count++; }
    }
    return $count;
}

function tk_content_spam_analyze_post($post): array {
    $origin = get_post_meta((int) $post->ID, '_tk_content_spam_origin', true);
    $channel = is_array($origin) ? (string) ($origin['channel'] ?? '') : '';
    return tk_content_spam_analyze((string) $post->post_title, (string) $post->post_content, (string) $post->post_name, (string) $post->post_excerpt, tk_content_spam_author_to_check((int) $post->post_author, $channel));
}

/**
 * WP-CLI without --user and cron importers create posts with author 0; that is not an injected account.
 * Returns null to skip the unknown-author check.
 */
function tk_content_spam_author_to_check(int $author_id, string $channel): ?int {
    if ($author_id === 0 && in_array($channel, array('wp-cli', 'cron'), true)) {
        return null;
    }
    return $author_id;
}

function tk_content_spam_signature(array $signals): string {
    return md5(implode('|', $signals));
}

function tk_content_spam_signal_label(string $signal): string {
    if (strpos($signal, 'title:') === 0) { return 'Keyword in title/slug: "' . substr($signal, 6) . '"'; }
    if (strpos($signal, 'content:') === 0) { return 'Keyword in content: "' . substr($signal, 8) . '"'; }
    $labels = array(
        'hidden_links' => 'Links inside hidden markup (display:none / off-screen)',
        'many_external_links' => '10+ links to other domains',
        'unknown_author' => 'Author account does not exist',
        'no_origin' => 'Created without passing through WordPress (direct database write or backdoor)',
        'script_code' => 'Contains script, iframe, event handler or PHP code',
        'sql_payload' => 'Contains SQL statements (UNION SELECT, DROP TABLE, ...)',
    );
    return $labels[$signal] ?? $signal;
}

function tk_content_spam_post_type_checked(string $post_type): bool {
    return $post_type !== 'attachment' && is_post_type_viewable($post_type);
}

function tk_content_spam_is_approved(int $post_id, array $result): bool {
    return $post_id > 0 && get_post_meta($post_id, '_tk_content_spam_approved', true) === tk_content_spam_signature($result['signals']);
}

function tk_content_spam_guard_filter($data, $postarr) {
    if (!is_array($data) || !in_array($data['post_status'] ?? '', array('publish', 'future'), true) || !tk_content_spam_post_type_checked((string) ($data['post_type'] ?? ''))) {
        return $data;
    }
    $result = tk_content_spam_analyze(
        wp_unslash((string) ($data['post_title'] ?? '')),
        wp_unslash((string) ($data['post_content'] ?? '')),
        (string) ($data['post_name'] ?? ''),
        wp_unslash((string) ($data['post_excerpt'] ?? '')),
        tk_content_spam_author_to_check((int) ($data['post_author'] ?? 0), tk_content_spam_channel())
    );
    if (!$result['spam'] || tk_content_spam_is_approved((int) ($postarr['ID'] ?? 0), $result)) {
        return $data;
    }
    $data['post_status'] = tk_content_spam_hold_status($result);
    $GLOBALS['tk_content_spam_held'] = $result;
    if ($data['post_status'] === 'draft') {
        $original = array('title' => wp_unslash((string) ($data['post_title'] ?? '')), 'content' => wp_unslash((string) ($data['post_content'] ?? '')), 'excerpt' => wp_unslash((string) ($data['post_excerpt'] ?? '')));
        $clean = tk_content_spam_clean_fields($original['title'], $original['content'], $original['excerpt']);
        if ($clean !== $original) {
            $data['post_title'] = wp_slash($clean['title']);
            $data['post_content'] = wp_slash($clean['content']);
            $data['post_excerpt'] = wp_slash($clean['excerpt']);
            $GLOBALS['tk_content_spam_original'] = $original;
        }
    }
    return $data;
}

function tk_content_spam_guard_after_insert($post_id, $post, $update): void {
    if (!$post || !tk_content_spam_post_type_checked((string) $post->post_type)) {
        return;
    }
    if (!$update) {
        update_post_meta((int) $post_id, '_tk_content_spam_origin', tk_content_spam_origin());
    }
    if (!empty($GLOBALS['tk_content_spam_held'])) {
        $result = $GLOBALS['tk_content_spam_held'];
        $original = $GLOBALS['tk_content_spam_original'] ?? null;
        unset($GLOBALS['tk_content_spam_held'], $GLOBALS['tk_content_spam_original']);
        tk_content_spam_record_hold((int) $post_id, $result, 'publish blocked', $original);
    }
}

function tk_content_spam_channel(): string {
    if (defined('WP_CLI') && WP_CLI) { return 'wp-cli'; }
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) { return 'xml-rpc'; }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return did_action('application_password_did_authenticate') ? 'rest-api (application password)' : 'rest-api';
    }
    if (wp_doing_cron()) { return 'cron'; }
    if (wp_doing_ajax()) { return 'admin-ajax'; }
    if (is_admin()) { return 'wp-admin'; }
    return 'frontend';
}

function tk_content_spam_origin(): array {
    $uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash((string) $_SERVER['REQUEST_URI'])) : '';
    return array(
        'channel' => tk_content_spam_channel(),
        'user_id' => get_current_user_id(),
        'ip' => tk_get_ip(),
        'uri' => substr($uri, 0, 200),
        'time' => time(),
    );
}

/** $original: the fields as submitted, kept as evidence when executable code was removed from them. */
function tk_content_spam_record_hold(int $post_id, array $result, string $source, ?array $original = null): void {
    $hold = array('time' => time(), 'source' => $source, 'status' => tk_content_spam_hold_status($result), 'score' => $result['score'], 'signals' => $result['signals'], 'cleaned' => $original !== null, 'by' => tk_content_spam_origin());
    update_post_meta($post_id, '_tk_content_spam_hold', $hold);
    if ($original !== null) {
        update_post_meta($post_id, '_tk_content_spam_original', wp_slash($original));
    }
    if ($source !== 'manual') {
        tk_content_spam_alert($post_id, $hold);
    }
}

/** At most five alerts per ten minutes: a bot creating hundreds of posts must not flood the inbox. */
function tk_content_spam_alert(int $post_id, array $hold): void {
    if (!function_exists('tk_security_alert_send')) {
        return;
    }
    $sent = (int) get_transient('tk_content_spam_alerts');
    if ($sent >= 5) {
        return;
    }
    set_transient('tk_content_spam_alerts', $sent + 1, 10 * MINUTE_IN_SECONDS);

    $post = get_post($post_id);
    $author = $post ? get_userdata((int) $post->post_author) : false;
    $actor = $hold['by']['user_id'] ? get_userdata((int) $hold['by']['user_id']) : false;
    $message = 'A post that looks like spam was held as ' . ucfirst((string) ($hold['status'] ?? 'pending')) . " instead of being published.\n";
    if (!empty($hold['cleaned'])) {
        $message .= "Executable code (scripts, iframes, event handlers, PHP tags) was removed from it; the original is saved on the post.\n";
    }
    $message .= "\n";
    $message .= 'Title: ' . ($post ? $post->post_title : '#' . $post_id) . "\n";
    $message .= 'Post ID: ' . $post_id . "\n";
    $message .= 'Author: ' . ($author ? $author->user_login . ' (ID: ' . (int) $author->ID . ')' : 'unknown (ID: ' . ($post ? (int) $post->post_author : 0) . ')') . "\n";
    $message .= 'Detected by: ' . $hold['source'] . "\n";
    $message .= 'Request: ' . $hold['by']['channel'] . ', user ' . ($actor ? $actor->user_login : 'none') . ', IP ' . ($hold['by']['ip'] !== '' ? $hold['by']['ip'] : 'unknown') . "\n";
    $message .= "Signals:\n";
    foreach ($hold['signals'] as $signal) {
        $message .= '- ' . tk_content_spam_signal_label($signal) . "\n";
    }
    $message .= "\nReview: " . admin_url('admin.php?page=tool-kits-content-spam') . "\n";
    $message .= 'Site: ' . home_url('/') . "\n";
    tk_security_alert_send('Tool Kits: Suspicious post held for review', $message);
}

/** Posts written straight to the database never fire wp_insert_post_data; this hourly pass catches them. */
function tk_content_spam_cron_run(): void {
    global $wpdb;
    add_option('tk_content_spam_since', time(), '', false);
    $now = time();
    $since = (int) get_option('tk_content_spam_cron_last', 0);
    $since = $since > 0 ? $since - 5 * MINUTE_IN_SECONDS : $now - DAY_IN_SECONDS;
    $last_id = get_option('tk_content_spam_cron_last_id', null);
    if ($last_id === null) {
        // First run: start after the newest post so older content is not re-judged; the last day is still covered by post_modified_gmt.
        $last_id = (int) $wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}");
    }
    $last_id = (int) $last_id;
    $ids = $wpdb->get_col($wpdb->prepare(
        "SELECT ID FROM {$wpdb->posts} WHERE post_status IN ('publish','future') AND (ID > %d OR post_modified_gmt >= %s) ORDER BY ID DESC LIMIT 500",
        $last_id,
        gmdate('Y-m-d H:i:s', $since)
    ));
    $max_id = $last_id;
    foreach ((array) $ids as $id) {
        $max_id = max($max_id, (int) $id);
        $post = get_post((int) $id);
        if (!$post || !tk_content_spam_post_type_checked((string) $post->post_type)) { continue; }
        $result = tk_content_spam_analyze_post($post);
        if (!$result['spam'] || tk_content_spam_is_approved((int) $post->ID, $result)) { continue; }
        $update = array('ID' => (int) $post->ID, 'post_status' => tk_content_spam_hold_status($result));
        $original = null;
        if ($update['post_status'] === 'draft') {
            $fields = array('title' => (string) $post->post_title, 'content' => (string) $post->post_content, 'excerpt' => (string) $post->post_excerpt);
            $clean = tk_content_spam_clean_fields($fields['title'], $fields['content'], $fields['excerpt']);
            if ($clean !== $fields) {
                $original = $fields;
                $update += array('post_title' => wp_slash($clean['title']), 'post_content' => wp_slash($clean['content']), 'post_excerpt' => wp_slash($clean['excerpt']));
            }
        }
        // Cron has no user with unfiltered_html: without this, kses would strip editors' embeds from the re-saved content.
        kses_remove_filters();
        wp_update_post($update);
        kses_init();
        tk_content_spam_record_hold((int) $post->ID, $result, 'hourly check', $original);
    }
    update_option('tk_content_spam_cron_last', $now, false);
    update_option('tk_content_spam_cron_last_id', $max_id, false);
}
