<?php
/**
 * @package     Joomla.Plugin
 * @subpackage  System.PgClearCache
 * @author      Paco Guio
 * @copyright   Copyright (C) 2026 Paco Guio. All rights reserved.
 * @license     GNU General Public License version 2 or later
 */

namespace PacoGuio\Plugin\System\PgClearCache\Field;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseInterface;

class PgfooterField extends FormField
{
    protected $type = 'Pgfooter';

    protected function getLabel(): string
    {
        return '';
    }

    protected function getInput(): string
    {
        $version = $this->getExtensionVersion();
        $name    = htmlspecialchars(Text::_('PLG_SYSTEM_PG_CLEARCACHE'), ENT_QUOTES, 'UTF-8');
        $byText  = htmlspecialchars(Text::_('PLG_SYSTEM_PG_CLEARCACHE_FOOTER_BY'), ENT_QUOTES, 'UTF-8');

        return '<div class="pg-extension-footer alert alert-light border mt-4 mb-0 d-flex flex-wrap justify-content-between align-items-center gap-2">'
            . '<div>'
            . '<strong>' . $name . '</strong> '
            . '<span class="badge bg-success ms-1">v' . htmlspecialchars($version, ENT_QUOTES, 'UTF-8') . '</span>'
            . '</div>'
            . '<div class="small text-muted">'
            . $byText . ' <a href="https://pacoguio.com" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none">Paco Guio (pacoguio.com)</a>'
            . '</div>'
            . '</div>';
    }

    private function getExtensionVersion(): string
    {
        static $cachedVersion = null;

        if ($cachedVersion !== null) {
            return $cachedVersion;
        }

        try {
            $db    = Factory::getContainer()->get(DatabaseInterface::class);
            $query = $db->getQuery(true)
                ->select($db->quoteName('manifest_cache'))
                ->from($db->quoteName('#__extensions'))
                ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                ->where($db->quoteName('element') . ' = ' . $db->quote('pg_clearcache'));

            $db->setQuery($query);
            $manifestRaw = (string) $db->loadResult();

            if ($manifestRaw !== '') {
                $manifest = json_decode($manifestRaw, true);
                if (\is_array($manifest) && !empty($manifest['version'])) {
                    $cachedVersion = (string) $manifest['version'];
                    return $cachedVersion;
                }
            }
        } catch (\Throwable $e) {
            // Respaldo leyendo directamente el XML si falla la consulta
        }

        $xmlPath = JPATH_PLUGINS . '/system/pg_clearcache/pg_clearcache.xml';
        if (is_file($xmlPath)) {
            $xml = @simplexml_load_file($xmlPath);
            if ($xml && !empty($xml->version)) {
                $cachedVersion = (string) $xml->version;
                return $cachedVersion;
            }
        }

        $cachedVersion = '2.3.2';
        return $cachedVersion;
    }
}
