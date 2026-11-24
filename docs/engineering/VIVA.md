# Viva guide: TakaLagbe!

## 60 second explanation

TakaLagbe is a Bangla-first mobile wallet built on plain PHP and MySQL for CSE370. People send money, cash in and out at agents, pay bills and fees, recharge phones, save in jars and split bills. The core is `move_money` in `lib/money.php`. It locks both accounts in a fixed order, checks balance and limits under the lock, updates balances in whole paisa, and writes a ledger row plus double-entry rows that must add up to zero, all in one database transaction. An admin console shows whether the books balance and can reverse a mistaken transfer.

## 5 minute demo

1. Sign in with "Try the demo account". Show the balance and the last transactions.
2. Send 150 taka to `01800000002` and open the receipt.
3. Cash out 1,000 at an agent and point at the 1.85% charge.
4. Sign in to `/admin_login.php`. Open **Ledger** and show "Yes. The ledger adds up to zero".
5. Reverse the 150 taka transfer with a reason, then show the books still balance and the entry in **Audit**.
6. Show `migrations/` and `docs/engineering/LEDGER.md`.

## Critical flow: `move_money`

1. Convert the amount to paisa with `to_paisa`. Work out the fee and cashback with `percent_of`.
2. Begin a transaction, unless the caller already has one.
3. `SELECT ... FOR UPDATE` both accounts, sorted by phone number, so two opposite transfers cannot deadlock.
4. Check the balance, daily limit and velocity under the lock.
5. Write the new balances, the `transactions` row and the ledger entries.
6. `post_entries` throws if the entries do not sum to zero, and everything rolls back.
7. Commit, then notify and audit.

## Knowledge map

| Concept | Where | Show it by |
|---|---|---|
| ACID transactions | `move_money`, `reverse_transaction` | Kill the request mid-way and nothing is half done |
| Locking, deadlock prevention | Sorted `FOR UPDATE` | Two transfers at once in the race tests |
| Isolation | InnoDB default REPEATABLE READ plus row locks | Explain why the check happens after the lock |
| Normalisation | One `bill_payments` table for four bill types | `docs/design.md` |
| Integrity constraints | CHECK, UNIQUE, FOREIGN KEY with RESTRICT | Try a negative saved amount |
| Triggers | `trg_bill_payment_total` | Pay a bill and see the biller total |
| Double-entry accounting | `lib/ledger.php` | `LEDGER.md` example |
| Fixed-point arithmetic | `to_paisa` | Why 0.1 + 0.2 is a problem in floats |
| Rule-based risk scoring | `risk_rules` in `lib/risk.php` | Send 12,000 to a new number, then open Risk |
| Hashing | bcrypt for passwords, PINs and codes | `user.pin_hash` |
| Finite fields, error correction | Reed-Solomon over GF(256) in `lib/qr.php` | The QR page |
| Web security | CSRF, one-time tokens, CSP, sessions | `SECURITY.md` |

## Questions and answers

1. **Why one function for all money?** One place to get right, test and audit.
2. **What does FOR UPDATE do?** Locks the row until commit, so another transaction waits instead of reading a stale balance.
3. **Why lock in phone order?** Two transfers going opposite ways would otherwise each hold one lock and wait forever.
4. **Why check the balance after locking?** Before the lock, two requests could both see enough money.
5. **What is double entry?** Every movement is recorded as out of one account and into another, so the totals are always zero.
6. **Where did the fee go before?** Nowhere. It left the wallet and was recorded in no account.
7. **Why paisa as integers?** Floats cannot store 0.10 exactly, so totals drift.
8. **How is 1.85% rounded?** In basis points with integer division, rounding half up.
9. **What happens if the entries do not balance?** An exception, and the whole transaction rolls back.
10. **How do you know the books are right?** `reconcile()` sums the ledger and compares every wallet with its entries.
11. **Why never edit a transaction to reverse it?** History must stay true. A reversal is a new, opposite entry.
12. **Why only Send Money is reversible?** Bills, top ups and cash leave the system and need the other party.
13. **What is a one-time token?** A form token spent on first use, so a double click cannot pay twice.
14. **What is CSRF?** A forged request from another site. Every form carries a session token checked with `hash_equals`.
15. **How are passwords stored?** bcrypt hashes. PINs and reset codes too.
16. **What stops PIN guessing?** Five wrong in 15 minutes, or ten in a day, freezes the account.
17. **How does a reset work now?** Your details, then a code sent to your phone, then the new password. Every session ends.
18. **How is a session ended everywhere?** `session_version` on the user. A change makes older sessions fail the check.
19. **Why a dummy hash at login?** So an unknown number takes as long as a wrong password.
20. **What is the velocity brake?** At most 10 outgoing transfers in 5 minutes.
21. **Why is `transactions` not linked by foreign key to `account`?** A ledger row must stay readable after the other side is renamed or removed.
22. **What do the triggers do?** Keep each biller's total in the database itself.
23. **Why RESTRICT on payments?** Financial records must outlive a deleted account.
24. **What CHECKs exist?** Non-negative balances, floats, amounts, fees, savings, limits and cashback percent.
25. **What is in `.htaccess`?** HTTPS redirect, blocked folders, security headers and CSP.
26. **Why no inline script?** So the CSP can say `script-src 'self'`.
27. **How does it work without JavaScript?** Every form posts normally and every dialog is a plain link to its id.
28. **How is the QR code made?** Byte mode, error correction level L, Reed-Solomon over GF(256), and all eight masks scored.
29. **What do the e2e tests do?** Drive the real site over HTTP and check the database after each step, 145 checks.
30. **What is a race test?** Several requests released together by a barrier, to prove the locks hold.
31. **Why workers in CI?** PHP's built-in server answers one request at a time without them.
32. **How is the split fair?** Whole paisa: everyone else pays the same share, and the person splitting covers the odd paisa.
33. **What is the audit log?** Who did what, from which address, for sign ins, money and admin actions.
34. **Why is there no admin in the schema?** A public copy would otherwise ship a known password.
35. **What is the demo SMS outbox?** There is no SMS gateway, so the code is written to a table. On a local copy the page shows it.
36. **What breaks at scale?** File sessions and a single MySQL. You would add a shared session store and read replicas.
37. **How would you add a new payment type?** Call `move_money` with a ledger account for the other party. Nothing else touches balances.
38. **What is idempotency here?** The one-time token. A stored idempotency key that returns the first result would be stronger.
39. **What would you build next?** Maker-checker for admin actions, and scheduled payments run by a cron job.
40. **What did you learn most from?** The QR encoder, and finding that fees left the books.

## Honest limits

- No real money, SMS or bank. Demo data is made up.
- Ledger history starts at the migration. Older rows have only an opening balance.
- Not built: KYC tiers, scheduled payments, maker-checker, budgets.
- Risk flags are simple rules, not machine learning. They help a person decide; they never block.

## Contribution

From the README. Faiaz Abrar Zaman Pronoy led the project: database design, the money engine, security, savings, requests, split bills, the admin console and the tests. Sinthia Khandoker built bill and tuition payments, statements and receipts, and the Bangla translation. Md. Jahirul Islam Zishan built mobile recharge, the QR pages, notifications and support tickets.
