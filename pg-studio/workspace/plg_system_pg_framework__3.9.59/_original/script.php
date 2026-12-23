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

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;

return new class () implements InstallerScriptInterface {
    private static string $preservedParams = '';

    private static function getConfigPaths(): array
    {
        return [
            JPATH_ROOT . '/media/pg_framework_config.json',
            JPATH_ROOT . '/images/pg_framework_config.backup.json',
            JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json',
            JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json',
        ];
    }

    private static function mergeNonEmpty(array $base, array $override): array
    {
        $result = $base;
        foreach ($override as $k => $v) {
            if ($v === '' || $v === null || $v === [] || $v === '{}' || $v === '[]') {
                if (!array_key_exists($k, $result)) {
                    $result[$k] = $v;
                }
                continue;
            }
            $result[$k] = $v;
        }
        return $result;
    }

    private static function readBestBackup(): array
    {
        $merged = [];
        foreach (self::getConfigPaths() as $path) {
            if (is_file($path)) {
                $raw  = (string) (@file_get_contents($path) ?: '');
                $data = json_decode($raw, true);
                if (is_array($data) && !empty($data)) {
                    $merged = self::mergeNonEmpty($merged, $data);
                }
            }
        }
        return $merged;
    }

    private static function writeAllBackups(array $data): void
    {
        if (empty($data)) {
            return;
        }
        $pretty = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($pretty === false || $pretty === '{}' || $pretty === '[]') {
            return;
        }
        foreach (self::getConfigPaths() as $path) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($path, $pretty, LOCK_EX);
        }
    }

    public function install(InstallerAdapter $adapter): bool { return true; }
    public function update(InstallerAdapter $adapter): bool { return true; }
    public function uninstall(InstallerAdapter $adapter): bool { return true; }

    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }
        if (version_compare(PHP_VERSION, '8.1.0', '<')) {
            Factory::getApplication()->enqueueMessage(
                Text::sprintf('PLG_SYSTEM_PG_FRAMEWORK_ERROR_PHP_VERSION', '8.1.0', PHP_VERSION),
                'error'
            );
            return false;
        }
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)
                ->select($db->quoteName('params'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
            $db->setQuery($q);
            $raw    = (string) ($db->loadResult() ?: '');
            $dbData = json_decode($raw, true);
            if (!is_array($dbData)) {
                $dbData = [];
            }
            $fileData = self::readBestBackup();
            $merged   = self::mergeNonEmpty($fileData, $dbData);
            if (!empty($merged)) {
                self::$preservedParams = (string) json_encode($merged, JSON_UNESCAPED_UNICODE);
                self::writeAllBackups($merged);
            }
            // Respaldar fuentes locales subidas antes de que Joomla actualice media/plg_system_pg_framework/fonts
            $fontsSrc = JPATH_ROOT . '/media/plg_system_pg_framework/fonts';
            $fontsBak = JPATH_ROOT . '/images/pg_framework_fonts_backup';
            if (is_dir($fontsSrc)) {
                if (!is_dir($fontsBak)) {
                    @mkdir($fontsBak, 0755, true);
                }
                foreach (@scandir($fontsSrc) ?: [] as $fn) {
                    if ($fn !== '.' && $fn !== '..' && $fn !== 'index.html' && is_file($fontsSrc . '/' . $fn)) {
                        @copy($fontsSrc . '/' . $fn, $fontsBak . '/' . $fn);
                    }
                }
            }
            // Respaldar badges e imágenes PG de todos los artículos (#__content.attribs)
            $aq = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('attribs')])
                ->from($db->quoteName('#__content'))
                ->where('(' . $db->quoteName('attribs') . ' LIKE ' . $db->quote('%pg_article_badge%')
                    . ' OR ' . $db->quoteName('attribs') . ' LIKE ' . $db->quote('%pg_blog_images%') . ')');
            $db->setQuery($aq);
            $artRows = $db->loadAssocList() ?: [];
            if (!empty($artRows)) {
                $artBak = [];
                foreach ($artRows as $ar) {
                    $aid = (int) ($ar['id'] ?? 0);
                    $att = json_decode((string) ($ar['attribs'] ?? '{}'), true);
                    if ($aid > 0 && is_array($att)) {
                        $entry = [];
                        if (!empty($att['pg_article_badge'])) {
                            $entry['pg_article_badge'] = $att['pg_article_badge'];
                        }
                        if (!empty($att['pg_blog_images'])) {
                            $entry['pg_blog_images'] = $att['pg_blog_images'];
                        }
                        if (!empty($entry)) {
                            $artBak[(string) $aid] = $entry;
                        }
                    }
                }
                if (!empty($artBak)) {
                    @file_put_contents(
                        JPATH_ROOT . '/images/pg_framework_articles.backup.json',
                        json_encode($artBak, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT),
                        LOCK_EX
                    );
                }
            }
        } catch (\Throwable $e) {
        }
        return true;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }
        $app = Factory::getApplication();
        $app->getLanguage()->load('plg_system_pg_framework', JPATH_PLUGINS . '/system/pg_framework');
        $extensionId = 0;
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)
                ->select([$db->quoteName('extension_id'), $db->quoteName('params')])
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'));
            $db->setQuery($q);
            $row         = $db->loadAssoc();
            $extensionId = (int) ($row['extension_id'] ?? 0);

            $preserved = json_decode(self::$preservedParams ?: '{}', true);
            if (!is_array($preserved) || empty($preserved)) {
                $preserved = self::readBestBackup();
            }
            $postDb = json_decode((string) ($row['params'] ?? '{}'), true);
            if (!is_array($postDb)) {
                $postDb = [];
            }
            $merged = self::mergeNonEmpty($postDb, $preserved);
            if (empty($merged['_v257_user_icon_migrated'])) {
                $merged['header_user_menu_enable']  = 1;
                $merged['_v257_user_icon_migrated'] = 1;
            }
            if (empty($merged['_v259_default_grid_migrated'])) {
                $merged['layout_builder_json'] = json_encode([
                    ['name' => 'Topbar', 'cols' => '6+6', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#1e293b', 'textColor' => '#f8fafc', 'padTop' => 6, 'padRight' => 0, 'padBottom' => 6, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Topbar Izquierda', 'contentType' => 'position', 'position' => 'topbar-left', 'textAlign' => 'left'], ['title' => 'Topbar Derecha', 'contentType' => 'position', 'position' => 'topbar-right', 'textAlign' => 'right']]],
                    ['name' => 'Header (Menú + Buscar + Módulos)', 'cols' => '4+8', 'container' => 'container', 'htmlTag' => 'header', 'bgMode' => 'solid', 'bg' => '#43658B', 'textColor' => '#ffffff', 'padTop' => 14, 'padRight' => 0, 'padBottom' => 14, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'sm', 'columns' => [['title' => 'Logotipo', 'contentType' => 'logo', 'position' => 'banner', 'textAlign' => 'left'], ['title' => 'Menú + Buscar + Módulos', 'contentType' => 'menu', 'position' => 'menu', 'textAlign' => 'right']]],
                    ['name' => 'Breadcrumb', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#f8fafc', 'textColor' => '#475569', 'padTop' => 10, 'padRight' => 0, 'padBottom' => 10, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#e2e8f0', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Breadcrumb', 'contentType' => 'position', 'position' => 'breadcrumbs', 'textAlign' => 'left']]],
                    ['name' => 'Banner', 'cols' => '12', 'container' => 'container-fluid', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#eef3f8', 'textColor' => '#1e293b', 'padTop' => 0, 'padRight' => 0, 'padBottom' => 0, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Banner', 'contentType' => 'position', 'position' => 'banner', 'textAlign' => 'center']]],
                    ['name' => 'Top A · Top B · Top C · Top D', 'cols' => '3+3+3+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#1e293b', 'padTop' => 24, 'padRight' => 0, 'padBottom' => 12, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Top A', 'contentType' => 'position', 'position' => 'top-a'], ['title' => 'Top B', 'contentType' => 'position', 'position' => 'top-b'], ['title' => 'Top C', 'contentType' => 'position', 'position' => 'top-c'], ['title' => 'Top D', 'contentType' => 'position', 'position' => 'top-d']]],
                    ['name' => 'Cuerpo Principal (Sidebars + Top/Componente/Bottom Content)', 'cols' => '3+6+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#1e293b', 'padTop' => 28, 'padRight' => 0, 'padBottom' => 28, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Left Sidebar', 'contentType' => 'position', 'position' => 'sidebar-left', 'bg' => '#f8fafc', 'padding' => 14, 'radius' => 8], ['title' => 'Top Content · Componente · Bottom Content', 'contentType' => 'component', 'position' => 'main-top', 'bottomPosition' => 'main-bottom', 'textAlign' => 'left'], ['title' => 'Right Sidebar', 'contentType' => 'position', 'position' => 'sidebar-right', 'bg' => '#f8fafc', 'padding' => 14, 'radius' => 8]]],
                    ['name' => 'Bottom A · Bottom B · Bottom C · Bottom D', 'cols' => '3+3+3+3', 'container' => 'container', 'htmlTag' => 'section', 'bgMode' => 'solid', 'bg' => '#f8fafc', 'textColor' => '#1e293b', 'padTop' => 24, 'padRight' => 0, 'padBottom' => 24, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Bottom A', 'contentType' => 'position', 'position' => 'bottom-a'], ['title' => 'Bottom B', 'contentType' => 'position', 'position' => 'bottom-b'], ['title' => 'Bottom C', 'contentType' => 'position', 'position' => 'bottom-c'], ['title' => 'Bottom D', 'contentType' => 'position', 'position' => 'bottom-d']]],
                    ['name' => 'Footer 1 · Footer 2', 'cols' => '6+6', 'container' => 'container', 'htmlTag' => 'footer', 'bgMode' => 'solid', 'bg' => '#0f172a', 'textColor' => '#cbd5e1', 'padTop' => 28, 'padRight' => 0, 'padBottom' => 20, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Footer 1', 'contentType' => 'position', 'position' => 'footer-1'], ['title' => 'Footer 2', 'contentType' => 'position', 'position' => 'footer-2']]],
                    ['name' => 'Copyright', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#090d16', 'textColor' => '#94a3b8', 'padTop' => 14, 'padRight' => 0, 'padBottom' => 14, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Copyright', 'contentType' => 'copyright', 'position' => 'footer', 'textAlign' => 'center']]],
                    ['name' => 'Debug', 'cols' => '12', 'container' => 'container', 'htmlTag' => 'div', 'bgMode' => 'solid', 'bg' => '#ffffff', 'textColor' => '#475569', 'padTop' => 8, 'padRight' => 0, 'padBottom' => 8, 'padLeft' => 0, 'marginTop' => 0, 'marginBottom' => 0, 'borderWidth' => 0, 'borderStyle' => 'solid', 'borderColor' => '#cbd5e1', 'radius' => 0, 'shadow' => 'none', 'columns' => [['title' => 'Debug', 'contentType' => 'position', 'position' => 'debug', 'textAlign' => 'left']]],
                ], JSON_UNESCAPED_UNICODE);
                $merged['_v259_default_grid_migrated'] = 1;
            }
            foreach (['enable_frontend', 'enable_visual_editor', 'integrate_templates_ui', 'enable_article_blog_tab'] as $sw) {
                if (array_key_exists($sw, $postDb)) {
                    $merged[$sw] = $postDb[$sw];
                }
            }
            if ($extensionId > 0 && !empty($merged)) {
                $mergedJson = json_encode($merged, JSON_UNESCAPED_UNICODE);
                $uq         = $db->getQuery(true)
                    ->update($db->quoteName('#__extensions'))
                    ->set($db->quoteName('params') . ' = ' . $db->quote($mergedJson))
                    ->where($db->quoteName('extension_id') . ' = ' . $extensionId);
                $db->setQuery($uq);
                $db->execute();
                self::writeAllBackups($merged);
            }
            // Restaurar fuentes locales subidas tras actualización de media/
            $fontsDst = JPATH_ROOT . '/media/plg_system_pg_framework/fonts';
            $fontsBak = JPATH_ROOT . '/images/pg_framework_fonts_backup';
            if (is_dir($fontsBak)) {
                if (!is_dir($fontsDst)) {
                    @mkdir($fontsDst, 0755, true);
                }
                foreach (@scandir($fontsBak) ?: [] as $fn) {
                    if ($fn !== '.' && $fn !== '..' && is_file($fontsBak . '/' . $fn) && !is_file($fontsDst . '/' . $fn)) {
                        @copy($fontsBak . '/' . $fn, $fontsDst . '/' . $fn);
                    }
                }
            }
            // Verificar y restaurar badges / imágenes PG en artículos si algún campo se perdió
            $artBakFile = JPATH_ROOT . '/images/pg_framework_articles.backup.json';
            if (is_file($artBakFile)) {
                $artBakData = json_decode((string) (@file_get_contents($artBakFile) ?: '{}'), true);
                if (is_array($artBakData)) {
                    foreach ($artBakData as $aidStr => $savedEntry) {
                        $aid = (int) $aidStr;
                        if ($aid <= 0 || !is_array($savedEntry)) {
                            continue;
                        }
                        $sq = $db->getQuery(true)->select($db->quoteName('attribs'))->from($db->quoteName('#__content'))->where($db->quoteName('id') . ' = ' . $aid);
                        $db->setQuery($sq);
                        $curAtt = json_decode((string) ($db->loadResult() ?: '{}'), true);
                        if (!is_array($curAtt)) {
                            $curAtt = [];
                        }
                        $changed = false;
                        foreach (['pg_article_badge', 'pg_blog_images'] as $kField) {
                            if (!empty($savedEntry[$kField]) && empty($curAtt[$kField])) {
                                $curAtt[$kField] = $savedEntry[$kField];
                                $changed = true;
                            }
                        }
                        if ($changed) {
                            $auq = $db->getQuery(true)
                                ->update($db->quoteName('#__content'))
                                ->set($db->quoteName('attribs') . ' = ' . $db->quote(json_encode($curAtt, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                                ->where($db->quoteName('id') . ' = ' . $aid);
                            $db->setQuery($auq);
                            $db->execute();
                        }
                    }
                }
            }
            // Recompilar pg-custom.css y PWA inmediatamente tras actualizar sin perder estilos
            $regFile = JPATH_PLUGINS . '/system/pg_framework/src/Helper/CssCompiler.php';
            $fntFile = JPATH_PLUGINS . '/system/pg_framework/src/Helper/FontManagerHelper.php';
            $pwaFile = JPATH_PLUGINS . '/system/pg_framework/src/Helper/PwaGeneratorHelper.php';
            if (is_file($fntFile)) { require_once $fntFile; }
            if (is_file($regFile)) { require_once $regFile; }
            if (is_file($pwaFile)) { require_once $pwaFile; }
            if (!empty($merged) && class_exists(\PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler::class)) {
                $db->setQuery($db->getQuery(true)->select('template')->from('#__template_styles')->where('client_id=0')->where('home=1'));
                $activeTpl = (string) ($db->loadResult() ?: 'cassiopeia');
                $regObj = new \Joomla\Registry\Registry($merged);
                \PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler::compile($regObj, $activeTpl);
                if (class_exists(\PacoGuio\Plugin\System\PgFramework\Helper\PwaGeneratorHelper::class)) {
                    \PacoGuio\Plugin\System\PgFramework\Helper\PwaGeneratorHelper::generate($regObj);
                }
            }
        } catch (\Throwable $e) {
            $extensionId = 0;
        }
        if (function_exists('opcache_invalidate')) {
            $plgBase = JPATH_PLUGINS . '/system/pg_framework';
            foreach ([
                $plgBase . '/services/provider.php',
                $plgBase . '/src/Extension/PgFramework.php',
                $plgBase . '/src/Controller/AjaxController.php',
                $plgBase . '/src/Helper/CssCompiler.php',
                $plgBase . '/src/Helper/SiteInspectorHelper.php',
                $plgBase . '/src/Field/PginfoField.php',
                $plgBase . '/tmpl/blog/default.php',
            ] as $phpCacheFile) {
                if (is_file($phpCacheFile)) {
                    @opcache_invalidate($phpCacheFile, true);
                }
            }
        }
        $editUrl = $extensionId > 0
            ? Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $extensionId, false)
            : Route::_('index.php?option=com_plugins&filter[folder]=system', false);
        $msg = ($type === 'install')
            ? Text::_('PLG_SYSTEM_PG_FRAMEWORK_INSTALL_SUCCESS_MSG')
            : Text::_('PLG_SYSTEM_PG_FRAMEWORK_UPDATE_SUCCESS_MSG');
        $label = Text::_('PLG_SYSTEM_PG_FRAMEWORK_INSTALL_GOTO_PLUGIN');
        $app->enqueueMessage(
            $msg . ' <a href="' . htmlspecialchars($editUrl, ENT_QUOTES, 'UTF-8') . '" class="btn btn-sm btn-primary ms-2">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</a>',
            'message'
        );
        return true;
    }
};
