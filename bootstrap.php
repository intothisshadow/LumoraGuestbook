<?php

declare(strict_types=1);

/**
 * Application bootstrap. Loaded by every public entry point (index.php,
 * admin/*.php) before anything else. Not loaded by install/index.php,
 * which runs before a config.php exists.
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

require_once __DIR__ . '/core-paths.php';
require_once __DIR__ . '/include/functions.php';

// Registered first, so a failure anywhere below is logged and the visitor
// sees a generic message instead of a stack trace or file path.
set_exception_handler(static function (\Throwable $exception): void {
    $details = '';
    $current = $exception;
    while ($current !== null) {
        $details .= sprintf(
            "%s: %s in %s:%d\n%s\n",
            get_class($current),
            $current->getMessage(),
            $current->getFile(),
            $current->getLine(),
            $current->getTraceAsString()
        );
        $current = $current->getPrevious();
    }

    lgb_log_error("Uncaught exception:\n" . $details);

    if (!headers_sent()) {
        http_response_code(500);
    }

    echo 'Something went wrong. Please try again later.';
});

// Returning true stops PHP from also printing the error into the response.
set_error_handler(static function (int $severity, string $message, string $file = '', int $line = 0): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }

    lgb_log_error("PHP error ($severity): $message in $file:$line");

    return true;
});

// Fatal errors bypass set_error_handler(); only a shutdown function sees them.
register_shutdown_function(static function (): void {
    $error = error_get_last();

    if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        return;
    }

    lgb_log_error("Fatal error: {$error['message']} in {$error['file']}:{$error['line']}");

    if (!headers_sent()) {
        http_response_code(500);
        echo 'Something went wrong. Please try again later.';
    }
});

spl_autoload_register(static function (string $class): void {
    $prefix = 'LumoraGuestbook\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = substr($class, strlen($prefix));
    $path = LGB_INCLUDE_DIR . '/' . str_replace('\\', '/', match (true) {
        str_starts_with($relative, 'Db\\') => 'db/' . substr($relative, 3),
        str_starts_with($relative, 'Services\\') => 'services/' . substr($relative, 9),
        default => $relative,
    }) . '.php';

    if (is_file($path)) {
        require_once $path;
    }
});

if (!is_file(LGB_CONFIG_FILE)) {
    http_response_code(503);
    echo 'Lumora Guestbook is not installed yet. Run install/index.php to get started.';
    exit;
}

/** @var array{installed: bool, db: array{host: string, port: int, database: string, username: string, password: string, charset: string}, base_url: string, session_name: string, app_key: string} $lgbConfigFile */
$lgbConfigFile = require LGB_CONFIG_FILE;

if (empty($lgbConfigFile['installed'])) {
    http_response_code(503);
    echo 'Lumora Guestbook is not installed yet. Run install/index.php to get started.';
    exit;
}

// Random per-install secret; gives the "remember me" cookie a unique name.
define('LGB_APP_KEY', $lgbConfigFile['app_key']);

\LumoraGuestbook\Db\GuestbookDB::configure($lgbConfigFile['db']);

// On shared hosting, the default session directory may be readable by others.
if (is_dir(LGB_SESSIONS_DIR)) {
    session_save_path(LGB_SESSIONS_DIR);
}

session_name($lgbConfigFile['session_name']);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => lgb_cookie_path(),
    'secure' => lgb_is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

\LumoraGuestbook\Services\GuestbookConfig::load();

// Must run before any page's require-login check.
if (!\LumoraGuestbook\Services\AuthService::isLoggedIn()) {
    \LumoraGuestbook\Services\AuthService::checkRememberCookie();
}
