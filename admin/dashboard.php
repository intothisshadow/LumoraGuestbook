<?php

declare(strict_types=1);

/**
 * Post-login landing page: at-a-glance stats (pending approvals, total
 * entries, installed version), the most recent entries, and quick links
 * into the pages that actually act on them. The install/-still-present
 * warning is already shown on every admin page via admin_header() — this
 * is simply the first page an admin lands on after logging in, so it's
 * also the first place they'll see it.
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
use LumoraGuestbook\Services\EntryService;
use LumoraGuestbook\Services\UpdateService;

AuthService::requireLogin('index.php');

$pendingCount = EntryService::countPendingApproval();
$recent = EntryService::listAll(1, 5);
$updateStatus = UpdateService::getCachedStatus();

admin_header('Dashboard', 'dashboard');
?>

<div class="lgba-stat-grid">
    <a href="entries.php?filter=pending" class="lgba-stat-card<?php echo $pendingCount > 0 ? ' lgba-stat-card-attention' : ''; ?>">
        <span class="lgba-stat-value"><?php echo $pendingCount; ?></span>
        <span class="lgba-stat-label">Pending Approval</span>
    </a>
    <a href="entries.php" class="lgba-stat-card">
        <span class="lgba-stat-value"><?php echo $recent['total']; ?></span>
        <span class="lgba-stat-label">Total Entries</span>
    </a>
    <a href="update.php" class="lgba-stat-card<?php echo $updateStatus['update_available'] ? ' lgba-stat-card-attention' : ''; ?>">
        <span class="lgba-stat-value">v<?php echo h(LGB_VERSION); ?></span>
        <span class="lgba-stat-label"><?php echo $updateStatus['update_available'] ? 'Update available' : 'Installed Version'; ?></span>
    </a>
</div>

<h2>Recent Entries</h2>

<?php if ($recent['entries'] === []): ?>
    <p>No entries yet.</p>
<?php else: ?>
    <div class="lgba-entries">
    <?php foreach ($recent['entries'] as $entry): ?>
        <article class="lgba-entry<?php echo (int) $entry['is_approved'] === 0 ? ' lgba-entry-pending' : ''; ?>">
            <header>
                <strong><?php echo h($entry['name']); ?></strong>
                <time><?php echo h($entry['created_at']); ?></time>
                <?php if ((int) $entry['is_approved'] === 0): ?><span class="lgba-tag lgba-tag-pending">Pending</span><?php endif; ?>
            </header>
            <p class="lgba-entry-message"><?php echo h(mb_strimwidth($entry['message'], 0, 160, '…')); ?></p>
        </article>
    <?php endforeach; ?>
    </div>
    <p><a href="entries.php">View all entries &rarr;</a></p>
<?php endif; ?>

<?php admin_footer(); ?>
