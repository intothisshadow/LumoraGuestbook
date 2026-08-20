<?php

declare(strict_types=1);

/**
 * Application version constant, read by the installer, admin dashboard,
 * and release tooling. `min_php` is read out of this same file, unexecuted
 * (regex against the raw source, never `include`d), by UpdaterService
 * during a self-update to warn/block when a release needs a newer PHP
 * than the server is running — keep it in sync with the actual minimum
 * this release supports whenever it changes.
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

return [
    'version' => '0.1.0',
    'min_php' => '8.2.0',
];
