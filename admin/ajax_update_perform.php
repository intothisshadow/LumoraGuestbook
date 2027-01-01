<?php

declare(strict_types=1);

/**
 * AJAX endpoint for updates and full backups. Owner only, because it rewrites
 * application files and the database.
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
use LumoraGuestbook\Services\UpdateService;
use LumoraGuestbook\Services\UpdaterService;

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

$admin = AuthService::currentAdmin();

if ($admin === null) {
    http_response_code(401);
    echo lgb_json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}

if ($admin['role'] !== 'owner') {
    http_response_code(403);
    echo lgb_json_encode(['success' => false, 'message' => 'Only the owner account can perform updates.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo lgb_json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$action = lgb_input_string($_POST['do'] ?? null);

try {
    switch ($action) {
        case 'begin':
            $status = UpdateService::getCachedStatus();
            if ($status['release'] === null) {
                throw new RuntimeException('No release information available. Check for updates first.');
            }
            UpdaterService::begin($status['release']);
            echo lgb_json_encode(['success' => true, 'message' => 'Update session started.']);
            break;

        case 'stage':
            $stage = lgb_input_string($_POST['stage'] ?? null);
            $result = UpdaterService::runStage($stage);
            $result['destructive'] = UpdaterService::isDestructiveStage($stage);
            echo lgb_json_encode($result);
            break;

        case 'rollback':
            $message = UpdaterService::rollback();
            echo lgb_json_encode(['success' => true, 'message' => $message]);
            break;

        case 'abort':
            UpdaterService::abort();
            echo lgb_json_encode(['success' => true, 'message' => 'Update session aborted.']);
            break;

        case 'redownload':
            $status = UpdateService::getCachedStatus();
            if ($status['release'] === null) {
                throw new RuntimeException('No release information available. Check for updates first.');
            }
            $result = UpdaterService::redownloadRelease($status['release']);
            echo lgb_json_encode(['success' => true] + $result);
            break;

        case 'full_backup':
            $result = UpdaterService::createFullBackup();
            echo lgb_json_encode(['success' => true] + $result);
            break;

        case 'delete_backup':
            $deleted = UpdaterService::deleteFullBackup(lgb_input_string($_POST['filename'] ?? null));
            echo lgb_json_encode(['success' => $deleted, 'message' => $deleted ? 'Backup deleted.' : 'Could not delete that backup.']);
            break;

        default:
            http_response_code(400);
            echo lgb_json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo lgb_json_encode(['success' => false, 'message' => $e->getMessage()]);
}
