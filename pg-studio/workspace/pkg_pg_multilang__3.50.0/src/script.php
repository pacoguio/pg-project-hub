<?php

declare(strict_types=1);

/**
 * @package     PacoGuio.Package
 * @subpackage  pkg_pg_multilang
 * @copyright   (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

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
        $legacyDir = JPATH_ADMINISTRATOR . '/components/com_pg_multilang/backups';
        $safeDir   = JPATH_ADMINISTRATOR . '/manifests/files/pg_multilang_backups';
        if (is_dir($legacyDir)) {
            if (!is_dir($safeDir)) {
                @mkdir($safeDir, 0755, true);
            }
            foreach (glob($legacyDir . '/*.json') ?: [] as $bkFile) {
                $dst = $safeDir . '/' . basename($bkFile);
                if (!is_file($dst)) {
                    @copy($bkFile, $dst);
                }
            }
        }

        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if (\function_exists('opcache_reset')) {
            @opcache_reset();
        }
        if (\function_exists('opcache_invalidate')) {
            foreach ([
                JPATH_PLUGINS . '/system/pg_multilang/src/Extension/PgMultilang.php',
                JPATH_SITE . '/modules/mod_pg_multilang_switcher/src/Helper/SwitcherHelper.php',
                JPATH_ADMINISTRATOR . '/components/com_pg_multilang/src/Service/MultilangSetupService.php',
            ] as $opFile) {
                if (is_file($opFile)) {
                    @opcache_invalidate($opFile, true);
                }
            }
        }

        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);

            $sql = 'CREATE TABLE IF NOT EXISTS ' . $db->quoteName('#__pg_multilang_translations') . ' ('
                . $db->quoteName('id') . ' int unsigned NOT NULL AUTO_INCREMENT,'
                . $db->quoteName('ext_slug') . ' varchar(100) NOT NULL DEFAULT "",'
                . $db->quoteName('source_id') . ' int unsigned NOT NULL DEFAULT 0,'
                . $db->quoteName('lang_code') . ' varchar(12) NOT NULL DEFAULT "",'
                . $db->quoteName('field_name') . ' varchar(64) NOT NULL DEFAULT "",'
                . $db->quoteName('source_text') . ' mediumtext NOT NULL,'
                . $db->quoteName('translated_text') . ' mediumtext NOT NULL,'
                . 'PRIMARY KEY (' . $db->quoteName('id') . '),'
                . 'UNIQUE KEY ' . $db->quoteName('idx_unique_trans') . ' ('
                . $db->quoteName('ext_slug') . ',' . $db->quoteName('source_id') . ',' . $db->quoteName('lang_code') . ',' . $db->quoteName('field_name')
                . '),'
                . 'KEY ' . $db->quoteName('idx_lang_code') . ' (' . $db->quoteName('lang_code') . ')'
                . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 DEFAULT COLLATE=utf8mb4_unicode_ci';
            $db->setQuery($sql);
            $db->execute();

            $q = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->set($db->quoteName('ordering') . ' = 9999')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_multilang'));
            $db->setQuery($q);
            $db->execute();

            $qComp = $db->getQuery(true)
                ->select([$db->quoteName('extension_id'), $db->quoteName('params')])
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_pg_multilang'));
            $db->setQuery($qComp);
            $comp = $db->loadObject();

            if ($comp !== null) {
                $reg  = new Registry((string) $comp->params);
                $prov = (string) $reg->get('provider', 'browser_free');
                if (in_array($prov, ['auto', 'mymemory', 'gtx', 'lingva'], true)) {
                    $reg->set('provider', 'browser_free');
                    $newParams = $reg->toString();
                    $compId    = (int) $comp->extension_id;

                    $uComp = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = :params')
                        ->where($db->quoteName('extension_id') . ' = :id')
                        ->bind(':params', $newParams)
                        ->bind(':id', $compId, ParameterType::INTEGER);
                    $db->setQuery($uComp);
                    $db->execute();
                }
            }

                        $qRepairWf = 'INSERT INTO ' . $db->quoteName('#__workflow_associations')
                . ' (' . $db->quoteName('item_id') . ', ' . $db->quoteName('stage_id') . ', ' . $db->quoteName('extension') . ')'
                . ' SELECT ' . $db->quoteName('c.id') . ', 1, ' . $db->quote('com_content.article')
                . ' FROM ' . $db->quoteName('#__content', 'c')
                . ' LEFT JOIN ' . $db->quoteName('#__workflow_associations', 'wa')
                . ' ON ' . $db->quoteName('wa.item_id') . ' = ' . $db->quoteName('c.id')
                . ' AND ' . $db->quoteName('wa.extension') . ' = ' . $db->quote('com_content.article')
                . ' WHERE ' . $db->quoteName('wa.item_id') . ' IS NULL';
            $db->setQuery($qRepairWf);
            $db->execute();

                        $qBlogMenus = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('params')])
                ->from($db->quoteName('#__menu'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('link') . ' LIKE ' . $db->quote('%option=com_content%view=category%'));
            $db->setQuery($qBlogMenus);
            foreach ($db->loadObjectList() ?: [] as $bmRow) {
                $bmReg = new Registry((string) $bmRow->params);
                if (str_contains((string) $bmReg->get('show_subcategory_content', ''), 'all')
                    || (string) $bmReg->get('show_subcategory_content', '') === '0'
                    || (string) $bmReg->get('show_subcategory_content', '') === ''
                ) {
                    $bmReg->set('show_subcategory_content', '-1');
                    $bmReg->set('maxLevel', '-1');
                    $bmReg->set('show_subcat_desc', '0');
                    $bmReg->set('show_empty_categories', '0');
                    if ((int) $bmReg->get('num_leading_articles', 0) + (int) $bmReg->get('num_intro_articles', 0) <= 0) {
                        $bmReg->set('num_leading_articles', 0);
                        $bmReg->set('num_intro_articles', 9);
                    }
                    if ((int) $bmReg->get('num_columns', 0) <= 0) {
                        $bmReg->set('num_columns', 3);
                    }
                    $bmNew = $bmReg->toString();
                    $bmId  = (int) $bmRow->id;
                    $uBm   = $db->getQuery(true)
                        ->update($db->quoteName('#__menu'))
                        ->set($db->quoteName('params') . ' = :bmpar')
                        ->where($db->quoteName('id') . ' = :bmid')
                        ->bind(':bmpar', $bmNew)
                        ->bind(':bmid', $bmId, ParameterType::INTEGER);
                    $db->setQuery($uBm);
                    $db->execute();
                }
            }

                        if (is_dir(JPATH_CACHE . '/page')) {
                foreach (glob(JPATH_CACHE . '/page/*') ?: [] as $cFile) {
                    if (is_file($cFile)) {
                        @unlink($cFile);
                    }
                }
            }

            $svcPath = JPATH_ADMINISTRATOR . '/components/com_pg_multilang/src/Service/MultilangSetupService.php';
            $trnPath = JPATH_ADMINISTRATOR . '/components/com_pg_multilang/src/Service/TranslatorService.php';
            if (is_file($svcPath) && is_file($trnPath)) {
                require_once $trnPath;
                require_once $svcPath;
                $svc = new \PacoGuio\Component\PgMultilang\Administrator\Service\MultilangSetupService(
                    $db,
                    new \PacoGuio\Component\PgMultilang\Administrator\Service\TranslatorService()
                );
                $baseLang = $svc->detectPredominantContentLanguage();
                $svc->rebuildAndCleanLanguageMenus($baseLang);
                $svc->rebuildMenuNestedTree();
            }
        } catch (\Throwable $e) {
            // Safe fallback
        }

        return true;
    }
};
