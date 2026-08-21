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

    /** How long a "remember me" token, and its cookie, stays valid. */
    private const REMEMBER_TOKEN_TTL_DAYS = 30;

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

    /**
     * Admin login is rate-limited per IP (LGB-SEC-002), not per username —
     * brute-forcing any account from one address is blocked the same way,
     * and this can't be used to enumerate which usernames exist. A handful
     * of attempts within a short window is enough to allow a genuine typo
     * or two without meaningfully slowing down an actual attacker.
     */
    private const LOGIN_RATE_LIMIT_MAX_ATTEMPTS = 5;
    private const LOGIN_RATE_LIMIT_WINDOW_MINUTES = 15;

    private function __construct()
    {
    }

    /**
     * Suffixed with a short hash of this install's own app_key rather than
     * a fixed literal — two independent Guestbook installs on the same
     * domain (LGB-028) would otherwise both use the exact same cookie
     * name, and even with the session cookie now install-scoped too
     * (bootstrap.php's session_name + lgb_cookie_path()), a shared
     * "remember me" cookie name would still let the second install's
     * login silently evict the first's persistent token.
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

    /**
     * True once $ip has LOGIN_RATE_LIMIT_MAX_ATTEMPTS or more recorded
     * failures within the last LOGIN_RATE_LIMIT_WINDOW_MINUTES. A
     * whitelisted IP (see SpamService) is never rate-limited — the same
     * "the admin's own connection can never be blocked" guarantee that
     * already applies to spam bans. An IP that fails to parse (malformed
     * REMOTE_ADDR) fails open rather than locking out every visitor from
     * behind whatever produced it.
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
     * Records one failed attempt against $ip's shared lockout history.
     * Public (not just called from attemptLogin()) because
     * reset-password.php — the unauthenticated emergency password
     * reset — deliberately reuses this same lockout rather than keeping a
     * separate one, since both are equally sensitive unauthenticated admin
     * auth surfaces.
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
     * Clears $ip's failure history on a successful login (or successful
     * emergency reset — see recordFailedLoginAttempt()'s docblock) — a
     * legitimate admin who mistyped a few times isn't left partway toward
     * a lockout the next time they need in, and the table stays small
     * without needing a scheduled prune job.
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
     * Ends the current device's session and, if a "remember me" cookie is
     * present, revokes just that one token — other devices the admin is
     * remembered on stay logged in. Changing your password instead calls
     * clearRememberTokens() to end every remembered device at once; see
     * that method's docblock for why this isn't the same operation.
     */
    public static function logout(): void
    {
        $cookie = $_COOKIE[self::rememberCookieName()] ?? '';
        if ($cookie !== '') {
            $selector = explode(':', $cookie, 2)[0];
            GuestbookDB::query('DELETE FROM lgb_remember_tokens WHERE selector = :selector', ['selector' => $selector]);
            self::clearRememberCookie();
        }

        unset($_SESSION[self::SESSION_KEY]);
        session_regenerate_id(true);
    }

    /**
     * Creates a new persistent "remember me" token for $adminId and
     * returns the raw selector/validator pair — the only place the raw
     * validator ever exists outside the browser cookie (only its SHA-256
     * hash is stored). The caller is responsible for actually setting the
     * cookie (see admin/index.php and setRememberCookie()); this method
     * only touches the database.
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
     * Validates a selector/validator pair against lgb_remember_tokens and,
     * on success, rebuilds the admin session — session_regenerate_id(),
     * same as attemptLogin(). The consumed token is always deleted first
     * (single-use), then a fresh one is issued and its cookie set,
     * limiting how long any one cookie value stays useful even if it's
     * later stolen unnoticed. A selector that matches but a validator
     * that doesn't is treated as evidence of theft: every token for that
     * admin is revoked immediately, not just the one that failed.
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

        if (strtotime($token['expires_at']) < time()) {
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
     * Bootstrap-time entry point, called once per request before any
     * page-level require-login check runs. Reads the remember-me cookie
     * (if any), validates its shape before ever touching the database,
     * and hands a well-formed pair to attemptRememberLogin(). Clears a
     * malformed or rejected cookie either way, so a bad value doesn't
     * keep getting retried on every subsequent request.
     */
    public static function checkRememberCookie(): void
    {
        $cookie = $_COOKIE[self::rememberCookieName()] ?? '';
        if ($cookie === '') {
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

    /**
     * Sets the actual "remember me" cookie for a selector/validator pair
     * returned by createRememberToken() — kept separate from that method
     * so a caller with no request/response context (nothing in
     * AuthService itself needs this outside attemptRememberLogin()'s own
     * rotation) isn't forced to touch cookies.
     */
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
     * Revokes every "remember me" token for $adminId — called when a
     * password changes (every remembered device should be signed out,
     * not just whichever one is currently making the request) and
     * internally by attemptRememberLogin() when a validator mismatch
     * signals possible token theft. Deliberately broader than logout(),
     * which only ever removes the current device's single token.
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

    /**
     * Every admin username, oldest account first — used by
     * reset-password.php (the unauthenticated emergency reset) purely to
     * remind whoever reaches that page which accounts exist, since this
     * project is multi-admin and FanUpdate-style scripts of this kind
     * historically assumed a single admin.
     *
     * @return list<string>
     */
    public static function listAdminUsernames(): array
    {
        $rows = GuestbookDB::query('SELECT username FROM lgb_admins ORDER BY id ASC')->fetchAll();

        return array_column($rows, 'username');
    }

    /**
     * Sets $username's password directly, with no reset token involved —
     * used only by reset-password.php, the unauthenticated emergency
     * reset page whose trust model is filesystem access (see that file's
     * docblock), not a token. Returns false if no admin has that
     * username, otherwise delegates to updatePassword() for the actual
     * write (hashing, remember-token revocation).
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
     * Changes an already-authenticated admin's own password. The caller is
     * responsible for verifying the current password first — this method
     * only performs the write. Also revokes every "remember me" token for
     * this admin: a changed password should end every remembered device
     * at once, not leave old ones still able to sign back in silently.
     */
    public static function updatePassword(int $adminId, string $newPassword): void
    {
        GuestbookDB::query(
            'UPDATE lgb_admins SET password_hash = :hash WHERE id = :id',
            ['hash' => password_hash($newPassword, PASSWORD_DEFAULT), 'id' => $adminId]
        );

        self::clearRememberTokens($adminId);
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

    private static function hasRecentResetRequest(?string $resetExpiresAt): bool
    {
        if ($resetExpiresAt === null) {
            return false;
        }

        $minutesRemaining = (strtotime($resetExpiresAt) - time()) / 60;

        return $minutesRemaining > (self::RESET_TOKEN_TTL_MINUTES - self::RESET_REQUEST_RATE_LIMIT_MINUTES);
    }

    /**
     * Generates a fresh single-use reset token for $adminId, stores its
     * hash + expiry, and returns the raw token. Only the SHA-256 hash is
     * ever persisted; the raw token exists solely in the return value.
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

        // Same reasoning as updatePassword(): a reset should end every
        // remembered device, not just leave old "remember me" tokens
        // (issued under the now-replaced password) still valid.
        self::clearRememberTokens((int) $admin['id']);

        return true;
    }
}
