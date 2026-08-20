<?php

declare(strict_types=1);

/**
 * Central filesystem/URL path constants. Every other file resolves paths
 * through these constants rather than relative includes, so the app can be
 * installed at any depth (root domain, subdirectory, or as a future
 * embedded plugin) without path assumptions breaking.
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

if (!defined('LGB_ROOT')) {
    define('LGB_ROOT', __DIR__);
}

if (!defined('LGB_CONFIG_DIR')) {
    define('LGB_CONFIG_DIR', LGB_ROOT . '/config');
}

if (!defined('LGB_CONFIG_FILE')) {
    define('LGB_CONFIG_FILE', LGB_CONFIG_DIR . '/config.php');
}

if (!defined('LGB_INCLUDE_DIR')) {
    define('LGB_INCLUDE_DIR', LGB_ROOT . '/include');
}

if (!defined('LGB_ADMIN_DIR')) {
    define('LGB_ADMIN_DIR', LGB_ROOT . '/admin');
}

if (!defined('LGB_INSTALL_DIR')) {
    define('LGB_INSTALL_DIR', LGB_ROOT . '/install');
}

if (!defined('LGB_THEMES_DIR')) {
    define('LGB_THEMES_DIR', LGB_ROOT . '/themes');
}

if (!defined('LGB_STORAGE_DIR')) {
    define('LGB_STORAGE_DIR', LGB_ROOT . '/storage');
}

if (!defined('LGB_SESSIONS_DIR')) {
    define('LGB_SESSIONS_DIR', LGB_STORAGE_DIR . '/sessions');
}

if (!defined('LGB_LOGS_DIR')) {
    define('LGB_LOGS_DIR', LGB_STORAGE_DIR . '/logs');
}

if (!defined('LGB_UPDATES_DIR')) {
    define('LGB_UPDATES_DIR', LGB_STORAGE_DIR . '/updates');
}

if (!defined('LGB_VERSION')) {
    /** @var array{version: string} $lgbVersionFile */
    $lgbVersionFile = require LGB_ROOT . '/version.php';
    define('LGB_VERSION', $lgbVersionFile['version']);
    unset($lgbVersionFile);
}

/**
 * Whether config/config.php exists and completed a successful install —
 * usable standalone before bootstrap.php (which requires a config file to
 * already exist) has run, so a public entry point can redirect to the
 * installer instead of failing.
 */
if (!function_exists('lgb_is_installed')) {
    function lgb_is_installed(): bool
    {
        if (!is_file(LGB_CONFIG_FILE)) {
            return false;
        }

        /** @var array{installed?: bool} $config */
        $config = require LGB_CONFIG_FILE;

        return !empty($config['installed']);
    }
}

/**
 * Base URL is derived at request time (protocol + host + install
 * subdirectory) rather than hardcoded, so the same codebase works whether
 * it's installed at the domain root or in a subdirectory. Config can still
 * override it explicitly for reverse-proxy/CDN setups.
 */
if (!function_exists('lgb_detect_base_url')) {
    function lgb_detect_base_url(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

        // dirname(SCRIPT_NAME) alone is only correct for a request to
        // LGB_ROOT/index.php. A request to admin/*.php or install/index.php
        // sits one directory level below the actual application root, so
        // using it as-is silently treated "admin/" (or "install/") as the
        // base URL for anything computed from those pages — the "View
        // Guestbook" admin nav link and reply-notification emails built
        // from admin/entries.php, for two real examples. Correct for this
        // by measuring how many directory levels the running script sits
        // below LGB_ROOT on disk and stripping that many segments off the
        // request path, so the result is the actual site root regardless
        // of which entry point made the call.
        $scriptRealDir = realpath(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $appRealRoot = realpath(LGB_ROOT);

        if ($scriptRealDir !== false && $appRealRoot !== false && str_starts_with($scriptRealDir, $appRealRoot)) {
            $relative = trim(substr($scriptRealDir, strlen($appRealRoot)), '/');
            $depth = $relative === '' ? 0 : substr_count($relative, '/') + 1;

            for ($i = 0; $i < $depth; $i++) {
                $scriptDir = rtrim((string) dirname($scriptDir), '/');
            }
        }

        return $scheme . '://' . $host . $scriptDir . '/';
    }
}
