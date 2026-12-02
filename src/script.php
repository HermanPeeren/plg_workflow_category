<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

/**
 * Install script for the Workflow - Category plugin, as a service provider.
 *
 * Refuses a site it cannot run on. The plugin is NOT enabled on install: once enabled,
 * it makes the category read-only in every workflow it works in, so it is enabled by
 * hand, after "Included / Excluded Workflows" are set.
 */
return new class () implements ServiceProviderInterface {
	public function register(Container $container): void
	{
		$container->set(
			InstallerScriptInterface::class,
			static fn (): InstallerScriptInterface => new class () implements InstallerScriptInterface {
				/**
				 * The oldest Joomla this runs on: 6.2.1, whose forms check the right to create
				 * items in a category the item is moved to (CategoryChangeTrait), which the
				 * category choice of a transition relies on.
				 */
				private const MINIMUM_JOOMLA = '6.2.1';

				private const MINIMUM_PHP = '8.3';

				private ?CMSApplicationInterface $app = null;

				public function setApplication(CMSApplicationInterface $app): void
				{
					$this->app = $app;
				}

				public function install(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function update(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function uninstall(InstallerAdapter $adapter): bool
				{
					return true;
				}

				public function preflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'uninstall') {
						return true;
					}

					if (version_compare(PHP_VERSION, self::MINIMUM_PHP, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Category plugin needs PHP %s or later.', self::MINIMUM_PHP),
							'error'
						);

						return false;
					}

					if (version_compare(JVERSION, self::MINIMUM_JOOMLA, '<')) {
						$this->app?->enqueueMessage(
							\sprintf('The Workflow - Category plugin needs Joomla %s or later.', self::MINIMUM_JOOMLA),
							'error'
						);

						return false;
					}

					return true;
				}

				public function postflight(string $type, InstallerAdapter $adapter): bool
				{
					if ($type === 'install') {
						$this->app?->enqueueMessage(
							'Workflow - Category is installed, not enabled. Set its Included / Excluded Workflows first, then enable it.',
							'notice'
						);
					}

					return true;
				}
			}
		);
	}
};
