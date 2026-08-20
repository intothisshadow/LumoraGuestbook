<?php

declare(strict_types=1);

/**
 * Sample configuration. The installer (install/index.php) writes the real
 * config/config.php from this template — copy it by hand only if you're
 * setting up without running the installer (e.g. for automated deploys).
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

    // Leave empty to auto-detect from the request (scheme + host + script
    // directory). Set explicitly only behind a reverse proxy/CDN where
    // auto-detection would guess wrong.
    'base_url' => '',

    'session_name' => 'LGB_SESSION',

    // Random per-install string mixed into CSRF tokens and any future
    // signed values. The installer generates this with random_bytes() —
    // never reuse the sample value below on a real install.
    'app_key' => 'change-me-the-installer-will-generate-this',
];
