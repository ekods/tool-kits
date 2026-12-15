<?php
if (!defined('ABSPATH')) { exit; }

// Infer one WordPress installation from the entire file, even if plugin tables
// appear first. A plugin table ending in "_posts" alone is not enough evidence.
function tk_db_import_prefix_map(array $tables, array $schemas): array {
    global $wpdb;
    $dest = $wpdb->prefix;
    $candidates = array();
    $outside = '';
    foreach ($tables as $table => $number) {
        if (!tk_db_table_in_scope($table) || (!is_multisite() && preg_match('/_posts$/i', $table) && $table !== $wpdb->posts)) {
            $outside = $table;
        }
        if (preg_match('/^([a-zA-Z0-9_]+?)(posts|postmeta|options|users|usermeta|terms|term_taxonomy|term_relationships|termmeta|comments|commentmeta|links)$/D', $table, $m)) {
            $candidates[$m[1]][$m[2]] = true;
        }
    }
    if (is_multisite()) {
        if ($outside !== '') throw new RuntimeException('Automatic prefix conversion is unavailable on multisite. Check the network prefix.');
        return array();
    }
    $sources = array();
    foreach ($candidates as $prefix => $core) {
        if ((count($core) >= 2 && (isset($core['posts']) || isset($core['options']) || isset($core['users'])))
            || isset($schemas[$prefix . 'posts']) || isset($schemas[$prefix . 'options'])) {
            $sources[] = (string) $prefix;
        }
    }
    if (count($sources) > 1) {
        throw new RuntimeException('Multiple WordPress prefixes found. Export only the intended site.');
    }
    $source = $sources[0] ?? $dest;
    if ($source === $dest) {
        if ($outside !== '') {
            throw new RuntimeException("Cannot confirm the source prefix for $outside. Active table is {$wpdb->posts}. Include the posts and options tables from one site.");
        }
        return array();
    }
    if (!preg_match('/^[a-zA-Z0-9_]+$/D', $dest) || $wpdb->posts !== $dest . 'posts' || $wpdb->options !== $dest . 'options') {
        throw new RuntimeException('Custom WordPress table configuration. Cannot determine the destination safely.');
    }
    $map = array();
    foreach ($tables as $table => $number) {
        $suffix = substr($table, strlen($source));
        if (strpos($table, $source) !== 0 || $suffix === '' || preg_match('/^(?:\d+_(?:posts|options|postmeta)|blogs|sitemeta|blog_versions|site)$/D', $suffix)
            || ($table !== $source . 'posts' && preg_match('/_posts$/i', $table))) {
            throw new RuntimeException("Mixed or network tables at statement #$number ($table). Export a single WordPress site.");
        }
        $target = $dest . $suffix;
        if (strlen($target) > 64 || !tk_db_table_in_scope($target) || isset($tables[$target])
            || ($suffix === 'users' && $target !== $wpdb->users) || ($suffix === 'usermeta' && $target !== $wpdb->usermeta)) {
            throw new RuntimeException("Cannot safely map $table to $target. Check the table configuration.");
        }
        $map[$table] = $target;
    }
    return array('source' => $source, 'dest' => $dest, 'tables' => $map);
}

// Iterate significant SQL tokens with their original offsets. Never search the
// contents of strings (post bodies, serialized options, binary data) for names.
function tk_db_import_tokens(string $sql, int $pos): Generator {
    $length = strlen($sql);
    while ($pos < $length) {
        $pos += strspn($sql, " \t\n\r", $pos);
        if ($pos >= $length) return;
        $start = $pos;
        $char = $sql[$pos];
        if ($char === "'" || $char === '"' || $char === '`') {
            $pos++;
            while (true) {
                $pos += strcspn($sql, $char === '`' ? '`' : $char . '\\', $pos);
                if ($pos >= $length) throw new RuntimeException('Incomplete quoted value in SQL export.');
                if ($sql[$pos] === '\\' || ($sql[$pos + 1] ?? '') === $char) {
                    $pos += 2;
                    continue;
                }
                $pos++;
                break;
            }
        } elseif (substr($sql, $pos, 2) === '/*') {
            $end = strpos($sql, '*/', $pos + 2);
            if ($end === false || substr($sql, $pos, 3) === '/*!') throw new RuntimeException('Unsupported inline SQL directive during prefix conversion.');
            $pos = $end + 2;
            continue;
        } elseif ($char === '#' || substr($sql, $pos, 2) === '--') {
            $pos += strcspn($sql, "\n", $pos);
            continue;
        } else {
            $pos += max(1, strspn($sql, 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789_$', $pos));
        }
        yield $start => substr($sql, $start, $pos - $start);
    }
}

// Change only the key field of a VALUES tuple. Without a column list WordPress
// stores option_name second and meta_key third.
function tk_db_import_map_values(string $sql, int $offset, string $suffix, array $map): string {
    if (!preg_match('/\G\s*(?:\(([^()]*)\)\s*)?VALUES?\s*(?=\()/i', $sql, $header, 0, $offset)) {
        throw new RuntimeException('Prefix conversion requires INSERT or REPLACE with VALUES.');
    }
    if ($suffix !== 'options' && $suffix !== 'usermeta') return $sql;
    if (strpos($sql, $map['source'], $offset) === false) return $sql;
    $options = $suffix === 'options';
    $index = $options ? 1 : 2;
    if (isset($header[1])) {
        $columns = array_map(static function ($name) { return strtolower(trim($name, " \t\r\n`")); }, explode(',', $header[1]));
        $index = array_search($options ? 'option_name' : 'meta_key', $columns, true);
        if ($index === false) return $sql;
    }
    $keys = $options ? array('user_roles') : array('capabilities', 'user_level', 'user-settings', 'user-settings-time', 'dashboard_quick_press_last_post_id', 'user_autosave');
    $depth = $column = $copy = 0;
    $out = '';
    foreach (tk_db_import_tokens($sql, $offset + strlen($header[0])) as $pos => $token) {
        if ($token === '(') {
            if (++$depth === 1) $column = 0;
        } elseif ($token === ')') {
            $depth--;
        } elseif ($token === ',' && $depth === 1) {
            $column++;
        } elseif ($depth === 1 && $column === $index && ($token[0] === "'" || $token[0] === '"')) {
            $key = substr($token, 1, -1);
            if (strpos($key, $map['source']) !== 0) continue;
            $tail = substr($key, strlen($map['source']));
            if (!in_array($tail, $keys, true)) continue;
            $out .= substr($sql, $copy, $pos + 1 - $copy) . $map['dest'] . $tail;
            $copy = $pos + strlen($token) - 1;
        }
    }
    return $copy ? $out . substr($sql, $copy) : $sql;
}

function tk_db_import_mapped_sql(string $sql, string $op, string $table, int $start, int $end, array $map): string {
    $target = $map['tables'][$table];
    $head = substr($sql, 0, $start) . '`' . $target . '`';
    if ($op === 'INSERT' || $op === 'REPLACE') {
        $sql = tk_db_import_map_values($sql, $end, substr($table, strlen($map['source'])), $map);
        return $head . substr($sql, $end);
    }
    if (!in_array($op, array('CREATE', 'ALTER', 'DROP', 'TRUNCATE', 'LOCK'), true)) {
        throw new RuntimeException("Unsupported $op during prefix conversion. Use a standard backup with INSERT statements.");
    }

    // Preserve columns, indexes and literals. Map foreign keys and table
    // references in views only when the referenced table is in this dump.
    $view = $op === 'CREATE' && stripos(substr($sql, 0, $start), 'VIEW') !== false;
    $expected = false;
    $copy = $end;
    foreach (tk_db_import_tokens($sql, $end) as $pos => $token) {
        $word = strtoupper($token);
        $name = trim($token, '`');
        if ($expected || ($view && isset($map['tables'][$name]) && ($sql[$pos + strlen($token)] ?? '') === '.')) {
            if (!isset($map['tables'][$name]) || ($expected && ($sql[$pos + strlen($token)] ?? '') === '.')) {
                throw new RuntimeException("Unknown table reference in $table. Export related tables together.");
            }
            $head .= substr($sql, $copy, $pos - $copy) . '`' . $map['tables'][$name] . '`';
            $copy = $pos + strlen($token);
            $expected = false;
        } elseif ($word === 'REFERENCES' || ($view && ($word === 'FROM' || $word === 'JOIN')) || ($op === 'LOCK' && $token === ',')) {
            $expected = true;
        } elseif ($view && isset($map['tables'][$name])) {
            throw new RuntimeException("Ambiguous reference in view $table. Check the source tables.");
        } elseif ($word === 'RENAME' || (!$view && $word === 'SELECT') || ($op === 'CREATE' && $word === 'LIKE')) {
            throw new RuntimeException("Unsupported table definition for $table during prefix conversion.");
        }
    }
    if ($expected) throw new RuntimeException("Incomplete table reference in $table.");
    return $head . substr($sql, $copy);
}
