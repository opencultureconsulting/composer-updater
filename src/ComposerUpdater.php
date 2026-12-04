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

use Composer\Composer;
use Composer\Factory;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Plugin\Capability\CommandProvider as CommandProviderCapability;
use Composer\Plugin\Capable;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Util\Platform;
use Override;

/**
 * Composer plugin providing the "app:upgrade" command.
 *
 * Besides registering the command, the plugin records the application's
 * version whenever Composer knows it for sure (i.e. right after
 * "composer create-project" or after an upgrade), because Composer cannot
 * detect the root package's version in deployments without VCS metadata.
 * It also restores the application's package name if another plugin
 * removed it from composer.json after "composer create-project".
 *
 * @author Sebastian Meyer <sebastian.meyer@opencultureconsulting.com>
 * @package ComposerUpdater
 *
 * @psalm-api Instantiated by Composer as declared in "extra.class".
 */
final class ComposerUpdater implements PluginInterface, Capable, EventSubscriberInterface
{
    /**
     * The priority of the "post-create-project-cmd" listener.
     *
     * It is negative, so the listener runs after those of other plugins with
     * the default priority (e.g. Symfony Flex, which removes the name).
     */
    private const RESTORE_NAME_PRIORITY = -100;

    /**
     * Applies plugin modifications to Composer.
     *
     * @param Composer $composer The Composer instance
     * @param IOInterface $io The input/output handler
     *
     * @return void
     */
    #[Override]
    public function activate(Composer $composer, IOInterface $io): void
    {
        // Nothing to do here.
    }

    /**
     * Removes any hooks from Composer.
     *
     * @param Composer $composer The Composer instance
     * @param IOInterface $io The input/output handler
     *
     * @return void
     */
    #[Override]
    public function deactivate(Composer $composer, IOInterface $io): void
    {
        // Nothing to do here.
    }

    /**
     * Prepares the plugin to be uninstalled.
     *
     * @param Composer $composer The Composer instance
     * @param IOInterface $io The input/output handler
     *
     * @return void
     */
    #[Override]
    public function uninstall(Composer $composer, IOInterface $io): void
    {
        VersionStore::remove($composer);
    }

    /**
     * Returns the plugin's capabilities.
     *
     * @return array<class-string, class-string>
     */
    #[Override]
    public function getCapabilities(): array
    {
        return [
            CommandProviderCapability::class => CommandProvider::class
        ];
    }

    /**
     * Returns the events this plugin subscribes to.
     *
     * @return array<string, string|array{string, int}>
     */
    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            ScriptEvents::POST_INSTALL_CMD => 'recordVersion',
            ScriptEvents::POST_UPDATE_CMD => 'recordVersion',
            ScriptEvents::POST_CREATE_PROJECT_CMD => ['restorePackageName', self::RESTORE_NAME_PRIORITY]
        ];
    }

    /**
     * Records the root package's version if it was set explicitly.
     *
     * "composer create-project" and the "app:upgrade" command both set the
     * environment variable COMPOSER_ROOT_VERSION when installing dependencies,
     * so this is the moment the application's version is known for sure.
     *
     * @param Event $event The script event
     *
     * @return void
     */
    public function recordVersion(Event $event): void
    {
        $rootVersion = Platform::getEnv('COMPOSER_ROOT_VERSION');
        if ($rootVersion === false || $rootVersion === '') {
            return;
        }
        $composer = $event->getComposer();
        $package = $composer->getPackage();
        VersionStore::write($composer, $package->getPrettyVersion(), $package->getVersion());
    }

    /**
     * Restores the package name if it was removed from composer.json.
     *
     * Symfony Flex removes "name" and "description" from the composer.json of
     * a newly created project, but the "app:upgrade" command needs the name to
     * find the application's releases. The name is still known, because the
     * root package was loaded before the file was changed.
     *
     * @param Event $event The script event
     *
     * @return void
     */
    public function restorePackageName(Event $event): void
    {
        $name = $event->getComposer()->getPackage()->getName();
        if ($name === '__root__') {
            return;
        }
        if (PackageName::restore(Factory::getComposerFile(), $name)) {
            $event->getIO()->write(sprintf(
                '<info>Restored the package name "%s" in composer.json, which "composer app:upgrade" needs.</info>',
                $name
            ));
        }
    }
}
