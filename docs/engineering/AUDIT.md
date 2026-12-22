# Audit

Checked against the code on 24 November 2026, on branch `complete-v3`.

| ID | Finding | Result | Fix | Test in `app/tests/e2e.py` |
|---|---|---|---|---|
| T1 | Fees vanished and cashback appeared from nothing | Confirmed | `lib/ledger.php`, `ledger_entries`, entries written in `move_money` | "the books" section |
| T2 | Money calculated in floats | Confirmed | Whole paisa: `to_paisa`, `paisa_str`, `percent_of` | "a charge is rounded to the nearest paisa" |
| T3 | Reset needed only phone, NID and date of birth | Confirmed | Second step with a hashed 6 digit code, demo SMS outbox | "sessions, codes and limits" |
| T4 | No idle timeout | Confirmed | `require_login`: 30 minutes idle, 12 hours absolute, 15 minutes for admin | Not automated: needs time to pass |
| T5 | Login timing leak, per-number lockout only | Confirmed | Dummy bcrypt compare, per-address limit | Timing not measured |
| T6 | Slow PIN guessing never froze an account | Confirmed | 10 wrong in a day also freezes | "ten wrong PINs in a day" |
| T7 | CI race tests ran on a single-process server | Confirmed | `PHP_CLI_SERVER_WORKERS=4` in CI | Runs on GitHub after a push. On Windows the built-in server cannot run workers, so the races were not truly concurrent locally |
| T8 | Most money columns had no CHECK | Confirmed | CHECKs in the schema and `migrations/001` | "the database refuses a negative saved amount" |
| T9 | Deleting a user deleted payment records | Confirmed | RESTRICT on bills, fees and top ups | "cannot be deleted, so the records stay" |
| T10 | `reversed` status never written | Confirmed | `reverse_transaction`, `admin_ledger.php` | "reversing a transfer" section |
| T11 | No CSP or HSTS | Confirmed | Headers in `.htaccess`. Inline scripts moved to `theme.js` and `scan.js`, words passed as JSON | Headers need Apache, so not checked under `php -S` |
| T12 | Known admin password in the schema and README | Confirmed | Schema has no admin; `tools/create_admin.php`; hosting export refuses the demo password | Manual |
| T13 | Closing a jar had no replay token, split shares could exceed the bill | Confirmed | One-time token; whole paisa split | "100 three ways is 33.33" |
| T14 | Docs named wrong fonts, counts and demo number | Confirmed | `docs/design.md`, README and `HOW-TO-RUN.md` | Manual |

## Owner action needed

The live demo at takalagbe.site.je was built from the old schema, so it may still have `admin` with the public demo password. Rotate it with `php tools/create_admin.php admin`, or in phpMyAdmin, before sharing the link again. Run `migrations/001`, `002` and `003` on the live database after a backup.

## Added in the second pass

- **Risk flags** (`lib/risk.php`, `admin_risk.php`): a large first payment to someone new, a large payment between midnight and 5 am, or most of the daily limit in one payment. A flag never blocks a payment. An admin clears it or freezes the account, and either choice is audited.
- **Disputes**: a receipt links to a support ticket tied to that payment. Someone else's payment cannot be disputed.
- Tests: "risk flags and disputes" in `e2e.py`.

## Security review, 23 December 2026

Our own review of the code, not an outside audit. Each fix has a test in the "security review" section of `e2e.py`. Before the fixes the new section had 17 failing checks.

| ID | Finding | Fix |
|---|---|---|
| S1 | The change PIN form allowed endless guesses at the current PIN | Uses `verify_pin`, so five wrong tries freeze the account |
| S2 | A refused transfer showed the receiver the sender's balance, inside the reason | `TRX_VISIBLE`: refused rows are for the sender only, in history, receipts and disputes |
| S3 | Anyone could change, freeze or lock the public demo accounts | `DEMO_ACCOUNTS` in `config.php`, `is_demo()` |
| S4 | Sixteen sign in guesses sent at once were all checked, not five | `claim_try`: a try is written down first and counted second. The same for admin, reset and PIN |
| S5 | The change password form allowed endless guesses at the current password | Five tries, counted apart from sign ins |
| S6 | `language.php?back=/<tab>/other.site` could lead to another site | Plain characters only after one slash |
| S7 | A note starting with `=` ran as a formula in the CSV statement | A quote is put in front |
| S8 | Debug output, and the reset code with it, was on when settings came from environment variables, even with `TKL_DEBUG=false` | Off once a database is named, and read as a word |
| S9 | Cancelling a request while it was being paid could mark it declined | The update checks the status again |
| S10 | A changed admin password did not end open admin sessions | The session is tied to the password hash, with a 12 hour limit |
| S11 | The demo profile page showed one visitor's IP address to the next | Not shown for demo accounts |

Not checked: the settings on the live server, and whether its proxy hides the visitor's real address, which the per-address limit relies on.

## Not built

KYC tiers, scheduled payments, maker-checker (the demo has one admin, so a second approver could not be shown), budgets, trusted devices, agent portal, fixed-amount merchant QR. Savings close still needs no PIN, because the money only moves back into the owner's own wallet.
