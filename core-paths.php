<?php

declare(strict_types=1);

/**
 * Central path constants and base URL detection, so the app can be installed
 * at any depth.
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
    /** @var array{version: string, min_php: string} $lgbVersionFile */
    $lgbVersionFile = require LGB_ROOT . '/version.php';
    define('LGB_VERSION', $lgbVersionFile['version']);
    define('LGB_MIN_PHP', $lgbVersionFile['min_php']);
    unset($lgbVersionFile);
}

/**
 * Usable before bootstrap.php, which needs a config file to exist.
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
 * The install's base URL, derived from the current request. Ignores the
 * configured override; see lgb_base_url() for that.
 */
if (!function_exists('lgb_detect_base_url')) {
    function lgb_detect_base_url(): string
    {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        $scheme = $https ? 'https' : 'http';
        $host = lgb_request_host();
        $scriptDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');

        // Scripts in admin/ and install/ sit below the site root, so strip as
        // many path segments as the script is levels below LGB_ROOT on disk.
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
