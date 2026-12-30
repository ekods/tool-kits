<?php
// No wp-load, database, mail or network. Exercises the SMTP transport path with a fake PHPMailer:
// encryption/port mapping, no PHP mail() fallback, re-applying SMTP after a later phpmailer_init override,
// runtime result classification, the last-transport record and warning, transcript redaction and settings saves.
error_reporting(E_ALL);
set_error_handler(function ($level, $message) {
    if (error_reporting() & $level) { throw new RuntimeException($message); }
    return false;
});
define('ABSPATH', __DIR__ . '/');
define('WPINC', 'missing-wp-includes');
$options = array();
$writes = 0;
$checks = 0;
$test_email_mailer = null;
$_POST = array();
function tk_get_option($key, $default = null) { return array_key_exists($key, $GLOBALS['options']) ? $GLOBALS['options'][$key] : $default; }
function tk_update_option($key, $value) { $GLOBALS['options'][$key] = $value; if ($key === 'smtp_last_transport') { $GLOBALS['writes']++; } }
function tk_update_options(array $values) { foreach ($values as $key => $value) { tk_update_option($key, $value); } }
function tk_log($message) { $GLOBALS['logged'][] = $message; }
function tk_require_admin_post($action) {}
function __($text, $domain = '') { return $text; }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function sanitize_text_field($value) { return trim((string) $value); }
function sanitize_email($value) { return trim((string) $value); }
function is_email($value) { return (bool) filter_var($value, FILTER_VALIDATE_EMAIL); }
function wp_unslash($value) { return $value; }
function admin_url($path = '') { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg($args, $url) { return $url . '?' . http_build_query($args); }
function wp_safe_redirect($url) { throw new LogicException($url); }
function wp_redirect($url) { wp_safe_redirect($url); }
function sanitize_textarea_field($value) { return trim((string) $value); }
function wp_specialchars_decode($value, $flags) { return htmlspecialchars_decode($value, $flags); }
function get_option($key) { return $key === 'admin_email' ? 'admin@example.test' : 'SMTP regression'; }
function current_time($type, $gmt) { return time(); }
function wp_mail($recipient, $subject, $message, $headers) {
    $mailer = $GLOBALS['test_email_mailer'];
    if ($mailer === null) {
        throw new RuntimeException('Send test email reached wp_mail despite the port 465 configuration error');
    }
    send_through_hooks($mailer);
    return true;
}
function date_i18n($format, $time) { return gmdate($format, $time); }
function is_wp_error($value) { return $value instanceof WP_Error; }
class WP_Error {
    private $message;
    public function __construct($code = '', $message = '') { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
class FakeHook { public $callbacks = array(); }
class FakeSMTP {
    public $Timelimit = 300; public $error = array('error' => '', 'detail' => '', 'smtp_code' => '', 'smtp_code_ex' => ''); public $queue = false;
    public function getError() { return $this->error; }
    public function getLastTransactionID() { return $this->queue; }
}
class FakeMailer {
    public $Mailer = 'mail'; public $Host = 'localhost'; public $Port = 25; public $SMTPSecure = ''; public $SMTPAutoTLS = true; public $SMTPAuth = false;
    public $Username = ''; public $Password = ''; public $AuthType = ''; public $From = 'wordpress@example.test'; public $FromName = 'WordPress';
    public $Sender = ''; public $Timeout = 300; public $SMTPOptions = array(); public $SMTPDebug = 0; public $Debugoutput = 'echo';
    public $smtp; public $reply_to = array(); public $message_id = '<abc@example.test>';
    public function __construct() { $this->smtp = new FakeSMTP(); }
    public function isSMTP() { $this->Mailer = 'smtp'; }
    public function isMail() { $this->Mailer = 'mail'; }
    public function setFrom($address, $name = '', $auto = true) { $this->From = $address; $this->FromName = $name; }
    public function addReplyTo($address, $name = '') { $this->reply_to[] = $address; }
    public function getReplyToAddresses() { return $this->reply_to; }
    public function getSMTPInstance() { return $this->smtp; }
    public function getLastMessageID() { return $this->message_id; }
}
require dirname(__DIR__) . '/includes/smtp.php';
function check_transport($condition, $message) { if (!$condition) { throw new RuntimeException($message); } $GLOBALS['checks']++; }
function smtp_fixture_settings(array $over = array()) {
    $GLOBALS['options'] = array_merge(array(
        'smtp_enabled' => 1, 'smtp_provider' => 'custom', 'smtp_host' => 'smtp.example.test', 'smtp_port' => 465,
        'smtp_secure' => 'ssl', 'smtp_username' => 'sender@example.test', 'smtp_password' => 'mailbox-password',
        'smtp_from_email' => 'sender@example.test', 'smtp_from_name' => 'Example Site', 'smtp_force_from' => 1, 'smtp_return_path' => 1,
    ), $over);
}
/** Run one wp_mail() through the hooks in core order: wp_mail filter, phpmailer_init 99999 and PHP_INT_MAX, then succeeded/failed. */
function send_through_hooks(FakeMailer $mailer, $late = null, $after_final = null, $error = null) {
    tk_smtp_attempt_begin(array());
    $mailer->isMail();
    tk_smtp_phpmailer_init($mailer);
    if ($late) { $late($mailer); }
    tk_smtp_capture_transport_observer($mailer);
    if ($after_final) { $after_final($mailer); }
    $error === null ? tk_smtp_attempt_succeeded(array()) : tk_smtp_attempt_failed($error);
    return tk_smtp_attempt();
}

// 1. Encryption mapping and port compatibility. "TSSL (Auto)" used to mean STARTTLS on every port.
check_transport(tk_smtp_effective_secure('ssl', 465) === 'ssl' && tk_smtp_effective_secure('tls', 587) === 'tls' && tk_smtp_effective_secure('none', 25) === '', 'Explicit encryption mapping changed');
check_transport(tk_smtp_effective_secure('tssl', 465) === 'ssl' && tk_smtp_effective_secure('tssl', 587) === 'tls', 'TSSL (Auto) does not choose SMTPS on 465 and STARTTLS elsewhere');
check_transport(tk_smtp_port_secure_issue(465, 'ssl') === '' && tk_smtp_port_secure_issue(587, 'tls') === '' && tk_smtp_port_secure_issue(465, 'tssl') === '', 'Valid port/encryption pairs were flagged');
check_transport(strpos(tk_smtp_port_secure_issue(465, 'tls'), 'implicit SSL') !== false && strpos(tk_smtp_port_secure_issue(587, 'ssl'), 'STARTTLS') !== false && tk_smtp_port_secure_issue(465, 'none') !== '', 'Incompatible port/encryption pairs were not flagged');

// 2. The saved settings become the runtime transport, with a bounded timeout and aligned envelope sender.
smtp_fixture_settings();
$mailer = new FakeMailer();
$attempt = send_through_hooks($mailer);
check_transport($mailer->Mailer === 'smtp' && $mailer->Host === 'smtp.example.test' && $mailer->Port === 465 && $mailer->SMTPSecure === 'ssl' && $mailer->SMTPAuth === true, 'Runtime transport does not match the saved SSL/465 settings');
check_transport($mailer->Username === 'sender@example.test' && $mailer->Password === 'mailbox-password' && $mailer->AuthType === '', 'Password authentication was not configured');
check_transport($mailer->Timeout === 30 && $mailer->smtp->Timelimit === 30, 'PHPMailer kept its 300 s connect/reply timeout');
check_transport($mailer->From === 'sender@example.test' && $mailer->Sender === 'sender@example.test' && $mailer->reply_to === array('wordpress@example.test'), 'From, envelope sender or Reply-To are not aligned with the mailbox');
check_transport($attempt['result']['status'] === 'accepted' && $attempt['result']['message_id'] === '<abc@example.test>', 'Accepted SMTP send was not recorded as accepted');
$last = tk_smtp_last_transport();
check_transport($last['mailer'] === 'smtp' && $last['host'] === 'smtp.example.test' && $last['port'] === 465 && $last['secure'] === 'ssl' && $last['auth'] === 'on' && $last['status'] === 'accepted' && $last['context'] !== '' && $last['time'] > 0, 'Last transport record does not hold the runtime values');
check_transport(tk_smtp_transport_warning(array('smtp_enabled' => 1)) === '', 'A matching SMTP send still shows a warning');
// A stale record cannot hide a password: the record never holds credentials or recipients.
check_transport(strpos(serialize($last), 'mailbox-password') === false, 'Last transport record contains the password');

// 3. Same transport again within 5 minutes: no extra write. A changed status is written at once.
$writes = 0;
send_through_hooks(new FakeMailer());
check_transport($writes === 0, 'An unchanged transport rewrote the record on every email');
$failed = new FakeMailer();
$failed->smtp->error = array('error' => 'Failed to connect to server', 'detail' => '', 'smtp_code' => '111', 'smtp_code_ex' => 'Connection refused');
$attempt = send_through_hooks($failed, null, null, new WP_Error('wp_mail_failed', 'SMTP Error: Could not connect to SMTP host. Failed to connect to server'));
check_transport($writes === 1 && $attempt['result']['status'] === 'connection_failed' && strpos($attempt['result']['error'], 'Connection refused (111)') !== false, 'Connection failure lost its socket error or was not recorded');
check_transport(strpos(tk_smtp_transport_warning(array('smtp_enabled' => 1)), 'was not accepted: Connection failed') !== false, 'Warning does not report the failed SMTP send');

// 4. A theme/plugin switching back to mail() after Tool Kits (the reported Mailer=mail Host=localhost) is undone and named.
$GLOBALS['wp_filter'] = array('phpmailer_init' => new FakeHook());
$GLOBALS['wp_filter']['phpmailer_init']->callbacks = array(
    99999 => array(array('function' => 'tk_smtp_phpmailer_init')),
    100000 => array(array('function' => 'theme_force_php_mail')),
    PHP_INT_MAX => array(array('function' => 'tk_smtp_capture_transport_observer')),
);
$mailer = new FakeMailer();
$attempt = send_through_hooks($mailer, function ($m) { $m->isMail(); $m->Host = 'localhost'; });
check_transport($mailer->Mailer === 'smtp' && $mailer->Host === 'smtp.example.test' && $attempt['result']['status'] === 'accepted', 'A later isMail() override was not undone before sending');
check_transport($attempt['override']['fields'] === array('mailer', 'host') && $attempt['override']['callbacks'] === array('theme_force_php_mail @100000'), 'The override and the callback that caused it were not recorded');
check_transport(strpos(tk_smtp_transport_warning(array('smtp_enabled' => 1)), 'theme_force_php_mail @100000') !== false, 'Warning does not name the overriding callback');
// A change after the final check cannot be undone, but it is reported instead of being counted as SMTP.
$attempt = send_through_hooks(new FakeMailer(), null, function ($m) { $m->isMail(); $m->Host = 'localhost'; });
check_transport($attempt['result']['status'] === 'sent_without_smtp' && $attempt['result']['changed_after_check'] === array('mailer', 'host'), 'Mail sent through mail() after the final check was reported as SMTP');
$warning = tk_smtp_transport_warning(array('smtp_enabled' => 1));
check_transport(strpos($warning, 'Mailer=mail Host=localhost') !== false && strpos($warning, 'theme_force_php_mail') !== false, 'Warning for a mail() send lacks the transport or the callback');
$outcome = tk_smtp_test_outcome(true, $attempt, tk_smtp_get_config());
check_transport($outcome['status'] === 'warning' && strpos($outcome['reason'], 'Actual Mailer=mail') !== false, 'Test email sent through mail() was reported as accepted');
unset($GLOBALS['wp_filter']);

// 5. SMTP enabled with no host fails loudly instead of falling back to PHP mail().
smtp_fixture_settings(array('smtp_host' => ''));
$mailer = new FakeMailer();
tk_smtp_phpmailer_init($mailer);
check_transport($mailer->Mailer === 'smtp' && $mailer->Host === '' && strpos(tk_smtp_auth_note(), 'no SMTP host is saved') !== false, 'Enabled SMTP with a blank host still fell back to PHP mail()');
tk_smtp_test_log_clear_error();
tk_smtp_test_log_capture_wp_mail_error(new WP_Error('wp_mail_failed', 'SMTP Error: Could not connect to SMTP host.'));
check_transport(strpos(tk_smtp_test_log_get_error(), 'SMTP Delivery is enabled but no SMTP host is saved') === 0 && strpos(tk_smtp_test_log_get_error(), 'full mailbox address') === false, 'Blank-host error is missing or carries an unrelated login hint');
// SMTP disabled: Tool Kits leaves WordPress' mail() alone.
smtp_fixture_settings(array('smtp_enabled' => 0));
$mailer = new FakeMailer();
send_through_hooks($mailer);
check_transport($mailer->Mailer === 'mail' && $mailer->Host === 'localhost', 'Disabled SMTP still changed the transport');

// 6. wp_mail() returning true without PHPMailer (pre_wp_mail short-circuit or replaced wp_mail) is not success.
smtp_fixture_settings();
tk_smtp_attempt_begin(array());
$outcome = tk_smtp_test_outcome(true, tk_smtp_attempt(), tk_smtp_get_config());
check_transport($outcome['status'] === 'warning' && strpos($outcome['reason'], 'never handed the message to PHPMailer') !== false, 'A bypassed wp_mail() was reported as accepted');

// 7. Failure classification from PHPMailer's untranslated SMTP errors and the captured replies.
check_transport(tk_smtp_failure_status('x', array('error' => 'Failed to connect to server'), array()) === 'connection_failed', 'Socket failure not classified');
check_transport(tk_smtp_failure_status('x', array(), array('connect' => '220 ok', 'auth' => '535 5.7.8 bad')) === 'auth_failed', 'Rejected login not classified');
check_transport(tk_smtp_failure_status('x', array('error' => 'RCPT TO command failed', 'smtp_code' => '451'), array()) === 'deferred', '4xx not classified as deferred');
check_transport(tk_smtp_failure_status('x', array('error' => 'DATA END command failed', 'smtp_code' => '550'), array()) === 'rejected', '5xx not classified as rejected');
check_transport(tk_smtp_failure_status('SMTP Error: Could not authenticate.', array(), array()) === 'auth_failed' && tk_smtp_failure_status('Could not instantiate mail function.', array(), array()) === 'failed', 'Message fallback classification changed');

// 8. Transcript keeps commands and replies, never credentials or message content.
$mailer = new FakeMailer();
tk_smtp_transcript_start($mailer);
check_transport($mailer->SMTPDebug === 3 && $mailer->Debugoutput === 'tk_smtp_transcript_line', 'Debug capture not attached below the credential level');
foreach (array(
    "SERVER -> CLIENT: 220-smtp.example.test ESMTP Exim\r\n220 no bulk mail\r\n",
    "CLIENT -> SERVER: EHLO example.test\r\n",
    "SERVER -> CLIENT: 250-smtp.example.test Hello\r\n250-AUTH PLAIN LOGIN\r\n250 HELP\r\n",
    "CLIENT -> SERVER: AUTH PLAIN " . base64_encode("\0sender@example.test\0mailbox-password") . "\r\n",
    "SERVER -> CLIENT: 235 Authentication succeeded\r\n",
    "CLIENT -> SERVER: MAIL FROM:<sender@example.test>\r\n", "SERVER -> CLIENT: 250 OK\r\n",
    "CLIENT -> SERVER: RCPT TO:<sender@example.test>\r\n", "SERVER -> CLIENT: 250 Accepted\r\n",
    "CLIENT -> SERVER: DATA\r\n", "SERVER -> CLIENT: 354 Enter message\r\n",
    "CLIENT -> SERVER: Subject: Appointment\r\n", "CLIENT -> SERVER: Patient: Jane Tan, NRIC S1234567A\r\n", "CLIENT -> SERVER: .\r\n",
    "SERVER -> CLIENT: 250 OK id=1tKabc-000123-AB\r\n",
    "Connection failed. Error #2: stream_socket_client(): SSL operation failed with code 1. OpenSSL Error messages:\nerror:0A000086:SSL routines::certificate verify failed [SMTP.php line 423]",
) as $line) { tk_smtp_transcript_line($line, 3); }
$transcript = tk_smtp_transcript();
$text = implode("\n", $transcript['lines']);
check_transport(strpos($text, 'mailbox-password') === false && strpos($text, base64_encode("\0sender@example.test\0mailbox-password")) === false && strpos($text, 'C: AUTH PLAIN [credentials hidden]') !== false, 'Transcript exposes SMTP credentials');
check_transport(strpos($text, 'Jane Tan') === false && strpos($text, 'Appointment') === false, 'Transcript stored message headers or body');
check_transport(strpos($text, 'S: 250-AUTH PLAIN LOGIN') !== false && tk_smtp_redact(tk_smtp_redact('C: AUTH LOGIN abc')) === 'C: AUTH LOGIN [credentials hidden]', 'Redaction altered capability lines or is not idempotent');
check_transport($transcript['stages']['auth'] === '235 Authentication succeeded' && $transcript['stages']['data_end'] === '250 OK id=1tKabc-000123-AB' && $transcript['stages']['rcpt'] === '250 Accepted', 'SMTP steps were not tracked');
check_transport(strpos($transcript['stages']['error'], 'certificate verify failed') !== false && tk_smtp_helo_from_transcript($transcript) === 'example.test', 'TLS error or EHLO name lost');
check_transport(strpos(tk_smtp_stage_summary($transcript['stages'], 'ssl'), 'AUTH 235 (authenticated)') !== false, 'Step summary missing authentication');
check_transport(tk_smtp_redact('Bounce for jane@gmail.com', true) === 'Bounce for [address]', 'Addresses kept in the site-wide record');
tk_smtp_transcript(array());

// 9. Saving: blank host cannot enable SMTP, the stale transport is cleared, a blank password keeps the saved one.
smtp_fixture_settings(array('smtp_last_transport' => array('mailer' => 'mail', 'host' => 'localhost')));
$_POST = array('smtp_enabled' => '1', 'smtp_provider' => 'custom', 'smtp_host' => '', 'smtp_port' => '465', 'smtp_secure' => 'ssl', 'smtp_username' => 'sender@example.test', 'smtp_password' => '');
try { tk_smtp_save(); throw new RuntimeException('No redirect'); } catch (LogicException $redirect) { $location = $redirect->getMessage(); }
check_transport($options['smtp_enabled'] === 0 && strpos($location, 'tk_saved=host_missing') !== false, 'SMTP was enabled without a host');
check_transport($options['smtp_last_transport'] === array() && $options['smtp_password'] === 'mailbox-password', 'Save kept the stale transport or erased the password');
$_POST['smtp_host'] = 'smtp.example.test';
try { tk_smtp_save(); } catch (LogicException $redirect) { $location = $redirect->getMessage(); }
check_transport($options['smtp_enabled'] === 1 && strpos($location, 'tk_saved=1') !== false && tk_smtp_get_config()['host'] === 'smtp.example.test', 'Valid settings were not saved and read back');
check_transport(strpos(tk_smtp_transport_warning(array('smtp_enabled' => 1)), 'No email has been sent since the SMTP settings were saved') === 0, 'Warning after save still describes the old transport');

// 10. DNS advisories flag records that exist but fail or do not enforce, without changing the score.
$rows = tk_smtp_dns_advisories('example.test', array('v=spf1 a ~all', 'v=spf1 mx ~all'), array('v=DMARC1; p=none;'));
check_transport($rows[0]['label'] === 'SPF count' && !$rows[0]['ok'] && $rows[1]['label'] === 'DMARC policy' && !$rows[1]['ok'] && strpos($rows[1]['detail'], 'monitoring only') !== false, 'Duplicate SPF or DMARC p=none not flagged');
$rows = tk_smtp_dns_advisories('example.test', array(), array('v=DMARC1; p=reject; rua=mailto:d@example.test'));
check_transport(count($rows) === 1 && $rows[0]['ok'], 'An enforcing DMARC policy with reports was flagged');
$row = tk_smtp_caa_row('www.example.test', 'www.example.test', array());
check_transport(!$row['ok'] && $row['advisory'] && $row['record'] === 'example.test CAA 0 issue "letsencrypt.org"', 'Missing CAA has no example record');
$row = tk_smtp_caa_row('www.example.test', 'www.example.test', null);
check_transport(!isset($row['record']) && strpos($row['detail'], 'lookup failed') !== false, 'A failed CAA lookup was reported as a missing record');
$row = tk_smtp_caa_row('www.example.test', 'example.test', array(array('tag' => 'issue', 'value' => 'pki.goog')));
check_transport($row['ok'] && !isset($row['record']) && $row['detail'] === 'example.test: issue "pki.goog"', 'A published CAA record was flagged');
check_transport(!tk_smtp_caa_row('example.test', 'example.test', array(array('tag' => 'iodef', 'value' => 'mailto:a@example.test')))['ok'], 'CAA without an issue tag was accepted');
check_transport(tk_smtp_caa_checks('localhost') === array() && tk_smtp_caa_checks('127.0.0.1') === array(), 'Local hosts were looked up');

// An implicit-TLS server waits for the handshake before greeting the client on port 465.
smtp_fixture_settings(array('smtp_secure' => 'tls', 'smtp_username' => '', 'smtp_from_email' => ''));
$_POST = array('smtp_test_email' => 'recipient@example.test', 'smtp_test_message' => 'Test message');
try {
    tk_smtp_test_send();
} catch (LogicException $redirect) {
    check_transport(strpos($redirect->getMessage(), 'tk_smtp_test=connection_failed') !== false && substr($redirect->getMessage(), -5) === '#test', 'Port 465 configuration error did not return to the test tab');
}
$entry = tk_smtp_test_log_last_entry();
check_transport(($entry['status'] ?? '') === 'connection_failed' && strpos($entry['reason'], 'Choose SSL for port 465') !== false, 'Test log did not explain how to fix the port 465 configuration');
$probe = tk_smtp_connection_probe();
check_transport($probe['status'] === 'connection_failed' && $probe['reason'] === $entry['reason'] && !isset($probe['details']['port_probe']), 'Connection check did not reject the port 465 configuration before probing');

$options['smtp_secure'] = 'ssl';
$test_email_mailer = new FakeMailer();
try {
    tk_smtp_test_send();
} catch (LogicException $redirect) {
    check_transport(strpos($redirect->getMessage(), 'tk_smtp_test=accepted') !== false, 'SSL on port 465 did not return the accepted status');
}
$entry = tk_smtp_test_log_last_entry();
check_transport(($entry['status'] ?? '') === 'accepted' && $test_email_mailer->SMTPSecure === 'ssl', 'SSL on port 465 no longer sends and logs the test email');

echo 'PASS: ' . $checks . " SMTP transport mapping, no mail() fallback, override restore, runtime results, last-transport record, transcript redaction and save checks\n";
