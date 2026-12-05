-- Upgrades a TakaLagbe database made before the double-entry ledger.
-- Safe to run once. Back the database up first.
--   mysql -u root takalagbe < migrations/001_ledger_and_checks.sql
SET NAMES utf8mb4;

-- ------------------------------------------------------- the ledger
-- Double entry: every movement writes rows that add up to zero, so no taka can
-- appear or disappear. Amounts are whole paisa, never floating point.
DROP TABLE IF EXISTS `ledger_entries`;
CREATE TABLE `ledger_entries` (
  `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `trx_id`       VARCHAR(14)  NOT NULL,     -- the transaction, or OPENING for a starting balance
  `account`      VARCHAR(80)  NOT NULL,     -- wallet:017..., system:fee_revenue, agent:AG1001 ...
  `amount_paisa` BIGINT       NOT NULL,     -- positive in, negative out
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ledger_trx` (`trx_id`),
  KEY `idx_ledger_account` (`account`),
  CONSTRAINT `chk_ledger_not_zero` CHECK (`amount_paisa` <> 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `transactions`
  ADD CONSTRAINT `chk_trx_amount` CHECK (`amount` >= 0),
  ADD CONSTRAINT `chk_trx_fee` CHECK (`fee` >= 0),
  ADD CONSTRAINT `chk_trx_cashback` CHECK (`cashback` >= 0);
ALTER TABLE `savings_goals`
  ADD CONSTRAINT `chk_goal_target` CHECK (`target_amount` > 0),
  ADD CONSTRAINT `chk_goal_saved` CHECK (`saved_amount` >= 0);
ALTER TABLE `money_requests` ADD CONSTRAINT `chk_request_amount` CHECK (`amount` > 0);
ALTER TABLE `bill_payments` ADD CONSTRAINT `chk_bill_amount` CHECK (`amount` > 0);
ALTER TABLE `education_fee` ADD CONSTRAINT `chk_fee_amount` CHECK (`amount` > 0);
ALTER TABLE `mobile_recharge` ADD CONSTRAINT `chk_recharge_amount` CHECK (`amount` > 0);

-- Drop and add in separate statements: MariaDB refuses to reuse a foreign key's
-- name inside the same ALTER (error 1005, errno 121).
ALTER TABLE `bill_payments` DROP FOREIGN KEY `fk_bill_payer`;
ALTER TABLE `bill_payments` ADD CONSTRAINT `fk_bill_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE `education_fee` DROP FOREIGN KEY `fk_edu_payer`;
ALTER TABLE `education_fee` ADD CONSTRAINT `fk_edu_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE `mobile_recharge` DROP FOREIGN KEY `fk_recharge_payer`;
ALTER TABLE `mobile_recharge` ADD CONSTRAINT `fk_recharge_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;

-- Today's balances become opening entries, balanced against system:opening_equity,
-- so the ledger agrees with every wallet from this moment on.
INSERT INTO `ledger_entries` (`trx_id`, `account`, `amount_paisa`)
SELECT 'OPENING', CONCAT('wallet:', `phone`), ROUND(`balance` * 100) FROM `account` WHERE `balance` <> 0;
INSERT INTO `ledger_entries` (`trx_id`, `account`, `amount_paisa`)
SELECT 'OPENING', 'system:opening_equity', -SUM(ROUND(`balance` * 100)) FROM `account` HAVING SUM(`balance`) <> 0;
