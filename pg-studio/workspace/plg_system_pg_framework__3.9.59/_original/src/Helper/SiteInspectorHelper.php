<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Helper\ModuleHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\Path;
use Joomla\Database\DatabaseInterface;

final class SiteInspectorHelper
{
    public static function getTemplatePositions(string $tpl): array
    {
        $p = ['topbar-left', 'topbar-right', 'menu', 'search', 'banner', 'top-a', 'top-b', 'main-top', 'sidebar-left', 'sidebar-right', 'main-bottom', 'bottom-a', 'bottom-b', 'footer', 'footer-1', 'footer-2', 'pg-panel-deslizante'];
        $x = JPATH_SITE . '/templates/' . basename($tpl) . '/templateDetails.xml';
        if (is_file($x)) {
            $x = @simplexml_load_file($x);
            if ($x !== false && isset($x->positions->position)) {
                $f = [];
                foreach ($x->positions->position as $pos) {
                    $v = trim((string) $pos);
                    if ($v !== '') {
                        $f[] = $v;
                    }
                }
                if (!empty($f)) {
                    $p = array_values(array_unique(array_merge($f, $p)));
                }
            }
        }
        
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)
                ->select('DISTINCT ' . $db->quoteName('position'))
                ->from($db->quoteName('#__modules'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('published') . ' IN (0, 1)')
                ->where($db->quoteName('position') . ' != ' . $db->quote(''));
            $db->setQuery($q);
            $extra = $db->loadColumn() ?: [];
            foreach ($extra as $pos) {
                $v = trim((string) $pos);
                if ($v !== '' && !in_array($v, $p, true)) {
                    $p[] = $v;
                }
            }
        } catch (\Throwable $e) {
        }

        return $p;
    }

    public static function getSiteModules(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)
                ->select([$db->quoteName('id'), $db->quoteName('title'), $db->quoteName('module'), $db->quoteName('position')])
                ->from($db->quoteName('#__modules'))
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('published') . ' = 1')
                ->order($db->quoteName('title') . ' ASC');
            $db->setQuery($q);
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function renderModuleById(int $moduleId): string
    {
        if ($moduleId <= 0) {
            return '';
        }
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)->select('*')->from($db->quoteName('#__modules'))
                ->where($db->quoteName('id') . ' = ' . $moduleId)
                ->where($db->quoteName('client_id') . ' = 0')
                ->where($db->quoteName('published') . ' = 1');
            $db->setQuery($q);
            $modObj = $db->loadObject();
            if (!is_object($modObj)) {
                return '';
            }
            $modObj->user  = 0;
            $modObj->name  = preg_replace('/^mod_/', '', (string) $modObj->module);
            $modObj->style = null;
            return (string) ModuleHelper::renderModule($modObj, ['style' => 'html5']);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function getSiteMenus(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select(['menutype', 'title'])->from('#__menu_types')->where('client_id=0')->order('title ASC'));
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [['menutype' => 'mainmenu', 'title' => 'Main Menu']];
        }
    }

    public static function getMenuItemsByType(string $mt): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $q  = $db->getQuery(true)
                ->select(['id', 'title', 'link', 'level', 'parent_id', 'published', 'home'])
                ->from('#__menu')
                ->where('client_id = 0')
                ->where('menutype = ' . $db->quote($mt))
                ->where('published IN (0, 1)')
                ->where('id > 1')
                ->order('lft ASC');
            $db->setQuery($q);
            $rows = $db->loadAssocList() ?: [];
            if (empty($rows)) {
                $q2 = $db->getQuery(true)
                    ->select(['id', 'title', 'link', 'level', 'parent_id', 'published', 'home'])
                    ->from('#__menu')
                    ->where('menutype = ' . $db->quote($mt))
                    ->where('published >= 0')
                    ->where('id > 1')
                    ->order('lft ASC');
                $db->setQuery($q2);
                $rows = $db->loadAssocList() ?: [];
            }
            return $rows;
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function renderDropdownMenuLinks(string $menutype): array
    {
        $rows = self::getMenuItemsByType($menutype);
        $out  = [];
        foreach ($rows as $r) {
            if ((int) ($r['published'] ?? 1) !== 1) {
                continue;
            }
            $rawLink = (string) ($r['link'] ?? 'index.php');
            $href    = str_starts_with($rawLink, 'http') ? $rawLink : Route::_($rawLink);
            $out[]   = ['title' => (string) ($r['title'] ?? ''), 'href' => $href, 'level' => (int) ($r['level'] ?? 1)];
        }
        return $out;
    }

    public static function getUserAvatarUrl(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        $dir = JPATH_ROOT . '/images/pg_avatars';
        if (is_dir($dir)) {
            foreach (@glob($dir . '/user-' . $userId . '.*') ?: [] as $match) {
                if (is_file($match)) {
                    return rtrim(Uri::root(true), '/') . '/images/pg_avatars/' . basename($match) . '?v=' . (@filemtime($match) ?: time());
                }
            }
        }
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select('params')->from('#__users')->where('id = ' . $userId));
            $rawParams = json_decode((string) ($db->loadResult() ?: '{}'), true);
            if (is_array($rawParams)) {
                foreach (['avatar', 'image', 'user_avatar'] as $k) {
                    if (!empty($rawParams[$k]) && is_string($rawParams[$k])) {
                        $clean = explode('#', trim($rawParams[$k]))[0];
                        if ($clean !== '') {
                            return (str_starts_with($clean, 'http') || str_starts_with($clean, '/')) ? $clean : (rtrim(Uri::root(true), '/') . '/' . ltrim($clean, '/'));
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return '';
    }

    public static function uploadUserAvatar(int $userId, array $fileInfo): array
    {
        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Debes iniciar sesión para subir avatar.'];
        }
        if (empty($fileInfo['tmp_name']) || !is_uploaded_file($fileInfo['tmp_name'])) {
            return ['success' => false, 'message' => 'Archivo de avatar no válido.'];
        }
        $ext = strtolower(pathinfo((string) ($fileInfo['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['success' => false, 'message' => 'Usa JPG, PNG o WebP.'];
        }
        if ((int) ($fileInfo['size'] ?? 0) > 4 * 1024 * 1024) {
            return ['success' => false, 'message' => 'El avatar supera los 4 MB.'];
        }
        $dir = JPATH_ROOT . '/images/pg_avatars';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['success' => false, 'message' => 'No se pudo crear images/pg_avatars.'];
        }
        foreach (@glob($dir . '/user-' . $userId . '.*') ?: [] as $old) {
            @unlink($old);
        }
        $fn = 'user-' . $userId . '.' . $ext;
        if (!@move_uploaded_file($fileInfo['tmp_name'], $dir . '/' . $fn)) {
            return ['success' => false, 'message' => 'No se pudo guardar el avatar.'];
        }
        return [
            'success' => true,
            'message' => 'Avatar actualizado.',
            'url'     => rtrim(Uri::root(true), '/') . '/images/pg_avatars/' . $fn,
        ];
    }


    public static function getUserCoverUrl(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }
        $dir = JPATH_ROOT . '/images/pg_avatars';
        if (is_dir($dir)) {
            foreach (@glob($dir . '/cover-' . $userId . '.*') ?: [] as $match) {
                if (is_file($match)) {
                    return rtrim(Uri::root(true), '/') . '/images/pg_avatars/' . basename($match) . '?v=' . (@filemtime($match) ?: time());
                }
            }
        }
        return '';
    }

    public static function uploadUserCover(int $userId, array $fileInfo): array
    {
        if ($userId <= 0) {
            return ['success' => false, 'message' => 'Debes iniciar sesión para cambiar la portada.'];
        }
        if (empty($fileInfo['tmp_name']) || !is_uploaded_file($fileInfo['tmp_name'])) {
            return ['success' => false, 'message' => 'Archivo de portada no válido.'];
        }
        $ext = strtolower(pathinfo((string) ($fileInfo['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['success' => false, 'message' => 'Usa JPG, PNG o WebP.'];
        }
        if ((int) ($fileInfo['size'] ?? 0) > 6 * 1024 * 1024) {
            return ['success' => false, 'message' => 'La portada supera los 6 MB.'];
        }
        $dir = JPATH_ROOT . '/images/pg_avatars';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['success' => false, 'message' => 'No se pudo crear images/pg_avatars.'];
        }
        foreach (@glob($dir . '/cover-' . $userId . '.*') ?: [] as $old) {
            @unlink($old);
        }
        $fn = 'cover-' . $userId . '.' . $ext;
        if (!@move_uploaded_file($fileInfo['tmp_name'], $dir . '/' . $fn)) {
            return ['success' => false, 'message' => 'No se pudo guardar la imagen de cabecera.'];
        }
        return [
            'success' => true,
            'message' => 'Imagen de cabecera actualizada.',
            'url'     => rtrim(Uri::root(true), '/') . '/images/pg_avatars/' . $fn . '?v=' . time(),
        ];
    }

    public static function mutateMenuItem(string $op, int $id, string $mt, string $t = ''): array
    {
        try {
            $items = self::getMenuItemsByType($mt);
            $idx   = -1;
            foreach ($items as $i => $r) {
                if ((int) $r['id'] === $id) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === -1 && $op !== 'create') {
                return ['success' => false, 'message' => 'No encontrado.', 'items' => $items];
            }
            $table = Table::getInstance('Menu');
            if ($op === 'rename' && $t !== '') {
                if ($table->load($id)) { $table->title = trim($t); $table->store(); }
            } elseif ($op === 'toggle_publish') {
                if ($table->load($id)) { $table->published = ((int) $table->published === 1) ? 0 : 1; $table->store(); }
            } elseif ($op === 'indent') {
                if ($idx > 0 && $table->load($id)) { $table->setLocation((int) $items[$idx - 1]['id'], 'last-child'); $table->store(); $table->rebuild(); }
            } elseif ($op === 'outdent') {
                if ($table->load($id) && (int) $table->parent_id > 1) {
                    $cp = (int) $table->parent_id;
                    $pt = Table::getInstance('Menu');
                    $gp = 1;
                    if ($pt->load($cp) && (int) $pt->parent_id >= 1) { $gp = (int) $pt->parent_id; }
                    $table->setLocation($cp, 'after'); $table->parent_id = $gp; $table->store(); $table->rebuild();
                }
            } elseif ($op === 'move_up') {
                $cp = (int) $items[$idx]['parent_id'];
                for ($j = $idx - 1; $j >= 0; $j--) {
                    if ((int) $items[$j]['parent_id'] === $cp) {
                        if ($table->load($id)) { $table->setLocation((int) $items[$j]['id'], 'before'); $table->store(); $table->rebuild(); }
                        break;
                    }
                }
            } elseif ($op === 'move_down') {
                $cp = (int) $items[$idx]['parent_id'];
                for ($j = $idx + 1, $len = count($items); $j < $len; $j++) {
                    if ((int) $items[$j]['parent_id'] === $cp) {
                        if ($table->load($id)) { $table->setLocation((int) $items[$j]['id'], 'after'); $table->store(); $table->rebuild(); }
                        break;
                    }
                }
            } elseif (in_array($op, ['move_after', 'move_before', 'make_child'], true)) {
                $targetId = (int) $t;
                if ($targetId > 0 && $targetId !== $id && $table->load($id)) {
                    $loc = $op === 'make_child' ? 'last-child' : ($op === 'move_before' ? 'before' : 'after');
                    $table->setLocation($targetId, $loc);
                    if ($table->store()) {
                        if (method_exists($table, 'rebuildPath')) {
                            $table->rebuildPath($id);
                        }
                        $table->rebuild(1);
                    }
                }
            } elseif ($op === 'create' && trim($t) !== '') {
                $cl = trim($t);
                $al = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $cl)), '-') ?: 'item-' . time();
                $table->bind([
                    'menutype' => $mt, 'title' => $cl, 'alias' => $al . '-' . random_int(10, 99),
                    'path' => $al, 'link' => 'index.php?option=com_content&view=featured', 'type' => 'component',
                    'published' => 1, 'parent_id' => 1, 'level' => 1, 'component_id' => 22,
                    'access' => 1, 'client_id' => 0, 'language' => '*',
                ]);
                $table->setLocation(1, 'last-child');
                if ($table->check()) { $table->store(); $table->rebuild(); }
            }
            return ['success' => true, 'message' => 'Menú actualizado.', 'items' => self::getMenuItemsByType($mt)];
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage(), 'items' => self::getMenuItemsByType($mt)];
        }
    }

    public static function listSiteImages(): array
    {
        $results = [];
        $allowed = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'ico', 'gif'];
        $roots   = ['images', 'media/plg_system_pg_framework/images'];
        $prefix  = rtrim(Uri::root(true), '/') . '/';

        foreach ($roots as $baseRel) {
            $baseAbs = JPATH_ROOT . '/' . $baseRel;
            if (!is_dir($baseAbs)) {
                continue;
            }
            try {
                $iterator = new \RecursiveIteratorIterator(
                    new \RecursiveDirectoryIterator($baseAbs, \FilesystemIterator::SKIP_DOTS),
                    \RecursiveIteratorIterator::SELF_FIRST
                );
                $iterator->setMaxDepth(4);
                foreach ($iterator as $fileInfo) {
                    if (!$fileInfo->isFile()) {
                        continue;
                    }
                    $ext = strtolower($fileInfo->getExtension());
                    if (!in_array($ext, $allowed, true)) {
                        continue;
                    }
                    $fullPath = str_replace('\\', '/', $fileInfo->getPathname());
                    $rootPath = str_replace('\\', '/', JPATH_ROOT) . '/';
                    $relPath  = ltrim(str_replace($rootPath, '', $fullPath), '/');
                    $results[] = [
                        'name'   => $fileInfo->getFilename(),
                        'folder' => dirname($relPath),
                        'path'   => $relPath,
                        'url'    => $prefix . $relPath,
                    ];
                    if (count($results) >= 240) {
                        return $results;
                    }
                }
            } catch (\Throwable $e) {
                continue;
            }
        }
        return $results;
    }

    public static function uploadSiteImage(array $f, string $targetFolder = 'images/pg_framework'): array
    {
        if (empty($f['tmp_name']) || !is_uploaded_file($f['tmp_name'])) {
            return ['success' => false, 'message' => 'Imagen inválida.'];
        }
        $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
        if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp', 'svg', 'ico', 'gif'], true)) {
            return ['success' => false, 'message' => 'Formato no permitido.'];
        }
        $cleanFolder = trim(str_replace('\\', '/', $targetFolder), '/');
        if ($cleanFolder === '' || (!str_starts_with($cleanFolder, 'images') && !str_starts_with($cleanFolder, 'media/plg_system_pg_framework/images'))) {
            $cleanFolder = 'images/pg_framework';
        }
        $cleanFolder = preg_replace('/[^a-zA-Z0-9_\/-]/', '', $cleanFolder) ?: 'images/pg_framework';
        $abs = Path::clean(JPATH_ROOT . '/' . $cleanFolder);
        if (!str_starts_with($abs, Path::clean(JPATH_ROOT . '/images')) && !str_starts_with($abs, Path::clean(JPATH_ROOT . '/media/plg_system_pg_framework/images'))) {
            return ['success' => false, 'message' => 'Ruta de destino no permitida.'];
        }
        if (!is_dir($abs)) {
            @mkdir($abs, 0755, true);
        }
        $fn = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo((string) $f['name'], PATHINFO_FILENAME))), '-') . '-' . substr((string) time(), -4) . '.' . $ext;
        if (!@move_uploaded_file($f['tmp_name'], $abs . '/' . $fn)) {
            return ['success' => false, 'message' => 'Error de servidor.'];
        }
        return [
            'success' => true,
            'message' => 'Subida.',
            'path'    => $cleanFolder . '/' . $fn,
            'url'     => rtrim(Uri::root(true), '/') . '/' . $cleanFolder . '/' . $fn,
            'images'  => self::listSiteImages(),
        ];
    }


    public static function getBadgeIconSvg(string $iconKey): string
    {
        return match ($iconKey) {
            'star' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
            'star-outline' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>',
            'flame' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2c.5 3.5-1.5 5.5-3 7.5-1.2 1.6-2 3.2-2 5 0 3.3 2.7 6 6 6s6-2.7 6-6c0-4.4-3.3-8.1-7-12.5zm0 16c-1.7 0-3-1.3-3-3 0-1.1.6-2.1 1.5-3 .4 1.1 1.3 1.8 2.5 1.8.8 0 1.5-.3 2-.8.3.6.5 1.3.5 2 0 1.7-1.6 3-3.5 3z"/></svg>',
            'bolt' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
            'sparkles' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.2 5.8L20 10l-5.8 2.2L12 18l-2.2-5.8L4 10l5.8-2.2L12 2zm7 13l1.1 2.9L23 19l-2.9 1.1L19 23l-1.1-2.9L15 19l2.9-1.1L19 15z"/></svg>',
            'crown' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M2 18h20v2H2v-2zm2-2L2 6l5.5 4.5L12 4l4.5 6.5L22 6l-2 10H4z"/></svg>',
            'gem' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polygon points="6 3 18 3 22 9 12 21 2 9 6 3"/><line x1="2" y1="9" x2="22" y2="9"/></svg>',
            'award' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="8" r="6"/><polyline points="8.21 13.89 7 23 12 20 17 23 15.79 13.88"/></svg>',
            'trophy' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></svg>',
            'tag' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>',
            'percent' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><line x1="19" y1="5" x2="5" y2="19"/><circle cx="6.5" cy="6.5" r="2.5"/><circle cx="17.5" cy="17.5" r="2.5"/></svg>',
            'gift' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>',
            'check' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>',
            'shield-check' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><polyline points="9 12 11 14 15 10"/></svg>',
            'rocket' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M4.5 16.5c-1.5 1.26-2 5-2 5s3.74-.5 5-2c.71-.84.7-2.13-.09-2.91a2.18 2.18 0 0 0-2.91-.09z"/><path d="m12 15-3-3a22 22 0 0 1 2-3.95A12.88 12.88 0 0 1 22 2c0 2.72-.78 7.5-6 11a22.35 22.35 0 0 1-4 2z"/></svg>',
            'trending-up' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"/><polyline points="17 6 23 6 23 12"/></svg>',
            'megaphone' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="m3 11 18-5v12L3 13v-2z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/></svg>',
            'bell' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>',
            'clock' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
            'calendar' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>',
            'pin' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M16 3H8v2h1v5l-2 2v2h4v7l1 1 1-1v-7h4v-2l-2-2V5h1V3z"/></svg>',
            'bookmark' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/></svg>',
            'heart' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>',
            'thumbs-up' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 9V5a3 3 0 0 0-3-3l-4 9v11h11.28a2 2 0 0 0 2-1.7l1.38-9a2 2 0 0 0-2-2.3zM7 22H4a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2h3"/></svg>',
            'eye' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
            'video' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="5 3 19 12 5 21 5 3"/></svg>',
            'camera' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>',
            'mic' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/><path d="M19 10v2a7 7 0 0 1-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/></svg>',
            'book' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>',
            'file-text' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>',
            'code' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/></svg>',
            'download' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>',
            'lock' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
            'lightbulb' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M9 18h6"/><path d="M10 22h4"/><path d="M15.09 14c.18-.98.65-1.74 1.41-2.5A4.65 4.65 0 0 0 18 8 6 6 0 0 0 6 8c0 1 .23 2.23 1.5 3.5A4.61 4.61 0 0 1 8.91 14"/></svg>',
            'compass' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
            'info' => '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.3" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>',
            default => '',
        };
    }

    public static function renderArticleBadgeFromAttribs(array $attribs): array
    {
        $raw = $attribs['pg_article_badge'] ?? null;
        if (is_string($raw) && $raw !== '') {
            $raw = json_decode($raw, true);
        }
        if (!is_array($raw) || (int) ($raw['enable'] ?? 0) !== 1) {
            return ['html' => '', 'position' => 'top-left'];
        }
        $text = trim((string) ($raw['text'] ?? ''));
        $icon = trim((string) ($raw['icon'] ?? 'none'));
        if ($text === '' && ($icon === '' || $icon === 'none')) {
            return ['html' => '', 'position' => 'top-left'];
        }

        $allowedPos = ['top-left', 'top-right', 'bottom-left', 'bottom-right', 'above-title', 'inline-title', 'below-title'];
        $pos        = in_array($raw['position'] ?? 'top-left', $allowedPos, true) ? (string) $raw['position'] : 'top-left';

        $allowedShapes = ['pill', 'rounded', 'square', 'ribbon-left', 'ribbon-right', 'tag-cut'];
        $shape         = in_array($raw['shape'] ?? 'pill', $allowedShapes, true) ? (string) $raw['shape'] : 'pill';

        $sanitizeHex = static function (string $val, string $fallback): string {
            $v = trim($val);
            return preg_match('/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{6})$/', $v) === 1 ? strtolower($v) : $fallback;
        };

        $bgMode  = ($raw['bgMode'] ?? 'solid') === 'gradient' ? 'gradient' : 'solid';
        $bg1     = $sanitizeHex((string) ($raw['bg'] ?? '#43658B'), '#43658B');
        $bg2     = $sanitizeHex((string) ($raw['bg2'] ?? '#1e293b'), '#1e293b');
        $txtCol  = $sanitizeHex((string) ($raw['textColor'] ?? '#ffffff'), '#ffffff');
        $bcCol   = $sanitizeHex((string) ($raw['borderColor'] ?? '#ffffff'), '#ffffff');
        $bw      = max(0, min(5, (int) ($raw['borderWidth'] ?? 0)));
        $fSize   = max(9, min(20, (int) ($raw['fontSize'] ?? 11)));
        $fWeight = in_array((int) ($raw['fontWeight'] ?? 700), [400, 500, 600, 700, 800], true) ? (int) $raw['fontWeight'] : 700;
        $fTrans  = in_array($raw['transform'] ?? 'uppercase', ['none', 'uppercase', 'capitalize', 'lowercase'], true) ? (string) $raw['transform'] : 'uppercase';
        $shadow  = in_array($raw['shadow'] ?? 'sm', ['none', 'sm', 'md'], true) ? (string) $raw['shadow'] : 'sm';
        $padY    = max(2, min(16, (int) ($raw['padY'] ?? 4)));
        $padX    = max(5, min(28, (int) ($raw['padX'] ?? 10)));
        $offset  = max(0, min(32, (int) ($raw['offset'] ?? 12)));

        $bgCss = $bgMode === 'gradient'
            ? "background-image:linear-gradient(135deg,{$bg1},{$bg2});"
            : "background-color:{$bg1};";
        $borderCss = $bw > 0 ? "border:{$bw}px solid {$bcCol};" : '';

        $styleAttr = "--pg-badge-offset:{$offset}px;{$bgCss}color:{$txtCol};{$borderCss}"
            . "font-size:{$fSize}px;font-weight:{$fWeight};text-transform:{$fTrans};"
            . "padding:{$padY}px {$padX}px;";

        $iconHtml = '';
        if ($icon === 'custom') {
            $customUrl = trim((string) ($raw['customIcon'] ?? ''));
            if ($customUrl !== '') {
                $prefix = rtrim(Uri::root(true), '/');
                $src    = (str_starts_with($customUrl, 'http') || str_starts_with($customUrl, '/'))
                    ? $customUrl
                    : ($prefix !== '' ? $prefix . '/' : '/') . ltrim($customUrl, '/');
                $iconHtml = '<span class="pg-article-badge__icon"><img src="' . htmlspecialchars($src, ENT_QUOTES, 'UTF-8') . '" alt="" width="13" height="13" /></span>';
            }
        } elseif ($icon !== '' && $icon !== 'none') {
            $svg = self::getBadgeIconSvg($icon);
            if ($svg !== '') {
                $iconHtml = '<span class="pg-article-badge__icon">' . $svg . '</span>';
            }
        }

        $slugSource = $text !== '' ? $text : $icon;
        $badgeSlug  = self::slugifyBadge($slugSource);
        $badgeHref  = self::buildBadgeFilterUrl($badgeSlug);

        $textHtml = $text !== '' ? '<span class="pg-article-badge__text">' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span>' : '';
        $cls      = 'pg-article-badge js-pg-badge-filter pg-badge-pos--' . $pos . ' pg-badge-shape--' . $shape . ' pg-badge-shadow--' . $shadow;
        $titleAtr = $text !== '' ? ' title="' . htmlspecialchars('Ver artículos con distintivo: ' . $text, ENT_QUOTES, 'UTF-8') . '"' : '';

        return [
            'html'     => '<span role="button" tabindex="0" data-badge-url="' . htmlspecialchars($badgeHref, ENT_QUOTES, 'UTF-8') . '" class="' . $cls . '" data-pg-badge="' . htmlspecialchars($badgeSlug, ENT_QUOTES, 'UTF-8') . '"' . $titleAtr . ' style="' . htmlspecialchars($styleAttr, ENT_QUOTES, 'UTF-8') . '">' . $iconHtml . $textHtml . '</span>',
            'position' => $pos,
            'slug'     => $badgeSlug,
            'label'    => $text !== '' ? $text : ucfirst($icon),
        ];
    }

    public static function slugifyBadge(string $raw): string
    {
        $s = mb_strtolower(trim($raw), 'UTF-8');
        if ($s === '') {
            return '';
        }
        $map = ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n'];
        $s   = strtr($s, $map);
        $s   = preg_replace('/[^a-z0-9]+/', '-', $s) ?? $s;
        return trim($s, '-');
    }

    public static function buildBadgeFilterUrl(string $badgeSlug): string
    {
        if ($badgeSlug === '') {
            return '#';
        }
        try {
            $app   = Factory::getApplication();
            $input = $app->getInput();
            $opt   = $input->getCmd('option', '');
            $view  = $input->getCmd('view', '');
            if ($opt === 'com_content' && in_array($view, ['category', 'featured'], true)) {
                $u = clone Uri::getInstance();
                $u->delVar('limitstart');
                $u->delVar('start');
                $u->setVar('pg_badge', $badgeSlug);
                return $u->toString();
            }
            // Buscar ítem de menú activo o el primer ítem de menú de tipo blog/destacados de com_content
            $menu   = $app->getMenu();
            $active = $menu ? $menu->getActive() : null;
            if ($active && ($active->component ?? '') === 'com_content' && in_array($active->query['view'] ?? '', ['category', 'featured'], true)) {
                return Route::_('index.php?Itemid=' . (int) $active->id . '&pg_badge=' . rawurlencode($badgeSlug));
            }
            if ($menu) {
                foreach ($menu->getItems(['component'], ['com_content']) as $mItem) {
                    if (in_array($mItem->query['view'] ?? '', ['category', 'featured'], true)) {
                        return Route::_('index.php?Itemid=' . (int) $mItem->id . '&pg_badge=' . rawurlencode($badgeSlug));
                    }
                }
            }
        } catch (\Throwable $e) {
        }
        return Route::_('index.php?option=com_content&view=featured&pg_badge=' . rawurlencode($badgeSlug));
    }

    public static function getInstalledCommentExtensions(): array
    {
        try {
            $db = Factory::getContainer()->get(DatabaseInterface::class);
            $db->setQuery($db->getQuery(true)->select(['name', 'element', 'type'])->from('#__extensions')->where('enabled=1')->where('(element LIKE "%comment%" OR element LIKE "%komento%" OR element LIKE "%jcomments%" OR element LIKE "%ccomment%")'));
            return $db->loadAssocList() ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }
}
