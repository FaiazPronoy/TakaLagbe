<?php
/* Admin sign in. Same bcrypt and rate limiting as the customer side. */
require_once __DIR__ . '/config/helpers.php';

if (isset($_SESSION['admin_user'])) {
    redirect('admin_dashboard.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = post('username');
    $password = post('password');

    $try = claim_try('admin', $username);
    if ($try === null) {
        $error = 'Too many failed attempts. Try again in ' . LOGIN_LOCK_MINUTES . ' minutes.';
    } else {
        $admin = one('SELECT * FROM admin WHERE username = ?', [$username]);
        // the same hashing work for a name that does not exist, as on the customer side
        $hash  = $admin['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuK3bEbm7kGWSuX2eHGhVyDP9u4pQ8eLy';
        $ok    = password_verify($password, $hash) && $admin !== null;

        if ($ok) {
            try_worked($try);
            session_regenerate_id(true);
            $_SESSION['admin_user'] = $admin['username'];
            $_SESSION['admin_seen'] = $_SESSION['admin_login_at'] = time();
            $_SESSION['admin_key']  = hash('sha256', $admin['password_hash']);
            audit('admin:' . $username, 'admin_login', 'signed in');
            redirect('admin_dashboard.php');
        }
        $error = 'Wrong username or password.';
    }
}

include('views/admin_login.php');
