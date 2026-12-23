<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.PgClearCache
 * @author      Paco Guio
 * @copyright   Copyright (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace PacoGuio\Plugin\System\PgClearCache\Extension;

\defined('_JEXEC') or die;

use Joomla\CMS\Cache\CacheControllerFactoryInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Response\JsonResponse;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Event;
use Joomla\Event\SubscriberInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Filesystem\Path;

class PgClearCachePlugin extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    protected $autoloadLanguage = true;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise'   => 'onAfterInitialise',
            'onBeforeCompileHead' => 'onBeforeCompileHead',
            'onAjaxPgClearcache'  => 'onAjaxPgClearcache',
            'onContentAfterSave'  => 'onContentAfterSave',
        ];
    }

    /**
     * Limpieza mediante URL secreta (para Cron Jobs / Webhooks externos).
     */
    public function onAfterInitialise(Event $event): void
    {
        $app   = $this->getApplication();
        $input = $app->getInput();

        $secretParam = $input->getAlnum('pg_clearcache_secret', '');
        $savedSecret = trim((string) $this->params->get('secret_key', ''));

        if ($secretParam !== '' && $savedSecret !== '' && hash_equals($savedSecret, $secretParam)) {
            $result = $this->executeFullCleanup('all');

            $app->setHeader('Content-Type', 'application/json; charset=utf-8', true);
            $app->sendHeaders();
            echo new JsonResponse($result, Text::_('PLG_SYSTEM_PG_CLEARCACHE_MSG_SUCCESS'));
            $app->close();
        }
    }

    /**
     * Endpoint AJAX nativo de Joomla (com_ajax) con validación CSRF y de permisos.
     */
    public function onAjaxPgClearcache(Event $event): void
    {
        $app = $this->getApplication();

        if (!Session::checkToken('request')) {
            throw new \RuntimeException(Text::_('JINVALID_TOKEN'), 403);
        }

        $scope = $app->isClient('administrator') ? 'backend' : 'frontend';

        if (!$this->canUserClean($scope)) {
            throw new \RuntimeException(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $result = $this->executeFullCleanup($scope);

        if ($scope === 'frontend') {
            $app->setHeader('Clear-Site-Data', '"cache"', true);
            $app->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);
        }

        $event->setArgument('result', $result);
    }

    /**
     * Limpieza automática al guardar artículos, módulos, menús o categorías.
     */
    public function onContentAfterSave(Event $event): void
    {
        if ((int) $this->params->get('auto_clean_save', 1) !== 1) {
            return;
        }

        $app = $this->getApplication();

        if (!$app->isClient('administrator')) {
            return;
        }

        $this->executeFullCleanup('all', true);
        $app->enqueueMessage(Text::_('PLG_SYSTEM_PG_CLEARCACHE_MSG_AUTOCLEAN'), 'info');
    }

    /**
     * Carga condicional de CSS/JS y paso de configuración segura al navegador.
     */
    public function onBeforeCompileHead(Event $event): void
    {
        $app = $this->getApplication();

        if ($app->getDocument()->getType() !== 'html') {
            return;
        }

        $isAdmin = $app->isClient('administrator');
        $scope   = $isAdmin ? 'backend' : 'frontend';

        if (!$this->canUserClean($scope)) {
            return;
        }

        $ajaxUrl = Uri::base(true) . '/index.php?option=com_ajax&plugin=pg_clearcache&group=system&format=json&' . Session::getFormToken() . '=1';

        $app->getDocument()->addScriptOptions('plg_system_pg_clearcache', [
            'ajaxUrl'         => $ajaxUrl,
            'scope'           => $scope,
            'devices'         => (string) $this->params->get('frontend_devices', 'desktop-tablet'),
            'position'        => (string) $this->params->get('frontend_position', 'bottom-right'),
            'offsetX'         => max(0, min(300, (int) $this->params->get('frontend_offset_x', 20))),
            'offsetY'         => max(0, min(300, (int) $this->params->get('frontend_offset_y', 20))),
            'draggable'       => (int) $this->params->get('frontend_draggable', 1) === 1,
            'mobileCompact'   => (int) $this->params->get('mobile_compact', 1) === 1,
            'shortcut'        => (int) $this->params->get('keyboard_shortcut', 1) === 1,
            'labelButton'     => Text::_('PLG_SYSTEM_PG_CLEARCACHE_BTN_LABEL'),
            'labelCleaning'   => Text::_('PLG_SYSTEM_PG_CLEARCACHE_BTN_CLEANING'),
            'labelDone'       => Text::_('PLG_SYSTEM_PG_CLEARCACHE_BTN_DONE'),
            'labelDragHint'   => Text::_('PLG_SYSTEM_PG_CLEARCACHE_DRAG_HINT'),
            'msgSuccess'      => Text::_('PLG_SYSTEM_PG_CLEARCACHE_MSG_SUCCESS'),
            'msgSuccessFront' => Text::_('PLG_SYSTEM_PG_CLEARCACHE_MSG_SUCCESS_FRONT'),
            'msgError'        => Text::_('PLG_SYSTEM_PG_CLEARCACHE_MSG_ERROR'),
        ]);

        $wa = $app->getDocument()->getWebAssetManager();
        $wa->getRegistry()->addExtensionRegistryFile('plg_system_pg_clearcache');
        $wa->useStyle('plg_system_pg_clearcache.clearcache');
        $wa->useScript('plg_system_pg_clearcache.clearcache');
    }

    /**
     * Verifica si el botón debe mostrarse y si el usuario actual tiene permisos.
     */
    private function canUserClean(string $scope): bool
    {
        $app  = $this->getApplication();
        $user = $app->getIdentity();

        if ($user === null || $user->guest) {
            return false;
        }

        if ($scope === 'backend') {
            return (int) $this->params->get('show_backend', 1) === 1
                && $user->authorise('core.manage', 'com_cache');
        }

        if ((int) $this->params->get('show_frontend', 1) !== 1) {
            return false;
        }

        $allowedGroups = (array) $this->params->get('frontend_groups', [8]);
        $allowedGroups = array_map('intval', $allowedGroups);
        $userGroups    = array_map('intval', $user->getAuthorisedGroups());

        return !empty(array_intersect($allowedGroups, $userGroups));
    }

    /**
     * Ejecuta la limpieza según el ámbito (backend, frontend o all) y opciones extra.
     */
    private function executeFullCleanup(string $scope, bool $onlyCache = false): array
    {
        $cleaned = [];

        $clients = ($scope === 'backend') ? ['administrator'] : ['site', 'administrator'];

        try {
            $cacheFactory = Factory::getContainer()->get(CacheControllerFactoryInterface::class);

            foreach ($clients as $client) {
                $cache = $cacheFactory->createCacheController('callback', [
                    'defaultgroup' => '',
                    'storage'      => $this->getApplication()->get('cache_handler', 'file'),
                    'caching'      => true,
                    'cachebase'    => ($client === 'administrator') ? JPATH_ADMINISTRATOR . '/cache' : JPATH_CACHE,
                ]);

                $cache->clean();

                if ((int) $this->params->get('clean_expired', 1) === 1) {
                    $cache->gc();
                }
            }
            $cleaned[] = 'joomla_api';
        } catch (\Throwable $e) {
            // Continuar con limpieza física como respaldo
        }

        if ($scope === 'backend') {
            $this->cleanFolder(JPATH_ADMINISTRATOR . '/cache');
            $cleaned[] = 'admin_cache_dir';
        } else {
            $this->cleanFolder(JPATH_ADMINISTRATOR . '/cache');
            $this->cleanFolder(JPATH_CACHE);
            $cleaned[] = 'site_and_admin_cache_dirs';
        }

        if ($onlyCache) {
            return ['cleaned' => $cleaned];
        }

        $customFoldersRaw = trim((string) $this->params->get('custom_folders', ''));
        if ($customFoldersRaw !== '') {
            $lines = preg_split('/\r\n|\r|\n/', $customFoldersRaw);
            foreach ($lines as $relativePath) {
                $relativePath = trim($relativePath, " \t\n\r\0\x0B/\\");
                if ($relativePath === '' || str_contains($relativePath, '..')) {
                    continue;
                }

                $fullPath = Path::clean(JPATH_ROOT . '/' . $relativePath);
                if (str_starts_with($fullPath, Path::clean(JPATH_ROOT)) && is_dir($fullPath)) {
                    $this->cleanFolder($fullPath);
                    $cleaned[] = $relativePath;
                }
            }
        }

        if ((int) $this->params->get('clean_tmp', 0) === 1) {
            $tmpPath = Path::clean((string) $this->getApplication()->get('tmp_path', JPATH_ROOT . '/tmp'));
            if (is_dir($tmpPath) && $tmpPath !== Path::clean(JPATH_ROOT)) {
                $this->cleanFolder($tmpPath, 3600);
                $cleaned[] = 'tmp';
            }
        }

        if ((int) $this->params->get('global_checkin', 0) === 1) {
            $unlocked = $this->performGlobalCheckin();
            $cleaned[] = 'checkin:' . $unlocked;
        }

        return [
            'scope'   => $scope,
            'cleaned' => $cleaned,
        ];
    }

    /**
     * Limpia archivos y subcarpetas preservando index.html y .htaccess.
     */
    private function cleanFolder(string $folder, int $minAgeSeconds = 0): void
    {
        if (!is_dir($folder)) {
            return;
        }

        $items = @scandir($folder);
        if (!is_array($items)) {
            return;
        }

        $protected = ['.', '..', 'index.html', '.htaccess'];
        $now       = time();

        foreach ($items as $item) {
            if (in_array($item, $protected, true)) {
                continue;
            }

            $path = $folder . DIRECTORY_SEPARATOR . $item;

            if ($minAgeSeconds > 0 && ($now - (int) @filemtime($path)) < $minAgeSeconds) {
                continue;
            }

            if (is_dir($path)) {
                Folder::delete($path);
            } elseif (is_file($path)) {
                File::delete($path);
            }
        }
    }

    /**
     * Desbloquea registros bloqueados (checked_out) en las tablas del núcleo.
     */
    private function performGlobalCheckin(): int
    {
        $db     = $this->getDatabase();
        $tables = $db->getTableList();
        $prefix = $db->getPrefix();
        $count  = 0;

        foreach ($tables as $table) {
            if (!str_starts_with($table, $prefix)) {
                continue;
            }

            $columns = $db->getTableColumns($table, false);
            if (!isset($columns['checked_out'])) {
                continue;
            }

            $query = $db->getQuery(true)
                ->update($db->quoteName($table))
                ->set($db->quoteName('checked_out') . ' = NULL')
                ->where($db->quoteName('checked_out') . ' IS NOT NULL');

            if (isset($columns['checked_out_time'])) {
                $query->set($db->quoteName('checked_out_time') . ' = NULL');
            }

            try {
                $db->setQuery($query);
                $db->execute();
                $count += $db->getAffectedRows();
            } catch (\Throwable $e) {
                // Ignorar tablas con restricciones específicas
            }
        }

        return $count;
    }
}
