<?php

declare(strict_types=1);

/**
 * Admin authentication: login, logout, session state, and account
 * creation. Multi-admin from the start (owner + admin roles) even though a
 * single-owner fanlisting is the common case.
 *
 * @package LumoraGuestbook
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Services;

use LumoraGuestbook\Db\GuestbookDB;

final class AuthService
{
    private const SESSION_KEY = 'lgb_admin';

    /** Password reset links are valid for this long after being requested. */
    private const RESET_TOKEN_TTL_MINUTES = 60;

    /**
     * A second reset request for the same account is rejected while an
     * unexpired token from a request this recent still exists — a basic
     * rate limit against using the request form to spam an admin's inbox.
     * There's no separate "requested_at" column, so this is derived from
     * how much of the token's TTL is still left: a token with more than
     * (TTL - window) minutes left on it must have been issued within the
     * last `window` minutes.
     */
    private const RESET_REQUEST_RATE_LIMIT_MINUTES = 5;

    private function __construct()
    {
    }

    public static function attemptLogin(string $username, string $password): bool
    {
        $admin = GuestbookDB::query(
            'SELECT * FROM lgb_admins WHERE username = :username LIMIT 1',
            ['username' => $username]
        )->fetch();

        if ($admin === false || !password_verify($password, $admin['password_hash'])) {
            return false;
        }

        // A new session ID on every successful login prevents session
        // fixation regardless of how the pre-login session was obtained.
        session_regenerate_id(true);

        $_SESSION[self::SESSION_KEY] = [
            'id' => (int) $admin['id'],
            'username' => $admin['username'],
            'role' => $admin['role'],
        ];

        GuestbookDB::query(
            'UPDATE lgb_admins SET last_login_at = :now WHERE id = :id',
            ['now' => gmdate('Y-m-d H:i:s'), 'id' => $admin['id']]
        );

        return true;
    }

    public static function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        session_regenerate_id(true);
    }

    public static function isLoggedIn(): bool
    {
        return isset($_SESSION[self::SESSION_KEY]);
    }

    /** @return array{id: int, username: string, role: string}|null */
    public static function currentAdmin(): ?array
    {
        return $_SESSION[self::SESSION_KEY] ?? null;
    }

    public static function requireLogin(string $loginUrl): void
    {
        if (!self::isLoggedIn()) {
            lgb_redirect($loginUrl);
        }
    }

    public static function createAdmin(string $username, string $password, string $email, string $role = 'owner'): int
    {
        GuestbookDB::query(
            'INSERT INTO lgb_admins (username, email, password_hash, role, created_at) VALUES (:username, :email, :hash, :role, :created_at)',
            [
                'username' => $username,
                'email' => $email,
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'role' => $role,
                'created_at' => gmdate('Y-m-d H:i:s'),
            ]
        );

        return (int) GuestbookDB::lastInsertId();
    }

    public static function anyAdminExists(): bool
    {
        $row = GuestbookDB::query('SELECT id FROM lgb_admins LIMIT 1')->fetch();

        return $row !== false;
    }

    /** @return array{id: int, username: string, email: ?string, role: string}|null */
    public static function findById(int $adminId): ?array
    {
        $admin = GuestbookDB::query(
            'SELECT id, username, email, role FROM lgb_admins WHERE id = :id LIMIT 1',
            ['id' => $adminId]
        )->fetch();

        if ($admin === false) {
            return null;
        }

        return [
            'id' => (int) $admin['id'],
            'username' => $admin['username'],
            'email' => $admin['email'],
            'role' => $admin['role'],
        ];
    }

    public static function updateEmail(int $adminId, string $email): void
    {
        GuestbookDB::query(
            'UPDATE lgb_admins SET email = :email WHERE id = :id',
            ['email' => $email, 'id' => $adminId]
        );
    }

    /**
     * Changes an already-authenticated admin's own password. The caller is
     * responsible for verifying the current password first — this method
     * only performs the write.
     */
    public static function updatePassword(int $adminId, string $newPassword): void
    {
        GuestbookDB::query(
            'UPDATE lgb_admins SET password_hash = :hash WHERE id = :id',
            ['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $adminId]
        );
    }

    public static function verifyPassword(int $adminId, string $password): bool
    {
        $admin = GuestbookDB::query('SELECT password_hash FROM lgb_admins WHERE id = :id', ['id' => $adminId])->fetch();

        return $admin !== false && password_verify($password, $admin['password_hash']);
    }

    /**
     * Looks up an admin by username or email and, if found, emails a
     * single-use password reset link. Always returns the same generic
     * "if that account exists" outcome regardless of whether a match was
     * found or a request was already recently made — this must never
     * become a way to enumerate valid admin usernames/emails or to spam an
     * account's inbox.
     */
    public static function requestPasswordReset(string $usernameOrEmail): void
    {
        $admin = GuestbookDB::query(
            'SELECT id, email, reset_expires_at FROM lgb_admins WHERE username = :username OR email = :email LIMIT 1',
            ['username' => $usernameOrEmail, 'email' => $usernameOrEmail]
        )->fetch();

        if ($admin === false || $admin['email'] === null || $admin['email'] === '') {
            return;
        }

        if (self::hasRecentResetRequest($admin['reset_expires_at'])) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::RESET_TOKEN_TTL_MINUTES * 60);

        GuestbookDB::query(
            'UPDATE lgb_admins SET reset_token_hash = :hash, reset_expires_at = :expires WHERE id = :id',
            ['hash' => hash('sha256', $token), 'expires' => $expiresAt, 'id' => $admin['id']]
        );

        $resetUrl = lgb_base_url() . 'admin/reset-password.php?token=' . $token;
        $mailSent = lgb_send_mail(
            $admin['email'],
            'Password reset request',
            "A password reset was requested for your Lumora Guestbook admin account.\n\n"
                . "Reset your password: $resetUrl\n\n"
                . 'This link expires in ' . self::RESET_TOKEN_TTL_MINUTES . " minutes.\n\n"
                . "If you didn't request this, you can safely ignore this email."
        );

        if (!$mailSent) {
            lgb_log_error("Password reset email to {$admin['email']} (admin #{$admin['id']}) failed (mail() returned false).");
        }
    }

    private static function hasRecentResetRequest(?string $resetExpiresAt): bool
    {
        if ($resetExpiresAt === null) {
            return false;
        }

        $minutesRemaining = (strtotime($resetExpiresAt) - time()) / 60;

        return $minutesRemaining > (self::RESET_TOKEN_TTL_MINUTES - self::RESET_REQUEST_RATE_LIMIT_MINUTES);
    }

    /**
     * Checks a reset token's validity (existence + not expired) without
     * consuming it — used to decide whether to show the new-password form
     * at all before the admin has typed anything.
     */
    public static function isValidResetToken(string $token): bool
    {
        $admin = GuestbookDB::query(
            'SELECT reset_token_hash, reset_expires_at FROM lgb_admins WHERE reset_token_hash = :hash LIMIT 1',
            ['hash' => hash('sha256', $token)]
        )->fetch();

        return $admin !== false
            && hash_equals($admin['reset_token_hash'], hash('sha256', $token))
            && $admin['reset_expires_at'] !== null
            && strtotime($admin['reset_expires_at']) >= time();
    }

    /**
     * Validates a reset token (existence + not expired), sets the new
     * password, and clears the reset columns so the token is single-use.
     * Returns false for an invalid, expired, or already-used token without
     * distinguishing which — same enumeration-avoidance principle as
     * requestPasswordReset().
     */
    public static function resetPassword(string $token, string $newPassword): bool
    {
        $tokenHash = hash('sha256', $token);

        $admin = GuestbookDB::query(
            'SELECT id, reset_token_hash, reset_expires_at FROM lgb_admins WHERE reset_token_hash = :hash LIMIT 1',
            ['hash' => $tokenHash]
        )->fetch();

        if ($admin === false || !hash_equals($admin['reset_token_hash'], $tokenHash)) {
            return false;
        }

        if ($admin['reset_expires_at'] === null || strtotime($admin['reset_expires_at']) < time()) {
            return false;
        }

        GuestbookDB::query(
            'UPDATE lgb_admins SET password_hash = :hash, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = :id',
            ['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $admin['id']]
        );

        return true;
    }
}
