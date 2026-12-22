<?php
require_once __DIR__ . '/config/helpers.php';

if (is_logged_in()) {
    redirect('account.php');
}

$error = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $phone    = post('Phone');
    $password = post('Password');

    if ($phone === '' || $password === '') {
        $error = __('Please enter both your number and your password.');
    } elseif (($try = claim_try('login', $phone, is_demo($phone) ? null : LOGIN_MAX_ATTEMPTS)) === null) {
        $error = __('Too many failed attempts. Please try again in {n} minutes.', ['n' => LOGIN_LOCK_MINUTES]);
    } else {
        $user = one('SELECT * FROM user WHERE phone = ?', [$phone]);
        // the same hashing work whether or not the number exists, so timing
        // does not reveal who has an account
        $hash = $user['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuK3bEbm7kGWSuX2eHGhVyDP9u4pQ8eLy';
        $ok   = password_verify($password, $hash) && $user !== null;

        if ($ok) {
            try_worked($try);
        }

        if (!$ok) {
            $left = LOGIN_MAX_ATTEMPTS - tries_used('login', $phone);
            $error = __('Wrong number or password.')
                   . ($left > 0 && $left <= 2 ? ' ' . __('{n} attempt(s) left.', ['n' => $left]) : '');
        } elseif ($user['status'] === 'frozen') {
            $error = __('This account is frozen. Please contact support.');
        } else {
            login_user($user);
            audit($phone, 'login', 'signed in');
            flash('ok', __('Your wallet is open, {name}.', ['name' => $user['firstname']]));
            redirect('account.php');
        }
    }
}

include('views/login.php');
