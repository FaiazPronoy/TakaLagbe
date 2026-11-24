<?php
/* Transfers the rules asked a person to look at. Clearing or freezing is audited. */
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/lib/view.php';

$admin = require_admin();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $flag = one("SELECT * FROM risk_flags WHERE id = ? AND status = 'open'", [(int) post('id')]);
    $action = post('action');
    if (!$flag) {
        $error = 'That flag is already reviewed.';
    } elseif (!in_array($action, ['clear', 'freeze'], true)) {
        $error = 'Choose clear or freeze.';
    } else {
        $status = $action === 'clear' ? 'cleared' : 'frozen';
        // every open flag on the same transfer is answered by one decision
        q('UPDATE risk_flags SET status = ?, reviewed_by = ?, reviewed_at = NOW()
           WHERE trx_id = ? AND status = ?', [$status, $admin, $flag['trx_id'], 'open']);
        if ($action === 'freeze') {
            q("UPDATE user SET status = 'frozen' WHERE phone = ?", [$flag['phone']]);
            notify($flag['phone'], 'Account frozen',
                   'Support froze your account while a payment is checked. Contact us to reopen it.', 'lock');
        }
        audit('admin:' . $admin, 'risk_' . $status, $flag['trx_id'] . ' ' . $flag['phone']);
        flash('ok', $action === 'clear' ? 'Flag cleared.' : 'Account frozen.');
        redirect('admin_risk.php');
    }
}

$flags = all("SELECT f.*, t.amount, t.transaction_to, t.transaction_time
                FROM risk_flags f JOIN transactions t ON t.trx_id = f.trx_id
               WHERE f.status = 'open' ORDER BY f.created_at DESC LIMIT 60");
$reviewed = (int) scalar("SELECT COUNT(*) FROM risk_flags WHERE status <> 'open'", [], 0);

$pageTitle = 'Risk';
$activeNav = 'risk';
include('views/admin_risk.php');
