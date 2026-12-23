<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use PacoGuio\Plugin\System\PgFramework\Extension\PgFramework;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            PluginInterface::class,
            function (Container $c): PgFramework {
                $plugin = new PgFramework(
                    $c->get(DispatcherInterface::class),
                    (array) PluginHelper::getPlugin('system', 'pg_framework')
                );
                $plugin->setApplication(Factory::getApplication());
                $plugin->setDatabase($c->get(DatabaseInterface::class));

                return $plugin;
            }
        );
    }
};
