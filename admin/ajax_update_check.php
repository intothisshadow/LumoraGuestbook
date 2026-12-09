<?php

declare(strict_types=1);

/**
 * AJAX endpoint: force a live GitHub Releases check and return the fresh
 * status as JSON. Read-only — any logged-in admin may call this, not just
 * the owner role required to actually perform an update.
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

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');

if (!AuthService::isLoggedIn()) {
    http_response_code(401);
    echo lgb_json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    echo lgb_json_encode(['success' => false, 'message' => 'Invalid request.']);
    exit;
}

echo lgb_json_encode(['success' => true, 'status' => UpdateService::check(true)]);
