<?php

declare(strict_types=1);

/**
 * Site settings cache, backed by the lgb_settings table. Values are loaded
 * once per request and merged over sensible defaults, so a fresh install
 * behaves correctly before an admin has visited the settings page at all.
 *
 * @package LumoraGuestbook
 * @subpackage Core
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Services;

use LumoraGuestbook\Db\GuestbookDB;

final class GuestbookConfig
{
    /** @var array<string, string>|null */
    private static ?array $values = null;

    /** @var array<string, string> */
    private const DEFAULTS = [
        'site_title' => 'My Guestbook',
        'website_title' => 'My Website',
        'website_url' => '',
        'theme' => 'default',
        'entries_per_page' => '10',
        'require_approval' => '0',
        'use_website_field' => '1',
        'use_private_entries' => '1',
        'hide_emails' => '1',
        'links_open_new_window' => '1',
        'one_entry_per_session' => '1',
        'max_message_length' => '2000',
        'spam_question' => '',
        'spam_answer' => '',
        'notify_email' => '',
        'notify_on_new_entry' => '0',
        'notify_visitor_on_reply' => '0',

        // Self-update system (LGB-018)
        'update_github_repo' => 'intothisshadow/LumoraGuestbook',
        'update_channel' => 'stable',
        'update_check_frequency' => 'daily',
        'update_auto_check' => '1',
        'update_github_token' => '',
        'update_check_cache' => '',
        'update_check_at' => '0',
        'update_history' => '',
        'update_last_download' => '',

        // Opt-in anonymous install ping (LGB-032)
        'install_ping_enabled' => '0',
        'install_uuid' => '',
        'install_ping_last_sent_at' => '0',
    ];

    private function __construct()
    {
    }

    public static function load(): void
    {
        self::$values = self::DEFAULTS;

        $rows = GuestbookDB::query('SELECT setting_key, setting_value FROM lgb_settings')->fetchAll();

        foreach ($rows as $row) {
            self::$values[$row['setting_key']] = (string) $row['setting_value'];
        }
    }

    public static function get(string $key, string $default = ''): string
    {
        if (self::$values === null) {
            self::load();
        }

        return self::$values[$key] ?? $default;
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        if (self::$values === null) {
            self::load();
        }

        if (!array_key_exists($key, self::$values)) {
            return $default;
        }

        return self::$values[$key] === '1';
    }

    public static function getInt(string $key, int $default = 0): int
    {
        if (self::$values === null) {
            self::load();
        }

        return isset(self::$values[$key]) ? (int) self::$values[$key] : $default;
    }

    public static function set(string $key, string $value): void
    {
        GuestbookDB::query(
            'INSERT INTO lgb_settings (setting_key, setting_value) VALUES (:key, :value)
             ON DUPLICATE KEY UPDATE setting_value = :value_update',
            ['key' => $key, 'value' => $value, 'value_update' => $value]
        );

        if (self::$values === null) {
            self::load();
        }

        self::$values[$key] = $value;
    }

    /**
     * @param array<string, string> $values
     */
    public static function setMany(array $values): void
    {
        foreach ($values as $key => $value) {
            self::set($key, $value);
        }
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        if (self::$values === null) {
            self::load();
        }

        return self::$values;
    }
}
