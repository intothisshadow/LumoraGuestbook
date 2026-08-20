<?php

declare(strict_types=1);

/**
 * Password reset request form. Deliberately shows the same generic
 * confirmation whether or not the submitted username/email matched an
 * admin account — see AuthService::requestPasswordReset() for why.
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

$errors = [];
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $usernameOrEmail = trim((string) ($_POST['username_or_email'] ?? ''));

        if ($usernameOrEmail === '') {
            $errors[] = 'Enter your username or email address.';
        } else {
            AuthService::requestPasswordReset($usernameOrEmail);
            $submitted = true;
        }
    }
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Forgot Password — Lumora Guestbook</title>
<link rel="stylesheet" href="assets/admin.css">
</head>
<body class="lgba-login-body">
<div class="lgba-login-box">
    <h1>Lumora Guestbook</h1>
    <?php admin_errors($errors); ?>
    <?php if ($submitted): ?>
        <div class="lgba-alert lgba-alert-success">If that account exists, a password reset email has been sent.</div>
        <p><a href="index.php">Back to login</a></p>
    <?php else: ?>
        <form method="post">
            <?php echo lgb_csrf_field(); ?>
            <label>Username or email <input type="text" name="username_or_email" required autofocus></label>
            <button type="submit">Send Reset Link</button>
        </form>
        <p><a href="index.php">Back to login</a></p>
    <?php endif; ?>
</div>
</body>
</html>
