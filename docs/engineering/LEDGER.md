# The ledger

Every movement of money writes rows in `ledger_entries` that add up to zero. Money is never created or destroyed, only moved between accounts.

| Account | Meaning |
|---|---|
| `wallet:<phone>` | A customer's balance |
| `system:fee_revenue` | Charges the wallet has earned |
| `system:cashback_expense` | Cashback the wallet has paid out (negative) |
| `system:opening_equity` | Balances that existed before the ledger |
| `agent:<id>` | Cash handled by an agent |
| `savings:<goal id>` | Money set aside in a savings jar |
| `external:<name>` | Banks, billers, merchants and operators outside the system |

## Example: cash out of 2,000 at 1.85%

| Account | Paisa |
|---|---|
| `wallet:017...` | -203,700 |
| `agent:AG1002` | +200,000 |
| `system:fee_revenue` | +3,700 |
| **Total** | **0** |

## Rules

1. Amounts are whole paisa (`BIGINT`), converted from text, never through a float.
2. `post_entries` refuses to write anything that does not sum to zero, and the database transaction rolls back with it.
3. The wallet balance in `account` and the sum of its entries must match. `reconcile()` checks this, and `admin_ledger.php` shows it.
4. A reversal never edits the original row. It writes the exact opposite entries under a new id and marks the original `reversed`.

## Existing databases

`migrations/001_ledger_and_checks.sql` creates the table and records today's balances as opening entries against `system:opening_equity`. History before that point is not split into entries.
