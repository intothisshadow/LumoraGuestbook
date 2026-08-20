-- Lumora Guestbook — adds admin email + password-reset token columns.
-- email is nullable so this applies cleanly to existing installs; an admin
-- who predates this column backfills their own email via admin/account.php
-- rather than the migration guessing one. reset_token_hash/reset_expires_at
-- live directly on lgb_admins rather than a separate table — only one
-- active reset per admin is ever meaningful, so a join table would be pure
-- overhead here.

ALTER TABLE `lgb_admins`
    ADD COLUMN `email` VARCHAR(190) NULL AFTER `username`,
    ADD COLUMN `reset_token_hash` VARCHAR(64) NULL AFTER `last_login_at`,
    ADD COLUMN `reset_expires_at` DATETIME NULL AFTER `reset_token_hash`;
