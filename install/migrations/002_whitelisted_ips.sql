-- Trusted IPs that can never be blocked, even by an entry in lgb_banned_ips.

CREATE TABLE IF NOT EXISTS `lgb_whitelisted_ips` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address` VARBINARY(16) NOT NULL,
    `reason`     VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
