<?php
/* Creates an admin, or sets a new password for one.
     php tools/create_admin.php <username>
   The password is read from the TKL_ADMIN_PASSWORD environment variable, or asked for. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../config/db.php';

$user = $argv[1] ?? '';
if (!preg_match('/^[a-z0-9_]{3,40}$/', $user)) {
    exit("Usage: php tools/create_admin.php <username>  (3 to 40 lowercase letters, digits or _)\n");
}
$password = getenv('TKL_ADMIN_PASSWORD') ?: '';
if ($password === '') {
    echo 'New password: ';
    $password = trim((string) fgets(STDIN));
}
if (strlen($password) < 12 || $password === 'admin123') {
    exit("Use at least 12 characters, and not the demo password.\n");
}
q('INSERT INTO admin (username, password_hash) VALUES (?, ?)
   ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)',
  [$user, password_hash($password, PASSWORD_BCRYPT)]);
echo "Saved admin '$user'.\n";
