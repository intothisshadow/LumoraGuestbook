<?php

declare(strict_types=1);

/**
 * Site settings. Banned/whitelisted IP management lives on its own page,
 * admin/banned-ips.php.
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
use LumoraGuestbook\Services\GuestbookConfig;
use LumoraGuestbook\Services\InstallPingService;

AuthService::requireLogin('index.php');

$notice = null;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $checkboxKeys = [
            'require_approval', 'use_website_field', 'use_private_entries',
            'hide_emails', 'links_open_new_window', 'one_entry_per_session',
            'notify_on_new_entry', 'notify_visitor_on_reply',
            'install_ping_enabled',
        ];
        $textKeys = [
            'site_title', 'website_title', 'website_url', 'theme',
            'entries_per_page', 'max_message_length', 'spam_question',
            'spam_answer', 'notify_email',
        ];

        $values = [];
        foreach ($textKeys as $key) {
            $values[$key] = trim((string) ($_POST[$key] ?? ''));
        }
        foreach ($checkboxKeys as $key) {
            $values[$key] = isset($_POST[$key]) ? '1' : '0';
        }

        if ($values['site_title'] === '') {
            $errors[] = 'Guestbook title is required.';
        }

        if (!ctype_digit($values['entries_per_page']) || (int) $values['entries_per_page'] < 1) {
            $errors[] = 'Entries per page must be a positive number.';
        }

        if (!ctype_digit($values['max_message_length']) || (int) $values['max_message_length'] < 1) {
            $errors[] = 'Max message length must be a positive number.';
        }

        if ($values['notify_email'] !== '' && filter_var($values['notify_email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors[] = 'Notification email does not look valid.';
        }

        if ($errors === []) {
            // Detect the install-ping opt-in transition before overwriting
            // it, so an immediate first ping can fire the moment it's
            // switched on rather than waiting for the next admin page
            // load's periodic check.
            $pingWasEnabled = InstallPingService::isEnabled();

            GuestbookConfig::setMany($values);
            $notice = 'Settings saved.';

            if (!$pingWasEnabled && InstallPingService::isEnabled()) {
                try {
                    InstallPingService::sendPing();
                } catch (\Throwable) {
                    // Non-fatal — the periodic check on the next admin
                    // page load will retry.
                }
            }
        }
    }
}

// Only list themes that actually have a template.html — an empty
// scaffold directory (e.g. a theme still under construction) would
// otherwise appear selectable here and then break ThemeRenderer the
// moment an admin picked it.
$availableThemes = array_values(array_filter(
    scandir(LGB_THEMES_DIR) ?: [],
    static fn (string $entry): bool => $entry !== '.' && $entry !== '..'
        && is_file(LGB_THEMES_DIR . '/' . $entry . '/template.html')
));

admin_header('Settings', 'settings');
admin_errors($errors);
admin_notice($notice);
?>

<form method="post" class="lgba-settings-form">
    <?php echo lgb_csrf_field(); ?>
    <input type="hidden" name="form" value="settings">

    <h2>Guestbook</h2>
    <label>Guestbook title <input type="text" name="site_title" value="<?php echo h(GuestbookConfig::get('site_title')); ?>" required></label>
    <label>Website title <input type="text" name="website_title" value="<?php echo h(GuestbookConfig::get('website_title')); ?>"></label>
    <label>Website URL <input type="url" name="website_url" value="<?php echo h(GuestbookConfig::get('website_url')); ?>" placeholder="https://"></label>
    <label>Theme
        <select name="theme">
            <?php foreach ($availableThemes as $theme): ?>
                <option value="<?php echo h($theme); ?>" <?php echo GuestbookConfig::get('theme') === $theme ? 'selected' : ''; ?>><?php echo h($theme); ?></option>
            <?php endforeach; ?>
        </select>
    </label>
    <label>Entries per page <input type="text" name="entries_per_page" value="<?php echo h(GuestbookConfig::get('entries_per_page')); ?>"></label>
    <label>Max message length <input type="text" name="max_message_length" value="<?php echo h(GuestbookConfig::get('max_message_length')); ?>"></label>

    <h2>Submission Options</h2>
    <label class="lgba-checkbox"><input type="checkbox" name="require_approval" <?php echo GuestbookConfig::getBool('require_approval') ? 'checked' : ''; ?>> Manually approve new entries before they appear</label>
    <label class="lgba-checkbox"><input type="checkbox" name="use_website_field" <?php echo GuestbookConfig::getBool('use_website_field') ? 'checked' : ''; ?>> Allow visitors to submit a website URL</label>
    <label class="lgba-checkbox"><input type="checkbox" name="use_private_entries" <?php echo GuestbookConfig::getBool('use_private_entries') ? 'checked' : ''; ?>> Allow private entries (owner-only)</label>
    <label class="lgba-checkbox"><input type="checkbox" name="hide_emails" <?php echo GuestbookConfig::getBool('hide_emails') ? 'checked' : ''; ?>> Hide visitor email addresses from public view</label>
    <label class="lgba-checkbox"><input type="checkbox" name="links_open_new_window" <?php echo GuestbookConfig::getBool('links_open_new_window') ? 'checked' : ''; ?>> Open visitor website links in a new window</label>
    <label class="lgba-checkbox"><input type="checkbox" name="one_entry_per_session" <?php echo GuestbookConfig::getBool('one_entry_per_session') ? 'checked' : ''; ?>> Limit to one entry per browser session</label>

    <h2>Anti-Spam</h2>
    <label>Logic question <span class="lgba-hint">(leave blank to disable — shown to every visitor, e.g. "What color is the sky?")</span>
        <input type="text" name="spam_question" value="<?php echo h(GuestbookConfig::get('spam_question')); ?>"></label>
    <label>Correct answer <input type="text" name="spam_answer" value="<?php echo h(GuestbookConfig::get('spam_answer')); ?>"></label>

    <h2>Notifications</h2>
    <label>Notify email <input type="email" name="notify_email" value="<?php echo h(GuestbookConfig::get('notify_email')); ?>"></label>
    <label class="lgba-checkbox"><input type="checkbox" name="notify_on_new_entry" <?php echo GuestbookConfig::getBool('notify_on_new_entry') ? 'checked' : ''; ?>> Email me when a new entry is submitted</label>
    <label class="lgba-checkbox"><input type="checkbox" name="notify_visitor_on_reply" <?php echo GuestbookConfig::getBool('notify_visitor_on_reply') ? 'checked' : ''; ?>> Email the visitor when I reply to their entry</label>

    <h2>Privacy</h2>
    <label class="lgba-checkbox"><input type="checkbox" name="install_ping_enabled" <?php echo GuestbookConfig::getBool('install_ping_enabled') ? 'checked' : ''; ?>> Anonymous install ping</label>
    <p class="lgba-hint">
        Off by default. When enabled, Lumora Guestbook periodically sends a tiny, anonymous
        ping (roughly once a month, plus once immediately when you turn this on) to let the
        developer see a rough count of active installs. The ping contains exactly three values
        &mdash; a randomly generated install ID, your Guestbook version, and your PHP version
        &mdash; and nothing else: no domain, site title, admin email, entry content, or visitor
        data is ever sent. Disabling this at any time stops all future pings.
        <?php $installUuid = GuestbookConfig::get('install_uuid'); ?>
        <?php if ($installUuid !== ''): ?>
            Install ID: <code><?php echo h($installUuid); ?></code>
        <?php endif; ?>
    </p>

    <button type="submit">Save Settings</button>
</form>

<p><a href="banned-ips.php">Manage banned &amp; whitelisted IP addresses &rarr;</a></p>

<?php admin_footer(); ?>
