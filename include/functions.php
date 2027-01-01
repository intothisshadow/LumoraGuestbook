<?php

declare(strict_types=1);

/**
 * Stateless utilities only. Anything with business logic or a database query
 * belongs in include/services/ instead.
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
     * Escapes for HTML at render time; entries are stored raw.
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

if (!function_exists('lgb_input_string')) {
    /**
     * A text field from $_GET or $_POST. A name like "field[]" makes PHP
     * deliver an array, which a cast would turn into "Array" or record #1.
     */
    function lgb_input_string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}

if (!function_exists('lgb_csrf_token')) {
    /**
     * Requires an active session.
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
    function lgb_csrf_verify(mixed $submittedToken): bool
    {
        if (empty($_SESSION['csrf_token']) || !is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        return hash_equals($_SESSION['csrf_token'], $submittedToken);
    }
}

if (!function_exists('lgb_is_https')) {
    /**
     * Decides the `secure` flag on cookies. Browsers silently drop a secure
     * cookie sent over plain HTTP, so it can't simply always be on.
     */
    function lgb_is_https(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }
}

if (!function_exists('lgb_client_ip')) {
    /**
     * Reads REMOTE_ADDR only. Trusting X-Forwarded-For without a list of
     * trusted proxies would let a visitor spoof their way around bans and
     * rate limits.
     */
    function lgb_client_ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}

if (!function_exists('lgb_lock_down_config_file_permissions')) {
    /**
     * Call after every write to config/config.php. New files are usually
     * world-readable, which on shared hosting exposes the database password
     * to other accounts; .htaccess only blocks web requests.
     *
     * Failure is logged, not fatal, because some hosts don't allow chmod().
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
     * Packs an address into the VARBINARY(16) form used in the database, so
     * IPv4 and IPv6 share one column.
     */
    function lgb_ip_to_binary(string $ip): ?string
    {
        // inet_pton() raises a warning on invalid input.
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
     * Scopes cookies to this install's own subdirectory, so two installs on
     * one domain don't sign each other out.
     *
     * Uses the detected URL, not lgb_base_url(): the configured override may
     * point somewhere other than where the app actually runs.
     */
    function lgb_cookie_path(): string
    {
        $path = parse_url(lgb_detect_base_url(), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }
}

if (!function_exists('lgb_is_safe_http_url')) {
    /**
     * True only for a valid http:// or https:// URL.
     *
     * The scheme check matters: FILTER_VALIDATE_URL accepts
     * "javascript://%0aalert(1)", which runs when used as a link, and h()
     * finds nothing in it to escape.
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
     * The URL when lgb_is_safe_http_url() accepts it, otherwise an empty
     * string. Use it for any value about to become a link or redirect.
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
     * True for a ZIP entry name that could escape the extraction directory.
     * UpdaterService also checks the real paths after extracting.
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
     * Splits a migration file into single statements. Line comments are
     * removed first, because a semicolon inside one would otherwise break the
     * statement after it. A statement must end at the end of a line.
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
     * For details that must never reach a visitor. storage/.htaccess blocks
     * web access to the log.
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
     * Returns false on failure without logging it; callers log their own
     * context, since PHP 8.4 and older give no warning.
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

        // PHP 8.5+ also raises a warning when sendmail fails. Left visible
        // on purpose: bootstrap.php logs it, and it carries the exit code.
        return mail($to, mb_encode_mimeheader($subject), $message, $headers);
    }
}
