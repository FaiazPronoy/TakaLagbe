-- Run after 001. Ends sessions on a password change and adds the reset codes.
SET NAMES utf8mb4;
ALTER TABLE `user` ADD COLUMN `session_version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `daily_limit`;

-- ------------------------------------------------------ one-time codes
-- A code is stored only as a hash. In this demo there is no SMS gateway, so the
-- text that would be sent lands in sms_outbox instead.
DROP TABLE IF EXISTS `otp_codes`;
CREATE TABLE `otp_codes` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone`      VARCHAR(11)  NOT NULL,
  `purpose`    VARCHAR(20)  NOT NULL,
  `code_hash`  VARCHAR(255) NOT NULL,
  `tries`      TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `expires_at` DATETIME     NOT NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_otp_phone` (`phone`, `purpose`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP TABLE IF EXISTS `sms_outbox`;
CREATE TABLE `sms_outbox` (
  `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone`      VARCHAR(11)  NOT NULL,
  `body`       VARCHAR(300) NOT NULL,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sms_phone` (`phone`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
