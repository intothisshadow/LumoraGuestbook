<?php

declare(strict_types=1);

/**
 * Template token substitution and all public-facing HTML output: the page
 * shell, entry cards, the sign form, and pagination. Themes are
 * presentation only (template.html + style.css) — every piece of markup
 * that needs PHP logic is built here instead, so a theme author can
 * restyle without touching business logic. See CLAUDE.md's Theme
 * Philosophy.
 *
 * guestbookFragment() renders just the entries + sign form, with no
 * <html>/<head> shell, so a future Lumora Press/Gallery plugin can embed
 * it directly (see CLAUDE.md's Future Compatibility section).
 *
 * @package LumoraGuestbook
 * @subpackage Themes
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

namespace LumoraGuestbook\Services;

use RuntimeException;

final class ThemeRenderer
{
    private function __construct()
    {
    }

    public static function page(string $pageTitle, string $content): string
    {
        $theme = GuestbookConfig::get('theme', 'default');
        $template = self::loadTemplate($theme);
        $siteTitle = GuestbookConfig::get('site_title', 'My Guestbook');

        return self::substituteTokens($template, [
            'CHARSET' => 'UTF-8',
            'PAGE_TITLE' => $pageTitle !== '' ? h($pageTitle) . ' — ' : '',
            'SITE_TITLE' => h($siteTitle),
            'THEME_URL' => h(lgb_asset_url($theme, '')),
            'BASE_URL' => h(lgb_base_url()),
            'CONTENT' => $content,
            'POWERED_BY' => self::poweredBy(),
            'COLOR_MODE_INIT' => self::colorModeInitScript(),
            'COLOR_MODE_TOGGLE' => self::colorModeToggleButton(),
        ]);
    }

    /**
     * Template path for a theme folder name, or null when the name is not a
     * plain folder name. The slug comes from a stored setting.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_path
     */
    private static function themeTemplatePath(string $themeSlug): ?string
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]*$/D', $themeSlug) !== 1 || str_contains($themeSlug, '..')) {
            return null;
        }

        return LGB_THEMES_DIR . '/' . $themeSlug . '/template.html';
    }

    private static function loadTemplate(string $themeSlug): string
    {
        $path = self::themeTemplatePath($themeSlug);

        if ($path === null || !is_file($path)) {
            throw new RuntimeException("Theme template not found: $themeSlug");
        }

        return (string) file_get_contents($path);
    }

    /**
     * @param array<string, string> $tokens
     */
    private static function substituteTokens(string $template, array $tokens): string
    {
        $search = [];
        $replace = [];

        foreach ($tokens as $key => $value) {
            $search[] = '{' . $key . '}';
            $replace[] = $value;
        }

        return str_replace($search, $replace, $template);
    }

    /**
     * @param array{entries: list<array<string, mixed>>, total: int, pages: int, page: int} $paginated
     * @param array<string, string> $old
     * @param list<string> $errors
     */
    public static function guestbookFragment(array $paginated, ?string $notice, array $old = [], array $errors = []): string
    {
        $html = '<div class="lum-guestbook">';
        $html .= self::noticeBanner($notice, $errors);
        $html .= self::signForm($old);
        $html .= self::entriesList($paginated['entries']);
        $html .= self::pagination($paginated['page'], $paginated['pages']);
        $html .= '</div>';

        return $html;
    }

    /**
     * @param list<string> $errors
     */
    private static function noticeBanner(?string $notice, array $errors): string
    {
        $html = '';

        if ($notice !== null && $notice !== '') {
            $html .= '<div class="lum-notice" role="status">' . h($notice) . '</div>';
        }

        if ($errors !== []) {
            $html .= '<div class="lum-alert lum-alert-error" role="alert"><ul>';
            foreach ($errors as $error) {
                $html .= '<li>' . h($error) . '</li>';
            }
            $html .= '</ul></div>';
        }

        return $html;
    }

    /**
     * @param array<string, string> $old
     */
    public static function signForm(array $old = []): string
    {
        $useWebsite = GuestbookConfig::getBool('use_website_field');
        $usePrivate = GuestbookConfig::getBool('use_private_entries');
        $spamQuestion = GuestbookConfig::get('spam_question');
        $maxLength = GuestbookConfig::getInt('max_message_length', 2000);

        $html = '<form method="post" action="' . h(lgb_base_url()) . 'index.php?action=sign" class="lum-sign-form" novalidate>';
        $html .= lgb_csrf_field();
        $html .= '<input type="hidden" name="' . h(SpamService::TIMESTAMP_FIELD) . '" value="' . time() . '">';

        // Honeypot: hidden from real visitors via style.css (.lum-honeypot),
        // left in the tab order deliberately unobstructed by aria-hidden so
        // a screen-reader user still hears it — the CSS hides it visually
        // and from layout, not from assistive tech, which keeps this a
        // pure bot trap rather than an accessibility trap.
        $html .= '<div class="lum-honeypot"><label>Leave this field empty'
            . '<input type="text" name="' . h(SpamService::HONEYPOT_FIELD) . '" tabindex="-1" autocomplete="off"></label></div>';

        $html .= '<div class="lum-form-row"><label for="lum-field-name">Name</label>'
            . '<input type="text" id="lum-field-name" name="name" maxlength="100" required value="' . h($old['name'] ?? '') . '"></div>';

        $html .= '<div class="lum-form-row"><label for="lum-field-email">E-mail <span class="lum-optional">(optional, never shown publicly)</span></label>'
            . '<input type="email" id="lum-field-email" name="email" maxlength="190" value="' . h($old['email'] ?? '') . '"></div>';

        if ($useWebsite) {
            $html .= '<div class="lum-form-row"><label for="lum-field-website">Website <span class="lum-optional">(optional)</span></label>'
                . '<input type="url" id="lum-field-website" name="website" maxlength="255" placeholder="https://" value="' . h($old['website'] ?? '') . '"></div>';
        }

        $html .= '<div class="lum-form-row"><label for="lum-field-message">Message</label>'
            . '<textarea id="lum-field-message" name="message" maxlength="' . $maxLength . '" required>' . h($old['message'] ?? '') . '</textarea></div>';

        if ($usePrivate) {
            $html .= '<div class="lum-form-row lum-form-row-checkbox"><label>'
                . '<input type="checkbox" name="is_private" value="1"' . (($old['is_private'] ?? '') === '1' ? ' checked' : '') . '> '
                . 'Private entry (only visible to the guestbook owner)</label></div>';
        }

        if ($spamQuestion !== '') {
            $html .= '<div class="lum-form-row"><label for="lum-field-spam-answer">' . h($spamQuestion) . '</label>'
                . '<input type="text" id="lum-field-spam-answer" name="spam_answer" required></div>';
        }

        $html .= '<div class="lum-form-actions"><button type="submit" class="lum-button lum-button-primary">Sign the Guestbook</button></div>';
        $html .= '</form>';

        return $html;
    }

    /**
     * @param list<array<string, mixed>> $entries
     */
    private static function entriesList(array $entries): string
    {
        if ($entries === []) {
            return '<p class="lum-no-entries">No entries yet — be the first to sign!</p>';
        }

        $html = '<div class="lum-entries">';
        foreach ($entries as $entry) {
            $html .= self::entryCard($entry);
        }
        $html .= '</div>';

        return $html;
    }

    /**
     * @param array<string, mixed> $entry
     */
    public static function entryCard(array $entry): string
    {
        $hideEmails = GuestbookConfig::getBool('hide_emails');
        $newWindow = GuestbookConfig::getBool('links_open_new_window');
        $isPrivate = (bool) $entry['is_private'];

        $html = '<article class="lum-entry' . ($isPrivate ? ' lum-entry-private' : '') . '" id="lum-entry-' . (int) $entry['id'] . '">';
        $html .= '<header class="lum-entry-header">';
        $html .= '<span class="lum-entry-name">' . h($entry['name']) . '</span>';

        // lgb_http_url() (not just h()) gates the href — index.php already
        // rejects a non-http(s) website at submission time, but an entry
        // stored before that check existed could still have one, and h()
        // alone has nothing to escape in a scheme-based XSS payload like
        // "javascript://%0aalert(1)". Falls back to plain (still escaped)
        // text rather than silently dropping the value.
        if (!empty($entry['website'])) {
            $websiteUrl = lgb_http_url($entry['website']);
            if ($websiteUrl !== '') {
                $target = $newWindow ? ' target="_blank" rel="nofollow noopener"' : ' rel="nofollow"';
                $html .= ' <a class="lum-entry-website" href="' . h($websiteUrl) . '"' . $target . '>' . h($websiteUrl) . '</a>';
            } else {
                $html .= ' <span class="lum-entry-website">' . h($entry['website']) . '</span>';
            }
        }

        if (!empty($entry['email']) && !$hideEmails) {
            $html .= ' <a class="lum-entry-email" href="mailto:' . h($entry['email']) . '">' . h($entry['email']) . '</a>';
        }

        $html .= '<time class="lum-entry-date" datetime="' . h($entry['created_at']) . '">' . h(self::formatDate($entry['created_at'])) . '</time>';
        $html .= '</header>';

        if ($isPrivate) {
            $html .= '<p class="lum-entry-private-notice">This entry is private and only visible to you.</p>';
        } else {
            $html .= '<p class="lum-entry-message">' . nl2br(h($entry['message']), false) . '</p>';
        }

        if (!empty($entry['reply'])) {
            $html .= '<div class="lum-entry-reply"><span class="lum-entry-reply-label">Reply:</span> '
                . nl2br(h($entry['reply']), false) . '</div>';
        }

        $html .= '</article>';

        return $html;
    }

    private static function formatDate(string $mysqlDatetime): string
    {
        $timestamp = strtotime($mysqlDatetime . ' UTC');

        return $timestamp === false ? $mysqlDatetime : date('F j, Y', $timestamp);
    }

    public static function pagination(int $currentPage, int $totalPages): string
    {
        if ($totalPages <= 1) {
            return '';
        }

        $baseUrl = h(lgb_base_url()) . 'index.php';
        $html = '<nav class="lum-pagination" aria-label="Guestbook pages"><ul>';

        for ($i = 1; $i <= $totalPages; $i++) {
            if ($i === $currentPage) {
                $html .= '<li><span class="lum-page-current" aria-current="page">' . $i . '</span></li>';
            } else {
                $html .= '<li><a href="' . $baseUrl . '?page=' . $i . '">' . $i . '</a></li>';
            }
        }

        $html .= '</ul></nav>';

        return $html;
    }

    /**
     * Plain, visible, and removable by editing template.html — no
     * enforcement mechanism of any kind.
     */
    private static function poweredBy(): string
    {
        return '<p class="lum-powered-by">Powered by <a href="https://coding.unloved-heart.net/scripts/lumoraguestbook" target="_blank" rel="noopener">Lumora Guestbook</a></p>';
    }

    private static function colorModeInitScript(): string
    {
        return <<<'HTML'
            <script>
            (function () {
                var stored = localStorage.getItem('lgb-color-mode');
                var mode = stored || (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-bs-theme', mode);
            })();
            </script>
            HTML;
    }

    private static function colorModeToggleButton(): string
    {
        return <<<'HTML'
            <button type="button" class="lum-color-mode-toggle" aria-label="Toggle dark mode" onclick="
                var root = document.documentElement;
                var next = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
                root.classList.add('lum-theme-transition');
                root.setAttribute('data-bs-theme', next);
                localStorage.setItem('lgb-color-mode', next);
            ">&#9788;</button>
            HTML;
    }
}
