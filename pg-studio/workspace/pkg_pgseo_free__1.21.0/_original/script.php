<?php
declare(strict_types=1);

defined('_JEXEC') or die;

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
        if (in_array($type, ['install', 'update'], true)) {
            $app = Factory::getApplication();
            $db  = Factory::getContainer()->get(DatabaseInterface::class);

            // 1. Activar plugins system y content de pgseo
            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('enabled') . ' = 1')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pgseo'))
                ->where($db->quoteName('folder') . ' IN (' . $db->quote('system') . ',' . $db->quote('content') . ')');
            $db->setQuery($query);
            $db->execute();

            // 2. Auto-rellenar la descripción de la web para IA (llms_site_summary) si está vacía
            $qComp = $db->getQuery(true)
                ->select([$db->quoteName('extension_id'), $db->quoteName('params')])
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('com_pgseo'));
            $db->setQuery($qComp);
            $compRow = $db->loadObject();

            if ($compRow) {
                $compParams = json_decode((string) $compRow->params, true) ?: [];
                if (empty(trim((string) ($compParams['llms_site_summary'] ?? '')))) {
                    $siteName = trim((string) $app->get('sitename', 'Sitio Web'));
                    $metaDesc = trim((string) $app->get('MetaDesc', ''));

                    if ($metaDesc !== '') {
                        $autoSummary = $metaDesc;
                    } else {
                        $qCats = $db->getQuery(true)
                            ->select($db->quoteName('title'))
                            ->from($db->quoteName('#__categories'))
                            ->where($db->quoteName('published') . ' = 1')
                            ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content'))
                            ->where($db->quoteName('alias') . ' != ' . $db->quote('uncategorised'))
                            ->order($db->quoteName('lft') . ' ASC')
                            ->setLimit(4);
                        $db->setQuery($qCats);
                        $cats = $db->loadColumn() ?: [];

                        if (!empty($cats)) {
                            $autoSummary = sprintf(
                                '%s: portal web en Joomla especializado en %s, con artículos, guías y recursos actualizados.',
                                $siteName,
                                implode(', ', $cats)
                            );
                        } else {
                            $autoSummary = sprintf(
                                '%s: sitio web oficial desarrollado en Joomla con contenidos, novedades y recursos publicados.',
                                $siteName
                            );
                        }
                    }

                    $compParams['llms_site_summary'] = $autoSummary;
                    $encodedParams = json_encode($compParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

                    $qUpd = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('params') . ' = ' . $db->quote($encodedParams))
                        ->where($db->quoteName('extension_id') . ' = ' . (int) $compRow->extension_id);
                    $db->setQuery($qUpd);
                    $db->execute();
                }
            }
        }


            // 3. Migrar automáticamente metakey existentes a pgseo_focus_kw (y pgseo_secondary_kw) si aún no tienen palabra clave objetivo
            $qArts = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('metakey'), $db->quoteName('attribs')])
                ->from($db->quoteName('#__content'))
                ->where($db->quoteName('metakey') . ' IS NOT NULL')
                ->where('TRIM(' . $db->quoteName('metakey') . ') != ' . $db->quote(''));
            $db->setQuery($qArts);
            $artRows = $db->loadObjectList() ?: [];

            foreach ($artRows as $artRow) {
                $attribs = json_decode((string) $artRow->attribs, true);
                if (!is_array($attribs)) {
                    $attribs = [];
                }

                if (trim((string) ($attribs['pgseo_focus_kw'] ?? '')) !== '') {
                    continue;
                }

                $parts = array_values(array_filter(array_map('trim', explode(',', (string) $artRow->metakey)), static fn($v) => $v !== ''));
                if (empty($parts)) {
                    continue;
                }

                $attribs['pgseo_focus_kw'] = $parts[0];
                if (count($parts) > 1 && trim((string) ($attribs['pgseo_secondary_kw'] ?? '')) === '') {
                    $attribs['pgseo_secondary_kw'] = implode(', ', array_slice($parts, 1));
                }

                $newAttribs = json_encode($attribs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
                $qMig = $db->getQuery(true)
                    ->update($db->quoteName('#__content'))
                    ->set($db->quoteName('attribs') . ' = ' . $db->quote($newAttribs))
                    ->where($db->quoteName('id') . ' = ' . (int) $artRow->id);
                $db->setQuery($qMig);
                $db->execute();
            }


            // 4. Diferenciar título del menú en #__menu (PG SEO FREE / PG SEO PRO) y limpiar update_site FREE al pasar a PRO
            $isProInstalled = is_file(JPATH_ADMINISTRATOR . '/components/com_pgseo/pro.php');
            $menuTitle      = $isProInstalled ? 'PG SEO PRO' : 'PG SEO FREE';

            $qMenu = $db->getQuery(true)
                ->update($db->quoteName('#__menu'))
                ->set($db->quoteName('title') . ' = ' . $db->quote($menuTitle))
                ->where($db->quoteName('client_id') . ' = 1')
                ->where($db->quoteName('link') . ' = ' . $db->quote('index.php?option=com_pgseo'));
            $db->setQuery($qMenu);
            $db->execute();

            if ($isProInstalled) {
                $qSites = $db->getQuery(true)
                    ->select($db->quoteName('update_site_id'))
                    ->from($db->quoteName('#__update_sites'))
                    ->where($db->quoteName('location') . ' LIKE ' . $db->quote('%pkg_pgseo_free%'));
                $db->setQuery($qSites);
                $freeSiteIds = array_map('intval', $db->loadColumn() ?: []);

                if (!empty($freeSiteIds)) {
                    $idsCsv = implode(',', $freeSiteIds);
                    $db->setQuery('DELETE FROM ' . $db->quoteName('#__update_sites_extensions') . ' WHERE ' . $db->quoteName('update_site_id') . ' IN (' . $idsCsv . ')');
                    $db->execute();
                    $db->setQuery('DELETE FROM ' . $db->quoteName('#__update_sites') . ' WHERE ' . $db->quoteName('update_site_id') . ' IN (' . $idsCsv . ')');
                    $db->execute();
                }
            }

        return true;
    }
};
