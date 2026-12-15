<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/db-migrate.php';

function import_fixture(string $sql, bool $preview = false, bool $gzip = false): array {
    global $wpdb;
    $wpdb->queries = array();
    $file = tempnam(sys_get_temp_dir(), 'tk-import-');
    try {
        file_put_contents($file, $gzip ? gzencode($sql) : $sql);
        return tk_db_import_sql_file($file, $preview, $gzip);
    } finally {
        unlink($file);
    }
}
function wp_cache_set_last_changed($group) { $GLOBALS['changed'][] = $group; }
function wp_cache_delete($key, $group) { $GLOBALS['removed'][] = $group . '/' . $key; }
function wp_cache_supports($feature) { return false; }

$foreign = str_repeat("SET FOREIGN_KEY_CHECKS=1;\n", 743) . 'INSERT INTO old_posts VALUES (2);';
$result = import_fixture($foreign);
check(!$result['ok'] && !$wpdb->queries, '744 statements for a foreign prefix must stop before execution');
check(strpos($result['message'], 'old_posts') !== false && strpos($result['message'], 'wp_posts') !== false, 'Explain the mismatch');
foreach (array('SET NAMES utf8mb4;', '-- comment', 'USE wrong;', 'INSERT INTO wp_old_posts VALUES (2);',
    'DROP TABLE wp_posts; CREATE TABLE wp_posts (id int);', 'INSERT INTO other.wp_posts VALUES (1);',
    "INSERT INTO wp_posts VALUES ('unfinished", 'START TRANSACTION; INSERT INTO wp_posts VALUES (1);',
    'INSERT INTO wp_posts VALUES (2); DROP TABLE wp_posts, other_posts;') as $bad) {
    $result = import_fixture($bad);
    check(!$result['ok'] && !$wpdb->queries, 'Reject before writing ' . $bad);
}
$sql = "\xef\xbb\xbf-- export\nSET FOREIGN_KEY_CHECKS=0;\nINSERT INTO wp_posts VALUES (1,'a;b'),(2,'c');\nSET FOREIGN_KEY_CHECKS=1;";
foreach (array(false, true) as $gzip) {
    $result = import_fixture($sql, true, $gzip);
    check($result['ok'] && !$wpdb->queries && strpos($result['message'], 'wp_posts') !== false, 'Preview SQL and gzip without executing SQL');
}
$result = import_fixture('UPDATE wp_posts SET post_title = "test" WHERE 0;');
check(!$result['ok'] && strpos($result['message'], '0 rows') !== false, 'No false success on zero changes');

$wpdb->answer = static function ($method, $sql) {
    global $wpdb;
    if ($method === 'get_results') {
        return array(array('post_type' => 'page', 'post_status' => 'publish', 'total' => '2'));
    }
    if (strpos($sql, 'INSERT INTO wp_posts') === 0) return 2;
    if (strpos($sql, 'INSERT INTO wp_options') === 0) {
        $wpdb->last_error = 'Sensitive test string';
        return false;
    }
    return 0;
};
$result = import_fixture($sql, false, true);
check($result['ok'] && strpos($result['message'], '2 rows') !== false && strpos($result['message'], '3 statements') !== false, 'Distinguish statements and affected rows');
check(in_array('posts', $GLOBALS['changed'], true), 'Invalidate post queries');
$result = import_fixture("INSERT INTO wp_posts VALUES (1); INSERT INTO wp_options VALUES (2); DELETE FROM wp_posts;");
check(!$result['ok'] && strpos($result['message'], 'Sensitive') === false && !preg_grep('/^DELETE/', $wpdb->queries), 'Stop on first failure and withhold raw errors');
if (class_exists('SQLite3')) {
    $db = new SQLite3(':memory:');
    $db->exec("CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_title TEXT)");
    $db->exec("INSERT INTO wp_posts VALUES (1, 'post', 'draft', 'Existing')");
    $wpdb->last_error = '';
    $wpdb->answer = static function ($method, $sql) use ($db) {
        if ($method === 'get_results') {
            $rows = array();
            $result = $db->query($sql);
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) $rows[] = $row;
            return $rows;
        }
        if ($method === 'get_col') return array('wp_posts', 'wp_options');
        return $db->exec($sql) ? $db->changes() : false;
    };
    $restore = "INSERT INTO `wp_posts` VALUES (2, 'page', 'publish', 'A; B'),(3,'post','publish','C');";
    $before = tk_db_import_content_counts();
    check($before === array('post' => array('draft' => 1), 'page' => array()), 'Direct content counts');
    import_fixture($restore, true, true);
    check(tk_db_import_content_counts() === $before, 'Preview keeps existing data');
    import_fixture($restore . 'DROP TABLE old_posts;');
    check(tk_db_import_content_counts() === $before, 'Late mismatch prevents earlier changes');
    $success = import_fixture($restore, false, true);
    check(strpos($success['message'], 'Posts 1 before, 2 after. Pages 0 before, 1 after.') !== false, 'Show before and after counts separately');
    $after = tk_db_import_content_counts();
    check($success['ok'] && $after['post']['draft'] === 1 && $after['post']['publish'] === 1 && $after['page']['publish'] === 1, 'Imported rows visible by type and status');
    ob_start();
    tk_db_import_render_content_check(true);
    $html = ob_get_clean();
    check(strpos($html, 'Posts 2') !== false && strpos($html, 'Pages 1') !== false, 'Displayed database totals');
    // Simulate a site whose wp-config.php sets a non-default prefix.
    $wpdb->prefix = 'clinic9_';
    foreach (array('posts', 'postmeta', 'options', 'users', 'usermeta') as $name) $wpdb->$name = $wpdb->prefix . $name;
    $db->exec("CREATE TABLE clinic9_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_title TEXT)");
    $backup = <<<'SQL'
-- A plugin table appears before the WordPress tables.
CREATE TABLE `wp_events` (id INTEGER PRIMARY KEY, post INTEGER REFERENCES `wp_posts` (ID));
DROP TABLE IF EXISTS `wp_posts`;
CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_type TEXT, post_status TEXT, post_title TEXT);
INSERT INTO `wp_posts` (`ID`, `post_type`, `post_status`, `post_title`) VALUES (1,'page','publish','wp_posts, wp_user_roles; unchanged');
CREATE TABLE wp_options (option_id INTEGER, option_name TEXT, option_value TEXT, autoload TEXT);
INSERT INTO wp_options VALUES (1,'wp_user_roles','a:1:{s:8:"wp_posts";s:8:"wp_users";}','yes'),
 (2,'wp_page_for_privacy_policy','wp_user_roles','no');
CREATE TABLE wp_usermeta (umeta_id INTEGER, user_id INTEGER, meta_key TEXT, meta_value TEXT);
REPLACE INTO wp_usermeta (`meta_value`,`meta_key`,`user_id`) VALUES ('wp_capabilities','wp_capabilities',1),('10','wp_user_level',1),('wp_user_level','other_key',1);
INSERT INTO wp_usermeta VALUES (4,1,'wp_user-settings','foo, ''wp_posts''; wp_capabilities');
CREATE VIEW `wp_titles` AS SELECT `wp_posts`.`post_title` FROM `wp_posts`;
SQL;
    foreach (array(true, false) as $compressed) {
        $preview = import_fixture($backup, true, $compressed);
        check($preview['ok'] && !$wpdb->queries && strpos($preview['message'], 'wp_posts → clinic9_posts') !== false, 'Preview mapped source and active tables');
    }
    foreach (array('DROP TABLE extra_posts;', 'CREATE TABLE wp_bad (i INTEGER REFERENCES other_users (ID));',
        'INSERT INTO wp_2_posts VALUES (1);', 'INSERT INTO clinic9_options VALUES (1);',
        'INSERT INTO wp_data SELECT * FROM wp_options;',  'ALTER TABLE wp_posts RENAME TO example;',
        'CREATE VIEW wp_mixed AS SELECT * FROM wp_posts, wp_options;') as $extra) {
        $blocked = import_fixture($backup . "\n" . $extra);
        check(!$blocked['ok'] && !$wpdb->queries, 'Stop before writing for incompatible dump ' . $extra);
    }
    $result = import_fixture($backup, false, true);
    check($result['ok'] && strpos($result['message'], 'wp_posts → clinic9_posts') !== false, 'Report conversion after import');
    check($db->querySingle('SELECT COUNT(*) FROM wp_posts') === 3, 'Existing source-prefix tables untouched');
    check($db->querySingle('SELECT post_title FROM clinic9_titles') === 'wp_posts, wp_user_roles; unchanged', 'View follows mapped posts and content stays intact');
    check($db->querySingle("SELECT option_value FROM clinic9_options WHERE option_name='clinic9_user_roles'") === serialize(array('wp_posts' => 'wp_users')), 'Preserve serialized role values');
    check($db->querySingle("SELECT option_value FROM clinic9_options WHERE option_name='wp_page_for_privacy_policy'") === 'wp_user_roles', 'Leave unrelated option names and values alone');
    check($db->querySingle("SELECT meta_value FROM clinic9_usermeta WHERE meta_key='clinic9_capabilities'") === 'wp_capabilities', 'Reordered columns and user capability keys');
    check($db->querySingle("SELECT meta_value FROM clinic9_usermeta WHERE meta_key='clinic9_user_level'") === '10', 'Preserve user levels');
    check($db->querySingle("SELECT meta_value FROM clinic9_usermeta WHERE meta_key='clinic9_user-settings'") === "foo, 'wp_posts'; wp_capabilities", 'Default usermeta order and quoted text');
    check($db->querySingle("SELECT `table` FROM pragma_foreign_key_list('clinic9_events')") === 'clinic9_posts', 'Foreign key references follow the mapping');
    check(in_array('options/clinic9_user_roles', $GLOBALS['removed'], true), 'Invalidate the mapped roles option');
    check($wpdb->prefix === 'clinic9_' && $wpdb->posts === 'clinic9_posts', 'Active prefix unchanged');
    $db->close();
}
wp_stub_done('Database import preview, active prefix, rows, cache invalidation and partial failure');
