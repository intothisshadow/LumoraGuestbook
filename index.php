<?php

declare(strict_types=1);

/**
 * Public front controller: lists approved entries with pagination and
 * handles new-entry submission. The only public entry point besides
 * admin/index.php.
 *
 * @package LumoraGuestbook
 * @subpackage Core
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

require_once __DIR__ . '/core-paths.php';
require_once __DIR__ . '/include/functions.php';

// Checked ahead of bootstrap.php (which requires a config file to already
// exist and would otherwise just echo a plain "not installed" message) so
// a visitor lands on the installer instead of a dead end.
if (!lgb_is_installed()) {
    // Relative, so the Host header never decides where the visitor lands.
    lgb_redirect('install/');
}

require_once __DIR__ . '/bootstrap.php';

use LumoraGuestbook\Services\EntryService;
use LumoraGuestbook\Services\GuestbookConfig;
use LumoraGuestbook\Services\SpamService;
use LumoraGuestbook\Services\ThemeRenderer;

$action = $_GET['action'] ?? '';

if ($action === 'sign' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    handleSignSubmission();
    exit;
}

$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$perPage = GuestbookConfig::getInt('entries_per_page', 10);
$paginated = EntryService::listApproved($page, $perPage);

$notice = null;
if (isset($_GET['signed'])) {
    $notice = GuestbookConfig::getBool('require_approval')
        ? 'Thank you! Your entry has been submitted and is awaiting approval.'
        : 'Thank you for signing the guestbook!';
}

$siteTitle = GuestbookConfig::get('site_title', 'My Guestbook');
$content = ThemeRenderer::guestbookFragment($paginated, $notice);

echo ThemeRenderer::page($siteTitle, $content);

/**
 * Validates and stores a new entry, then redirects (POST/redirect/GET) on
 * success so a page refresh never resubmits the form.
 */
function handleSignSubmission(): void
{
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        renderSignError(['Your session expired. Please go back and try again.']);
        return;
    }

    $ip = lgb_client_ip();

    if (SpamService::isIpBanned($ip)) {
        http_response_code(403);
        echo 'Your IP address has been banned from posting to this guestbook.';
        return;
    }

    $honeypot = (string) ($_POST[SpamService::HONEYPOT_FIELD] ?? '');
    $renderedAt = $_POST[SpamService::TIMESTAMP_FIELD] ?? null;

    if (SpamService::honeypotTripped($honeypot) || SpamService::submittedTooFast($renderedAt)) {
        // Deliberately vague — never tell an automated submitter which
        // specific check it tripped.
        renderSignError(['Your submission could not be processed. Please try again.']);
        return;
    }

    if (GuestbookConfig::getBool('one_entry_per_session') && !empty($_SESSION['lgb_signed'])) {
        renderSignError(['You have already signed this guestbook in this session.']);
        return;
    }

    $old = [
        'name' => trim((string) ($_POST['name'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'website' => trim((string) ($_POST['website'] ?? '')),
        'message' => trim((string) ($_POST['message'] ?? '')),
        'is_private' => ($_POST['is_private'] ?? '') === '1' ? '1' : '0',
    ];

    $errors = validateEntrySubmission($old);

    $spamQuestion = GuestbookConfig::get('spam_question');
    if ($spamQuestion !== '' && !SpamService::verifySpamAnswer((string) ($_POST['spam_answer'] ?? ''))) {
        $errors[] = 'Your answer to the anti-spam question was incorrect.';
    }

    if ($errors !== []) {
        renderSignError($errors, $old);
        return;
    }

    EntryService::create([
        'name' => $old['name'],
        'email' => $old['email'] !== '' ? $old['email'] : null,
        'website' => $old['website'] !== '' ? $old['website'] : null,
        'message' => $old['message'],
        'is_private' => $old['is_private'] === '1' && GuestbookConfig::getBool('use_private_entries'),
        'ip_address' => lgb_ip_to_binary($ip),
        'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
    ]);

    if (GuestbookConfig::getBool('notify_on_new_entry')) {
        $notifyEmail = GuestbookConfig::get('notify_email');
        if ($notifyEmail !== '') {
            $siteTitle = GuestbookConfig::get('site_title', 'Lumora Guestbook');
            $mailSent = lgb_send_mail(
                $notifyEmail,
                "New guestbook entry on $siteTitle",
                "New entry from {$old['name']}:\n\n{$old['message']}\n\nModerate it: " . lgb_base_url() . 'admin/entries.php'
            );

            if (!$mailSent) {
                lgb_log_error("New-entry notification to $notifyEmail failed (mail() returned false).");
            }
        }
    }

    $_SESSION['lgb_signed'] = true;

    // The sign form posts to index.php, so this resolves back to the same page.
    lgb_redirect('index.php?signed=1');
}

/**
 * @param array{name: string, email: string, website: string, message: string, is_private: string} $old
 * @return list<string>
 */
function validateEntrySubmission(array $old): array
{
    $errors = [];
    $maxLength = GuestbookConfig::getInt('max_message_length', 2000);

    if ($old['name'] === '') {
        $errors[] = 'Name is required.';
    } elseif (mb_strlen($old['name']) > 100) {
        $errors[] = 'Name must be 100 characters or fewer.';
    }

    if ($old['message'] === '') {
        $errors[] = 'Message is required.';
    } elseif (mb_strlen($old['message']) > $maxLength) {
        $errors[] = "Message must be $maxLength characters or fewer.";
    }

    if ($old['email'] !== '' && filter_var($old['email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'That email address does not look valid.';
    }

    if ($old['website'] !== '') {
        if (!GuestbookConfig::getBool('use_website_field')) {
            $errors[] = 'Website submissions are not accepted on this guestbook.';
        } elseif (!lgb_is_safe_http_url($old['website'])) {
            // FILTER_VALIDATE_URL alone isn't enough here: it happily
            // accepts a syntactically valid but non-http(s) URL like
            // "javascript://%0aalert(1)" (scheme + "//" authority is all
            // it checks), which would otherwise end up rendered verbatim
            // as this entry's website link href — see lgb_is_safe_http_url().
            $errors[] = 'That website URL does not look valid.';
        }
    }

    return $errors;
}

/**
 * @param list<string> $errors
 * @param array<string, string> $old
 */
function renderSignError(array $errors, array $old = []): void
{
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $perPage = GuestbookConfig::getInt('entries_per_page', 10);
    $paginated = EntryService::listApproved($page, $perPage);

    $siteTitle = GuestbookConfig::get('site_title', 'My Guestbook');
    $content = ThemeRenderer::guestbookFragment($paginated, null, $old, $errors);

    echo ThemeRenderer::page($siteTitle, $content);
}
