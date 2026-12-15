<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/db-migrate.php';

function is_serialized($value) {
    return is_string($value) && preg_match('/^(?:[aOsbid]:|N;)/', trim($value)) && in_array(substr($value, -1), array(';', '}'), true);
}
class MigrationExample {
    public $url = 'https://old.test/page';
    protected $nested = array('old.test');
    public function __wakeup() { throw new RuntimeException('Unexpected wakeup'); }
}
$pairs = array(array('find' => 'old.test', 'replace' => 'longer.example.org'));
$replace = static function ($value, $column = '', $row = array()) use ($pairs) {
    return tk_db_apply_pairs_to_value($value, $pairs, $column, $row);
};
$nested = array('old.test' => array('🔑 old.test', true, false, null, 123, "x\0y"), 'inner' => serialize(array('old.test')));
$expected = $nested;
$expected['old.test'][0] = '🔑 longer.example.org';
$expected['inner'] = serialize(array('longer.example.org'));
check($replace(serialize($nested)) === serialize($expected), 'Byte lengths, nested values, binary text and keys');
check($replace(serialize(serialize('old.test'))) === serialize(serialize('longer.example.org')), 'Double serialization');
$object = unserialize($replace(serialize(new MigrationExample())), array('allowed_classes' => false));
$props = (array) $object;
check($props['url'] === 'https://longer.example.org/page' && $props["\0*\0nested"] === array('longer.example.org'), 'Object properties without loading the class');
foreach (array('s:88:"old.test";', 'b:0;', 'd:1.0000;', null, 34, 'N;') as $value) {
    check($replace($value) === $value, 'Malformed and unaffected values remain unchanged');
}
check($replace('owner@old.test', 'user_email') === 'owner@old.test', 'Email excluded');
check($replace('old.test', 'option_value', array('option_name' => 'permalink_structure')) === 'old.test', 'Permalink excluded');
check($replace('old.test/path') === 'longer.example.org/path', 'Plain text');
wp_stub_done('serialized migration, multibyte lengths, objects, nested records, malformed data and exclusions');
