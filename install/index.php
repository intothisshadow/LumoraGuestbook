<?php

declare(strict_types=1);

/**
 * Installer wizard. Tests the DB connection, creates the schema, seeds
 * default settings, creates the first admin account, and writes
 * config/config.php. Runs before bootstrap.php exists a config file, so it
 * loads only the specific classes it needs directly rather than going
 * through the full autoloader.
 *
 * Per CLAUDE.md, this directory must be deleted (or otherwise locked down)
 * after a successful install so it never sits on a deployed site as a
 * security surface — see deleteInstallerDirectory() below.
 *
 * @package LumoraGuestbook
 * @subpackage Install
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.1.0
 */

require_once __DIR__ . '/php-version-check.php';

// Ahead of every other include: a file using newer syntax would be a fatal
// error on an old server before this page could be shown.
if (!installerPhpIsSupported(PHP_VERSION, installerMinimumPhp())) {
    installerUnsupportedPhpPage(PHP_VERSION, installerMinimumPhp());
    exit;
}

require_once __DIR__ . '/../core-paths.php';
require_once __DIR__ . '/../include/functions.php';
require_once LGB_INCLUDE_DIR . '/db/GuestbookDB.php';
require_once LGB_INCLUDE_DIR . '/services/GuestbookConfig.php';
require_once LGB_INCLUDE_DIR . '/services/AuthService.php';

use LumoraGuestbook\Db\GuestbookDB;
use LumoraGuestbook\Services\AuthService;
use LumoraGuestbook\Services\GuestbookConfig;

session_start();

// Handled first and unconditionally: once install/config.php exists and
// is marked installed, the "already installed" branch below would
// otherwise intercept this request before the deletion ever ran.
if (isset($_GET['finish']) && $_GET['finish'] === '1') {
    if (!lgb_csrf_verify($_GET['csrf_token'] ?? null)) {
        http_response_code(403);
        echo 'Invalid or expired request.';
        exit;
    }

    deleteInstallerDirectory();
    lgb_redirect('../index.php');
}

if (is_file(LGB_CONFIG_FILE)) {
    $existing = require LGB_CONFIG_FILE;
    if (!empty($existing['installed'])) {
        installerAlreadyInstalledPage();
        exit;
    }
}

$errors = [];
$formValues = [
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',
    'site_title' => 'My Guestbook',
    'website_title' => 'My Website',
    // Pre-filled from the request that loaded this page — the common case
    // is a guestbook installed under the same domain as the site it
    // belongs to. Just a starting value: a POST below overwrites it like
    // every other field, so it stays fully editable for a guestbook
    // hosted on a different domain than the site it's attached to.
    'website_url' => lgb_detect_base_url(),
    'admin_username' => '',
    'admin_email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!lgb_csrf_verify($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        foreach (array_keys($formValues) as $key) {
            if ($key !== 'db_pass') {
                $formValues[$key] = trim((string) ($_POST[$key] ?? ''));
            }
        }
        $formValues['db_pass'] = (string) ($_POST['db_pass'] ?? '');

        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        $adminPasswordConfirm = (string) ($_POST['admin_password_confirm'] ?? '');

        $errors = validateInstallForm($formValues, $adminPassword, $adminPasswordConfirm);

        if ($errors === []) {
            $dbConfig = [
                'host' => $formValues['db_host'],
                'port' => (int) $formValues['db_port'],
                'database' => $formValues['db_name'],
                'username' => $formValues['db_user'],
                'password' => $formValues['db_pass'],
                'charset' => 'utf8mb4',
            ];

            if (!GuestbookDB::testConnection($dbConfig)) {
                $errors[] = 'Could not connect to that database. Check the host, port, name, username, and password.';
            } else {
                try {
                    runInstall($dbConfig, $formValues, $adminPassword);
                    installerSuccessPage();
                    exit;
                } catch (\Throwable $e) {
                    $errors[] = 'Installation failed: ' . $e->getMessage();
                }
            }
        }
    }
}

installerFormPage($formValues, $errors);

/**
 * @param array<string, string> $values
 * @return list<string>
 */
function validateInstallForm(array $values, string $adminPassword, string $adminPasswordConfirm): array
{
    $errors = [];

    if ($values['db_host'] === '' || $values['db_name'] === '' || $values['db_user'] === '') {
        $errors[] = 'Database host, name, and username are required.';
    }

    if (!ctype_digit($values['db_port']) || (int) $values['db_port'] < 1) {
        $errors[] = 'Database port must be a positive number.';
    }

    if ($values['site_title'] === '') {
        $errors[] = 'Guestbook title is required.';
    }

    if ($values['admin_username'] === '' || strlen($values['admin_username']) < 3) {
        $errors[] = 'Admin username must be at least 3 characters.';
    }

    if ($values['admin_email'] === '' || filter_var($values['admin_email'], FILTER_VALIDATE_EMAIL) === false) {
        $errors[] = 'A valid admin email address is required — it\'s how password resets reach you.';
    }

    if (strlen($adminPassword) < 8) {
        $errors[] = 'Admin password must be at least 8 characters.';
    }

    if ($adminPassword !== $adminPasswordConfirm) {
        $errors[] = 'Admin password confirmation does not match.';
    }

    return $errors;
}

/**
 * @param array{host: string, port: int, database: string, username: string, password: string, charset: string} $dbConfig
 * @param array<string, string> $formValues
 */
function runInstall(array $dbConfig, array $formValues, string $adminPassword): void
{
    GuestbookDB::configure($dbConfig);
    $pdo = GuestbookDB::connection();

    // Runs every migration in order (not just 001_initial_schema.sql) so a
    // fresh install always ends up with the exact same schema an existing
    // install would reach via UpdaterService::stageMigrate() — including
    // columns/tables added by later migrations such as 003_admin_email.sql.
    $pdo->exec('CREATE TABLE IF NOT EXISTS `lgb_migrations` (
        `filename` VARCHAR(255) NOT NULL,
        `applied_at` DATETIME NOT NULL,
        PRIMARY KEY (`filename`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    $migrationsDir = __DIR__ . '/migrations';
    $files = array_filter(scandir($migrationsDir) ?: [], static fn (string $f): bool => str_ends_with($f, '.sql'));
    sort($files);

    foreach ($files as $file) {
        $sql = (string) file_get_contents("$migrationsDir/$file");
        foreach (lgb_split_sql_statements($sql) as $statement) {
            $pdo->exec($statement);
        }

        $stmt = $pdo->prepare('INSERT INTO lgb_migrations (filename, applied_at) VALUES (:f, :a)');
        $stmt->execute(['f' => $file, 'a' => gmdate('Y-m-d H:i:s')]);
    }

    GuestbookConfig::setMany([
        'site_title' => $formValues['site_title'],
        'website_title' => $formValues['website_title'],
        'website_url' => $formValues['website_url'],
    ]);

    AuthService::createAdmin($formValues['admin_username'], $adminPassword, $formValues['admin_email'], 'owner');

    $appKey = bin2hex(random_bytes(32));

    // Suffixed with a short hash of this install's own app_key rather than
    // left as a fixed literal — two independent Guestbook installs on the
    // same domain (e.g. a production site and a /demo/ subdirectory,
    // LGB-028) would otherwise both use the exact same session cookie
    // name, so the browser only keeps one login at a time and logging
    // into the second silently signs the first back out.
    $sessionName = 'LGB_SESSION_' . substr(hash('crc32b', $appKey), 0, 8);

    $configContents = "<?php\n\ndeclare(strict_types=1);\n\nreturn [\n"
        . "    'installed' => true,\n\n"
        . "    'db' => [\n"
        . "        'host' => " . var_export($dbConfig['host'], true) . ",\n"
        . "        'port' => " . var_export($dbConfig['port'], true) . ",\n"
        . "        'database' => " . var_export($dbConfig['database'], true) . ",\n"
        . "        'username' => " . var_export($dbConfig['username'], true) . ",\n"
        . "        'password' => " . var_export($dbConfig['password'], true) . ",\n"
        . "        'charset' => " . var_export($dbConfig['charset'], true) . ",\n"
        . "    ],\n\n"
        . "    'base_url' => '',\n\n"
        . "    'session_name' => " . var_export($sessionName, true) . ",\n\n"
        . "    'app_key' => " . var_export($appKey, true) . ",\n"
        . "];\n";

    if (!is_dir(LGB_CONFIG_DIR)) {
        mkdir(LGB_CONFIG_DIR, 0755, true);
    }

    if (file_put_contents(LGB_CONFIG_FILE, $configContents) === false) {
        throw new \RuntimeException('Could not write config/config.php — check that the config/ directory is writable.');
    }

    lgb_lock_down_config_file_permissions();
}

/**
 * Deletes every file the installer wizard itself introduced, then the now
 * -empty install/ directory itself. Called only from the "Finish" button
 * on the success page (a second request), never automatically on install —
 * deleting mid-request the file that's still executing is avoidable
 * complexity for no real benefit when a confirm click is one extra step.
 *
 * Removing __DIR__ itself (not just its contents) matters: leaving the
 * directory behind, even empty, keeps `is_dir(LGB_INSTALL_DIR)` true, so
 * admin_installer_warning() keeps showing forever and its "Go to the
 * installer" link points at a now-permanently-403 empty directory (root
 * .htaccess sets `Options -Indexes`, and an index-less directory with
 * indexing off is a 403 in Apache, not a 404) with no page left inside it
 * to fix that from.
 */
function deleteInstallerDirectory(): void
{
    // rmdir()/unlink() emit an E_WARNING (not an exception) on failure —
    // this runs right before a redirect, so letting that print directly
    // would pollute the response body and risk a "headers already sent"
    // failure on the header() call that follows. A temporary handler logs
    // it instead, without the `@` suppression CLAUDE.md rules out.
    set_error_handler(static function (int $severity, string $message): bool {
        error_log('Lumora Guestbook installer: ' . $message);

        return true;
    });

    try {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            $path = $item->getPathname();
            $deleted = $item->isDir() ? rmdir($path) : unlink($path);

            if (!$deleted) {
                error_log("Lumora Guestbook installer: could not delete $path while removing install/ — remove it manually.");
            }
        }

        if (!rmdir(__DIR__)) {
            error_log('Lumora Guestbook installer: could not remove the install/ directory itself — remove it manually.');
        }
    } finally {
        restore_error_handler();
    }
}

function installerLayout(string $title, string $body): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?> — Lumora Guestbook Installer</title>
<link rel="stylesheet" href="install.css">
</head>
<body>
<div class="lgb-install-wrap">
<h1>Lumora Guestbook — Installer</h1>
<?php echo $body; ?>
</div>
</body>
</html>
<?php
}

/**
 * Runs before include/functions.php is loaded, so h() is not available here
 * or in installerLayout().
 */
function installerUnsupportedPhpPage(string $current, string $minimum): void
{
    ob_start();
    ?>
    <div class="lgb-install-errors" role="alert">
        <p>This server's PHP version is too old to run Lumora Guestbook.</p>
    </div>
    <ul>
        <li>Required: PHP <?php echo htmlspecialchars($minimum, ENT_QUOTES, 'UTF-8'); ?> or newer</li>
        <li>This server: PHP <?php echo htmlspecialchars($current, ENT_QUOTES, 'UTF-8'); ?></li>
    </ul>
    <p>Switch to a newer PHP version in your hosting control panel, or ask your host to do it, then reload this page. Nothing has been installed or changed.</p>
    <?php
    installerLayout('PHP Version Not Supported', (string) ob_get_clean());
}

/**
 * @param array<string, string> $values
 * @param list<string> $errors
 */
function installerFormPage(array $values, array $errors): void
{
    ob_start();
    ?>
    <?php if ($errors !== []): ?>
        <div class="lgb-install-errors"><ul>
            <?php foreach ($errors as $error): ?>
                <li><?php echo h($error); ?></li>
            <?php endforeach; ?>
        </ul></div>
    <?php endif; ?>

    <form method="post">
        <?php echo lgb_csrf_field(); ?>

        <h2>Database</h2>
        <label>Host <input type="text" name="db_host" value="<?php echo h($values['db_host']); ?>" required></label>
        <label>Port <input type="text" name="db_port" value="<?php echo h($values['db_port']); ?>" required></label>
        <label>Database name <input type="text" name="db_name" value="<?php echo h($values['db_name']); ?>" required></label>
        <label>Username <input type="text" name="db_user" value="<?php echo h($values['db_user']); ?>" required></label>
        <label>Password <input type="password" name="db_pass" value=""></label>

        <h2>Guestbook</h2>
        <label>Guestbook title <input type="text" name="site_title" value="<?php echo h($values['site_title']); ?>" required></label>
        <label>Website title <input type="text" name="website_title" value="<?php echo h($values['website_title']); ?>"></label>
        <label>Website URL <input type="url" name="website_url" value="<?php echo h($values['website_url']); ?>" placeholder="https://"> <span class="lgb-install-hint">Auto-detected from this domain — edit if your guestbook lives elsewhere than the site it belongs to.</span></label>

        <h2>Admin Account</h2>
        <label>Username <input type="text" name="admin_username" value="<?php echo h($values['admin_username']); ?>" required></label>
        <label>Email <input type="email" name="admin_email" value="<?php echo h($values['admin_email']); ?>" required></label>
        <label>Password <input type="password" name="admin_password" required></label>
        <label>Confirm password <input type="password" name="admin_password_confirm" required></label>

        <button type="submit">Install Lumora Guestbook</button>
    </form>
    <?php
    installerLayout('Install', (string) ob_get_clean());
}

function installerSuccessPage(): void
{
    ob_start();
    ?>
    <p class="lgb-install-success">Installation complete! Your admin account has been created.</p>
    <p>For security, the <code>install/</code> directory should be removed now.</p>
    <?php echo installerFinishButton(); ?>
    <?php
    installerLayout('Installed', (string) ob_get_clean());
}

/**
 * Reached both directly (revisiting install/ after installing) and via
 * the admin panel's "install/ is still present" warning
 * (admin/includes/layout.php) — either way, the installer directory not
 * having been removed yet is the actual problem to solve here, so this
 * page offers the same "Finish & Remove Installer" action the success
 * page does rather than just describing the fix in prose.
 */
function installerAlreadyInstalledPage(): void
{
    ob_start();
    ?>
    <p>Lumora Guestbook is already installed.</p>
    <p>If you're trying to reinstall, delete <code>config/config.php</code> first — then reload this page.</p>
    <p>For security, the <code>install/</code> directory should be removed now.</p>
    <?php echo installerFinishButton(); ?>
    <?php
    installerLayout('Already Installed', (string) ob_get_clean());
}

function installerFinishButton(): string
{
    return '<a class="lgb-install-button" href="?finish=1&csrf_token=' . h(lgb_csrf_token()) . '">Finish &amp; Remove Installer</a>';
}
