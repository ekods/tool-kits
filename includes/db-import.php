<?php
if (!defined('ABSPATH')) { exit; }

require_once __DIR__ . '/db-import-prefix.php';

function tk_db_import_content_counts(): ?array {
    global $wpdb;
    $table = tk_db_escape_identifier($wpdb->posts);
    $rows = $wpdb->get_results(
        "SELECT post_type, post_status, COUNT(*) AS total FROM `$table`
         WHERE post_type IN ('post','page') GROUP BY post_type, post_status ORDER BY post_type, post_status",
        ARRAY_A
    );
    if (!is_array($rows) || !empty($wpdb->last_error)) return null;
    $counts = array('post' => array(), 'page' => array());
    foreach ($rows as $row) {
        $counts[$row['post_type']][$row['post_status']] = (int) $row['total'];
    }
    return $counts;
}

function tk_db_import_render_content_check(bool $check): void {
    global $wpdb;
    if (!is_multisite()) {
        echo '<p>Imports automatically use the active WordPress prefix <code>' . esc_html($wpdb->prefix) . '</code> from <code>wp-config.php</code>. The configuration file stays unchanged. Use a single-site export with posts and options.</p>';
    }
    echo '<p>Active content table <code>' . esc_html($wpdb->posts) . '</code> ';
    echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=tool-kits-db&tk_tab=import-db')) . '">Check Active Database</a></p>';
    if (!$check) return;

    $counts = tk_db_import_content_counts();
    if ($counts === null) {
        tk_notice('Could not read the active content table. Check the WordPress database configuration.', 'error');
        return;
    }
    echo '<p class="description">Current database totals by status, including drafts and trash. These totals exclude custom post types.</p>';
    foreach ($counts as $type => $statuses) {
        $parts = array();
        foreach ($statuses as $status => $total) $parts[] = $status . ' ' . $total;
        echo '<p><strong>' . ($type === 'post' ? 'Posts' : 'Pages') . ' ' . array_sum($statuses) . '</strong> ';
        echo esc_html(implode(', ', $parts)) . '</p>';
    }
    if (!is_multisite()) {
        $tables = array_fill_keys((array) $wpdb->get_col('SHOW TABLES'), true);
        foreach ($tables as $name => $_) {
            if ($name !== $wpdb->posts && substr($name, -6) === '_posts' && isset($tables[substr($name, 0, -5) . 'options'])) {
                tk_notice('Another set of WordPress tables exists in this database. Check the SQL file against the active table before importing. Other tables may belong to a different site.', 'warning');
                break;
            }
        }
    }
}

// Read the private PHP upload directly. Its temporary name has no .gz suffix.
function tk_db_import_statements(string $path, bool $gzip): Generator {
    if ($gzip && !function_exists('gzopen')) {
        throw new RuntimeException('Gzip support is unavailable. Upload the uncompressed SQL file.');
    }
    $handle = $gzip ? @gzopen($path, 'rb') : @fopen($path, 'rb');
    if (!$handle) {
        throw new RuntimeException('Cannot open the SQL file.');
    }
    $state = tk_db_sql_scan_state();
    $size = 0;
    if ($gzip) $crc = hash_init('crc32b');
    try {
        while (($line = $gzip ? @gzgets($handle) : fgets($handle)) !== false) {
            if ($gzip) hash_update($crc, $line);
            $first = $size === 0;
            $size += strlen($line);
            if ($first && substr($line, 0, 3) === "\xef\xbb\xbf") {
                $line = substr($line, 3);
            }
            yield from tk_db_sql_scan_line($line, $state);
        }
        if (!($gzip ? gzeof($handle) : feof($handle)) || $state['quote'] !== '' || $state['comment'] !== '') {
            throw new RuntimeException('Incomplete SQL file. Check the export and upload again.');
        }
        if ($gzip) {
            $footer = @file_get_contents($path, false, null, -8);
            if ($footer !== strrev(hash_final($crc, true)) . pack('V', $size)) {
                throw new RuntimeException('Incomplete or unsupported gzip file. Check the export.');
            }
        }
        yield from tk_db_sql_scan_finish($state);
    } finally {
        $gzip ? gzclose($handle) : fclose($handle);
    }
}

// Recognize the primary target of ordinary WordPress dump statements. This checks
// for migration mistakes, not arbitrary SQL safety. Only restore trusted backups.
function tk_db_import_target(string $sql, int $number): array {
    if (preg_match('/^(?:START\s+TRANSACTION|BEGIN|COMMIT|UNLOCK TABLES)\s*;?$/i', $sql, $m)) {
        return array(strtoupper(strtok($m[0], " \r\n\t;")), '', 0, 0);
    }
    if (preg_match('/^SET\s+/i', $sql) && !preg_match('/\bautocommit\b/i', $sql)) {
        return array('SET', '', 0, 0);
    }
    $verb = '(?:INSERT|REPLACE)\s+(?:(?:LOW_PRIORITY|DELAYED|HIGH_PRIORITY|IGNORE)\s+)*(?:INTO\s+)?'
        . '|UPDATE\s+(?:IGNORE\s+)?|DELETE\s+FROM\s+|TRUNCATE\s+(?:TABLE\s+)?'
        . '|DROP\s+(?:TABLE|VIEW)\s+(?:IF\s+EXISTS\s+)?|CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?'
        . '|CREATE\s+(?:ALGORITHM\s*=\s*\w+\s+)?(?:SQL\s+SECURITY\s+\w+\s+)?VIEW\s+'
        . '|ALTER\s+TABLE\s+|LOCK\s+TABLES\s+';
    if (!preg_match('/^(' . $verb . ')(?:`([a-z0-9_$-]+)`|([a-z0-9_$]+))(?=\s|[;(]|$)(?!\s*[.,])/i', $sql, $m)) {
        throw new RuntimeException("Unsupported or database-qualified statement #$number. Use a single-site SQL export without USE or database qualifiers.");
    }
    $op = strtoupper(strtok($m[1], " \t\r\n"));
    $table = $m[2] !== '' ? $m[2] : $m[3];
    return array($op, $table, strlen($m[1]), strlen($m[0]));
}

// The preview and execution share this transformation. Preflight every mapped
// statement, including references late in the dump, before executing any DDL.
function tk_db_import_prepared(string $path, bool $gzip, array $map): Generator {
    $number = 0;
    foreach (tk_db_import_statements($path, $gzip) as $sql) {
        list($op, $table, $start, $end) = tk_db_import_target($sql, ++$number);
        if ($map && $table !== '') {
            if (!isset($map['tables'][$table])) throw new RuntimeException("Unexpected table in statement #$number.");
            $sql = tk_db_import_mapped_sql($sql, $op, $table, $start, $end, $map);
            $table = $map['tables'][$table];
        }
        yield array($op, $table, $sql);
    }
}

function tk_db_import_plan(string $path, bool $gzip): array {
    global $wpdb;
    $count = $writes = 0;
    $transaction = false;
    $tables = $schemas = $resets = $inserts = array();
    foreach (tk_db_import_statements($path, $gzip) as $sql) {
        list($op, $table, , $end) = tk_db_import_target($sql, ++$count);
        if ($op === 'BEGIN' || $op === 'START') $transaction = true;
        if ($op === 'COMMIT') $transaction = false;
        if ($table === '') continue;
        if (!isset($tables[$table])) $tables[$table] = $count;
        if (!isset($schemas[$table]) && (substr($table, -5) === 'posts' || substr($table, -7) === 'options')
            && preg_match('/\G\s*\(([^()]*)\)/', $sql, $cols, 0, $end)) {
            if ((substr($table, -5) === 'posts' && preg_match('/\bpost_type\b/i', $cols[1]) && preg_match('/\bpost_status\b/i', $cols[1]))
                || (substr($table, -7) === 'options' && preg_match('/\boption_name\b/i', $cols[1]) && preg_match('/\boption_value\b/i', $cols[1]))) {
                $schemas[$table] = true;
            }
        }
        if (in_array($op, array('INSERT', 'REPLACE', 'UPDATE', 'DELETE'), true)) $writes++;
        if ($op === 'DROP' || $op === 'TRUNCATE') {
            $resets[$table] = true;
            $inserts[$table] = 0;
        }
        if ($op === 'INSERT' || $op === 'REPLACE') $inserts[$table] = ($inserts[$table] ?? 0) + 1;
    }
    if ($transaction) {
        throw new RuntimeException('The export ends without COMMIT. Check for a truncated file.');
    }
    $map = tk_db_import_prefix_map($tables, $schemas);
    $posts = $map ? $map['source'] . 'posts' : $wpdb->posts;
    $content = $inserts[$posts] ?? 0;
    if (isset($resets[$posts]) && !$content) {
        throw new RuntimeException("The file would clear {$wpdb->posts} without inserting any content.");
    }
    if (!$writes) {
        throw new RuntimeException('No row changes found in the file. Export both structure and data.');
    }
    if ($map) {
        foreach (tk_db_import_prepared($path, $gzip, $map) as $statement) {
            // Validate one statement at a time without keeping the dump in memory.
            unset($statement);
        }
    }
    return compact('count', 'writes', 'content', 'map');
}

function tk_db_import_invalidate_cache(array $tables): void {
    global $wpdb;
    if (isset($tables[$wpdb->options])) {
        foreach (array('alloptions', 'notoptions', 'home', 'siteurl', 'tk_options', $wpdb->prefix . 'user_roles') as $key) {
            wp_cache_delete($key, 'options');
        }
        tk_options_cache_invalidate();
    }
    $groups = array();
    if (isset($tables[$wpdb->posts]) || isset($tables[$wpdb->postmeta])) {
        $groups = array('posts', 'post_meta', 'post-queries', 'counts');
    }
    if (isset($tables[$wpdb->options])) $groups[] = 'options';
    if (isset($tables[$wpdb->users])) {
        $groups = array_merge($groups, array('users', 'userlogins', 'useremail', 'userslugs'));
    }
    if (isset($tables[$wpdb->usermeta])) $groups[] = 'user_meta';
    if (function_exists('wp_cache_supports') && wp_cache_supports('flush_group')) {
        foreach ($groups as $group) wp_cache_flush_group($group);
    }
    if (in_array('posts', $groups, true) && function_exists('wp_cache_set_last_changed')) {
        wp_cache_set_last_changed('posts');
    }
    if (function_exists('tk_page_cache_purge')) tk_page_cache_purge();
}

function tk_db_import_sql_file(string $path, bool $preview = false, ?bool $gzip = null): array {
    global $wpdb;
    $gzip = $gzip ?? (strtolower(substr($path, -3)) === '.gz');
    @set_time_limit(0);
    try {
        $plan = tk_db_import_plan($path, $gzip);
    } catch (RuntimeException $error) {
        return array('ok' => false, 'message' => 'No SQL executed. ' . $error->getMessage());
    }

    $map = $plan['map'];
    $mapping = '';
    if ($map) {
        $example = isset($map['tables'][$map['source'] . 'posts']) ? $map['source'] . 'posts' : array_key_first($map['tables']);
        $mapping = "Prefix {$map['source']} → {$map['dest']} for " . count($map['tables']) . " tables ($example → {$map['tables'][$example]}). ";
    }
    $content = $plan['content'] . " INSERT/REPLACE statements for {$wpdb->posts}.";
    if ($preview) {
        return array('ok' => true, 'status' => $plan['content'] ? 'info' : 'warning',
            'message' => "File check only. No SQL executed. {$mapping}{$plan['count']} statements, {$plan['writes']} data statements. $content"
                . ($plan['content'] ? ' This table also stores revisions, attachments and custom post types.' : ' No inserts for this site’s posts or pages.'));
    }

    $before = tk_db_import_content_counts();
    $executed = $rows = $post_rows = 0;
    $tables = array();
    $transaction = $locked = $fk_disabled = false;
    $suppress = method_exists($wpdb, 'suppress_errors') ? $wpdb->suppress_errors(true) : null;
    try {
        foreach (tk_db_import_prepared($path, $gzip, $map) as list($op, $table, $sql)) {
            $result = $wpdb->query($sql);
            if ($result === false) {
                throw new RuntimeException('Database rejected statement #' . ($executed + 1) . ($table !== '' ? " ($op on $table)." : '.'));
            }
            $executed++;
            if ($op === 'BEGIN' || $op === 'START') $transaction = true;
            if ($op === 'COMMIT') $transaction = false;
            if ($op === 'LOCK' || $op === 'UNLOCK') $locked = $op === 'LOCK';
            if (preg_match('/^SET\s+FOREIGN_KEY_CHECKS\s*=\s*([01])/i', $sql, $m)) $fk_disabled = $m[1] === '0';
            if ($table !== '' && $op !== 'LOCK') $tables[$table] = true;
            if (in_array($op, array('INSERT', 'REPLACE', 'UPDATE', 'DELETE'), true)) {
                $rows += (int) $result;
                if ($table === $wpdb->posts) $post_rows += (int) $result;
            }
        }
    } catch (RuntimeException $error) {
        return array('ok' => false, 'message' => 'Import stopped. ' . $error->getMessage() . ' Earlier changes may remain. Check the database before retrying.');
    } finally {
        if ($transaction) $wpdb->query('ROLLBACK');
        if ($locked) $wpdb->query('UNLOCK TABLES');
        if ($fk_disabled) $wpdb->query('SET FOREIGN_KEY_CHECKS=1');
        if ($suppress !== null) $wpdb->suppress_errors($suppress);
        if ($tables) tk_db_import_invalidate_cache($tables);
    }
    $message = $mapping . "$executed statements executed. $rows rows affected, including $post_rows in {$wpdb->posts}.";
    $after = tk_db_import_content_counts();
    $status = $post_rows ? 'success' : 'warning';
    if (!$post_rows) $message .= ' No rows affected by data statements on the content table.';
    if ($after === null) {
        $status = 'warning';
        $message .= ' Could not verify the active content table.';
    } elseif ($before !== null) {
        foreach (array('post' => 'Posts', 'page' => 'Pages') as $type => $label) {
            $message .= " $label " . array_sum($before[$type]) . ' before, ' . array_sum($after[$type]) . ' after.';
        }
        if (!array_sum($after['post']) && !array_sum($after['page'])) {
            $status = 'warning';
            $message .= ' No regular posts or pages found after import.';
        }
    }
    return array('ok' => $rows > 0, 'status' => $status, 'message' => $message);
}
