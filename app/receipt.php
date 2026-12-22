<?php
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/lib/view.php';
require_once __DIR__ . '/lib/qr.php';

$phone = require_login();
$id    = get('id');

$trx = one('SELECT t.* FROM transactions t WHERE t.trx_id = ? AND ' . TRX_VISIBLE, [$id, $phone, $phone]);

if (!$trx) {
    http_response_code(404);
    $pageTitle = __('Receipt not found');
    $activeNav = '';
    include('views/404.php');
    exit;
}

$out = trx_is_out($trx, $phone);

$pageTitle = __('Receipt {ref}', ['ref' => $trx['trx_id']]);
$activeNav = 'history';
include('views/receipt.php');
