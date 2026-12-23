<?php

/* Session, auth and the small shared helpers. */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/../lib/lang.php';

/* the request */

/** True when the visitor is on HTTPS, including behind a proxy that ends TLS for us. */
function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https'
        || ($_SERVER['SERVER_PORT'] ?? '') === '443';
}

/* Refuses a Host header this copy does not serve, and a form posted from
   another site. The CSRF token already stops the second; checking Origin
   as well costs nothing. */
function guard_request(): void
{
    if (PHP_SAPI === 'cli') {
        return;
    }
    $host = strtolower(preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
    if (APP_HOSTS && !in_array($host, APP_HOSTS, true)) {
        http_response_code(400);
        exit('Unknown host.');
    }
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $origin !== '' && $origin !== 'null'
        && strtolower((string) parse_url($origin, PHP_URL_HOST)) !== $host) {
        http_response_code(403);
        exit('That form was sent from another site.');
    }
}
guard_request();

/* session */
function start_session(): void
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    // not readable from JavaScript, only sent over HTTPS when the site is on
    // HTTPS, and left off cross-site POSTs
    session_set_cookie_params([
        'httponly' => true,
        'secure'   => is_https(),
        'samesite' => 'Lax',
        'path'     => '/',
    ]);
    session_start();
}
start_session();

/* auth */
function current_phone(): ?string
{
    return $_SESSION['user_phone'] ?? null;
}

function is_logged_in(): bool
{
    return current_phone() !== null;
}

/** Bounce anyone who is not signed in back to the login page. */
function require_login(): string
{
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
    $u = current_user();
    if ($u === null) {                 // account deleted while signed in
        session_unset();
        header('Location: login.php');
        exit;
    }
    $now = time();
    if ($now - (int) ($_SESSION['last_seen'] ?? 0) > SESSION_IDLE_MIN * 60
        || $now - (int) ($_SESSION['login_at'] ?? 0) > SESSION_MAX_HOURS * 3600) {
        end_session(__('You were signed out after a while without activity. Please sign in again.'));
    }
    if ((int) ($_SESSION['version'] ?? 0) !== (int) $u['session_version']) {
        end_session(__('Your password was changed, so please sign in again.'));
    }
    $_SESSION['last_seen'] = $now;
    if ($u['status'] === 'frozen') {
        session_unset();
        session_destroy();
        start_session();
        flash('error', __('Your account has been frozen by support. Contact us to reopen it.'));
        header('Location: login.php');
        exit;
    }
    return $u['phone'];
}

function current_user(): ?array
{
    $phone = current_phone();
    return $phone === null ? null : one('SELECT * FROM user WHERE phone = ?', [$phone]);
}

function balance_of(string $phone): float
{
    return (float) scalar('SELECT balance FROM account WHERE phone = ?', [$phone], 0);
}

/** Called right after a successful login: stops session fixation. */
function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_phone'] = $user['phone'];
    $_SESSION['user_name']  = $user['firstname'] . ' ' . $user['lastname'];
    $_SESSION['last_seen']  = time();
    $_SESSION['login_at']   = time();
    $_SESSION['version']    = (int) ($user['session_version'] ?? 0);
}

/** Ends the session and sends the person to sign in with a reason. */
function end_session(string $message): void
{
    session_unset();
    session_destroy();
    start_session();
    flash('error', $message);
    header('Location: login.php');
    exit;
}

/** True for a seeded demo wallet, whose password and PIN are public. */
function is_demo(string $phone): bool
{
    return in_array($phone, DEMO_ACCOUNTS, true);
}

/**
 * Claims one try at a password before it is checked, and returns its id, or
 * null when there are none left.
 *
 * The try is written down as failed first and counted second. Counting first
 * would let many requests sent at once all see the same low count and all get
 * a guess. A refused try is taken back out, so asking again does not make the
 * wait longer.
 */
function claim_try(string $kind, string $identifier, ?int $max = LOGIN_MAX_ATTEMPTS): ?int
{
    q('INSERT INTO login_attempts (kind, identifier, ip, successful) VALUES (?,?,?,0)',
      [$kind, $identifier, client_ip()]);
    $id = (int) db()->lastInsertId();

    $used = tries_used($kind, $identifier);
    $fromHere = (int) scalar(
        'SELECT COUNT(*) FROM login_attempts
          WHERE kind = ? AND ip = ? AND successful = 0
            AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
        [$kind, client_ip(), LOGIN_LOCK_MINUTES], 0
    );
    if (($max !== null && $used > $max) || $fromHere > IP_MAX_FAILED_LOGINS) {
        q('DELETE FROM login_attempts WHERE id = ?', [$id]);
        return null;
    }
    return $id;
}

/** Marks a claimed try as the right answer. */
function try_worked(int $id): void
{
    q('UPDATE login_attempts SET successful = 1 WHERE id = ?', [$id]);
}

/** Failed tries for this name inside the lock window. */
function tries_used(string $kind, string $identifier): int
{
    return (int) scalar(
        'SELECT COUNT(*) FROM login_attempts
          WHERE kind = ? AND identifier = ? AND successful = 0
            AND attempted_at > (NOW() - INTERVAL ? MINUTE)',
        [$kind, $identifier, LOGIN_LOCK_MINUTES], 0
    );
}

/**
 * Checks the six digit transaction PIN.
 * Wrong tries are recorded, and after too many the account is frozen so a
 * stolen session cannot be used to drain the balance by guessing.
 */
function verify_pin(string $phone, string $pin): bool
{
    $hash = (string) scalar('SELECT pin_hash FROM user WHERE phone = ?', [$phone], '');
    if (is_demo($phone)) {             // a public PIN has nothing to guess
        return $hash !== '' && password_verify($pin, $hash);
    }

    // written down before it is checked, for the reason given at claim_try()
    q("INSERT INTO login_attempts (kind, identifier, ip, successful) VALUES ('pin',?,?,0)",
      [$phone, client_ip()]);
    $bad = tries_used('pin', $phone);
    // a slow guesser who waits out the 15 minute window is caught by the daily count
    $today = (int) scalar(
        "SELECT COUNT(*) FROM login_attempts
          WHERE kind = 'pin' AND identifier = ? AND successful = 0
            AND attempted_at > (NOW() - INTERVAL 1 DAY)",
        [$phone], 0
    );
    if ($bad <= LOGIN_MAX_ATTEMPTS && $today <= PIN_DAILY_MAX_WRONG
        && $hash !== '' && password_verify($pin, $hash)) {
        q("DELETE FROM login_attempts WHERE kind = 'pin' AND identifier = ?", [$phone]);
        return true;
    }
    if ($bad >= LOGIN_MAX_ATTEMPTS || $today >= PIN_DAILY_MAX_WRONG) {
        q("UPDATE user SET status = 'frozen' WHERE phone = ?", [$phone]);
        notify($phone, 'Account frozen',
               'Too many wrong PIN attempts. Contact support to unfreeze.', 'lock');
        audit($phone, 'account_frozen', 'too many wrong PIN attempts');
    }
    return false;
}

/** How many wrong PIN tries are left before the account freezes. */
function pin_tries_left(string $phone): int
{
    return is_demo($phone) ? 0 : max(0, LOGIN_MAX_ATTEMPTS - tries_used('pin', $phone));
}

/* admin */
function require_admin(): string
{
    if (!isset($_SESSION['admin_user'])) {
        header('Location: admin_login.php');
        exit;
    }
    // the admin row is checked on every request, so a removed admin is out at
    // once, and so is a session opened with a password that has since changed
    $idle = time() - (int) ($_SESSION['admin_seen'] ?? 0) > ADMIN_IDLE_MIN * 60
        || time() - (int) ($_SESSION['admin_login_at'] ?? 0) > SESSION_MAX_HOURS * 3600;
    $hash = (string) scalar('SELECT password_hash FROM admin WHERE username = ?', [$_SESSION['admin_user']], '');
    if ($idle || $hash === '' || !hash_equals(hash('sha256', $hash), (string) ($_SESSION['admin_key'] ?? ''))) {
        session_unset();
        session_destroy();
        header('Location: admin_login.php');
        exit;
    }
    $_SESSION['admin_seen'] = time();
    return $_SESSION['admin_user'];
}

/* transactions */

/** Which rows of `transactions t` a person may see; takes their phone twice.
    A refused transfer belongs to the sender alone: the reason it carries names
    the sender's balance and daily limit. */
const TRX_VISIBLE = "(t.transaction_from = ? OR (t.transaction_to = ? AND t.status <> 'failed'))";

/* CSRF */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}

/** Returns true when the posted token matches the session token. */
function csrf_ok(): bool
{
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], (string) $_POST['csrf']);
}

/** Use at the top of every POST handler. */
function require_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_ok()) {
        http_response_code(400);
        exit('Security check failed. Please go back and try again.');
    }
}

/* One shot tokens.

   The CSRF token lasts the whole session, so it stops another site posting
   for you but it does not stop the same form being posted twice. Anything
   that moves money gets one of these instead, and the handler spends it. */
function once_field(string $form): string
{
    $token = bin2hex(random_bytes(16));
    $_SESSION['once'][$form][$token] = time();
    if (count($_SESSION['once'][$form]) > 10) {
        array_shift($_SESSION['once'][$form]);
    }
    return '<input type="hidden" name="once" value="' . $token . '">';
}

/** Spends the token. False if it was never issued or has already been used. */
function once_ok(string $form): bool
{
    $token = (string) ($_POST['once'] ?? '');
    if ($token === '' || !isset($_SESSION['once'][$form][$token])) {
        return false;
    }
    unset($_SESSION['once'][$form][$token]);
    return true;
}

/** Use in any POST handler that moves money. */
function require_fresh(string $form): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !once_ok($form)) {
        http_response_code(409);
        exit('That looks like a repeat of something you already sent. Check your history before trying again.');
    }
}

/* flash */
function flash(string $type, string $message): void
{
    $_SESSION['flash'] = [$type, $message];
}

function take_flash(): ?array
{
    if (empty($_SESSION['flash'])) {
        return null;
    }
    $f = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $f;
}

/* formatting */
function e($v): string
{
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

function money($amount, bool $sign = true): string
{
    $s = number_format((float) $amount, 2);
    return $sign ? CURRENCY_SIGN . ' ' . $s : $s;
}

function local_date(string $format, int $ts): string
{
    return local_month(date($format, $ts));
}

/** English month names in a finished date, put into Bangla on a Bangla page. */
function local_month(string $text): string
{
    return lang() === 'bn' ? strtr($text, bangla_strings()['months']) : $text;
}

/** First day of this month and of the n - 1 before it, newest first. "-1 month" on the 31st lands in the wrong month. */
function last_months(int $n, ?int $now = null): array
{
    $now ??= time();
    $out = [];
    for ($i = 0; $i < $n; $i++) {
        $out[] = strtotime("first day of -$i month", $now);
    }
    return $out;
}

function short_date($ts): string
{
    return local_date('d M Y, g:i a', strtotime((string) $ts));
}

/** "3 minutes ago" style stamps for the notification feed. */
function time_ago($ts): string
{
    $diff = time() - strtotime((string) $ts);
    if ($diff < 60)     return __('just now');
    if ($diff < 3600)   return __('{n} min ago', ['n' => floor($diff / 60)]);
    if ($diff < 86400)  return __('{n} hr ago', ['n' => floor($diff / 3600)]);
    if ($diff < 604800) return __('{n} d ago', ['n' => floor($diff / 86400)]);
    return local_date('d M Y', strtotime((string) $ts));
}

function initials(?string $first, ?string $last): string
{
    return strtoupper(substr((string) $first, 0, 1) . substr((string) $last, 0, 1));
}

function mask_phone(string $phone): string
{
    return strlen($phone) === 11
        ? substr($phone, 0, 5) . '***' . substr($phone, -3)
        : $phone;
}

/** Guess the operator from the number so recharge can pre-fill it. */
function operator_of(string $phone): string
{
    return OPERATOR_PREFIX[substr($phone, 0, 3)] ?? 'Unknown';
}

/** Display name for a phone number, falling back to the number itself. */
function name_of(string $phone): string
{
    $r = one('SELECT firstname, lastname FROM user WHERE phone = ?', [$phone]);
    return $r ? $r['firstname'] . ' ' . $r['lastname'] : $phone;
}

/* notifications */
/** Writes a notification. */
function notify(string $phone, string $title, string $body,
                string $icon = 'bell', ?float $amount = null): void
{
    try {
        q('INSERT INTO notifications (user_phone, title, body, icon, amount)
           VALUES (?,?,?,?,?)',
          [$phone, mb_substr($title, 0, 80), mb_substr($body, 0, 300),
           mb_substr($icon, 0, 16), $amount]);
    } catch (Throwable $ignore) {
        // a notification is not worth failing the page for
    }
}

function unread_count(string $phone): int
{
    return (int) scalar(
        'SELECT COUNT(*) FROM notifications WHERE user_phone = ? AND read_status = 0',
        [$phone], 0
    );
}

/* audit */
function audit(string $actor, string $action, string $detail = ''): void
{
    try {
        q('INSERT INTO audit_log (actor, action, detail, ip) VALUES (?,?,?,?)',
          [mb_substr($actor, 0, 64), mb_substr($action, 0, 60),
           mb_substr($detail, 0, 255), client_ip()]);
    } catch (Throwable $ignore) {
    }
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

/* validation */
function valid_phone($p): bool
{
    return (bool) preg_match('/^01[3-9]\d{8}$/', (string) $p);
}

function valid_pin($p): bool
{
    return (bool) preg_match('/^\d{6}$/', (string) $p);
}

/** A real calendar date in Y-m-d, the format a date input sends. */
function valid_date($d): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', (string) $d);
    return $dt !== false && $dt->format('Y-m-d') === $d;
}

function valid_amount($a): bool
{
    return is_numeric($a) && (float) $a > 0 && round((float) $a, 2) == (float) $a;
}

function post(string $key, string $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function get(string $key, string $default = ''): string
{
    return trim((string) ($_GET[$key] ?? $default));
}

/** Sends the browser to $url and stops. */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/* one-time codes */

/** Makes a 6 digit code, stores its hash, and "sends" it through the demo outbox. */
function send_code(string $phone, string $purpose): void
{
    q('DELETE FROM otp_codes WHERE phone = ? AND purpose = ?', [$phone, $purpose]);
    $code = sprintf('%06d', random_int(0, 999999));
    q('INSERT INTO otp_codes (phone, purpose, code_hash, expires_at)
       VALUES (?, ?, ?, NOW() + INTERVAL ? MINUTE)',
      [$phone, $purpose, password_hash($code, PASSWORD_BCRYPT), OTP_MINUTES]);
    q('INSERT INTO sms_outbox (phone, body) VALUES (?, ?)',
      [$phone, 'TakaLagbe code ' . $code . '. It works for ' . OTP_MINUTES . ' minutes. Never share it.']);
}

/** True once for the right code. Five wrong tries or the time running out ends it. */
function check_code(string $phone, string $purpose, string $code): bool
{
    $row = one('SELECT * FROM otp_codes WHERE phone = ? AND purpose = ? AND expires_at > NOW()', [$phone, $purpose]);
    if (!$row || !preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    if (password_verify($code, $row['code_hash'])) {
        q('DELETE FROM otp_codes WHERE id = ?', [$row['id']]);
        return true;
    }
    q('UPDATE otp_codes SET tries = tries + 1 WHERE id = ?', [$row['id']]);
    if ((int) $row['tries'] + 1 >= 5) {
        q('DELETE FROM otp_codes WHERE id = ?', [$row['id']]);
    }
    return false;
}
