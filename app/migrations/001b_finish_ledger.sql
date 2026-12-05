-- Finishes 001 on MariaDB, which refuses to drop a foreign key and add one with
-- the same name in a single ALTER (error 1005, errno 121).
-- Run this only if 001 stopped at `fk_bill_payer`. Safe to run more than once.
SET NAMES utf8mb4;

-- -------------------------------------------- payers cannot be deleted under a payment
ALTER TABLE `bill_payments` DROP FOREIGN KEY `fk_bill_payer`;
ALTER TABLE `bill_payments` ADD CONSTRAINT `fk_bill_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE `education_fee` DROP FOREIGN KEY `fk_edu_payer`;
ALTER TABLE `education_fee` ADD CONSTRAINT `fk_edu_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;
ALTER TABLE `mobile_recharge` DROP FOREIGN KEY `fk_recharge_payer`;
ALTER TABLE `mobile_recharge` ADD CONSTRAINT `fk_recharge_payer` FOREIGN KEY (`payer_phone`) REFERENCES `user`(`phone`) ON DELETE RESTRICT ON UPDATE CASCADE;

-- -------------------------------------------- opening balances, written only once
INSERT INTO `ledger_entries` (`trx_id`, `account`, `amount_paisa`)
SELECT 'OPENING', CONCAT('wallet:', `phone`), ROUND(`balance` * 100) FROM `account`
WHERE `balance` <> 0 AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM `ledger_entries` WHERE `trx_id` = 'OPENING' LIMIT 1) AS seen);
INSERT INTO `ledger_entries` (`trx_id`, `account`, `amount_paisa`)
SELECT 'OPENING', 'system:opening_equity', -SUM(w.`amount_paisa`) FROM `ledger_entries` AS w
WHERE w.`trx_id` = 'OPENING' AND w.`account` LIKE 'wallet:%'
  AND NOT EXISTS (SELECT 1 FROM (SELECT 1 FROM `ledger_entries` WHERE `account` = 'system:opening_equity' LIMIT 1) AS seen)
HAVING SUM(w.`amount_paisa`) <> 0;
