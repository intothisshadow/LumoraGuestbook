<?php

declare(strict_types=1);

/**
 * Deletes the emergency reset-password.php from the guestbook root. Unlike
 * that script, this page requires a login.
 *
 * @package LumoraGuestbook
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.2.0
 */

require_once __DIR__ . '/../bootstrap.php';

use LumoraGuestbook\Services\AuthService;

AuthService::requireLogin('index.php');

if (lgb_csrf_verify($_GET['csrf_token'] ?? null)) {
    $resetScriptPath = LGB_ROOT . '/reset-password.php';
    if (is_file($resetScriptPath)) {
        unlink($resetScriptPath);
    }
}

lgb_redirect('dashboard.php');
