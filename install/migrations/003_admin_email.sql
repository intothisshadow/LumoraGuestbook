-- Admin email and password reset.
-- email is nullable because existing admins have none until they add it on
-- their account page. An admin has one active reset at a time, so it needs no
-- table of its own.

ALTER TABLE `lgb_admins`
    ADD COLUMN `email` VARCHAR(190) NULL AFTER `username`,
    ADD COLUMN `reset_token_hash` VARCHAR(64) NULL AFTER `last_login_at`,
    ADD COLUMN `reset_expires_at` DATETIME NULL AFTER `reset_token_hash`;
