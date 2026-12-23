<?php
// Tool Kits access control: who gets toolkits_manage (allowed roles, owner-only mode, IP allowlist), changing the
// owner's user ID keeps owner-only access, Role Management handlers use the Tool Kits gate, and restricted roles
// keep their own profile while other screens are blocked.
$GLOBALS['users'] = array(1 => (object) array('ID' => 1, 'user_login' => 'owner'), 7 => (object) array('ID' => 7, 'user_login' => 'second-admin'));
$GLOBALS['roles'] = array();
$GLOBALS['role_counts'] = array();
function get_user_by($field, $value) { return $GLOBALS['users'][(int) $value] ?? false; }
function clean_user_cache($user) {}
function wp_cache_delete($key, $group = '') { return true; }
function get_role($role) { return $GLOBALS['roles'][$role] ?? null; }
function remove_role($role) { unset($GLOBALS['roles'][$role]); }
function count_users() { return array('avail_roles' => $GLOBALS['role_counts']); }
function get_post_type($post = null) { return 'post'; }
require __DIR__ . '/wp-stub-fixture.php';
require dirname(__DIR__) . '/includes/helpers.php';
require dirname(__DIR__) . '/includes/user-id-change.php';
require dirname(__DIR__) . '/includes/role-management.php';

function access_settings(array $settings = array()): void {
    $GLOBALS['wp_stub']['options'] = array('tk_options' => $settings);
    $GLOBALS['wp_stub']['is_admin'] = true;
}

/** The current user: $id with $roles; manage_options follows the administrator role. */
function as_user(int $id, array $roles, string $ip = '203.0.113.9', array $get = array(), array $post = array()): void {
    $GLOBALS['wp_stub']['user'] = array('logged_in' => $id > 0, 'id' => $id, 'roles' => $roles, 'admin' => in_array('administrator', $roles, true), 'caps' => array());
    wp_stub_request(array('REMOTE_ADDR' => $ip, 'REQUEST_METHOD' => $post ? 'POST' : 'GET'), $get, $post);
}

/** What the user_has_cap filter grants for a toolkits_manage check. */
function granted(int $id, array $roles, string $ip = '203.0.113.9'): bool {
    as_user($id, $roles, $ip);
    $allcaps = in_array('administrator', $roles, true) ? array('manage_options' => true) : array('edit_posts' => true);
    $caps = tk_toolkits_grant_manage_cap($allcaps, array('toolkits_manage'), array('toolkits_manage', $id), (object) array('ID' => $id, 'roles' => $roles));
    return !empty($caps['toolkits_manage']);
}

function can_manage(int $id, array $roles, string $ip = '203.0.113.9'): bool {
    as_user($id, $roles, $ip);
    return tk_toolkits_can_manage();
}

// 1. Default rules: administrators, plus roles listed in toolkits_allowed_roles.
access_settings();
check(granted(1, array('administrator')) && can_manage(1, array('administrator')), 'Administrators must manage Tool Kits by default');
check(!granted(3, array('editor')) && !can_manage(3, array('editor')), 'Editors must not manage Tool Kits by default');
check(!can_manage(0, array()), 'Visitors must never manage Tool Kits');
access_settings(array('toolkits_allowed_roles' => array('Editor', '')));
check(granted(3, array('editor')) && can_manage(3, array('editor')), 'An allowed role must manage Tool Kits');
access_settings(array('toolkits_allowed_roles' => array()));
check(!granted(3, array('editor')) && tk_toolkits_allowed_roles() === array('administrator'), 'An empty role list must fall back to administrators');
check(!array_key_exists('toolkits_manage', tk_toolkits_grant_manage_cap(array(), array('edit_posts'), array(), (object) array('ID' => 1, 'roles' => array('administrator')))), 'Other capability checks must not be touched');

// 2. Owner-only mode.
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 7));
check(granted(7, array('administrator')) && can_manage(7, array('administrator')), 'The owner must manage Tool Kits in owner-only mode');
check(!granted(1, array('administrator')) && !can_manage(1, array('administrator')), 'Other administrators must be refused in owner-only mode');
access_settings(array('toolkits_owner_only_enabled' => 1));
check(can_manage(1, array('administrator')) && !can_manage(7, array('administrator')), 'Without a stored owner, user 1 must be the owner');

// The Hardening page name or save action in the URL must not open Tool Kits to other administrators.
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 7));
foreach (array(array('page' => 'tool-kits-guard'), array('page' => 'tkg'), array('action' => 'tk_hardening_save')) as $bypass_get) {
    as_user(1, array('administrator'), '203.0.113.9', $bypass_get);
    check(!tk_toolkits_can_manage() && !tk_is_admin_user(), 'Owner-only mode must hold with ' . http_build_query($bypass_get) . ' in the request');
}

// 3. IP allowlist (applies to everyone, the owner included).
access_settings(array('toolkits_ip_allowlist' => "198.51.100.7\n2001:db8::1\nnot-an-ip"));
check(can_manage(1, array('administrator'), '198.51.100.7') && granted(1, array('administrator'), '198.51.100.7'), 'An administrator on an allowed IP must manage Tool Kits');
check(!can_manage(1, array('administrator'), '203.0.113.9') && !granted(1, array('administrator'), '203.0.113.9'), 'An administrator on another IP must be refused');
check(can_manage(1, array('administrator'), '2001:DB8:0::1'), 'Allowed IPv6 addresses must match in any notation');
access_settings(array('toolkits_ip_allowlist' => '198.51.100.7', 'toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 7));
check(!can_manage(7, array('administrator'), '203.0.113.9'), 'The IP allowlist must also apply to the owner');

// 4. Changing the owner's user ID keeps owner-only access.
function change_user_id(int $from, int $to, int $as): WpStubRedirect {
    as_user($as, array('administrator'), '203.0.113.9', array(), array('action' => 'tk_user_id_change', '_wpnonce' => 'nonce-tk_user_id_change', 'user_id' => (string) $from, 'new_user_id' => (string) $to));
    $result = wp_stub_catch('tk_user_id_change_save');
    check($result instanceof WpStubRedirect, 'Changing a user ID must redirect');
    return $result;
}
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 7));
$result = change_user_id(7, 4242, 7);
check(strpos($result->location, 'tk_user_id_changed=ok') !== false, 'The ID change must succeed');
check(tk_get_option('toolkits_owner_user_id') === 4242, 'The owner ID must follow the owner\'s new user ID');
$GLOBALS['users'][4242] = $GLOBALS['users'][7];
unset($GLOBALS['users'][7]);
check(can_manage(4242, array('administrator')), 'The owner must keep access after changing their ID');
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 4242));
change_user_id(1, 5000, 4242);
check(tk_get_option('toolkits_owner_user_id') === 4242, 'Changing another user\'s ID must not move ownership');
$result = change_user_id(1, 4242, 4242);
check(strpos($result->location, 'tk_user_id_changed=fail') !== false, 'Changing to an existing ID must fail');
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 4242));
as_user(1, array('administrator'), '203.0.113.9', array(), array('action' => 'tk_user_id_change', '_wpnonce' => 'nonce-tk_user_id_change', 'user_id' => '4242', 'new_user_id' => '9'));
check(wp_stub_catch('tk_user_id_change_save') instanceof WpStubDie, 'A non-owner must not change user IDs in owner-only mode');

// 5. Role Management handlers use the Tool Kits gate.
$GLOBALS['roles'] = array('support' => (object) array('capabilities' => array('read' => true)));
function delete_role_as(int $id, array $roles, string $ip = '203.0.113.9') {
    as_user($id, $roles, $ip, array(), array('action' => 'tk_role_management_delete', '_wpnonce' => 'nonce-tk_role_management_delete', 'role_slug' => 'support'));
    return wp_stub_catch('tk_role_management_delete');
}
access_settings(array('toolkits_owner_only_enabled' => 1, 'toolkits_owner_user_id' => 7, 'role_management_roles' => array('support' => array('name' => 'Support'))));
check(delete_role_as(1, array('administrator')) instanceof WpStubDie && isset($GLOBALS['roles']['support']), 'A non-owner administrator must not delete roles in owner-only mode');
access_settings(array('toolkits_ip_allowlist' => '198.51.100.7', 'role_management_roles' => array('support' => array('name' => 'Support'))));
check(delete_role_as(1, array('administrator')) instanceof WpStubDie && isset($GLOBALS['roles']['support']), 'An administrator outside the IP allowlist must not delete roles');
access_settings(array('role_management_roles' => array('support' => array('name' => 'Support'))));
$GLOBALS['role_counts'] = array('support' => 2);
$result = delete_role_as(1, array('administrator'));
check($result instanceof WpStubRedirect && strpos($result->location, 'role_in_use') !== false && isset($GLOBALS['roles']['support']), 'A role that still has users must not be deleted');
$GLOBALS['role_counts'] = array();
$result = delete_role_as(1, array('administrator'));
check($result instanceof WpStubRedirect && strpos($result->location, 'tk_role_status=deleted') !== false && !isset($GLOBALS['roles']['support']) && tk_get_option('role_management_roles') === array(), 'An allowed administrator must delete an unused managed role');
as_user(1, array('administrator'), '203.0.113.9', array(), array('action' => 'tk_role_management_save', '_wpnonce' => 'forged'));
check(wp_stub_catch('tk_role_management_save') instanceof WpStubDie, 'A forged nonce must be rejected');

// 6. Restricted roles keep their profile and the dashboard; other screens are blocked.
$GLOBALS['roles'] = array('support' => (object) array('capabilities' => array('read' => true)));
access_settings(array('role_management_menu_rules' => array('support' => array('edit.php'))));
function screen_status(string $pagenow, array $get = array(), array $roles = array('support')): int {
    $GLOBALS['pagenow'] = $pagenow;
    as_user(12, $roles, '203.0.113.9', $get);
    $result = wp_stub_catch('tk_role_management_enforce_menu_rules');
    return $result instanceof WpStubDie ? $result->status : 0;
}
check(screen_status('profile.php') === 0, 'A restricted role must reach its own profile');
check(screen_status('index.php') === 0, 'A restricted role must reach the dashboard');
check(screen_status('edit.php') === 0 && screen_status('post.php', array('post' => '5')) === 0, 'Menus allowed for the role must open');
check(screen_status('users.php') === 403 && screen_status('user-edit.php', array('user_id' => '1')) === 403, 'The Users screens must stay blocked');
check(screen_status('options-general.php') === 403 && screen_status('admin.php', array('page' => 'tool-kits')) === 403, 'Other menus must be blocked');
check(screen_status('admin-post.php') === 0 && screen_status('admin-ajax.php') === 0, 'admin-post and admin-ajax must not be blocked by menu rules');
check(screen_status('users.php', array(), array('editor')) === 0, 'Roles without menu rules must not be restricted');
check(screen_status('users.php', array(), array('administrator')) === 0, 'Administrators must never be restricted');

wp_stub_done('allowed roles, owner-only mode, IP allowlist, owner ID follows a user-ID change, Role Management handlers gated, restricted roles keep profile/dashboard');
