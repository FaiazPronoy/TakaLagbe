<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/lib/lang.php';

$to = in_array($_GET['to'] ?? '', LANGS, true) ? $_GET['to'] : 'bn';
setcookie('tkl_lang', $to, [
    'expires'  => time() + 365 * 86400,
    'path'     => '/',
    'samesite' => 'Lax',
]);

$back = (string) ($_GET['back'] ?? '');
// one slash, then plain characters only: browsers drop a tab or a line break, so
// "/<tab>/other.site" would otherwise be read as "//other.site"
if (!preg_match('~^/(?![/\\\\])[\x21-\x7E]*$~D', $back)) {
    $back = 'index.php';
}
header('Location: ' . $back);
exit;
