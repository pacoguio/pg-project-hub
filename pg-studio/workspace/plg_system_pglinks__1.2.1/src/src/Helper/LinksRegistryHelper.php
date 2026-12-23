<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pglinks
 *
 * @copyright   (C) 2026 Paco Guio. Todos los derechos reservados.
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace PacoGuio\Plugin\System\PgLinks\Helper;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Http\HttpFactory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\Database\DatabaseInterface;
use Joomla\Filesystem\File;
use Joomla\Filesystem\Folder;
use Joomla\Registry\Registry;

/**
 * Gestiona la lectura, descubrimiento automático, comprobación HTTP, reparación y guardado individual de reglas.
 *
 * @since  1.0.0
 */
final class LinksRegistryHelper
{
    /**
     * Claves válidas de destino dentro de una regla de extensión.
     *
     * @var    array<int, string>
     * @since  1.1.0
     */
    public const ALLOWED_URL_KEYS = [
        'website_url',
        'docs_url',
        'article_url',
        'demo_url',
        'download_url',
    ];

    /**
     * Ruta del archivo de caché local en el directorio cache de Joomla.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    public static function getCacheFilePath(): string
    {
        return JPATH_CACHE . '/plg_system_pglinks/master-links.json';
    }

    /**
     * Devuelve la URL directa de edición del propio plugin plg_system_pglinks en el backend.
     *
     * @return  string
     *
     * @since   1.2.0
     */
    public static function getOwnPluginEditUrl(): string
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('extension_id'))
            ->from($db->quoteName('#__extensions'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
            ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('pglinks'));

        $id = (int) $db->setQuery($query)->loadResult();

        if ($id > 0) {
            return Route::_('index.php?option=com_plugins&task=plugin.edit&extension_id=' . $id, false);
        }

        return Route::_('index.php?option=com_plugins&view=plugins&filter[search]=pglinks', false);
    }

    /**
     * Guarda o actualiza la regla individual enviada desde la pestaña inyectada en una extensión pg_*.
     *
     * @param   Registry              $params   Parámetros del plugin PG Links.
     * @param   string                $element  Identificador técnico de la extensión.
     * @param   array<string, mixed>  $data     Datos recibidos del fieldset pglinks_override.
     *
     * @return  bool
     *
     * @since   1.2.0
     */
    public static function saveSingleExtensionRule(Registry $params, string $element, array $data): bool
    {
        $element = strtolower(trim($element));

        if ($element === '' || $element === 'plg_system_pglinks') {
            return false;
        }

        $cleanRule = [
            'extension_element' => $element,
            'website_url'       => self::sanitizeHttpUrl((string) ($data['website_url'] ?? '')),
            'docs_url'          => self::sanitizeHttpUrl((string) ($data['docs_url'] ?? '')),
            'article_url'       => self::sanitizeHttpUrl((string) ($data['article_url'] ?? '')),
            'demo_url'          => self::sanitizeHttpUrl((string) ($data['demo_url'] ?? '')),
            'download_url'      => self::sanitizeHttpUrl((string) ($data['download_url'] ?? '')),
            'custom_aliases'    => trim((string) ($data['custom_aliases'] ?? '')),
        ];

        $rawRules = $params->get('local_rules');

        if (\is_object($rawRules)) {
            $rawRules = (array) $rawRules;
        }

        if (!\is_array($rawRules)) {
            $rawRules = [];
        }

        $normalizedRows = [];
        $updated        = false;

        foreach ($rawRules as $item) {
            $row   = \is_object($item) ? (array) $item : (array) $item;
            $rowEl = strtolower(trim((string) ($row['extension_element'] ?? '')));

            if ($rowEl === '') {
                continue;
            }

            if ($rowEl === $element) {
                $normalizedRows[] = $cleanRule;
                $updated          = true;
            } else {
                $normalizedRows[] = $row;
            }
        }

        if (!$updated) {
            $normalizedRows[] = $cleanRule;
        }

        $reindexed = [];

        foreach ($normalizedRows as $i => $row) {
            $reindexed['subform' . $i] = $row;
        }

        $params->set('local_rules', $reindexed);

        return self::persistPluginParams($params);
    }

    /**
     * Comprueba mediante petición HTTP ligera si una URL responde correctamente (200/3xx) o devuelve error/404.
     *
     * @param   string  $url  URL a verificar.
     *
     * @return  array{success: bool, status: string, code: int, message: string}
     *
     * @since   1.1.0
     */
    public static function checkUrlHealth(string $url): array
    {
        $cleanUrl = self::sanitizeHttpUrl($url);

        if ($cleanUrl === '') {
            return [
                'success' => true,
                'status'  => 'empty',
                'code'    => 0,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_HEALTH_EMPTY'),
            ];
        }

        try {
            $http     = HttpFactory::getHttp();
            $response = $http->head($cleanUrl, ['User-Agent' => 'Joomla-PGLinks-Auditor/1.2'], 5);
            $code     = (int) $response->code;

            if ($code === 405 || $code === 403) {
                $response = $http->get($cleanUrl, ['User-Agent' => 'Joomla-PGLinks-Auditor/1.2'], 5);
                $code     = (int) $response->code;
            }

            if ($code >= 200 && $code < 400) {
                return [
                    'success' => true,
                    'status'  => 'ok',
                    'code'    => $code,
                    'message' => Text::sprintf('PLG_SYSTEM_PGLINKS_HEALTH_OK', $code),
                ];
            }

            return [
                'success' => true,
                'status'  => 'broken',
                'code'    => $code,
                'message' => Text::sprintf('PLG_SYSTEM_PGLINKS_HEALTH_BROKEN', $code),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => true,
                'status'  => 'broken',
                'code'    => 0,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_HEALTH_UNREACHABLE'),
            ];
        }
    }

    /**
     * Repara con un clic una URL rota o vacía guardando una redirección limpia en local_rules del plugin.
     *
     * @param   Registry  $params     Parámetros actuales del plugin.
     * @param   string    $element    Identificador técnico de la extensión.
     * @param   string    $fieldKey   Campo afectado.
     * @param   string    $brokenUrl  URL que dio 404.
     * @param   string    $targetUrl  Nueva URL válida hacia la que redirigir.
     *
     * @return  array{success: bool, message: string, repaired_url?: string}
     *
     * @since   1.1.0
     */
    public static function repairExtensionLink(
        Registry $params,
        string $element,
        string $fieldKey,
        string $brokenUrl,
        string $targetUrl
    ): array {
        if ($element === '' || !\in_array($fieldKey, self::ALLOWED_URL_KEYS, true)) {
            return [
                'success' => false,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_REPAIR_ERROR_INVALID_PARAMS'),
            ];
        }

        $baseDomain = rtrim(self::sanitizeHttpUrl((string) $params->get('default_base_domain', 'https://pacoguio.com')), '/');

        if ($baseDomain === '') {
            $baseDomain = 'https://pacoguio.com';
        }

        $safeTarget = self::sanitizeHttpUrl($targetUrl);

        if ($safeTarget === '') {
            $safeTarget = $baseDomain;
        }

        $rawRules = $params->get('local_rules');

        if (\is_object($rawRules)) {
            $rawRules = (array) $rawRules;
        }

        if (!\is_array($rawRules)) {
            $rawRules = [];
        }

        $normalizedRows = [];
        $foundIndex     = null;

        foreach ($rawRules as $item) {
            $row   = \is_object($item) ? (array) $item : (array) $item;
            $rowEl = strtolower(trim((string) ($row['extension_element'] ?? '')));

            if ($rowEl === '') {
                continue;
            }

            $normalizedRows[] = $row;

            if ($rowEl === $element) {
                $foundIndex = \count($normalizedRows) - 1;
            }
        }

        if ($foundIndex === null) {
            $fallback   = self::buildFallbackRule($element, $params);
            $newRow     = [
                'extension_element' => $element,
                'website_url'       => $fallback['website_url'],
                'docs_url'          => $fallback['docs_url'],
                'article_url'       => '',
                'demo_url'          => '',
                'download_url'      => '',
                'custom_aliases'    => '',
            ];
            $normalizedRows[] = $newRow;
            $foundIndex       = \count($normalizedRows) - 1;
        }

        $normalizedRows[$foundIndex][$fieldKey] = $safeTarget;

        $cleanBroken = self::sanitizeHttpUrl($brokenUrl);

        if ($cleanBroken !== '' && $cleanBroken !== $safeTarget) {
            $aliasEntry      = $cleanBroken . ' => ' . $fieldKey;
            $existingAliases = trim((string) ($normalizedRows[$foundIndex]['custom_aliases'] ?? ''));

            if (!str_contains($existingAliases, $cleanBroken)) {
                $normalizedRows[$foundIndex]['custom_aliases'] = $existingAliases !== ''
                    ? $existingAliases . "\n" . $aliasEntry
                    : $aliasEntry;
            }
        }

        $reindexed = [];

        foreach ($normalizedRows as $i => $row) {
            $reindexed['subform' . $i] = $row;
        }

        $params->set('local_rules', $reindexed);

        if (!self::persistPluginParams($params)) {
            return [
                'success' => false,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_REPAIR_ERROR_DB'),
            ];
        }

        return [
            'success'      => true,
            'repaired_url' => $safeTarget,
            'message'      => Text::sprintf('PLG_SYSTEM_PGLINKS_REPAIR_SUCCESS', $element, $safeTarget),
        ];
    }

    /**
     * Guarda los parámetros actualizados de plg_system_pglinks en #__extensions.
     *
     * @param   Registry  $params  Registro de parámetros.
     *
     * @return  bool
     *
     * @since   1.1.0
     */
    private static function persistPluginParams(Registry $params): bool
    {
        try {
            $db       = Factory::getContainer()->get(DatabaseInterface::class);
            $jsonData = $params->toString('JSON');

            $query = $db->getQuery(true)
                ->update($db->quoteName('#__extensions'))
                ->set($db->quoteName('params') . ' = :params')
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pglinks'))
                ->bind(':params', $jsonData);

            $db->setQuery($query)->execute();

            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Descubre todas las extensiones pg_* instaladas actualmente en Joomla.
     *
     * @return  array<int, array{element: string, name: string, type: string, folder: string, version: string, enabled: int}>
     *
     * @since   1.0.0
     */
    public static function getInstalledPgExtensions(): array
    {
        $db    = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['name', 'type', 'element', 'folder', 'enabled', 'manifest_cache']))
            ->from($db->quoteName('#__extensions'))
            ->where(
                '('
                . $db->quoteName('element') . ' LIKE ' . $db->quote('com_pg%')
                . ' OR ' . $db->quoteName('element') . ' LIKE ' . $db->quote('mod_pg%')
                . ' OR ' . $db->quoteName('element') . ' LIKE ' . $db->quote('pg%')
                . ')'
            )
            ->order($db->quoteName('type') . ' ASC, ' . $db->quoteName('element') . ' ASC');

        $rows = $db->setQuery($query)->loadObjectList() ?: [];
        $list = [];

        foreach ($rows as $row) {
            $type    = strtolower((string) $row->type);
            $element = strtolower((string) $row->element);
            $folder  = strtolower((string) $row->folder);

            if ($type === 'plugin') {
                $fullElement = 'plg_' . $folder . '_' . $element;
            } else {
                $fullElement = $element;
            }

            if ($fullElement === 'plg_system_pglinks' || $type === 'package' || $type === 'library') {
                continue;
            }

            $manifest = json_decode((string) $row->manifest_cache, true);
            $version  = \is_array($manifest) ? (string) ($manifest['version'] ?? '') : '';

            $list[] = [
                'element' => $fullElement,
                'name'    => (string) $row->name,
                'type'    => $type,
                'folder'  => $folder,
                'version' => $version,
                'enabled' => (int) $row->enabled,
            ];
        }

        return $list;
    }

    /**
     * Devuelve el diccionario final de reglas combinando configuración local y remota.
     *
     * @param   Registry  $params  Parámetros del plugin.
     *
     * @return  array<string, array<string, string>>
     *
     * @since   1.0.0
     */
    public static function getMergedRules(Registry $params): array
    {
        $localRules  = self::parseLocalRules($params->get('local_rules'));
        $remoteRules = [];

        if ((int) $params->get('enable_remote', 0) === 1) {
            $remoteUrl  = trim((string) $params->get('remote_url', ''));
            $cacheHours = max(1, (int) $params->get('cache_hours', 24));

            if ($remoteUrl !== '') {
                $remoteRules = self::getRemoteRulesWithCache($remoteUrl, $cacheHours);
            }
        }

        $priority = (string) $params->get('remote_priority', 'local_wins');

        if ($priority === 'remote_wins') {
            return self::mergeRuleSets($localRules, $remoteRules);
        }

        return self::mergeRuleSets($remoteRules, $localRules);
    }

    /**
     * Genera una regla automática estándar basada en el dominio base configurado cuando no hay regla explícita.
     *
     * @param   string    $extensionElement  Identificador técnico.
     * @param   Registry  $params            Parámetros del plugin.
     *
     * @return  array<string, string>
     *
     * @since   1.0.0
     */
    public static function buildFallbackRule(string $extensionElement, Registry $params): array
    {
        $baseDomain = rtrim(self::sanitizeHttpUrl((string) $params->get('default_base_domain', 'https://pacoguio.com')), '/');

        if ($baseDomain === '') {
            $baseDomain = 'https://pacoguio.com';
        }

        $slug = self::buildSlugFromElement($extensionElement);

        return [
            'website_url'    => $baseDomain,
            'docs_url'       => $baseDomain . '/recursos/documentacion/documentacion-' . $slug,
            'article_url'    => '',
            'demo_url'       => '',
            'download_url'   => '',
            'custom_aliases' => '',
        ];
    }

    /**
     * Exporta las reglas activas actuales en el formato oficial del JSON maestro remoto.
     *
     * @param   Registry  $params  Parámetros del plugin.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    public static function exportMasterJson(Registry $params): string
    {
        $rules      = self::getMergedRules($params);
        $extensions = [];

        foreach ($rules as $element => $rule) {
            $extensions[$element] = [
                'website_url'  => $rule['website_url'] ?? '',
                'docs_url'     => $rule['docs_url'] ?? '',
                'article_url'  => $rule['article_url'] ?? '',
                'demo_url'     => $rule['demo_url'] ?? '',
                'download_url' => $rule['download_url'] ?? '',
            ];
        }

        $payload = [
            'schema_version' => '1.0',
            'updated_at'     => gmdate('c'),
            'extensions'     => $extensions,
        ];

        return (string) json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Sincroniza y guarda en caché local el JSON maestro remoto.
     *
     * @param   string  $remoteUrl  URL HTTPS del archivo JSON maestro.
     * @param   bool    $force      Si es true, ignora la caducidad de la caché.
     *
     * @return  array{success: bool, message: string, count?: int, updated_at?: string}
     *
     * @since   1.0.0
     */
    public static function syncRemoteJson(string $remoteUrl, bool $force = false): array
    {
        if (!str_starts_with(strtolower($remoteUrl), 'https://')) {
            return [
                'success' => false,
                'message' => Text::_('PLG_SYSTEM_PGLINKS_SYNC_ERROR_HTTPS_REQUIRED'),
            ];
        }

        try {
            $http     = HttpFactory::getHttp();
            $response = $http->get($remoteUrl, ['Accept' => 'application/json'], 10);

            if ($response->code !== 200) {
                return [
                    'success' => false,
                    'message' => Text::sprintf('PLG_SYSTEM_PGLINKS_SYNC_ERROR_HTTP', $response->code),
                ];
            }

            $decoded = json_decode((string) $response->body, true);

            if (!\is_array($decoded) || !isset($decoded['extensions']) || !\is_array($decoded['extensions'])) {
                return [
                    'success' => false,
                    'message' => Text::_('PLG_SYSTEM_PGLINKS_SYNC_ERROR_INVALID_JSON'),
                ];
            }

            $normalized = self::normalizeRemotePayload($decoded['extensions']);
            $cacheFile  = self::getCacheFilePath();
            $cacheDir   = \dirname($cacheFile);

            if (!is_dir($cacheDir)) {
                Folder::create($cacheDir);
            }

            $payloadToStore = json_encode(
                [
                    'synced_at'  => gmdate('c'),
                    'source_url' => $remoteUrl,
                    'extensions' => $normalized,
                ],
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
            );

            if ($payloadToStore === false || !File::write($cacheFile, $payloadToStore)) {
                return [
                    'success' => false,
                    'message' => Text::_('PLG_SYSTEM_PGLINKS_SYNC_ERROR_WRITE_CACHE'),
                ];
            }

            return [
                'success'    => true,
                'message'    => Text::sprintf('PLG_SYSTEM_PGLINKS_SYNC_SUCCESS', \count($normalized)),
                'count'      => \count($normalized),
                'updated_at' => gmdate('Y-m-d H:i:s') . ' UTC',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => Text::sprintf('PLG_SYSTEM_PGLINKS_SYNC_ERROR_EXCEPTION', $e->getMessage()),
            ];
        }
    }

    /**
     * Lee las reglas remotas desde la caché local o las refresca si ha expirado.
     *
     * @param   string  $remoteUrl   URL remota.
     * @param   int     $cacheHours  TTL en horas.
     *
     * @return  array<string, array<string, string>>
     *
     * @since   1.0.0
     */
    private static function getRemoteRulesWithCache(string $remoteUrl, int $cacheHours): array
    {
        $cacheFile = self::getCacheFilePath();
        $ttl       = $cacheHours * 3600;
        $isExpired = !is_file($cacheFile) || (time() - (int) filemtime($cacheFile)) >= $ttl;

        if ($isExpired) {
            self::syncRemoteJson($remoteUrl, false);
        }

        if (!is_file($cacheFile)) {
            return [];
        }

        $raw  = (string) file_get_contents($cacheFile);
        $data = json_decode($raw, true);

        if (!\is_array($data) || !isset($data['extensions']) || !\is_array($data['extensions'])) {
            return [];
        }

        return self::normalizeRemotePayload($data['extensions']);
    }

    /**
     * Convierte los elementos del subformulario local en un mapa indexado por extension_element.
     *
     * @param   mixed  $rawRules  Valor del parámetro local_rules.
     *
     * @return  array<string, array<string, string>>
     *
     * @since   1.0.0
     */
    private static function parseLocalRules(mixed $rawRules): array
    {
        if (\is_object($rawRules)) {
            $rawRules = (array) $rawRules;
        }

        if (!\is_array($rawRules)) {
            return [];
        }

        $map = [];

        foreach ($rawRules as $item) {
            $itemArr = \is_object($item) ? (array) $item : (array) $item;
            $element = strtolower(trim((string) ($itemArr['extension_element'] ?? '')));

            if ($element === '') {
                continue;
            }

            $map[$element] = [
                'website_url'    => self::sanitizeHttpUrl((string) ($itemArr['website_url'] ?? '')),
                'docs_url'       => self::sanitizeHttpUrl((string) ($itemArr['docs_url'] ?? '')),
                'article_url'    => self::sanitizeHttpUrl((string) ($itemArr['article_url'] ?? '')),
                'demo_url'       => self::sanitizeHttpUrl((string) ($itemArr['demo_url'] ?? '')),
                'download_url'   => self::sanitizeHttpUrl((string) ($itemArr['download_url'] ?? '')),
                'custom_aliases' => trim((string) ($itemArr['custom_aliases'] ?? '')),
            ];
        }

        return $map;
    }

    /**
     * Normaliza y valida el bloque "extensions" del JSON maestro remoto.
     *
     * @param   array<string, mixed>  $extensions  Mapa remoto.
     *
     * @return  array<string, array<string, string>>
     *
     * @since   1.0.0
     */
    private static function normalizeRemotePayload(array $extensions): array
    {
        $map = [];

        foreach ($extensions as $elementKey => $urls) {
            if (!\is_array($urls)) {
                continue;
            }

            $element = strtolower(trim((string) $elementKey));

            if ($element === '') {
                continue;
            }

            $map[$element] = [
                'website_url'    => self::sanitizeHttpUrl((string) ($urls['website_url'] ?? '')),
                'docs_url'       => self::sanitizeHttpUrl((string) ($urls['docs_url'] ?? '')),
                'article_url'    => self::sanitizeHttpUrl((string) ($urls['article_url'] ?? '')),
                'demo_url'       => self::sanitizeHttpUrl((string) ($urls['demo_url'] ?? '')),
                'download_url'   => self::sanitizeHttpUrl((string) ($urls['download_url'] ?? '')),
                'custom_aliases' => trim((string) ($urls['custom_aliases'] ?? '')),
            ];
        }

        return $map;
    }

    /**
     * Combina dos conjuntos de reglas dando prioridad al segundo argumento cuando sus campos no están vacíos.
     *
     * @param   array<string, array<string, string>>  $base      Reglas base.
     * @param   array<string, array<string, string>>  $override  Reglas prioritarias.
     *
     * @return  array<string, array<string, string>>
     *
     * @since   1.0.0
     */
    private static function mergeRuleSets(array $base, array $override): array
    {
        $merged = $base;

        foreach ($override as $element => $fields) {
            if (!isset($merged[$element])) {
                $merged[$element] = $fields;
                continue;
            }

            foreach ($fields as $key => $value) {
                if ($value !== '') {
                    $merged[$element][$key] = $value;
                }
            }
        }

        return $merged;
    }

    /**
     * Determina qué URL de reemplazo aplicar según el destino original del enlace en la ficha.
     *
     * @param   string                $originalUrl  URL original encontrada en el HTML.
     * @param   array<string, string> $rule         Regla de la extensión.
     * @param   string                $slug         Slug derivado de la extensión (ej. pg-replacer).
     *
     * @return  string|null
     *
     * @since   1.0.0
     */
    public static function resolveReplacementUrl(string $originalUrl, array $rule, string $slug): ?string
    {
        if (!empty($rule['custom_aliases'])) {
            $pairs = preg_split('/[\r\n,;]+/', $rule['custom_aliases']) ?: [];

            foreach ($pairs as $pair) {
                if (str_contains($pair, '=>')) {
                    [$oldPrefix, $targetKey] = array_map('trim', explode('=>', $pair, 2));

                    if ($oldPrefix !== '' && str_starts_with($originalUrl, $oldPrefix) && !empty($rule[$targetKey])) {
                        return $rule[$targetKey];
                    }
                }
            }
        }

        $parsed = parse_url($originalUrl);

        if (!\is_array($parsed) || empty($parsed['host'])) {
            return null;
        }

        $host  = strtolower((string) $parsed['host']);
        $path  = strtolower((string) ($parsed['path'] ?? '/'));
        $query = strtolower((string) ($parsed['query'] ?? ''));

        $isPacoGuioDomain = str_ends_with($host, 'pacoguio.com');

        if (!$isPacoGuioDomain && ($slug === '' || !str_contains($host . $path, $slug))) {
            return null;
        }

        if (
            str_contains($query, 'com_pgdownloads')
            || str_contains($path, '/descarga')
            || str_contains($path, '/download')
        ) {
            return $rule['download_url'] !== '' ? $rule['download_url'] : null;
        }

        if (str_starts_with($host, 'demo.') || str_contains($path, '/demo')) {
            return $rule['demo_url'] !== '' ? $rule['demo_url'] : null;
        }

        if (str_contains($path, '/documentacion')) {
            return $rule['docs_url'] !== '' ? $rule['docs_url'] : null;
        }

        if (
            str_contains($path, '/blog/')
            || str_contains($path, '/tutorial')
            || ($slug !== '' && str_contains($path, $slug))
        ) {
            return $rule['article_url'] !== '' ? $rule['article_url'] : null;
        }

        if ($isPacoGuioDomain && ($path === '' || $path === '/')) {
            return $rule['website_url'] !== '' ? $rule['website_url'] : null;
        }

        return null;
    }

    /**
     * Genera el slug estándar (ej. com_pgreplacer -> pg-replacer, plg_system_pg_audit -> pg-audit).
     *
     * @param   string  $element  Identificador técnico.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    public static function buildSlugFromElement(string $element): string
    {
        $clean = preg_replace('/^(com_|mod_|plg_[a-z0-9]+_)/i', '', strtolower($element)) ?? $element;
        $clean = str_replace('_', '-', $clean);

        if (str_starts_with($clean, 'pg') && !str_starts_with($clean, 'pg-')) {
            $clean = 'pg-' . substr($clean, 2);
        }

        return trim($clean, '-');
    }

    /**
     * Valida y limpia una URL HTTP/HTTPS.
     *
     * @param   string  $url  URL de entrada.
     *
     * @return  string
     *
     * @since   1.0.0
     */
    public static function sanitizeHttpUrl(string $url): string
    {
        $url = trim($url);

        if ($url === '' || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return '';
        }

        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        return \in_array($scheme, ['http', 'https'], true) ? $url : '';
    }
}
