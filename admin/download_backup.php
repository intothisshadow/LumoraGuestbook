<?php

declare(strict_types=1);

/**
 * Sends a full backup ZIP to the browser; the folder itself is blocked from
 * direct access. Owner only, because a backup contains config.php and the
 * whole database, including password hashes.
 *
 * @package LumoraGuestbook
 * @subpackage Update
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.2.0
 */

require_once __DIR__ . '/../bootstrap.php';

use LumoraGuestbook\Services\AuthService;
use LumoraGuestbook\Services\UpdaterService;

$admin = AuthService::currentAdmin();

if ($admin === null) {
    lgb_redirect('index.php');
}

if ($admin['role'] !== 'owner') {
    http_response_code(403);
    echo 'Only the owner account can download backups.';
    exit;
}

if (!lgb_csrf_verify($_GET['csrf_token'] ?? null)) {
    http_response_code(403);
    echo 'Invalid or expired request.';
    exit;
}

$filename = lgb_input_string($_GET['file'] ?? null);
$path = UpdaterService::fullBackupPath($filename);

if ($path === null) {
    http_response_code(404);
    echo 'Backup not found.';
    exit;
}

header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . basename($path) . '"');
header('Content-Length: ' . (string) filesize($path));
header('X-Content-Type-Options: nosniff');

readfile($path);
