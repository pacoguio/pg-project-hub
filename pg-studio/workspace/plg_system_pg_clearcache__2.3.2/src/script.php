<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.PgClearCache
 * @author      Paco Guio
 * @copyright   Copyright (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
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
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if (!\in_array($type, ['install', 'update'], true)) {
            return true;
        }

        try {
            $app  = Factory::getApplication();
            $lang = $app->getLanguage();
            $lang->load('plg_system_pg_clearcache', JPATH_ADMINISTRATOR)
                || $lang->load('plg_system_pg_clearcache', $adapter->getParent()->getPath('source'));

            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName(['extension_id', 'enabled']))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_clearcache'));

            $db->setQuery($query);
            $plugin = $db->loadObject();

            if ($plugin && !empty($plugin->extension_id)) {
                $extensionId = (int) $plugin->extension_id;
                $editUrl     = Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $extensionId, false);

                $msgKey = ((int) $plugin->enabled === 1)
                    ? 'PLG_SYSTEM_PG_CLEARCACHE_INSTALL_MSG_ENABLED'
                    : 'PLG_SYSTEM_PG_CLEARCACHE_INSTALL_MSG_DISABLED';

                $app->enqueueMessage(Text::sprintf($msgKey, $editUrl), 'success');
            }
        } catch (\Throwable $e) {
            // No interrumpir la instalación si falla la generación del enlace
        }

        return true;
    }
};
