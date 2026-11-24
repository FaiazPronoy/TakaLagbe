<?php

/* Balance changes and the ledger. Everything here runs in a transaction. */
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/ledger.php';
require_once __DIR__ . '/risk.php';

/** Thrown when a transfer is refused. The message is safe to show. */
class MoneyError extends RuntimeException
{
    /** Set when the refusal still has to be written to the ledger. */
    public ?array $attempt = null;
}

/** TKL + 9 hex characters, e.g. TKL8F2A9C31. Unique in the ledger. */
function new_trx_id(): string
{
    // the column is UNIQUE, so a repeat would be rejected by the database
    return 'TKL' . strtoupper(bin2hex(random_bytes(4))) . random_int(0, 9);
}

/** How much this user has already sent out today. Savings stay in the wallet, so they do not count. */
function spent_today(string $phone): float
{
    return (float) scalar(
        "SELECT COALESCE(SUM(amount + fee), 0) FROM transactions
         WHERE transaction_from = ? AND status = 'success' AND transaction_type <> 'Savings'
           AND DATE(transaction_time) = CURDATE()",
        [$phone], 0
    );
}

/**
 * Successful outgoing transfers in the last few minutes, used as a fraud brake.
 * Only successes count: a run of "insufficient balance" mistakes should not be
 * able to lock a user out of their own account.
 */
function recent_trx_count(string $phone): int
{
    return (int) scalar(
        "SELECT COUNT(*) FROM transactions
         WHERE transaction_from = ? AND status = 'success' AND transaction_type <> 'Savings'
           AND transaction_time > (NOW() - INTERVAL ? MINUTE)",
        [$phone, VELOCITY_WINDOW_MIN], 0
    );
}

/**
 * Move money.
 *
 * @param array $o keys:
 *   from      string|null  phone to debit, or null when the money comes
 *                          from outside the system (a bank, an agent)
 *   to        string|null  phone to credit, or null when the money leaves
 *                          the system (a biller, a merchant, a mobile top-up)
 *   from_ref  string       what to write in the ledger when `from` is null
 *   to_ref    string       what to write in the ledger when `to` is null
 *   amount    float
 *   type      string       'Send Money', 'Cash Out', 'Bill Pay' ...
 *   category  string       one of TRX_CATEGORIES
 *   note      string|null
 *   fee_pct   float        charged on top of the amount, taken from `from`
 *   fee_flat  float
 *   cashback_pct float     credited back to `from` after the debit
 *   skip_limits bool       true for internal moves such as savings
 *   from_account string    ledger account when `from` is null, e.g. agent:AG1001
 *   to_account   string    ledger account when `to` is null, e.g. biller:111
 *
 * @return array the ledger row that was written
 * @throws MoneyError when the transfer is refused
 */
function move_money(array $o): array
{
    $from        = $o['from']         ?? null;
    $to          = $o['to']           ?? null;
    $fromRef     = $o['from_ref']     ?? ($from ?? 'SYSTEM');
    $toRef       = $o['to_ref']       ?? ($to ?? 'SYSTEM');
    $amountP     = to_paisa($o['amount'] ?? 0);
    $amount      = $amountP / 100;
    $type        = $o['type']         ?? 'Transfer';
    $category    = $o['category']     ?? 'Other';
    $note        = $o['note']         ?? null;
    $feePct      = (float) ($o['fee_pct']  ?? 0);
    $feeFlat     = (float) ($o['fee_flat'] ?? 0);
    $cashbackPct = (float) ($o['cashback_pct'] ?? 0);
    $skipLimits  = (bool)  ($o['skip_limits'] ?? false);

    if ($amountP <= 0) {
        throw new MoneyError(__('Please enter a valid amount.'));
    }
    if ($from !== null && $to !== null && $from === $to) {
        throw new MoneyError(__('You cannot send money to your own account.'));
    }

    // whole paisa from here on: no floating point touches a balance
    $feeP      = percent_of($amountP, $feePct) + to_paisa($feeFlat);
    $cashbackP = percent_of($amountP, $cashbackPct);
    $debitP    = $amountP + $feeP;
    $fee       = $feeP / 100;
    $cashback  = $cashbackP / 100;
    $debit     = $debitP / 100;
    $fromAccount = $from !== null ? 'wallet:' . $from : ($o['from_account'] ?? 'external:' . $fromRef);
    $toAccount   = $to !== null ? 'wallet:' . $to : ($o['to_account'] ?? 'external:' . $toRef);

    $pdo = db();
    // a caller may already have a transaction open, for example a bill payment
    // that wants the transfer and the bill row to land together
    $ownTransaction = !$pdo->inTransaction();
    if ($ownTransaction) {
        $pdo->beginTransaction();
    }

    try {
        // lock both accounts, in phone number order so two transfers going
        // opposite ways cannot end up waiting on each other
        $lock = array_values(array_unique(array_filter([$from, $to])));
        sort($lock);
        $balances = [];
        foreach ($lock as $phone) {
            $row = one('SELECT phone, balance FROM account WHERE phone = ? FOR UPDATE', [$phone]);
            if ($row === null) {
                throw new MoneyError(__('Account {phone} was not found.', ['phone' => mask_phone($phone)]));
            }
            $balances[$phone] = to_paisa((string) $row['balance']);
        }

        /* --- checks that need the lock to be honest ------------------ */
        if ($from !== null) {
            if ($balances[$from] < $debitP) {
                throw new MoneyError(
                    __('Insufficient balance. You need {need} and you have {have}.',
                       ['need' => money($debit), 'have' => money($balances[$from] / 100)])
                );
            }
            if (!$skipLimits) {
                $limit = to_paisa((string) scalar(
                    'SELECT daily_limit FROM user WHERE phone = ?', [$from], DAILY_LIMIT_DEFAULT
                ));
                if (to_paisa((string) spent_today($from)) + $debitP > $limit) {
                    throw new MoneyError(
                        __('This would cross your daily limit of {limit}. You have already moved {moved} today.',
                           ['limit' => money($limit / 100), 'moved' => money(spent_today($from))])
                    );
                }
                if (recent_trx_count($from) >= VELOCITY_MAX_TRX) {
                    throw new MoneyError(
                        __('Too many transactions in a short time. Please wait a few minutes.')
                    );
                }
            }
        }

        /* --- apply ---------------------------------------------------- */
        $senderAfter = $receiverAfter = null;

        if ($from !== null) {
            $afterP = $balances[$from] - $debitP + $cashbackP;
            q('UPDATE account SET balance = ? WHERE phone = ?', [paisa_str($afterP), $from]);
            $senderAfter = paisa_str($afterP);
        }
        if ($to !== null) {
            $afterP = $balances[$to] + $amountP;
            q('UPDATE account SET balance = ? WHERE phone = ?', [paisa_str($afterP), $to]);
            $receiverAfter = paisa_str($afterP);
        }

        /* --- ledger --------------------------------------------------- */
        $trxId = new_trx_id();
        q('INSERT INTO transactions
             (trx_id, transaction_from, transaction_to, transaction_type,
              category, amount, fee, cashback,
              sender_balance_after, receiver_balance_after, note, status)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
          [$trxId, mb_substr($fromRef, 0, 120), mb_substr($toRef, 0, 120),
           $type, $category, paisa_str($amountP), paisa_str($feeP), paisa_str($cashbackP),
           $senderAfter, $receiverAfter, $note === null ? null : mb_substr($note, 0, 120),
           'success']);

        // the same movement, in double entry: these always add up to zero
        $entries = [$fromAccount => -$debitP];
        $entries[$toAccount] = ($entries[$toAccount] ?? 0) + $amountP;
        $entries['system:fee_revenue'] = $feeP;
        if ($cashbackP > 0) {
            $entries['system:cashback_expense'] = -$cashbackP;
            $entries[$fromAccount] += $cashbackP;
        }
        post_entries($trxId, $entries);

        if ($ownTransaction) {
            $pdo->commit();
        }

        $row = [
            'trx_id'   => $trxId,
            'from'     => $fromRef,
            'to'       => $toRef,
            'type'     => $type,
            'category' => $category,
            'amount'   => $amount,
            'fee'      => $fee,
            'cashback' => $cashback,
            'sender_balance_after'   => $senderAfter === null ? null : (float) $senderAfter,
            'receiver_balance_after' => $receiverAfter === null ? null : (float) $receiverAfter,
        ];

        after_transfer($row, $from, $to, $note);
        return $row;

    } catch (Throwable $err) {
        if ($err instanceof MoneyError) {
            $err->attempt = [$fromRef, $toRef, $type, $category, $amount, $fee];
        }
        if ($ownTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
            if ($err instanceof MoneyError) {
                record_refusal($err);
            }
        }
        // otherwise the caller rolls back its own transaction, and anything
        // written here would go with it, so the caller calls record_refusal()
        throw $err;
    }
}

/** Writes a refused transfer to the ledger. Call it after the rollback. */
function record_refusal(MoneyError $e): void
{
    if ($e->attempt !== null) {
        log_refusal(...array_merge($e->attempt, [$e->getMessage()]));
        $e->attempt = null;
    }
}

/** Writes a refused transfer to the ledger so it shows up in the history. */
function log_refusal(string $from, string $to, string $type, string $category,
                     float $amount, float $fee, string $reason): void
{
    try {
        q('INSERT INTO transactions
             (trx_id, transaction_from, transaction_to, transaction_type,
              category, amount, fee, note, status)
           VALUES (?,?,?,?,?,?,?,?,?)',
          ['F' . strtoupper(bin2hex(random_bytes(5))),
           mb_substr($from, 0, 120), mb_substr($to, 0, 120),
           $type, $category, $amount, $fee, mb_substr($reason, 0, 120), 'failed']);
    } catch (Throwable $ignore) {
        // never let bookkeeping hide the real error
    }
}

/** Notifications and the audit trail, written after a transfer lands. */
function after_transfer(array $row, ?string $from, ?string $to, ?string $note): void
{
    $amount = money($row['amount']);
    if ($from !== null && $to !== null && $row['type'] === 'Send Money') {
        flag_transfer($row, $from, $to);
    }

    if ($to !== null) {
        $who   = $from !== null ? name_of($from) : $row['from'];
        $title = $from !== null ? 'Money received' : $row['type'];
        notify($to, $title,
            "You received $amount from $who." . ($note ? " Note: $note" : ''),
            'in', $row['amount']);
    }
    if ($from !== null) {
        $who = $to !== null ? name_of($to) : $row['to'];
        notify($from, $row['type'],
            "$amount sent to $who. Reference " . $row['trx_id'] . '.',
            'out', $row['amount']);

        if ($row['cashback'] > 0) {
            notify($from, 'Cashback earned',
                money($row['cashback']) . ' cashback was added to your balance.',
                'gift', $row['cashback']);
        }
    }
    audit($from ?? $row['from'], strtolower(str_replace(' ', '_', $row['type'])),
          $row['trx_id'] . ' ' . $amount . ' to ' . $row['to']);
}

/**
 * Undoes a transfer between two wallets with new, opposite ledger entries. The
 * original row is never edited except to mark it reversed, so the history stays
 * true. Only Send Money is reversible here: bills, top ups and cash leave the
 * system and need the outside party to agree.
 */
function reverse_transaction(string $trxId, string $admin, string $reason): array
{
    $reason = trim($reason);
    if (mb_strlen($reason) < 5) {
        throw new MoneyError('Say why it is being reversed.');
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $trx = one('SELECT * FROM transactions WHERE trx_id = ? FOR UPDATE', [$trxId]);
        if (!$trx) {
            throw new MoneyError('That transaction was not found.');
        }
        if ($trx['status'] !== 'success') {
            throw new MoneyError('Only a successful transaction can be reversed. This one is ' . $trx['status'] . '.');
        }
        if ($trx['transaction_type'] !== 'Send Money') {
            throw new MoneyError('Only Send Money between two wallets can be reversed here.');
        }
        $sender = $trx['transaction_from'];
        $receiver = $trx['transaction_to'];
        $lock = [$sender, $receiver];
        sort($lock);
        $bal = [];
        foreach ($lock as $phone) {
            $bal[$phone] = to_paisa((string) scalar('SELECT balance FROM account WHERE phone = ? FOR UPDATE', [$phone], '0'));
        }
        $amountP = to_paisa((string) $trx['amount']);
        $feeP = to_paisa((string) $trx['fee']);
        if ($bal[$receiver] < $amountP) {
            throw new MoneyError('The receiver no longer holds that much, so it cannot be reversed automatically.');
        }
        $back = 'R' . strtoupper(bin2hex(random_bytes(5)));
        q('UPDATE account SET balance = ? WHERE phone = ?', [paisa_str($bal[$receiver] - $amountP), $receiver]);
        q('UPDATE account SET balance = ? WHERE phone = ?', [paisa_str($bal[$sender] + $amountP + $feeP), $sender]);
        q("INSERT INTO transactions (trx_id, transaction_from, transaction_to, transaction_type, category,
             amount, fee, sender_balance_after, receiver_balance_after, note, status)
           VALUES (?,?,?,?,?,?,0,?,?,?,'success')",
          [$back, $receiver, $sender, 'Reversal', 'Transfer', paisa_str($amountP + $feeP),
           paisa_str($bal[$receiver] - $amountP), paisa_str($bal[$sender] + $amountP + $feeP),
           mb_substr('Reverses ' . $trxId . ': ' . $reason, 0, 120)]);
        $entries = [];
        foreach (all('SELECT account, amount_paisa FROM ledger_entries WHERE trx_id = ?', [$trxId]) as $row) {
            $entries[$row['account']] = ($entries[$row['account']] ?? 0) - (int) $row['amount_paisa'];
        }
        post_entries($back, $entries);
        q("UPDATE transactions SET status = 'reversed' WHERE trx_id = ?", [$trxId]);
        audit('admin:' . $admin, 'reversal', $trxId . ' by ' . $back . ': ' . mb_substr($reason, 0, 120));
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
    notify($sender, 'Transfer reversed', money($amountP / 100) . ' from ' . $trxId . ' is back in your wallet.', 'in', $amountP / 100);
    notify($receiver, 'Transfer reversed', money($amountP / 100) . ' from ' . $trxId . ' was taken back by support.', 'out', $amountP / 100);
    return ['reversal' => $back];
}
