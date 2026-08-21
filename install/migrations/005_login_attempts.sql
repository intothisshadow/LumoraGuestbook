-- Lumora Guestbook — adds a failed-login-attempts log, used to rate-limit
-- admin login per IP (LGB-SEC-002): a handful of failed attempts within a
-- short window blocks further attempts from that IP for the rest of it,
-- even though the password itself is already password_hash()ed. Rows are
-- deleted on a successful login from that IP (AuthService::attemptLogin())
-- rather than pruned on a schedule — this project assumes shared hosting
-- with no cron job, matching how update_history/full-backup retention are
-- handled elsewhere.

CREATE TABLE IF NOT EXISTS `lgb_login_attempts` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip_address`   VARBINARY(16) NOT NULL,
    `attempted_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_ip_attempted` (`ip_address`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
