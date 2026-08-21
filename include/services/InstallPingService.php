<?php

declare(strict_types=1);

/**
 * Opt-in, off-by-default anonymous install counter (TODO.md LGB-032). When
 * enabled, sends a minimal, non-identifying ping — install UUID, Guestbook
 * version, PHP version, and nothing else — to a dedicated endpoint that is
 * completely separate from UpdateService's release-check source (the GitHub
 * Releases API), so enabling/disabling one never silently affects the
 * other.
 *
 * Privacy: no domain, site title, admin email, entry content, or visitor
 * data is ever sent. The install UUID is a randomly generated identifier
 * with no relation to any other value stored by Lumora Guestbook; there is
 * no way to correlate it back to a specific site from the ping payload
 * alone.
 *
 * Ping cadence: fires once immediately when the feature is enabled (see
 * admin/settings.php), then at most roughly monthly thereafter. It never
 * fires on a routine page load beyond a cheap config/timestamp comparison —
 * maybeSendPing() is called from every admin page load (see
 * admin/includes/layout.php's admin_header()), but the network request
 * itself is skipped unless the feature is enabled AND the interval has
 * actually elapsed.
 *
 * Failure handling: every failure mode (disabled, DB error, network error,
 * malformed response) is swallowed silently. This feature must never
 * produce a user-facing error or block any admin action.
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
    /**
     * Dedicated anonymous-install-count endpoint. Deliberately distinct
     * from UpdateService's release-check source (the GitHub Releases API)
     * — the two features must stay fully independent.
     */
    private const ENDPOINT = 'https://coding.unloved-heart.net/lumoraguestbook/install-tracking-server/ping.php';

    /** Minimum interval between pings once enabled (~30 days). */
    private const PING_INTERVAL = 2592000;

    /** HTTP request timeout in seconds. */
    private const FETCH_TIMEOUT = 5;

    /** Config key — opt-in toggle. Stored as '1'/'0'; default off. */
    private const CFG_ENABLED = 'install_ping_enabled';

    /** Config key — randomly generated install identifier. */
    private const CFG_UUID = 'install_uuid';

    /** Config key — Unix timestamp of the last ping attempt (sent or failed). */
    private const CFG_LAST_SENT_AT = 'install_ping_last_sent_at';

    private function __construct()
    {
    }

    // ── Public API ──────────────────────────────────────────────────────

    public static function isEnabled(): bool
    {
        return GuestbookConfig::get(self::CFG_ENABLED, '0') === '1';
    }

    /**
     * Return the persisted install UUID, generating and persisting a new
     * one on first call if none exists yet. The UUID is generated once and
     * reused for the lifetime of the installation.
     */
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
            // Non-fatal — if the write failed to persist, the next call
            // will simply generate (and attempt to persist) a new one.
        }

        return $uuid;
    }

    /**
     * Called on every admin page load (admin_header()). A cheap no-op in
     * the overwhelming majority of calls: returns immediately when the
     * feature is disabled, and only performs the actual network request
     * when the ping interval has elapsed since the last attempt.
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
     * Perform the actual network request and record the attempt timestamp
     * regardless of outcome, so a persistently unreachable endpoint is
     * retried on the next monthly interval rather than on every subsequent
     * page load.
     *
     * Public (rather than folded into maybeSendPing()) so admin/settings.php
     * can trigger an immediate first ping the moment the feature is
     * switched on, instead of waiting for the next admin page load to
     * notice the interval has elapsed.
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

        // Temporarily install a no-op error handler so a failed connection
        // does not write an E_WARNING to the PHP error log — this is a
        // best-effort, fire-and-forget ping with no retry logic beyond the
        // next scheduled interval, so a network failure is an entirely
        // expected, non-exceptional outcome.
        set_error_handler(static function (): bool {
            return true;
        });
        try {
            file_get_contents(self::ENDPOINT, false, $ctx);
        } finally {
            restore_error_handler();
        }

        // Record the attempt regardless of success/failure.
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
