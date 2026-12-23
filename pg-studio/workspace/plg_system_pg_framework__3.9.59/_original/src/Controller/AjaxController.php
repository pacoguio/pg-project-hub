<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Session\Session;
use Joomla\Database\DatabaseInterface;
use Joomla\Registry\Registry;
use PacoGuio\Plugin\System\PgFramework\Helper\BlogImageHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\CssCompiler;
use PacoGuio\Plugin\System\PgFramework\Helper\EditorAuthHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\FontManagerHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\PwaGeneratorHelper;
use PacoGuio\Plugin\System\PgFramework\Helper\SiteInspectorHelper;

final class AjaxController
{
    public static function handle(): array
    {
        $app = Factory::getApplication();
        $in  = $app->getInput();
        $ac  = $in->getCmd('pg_action', 'save');

        if ($ac === 'logout_editor') {
            EditorAuthHelper::clearEditorSession();
            return ['success' => true, 'message' => 'Sesión del editor cerrada.'];
        }

        if ($ac === 'logout_user') {
            EditorAuthHelper::clearEditorSession();
            $user = $app->getIdentity();
            if ($user && !$user->guest) {
                $app->logout((int) $user->id);
            }
            try {
                $session = $app->getSession();
                $session->destroy();
            } catch (\Throwable $e) {
            }
            return ['success' => true, 'message' => 'Sesión cerrada correctamente.'];
        }

        if (!Session::checkToken('request')) {
            return ['success' => false, 'message' => Text::_('JINVALID_TOKEN')];
        }

        if ($ac === 'upload_user_avatar') {
            $user   = $app->getIdentity();
            $userId = ($user && !$user->guest) ? (int) $user->id : 0;
            if ($userId <= 0 && EditorAuthHelper::authorizeFrontendEditor($app)) {
                try {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);
                    $db->setQuery($db->getQuery(true)->select('u.id')->from('#__users AS u')
                        ->join('INNER', '#__user_usergroup_map AS m ON m.user_id = u.id')
                        ->where('m.group_id = 8')->where('u.block = 0')->order('u.id ASC'));
                    $userId = (int) ($db->loadResult() ?: 0);
                } catch (\Throwable $e) {
                    $userId = 0;
                }
            }
            if ($userId <= 0) {
                return ['success' => false, 'message' => 'Inicia sesión en la web para subir tu avatar.'];
            }
            $fileArr = $in->files->get('pg_avatar_file', [], 'raw');
            return SiteInspectorHelper::uploadUserAvatar($userId, is_array($fileArr) ? $fileArr : []);
        }

        if ($ac === 'upload_user_cover') {
            $user   = $app->getIdentity();
            $userId = ($user && !$user->guest) ? (int) $user->id : 0;
            if ($userId <= 0) {
                return ['success' => false, 'message' => 'Inicia sesión en la web para subir tu portada.'];
            }
            $fileArr = $in->files->get('pg_cover_file', [], 'raw');
            return SiteInspectorHelper::uploadUserCover($userId, is_array($fileArr) ? $fileArr : []);
        }

        if ($ac === 'upload_article_blog_image') {
            $user = $app->getIdentity();
            if (!$user || $user->guest || (!$user->authorise('core.create', 'com_content') && !$user->authorise('core.edit', 'com_content'))) {
                return ['success' => false, 'message' => Text::_('JERROR_ALERTNOAUTHOR')];
            }
            $plg    = PluginHelper::getPlugin('system', 'pg_framework');
            $params = new Registry($plg->params ?? '{}');
            $fBlog = $in->files->get('pg_blog_image_file', [], 'raw');
            $res = BlogImageHelper::processArticleBlogImage(is_array($fBlog) ? $fBlog : [], $params);
            $artId = $in->getInt('article_id', 0);
            if (!empty($res['success']) && !empty($res['data']) && $artId > 0) {
                try {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);
                    $q  = $db->getQuery(true)->select(['attribs', 'images'])->from('#__content')->where('id = ' . $artId);
                    $db->setQuery($q);
                    $row = $db->loadAssoc();
                    if (is_array($row)) {
                        $att  = json_decode((string) ($row['attribs'] ?? '{}'), true) ?: [];
                        $imgs = json_decode((string) ($row['images'] ?? '{}'), true) ?: [];
                        $best = (string) ($res['data']['medium'] ?? $res['data']['small'] ?? $res['data']['large'] ?? $res['data']['original'] ?? '');
                        $full = (string) ($res['data']['large'] ?? $res['data']['medium'] ?? $best);
                        $att['pg_blog_images'] = $res['data'];
                        if ($best !== '' && empty($att['helix_ultimate_image'])) {
                            $att['helix_ultimate_image'] = $best;
                        }
                        if ($best !== '' && empty($imgs['image_intro'])) {
                            $imgs['image_intro'] = $best;
                        }
                        if ($full !== '' && empty($imgs['image_fulltext'])) {
                            $imgs['image_fulltext'] = $full;
                        }
                        $uq = $db->getQuery(true)->update('#__content')
                            ->set('attribs = ' . $db->quote(json_encode($att, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                            ->set('images = ' . $db->quote(json_encode($imgs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)))
                            ->where('id = ' . $artId);
                        $db->setQuery($uq);
                        $db->execute();
                    }
                } catch (\Throwable $e) {
                }
            }
            return $res;
        }

        if (!EditorAuthHelper::authorizeFrontendEditor($app)) {
            return ['success' => false, 'message' => Text::_('JERROR_ALERTNOAUTHOR')];
        }

        if ($ac === 'render_module_preview') {
            return ['success' => true, 'html' => SiteInspectorHelper::renderModuleById($in->getInt('module_id', 0))];
        }
        if ($ac === 'get_menu_items') {
            $mtClean = preg_replace('/[^a-zA-Z0-9_-]/', '', $in->getString('menutype', 'mainmenu')) ?: 'mainmenu';
            return ['success' => true, 'items' => SiteInspectorHelper::getMenuItemsByType($mtClean)];
        }
        if ($ac === 'mutate_menu_item') {
            $mtClean = preg_replace('/[^a-zA-Z0-9_-]/', '', $in->getString('menutype', 'mainmenu')) ?: 'mainmenu';
            return SiteInspectorHelper::mutateMenuItem($in->getCmd('operation', ''), $in->getInt('item_id', 0), $mtClean, $in->getString('title', ''));
        }
        if ($ac === 'list_media') {
            return ['success' => true, 'images' => SiteInspectorHelper::listSiteImages()];
        }
        if ($ac === 'upload_media') {
            $mediaFile = $in->files->get('pg_media_file', [], 'raw');
            return SiteInspectorHelper::uploadSiteImage(is_array($mediaFile) ? $mediaFile : [], $in->getString('pg_target_folder', 'images/pg_framework'));
        }
        if ($ac === 'upload_font') {
            $fontFile = $in->files->get('pg_font_file', [], 'raw');
            $r = FontManagerHelper::installUploadedFont(is_array($fontFile) ? $fontFile : [], $in->getString('pg_font_name', ''));
            if (!empty($r['success'])) {
                $p = PluginHelper::getPlugin('system', 'pg_framework');
                CssCompiler::compile(new Registry($p->params ?? '{}'), self::getActiveSiteTemplate());
            }
            return $r;
        }
        if ($ac === 'sync_fonts') {
            $f = FontManagerHelper::syncFonts();
            $p = PluginHelper::getPlugin('system', 'pg_framework');
            CssCompiler::compile(new Registry($p->params ?? '{}'), self::getActiveSiteTemplate());
            return ['success' => true, 'message' => 'Catálogo sincronizado (' . count($f) . ' locales).', 'fonts' => $f];
        }

        return self::saveConfig();
    }

    public static function saveConfig(): array
    {
        $app = Factory::getApplication();
        $new = $app->getInput()->get('params', [], 'raw');
        if (!is_array($new)) {
            $new = [];
        }
        $baseArr = [];
        foreach ([JPATH_ROOT . '/media/pg_framework_config.json', JPATH_ROOT . '/media/plg_system_pg_framework/pg_framework_config.json', JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json'] as $cfgCandidate) {
            if (is_file($cfgCandidate)) {
                $arrC = json_decode((string) (@file_get_contents($cfgCandidate) ?: ''), true);
                if (is_array($arrC) && count($arrC) > count($baseArr)) {
                    $baseArr = $arrC;
                }
            }
        }
        try {
            $dbRead = Factory::getContainer()->get(DatabaseInterface::class);
            $qRead  = $dbRead->getQuery(true)->select('params')->from('#__extensions')
                ->where('type = ' . $dbRead->quote('plugin'))
                ->where('folder = ' . $dbRead->quote('system'))
                ->where('element = ' . $dbRead->quote('pg_framework'));
            $dbRead->setQuery($qRead);
            $plgArr = json_decode((string) ($dbRead->loadResult() ?: '{}'), true);
            if (is_array($plgArr) && !empty($plgArr)) {
                $baseArr = array_merge($baseArr, $plgArr);
            }
        } catch (\Throwable $e) {
        }
        $reg = new Registry($baseArr);

        $pre = [];
        foreach (['enable_frontend', 'enable_visual_editor', 'integrate_templates_ui', 'enable_article_blog_tab', '_v140_migrated'] as $pk) {
            $pre[$pk] = $reg->get($pk, 1);
        }
        foreach ($new as $k => $v) {
            if (is_string($k) && preg_match('/^[a-z0-9_]+$/', $k) === 1) {
                $reg->set($k, $v);
            }
        }
        $checkboxes = [
            'logo_show_slogan', 'logo_text_underline', 'logo_text_font_enable', 'slogan_font_enable', 'footer_enable', 'header_btn_login_enable', 'header_guest_login_enable', 'header_login_show_dropdown', 'header_btn_cart_enable',
            'header_edge_to_edge', 'header_search_enable', 'header_user_menu_enable', 'header_user_show_name', 'header_user_show_profile', 'header_user_show_edit_profile', 'header_user_show_avatar_upload', 'header_user_show_logout', 'header_user_avatar_random',
            'body_preloader', 'body_boxed', 'footer_copyright_enable', 'back_to_top',
            'social_enable', 'contact_enable', 'coming_soon_enable', 'coming_soon_show_social',
            'coming_soon_show_title', 'coming_soon_show_content', 'coming_soon_show_countdown',
            'custom_style_enable', 'menu_indicator_enable', 'menu_indicator_show_hover', 'topbar_enable', 'sticky_header', 'header_shrink_enable', 'header_shrink_hide_logo', 'offcanvas_enable', 'offcanvas_show_search', 'offcanvas_show_user', 'mobile_hide_header', 'smooth_scroll', 'load_utility_classes',
            'typo_body_enable', 'typo_heading_enable', 'typo_nav_enable', 'typo_btn_enable', 'typo_footer_enable', 'typo_custom_enable',
            'blog_show_search', 'blog_show_cat_filter', 'blog_img_small', 'blog_img_thumb',
            'blog_img_medium', 'blog_img_large', 'blog_hide_tags', 'blog_social_share', 'blog_author_info',
            'blog_open_graph', 'blog_reading_progress', 'blog_related_enable', 'blog_related_in_blog', 'blog_related_in_list', 'blog_related_in_article', 'blog_related_show_img', 'blog_related_show_date', 'blog_related_show_excerpt', 'article_reader_tools', 'blog_rm_arrow', 'article_toc_open', 'sliding_panel_enable', 'sliding_panel_show_studio', 'blog_title_underline', 'ext_links_enable', 'blog_social_share', 'catlist_enable', 'catlist_show_desc', 'catlist_show_search', 'catlist_show_icon', 'catlist_show_badge', 'catlist_show_numbers', 'catlist_show_date', 'catlist_show_author', 'catlist_show_hits', 'catlist_show_btn', 'ext_links_underline', 'ext_links_icon', 'ext_links_newtab',
            'minify_generated_css', 'compress_js', 'pwa_enable',
        ];
        foreach ($checkboxes as $cb) {
            $reg->set($cb, isset($new[$cb]) && (int) $new[$cb] === 1 ? 1 : 0);
        }
        foreach ($pre as $pk => $pv) {
            $reg->set($pk, $pv);
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $db->setQuery(
            $db->getQuery(true)->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = ' . $db->quote($reg->toString()))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_framework'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
        );

        if ($db->execute()) {
            $jsonMaster = json_encode($reg->toArray(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            @file_put_contents(JPATH_ROOT . '/media/pg_framework_config.json', $jsonMaster, LOCK_EX);
            @file_put_contents(JPATH_ROOT . '/images/pg_framework_config.backup.json', $jsonMaster, LOCK_EX);
            $pluginMediaDir = JPATH_ROOT . '/media/plg_system_pg_framework';
            if (!is_dir($pluginMediaDir)) {
                @mkdir($pluginMediaDir, 0755, true);
            }
            @file_put_contents($pluginMediaDir . '/pg_framework_config.json', $jsonMaster, LOCK_EX);
            @file_put_contents(JPATH_PLUGINS . '/system/pg_framework/pg_framework_config.json', $jsonMaster, LOCK_EX);

            foreach (['_system', 'page', 'com_plugins', 'com_content', 'com_modules'] as $cGrp) {
                try {
                    $cache = Factory::getContainer()->get(\Joomla\CMS\Cache\CacheControllerFactoryInterface::class)
                        ->createCacheController('callback', ['defaultgroup' => $cGrp]);
                    $cache->clean();
                } catch (\Throwable $e) {
                }
            }

            $activeTpl = self::getActiveSiteTemplate();
            $ok        = CssCompiler::compile($reg, $activeTpl);
            PwaGeneratorHelper::generate($reg);

            $tplCandidates = array_unique([basename($activeTpl), 'cassiopeia']);
            if (is_dir(JPATH_SITE . '/templates')) {
                foreach (@scandir(JPATH_SITE . '/templates') ?: [] as $tDir) {
                    if ($tDir !== '.' && $tDir !== '..' && is_dir(JPATH_SITE . '/templates/' . $tDir)) {
                        $tplCandidates[] = $tDir;
                    }
                }
            }
            foreach ($tplCandidates as $tCand) {
                foreach (['category', 'featured'] as $vName) {
                    $overrideFile = JPATH_SITE . '/templates/' . $tCand . '/html/com_content/' . $vName . '/pgblog.php';
                    if (is_file($overrideFile)) {
                        @unlink($overrideFile);
                        clearstatcache(true, $overrideFile);
                    }
                }
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate(JPATH_PLUGINS . '/system/pg_framework/src/Extension/PgFramework.php', true);
                @opcache_invalidate(JPATH_PLUGINS . '/system/pg_framework/tmpl/blog/default.php', true);
            }
            $savedCount = count($new);
            return [
                'success' => $ok,
                'message' => $ok
                    ? (Text::_('PLG_SYSTEM_PG_FRAMEWORK_MSG_CSS_COMPILED') . ' (' . $savedCount . ' campos)')
                    : Text::_('PLG_SYSTEM_PG_FRAMEWORK_MSG_CSS_ERROR'),
                'params'  => $reg->toArray(),
            ];
        }
        return ['success' => false, 'message' => Text::_('PLG_SYSTEM_PG_FRAMEWORK_MSG_SAVE_ERROR')];
    }

    private static function getActiveSiteTemplate(): string
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select('template')->from('#__template_styles')->where('client_id=0')->where('home=1'));
            return (string) ($db->loadResult() ?: 'cassiopeia');
        } catch (\Throwable $e) {
            return 'cassiopeia';
        }
    }

    private function syncLayoutPositionsToChildTemplate(array $params): void
    {
        try {
            if (empty($params['layout_builder_json'])) {
                return;
            }
            $rows = json_decode((string) $params['layout_builder_json'], true);
            if (!is_array($rows)) {
                return;
            }
            $positions = [];
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['columns'])) {
                    continue;
                }
                foreach ($row['columns'] as $col) {
                    if (!is_array($col)) {
                        continue;
                    }
                    foreach (['position', 'bottomPosition'] as $k) {
                        $p = trim((string) ($col[$k] ?? ''));
                        if ($p !== '' && !in_array($p, $positions, true)) {
                            $positions[] = $p;
                        }
                    }
                }
            }
            if (empty($positions)) {
                return;
            }
            $app = \Joomla\CMS\Factory::getApplication();
            $tpl = (string) $app->getTemplate();
            if ($tpl === '' || strtolower($tpl) === 'cassiopeia') {
                return;
            }
            $tplDir = JPATH_SITE . '/templates/' . basename($tpl);
            $xmlFile = $tplDir . '/templateDetails.xml';
            if (!is_file($xmlFile) || !is_writable($xmlFile)) {
                return;
            }
            $dom = new \DOMDocument('1.0', 'utf-8');
            $dom->preserveWhiteSpace = false;
            $dom->formatOutput = true;
            if (@$dom->loadXML((string) file_get_contents($xmlFile)) === false) {
                return;
            }
            $root = $dom->documentElement;
            if (!$root) {
                return;
            }
            $isChild = ($root->getElementsByTagName('parent')->length > 0) || str_contains(strtolower($tpl), 'child');
            if (!$isChild) {
                return;
            }
            $posNodes = $root->getElementsByTagName('positions');
            $positionsEl = $posNodes->length > 0 ? $posNodes->item(0) : null;
            if (!$positionsEl) {
                $positionsEl = $dom->createElement('positions');
                $root->appendChild($positionsEl);
            }
            $existing = [];
            foreach ($positionsEl->getElementsByTagName('position') as $pNode) {
                $existing[] = trim((string) $pNode->textContent);
            }
            $added = false;
            foreach ($positions as $pos) {
                $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $pos);
                if ($clean === '' || in_array($clean, ['component', 'debug'], true) || in_array($clean, $existing, true)) {
                    continue;
                }
                $positionsEl->appendChild($dom->createElement('position', $clean));
                $existing[] = $clean;
                $added = true;
            }
            if ($added) {
                if (!is_file($xmlFile . '.pg-bak')) {
                    @copy($xmlFile, $xmlFile . '.pg-bak');
                }
                $saved = $dom->saveXML();
                if (is_string($saved) && $saved !== '') {
                    @file_put_contents($xmlFile, $saved, LOCK_EX);
                }
            }
        } catch (\Throwable $e) {
        }
    }
}
