<?php

declare(strict_types=1);

/**
 * AJAX endpoint: manual ZIP upload update path. Validates and stages the
 * uploaded archive, then the client drives the same stage sequence
 * ajax_update_perform.php uses for a GitHub-sourced update — everything
 * from the download stage onward is identical code either way.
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

if (!isset($_FILES['archive'])) {
    http_response_code(400);
    echo lgb_json_encode(['success' => false, 'message' => 'No file was uploaded.']);
    exit;
}

try {
    /** @var array{tmp_name: string, name: string, error: int, size: int} $file */
    $file = $_FILES['archive'];
    UpdaterService::beginFromUpload($file);
    echo lgb_json_encode(['success' => true, 'message' => 'Archive accepted.']);
} catch (\Throwable $e) {
    http_response_code(500);
    echo lgb_json_encode(['success' => false, 'message' => $e->getMessage()]);
}
