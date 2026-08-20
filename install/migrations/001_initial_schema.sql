-- Lumora Guestbook — initial schema
-- Applied by the installer (install/index.php). Written for MySQL 5.7+ /
-- MariaDB 10.3+ (utf8mb4, InnoDB, JSON not required so no version floor
-- beyond that).

CREATE TABLE IF NOT EXISTS `lgb_settings` (
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT NULL,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lgb_admins` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `username`      VARCHAR(60) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role`          ENUM('owner','admin') NOT NULL DEFAULT 'admin',
    `created_at`    DATETIME NOT NULL,
    `last_login_at` DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `lgb_entries` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`          VARCHAR(100) NOT NULL,
    `email`         VARCHAR(190) NULL,
    `website`       VARCHAR(255) NULL,
    `message`       TEXT NOT NULL,
    `reply`         TEXT NULL,
    `replied_at`    DATETIME NULL,
    `is_private`    TINYINT(1) NOT NULL DEFAULT 0,
    `is_approved`   TINYINT(1) NOT NULL DEFAULT 1,
    `ip_address`    VARBINARY(16) NULL,
    `user_agent`    VARCHAR(255) NULL,
    `created_at`    DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_created_at` (`created_at`),
    KEY `idx_is_approved` (`is_approved`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Stores banned IPs as their binary form (INET6_ATON) so both IPv4 and
-- IPv6 addresses share one column and one comparison path.
CREATE TABLE IF NOT EXISTS `lgb_banned_ips` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address` VARBINARY(16) NOT NULL,
    `reason`     VARCHAR(255) NULL,
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_ip` (`ip_address`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
