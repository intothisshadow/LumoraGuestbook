<?php

declare(strict_types=1);

/**
 * Emergency admin password reset. Open this file directly in a browser —
 * no login required — when an admin password is lost and there's no
 * working way to reach it through the normal "Forgot password?" flow
 * (admin/forgot-password.php), e.g. outbound mail isn't configured on
 * this host.
 *
 * Trust model: identical to install/index.php. Reaching this file at all
 * already means whoever is doing so has filesystem access next to
 * config/config.php (FTP/file manager) — that IS the authentication here,
 * the same way running the installer is. There is no separate identity
 * check to perform beyond picking which existing admin account to reset.
 * The IP lockout below (shared with AuthService::isRateLimited(), the
 * same one the login form uses) only slows down someone probing this
 * file's URL who does NOT have that access.
 *
 * Deletes itself after a successful reset, the same way install/index.php
 * deletes install/ after a successful install, so it doesn't sit on the
 * server afterward as a standing, unauthenticated way to overwrite an
 * admin password.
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

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/admin/includes/layout.php';

use LumoraGuestbook\Services\AuthService;

$ip = lgb_client_ip();
$usernames = AuthService::listAdminUsernames();
$errors = [];
$success = false;
$username = '';

if ($usernames === []) {
    $errors[] = 'No admin accounts exist yet. Run install/index.php to get started.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } elseif (AuthService::isRateLimited($ip)) {
        $errors[] = 'Too many attempts from this address. Please try again later.';
    } else {
        $username = (string) ($_POST['username'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $newPasswordConfirm = (string) ($_POST['new_password_confirm'] ?? '');

        if (!in_array($username, $usernames, true)) {
            AuthService::recordFailedLoginAttempt($ip);
            $errors[] = 'Choose one of the listed admin accounts.';
        } elseif (strlen($newPassword) < 8) {
            AuthService::recordFailedLoginAttempt($ip);
            $errors[] = 'New password must be at least 8 characters.';
        } elseif ($newPassword !== $newPasswordConfirm) {
            AuthService::recordFailedLoginAttempt($ip);
            $errors[] = 'New password confirmation does not match.';
        } elseif (!AuthService::resetPasswordForUsername($username, $newPassword)) {
            AuthService::recordFailedLoginAttempt($ip);
            $errors[] = 'Could not reset that account. Please try again.';
        } else {
            AuthService::clearFailedLoginAttempts($ip);
            $success = true;
        }
    }
}

$selfDeleted = null;
if ($success) {
    $selfDeleted = @unlink(__FILE__);
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Emergency Password Reset — Lumora Guestbook</title>
<link rel="stylesheet" href="admin/assets/admin.css">
</head>
<body class="lgba-login-body">
<div class="lgba-login-box">
    <h1>Lumora Guestbook</h1>
    <div class="lgba-alert lgba-alert-error">
        <strong>Security notice:</strong> this page resets an admin password with
        no login required — the same trust model as <code>install/index.php</code>.
        Reaching this file at all already means you have full server (FTP/file
        manager) access. <strong>Delete this file as soon as you're done.</strong>
    </div>
    <?php if ($success): ?>
        <div class="lgba-alert lgba-alert-success">Password for <strong><?php echo h($username); ?></strong> has been reset.</div>
        <?php if ($selfDeleted): ?>
            <div class="lgba-alert lgba-alert-success"><strong>reset-password.php has been automatically deleted</strong> from your server.</div>
        <?php else: ?>
            <div class="lgba-alert lgba-alert-error"><strong>Could not auto-delete reset-password.php</strong> — please delete it from your server manually right now.</div>
        <?php endif; ?>
        <p><a href="admin/index.php">Log in with the new password.</a></p>
    <?php else: ?>
        <?php admin_errors($errors); ?>
        <?php if ($usernames !== []): ?>
        <form method="post">
            <?php echo lgb_csrf_field(); ?>
            <label>Admin account
                <select name="username" required autofocus>
                    <?php foreach ($usernames as $existingUsername): ?>
                        <option value="<?php echo h($existingUsername); ?>"><?php echo h($existingUsername); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>New password <input type="password" name="new_password" required minlength="8"></label>
            <label>Confirm new password <input type="password" name="new_password_confirm" required minlength="8"></label>
            <button type="submit">Reset Password</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</div>
</body>
</html>
