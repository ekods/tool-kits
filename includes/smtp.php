<?php
if (!defined('ABSPATH')) exit;

function tk_smtp_init() {
    add_action('admin_post_tk_smtp_save', 'tk_smtp_save');
    add_action('admin_post_tk_smtp_test', 'tk_smtp_test_send');
    add_action('admin_post_tk_smtp_test_log_clear', 'tk_smtp_test_log_clear');
    add_action('admin_post_tk_smtp_dns_scan', 'tk_smtp_dns_scan_handler');
    add_action('admin_post_tk_smtp_google_callback', 'tk_smtp_google_callback');
    add_action('admin_post_tk_smtp_google_disconnect', 'tk_smtp_google_disconnect');
    add_action('admin_post_tk_smtp_microsoft_callback', 'tk_smtp_microsoft_callback');
    add_action('admin_post_tk_smtp_microsoft_disconnect', 'tk_smtp_microsoft_disconnect');
    add_action('admin_post_tk_smtp_connection_test', 'tk_smtp_connection_test_handler');
    // Run late so this SMTP config wins if other plugins also hook phpmailer_init.
    add_action('phpmailer_init', 'tk_smtp_phpmailer_init', 99999);
    add_filter('wp_mail_from', 'tk_smtp_mail_from', 20);
    add_filter('wp_mail_from_name', 'tk_smtp_mail_from_name', 20);
    add_action('wp_mail_failed', 'tk_smtp_test_log_capture_wp_mail_error');
    // Every wp_mail() call starts a fresh attempt record, so results never describe an earlier message.
    add_filter('wp_mail', 'tk_smtp_attempt_begin', PHP_INT_MAX);
    // Last phpmailer_init callback: restore SMTP if a later plugin or theme switched PHPMailer away from it.
    add_action('phpmailer_init', 'tk_smtp_capture_transport_observer', PHP_INT_MAX);
    // Record what PHPMailer actually used, after the send.
    add_action('wp_mail_succeeded', 'tk_smtp_attempt_succeeded', PHP_INT_MAX);
    add_action('wp_mail_failed', 'tk_smtp_attempt_failed', PHP_INT_MAX);
}

function tk_smtp_enabled() {
    return (int) tk_get_option('smtp_enabled', 0) === 1;
}

function tk_smtp_is_phpmailer_compatible($phpmailer): bool {
    return is_object($phpmailer)
        && method_exists($phpmailer, 'isSMTP')
        && method_exists($phpmailer, 'setFrom')
        && method_exists($phpmailer, 'addReplyTo');
}

function tk_smtp_is_core_mail_flow(): bool {
    if (defined('DOING_CRON') && DOING_CRON) {
        return true;
    }

    if (!function_exists('wp_doing_cron')) {
        return false;
    }

    return wp_doing_cron();
}

function tk_smtp_normalize_email(string $email): string {
    $email = trim(strtolower($email));
    return is_email($email) ? $email : '';
}

function tk_smtp_force_from_address(string $current_from = ''): string {
    $force_from = (int) tk_get_option('smtp_force_from', 1) === 1;
    $from = tk_smtp_normalize_email((string) tk_get_option('smtp_from_email', ''));
    $username = tk_smtp_normalize_email((string) tk_get_option('smtp_username', ''));
    $current_from = tk_smtp_normalize_email($current_from);

    if ($force_from && $username !== '') {
        if ($from === '' || $from !== $username) {
            return $username;
        }
    }

    if ($from !== '') {
        return $from;
    }

    return $current_from;
}

function tk_smtp_provider_presets() {
    return array(
        'gmail' => array(
            'label' => 'Gmail (smtp.gmail.com)',
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'secure' => 'tls',
        ),
        'office365' => array(
            'label' => 'Microsoft 365 / Office 365 (smtp.office365.com)',
            'host' => 'smtp.office365.com',
            'port' => 587,
            'secure' => 'tls',
        ),
        'custom' => array(
            'label' => 'Other / Custom SMTP',
            'host' => '',
            'port' => 587,
            'secure' => 'tls',
        ),
    );
}

function tk_smtp_get_config() {
    $provider = tk_get_option('smtp_provider', 'gmail');
    $secure = tk_get_option('smtp_secure', 'tls');
    $host = tk_get_option('smtp_host', 'smtp.gmail.com');
    $port = (int) tk_get_option('smtp_port', 587);
    $force_from = (int) tk_get_option('smtp_force_from', 1) === 1;
    $return_path = (int) tk_get_option('smtp_return_path', 1) === 1;

    return array(
        'enabled' => tk_smtp_enabled(),
        'provider' => sanitize_key($provider),
        'host' => is_string($host) ? trim($host) : '',
        'port' => $port > 0 ? $port : 587,
        'secure' => in_array($secure, array('tls','ssl','tssl','none'), true) ? $secure : 'tls',
        'username' => (string) tk_get_option('smtp_username', ''),
        'password' => (string) tk_get_option('smtp_password', ''),
        'from_email' => tk_get_option('smtp_from_email', ''),
        'from_name' => tk_get_option('smtp_from_name', ''),
        'force_from' => $force_from,
        'return_path' => $return_path,
    );
}

/**
 * PHPMailer SMTPSecure value for a saved encryption setting: 'ssl' is implicit TLS (SMTPS, port 465),
 * 'tls' is STARTTLS (port 587/25). "TSSL (Auto)" picks by port; it used to always mean STARTTLS, which hangs on 465.
 */
function tk_smtp_effective_secure(string $secure, int $port): string {
    if ($secure === 'none') {
        return '';
    }
    if ($secure === 'tssl') {
        return $port === 465 ? 'ssl' : 'tls';
    }
    return $secure === 'ssl' ? 'ssl' : 'tls';
}

function tk_smtp_secure_label(string $secure): string {
    if ($secure === 'ssl') {
        return 'ssl (SMTPS)';
    }
    return $secure === 'tls' ? 'tls (STARTTLS)' : 'none';
}

/** Explains an encryption/port pair that cannot work. PHPMailer does not correct these, it waits until the timeout. */
function tk_smtp_port_secure_issue(int $port, string $secure): string {
    $effective = tk_smtp_effective_secure($secure, $port);
    if ($port === 465 && $effective !== 'ssl') {
        return __('Port 465 uses implicit SSL (SMTPS). With TLS (STARTTLS) or no encryption the client waits for a greeting the server never sends, until the connection times out. Choose SSL for port 465, or use port 587 with TLS.', 'tool-kits');
    }
    if (in_array($port, array(25, 587, 2525), true) && $effective === 'ssl') {
        return sprintf(__('Port %d expects STARTTLS. With SSL (SMTPS) the TLS handshake fails. Choose TLS for port %d, or use port 465 with SSL.', 'tool-kits'), $port, $port);
    }
    return '';
}

/** Seconds PHPMailer waits to connect and for each server reply. Its default of 300 s outlives most PHP request limits. */
function tk_smtp_timeout(): int {
    $timeout = function_exists('apply_filters') ? (int) apply_filters('tk_smtp_timeout', 30) : 30;
    return max(5, min(300, $timeout));
}

function tk_smtp_sender_domain(): string {
    $email = tk_smtp_force_from_address((string) get_option('admin_email'));
    if (is_email($email) && strpos($email, '@') !== false) {
        return strtolower((string) substr(strrchr($email, '@'), 1));
    }
    return strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
}

function tk_smtp_dns_txt_values(string $name): array {
    if (!function_exists('dns_get_record')) {
        return array();
    }
    $records = @dns_get_record($name, defined('DNS_TXT') ? DNS_TXT : 32768);
    if (!is_array($records)) {
        return array();
    }
    $values = array();
    foreach ($records as $record) {
        if (!is_array($record)) { continue; }
        $value = isset($record['txt']) ? (string) $record['txt'] : '';
        if ($value === '' && isset($record['entries']) && is_array($record['entries'])) {
            $value = implode('', array_map('strval', $record['entries']));
        }
        if ($value !== '') { $values[] = sanitize_text_field($value); }
    }
    return array_values(array_unique($values));
}

/**
 * DKIM selectors to try, best guess first: selectors of the mail host named in the SPF/MX records
 * (e.g. Hostinger signs with hostingermail-a, not google), then common generic selectors.
 */
function tk_smtp_dkim_selector_candidates(string $dns_text): array {
    $hosts = array(
        'hostinger' => array('hostingermail-a', 'hostingermail-b', 'hostingermail-c'),
        'google' => array('google'),
        'outlook' => array('selector1', 'selector2'),
        'zoho' => array('zmail', 'zoho'),
        'sendgrid' => array('s1', 's2'),
        'sendinblue' => array('mail'),
        'brevo' => array('mail'),
    );
    $candidates = array();
    foreach ($hosts as $needle => $selectors) {
        if (stripos($dns_text, $needle) !== false) {
            $candidates = array_merge($candidates, $selectors);
        }
    }
    $generic = array('default', 'dkim', 'mail', 'k1', 'selector1', 'selector2', 'google', 'hostingermail-a');
    return array_values(array_unique(array_merge($candidates, $generic)));
}

function tk_smtp_dkim_lookup(string $selector, string $domain): array {
    $name = $selector . '._domainkey.' . $domain;
    // An empty "p=" means the key was revoked, so only a published public key counts.
    $txt = array_values(array_filter(tk_smtp_dns_txt_values($name), function($value) {
        return (bool) preg_match('/(^|;)\s*p=[A-Za-z0-9+\/=\s]{20,}/', (string) $value);
    }));
    $cname = array();
    if (function_exists('dns_get_record')) {
        $cname = @dns_get_record($name, defined('DNS_CNAME') ? DNS_CNAME : 16);
        $cname = is_array($cname) ? $cname : array();
    }
    return array('txt' => $txt, 'cname' => !empty($cname) ? (string) ($cname[0]['target'] ?? '') : '');
}

function tk_smtp_dns_scan(string $domain, string $selector = ''): array {
    $domain = strtolower(trim($domain, ". \t\n\r\0\x0B"));
    $selector = sanitize_key($selector);
    if ($domain === '' || strlen($domain) > 253 || !preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
        return array('scanned_at' => time(), 'domain' => $domain, 'score' => 0, 'error' => 'Enter a valid sender domain.');
    }
    $root_txt = tk_smtp_dns_txt_values($domain);
    $dmarc_txt = tk_smtp_dns_txt_values('_dmarc.' . $domain);
    $spf = array_values(array_filter($root_txt, function($value) { return stripos((string) $value, 'v=spf1') === 0; }));
    $dmarc = array_values(array_filter($dmarc_txt, function($value) { return stripos((string) $value, 'v=DMARC1') === 0; }));
    $mx = function_exists('checkdnsrr') ? @checkdnsrr($domain, 'MX') : false;
    $mx_hosts = array();
    if ($mx && function_exists('dns_get_record')) {
        $mx_records = @dns_get_record($domain, defined('DNS_MX') ? DNS_MX : 16384);
        foreach (is_array($mx_records) ? $mx_records : array() as $record) {
            $mx_hosts[] = (string) ($record['target'] ?? '');
        }
    }

    // Try the requested selector first, then the mail host's own selectors, so a wrong guess is not reported as "no DKIM".
    $candidates = tk_smtp_dkim_selector_candidates(implode(' ', array_merge($spf, $mx_hosts)));
    $tried = $selector !== '' ? array_values(array_unique(array_merge(array($selector), $candidates))) : $candidates;
    $found_selector = '';
    $dkim = array('txt' => array(), 'cname' => '');
    foreach ($tried as $candidate) {
        $dkim = tk_smtp_dkim_lookup($candidate, $domain);
        if (!empty($dkim['txt']) || $dkim['cname'] !== '') {
            $found_selector = $candidate;
            break;
        }
    }
    $dkim_ok = $found_selector !== '';
    if ($dkim_ok) {
        // The public key itself is noise in the report; its prefix is enough to recognise it.
        $dkim_detail = !empty($dkim['txt']) ? preg_replace('/(p=[A-Za-z0-9+\/]{24})[A-Za-z0-9+\/=\s]+/', '$1… (public key published)', (string) reset($dkim['txt'])) : 'Selector ' . $found_selector . ' delegates through CNAME to ' . rtrim($dkim['cname'], '.') . '.';
        if ($selector !== '' && $found_selector !== $selector) {
            $dkim_detail = 'Found under selector ' . $found_selector . ' (selector ' . $selector . ' has no key). ' . $dkim_detail;
        }
    } else {
        $dkim_detail = 'No DKIM key found for selectors: ' . implode(', ', $tried) . '. Copy the DKIM record from your email host into DNS, or enter its selector.';
    }
    $selector = $found_selector !== '' ? $found_selector : $selector;
    $score = ($mx ? 25 : 0) + (!empty($spf) ? 25 : 0) + (!empty($dmarc) ? 25 : 0) + ($dkim_ok ? 25 : 0);
    $checks = array(
        array('label' => 'MX', 'ok' => (bool) $mx, 'detail' => $mx ? 'Mail exchange record found' . (!empty($mx_hosts) ? ': ' . implode(', ', array_filter($mx_hosts)) : '') . '.' : 'No MX record found.'),
        array('label' => 'SPF', 'ok' => !empty($spf), 'detail' => !empty($spf) ? reset($spf) : 'No v=spf1 TXT record found.'),
        array('label' => 'DMARC', 'ok' => !empty($dmarc), 'detail' => !empty($dmarc) ? reset($dmarc) : 'No v=DMARC1 TXT record found. Add this TXT record at your DNS provider, with a rua mailbox that exists. p=none only monitors; it does not block mail.', 'record' => empty($dmarc) ? '_dmarc.' . $domain . ' TXT "v=DMARC1; p=none; rua=mailto:dmarc@' . $domain . '"' : ''),
        array('label' => 'DKIM', 'ok' => $dkim_ok, 'detail' => $dkim_detail),
    );
    // Advisory rows do not change the readiness score; they flag records that exist but cannot pass or enforce.
    return array(
        'scanned_at' => time(),
        'domain' => $domain,
        'selector' => $selector,
        'score' => $score,
        'checks' => array_merge($checks, tk_smtp_dns_advisories($domain, $spf, $dmarc), tk_smtp_caa_checks((string) wp_parse_url(home_url('/'), PHP_URL_HOST))),
    );
}

/** SPF and DMARC findings that a "record found" check misses. */
function tk_smtp_dns_advisories(string $domain, array $spf, array $dmarc): array {
    $rows = array();
    if (count($spf) > 1) {
        $rows[] = array('label' => 'SPF count', 'ok' => false, 'advisory' => true, 'detail' => sprintf('%d v=spf1 records are published. Receivers treat more than one as a permanent error (SPF fails for every message). Merge them into one record.', count($spf)));
    }
    if (count($spf) === 1) {
        $seen = array();
        $lookups = tk_smtp_spf_lookup_count($domain, 0, $seen);
        $rows[] = array('label' => 'SPF lookups', 'ok' => $lookups <= 10, 'advisory' => true, 'detail' => sprintf('%d DNS lookups (include, a, mx, ptr, exists, redirect, counted through includes). The limit is 10; above it SPF fails.', $lookups));
    }
    if (!empty($dmarc)) {
        $record = (string) reset($dmarc);
        $policy = preg_match('/(?:^|;)\s*p\s*=\s*([a-z]+)/i', $record, $match) ? strtolower($match[1]) : '';
        $has_reports = (bool) preg_match('/(?:^|;)\s*rua\s*=/i', $record);
        if ($policy === 'none') {
            $detail = 'p=none is monitoring only: receivers do not quarantine or reject mail that fails, and the record does not prove that SPF or DKIM pass or align for your messages.';
        } elseif ($policy !== '') {
            $detail = 'p=' . $policy . ': receivers quarantine or reject mail that fails DMARC alignment.';
        } else {
            $detail = 'No valid p= policy tag found.';
        }
        if (!$has_reports) {
            $detail .= ' No rua= address is set, so no aggregate reports show whether real mail passes.';
        }
        $rows[] = array('label' => 'DMARC policy', 'ok' => in_array($policy, array('quarantine', 'reject'), true) && $has_reports, 'advisory' => true, 'detail' => $detail);
    }
    return $rows;
}

/** CAA belongs to the website certificate, so it is looked up for the site host rather than the sender domain. */
function tk_smtp_caa_checks(string $host): array {
    $host = strtolower(rtrim($host, '.'));
    if (!function_exists('dns_get_record') || !defined('DNS_CAA') || strpos($host, '.') === false || filter_var($host, FILTER_VALIDATE_IP)) {
        return array();
    }
    // Certificate authorities use the closest CAA set, climbing from the host to its parent domains.
    $labels = explode('.', $host);
    while (count($labels) >= 2) {
        $name = implode('.', $labels);
        $records = @dns_get_record($name, DNS_CAA);
        if (!is_array($records)) {
            return array(tk_smtp_caa_row($host, $name, null));
        }
        $records = array_values(array_filter($records, function($record) { return ($record['type'] ?? '') === 'CAA'; }));
        if (!empty($records)) {
            return array(tk_smtp_caa_row($host, $name, $records));
        }
        array_shift($labels);
    }
    return array(tk_smtp_caa_row($host, $host, array()));
}

/** $records is null when the lookup failed, which must not be reported as a missing record. */
function tk_smtp_caa_row(string $host, string $name, ?array $records): array {
    $row = array('label' => 'CAA (website)', 'ok' => false, 'advisory' => true);
    if ($records === null) {
        return $row + array('detail' => 'CAA lookup failed for ' . $name . '. Run the check again.');
    }
    if (empty($records)) {
        return $row + array(
            'detail' => 'No CAA record found for ' . $host . '. Example for a site that uses only Let\'s Encrypt. Before adding it, replace the issuer or add one record for each certificate authority you use, including your CDN\'s: an authority that is not listed cannot issue or renew certificates.',
            'record' => preg_replace('/^www\./', '', $host) . ' CAA 0 issue "letsencrypt.org"',
        );
    }
    $values = array();
    foreach ($records as $record) {
        $tag = strtolower((string) ($record['tag'] ?? ''));
        $row['ok'] = $row['ok'] || $tag === 'issue';
        $values[] = sanitize_text_field($tag . ' "' . ($record['value'] ?? '') . '"');
    }
    return $row + array('detail' => $name . ': ' . implode(', ', $values) . ($row['ok'] ? '' : '. No issue tag, so regular certificates are not restricted.'));
}

/** Count SPF terms that cost a DNS lookup, following include/redirect, capped to stay cheap. */
function tk_smtp_spf_lookup_count(string $domain, int $depth, array &$seen): int {
    $domain = strtolower(rtrim($domain, '.'));
    if ($depth > 10 || isset($seen[$domain]) || count($seen) >= 20) {
        return 0;
    }
    $seen[$domain] = true;
    $records = array_values(array_filter(tk_smtp_dns_txt_values($domain), function($value) {
        return stripos((string) $value, 'v=spf1') === 0;
    }));
    if (empty($records)) {
        return 0;
    }
    $count = 0;
    foreach (preg_split('/\s+/', (string) $records[0]) as $term) {
        $term = strtolower(ltrim((string) $term, '+-~?'));
        if (preg_match('/^(?:include:|redirect=)(.+)$/', $term, $match)) {
            $count += 1 + tk_smtp_spf_lookup_count($match[1], $depth + 1, $seen);
        } elseif (preg_match('/^(?:a|mx|ptr|exists)(?:[:\/]|$)/', $term)) {
            $count++;
        }
    }
    return $count;
}

function tk_smtp_dns_scan_handler(): void {
    tk_require_admin_post('tk_smtp_dns_scan');
    $domain = isset($_POST['smtp_dns_domain']) ? sanitize_text_field(wp_unslash($_POST['smtp_dns_domain'])) : tk_smtp_sender_domain();
    $selector = isset($_POST['smtp_dkim_selector']) ? sanitize_key(wp_unslash($_POST['smtp_dkim_selector'])) : '';
    tk_update_option('smtp_dkim_selector', $selector);
    tk_update_option('smtp_dns_report', tk_smtp_dns_scan($domain, $selector));
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-smtp', 'tk_smtp_dns' => 'scanned'), admin_url('admin.php')) . '#deliverability');
    exit;
}

function tk_smtp_render_dns_panel(array $report): void {
    $domain = !empty($report['domain']) ? (string) $report['domain'] : tk_smtp_sender_domain();
    $selector = !empty($report['selector']) ? (string) $report['selector'] : (string) tk_get_option('smtp_dkim_selector', '');
    if ($selector === '') {
        $provider = sanitize_key((string) tk_get_option('smtp_provider', 'custom'));
        $selector = $provider === 'gmail' ? 'google' : ($provider === 'office365' ? 'selector1' : '');
    }
    ?>
    <div class="tk-card tk-tab-panel" data-panel-id="deliverability">
        <h2>Email Deliverability</h2>
        <p class="description">Run an on-demand DNS review for the sender domain. No DNS checks run during mail delivery or frontend requests.</p>
        <form class="tk-dns-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <?php tk_nonce_field('tk_smtp_dns_scan'); ?><input type="hidden" name="action" value="tk_smtp_dns_scan">
            <label for="tk-smtp-dns-domain"><span>Sender domain</span>
                <input type="text" id="tk-smtp-dns-domain" class="tk-input" name="smtp_dns_domain" value="<?php echo esc_attr($domain); ?>" required autocomplete="off" spellcheck="false">
            </label>
            <label for="tk-smtp-dkim-selector"><span>DKIM selector <span class="description" style="font-weight:400;">(optional)</span></span>
                <input type="text" id="tk-smtp-dkim-selector" class="tk-input" name="smtp_dkim_selector" value="<?php echo esc_attr($selector); ?>" placeholder="auto-detect" autocomplete="off" spellcheck="false">
            </label>
            <button type="submit" class="button button-primary">Run DNS Check</button>
        </form>
        <?php if (!empty($report['error'])) : ?><?php tk_notice((string) $report['error'], 'error'); ?><?php elseif (!empty($report)) : ?>
            <?php $score = (int) ($report['score'] ?? 0); ?>
            <div class="tk-dns-summary">
                <strong>Delivery readiness:</strong>
                <span class="tk-badge <?php echo $score >= 100 ? 'tk-on' : 'tk-warn'; ?>"><?php echo esc_html((string) $score); ?>%</span>
                <span class="description"><?php echo esc_html((string) ($report['domain'] ?? '')); ?><?php if (!empty($report['selector'])) : ?> · DKIM selector <code><?php echo esc_html((string) $report['selector']); ?></code><?php endif; ?><?php if (!empty($report['scanned_at'])) : ?> · <?php echo esc_html(date_i18n('M d, Y H:i', (int) $report['scanned_at'])); ?><?php endif; ?></span>
            </div>
            <div class="tk-table-scroll">
                <table class="widefat striped tk-dns-table"><thead><tr><th>Check</th><th>Status</th><th>DNS result</th></tr></thead><tbody>
                <?php foreach (($report['checks'] ?? array()) as $check) : ?><tr><td><?php echo esc_html((string) ($check['label'] ?? '')); ?></td><td><span class="tk-badge <?php echo !empty($check['ok']) ? 'tk-on' : 'tk-warn'; ?>"><?php echo !empty($check['ok']) ? (!empty($check['advisory']) ? 'OK' : 'Found') : 'Review'; ?></span></td><td><?php echo esc_html((string) ($check['detail'] ?? '')); ?><?php if (!empty($check['record'])) : ?><br><code style="user-select:all;overflow-wrap:anywhere;"><?php echo esc_html((string) $check['record']); ?></code><?php endif; ?></td></tr><?php endforeach; ?>
                </tbody></table>
            </div>
            <p class="description" style="margin-top:10px;">The readiness score counts published MX, SPF, DKIM and DMARC records. It does not show whether a sent message passes SPF, DKIM or DMARC: check the Authentication-Results header of a received copy, and cPanel Track Delivery for what happened after the SMTP server accepted it. DNS presence does not guarantee inbox placement.</p>
        <?php else : ?><p class="description">No DNS report yet.</p><?php endif; ?>
    </div>
    <?php
}

/**
 * Last OAuth refresh failure for 'gmail' or 'microsoft'. A stored refresh token alone does not prove
 * the connection still works: it can be revoked, or expire after 7 days for a Google app in Testing.
 */
function tk_smtp_oauth_error(string $provider): string {
    return (string) tk_get_option('smtp_' . $provider . '_auth_error', '');
}

function tk_smtp_set_oauth_error(string $provider, string $message): void {
    tk_update_option('smtp_' . $provider . '_auth_error', $message);
}

/** Per-request note explaining why the current send cannot authenticate, merged into the wp_mail error. */
function tk_smtp_auth_note(?string $value = null): string {
    static $note = '';
    if (func_num_args() > 0) {
        $note = (string) $value;
    }
    return $note;
}

/** Actionable advice for PHPMailer's generic "Could not authenticate", based on the saved provider. */
function tk_smtp_auth_hint(array $config): string {
    $host = strtolower((string) $config['host']);
    if ($config['provider'] === 'gmail') {
        return __('Reconnect Google in Tool Kits → SMTP. If the Google Cloud OAuth app is in Testing status, its refresh tokens expire after 7 days: set Publishing status to In production (or Internal for Workspace) and reconnect.', 'tool-kits');
    }
    if ($config['provider'] === 'office365') {
        return __('Reconnect Microsoft in Tool Kits → SMTP, and make sure the tenant granted SMTP.Send and Authenticated SMTP is enabled for this mailbox.', 'tool-kits');
    }
    if ($config['password'] === '') {
        return __('No SMTP password is saved. Enter the password and save the settings.', 'tool-kits');
    }
    if (preg_match('/(^|\.)(gmail|googlemail)\.com$/', $host)) {
        return __('Google does not accept the normal account password over SMTP. Use a 16-character App Password (requires 2-Step Verification) or switch to the Gmail OAuth provider.', 'tool-kits');
    }
    if (preg_match('/(^|\.)(office365|outlook)\.com$/', $host)) {
        return __('Microsoft disables password SMTP AUTH on most tenants. Switch to the Microsoft 365 OAuth provider or ask the admin to enable Authenticated SMTP for this mailbox.', 'tool-kits');
    }
    return __('Check that the username is the full mailbox address, re-type the password (it may have changed), and pair port 587 with TLS or port 465 with SSL.', 'tool-kits');
}

function tk_smtp_google_redirect_uri(): string {
    return admin_url('admin-post.php?action=tk_smtp_google_callback');
}

function tk_smtp_google_is_connected(): bool {
    return (string) tk_get_option('smtp_gmail_refresh_token', '') !== ''
        && is_email((string) tk_get_option('smtp_gmail_email', ''));
}

function tk_smtp_google_auth_url(): string {
    $client_id = trim((string) tk_get_option('smtp_gmail_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_gmail_client_secret', ''));
    if ($client_id === '' || $client_secret === '') {
        return '';
    }

    return add_query_arg(array(
        'client_id' => $client_id,
        'redirect_uri' => tk_smtp_google_redirect_uri(),
        'response_type' => 'code',
        'scope' => 'https://mail.google.com/ openid email',
        'access_type' => 'offline',
        'prompt' => 'consent',
        'include_granted_scopes' => 'true',
        'state' => wp_create_nonce('tk_smtp_google_oauth'),
    ), 'https://accounts.google.com/o/oauth2/v2/auth');
}

function tk_smtp_google_admin_redirect(string $status): void {
    wp_safe_redirect(add_query_arg(array(
        'page' => 'tool-kits-smtp',
        'tk_google_auth' => sanitize_key($status),
    ), admin_url('admin.php')));
    exit;
}

function tk_smtp_google_token_request(array $body) {
    $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
        'timeout' => 20,
        'headers' => array('Accept' => 'application/json'),
        'body' => $body,
    ));

    if (is_wp_error($response)) {
        return $response;
    }

    $status = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status < 200 || $status >= 300 || !is_array($data) || empty($data['access_token'])) {
        $message = is_array($data) && !empty($data['error_description'])
            ? sanitize_text_field((string) $data['error_description'])
            : __('Google did not return a valid OAuth access token.', 'tool-kits');
        return new WP_Error('tk_smtp_google_token_error', $message);
    }

    return $data;
}

function tk_smtp_google_store_tokens(array $tokens): void {
    if (!empty($tokens['access_token'])) {
        tk_update_option('smtp_gmail_access_token', sanitize_text_field((string) $tokens['access_token']));
    }
    if (!empty($tokens['refresh_token'])) {
        tk_update_option('smtp_gmail_refresh_token', sanitize_text_field((string) $tokens['refresh_token']));
    }
    $expires_in = isset($tokens['expires_in']) ? max(60, (int) $tokens['expires_in']) : 3600;
    tk_update_option('smtp_gmail_token_expires_at', time() + $expires_in - 60);
    tk_smtp_set_oauth_error('gmail', '');
}

function tk_smtp_google_fetch_email(string $access_token): string {
    $response = wp_remote_get('https://www.googleapis.com/oauth2/v3/userinfo', array(
        'timeout' => 15,
        'headers' => array(
            'Accept' => 'application/json',
            'Authorization' => 'Bearer ' . $access_token,
        ),
    ));
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return '';
    }
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    return is_array($data) && !empty($data['email']) ? sanitize_email((string) $data['email']) : '';
}

function tk_smtp_google_callback(): void {
    if (!tk_is_admin_user()) {
        wp_die(esc_html__('Forbidden', 'tool-kits'), '', array('response' => 403));
    }

    $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
    if ($state === '' || !wp_verify_nonce($state, 'tk_smtp_google_oauth')) {
        tk_smtp_google_admin_redirect('invalid_state');
    }
    if (!empty($_GET['error'])) {
        tk_smtp_google_admin_redirect('denied');
    }

    $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
    $client_id = trim((string) tk_get_option('smtp_gmail_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_gmail_client_secret', ''));
    if ($code === '' || $client_id === '' || $client_secret === '') {
        tk_smtp_google_admin_redirect('missing_credentials');
    }

    $tokens = tk_smtp_google_token_request(array(
        'code' => $code,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri' => tk_smtp_google_redirect_uri(),
        'grant_type' => 'authorization_code',
    ));
    if (is_wp_error($tokens)) {
        tk_log('Gmail OAuth callback failed: ' . $tokens->get_error_message());
        tk_smtp_google_admin_redirect('token_error');
    }

    tk_smtp_google_store_tokens($tokens);
    $email = tk_smtp_google_fetch_email((string) $tokens['access_token']);
    if ($email === '') {
        tk_smtp_google_admin_redirect('email_error');
    }

    tk_update_option('smtp_gmail_email', $email);
    tk_update_option('smtp_username', $email);
    if ((int) tk_get_option('smtp_force_from', 1) === 1 || !is_email((string) tk_get_option('smtp_from_email', ''))) {
        tk_update_option('smtp_from_email', $email);
    }
    tk_smtp_google_admin_redirect('connected');
}

function tk_smtp_google_disconnect(): void {
    tk_require_admin_post('tk_smtp_google_disconnect');
    $email = (string) tk_get_option('smtp_gmail_email', '');
    if ($email !== '' && (string) tk_get_option('smtp_username', '') === $email) {
        tk_update_option('smtp_username', '');
    }
    tk_smtp_set_oauth_error('gmail', '');
    tk_update_option('smtp_gmail_access_token', '');
    tk_update_option('smtp_gmail_refresh_token', '');
    tk_update_option('smtp_gmail_token_expires_at', 0);
    tk_update_option('smtp_gmail_email', '');
    tk_smtp_google_admin_redirect('disconnected');
}

function tk_smtp_google_access_token() {
    $access_token = trim((string) tk_get_option('smtp_gmail_access_token', ''));
    $expires_at = (int) tk_get_option('smtp_gmail_token_expires_at', 0);
    if ($access_token !== '' && $expires_at > time()) {
        return $access_token;
    }

    $refresh_token = trim((string) tk_get_option('smtp_gmail_refresh_token', ''));
    $client_id = trim((string) tk_get_option('smtp_gmail_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_gmail_client_secret', ''));
    if ($refresh_token === '' || $client_id === '' || $client_secret === '') {
        return new WP_Error('tk_smtp_google_not_connected', __('Gmail OAuth is not connected.', 'tool-kits'));
    }

    $tokens = tk_smtp_google_token_request(array(
        'refresh_token' => $refresh_token,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'grant_type' => 'refresh_token',
    ));
    if (is_wp_error($tokens)) {
        tk_smtp_set_oauth_error('gmail', $tokens->get_error_message());
        return $tokens;
    }
    tk_smtp_google_store_tokens($tokens);
    return (string) $tokens['access_token'];
}

function tk_smtp_oauth_provider(string $email, string $access_token) {
    if (
        !interface_exists('PHPMailer\\PHPMailer\\OAuthTokenProvider')
        && defined('ABSPATH')
        && defined('WPINC')
    ) {
        $interface_file = ABSPATH . WPINC . '/PHPMailer/OAuthTokenProvider.php';
        if (is_readable($interface_file)) {
            require_once $interface_file;
        }
    }
    if (!interface_exists('PHPMailer\\PHPMailer\\OAuthTokenProvider')) {
        return null;
    }

    return new class($email, $access_token) implements \PHPMailer\PHPMailer\OAuthTokenProvider {
        private $email;
        private $access_token;

        public function __construct(string $email, string $access_token) {
            $this->email = $email;
            $this->access_token = $access_token;
        }

        public function getOauth64() {
            return base64_encode('user=' . $this->email . "\001auth=Bearer " . $this->access_token . "\001\001");
        }
    };
}

function tk_smtp_microsoft_tenant(): string {
    $tenant = trim((string) tk_get_option('smtp_microsoft_tenant_id', 'common'));
    return $tenant !== '' ? preg_replace('/[^a-zA-Z0-9._-]/', '', $tenant) : 'common';
}

function tk_smtp_microsoft_redirect_uri(): string {
    return admin_url('admin-post.php?action=tk_smtp_microsoft_callback');
}

function tk_smtp_microsoft_is_connected(): bool {
    return (string) tk_get_option('smtp_microsoft_refresh_token', '') !== ''
        && is_email((string) tk_get_option('smtp_microsoft_email', ''));
}

function tk_smtp_microsoft_auth_url(): string {
    $client_id = trim((string) tk_get_option('smtp_microsoft_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_microsoft_client_secret', ''));
    $email = sanitize_email((string) tk_get_option('smtp_microsoft_email', ''));
    if ($client_id === '' || $client_secret === '' || $email === '') {
        return '';
    }

    return add_query_arg(array(
        'client_id' => $client_id,
        'redirect_uri' => tk_smtp_microsoft_redirect_uri(),
        'response_type' => 'code',
        'response_mode' => 'query',
        'scope' => 'openid email offline_access https://outlook.office.com/SMTP.Send',
        'prompt' => 'select_account',
        'login_hint' => $email,
        'state' => wp_create_nonce('tk_smtp_microsoft_oauth'),
    ), 'https://login.microsoftonline.com/' . rawurlencode(tk_smtp_microsoft_tenant()) . '/oauth2/v2.0/authorize');
}

function tk_smtp_microsoft_token_request(array $body) {
    $response = wp_remote_post(
        'https://login.microsoftonline.com/' . rawurlencode(tk_smtp_microsoft_tenant()) . '/oauth2/v2.0/token',
        array(
            'timeout' => 20,
            'headers' => array('Accept' => 'application/json'),
            'body' => $body,
        )
    );
    if (is_wp_error($response)) {
        return $response;
    }

    $status = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    if ($status < 200 || $status >= 300 || !is_array($data) || empty($data['access_token'])) {
        $message = is_array($data) && !empty($data['error_description'])
            ? sanitize_text_field((string) $data['error_description'])
            : __('Microsoft did not return a valid OAuth access token.', 'tool-kits');
        return new WP_Error('tk_smtp_microsoft_token_error', $message);
    }
    return $data;
}

function tk_smtp_microsoft_store_tokens(array $tokens): void {
    if (!empty($tokens['access_token'])) {
        tk_update_option('smtp_microsoft_access_token', sanitize_text_field((string) $tokens['access_token']));
    }
    if (!empty($tokens['refresh_token'])) {
        tk_update_option('smtp_microsoft_refresh_token', sanitize_text_field((string) $tokens['refresh_token']));
    }
    $expires_in = isset($tokens['expires_in']) ? max(60, (int) $tokens['expires_in']) : 3600;
    tk_update_option('smtp_microsoft_token_expires_at', time() + $expires_in - 60);
    tk_smtp_set_oauth_error('microsoft', '');
}

function tk_smtp_microsoft_admin_redirect(string $status): void {
    wp_safe_redirect(add_query_arg(array(
        'page' => 'tool-kits-smtp',
        'tk_microsoft_auth' => sanitize_key($status),
    ), admin_url('admin.php')));
    exit;
}

function tk_smtp_microsoft_callback(): void {
    if (!tk_is_admin_user()) {
        wp_die(esc_html__('Forbidden', 'tool-kits'), '', array('response' => 403));
    }
    $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
    if ($state === '' || !wp_verify_nonce($state, 'tk_smtp_microsoft_oauth')) {
        tk_smtp_microsoft_admin_redirect('invalid_state');
    }
    if (!empty($_GET['error'])) {
        tk_smtp_microsoft_admin_redirect('denied');
    }

    $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
    $client_id = trim((string) tk_get_option('smtp_microsoft_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_microsoft_client_secret', ''));
    if ($code === '' || $client_id === '' || $client_secret === '') {
        tk_smtp_microsoft_admin_redirect('missing_credentials');
    }

    $tokens = tk_smtp_microsoft_token_request(array(
        'code' => $code,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'redirect_uri' => tk_smtp_microsoft_redirect_uri(),
        'grant_type' => 'authorization_code',
        'scope' => 'openid email offline_access https://outlook.office.com/SMTP.Send',
    ));
    if (is_wp_error($tokens)) {
        tk_log('Microsoft OAuth callback failed: ' . $tokens->get_error_message());
        tk_smtp_microsoft_admin_redirect('token_error');
    }
    tk_smtp_microsoft_store_tokens($tokens);
    $email = sanitize_email((string) tk_get_option('smtp_microsoft_email', ''));
    tk_update_option('smtp_username', $email);
    if ((int) tk_get_option('smtp_force_from', 1) === 1 || !is_email((string) tk_get_option('smtp_from_email', ''))) {
        tk_update_option('smtp_from_email', $email);
    }
    tk_smtp_microsoft_admin_redirect('connected');
}

function tk_smtp_microsoft_disconnect(): void {
    tk_require_admin_post('tk_smtp_microsoft_disconnect');
    // Connecting copied the mailbox into smtp_username; without a token SMTP would keep using it.
    $email = (string) tk_get_option('smtp_microsoft_email', '');
    if ($email !== '' && (string) tk_get_option('smtp_username', '') === $email) {
        tk_update_option('smtp_username', '');
    }
    tk_smtp_set_oauth_error('microsoft', '');
    tk_update_option('smtp_microsoft_access_token', '');
    tk_update_option('smtp_microsoft_refresh_token', '');
    tk_update_option('smtp_microsoft_token_expires_at', 0);
    tk_smtp_microsoft_admin_redirect('disconnected');
}

function tk_smtp_microsoft_access_token() {
    $access_token = trim((string) tk_get_option('smtp_microsoft_access_token', ''));
    $expires_at = (int) tk_get_option('smtp_microsoft_token_expires_at', 0);
    if ($access_token !== '' && $expires_at > time()) {
        return $access_token;
    }

    $refresh_token = trim((string) tk_get_option('smtp_microsoft_refresh_token', ''));
    $client_id = trim((string) tk_get_option('smtp_microsoft_client_id', ''));
    $client_secret = trim((string) tk_get_option('smtp_microsoft_client_secret', ''));
    if ($refresh_token === '' || $client_id === '' || $client_secret === '') {
        return new WP_Error('tk_smtp_microsoft_not_connected', __('Microsoft OAuth is not connected.', 'tool-kits'));
    }
    $tokens = tk_smtp_microsoft_token_request(array(
        'refresh_token' => $refresh_token,
        'client_id' => $client_id,
        'client_secret' => $client_secret,
        'grant_type' => 'refresh_token',
        'scope' => 'openid email offline_access https://outlook.office.com/SMTP.Send',
    ));
    if (is_wp_error($tokens)) {
        tk_smtp_set_oauth_error('microsoft', $tokens->get_error_message());
        return $tokens;
    }
    tk_smtp_microsoft_store_tokens($tokens);
    return (string) $tokens['access_token'];
}

function tk_smtp_phpmailer_init($phpmailer = null) {
    if (!tk_smtp_enabled()) {
        return;
    }

    if (!tk_smtp_is_phpmailer_compatible($phpmailer)) {
        tk_log('SMTP hook received an incompatible mailer instance; skipping override.');
        return;
    }

    tk_smtp_apply_config($phpmailer, tk_smtp_get_config());
}

/** Configure a PHPMailer instance from saved settings. Shared by every wp_mail() send, the test email and the connection check. */
function tk_smtp_apply_config($phpmailer, array $config): void {
    tk_smtp_auth_note('');
    if ($config['host'] === '') {
        // Returning here used to leave wp_mail()'s isMail() in place, so mail silently left through PHP mail().
        // Staying on SMTP with no host makes the send fail with an explanation instead.
        tk_smtp_auth_note(__('SMTP Delivery is enabled but no SMTP host is saved, so the message was not sent. Enter the SMTP host in Tool Kits → SMTP.', 'tool-kits'));
    }

    $phpmailer->isSMTP();
    $phpmailer->Host = $config['host'];
    $phpmailer->Port = $config['port'];
    $phpmailer->Timeout = tk_smtp_timeout();
    if (method_exists($phpmailer, 'getSMTPInstance')) {
        $smtp = $phpmailer->getSMTPInstance();
        if (is_object($smtp) && property_exists($smtp, 'Timelimit')) {
            // Reply wait limit; PHPMailer's Timeout alone does not shorten it.
            $smtp->Timelimit = tk_smtp_timeout();
        }
    }

    if ($config['force_from'] && is_email($config['username'])) {
        $original_from = $phpmailer->From;
        $original_from_name = $phpmailer->FromName;
        $forced_from = tk_smtp_force_from_address($original_from);
        if ($forced_from !== '' && tk_smtp_normalize_email($original_from) !== $forced_from) {
            $phpmailer->setFrom($config['username'], $phpmailer->FromName, false);
            if (
                is_email($original_from)
                && method_exists($phpmailer, 'getReplyToAddresses')
            ) {
                $reply_to = $phpmailer->getReplyToAddresses();
                if (empty($reply_to)) {
                    $phpmailer->addReplyTo($original_from, $original_from_name);
                }
            }
        }
    }

    $phpmailer->SMTPSecure = tk_smtp_effective_secure($config['secure'], (int) $config['port']);

    $phpmailer->SMTPAutoTLS = true;
    $oauth = in_array($config['provider'], array('gmail', 'office365'), true);
    // Gmail and Microsoft 365 always require authentication, even after the OAuth connection was removed.
    $phpmailer->SMTPAuth = $oauth || $config['username'] !== '';

    if ($phpmailer->SMTPAuth) {
        $phpmailer->Username = $config['username'];
        if ($oauth) {
            $label = $config['provider'] === 'gmail' ? 'Google' : 'Microsoft';
            $phpmailer->AuthType = 'XOAUTH2';
            $access_token = $config['username'] === ''
                ? new WP_Error('tk_smtp_oauth_not_connected', sprintf(__('%s OAuth is not connected.', 'tool-kits'), $label))
                : ($config['provider'] === 'gmail' ? tk_smtp_google_access_token() : tk_smtp_microsoft_access_token());
            if (is_wp_error($access_token)) {
                tk_log($label . ' OAuth token error: ' . $access_token->get_error_message());
                tk_smtp_auth_note(sprintf(__('%1$s OAuth token unavailable: %2$s', 'tool-kits'), $label, $access_token->get_error_message()));
            } else {
                $oauth_provider = tk_smtp_oauth_provider($config['username'], $access_token);
                if ($oauth_provider !== null && method_exists($phpmailer, 'setOAuth')) {
                    $phpmailer->setOAuth($oauth_provider);
                } else {
                    tk_log('SMTP OAuth requires PHPMailer OAuthTokenProvider support.');
                    tk_smtp_auth_note(__('This WordPress version\'s PHPMailer has no OAuth support (OAuthTokenProvider). Update WordPress to 6.x or use password SMTP.', 'tool-kits'));
                }
            }
        } else {
            // Always overwrite: PHPMailer is reused for every wp_mail() in a request, so an earlier value could linger.
            $phpmailer->AuthType = '';
            $phpmailer->Password = $config['password'];
        }
    }

    if ($config['return_path'] && is_email($phpmailer->From)) {
        $phpmailer->Sender = $phpmailer->From;
    }
}

function tk_smtp_mail_from($current) {
    if (!tk_smtp_enabled()) {
        return $current;
    }
    $from = tk_smtp_force_from_address((string) $current);
    if ($from !== '') {
        return $from;
    }
    return $current;
}

function tk_smtp_mail_from_name($current) {
    if (!tk_smtp_enabled()) {
        return $current;
    }
    $name = tk_get_option('smtp_from_name', '');
    return $name !== '' ? $name : $current;
}

function tk_render_smtp_page() {
    if (!tk_is_admin_user()) {
        return;
    }

    $opts = array(
        'smtp_enabled' => tk_get_option('smtp_enabled', 0),
        'smtp_provider' => tk_get_option('smtp_provider', 'gmail'),
        'smtp_host' => tk_get_option('smtp_host', 'smtp.gmail.com'),
        'smtp_port' => tk_get_option('smtp_port', 587),
        'smtp_secure' => tk_get_option('smtp_secure', 'tls'),
        'smtp_username' => tk_get_option('smtp_username', ''),
        'smtp_from_email' => tk_get_option('smtp_from_email', ''),
        'smtp_from_name' => tk_get_option('smtp_from_name', ''),
        'smtp_force_from' => tk_get_option('smtp_force_from', 1),
        'smtp_return_path' => tk_get_option('smtp_return_path', 1),
        'smtp_gmail_client_id' => tk_get_option('smtp_gmail_client_id', ''),
        'smtp_gmail_email' => tk_get_option('smtp_gmail_email', ''),
        'smtp_microsoft_client_id' => tk_get_option('smtp_microsoft_client_id', ''),
        'smtp_microsoft_tenant_id' => tk_get_option('smtp_microsoft_tenant_id', 'common'),
        'smtp_microsoft_email' => tk_get_option('smtp_microsoft_email', ''),
    );

    $presets = tk_smtp_provider_presets();
    $from_username_aligned = tk_smtp_from_username_match();
    $last_failure_reason = tk_smtp_test_log_last_failure_reason();
    $provider_notes = array(
        'gmail' => '<ul class="tk-note-list"><li>' . __('Create a Web application OAuth client in Google Cloud Console.', 'tool-kits') . '</li><li>' . __('Add the Authorized redirect URI shown below, save the settings, then authorize your Google account.', 'tool-kits') . '</li><li>' . __('No Gmail password or app password is stored.', 'tool-kits') . '</li></ul>',
        'office365' => '<ul class="tk-note-list"><li>' . __('Register a Web application in Microsoft Entra ID and add the redirect URI shown below.', 'tool-kits') . '</li><li>' . __('Enable Authenticated SMTP for the mailbox and grant the delegated SMTP.Send permission.', 'tool-kits') . '</li><li>' . __('Tool Kits uses OAuth 2.0; the mailbox password is not stored.', 'tool-kits') . '</li></ul>',
        'custom' => '<ul class="tk-note-list"><li>' . __('Use the SMTP host, port, encryption, username, and password supplied by your provider.', 'tool-kits') . '</li><li>' . __('Custom SMTP uses password authentication because authorization endpoints and scopes differ between providers.', 'tool-kits') . '</li></ul>',
    );
    $saved = isset($_GET['tk_saved']) ? sanitize_key($_GET['tk_saved']) : '';
    $test_status = isset($_GET['tk_smtp_test']) ? sanitize_key($_GET['tk_smtp_test']) : '';
    $test_email = isset($_GET['tk_smtp_test_email']) ? sanitize_email(wp_unslash($_GET['tk_smtp_test_email'])) : '';
    $smtp_test_log = tk_smtp_test_log_get();
    $log_cleared = isset($_GET['tk_smtp_log_cleared']) ? sanitize_key($_GET['tk_smtp_log_cleared']) : '';
    $transport_warning = tk_smtp_transport_warning($opts);
    $port_issue = trim((string) $opts['smtp_host']) !== '' ? tk_smtp_port_secure_issue((int) $opts['smtp_port'], (string) $opts['smtp_secure']) : '';
    $pipeline_notes = tk_smtp_pipeline_notes();
    $google_auth_status = isset($_GET['tk_google_auth']) ? sanitize_key(wp_unslash($_GET['tk_google_auth'])) : '';
    $google_auth_url = tk_smtp_google_auth_url();
    $microsoft_auth_status = isset($_GET['tk_microsoft_auth']) ? sanitize_key(wp_unslash($_GET['tk_microsoft_auth'])) : '';
    $microsoft_auth_url = tk_smtp_microsoft_auth_url();
    $smtp_dns_report = tk_get_option('smtp_dns_report', array());
    $smtp_dns_report = is_array($smtp_dns_report) ? $smtp_dns_report : array();
    ?>
    <div class="wrap tk-wrap">
        <?php tk_render_header_branding(); ?>
        <?php tk_render_page_hero(__('SMTP Delivery', 'tool-kits'), __('Ensure reliable email delivery for your WordPress site using professional SMTP services.', 'tool-kits'), 'dashicons-email-alt'); ?>
        <?php if ($saved === '1') : ?>
            <?php tk_notice('SMTP settings saved.', 'success'); ?>
        <?php elseif ($saved === 'host_missing') : ?>
            <?php tk_notice('SMTP settings saved, but SMTP Delivery was left off because the SMTP host is empty. Enter the host and save again; with SMTP on and no host, WordPress would fall back to PHP mail().', 'error'); ?>
        <?php endif; ?>
        <?php if ($port_issue !== '') : ?>
            <?php tk_notice($port_issue, 'warning'); ?>
        <?php endif; ?>
        <?php if ($log_cleared === '1') : ?>
            <?php tk_notice('SMTP test log cleared.', 'success'); ?>
        <?php endif; ?>
        <?php if ($google_auth_status === 'connected') : ?>
            <?php tk_notice('Google account connected successfully.', 'success'); ?>
        <?php elseif ($google_auth_status === 'disconnected') : ?>
            <?php tk_notice('Google OAuth connection removed.', 'success'); ?>
        <?php elseif ($google_auth_status !== '') : ?>
            <?php tk_notice('Google authorization failed (' . esc_html($google_auth_status) . '). Check the Client ID, Client Secret, redirect URI, and OAuth consent screen.', 'error'); ?>
        <?php endif; ?>
        <?php if ($microsoft_auth_status === 'connected') : ?>
            <?php tk_notice('Microsoft 365 account connected successfully.', 'success'); ?>
        <?php elseif ($microsoft_auth_status === 'disconnected') : ?>
            <?php tk_notice('Microsoft OAuth connection removed.', 'success'); ?>
        <?php elseif ($microsoft_auth_status !== '') : ?>
            <?php tk_notice('Microsoft authorization failed (' . esc_html($microsoft_auth_status) . '). Check the App ID, Client Secret, tenant, redirect URI, and delegated SMTP.Send permission.', 'error'); ?>
        <?php endif; ?>
        <?php if ($transport_warning !== '') : ?>
            <?php tk_notice($transport_warning, 'warning'); ?>
        <?php endif; ?>
        <div class="tk-tabs">
            <div class="tk-tabs-nav">
                <button type="button" class="tk-tabs-nav-button is-active" data-panel="settings">Settings</button>
                <button type="button" class="tk-tabs-nav-button" data-panel="test">Send test email</button>
                <button type="button" class="tk-tabs-nav-button" data-panel="deliverability">Deliverability</button>
                <button type="button" class="tk-tabs-nav-button" data-panel="log">Log</button>
            </div>
            <div class="tk-tabs-content">
                <div class="tk-card tk-tab-panel is-active" data-panel-id="settings">
                    <div style="display:flex; align-items:center; gap:12px; margin-bottom:24px; padding-bottom:16px; border-bottom:1px solid var(--tk-border-soft);">
                        <div style="background:var(--tk-primary); color:#fff; width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center;">
                            <span class="dashicons dashicons-email-alt" style="font-size:20px; width:20px; height:20px;"></span>
                        </div>
                        <div>
                            <h2 style="margin:0; font-size:18px;">SMTP Configuration</h2>
                            <p style="margin:0; color:var(--tk-muted); font-size:13px;">Reliable email delivery for your WordPress site.</p>
                        </div>
                    </div>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tk-modern-form">
                        <?php tk_nonce_field('tk_smtp_save'); ?>
                        <input type="hidden" name="action" value="tk_smtp_save">
                        
                        <div class="tk-form-section" style="margin-bottom:30px;">
                            <h3 style="font-size:14px; margin-bottom:16px; color:var(--tk-primary);">1. Global Override</h3>
                            <?php tk_render_switch('smtp_enabled', 'Enable SMTP Delivery', 'Route all outgoing emails through the SMTP server configured below.', $opts['smtp_enabled']); ?>
                        </div>

                        <div class="tk-form-section" style="margin-bottom:30px; background:var(--tk-bg-soft); padding:20px; border-radius:12px; border:1px solid var(--tk-border-soft);">
                            <h3 style="font-size:14px; margin-bottom:16px; color:var(--tk-primary); margin-top:0;">2. Provider Details</h3>
                            
                            <div class="tk-responsive-grid tk-form-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:20px;">
                                <div class="tk-form-group">
                                    <label class="tk-form-label"><strong>SMTP Provider</strong></label>
                                    <select name="smtp_provider" id="tk-smtp-provider" class="tk-input regular-text" style="width: 100%;">
                                        <?php foreach ($presets as $key => $preset) : ?>
                                            <?php $note = isset($provider_notes[$key]) ? $provider_notes[$key] : ''; ?>
                                            <option value="<?php echo esc_attr($key); ?>" data-host="<?php echo esc_attr($preset['host']); ?>" data-port="<?php echo esc_attr($preset['port']); ?>" data-secure="<?php echo esc_attr($preset['secure']); ?>" data-note="<?php echo esc_attr($note); ?>" <?php selected($key, $opts['smtp_provider']); ?>><?php echo esc_html($preset['label']); ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="tk-form-group">
                                    <label class="tk-form-label">Encryption</label>
                                    <select name="smtp_secure" id="tk-smtp-secure" class="tk-input regular-text" style="width: 100%;">
                                        <option value="tls" <?php selected('tls', $opts['smtp_secure']); ?>>TLS (Recommended)</option>
                                        <option value="ssl" <?php selected('ssl', $opts['smtp_secure']); ?>>SSL</option>
                                        <option value="tssl" <?php selected('tssl', $opts['smtp_secure']); ?>>TSSL (Auto)</option>
                                        <option value="none" <?php selected('none', $opts['smtp_secure']); ?>>None</option>
                                    </select>
                                </div>
                                <div class="tk-form-group">
                                    <label class="tk-form-label">SMTP Host</label>
                                    <input type="text" id="tk-smtp-host" name="smtp_host" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_host']); ?>" placeholder="smtp.example.com">
                                </div>
                                <div class="tk-form-group">
                                    <label class="tk-form-label">SMTP Port</label>
                                    <input type="number" id="tk-smtp-port" name="smtp_port" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_port']); ?>">
                                </div>
                            </div>
                            <div id="tk-smtp-provider-note" class="tk-alert tk-alert-info" style="margin-top:20px; font-size:12px;">
                                <?php echo wp_kses_post($default_note ?? ''); ?>
                            </div>
                        </div>

                        <div class="tk-form-section" style="margin-bottom:30px;">
                            <h3 style="font-size:14px; margin-bottom:16px; color:var(--tk-primary);">3. Authentication</h3>
                            <div id="tk-smtp-gmail-auth" style="<?php echo $opts['smtp_provider'] === 'gmail' ? '' : 'display:none;'; ?> background:var(--tk-bg-soft); padding:20px; border-radius:12px; border:1px solid var(--tk-border-soft);">
                                <div class="tk-responsive-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Google Client ID</label>
                                        <input type="text" name="smtp_gmail_client_id" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_gmail_client_id']); ?>" autocomplete="off" placeholder="000000000000-xxxx.apps.googleusercontent.com">
                                    </div>
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Google Client Secret</label>
                                        <input type="password" name="smtp_gmail_client_secret" class="tk-input" style="width:100%;" value="" autocomplete="new-password" placeholder="<?php echo esc_attr(tk_get_option('smtp_gmail_client_secret', '') !== '' ? 'Saved — leave blank to keep' : 'Enter client secret'); ?>">
                                    </div>
                                </div>
                                <div class="tk-form-group" style="margin-top:18px;">
                                    <label for="tk-smtp-google-redirect" class="tk-form-label">Authorized Redirect URI</label>
                                    <div class="tk-form-inline">
                                        <input type="text" id="tk-smtp-google-redirect" class="tk-input" readonly value="<?php echo esc_attr(tk_smtp_google_redirect_uri()); ?>" onfocus="this.select();">
                                        <button type="button" class="button" onclick="navigator.clipboard.writeText(document.getElementById('tk-smtp-google-redirect').value)">Copy</button>
                                    </div>
                                    <p class="tk-input-help">Add this exact URL to Google Cloud Console → OAuth client → Authorized redirect URIs.</p>
                                </div>
                                <div style="margin-top:18px; display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                                    <?php if (tk_smtp_google_is_connected() && tk_smtp_oauth_error('gmail') !== '') : ?>
                                        <span class="tk-badge tk-warn">Reconnect required</span>
                                        <span><?php echo esc_html((string) $opts['smtp_gmail_email']); ?></span>
                                        <?php if ($google_auth_url !== '') : ?>
                                            <a class="button button-primary" href="<?php echo esc_url($google_auth_url); ?>">Reconnect Google</a>
                                        <?php endif; ?>
                                        <a class="button" href="<?php echo esc_url(add_query_arg(array('action' => 'tk_smtp_google_disconnect', '_tk_nonce' => wp_create_nonce('tk_smtp_google_disconnect')), admin_url('admin-post.php'))); ?>">Remove OAuth Connection</a>
                                        <p class="tk-input-help" style="flex-basis:100%; margin:0;">Google rejected the saved token: <?php echo esc_html(tk_smtp_oauth_error('gmail')); ?>. Emails cannot be sent until you reconnect. If the OAuth app is in Testing status, set it to In production first, because Testing tokens expire after 7 days.</p>
                                    <?php elseif (tk_smtp_google_is_connected()) : ?>
                                        <span class="tk-badge tk-on">Connected</span>
                                        <span><?php echo esc_html((string) $opts['smtp_gmail_email']); ?></span>
                                        <a class="button" href="<?php echo esc_url(add_query_arg(array('action' => 'tk_smtp_google_disconnect', '_tk_nonce' => wp_create_nonce('tk_smtp_google_disconnect')), admin_url('admin-post.php'))); ?>">Remove OAuth Connection</a>
                                    <?php elseif ($google_auth_url !== '') : ?>
                                        <a class="button button-primary" href="<?php echo esc_url($google_auth_url); ?>">Allow Tool Kits to send email using Google</a>
                                        <span class="description">Save Client ID and Client Secret before authorizing.</span>
                                    <?php else : ?>
                                        <span class="description">Enter and save Client ID and Client Secret to generate the Google authorization URL.</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div id="tk-smtp-microsoft-auth" style="<?php echo $opts['smtp_provider'] === 'office365' ? '' : 'display:none;'; ?> background:var(--tk-bg-soft); padding:20px; border-radius:12px; border:1px solid var(--tk-border-soft);">
                                <div class="tk-responsive-grid" style="display:grid; grid-template-columns:1fr 1fr; gap:20px;">
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Microsoft Application (Client) ID</label>
                                        <input type="text" name="smtp_microsoft_client_id" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_microsoft_client_id']); ?>" autocomplete="off" placeholder="00000000-0000-0000-0000-000000000000">
                                    </div>
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Microsoft Client Secret</label>
                                        <input type="password" name="smtp_microsoft_client_secret" class="tk-input" style="width:100%;" value="" autocomplete="new-password" placeholder="<?php echo esc_attr(tk_get_option('smtp_microsoft_client_secret', '') !== '' ? 'Saved — leave blank to keep' : 'Enter client secret value'); ?>">
                                    </div>
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Directory (Tenant) ID</label>
                                        <input type="text" name="smtp_microsoft_tenant_id" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_microsoft_tenant_id']); ?>" autocomplete="off" placeholder="common or tenant UUID">
                                    </div>
                                    <div class="tk-form-group">
                                        <label class="tk-form-label">Microsoft 365 Mailbox</label>
                                        <input type="email" name="smtp_microsoft_email" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_microsoft_email']); ?>" autocomplete="email" placeholder="user@company.com">
                                    </div>
                                </div>
                                <div class="tk-form-group" style="margin-top:18px;">
                                    <label class="tk-form-label">Authorized Redirect URI</label>
                                    <div style="display:flex; gap:8px; align-items:center;">
                                        <input type="text" id="tk-smtp-microsoft-redirect" class="tk-input" style="width:100%;" readonly value="<?php echo esc_attr(tk_smtp_microsoft_redirect_uri()); ?>" onfocus="this.select();">
                                        <button type="button" class="button" onclick="navigator.clipboard.writeText(document.getElementById('tk-smtp-microsoft-redirect').value)">Copy</button>
                                    </div>
                                    <p class="tk-input-help">Add this exact URL in Microsoft Entra ID → App registrations → Authentication → Web redirect URI.</p>
                                </div>
                                <div style="margin-top:18px; display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                                    <?php if (tk_smtp_microsoft_is_connected() && tk_smtp_oauth_error('microsoft') !== '') : ?>
                                        <span class="tk-badge tk-warn">Reconnect required</span>
                                        <span><?php echo esc_html((string) $opts['smtp_microsoft_email']); ?></span>
                                        <?php if ($microsoft_auth_url !== '') : ?>
                                            <a class="button button-primary" href="<?php echo esc_url($microsoft_auth_url); ?>">Reconnect Microsoft</a>
                                        <?php endif; ?>
                                        <a class="button" href="<?php echo esc_url(add_query_arg(array('action' => 'tk_smtp_microsoft_disconnect', '_tk_nonce' => wp_create_nonce('tk_smtp_microsoft_disconnect')), admin_url('admin-post.php'))); ?>">Remove OAuth Connection</a>
                                        <p class="tk-input-help" style="flex-basis:100%; margin:0;">Microsoft rejected the saved token: <?php echo esc_html(tk_smtp_oauth_error('microsoft')); ?>. Emails cannot be sent until you reconnect.</p>
                                    <?php elseif (tk_smtp_microsoft_is_connected()) : ?>
                                        <span class="tk-badge tk-on">Connected</span>
                                        <span><?php echo esc_html((string) $opts['smtp_microsoft_email']); ?></span>
                                        <a class="button" href="<?php echo esc_url(add_query_arg(array('action' => 'tk_smtp_microsoft_disconnect', '_tk_nonce' => wp_create_nonce('tk_smtp_microsoft_disconnect')), admin_url('admin-post.php'))); ?>">Remove OAuth Connection</a>
                                    <?php elseif ($microsoft_auth_url !== '') : ?>
                                        <a class="button button-primary" href="<?php echo esc_url($microsoft_auth_url); ?>">Allow Tool Kits to send email using Microsoft</a>
                                        <span class="description">Save the Microsoft settings before authorizing.</span>
                                    <?php else : ?>
                                        <span class="description">Enter and save the App ID, Client Secret, tenant, and mailbox to generate the Microsoft authorization URL.</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="tk-responsive-grid" id="tk-smtp-password-auth" style="display:<?php echo $opts['smtp_provider'] === 'custom' ? 'grid' : 'none'; ?>; grid-template-columns:1fr 1fr; gap:20px;">
                                <div class="tk-form-group">
                                    <label class="tk-form-label">Username</label>
                                    <input type="text" id="tk-smtp-username" name="smtp_username" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_username']); ?>" placeholder="user@example.com">
                                    <p class="tk-input-help">Your full email address.</p>
                                </div>
                                <div class="tk-form-group">
                                    <label class="tk-form-label">Password / App Password</label>
                                    <?php $tk_smtp_password_saved = (string) tk_get_option('smtp_password', '') !== ''; ?>
                                    <input type="password" id="tk-smtp-password" name="smtp_password" class="tk-input" style="width:100%;" autocomplete="new-password" placeholder="<?php echo esc_attr($tk_smtp_password_saved ? 'Saved — leave blank to keep' : 'Enter password'); ?>">
                                    <p class="tk-input-help">Use the credentials supplied by your mail provider. For Gmail use a 16-character App Password.</p>
                                    <?php if ($tk_smtp_password_saved) : ?>
                                        <label style="display:flex; gap:6px; align-items:center; font-size:12px;"><input type="checkbox" name="smtp_password_clear" value="1"> Remove saved password</label>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="tk-form-section" style="margin-bottom:30px;">
                            <h3 style="font-size:14px; margin-bottom:16px; color:var(--tk-primary);">4. Sender Identity</h3>
                            <div class="tk-responsive-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:16px;">
                                <div class="tk-form-group">
                                    <label class="tk-form-label">From Email</label>
                                    <input type="email" id="tk-smtp-from-email" name="smtp_from_email" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_from_email']); ?>" placeholder="admin@example.com">
                                </div>
                                <div class="tk-form-group">
                                    <label class="tk-form-label">From Name</label>
                                    <input type="text" id="tk-smtp-from-name" name="smtp_from_name" class="tk-input" style="width:100%;" value="<?php echo esc_attr($opts['smtp_from_name']); ?>" placeholder="<?php echo esc_attr((string)get_option('blogname')); ?>">
                                </div>
                            </div>

                            <div style="display:flex; flex-direction:column; gap:16px; background:var(--tk-bg-soft); padding:16px; border-radius:12px; border:1px solid var(--tk-border-soft);">
                                <?php 
                                tk_render_switch('smtp_force_from', 'Force From Email', 'Ensure the "From" address matches your SMTP username.', $opts['smtp_force_from']);
                                tk_render_switch('smtp_return_path', 'Set Return-Path', 'Match return-path to from address for better SPF alignment.', $opts['smtp_return_path']);
                                ?>
                            </div>
                        </div>

                        <div style="margin-top:40px; padding-top:20px; border-top:1px solid var(--tk-border-soft); display:flex; justify-content:flex-end;">
                            <button class="button button-primary button-hero">Save SMTP Configuration</button>
                        </div>
                    </form>
                </div>
                <div class="tk-card tk-tab-panel" data-panel-id="test">
                    <h2>Send test email</h2>
                    <p>Use this to confirm SMTP is working with the configured credentials.</p>
                    <p class="description">A successful result here means the message was accepted by the configured SMTP server. It does not guarantee delivery to the recipient inbox.</p>
                    <p class="description">The test uses the same wp_mail() and SMTP settings as contact forms and other site emails. Use a test mailbox and do not put patient or other confidential information in the message.</p>
                    <?php if ($last_failure_reason !== '') : ?>
                        <p class="description"><strong><?php esc_html_e('Last failure:', 'tool-kits'); ?></strong> <?php echo esc_html($last_failure_reason); ?></p>
                    <?php endif; ?>
                    <?php if (!empty($pipeline_notes)) : ?>
                        <div class="tk-alert tk-alert-info" style="margin-top:12px; font-size:12px;">
                            <strong><?php esc_html_e('Mail pipeline on this site (as registered for this admin page):', 'tool-kits'); ?></strong>
                            <ul class="tk-note-list"><?php foreach ($pipeline_notes as $pipeline_note) : ?><li><?php echo esc_html($pipeline_note); ?></li><?php endforeach; ?></ul>
                        </div>
                    <?php endif; ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
                        <?php tk_nonce_field('tk_smtp_test'); ?>
                        <input type="hidden" name="action" value="tk_smtp_test">
                        <p>
                            <label for="tk-smtp-test-email">Recipient email</label><br>
                            <input id="tk-smtp-test-email" class="regular-text" type="email" name="smtp_test_email" value="<?php echo esc_attr($test_email); ?>" placeholder="<?php echo esc_attr((string)get_option('admin_email')); ?>">
                        </p>
                        <p>
                            <label for="tk-smtp-test-message">Message (optional)</label><br>
                            <textarea id="tk-smtp-test-message" name="smtp_test_message" class="large-text" rows="3">Hello,

This is a delivery check message from the website mail system.

Regards,
Mail Service</textarea>
                        </p>
                        <p><button class="button button-secondary">Send test email</button></p>
                    </form>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:4px;">
                        <?php tk_nonce_field('tk_smtp_connection_test'); ?>
                        <input type="hidden" name="action" value="tk_smtp_connection_test">
                        <p><button class="button">Check connection (no email sent)</button>
                            <span class="description">From this web server: resolves the host, tests ports 465 and 587, verifies the TLS certificate and logs in with the saved settings, then disconnects.</span></p>
                    </form>
                    <?php if ($test_status !== '') : ?>
                        <?php $last_test = tk_smtp_test_log_last_entry(); ?>
                        <?php $last_test_reason = $last_test && !empty($last_test['reason']) ? ' ' . esc_html((string) $last_test['reason']) : ''; ?>
                        <?php if ($test_status === 'success' || $test_status === 'accepted') : ?>
                            <?php tk_notice('Test email was accepted by the SMTP server for ' . esc_html($test_email) . '. This is not an inbox delivery confirmation: the receiving provider can still filter, defer or reject it. The server queue ID and Message-ID are in the Log tab for cPanel Track Delivery.' . $last_test_reason, 'success'); ?>
                        <?php elseif ($test_status === 'authenticated' || $test_status === 'connected') : ?>
                            <?php tk_notice('Connection check passed.' . $last_test_reason, 'success'); ?>
                        <?php elseif ($test_status === 'warning' || $test_status === 'sent_without_smtp') : ?>
                            <?php tk_notice('wp_mail() reported success, but the message did not go through the configured SMTP server.' . $last_test_reason, 'warning'); ?>
                        <?php elseif ($test_status === 'invalid') : ?>
                            <?php tk_notice('Invalid recipient email for test message.', 'error'); ?>
                        <?php else : ?>
                            <?php tk_notice(esc_html(tk_smtp_status_label($test_status)) . ': the SMTP server did not accept the message or connection.' . $last_test_reason, 'error'); ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php tk_smtp_render_dns_panel($smtp_dns_report); ?>
                <div class="tk-card tk-tab-panel" data-panel-id="log">
                    <h2>SMTP test log</h2>
                    <p><small>Recent test attempts (successes/failures) are recorded here.</small></p>
                    <p><small><strong>Accepted</strong> means the SMTP server accepted the message (reply 250). Gmail, Outlook, or another provider can still spam-filter, defer, or reject the message later; check the server queue ID in cPanel Track Delivery. <strong>Not via SMTP</strong> means wp_mail() reported success but the message did not use the configured SMTP server.</small></p>
                    <?php if (!empty($smtp_test_log)) : ?>
                        <?php
                        require_once __DIR__ . '/class-smtp-log-list-table.php';
                        $log_table = new TK_SMTP_Log_List_Table($smtp_test_log);
                        $log_table->prepare_items();
                        $log_table->render();
                        ?>
                    <?php else : ?>
                        <p><small>No SMTP test log entries yet.</small></p>
                    <?php endif; ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px;">
                        <?php tk_nonce_field('tk_smtp_test_log_clear'); ?>
                        <input type="hidden" name="action" value="tk_smtp_test_log_clear">
                        <button class="button button-secondary">Clear log</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script>
    (function(){
        var select = document.getElementById('tk-smtp-provider');
        var host = document.getElementById('tk-smtp-host');
        var port = document.getElementById('tk-smtp-port');
        var secure = document.getElementById('tk-smtp-secure');
        var providerNote = document.getElementById('tk-smtp-provider-note');
        var gmailAuth = document.getElementById('tk-smtp-gmail-auth');
        var microsoftAuth = document.getElementById('tk-smtp-microsoft-auth');
        var passwordAuth = document.getElementById('tk-smtp-password-auth');
        function markSecureAuto(value) {
            if (!secure) { return; }
            secure.setAttribute('data-tk-smtp-autosecure', value);
        }
        function shouldSyncSecure(presetValue) {
            if (!secure) { return false; }
            var autoValue = secure.getAttribute('data-tk-smtp-autosecure');
            if (!autoValue) {
                return secure.value === '' || secure.value === presetValue;
            }
            return secure.value === autoValue;
        }
        if (secure) {
            secure.addEventListener('change', function(){
                secure.removeAttribute('data-tk-smtp-autosecure');
            });
        }
        if (select) {
            function applyPreset() {
                var option = select.options[select.selectedIndex];
                if (!option) { return; }
                var note = option.getAttribute('data-note') || '';
                if (select.value !== 'custom') {
                    var presetHost = option.getAttribute('data-host');
                    var presetPort = option.getAttribute('data-port');
                    var presetSecure = option.getAttribute('data-secure');
                    if (presetHost && host) { host.value = presetHost; }
                    if (presetPort && port) { port.value = presetPort; }
                    if (presetSecure && secure && shouldSyncSecure(presetSecure)) {
                        secure.value = presetSecure;
                        markSecureAuto(presetSecure);
                    }
                } else if (secure) {
                    secure.removeAttribute('data-tk-smtp-autosecure');
                }
                if (providerNote) {
                    providerNote.innerHTML = note;
                }
                if (gmailAuth) {
                    gmailAuth.style.display = select.value === 'gmail' ? 'block' : 'none';
                }
                if (microsoftAuth) {
                    microsoftAuth.style.display = select.value === 'office365' ? 'block' : 'none';
                }
                if (passwordAuth) {
                    passwordAuth.style.display = select.value === 'custom' ? 'grid' : 'none';
                }
            }
            select.addEventListener('change', applyPreset);
            applyPreset();
        }
    })();
    (function(){
        var wrapper = document.querySelector('.tk-tabs');
        if (!wrapper) { return; }
        var buttons = wrapper.querySelectorAll('.tk-tabs-nav-button');
        var panels = wrapper.querySelectorAll('.tk-tab-panel');
        function activate(panelId) {
            panels.forEach(function(panel){
                panel.classList.toggle('is-active', panel.getAttribute('data-panel-id') === panelId);
            });
            buttons.forEach(function(button){
                button.classList.toggle('is-active', button.getAttribute('data-panel') === panelId);
            });
        }
        buttons.forEach(function(button){
            button.addEventListener('click', function(){
                var panelId = button.getAttribute('data-panel');
                if (panelId) {
                    activate(panelId);
                    window.location.hash = panelId;
                }
            });
        });
        function initialPanel() {
            var hash = window.location.hash ? window.location.hash.replace('#','') : '';
            return hash || <?php echo wp_json_encode(isset($_GET['smtp_log']) || isset($_GET['orderby']) || isset($_GET['paged']) ? 'log' : 'settings'); ?>;
        }
        activate(initialPanel());
    })();
    </script>
    </div>
    <?php
}

function tk_smtp_save() {
    $settings = array();
    tk_require_admin_post('tk_smtp_save');

    $presets = tk_smtp_provider_presets();
    $provider = isset($_POST['smtp_provider']) ? sanitize_key(wp_unslash($_POST['smtp_provider'])) : 'gmail';
    if (!array_key_exists($provider, $presets)) {
        $provider = 'custom';
    }
    $settings['smtp_enabled'] = !empty($_POST['smtp_enabled']) ? 1 : 0;
    $settings['smtp_provider'] = $provider;

    $host = isset($_POST['smtp_host']) ? sanitize_text_field(wp_unslash($_POST['smtp_host'])) : '';
    $port = isset($_POST['smtp_port']) ? (int) $_POST['smtp_port'] : 0;
    $secure = isset($_POST['smtp_secure']) ? sanitize_key(wp_unslash($_POST['smtp_secure'])) : 'tls';
    if (!in_array($secure, array('tls','ssl','tssl','none'), true)) {
        $secure = 'tls';
    }

    if ($provider !== 'custom') {
        $defaults = $presets[$provider];
        if ($host === '') {
            $host = $defaults['host'];
        }
        if ($port <= 0) {
            $port = (int) $defaults['port'];
        }
        if ($secure === 'none') {
            $secure = $defaults['secure'];
        }
    }

    $settings['smtp_host'] = $host;
    $settings['smtp_port'] = $port;
    $settings['smtp_secure'] = $secure;
    $saved_notice = '1';
    if ($settings['smtp_enabled'] === 1 && trim($host) === '') {
        // Enabled without a host used to send through PHP mail() while the page said SMTP was on.
        $settings['smtp_enabled'] = 0;
        $saved_notice = 'host_missing';
    }
    // The stored "last transport" describes mail sent under the previous settings; start a fresh observation.
    $settings['smtp_last_transport'] = array();

    $old_client_id = (string) tk_get_option('smtp_gmail_client_id', '');
    $old_client_secret = (string) tk_get_option('smtp_gmail_client_secret', '');
    $client_id = isset($_POST['smtp_gmail_client_id']) ? sanitize_text_field(wp_unslash($_POST['smtp_gmail_client_id'])) : $old_client_id;
    $posted_client_secret = isset($_POST['smtp_gmail_client_secret']) ? trim((string) wp_unslash($_POST['smtp_gmail_client_secret'])) : '';
    $client_secret = $posted_client_secret !== '' ? $posted_client_secret : $old_client_secret;
    $oauth_credentials_changed = $client_id !== $old_client_id
        || ($posted_client_secret !== '' && !hash_equals($old_client_secret, $posted_client_secret));
    $settings['smtp_gmail_client_id'] = $client_id;
    if ($posted_client_secret !== '') {
        $settings['smtp_gmail_client_secret'] = $posted_client_secret;
    }
    if ($oauth_credentials_changed) {
        $settings['smtp_gmail_auth_error'] = '';
        $settings['smtp_gmail_access_token'] = '';
        $settings['smtp_gmail_refresh_token'] = '';
        $settings['smtp_gmail_token_expires_at'] = 0;
        $settings['smtp_gmail_email'] = '';
    }

    $old_ms_client_id = (string) tk_get_option('smtp_microsoft_client_id', '');
    $old_ms_client_secret = (string) tk_get_option('smtp_microsoft_client_secret', '');
    $old_ms_tenant = (string) tk_get_option('smtp_microsoft_tenant_id', 'common');
    $old_ms_email = (string) tk_get_option('smtp_microsoft_email', '');
    $ms_client_id = isset($_POST['smtp_microsoft_client_id']) ? sanitize_text_field(wp_unslash($_POST['smtp_microsoft_client_id'])) : $old_ms_client_id;
    $posted_ms_secret = isset($_POST['smtp_microsoft_client_secret']) ? trim((string) wp_unslash($_POST['smtp_microsoft_client_secret'])) : '';
    $ms_tenant = isset($_POST['smtp_microsoft_tenant_id']) ? sanitize_text_field(wp_unslash($_POST['smtp_microsoft_tenant_id'])) : $old_ms_tenant;
    $ms_tenant = $ms_tenant !== '' ? $ms_tenant : 'common';
    $ms_email = isset($_POST['smtp_microsoft_email']) ? sanitize_email(wp_unslash($_POST['smtp_microsoft_email'])) : $old_ms_email;
    $ms_credentials_changed = $ms_client_id !== $old_ms_client_id
        || $ms_tenant !== $old_ms_tenant
        || $ms_email !== $old_ms_email
        || ($posted_ms_secret !== '' && !hash_equals($old_ms_client_secret, $posted_ms_secret));
    $settings['smtp_microsoft_client_id'] = $ms_client_id;
    $settings['smtp_microsoft_tenant_id'] = $ms_tenant;
    $settings['smtp_microsoft_email'] = $ms_email;
    if ($posted_ms_secret !== '') {
        $settings['smtp_microsoft_client_secret'] = $posted_ms_secret;
    }
    if ($ms_credentials_changed) {
        $settings['smtp_microsoft_auth_error'] = '';
        $settings['smtp_microsoft_access_token'] = '';
        $settings['smtp_microsoft_refresh_token'] = '';
        $settings['smtp_microsoft_token_expires_at'] = 0;
    }

    if ($provider === 'gmail') {
        $username = sanitize_email((string) ($settings['smtp_gmail_email'] ?? tk_get_option('smtp_gmail_email', '')));
    } elseif ($provider === 'office365') {
        $username = $ms_email;
    } else {
        $username = isset($_POST['smtp_username']) ? sanitize_text_field(wp_unslash($_POST['smtp_username'])) : '';
    }
    $settings['smtp_username'] = $username;

    // A blank field keeps the saved password; only the explicit checkbox removes it.
    $password = isset($_POST['smtp_password']) ? wp_unslash($_POST['smtp_password']) : '';
    if (!empty($_POST['smtp_password_clear'])) {
        $settings['smtp_password'] = '';
    } elseif (is_string($password) && $password !== '') {
        $settings['smtp_password'] = $password;
    }

    $from_email = isset($_POST['smtp_from_email']) ? sanitize_email(wp_unslash($_POST['smtp_from_email'])) : '';
    if ($from_email === '' && is_email($username)) {
        $from_email = $username;
    }
    $settings['smtp_from_email'] = $from_email;
    $from_name = isset($_POST['smtp_from_name']) ? sanitize_text_field(wp_unslash($_POST['smtp_from_name'])) : '';
    $settings['smtp_from_name'] = $from_name;
    $settings['smtp_force_from'] = !empty($_POST['smtp_force_from']) ? 1 : 0;
    $settings['smtp_return_path'] = !empty($_POST['smtp_return_path']) ? 1 : 0;

    tk_update_options($settings);
    $redirect = add_query_arg(array('page'=>'tool-kits-smtp','tk_saved'=>$saved_notice), admin_url('admin.php'));
    wp_safe_redirect($redirect);
    exit;
}

function tk_smtp_test_send() {
    tk_require_admin_post('tk_smtp_test');

    $recipient = isset($_POST['smtp_test_email']) ? sanitize_email(wp_unslash($_POST['smtp_test_email'])) : '';
    if ($recipient === '' || !is_email($recipient)) {
        $redirect = add_query_arg(array(
            'page' => 'tool-kits-smtp',
            'tk_smtp_test' => 'invalid',
        ), admin_url('admin.php'));
        wp_safe_redirect($redirect);
        exit;
    }

    $message = isset($_POST['smtp_test_message']) ? sanitize_textarea_field(wp_unslash($_POST['smtp_test_message'])) : '';
    if ($message === '') {
        $message = sprintf(
            "Hello,\n\nThis message confirms outbound email delivery from %s.\nSent at: %s\n\nRegards,\nMail Service",
            home_url('/'),
            wp_date('Y-m-d H:i:s T')
        );
    }

    tk_smtp_test_log_clear_error();

    $site_name = wp_specialchars_decode((string) get_option('blogname'), ENT_QUOTES);
    if ($site_name === '') {
        $site_name = parse_url(home_url('/'), PHP_URL_HOST) ?: 'Website';
    }
    $subject = sprintf('Message delivery check - %s', $site_name);

    $config = tk_smtp_get_config();
    $original_from = (string) get_option('admin_email');
    $from_email = tk_smtp_mail_from($original_from);
    $from_name = tk_smtp_mail_from_name((string) get_option('blogname'));
    $reply_to = '';
    if ($config['force_from'] && is_email($original_from) && $from_email !== $original_from) {
        $reply_to = $original_from;
    }
    $details = array(
        'from' => $from_email,
        'from_name' => $from_name,
        'reply_to' => $reply_to,
        'return_path' => $config['return_path'] ? $from_email : '',
        'content_type' => 'text/plain; charset=UTF-8',
        'smtp_host' => $config['host'],
        'smtp_port' => $config['port'],
        'smtp_secure' => $config['secure'],
        'smtp_timeout' => tk_smtp_timeout() . ' s',
        'smtp_autotls' => 'on',
        'smtp_auth' => ($config['username'] !== '' || in_array($config['provider'], array('gmail', 'office365'), true)) ? 'on' : 'off',
        'smtp_auth_method' => in_array($config['provider'], array('gmail', 'office365'), true) ? 'XOAUTH2' : 'password',
        'smtp_user' => $config['username'],
        'force_from' => $config['force_from'] ? 'on' : 'off',
        'return_path_enabled' => $config['return_path'] ? 'on' : 'off',
    );
    if ($config['enabled'] && $config['port'] === 465) {
        $issue = tk_smtp_port_secure_issue($config['port'], $config['secure']);
        if ($issue !== '') {
            tk_smtp_finish_test($recipient, 'connection_failed', $message, $issue, $details, array());
            return;
        }
    }
    $details['auth_check'] = tk_smtp_auth_check_summary($from_email);

    $headers = array(
        'Content-Type: text/plain; charset=UTF-8',
        'Auto-Submitted: auto-generated',
        'X-Auto-Response-Suppress: All',
        'X-Mailer: Tool Kits SMTP',
    );
    if ($reply_to !== '') {
        $headers[] = 'Reply-To: ' . $reply_to;
    }
    // Same wp_mail() and phpmailer_init path as every other email; test mode only adds the SMTP conversation capture.
    tk_smtp_test_mode(true);
    tk_smtp_attempt_begin();
    try {
        $sent = wp_mail($recipient, $subject, $message, $headers);
    } finally {
        tk_smtp_test_mode(false);
    }
    $attempt = tk_smtp_attempt();
    if (isset($attempt['mailer']) && is_object($attempt['mailer'])) {
        tk_smtp_transcript_detach($attempt['mailer']);
    }
    // Judge the result by what PHPMailer actually did in this call. The old check read the stored last transport,
    // which can describe an earlier email, and trusted wp_mail()'s return value even when PHPMailer never ran.
    $outcome = tk_smtp_test_outcome((bool) $sent, $attempt, $config);
    $details = array_merge($details, $outcome['details']);
    tk_smtp_finish_test($recipient, $outcome['status'], $message, $outcome['reason'], $details, $outcome['transcript']);
}

function tk_smtp_finish_test(string $recipient, string $status, string $message, string $reason, array $details, array $transcript): void {
    tk_log(sprintf('SMTP test email to %s %s', $recipient, $status));
    tk_smtp_test_log_record($recipient, $status, $message, $reason, $details, $transcript);

    $redirect_args = array(
        'page' => 'tool-kits-smtp',
        'tk_smtp_test' => $status,
        'tk_smtp_test_email' => $recipient,
    );
    // The result notice lives in the "Send test email" tab; open it so the outcome is visible.
    $redirect = add_query_arg($redirect_args, admin_url('admin.php')) . '#test';
    wp_redirect($redirect);
    exit;
}

function tk_smtp_test_log_get(): array {
    $log = tk_get_option('smtp_test_log', array());
    if (!is_array($log)) {
        return array();
    }
    return array_values($log);
}

function tk_smtp_test_log_record(string $recipient, string $status, string $message, string $reason = '', array $details = array(), array $transcript = array()): void {
    if (in_array($status, tk_smtp_failure_statuses(), true) && $reason === '') {
        $reason = tk_smtp_test_log_default_reason();
    }
    $entry = array(
        'time' => current_time('timestamp', 1),
        'recipient' => $recipient,
        'status' => $status,
        'message' => $message,
        'reason' => tk_smtp_redact($reason),
        'details' => $details,
        'sender' => tk_smtp_test_log_format_sender(),
    );
    if (!empty($transcript)) {
        // Commands and server replies only: tk_smtp_transcript_line() never keeps message content or credentials.
        $entry['transcript'] = array_map('tk_smtp_redact', array_map('strval', $transcript));
    }
    $log = tk_smtp_test_log_get();
    array_unshift($log, $entry);
    $log = array_slice($log, 0, 50);
    tk_update_option('smtp_test_log', $log);
}

function tk_smtp_test_log_default_reason(): string {
    return __('No SMTP error message was recorded.', 'tool-kits');
}

function tk_smtp_test_log_error_helper(?string $value = null): string {
    static $last_error = '';
    if (func_num_args() > 0) {
        $last_error = $value !== null ? (string) $value : '';
    }
    return $last_error;
}

function tk_smtp_test_log_clear_error(): void {
    tk_smtp_test_log_error_helper('');
}

function tk_smtp_test_log_get_error(): string {
    return tk_smtp_test_log_error_helper();
}

function tk_smtp_test_log_capture_wp_mail_error(WP_Error $wp_error): void {
    if (!is_wp_error($wp_error)) {
        return;
    }
    $config = tk_smtp_get_config();
    $message = tk_smtp_redact(trim($wp_error->get_error_message()));
    // PHPMailer's message omits the socket error (e.g. "Connection refused") and server text; add them.
    $detail = tk_smtp_smtp_error_detail();
    if ($detail !== '' && stripos($message, $detail) === false) {
        $message = trim($message . ' (' . $detail . ')');
    }
    $note = tk_smtp_auth_note();
    if ($note !== '') {
        $message = $note . ($message !== '' ? ' (' . $message . ')' : '');
    }
    if ($config['host'] !== '' && (stripos($message, 'Could not authenticate') !== false || $note !== '')) {
        $message .= ' ' . tk_smtp_auth_hint($config);
    } elseif ($config['host'] !== '' && tk_smtp_failure_status($message, array(), array()) === 'connection_failed') {
        $issue = tk_smtp_port_secure_issue((int) $config['port'], (string) $config['secure']);
        if ($issue !== '') {
            $message .= ' ' . $issue;
        }
    }
    tk_smtp_test_log_error_helper($message);
}

function tk_smtp_email_domain(string $value): string {
    if (!is_email($value)) {
        return '';
    }
    $parts = explode('@', $value);
    if (count($parts) !== 2) {
        return '';
    }
    return strtolower($parts[1]);
}

function tk_smtp_dns_txt_records(string $host): array {
    $host = trim(strtolower($host));
    if ($host === '') {
        return array();
    }
    if (function_exists('dns_get_record')) {
        $records = @dns_get_record($host, DNS_TXT);
        if (is_array($records)) {
            return $records;
        }
    }
    return array();
}

function tk_smtp_dns_txt_contains(string $host, string $needle): bool {
    $needle = strtolower($needle);
    $records = tk_smtp_dns_txt_records($host);
    if (!empty($records)) {
        foreach ($records as $record) {
            $txt = '';
            if (isset($record['txt']) && is_string($record['txt'])) {
                $txt = $record['txt'];
            } elseif (isset($record['entries']) && is_array($record['entries'])) {
                $txt = implode('', array_map('strval', $record['entries']));
            }
            if ($txt !== '' && strpos(strtolower($txt), $needle) !== false) {
                return true;
            }
        }
        return false;
    }
    if (function_exists('checkdnsrr')) {
        return @checkdnsrr($host, 'TXT');
    }
    return false;
}

function tk_smtp_dkim_exists(string $domain): bool {
    foreach (tk_smtp_dkim_selector_candidates(implode(' ', tk_smtp_dns_txt_values($domain))) as $selector) {
        $host = $selector . '._domainkey.' . $domain;
        if (tk_smtp_dns_txt_contains($host, 'v=dkim1') || tk_smtp_dns_txt_contains($host, ' p=')) {
            return true;
        }
    }
    if (function_exists('checkdnsrr')) {
        $domainkey = '_domainkey.' . $domain;
        if (@checkdnsrr($domainkey, 'NS') || @checkdnsrr($domainkey, 'CNAME') || @checkdnsrr($domainkey, 'TXT')) {
            return true;
        }
    }
    return false;
}

function tk_smtp_auth_check_summary(string $from_email): string {
    $domain = tk_smtp_email_domain($from_email);
    if ($domain === '') {
        return 'not available';
    }
    $spf_ok = tk_smtp_dns_txt_contains($domain, 'v=spf1');
    $dmarc_ok = tk_smtp_dns_txt_contains('_dmarc.' . $domain, 'v=dmarc1');
    $dkim_ok = tk_smtp_dkim_exists($domain);

    $parts = array(
        'SPF: ' . ($spf_ok ? 'ok' : 'missing'),
        'DKIM: ' . ($dkim_ok ? 'ok' : 'missing'),
        'DMARC: ' . ($dmarc_ok ? 'ok' : 'missing'),
    );
    return implode(', ', $parts);
}

/** Transport fields PHPMailer will use (or used) for a message, read from the instance itself. */
function tk_smtp_transport_snapshot($phpmailer): array {
    $options = isset($phpmailer->SMTPOptions) && is_array($phpmailer->SMTPOptions) ? $phpmailer->SMTPOptions : array();
    $ssl = isset($options['ssl']) && is_array($options['ssl']) ? $options['ssl'] : array();
    $relaxed = (array_key_exists('verify_peer', $ssl) && !$ssl['verify_peer'])
        || (array_key_exists('verify_peer_name', $ssl) && !$ssl['verify_peer_name'])
        || !empty($ssl['allow_self_signed']);
    return array(
        'mailer' => isset($phpmailer->Mailer) ? strtolower((string) $phpmailer->Mailer) : '',
        'host' => isset($phpmailer->Host) ? (string) $phpmailer->Host : '',
        'port' => isset($phpmailer->Port) ? (int) $phpmailer->Port : 0,
        'secure' => isset($phpmailer->SMTPSecure) ? (string) $phpmailer->SMTPSecure : '',
        'auth' => !empty($phpmailer->SMTPAuth) ? 'on' : 'off',
        'tls_verify' => $relaxed ? 'off' : 'on',
    );
}

/** The transport the saved settings require. Used to judge what PHPMailer actually did. */
function tk_smtp_expected_transport(array $config): array {
    $port = (int) ($config['port'] ?? 0);
    $oauth = in_array((string) ($config['provider'] ?? ''), array('gmail', 'office365'), true);
    return array(
        'mailer' => 'smtp',
        'host' => (string) ($config['host'] ?? ''),
        'port' => $port,
        'secure' => tk_smtp_effective_secure((string) ($config['secure'] ?? 'tls'), $port),
        'auth' => ($oauth || (string) ($config['username'] ?? '') !== '') ? 'on' : 'off',
    );
}

/** Names of the transport fields that differ between two snapshots. */
function tk_smtp_transport_drift(array $expected, array $actual): array {
    $changed = array();
    foreach (array('mailer', 'host', 'port', 'secure', 'auth') as $key) {
        if (!array_key_exists($key, $actual)) {
            continue;
        }
        $want = (string) ($expected[$key] ?? '');
        $have = (string) $actual[$key];
        if ($key === 'host' || $key === 'mailer') {
            $want = strtolower(trim($want));
            $have = strtolower(trim($have));
        }
        if ($want !== $have) {
            $changed[] = $key;
        }
    }
    return $changed;
}

function tk_smtp_transport_text(array $transport): string {
    return sprintf(
        'Mailer=%s Host=%s Port=%d Encryption=%s SMTPAuth=%s',
        ($transport['mailer'] ?? '') !== '' ? $transport['mailer'] : '(empty)',
        ($transport['host'] ?? '') !== '' ? $transport['host'] : '(empty)',
        (int) ($transport['port'] ?? 0),
        ($transport['secure'] ?? '') !== '' ? $transport['secure'] : 'none',
        ($transport['auth'] ?? 'off') === 'on' ? 'true' : 'false'
    );
}

/** State of the wp_mail() call in progress, for this request only. Pass an array to replace it. */
function tk_smtp_attempt(?array $value = null): array {
    static $attempt = array();
    if ($value !== null) {
        $attempt = $value;
    }
    return $attempt;
}

/** True while the admin test email is being sent, so its SMTP conversation is captured. */
function tk_smtp_test_mode(?bool $enabled = null): bool {
    static $mode = false;
    if ($enabled !== null) {
        $mode = $enabled;
    }
    return $mode;
}

/** wp_mail filter: starts a fresh record for every message, before pre_wp_mail can short-circuit it. */
function tk_smtp_attempt_begin($atts = null) {
    if (function_exists('has_action') && function_exists('remove_action') && function_exists('add_action')
        && has_action('phpmailer_init', 'tk_smtp_capture_transport_observer') === PHP_INT_MAX) {
        // Re-add the final check so it also runs after callbacks other code registered at PHP_INT_MAX since Tool Kits loaded.
        remove_action('phpmailer_init', 'tk_smtp_capture_transport_observer', PHP_INT_MAX);
        add_action('phpmailer_init', 'tk_smtp_capture_transport_observer', PHP_INT_MAX);
    }
    tk_smtp_attempt(array(
        'started' => microtime(true),
        'context' => tk_smtp_test_mode() ? 'test' : tk_smtp_request_context(),
        'capture' => tk_smtp_test_mode(),
        'phpmailer_init' => false,
    ));
    return $atts;
}

function tk_smtp_request_context(): string {
    if (defined('WP_CLI') && WP_CLI) {
        return 'cli';
    }
    if (function_exists('wp_doing_cron') && wp_doing_cron()) {
        return 'cron';
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return 'rest';
    }
    if (function_exists('wp_doing_ajax') && wp_doing_ajax()) {
        return 'ajax';
    }
    if (function_exists('is_admin') && is_admin()) {
        return 'admin';
    }
    return 'frontend';
}

function tk_smtp_context_label(string $context): string {
    $labels = array(
        'test' => __('test email', 'tool-kits'),
        'cli' => __('WP-CLI', 'tool-kits'),
        'cron' => __('scheduled task', 'tool-kits'),
        'rest' => __('REST request, e.g. a contact form', 'tool-kits'),
        'ajax' => __('admin-ajax request, e.g. a form plugin', 'tool-kits'),
        'admin' => __('wp-admin', 'tool-kits'),
        'frontend' => __('site page', 'tool-kits'),
    );
    return $labels[$context] ?? $context;
}

/** Readable name for a hook callback, with the file for closures, so an override can be traced to its plugin or theme. */
function tk_smtp_callback_name($callback): string {
    if (is_string($callback)) {
        return $callback;
    }
    if (is_array($callback) && isset($callback[0], $callback[1])) {
        return (is_object($callback[0]) ? get_class($callback[0]) : (string) $callback[0]) . '::' . (string) $callback[1];
    }
    if ($callback instanceof Closure) {
        try {
            $reflection = new ReflectionFunction($callback);
            return 'closure in ' . tk_smtp_relative_path((string) $reflection->getFileName()) . ':' . (int) $reflection->getStartLine();
        } catch (ReflectionException $e) {
            return 'closure';
        }
    }
    return is_object($callback) ? get_class($callback) . '::__invoke' : '';
}

function tk_smtp_relative_path(string $file): string {
    $file = str_replace('\\', '/', $file);
    foreach (array(defined('ABSPATH') ? ABSPATH : '', defined('WP_CONTENT_DIR') ? dirname(WP_CONTENT_DIR) : '') as $base) {
        $base = rtrim(str_replace('\\', '/', (string) $base), '/');
        if ($base !== '' && strpos($file, $base . '/') === 0) {
            return substr($file, strlen($base) + 1);
        }
    }
    return $file;
}

/** Callbacks on a hook, optionally only those running after a priority. Tool Kits' own callbacks are left out unless asked for. */
function tk_smtp_hook_callbacks(string $hook, ?int $after_priority = null, bool $include_tool_kits = false): array {
    global $wp_filter;
    if (!isset($wp_filter[$hook]) || !is_object($wp_filter[$hook]) || !isset($wp_filter[$hook]->callbacks) || !is_array($wp_filter[$hook]->callbacks)) {
        return array();
    }
    $names = array();
    foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
        if ($after_priority !== null && (int) $priority <= $after_priority) {
            continue;
        }
        foreach ((array) $callbacks as $callback) {
            $name = tk_smtp_callback_name($callback['function'] ?? null);
            if ($name === '' || (!$include_tool_kits && strpos($name, 'tk_') === 0)) {
                continue;
            }
            $names[] = $name . ' @' . ((int) $priority === PHP_INT_MAX ? 'PHP_INT_MAX' : (string) $priority);
        }
    }
    return array_slice(array_values(array_unique($names)), 0, 8);
}

/** File that defines wp_mail() when a plugin replaced the core function, or '' for core. */
function tk_smtp_wp_mail_override_file(): string {
    if (!function_exists('wp_mail') || !class_exists('ReflectionFunction')) {
        return '';
    }
    try {
        $reflection = new ReflectionFunction('wp_mail');
    } catch (ReflectionException $e) {
        return '';
    }
    $file = str_replace('\\', '/', (string) $reflection->getFileName());
    if ($file === '' || substr($file, -strlen('/wp-includes/pluggable.php')) === '/wp-includes/pluggable.php' || strpos($file, "eval()'d code") !== false) {
        return '';
    }
    return tk_smtp_relative_path($file);
}

/** Why wp_mail() can return without PHPMailer running: a replaced wp_mail() or a pre_wp_mail short-circuit. */
function tk_smtp_bypass_reason(): string {
    $parts = array();
    $file = tk_smtp_wp_mail_override_file();
    if ($file !== '') {
        $parts[] = sprintf(__('wp_mail() is replaced by %s.', 'tool-kits'), $file);
    }
    $pre = tk_smtp_hook_callbacks('pre_wp_mail', null, true);
    if (!empty($pre)) {
        $parts[] = sprintf(__('pre_wp_mail callbacks that can stop or take over sending: %s.', 'tool-kits'), implode(', ', $pre));
    }
    return implode(' ', $parts);
}

/** Notes about this site's mail pipeline that can make SMTP settings ineffective. */
function tk_smtp_pipeline_notes(): array {
    $notes = array();
    $file = tk_smtp_wp_mail_override_file();
    if ($file !== '') {
        $notes[] = sprintf(__('wp_mail() is replaced by %s. Tool Kits SMTP only applies if that version still runs WordPress PHPMailer and the phpmailer_init hook.', 'tool-kits'), $file);
    }
    $pre = tk_smtp_hook_callbacks('pre_wp_mail');
    if (!empty($pre)) {
        $notes[] = sprintf(__('pre_wp_mail callbacks can send or drop mail without PHPMailer: %s.', 'tool-kits'), implode(', ', $pre));
    }
    $late = tk_smtp_hook_callbacks('phpmailer_init', 99999);
    if (!empty($late)) {
        $notes[] = sprintf(__('phpmailer_init callbacks that run after Tool Kits: %s. If one changes the transport, Tool Kits applies the SMTP settings again and records it.', 'tool-kits'), implode(', ', $late));
    }
    return $notes;
}

/**
 * Final phpmailer_init callback (PHP_INT_MAX). Tool Kits configures SMTP at 99999; a theme or plugin running later could
 * switch PHPMailer back to mail() (the reported "Mailer=mail Host=localhost"). With SMTP enabled the saved settings are
 * applied again here and the override is recorded, so the message cannot silently fall back to PHP mail().
 */
function tk_smtp_capture_transport_observer($phpmailer = null): void {
    if (!tk_smtp_is_phpmailer_compatible($phpmailer)) {
        if (tk_smtp_is_core_mail_flow()) {
            tk_log('SMTP transport observer skipped because WordPress provided an incompatible mailer instance.');
        }
        return;
    }
    $override = array();
    if (tk_smtp_enabled()) {
        $config = tk_smtp_get_config();
        $drift = tk_smtp_transport_drift(tk_smtp_expected_transport($config), tk_smtp_transport_snapshot($phpmailer));
        if (!empty($drift)) {
            $override = array('fields' => $drift, 'callbacks' => tk_smtp_hook_callbacks('phpmailer_init', 99999));
            tk_log('SMTP settings were changed after Tool Kits applied them (' . implode(', ', $drift) . '); applying them again. Later callbacks: ' . implode(', ', $override['callbacks']));
            tk_smtp_apply_config($phpmailer, $config);
        }
    }
    $attempt = tk_smtp_attempt();
    unset($attempt['result']);
    $attempt['phpmailer_init'] = true;
    $attempt['mailer'] = $phpmailer;
    $attempt['final'] = tk_smtp_transport_snapshot($phpmailer);
    if (!empty($override)) {
        $attempt['override'] = $override;
    }
    tk_smtp_attempt($attempt);
    if (!empty($attempt['capture'])) {
        tk_smtp_transcript_attach($phpmailer);
    }
}

function tk_smtp_attempt_succeeded($mail_data = array()): void {
    tk_smtp_attempt_finish(true, null);
}

function tk_smtp_attempt_failed($error = null): void {
    tk_smtp_attempt_finish(false, $error instanceof WP_Error ? $error : null);
}

/** After wp_mail(): read what PHPMailer really did and keep the per-request result and the site-wide last-transport record. */
function tk_smtp_attempt_finish(bool $sent, $error): void {
    $attempt = tk_smtp_attempt();
    if (!empty($attempt['result'])) {
        return;
    }
    $mailer = $attempt['mailer'] ?? null;
    if (empty($attempt['phpmailer_init']) || !is_object($mailer)) {
        if (!$sent) {
            // wp_mail() failed while composing (e.g. invalid address); no transport was used.
            $attempt['result'] = array('status' => 'failed', 'time' => time(), 'transport' => array(), 'error' => $error ? tk_smtp_redact(trim($error->get_error_message())) : '');
            tk_smtp_attempt($attempt);
        }
        return;
    }
    $attempt['result'] = tk_smtp_send_result($mailer, $sent, $error, $attempt);
    tk_smtp_attempt($attempt);
    tk_smtp_transcript_detach($mailer);
    tk_smtp_record_last_transport($attempt['result'], $attempt);
}

/** Classify a failed send from PHPMailer's untranslated SMTP error, then the (possibly translated) exception text. */
function tk_smtp_failure_status(string $message, array $smtp_error, array $stages): string {
    $auth_reply = (int) substr((string) ($stages['auth'] ?? ''), 0, 3);
    if ($auth_reply >= 400) {
        return 'auth_failed';
    }
    $error = strtolower((string) ($smtp_error['error'] ?? ''));
    if (strpos($error, 'failed to connect') !== false || strpos($error, 'connection failed') !== false || strpos($error, 'starttls') !== false || (!empty($stages['error']) && empty($stages['connect']))) {
        return 'connection_failed';
    }
    if (preg_match('/^(auth|user & password|username|password) command failed/', $error)) {
        return 'auth_failed';
    }
    $code = (int) ($smtp_error['smtp_code'] ?? 0);
    foreach (array('rcpt', 'data_end', 'data', 'mail_from') as $stage) {
        $reply = (int) substr((string) ($stages[$stage] ?? ''), 0, 3);
        if ($reply >= 400) {
            $code = $reply;
            break;
        }
    }
    if ($code >= 400 && $code < 500) {
        return 'deferred';
    }
    if ($code >= 500 && $code < 600) {
        return 'rejected';
    }
    // WordPress translates PHPMailer's messages with core strings ('default' text domain).
    $authenticate = array('SMTP Error: Could not authenticate.', __('SMTP Error: Could not authenticate.', 'default'));
    foreach ($authenticate as $text) {
        if ($text !== '' && stripos($message, $text) !== false) {
            return 'auth_failed';
        }
    }
    $connect = array('SMTP Error: Could not connect to SMTP host.', 'SMTP connect() failed.', __('SMTP Error: Could not connect to SMTP host.', 'default'), __('SMTP connect() failed.', 'default'));
    foreach ($connect as $text) {
        if ($text !== '' && stripos($message, $text) !== false) {
            return 'connection_failed';
        }
    }
    return 'failed';
}

/** PHPMailer's SMTP-level error for the last command (socket error, or server code and text), credentials removed. */
function tk_smtp_smtp_error_detail($phpmailer = null): string {
    if ($phpmailer === null) {
        $phpmailer = $GLOBALS['phpmailer'] ?? null;
    }
    if (!is_object($phpmailer) || !method_exists($phpmailer, 'getSMTPInstance') || strtolower((string) ($phpmailer->Mailer ?? '')) !== 'smtp') {
        return '';
    }
    $smtp = $phpmailer->getSMTPInstance();
    $error = is_object($smtp) && method_exists($smtp, 'getError') ? (array) $smtp->getError() : array();
    $label = trim((string) ($error['error'] ?? ''));
    if ($label === '') {
        return '';
    }
    if ($label === 'Failed to connect to server') {
        $errstr = trim((string) ($error['smtp_code_ex'] ?? ''));
        $errno = trim((string) ($error['smtp_code'] ?? ''));
        return tk_smtp_redact($errstr !== '' ? $errstr . ($errno !== '' && $errno !== '0' ? ' (' . $errno . ')' : '') : '');
    }
    $detail = trim(trim((string) ($error['smtp_code'] ?? '')) . ' ' . trim((string) ($error['detail'] ?? '')));
    return tk_smtp_redact($detail !== '' ? $label . ': ' . $detail : '');
}

function tk_smtp_send_result($mailer, bool $sent, $error, array $attempt): array {
    // Read after send(): these are the values the message actually used, whatever ran on phpmailer_init.
    $transport = tk_smtp_transport_snapshot($mailer);
    $smtp = $transport['mailer'] === 'smtp' && method_exists($mailer, 'getSMTPInstance') ? $mailer->getSMTPInstance() : null;
    $smtp_error = !$sent && is_object($smtp) && method_exists($smtp, 'getError') ? (array) $smtp->getError() : array();
    $queue_id = $sent && is_object($smtp) && method_exists($smtp, 'getLastTransactionID') ? $smtp->getLastTransactionID() : '';
    $transcript = !empty($attempt['capture']) ? tk_smtp_transcript() : array();
    $stages = isset($transcript['stages']) && is_array($transcript['stages']) ? $transcript['stages'] : array();
    $message = $error instanceof WP_Error ? trim((string) $error->get_error_message()) : '';
    if ($sent) {
        $status = $transport['mailer'] === 'smtp' ? 'accepted' : 'sent_without_smtp';
    } else {
        $status = tk_smtp_failure_status($message, $smtp_error, $stages);
    }
    $reply = '';
    if (isset($stages['data_end'])) {
        $reply = (string) $stages['data_end'];
    } elseif (!$sent) {
        foreach (array('rcpt', 'data', 'mail_from', 'auth', 'starttls') as $stage) {
            if (isset($stages[$stage]) && (int) substr((string) $stages[$stage], 0, 3) >= 400) {
                $reply = (string) $stages[$stage];
                break;
            }
        }
        if ($reply === '') {
            $reply = tk_smtp_smtp_error_detail($mailer);
        }
    } elseif ($status === 'accepted') {
        $reply = is_string($queue_id) && $queue_id !== '' ? '250 queued as ' . $queue_id : '250 accepted';
    }
    $detail = !$sent ? tk_smtp_smtp_error_detail($mailer) : '';
    $error_text = tk_smtp_redact($message);
    if ($detail !== '' && stripos($error_text, $detail) === false) {
        $error_text = trim($error_text . ' (' . $detail . ')');
    }
    $error_text = tk_smtp_append_detail($error_text, (string) ($stages['error'] ?? ''));
    return array(
        'status' => $status,
        'time' => time(),
        'duration_ms' => isset($attempt['started']) ? (int) round((microtime(true) - (float) $attempt['started']) * 1000) : 0,
        'transport' => $transport,
        'auth_type' => isset($mailer->AuthType) ? (string) $mailer->AuthType : '',
        'username' => isset($mailer->Username) ? (string) $mailer->Username : '',
        'from' => isset($mailer->From) ? (string) $mailer->From : '',
        'sender' => isset($mailer->Sender) ? (string) $mailer->Sender : '',
        'helo' => tk_smtp_helo_from_transcript($transcript),
        'message_id' => $sent && method_exists($mailer, 'getLastMessageID') ? (string) $mailer->getLastMessageID() : '',
        'queue_id' => is_string($queue_id) ? $queue_id : '',
        'smtp_reply' => tk_smtp_redact($reply),
        'error' => $error_text,
        'stages' => $stages,
        'changed_after_check' => !empty($attempt['final']) ? tk_smtp_transport_drift($attempt['final'], $transport) : array(),
        'transcript' => isset($transcript['lines']) && is_array($transcript['lines']) ? $transcript['lines'] : array(),
    );
}

function tk_smtp_helo_from_transcript(array $transcript): string {
    foreach ((array) ($transcript['lines'] ?? array()) as $line) {
        if (preg_match('/^C: (?:EHLO|HELO) (\S+)/i', (string) $line, $match)) {
            return $match[1];
        }
    }
    return '';
}

/**
 * Site-wide record of the last email's real transport and outcome, shown as the SMTP page warning.
 * Written when anything changes, and refreshed at least every 5 minutes so its time follows the latest email.
 * No recipient, subject or content is stored; addresses in server errors are masked.
 */
function tk_smtp_record_last_transport(array $result, array $attempt): void {
    $transport = isset($result['transport']) && is_array($result['transport']) ? $result['transport'] : array();
    $late = isset($result['changed_after_check']) && is_array($result['changed_after_check']) ? $result['changed_after_check'] : array();
    $data = array(
        'time' => time(),
        'mailer' => (string) ($transport['mailer'] ?? ''),
        'host' => (string) ($transport['host'] ?? ''),
        'port' => (int) ($transport['port'] ?? 0),
        'secure' => (string) ($transport['secure'] ?? ''),
        'auth' => (string) ($transport['auth'] ?? 'off'),
        'tls_verify' => (string) ($transport['tls_verify'] ?? 'on'),
        'status' => (string) ($result['status'] ?? ''),
        'context' => (string) ($attempt['context'] ?? ''),
        'error' => tk_smtp_redact((string) ($result['error'] ?? ''), true),
        'override' => !empty($attempt['override']) ? implode(', ', $attempt['override']['callbacks'] ?: $attempt['override']['fields']) : '',
        'changed_after_check' => !empty($late) ? implode(', ', tk_smtp_hook_callbacks('phpmailer_init', 99999) ?: $late) : '',
    );
    $last = tk_smtp_last_transport();
    $previous = $last;
    unset($previous['time']);
    $compare = $data;
    unset($compare['time']);
    if ($previous === $compare && (time() - (int) ($last['time'] ?? 0)) < 300) {
        return;
    }
    tk_update_option('smtp_last_transport', $data);
}

function tk_smtp_last_transport(): array {
    $data = tk_get_option('smtp_last_transport', array());
    return is_array($data) ? $data : array();
}

function tk_smtp_failure_statuses(): array {
    return array('fail', 'failed', 'auth_failed', 'connection_failed', 'rejected', 'deferred');
}

function tk_smtp_status_label(string $status): string {
    $labels = array(
        'success' => __('Accepted', 'tool-kits'),
        'accepted' => __('Accepted', 'tool-kits'),
        'authenticated' => __('Login OK', 'tool-kits'),
        'connected' => __('Connected', 'tool-kits'),
        'warning' => __('Not via SMTP', 'tool-kits'),
        'sent_without_smtp' => __('Not via SMTP', 'tool-kits'),
        'deferred' => __('Deferred', 'tool-kits'),
        'rejected' => __('Rejected', 'tool-kits'),
        'auth_failed' => __('Login failed', 'tool-kits'),
        'connection_failed' => __('Connection failed', 'tool-kits'),
        'fail' => __('Failed', 'tool-kits'),
        'failed' => __('Failed', 'tool-kits'),
    );
    return $labels[$status] ?? ucfirst(str_replace('_', ' ', $status));
}

function tk_smtp_status_is_ok(string $status): bool {
    return in_array($status, array('success', 'accepted', 'authenticated', 'connected'), true);
}

function tk_smtp_transport_warning(array $opts): string {
    if ((int) $opts['smtp_enabled'] !== 1) {
        return '';
    }
    $last = tk_smtp_last_transport();
    if (empty($last)) {
        return __('No email has been sent since the SMTP settings were saved, so the actual delivery path is not known yet. Send a test email to verify it.', 'tool-kits');
    }
    $source = array();
    if (!empty($last['time'])) {
        $source[] = date_i18n('M d, Y H:i', (int) $last['time']);
    }
    if (!empty($last['context'])) {
        $source[] = tk_smtp_context_label((string) $last['context']);
    }
    $source = !empty($source) ? ' (' . implode(', ', $source) . ')' : '';
    $mailer = isset($last['mailer']) ? strtolower((string) $last['mailer']) : '';
    $host = isset($last['host']) ? strtolower((string) $last['host']) : '';
    if ($mailer !== 'smtp') {
        $message = sprintf(
            'Last detected transport%s is Mailer=%s Host=%s. Email is not leaving through SMTP and can cause spam or unverified sender issues.',
            $source,
            $mailer !== '' ? $mailer : '(empty)',
            $host !== '' ? $host : '(empty)'
        );
        if (!empty($last['changed_after_check'])) {
            $message .= ' ' . sprintf(__('It was switched after Tool Kits configured SMTP, by a phpmailer_init callback that runs last: %s.', 'tool-kits'), (string) $last['changed_after_check']);
        }
        return $message;
    }
    $expected = tk_smtp_expected_transport(tk_smtp_get_config());
    if (!empty(tk_smtp_transport_drift($expected, $last))) {
        return sprintf(
            'Last detected transport%s is %s, but the saved settings require %s. This mismatch can cause spam or unverified sender issues.',
            $source,
            tk_smtp_transport_text($last),
            tk_smtp_transport_text($expected)
        );
    }
    $status = (string) ($last['status'] ?? '');
    if (in_array($status, tk_smtp_failure_statuses(), true)) {
        return sprintf(__('The last email through %1$s:%2$d%3$s was not accepted: %4$s. %5$s', 'tool-kits'), $host, (int) ($last['port'] ?? 0), $source, tk_smtp_status_label($status), (string) ($last['error'] ?? ''));
    }
    if (($last['tls_verify'] ?? 'on') === 'off') {
        return sprintf(__('The last email%s was sent with TLS certificate verification relaxed through PHPMailer SMTPOptions, set by another plugin or theme. Tool Kits never disables verification.', 'tool-kits'), $source);
    }
    if (!empty($last['override'])) {
        return sprintf(__('A plugin or theme changed the SMTP settings after Tool Kits applied them (%1$s). Tool Kits applied the saved settings again, and the last email%2$s left through %3$s.', 'tool-kits'), (string) $last['override'], $source, tk_smtp_transport_text($last));
    }
    return '';
}

function tk_smtp_transport_mismatch_reason(array $opts, array $transport = array()): string {
    if ((int) $opts['enabled'] !== 1) {
        return '';
    }
    $mailer = isset($transport['mailer']) ? strtolower((string) $transport['mailer']) : '';
    $host = isset($transport['host']) ? strtolower((string) $transport['host']) : '';
    if ($mailer !== 'smtp') {
        return sprintf(
            'Configured SMTP was not the final transport. Actual Mailer=%s Host=%s.',
            $mailer !== '' ? $mailer : '(empty)',
            $host !== '' ? $host : '(empty)'
        );
    }
    $expected = tk_smtp_expected_transport($opts);
    if (!empty(tk_smtp_transport_drift($expected, $transport))) {
        return sprintf('The message used %s, but the saved settings require %s.', tk_smtp_transport_text($transport), tk_smtp_transport_text($expected));
    }
    return '';
}

/** Remove credentials from SMTP text; optionally mask email addresses for records kept outside the admin test log. */
function tk_smtp_redact(string $text, bool $hide_addresses = false): string {
    if ($text === '') {
        return '';
    }
    // Client AUTH commands carry base64 credentials. The server's "250 AUTH PLAIN LOGIN" capability line is left alone.
    $text = preg_replace('/^((?:C: )?AUTH\s+(?:PLAIN|LOGIN|XOAUTH2|CRAM-MD5))\s+(?!\[credentials hidden\]|(?:PLAIN|LOGIN|XOAUTH2|CRAM-MD5)\b)\S+/mi', '$1 [credentials hidden]', $text);
    $password = (string) tk_get_option('smtp_password', '');
    if (strlen($password) >= 6) {
        $text = str_replace(array($password, base64_encode($password)), '[redacted]', $text);
    }
    if ($hide_addresses) {
        $text = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[address]', $text);
    }
    return (string) $text;
}

/* SMTP conversation capture, used only by the admin test email and the connection check. */

function tk_smtp_transcript(?array $state = null): array {
    static $data = array();
    if ($state !== null) {
        $data = $state;
    }
    return $data;
}

/** Route PHPMailer debug output into memory. Level 3 adds socket/TLS errors; PHPMailer hides credentials below level 4. */
function tk_smtp_transcript_start($phpmailer): void {
    tk_smtp_transcript(array('lines' => array(), 'stages' => array(), 'command' => '', 'in_data' => false, 'skip' => false, 'dropped' => 0));
    $phpmailer->SMTPDebug = 3;
    $phpmailer->Debugoutput = 'tk_smtp_transcript_line';
}

function tk_smtp_transcript_attach($phpmailer): void {
    $attempt = tk_smtp_attempt();
    if (!isset($attempt['debug_restore'])) {
        $attempt['debug_restore'] = array(
            'level' => isset($phpmailer->SMTPDebug) ? (int) $phpmailer->SMTPDebug : 0,
            'output' => isset($phpmailer->Debugoutput) ? $phpmailer->Debugoutput : 'echo',
        );
        tk_smtp_attempt($attempt);
    }
    tk_smtp_transcript_start($phpmailer);
}

/** Restore the debug settings of the shared PHPMailer instance so later emails in this request are not captured. */
function tk_smtp_transcript_detach($phpmailer): void {
    $attempt = tk_smtp_attempt();
    if (!isset($attempt['debug_restore']) || !is_object($phpmailer)) {
        return;
    }
    $phpmailer->SMTPDebug = $attempt['debug_restore']['level'];
    $phpmailer->Debugoutput = $attempt['debug_restore']['output'];
    unset($attempt['debug_restore']);
    tk_smtp_attempt($attempt);
}

/** PHPMailer Debugoutput callback. Keeps commands and server replies, never message headers or body, never credentials. */
function tk_smtp_transcript_line($str, $level = 0): void {
    $state = tk_smtp_transcript();
    if (!isset($state['lines'])) {
        return;
    }
    $verbs = array('EHLO', 'HELO', 'STARTTLS', 'AUTH', 'MAIL', 'RCPT', 'DATA', 'QUIT', 'RSET', 'NOOP', 'XCLIENT');
    $str = (string) $str;
    $lines = preg_split('/\r\n|\r|\n/', $str);
    if (strpos($str, 'CLIENT -> SERVER:') !== 0 && strpos($str, 'SERVER -> CLIENT:') !== 0) {
        // Connection and TLS notes span lines ("OpenSSL Error messages:\nerror:0A000086:...certificate verify failed"); keep them whole.
        $lines = array(trim((string) preg_replace('/\s*[\r\n]+\s*/', ' ', $str)));
    }
    foreach ($lines as $raw) {
        $line = trim((string) $raw);
        if ($line === '') {
            continue;
        }
        if (strpos($line, 'CLIENT -> SERVER:') === 0) {
            if ($state['in_data']) {
                $state['skip'] = true;
                continue;
            }
            $state['skip'] = false;
            $payload = trim(substr($line, 17));
            $verb = strtoupper((string) preg_replace('/[\s:].*$/s', '', $payload));
            if (in_array($verb, $verbs, true)) {
                $state['command'] = $verb;
                if ($verb === 'AUTH') {
                    $payload = (string) preg_replace('/^(AUTH\s+\S+)\s+\S.*$/i', '$1 [credentials hidden]', $payload);
                }
            } elseif ($state['command'] === 'AUTH') {
                $payload = '[credentials hidden]';
            }
            tk_smtp_transcript_push($state, 'C: ' . tk_smtp_redact($payload));
            continue;
        }
        if (strpos($line, 'SERVER -> CLIENT:') === 0) {
            $state['skip'] = false;
            $payload = trim(substr($line, 17));
            if ($payload === '') {
                // PHPMailer logs an empty reply when the read timed out, e.g. STARTTLS/plain text on an implicit-SSL port.
                if (empty($state['stages']['error'])) {
                    $state['stages']['error'] = sprintf('No reply from the SMTP server within %d s (timed out).', tk_smtp_timeout());
                }
                tk_smtp_transcript_push($state, '! (no reply, timed out)');
                continue;
            }
            tk_smtp_transcript_stage($state, $payload);
            tk_smtp_transcript_push($state, 'S: ' . tk_smtp_redact($payload));
            continue;
        }
        if ($state['skip'] || $state['in_data']) {
            continue;
        }
        if (preg_match('/^\d{3}[ -]/', $line)) {
            // Further lines of a multi-line reply, such as the EHLO capability list.
            tk_smtp_transcript_push($state, 'S: ' . tk_smtp_redact($line));
            continue;
        }
        $note = trim((string) preg_replace('/\s*\[[^\]]*line \d+\]$/', '', $line));
        $note = tk_smtp_redact($note);
        // The first specific error wins; PHPMailer's own summary lines and "closing due to error" repeat it less precisely.
        // "SMTP Error: ..." (mixed case) is PHPMailer's summary; "SMTP ERROR: ..." and socket notes carry the server or OS detail.
        if (empty($state['stages']['error']) && preg_match('/error|failed|refused|timed out|certificate/i', $note) && strpos($note, 'SMTP Error: ') !== 0 && stripos($note, 'closing due to error') === false) {
            $clean = (string) preg_replace(array('/^SMTP ERROR: /', '/^Connection failed\. Error #\d+: /', '/stream_socket_client\(\): /'), '', $note);
            $state['stages']['error'] = substr(trim($clean), 0, 300);
        }
        tk_smtp_transcript_push($state, '! ' . $note);
    }
    tk_smtp_transcript($state);
}

function tk_smtp_transcript_push(array &$state, string $line): void {
    if (count($state['lines']) >= 80) {
        $state['dropped']++;
        return;
    }
    $state['lines'][] = strlen($line) > 300 ? substr($line, 0, 300) . '…' : $line;
}

function tk_smtp_transcript_stage(array &$state, string $reply): void {
    $code = (int) substr($reply, 0, 3);
    if ($state['in_data']) {
        $state['in_data'] = false;
        $state['stages']['data_end'] = $reply;
        return;
    }
    switch ($state['command']) {
        case '':
            if (!isset($state['stages']['connect'])) {
                $state['stages']['connect'] = $reply;
            }
            break;
        case 'EHLO':
        case 'HELO':
            $state['stages']['ehlo'] = $reply;
            break;
        case 'STARTTLS':
            $state['stages']['starttls'] = $reply;
            break;
        case 'AUTH':
            if ($code !== 334) {
                $state['stages']['auth'] = $reply;
            }
            break;
        case 'MAIL':
            $state['stages']['mail_from'] = $reply;
            break;
        case 'RCPT':
            if (!isset($state['stages']['rcpt']) || $code >= (int) substr((string) $state['stages']['rcpt'], 0, 3)) {
                $state['stages']['rcpt'] = $reply;
            }
            break;
        case 'DATA':
            $state['stages']['data'] = $reply;
            if ($code === 354) {
                $state['in_data'] = true;
            }
            break;
        case 'QUIT':
            $state['stages']['quit'] = $reply;
            break;
    }
}

/** One line per SMTP step: connection, TLS, login, envelope and the server's answer to the message. */
function tk_smtp_stage_summary(array $stages, string $secure = ''): string {
    $parts = array();
    $code = function ($key) use ($stages) {
        return substr((string) ($stages[$key] ?? ''), 0, 3);
    };
    if (isset($stages['connect'])) {
        $parts[] = ($secure === 'ssl' ? 'TLS handshake OK, ' : '') . 'connected ' . $code('connect');
    }
    if (isset($stages['starttls'])) {
        $parts[] = 'STARTTLS ' . $code('starttls');
    }
    if (isset($stages['auth'])) {
        $parts[] = 'AUTH ' . $code('auth') . ($code('auth') === '235' ? ' (authenticated)' : ' (rejected)');
    }
    if (isset($stages['mail_from'])) {
        $parts[] = 'MAIL FROM ' . $code('mail_from');
    }
    if (isset($stages['rcpt'])) {
        $parts[] = 'RCPT TO ' . $code('rcpt');
    }
    if (isset($stages['data_end'])) {
        $parts[] = 'message ' . $code('data_end') . ((int) $code('data_end') < 300 ? ' (accepted by server)' : '');
    } elseif (isset($stages['data'])) {
        $parts[] = 'DATA ' . $code('data');
    }
    if (!empty($stages['error'])) {
        $parts[] = 'error: ' . $stages['error'];
    }
    return implode(' → ', $parts);
}

function tk_smtp_new_phpmailer() {
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer') && defined('ABSPATH') && defined('WPINC')) {
        foreach (array('PHPMailer.php', 'SMTP.php', 'Exception.php') as $file) {
            if (is_readable(ABSPATH . WPINC . '/PHPMailer/' . $file)) {
                require_once ABSPATH . WPINC . '/PHPMailer/' . $file;
            }
        }
    }
    if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
        return null;
    }
    return new \PHPMailer\PHPMailer\PHPMailer(true);
}

/** Verify the implicit-TLS certificate of host:port against the system CA store and the host name. */
function tk_smtp_probe_certificate(string $host, int $port): string {
    if (!function_exists('stream_socket_client') || !function_exists('openssl_x509_parse')) {
        return __('not checked: the OpenSSL extension is unavailable', 'tool-kits');
    }
    $context = stream_context_create(array('ssl' => array(
        'capture_peer_cert' => true,
        'verify_peer' => true,
        'verify_peer_name' => true,
        'peer_name' => $host,
        'SNI_enabled' => true,
    )));
    $warning = '';
    set_error_handler(function ($errno, $message) use (&$warning) {
        $warning .= ' ' . $message;
        return true;
    });
    $errno = 0;
    $errstr = '';
    $socket = stream_socket_client('ssl://' . $host . ':' . $port, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $context);
    restore_error_handler();
    if (!is_resource($socket)) {
        $detail = trim((string) preg_replace(array('/stream_socket_client\(\):\s*/', '/\s+/'), array('', ' '), trim($warning . ' ' . $errstr)));
        return sprintf(__('verification failed: %s', 'tool-kits'), $detail !== '' ? $detail : __('TLS handshake failed', 'tool-kits'));
    }
    $params = stream_context_get_params($socket);
    fclose($socket);
    $cert = $params['options']['ssl']['peer_certificate'] ?? null;
    $info = $cert ? openssl_x509_parse($cert) : false;
    if (!is_array($info)) {
        return sprintf(__('verified for %s', 'tool-kits'), $host);
    }
    return sprintf(
        __('verified for %1$s (CN=%2$s; %3$s; issuer %4$s; expires %5$s)', 'tool-kits'),
        $host,
        (string) ($info['subject']['CN'] ?? ''),
        (string) ($info['extensions']['subjectAltName'] ?? ''),
        (string) ($info['issuer']['O'] ?? ($info['issuer']['CN'] ?? '')),
        isset($info['validTo_time_t']) ? gmdate('Y-m-d', (int) $info['validTo_time_t']) : '?'
    );
}

/**
 * Connect, negotiate TLS and log in with the saved settings, then QUIT. No message is sent.
 * Runs on the web server, so it shows what this host can reach (DNS, ports 465/587, certificate, login).
 */
function tk_smtp_connection_probe(): array {
    $config = tk_smtp_get_config();
    $secure = tk_smtp_effective_secure($config['secure'], (int) $config['port']);
    $expected = tk_smtp_expected_transport($config);
    $details = array(
        'smtp_host' => $config['host'],
        'smtp_port' => $config['port'],
        'smtp_secure' => $config['secure'],
        'runtime_secure' => tk_smtp_secure_label($secure),
        'smtp_auth' => $expected['auth'],
        'smtp_user' => $config['username'],
    );
    $result = array('status' => 'connection_failed', 'reason' => '', 'details' => array(), 'transcript' => array());
    if ($config['host'] === '') {
        $result['reason'] = __('No SMTP host is saved.', 'tool-kits');
        $result['details'] = $details;
        return $result;
    }
    $issue = tk_smtp_port_secure_issue($config['port'], $config['secure']);
    if ($config['port'] === 465 && $issue !== '') {
        $result['reason'] = $issue;
        $result['details'] = $details;
        return $result;
    }
    $host = $config['host'];
    $ips = function_exists('gethostbynamel') ? @gethostbynamel($host) : false;
    $details['dns'] = is_array($ips) && !empty($ips) ? implode(', ', $ips) : __('does not resolve', 'tool-kits');
    if (is_array($ips) && !empty($ips) && function_exists('gethostbyaddr')) {
        $ptr = @gethostbyaddr($ips[0]);
        $details['ptr'] = is_string($ptr) && $ptr !== '' && $ptr !== $ips[0] ? $ptr : __('none', 'tool-kits');
    }
    $probes = array();
    $configured_open = false;
    foreach (array_values(array_unique(array((int) $config['port'], 465, 587))) as $port) {
        $errno = 0;
        $errstr = '';
        $started = microtime(true);
        $socket = @fsockopen($host, $port, $errno, $errstr, 4);
        if (is_resource($socket)) {
            fclose($socket);
            $configured_open = $configured_open || $port === (int) $config['port'];
            $probes[] = sprintf('%d open (%d ms)', $port, (int) round((microtime(true) - $started) * 1000));
        } else {
            // A timeout rather than "refused" usually means a firewall or the host's outbound SMTP restriction drops the connection.
            $probes[] = sprintf('%d closed%s', $port, $errstr !== '' ? ': ' . $errstr . ($errno ? ' (' . $errno . ')' : '') : '');
        }
    }
    $details['port_probe'] = implode(', ', $probes);
    if (!$configured_open) {
        $result['status'] = 'connection_failed';
        $result['reason'] = sprintf(__('This web server cannot open a TCP connection to %1$s:%2$d (%3$s). Check the host and port, and ask the hosting provider whether outbound SMTP is blocked.', 'tool-kits'), $host, $config['port'], $details['port_probe']);
        $result['details'] = $details;
        return $result;
    }
    if ($secure === 'ssl') {
        $details['tls_certificate'] = tk_smtp_probe_certificate($host, (int) $config['port']);
    }
    $mailer = tk_smtp_new_phpmailer();
    if (!$mailer) {
        $result['reason'] = __('WordPress PHPMailer is not available.', 'tool-kits');
        $result['details'] = $details;
        return $result;
    }
    $mailer->isMail();
    tk_smtp_apply_config($mailer, $config);
    tk_smtp_transcript_start($mailer);
    $error = '';
    try {
        $connected = $mailer->smtpConnect($mailer->SMTPOptions);
    } catch (Exception $exception) {
        $connected = false;
        $error = trim($exception->getMessage());
    }
    $detail = tk_smtp_smtp_error_detail($mailer);
    $smtp_error = (array) $mailer->getSMTPInstance()->getError();
    if ($connected) {
        $mailer->smtpClose();
    }
    $transcript = tk_smtp_transcript();
    tk_smtp_transcript(array());
    $stages = isset($transcript['stages']) && is_array($transcript['stages']) ? $transcript['stages'] : array();
    $result['transcript'] = isset($transcript['lines']) ? $transcript['lines'] : array();
    $details['smtp_stages'] = tk_smtp_stage_summary($stages, $secure);
    $details['runtime_helo'] = tk_smtp_helo_from_transcript($transcript);
    $result['details'] = $details;
    if ($connected) {
        $result['status'] = $mailer->SMTPAuth ? 'authenticated' : 'connected';
        $result['reason'] = $mailer->SMTPAuth
            ? sprintf(__('Connected to %1$s:%2$d with %3$s and logged in as %4$s. No message was sent.', 'tool-kits'), $host, $config['port'], tk_smtp_secure_label($secure), $config['username'])
            : sprintf(__('Connected to %1$s:%2$d with %3$s. Authentication is off. No message was sent.', 'tool-kits'), $host, $config['port'], tk_smtp_secure_label($secure));
        return $result;
    }
    $result['status'] = tk_smtp_failure_status($error, $smtp_error, $stages) === 'auth_failed' ? 'auth_failed' : 'connection_failed';
    $reason = tk_smtp_redact($error);
    foreach (array($detail, (string) ($stages['error'] ?? '')) as $extra) {
        $reason = tk_smtp_append_detail($reason, $extra);
    }
    if ($result['status'] === 'auth_failed') {
        $reason = trim($reason . ' ' . tk_smtp_auth_hint($config));
    } elseif ($issue !== '') {
        $reason = trim($reason . ' ' . $issue);
    }
    $note = tk_smtp_auth_note();
    $result['reason'] = $note !== '' ? $note . ' ' . $reason : $reason;
    return $result;
}

function tk_smtp_connection_test_handler(): void {
    tk_require_admin_post('tk_smtp_connection_test');
    if (function_exists('set_time_limit')) {
        // Port probes, the certificate check and the SMTP login each have their own timeout; allow them to add up.
        @set_time_limit(120);
    }
    $probe = tk_smtp_connection_probe();
    $details = $probe['details'];
    tk_smtp_test_log_record('', $probe['status'], __('Connection check only. No message was sent.', 'tool-kits'), $probe['reason'], $details, $probe['transcript']);
    tk_log('SMTP connection check: ' . $probe['status']);
    wp_safe_redirect(add_query_arg(array('page' => 'tool-kits-smtp', 'tk_smtp_test' => $probe['status']), admin_url('admin.php')) . '#test');
    exit;
}

/** Append an SMTP detail to a message unless the message already contains it. */
function tk_smtp_append_detail(string $message, string $detail): string {
    $detail = trim($detail);
    if ($detail === '') {
        return $message;
    }
    $core = trim((string) preg_replace('/^(?:SMTP ERROR: )?(?:Failed to connect to server: )?/i', '', $detail));
    if ($core !== '' && stripos($message, $core) !== false) {
        return $message;
    }
    // "Unable to connect to ssl://host:465 (Connection refused)" adds nothing when the cause is already there.
    if (preg_match('/\(([^()]+)\)\s*$/', $core, $cause) && stripos($message, trim($cause[1])) !== false) {
        return $message;
    }
    return trim($message . ' ' . $detail);
}

/** Decide the test email's status from what PHPMailer did, not from wp_mail()'s return value alone. */
function tk_smtp_test_outcome(bool $sent, array $attempt, array $config): array {
    $result = isset($attempt['result']) && is_array($attempt['result']) ? $attempt['result'] : array();
    if (empty($result) && !empty($attempt['phpmailer_init']) && isset($attempt['mailer']) && is_object($attempt['mailer'])) {
        // WordPress before 5.9 has no wp_mail_succeeded action.
        $result = tk_smtp_send_result($attempt['mailer'], $sent, null, $attempt);
    }
    $outcome = array('status' => '', 'reason' => '', 'details' => array(), 'transcript' => isset($result['transcript']) ? $result['transcript'] : array());
    if (empty($attempt['phpmailer_init'])) {
        $bypass = tk_smtp_bypass_reason();
        if ($sent) {
            $outcome['status'] = 'warning';
            $outcome['reason'] = trim(__('wp_mail() reported success, but WordPress never handed the message to PHPMailer, so it did not go through the configured SMTP server.', 'tool-kits') . ' ' . $bypass);
        } else {
            $outcome['status'] = 'failed';
            $error = tk_smtp_test_log_get_error();
            $outcome['reason'] = trim(($error !== '' ? $error : __('wp_mail() stopped before PHPMailer ran.', 'tool-kits')) . ' ' . $bypass);
        }
        $outcome['details']['transport_mailer'] = __('PHPMailer not used', 'tool-kits');
        return $outcome;
    }
    $status = (string) ($result['status'] ?? ($sent ? 'accepted' : 'failed'));
    $transport = isset($result['transport']) && is_array($result['transport']) ? $result['transport'] : array();
    $reason = '';
    if ($sent && $status === 'sent_without_smtp' && empty($config['enabled'])) {
        $reason = __('SMTP Delivery is turned off, so WordPress handed this message to PHP mail(). Acceptance by the local mail system is not SMTP delivery.', 'tool-kits');
    } elseif ($sent) {
        $mismatch = tk_smtp_transport_mismatch_reason($config, $transport);
        if ($mismatch !== '') {
            $status = 'warning';
            $reason = $mismatch;
            if (!empty($result['changed_after_check'])) {
                $reason .= ' ' . sprintf(__('It was changed after Tool Kits\' final check, by: %s.', 'tool-kits'), implode(', ', tk_smtp_hook_callbacks('phpmailer_init', 99999)) ?: implode(', ', $result['changed_after_check']));
            }
        }
    } else {
        // PHPMailer's message with the SMTP detail and advice (tk_smtp_test_log_capture_wp_mail_error), plus any TLS/socket error seen in the conversation.
        $reason = tk_smtp_test_log_get_error();
        if ($reason === '') {
            $reason = (string) ($result['error'] ?? '');
        }
        $reason = tk_smtp_append_detail($reason, (string) ($result['stages']['error'] ?? ''));
    }
    if (!empty($attempt['override'])) {
        $callbacks = !empty($attempt['override']['callbacks']) ? implode(', ', $attempt['override']['callbacks']) : __('unknown callback', 'tool-kits');
        $reason = trim($reason . ' ' . sprintf(__('A later phpmailer_init callback changed %1$s after Tool Kits configured SMTP (%2$s). Tool Kits applied the saved SMTP settings again before sending.', 'tool-kits'), implode(', ', $attempt['override']['fields']), $callbacks));
    }
    $outcome['status'] = $status;
    $outcome['reason'] = $reason;
    $outcome['details'] = array(
        'runtime_mailer' => (string) ($transport['mailer'] ?? ''),
        'runtime_host' => (string) ($transport['host'] ?? ''),
        'runtime_port' => (int) ($transport['port'] ?? 0),
        'runtime_secure' => tk_smtp_secure_label((string) ($transport['secure'] ?? '')),
        'runtime_auth' => (string) ($transport['auth'] ?? ''),
        'runtime_auth_type' => (string) ($result['auth_type'] ?? '') !== '' ? (string) $result['auth_type'] : (($transport['auth'] ?? '') === 'on' ? 'auto (server offer)' : ''),
        'runtime_tls_verify' => (string) ($transport['tls_verify'] ?? ''),
        'runtime_from' => (string) ($result['from'] ?? ''),
        'runtime_sender' => (string) ($result['sender'] ?? ''),
        'runtime_helo' => (string) ($result['helo'] ?? ''),
        'smtp_stages' => tk_smtp_stage_summary(isset($result['stages']) && is_array($result['stages']) ? $result['stages'] : array(), (string) ($transport['secure'] ?? '')),
        'smtp_reply' => (string) ($result['smtp_reply'] ?? ''),
        'queue_id' => (string) ($result['queue_id'] ?? ''),
        'message_id' => (string) ($result['message_id'] ?? ''),
        'duration_ms' => (int) ($result['duration_ms'] ?? 0),
        'sent_at' => gmdate('Y-m-d H:i:s', (int) ($result['time'] ?? time())) . ' UTC',
        // Older log readers show these two.
        'transport_mailer' => (string) ($transport['mailer'] ?? ''),
        'transport_host' => (string) ($transport['host'] ?? ''),
    );
    return $outcome;
}

function tk_smtp_from_username_match(): bool {
    $from = tk_get_option('smtp_from_email', '');
    $username = tk_get_option('smtp_username', '');
    $from_domain = tk_smtp_email_domain($from);
    $username_domain = tk_smtp_email_domain($username);
    return $from_domain !== '' && $from_domain === $username_domain;
}

function tk_smtp_test_log_last_entry(): ?array {
    $log = tk_smtp_test_log_get();
    return !empty($log) ? $log[0] : null;
}

function tk_smtp_test_log_last_failure_reason(): string {
    $last = tk_smtp_test_log_last_entry();
    if ($last && isset($last['status']) && in_array((string) $last['status'], tk_smtp_failure_statuses(), true) && !empty($last['reason'])) {
        return (string) $last['reason'];
    }
    return '';
}

function tk_smtp_test_log_format_sender(): string {
    $email = tk_get_option('smtp_from_email', '');
    $name = tk_get_option('smtp_from_name', '');
    if ($email === '') {
        return __('(default)', 'tool-kits');
    }
    if ($name === '') {
        return $email;
    }
    return sprintf('%s <%s>', $name, $email);
}

/** Log detail labels. "Configured" values come from saved settings; "Actual" values were read from PHPMailer after sending. */
function tk_smtp_test_log_detail_labels(): array {
    return array(
        'from' => 'From',
        'from_name' => 'From Name',
        'reply_to' => 'Reply-To',
        'return_path' => 'Return-Path',
        'content_type' => 'Content-Type',
        'smtp_host' => 'Configured Host',
        'smtp_port' => 'Configured Port',
        'smtp_secure' => 'Configured Encryption',
        'smtp_timeout' => 'Timeout',
        'smtp_autotls' => 'AutoTLS',
        'smtp_auth' => 'Configured Auth',
        'smtp_auth_method' => 'Auth Method',
        'smtp_user' => 'User',
        'force_from' => 'Force From',
        'return_path_enabled' => 'Return-Path Enabled',
        'auth_check' => 'SPF/DKIM/DMARC records',
        'runtime_mailer' => 'Actual Mailer',
        'runtime_host' => 'Actual Host',
        'runtime_port' => 'Actual Port',
        'runtime_secure' => 'Actual Encryption',
        'runtime_auth' => 'Actual SMTPAuth',
        'runtime_auth_type' => 'Actual Auth Type',
        'runtime_tls_verify' => 'TLS Certificate Check',
        'runtime_from' => 'Actual From',
        'runtime_sender' => 'Envelope Sender (Return-Path)',
        'runtime_helo' => 'EHLO Name',
        'smtp_stages' => 'SMTP Steps',
        'smtp_reply' => 'Server Response',
        'queue_id' => 'Server Queue ID',
        'message_id' => 'Message-ID',
        'duration_ms' => 'Duration (ms)',
        'sent_at' => 'Sent At',
        'dns' => 'DNS',
        'ptr' => 'Reverse DNS (PTR)',
        'port_probe' => 'Port Reachability',
        'tls_certificate' => 'TLS Certificate',
        'transport_mailer' => 'Transport',
        'transport_host' => 'Transport Host',
    );
}

function tk_smtp_test_log_get_details_array(array $details): array {
    if (empty($details)) {
        return array();
    }
    $map = tk_smtp_test_log_detail_labels();
    $out = array();
    foreach ($details as $k => $v) {
        $label = isset($map[$k]) ? $map[$k] : ucfirst(str_replace('_', ' ', $k));
        $out[$label] = $v;
    }
    return $out;
}

function tk_smtp_test_log_format_details(array $details): string {
    $map = tk_smtp_test_log_detail_labels();
    $parts = array();
    foreach ($map as $key => $label) {
        if (!isset($details[$key]) || $details[$key] === '') {
            continue;
        }
        $parts[] = $label . ': ' . $details[$key];
    }
    return implode(' | ', $parts);
}

function tk_smtp_test_log_clear() {
    if (!tk_is_admin_user()) {
        wp_die('Forbidden');
    }
    tk_check_nonce('tk_smtp_test_log_clear');
    tk_update_option('smtp_test_log', array());
    $redirect = add_query_arg(array(
        'page' => 'tool-kits-smtp',
        'tk_smtp_log_cleared' => '1',
    ), admin_url('admin.php'));
    wp_redirect($redirect);
    exit;
}
