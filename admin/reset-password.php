<?php

declare(strict_types=1);

/**
 * Password reset landing page, reached via the link emailed by
 * AuthService::requestPasswordReset(). Shows a generic "link no longer
 * valid" message for a missing, expired, or already-used token rather than
 * distinguishing which — same enumeration-avoidance principle as the
 * request step.
 *
 * @package LumoraGuestbook
 * @subpackage Admin
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

use LumoraGuestbook\Services\AuthService;

if (AuthService::isLoggedIn()) {
    lgb_redirect('dashboard.php');
}

$token = (string) ($_GET['token'] ?? $_POST['token'] ?? '');
$errors = [];
$success = false;

if ($token === '' || !AuthService::isValidResetToken($token)) {
    $linkValid = false;
} else {
    $linkValid = true;

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
            $errors[] = 'Your session expired. Please try again.';
        } else {
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $newPasswordConfirm = (string) ($_POST['new_password_confirm'] ?? '');

            if (strlen($newPassword) < 8) {
                $errors[] = 'New password must be at least 8 characters.';
            } elseif ($newPassword !== $newPasswordConfirm) {
                $errors[] = 'New password confirmation does not match.';
            } elseif (!AuthService::resetPassword($token, $newPassword)) {
                $linkValid = false;
            } else {
                $success = true;
            }
        }
    }
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Reset Password — Lumora Guestbook</title>
<link rel="stylesheet" href="assets/admin.css">
</head>
<body class="lgba-login-body">
<div class="lgba-login-box">
    <h1>Lumora Guestbook</h1>
    <?php if (!$linkValid): ?>
        <div class="lgba-alert lgba-alert-error">This link is no longer valid. Please request a new one.</div>
        <p><a href="forgot-password.php">Request a new reset link</a></p>
    <?php elseif ($success): ?>
        <div class="lgba-alert lgba-alert-success">Your password has been changed.</div>
        <p><a href="index.php">Log in</a></p>
    <?php else: ?>
        <?php admin_errors($errors); ?>
        <form method="post">
            <?php echo lgb_csrf_field(); ?>
            <input type="hidden" name="token" value="<?php echo h($token); ?>">
            <label>New password <input type="password" name="new_password" required minlength="8" autofocus></label>
            <label>Confirm new password <input type="password" name="new_password_confirm" required minlength="8"></label>
            <button type="submit">Reset Password</button>
        </form>
    <?php endif; ?>
</div>
</body>
</html>
