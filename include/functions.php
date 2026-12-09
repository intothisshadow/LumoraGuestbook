<?php

declare(strict_types=1);

/**
 * Stateless free-function utilities only — output escaping, redirects,
 * CSRF token helpers, and path/URL builders. Anything with business logic
 * or a database query belongs in include/services/ instead.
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

if (!function_exists('h')) {
    /**
     * Escapes a value for safe HTML output. Called at render time only —
     * entries are always stored raw in the database.
     */
    function h(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('lgb_request_host')) {
    /**
     * The request's Host header, reduced to a plain hostname[:port] or
     * "localhost". The header is client-controlled, so it must not reach a
     * redirect or a mail header unchecked.
     *
     * @psalm-taint-escape header
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    function lgb_request_host(): string
    {
        $host = $_SERVER['HTTP_HOST'] ?? '';

        if (!is_string($host) || preg_match('/^[A-Za-z0-9.-]+(:\d{1,5})?$|^\[[0-9A-Fa-f:.]+\](:\d{1,5})?$/', $host) !== 1) {
            return 'localhost';
        }

        return $host;
    }
}

if (!function_exists('lgb_json_encode')) {
    /**
     * JSON for an application/json response. The HEX flags write "<", ">",
     * "&" and both quote kinds as \uXXXX escapes, so the body stays inert
     * even if a browser ever sniffs it as HTML.
     *
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     */
    function lgb_json_encode(mixed $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }
}

if (!function_exists('lgb_redirect')) {
    function lgb_redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}

if (!function_exists('lgb_csrf_token')) {
    /**
     * Returns the current session's CSRF token, generating one on first
     * call. Requires an active session.
     */
    function lgb_csrf_token(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }
}

if (!function_exists('lgb_csrf_field')) {
    function lgb_csrf_field(): string
    {
        return '<input type="hidden" name="csrf_token" value="' . h(lgb_csrf_token()) . '">';
    }
}

if (!function_exists('lgb_csrf_verify')) {
    /**
     * hash_equals() guards against timing attacks on the token comparison.
     */
    function lgb_csrf_verify(?string $submittedToken): bool
    {
        if (empty($_SESSION['csrf_token']) || $submittedToken === null || $submittedToken === '') {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $submittedToken);
    }
}

if (!function_exists('lgb_is_https')) {
    /**
     * Used to decide the `secure` flag on every cookie this application
     * sets (session, CSRF-adjacent, remember-me) — never trust a request
     * as HTTPS without checking, since a `secure` cookie sent over plain
     * HTTP would silently be dropped by the browser instead of erroring.
     */
    function lgb_is_https(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }
}

if (!function_exists('lgb_client_ip')) {
    /**
     * Deliberately reads REMOTE_ADDR only. Trusting X-Forwarded-For without
     * a configured trusted-proxy allowlist lets a visitor spoof their own
     * ban/rate-limit identity — a future reverse-proxy setup should extend
     * this, not shortcut it.
     */
    function lgb_client_ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}

if (!function_exists('lgb_lock_down_config_file_permissions')) {
    /**
     * Restricts config/config.php to 0640 (owner rw, group r, no access
     * for anyone else) after it's (re)written. `file_put_contents()`
     * creates a file at the process umask's default — 0644 on a typical
     * shared-hosting umask of 0022, world-readable — which on shared
     * hosting means any other local account on the same physical server
     * can read the database password and app_key straight off disk;
     * config/.htaccess only stops direct HTTP requests, it has no bearing
     * on local filesystem access. Called both by install/index.php (fresh
     * install) and UpdaterService::rollback() (restoring config.php from
     * its pre-update backup), since either path can (re)create the file.
     * chmod() emits an E_WARNING (not an exception) on failure, so a
     * temporary handler logs that instead of letting it print into
     * whatever response is mid-flight — failing isn't fatal either way
     * (some hosts don't allow it, or already lock this down at a higher
     * level).
     */
    function lgb_lock_down_config_file_permissions(): void
    {
        set_error_handler(static function (int $severity, string $message): bool {
            lgb_log_error('config.php permission lockdown: ' . $message);

            return true;
        });

        try {
            if (!chmod(LGB_CONFIG_FILE, 0640)) {
                lgb_log_error('config.php permission lockdown: chmod to 0640 failed — check its permissions manually.');
            }
        } finally {
            restore_error_handler();
        }
    }
}

if (!function_exists('lgb_ip_to_binary')) {
    /**
     * Packs an IPv4 or IPv6 address into the VARBINARY(16) form used by
     * lgb_entries.ip_address and lgb_banned_ips.ip_address, so both
     * families share one column and one comparison path.
     */
    function lgb_ip_to_binary(string $ip): ?string
    {
        // Validate before calling inet_pton() — it emits an E_WARNING on
        // unparseable input, and this project never suppresses errors with
        // the @ operator (see CLAUDE.md's Error Handling section).
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }

        $packed = inet_pton($ip);

        return $packed === false ? null : $packed;
    }
}

if (!function_exists('lgb_ip_from_binary')) {
    function lgb_ip_from_binary(?string $binary): ?string
    {
        if ($binary === null || $binary === '' || !in_array(strlen($binary), [4, 16], true)) {
            return null;
        }

        $ip = inet_ntop($binary);

        return $ip === false ? null : $ip;
    }
}

if (!function_exists('lgb_asset_url')) {
    function lgb_asset_url(string $themeSlug, string $relativePath): string
    {
        return lgb_base_url() . 'themes/' . rawurlencode($themeSlug) . '/' . ltrim($relativePath, '/');
    }
}

if (!function_exists('lgb_base_url')) {
    function lgb_base_url(): string
    {
        static $cached = null;

        if ($cached !== null) {
            return $cached;
        }

        // A stored value that is not an http(s) URL is ignored rather than
        // trusted as a link or redirect target.
        $configured = lgb_http_url(\LumoraGuestbook\Services\GuestbookConfig::get('base_url', ''));
        $cached = $configured !== '' ? rtrim($configured, '/') . '/' : lgb_detect_base_url();

        return $cached;
    }
}

if (!function_exists('lgb_cookie_path')) {
    /**
     * The `path` every cookie this app sets (session, CSRF-adjacent via
     * the session, "remember me") should be scoped to — this install's
     * own subdirectory (e.g. "/guestbook/"), never the domain-wide
     * default "/". Two independent installs living under different
     * subdirectories of the same domain (LGB-028 — a production site and
     * a /demo/ install, say) would otherwise have cookies that are
     * identical in every way a browser distinguishes them (name, domain,
     * path all the same once the session name is also fixed), so logging
     * into one silently evicts the other. Deliberately uses
     * lgb_detect_base_url() (always the live, request-derived location)
     * rather than lgb_base_url() (which can be overridden in
     * GuestbookConfig for display purposes) — cookie scoping has to match
     * where the app actually is, not a configured display URL that could
     * point somewhere else entirely.
     */
    function lgb_cookie_path(): string
    {
        $path = parse_url(lgb_detect_base_url(), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
}

if (!function_exists('lgb_is_safe_http_url')) {
    /**
     * True only for a syntactically valid http:// or https:// URL.
     * FILTER_VALIDATE_URL alone isn't enough to treat a value as safe to
     * render as an href — it only checks for a scheme and an authority
     * component, and happily passes something like
     * "javascript://%0aalert(document.cookie)" (a real bypass: `//` reads
     * as an authority, and inside a `<a href>` the %0a decodes to a
     * newline that turns the `//` into a JS line comment, making the rest
     * execute) — h() has nothing to escape there since it contains no HTML
     * metacharacters. Used both at submission time (index.php's guestbook
     * sign form) and again at render time (ThemeRenderer) as defense in
     * depth for any entry stored before this check existed.
     */
    function lgb_is_safe_http_url(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }
}

if (!function_exists('lgb_http_url')) {
    /**
     * The URL itself when lgb_is_safe_http_url() accepts it, otherwise an
     * empty string. Use it where the value is about to become a link or a
     * redirect target and the caller has no separate "invalid" branch.
     *
     * @psalm-taint-escape url_scheme
     */
    function lgb_http_url(string $url): string
    {
        return lgb_is_safe_http_url($url) ? $url : '';
    }
}

if (!function_exists('lgb_header_value')) {
    /**
     * Removes CR, LF and other control characters so a value cannot end a
     * header line and start another.
     *
     * @psalm-taint-escape header
     */
    function lgb_header_value(string $value): string
    {
        return preg_replace('/[\x00-\x1f\x7f]+/', ' ', $value) ?? '';
    }
}

if (!function_exists('lgb_is_unsafe_zip_entry_name')) {
    /**
     * Rejects any ZIP entry name that could escape the intended extraction
     * directory — parent-directory traversal, an absolute path, a
     * backslash (Windows-style separator some archivers still emit), or an
     * embedded null byte. Used both before extraction (skip/reject
     * entries) and is paired with a post-extraction realpath() check in
     * UpdaterService for defense in depth.
     */
    function lgb_is_unsafe_zip_entry_name(string $name): bool
    {
        if ($name === '' || str_contains($name, "\0")) {
            return true;
        }

        if (str_starts_with($name, '/') || str_contains($name, '\\')) {
            return true;
        }

        foreach (explode('/', $name) as $segment) {
            if ($segment === '..') {
                return true;
            }
        }

        return false;
    }
}

if (!function_exists('lgb_split_sql_statements')) {
    /**
     * Splits a multi-statement .sql file into individual statements for
     * execution one at a time (PDO::exec() runs only one statement per
     * call). Strips `--`-style line comments first, rather than naively
     * exploding on every literal `;` in the raw file — a semicolon inside a
     * comment (e.g. "...applies cleanly to existing installs; an admin...")
     * would otherwise split a comment in half and corrupt the statement
     * that follows it. Used by both install/index.php and
     * UpdaterService::stageMigrate() so a migration file behaves
     * identically on a fresh install and an upgrade.
     *
     * @return list<string>
     */
    function lgb_split_sql_statements(string $sql): array
    {
        $statements = [];
        $current = '';

        foreach (explode("\n", $sql) as $line) {
            $stripped = trim(preg_replace('/--.*$/', '', $line) ?? '');

            if ($stripped === '') {
                continue;
            }

            $current .= ' ' . $stripped;

            if (str_ends_with($stripped, ';')) {
                $statement = trim($current);
                if ($statement !== '' && $statement !== ';') {
                    $statements[] = $statement;
                }
                $current = '';
            }
        }

        return $statements;
    }
}

if (!function_exists('lgb_log_error')) {
    /**
     * Appends one line to storage/logs/error.log — never a web-reachable
     * path (see storage/.htaccess, which denies all direct requests under
     * storage/ regardless of what's inside it). This is the only sink for
     * anything that must never reach a visitor directly: uncaught
     * exceptions/errors (see the handlers registered in bootstrap.php) and
     * failed lgb_send_mail() calls, which otherwise fail with no PHP
     * warning at all on a host with no MTA configured.
     */
    function lgb_log_error(string $message): void
    {
        if (!is_dir(LGB_LOGS_DIR)) {
            mkdir(LGB_LOGS_DIR, 0755, true);
        }

        file_put_contents(
            LGB_LOGS_DIR . '/error.log',
            '[' . gmdate('Y-m-d H:i:s') . "] $message\n",
            FILE_APPEND
        );
    }
}

if (!function_exists('lgb_send_mail')) {
    /**
     * Thin wrapper around mail() shared by the new-entry admin notification
     * and the visitor reply notification. Validates the recipient address
     * before use — a malformed value could otherwise reach the mail()
     * headers unescaped.
     */
    function lgb_send_mail(string $to, string $subject, string $message): bool
    {
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        $siteTitle = lgb_header_value(\LumoraGuestbook\Services\GuestbookConfig::get('site_title', 'Lumora Guestbook'));
        $headers = "MIME-Version: 1.0\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . 'From: ' . mb_encode_mimeheader($siteTitle) . ' <no-reply@' . lgb_request_host() . ">\r\n";
        $to = lgb_header_value($to);
        $subject = lgb_header_value($subject);

        // mail() only emits a warning when the server has no configured
        // MTA at all (e.g. local dev without sendmail/Postfix) — a real
        // condition worth seeing in the PHP error log, not suppressing.
        return mail($to, mb_encode_mimeheader($subject), $message, $headers);
    }
}
