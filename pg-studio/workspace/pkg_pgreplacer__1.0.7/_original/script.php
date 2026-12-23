<?php

/**
 * @package     Joomla.Package
 * @subpackage  pkg_pgreplacer
 *
 * @copyright   Copyright (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;

class pkg_pgreplacerInstallerScript
{
    public function postflight(string $type, InstallerAdapter $parent): void
    {
        if (!in_array($type, ['install', 'update'], true)) {
            return;
        }

        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->update($db->quoteName('#__extensions'))
            ->set($db->quoteName('enabled') . ' = 1')
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('pgreplacer'));

        $db->setQuery($query);
        $db->execute();
    }
}
