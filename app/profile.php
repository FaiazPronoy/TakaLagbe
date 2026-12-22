<?php
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/lib/money.php';

$phone = require_login();
$user  = current_user();
$error = $ok = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post('action');

    if (is_demo($phone)) {
        $error  = __('This is a shared demo wallet, so these settings stay as they are. Make your own account to try them.');
        $action = '';
    }

    if ($action === 'details') {
        $email  = strtolower(post('email'));
        $colour = post('avatar_color');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = __('Enter a valid email address.');
        } elseif (!preg_match('/^#[0-9A-Fa-f]{6}$/', $colour)) {
            $error = __('Pick a colour from the list.');
        } elseif (scalar('SELECT 1 FROM user WHERE email = ? AND phone <> ?', [$email, $phone])) {
            $error = __('That email is already used by another account.');
        } else {
            q('UPDATE user SET email = ?, avatar_color = ? WHERE phone = ?',
              [$email, $colour, $phone]);
            audit($phone, 'profile_updated', 'details changed');
            flash('ok', __('Profile updated.'));
            redirect('profile.php');
        }
    }

    if ($action === 'password') {
        $current = post('current_password');
        $new     = post('new_password');
        $confirm = post('confirm_password');

        // counted apart from sign ins, so a stranger guessing at the login page
        // cannot stop the owner changing the password
        $try   = claim_try('login', 'change:' . $phone);
        $right = $try !== null && password_verify($current, $user['password_hash']);
        if ($right) {
            try_worked($try);
        }

        if ($try === null) {
            $error = __('Too many failed attempts. Please try again in {n} minutes.', ['n' => LOGIN_LOCK_MINUTES]);
        } elseif (!$right) {
            $error = __('Your current password is not right.');
        } elseif (strlen($new) < PASSWORD_MIN) {
            $error = __('The new password must be at least 8 characters.');
        } elseif ($new !== $confirm) {
            $error = __('The two new passwords do not match.');
        } elseif (password_verify($new, $user['password_hash'])) {
            $error = __('The new password has to be different from the old one.');
        } else {
            // other devices are signed out; this one stays in
            q('UPDATE user SET password_hash = ?, session_version = session_version + 1 WHERE phone = ?',
              [password_hash($new, PASSWORD_BCRYPT), $phone]);
            $_SESSION['version'] = (int) scalar('SELECT session_version FROM user WHERE phone = ?', [$phone], 0);
            notify($phone, 'Password changed',
                   'Your password was changed just now.', 'lock');
            audit($phone, 'password_changed', 'from ' . client_ip());
            flash('ok', __('Password changed.'));
            redirect('profile.php');
        }
    }

    if ($action === 'pin') {
        $current = post('current_pin');
        $new     = post('new_pin');
        $confirm = post('confirm_pin');

        // the same check as a payment, so guessing here freezes the account as well
        if (!verify_pin($phone, $current)) {
            $left  = pin_tries_left($phone);
            $error = __('Your current PIN is not right.') . ($left > 0 ? ' ' . __('{n} attempt(s) left.', ['n' => $left]) : '');
        } elseif (!valid_pin($new)) {
            $error = __('The new PIN must be exactly 6 digits.');
        } elseif ($new !== $confirm) {
            $error = __('The two new PINs do not match.');
        } elseif (preg_match('/^(\d)\1{5}$/', $new) || in_array($new, ['123456', '654321'], true)) {
            $error = __('Please choose a less obvious PIN.');
        } else {
            q('UPDATE user SET pin_hash = ? WHERE phone = ?',
              [password_hash($new, PASSWORD_BCRYPT), $phone]);
            notify($phone, 'PIN changed', 'Your transaction PIN was changed.', 'lock');
            audit($phone, 'pin_changed', 'from ' . client_ip());
            flash('ok', __('Transaction PIN changed.'));
            redirect('profile.php');
        }
    }

    if ($action === 'limit') {
        $limit = post('daily_limit');
        $pin   = post('pin');

        if (!is_numeric($limit) || (float) $limit < 1000 || (float) $limit > 100000) {
            $error = __('Choose a limit between {low} and {high}.', ['low' => money(1000), 'high' => money(100000)]);
        } elseif (!verify_pin($phone, $pin)) {
            $error = __('Wrong transaction PIN.');
        } else {
            q('UPDATE user SET daily_limit = ? WHERE phone = ?', [(float) $limit, $phone]);
            audit($phone, 'limit_changed', 'daily limit set to ' . $limit);
            flash('ok', __('Daily limit set to {amount}.', ['amount' => money($limit)]));
            redirect('profile.php');
        }
    }
}

$user = one('SELECT * FROM user WHERE phone = ?', [$phone]);

// a demo wallet is shared, and one visitor's address is not the next one's business
$logins = is_demo($phone) ? [] : all("SELECT * FROM login_attempts
                WHERE kind = 'login' AND identifier = ?
                ORDER BY attempted_at DESC LIMIT 8", [$phone]);
$activity = is_demo($phone) ? [] : all('SELECT * FROM audit_log WHERE actor = ?
                 ORDER BY created_at DESC LIMIT 10', [$phone]);
$stats = [
    'transactions' => (int) scalar("SELECT COUNT(*) FROM transactions
                                     WHERE (transaction_from = ? OR transaction_to = ?)
                                       AND status = 'success'", [$phone, $phone], 0),
    'sent'         => (float) scalar("SELECT COALESCE(SUM(amount),0) FROM transactions
                                       WHERE transaction_from = ? AND status = 'success'", [$phone], 0),
    'received'     => (float) scalar("SELECT COALESCE(SUM(amount),0) FROM transactions
                                       WHERE transaction_to = ? AND status = 'success'", [$phone], 0),
    'member_since' => $user['created_at'],
];

$pageTitle = __('Profile');
$activeNav = 'profile';
include('views/profile.php');
