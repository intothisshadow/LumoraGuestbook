<?php

declare(strict_types=1);

/**
 * Sample configuration. The installer writes the real config/config.php; copy
 * this by hand only when setting up without it.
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

return [
    'installed' => false,

    'db' => [
        'host' => 'localhost',
        'port' => 3306,
        'database' => 'lumoraguestbook',
        'username' => 'lumoraguestbook',
        'password' => '',
        'charset' => 'utf8mb4',
    ],

    // Leave empty to auto-detect. Set it only behind a reverse proxy or CDN
    // where detection would guess wrong.
    'base_url' => '',

    'session_name' => 'LGB_SESSION',

    // Random per-install string, used to give this install's "remember me"
    // cookie a unique name. Never reuse the sample value on a real install.
    'app_key' => 'change-me-the-installer-will-generate-this',
];
