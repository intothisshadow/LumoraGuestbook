<?php

declare(strict_types=1);

/**
 * My Account — logged-in-admin self-service: update your own email address,
 * change your own password (current password required to confirm). Also the
 * page a pre-email-column admin uses to backfill an email so the password
 * reset flow (admin/forgot-password.php) has somewhere to send a link.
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

AuthService::requireLogin('index.php');

$currentAdmin = AuthService::currentAdmin();
$account = AuthService::findById($currentAdmin['id']);

if ($account === null) {
    // The session refers to an admin row that no longer exists (e.g.
    // deleted by another admin mid-session) — logging out is the only
    // sane response.
    AuthService::logout();
    lgb_redirect('index.php');
}

$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $formAction = (string) ($_POST['form_action'] ?? '');

        if ($formAction === 'email') {
            $email = trim((string) ($_POST['email'] ?? ''));

            if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                $errors[] = 'Please enter a valid email address.';
            } else {
                AuthService::updateEmail($account['id'], $email);
                $account['email'] = $email;
                $notice = 'Email address updated.';
            }
        } elseif ($formAction === 'password') {
            $currentPassword = (string) ($_POST['current_password'] ?? '');
            $newPassword = (string) ($_POST['new_password'] ?? '');
            $newPasswordConfirm = (string) ($_POST['new_password_confirm'] ?? '');

            if (!AuthService::verifyPassword($account['id'], $currentPassword)) {
                $errors[] = 'Current password is incorrect.';
            } elseif (strlen($newPassword) < 8) {
                $errors[] = 'New password must be at least 8 characters.';
            } elseif ($newPassword !== $newPasswordConfirm) {
                $errors[] = 'New password confirmation does not match.';
            } else {
                AuthService::updatePassword($account['id'], $newPassword);
                $notice = 'Password changed.';
            }
        }
    }
}

admin_header('My Account', 'account');
admin_errors($errors);
admin_notice($notice);
?>

<section class="lgba-account-section">
    <h2>Account</h2>
    <p class="lgba-hint">Username: <strong><?php echo h($account['username']); ?></strong> &middot; Role: <strong><?php echo h($account['role']); ?></strong></p>

    <form method="post" class="lgba-account-form">
        <?php echo lgb_csrf_field(); ?>
        <input type="hidden" name="form_action" value="email">
        <label>Email address <input type="email" name="email" value="<?php echo h($account['email'] ?? ''); ?>" required></label>
        <p class="lgba-hint">Used for password reset links — keep this current.</p>
        <button type="submit">Update Email</button>
    </form>
</section>

<section class="lgba-account-section">
    <h2>Change Password</h2>
    <form method="post" class="lgba-account-form">
        <?php echo lgb_csrf_field(); ?>
        <input type="hidden" name="form_action" value="password">
        <label>Current password <input type="password" name="current_password" required></label>
        <label>New password <input type="password" name="new_password" required minlength="8"></label>
        <label>Confirm new password <input type="password" name="new_password_confirm" required minlength="8"></label>
        <button type="submit">Change Password</button>
    </form>
</section>

<?php admin_footer(); ?>
