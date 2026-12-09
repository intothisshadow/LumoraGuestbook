<?php

declare(strict_types=1);

/**
 * Validators for values the update system takes from admin settings and from
 * GitHub's release data before they reach a URL, a request header or a
 * filesystem path. Each returns the value unchanged when it is acceptable
 * and null otherwise, so callers cannot forget the check.
 *
 * @package LumoraGuestbook
 * @subpackage Core
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.3.1
 */

namespace LumoraGuestbook\Services;

final class UpdateInputGuard
{
    /** Hosts GitHub serves release metadata and downloads from. */
    private const GITHUB_HOSTS = [
        'github.com',
        'api.github.com',
        'codeload.github.com',
    ];

    private function __construct()
    {
    }

    /**
     * An "owner/repo" pair of GitHub-legal characters, with no "." or ".."
     * path segments.
     *
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape file
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public static function repo(string $repo): ?string
    {
        if (preg_match('#^[\w.\-]+/[\w.\-]+$#D', $repo) !== 1) {
            return null;
        }

        foreach (explode('/', $repo) as $segment) {
            if ($segment === '.' || $segment === '..') {
                return null;
            }
        }

        return $repo;
    }

    /**
     * A GitHub personal access token: letters, digits, "_" and "-" only, so
     * it cannot add a line to the request headers.
     *
     * @psalm-taint-escape header
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape url_component
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public static function token(string $token): ?string
    {
        return preg_match('/^[A-Za-z0-9_\-]+$/D', $token) === 1 ? $token : null;
    }

    /**
     * An https URL on GitHub's own hosts. Redirects GitHub issues to its
     * download storage are followed by the HTTP client after this check.
     *
     * @psalm-taint-escape ssrf
     * @psalm-taint-escape file
     * @psalm-taint-escape header
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape url_scheme
     * @psalm-taint-escape redirect
     */
    public static function githubUrl(string $url): ?string
    {
        $parts = parse_url($url);

        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }

        $host = strtolower($parts['host'] ?? '');
        $allowed = in_array($host, self::GITHUB_HOSTS, true) || str_ends_with($host, '.githubusercontent.com');

        if (!$allowed || preg_match('/[\x00-\x20\x7f]/', $url) === 1) {
            return null;
        }

        return $url;
    }

    /**
     * A plain ZIP file name with no directory part.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape header
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public static function archiveName(string $name): ?string
    {
        return preg_match('/^[A-Za-z0-9][A-Za-z0-9._\-]{0,120}\.zip$/D', $name) === 1 && !str_contains($name, '..')
            ? $name
            : null;
    }

    /**
     * A release version such as "1.2.3" or "1.2.3-beta.1".
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape header
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    public static function version(string $version): ?string
    {
        return preg_match('/^\d+(\.\d+){0,3}([\-+][0-9A-Za-z.\-]+)?$/D', $version) === 1 ? $version : null;
    }
}
