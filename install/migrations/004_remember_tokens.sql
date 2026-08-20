-- Lumora Guestbook — adds persistent "Remember me" login tokens.
-- Split-token scheme (same principle as lgb_admins.reset_token_hash):
--   selector         — 32-char hex, stored plain, used for the DB lookup.
--   hashed_validator  — SHA-256 (64-char hex) of the validator half; the
--                       raw validator only ever exists in the browser
--                       cookie, never stored anywhere.
-- A separate table (not columns on lgb_admins, unlike the single-active
-- password-reset token) because multiple rows per admin are meaningful
-- here — logging in from a phone shouldn't invalidate a "remember me" on
-- a desktop the way a second password-reset request would.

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
