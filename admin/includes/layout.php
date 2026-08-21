<?php

declare(strict_types=1);

/**
 * Shared admin page chrome (header/nav/footer). Deliberately not part of
 * the public theme system — the admin panel has its own fixed look
 * (admin/assets/admin.css), since CLAUDE.md's Theme Philosophy scopes
 * `template.html`/`style.css` reskinning to public-facing pages only.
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

use LumoraGuestbook\Services\AuthService;
use LumoraGuestbook\Services\EntryService;
use LumoraGuestbook\Services\GuestbookConfig;
use LumoraGuestbook\Services\InstallPingService;
use LumoraGuestbook\Services\UpdateService;

function admin_header(string $title, string $activeNav): void
{
    $admin = AuthService::currentAdmin();
    $pendingCount = EntryService::countPendingApproval();

    // Opt-in anonymous install ping (TODO.md LGB-032) — a cheap no-op on
    // every call unless the feature is enabled AND the ~monthly interval
    // has elapsed; see InstallPingService's class docblock. Wrapped
    // defensively even though the service already fails silently
    // internally, so a future change there can never turn into a broken
    // admin panel.
    try {
        InstallPingService::maybeSendPing();
    } catch (\Throwable) {
        // Never let this affect the admin page render.
    }

    // check() only does a live GitHub request when the cache is actually
    // stale (governed by the update_check_frequency setting) — gating the
    // call itself behind update_auto_check means a disabled setting keeps
    // every admin page load cache-only, never triggering a request no
    // matter how stale the cache gets. Enabled, this is the entire
    // "automatic" side of update checking: no cron, just an opportunistic
    // refresh on whichever admin page happens to load next.
    $updateStatus = GuestbookConfig::getBool('update_auto_check')
        ? UpdateService::check()
        : UpdateService::getCachedStatus();
    $updateAvailable = $updateStatus['update_available'];
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo h($title); ?> — Lumora Guestbook Admin</title>
<link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="lgba-shell">
    <nav class="lgba-nav">
        <div class="lgba-nav-brand">Lumora Guestbook</div>
        <ul>
            <li><a href="dashboard.php" class="<?php echo $activeNav === 'dashboard' ? 'lgba-active' : ''; ?>">Dashboard</a></li>
            <li><a href="entries.php" class="<?php echo $activeNav === 'entries' ? 'lgba-active' : ''; ?>">Entries<?php if ($pendingCount > 0): ?> <span class="lgba-badge"><?php echo $pendingCount; ?></span><?php endif; ?></a></li>
            <li><a href="settings.php" class="<?php echo $activeNav === 'settings' ? 'lgba-active' : ''; ?>">Settings</a></li>
            <li><a href="banned-ips.php" class="<?php echo $activeNav === 'banned-ips' ? 'lgba-active' : ''; ?>">Banned IPs</a></li>
            <li><a href="update.php" class="<?php echo $activeNav === 'update' ? 'lgba-active' : ''; ?>">Updates<?php if ($updateAvailable): ?> <span class="lgba-badge">1</span><?php endif; ?></a></li>
        </ul>
        <div class="lgba-nav-user">
            <a href="<?php echo h(lgb_base_url()); ?>" target="_blank" rel="noopener noreferrer" class="lgba-view-site">View Guestbook &#8599;</a>
            <?php if ($admin !== null): ?>
                <a href="account.php" class="<?php echo $activeNav === 'account' ? 'lgba-active' : ''; ?>"><?php echo h($admin['username']); ?></a>
                <a href="index.php?action=logout">Log out</a>
            <?php endif; ?>
        </div>
    </nav>
    <main class="lgba-main">
    <h1><?php echo h($title); ?></h1>
    <?php admin_installer_warning(); ?>
    <?php admin_reset_script_warning(); ?>
    <?php
}

/**
 * Shown on every admin page, not just a dashboard, so it can't be missed
 * by an admin who bookmarked straight to Entries or Settings after
 * installing. `install/` deletes itself via a confirmation click (see
 * install/index.php), so its continued presence here almost always means
 * that click was skipped, not a bug.
 */
function admin_installer_warning(): void
{
    if (!is_dir(LGB_INSTALL_DIR)) {
        return;
    }
    ?>
    <div class="lgba-alert lgba-alert-warning">
        The <code>install/</code> directory is still present on this server.
        Leaving it in place after a successful install (or upgrade) is a
        security risk — anyone who finds it could attempt to reinstall or
        reconfigure your guestbook.
        <a href="../install/">Go to the installer to remove it</a>.
    </div>
    <?php
}

/**
 * Same reasoning as admin_installer_warning() — reset-password.php
 * (LGB_ROOT, an unauthenticated emergency password reset, see that
 * file's own docblock) is meant to be deleted right after use, and
 * self-deletes when it can. This is the fallback for when it can't (file
 * ownership doesn't match the web server user — the reset page shows a
 * warning about that at the time) or an admin uploaded it and never
 * ended up needing it. Offers a one-click delete here rather than
 * telling the admin to go do it over FTP: unlike install/'s own
 * unauthenticated confirmation link, this one can safely require login,
 * since an admin account already exists by the time anyone sees this
 * page at all.
 */
function admin_reset_script_warning(): void
{
    if (!is_file(LGB_ROOT . '/reset-password.php')) {
        return;
    }
    ?>
    <div class="lgba-alert lgba-alert-warning">
        <code>reset-password.php</code> is still present in the guestbook
        root. It resets an admin password with no login required, so it's a
        security risk to leave in place once you're done with it.
        <a href="delete-reset-script.php?csrf_token=<?php echo h(lgb_csrf_token()); ?>">Delete it now</a>.
    </div>
    <?php
}

function admin_footer(): void
{
    ?>
    </main>
</div>
</body>
</html>
<?php
}

/**
 * @param list<string> $errors
 */
function admin_errors(array $errors): void
{
    if ($errors === []) {
        return;
    }
    ?>
    <div class="lgba-alert lgba-alert-error"><ul>
        <?php foreach ($errors as $error): ?>
            <li><?php echo h($error); ?></li>
        <?php endforeach; ?>
    </ul></div>
    <?php
}

function admin_notice(?string $notice): void
{
    if ($notice === null || $notice === '') {
        return;
    }
    ?>
    <div class="lgba-alert lgba-alert-success"><?php echo h($notice); ?></div>
    <?php
}
