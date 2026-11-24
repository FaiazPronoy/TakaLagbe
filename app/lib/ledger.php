<?php

/* Whole-paisa arithmetic and the double-entry ledger.

   Money is never held in a float here. A float cannot store 0.10 exactly, so
   sums of floats drift by fractions of a paisa. Every amount is converted to
   an integer number of paisa at the edge and back to a string for display. */
require_once __DIR__ . '/../config/helpers.php';

/** "1500.75", 1500.75 or "1500" to 150075. Rounds half up to the nearest paisa. */
function to_paisa($value): int
{
    $s = is_string($value) ? trim($value) : sprintf('%.6F', (float) $value);
    if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $s, $m)) {
        return 0;
    }
    $frac  = str_pad($m[3] ?? '', 3, '0');
    $paisa = (int) $m[2] * 100 + (int) substr($frac, 0, 2) + ((int) $frac[2] >= 5 ? 1 : 0);
    return $m[1] === '-' ? -$paisa : $paisa;
}

/** 150075 to "1500.75", ready for a DECIMAL(12,2) column. */
function paisa_str(int $paisa): string
{
    $sign = $paisa < 0 ? '-' : '';
    $paisa = abs($paisa);
    return sprintf('%s%d.%02d', $sign, intdiv($paisa, 100), $paisa % 100);
}

/** A percentage of an amount, in paisa, rounded half up. 1.85% is 185 basis points. */
function percent_of(int $paisa, float $percent): int
{
    $bp = (int) round($percent * 100);
    return intdiv($paisa * $bp + 5000, 10000);
}

/**
 * Writes the entries for one transaction. They must add up to zero, or nothing
 * is written: the caller's database transaction rolls back with the exception.
 *
 * @param array<string,int> $entries account => paisa
 */
function post_entries(string $trxId, array $entries): void
{
    $entries = array_filter($entries, static fn($p) => $p !== 0);
    if (array_sum($entries) !== 0) {
        throw new LogicException('Ledger entries for ' . $trxId . ' do not balance.');
    }
    foreach ($entries as $account => $paisa) {
        q('INSERT INTO ledger_entries (trx_id, account, amount_paisa) VALUES (?,?,?)',
          [$trxId, mb_substr($account, 0, 80), $paisa]);
    }
}

/**
 * The books, checked. The whole ledger must sum to zero, and each wallet's
 * entries must equal its balance.
 */
function reconcile(): array
{
    $total = (int) scalar('SELECT COALESCE(SUM(amount_paisa), 0) FROM ledger_entries', [], 0);
    $wallets = all(
        "SELECT a.phone, ROUND(a.balance * 100) AS balance_paisa, COALESCE(l.paisa, 0) AS ledger_paisa
           FROM account a
           LEFT JOIN (SELECT SUBSTRING(account, 8) AS phone, SUM(amount_paisa) AS paisa
                        FROM ledger_entries WHERE account LIKE 'wallet:%' GROUP BY account) l
                  ON l.phone = a.phone
          WHERE ROUND(a.balance * 100) <> COALESCE(l.paisa, 0)"
    );
    $system = all(
        "SELECT account, SUM(amount_paisa) AS paisa FROM ledger_entries
          WHERE account NOT LIKE 'wallet:%' GROUP BY account ORDER BY account"
    );
    return ['total' => $total, 'mismatched' => $wallets, 'system' => $system,
            'balanced' => $total === 0 && !$wallets];
}

/** Starting balances for wallets whose balance was set outside move_money(), such as demo data. */
function post_opening_balances(): void
{
    $rows = all(
        "SELECT a.phone, ROUND(a.balance * 100) - COALESCE(SUM(l.amount_paisa), 0) AS diff
           FROM account a
           LEFT JOIN ledger_entries l ON l.account = CONCAT('wallet:', a.phone)
          GROUP BY a.phone, a.balance
         HAVING diff <> 0"
    );
    $entries = [];
    foreach ($rows as $r) {
        $entries['wallet:' . $r['phone']] = (int) $r['diff'];
    }
    if ($entries) {
        $entries['system:opening_equity'] = -array_sum($entries);
        post_entries('OPENING', $entries);
    }
}
