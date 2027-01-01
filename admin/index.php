<?php

declare(strict_types=1);

/**
 * Admin login/logout.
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

$action = $_GET['action'] ?? '';

if ($action === 'logout') {
    AuthService::logout();
    lgb_redirect('index.php');
}

if (AuthService::isLoggedIn()) {
    lgb_redirect('dashboard.php');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $username = trim(lgb_input_string($_POST['username'] ?? null));
        $password = lgb_input_string($_POST['password'] ?? null);
        $remember = isset($_POST['remember']);

        if (AuthService::isRateLimited(lgb_client_ip())) {
            $errors[] = 'Too many failed login attempts from this address. Please try again in a few minutes.';
        } elseif (AuthService::attemptLogin($username, $password)) {
            $admin = AuthService::currentAdmin();
            if ($remember && $admin !== null) {
                $token = AuthService::createRememberToken($admin['id']);
                AuthService::setRememberCookie($token['selector'], $token['validator']);
            }

            lgb_redirect('dashboard.php');
        } else {
            $errors[] = 'Incorrect username or password.';
        }
    }
}

?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login — Lumora Guestbook</title>
<link rel="stylesheet" href="assets/admin.css">
</head>
<body class="lgba-login-body">
<div class="lgba-login-box">
    <h1>Lumora Guestbook</h1>
    <?php admin_errors($errors); ?>
    <form method="post">
        <?php echo lgb_csrf_field(); ?>
        <label>Username <input type="text" name="username" required autofocus></label>
        <label>Password <input type="password" name="password" required></label>
        <label class="lgba-checkbox"><input type="checkbox" name="remember"> Remember me</label>
        <button type="submit">Log In</button>
    </form>
    <p class="lgba-login-links"><a href="forgot-password.php">Forgot password?</a></p>
</div>
</body>
</html>
