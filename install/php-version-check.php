<?php

declare(strict_types=1);

/**
 * Installer guard for servers running an unsupported PHP version.
 *
 * Loaded before anything else, so this file, install/index.php and
 * version.php must stay free of syntax and functions newer than PHP 7.4.
 *
 * @package LumoraGuestbook
 * @subpackage Install
 * @author Ariane
 * @copyright Copyright (c) 2026 Ariane
 * @license GPL-3.0-or-later <https://www.gnu.org/licenses/gpl-3.0>
 * @link https://coding.unloved-heart.net/scripts/lumoraguestbook
 * @source https://github.com/intothisshadow/LumoraGuestbook
 * @since 0.4.0
 */

function installerMinimumPhp(): string
{
    /** @var array{version: string, min_php: string} $meta */
    $meta = require __DIR__ . '/../version.php';

    return $meta['min_php'];
}

function installerPhpIsSupported(string $current, string $minimum): bool
{
    return version_compare($current, $minimum, '>=');
}
