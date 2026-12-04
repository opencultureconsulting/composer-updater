<?php

/**
 * Updater for Composer-based Applications
 * Copyright (C) 2026 Sebastian Meyer <sebastian.meyer@opencultureconsulting.com>
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <http://www.gnu.org/licenses/>.
 */

declare(strict_types=1);

namespace OCC\ComposerUpdater;

use Composer\Json\JsonManipulator;

/**
 * Restores the package name in the application's composer.json.
 *
 * The "app:upgrade" command needs the application's package name to find
 * its releases. Some plugins remove it after "composer create-project",
 * most notably Symfony Flex, which considers it only necessary for public
 * packages.
 *
 * @author Sebastian Meyer <sebastian.meyer@opencultureconsulting.com>
 * @package ComposerUpdater
 */
final class PackageName
{
    /**
     * Adds the package name to a composer.json file if it has none.
     *
     * The name is inserted as the first property, where it usually is, and
     * the file's formatting is left untouched otherwise.
     *
     * @param string $file The path of the composer.json file
     * @param string $name The package name
     *
     * @return bool Whether the name was added
     */
    public static function restore(string $file, string $name): bool
    {
        $contents = is_file($file) ? file_get_contents($file) : false;
        if ($contents === false) {
            return false;
        }
        $data = json_decode($contents, true);
        if (!is_array($data) || array_key_exists('name', $data)) {
            return false;
        }
        $restored = self::insert($contents, $name, $data === []);
        if (!self::isValid($restored, $data, $name)) {
            return false;
        }
        return file_put_contents($file, $restored) !== false;
    }

    /**
     * Inserts the "name" property into the JSON document.
     *
     * @param string $contents The JSON document
     * @param string $name The package name
     * @param bool $isEmpty Whether the document is an empty object
     *
     * @return string The modified JSON document
     */
    private static function insert(string $contents, string $name, bool $isEmpty): string
    {
        if (!$isEmpty && preg_match('/^\s*\{(\s*)"/', $contents, $matches, PREG_OFFSET_CAPTURE) === 1) {
            [$whitespace, $offset] = $matches[1];
            $entry = $whitespace . '"name": '
                . json_encode($name, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ',';
            return substr_replace($contents, $entry, $offset, 0);
        }
        $manipulator = new JsonManipulator($contents);
        $manipulator->addMainKey('name', $name);
        return $manipulator->getContents();
    }

    /**
     * Checks that the modified document contains the original data and the name.
     *
     * @param string $contents The modified JSON document
     * @param array<mixed> $data The original data
     * @param string $name The package name
     *
     * @return bool Whether the document is valid
     */
    private static function isValid(string $contents, array $data, string $name): bool
    {
        $restored = json_decode($contents, true);
        return is_array($restored) && $restored === ['name' => $name] + $data;
    }
}
