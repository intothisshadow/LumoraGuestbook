<?php

declare(strict_types=1);

/**
 * Application version and minimum PHP version.
 *
 * UpdaterService reads both from a downloaded release with a regex, without
 * running the file, so keep them as plain quoted strings.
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
    'version' => '0.4.0',
    'min_php' => '8.3.0',
];
