<?php

declare(strict_types=1);

/**
 * AJAX endpoint driving the update pipeline: start a session, run one
 * named stage, roll back, or abort. Requires the "owner" admin role, not
 * just any logged-in admin — this is the endpoint that actually rewrites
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

$admin = AuthService::currentAdmin();

if ($admin === null) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}

if ($admin['role'] !== 'owner') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Only the owner account can perform updates.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

$action = (string) ($_POST['do'] ?? '');

try {
    switch ($action) {
        case 'begin':
            $status = UpdateService::getCachedStatus();
            if ($status['release'] === null) {
                throw new RuntimeException('No release information available. Check for updates first.');
            }
            UpdaterService::begin($status['release']);
            echo json_encode(['success' => true, 'message' => 'Update session started.']);
            break;

        case 'stage':
            $stage = (string) ($_POST['stage'] ?? '');
            $result = UpdaterService::runStage($stage);
            $result['destructive'] = UpdaterService::isDestructiveStage($stage);
            echo json_encode($result);
            break;

        case 'rollback':
            $message = UpdaterService::rollback();
            echo json_encode(['success' => true, 'message' => $message]);
            break;

        case 'abort':
            UpdaterService::abort();
            echo json_encode(['success' => true, 'message' => 'Update session aborted.']);
            break;

        case 'redownload':
            $status = UpdateService::getCachedStatus();
            if ($status['release'] === null) {
                throw new RuntimeException('No release information available. Check for updates first.');
            }
            $result = UpdaterService::redownloadRelease($status['release']);
            echo json_encode(['success' => true] + $result);
            break;

        case 'full_backup':
            $result = UpdaterService::createFullBackup();
            echo json_encode(['success' => true] + $result);
            break;

        case 'delete_backup':
            $deleted = UpdaterService::deleteFullBackup((string) ($_POST['filename'] ?? ''));
            echo json_encode(['success' => $deleted, 'message' => $deleted ? 'Backup deleted.' : 'Could not delete that backup.']);
            break;

        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
