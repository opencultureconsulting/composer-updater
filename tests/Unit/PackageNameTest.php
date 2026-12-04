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

namespace OCC\ComposerUpdater\Tests\Unit;

use OCC\ComposerUpdater\PackageName;
use OCC\ComposerUpdater\Tests\FilesystemTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for restoring the package name in composer.json.
 *
 * @author Sebastian Meyer <sebastian.meyer@opencultureconsulting.com>
 * @package ComposerUpdater
 */
#[CoversClass(PackageName::class)]
final class PackageNameTest extends FilesystemTestCase
{
    /**
     * Tests that the name is inserted as the first property, keeping the formatting.
     *
     * @param string $original The original composer.json
     * @param string $expected The expected composer.json
     *
     * @return void
     */
    #[DataProvider('provideMissingName')]
    public function testRestoresMissingName(string $original, string $expected): void
    {
        $file = $this->createTempDir(['composer.json' => $original]) . '/composer.json';

        self::assertTrue(PackageName::restore($file, 'acme/blog'));
        self::assertSame($expected, file_get_contents($file));
    }

    /**
     * Provides composer.json files without a name.
     *
     * @return array<string, array{string, string}>
     */
    public static function provideMissingName(): array
    {
        return [
            'four spaces' => [
                "{\n    \"type\": \"project\",\n    \"license\": \"proprietary\"\n}\n",
                "{\n    \"name\": \"acme/blog\",\n    \"type\": \"project\",\n    \"license\": \"proprietary\"\n}\n"
            ],
            'tabs and CRLF' => [
                "{\r\n\t\"type\": \"project\"\r\n}\r\n",
                "{\r\n\t\"name\": \"acme/blog\",\r\n\t\"type\": \"project\"\r\n}\r\n"
            ],
            'single line' => [
                '{"type": "project"}',
                "{\"name\": \"acme/blog\",\"type\": \"project\"}"
            ]
        ];
    }

    /**
     * Tests that an empty object gets the name, too.
     *
     * @return void
     */
    public function testRestoresNameInEmptyObject(): void
    {
        $file = $this->createTempDir(['composer.json' => "{}\n"]) . '/composer.json';

        self::assertTrue(PackageName::restore($file, 'acme/blog'));
        self::assertSame(['name' => 'acme/blog'], json_decode((string) file_get_contents($file), true));
    }

    /**
     * Tests that an existing name is never changed.
     *
     * @return void
     */
    public function testKeepsExistingName(): void
    {
        $original = "{\n    \"name\": \"acme/other\",\n    \"type\": \"project\"\n}\n";
        $file = $this->createTempDir(['composer.json' => $original]) . '/composer.json';

        self::assertFalse(PackageName::restore($file, 'acme/blog'));
        self::assertSame($original, file_get_contents($file));
    }

    /**
     * Tests that invalid or missing files are left alone.
     *
     * @return void
     */
    public function testIgnoresInvalidOrMissingFile(): void
    {
        $dir = $this->createTempDir(['composer.json' => '{"type": ']);

        self::assertFalse(PackageName::restore($dir . '/composer.json', 'acme/blog'));
        self::assertSame('{"type": ', file_get_contents($dir . '/composer.json'));
        self::assertFalse(PackageName::restore($dir . '/missing.json', 'acme/blog'));
    }
}
