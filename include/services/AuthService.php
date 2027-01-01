<?php

declare(strict_types=1);

/**
 * Admin authentication: login, sessions, accounts, and password resets.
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

    private const REMEMBER_TOKEN_TTL_DAYS = 30;

    private const RESET_TOKEN_TTL_MINUTES = 60;

    /** Stops the reset form from being used to flood an admin's inbox. */
    private const RESET_REQUEST_RATE_LIMIT_MINUTES = 5;

    /**
     * Limited per IP, not per username, so the lockout can't reveal which
     * usernames exist.
     */
    private const LOGIN_RATE_LIMIT_MAX_ATTEMPTS = 5;
    private const LOGIN_RATE_LIMIT_WINDOW_MINUTES = 15;

    /** Set explicitly because PHP 8.3 defaults to only 10. */
    private const PASSWORD_COST = 12;

    private function __construct()
    {
    }

    /**
     * Unique per install, so two installs on one domain don't overwrite each
     * other's cookie.
     */
    private static function rememberCookieName(): string
    {
        return 'lgb_remember_' . substr(hash('crc32b', \LGB_APP_KEY), 0, 8);
    }

    public static function attemptLogin(string $username, string $password): bool
    {
        $ip = lgb_client_ip();

        if (self::isRateLimited($ip)) {
            return false;
        }

        $admin = GuestbookDB::query(
            'SELECT * FROM lgb_admins WHERE username = :username LIMIT 1',
            ['username' => $username]
        )->fetch();

        if ($admin === false || !password_verify($password, $admin['password_hash'])) {
            self::recordFailedLoginAttempt($ip);

            return false;
        }

        self::clearFailedLoginAttempts($ip);
        self::upgradePasswordHash((int) $admin['id'], $password, $admin['password_hash']);

        // Prevents session fixation.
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

    private static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => self::PASSWORD_COST]);
    }

    /**
     * Replaces a hash made with a lower cost.
     *
     * Not password_needs_rehash(): it also reports a stronger hash, which
     * would then be weakened.
     */
    private static function upgradePasswordHash(int $adminId, string $password, string $currentHash): void
    {
        $info = password_get_info($currentHash);

        if ($info['algo'] !== PASSWORD_BCRYPT || $info['options']['cost'] >= self::PASSWORD_COST) {
            return;
        }

        try {
            // Matching the old hash keeps a password changed meanwhile from being overwritten.
            GuestbookDB::query(
                'UPDATE lgb_admins SET password_hash = :new_hash WHERE id = :id AND password_hash = :old_hash',
                ['new_hash' => self::hashPassword($password), 'id' => $adminId, 'old_hash' => $currentHash]
            );
        } catch (\PDOException $e) {
            lgb_log_error("Password hash upgrade for admin #$adminId failed: " . $e->getMessage());
        }
    }

    /**
     * Whitelisted IPs are never limited. An unparseable IP is allowed through
     * rather than locking out everyone who shares it.
     */
    public static function isRateLimited(string $ip): bool
    {
        if (SpamService::isIpWhitelisted($ip)) {
            return false;
        }

        $binary = lgb_ip_to_binary($ip);
        if ($binary === null) {
            return false;
        }

        $since = gmdate('Y-m-d H:i:s', time() - self::LOGIN_RATE_LIMIT_WINDOW_MINUTES * 60);

        $row = GuestbookDB::query(
            'SELECT COUNT(*) AS c FROM lgb_login_attempts WHERE ip_address = :ip AND attempted_at >= :since',
            ['ip' => $binary, 'since' => $since]
        )->fetch();

        return $row !== false && (int) $row['c'] >= self::LOGIN_RATE_LIMIT_MAX_ATTEMPTS;
    }

    /**
     * Public because reset-password.php shares the login lockout.
     */
    public static function recordFailedLoginAttempt(string $ip): void
    {
        $binary = lgb_ip_to_binary($ip);
        if ($binary === null) {
            return;
        }

        GuestbookDB::query(
            'INSERT INTO lgb_login_attempts (ip_address, attempted_at) VALUES (:ip, :at)',
            ['ip' => $binary, 'at' => gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * Called after a success. This is also what keeps the table small, since
     * there is no scheduled cleanup.
     */
    public static function clearFailedLoginAttempts(string $ip): void
    {
        $binary = lgb_ip_to_binary($ip);
        if ($binary === null) {
            return;
        }

        GuestbookDB::query('DELETE FROM lgb_login_attempts WHERE ip_address = :ip', ['ip' => $binary]);
    }

    /**
     * Signs out this device only; other remembered devices stay signed in.
     */
    public static function logout(): void
    {
        $cookie = $_COOKIE[self::rememberCookieName()] ?? '';
        if (is_string($cookie) && $cookie !== '') {
            $selector = explode(':', $cookie, 2)[0];
            GuestbookDB::query('DELETE FROM lgb_remember_tokens WHERE selector = :selector', ['selector' => $selector]);
            self::clearRememberCookie();
        }

        unset($_SESSION[self::SESSION_KEY]);
        session_regenerate_id(true);
    }

    /**
     * Returns the raw pair for setRememberCookie(). Only a hash of the
     * validator is stored.
     *
     * @return array{selector: string, validator: string}
     */
    public static function createRememberToken(int $adminId): array
    {
        $selector = bin2hex(random_bytes(16));
        $validator = bin2hex(random_bytes(32));

        GuestbookDB::query(
            'INSERT INTO lgb_remember_tokens (admin_id, selector, hashed_validator, expires_at, created_at) VALUES (:admin_id, :selector, :hash, :expires, :created)',
            [
                'admin_id' => $adminId,
                'selector' => $selector,
                'hash' => hash('sha256', $validator),
                'expires' => gmdate('Y-m-d H:i:s', time() + self::REMEMBER_TOKEN_TTL_DAYS * 86400),
                'created' => gmdate('Y-m-d H:i:s'),
            ]
        );

        return ['selector' => $selector, 'validator' => $validator];
    }

    /**
     * Tokens are single-use and replaced on each login, which limits how long
     * a stolen cookie works. A known selector with the wrong validator is
     * treated as theft and revokes all of that admin's tokens.
     */
    public static function attemptRememberLogin(string $selector, string $validator): bool
    {
        $token = GuestbookDB::query(
            'SELECT * FROM lgb_remember_tokens WHERE selector = :selector LIMIT 1',
            ['selector' => $selector]
        )->fetch();

        if ($token === false) {
            return false;
        }

        if (!hash_equals($token['hashed_validator'], hash('sha256', $validator))) {
            self::clearRememberTokens((int) $token['admin_id']);

            return false;
        }

        GuestbookDB::query('DELETE FROM lgb_remember_tokens WHERE id = :id', ['id' => $token['id']]);

        if (self::utcTimestamp($token['expires_at']) < time()) {
            return false;
        }

        $admin = GuestbookDB::query(
            'SELECT id, username, role FROM lgb_admins WHERE id = :id LIMIT 1',
            ['id' => $token['admin_id']]
        )->fetch();

        if ($admin === false) {
            return false;
        }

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

        $fresh = self::createRememberToken((int) $admin['id']);
        self::setRememberCookie($fresh['selector'], $fresh['validator']);

        return true;
    }

    /**
     * Clears a malformed or rejected cookie so it isn't retried on every
     * request.
     */
    public static function checkRememberCookie(): void
    {
        $cookie = $_COOKIE[self::rememberCookieName()] ?? '';
        if (!is_string($cookie) || $cookie === '') {
            return;
        }

        $parts = explode(':', $cookie, 2);
        if (count($parts) !== 2 || !preg_match('/^[0-9a-f]{32}$/', $parts[0]) || !preg_match('/^[0-9a-f]{64}$/', $parts[1])) {
            self::clearRememberCookie();

            return;
        }

        [$selector, $validator] = $parts;

        if (!self::attemptRememberLogin($selector, $validator)) {
            self::clearRememberCookie();
        }
    }

    public static function setRememberCookie(string $selector, string $validator): void
    {
        setcookie(self::rememberCookieName(), $selector . ':' . $validator, [
            'expires' => time() + self::REMEMBER_TOKEN_TTL_DAYS * 86400,
            'path' => lgb_cookie_path(),
            'secure' => lgb_is_https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function clearRememberCookie(): void
    {
        if (isset($_COOKIE[self::rememberCookieName()])) {
            setcookie(self::rememberCookieName(), '', [
                'expires' => time() - 3600,
                'path' => lgb_cookie_path(),
                'secure' => lgb_is_https(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }
    }

    /**
     * Forgets every remembered device, unlike logout().
     */
    public static function clearRememberTokens(int $adminId): void
    {
        GuestbookDB::query('DELETE FROM lgb_remember_tokens WHERE admin_id = :admin_id', ['admin_id' => $adminId]);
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
                'hash' => self::hashPassword($password),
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

    /**
     * Oldest account first.
     *
     * @return list<string>
     */
    public static function listAdminUsernames(): array
    {
        $rows = GuestbookDB::query('SELECT username FROM lgb_admins ORDER BY id ASC')->fetchAll();

        return array_column($rows, 'username');
    }

    /**
     * Needs no reset token, so only reset-password.php may use it. Returns
     * false when no admin has that username.
     */
    public static function resetPasswordForUsername(string $username, string $newPassword): bool
    {
        $admin = GuestbookDB::query(
            'SELECT id FROM lgb_admins WHERE username = :username LIMIT 1',
            ['username' => $username]
        )->fetch();

        if ($admin === false) {
            return false;
        }

        self::updatePassword((int) $admin['id'], $newPassword);

        return true;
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
     * Does not check the current password; callers must. Also signs out every
     * remembered device.
     */
    public static function updatePassword(int $adminId, string $newPassword): void
    {
        GuestbookDB::query(
            'UPDATE lgb_admins SET password_hash = :hash WHERE id = :id',
            ['hash' => self::hashPassword($newPassword), 'id' => $adminId]
        );

        self::clearRememberTokens($adminId);
    }

    public static function verifyPassword(int $adminId, string $password): bool
    {
        $admin = GuestbookDB::query('SELECT password_hash FROM lgb_admins WHERE id = :id', ['id' => $adminId])->fetch();

        return $admin !== false && password_verify($password, $admin['password_hash']);
    }

    /**
     * Returns nothing whatever the outcome, so the form can't be used to find
     * out which accounts exist.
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

        $token = self::issueResetToken((int) $admin['id']);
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

    /**
     * Stored times are UTC but carry no timezone, so plain strtotime() would
     * read them in the server's own. An unreadable time counts as expired.
     */
    private static function utcTimestamp(string $storedTime): int
    {
        return (int) strtotime($storedTime . ' UTC');
    }

    private static function hasRecentResetRequest(?string $resetExpiresAt): bool
    {
        if ($resetExpiresAt === null) {
            return false;
        }

        // The request time isn't stored, so derive it from the time left.
        $minutesRemaining = (self::utcTimestamp($resetExpiresAt) - time()) / 60;

        return $minutesRemaining > (self::RESET_TOKEN_TTL_MINUTES - self::RESET_REQUEST_RATE_LIMIT_MINUTES);
    }

    /**
     * Returns the raw token. Only its hash is stored.
     */
    private static function issueResetToken(int $adminId): string
    {
        $token = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::RESET_TOKEN_TTL_MINUTES * 60);

        GuestbookDB::query(
            'UPDATE lgb_admins SET reset_token_hash = :hash, reset_expires_at = :expires WHERE id = :id',
            ['hash' => hash('sha256', $token), 'expires' => $expiresAt, 'id' => $adminId]
        );

        return $token;
    }

    /**
     * Checks a token without using it up.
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
            && self::utcTimestamp($admin['reset_expires_at']) >= time();
    }

    /**
     * Returns false for an invalid, expired or used token, deliberately
     * without saying which.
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

        if ($admin['reset_expires_at'] === null || self::utcTimestamp($admin['reset_expires_at']) < time()) {
            return false;
        }

        GuestbookDB::query(
            'UPDATE lgb_admins SET password_hash = :hash, reset_token_hash = NULL, reset_expires_at = NULL WHERE id = :id',
            ['hash' => self::hashPassword($newPassword), 'id' => $admin['id']]
        );

        self::clearRememberTokens((int) $admin['id']);

        return true;
    }
}
