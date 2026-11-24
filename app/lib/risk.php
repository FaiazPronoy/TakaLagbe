<?php

/* Rules that ask a person to look twice at a transfer. They are simple on
   purpose, so an admin can see exactly why something was flagged. */
require_once __DIR__ . '/../config/helpers.php';

const RISK_BIG_NEW_PAYEE = 10000;   // taka to someone never paid before
const RISK_NIGHT_AMOUNT  = 5000;    // taka between midnight and five in the morning
const RISK_NEAR_LIMIT    = 0.8;     // share of the daily limit in one go

/** Which rules a finished transfer trips. Pure, so it can be reasoned about on its own. */
function risk_rules(float $amount, bool $newPayee, int $hour, float $dailyLimit): array
{
    $hits = [];
    if ($newPayee && $amount >= RISK_BIG_NEW_PAYEE) {
        $hits['big_new_payee'] = 'First payment to this person, and it is ' . money($amount);
    }
    if ($hour < 5 && $amount >= RISK_NIGHT_AMOUNT) {
        $hits['night'] = money($amount) . ' sent between midnight and 5 am';
    }
    if ($dailyLimit > 0 && $amount >= $dailyLimit * RISK_NEAR_LIMIT) {
        $hits['near_limit'] = 'Most of the daily limit in one payment';
    }
    return $hits;
}

/** Records the flags for a wallet to wallet transfer. Never throws into the payment. */
function flag_transfer(array $row, string $from, string $to): void
{
    try {
        $before = (int) scalar(
            "SELECT COUNT(*) FROM transactions
              WHERE transaction_from = ? AND transaction_to = ? AND status IN ('success','reversed')
                AND transaction_type = 'Send Money' AND trx_id <> ?",
            [$from, $to, $row['trx_id']], 0);
        $limit = (float) scalar('SELECT daily_limit FROM user WHERE phone = ?', [$from], DAILY_LIMIT_DEFAULT);
        foreach (risk_rules((float) $row['amount'], $before === 0, (int) date('G'), $limit) as $rule => $detail) {
            q('INSERT IGNORE INTO risk_flags (trx_id, phone, rule, detail) VALUES (?,?,?,?)',
              [$row['trx_id'], $from, $rule, mb_substr($detail, 0, 200)]);
        }
    } catch (Throwable $e) {
        error_log('Risk check failed: ' . $e->getMessage());
    }
}
