<?php

declare(strict_types=1);

/**
 * Anti-spam checks: honeypot, time-trap, banned IPs, and an optional question.
 *
 * Keep every check readable by the site owner: no obfuscated word lists or
 * hidden scoring.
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
     * Must not look like a common field such as "email", or browser autofill
     * could fill it in and block a real visitor.
     */
    public const HONEYPOT_FIELD = 'lgb_website_confirm';

    public const TIMESTAMP_FIELD = 'lgb_form_rendered_at';

    private const MINIMUM_SECONDS_TO_SUBMIT = 3;

    private function __construct()
    {
    }

    /**
     * Anything but an empty string counts, including an array.
     */
    public static function honeypotTripped(mixed $honeypotValue): bool
    {
        return $honeypotValue !== '';
    }

    /**
     * Also true when the timestamp is missing or malformed.
     */
    public static function submittedTooFast(mixed $renderedAtToken): bool
    {
        if (!is_string($renderedAtToken) || !ctype_digit($renderedAtToken)) {
            return true;
        }

        $elapsed = time() - (int) $renderedAtToken;

        return $elapsed < self::MINIMUM_SECONDS_TO_SUBMIT;
    }

    /**
     * The whitelist always wins, even if a ban for the same IP exists.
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
     * Returns false when the IP is whitelisted or invalid. Callers should show
     * that as an error.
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
     * Also removes any existing ban for the IP.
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
     * Always true when no answer is configured.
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
