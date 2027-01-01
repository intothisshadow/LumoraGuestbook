<?php

declare(strict_types=1);

/**
 * Entry moderation: approve, delete, reply, and ban-by-IP.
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
use LumoraGuestbook\Services\EntryService;
use LumoraGuestbook\Services\GuestbookConfig;
use LumoraGuestbook\Services\SpamService;

AuthService::requireLogin('index.php');

$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $entryId = (int) lgb_input_string($_POST['entry_id'] ?? null);
        $do = lgb_input_string($_POST['do'] ?? null);
        $entry = EntryService::find($entryId);

        if ($entry === null) {
            $errors[] = 'That entry no longer exists.';
        } else {
            switch ($do) {
                case 'approve':
                    EntryService::approve($entryId);
                    $notice = 'Entry approved.';
                    break;

                case 'delete':
                    EntryService::delete($entryId);
                    $notice = 'Entry deleted.';
                    break;

                case 'reply':
                    $reply = trim(lgb_input_string($_POST['reply'] ?? null));
                    if ($reply === '') {
                        $errors[] = 'Reply cannot be empty.';
                    } else {
                        EntryService::reply($entryId, $reply);
                        $notice = 'Reply posted.';

                        if (GuestbookConfig::getBool('notify_visitor_on_reply') && !empty($entry['email'])) {
                            $siteTitle = GuestbookConfig::get('site_title', 'Lumora Guestbook');
                            $mailSent = lgb_send_mail(
                                $entry['email'],
                                "You have a reply on $siteTitle",
                                "Hi {$entry['name']},\n\n$siteTitle replied to your guestbook entry:\n\n$reply\n\nView it: " . lgb_base_url()
                            );

                            if (!$mailSent) {
                                lgb_log_error("Reply notification to {$entry['email']} for entry #$entryId failed (mail() returned false).");
                            }
                        }
                    }
                    break;

                case 'ban':
                    $ip = lgb_ip_from_binary($entry['ip_address']);
                    if ($ip === null) {
                        $errors[] = 'No IP address is recorded for this entry.';
                    } elseif (!SpamService::banIp($ip, 'Banned from entry #' . $entryId)) {
                        $errors[] = "$ip is whitelisted and cannot be banned. Remove it from the whitelist first if you actually want to ban it.";
                    } else {
                        if (($_POST['also_delete'] ?? '') === '1') {
                            EntryService::delete($entryId);
                        }
                        $notice = "IP address $ip banned.";
                    }
                    break;

                default:
                    $errors[] = 'Unknown action.';
            }
        }
    }
}

$filter = lgb_input_string($_GET['filter'] ?? null) ?: 'all';
$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$perPage = 20;

$paginated = match ($filter) {
    'pending' => EntryService::listPendingApproval($page, $perPage),
    'approved' => EntryService::listApproved($page, $perPage),
    default => EntryService::listAll($page, $perPage),
};

admin_header('Entries', 'entries');
admin_errors($errors);
admin_notice($notice);
?>

<div class="lgba-filter-tabs">
    <a href="?filter=all" class="<?php echo $filter === 'all' ? 'lgba-active' : ''; ?>">All</a>
    <a href="?filter=pending" class="<?php echo $filter === 'pending' ? 'lgba-active' : ''; ?>">Pending Approval</a>
    <a href="?filter=approved" class="<?php echo $filter === 'approved' ? 'lgba-active' : ''; ?>">Approved</a>
</div>

<?php if ($paginated['entries'] === []): ?>
    <p>No entries here.</p>
<?php endif; ?>

<div class="lgba-entries">
<?php foreach ($paginated['entries'] as $entry): ?>
    <?php $ip = lgb_ip_from_binary($entry['ip_address']); ?>
    <article class="lgba-entry<?php echo (int) $entry['is_approved'] === 0 ? ' lgba-entry-pending' : ''; ?>">
        <header>
            <strong><?php echo h($entry['name']); ?></strong>
            <?php if (!empty($entry['email'])): ?><span class="lgba-meta"><?php echo h($entry['email']); ?></span><?php endif; ?>
            <?php if (!empty($entry['website'])): ?><span class="lgba-meta"><?php echo h($entry['website']); ?></span><?php endif; ?>
            <span class="lgba-meta"><?php echo h($ip ?? 'unknown IP'); ?></span>
            <time><?php echo h($entry['created_at']); ?></time>
            <?php if ((int) $entry['is_private'] === 1): ?><span class="lgba-tag">Private</span><?php endif; ?>
            <?php if ((int) $entry['is_approved'] === 0): ?><span class="lgba-tag lgba-tag-pending">Pending</span><?php endif; ?>
        </header>

        <p class="lgba-entry-message"><?php echo nl2br(h($entry['message']), false); ?></p>

        <?php if (!empty($entry['reply'])): ?>
            <div class="lgba-entry-reply"><strong>Reply:</strong> <?php echo nl2br(h($entry['reply']), false); ?></div>
        <?php endif; ?>

        <div class="lgba-entry-actions">
            <?php if ((int) $entry['is_approved'] === 0): ?>
                <form method="post">
                    <?php echo lgb_csrf_field(); ?>
                    <input type="hidden" name="entry_id" value="<?php echo (int) $entry['id']; ?>">
                    <input type="hidden" name="do" value="approve">
                    <button type="submit">Approve</button>
                </form>
            <?php endif; ?>

            <details>
                <summary>Reply</summary>
                <form method="post" class="lgba-reply-form">
                    <?php echo lgb_csrf_field(); ?>
                    <input type="hidden" name="entry_id" value="<?php echo (int) $entry['id']; ?>">
                    <input type="hidden" name="do" value="reply">
                    <textarea name="reply" required><?php echo h($entry['reply'] ?? ''); ?></textarea>
                    <button type="submit">Post Reply</button>
                </form>
            </details>

            <?php if ($ip !== null): ?>
                <form method="post" onsubmit="return confirm('Ban <?php echo h($ip); ?> from posting?');">
                    <?php echo lgb_csrf_field(); ?>
                    <input type="hidden" name="entry_id" value="<?php echo (int) $entry['id']; ?>">
                    <input type="hidden" name="do" value="ban">
                    <label><input type="checkbox" name="also_delete" value="1"> also delete</label>
                    <button type="submit" class="lgba-button-danger">Ban IP</button>
                </form>
            <?php endif; ?>

            <form method="post" onsubmit="return confirm('Delete this entry permanently?');">
                <?php echo lgb_csrf_field(); ?>
                <input type="hidden" name="entry_id" value="<?php echo (int) $entry['id']; ?>">
                <input type="hidden" name="do" value="delete">
                <button type="submit" class="lgba-button-danger">Delete</button>
            </form>
        </div>
    </article>
<?php endforeach; ?>
</div>

<?php if ($paginated['pages'] > 1): ?>
    <nav class="lgba-pagination">
        <?php for ($i = 1; $i <= $paginated['pages']; $i++): ?>
            <a href="?filter=<?php echo h($filter); ?>&page=<?php echo $i; ?>" class="<?php echo $i === $paginated['page'] ? 'lgba-active' : ''; ?>"><?php echo $i; ?></a>
        <?php endfor; ?>
    </nav>
<?php endif; ?>

<?php admin_footer(); ?>
