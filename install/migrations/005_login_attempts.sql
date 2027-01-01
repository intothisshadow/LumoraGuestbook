-- Failed logins, used to limit attempts per IP. Rows are deleted when that IP
-- logs in, since shared hosting may have no cron job to clean up.

CREATE TABLE IF NOT EXISTS `lgb_login_attempts` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address`   VARBINARY(16) NOT NULL,
    `attempted_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ip_attempted` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
