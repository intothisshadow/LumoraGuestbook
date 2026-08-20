<?php

declare(strict_types=1);

/**
 * Anti-spam checks: honeypot field, time-trap, banned-IP list, and an
 * optional admin-configured logic question. Every check here is plain,
 * readable PHP by design — see CLAUDE.md's Anti-Spam Philosophy. No
 * obfuscated word lists or hidden scoring functions.
 *
 * @package LumoraGuestbook
 * @subpackage Spam
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Services;

use LumoraGuestbook\Db\GuestbookDB;

final class SpamService
{
    /**
     * Field name is deliberately plain, not randomized per-request — a
     * fixed name is what CSS can hide (see the .lum-honeypot rule in
     * every theme's style.css) and what real browsers with autofill won't
     * accidentally fill in, unlike a name that looks like "email".
     */
    public const HONEYPOT_FIELD = 'lgb_website_confirm';

    public const TIMESTAMP_FIELD = 'lgb_form_rendered_at';

    private const MINIMUM_SECONDS_TO_SUBMIT = 3;

    private function __construct()
    {
    }

    public static function honeypotTripped(string $honeypotValue): bool
    {
        return $honeypotValue !== '';
    }

    /**
     * True (spam) when the form was submitted implausibly fast, or when
     * the signed timestamp is missing/malformed entirely.
     */
    public static function submittedTooFast(?string $renderedAtToken): bool
    {
        if ($renderedAtToken === null || !ctype_digit($renderedAtToken)) {
            return true;
        }

        $elapsed = time() - (int) $renderedAtToken;

        return $elapsed < self::MINIMUM_SECONDS_TO_SUBMIT;
    }

    /**
     * A whitelisted IP is never treated as banned, even if a row for it
     * still exists in lgb_banned_ips (e.g. it was banned first and
     * whitelisted afterward — whitelistIp() also removes any existing
     * ban, but this check is a second, independent guarantee that holds
     * regardless of how that state was reached).
     */
    public static function isIpBanned(string $ip): bool
    {
        if (self::isIpWhitelisted($ip)) {
            return false;
        }

        $binary = lgb_ip_to_binary($ip);

        if ($binary === null) {
            return false;
        }

        $row = GuestbookDB::query(
            'SELECT id FROM lgb_banned_ips WHERE ip_address = :ip LIMIT 1',
            ['ip' => $binary]
        )->fetch();

        return $row !== false;
    }

    /**
     * Returns whether the IP was actually banned — false means it was
     * skipped because the IP is whitelisted, which callers should
     * surface as an explicit error rather than a silent no-op.
     */
    public static function banIp(string $ip, ?string $reason = null): bool
    {
        if (self::isIpWhitelisted($ip)) {
            return false;
        }

        $binary = lgb_ip_to_binary($ip);

        if ($binary === null) {
            return false;
        }

        GuestbookDB::query(
            'INSERT IGNORE INTO lgb_banned_ips (ip_address, reason, created_at) VALUES (:ip, :reason, :created_at)',
            ['ip' => $binary, 'reason' => $reason, 'created_at' => gmdate('Y-m-d H:i:s')]
        );

        return true;
    }

    public static function unbanIp(int $banId): void
    {
        GuestbookDB::query('DELETE FROM lgb_banned_ips WHERE id = :id', ['id' => $banId]);
    }

    /** @return list<array<string, mixed>> */
    public static function listBannedIps(): array
    {
        $rows = GuestbookDB::query('SELECT * FROM lgb_banned_ips ORDER BY created_at DESC')->fetchAll();

        foreach ($rows as &$row) {
            $row['ip_address'] = lgb_ip_from_binary($row['ip_address']);
        }

        return $rows;
    }

    public static function isIpWhitelisted(string $ip): bool
    {
        $binary = lgb_ip_to_binary($ip);

        if ($binary === null) {
            return false;
        }

        $row = GuestbookDB::query(
            'SELECT id FROM lgb_whitelisted_ips WHERE ip_address = :ip LIMIT 1',
            ['ip' => $binary]
        )->fetch();

        return $row !== false;
    }

    /**
     * Whitelisting an IP also removes any existing ban for it — a ban
     * and a whitelist entry for the same address at once would just be
     * confusing state to leave lying around, and whitelist always wins
     * anyway (see isIpBanned()).
     */
    public static function whitelistIp(string $ip, ?string $reason = null): bool
    {
        $binary = lgb_ip_to_binary($ip);

        if ($binary === null) {
            return false;
        }

        GuestbookDB::query(
            'INSERT IGNORE INTO lgb_whitelisted_ips (ip_address, reason, created_at) VALUES (:ip, :reason, :created_at)',
            ['ip' => $binary, 'reason' => $reason, 'created_at' => gmdate('Y-m-d H:i:s')]
        );

        GuestbookDB::query('DELETE FROM lgb_banned_ips WHERE ip_address = :ip', ['ip' => $binary]);

        return true;
    }

    public static function unwhitelistIp(int $whitelistId): void
    {
        GuestbookDB::query('DELETE FROM lgb_whitelisted_ips WHERE id = :id', ['id' => $whitelistId]);
    }

    /** @return list<array<string, mixed>> */
    public static function listWhitelistedIps(): array
    {
        $rows = GuestbookDB::query('SELECT * FROM lgb_whitelisted_ips ORDER BY created_at DESC')->fetchAll();

        foreach ($rows as &$row) {
            $row['ip_address'] = lgb_ip_from_binary($row['ip_address']);
        }

        return $rows;
    }

    /**
     * Case-insensitive, trimmed comparison against the admin-configured
     * answer. Only meaningful when GuestbookConfig::get('spam_question')
     * is non-empty — callers should skip this check otherwise.
     */
    public static function verifySpamAnswer(string $submitted): bool
    {
        $expected = trim(GuestbookConfig::get('spam_answer'));

        if ($expected === '') {
            return true;
        }

        return strcasecmp(trim($submitted), $expected) === 0;
    }
}
