<?php

declare(strict_types=1);

/**
 * Admin update page: shows the current version and latest known GitHub
 * release, lets the owner check for updates, configure the source
 * repository, and run an update via GitHub or a manually uploaded ZIP.
 * The actual staged pipeline is driven client-side (assets/update.js)
 * against the AJAX endpoints — this page only renders the shell and
 * initial state.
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
require_once __DIR__ . '/includes/layout.php';

use LumoraGuestbook\Services\AuthService;
use LumoraGuestbook\Services\GuestbookConfig;
use LumoraGuestbook\Services\UpdateService;
use LumoraGuestbook\Services\UpdaterService;

AuthService::requireLogin('index.php');

$admin = AuthService::currentAdmin();
$isOwner = $admin !== null && $admin['role'] === 'owner';

$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form'] ?? '') === 'update_settings') {
    if (!$isOwner) {
        $errors[] = 'Only the owner account can change update settings.';
    } elseif (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $repo = trim((string) ($_POST['update_github_repo'] ?? ''));
        $channel = ($_POST['update_channel'] ?? 'stable') === 'prerelease' ? 'prerelease' : 'stable';
        $frequency = in_array($_POST['update_check_frequency'] ?? '', ['daily', 'weekly', 'manual'], true)
            ? $_POST['update_check_frequency']
            : 'daily';
        $token = trim((string) ($_POST['update_github_token'] ?? ''));
        $autoCheck = isset($_POST['update_auto_check']) ? '1' : '0';

        if (!preg_match('#^[\w.\-]+/[\w.\-]+$#', $repo)) {
            $errors[] = 'Repository must be in the form owner/repo.';
        } else {
            $settingsToSave = [
                'update_github_repo' => $repo,
                'update_channel' => $channel,
                'update_check_frequency' => $frequency,
                'update_auto_check' => $autoCheck,
            ];

            // The token field is never re-rendered with its actual value
            // (see below) — an empty submission means "leave it as is",
            // not "clear it". Clearing requires the explicit checkbox.
            if ($token !== '') {
                $settingsToSave['update_github_token'] = $token;
            } elseif (($_POST['update_github_token_clear'] ?? '') === '1') {
                $settingsToSave['update_github_token'] = '';
            }

            GuestbookConfig::setMany($settingsToSave);
            $notice = 'Update settings saved.';
        }
    }
}

$status = UpdateService::getCachedStatus();
$lock = UpdaterService::currentLock();
$systemStatus = UpdaterService::systemStatus();
$migrationStatus = UpdaterService::migrationStatus();

$history = json_decode(GuestbookConfig::get('update_history', '[]'), true);
if (!is_array($history)) {
    $history = [];
}

$backups = UpdaterService::listFullBackups();

admin_header('Updates', 'update');
admin_errors($errors);
admin_notice($notice);
?>

<input type="hidden" id="lgba-csrf-token" value="<?php echo h(lgb_csrf_token()); ?>">

<?php
if ($status['error'] !== null) {
    $summaryStatusVariant = 'danger';
    $summaryStatusLabel = 'Error';
} elseif ($status['checked_at'] === 0) {
    $summaryStatusVariant = 'muted';
    $summaryStatusLabel = 'Not checked yet';
} elseif ($status['update_available']) {
    $summaryStatusVariant = 'warning';
    $summaryStatusLabel = 'Update available';
} else {
    $summaryStatusVariant = 'success';
    $summaryStatusLabel = 'Up to date';
}

$summarySchemaLabel = $migrationStatus['applied'] . ' migration' . ($migrationStatus['applied'] === 1 ? '' : 's') . ' applied';
if ($migrationStatus['total'] !== null) {
    $summarySchemaLabel .= $migrationStatus['pending'] > 0
        ? ' (' . $migrationStatus['pending'] . ' of ' . $migrationStatus['total'] . ' pending)'
        : ' (up to date)';
}

$summaryRepo = GuestbookConfig::get('update_github_repo', 'intothisshadow/LumoraGuestbook');
$summaryReleasesUrl = 'https://github.com/' . $summaryRepo . '/releases';
?>

<div class="lgba-summary-card">
    <div class="lgba-summary-grid">
        <div class="lgba-summary-col">
            <dl>
                <dt>Installed version</dt>
                <dd><strong>Lumora Guestbook v<?php echo h(LGB_VERSION); ?></strong></dd>
                <dt>Database schema</dt>
                <dd><?php echo h($summarySchemaLabel); ?></dd>
                <dt>Installed at</dt>
                <dd class="lgba-meta lgba-summary-path"><?php echo h(rtrim(LGB_ROOT, DIRECTORY_SEPARATOR)); ?></dd>
            </dl>
        </div>
        <div class="lgba-summary-col">
            <dl>
                <dt>Update status</dt>
                <dd><span class="lgba-status-badge lgba-status-badge-<?php echo $summaryStatusVariant; ?>"><?php echo h($summaryStatusLabel); ?></span></dd>
                <dt>Release channel</dt>
                <dd><?php echo GuestbookConfig::get('update_channel', 'stable') === 'prerelease' ? 'Prerelease' : 'Stable'; ?></dd>
                <dt>Last checked</dt>
                <dd class="lgba-meta"><?php echo $status['checked_at'] > 0 ? h(date('M j, Y g:i A', $status['checked_at'])) . ' UTC' : 'Never'; ?></dd>
            </dl>
        </div>
        <div class="lgba-summary-col">
            <dl>
                <dt>Update source</dt>
                <dd>Provider: <strong>GitHub Releases</strong></dd>
                <dd>Repository: <code><?php echo h($summaryRepo); ?></code></dd>
                <dd><a href="<?php echo h($summaryReleasesUrl); ?>" target="_blank" rel="noopener noreferrer">View all releases &#8599;</a></dd>
            </dl>
        </div>
    </div>
</div>

<?php if ($lock !== null): ?>
    <div class="lgba-alert lgba-alert-warning">
        An update session for v<?php echo h((string) $lock['version']); ?> is already in progress
        (last completed stage: <?php echo h((string) ($lock['last_stage'] ?? 'none')); ?>).
        Use Resume to continue it from where it left off, or Abort<?php echo isset($lock['failed_stage']) && UpdaterService::isDestructiveStage((string) $lock['failed_stage']) ? '/Roll Back' : ''; ?> if it looks unrecoverable.
    </div>
<?php endif; ?>

<div class="lgba-update-source-tabs" role="tablist">
    <button type="button" class="lgba-update-source-tab lgba-active" id="lgba-source-tab-github" data-lgba-source-tab="github" role="tab" aria-selected="true">GitHub</button>
    <button type="button" class="lgba-update-source-tab" id="lgba-source-tab-manual" data-lgba-source-tab="manual" role="tab" aria-selected="false">Manual Update</button>
</div>

<div id="lgba-source-panel-github" data-lgba-source-panel="github">
    <h2>Latest Release</h2>

    <?php if ($status['error'] !== null && $status['release'] === null): ?>
        <div class="lgba-alert lgba-alert-error">Could not check for updates: <?php echo h($status['error']); ?></div>
    <?php elseif ($status['release'] === null): ?>
        <p>No release information yet.</p>
    <?php else: ?>
        <?php $release = $status['release']; ?>
        <div class="lgba-release-card">
            <p>
                <strong><?php echo h($release['name']); ?></strong>
                (v<?php echo h($release['version']); ?>)
                <?php if ($release['prerelease']): ?><span class="lgba-tag">Prerelease</span><?php endif; ?>
                <?php if ($status['update_available']): ?><span class="lgba-tag lgba-tag-pending">Update available</span><?php endif; ?>
            </p>
            <p class="lgba-meta">
                Published <?php echo h($release['published_at']); ?>
                — <a href="<?php echo h($release['html_url']); ?>" target="_blank" rel="noopener noreferrer">View on GitHub &#8599;</a>
            </p>
            <details class="lgba-release-notes-toggle">
                <summary>Release Notes</summary>
                <div class="lgba-release-notes"><?php echo UpdateService::renderNotes($release['notes']); ?></div>
            </details>
        </div>

        <?php if ($status['error'] !== null): ?>
            <div class="lgba-alert lgba-alert-warning">Last check failed, showing cached data: <?php echo h($status['error']); ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <p class="lgba-meta">
        Last checked: <?php echo $status['checked_at'] > 0 ? h(date('Y-m-d H:i:s', $status['checked_at'])) . ' UTC' : 'never'; ?>
        <button type="button" id="lgba-update-check-btn">Check for Updates Now</button>
        <?php if ($isOwner && $status['release'] !== null && $status['release']['download_url'] !== null && $lock === null): ?>
            <button type="button" id="lgba-redownload-btn">Re-download Release</button>
        <?php endif; ?>
    </p>
    <div id="lgba-redownload-result" class="lgba-alert" hidden></div>

    <?php if ($status['release'] !== null): ?>
        <?php if ($status['update_available'] && !$isOwner): ?>
            <p class="lgba-hint">An update is available. Only the owner account can install it.</p>
        <?php elseif ($status['update_available'] && $isOwner && $lock === null): ?>
            <div class="lgba-update-tab">
                <h3>Update via GitHub</h3>
                <label class="lgba-checkbox">
                    <input type="checkbox" id="lgba-update-confirm">
                    I understand this will replace application files and modify the database
                    (config and database are backed up automatically first).
                </label>
                <button type="button" id="lgba-update-github-btn" disabled>Update Now</button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<div id="lgba-source-panel-manual" data-lgba-source-panel="manual" hidden>
    <h2>Manual Update</h2>

    <?php if ($isOwner && $lock === null): ?>
        <div class="lgba-update-tab">
            <p class="lgba-hint">
                Upload a release ZIP directly — works regardless of whether this server can
                reach GitHub, and independent of the "Latest Release" check on the GitHub tab.
            </p>
            <form id="lgba-update-upload-form">
                <input type="file" id="lgba-update-upload-file" accept=".zip" required>
                <button type="submit">Upload &amp; Update</button>
            </form>
        </div>
    <?php elseif (!$isOwner): ?>
        <p class="lgba-hint">Only the owner account can perform a manual update.</p>
    <?php endif; ?>
</div>

<?php
    $lockIsDestructiveFailure = $lock !== null
        && isset($lock['failed_stage'])
        && UpdaterService::isDestructiveStage((string) $lock['failed_stage']);
?>
<div id="lgba-update-progress" <?php echo $lock === null ? 'hidden' : ''; ?>>
    <h3>Update Progress</h3>
    <ol id="lgba-update-stage-list" class="lgba-stage-list"></ol>
    <div id="lgba-update-log" class="lgba-update-log"></div>
    <div id="lgba-update-result" class="lgba-alert" hidden></div>
    <div id="lgba-update-recovery" class="lgba-update-recovery-inline" <?php echo $lock === null ? 'hidden' : ''; ?>>
        <button type="button" id="lgba-resume-btn">Resume</button>
        <button type="button" id="lgba-abort-btn">Abort</button>
        <button type="button" id="lgba-rollback-btn" <?php echo $lockIsDestructiveFailure ? '' : 'hidden'; ?>>Roll Back (config + database only)</button>
    </div>
</div>

<h2>Update Settings</h2>
<form method="post" class="lgba-settings-form">
    <?php echo lgb_csrf_field(); ?>
    <input type="hidden" name="form" value="update_settings">
    <label>GitHub repository
        <input type="text" name="update_github_repo" value="<?php echo h(GuestbookConfig::get('update_github_repo')); ?>" placeholder="owner/repo" <?php echo $isOwner ? '' : 'disabled'; ?>></label>
    <label>Channel
        <select name="update_channel" <?php echo $isOwner ? '' : 'disabled'; ?>>
            <option value="stable" <?php echo GuestbookConfig::get('update_channel') === 'stable' ? 'selected' : ''; ?>>Stable releases only</option>
            <option value="prerelease" <?php echo GuestbookConfig::get('update_channel') === 'prerelease' ? 'selected' : ''; ?>>Include prereleases</option>
        </select></label>
    <label>Check frequency
        <select name="update_check_frequency" <?php echo $isOwner ? '' : 'disabled'; ?>>
            <option value="daily" <?php echo GuestbookConfig::get('update_check_frequency') === 'daily' ? 'selected' : ''; ?>>Daily</option>
            <option value="weekly" <?php echo GuestbookConfig::get('update_check_frequency') === 'weekly' ? 'selected' : ''; ?>>Weekly</option>
            <option value="manual" <?php echo GuestbookConfig::get('update_check_frequency') === 'manual' ? 'selected' : ''; ?>>Manual only</option>
        </select></label>
    <label class="lgba-checkbox">
        <input type="checkbox" name="update_auto_check" <?php echo GuestbookConfig::getBool('update_auto_check') ? 'checked' : ''; ?> <?php echo $isOwner ? '' : 'disabled'; ?>>
        Automatically check for updates
        <span class="lgba-hint">(opportunistically, on an admin page load, when the cache is older than the check frequency above — there's no cron job, so this only refreshes when someone is actually viewing the admin panel)</span>
    </label>
    <label>GitHub token <span class="lgba-hint">(optional — only needed for a private repo or to raise API rate limits<?php echo GuestbookConfig::get('update_github_token') !== '' ? ' — a token is currently set' : ''; ?>)</span>
        <input type="password" name="update_github_token" value="" placeholder="<?php echo GuestbookConfig::get('update_github_token') !== '' ? 'Leave blank to keep the current token' : ''; ?>" <?php echo $isOwner ? '' : 'disabled'; ?>></label>
    <?php if ($isOwner && GuestbookConfig::get('update_github_token') !== ''): ?>
        <label class="lgba-checkbox"><input type="checkbox" name="update_github_token_clear" value="1"> Clear the saved token</label>
    <?php endif; ?>
    <?php if ($isOwner): ?><button type="submit">Save Update Settings</button><?php endif; ?>
</form>

<h2>System Status</h2>
<p class="lgba-hint">A standing check of what an update needs — worth glancing at any time, not just right before clicking Update Now.</p>
<div class="lgba-table-scroll">
<table class="lgba-table lgba-status-table">
    <tbody>
    <?php foreach ($systemStatus as $check): ?>
        <tr>
            <td class="lgba-status-icon"><?php echo $check['ok'] ? '&#9989;' : '&#10060;'; ?></td>
            <td><?php echo h($check['label']); ?></td>
            <td class="lgba-meta"><?php echo h($check['detail']); ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<h2>Update History</h2>
<?php if ($history === []): ?>
    <p>No updates have been performed yet.</p>
<?php else: ?>
    <div class="lgba-table-scroll">
    <table class="lgba-table">
        <thead><tr><th>Version</th><th>Result</th><th>Message</th><th>When</th></tr></thead>
        <tbody>
        <?php foreach ($history as $entry): ?>
            <tr>
                <td>v<?php echo h((string) $entry['version']); ?></td>
                <td><?php echo !empty($entry['success']) ? 'Success' : 'Failed'; ?></td>
                <td><?php echo h((string) $entry['message']); ?></td>
                <td><?php echo h(date('Y-m-d H:i:s', (int) $entry['at'])); ?> UTC</td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<h2>Full Backups</h2>
<p class="lgba-hint">
    Separate from the automatic config+database backup taken before every update — this snapshots the
    <strong>whole codebase</strong> (everything under the application root except <code>storage/updates/</code>
    itself) plus the database, as one downloadable ZIP. This is the actual "keep your own server-level backup"
    safety net for file changes, since a rollback only restores config and the database, never files.
    The last <?php echo UpdaterService::FULL_BACKUP_RETENTION; ?> backups are kept; creating a new one removes the oldest.
</p>

<?php if ($isOwner): ?>
    <button type="button" id="lgba-full-backup-btn">Create Backup Now</button>
    <div id="lgba-full-backup-result" class="lgba-alert" hidden></div>
<?php endif; ?>

<?php if ($backups === []): ?>
    <p>No backups yet.</p>
<?php else: ?>
    <div class="lgba-table-scroll">
    <table class="lgba-table">
        <thead><tr><th>File</th><th>Size</th><th>Created</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($backups as $backup): ?>
            <tr>
                <td><?php echo h($backup['filename']); ?></td>
                <td><?php echo number_format($backup['size'] / 1024 / 1024, 1); ?> MB</td>
                <td><?php echo h(date('Y-m-d H:i:s', $backup['created_at'])); ?> UTC</td>
                <td>
                    <?php if ($isOwner): ?>
                        <div class="lgba-table-actions">
                            <a class="lgba-button" href="download_backup.php?file=<?php echo rawurlencode($backup['filename']); ?>&csrf_token=<?php echo h(lgb_csrf_token()); ?>">Download</a>
                            <button type="button" class="lgba-button-danger lgba-delete-backup-btn" data-filename="<?php echo h($backup['filename']); ?>">Delete</button>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
<?php endif; ?>

<script>
    window.LGBA_UPDATE_LOCK = <?php echo $lock !== null
        ? json_encode(['last_stage' => $lock['last_stage'] ?? null, 'failed_stage' => $lock['failed_stage'] ?? null], JSON_THROW_ON_ERROR)
        : 'null'; ?>;
</script>
<script src="assets/update.js"></script>

<?php admin_footer(); ?>
