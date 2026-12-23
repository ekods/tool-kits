<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Runs Tool Kits security scans from the command line. Results are saved like a scan from wp-admin.
 *
 * Exit code: 0 when nothing is found, 1 when there are findings or the scan fails.
 */
class TK_CLI_Command {

    private function require_license(bool $full = false): void {
        if (!tk_license_features_enabled()) {
            WP_CLI::error('Tool Kits license is not active.');
        }
        if ($full && (string) tk_get_option('license_type', '') === 'local') {
            WP_CLI::error('The Vulnerability Scanner is not included in a local license.');
        }
    }

    // Machine-readable output stays parseable: the summary goes only with the table.
    private function success(string $format, string $message): void {
        if ($format === 'table') {
            WP_CLI::success($message);
        }
    }

    /**
     * Checks WordPress core, plugins and themes for known vulnerabilities and outdated or inactive components.
     *
     * ## OPTIONS
     *
     * [--[no-]refresh]
     * : Refresh update metadata and vulnerability data first. Default: on.
     *
     * [--fail-on=<severity>]
     * : Exit with 1 when a finding has this severity or higher.
     * ---
     * default: high
     * options:
     *   - critical
     *   - high
     *   - medium
     *   - low
     *   - none
     * ---
     *
     * [--format=<format>]
     * : Output format.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp toolkits vuln-scan
     *     wp toolkits vuln-scan --no-refresh --fail-on=critical --format=json
     *
     * @subcommand vuln-scan
     */
    public function vuln_scan($args, $assoc_args): void {
        $this->require_license(true);
        $format = (string) ($assoc_args['format'] ?? 'table');
        $fail_on = (string) ($assoc_args['fail-on'] ?? 'high');

        $report = tk_vulnerability_run_scan((bool) WP_CLI\Utils\get_flag_value($assoc_args, 'refresh', true));
        tk_update_option('vulnerability_scan_report', $report);

        $fields = $format === 'table'
            ? array('severity', 'component_type', 'component', 'installed', 'available', 'issue')
            : array('severity', 'component_type', 'component', 'installed', 'available', 'issue', 'recommendation', 'reference');
        $items = array();
        $failing = 0;
        foreach ($report['findings'] as $finding) {
            $item = array();
            foreach ($fields as $field) {
                $item[$field] = (string) ($finding[$field] ?? '');
            }
            $items[] = $item;
            if ($fail_on !== 'none' && tk_vulnerability_severity_rank($item['severity']) >= tk_vulnerability_severity_rank($fail_on)) {
                $failing++;
            }
        }
        WP_CLI\Utils\format_items($format, $items, $fields);

        if ($failing > 0) {
            WP_CLI::warning(sprintf('%d finding(s) at or above %s.', $failing, $fail_on));
            WP_CLI::halt(1);
        }
        $this->success($format, sprintf('%d finding(s); none at or above %s.', count($items), $fail_on === 'none' ? 'the failure level' : $fail_on));
    }

    /**
     * Compares WordPress core files with the WordPress.org checksums.
     *
     * ## OPTIONS
     *
     * [--format=<format>]
     * : Output format for altered files.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp toolkits fim-core
     *
     * @subcommand fim-core
     */
    public function fim_core($args, $assoc_args): void {
        $this->require_license();
        $result = tk_fim_core_scan();
        if (!$result['ok']) {
            WP_CLI::error($result['message']);
        }
        $format = (string) ($assoc_args['format'] ?? 'table');
        if (empty($result['files'])) {
            if ($format !== 'table') {
                WP_CLI\Utils\format_items($format, array(), array('file'));
            }
            $this->success($format, 'Core files match the WordPress.org checksums.');
            return;
        }
        $items = array_map(function ($file) { return array('file' => $file); }, $result['files']);
        WP_CLI\Utils\format_items($format, $items, array('file'));
        WP_CLI::warning(sprintf('%d core file(s) differ from the WordPress.org checksums.', count($items)));
        WP_CLI::halt(1);
    }

    /**
     * Compares plugin files with their WordPress.org release or the saved snapshot.
     *
     * ## OPTIONS
     *
     * [--accept]
     * : Make the current files of every plugin with findings the new reference. Review the findings first.
     *
     * [--all]
     * : List every plugin, not only those with findings.
     *
     * [--format=<format>]
     * : Output format. json and yaml include the file lists.
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     *   - yaml
     * ---
     *
     * ## EXAMPLES
     *
     *     wp toolkits fim-plugins
     *     wp toolkits fim-plugins --format=json
     *     wp toolkits fim-plugins --accept
     *
     * @subcommand fim-plugins
     */
    public function fim_plugins($args, $assoc_args): void {
        $this->require_license();
        $format = (string) ($assoc_args['format'] ?? 'table');
        $all = (bool) WP_CLI\Utils\get_flag_value($assoc_args, 'all', false);
        $report = !empty($assoc_args['accept']) ? tk_fim_plugins_accept() : tk_fim_plugins_run();

        $detailed = in_array($format, array('json', 'yaml'), true);
        $fields = array('plugin', 'version', 'compared_with', 'changed', 'added', 'missing', 'note');
        if ($detailed) {
            array_push($fields, 'changed_files', 'added_files', 'missing_files');
        }
        $items = array();
        $unchecked = 0;
        foreach ($report['plugins'] as $file => $row) {
            $unchecked += $row['mode'] === 'unchecked' ? 1 : 0;
            $counts = array();
            foreach (array('changed', 'added', 'missing') as $kind) {
                $counts[$kind] = (int) ($row[$kind . '_count'] ?? 0);
            }
            if (!$all && array_sum($counts) === 0 && $row['note'] === '' && $row['mode'] !== 'unchecked') {
                continue;
            }
            $item = array('plugin' => (string) $file, 'version' => $row['version'], 'compared_with' => $row['mode']) + $counts + array('note' => $row['note']);
            if ($detailed) {
                foreach (array('changed', 'added', 'missing') as $kind) {
                    $item[$kind . '_files'] = $row[$kind] ?? array();
                }
            }
            $items[] = $item;
        }
        if (!empty($items) || $format !== 'table') {
            WP_CLI\Utils\format_items($format, $items, $fields);
        }

        if ($unchecked > 0) {
            WP_CLI::warning(sprintf('%d plugin(s) could not be checked yet; run the scan again to continue.', $unchecked));
        }
        if ($report['issues'] > 0) {
            WP_CLI::warning(sprintf('%d plugin file issue(s) found. Review them, then run with --accept if they are expected.', $report['issues']));
            WP_CLI::halt(1);
        }
        $this->success($format, sprintf('%d plugin(s) checked; no file changes found.', count($report['plugins']) - $unchecked));
    }
}

/**
 * Restores access for an administrator who is locked out. Needs no license: every command only removes a restriction.
 */
class TK_CLI_Access_Command {

    /**
     * Shows the Tool Kits settings that can lock administrators out.
     *
     * ## EXAMPLES
     *
     *     wp toolkits access status
     */
    public function status($args, $assoc_args): void {
        $owner_id = (int) tk_get_option('toolkits_owner_user_id', 1);
        $owner = get_userdata($owner_id);
        $allowlist = tk_toolkits_ip_allowlist();
        $otp_roles = tk_get_option('otp_login_roles', array('administrator'));
        $rows = array(
            array('setting' => 'Hide Login', 'value' => tk_get_option('hide_login_enabled', 0) ? 'on: ' . tk_hide_login_custom_url() : 'off: ' . home_url('/wp-login.php')),
            array('setting' => 'Tool Kits owner-only', 'value' => (int) tk_get_option('toolkits_owner_only_enabled', 0) === 1 ? 'on: ' . ($owner ? $owner->user_login . ' (#' . $owner_id . ')' : 'user #' . $owner_id . ' does not exist') : 'off'),
            array('setting' => 'Tool Kits IP allowlist', 'value' => empty($allowlist) ? 'off' : implode(', ', $allowlist)),
            array('setting' => 'Email OTP', 'value' => tk_otp_enabled() ? 'on for ' . implode(', ', (array) $otp_roles) : 'off'),
            array('setting' => 'Blocked login IPs', 'value' => (string) count(tk_rate_limit_blocked_ips())),
        );
        WP_CLI\Utils\format_items('table', $rows, array('setting', 'value'));
    }

    /**
     * Lifts login blocks and lockouts for IP addresses.
     *
     * Removes the IP from the blocked list and ends its lockout, failed-attempt count and scanner-trap count.
     * The firewall IP blocklist is a setting and is not changed; a match is reported.
     *
     * ## OPTIONS
     *
     * <ip>...
     * : One or more IP addresses, as seen by the site.
     *
     * ## EXAMPLES
     *
     *     wp toolkits access unblock-ip 203.0.113.7
     *
     * @subcommand unblock-ip
     */
    public function unblock_ip($args, $assoc_args): void {
        $ips = array();
        foreach ($args as $ip) {
            $ip = trim((string) $ip);
            if (!filter_var($ip, FILTER_VALIDATE_IP)) {
                WP_CLI::error(sprintf('Not an IP address: %s', $ip));
            }
            $ips[] = $ip;
            // Keys use the address as the site received it; IPv6 can be written in several ways.
            $canonical = inet_ntop(inet_pton($ip));
            if (is_string($canonical) && $canonical !== $ip) {
                $ips[] = $canonical;
            }
        }
        $was_blocked = array_intersect($ips, array_keys(tk_rate_limit_blocked_ips()));
        tk_rate_limit_unblock_ips($ips);
        foreach ($ips as $ip) {
            foreach (array('tk_rl_', 'tk_rl_lock_', 'tk_rl_offense_', 'tk_404_scan_') as $prefix) {
                delete_transient($prefix . md5($ip));
            }
        }
        $firewall = tk_firewall_parse_lines((string) tk_get_option('firewall_ip_blocklist', ''));
        foreach ($args as $ip) {
            foreach ($firewall as $rule) {
                if (tk_ip_in_ranges(trim((string) $ip), array($rule))) {
                    WP_CLI::warning(sprintf('%s is still blocked by the firewall IP blocklist rule %s. Edit it under Tool Kits > Firewall.', $ip, $rule));
                }
            }
        }
        WP_CLI::success(sprintf('Lockouts cleared for %s%s.', implode(', ', $args), empty($was_blocked) ? '' : '; removed from the blocked list'));
    }

    /**
     * Shows the login URL, or turns Hide Login off so wp-login.php works again.
     *
     * ## OPTIONS
     *
     * [--disable]
     * : Turn Hide Login off.
     *
     * ## EXAMPLES
     *
     *     wp toolkits access hide-login
     *     wp toolkits access hide-login --disable
     *
     * @subcommand hide-login
     */
    public function hide_login($args, $assoc_args): void {
        if (!tk_get_option('hide_login_enabled', 0)) {
            WP_CLI::log('Hide Login is off. Login URL: ' . home_url('/wp-login.php'));
            return;
        }
        if (empty($assoc_args['disable'])) {
            WP_CLI::log('Login URL: ' . tk_hide_login_custom_url());
            return;
        }
        $slug = tk_hide_login_slug();
        tk_update_option('hide_login_enabled', 0);
        global $wp_rewrite;
        if ($slug !== '' && isset($wp_rewrite->non_wp_rules)) {
            unset($wp_rewrite->non_wp_rules["^{$slug}/?$"]);
        }
        if (!function_exists('save_mod_rewrite_rules') && is_file(ABSPATH . 'wp-admin/includes/misc.php')) {
            require_once ABSPATH . 'wp-admin/includes/misc.php'; // lets the flush rewrite .htaccess
        }
        tk_hide_login_flush_rewrite(false);
        WP_CLI::success('Hide Login is off. Login URL: ' . home_url('/wp-login.php') . '. Clear page/CDN caches if the login page is cached.');
    }

    /**
     * Turns off Tool Kits owner-only mode and empties the Tool Kits IP allowlist.
     *
     * Administrators can then open Tool Kits again. The previous values are printed so they can be restored.
     *
     * ## EXAMPLES
     *
     *     wp toolkits access reset
     */
    public function reset($args, $assoc_args): void {
        $owner_only = (int) tk_get_option('toolkits_owner_only_enabled', 0);
        $allowlist = (string) tk_get_option('toolkits_ip_allowlist', '');
        if ($owner_only !== 1 && trim($allowlist) === '') {
            WP_CLI::success('Owner-only mode is off and the IP allowlist is empty; nothing to reset.');
            return;
        }
        WP_CLI::log(sprintf('Previous: owner-only %s (owner user #%d); IP allowlist: %s', $owner_only === 1 ? 'on' : 'off', (int) tk_get_option('toolkits_owner_user_id', 1), trim($allowlist) === '' ? '(empty)' : preg_replace('/\s+/', ' ', trim($allowlist))));
        tk_update_options(array('toolkits_owner_only_enabled' => 0, 'toolkits_ip_allowlist' => ''));
        WP_CLI::success('Owner-only mode is off and the Tool Kits IP allowlist is empty.');
    }

    /**
     * Removes a user's authenticator app (TOTP) and recovery codes and ends their OTP lockout.
     *
     * The user signs in with a password, then email OTP when it applies to their role.
     *
     * ## OPTIONS
     *
     * <user>
     * : User ID, login or email.
     *
     * [--disable-email-otp]
     * : Also turn email OTP off for the whole site, for a user who cannot receive the email.
     *
     * ## EXAMPLES
     *
     *     wp toolkits access reset-2fa admin
     *     wp toolkits access reset-2fa 1 --disable-email-otp
     *
     * @subcommand reset-2fa
     */
    public function reset_2fa($args, $assoc_args): void {
        $id = (string) ($args[0] ?? '');
        $user = ctype_digit($id) ? get_user_by('id', (int) $id) : (get_user_by('login', $id) ?: get_user_by('email', $id));
        if (!$user) {
            WP_CLI::error(sprintf('User not found: %s', $id));
        }
        $had_app = !empty(tk_totp_config((int) $user->ID));
        tk_totp_delete_user((int) $user->ID);
        delete_transient(tk_otp_failure_key((int) $user->ID));
        if (!empty($assoc_args['disable-email-otp'])) {
            tk_update_option('otp_login_enabled', 0);
            WP_CLI::log('Email OTP is off for the whole site. Turn it on again under Tool Kits > OTP Login.');
        }
        WP_CLI::success(sprintf('%s: %s; OTP lockout cleared.', $user->user_login, $had_app ? 'authenticator app and recovery codes removed' : 'no authenticator app was set up'));
    }
}

WP_CLI::add_command('toolkits', 'TK_CLI_Command');
WP_CLI::add_command('toolkits access', 'TK_CLI_Access_Command');
