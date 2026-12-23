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

WP_CLI::add_command('toolkits', 'TK_CLI_Command');
