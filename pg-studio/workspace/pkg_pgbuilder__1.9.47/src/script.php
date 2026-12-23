<?php
/**
 * @package     Joomla.Package
 * @subpackage  pkg_pgbuilder
 * @author      Paco Guio
 * @copyright   (C) 2026 Paco Guio
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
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
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            if ($type === 'install' || $type === 'discover_install') {
                $query = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('enabled') . ' = 1')
                    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                    ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                    ->where($db->quoteName('element') . ' = ' . $db->quote('pgbuilder'));
                $db->setQuery($query);
                $db->execute();
            }

            $emptyStr = $db->quote('');
            $starStr  = $db->quote('*');

            $createSql = 'CREATE TABLE IF NOT EXISTS ' . $db->quoteName('#__pgbuilder_pages') . ' ('
                . $db->quoteName('id') . ' int unsigned NOT NULL AUTO_INCREMENT,'
                . $db->quoteName('title') . ' varchar(255) NOT NULL DEFAULT ' . $emptyStr . ','
                . $db->quoteName('alias') . ' varchar(400) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT ' . $emptyStr . ','
                . $db->quoteName('catid') . ' int unsigned NOT NULL DEFAULT 0,'
                . $db->quoteName('content') . ' mediumtext NOT NULL,'
                . $db->quoteName('page_css') . ' text NOT NULL,'
                . $db->quoteName('state') . ' tinyint NOT NULL DEFAULT 1,'
                . $db->quoteName('access') . ' int unsigned NOT NULL DEFAULT 1,'
                . $db->quoteName('language') . ' char(7) NOT NULL DEFAULT ' . $starStr . ','
                . $db->quoteName('metadesc') . ' text NOT NULL,'
                . $db->quoteName('metakey') . ' text NOT NULL,'
                . $db->quoteName('created') . ' datetime NOT NULL,'
                . $db->quoteName('created_by') . ' int unsigned NOT NULL DEFAULT 0,'
                . $db->quoteName('modified') . ' datetime NOT NULL,'
                . $db->quoteName('modified_by') . ' int unsigned NOT NULL DEFAULT 0,'
                . $db->quoteName('ordering') . ' int NOT NULL DEFAULT 0,'
                . 'PRIMARY KEY (' . $db->quoteName('id') . '),'
                . 'KEY ' . $db->quoteName('idx_state') . ' (' . $db->quoteName('state') . '),'
                . 'KEY ' . $db->quoteName('idx_catid') . ' (' . $db->quoteName('catid') . '),'
                . 'KEY ' . $db->quoteName('idx_alias') . ' (' . $db->quoteName('alias') . '(191)),'
                . 'KEY ' . $db->quoteName('idx_language') . ' (' . $db->quoteName('language') . ')'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci';
            $db->setQuery($createSql);
            $db->execute();

            $cols = $db->getTableColumns('#__pgbuilder_pages');
            if (!isset($cols['catid'])) {
                $db->setQuery('ALTER TABLE ' . $db->quoteName('#__pgbuilder_pages') . ' ADD COLUMN ' . $db->quoteName('catid') . ' int unsigned NOT NULL DEFAULT 0 AFTER ' . $db->quoteName('alias') . ', ADD KEY ' . $db->quoteName('idx_catid') . ' (' . $db->quoteName('catid') . ')');
                $db->execute();
            }
        } catch (\Throwable $e) {
            // Fail silently if DB unavailable
        }

        $psr4Cache = JPATH_ADMINISTRATOR . '/cache/autoload_psr4.php';
        if (is_file($psr4Cache)) {
            @unlink($psr4Cache);
        }

        if (\function_exists('opcache_invalidate')) {
            $dirs = [
                JPATH_SITE . '/components/com_pgbuilder',
                JPATH_ADMINISTRATOR . '/components/com_pgbuilder',
                JPATH_PLUGINS . '/system/pgbuilder',
                JPATH_SITE . '/modules/mod_pgbuilder',
            ];

            foreach ($dirs as $dir) {
                if (!is_dir($dir)) {
                    continue;
                }
                $it = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)
                );
                foreach ($it as $file) {
                    if ($file->isFile() && $file->getExtension() === 'php') {
                        @opcache_invalidate($file->getPathname(), true);
                    }
                }
            }
        }

        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }

        return true;
    }
};
