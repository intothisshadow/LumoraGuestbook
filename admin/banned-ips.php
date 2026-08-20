<?php

declare(strict_types=1);

/**
 * Banned and whitelisted IP address management. Split out from
 * settings.php (LGB-020) so it has room for its own manual-entry forms
 * rather than just listing bans made via the entry moderation "Ban IP"
 * action.
 *
 * A whitelisted IP always overrides a ban for the same address — see
 * SpamService::isIpBanned() — so this page also lets an admin protect
 * their own IP (or any trusted address) from ever being blocked, even by
 * a future mistaken or automated ban.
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

require_once __DIR__ . '/../bootstrap.php';
require_once __DIR__ . '/includes/layout.php';

use LumoraGuestbook\Services\AuthService;
use LumoraGuestbook\Services\SpamService;

AuthService::requireLogin('index.php');

$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $form = (string) ($_POST['form'] ?? '');

        switch ($form) {
            case 'ban':
                $ip = trim((string) ($_POST['ip_address'] ?? ''));
                $reason = trim((string) ($_POST['reason'] ?? ''));
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    $errors[] = 'That does not look like a valid IP address.';
                } elseif (!SpamService::banIp($ip, $reason !== '' ? $reason : null)) {
                    $errors[] = "$ip is whitelisted and cannot be banned. Remove it from the whitelist first if you actually want to ban it.";
                } else {
                    $notice = "$ip banned.";
                }
                break;

            case 'unban':
                SpamService::unbanIp((int) ($_POST['ban_id'] ?? 0));
                $notice = 'IP address unbanned.';
                break;

            case 'whitelist':
                $ip = trim((string) ($_POST['ip_address'] ?? ''));
                $reason = trim((string) ($_POST['reason'] ?? ''));
                if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                    $errors[] = 'That does not look like a valid IP address.';
                } else {
                    SpamService::whitelistIp($ip, $reason !== '' ? $reason : null);
                    $notice = "$ip whitelisted" . (SpamService::isIpBanned($ip) ? '.' : ' (and unbanned, if it was previously banned).');
                }
                break;

            case 'unwhitelist':
                SpamService::unwhitelistIp((int) ($_POST['whitelist_id'] ?? 0));
                $notice = 'IP address removed from the whitelist.';
                break;

            default:
                $errors[] = 'Unknown action.';
        }
    }
}

$bans = SpamService::listBannedIps();
$whitelist = SpamService::listWhitelistedIps();

admin_header('Banned & Whitelisted IPs', 'banned-ips');
admin_errors($errors);
admin_notice($notice);
?>

<h2>Banned IP Addresses</h2>

<form method="post" class="lgba-inline-form">
    <?php echo lgb_csrf_field(); ?>
    <input type="hidden" name="form" value="ban">
    <input type="text" name="ip_address" placeholder="IP address" required>
    <input type="text" name="reason" placeholder="Reason (optional)">
    <button type="submit" class="lgba-button-danger">Ban</button>
</form>

<?php if ($bans === []): ?>
    <p>No IP addresses are banned.</p>
<?php else: ?>
    <div class="lgba-table-scroll">
    <table class="lgba-table">
        <thead><tr><th>IP Address</th><th>Reason</th><th>Banned</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($bans as $ban): ?>
            <tr>
                <td><?php echo h($ban['ip_address']); ?></td>
                <td><?php echo h($ban['reason'] ?? ''); ?></td>
                <td><?php echo h($ban['created_at']); ?></td>
                <td>
                    <form method="post" onsubmit="return confirm('Unban this IP address?');">
                        <?php echo lgb_csrf_field(); ?>
                        <input type="hidden" name="form" value="unban">
                        <input type="hidden" name="ban_id" value="<?php echo (int) $ban['id']; ?>">
                        <button type="submit" class="lgba-button-danger">Unban</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<h2>Whitelisted IP Addresses</h2>
<p class="lgba-hint">A whitelisted IP can never be banned or blocked by spam checks, even automatically — useful for your own address or a trusted network.</p>

<form method="post" class="lgba-inline-form">
    <?php echo lgb_csrf_field(); ?>
    <input type="hidden" name="form" value="whitelist">
    <input type="text" name="ip_address" placeholder="IP address" required>
    <input type="text" name="reason" placeholder="Reason (optional)">
    <button type="submit">Whitelist</button>
</form>

<?php if ($whitelist === []): ?>
    <p>No IP addresses are whitelisted.</p>
<?php else: ?>
    <div class="lgba-table-scroll">
    <table class="lgba-table">
        <thead><tr><th>IP Address</th><th>Reason</th><th>Added</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($whitelist as $entry): ?>
            <tr>
                <td><?php echo h($entry['ip_address']); ?></td>
                <td><?php echo h($entry['reason'] ?? ''); ?></td>
                <td><?php echo h($entry['created_at']); ?></td>
                <td>
                    <form method="post" onsubmit="return confirm('Remove this IP address from the whitelist?');">
                        <?php echo lgb_csrf_field(); ?>
                        <input type="hidden" name="form" value="unwhitelist">
                        <input type="hidden" name="whitelist_id" value="<?php echo (int) $entry['id']; ?>">
                        <button type="submit" class="lgba-button-danger">Remove</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<?php admin_footer(); ?>
