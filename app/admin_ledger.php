<?php
/* The books: does every taka add up, and the one place a transfer can be reversed. */
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/lib/money.php';
require_once __DIR__ . '/lib/view.php';

$admin = require_admin();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $done = reverse_transaction(post('trx_id'), $admin, post('reason'));
        flash('ok', 'Reversed. The new entry is ' . $done['reversal'] . '.');
        redirect('admin_ledger.php');
    } catch (MoneyError $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Reversal failed: ' . $e->getMessage());
        $error = 'The reversal could not be completed. Nothing was changed.';
    }
}

$books = reconcile();
$recent = all("SELECT trx_id, transaction_from, transaction_to, amount, fee, transaction_time
                 FROM transactions WHERE status = 'success' AND transaction_type = 'Send Money'
                ORDER BY id DESC LIMIT 15");

$pageTitle = 'Ledger';
$activeNav = 'ledger';
include('views/admin_ledger.php');
