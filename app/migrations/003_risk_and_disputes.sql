-- Run after 002. Adds risk flags and links a support ticket to a disputed payment.
SET NAMES utf8mb4;
ALTER TABLE `support_messages` ADD COLUMN `trx_id` VARCHAR(14) DEFAULT NULL AFTER `issue_solved`;

-- ------------------------------------------------------- risk flags
-- Patterns worth a second look. A flag never blocks a payment; a person decides.
DROP TABLE IF EXISTS `risk_flags`;
CREATE TABLE `risk_flags` (
  `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `trx_id`      VARCHAR(14)  NOT NULL,
  `phone`       VARCHAR(11)  NOT NULL,
  `rule`        VARCHAR(30)  NOT NULL,
  `detail`      VARCHAR(200) NOT NULL,
  `status`      ENUM('open','cleared','frozen') NOT NULL DEFAULT 'open',
  `reviewed_by` VARCHAR(40)  DEFAULT NULL,
  `reviewed_at` DATETIME     DEFAULT NULL,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_flag` (`trx_id`, `rule`),
  KEY `idx_flag_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
