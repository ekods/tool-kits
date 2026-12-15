<?php
if (!defined('ABSPATH')) exit;

function tk_totp_key(int $id): string {
    return '_tk_totp_user_' . $id;
}

function tk_totp_config(int $id): array {
    $config = get_option(tk_totp_key($id), array());
    return is_array($config) ? $config : array();
}

function tk_totp_encryption_key(int $id): string {
    return hash_hmac('sha256', 'tool-kits/totp/' . get_current_blog_id() . '/' . $id, wp_salt('auth'), true);
}

function tk_totp_encrypt(string $secret, int $id): string {
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($nonce . sodium_crypto_secretbox($secret, $nonce, tk_totp_encryption_key($id)));
}

function tk_totp_decrypt(string $cipher, int $id): string {
    $bytes = base64_decode($cipher, true);
    if (!function_exists('sodium_crypto_secretbox_open') || !is_string($bytes)
        || strlen($bytes) !== SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES + 20) return '';
    $nonce = substr($bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $secret = sodium_crypto_secretbox_open(substr($bytes, strlen($nonce)), $nonce, tk_totp_encryption_key($id));
    return is_string($secret) ? $secret : '';
}

// The setup key is always 160 bits, i.e. exactly 32 Base32 characters.
function tk_totp_base32(string $secret): string {
    $bits = '';
    foreach (unpack('C*', $secret) as $byte) $bits .= sprintf('%08b', $byte);
    $result = '';
    foreach (str_split($bits, 5) as $chunk) $result .= 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'[bindec($chunk)];
    return $result;
}

// RFC 6238, HMAC-SHA1, six decimal digits, 30-second time step.
function tk_totp_code(string $secret, int $step): string {
    $mac = hash_hmac('sha1', pack('J', $step), $secret, true);
    $offset = ord($mac[19]) & 15;
    $number = unpack('N', substr($mac, $offset, 4))[1] & 0x7fffffff;
    return sprintf('%06d', $number % 1000000);
}

function tk_totp_claim(int $id, string $secret, string $code): bool {
    if (strlen($secret) !== 20 || !preg_match('/^[0-9]{6}$/D', $code)) return false;
    $current = intdiv(time(), 30);
    foreach (array($current, $current - 1, $current + 1) as $step) {
        if (!hash_equals(tk_totp_code($secret, $step), $code)) continue;
        // Unique option keys serialize concurrent submissions, also with an object cache.
        $key = '_tk_totp_step_' . hash_hmac('sha256', $id . ':' . $step, $secret);
        return add_option($key, ($step + 2) * 30, '', false);
    }
    return false;
}

function tk_totp_cleanup(): void {
    global $wpdb;
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d LIMIT 1000",
        $wpdb->esc_like('_tk_totp_step_') . '%', time()));
}

function tk_totp_verify(int $id, string $code): bool {
    $config = tk_totp_config($id);
    if (!$config || tk_otp_user_locked($id)) return false;
    $code = strtoupper(str_replace(array('-', ' '), '', trim($code)));
    if (preg_match('/^[A-F0-9]{20}$/D', $code)) {
        $digest = hash('sha256', $id . ':' . $code);
        foreach ($config['recovery'] ?? array() as $hash) {
            if (hash_equals($hash, $digest)) {
                // Only the request which actually deletes the row can consume the code.
                $key = '_tk_totp_recovery_' . $hash;
                return (int) get_option($key, 0) === 1 && delete_option($key);
            }
        }
        return false;
    }
    return tk_totp_claim($id, tk_totp_decrypt($config['cipher'] ?? '', $id), $code);
}

function tk_totp_forget_codes(array $config): void {
    foreach ($config['recovery'] ?? array() as $digest) delete_option('_tk_totp_recovery_' . $digest);
}

function tk_totp_delete_user(int $id): void {
    tk_totp_forget_codes(tk_totp_config($id));
    delete_option(tk_totp_key($id));
}

function tk_totp_issue(int $id, string $cipher): array {
    $old = tk_totp_config($id);
    $next = array('cipher' => $cipher, 'recovery' => array(), 'generation' => bin2hex(random_bytes(16)));
    $codes = array();
    for ($i = 0; $i < 8; $i++) {
        $code = strtoupper(bin2hex(random_bytes(10)));
        $hash = hash('sha256', $id . ':' . $code);
        if (!add_option('_tk_totp_recovery_' . $hash, 1, '', false)) {
            tk_totp_forget_codes($next);
            return array();
        }
        $next['recovery'][] = $hash;
        $codes[] = implode('-', str_split($code, 5));
    }
    if (!update_option(tk_totp_key($id), $next, false)) {
        tk_totp_forget_codes($next);
        return array();
    }
    tk_totp_forget_codes($old);
    return $codes;
}

function tk_totp_setup_key(int $id): string {
    return 'tk_totp_setup_' . hash('sha256', $id . ':' . wp_get_session_token());
}

function tk_totp_menu(): void {
    if (tk_otp_user_requires_otp(wp_get_current_user())) {
        add_users_page('Authenticator app', 'Authenticator app', 'read', 'tk-authenticator', 'tk_totp_page');
    }
}

function tk_totp_page(): void {
    $user = wp_get_current_user();
    if (!tk_otp_user_requires_otp($user) || !current_user_can('read')) wp_die('Forbidden');
    $id = (int) $user->ID;
    $config = tk_totp_config($id);
    echo '<div class="wrap"><h1>Authenticator app</h1>';
    if (!is_ssl() || !function_exists('sodium_crypto_secretbox')) {
        echo '<p>Setup requires HTTPS and the PHP Sodium extension.</p></div>';
        return;
    }
    if (!$config) {
        $setup = tk_totp_setup_key($id);
        $secret = tk_totp_decrypt((string) get_transient($setup), $id);
        if (!$secret) {
            $secret = random_bytes(20);
            set_transient($setup, tk_totp_encrypt($secret, $id), 10 * MINUTE_IN_SECONDS);
        }
        echo '<p>In your authenticator, add a time-based account for ' . esc_html($user->user_login . ' @ ' . wp_parse_url(home_url(), PHP_URL_HOST)) . '. Use SHA-1, 6 digits and 30 seconds.</p>';
        echo '<p>Private setup key (valid for 10 minutes) <code>' . esc_html(tk_totp_base32($secret)) . '</code></p>';
        echo '<p>Enter your password and the first code to replace email verification. Save the recovery codes shown next.</p>';
    } else {
        $remaining = 0;
        foreach ($config['recovery'] as $hash) if (get_option('_tk_totp_recovery_' . $hash)) $remaining++;
        echo '<p>Authenticator enabled. Recovery codes remaining: ' . (int) $remaining . ' of 8. New codes invalidate the previous set.</p>';
    }
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" autocomplete="off">
        <?php wp_nonce_field('tk_totp_manage'); ?>
        <input type="hidden" name="action" value="tk_totp_manage">
        <p><label>Current password<br><input type="password" name="tk_current_password" autocomplete="current-password" required></label></p>
        <p><label>Authenticator code<?php if ($config) echo ' or recovery code'; ?><br><input name="tk_factor_token" autocomplete="one-time-code" maxlength="23" required></label></p>
        <?php if ($config) : ?>
            <button class="button button-primary" name="operation" value="rotate">Replace recovery codes</button>
            <button class="button" name="operation" value="disable">Return to email OTP</button>
        <?php else : ?>
            <button class="button button-primary" name="operation" value="enable">Enable authenticator</button>
        <?php endif; ?>
    </form></div>
    <?php
}

function tk_totp_manage(): void {
    $user = wp_get_current_user();
    if (!is_ssl() || !current_user_can('read') || !tk_otp_user_requires_otp($user)
        || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') wp_die('Forbidden', '', array('response' => 403));
    check_admin_referer('tk_totp_manage');
    nocache_headers();
    $id = (int) $user->ID;
    $old = tk_totp_config($id);
    $op = tk_post('operation');
    $password = tk_post('tk_current_password');
    $code = tk_post('tk_factor_token');
    if (tk_otp_user_locked($id) || !is_string($code) || !is_string($password) || !wp_check_password($password, $user->user_pass, $id)) {
        tk_otp_record_failure($id);
        wp_die('Verification failed. Check your password and try again later.');
    }
    if (!$old && $op === 'enable') {
        $cipher = (string) get_transient(tk_totp_setup_key($id));
        $ok = tk_totp_claim($id, tk_totp_decrypt($cipher, $id), $code);
    } elseif ($old && in_array($op, array('disable', 'rotate'), true)) {
        $cipher = $old['cipher'];
        $ok = tk_totp_verify($id, $code);
    } else {
        wp_die('Reload the authenticator settings.');
    }
    if (!$ok) {
        tk_otp_record_failure($id);
        wp_die('Invalid or expired code. Reload the authenticator settings and try a new code.');
    }
    delete_transient(tk_totp_setup_key($id));
    delete_transient(tk_otp_failure_key($id));
    if ($op === 'disable') {
        tk_totp_delete_user($id);
        tk_otp_log('app_disabled', $id, 'Switched to email OTP.');
        wp_die('Email verification restored.', 'Authenticator', array('response' => 200, 'back_link' => true));
    }
    $codes = tk_totp_issue($id, $cipher);
    if (!$codes) wp_die('Could not save the new codes. Check your authenticator settings.');
    tk_otp_log('app_updated', $id, 'Authenticator recovery codes issued.');
    wp_die('<h2>Save your recovery codes</h2><p>Store them offline. Each code works once. These codes will not be shown again.</p><pre>' .
        esc_html(implode("\n", $codes)) . '</pre><p>Wait for the next authenticator code before signing in.</p>',
        'Authenticator', array('response' => 200, 'back_link' => true));
}
