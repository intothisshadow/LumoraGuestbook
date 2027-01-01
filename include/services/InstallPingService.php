<?php

declare(strict_types=1);

/**
 * Opt-in anonymous install counter, off by default.
 *
 * Sends only a random install ID, the Guestbook version and the PHP version:
 * once when enabled, then about monthly. Never add anything that could
 * identify a site, its owner or its visitors.
 *
 * Failures are ignored on purpose; this must never block an admin action.
 *
 * @package LumoraGuestbook
 * @subpackage Core
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.3.0
 * @see UpdateService Its release-check source is deliberately separate from this ping.
 */

namespace LumoraGuestbook\Services;

final class InstallPingService
{
    private const ENDPOINT = 'https://coding.unloved-heart.net/lumoraguestbook/install-tracking-server/ping.php';

    /** Seconds (30 days). */
    private const PING_INTERVAL = 2592000;

    /** Seconds. */
    private const FETCH_TIMEOUT = 5;

    private const CFG_ENABLED = 'install_ping_enabled';

    private const CFG_UUID = 'install_uuid';

    /** Time of the last attempt, whether or not it succeeded. */
    private const CFG_LAST_SENT_AT = 'install_ping_last_sent_at';

    private function __construct()
    {
    }

    // ── Public API ──────────────────────────────────────────────────────

    public static function isEnabled(): bool
    {
        return GuestbookConfig::get(self::CFG_ENABLED, '0') === '1';
    }

    public static function getOrCreateUuid(): string
    {
        $uuid = trim(GuestbookConfig::get(self::CFG_UUID, ''));
        if ($uuid !== '') {
            return $uuid;
        }

        $uuid = self::generateUuidV4();
        try {
            GuestbookConfig::set(self::CFG_UUID, $uuid);
        } catch (\Throwable) {
            // Not fatal: the next call generates a new one.
        }

        return $uuid;
    }

    /**
     * Cheap enough to call on every admin page load.
     */
    public static function maybeSendPing(): void
    {
        if (!self::isEnabled()) {
            return;
        }

        $last = (int) GuestbookConfig::get(self::CFG_LAST_SENT_AT, '0');
        if ($last !== 0 && (time() - $last) < self::PING_INTERVAL) {
            return;
        }

        self::sendPing();
    }

    /**
     * Sends immediately, ignoring the interval. Failed attempts are recorded
     * too, so an unreachable endpoint isn't retried on every page load.
     */
    public static function sendPing(): void
    {
        $payload = json_encode([
            'install_uuid' => self::getOrCreateUuid(),
            'version'      => LGB_VERSION,
            'php_version'  => PHP_VERSION,
        ]);

        $ctx = stream_context_create([
            'http' => [
                'method'          => 'POST',
                'header'          => "Content-Type: application/json\r\n",
                'content'         => $payload,
                'timeout'         => self::FETCH_TIMEOUT,
                'follow_location' => 1,
                'max_redirects'   => 3,
                'user_agent'      => 'Lumora Guestbook/' . LGB_VERSION
                    . ' PHP/' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
                'ignore_errors'   => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        // A failed connection is expected here and not worth logging.
        set_error_handler(static function (): bool {
            return true;
        });
        try {
            file_get_contents(self::ENDPOINT, false, $ctx);
        } finally {
            restore_error_handler();
        }

        try {
            GuestbookConfig::set(self::CFG_LAST_SENT_AT, (string) time());
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    // ── Internal ────────────────────────────────────────────────────────

    private static function generateUuidV4(): string
    {
        $data    = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40); // version 4
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80); // variant 10

        $hex = bin2hex($data);

        return substr($hex, 0, 8) . '-'
            . substr($hex, 8, 4) . '-'
            . substr($hex, 12, 4) . '-'
            . substr($hex, 16, 4) . '-'
            . substr($hex, 20, 12);
    }
}
