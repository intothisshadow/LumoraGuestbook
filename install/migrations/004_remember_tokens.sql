-- "Remember me" logins, one row per device.
-- selector is stored as is and used for lookup. Only a SHA-256 hash of the
-- validator is stored; the real value exists only in the browser cookie.

CREATE TABLE IF NOT EXISTS `lgb_remember_tokens` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `admin_id`         INT UNSIGNED NOT NULL,
    `selector`         VARCHAR(32) NOT NULL,
    `hashed_validator` VARCHAR(64) NOT NULL,
    `expires_at`       DATETIME NOT NULL,
    `created_at`       DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_selector` (`selector`),
    KEY `idx_admin_id` (`admin_id`),
    KEY `idx_expires_at` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
