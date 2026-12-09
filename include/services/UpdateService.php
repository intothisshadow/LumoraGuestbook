<?php

declare(strict_types=1);

/**
 * Checks GitHub Releases for newer versions of Lumora Guestbook and caches
 * the result. Deliberately read-only — actually performing an update is
 * UpdaterService's job. Kept separate so a normal admin page load can show
 * update status from cache without ever making a network request.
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

namespace LumoraGuestbook\Services;

final class UpdateService
{
    private const FREQUENCY_SECONDS = [
        'daily' => 86400,
        'weekly' => 604800,
        'manual' => PHP_INT_MAX,
    ];

    private function __construct()
    {
    }

    /**
     * Cache-only read — never makes a network request. Safe to call on
     * every admin page load.
     *
     * @return array{
     *   installed_version: string,
     *   checked_at: int,
     *   stale: bool,
     *   error: string|null,
     *   release: array{
     *     version: string, name: string, notes: string, notes_html: string,
     *     published_at: string, prerelease: bool, html_url: string,
     *     download_url: string|null, download_name: string|null,
     *     sha256_url: string|null, min_php: string|null
     *   }|null,
     *   update_available: bool
     * }
     */
    public static function getCachedStatus(): array
    {
        $cached = GuestbookConfig::get('update_check_cache');
        $checkedAt = GuestbookConfig::getInt('update_check_at');

        $release = null;
        $error = null;

        if ($cached !== '') {
            $decoded = json_decode($cached, true);
            if (is_array($decoded)) {
                if (isset($decoded['error'])) {
                    $error = (string) $decoded['error'];
                } elseif (isset($decoded['release']) && is_array($decoded['release'])) {
                    $release = self::validatedRelease($decoded['release']);
                }
            }
        }

        $frequency = self::FREQUENCY_SECONDS[GuestbookConfig::get('update_check_frequency', 'daily')] ?? self::FREQUENCY_SECONDS['daily'];

        return [
            'installed_version' => LGB_VERSION,
            'checked_at' => $checkedAt,
            'stale' => $checkedAt === 0 || (time() - $checkedAt) > $frequency,
            'error' => $error,
            'release' => $release,
            'update_available' => $release !== null && version_compare($release['version'], LGB_VERSION, '>'),
        ];
    }

    /**
     * Rebuilds a cached release record field by field. The cache lives in
     * the settings table, so what comes out of it is checked again before
     * the rest of the updater uses it for URLs, file names or output.
     *
     * @param array<mixed> $raw
     * @return array{version: string, name: string, notes: string, notes_html: string, published_at: string, prerelease: bool, html_url: string, download_url: string|null, download_name: string|null, sha256_url: string|null, min_php: string|null}|null
     */
    private static function validatedRelease(array $raw): ?array
    {
        $version = UpdateInputGuard::version((string) ($raw['version'] ?? ''));
        if ($version === null) {
            return null;
        }

        $downloadUrl = UpdateInputGuard::githubUrl((string) ($raw['download_url'] ?? ''));
        $downloadName = UpdateInputGuard::archiveName((string) ($raw['download_name'] ?? ''));
        $sha256Url = UpdateInputGuard::githubUrl((string) ($raw['sha256_url'] ?? ''));
        $notes = (string) ($raw['notes'] ?? '');

        return [
            'version' => $version,
            'name' => (string) ($raw['name'] ?? $version),
            'notes' => $notes,
            'notes_html' => self::renderNotes($notes),
            'published_at' => (string) ($raw['published_at'] ?? ''),
            'prerelease' => (bool) ($raw['prerelease'] ?? false),
            'html_url' => UpdateInputGuard::githubUrl((string) ($raw['html_url'] ?? '')) ?? '',
            'download_url' => $downloadName !== null ? $downloadUrl : null,
            'download_name' => $downloadUrl !== null ? $downloadName : null,
            'sha256_url' => $sha256Url,
            'min_php' => isset($raw['min_php']) ? (string) $raw['min_php'] : null,
        ];
    }

    /**
     * Performs a live GitHub API check unless the cache is still fresh and
     * $force is false. Always updates the cache (including on error, so a
     * transient failure doesn't cause an immediate retry storm on every
     * page load).
     *
     * @return array{installed_version: string, checked_at: int, stale: bool, error: string|null, release: array<string, mixed>|null, update_available: bool}
     */
    public static function check(bool $force = false): array
    {
        $status = self::getCachedStatus();

        if (!$force && !$status['stale']) {
            return $status;
        }

        $repo = GuestbookConfig::get('update_github_repo', 'intothisshadow/LumoraGuestbook');
        $channel = GuestbookConfig::get('update_channel', 'stable');
        $token = GuestbookConfig::get('update_github_token');

        try {
            $release = self::fetchLatestRelease($repo, $channel, $token);
            GuestbookConfig::setMany([
                'update_check_cache' => json_encode(['release' => $release], JSON_THROW_ON_ERROR),
                'update_check_at' => (string) time(),
            ]);

            return [
                'installed_version' => LGB_VERSION,
                'checked_at' => time(),
                'stale' => false,
                'error' => null,
                'release' => $release,
                'update_available' => version_compare($release['version'], LGB_VERSION, '>'),
            ];
        } catch (\Throwable $e) {
            // Preserve whatever release info the stale cache already had —
            // a network hiccup shouldn't make a previously-known update
            // disappear from the admin's view, just get flagged as stale.
            GuestbookConfig::setMany([
                'update_check_cache' => json_encode(['error' => $e->getMessage(), 'release' => $status['release']], JSON_THROW_ON_ERROR),
                'update_check_at' => (string) time(),
            ]);

            $status['checked_at'] = time();
            $status['stale'] = false;
            $status['error'] = $e->getMessage();

            return $status;
        }
    }

    /**
     * @return array{version: string, name: string, notes: string, notes_html: string, published_at: string, prerelease: bool, html_url: string, download_url: string|null, download_name: string|null, sha256_url: string|null, min_php: string|null}
     */
    private static function fetchLatestRelease(string $repo, string $channel, string $token): array
    {
        $repo = UpdateInputGuard::repo($repo)
            ?? throw new \RuntimeException('The configured update repository must be in the form owner/repo.');
        $token = $token === ''
            ? ''
            : (UpdateInputGuard::token($token) ?? throw new \RuntimeException('The configured GitHub token contains unexpected characters.'));

        $url = $channel === 'prerelease'
            ? "https://api.github.com/repos/$repo/releases"
            : "https://api.github.com/repos/$repo/releases/latest";

        $body = self::httpGetJson($url, $token);

        if ($channel === 'prerelease') {
            $release = null;
            foreach ($body as $candidate) {
                if (is_array($candidate) && empty($candidate['draft'])) {
                    $release = $candidate;
                    break;
                }
            }
            if ($release === null) {
                throw new \RuntimeException('No releases found for this repository.');
            }
        } else {
            $release = $body;
        }

        if (!isset($release['tag_name'])) {
            throw new \RuntimeException('Unexpected response from GitHub.');
        }

        $version = UpdateInputGuard::version(ltrim((string) $release['tag_name'], 'vV'))
            ?? throw new \RuntimeException('The latest release has an unrecognised version number.');
        $notes = (string) ($release['body'] ?? '');

        $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
        $downloadUrl = null;
        $downloadName = null;
        $sha256Url = null;

        foreach ($assets as $asset) {
            if (!is_array($asset) || !isset($asset['name'], $asset['browser_download_url'])) {
                continue;
            }
            $name = (string) $asset['name'];
            $assetUrl = UpdateInputGuard::githubUrl((string) $asset['browser_download_url']);

            if ($assetUrl === null) {
                continue;
            }

            $safeName = UpdateInputGuard::archiveName($name);
            if ($safeName !== null && $downloadUrl === null) {
                $downloadUrl = $assetUrl;
                $downloadName = $safeName;
            }

            if ($name === 'sha256sums.txt' || str_ends_with($name, '.sha256')) {
                $sha256Url = $assetUrl;
            }
        }

        // No curated ZIP asset attached to the release — fall back to
        // GitHub's own generated source archive.
        if ($downloadUrl === null && isset($release['zipball_url'])) {
            $downloadUrl = UpdateInputGuard::githubUrl((string) $release['zipball_url']);
            $downloadName = $downloadUrl !== null ? UpdateInputGuard::archiveName("LumoraGuestbook-$version.zip") : null;
        }

        return [
            'version' => $version,
            'name' => (string) ($release['name'] ?? $release['tag_name']),
            'notes' => $notes,
            'notes_html' => self::renderNotes($notes),
            'published_at' => (string) ($release['published_at'] ?? ''),
            'prerelease' => (bool) ($release['prerelease'] ?? false),
            'html_url' => UpdateInputGuard::githubUrl((string) ($release['html_url'] ?? '')) ?? '',
            'download_url' => $downloadUrl,
            'download_name' => $downloadName,
            'sha256_url' => $sha256Url,
            'min_php' => null,
        ];
    }

    /**
     * @return array<string, mixed>|list<array<string, mixed>>
     */
    private static function httpGetJson(string $url, string $token): array
    {
        $headers = [
            'User-Agent: LumoraGuestbook-UpdateChecker',
            'Accept: application/vnd.github+json',
        ];

        if ($token !== '') {
            $headers[] = "Authorization: Bearer $token";
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => 10,
                'ignore_errors' => true,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        // file_get_contents() on a stream wrapper emits an E_WARNING (not
        // an exception) on DNS/connection failure. This project never
        // suppresses errors with @ (see CLAUDE.md), so a temporary error
        // handler converts that warning into a catchable exception instead
        // of silencing it.
        set_error_handler(static function (int $severity, string $message): bool {
            throw new \RuntimeException($message, $severity);
        });

        try {
            $response = file_get_contents($url, false, $context);
        } catch (\RuntimeException $e) {
            throw new \RuntimeException('Could not reach GitHub: ' . $e->getMessage());
        } finally {
            restore_error_handler();
        }

        if ($response === false) {
            throw new \RuntimeException('Could not reach GitHub. Check network connectivity and the configured repository.');
        }

        $statusLine = $http_response_header[0] ?? '';
        if (preg_match('/\s(\d{3})\s/', $statusLine, $m) && (int) $m[1] >= 400) {
            throw new \RuntimeException("GitHub returned HTTP {$m[1]} — check the repository name and, if private, that a token is configured.");
        }

        try {
            $decoded = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new \RuntimeException('GitHub returned an unreadable response.');
        }

        if (!is_array($decoded)) {
            throw new \RuntimeException('GitHub returned an unexpected response shape.');
        }

        return $decoded;
    }

    /**
     * Applies inline formatting (links, bold, italics, inline code) to a
     * single already-escaped line or heading/list-item fragment. Order
     * matters: links before emphasis (so link text isn't mistaken for
     * emphasis markers), bold before italics (so "**x**" isn't read as a
     * stray italic marker plus leftover asterisks), inline code last (so
     * code spans aren't further mangled by the emphasis passes).
     */
    private static function renderInline(string $text): string
    {
        // Links: [text](https://...) — scheme restricted to http(s).
        $text = preg_replace(
            '/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
            '<a href="$2" target="_blank" rel="noopener noreferrer nofollow">$1</a>',
            $text
        ) ?? $text;

        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text) ?? $text;
        $text = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $text) ?? $text;
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text) ?? $text;

        return $text;
    }

    /**
     * Renders a flat, indentation-ordered run of list items (bullet and/or
     * numbered, possibly mixed) into properly nested `<ul>`/`<ol>` markup.
     * Deeper indentation opens a nested list inside the current `<li>`;
     * returning to a shallower indentation, or switching bullet/numbered
     * at the same indentation, closes back out to the matching level.
     *
     * @param list<array{indent: int, type: 'ol'|'ul', text: string}> $items
     */
    private static function renderListItems(array $items): string
    {
        $html = '';
        /** @var list<array{indent: int, type: 'ol'|'ul'}> $stack */
        $stack = [];

        foreach ($items as $item) {
            $indent = $item['indent'];
            $type = $item['type'];
            $text = self::renderInline($item['text']);

            if ($stack === []) {
                $stack[] = ['indent' => $indent, 'type' => $type];
                $html .= "<$type><li>" . $text;
                continue;
            }

            $top = $stack[count($stack) - 1];

            if ($indent > $top['indent']) {
                $stack[] = ['indent' => $indent, 'type' => $type];
                $html .= "<$type><li>" . $text;
                continue;
            }

            if ($indent === $top['indent']) {
                if ($type !== $top['type']) {
                    array_pop($stack);
                    $html .= "</li></{$top['type']}>";
                    $stack[] = ['indent' => $indent, 'type' => $type];
                    $html .= "<$type><li>" . $text;
                } else {
                    $html .= '</li><li>' . $text;
                }
                continue;
            }

            // Dedent: close nested lists until we're back at this
            // indentation level (or as close as was ever opened).
            while ($stack !== [] && $indent < $stack[count($stack) - 1]['indent']) {
                $closed = array_pop($stack);
                $html .= "</li></{$closed['type']}>";
            }

            $top = $stack[count($stack) - 1] ?? null;
            if ($top !== null && $top['indent'] === $indent && $top['type'] === $type) {
                $html .= '</li><li>' . $text;
            } else {
                if ($stack !== []) {
                    $closed = array_pop($stack);
                    $html .= "</li></{$closed['type']}>";
                }
                $stack[] = ['indent' => $indent, 'type' => $type];
                $html .= "<$type><li>" . $text;
            }
        }

        while ($stack !== []) {
            $closed = array_pop($stack);
            $html .= "</li></{$closed['type']}>";
        }

        return $html;
    }

    /**
     * Deliberately conservative Markdown-subset → HTML for release notes.
     * Escapes the entire input first, then re-introduces only a small
     * fixed set of block- and inline-level patterns — this order matters:
     * it means nothing in the release notes (which come from GitHub, not
     * a fully trusted source from this app's point of view) can ever
     * inject raw HTML, only the specific safe patterns handled below.
     *
     * Supported: headings (`#` through `######`), horizontal rules
     * (`---`/`***`/`___`), fenced code blocks (```), numbered and bullet
     * lists (nested by indentation, may be mixed), paragraphs, and the
     * inline formatting handled by renderInline() (links, bold, italics,
     * inline code).
     *
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public static function renderNotes(string $markdown): string
    {
        $escaped = h($markdown);
        $lines = explode("\n", $escaped);

        $html = '';
        /** @var list<array{indent: int, type: 'ol'|'ul', text: string}> $pendingList */
        $pendingList = [];
        $inCodeBlock = false;
        /** @var list<string> $codeBuffer */
        $codeBuffer = [];

        foreach ($lines as $line) {
            if (preg_match('/^\s*```/', $line) === 1) {
                if (!$inCodeBlock) {
                    if ($pendingList !== []) {
                        $html .= self::renderListItems($pendingList);
                        $pendingList = [];
                    }
                    $inCodeBlock = true;
                    $codeBuffer = [];
                } else {
                    $html .= '<pre><code>' . implode("\n", $codeBuffer) . '</code></pre>';
                    $inCodeBlock = false;
                }
                continue;
            }

            if ($inCodeBlock) {
                $codeBuffer[] = $line;
                continue;
            }

            $trimmed = trim($line);

            if ($trimmed === '') {
                if ($pendingList !== []) {
                    $html .= self::renderListItems($pendingList);
                    $pendingList = [];
                }
                continue;
            }

            if (preg_match('/^(-{3,}|\*{3,}|_{3,})$/', $trimmed) === 1) {
                if ($pendingList !== []) {
                    $html .= self::renderListItems($pendingList);
                    $pendingList = [];
                }
                $html .= '<hr>';
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.*)$/', $trimmed, $m) === 1) {
                if ($pendingList !== []) {
                    $html .= self::renderListItems($pendingList);
                    $pendingList = [];
                }
                $level = strlen($m[1]);
                $html .= "<h{$level}>" . self::renderInline($m[2]) . "</h{$level}>";
                continue;
            }

            if (preg_match('/^(\s*)\d+\.\s+(.*)$/', $line, $m) === 1) {
                $pendingList[] = ['indent' => strlen($m[1]), 'type' => 'ol', 'text' => $m[2]];
                continue;
            }

            if (preg_match('/^(\s*)[-*]\s+(.*)$/', $line, $m) === 1) {
                $pendingList[] = ['indent' => strlen($m[1]), 'type' => 'ul', 'text' => $m[2]];
                continue;
            }

            if ($pendingList !== []) {
                $html .= self::renderListItems($pendingList);
                $pendingList = [];
            }

            $html .= '<p>' . self::renderInline($line) . '</p>';
        }

        if ($inCodeBlock) {
            // Unclosed fence — flush what we have as a code block anyway
            // rather than silently dropping it.
            $html .= '<pre><code>' . implode("\n", $codeBuffer) . '</code></pre>';
        }

        if ($pendingList !== []) {
            $html .= self::renderListItems($pendingList);
        }

        return $html;
    }
}
