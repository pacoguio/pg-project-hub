<?php
/**
 * @package     PG Sidebar Menu (mod_pg_sidebarmenu)
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Extension\Service\Provider\HelperFactory;
use Joomla\CMS\Extension\Service\Provider\Module;
use Joomla\CMS\Extension\Service\Provider\ModuleDispatcherFactory;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->registerServiceProvider(new ModuleDispatcherFactory('\\PacoGuio\\Module\\PgSidebarmenu'));
        $container->registerServiceProvider(new HelperFactory('\\PacoGuio\\Module\\PgSidebarmenu\\Site\\Helper'));
        $container->registerServiceProvider(new Module());
    }
};
