<?php

declare(strict_types=1);

/**
 * Staged self-update pipeline: preflight, download, verify, backup,
 * extract, validate, replace, migrate, cleanup. Each stage is a separate
 * method so the admin UI can drive them one AJAX call at a time with
 * visible progress, matching Lumora Gallery's UpdaterService. Scoped down
 * for Guestbook's much smaller footprint: no plugin/theme-preservation
 * options, no obsolete-file manifest tracking, and file rollback is not
 * implemented (only config + database are restored on failure) — the
 * same limitation Gallery's updater documents, carried over deliberately
 * rather than half-building a feature this project can't yet verify works.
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

use LumoraGuestbook\Db\GuestbookDB;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

final class UpdaterService
{
    private const LOCK_FILE = 'lock.json';
    private const LOG_FILE = 'update.log';
    private const MAX_UPLOAD_ENTRIES = 20000;
    private const MAX_UPLOAD_UNCOMPRESSED_SIZE = 500 * 1024 * 1024;
    private const MIN_FREE_DISK_BYTES = 30 * 1024 * 1024;

    /**
     * Deliberately not ";\n" — ordinary guestbook message text can contain
     * that exact sequence, which would otherwise split a backup dump mid
     * statement. This string is specific enough that a visitor's message
     * landing on it by accident is not a realistic concern; a visitor
     * deliberately typing it could make a rollback restore incompletely,
     * but couldn't inject SQL (values are still PDO::quote()-escaped
     * independently of this split).
     */
    private const BACKUP_STATEMENT_DELIMITER = '--LGB-BACKUP-STATEMENT-BREAK--';

    /** Stages that have started touching the live install — rollback is only offered once one of these has begun. */
    private const DESTRUCTIVE_STAGES = ['replace', 'migrate', 'cleanup'];

    private function __construct()
    {
    }

    private static function ensureStorageDir(): void
    {
        if (!is_dir(LGB_UPDATES_DIR)) {
            mkdir(LGB_UPDATES_DIR, 0755, true);
        }

        $htaccess = LGB_UPDATES_DIR . '/.htaccess';
        if (!is_file($htaccess)) {
            file_put_contents($htaccess, "Require all denied\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n");
        }
    }

    private static function log(string $line): void
    {
        self::ensureStorageDir();
        file_put_contents(
            LGB_UPDATES_DIR . '/' . self::LOG_FILE,
            '[' . gmdate('Y-m-d H:i:s') . "] $line\n",
            FILE_APPEND
        );
    }

    /** @return array<string, mixed>|null */
    public static function currentLock(): ?array
    {
        $path = LGB_UPDATES_DIR . '/' . self::LOCK_FILE;
        if (!is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $lock
     */
    private static function writeLock(array $lock): void
    {
        self::ensureStorageDir();
        file_put_contents(LGB_UPDATES_DIR . '/' . self::LOCK_FILE, json_encode($lock, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    }

    private static function releaseLock(): void
    {
        $path = LGB_UPDATES_DIR . '/' . self::LOCK_FILE;
        if (is_file($path)) {
            unlink($path);
        }
    }

    public static function isDestructiveStage(string $stage): bool
    {
        return in_array($stage, self::DESTRUCTIVE_STAGES, true);
    }

    /**
     * A standing diagnostic view, distinct from stagePreflight() — that
     * method only runs as part of an actual update session and requires a
     * lock to exist first. This can be checked any time, with no session
     * required, so an admin can spot a problem (e.g. a full disk) before
     * it ever gets in the way of an update.
     *
     * @return list<array{label: string, ok: bool, detail: string}>
     */
    public static function systemStatus(): array
    {
        $checks = [];

        $checks[] = [
            'label' => 'PHP version',
            'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
            'detail' => PHP_VERSION,
        ];

        $checks[] = [
            'label' => 'ZipArchive extension',
            'ok' => class_exists(ZipArchive::class),
            'detail' => class_exists(ZipArchive::class) ? 'Available' : 'Not available',
        ];

        $urlFopen = filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);
        $checks[] = [
            'label' => 'Remote downloads (allow_url_fopen)',
            'ok' => $urlFopen,
            'detail' => $urlFopen ? 'Enabled' : 'Disabled — GitHub-based updates will not work, only manual ZIP upload',
        ];

        $rootWritable = is_writable(LGB_ROOT);
        $checks[] = [
            'label' => 'Application root writable',
            'ok' => $rootWritable,
            'detail' => $rootWritable ? LGB_ROOT : LGB_ROOT . ' is not writable by the web server',
        ];

        self::ensureStorageDir();
        $updatesWritable = is_writable(LGB_UPDATES_DIR);
        $checks[] = [
            'label' => 'storage/updates/ writable',
            'ok' => $updatesWritable,
            'detail' => $updatesWritable ? 'Writable' : 'Not writable — downloads and backups will fail',
        ];

        $free = disk_free_space(LGB_ROOT);
        $freeOk = $free === false || $free >= self::MIN_FREE_DISK_BYTES;
        $checks[] = [
            'label' => 'Free disk space',
            'ok' => $freeOk,
            'detail' => $free === false ? 'Could not be determined' : number_format($free / 1024 / 1024, 0) . ' MB free',
        ];

        return $checks;
    }

    /**
     * A standing, read-only view of the schema/migration state for the
     * Updates page summary card — distinct from stageMigrate() itself,
     * which mutates the database and only ever runs mid-update.
     * `total`/`pending` are only knowable while install/migrations/
     * happens to still be on disk. That is **not** the normal state for
     * this project: install/ deletes itself after a successful install
     * (see CLAUDE.md's "Never Run the Installer Against the Live Source
     * Tree"), so on a properly locked-down site both come back null
     * rather than a false "up to date"/"N pending" claim this method has
     * no way to actually verify.
     *
     * @return array{applied: int, total: int|null, pending: int|null}
     */
    public static function migrationStatus(): array
    {
        $pdo = GuestbookDB::connection();
        $tableExists = (bool) $pdo->query("SHOW TABLES LIKE 'lgb_migrations'")->fetchColumn();

        // No tracking table yet means either a pre-tracking install (the
        // baseline schema is definitely applied, since the app is running
        // at all) or install/ has already been removed and there is
        // nothing left to enumerate — either way, at least the baseline
        // migration is in place, matching stageMigrate()'s own backfill
        // assumption.
        $applied = $tableExists
            ? (int) $pdo->query('SELECT COUNT(*) FROM lgb_migrations')->fetchColumn()
            : 1;

        $migrationsDir = LGB_INSTALL_DIR . '/migrations';
        if (!is_dir($migrationsDir)) {
            return ['applied' => $applied, 'total' => null, 'pending' => null];
        }

        $total = count(array_filter(scandir($migrationsDir) ?: [], static fn (string $f): bool => str_ends_with($f, '.sql')));

        return ['applied' => $applied, 'total' => $total, 'pending' => max(0, $total - $applied)];
    }

    /**
     * Dispatches a single named stage, used by the AJAX endpoint. Returns
     * a uniform result shape and never lets an exception escape — a
     * failure is reported as data, not a 500, so the client-side progress
     * UI can show it and offer rollback/abort.
     *
     * @return array{success: bool, stage: string, message: string, done: bool}
     */
    public static function runStage(string $stage): array
    {
        $method = match ($stage) {
            'preflight' => 'stagePreflight',
            'download' => 'stageDownload',
            'verify' => 'stageVerify',
            'backup' => 'stageBackup',
            'extract' => 'stageExtract',
            'validate' => 'stageValidate',
            'replace' => 'stageReplace',
            'migrate' => 'stageMigrate',
            'cleanup' => 'stageCleanup',
            default => null,
        };

        if ($method === null) {
            return ['success' => false, 'stage' => $stage, 'message' => 'Unknown stage.', 'done' => false];
        }

        try {
            $message = self::$method();
            self::log("OK [$stage] $message");
            $lock = self::currentLock();
            if ($lock !== null) {
                $lock['last_stage'] = $stage;
                self::writeLock($lock);
            }

            return ['success' => true, 'stage' => $stage, 'message' => $message, 'done' => $stage === 'cleanup'];
        } catch (\Throwable $e) {
            self::log("FAIL [$stage] " . $e->getMessage());
            $lock = self::currentLock();
            if ($lock !== null) {
                $lock['failed_stage'] = $stage;
                self::writeLock($lock);
            }

            return ['success' => false, 'stage' => $stage, 'message' => $e->getMessage(), 'done' => false];
        }
    }

    /**
     * Starts a new update session targeting a specific release (from
     * UpdateService's cached status) and writes the initial lock file.
     * Called once, before the first `runStage('preflight')` call.
     *
     * @param array{version: string, download_url: string|null, download_name: string|null, sha256_url: string|null} $release
     */
    public static function begin(array $release): void
    {
        if (self::currentLock() !== null) {
            throw new RuntimeException('An update is already in progress. Abort it first if it is stuck.');
        }

        if ($release['download_url'] === null) {
            throw new RuntimeException('This release has no downloadable ZIP asset.');
        }

        self::writeLock([
            'source' => 'github',
            'version' => $release['version'],
            'download_url' => $release['download_url'],
            // Both values trace back to GitHub release data, which this app
            // doesn't control and shouldn't trust in a filesystem path.
            'download_name' => UpdateInputGuard::archiveName($release['download_name'] ?? '')
                ?? self::archiveFilename($release['version']),
            'sha256_url' => $release['sha256_url'],
            // Not knowable from GitHub's release metadata alone — populated
            // once stageValidate() has extracted and read the release's own
            // version.php out of the downloaded archive.
            'min_php_required' => null,
            'started_at' => time(),
            'last_stage' => null,
            'failed_stage' => null,
        ]);

        self::log('Update session started for v' . $release['version'] . ' (source: github)');
    }

    /**
     * Manual-ZIP-upload entry point. Validates and stages the uploaded
     * file, then writes a lock equivalent to what begin() would for a
     * GitHub release — everything from the download stage onward runs the
     * same code either way, since download() just finds the archive
     * already in place and skips re-fetching it.
     *
     * @param array{tmp_name: string, name: string, error: int, size: int} $file
     */
    public static function beginFromUpload(array $file): void
    {
        if (self::currentLock() !== null) {
            throw new RuntimeException('An update is already in progress. Abort it first if it is stuck.');
        }

        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new RuntimeException('Upload failed. Please choose the ZIP file again.');
        }

        $zip = new ZipArchive();
        if ($zip->open($file['tmp_name'], ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('That file is not a valid ZIP archive.');
        }

        if ($zip->numFiles > self::MAX_UPLOAD_ENTRIES) {
            $zip->close();
            throw new RuntimeException('That archive has too many files to be a legitimate release.');
        }

        $uncompressedTotal = 0;
        $versionPhpContents = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }

            if (lgb_is_unsafe_zip_entry_name($stat['name'])) {
                $zip->close();
                throw new RuntimeException('That archive contains an unsafe file path and was rejected.');
            }

            $uncompressedTotal += $stat['size'];
            if ($uncompressedTotal > self::MAX_UPLOAD_UNCOMPRESSED_SIZE) {
                $zip->close();
                throw new RuntimeException('That archive is larger than allowed for a manual upload.');
            }

            if (str_ends_with($stat['name'], '/version.php') || $stat['name'] === 'version.php') {
                $versionPhpContents = $zip->getFromIndex($i);
            }
        }

        $meta = $versionPhpContents !== null ? self::parseVersionMeta($versionPhpContents) : ['version' => null, 'min_php' => null];

        if ($meta['version'] === null) {
            $zip->close();
            throw new RuntimeException('Could not find a valid version.php in the uploaded archive.');
        }

        $version = $meta['version'];
        $zip->close();

        if ($meta['min_php'] !== null && version_compare(PHP_VERSION, $meta['min_php'], '<')) {
            throw new RuntimeException("This release requires PHP {$meta['min_php']} or newer; this server is running PHP " . PHP_VERSION . '.');
        }

        self::ensureStorageDir();
        $destination = LGB_UPDATES_DIR . '/' . self::archiveFilename($version);

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            throw new RuntimeException('Could not move the uploaded file into place.');
        }

        self::writeLock([
            'source' => 'upload',
            'version' => $version,
            'download_url' => null,
            'download_name' => self::archiveFilename($version),
            'sha256_url' => null,
            'min_php_required' => $meta['min_php'],
            'started_at' => time(),
            'last_stage' => null,
            'failed_stage' => null,
        ]);

        self::log("Update session started for v$version (source: manual upload)");
    }

    public static function abort(): void
    {
        self::log('Update session aborted by admin.');
        self::releaseLock();
    }

    /**
     * Path of an archive inside storage/updates/. The name comes from the
     * lock file or release data, so it is re-validated here.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape ssrf
     */
    private static function archivePath(string $name): string
    {
        $safe = UpdateInputGuard::archiveName($name)
            ?? throw new RuntimeException('The update session holds an invalid archive file name.');

        return LGB_UPDATES_DIR . '/' . $safe;
    }

    private static function archiveFilename(string $version): string
    {
        return 'lumora-guestbook-v' . preg_replace('/[^0-9A-Za-z.\-]/', '', $version) . '.zip';
    }

    /**
     * Reads `version` and `min_php` out of a version.php file's raw source
     * via regex — deliberately never `include`d/executed, since the file
     * comes from an uploaded or downloaded archive that hasn't been
     * validated yet at the point this is normally called. `min_php` is
     * optional in that convention (older releases won't have it), so a
     * missing match is not an error.
     *
     * @return array{version: string|null, min_php: string|null}
     */
    private static function parseVersionMeta(string $versionPhpContents): array
    {
        $version = null;
        if (preg_match("/'version'\\s*=>\\s*'([0-9][0-9A-Za-z.\\-]*)'/", $versionPhpContents, $m)) {
            $version = $m[1];
        }

        $minPhp = null;
        if (preg_match("/'min_php'\\s*=>\\s*'([0-9][0-9A-Za-z.\\-]*)'/", $versionPhpContents, $m)) {
            $minPhp = $m[1];
        }

        return ['version' => $version, 'min_php' => $minPhp];
    }

    /** @return array<string, mixed> */
    private static function lockOrFail(): array
    {
        $lock = self::currentLock();
        if ($lock === null) {
            throw new RuntimeException('No update session in progress. Start one first.');
        }

        return $lock;
    }

    // ── Stages ──────────────────────────────────────────────────────────

    private static function stagePreflight(): string
    {
        self::lockOrFail();

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('The PHP ZipArchive extension is required and is not available.');
        }

        if (version_compare(PHP_VERSION, '8.2.0', '<')) {
            throw new RuntimeException('PHP 8.2 or newer is required (running ' . PHP_VERSION . ').');
        }

        // LGB_ROOT is this application's own running directory, so it's
        // always a valid, accessible path — disk_free_space() failing here
        // isn't a realistic case, but no @ suppression regardless (see
        // CLAUDE.md's Error Handling section).
        $free = disk_free_space(LGB_ROOT);
        if ($free !== false && $free < self::MIN_FREE_DISK_BYTES) {
            throw new RuntimeException('Not enough free disk space to safely download and extract an update.');
        }

        if (!is_writable(LGB_ROOT)) {
            throw new RuntimeException('The application root is not writable by the web server.');
        }

        return 'Environment checks passed.';
    }

    private static function stageDownload(): string
    {
        $lock = self::lockOrFail();
        self::ensureStorageDir();

        $path = self::archivePath((string) $lock['download_name']);

        if (is_file($path) && filesize($path) > 0) {
            return 'Archive already downloaded, skipping.';
        }

        if ($lock['download_url'] === null) {
            throw new RuntimeException('No download URL recorded for this update session.');
        }

        $bytes = self::downloadToFile($lock['download_url'], $path);

        GuestbookConfig::set('update_last_download', json_encode([
            'version' => $lock['version'],
            'path' => $path,
            'size' => $bytes,
            'at' => time(),
        ], JSON_THROW_ON_ERROR));

        return 'Downloaded ' . number_format($bytes / 1024 / 1024, 1) . ' MB.';
    }

    private static function stageVerify(): string
    {
        $lock = self::lockOrFail();
        $path = self::archivePath((string) $lock['download_name']);

        return self::verifyArchive($path, basename($path), $lock['sha256_url'] ?? null);
    }

    /**
     * Core download logic shared by stageDownload() (part of an update
     * session, driven by the lock file) and redownloadRelease() (a
     * standalone action with no session at all). Returns the byte count
     * written; throws on any failure and cleans up a partial file first.
     */
    private static function downloadToFile(string $url, string $destinationPath): int
    {
        $context = stream_context_create(['http' => ['timeout' => 120, 'follow_location' => 1, 'header' => "User-Agent: LumoraGuestbook-Updater\r\n"]]);

        set_error_handler(static function (int $severity, string $message): bool {
            throw new RuntimeException($message, $severity);
        });

        try {
            $source = fopen($url, 'rb', false, $context);
            if ($source === false) {
                throw new RuntimeException('Could not open the download URL.');
            }

            $destination = fopen($destinationPath, 'wb');
            if ($destination === false) {
                fclose($source);
                throw new RuntimeException('Could not write the downloaded file to storage/updates/.');
            }

            $bytes = stream_copy_to_stream($source, $destination);
            fclose($source);
            fclose($destination);
        } catch (RuntimeException $e) {
            if (is_file($destinationPath)) {
                unlink($destinationPath);
            }
            throw new RuntimeException('Download failed: ' . $e->getMessage());
        } finally {
            restore_error_handler();
        }

        if ($bytes === false || $bytes === 0) {
            if (is_file($destinationPath)) {
                unlink($destinationPath);
            }
            throw new RuntimeException('Downloaded file was empty.');
        }

        return $bytes;
    }

    /**
     * Core verify logic shared by stageVerify() and redownloadRelease().
     * Checks the file is a structurally valid ZIP, then checksums it
     * against $sha256Url when one is provided.
     */
    private static function verifyArchive(string $path, string $fileName, ?string $sha256Url): string
    {
        if (!is_file($path)) {
            throw new RuntimeException('Downloaded archive is missing.');
        }

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CHECKCONS) !== true) {
            throw new RuntimeException('The downloaded file is not a valid ZIP archive.');
        }
        $zip->close();

        if ($sha256Url === null) {
            return 'No checksum published for this release — skipped (structure check passed).';
        }

        try {
            $sums = self::httpGet($sha256Url);
        } catch (\Throwable) {
            return 'Could not fetch the published checksum — skipped (structure check passed).';
        }

        $expected = null;
        foreach (preg_split('/\r?\n/', trim($sums)) ?: [] as $line) {
            if (preg_match('/^([0-9a-f]{64})\s+\*?\s*(.+)$/i', trim($line), $m) && trim($m[2]) === $fileName) {
                $expected = strtolower($m[1]);
                break;
            }
        }

        if ($expected === null) {
            return 'Checksum file did not list this asset — skipped (structure check passed).';
        }

        $actual = hash_file('sha256', $path);
        if ($actual === false || !hash_equals($expected, $actual)) {
            throw new RuntimeException('Checksum mismatch — the downloaded file may be corrupt or tampered with.');
        }

        return 'Checksum verified.';
    }

    /**
     * Downloads and verifies a release's archive without starting a full
     * update session — lets an admin fetch it ahead of time (e.g. on a
     * slow connection) and see the checksum/size before committing to an
     * install. Uses the same standard archive path a real update session
     * would use, so a later "Update Now" click finds it already there and
     * skips re-downloading, exactly like resuming an interrupted session.
     *
     * @param array{version: string, download_url: string|null, download_name: string|null, sha256_url: string|null} $release
     * @return array{version: string, size: int, sha256: string, seconds: float, path: string, min_php: string|null, php_compatible: bool}
     */
    public static function redownloadRelease(array $release): array
    {
        if (self::currentLock() !== null) {
            throw new RuntimeException('An update session is already in progress — finish, roll back, or abort it first.');
        }

        if ($release['download_url'] === null) {
            throw new RuntimeException('This release has no downloadable ZIP asset.');
        }

        self::ensureStorageDir();

        $path = self::archivePath($release['download_name'] ?? self::archiveFilename($release['version']));
        $fileName = basename($path);

        $started = microtime(true);

        if (is_file($path)) {
            unlink($path);
        }

        $size = self::downloadToFile($release['download_url'], $path);
        self::verifyArchive($path, $fileName, $release['sha256_url']);

        $sha256 = hash_file('sha256', $path);
        $minPhp = self::peekMinPhp($path);

        self::log("Re-downloaded v{$release['version']} ($size bytes) for review.");

        return [
            'version' => $release['version'],
            'size' => $size,
            'sha256' => $sha256 !== false ? $sha256 : '',
            'seconds' => round(microtime(true) - $started, 1),
            'path' => $path,
            'min_php' => $minPhp,
            'php_compatible' => $minPhp === null || version_compare(PHP_VERSION, $minPhp, '>='),
        ];
    }

    /**
     * Reads `min_php` out of a downloaded (not yet extracted or replaced)
     * archive's version.php, for the "Re-download Release" preview — a
     * best-effort look, never blocking: an unreadable/missing version.php
     * just means the compatibility check can't be shown yet, not an error,
     * since the real enforcement happens later in stageValidate().
     */
    private static function peekMinPhp(string $archivePath): ?string
    {
        $zip = new ZipArchive();
        if ($zip->open($archivePath, ZipArchive::RDONLY) !== true) {
            return null;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name !== false && (str_ends_with($name, '/version.php') || $name === 'version.php')) {
                $contents = $zip->getFromIndex($i);
                $zip->close();

                return $contents !== false ? self::parseVersionMeta($contents)['min_php'] : null;
            }
        }

        $zip->close();

        return null;
    }

    private static function httpGet(string $url): string
    {
        $context = stream_context_create(['http' => ['timeout' => 15, 'header' => "User-Agent: LumoraGuestbook-Updater\r\n"]]);

        set_error_handler(static function (int $severity, string $message): bool {
            throw new RuntimeException($message, $severity);
        });

        try {
            $result = file_get_contents($url, false, $context);
        } finally {
            restore_error_handler();
        }

        if ($result === false) {
            throw new RuntimeException("Could not fetch $url");
        }

        return $result;
    }

    private static function stageBackup(): string
    {
        self::lockOrFail();
        self::ensureStorageDir();

        $backupDir = LGB_UPDATES_DIR . '/backup';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        if (is_file(LGB_CONFIG_FILE)) {
            copy(LGB_CONFIG_FILE, $backupDir . '/config.php.bak');
        }

        [$sql, $tableCount] = self::buildDatabaseDump();

        if (file_put_contents($backupDir . '/database.sql', $sql) === false) {
            throw new RuntimeException('Could not write the database backup file.');
        }

        return "Backed up config.php and $tableCount database table(s).";
    }

    /**
     * Builds a full SQL dump of every `lgb_%` table (DROP + CREATE +
     * INSERT statements), shared by the automatic pre-update backup
     * (stageBackup()) and the on-demand Full Backup feature
     * (createFullBackup()). Statements are joined with
     * BACKUP_STATEMENT_DELIMITER, not ";\n" — see that constant's
     * docblock for why.
     *
     * @return array{0: string, 1: int} SQL text, table count
     */
    private static function buildDatabaseDump(): array
    {
        $pdo = GuestbookDB::connection();
        $tables = $pdo->query("SHOW TABLES LIKE 'lgb\\_%'")->fetchAll(PDO::FETCH_COLUMN);

        $statements = ['SET FOREIGN_KEY_CHECKS=0'];

        foreach ($tables as $table) {
            $createRow = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
            $createStatement = $createRow['Create Table'] ?? null;
            if ($createStatement === null) {
                continue;
            }

            $statements[] = "DROP TABLE IF EXISTS `$table`";
            $statements[] = $createStatement;

            $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as $row) {
                $columns = array_map(static fn (string $c): string => "`$c`", array_keys($row));
                $values = array_map(static fn ($v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($row));
                $statements[] = "INSERT INTO `$table` (" . implode(',', $columns) . ') VALUES (' . implode(',', $values) . ')';
            }
        }

        $statements[] = 'SET FOREIGN_KEY_CHECKS=1';

        $sql = "-- Lumora Guestbook backup — " . gmdate('c') . "\n"
            . implode("\n" . self::BACKUP_STATEMENT_DELIMITER . "\n", $statements);

        return [$sql, count($tables)];
    }

    private static function stageExtract(): string
    {
        $lock = self::lockOrFail();
        $archivePath = self::archivePath((string) $lock['download_name']);
        $extractDir = LGB_UPDATES_DIR . '/extract';

        self::removeDirectory($extractDir);
        mkdir($extractDir, 0755, true);

        $zip = new ZipArchive();
        if ($zip->open($archivePath) !== true) {
            throw new RuntimeException('Could not open the archive for extraction.');
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name === false) {
                continue;
            }
            if (lgb_is_unsafe_zip_entry_name($name)) {
                $zip->close();
                self::removeDirectory($extractDir);
                throw new RuntimeException('Archive contains an unsafe file path — aborted for safety.');
            }
        }

        if (!$zip->extractTo($extractDir)) {
            $zip->close();
            throw new RuntimeException('Extraction failed.');
        }
        $zip->close();

        // Defense in depth beyond the filename check above: confirm every
        // extracted file's real, resolved path is actually inside the
        // extraction directory (guards against symlink or normalization
        // tricks the filename-only check can't catch).
        $realExtractDir = realpath($extractDir);
        if ($realExtractDir === false) {
            throw new RuntimeException('Could not resolve the extraction directory.');
        }

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($extractDir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $item) {
            $real = realpath($item->getPathname());
            if ($real === false || !str_starts_with($real, $realExtractDir)) {
                self::removeDirectory($extractDir);
                throw new RuntimeException('A file escaped the extraction directory — aborted for safety.');
            }
        }

        return 'Archive extracted.';
    }

    private static function stageValidate(): string
    {
        $extractDir = LGB_UPDATES_DIR . '/extract';
        $releaseRoot = self::findReleaseRoot($extractDir);

        if ($releaseRoot === null) {
            throw new RuntimeException('Could not locate version.php within the extracted archive.');
        }

        foreach (['bootstrap.php', 'include/services', 'admin', 'index.php'] as $required) {
            if (!file_exists($releaseRoot . '/' . $required)) {
                throw new RuntimeException("Extracted release is missing required path: $required");
            }
        }

        // version.php is read as raw text, never `include`d — this is
        // still an unreplaced release archive at this point, only one
        // step past the path-traversal checks in stageExtract().
        $meta = self::parseVersionMeta((string) file_get_contents($releaseRoot . '/version.php'));

        $lock = self::lockOrFail();
        $lock['release_root'] = $releaseRoot;
        $lock['min_php_required'] = $meta['min_php'];
        self::writeLock($lock);

        if ($meta['min_php'] !== null && version_compare(PHP_VERSION, $meta['min_php'], '<')) {
            throw new RuntimeException(
                "This release requires PHP {$meta['min_php']} or newer; this server is running PHP "
                . PHP_VERSION . '. Upgrade PHP before installing this update — no application files have been changed.'
            );
        }

        return $meta['min_php'] !== null
            ? "Extracted release structure looks valid (requires PHP {$meta['min_php']}+, compatible)."
            : 'Extracted release structure looks valid.';
    }

    private static function findReleaseRoot(string $dir, int $depth = 0): ?string
    {
        if (is_file($dir . '/version.php')) {
            return $dir;
        }

        if ($depth >= 2) {
            return null;
        }

        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || !is_dir($dir . '/' . $entry)) {
                continue;
            }
            $found = self::findReleaseRoot($dir . '/' . $entry, $depth + 1);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function stageReplace(): string
    {
        $lock = self::lockOrFail();
        $releaseRoot = $lock['release_root'] ?? null;

        if ($releaseRoot === null || !is_dir($releaseRoot)) {
            throw new RuntimeException('No validated release to replace with — run the validate stage first.');
        }

        // Never overwritten: this install's own database credentials and
        // runtime state (sessions, logs, the update system's own working
        // files, including the backup just taken).
        $preserve = ['config', 'storage'];

        $copied = self::copyDirectory($releaseRoot, LGB_ROOT, $preserve);

        return "Replaced application files ($copied file(s) copied).";
    }

    /**
     * @param list<string> $preserveTopLevel
     */
    private static function copyDirectory(string $source, string $destination, array $preserveTopLevel): int
    {
        $count = 0;
        $entries = scandir($source) ?: [];

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if (in_array($entry, $preserveTopLevel, true)) {
                continue;
            }

            $sourcePath = "$source/$entry";
            $destinationPath = "$destination/$entry";

            if (is_dir($sourcePath)) {
                if (!is_dir($destinationPath)) {
                    mkdir($destinationPath, 0755, true);
                }
                $count += self::copyDirectory($sourcePath, $destinationPath, []);
            } else {
                if (!copy($sourcePath, $destinationPath)) {
                    throw new RuntimeException("Could not copy file into place: $entry");
                }
                $count++;
            }
        }

        return $count;
    }

    private static function stageMigrate(): string
    {
        $pdo = GuestbookDB::connection();
        $pdo->exec('CREATE TABLE IF NOT EXISTS `lgb_migrations` (
            `filename` VARCHAR(255) NOT NULL,
            `applied_at` DATETIME NOT NULL,
            PRIMARY KEY (`filename`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

        $applied = $pdo->query('SELECT filename FROM lgb_migrations')->fetchAll(PDO::FETCH_COLUMN);

        // A working install already has the baseline schema — seed it as
        // applied rather than re-running (its CREATE TABLE statements are
        // idempotent either way, but skipping is cleaner and faster).
        if ($applied === [] && is_file(LGB_INSTALL_DIR . '/migrations/001_initial_schema.sql')) {
            $stmt = $pdo->prepare('INSERT INTO lgb_migrations (filename, applied_at) VALUES (:f, :a)');
            $stmt->execute(['f' => '001_initial_schema.sql', 'a' => gmdate('Y-m-d H:i:s')]);
            $applied[] = '001_initial_schema.sql';
        }

        $migrationsDir = LGB_INSTALL_DIR . '/migrations';
        if (!is_dir($migrationsDir)) {
            return 'No migrations directory in this release — nothing to run.';
        }

        $files = array_filter(scandir($migrationsDir) ?: [], static fn (string $f): bool => str_ends_with($f, '.sql'));
        sort($files);

        $ran = 0;
        foreach ($files as $file) {
            if (in_array($file, $applied, true)) {
                continue;
            }

            $sql = (string) file_get_contents("$migrationsDir/$file");
            foreach (lgb_split_sql_statements($sql) as $statement) {
                $pdo->exec($statement);
            }

            $stmt = $pdo->prepare('INSERT INTO lgb_migrations (filename, applied_at) VALUES (:f, :a)');
            $stmt->execute(['f' => $file, 'a' => gmdate('Y-m-d H:i:s')]);
            $ran++;
        }

        return $ran === 0 ? 'No new migrations to run.' : "Ran $ran new migration(s).";
    }

    private static function stageCleanup(): string
    {
        $lock = self::lockOrFail();

        self::removeDirectory(LGB_UPDATES_DIR . '/extract');

        $archivePath = self::archivePath((string) $lock['download_name']);
        if (is_file($archivePath)) {
            unlink($archivePath);
        }

        if (function_exists('opcache_reset')) {
            opcache_reset();
        }

        // A fresh install/ directory reappears after replace() copies the
        // release's own install/ back onto LGB_ROOT — auto-remove it here
        // rather than leaving an admin to notice admin_installer_warning()
        // and click through manually every single update.
        if (is_dir(LGB_INSTALL_DIR)) {
            self::removeDirectory(LGB_INSTALL_DIR);
        }

        // Same reasoning, for the same reason, as install/ above:
        // reset-password.php ships in every release and reappears here
        // after replace() copies it back onto LGB_ROOT even if this admin
        // had already deleted their own copy (used or not) — leaving an
        // unauthenticated emergency reset script sitting on the server
        // after every single update would defeat the point of deleting it
        // in the first place. See admin_reset_script_warning() for the
        // (rare) case a running update didn't just handle this — e.g. an
        // update applied by some path other than UpdaterService.
        $resetScriptPath = LGB_ROOT . '/reset-password.php';
        if (is_file($resetScriptPath)) {
            unlink($resetScriptPath);
        }

        self::recordHistory($lock['version'], true, 'Updated successfully.');
        self::releaseLock();

        return 'Cleanup complete.';
    }

    /**
     * Restores config.php and the database from the pre-update backup.
     * Does not restore files replaced by stageReplace() — see this class's
     * docblock. Only meaningful once stageBackup() has actually run.
     */
    public static function rollback(): string
    {
        $lock = self::lockOrFail();
        $backupDir = LGB_UPDATES_DIR . '/backup';

        if (!is_file($backupDir . '/database.sql')) {
            throw new RuntimeException('No backup found to roll back to.');
        }

        if (is_file($backupDir . '/config.php.bak')) {
            copy($backupDir . '/config.php.bak', LGB_CONFIG_FILE);
            lgb_lock_down_config_file_permissions();
        }

        $pdo = GuestbookDB::connection();
        $sql = (string) file_get_contents($backupDir . '/database.sql');

        // Split on the fixed delimiter written by stageBackup(), not on
        // ";\n" — see BACKUP_STATEMENT_DELIMITER's docblock for why.
        foreach (explode(self::BACKUP_STATEMENT_DELIMITER, $sql) as $chunk) {
            $lines = array_filter(
                explode("\n", $chunk),
                static fn (string $line): bool => !str_starts_with(trim($line), '--')
            );
            $statement = trim(implode("\n", $lines));

            if ($statement !== '') {
                $pdo->exec($statement);
            }
        }

        self::log('Rolled back to pre-update backup for v' . ($lock['version'] ?? 'unknown'));
        self::recordHistory($lock['version'] ?? 'unknown', false, 'Rolled back after a failed update.');
        self::releaseLock();

        return 'Rolled back config and database to the pre-update backup.';
    }

    private static function recordHistory(string $version, bool $success, string $message): void
    {
        $history = json_decode(GuestbookConfig::get('update_history', '[]'), true);
        if (!is_array($history)) {
            $history = [];
        }

        array_unshift($history, [
            'version' => $version,
            'success' => $success,
            'message' => $message,
            'at' => time(),
        ]);

        GuestbookConfig::set('update_history', json_encode(array_slice($history, 0, 10), JSON_THROW_ON_ERROR));
    }

    // ── Full Backups ─────────────────────────────────────────────────────
    //
    // On-demand whole-codebase + database snapshots, separate from the
    // lightweight automatic backup stageBackup() takes before every
    // update. That automatic backup only covers config.php + the
    // database, which is enough for rollback() to restore state after a
    // failed update, but it explicitly does NOT cover file changes — this
    // is the actual "keep your own server-level backup" safety net the
    // rest of this class's docblock points admins toward, made real
    // instead of staying a prose-only suggestion.

    public const FULL_BACKUP_RETENTION = 3;

    private static function fullBackupsDir(): string
    {
        $dir = LGB_UPDATES_DIR . '/full-backups';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        return $dir;
    }

    /**
     * Builds a single ZIP containing every file under LGB_ROOT except
     * three storage/ subdirectories that don't belong in a codebase+data
     * backup: storage/updates/ (backing up its own in-progress downloads
     * and prior backups would be wasteful and self-referential),
     * storage/sessions/ (live session files are meaningless after a
     * restore, may not even be readable by whichever user runs a backup
     * outside the normal web-server-owns-everything case, and downloading
     * another admin's active session state in a backup ZIP is an
     * unnecessary exposure regardless), and storage/logs/ (diagnostic,
     * not essential, and can be large). A full database dump is added as
     * database.sql inside the archive. Enforces FULL_BACKUP_RETENTION by
     * deleting the oldest backup(s) once a new one is created.
     *
     * @return array{filename: string, size: int, seconds: float}
     */
    public static function createFullBackup(): array
    {
        self::ensureStorageDir();
        $dir = self::fullBackupsDir();

        $started = microtime(true);
        $filename = 'lumora-guestbook-backup-' . gmdate('Y-m-d-His') . '.zip';
        $path = "$dir/$filename";

        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the backup archive.');
        }

        $rootReal = realpath(LGB_ROOT);
        $excludedDirs = array_filter([
            realpath(LGB_UPDATES_DIR),
            realpath(LGB_SESSIONS_DIR),
            realpath(LGB_LOGS_DIR),
        ], static fn ($p): bool => $p !== false);

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(LGB_ROOT, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $skipped = [];

        foreach ($iterator as $item) {
            $itemReal = $item->getRealPath();
            if ($itemReal === false) {
                continue;
            }

            $excluded = false;
            foreach ($excludedDirs as $excludedDir) {
                if (str_starts_with($itemReal, $excludedDir)) {
                    $excluded = true;
                    break;
                }
            }
            if ($excluded) {
                continue;
            }

            $relative = ltrim(substr($itemReal, strlen($rootReal)), '/');
            if ($relative === '') {
                continue;
            }

            if ($item->isDir()) {
                $zip->addEmptyDir($relative);
            } elseif (is_readable($itemReal)) {
                $zip->addFile($itemReal, $relative);
            } else {
                // Don't let one unreadable file (unusual permissions,
                // a broken symlink, a file removed mid-iteration) sink
                // the whole backup with an opaque libzip error at
                // close() time — skip it and say so in the result.
                $skipped[] = $relative;
            }
        }

        [$sql] = self::buildDatabaseDump();
        $zip->addFromString('database.sql', $sql);

        if (!$zip->close()) {
            throw new RuntimeException('Could not finalize the backup archive: ' . $zip->getStatusString());
        }

        if ($skipped !== []) {
            self::log('Full backup skipped unreadable file(s): ' . implode(', ', $skipped));
        }

        self::pruneFullBackups();
        self::log("Created full backup $filename.");

        return [
            'filename' => $filename,
            'size' => (int) filesize($path),
            'seconds' => round(microtime(true) - $started, 1),
        ];
    }

    private static function pruneFullBackups(): void
    {
        $backups = self::listFullBackups();

        foreach (array_slice($backups, self::FULL_BACKUP_RETENTION) as $old) {
            $path = self::fullBackupsDir() . '/' . $old['filename'];
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * @return list<array{filename: string, size: int, created_at: int}>
     */
    public static function listFullBackups(): array
    {
        $dir = self::fullBackupsDir();
        $files = array_filter(scandir($dir) ?: [], static fn (string $f): bool => str_ends_with($f, '.zip'));

        $backups = [];
        foreach ($files as $file) {
            $backups[] = [
                'filename' => $file,
                'size' => (int) filesize("$dir/$file"),
                'created_at' => (int) filemtime("$dir/$file"),
            ];
        }

        usort($backups, static fn (array $a, array $b): int => $b['created_at'] <=> $a['created_at']);

        return $backups;
    }

    /**
     * $filename is validated against basename() and re-checked to resolve
     * inside fullBackupsDir() before deletion — this value can originate
     * from a POST field, so it must never be trusted as a bare path
     * component.
     */
    public static function deleteFullBackup(string $filename): bool
    {
        $realPath = self::fullBackupPath($filename);

        return $realPath !== null && unlink($realPath);
    }

    /**
     * Resolves a backup filename to the real path of an existing file
     * directly inside the full-backups folder, or null.
     *
     * @psalm-taint-escape file
     * @psalm-taint-escape header
     * @psalm-taint-escape url_component
     * @psalm-taint-escape url_path
     */
    public static function fullBackupPath(string $filename): ?string
    {
        $dir = self::fullBackupsDir();
        $realDir = realpath($dir);
        $realPath = realpath($dir . '/' . basename($filename));

        // The trailing separator stops a sibling folder that merely shares
        // the prefix (full-backups-old/) from passing as inside the folder.
        if ($realPath === false || $realDir === false || !str_starts_with($realPath, $realDir . DIRECTORY_SEPARATOR) || !is_file($realPath)) {
            return null;
        }

        return $realPath;
    }

    private static function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($dir);
    }
}
