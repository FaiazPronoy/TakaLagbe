<?php
require_once __DIR__ . '/config/helpers.php';

/* Two steps. The number, NID and date of birth prove who you say you are; a
   code sent to the number proves you hold the phone. Only then can a new
   password be set, and every open session ends. */
$error = '';
$done  = false;
$phone = '';
$step  = isset($_SESSION['reset_phone']) ? 'code' : 'details';

$failedFor = static fn(string $p): int => (int) scalar(
    "SELECT COUNT(*) FROM login_attempts
      WHERE kind = 'login' AND identifier = ? AND successful = 0
        AND attempted_at > (NOW() - INTERVAL ? MINUTE)",
    [$p, LOGIN_LOCK_MINUTES], 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (post('step') === 'restart') {
        unset($_SESSION['reset_phone']);
        redirect('reset_password.php');
    }

    if ($step === 'details') {
        $phone = post('Phone');
        if ($failedFor($phone) >= LOGIN_MAX_ATTEMPTS) {
            $error = __('Too many attempts. Please try again later.');
        } else {
            $user = one('SELECT phone FROM user WHERE phone = ? AND nid = ? AND dob = ?',
                        [$phone, post('Nid'), post('Dob')]);
            if (!$user) {
                q("INSERT INTO login_attempts (kind, identifier, ip, successful)
                   VALUES ('login',?,?,0)", [$phone, client_ip()]);
                $error = __('Those details do not match any account.');
            } else {
                send_code($phone, 'reset');
                $_SESSION['reset_phone'] = $phone;
                $step = 'code';
            }
        }
    } else {
        $phone   = $_SESSION['reset_phone'];
        $new     = post('NewPassword');
        $confirm = post('ConfirmPassword');
        if ($failedFor($phone) >= LOGIN_MAX_ATTEMPTS) {
            $error = __('Too many attempts. Please try again later.');
        } elseif (strlen($new) < PASSWORD_MIN) {
            $error = __('The new password must be at least 8 characters.');
        } elseif ($new !== $confirm) {
            $error = __('The two passwords do not match.');
        } elseif (!check_code($phone, 'reset', post('Code'))) {
            q("INSERT INTO login_attempts (kind, identifier, ip, successful)
               VALUES ('login',?,?,0)", [$phone, client_ip()]);
            $error = __('That code is wrong or has run out. Ask for a new one.');
        } else {
            q('UPDATE user SET password_hash = ?, session_version = session_version + 1 WHERE phone = ?',
              [password_hash($new, PASSWORD_BCRYPT), $phone]);
            // only the login lockout clears here; the pin counter is what
            // freezes an account, and a password reset must not unfreeze it
            q("DELETE FROM login_attempts WHERE identifier = ? AND kind = 'login'", [$phone]);
            notify($phone, 'Password changed',
                   'Your password was reset. If this was not you, contact support now.', 'lock');
            audit($phone, 'password_reset', 'password reset from ' . client_ip());
            unset($_SESSION['reset_phone']);
            $done = true;
        }
    }
}

// there is no SMS gateway in this demo; on a local copy the text is shown so it can be tried
$demoText = ($step === 'code' && APP_DEBUG && !$done)
    ? (string) scalar('SELECT body FROM sms_outbox WHERE phone = ? ORDER BY id DESC LIMIT 1', [$_SESSION['reset_phone']], '')
    : '';

include('views/reset_password.php');
