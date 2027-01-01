<?php

declare(strict_types=1);

/**
 * Checks GitHub Releases for newer versions and caches the result. Installing
 * an update is UpdaterService's job.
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
     * Never makes a network request.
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
     * Checks a cached record again before the updater uses it for URLs, file
     * names or output.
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
     * Contacts GitHub when the cache is stale or $force is true. Errors are
     * cached too, so a failure isn't retried on every page load.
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
            // Keep the known release so a network problem doesn't hide it.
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

        // No release ZIP attached: use GitHub's generated source archive.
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

        // file_get_contents() only warns on a connection failure; turn that
        // into an exception so the reason can be shown.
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

        // The function needs PHP 8.4, and the variable is deprecated in 8.5.
        // Without "??", merely compiling this line would warn on 8.5+.
        $statusLine = function_exists('http_get_last_response_headers')
            ? (http_get_last_response_headers()[0] ?? '')
            : ($http_response_header[0] ?? '');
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
     * Expects text that is already escaped. Order matters: links first, and
     * bold before italics so "**x**" isn't read as italics.
     */
    private static function renderInline(string $text): string
    {
        // http(s) only, so a release note can't add a javascript: link.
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
     * Turns a flat run of list items into nested lists based on indentation.
     * Bullet and numbered items may be mixed.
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

            // The indentation may not match any level that was opened.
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
     * Renders a small Markdown subset for release notes.
     *
     * The whole input is escaped before any markup is added, so the notes,
     * which come from GitHub, can't inject HTML. Keep that order.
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
            // Unclosed code fence: keep the text rather than dropping it.
            $html .= '<pre><code>' . implode("\n", $codeBuffer) . '</code></pre>';
        }

        if ($pendingList !== []) {
            $html .= self::renderListItems($pendingList);
        }

        return $html;
    }
}
