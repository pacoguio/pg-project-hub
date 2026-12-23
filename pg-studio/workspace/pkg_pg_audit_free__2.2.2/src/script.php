<?php

/**
 * @package     PacoGuio.Package.PgAudit
 * @author      Paco Guio <info@pacoguio.com>
 * @copyright   (C) 2026 Paco Guio - https://pacoguio.com
 * @license     GNU General Public License version 2 or later
 */

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\Database\DatabaseInterface;

class pkg_pg_auditInstallerScript
{
    public function postflight(string $type, InstallerAdapter $parent): void
    {
        if ($type === 'uninstall') {
            return;
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $isPro = is_file(JPATH_ADMINISTRATOR . '/components/com_pg_audit/pro.php');

            // Habilitar plugins del paquete
            foreach (['system', 'task'] as $group) {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote($group))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pg_audit'));
                $db->setQuery($query);
                $db->execute();
            }

            // Si se instala la edición PRO encima de FREE, eliminar el update_site de FREE para evitar conflictos
            if ($isPro) {
                $delQuery = $db->getQuery(true)
                    ->delete($db->quoteName('#__update_sites'))
                    ->where($db->quoteName('location') . ' LIKE ' . $db->quote('%pg_audit_free.xml%'));
                $db->setQuery($delQuery);
                $db->execute();
            }
        } catch (\Throwable $e) {
        }
    }
}
